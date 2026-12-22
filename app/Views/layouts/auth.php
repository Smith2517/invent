<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Inventario Patrimonial') ?></title>
    <!-- Poppins (servida localmente) -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/poppins/poppins.css" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/bootstrap-5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/fontawesome-6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom Style -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/css/style.css?v=<?= (int)@filemtime(PUBLIC_DIR . '/assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center vh-100">

    <div class="container">
        <?= $content ?>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/bootstrap-5.3.0/js/bootstrap.bundle.min.js"></script>
</body>
</html>
