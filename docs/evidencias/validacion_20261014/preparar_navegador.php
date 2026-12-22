<?php
// TEMPORAL (validación 2026-10-14): usuarios de PRUEBA para el recorrido en Chrome, SÓLO en db_patrimonio_validacion_test.
// Contraseñas aleatorias; la de Ana se guarda en un archivo local para el login real (nunca se imprime).
const TEST_DB = 'db_patrimonio_validacion_test';
$pdo = new PDO('mysql:host=localhost;dbname=' . TEST_DB . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== TEST_DB) {
    exit("ABORTADO: no es la base aislada\n");
}
$secret = bin2hex(random_bytes(12));
$users = [
    ['val_ana', 'Ana PRUEBA VALIDACION', 2, 1, $secret],
    ['val_beto', 'Beto PRUEBA VALIDACION', 2, 1, bin2hex(random_bytes(12))],
    ['val_carla', 'Carla PRUEBA VALIDACION consulta', 3, 1, bin2hex(random_bytes(12))],
    ['val_dora', 'Dora PRUEBA VALIDACION inactiva', 2, 0, bin2hex(random_bytes(12))],
];
$ids = [];
foreach ($users as [$u, $name, $role, $status, $pass]) {
    $pdo->prepare('DELETE FROM users WHERE username = ?')->execute([$u]);
    $pdo->prepare('INSERT INTO users (username, password, email, full_name, role_id, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$u, password_hash($pass, PASSWORD_DEFAULT), "{$u}@prueba.invalid", $name, $role, $status]);
    $ids[$u] = (int)$pdo->lastInsertId();
}
// Dos oficinas con varios bienes ACTIVOS (para asignar por varias oficinas)
$off = $pdo->query("SELECT office_id, COUNT(*) n FROM assets WHERE office_id IS NOT NULL AND operational_status = 'ACTIVO' GROUP BY office_id HAVING n BETWEEN 3 AND 15 ORDER BY n DESC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
$state = ['ids' => $ids, 'offices' => array_map(fn($r) => (string)$r['office_id'], $off), 'office_total' => array_sum(array_column($off, 'n')),
          'campaign' => (int)$pdo->query("SELECT id FROM inventory_campaigns WHERE status = 'OPEN' ORDER BY id LIMIT 1")->fetchColumn()];
file_put_contents(__DIR__ . '/navegador_estado.json', json_encode($state));
file_put_contents(__DIR__ . '/navegador_secreto.txt', $secret);
echo json_encode($state), "\n";
