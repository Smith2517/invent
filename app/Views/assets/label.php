<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etiqueta Patrimonial - <?= htmlspecialchars($asset['custom_code']) ?></title>
    <!-- Google Fonts: Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            color: #000;
            padding: 20px;
        }
        .label-container {
            width: 80mm;
            height: 50mm;
            background-color: #fff;
            border: 3px solid #000;
            border-radius: 8px;
            padding: 8px 10px 8px 14px;
            display: flex;
            flex-direction: row;
            align-items: stretch;
            justify-content: space-between;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        /* Borde lateral izquierdo grueso en color negro */
        .label-container::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 6px;
            background-color: #000;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        /* Columna Izquierda: Información del Bien */
        .label-details-column {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            padding-right: 8px;
        }
        .label-header {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .label-logo {
            width: 40px;
            height: 40px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .label-header-text {
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
        }
        .label-title {
            font-size: 10.5px;
            font-weight: 700;
            color: #000;
            line-height: 1.1;
            letter-spacing: 0.1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .label-subtitle {
            font-size: 6px;
            font-weight: 700;
            color: #000;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            line-height: 1.1;
        }
        .label-code {
            font-size: 19px;
            font-weight: 700;
            color: #000;
            letter-spacing: 0.5px;
            margin: 1px 0;
            line-height: 1;
            border-bottom: 2px solid #000;
            padding-bottom: 2px;
            word-wrap: break-word;
        }
        .label-info {
            font-size: 8px;
            color: #000;
            line-height: 1.25;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 1.5px;
            flex: 1;
        }
        .label-info-item {
            word-break: break-word;
        }
        .label-info-item strong {
            font-weight: 700;
        }
        .label-footer {
            font-size: 6.5px;
            color: #000;
            font-weight: 700;
            letter-spacing: 0.2px;
            text-transform: uppercase;
            margin-top: 1px;
        }

        /* Columna Derecha: Año, QR y Fecha de Registro */
        .label-qr-column {
            width: 28mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            flex-shrink: 0;
            border-left: 1.5px dashed #000;
            padding-left: 8px;
        }
        .label-year-badge {
            background-color: #000 !important;
            color: #fff !important;
            font-size: 8.5px;
            font-weight: 700;
            padding: 2.5px 6px;
            border-radius: 4px;
            letter-spacing: 0.5px;
            text-align: center;
            text-transform: uppercase;
            width: 100%;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .label-qr-container {
            width: 23mm;
            height: 23mm;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #000;
            border-radius: 6px;
            padding: 2px;
            background-color: #fff;
        }
        .label-qr-container img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .label-date-badge {
            font-size: 7.5px;
            font-weight: 700;
            color: #000;
            text-align: center;
            letter-spacing: 0.2px;
            width: 100%;
        }

        /* Estilos de impresión térmica en blanco y negro puro */
        @media print {
            body {
                background-color: #fff !important;
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
                min-height: auto !important;
            }
            .label-container {
                width: 80mm;
                height: 50mm;
                border: 2.5px solid #000 !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: 8px 10px 8px 14px !important;
                page-break-inside: avoid;
                page-break-after: always;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .label-container::before {
                background-color: #000 !important;
                width: 4px;
            }
            .label-year-badge {
                background-color: #000 !important;
                color: #fff !important;
            }
            @page {
                size: 80mm 50mm;
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <div class="label-container">
        <!-- Columna Izquierda: Información del Bien -->
        <div class="label-details-column">
            <div class="label-header">
                <!-- Logotipo del Personaje Gotita EPS RIOJA -->
                <img src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/logo.png" class="label-logo" alt="Logo">
                <div class="label-header-text">
                    <span class="label-title">EPS RIOJA S.A.</span>
                    <span class="label-subtitle">Control Patrimonial</span>
                </div>
            </div>
            
            <div class="label-code"><?= htmlspecialchars($asset['custom_code']) ?></div>
            
            <div class="label-info">
                <div class="label-info-item"><strong>Oficina:</strong> <?= htmlspecialchars($asset['office_name'] ?? 'Sin Asignar') ?></div>
                <div class="label-info-item"><strong>Bien:</strong> <?= htmlspecialchars($asset['type'] ?? 'Sin Denominación') ?></div>
                <div class="label-info-item"><strong>Marca-Mod:</strong> <?= htmlspecialchars(($asset['brand'] ?? 'S/M') . ' - ' . ($asset['model'] ?? 'S/M')) ?></div>
                <div class="label-info-item"><strong>Serie:</strong> <?= htmlspecialchars(!empty($asset['serial_number']) ? $asset['serial_number'] : 'S/N') ?></div>
            </div>
            
            <div class="label-footer">
                PROPIEDAD DE EPS RIOJA S.A.
            </div>
        </div>

        <!-- Columna Derecha: Año, Código QR y Fecha -->
        <div class="label-qr-column">
            <!-- Año de Inventario / Impresión Destacado sobre el QR -->
            <?php $year = !empty($_GET['year']) ? htmlspecialchars($_GET['year']) : date('Y'); ?>
            <div class="label-year-badge">AÑO: <?= $year ?></div>

            <!-- Código QR Garantizado -->
            <div class="label-qr-container">
                <?php 
                $qrImgUrl = \App\Services\QrService::getQrImageUrl($asset);
                ?>
                <img src="<?= $qrImgUrl ?>" alt="QR <?= htmlspecialchars($asset['custom_code']) ?>">
            </div>

            <!-- Fecha de Registro debajo del QR -->
            <div class="label-date-badge">
                F. Reg: <?= !empty($asset['entry_date']) ? date('d/m/Y', strtotime($asset['entry_date'])) : date('d/m/Y') ?>
            </div>
        </div>
    </div>

    <?php if (isset($_GET['print']) && $_GET['print'] === 'true'): ?>
        <script>
            window.onload = function() {
                window.print();
                // Cerrar la pestaña al finalizar
                setTimeout(function() {
                    window.close();
                }, 500);
            }
        </script>
    <?php endif; ?>

</body>
</html>
