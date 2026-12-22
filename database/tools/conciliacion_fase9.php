<?php
/**
 * Fase 9 · Conciliación y saneamiento del padrón de INVENT contra el Excel de AVALON (PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx).
 *
 * NO es una importación: no crea ni elimina bienes, no cambia códigos, no crea oficinas, responsables, ubicaciones ni
 * movimientos. Concilia por CÓDIGO PATRIMONIAL (texto) y sólo corrige diferencias DETERMINISTAS; lo demás se informa
 * como PENDIENTE (ver docs/FASE9_CONCILIACION_AVALON.md).
 *
 * Uso (por defecto sobre la copia db_patrimonio_test, ver _guard.php):
 *   php database/tools/conciliacion_fase9.php                       simulación (no escribe)
 *   php database/tools/conciliacion_fase9.php --aplicar --usuario-id=1 --confirmar-cambios=<N>
 *   … --target=real --confirmar-bd=db_patrimonio --respaldo=<archivo.sql> --hash-respaldo=<sha256>   (base real)
 * Opciones: --excel=<ruta> · --json (resumen JSON en la última línea, para pruebas) · --simular-fallo=<n> (sólo copia:
 * provoca un error tras <n> bienes para comprobar el rollback).
 * --confirmar-cambios debe ser exactamente el número de campos a modificar que calculó la simulación.
 * Detalle por bien y campo: database/tools/salida/conciliacion_fase9_<bd>_<fecha>.csv (carpeta excluida de git).
 */

require __DIR__ . '/_guard.php';

const MOTIVO = 'CONCILIACION_AVALON_FASE9';
/** Registros de demostración identificados en las Fases 2 y 8 (no son datos reales de EPS RIOJA) */
const DEMO_OFFICES = ['TI-001', 'CONT-001', 'RRHH-001', 'OFI-001'];
const DEMO_RESPONSIBLES = ['11111111', '22222222', '33333333'];
const DEMO_LOCATIONS = ['SEDE-CENTRAL', 'SEDE-ANEXO'];
/** «Estado conservación» de AVALON → condición física de INVENT (migración 008) */
const CONDITION_MAP = ['BUEN ESTADO' => 'Bueno', 'REGULAR' => 'Regular', 'MAL ESTADO' => 'Malo',
                       'PARA REPARACION' => 'Para Reparación', 'PARA BAJA' => 'Para Baja'];
/** Columnas del Excel que se usan (encabezado exacto de la fila 4 de la hoja «Activos») */
const COLS = ['code' => 'ID activo', 'name' => 'Descripción del activo', 'brand' => 'Marca', 'model' => 'Modelo', 'serial' => 'Serie',
              'dim' => 'Dimensiones', 'c1' => 'Característica 1', 'c2' => 'Característica 2', 'cond' => 'Estado conservación',
              'edo' => 'Estado registro (EDO_ACT)', 'entry' => 'Fecha ingreso', 'dis_date' => 'Fecha baja', 'dis_reason' => 'Motivo baja',
              'dis_doc' => 'N° doc. baja', 'dis_obs' => 'Obs. baja', 'local' => 'Local', 'office' => 'Cód. unidad orgánica',
              'resp' => 'Cód. responsable', 'hist' => 'Historial'];
/** Caracteres que delatan texto CP850/CP437 mal convertido (no se corrigen: se informan) */
const MOJIBAKE = '/[¢§¤¥¦¨¾ø\x{00AD}]|Ã|Â|à(?=N)/u';

$opt = fn(string $n) => guard_opt($argv, $n);
$apply = in_array('--aplicar', $argv, true);
$json = in_array('--json', $argv, true);
[$pdo, $dbName, $isReal] = guard_connect($argv);
$excelPath = $opt('excel') ?? dirname(__DIR__, 2) . '/PATRIMONIO-INVENTARIO-ACTIVOS-2026.xlsx';
$failAfter = $opt('simular-fallo');
if ($failAfter !== null && $isReal) {
    guard_fail('--simular-fallo sólo se admite sobre la copia de pruebas.');
}
$out = fn(string $s) => $json ? null : print($s . "\n");

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// 1. Excel (lectura directa del XML: los valores quedan como TEXTO, sin conversión numérica de los códigos)
// ─────────────────────────────────────────────────────────────────────────────────────────────────
function xlsx_activos(string $file): array
{
    if (!is_file($file)) {
        guard_fail("no existe el Excel '{$file}'.");
    }
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::RDONLY) !== true) {
        guard_fail('no se pudo abrir el Excel (xlsx).');
    }
    $shared = [];
    if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        foreach (simplexml_load_string($x)->si as $si) {
            if (isset($si->t)) {
                $shared[] = (string)$si->t;
            } else {
                $t = '';
                foreach ($si->r as $r) {
                    $t .= (string)$r->t;
                }
                $shared[] = $t;
            }
        }
    }
    $wb = simplexml_load_string($z->getFromName('xl/workbook.xml'));
    $rels = [];
    foreach (simplexml_load_string($z->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $r) {
        $rels[(string)$r['Id']] = (string)$r['Target'];
    }
    $path = null;
    foreach ($wb->sheets->sheet as $s) {
        if ((string)$s['name'] === 'Activos') {
            $rid = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $path = 'xl/' . ltrim(str_replace('../', '', $rels[$rid]), '/');
        }
    }
    if ($path === null) {
        guard_fail('el Excel no tiene la hoja «Activos».');
    }
    $col2n = function (string $c): int { $n = 0; foreach (str_split($c) as $ch) { $n = $n * 26 + (ord($ch) - 64); } return $n; };
    $cells = [];
    foreach (simplexml_load_string($z->getFromName($path))->sheetData->row as $row) {
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)(\d+)$/', (string)$c['r'], $m);
            $t = (string)$c['t'];
            $v = isset($c->v) ? (string)$c->v : null;
            if ($t === 's' && $v !== null) {
                $v = $shared[(int)$v] ?? null;
            } elseif ($t === 'inlineStr') {
                $v = (string)$c->is->t;
            }
            $cells[(int)$m[2]][$col2n($m[1])] = $v;
        }
    }
    $z->close();
    $header = $cells[4] ?? [];
    $idx = [];
    foreach (COLS as $k => $name) {
        $found = array_keys($header, $name, true);
        if (count($found) !== 1) {
            guard_fail("el encabezado «{$name}» no está (o está repetido) en la fila 4 de «Activos».");
        }
        $idx[$k] = $found[0];
    }
    $rows = [];
    for ($r = 5; isset($cells[$r]); $r++) {
        $code = $cells[$r][$idx['code']] ?? null;
        if ($code === null || $code === '') {
            break;   // fila TOTAL (sin código) o fin del padrón
        }
        $row = ['_fila' => $r];
        foreach ($idx as $k => $c) {
            $v = $cells[$r][$c] ?? null;
            $row[$k] = ($v === null || trim($v) === '') ? null : $v;
        }
        $rows[] = $row;
    }
    return $rows;
}

$excelSha = hash_file('sha256', $excelPath);
$excel = xlsx_activos($excelPath);
$out("Excel: {$excelPath}\n  SHA-256 {$excelSha} · " . count($excel) . " bienes (filas 5–" . (count($excel) + 4) . ')');
$out("Base: {$dbName}" . ($isReal ? ' (REAL)' : ' (copia de pruebas)') . ' · modo ' . ($apply ? 'APLICAR' : 'SIMULACIÓN (no escribe)'));

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// 2. Comprobaciones previas (si algo no cuadra, se detiene sin modificar nada)
// ─────────────────────────────────────────────────────────────────────────────────────────────────
$stop = [];
$codes = array_column($excel, 'code');
if (count($codes) !== count(array_unique($codes))) {
    $stop[] = 'el Excel tiene códigos patrimoniales duplicados';
}
foreach ($codes as $c) {
    if ($c !== trim($c) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,49}$/', $c)) {
        $stop[] = "código del Excel con formato no válido: " . json_encode($c);
    }
}
$inv = [];
foreach ($pdo->query("SELECT a.*, o.code AS office_code, r.dni AS resp_code, l.code AS loc_code
                      FROM assets a LEFT JOIN offices o ON o.id = a.office_id LEFT JOIN responsibles r ON r.id = a.responsible_id
                      LEFT JOIN locations l ON l.id = a.location_id") as $a) {
    if (isset($inv[$a['custom_code']])) {
        $stop[] = "INVENT tiene el código {$a['custom_code']} repetido";
    }
    $inv[$a['custom_code']] = $a;
}
$activeInv = array_keys(array_filter($inv, fn($a) => $a['operational_status'] === 'ACTIVO'));
$onlyExcel = array_values(array_diff($codes, array_keys($inv)));
$onlyInvActive = array_values(array_diff($activeInv, $codes));
$notActive = array_values(array_filter($codes, fn($c) => isset($inv[$c]) && $inv[$c]['operational_status'] !== 'ACTIVO'));
$both = array_values(array_intersect($codes, array_keys($inv)));
if ($onlyExcel) {
    $stop[] = count($onlyExcel) . ' códigos del Excel no existen en INVENT: ' . implode(', ', array_slice($onlyExcel, 0, 10));
}
if ($onlyInvActive) {
    $stop[] = count($onlyInvActive) . ' bienes ACTIVOS de INVENT no están en el Excel: ' . implode(', ', array_slice($onlyInvActive, 0, 10));
}
if ($notActive) {
    $stop[] = count($notActive) . ' códigos del Excel no están ACTIVOS en INVENT: ' . implode(', ', $notActive);
}

// Campos que un usuario cambió en INVENT después de la carga (auditoría): no se sobrescriben
$userEdited = [];
$st = $pdo->query("SELECT affected_record_id, action, details FROM audit_logs WHERE affected_table = 'assets' AND action <> 'CREATE'");
foreach ($st as $l) {
    $d = json_decode((string)$l['details'], true) ?: [];
    if ($l['action'] === MOTIVO) {
        continue;
    }
    foreach (($d['new'] ?? []) as $k => $v) {
        if ($k !== 'updated_at' && array_key_exists($k, $d['old'] ?? []) && (string)$d['old'][$k] !== (string)$v) {
            $userEdited[(int)$l['affected_record_id']][$k] = true;
        }
    }
}
$officeByCode = $pdo->query('SELECT code, id FROM offices WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
$respByCode = $pdo->query('SELECT dni, id FROM responsibles WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
$reasonNames = $pdo->query('SELECT code, name FROM discharge_reasons')->fetchAll(PDO::FETCH_KEY_PAIR);

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// 3. Diagnóstico por bien y campo
// ─────────────────────────────────────────────────────────────────────────────────────────────────
$changes = [];      // id => ['code' => , 'fila' => , 'set' => [campo => nuevo], 'items' => [[campo, anterior, nuevo, regla]]]
$pending = [];      // [código, campo, tipo, detalle]
$detail = [];       // filas del CSV
$stats = ['nombres_truncados' => 0, 'oficina_demo_retirada' => 0, 'responsable_demo_retirado' => 0, 'ubicacion_demo_retirada' => 0,
          'caracteristicas_none_limpiadas' => 0, 'condicion_para_baja' => 0, 'condicion_para_reparacion' => 0, 'condicion_otra' => 0,
          'fecha_baja_restaurada' => 0, 'oficina_por_codigo' => 0, 'responsable_por_codigo' => 0];
$pend = function (string $code, string $field, string $type, string $msg) use (&$pending): void {   // por referencia (no fn: copiaría)
    $pending[] = [$code, $field, $type, $msg];
};
$diffInfo = ['entry_date' => 0, 'brand' => 0, 'model' => 0, 'serial_number' => 0];
$nv = fn($v) => ($v === null || trim((string)$v) === '') ? null : (string)$v;

$serials = [];
foreach ($excel as $x) {
    if ($x['serial'] !== null) {
        $serials[$x['serial']][] = $x['code'];
    }
}

foreach ($excel as $x) {
    if (!isset($inv[$x['code']])) {
        continue;
    }
    $a = $inv[$x['code']];
    $id = (int)$a['id'];
    $add = function (string $field, $old, $new, string $rule) use (&$changes, $x, $id, &$pending, $userEdited) {
        if (!empty($userEdited[$id][$field])) {
            $pending[] = [$x['code'], $field, 'MODIFICADO_EN_INVENT', "No se aplica «{$rule}»: un usuario editó el campo en INVENT"];
            return false;
        }
        $changes[$id]['code'] = $x['code'];
        $changes[$id]['fila'] = $x['_fila'];
        $changes[$id]['set'][$field] = $new;
        $changes[$id]['items'][] = ['campo' => $field, 'anterior' => $old, 'nuevo' => $new, 'regla' => $rule];
        return true;
    };

    // Nombre: sólo si INVENT tiene el nombre del Excel truncado (prefijo exacto de 50 caracteres)
    if ($x['name'] !== $a['type']) {
        if (mb_strlen($a['type']) === 50 && str_starts_with($x['name'], $a['type'])) {
            $add('type', $a['type'], $x['name'], 'NOMBRE_TRUNCADO_A_50') && $stats['nombres_truncados']++;
        } else {
            $pend($x['code'], 'type', 'NOMBRE_DIFERENTE', 'Excel=' . $x['name'] . ' · INVENT=' . $a['type']);
        }
    }
    if (preg_match(MOJIBAKE, (string)$x['name'])) {
        $pend($x['code'], 'type', 'PENDIENTE_VERIFICACION_TEXTO', $x['name']);
    }
    if ($x['hist'] !== null && preg_match(MOJIBAKE, $x['hist'])) {
        $pend($x['code'], 'historial', 'PENDIENTE_VERIFICACION_TEXTO', mb_substr(str_replace("\n", ' ⏎ ', $x['hist']), 0, 120));
    }

    // Oficina (por código, nunca por nombre)
    if ($x['office'] === null) {
        if ($a['office_id'] !== null && in_array($a['office_code'], DEMO_OFFICES, true)) {
            $add('office_id', $a['office_code'], null, 'OFICINA_DEMO_SIN_DATO_EN_AVALON') && $stats['oficina_demo_retirada']++;
        } elseif ($a['office_id'] !== null) {
            $pend($x['code'], 'office_id', 'OFICINA_NO_INFORMADA_EN_AVALON', "INVENT tiene {$a['office_code']} y el Excel no informa oficina: no se cambia");
        }
        $pend($x['code'], 'office_id', 'OFICINA_PENDIENTE', 'AVALON no informa unidad orgánica');
    } elseif (!isset($officeByCode[$x['office']])) {
        $pend($x['code'], 'office_id', 'OFICINA_CODIGO_INEXISTENTE', "Código {$x['office']} no existe en INVENT (no se crean oficinas)");
    } elseif ((int)$a['office_id'] !== (int)$officeByCode[$x['office']]) {
        $add('office_id', $a['office_code'], $x['office'], 'OFICINA_POR_CODIGO_AVALON') && $stats['oficina_por_codigo']++;
    }

    // Responsable (por código AVALON = responsibles.dni, nunca por nombre)
    if ($x['resp'] === null) {
        if ($a['responsible_id'] !== null && in_array($a['resp_code'], DEMO_RESPONSIBLES, true)) {
            $add('responsible_id', $a['resp_code'], null, 'RESPONSABLE_DEMO_SIN_DATO_EN_AVALON') && $stats['responsable_demo_retirado']++;
        } elseif ($a['responsible_id'] !== null) {
            $pend($x['code'], 'responsible_id', 'RESPONSABLE_NO_INFORMADO_EN_AVALON', "INVENT tiene {$a['resp_code']} y el Excel no informa responsable: no se cambia");
        }
        $pend($x['code'], 'responsible_id', 'RESPONSABLE_PENDIENTE', 'AVALON no informa responsable');
    } elseif (!isset($respByCode[$x['resp']])) {
        $pend($x['code'], 'responsible_id', 'RESPONSABLE_CODIGO_INEXISTENTE', "Código {$x['resp']} no existe en INVENT (no se crean responsables)");
    } elseif ((int)$a['responsible_id'] !== (int)$respByCode[$x['resp']]) {
        $add('responsible_id', $a['resp_code'], $x['resp'], 'RESPONSABLE_POR_CODIGO_AVALON') && $stats['responsable_por_codigo']++;
    }

    // Ubicación: el Excel no tiene ubicación física. Sólo se retira la ubicación DEMO donde AVALON no informa local;
    // «RIOJA» (sede AVALON) no se convierte en otra ubicación y queda como está. Todas: levantamiento físico pendiente.
    if ($x['local'] === null && $a['location_id'] !== null && in_array($a['loc_code'], DEMO_LOCATIONS, true)) {
        $add('location_id', $a['loc_code'], null, 'UBICACION_DEMO_SIN_DATO_EN_AVALON') && $stats['ubicacion_demo_retirada']++;
    } elseif ($x['local'] !== null && $a['loc_code'] !== $x['local']) {
        $pend($x['code'], 'location_id', 'UBICACION_DIFERENTE', "Excel Local={$x['local']} · INVENT=" . ($a['loc_code'] ?? 'NULL') . ': no se cambia');
    }
    $pend($x['code'], 'location_id', 'UBICACION_FISICA_PENDIENTE', $x['local'] === null ? 'AVALON no informa local' : "AVALON sólo informa la sede «{$x['local']}»");

    // Condición física
    $cond = CONDITION_MAP[$x['cond']] ?? null;
    if ($cond === null) {
        $pend($x['code'], 'asset_status', 'CONDICION_SIN_EQUIVALENTE', (string)$x['cond']);
    } elseif ($cond !== $a['asset_status']) {
        if ($add('asset_status', $a['asset_status'], $cond, 'CONDICION_AVALON')) {
            $stats[$cond === 'Para Baja' ? 'condicion_para_baja' : ($cond === 'Para Reparación' ? 'condicion_para_reparacion' : 'condicion_otra')]++;
        }
    }

    // Características: la carga anterior escribió «<Car. 1> - <Car. 2>» con el literal «None» por cada vacío
    $legacy = ($x['c1'] ?? 'None') . ' - ' . ($x['c2'] ?? 'None');
    $clean = implode(' - ', array_filter([$x['c1'], $x['c2']], fn($v) => $v !== null));
    $clean = $clean === '' ? null : $clean;
    if ($a['characteristics'] === $legacy && $clean !== $legacy) {
        $add('characteristics', $a['characteristics'], $clean, 'CARACTERISTICAS_NONE') && $stats['caracteristicas_none_limpiadas']++;
    } elseif ($a['characteristics'] !== null && preg_match('/\bNone\b/', $a['characteristics'])) {
        $pend($x['code'], 'characteristics', 'NONE_SIN_PATRON', $a['characteristics']);
    }

    // Fecha de ingreso (se conserva; sólo se informa si difiere)
    $d = DateTime::createFromFormat('!d/m/Y', (string)$x['entry']);
    $entry = ($d && $d->format('d/m/Y') === $x['entry']) ? $d->format('Y-m-d') : null;
    if ($entry === null) {
        $pend($x['code'], 'entry_date', 'FECHA_INGRESO_INVALIDA', (string)$x['entry']);
    } elseif ($entry !== $a['entry_date']) {
        $diffInfo['entry_date']++;
        $pend($x['code'], 'entry_date', 'FECHA_INGRESO_DIFERENTE', "Excel {$entry} · INVENT {$a['entry_date']}: no se cambia");
    }

    // Marca, modelo y serie (se informan; no se modifican)
    foreach (['brand' => 'brand', 'model' => 'model', 'serial' => 'serial_number'] as $k => $f) {
        if ($nv($x[$k]) !== $nv($a[$f])) {
            $diffInfo[$f]++;
            $pend($x['code'], $f, 'DIFERENCIA_NO_DETERMINISTA', 'Excel=' . json_encode($x[$k], JSON_UNESCAPED_UNICODE) . ' · INVENT=' . json_encode($a[$f], JSON_UNESCAPED_UNICODE));
        }
    }
    if ($x['serial'] !== null && count($serials[$x['serial']]) > 1) {
        $pend($x['code'], 'serial_number', 'SERIE_DUPLICADA', "Serie {$x['serial']} en " . implode(', ', $serials[$x['serial']]) . ' (verificación física)');
    }

    // Baja registrada en AVALON en un bien vigente
    if ($x['dis_date'] !== null) {
        $dd = DateTime::createFromFormat('!d/m/Y', $x['dis_date']);
        $disIso = ($dd && $dd->format('d/m/Y') === $x['dis_date']) ? $dd->format('Y-m-d') : null;
        $reasonOk = $a['discharge_reason'] !== null && ($reasonNames[$a['discharge_reason']] ?? $a['discharge_reason']) === $x['dis_reason'];
        $docOk = (string)$a['discharge_document'] === (string)$x['dis_doc'];
        if ($disIso !== null && $reasonOk && $docOk && in_array($a['discharge_date'], [null, '0000-00-00'], true)) {
            $add('discharge_date', $a['discharge_date'], $disIso, 'FECHA_BAJA_PERDIDA_EN_CARGA') && $stats['fecha_baja_restaurada']++;
        } elseif ($disIso !== $a['discharge_date']) {
            $pend($x['code'], 'discharge_date', 'FECHA_BAJA_DIFERENTE', "Excel {$x['dis_date']} · INVENT " . ($a['discharge_date'] ?? 'NULL'));
        }
        $pend($x['code'], 'operational_status', 'BAJA_EN_AVALON_BIEN_VIGENTE', "Fecha de baja {$x['dis_date']}, motivo {$x['dis_reason']}, doc. {$x['dis_doc']}; "
            . "vigente en el maestro AVALON (EDO_ACT=" . ($x['edo'] ?? 'vacío') . ') y sin usuario de la baja: sigue ACTIVO hasta decisión');
    }

    // Historial de AVALON: INVENT no lo tiene (decisión pendiente sobre dónde guardarlo)
    if ($x['hist'] !== null && $nv($a['observations']) === null) {
        $pend($x['code'], 'observations', 'HISTORIAL_NO_MIGRADO', mb_strlen($x['hist']) . ' caracteres');
    }
}

$fieldChanges = array_sum(array_map(fn($c) => count($c['items']), $changes));
$pendingByType = array_count_values(array_column($pending, 2));
ksort($pendingByType);
$pendingAssets = count(array_unique(array_column(array_filter($pending, fn($p) => !in_array($p[2], ['UBICACION_FISICA_PENDIENTE', 'HISTORIAL_NO_MIGRADO'], true)), 0)));
$summary = [
    'excel' => count($excel), 'invent_activos' => count($activeInv), 'coincidencias' => count($both),
    'solo_excel' => count($onlyExcel), 'solo_invent_activos' => count($onlyInvActive), 'detenido' => $stop,
    'bienes_a_modificar' => count($changes), 'campos_a_modificar' => $fieldChanges, 'bienes_sin_cambios' => count($both) - count($changes),
    'cambios' => $stats, 'diferencias_informadas' => $diffInfo, 'pendientes_por_tipo' => $pendingByType,
    'bienes_con_pendientes_de_datos' => $pendingAssets, 'excel_sha256' => $excelSha,
    'edo_act' => array_count_values(array_map(fn($x) => $x['edo'] ?? 'vacío', $excel)),
];

$out("\n=== RESUMEN ===");
$out(sprintf("Excel %d · INVENT activos %d · coincidencias %d · sólo Excel %d · sólo INVENT %d",
    $summary['excel'], $summary['invent_activos'], $summary['coincidencias'], $summary['solo_excel'], $summary['solo_invent_activos']));
$out("\n=== CAMBIOS DETERMINISTAS ===");
foreach ($stats as $k => $v) {
    $out(sprintf('  %-34s %d', $k, $v));
}
$out(sprintf("  bienes a modificar %d · campos a modificar %d · bienes sin cambios %d", count($changes), $fieldChanges, $summary['bienes_sin_cambios']));
$out("\n=== PENDIENTES (no se modifican) ===");
foreach ($pendingByType as $k => $v) {
    $out(sprintf('  %-38s %d', $k, $v));
}

// CSV de detalle (datos personales: carpeta salida/ excluida de git)
// CONCILIACION_SALIDA_DIR: otra carpeta (las pruebas usan una temporal para no dejar CSV en el proyecto); por defecto, salida/
$dir = getenv('CONCILIACION_SALIDA_DIR') ?: __DIR__ . '/salida';
@mkdir($dir, 0700, true);
$csvFile = sprintf('%s/conciliacion_fase9_%s_%s_%s.csv', $dir, $dbName, $apply ? 'aplicar' : 'simulacion', date('Ymd_His'));
$fh = fopen($csvFile, 'w');
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, ['CÓDIGO', 'FILA EXCEL', 'CAMPO', 'VALOR ANTERIOR', 'VALOR NUEVO', 'ACCIÓN', 'REGLA / TIPO', 'DETALLE'], ';');
$filaDe = array_column($excel, '_fila', 'code');
foreach ($changes as $c) {
    foreach ($c['items'] as $it) {
        fputcsv($fh, [$c['code'], $c['fila'], $it['campo'], $it['anterior'] ?? 'NULL', $it['nuevo'] ?? 'NULL', $apply ? 'APLICADO' : 'A APLICAR', $it['regla'], ''], ';');
    }
}
foreach ($pending as [$code, $field, $type, $msg]) {
    fputcsv($fh, [$code, $filaDe[$code] ?? '', $field, '', '', 'PENDIENTE', $type, $msg], ';');
}
fclose($fh);
$out("\nDetalle: {$csvFile}");

if ($stop) {
    $out("\nDETENIDO: no se modifica nada.\n  - " . implode("\n  - ", $stop));
    $json && print(json_encode($summary + ['aplicado' => false], JSON_UNESCAPED_UNICODE) . "\n");
    exit(3);
}
if (!$apply) {
    $out("\nSimulación: no se modificó nada. Para aplicar: --aplicar --usuario-id=<id> --confirmar-cambios={$fieldChanges}");
    $json && print(json_encode($summary + ['aplicado' => false], JSON_UNESCAPED_UNICODE) . "\n");
    exit(0);
}

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// 4. Aplicación: una transacción; un UPDATE y un registro de auditoría por bien
// ─────────────────────────────────────────────────────────────────────────────────────────────────
$userId = (int)$opt('usuario-id');
$userOk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id AND deleted_at IS NULL AND status = 1');
$userOk->execute(['id' => $userId]);
if ($userId <= 0 || (int)$userOk->fetchColumn() !== 1) {
    guard_fail('--usuario-id debe ser un usuario activo (quién ejecuta la conciliación).');
}
if ($opt('confirmar-cambios') === null || (int)$opt('confirmar-cambios') !== $fieldChanges) {
    guard_fail("--confirmar-cambios debe ser {$fieldChanges} (campos a modificar según la simulación de este momento).");
}
$ids = ['office_id' => $officeByCode, 'responsible_id' => $respByCode];
$audit = $pdo->prepare('INSERT INTO audit_logs (user_id, action, module, affected_table, affected_record_id, ip_address, user_agent, details)
                        VALUES (:u, :a, :m, :t, :r, :ip, :ua, :d)');
$pdo->beginTransaction();
try {
    $n = 0;
    foreach ($changes as $id => $c) {
        $set = [];
        $params = ['id' => $id, 'code' => $c['code']];
        foreach ($c['set'] as $field => $value) {
            // oficina / responsable: el valor nuevo es el CÓDIGO (o NULL); se guarda su id
            if (isset($ids[$field]) && $value !== null) {
                $value = $ids[$field][$value];
            }
            $set[] = "`{$field}` = :v_{$field}";
            $params["v_{$field}"] = $value;
        }
        $up = $pdo->prepare('UPDATE assets SET ' . implode(', ', $set) . " WHERE id = :id AND custom_code = :code AND operational_status = 'ACTIVO'");
        $up->execute($params);
        if ($up->rowCount() !== 1) {
            throw new RuntimeException("el bien {$c['code']} no se actualizó (cambió durante la conciliación)");
        }
        $audit->execute(['u' => $userId, 'a' => MOTIVO, 'm' => 'Assets', 't' => 'assets', 'r' => $id, 'ip' => '127.0.0.1',
            'ua' => 'CLI database/tools/conciliacion_fase9.php',
            'd' => json_encode(['motivo' => MOTIVO, 'custom_code' => $c['code'],
                'fuente' => ['archivo' => basename($excelPath), 'sha256' => $excelSha, 'hoja' => 'Activos', 'fila' => $c['fila']],
                'cambios' => $c['items']], JSON_UNESCAPED_UNICODE)]);
        $n++;
        if ($failAfter !== null && $n >= (int)$failAfter) {
            throw new RuntimeException("fallo simulado tras {$n} bienes (--simular-fallo)");
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $out("\nERROR: " . $e->getMessage() . "\nSe revirtió TODO (rollback): ningún bien quedó parcialmente conciliado.");
    $json && print(json_encode($summary + ['aplicado' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE) . "\n");
    exit(4);
}
$out("\nAPLICADO: {$n} bienes, {$fieldChanges} campos, {$n} registros de auditoría (acción " . MOTIVO . ').');
$json && print(json_encode($summary + ['aplicado' => true, 'auditorias' => $n], JSON_UNESCAPED_UNICODE) . "\n");
exit(0);
