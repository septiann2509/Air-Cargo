<?php
// includes/header.php
require_once __DIR__ . '/../config/database.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$user = getCurrentUser();
$csrfToken = getCsrfToken();

$companyName    = 'PT Aerospace Consultant';
$companyTagline = 'Air Cargo & Intermodal Advisory';
$companyShort   = 'AC';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="aircargo-csrf" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' — ' : '' ?><?= $companyName ?> Advisory Portal</title>
    <script>
        (function () {
            const meta = document.querySelector('meta[name="aircargo-csrf"]');
            const csrf = meta ? (meta.getAttribute('content') || '') : '';
            window.__AIRCARGO_CSRF__ = csrf;
            if (!csrf || typeof window.fetch !== 'function') return;

            const isProtectedApiUrl = (rawUrl) => {
                try {
                    const parsed = new URL(String(rawUrl || ''), window.location.href);
                    return parsed.origin === window.location.origin && /\/api\/[^\/]+\.php$/i.test(parsed.pathname);
                } catch (e) {
                    return false;
                }
            };

            const origFetch = window.fetch.bind(window);
            window.fetch = function (input, init) {
                const reqUrl = (typeof input === 'string') ? input : (input && input.url ? input.url : '');
                if (isProtectedApiUrl(reqUrl)) {
                    const opts = init ? Object.assign({}, init) : {};
                    const headers = new Headers(opts.headers || (typeof input === 'object' && input && input.headers ? input.headers : undefined));
                    if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', csrf);
                    if (!headers.has('X-Requested-With')) headers.set('X-Requested-With', 'XMLHttpRequest');
                    opts.headers = headers;
                    if (!opts.credentials) opts.credentials = 'same-origin';

                    return origFetch(input, opts).then((resp) => {
                        if (resp && resp.status === 403 && (!opts.method || String(opts.method).toUpperCase() === 'GET')) {
                            resp.clone().json().then((d) => {
                                if (d && d.code === 'CSRF_REQUIRED') {
                                    const now = Date.now();
                                    const last = Number(sessionStorage.getItem('aircargo_csrf_reload_ts') || 0);
                                    if (now - last > 15000) {
                                        sessionStorage.setItem('aircargo_csrf_reload_ts', String(now));
                                        window.location.reload();
                                    }
                                }
                            }).catch(() => {});
                        }
                        return resp;
                    });
                }
                return origFetch(input, init);
            };

            if (typeof XMLHttpRequest !== 'undefined' && XMLHttpRequest.prototype) {
                const origOpen = XMLHttpRequest.prototype.open;
                const origSend = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.open = function (method, url) {
                    this._isAirCargoApi = isProtectedApiUrl(url);
                    return origOpen.apply(this, arguments);
                };
                XMLHttpRequest.prototype.send = function () {
                    if (this._isAirCargoApi) {
                        try {
                            this.setRequestHeader('X-CSRF-Token', csrf);
                            this.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        } catch (e) {}
                    }
                    return origSend.apply(this, arguments);
                };
            }
        })();
    </script>
    <link rel="shortcut icon" type="image/x-icon" href="https://injourneyairports.id/kawung.ico">

    <!-- Barlow Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        injourney: {
                            teal: '#1E4E79',
                            darkteal: '#0F2942',
                            deepcyan: '#0F2942',
                            cyanbtn: '#A1D0F7',
                            navy: '#0F2942',
                            dark: '#334155',
                            light: '#F7F7ED'
                        },
                        aero: {
                            sky: '#BAE9F4',
                            cerulean: '#A1D0F7',
                            azure: '#1E4E79',
                            royal: '#0F2942',
                            cobalt: '#1E4E79',
                            powder: '#BAE9F4',
                            peach: '#FFDCA9',
                            cream: '#F7F7ED',
                            navy: '#0F2942',
                            ice: '#BAE9F4',
                            mist: '#F7F7ED'
                        },
                        primary: {
                            50: '#F7F7ED',
                            100: '#BAE9F4',
                            200: '#A1D0F7',
                            500: '#A1D0F7',
                            600: '#1E4E79',
                            700: '#0F2942',
                            800: '#0F2942',
                            900: '#0A1B2E',
                        },
                        darkbg: '#0A1B2E',
                        darkcard: '#0F2942',
                        darkborder: '#1E4E79'
                    },
                    fontFamily: {
                        sans: ['"Barlow"', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    }
                }
            }
        }
    </script>
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <style>
        /* Pastel 4-Color Harmony (#A1D0F7 -> #BAE9F4 -> #F7F7ED -> #FFDCA9) */
        body {
            font-family: 'Barlow', sans-serif;
        }
        .bg-injourney-gradient {
            background: linear-gradient(110deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 74%, #FFDCA9 100%) !important;
        }
        .bg-footer-gradient, footer.bg-footer-gradient, header.bg-navbar-gradient {
            background: linear-gradient(125deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 72%, #FFDCA9 100%) !important;
        }
        .bg-teal-gradient {
            background: linear-gradient(135deg, #A1D0F7 0%, #BAE9F4 55%, #FFDCA9 100%) !important;
        }
        .bg-navy-gradient {
            background: linear-gradient(135deg, #1E4E79 0%, #0F2942 100%) !important;
        }
    </style>
</head>
<body class="<?= isset($bodyClass) ? $bodyClass : 'bg-batik-canvas text-slate-800' ?> min-h-screen flex flex-col font-sans selection:bg-[#A1D0F7] selection:text-[#0F2942]">

    <!-- Top Navigation Bar (Pastel Harmony Gradient: #A1D0F7 -> #BAE9F4 -> #F7F7ED -> #FFDCA9) -->
    <header class="sticky top-0 z-50 text-[#0F2942] shadow-md shadow-[#1E4E79]/10 border-b border-white/80 transition-all duration-300" style="background: linear-gradient(108deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 74%, #FFDCA9 100%) !important;">
        <div class="w-full max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-[70px] gap-2 sm:gap-3">

                <!-- Kiri: Tombol Strip 3 Menu + Logo & Brand + Indikator Halaman Aktif -->
                <div class="inline-flex items-center gap-2 sm:gap-4 min-w-0 flex-1">
                    <button type="button" id="leftNavToggleBtn" onclick="toggleNavSidebar()" aria-expanded="false" aria-controls="leftNavSidebar" title="Buka Menu Navigasi" class="px-2.5 sm:px-3 py-2 rounded-xl bg-white/70 hover:bg-white/95 border border-white text-[#0F2942] shadow-sm backdrop-blur-md transition-all flex items-center gap-2 cursor-pointer flex-shrink-0 group">
                        <span class="flex flex-col gap-[3px] w-3.5 items-start" aria-hidden="true">
                            <span class="w-3.5 h-[2px] rounded-full bg-[#0F2942] transition-all duration-200 group-hover:w-3"></span>
                            <span class="w-2.5 h-[2px] rounded-full bg-[#1E4E79] transition-all duration-200 group-hover:w-3.5"></span>
                            <span class="w-3.5 h-[2px] rounded-full bg-[#0F2942] transition-all duration-200 group-hover:w-2.5"></span>
                        </span>
                        <span class="hidden sm:inline text-xs font-extrabold tracking-wide uppercase">Menu</span>
                    </button>

                    <a href="./" class="flex items-center gap-2 sm:gap-2.5 group cursor-pointer select-none min-w-0 flex-1 sm:flex-initial">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-white via-[#F7F7ED] to-[#BAE9F4] text-[#0F2942] flex items-center justify-center font-black shadow-md shadow-[#1E4E79]/15 ring-1 ring-white group-hover:scale-105 transition-transform flex-shrink-0">
                            <span class="text-xs font-black tracking-tight text-[#0F2942]">AC</span>
                        </div>
                        <div class="leading-tight min-w-0 flex-1 sm:flex-initial">
                            <div class="flex items-center space-x-1.5 min-w-0">
                                <span class="font-extrabold text-xs sm:text-sm tracking-tight text-[#0F2942] whitespace-nowrap truncate block"><?= $companyName ?></span>
                            </div>
                            <p class="text-[9px] text-[#1E4E79] font-bold tracking-wider uppercase whitespace-nowrap hidden lg:block"><?= $companyTagline ?></p>
                        </div>
                    </a>

                    <?php
                        $activePageLabels = [
                            'dashboard.php'       => 'Dashboard Eksekutif',
                            'cargo_input.php'     => 'Input Kargo',
                            'simulation.php'      => 'Simulasi 7-Tahap',
                            'simulation_live.php' => 'Simulasi Live 3D',
                            'database_viewer.php' => 'Database Live',
                            'risk_matrix.php'     => 'Matriks Risiko',
                            'layout_3d.php'       => 'Denah 3D',
                        ];
                        $curPageLabel = $activePageLabels[$currentPage] ?? null;
                    ?>
                    <?php if ($curPageLabel): ?>
                        <span class="hidden lg:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/90 text-[#0F2942] text-[11px] font-extrabold shadow-sm ring-1 ring-white whitespace-nowrap">
                            <span class="w-1.5 h-1.5 rounded-full bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] ring-1 ring-[#1E4E79]/40"></span>
                            <span><?= htmlspecialchars($curPageLabel) ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Kanan: Kontrol Operasional Ringkas -->
                <div class="flex items-center gap-2 flex-shrink-0">
                    <button type="button" onclick="confirmResetData()" title="Reset seluruh data kargo & dashboard ke 0" class="px-2.5 sm:px-3.5 py-1.5 rounded-xl bg-white/70 hover:bg-rose-500 text-[#0F2942] hover:text-white border border-white hover:border-rose-400 text-xs font-bold shadow-sm backdrop-blur-md transition-all flex items-center gap-1.5 whitespace-nowrap flex-shrink-0 cursor-pointer">
                        <i class="fa-solid fa-rotate-left text-[#1E4E79] group-hover:text-white text-xs"></i>
                        <span class="hidden sm:inline">Reset Demo</span>
                    </button>
                </div>

            </div>
        </div>
    </header>

    <?php $showOperationalActions = true; include __DIR__ . '/nav_sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <main class="flex-grow">
