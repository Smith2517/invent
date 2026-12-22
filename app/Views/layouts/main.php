<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'INVENTARIO - EPS RIOJA') ?></title>
    <!-- Poppins (servida localmente) -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/poppins/poppins.css" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/bootstrap-5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/fontawesome-6.4.0/css/all.min.css" rel="stylesheet">
    <!-- SweetAlert2 CSS -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/sweetalert2-11.26.25/sweetalert2.min.css" rel="stylesheet">
    <!-- DataTables CSS -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/datatables-1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- Custom Style -->
    <link href="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/css/style.css?v=<?= (int)@filemtime(PUBLIC_DIR . '/assets/css/style.css') ?>" rel="stylesheet">
    <script>
        // Traducción de DataTables incluida en la página (antes se descargaba de un CDN cada vez y retrasaba las tablas)
        window.DT_ES = <?= @file_get_contents(PUBLIC_DIR . '/assets/vendor/datatables-1.13.4/i18n/es-ES.json') ?: '{}' ?>;
        /**
         * §5.1 · Escapar texto antes de insertarlo como HTML (innerHTML, .html(), plantillas y atributos).
         * Usar SIEMPRE que un dato del servidor o del usuario se concatene en una cadena HTML.
         */
        window.esc = function(value) {
            if (value === null || value === undefined) {
                return '';
            }
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;')
                .replace(/`/g, '&#096;');
        };

    </script>
</head>
<body>
    <script>
        // Aplicar estado colapsado de inmediato para evitar parpadeos
        if (localStorage.getItem('sidebar-collapsed') === 'true') {
            document.body.classList.add('collapsed-sidebar');
        }
    </script>

    <!-- Incluir Barra de Navegación Lateral -->
    <?php include ROOT_DIR . '/app/Views/components/sidebar.php'; ?>

    <!-- Fondo Oscuro para Menú Móvil -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Encabezado Principal -->
    <header class="main-header">
        <div class="d-flex align-items-center">
            <!-- Botón Colapsar/Expandir en Escritorio -->
            <button class="btn btn-link text-dark p-0 me-3 d-none d-md-inline-block shadow-none" id="sidebarCollapseBtn" title="Contraer/Expandir menú">
                <i class="fa-solid fa-bars fa-lg"></i>
            </button>
            <!-- Botón Abrir Menú en Móvil -->
            <button class="btn btn-link text-dark p-0 me-3 d-md-none shadow-none" id="mobileSidebarToggle" title="Abrir menú">
                <i class="fa-solid fa-bars fa-lg"></i>
            </button>
            <h5 class="fw-bold text-dark mb-0 page-layout-title"><?= htmlspecialchars($title ?? 'Inicio') ?></h5>
        </div>

        <div class="header-actions">
            <!-- Selector Perfil de Usuario -->
            <div class="dropdown">
                <a href="#" class="user-profile dropdown-toggle" id="profileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php
                        $userInitial = !empty($currentUserFullName) ? mb_strtoupper(mb_substr(trim($currentUserFullName), 0, 1, 'UTF-8'), 'UTF-8') : 'U';
                        // Sólo una letra o dígito dentro del SVG (una comilla o un < romperían el atributo src)
                        if (!preg_match('/^[\p{L}\p{N}]$/u', $userInitial)) {
                            $userInitial = 'U';
                        }
                        $avatarSvg = "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='38' height='38' viewBox='0 0 38 38'><circle cx='19' cy='19' r='19' fill='%230d6efd'/><text x='50%25' y='53%25' dy='.35em' fill='%23ffffff' font-family='Arial, sans-serif' font-size='16' font-weight='bold' text-anchor='middle'>{$userInitial}</text></svg>";
                    ?>
                    <img src="<?= htmlspecialchars($avatarSvg) ?>" class="user-avatar" alt="Avatar" width="36" height="36">
                    <div class="d-none d-md-block text-start">
                        <div class="fw-semibold small text-dark lh-1"><?= htmlspecialchars($currentUserFullName ?? '') ?></div>
                        <span class="text-muted small fs-7"><?= htmlspecialchars($currentUserRole ?? '') ?></span>
                    </div>
                </a>
                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-sm rounded-3 mt-2" aria-labelledby="profileDropdown">
                    <li><a class="dropdown-item py-2" href="#" data-logout><i class="fa-solid fa-right-from-bracket me-2 text-danger"></i> Cerrar Sesión</a></li>
                </ul>
            </div>
        </div>
    </header>

    <!-- Contenedor Principal de Contenido -->
    <main class="main-content">
        <?= $content ?>
    </main>

    <!-- jQuery & Bootstrap 5 JS -->
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/bootstrap-5.3.0/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/sweetalert2-11.26.25/sweetalert2.all.min.js"></script>
    <!-- DataTables JS -->
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/datatables-1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="<?= BASE_URL . ASSET_URL_PREFIX ?>/assets/vendor/datatables-1.13.4/js/dataTables.bootstrap5.min.js"></script>

    <!-- Global AJAX Loader Overlay -->
    <?php // Oculto con el atributo hidden: no depende de style.css (una hoja antigua o en caché lo dejaba visible y bloqueando) ?>
    <div id="loading-overlay" class="loading-overlay loader-hidden" hidden aria-hidden="true">
        <div class="spinner-container">
            <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden">Procesando...</span>
            </div>
            <div class="mt-3 fw-bold text-dark text-center" id="loading-message">Procesando solicitud...</div>
        </div>
    </div>

    <!-- Script de Notificaciones Flash de SweetAlert2, Loader y Control de Inactividad -->
    <script>
        // Funciones del Loader Global.
        //  - Cada operación llama a showLoader() al empezar y a hideLoader() al terminar (éxito o error). Con varias
        //    operaciones simultáneas el indicador sigue visible hasta que termina la última (contador).
        //  - Se oculta con el atributo hidden (no depende de style.css) y además con la clase loader-hidden.
        //  - Red de seguridad sin temporizadores: un error JavaScript no capturado, una promesa rechazada sin manejar o
        //    volver a la página desde la caché del navegador liberan la pantalla (con mensaje comprensible si hubo error).
        (function() {
            let pending = 0;
            const overlay = () => document.getElementById('loading-overlay');
            const render = () => {
                const el = overlay();
                if (!el) return;
                const visible = pending > 0;
                el.hidden = !visible;
                el.setAttribute('aria-hidden', visible ? 'false' : 'true');
                el.classList.toggle('loader-hidden', !visible);
            };
            window.showLoader = function(message) {
                const msgEl = document.getElementById('loading-message');
                if (msgEl) {
                    msgEl.textContent = message || "Procesando solicitud...";
                }
                pending++;
                render();
            };
            window.hideLoader = function() {
                pending = Math.max(0, pending - 1);
                render();
            };
            // Libera el indicador por completo (errores no capturados, página restaurada de la caché)
            window.resetLoader = function() {
                pending = 0;
                render();
            };
            const releaseOnError = function(detail) {
                if (pending === 0) return;
                window.resetLoader();
                console.error('Error no controlado durante una operación:', detail);   // detalle sólo en la consola
                if (window.Swal) {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Ocurrió un error inesperado en la página. Recárguela e intente nuevamente; si persiste, contacte al administrador.' });
                }
            };
            window.addEventListener('error', (e) => releaseOnError(e.error || e.message));
            window.addEventListener('unhandledrejection', (e) => releaseOnError(e.reason));
            window.addEventListener('pageshow', (e) => { if (e.persisted) window.resetLoader(); });
        })();

        $(document).ready(function() {
            // Control de colapso de Sidebar (Escritorio)
            $('#sidebarCollapseBtn').on('click', function(e) {
                e.preventDefault();
                $('body').toggleClass('collapsed-sidebar');
                const isCollapsed = $('body').hasClass('collapsed-sidebar');
                localStorage.setItem('sidebar-collapsed', isCollapsed);
            });

            // Control de apertura de Sidebar (Móvil)
            $('#mobileSidebarToggle').on('click', function(e) {
                e.preventDefault();
                $('.sidebar').addClass('mobile-show');
                $('#sidebarOverlay').addClass('active');
            });

            // Control de cierre de Sidebar (Móvil) al hacer clic en el overlay
            $('#sidebarOverlay').on('click', function(e) {
                $('.sidebar').removeClass('mobile-show');
                $(this).removeClass('active');
            });

            // Cerrar menú móvil al hacer clic en cualquier enlace
            $('.sidebar-link').on('click', function() {
                $('.sidebar').removeClass('mobile-show');
                $('#sidebarOverlay').removeClass('active');
            });

            <?php if (\App\Core\Session::hasFlash('success')): ?>
                Swal.fire({
                    icon: 'success',
                    title: 'Éxito',
                    text: <?= json_encode((string)\App\Core\Session::getFlash('success'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    timer: 3000,
                    showConfirmButton: false
                });
            <?php endif; ?>

            <?php if (\App\Core\Session::hasFlash('error')): ?>
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: <?= json_encode((string)\App\Core\Session::getFlash('error'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    confirmButtonColor: '#0d6efd'
                });
            <?php endif; ?>
        });

        // Temporizador de Inactividad de Sesión (45 minutos)
        <?php if (\App\Core\Session::has('user_id')): ?>
        (function() {
            const timeoutSeconds = <?= SESSION_TIMEOUT ?>; // 2700
            let idleTime = 0;

            const resetTimer = () => {
                idleTime = 0;
            };

            // Eventos que denotan actividad
            const events = ['mousemove', 'keypress', 'mousedown', 'touchstart', 'scroll'];
            events.forEach(event => {
                document.addEventListener(event, resetTimer, { passive: true });
            });

            // Cada segundo incrementamos el contador
            const interval = setInterval(() => {
                idleTime++;
                if (idleTime >= timeoutSeconds) {
                    clearInterval(interval);
                    document.getElementById('logoutReason').value = 'timeout';
                    document.getElementById('logoutForm').submit();
                }
            }, 1000);
        })();
        <?php endif; ?>
    </script>
    <!-- §2.11: cierre de sesión sólo por POST con token CSRF -->
    <form id="logoutForm" method="POST" action="<?= BASE_URL ?>/logout" class="d-none">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="reason" id="logoutReason" value="">
    </form>
    <script>
        document.querySelectorAll('[data-logout]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                document.getElementById('logoutForm').submit();
            });
        });
    </script>
</body>
</html>
