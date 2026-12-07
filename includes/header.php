<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$user = getCurrentUser();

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
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' — ' : '' ?><?= $companyName ?> Advisory Portal</title>
    <link rel="shortcut icon" type="image/x-icon" href="https://injourneyairports.id/kawung.ico">

    <!-- Barlow Font — Sama persis dengan InJourney Airports & Landing Page -->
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
                            teal: '#0CA1AF',
                            darkteal: '#087F8A',
                            deepcyan: '#014D54',
                            cyanbtn: '#04AFBF',
                            navy: '#0D1C42',
                            dark: '#404042',
                            light: '#F5F5F5'
                        },
                        primary: {
                            50: '#f0fdfa',
                            100: '#ccfbf1',
                            500: '#04AFBF',
                            600: '#087F8A',
                            700: '#014D54',
                            800: '#0D1C42',
                            900: '#081126',
                        },
                        darkbg: '#081126',
                        darkcard: '#0D1C42',
                        darkborder: '#162a52'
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
        /* InJourney Gradients & Theme Styles */
        body {
            font-family: 'Barlow', sans-serif;
        }
        .bg-injourney-gradient {
            background: linear-gradient(96.84deg, #0ca1af 17.89%, #087f8a 44.05%, #014d54 91.57%) !important;
        }
        .bg-footer-gradient, footer.bg-footer-gradient, header.bg-navbar-gradient {
            background: linear-gradient(to right, #0CA1AF, #087F8A, #014D54) !important;
        }
        .bg-teal-gradient {
            background: linear-gradient(135deg, #04AFBF 0%, #087F8A 100%) !important;
        }
        .bg-navy-gradient {
            background: linear-gradient(135deg, #0D1C42 0%, #081126 100%) !important;
        }
    </style>
</head>
<body class="<?= isset($bodyClass) ? $bodyClass : 'bg-batik-canvas text-slate-800' ?> min-h-screen flex flex-col font-sans selection:bg-[#04AFBF] selection:text-white">

    <!-- Top Navigation Bar (Kiri: Strip 3 Menu + Logo Brand, Kanan: Kontrol Utilitas Ringkas) -->
    <header class="sticky top-0 z-50 text-white shadow-xl transition-all duration-300" style="background: linear-gradient(to right, #0CA1AF, #087F8A, #014D54) !important;">
        <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-[70px] gap-3">

                <!-- Kiri: Tombol Strip 3 Menu + Logo & Brand + Indikator Halaman Aktif -->
                <div class="inline-flex items-center gap-3 sm:gap-4 min-w-0">
                    <button type="button" id="leftNavToggleBtn" onclick="toggleNavSidebar()" aria-expanded="false" aria-controls="leftNavSidebar" title="Buka Menu Navigasi" class="px-3 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white shadow-sm transition-all flex items-center gap-2 cursor-pointer flex-shrink-0 group">
                        <span class="flex flex-col gap-[3px] w-3.5 items-start" aria-hidden="true">
                            <span class="w-3.5 h-[2px] rounded-full bg-white transition-all duration-200 group-hover:w-3"></span>
                            <span class="w-2.5 h-[2px] rounded-full bg-teal-100 transition-all duration-200 group-hover:w-3.5"></span>
                            <span class="w-3.5 h-[2px] rounded-full bg-white transition-all duration-200 group-hover:w-2.5"></span>
                        </span>
                        <span class="hidden sm:inline text-xs font-extrabold tracking-wide uppercase">Menu</span>
                    </button>

                    <a href="index.php" class="flex items-center space-x-2.5 group cursor-pointer select-none min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-white via-slate-50 to-teal-100 text-[#087F8A] flex items-center justify-center font-black shadow-lg shadow-teal-900/30 group-hover:scale-105 transition-transform flex-shrink-0">
                            <span class="text-xs font-black tracking-tight text-[#0D1C42]">AC</span>
                        </div>
                        <div class="leading-tight min-w-0">
                            <div class="flex items-center space-x-1.5">
                                <span class="font-extrabold text-xs sm:text-sm tracking-tight text-white whitespace-nowrap truncate"><?= $companyName ?></span>
                                <span class="text-[8px] px-1.5 py-0.5 rounded-full bg-white/20 text-white font-extrabold uppercase tracking-wider backdrop-blur-sm whitespace-nowrap hidden sm:inline-block">Advisory</span>
                            </div>
                            <p class="text-[9px] text-teal-100 font-semibold tracking-wider uppercase whitespace-nowrap hidden lg:block"><?= $companyTagline ?></p>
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
                        <span class="hidden lg:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white text-[#087F8A] text-[11px] font-extrabold shadow-xs whitespace-nowrap">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#0CA1AF]"></span>
                            <span><?= htmlspecialchars($curPageLabel) ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Kanan: Kontrol Operasional Ringkas -->
                <div class="flex items-center gap-2 flex-shrink-0">
                    <button type="button" onclick="confirmResetData()" title="Reset seluruh data kargo & dashboard ke 0" class="px-2.5 sm:px-3 py-1.5 rounded-xl bg-white/15 hover:bg-rose-900/50 text-white hover:text-rose-100 border border-white/25 hover:border-rose-400/40 text-xs font-bold shadow-sm transition-all flex items-center gap-1.5 whitespace-nowrap flex-shrink-0 cursor-pointer">
                        <i class="fa-solid fa-rotate-left text-amber-300 text-xs"></i>
                        <span class="hidden sm:inline">Reset Demo</span>
                    </button>
                </div>

            </div>
        </div>
    </header>

    <?php $showOperationalActions = true; include __DIR__ . '/nav_sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <main class="flex-grow">
