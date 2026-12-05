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

    <!-- Top Navigation Bar (Warna Sesuai Referensi Gambar Klien: InJourney Teal Gradient) -->
    <header class="sticky top-0 z-50 text-white shadow-xl transition-all duration-300 border-b border-white/20" style="background: linear-gradient(to right, #0CA1AF, #087F8A, #014D54) !important;">
        <div class="w-full max-w-[1700px] mx-auto px-3 sm:px-4 lg:px-6 xl:px-8">
            <div class="flex items-center justify-between h-16 gap-2">
                
                <!-- Logo & Brand (AC — PT Aerospace Consultant, matching footer design) -->
                <div class="flex items-center space-x-2.5 flex-shrink-0">
                    <a href="index.php" class="flex items-center space-x-2.5 group cursor-pointer select-none">
                        <div class="w-9 h-9 2xl:w-10 2xl:h-10 rounded-xl bg-white text-[#087F8A] flex items-center justify-center font-black shadow-lg shadow-teal-900/30 group-hover:scale-105 transition-transform border border-white/40 flex-shrink-0">
                            <span class="text-xs 2xl:text-sm font-black tracking-tight">AC</span>
                        </div>
                        <div class="leading-tight">
                            <div class="flex items-center space-x-1.5">
                                <span class="font-extrabold text-xs sm:text-sm 2xl:text-base tracking-tight text-white whitespace-nowrap"><?= $companyName ?></span>
                                <span class="text-[8px] 2xl:text-[9px] px-1.5 py-0.5 rounded-full bg-white/20 text-white font-extrabold uppercase tracking-wider border border-white/30 backdrop-blur-sm whitespace-nowrap hidden sm:inline-block">Advisory</span>
                            </div>
                            <p class="text-[9px] 2xl:text-[10px] text-teal-100 font-semibold tracking-wider uppercase whitespace-nowrap hidden 2xl:block"><?= $companyTagline ?></p>
                        </div>
                    </a>
                </div>

                <!-- Nav Menu Links (Rapih, 1 Baris Sejajar, Bebas Text-Wrap) -->
                <nav class="hidden xl:flex items-center gap-1 2xl:gap-1.5">
                    <a href="index.php" class="px-2.5 2xl:px-3 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'index.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                        <i class="fa-solid fa-compass text-xs <?= ($currentPage === 'index.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                        <span>Beranda</span>
                    </a>
                    <a href="dashboard.php" class="px-2.5 2xl:px-3 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'dashboard.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                        <i class="fa-solid fa-chart-pie text-xs <?= ($currentPage === 'dashboard.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                        <span><span class="hidden 2xl:inline">Dashboard </span>Eksekutif</span>
                    </a>
                    <!-- Simulasi 7-Tahap Dropdown (Alur Terpadu & 4 Dashboard Fitur Sistem) -->
                    <div class="relative group">
                        <a href="simulation.php" class="px-2 2xl:px-2.5 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'simulation.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                            <i class="fa-solid fa-microchip text-xs <?= ($currentPage === 'simulation.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                            <span>Simulasi 7-Tahap</span>
                            <span class="text-[8px] 2xl:text-[9px] px-1.5 py-0.2 rounded-full <?= ($currentPage === 'simulation.php') ? 'bg-teal-100 text-[#087F8A]' : 'bg-teal-400/25 text-teal-100 border border-teal-300/30' ?> font-bold hidden 2xl:inline-block">PoC</span>
                            <i class="fa-solid fa-chevron-down text-[8px] opacity-75 group-hover:rotate-180 transition-transform"></i>
                        </a>
                        <!-- Sub-menu Dropdown -->
                        <div class="absolute left-0 top-full pt-1.5 w-64 hidden group-hover:block z-50 animate-fadeIn">
                            <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-2 text-slate-700">
                                <a href="simulation.php?system=all" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-teal-50 text-[#087F8A] flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-arrows-split-up-and-left"></i></span>
                                    <div>
                                        <span class="block">Alur Terpadu 7-Tahap</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Visualisasi Master End-to-End</span>
                                    </div>
                                </a>
                                <div class="my-1 border-t border-gray-100"></div>
                                <a href="simulation.php?system=tms" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-truck"></i></span>
                                    <div>
                                        <span class="block font-bold">Dashboard TMS</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Tahap 1 &bull; Kedatangan Truk &amp; TAS</span>
                                    </div>
                                </a>
                                <a href="simulation.php?system=cms" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-laptop-code"></i></span>
                                    <div>
                                        <span class="block font-bold">Dashboard CMS</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Tahap 2-3 &bull; RFID &amp; e-AWB Matching</span>
                                    </div>
                                </a>
                                <a href="simulation.php?system=avsec" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-shield-halved"></i></span>
                                    <div>
                                        <span class="block font-bold">Dashboard AVSEC System</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Tahap 4 &bull; Dual-View X-Ray &amp; CSD</span>
                                    </div>
                                </a>
                                <a href="simulation.php?system=load_balance" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-scale-balanced"></i></span>
                                    <div>
                                        <span class="block font-bold">Load &amp; Balance System</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Tahap 5-6 &bull; Scale, HEA &amp; ULD</span>
                                    </div>
                                </a>
                                <a href="simulation.php?system=flight_dispatch" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-teal-50 hover:text-[#087F8A] transition-colors">
                                    <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center text-xs flex-shrink-0"><i class="fa-solid fa-plane-departure"></i></span>
                                    <div>
                                        <span class="block font-bold">Flight Dispatch, CEISA &amp; ERP</span>
                                        <span class="block text-[10px] text-slate-400 font-normal">Tahap 7 &bull; Loadsheet, CEISA &amp; Ramp</span>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                    <!-- Simulasi Live (Fitur Baru dari Tim) -->
                    <a href="simulation_live.php" class="px-2 2xl:px-2.5 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'simulation_live.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                        <i class="fa-solid fa-gamepad text-xs <?= ($currentPage === 'simulation_live.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                        <span>Simulasi Live</span>
                        <span class="text-[8px] 2xl:text-[9px] px-1.5 py-0.2 rounded-full <?= ($currentPage === 'simulation_live.php') ? 'bg-teal-100 text-[#087F8A]' : 'bg-amber-400/30 text-amber-200 border border-amber-300/40' ?> font-bold hidden 2xl:inline-block">Live 3D</span>
                    </a>
                    <a href="database_viewer.php" class="px-2.5 2xl:px-3 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'database_viewer.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                        <i class="fa-solid fa-database text-xs <?= ($currentPage === 'database_viewer.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                        <span>Database Live</span>
                    </a>
                    <a href="cargo_input.php" class="px-2.5 2xl:px-3 py-1.5 rounded-lg transition-all flex items-center gap-1.5 whitespace-nowrap text-xs 2xl:text-sm font-bold <?= ($currentPage === 'cargo_input.php') ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/85 hover:text-white hover:bg-white/15' ?>">
                        <i class="fa-solid fa-truck-ramp-box text-xs <?= ($currentPage === 'cargo_input.php') ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                        <span>Input Kargo</span>
                        <span class="text-[8px] 2xl:text-[9px] px-1.5 py-0.2 rounded-full <?= ($currentPage === 'cargo_input.php') ? 'bg-teal-100 text-[#087F8A]' : 'bg-teal-400/25 text-teal-100 border border-teal-300/30' ?> font-bold hidden 2xl:inline-block">Simulasi</span>
                    </a>
                </nav>

                <!-- Action & Operational Controls -->
                <div class="flex items-center gap-1.5 2xl:gap-2.5 flex-shrink-0">
                    <?php
                        $activeDbCfgHeader = Database::getActiveConfig();
                        $isOnlineDbHeader = ($activeDbCfgHeader['mode'] === 'online') || isOnlineWebHost();
                        $isRemoteDbHeader = (!$isOnlineDbHeader && $activeDbCfgHeader['mode'] === 'remote');
                        $lanIpHeader = $isOnlineDbHeader ? ($_SERVER['HTTP_HOST'] ?? 'Cloud') : getServerLanIp();
                        $navBtnStyle = $isOnlineDbHeader
                            ? 'bg-emerald-400/25 border-emerald-300/60 text-emerald-100'
                            : ($isRemoteDbHeader ? 'bg-amber-400/25 border-amber-300/60 text-amber-100' : 'bg-white/15 border-white/25 text-white');
                        $navBtnIcon = $isOnlineDbHeader
                            ? 'fa-solid fa-cloud text-emerald-300'
                            : ('fa-solid fa-network-wired ' . ($isRemoteDbHeader ? 'text-amber-300' : 'text-emerald-300'));
                        $navBtnLabel = $isOnlineDbHeader
                            ? 'Cloud Live'
                            : ($isRemoteDbHeader ? ('Hub: ' . htmlspecialchars($activeDbCfgHeader['host'])) : ('LAN Sync (' . htmlspecialchars($lanIpHeader) . ')'));
                    ?>
                    <button type="button" onclick="openMultiDeviceSyncModal()" id="multiDeviceSyncNavBtn" title="Sinkronisasi Multi-Laptop (Database Live Terpusat): <?= htmlspecialchars($lanIpHeader) ?>" class="px-2.5 py-1.5 rounded-lg <?= $navBtnStyle ?> hover:bg-white/25 border text-xs font-bold shadow-sm transition-all flex items-center gap-1.5 whitespace-nowrap flex-shrink-0 cursor-pointer">
                        <i class="<?= $navBtnIcon ?> text-xs"></i>
                        <span class="hidden 2xl:inline"><?= $navBtnLabel ?></span>
                    </button>
                    <div class="hidden lg:flex items-center space-x-1.5 text-xs bg-white/15 backdrop-blur-md px-2.5 py-1.5 rounded-lg border border-white/25 text-white shadow-sm whitespace-nowrap flex-shrink-0">
                        <span class="w-2 h-2 rounded-full bg-emerald-300 animate-pulse flex-shrink-0"></span>
                        <span class="font-bold text-white max-w-[105px] xl:max-w-[130px] 2xl:max-w-none truncate" title="<?= htmlspecialchars($user['full_name']) ?>"><?= htmlspecialchars($user['full_name']) ?></span>
                        <span class="text-[8px] 2xl:text-[9px] px-1.5 py-0.5 rounded bg-white text-[#087F8A] uppercase font-black tracking-wider flex-shrink-0"><?= htmlspecialchars($user['role']) ?></span>
                    </div>
                    <button onclick="confirmResetData()" title="Reset data simulasi ke awal demo" class="px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-rose-900/50 text-white hover:text-rose-100 border border-white/25 hover:border-rose-400/40 text-xs font-bold shadow-sm transition-all flex items-center gap-1.5 whitespace-nowrap flex-shrink-0">
                        <i class="fa-solid fa-rotate-left text-amber-300 text-xs"></i>
                        <span class="hidden 2xl:inline">Reset Demo</span>
                    </button>

                    <!-- Mobile Menu Hamburger Button -->
                    <button id="mobile-nav-toggle" class="xl:hidden p-2 text-white hover:text-teal-200 focus:outline-none" aria-label="Toggle Mobile Menu">
                        <i class="fa-solid fa-bars text-lg"></i>
                    </button>
                </div>

            </div>
        </div>
    </header>

    <!-- Mobile Navigation Drawer Overlay (InJourney Teal Gradient) -->
    <div id="mobile-nav-drawer" class="fixed inset-0 z-40 flex flex-col justify-between px-6 py-20 text-white transform -translate-y-full transition-transform duration-300 xl:hidden shadow-2xl border-b border-white/20" style="background: linear-gradient(to right, #0CA1AF, #087F8A, #014D54) !important;">
        <div class="flex flex-col space-y-4 text-base font-bold text-center">
            <a href="index.php" class="py-2.5 rounded-xl <?= ($currentPage === 'index.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Beranda</a>
            <a href="dashboard.php" class="py-2.5 rounded-xl <?= ($currentPage === 'dashboard.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Dashboard Eksekutif</a>
            <div>
                <a href="simulation.php?system=all" class="block py-2 rounded-xl <?= ($currentPage === 'simulation.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Simulasi 7-Tahap (Alur Terpadu)</a>
                <div class="grid grid-cols-2 gap-1.5 mt-2 px-1 text-xs">
                    <a href="simulation.php?system=tms" class="py-1.5 px-2 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center gap-1"><i class="fa-solid fa-truck text-[10px]"></i> TMS</a>
                    <a href="simulation.php?system=cms" class="py-1.5 px-2 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center gap-1"><i class="fa-solid fa-laptop-code text-[10px]"></i> CMS</a>
                    <a href="simulation.php?system=avsec" class="py-1.5 px-2 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center gap-1"><i class="fa-solid fa-shield-halved text-[10px]"></i> AVSEC</a>
                    <a href="simulation.php?system=load_balance" class="py-1.5 px-2 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center gap-1"><i class="fa-solid fa-scale-balanced text-[10px]"></i> Load &amp; Balance</a>
                    <a href="simulation.php?system=flight_dispatch" class="col-span-2 py-1.5 px-2 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center gap-1"><i class="fa-solid fa-plane-departure text-[10px]"></i> Flight Dispatch, CEISA &amp; ERP</a>
                </div>
            </div>
            <a href="simulation_live.php" class="py-2.5 rounded-xl <?= ($currentPage === 'simulation_live.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Simulasi Live (Input &amp; 3D)</a>
            <a href="database_viewer.php" class="py-2.5 rounded-xl <?= ($currentPage === 'database_viewer.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Database Live</a>
            <a href="cargo_input.php" class="py-2.5 rounded-xl <?= ($currentPage === 'cargo_input.php') ? 'bg-white text-[#087F8A]' : 'text-white hover:bg-white/15' ?>">Input Kargo (Simulasi 3D)</a>
        </div>
        <div class="text-center text-xs text-white/80 space-y-1">
            <p class="font-bold text-white"><?= $companyName ?> &bull; <?= $companyTagline ?></p>
            <p>Treasury Tower SCBD &bull; InJourney Airports Design System</p>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const toggleBtn = document.getElementById('mobile-nav-toggle');
            const drawer = document.getElementById('mobile-nav-drawer');
            if (toggleBtn && drawer) {
                toggleBtn.addEventListener('click', () => {
                    drawer.classList.toggle('-translate-y-full');
                });
            }
        });
    </script>

    <!-- Main Content Wrapper -->
    <main class="flex-grow">
