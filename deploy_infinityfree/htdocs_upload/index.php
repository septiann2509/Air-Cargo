<?php
// index.php — Homepage 100% InJourney Airports Architecture dengan Video Latar Jelas
require_once __DIR__ . '/config/database.php';
$user = getCurrentUser();
$currentPage = basename($_SERVER['PHP_SELF']);

// Profil Perusahaan Konsultan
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
    <title><?= $companyName ?> — <?= $companyTagline ?> | InJourney Airports Ecosystem</title>
    <meta name="description" content="<?= $companyName ?> adalah firma konsultan teknologi logistik yang merekomendasikan arsitektur sistem digital dan integrasi multimoda Air Cargo & Intermodal Terminal Bandara.">
    <link rel="shortcut icon" type="image/x-icon" href="https://injourneyairports.id/kawung.ico">

    <!-- Barlow Font — Sama persis dengan InJourney Airports -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Barlow"', 'sans-serif'],
                    },
                    colors: {
                        injourney: {
                            teal: '#1E4E79',
                            darkteal: '#0F2942',
                            deepcyan: '#0F2942',
                            cyanbtn: '#2B6CB0',
                            navy: '#0F2942',
                            dark: '#334155',
                            light: '#F2FAFF'
                        },
                        aero: {
                            sky: '#A1D0F7',
                            cerulean: '#2B6CB0',
                            azure: '#1E4E79',
                            royal: '#0F2942',
                            cobalt: '#0F2942',
                            navy: '#0F2942',
                            ice: '#ECF8FF',
                            mist: '#F4FBFF'
                        }
                    }
                }
            }
        }
    </script>

    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        /* Aero Blue & White Gradient Custom CSS */
        body {
            font-family: 'Barlow', sans-serif;
            color: #334155;
            background: #ffffff;
            overflow-x: hidden;
        }

        /* Link underline animation */
        .link-underline {
            border-bottom-width: 0;
            background-image: linear-gradient(transparent, transparent), linear-gradient(#fff, #fff);
            background-size: 0 2px;
            background-position: 0 100%;
            background-repeat: no-repeat;
            transition: background-size .4s ease-in-out;
        }
        .link-underline-black {
            background-image: linear-gradient(transparent, transparent), linear-gradient(#0F2942, #0F2942);
        }
        .link-underline-teal, .link-underline-blue {
            background-image: linear-gradient(transparent, transparent), linear-gradient(#1E4E79, #A1D0F7);
        }
        .link-underline:hover {
            background-size: 100% 2px;
            background-position: 0 100%;
        }

        /* Pastel 4-Color Multi-Stop Gradients (#A1D0F7 -> #BAE9F4 -> #F7F7ED -> #FFDCA9) */
        .bg-injourney-gradient {
            background: linear-gradient(110deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 74%, #FFDCA9 100%);
        }
        .bg-footer-gradient {
            background: linear-gradient(125deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 72%, #FFDCA9 100%);
        }
        .bg-sexy-blue-mesh {
            background-color: #BAE9F4;
            background-image:
                radial-gradient(circle at 10% 10%, rgba(161, 208, 247, 0.95) 0%, transparent 55%),
                radial-gradient(circle at 90% 12%, rgba(186, 233, 244, 0.95) 0%, transparent 55%),
                radial-gradient(circle at 12% 90%, rgba(255, 220, 169, 0.96) 0%, transparent 58%),
                radial-gradient(circle at 90% 88%, rgba(186, 233, 244, 0.95) 0%, transparent 55%),
                radial-gradient(circle at 50% 50%, rgba(247, 247, 237, 0.85) 0%, transparent 65%),
                linear-gradient(135deg, #A1D0F7 0%, #BAE9F4 42%, #F7F7ED 74%, #FFDCA9 100%);
        }
        .aero-text-gradient {
            background: linear-gradient(125deg, #0F2942 0%, #1E4E79 50%, #2B6CB0 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        /* High clarity hero text shadow */
        .hero-title-shadow {
            text-shadow: 0 3px 16px rgba(6, 19, 44, 0.92), 0 1px 4px rgba(0, 0, 0, 0.95);
        }
        .hero-desc-shadow {
            text-shadow: 0 2px 10px rgba(6, 19, 44, 0.92), 0 1px 3px rgba(0, 0, 0, 0.95);
        }

        /* Video styling */
        video {
            object-fit: cover;
        }
    </style>
</head>
<body class="selection:bg-[#1E4E79] selection:text-white">

<!-- ═══════════════════════════════════════════════════════════════════════════
     HEADER & NAVBAR (Menyatu Sempurna & Terang Mengikuti Video Beranda)
     ═══════════════════════════════════════════════════════════════════════════ -->
<header id="main-header" class="fixed top-0 left-0 right-0 z-50 px-4 sm:px-6 lg:px-16 2xl:px-32 pt-3.5 sm:pt-5 lg:pt-6 pb-3 text-white transition-all duration-300" style="background: linear-gradient(to bottom, rgba(6, 19, 44, 0.45) 0%, rgba(10, 30, 70, 0.14) 65%, transparent 100%);">
    <div class="max-w-7xl mx-auto flex items-center justify-between gap-4">

        <!-- Kiri: Menu Strip-3 + Logo & Brand -->
        <div id="header-brand-dock" class="inline-flex items-center gap-3 sm:gap-4 max-w-full min-w-0">
            <button type="button" id="leftNavToggleBtn" onclick="toggleNavSidebar()" aria-expanded="false" aria-controls="leftNavSidebar" title="Buka Menu Navigasi" class="px-3 sm:px-3.5 py-2 sm:py-2.5 rounded-xl bg-gradient-to-br from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 shadow-lg shadow-blue-950/35 transition-all duration-200 flex items-center gap-2.5 cursor-pointer flex-shrink-0 group">
                <span class="flex flex-col gap-[3.5px] w-4 items-start" aria-hidden="true">
                    <span class="w-4 h-[2px] rounded-full bg-white transition-all duration-200 group-hover:w-3.5"></span>
                    <span class="w-3 h-[2px] rounded-full bg-[#0F2942] transition-all duration-200 group-hover:w-4"></span>
                    <span class="w-4 h-[2px] rounded-full bg-white transition-all duration-200 group-hover:w-3"></span>
                </span>
                <span class="hidden sm:inline text-xs font-extrabold tracking-wide uppercase">Menu</span>
            </button>

            <a href="./" class="flex items-center gap-2.5 sm:gap-3 cursor-pointer select-none group min-w-0">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-gradient-to-br from-white via-sky-50 to-blue-200 text-[#0F2942] flex items-center justify-center font-black shadow-lg shadow-blue-950/30 ring-1 ring-white/60 group-hover:scale-105 transition-transform flex-shrink-0">
                    <span class="text-xs sm:text-sm font-black tracking-tight text-[#0F2942]">AC</span>
                </div>
                <div class="leading-tight min-w-0">
                    <div class="flex items-center gap-2">
                        <span id="brand-title" class="font-extrabold text-xs sm:text-sm lg:text-[15px] block tracking-tight text-white whitespace-nowrap truncate hero-desc-shadow">
                            <?= $companyName ?>
                        </span>
                    </div>
                    <span id="brand-subtitle" class="text-[9px] sm:text-[10px] uppercase tracking-[0.16em] font-semibold block text-sky-100/90 whitespace-nowrap hidden md:block mt-0.5 hero-desc-shadow">
                        <?= $companyTagline ?>
                    </span>
                </div>
            </a>
        </div>

    </div>
</header>

<?php $showOperationalActions = false; include __DIR__ . '/includes/nav_sidebar.php'; ?>


<!-- ═══════════════════════════════════════════════════════════════════════════
     HERO SECTION DENGAN VIDEO LOKAL TERANG & JELAS TERLIHAT
     - Video diputar langsung dari file lokal: assets/video/injourney_hero.mp4
     - Full viewport dari koordinat paling atas menyatu dengan navbar
     - Overlay tipis transparan agar video terlihat jernih
     - Signature curved cutout InJourney tetap ada di sudut kanan bawah
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="relative min-h-[100svh] flex items-center overflow-hidden bg-[#A1D0F7] select-none">
    
    <!-- Background Video Lokal -->
    <div class="absolute inset-0 w-full h-full z-0">
        <!-- Overlay ringan bernuansa pastel agar video bandara tampak cerah, terang & teks tetap tajam di HP -->
        <div class="absolute inset-0 bg-gradient-to-b from-[#0F2942]/45 via-[#0F2942]/25 to-[#0F2942]/40 sm:bg-gradient-to-r sm:from-[#0F2942]/28 sm:via-[#A1D0F7]/10 sm:to-transparent z-10 pointer-events-none"></div>
        <div class="absolute inset-x-0 bottom-0 h-28 bg-gradient-to-t from-[#BAE9F4]/20 to-transparent z-10 pointer-events-none"></div>
        
        <video id="hero-video" class="object-cover w-full h-full" style="filter: brightness(1.88) contrast(1.08) saturate(1.16);" width="100%" loop autoplay muted playsinline preload="auto">
<?php if (file_exists(__DIR__ . '/assets/video/injourney_hero.mp4')): ?>
            <source src="assets/video/injourney_hero.mp4" type="video/mp4">
<?php endif; ?>
            <source src="https://cdn.jsdelivr.net/gh/septiann2509/Air-Cargo@main/assets/video/injourney_hero.mp4" type="video/mp4">
        </video>
    </div>

    <!-- Hero Content Overlay -->
    <div class="relative py-24 sm:py-28 px-4 sm:px-6 lg:px-16 2xl:px-32 w-full z-20">
        <div class="max-w-7xl mx-auto w-full">
            <div class="flex flex-col space-y-4 sm:space-y-5 lg:space-y-6 items-start justify-start max-w-5xl">
            
            <!-- Category Tagline -->
            <div class="inline-flex items-center gap-2 px-3 sm:px-4 py-1.5 rounded-full bg-[#0F2942]/45 sm:bg-[#0F2942]/35 border border-[#BAE9F4]/70 text-[#F7F7ED] text-[10.5px] sm:text-xs 2xl:text-sm font-bold tracking-wider uppercase backdrop-blur-md shadow-lg">
                <i class="fa-solid fa-plane-departure text-xs text-[#FFDCA9]"></i>
                <span>Laporan Konsultansi Teknologi Logistik Bandara</span>
            </div>

            <!-- Big Main Headline -->
            <h1 class="text-3xl font-extrabold text-white sm:text-5xl lg:text-[54px] 2xl:text-7xl leading-tight lg:leading-[1.1] tracking-tight hero-title-shadow">
                Transformasi Digital <span class="bg-gradient-to-r from-[#BAE9F4] via-[#F7F7ED] to-[#FFDCA9] bg-clip-text text-transparent" style="text-shadow: none; filter: drop-shadow(0 3px 12px rgba(6, 19, 44, 0.9));">Air Cargo</span> &amp; Intermodal Terminal
            </h1>

            <p class="text-white/95 text-sm sm:text-base lg:text-lg 2xl:text-2xl font-normal max-w-3xl leading-relaxed hero-desc-shadow">
                Rekomendasi arsitektur 4-layer IT logistik terpadu, standardisasi serial data GS1 SSCC 18-digit, dan simulasi otomasi alur fisik-digital kargo udara dari gerbang darat hingga pesawat.
            </p>

            <!-- Actions -->
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-3 sm:gap-4 lg:gap-6 pt-1 w-full sm:w-auto">
                <a href="simulation" class="w-full sm:w-auto justify-center px-5 py-3 sm:px-6 sm:py-3.5 lg:px-8 lg:py-4 rounded-full bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] font-extrabold text-xs sm:text-sm lg:text-base shadow-2xl shadow-[#0F2942]/30 transition-all transform hover:-translate-y-0.5 flex items-center gap-2.5 sm:gap-3 border border-white/80">
                    <i class="fa-solid fa-play text-xs sm:text-sm"></i>
                    <span>Uji Coba Simulasi 7-Tahap PoC</span>
                </a>
                
                <a href="dashboard" class="w-full sm:w-auto justify-center px-5 py-3 sm:px-6 sm:py-3.5 lg:px-8 lg:py-4 rounded-full bg-[#0F2942]/45 sm:bg-[#0F2942]/35 hover:bg-[#0F2942]/55 border-2 border-white/80 text-white font-semibold text-xs sm:text-sm lg:text-base backdrop-blur-md transition-all flex items-center gap-2 shadow-lg">
                    <i class="fa-solid fa-chart-pie text-xs sm:text-sm text-[#BAE9F4]"></i>
                    <span>Buka Dashboard Eksekutif</span>
                </a>
            </div>

            </div>
        </div>
    </div>

</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 1: TENTANG KAMI / PROFIL (100% PERSIS INJOURNEY "SHORT PROFILE")
     - Memakai motif sudut hijau (pattern-green-BTZ3yksm.png)
     - Logo + Headline profil + Pill button "Profil Kami"
     - 2 Kolom teks justified yang rapi dan elegan
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="relative pt-10 sm:pt-12 lg:pt-20 pb-12 sm:pb-16 px-4 sm:px-6 lg:px-16 2xl:px-32 bg-gradient-to-b from-[#F7F7ED] via-white to-[#F7F7ED]/60 overflow-hidden">
    
    <!-- Top-Right Blue Gradient Kawung Pattern Asset -->
    <img src="assets/img/injourney/pattern-blue-gradient.svg" alt="Aero Blue Pattern" class="absolute top-0 right-0 w-48 xl:w-80 pointer-events-none opacity-90 select-none">

    <div class="max-w-7xl mx-auto space-y-8 lg:space-y-12 relative z-10">
        
        <!-- Header Row: Emblem + Tagline + Button -->
        <div class="flex flex-col lg:flex-row justify-between items-center lg:items-start gap-6 border-b border-[#A1D0F7]/75 pb-8">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] flex items-center justify-center text-white text-xl font-bold shadow-lg shadow-blue-500/25">
                    <?= $companyShort ?>
                </div>
                <div>
                    <h3 class="font-extrabold text-xl lg:text-2xl text-[#0F2942]">Profil Konsultan</h3>
                    <p class="text-xs text-[#1E4E79] font-semibold tracking-wider uppercase">Firma Penasihat Teknologi Logistik Bandara</p>
                </div>
            </div>

            <!-- Big Centered Tagline -->
            <div class="text-xl lg:text-2xl xl:text-3xl font-bold text-center lg:text-left text-[#0F2942] max-w-xl">
                Solusi Arsitektur Sistem Kargo Udara Kelas Dunia untuk Klien Pengelola Bandara
            </div>

            <!-- Aero Blue Gradient Pill Button -->
            <a href="dashboard" class="hidden xl:inline-flex items-center gap-2 px-6 py-2.5 border-2 border-[#1E4E79] text-[#1E4E79] hover:bg-gradient-to-r hover:from-[#1E4E79] hover:to-[#2B6CB0] hover:text-white hover:border-transparent rounded-full font-bold text-sm transition-all duration-300 transform hover:-translate-y-0.5 shadow-sm hover:shadow-lg hover:shadow-blue-500/25">
                <span>Eksplor Dashboard Eksekutif</span>
                <i class="fa-solid fa-arrow-right text-xs"></i>
            </a>
        </div>

        <!-- 2-Column: Deskripsi di Kiri & Foto di Sebelah Kanan -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
            
            <!-- Left Column: Deskripsi Profil & Keahlian (7 Cols) -->
            <div class="lg:col-span-7 space-y-5 text-left sm:text-justify text-base lg:text-lg text-slate-700 leading-relaxed">
                <p>
                    <strong class="text-[#0F2942] font-semibold"><?= $companyName ?></strong> adalah firma konsultan teknologi logistik independen yang dibentuk untuk memberikan arahan strategis dan perancangan arsitektur sistem informasi kepada pengelola terminal kargo bandara serta entitas multimoda. Kami memposisikan diri secara tegas sebagai <span class="font-semibold text-[#1E4E79]">penasihat teknis (advisory team)</span> yang merumuskan rekomendasi komprehensif, bukan sebagai vendor pelaksana perangkat keras semata.
                </p>
                <p class="text-sm lg:text-base text-slate-600">
                    Untuk menjawab tantangan tingginya <em>dwell time</em> dan fragmentasi sistem, kami merekomendasikan integrasi standardisasi internasional <span class="font-semibold text-[#0F2942]">GS1 Serial Shipping Container Code (SSCC 18-Digit)</span> sebagai pengenal tunggal palet kargo, sensor otomatis RFID UHF, timbangan cerdas OIML R76, dan screening AVSEC Dual-View yang terkoneksi langsung ke Cargo Security Declaration (CSD).
                </p>
                <div class="pt-2 flex flex-wrap items-center gap-3">
                    <span class="px-3.5 py-1.5 rounded-full bg-gradient-to-r from-[#BAE9F4]/45 via-[#F7F7ED] to-[#FFDCA9]/45 text-[#0F2942] border border-[#A1D0F7] text-xs font-bold inline-flex items-center gap-1.5 shadow-xs">
                        <i class="fa-solid fa-certificate text-[11px] text-[#2B6CB0]"></i> IATA Strategic Advisory
                    </span>
                    <span class="px-3.5 py-1.5 rounded-full bg-gradient-to-r from-[#BAE9F4]/45 via-[#F7F7ED] to-[#FFDCA9]/45 text-[#0F2942] border border-[#A1D0F7] text-xs font-bold inline-flex items-center gap-1.5 shadow-xs">
                        <i class="fa-solid fa-barcode text-[11px] text-[#2B6CB0]"></i> GS1 Solution Partner
                    </span>
                    <a href="simulation" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-gradient-to-r from-[#1E4E79] via-[#1E4E79] to-[#2B6CB0] hover:from-[#0F2942] hover:to-[#A1D0F7] text-white text-xs font-bold shadow-md shadow-blue-500/25 transition-all transform hover:-translate-y-0.5">
                        <span>Uji Coba Simulasi 7-Tahap</span>
                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                </div>
            </div>

            <!-- Right Column: Foto di Sebelah Kanan (5 Cols) -->
            <div class="lg:col-span-5 relative">
                <div class="relative rounded-3xl overflow-hidden shadow-2xl shadow-blue-950/15 border-4 border-white group ring-1 ring-blue-100">
                    <img src="assets/img/company_profile.jpg" alt="PT Aerospace Consultant Operations" class="w-full h-80 lg:h-96 object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F2942]/85 via-[#0F2942]/20 to-transparent"></div>
                    
                    <!-- Floating Overlay Card -->
                    <div class="absolute bottom-5 left-5 right-5 p-4 rounded-2xl bg-gradient-to-br from-white/95 to-blue-50/95 backdrop-blur-md border border-white/80 shadow-xl">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-[10px] text-[#1E4E79] font-bold uppercase tracking-wider block">Air Cargo Infrastructure Advisory</span>
                                <h4 class="text-sm font-extrabold text-[#0F2942]">PT Aerospace Consultant</h4>
                                <span class="text-[10.5px] text-slate-500 block mt-0.5">Automated Air Freight Terminal Integration</span>
                            </div>
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-[#1E4E79] via-[#1E4E79] to-[#2B6CB0] text-white flex items-center justify-center font-bold text-xs shadow-md shadow-blue-500/30">
                                AC
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 2: FAKTA & CAPAIAN METRIK (GRADASI BIRU AEROSPACE)
     ═══════════════════════════════════════════════════════════════════════════ -->
<section style="background-color: #BAE9F4; background-image: radial-gradient(circle at 10% 10%, rgba(161,208,247,0.95) 0%, transparent 55%), radial-gradient(circle at 90% 12%, rgba(186,233,244,0.95) 0%, transparent 55%), radial-gradient(circle at 12% 90%, rgba(255,220,169,0.96) 0%, transparent 58%), radial-gradient(circle at 50% 50%, rgba(247,247,237,0.85) 0%, transparent 65%), linear-gradient(135deg, #A1D0F7 0%, #BAE9F4 42%, #F7F7ED 74%, #FFDCA9 100%);" class="text-[#0F2942] py-12 sm:py-14 lg:py-20 px-4 sm:px-6 lg:px-16 2xl:px-32 relative overflow-hidden select-none">
    <!-- Subtle Sky Glow Orbs -->
    <div class="pointer-events-none absolute -top-24 right-10 w-80 h-80 rounded-full bg-sky-400/20 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-24 left-10 w-80 h-80 rounded-full bg-white/10 blur-3xl"></div>

    <div class="max-w-7xl mx-auto space-y-12 relative z-10">
        
        <!-- Header Text -->
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6 border-b border-[#0F2942]/15 pb-8">
            <div class="space-y-2">
                <span class="text-xs uppercase font-extrabold tracking-widest text-[#1E4E79]">Fakta Kinerja &bull; Target SLA</span>
                <h2 class="text-3xl lg:text-4xl 2xl:text-5xl font-bold">Tolok Ukur Efisiensi Operasional</h2>
            </div>
            <p class="text-[#0F2942]/80 text-sm lg:text-base max-w-md text-left sm:text-justify font-medium">
                Hasil analisis kami menetapkan target penurunan waktu tunggu dan tingkat akurasi tinggi melalui penerapan otomasi sensing AIDC dan validasi REST API.
            </p>
        </div>

        <!-- 3 Metrics Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 lg:gap-12 text-center lg:text-left">
            
            <!-- Metric 1: Users Icon -->
            <div class="flex flex-col lg:flex-row items-center gap-6 p-6 rounded-2xl bg-white/70 backdrop-blur-md border border-white hover:bg-white/90 transition-all shadow-lg shadow-[#1E4E79]/10">
                <div class="p-3 rounded-2xl bg-[#0F2942] shadow-md flex-shrink-0"><img src="assets/img/injourney/users-icon-C6U03lPH.svg" alt="Users Icon" class="h-12 lg:h-14"></div>
                <div class="space-y-1 text-center lg:text-left">
                    <div class="flex items-baseline justify-center lg:justify-start gap-1 font-extrabold">
                        <span class="text-4xl 2xl:text-5xl tracking-tight">154+</span>
                        <span class="text-xl 2xl:text-2xl text-[#1E4E79]">Mitra</span>
                    </div>
                    <span class="text-xs lg:text-sm font-semibold text-[#0F2942] block uppercase tracking-wider">Operator Logistik &amp; Maskapai</span>
                    <span class="text-xs text-[#1E4E79]/90 block font-medium">Terhubung e-AWB IATA &amp; TAS</span>
                </div>
            </div>

            <!-- Metric 2: Plane Icon -->
            <div class="flex flex-col lg:flex-row items-center gap-6 p-6 rounded-2xl bg-white/70 backdrop-blur-md border border-white hover:bg-white/90 transition-all shadow-lg shadow-[#1E4E79]/10">
                <div class="p-3 rounded-2xl bg-[#0F2942] shadow-md flex-shrink-0"><img src="assets/img/injourney/plane-icon-DqGVdr9T.svg" alt="Plane Icon" class="h-12 lg:h-14"></div>
                <div class="space-y-1 text-center lg:text-left">
                    <div class="flex items-baseline justify-center lg:justify-start gap-1 font-extrabold">
                        <span class="text-4xl 2xl:text-5xl tracking-tight">1,2 Juta</span>
                    </div>
                    <span class="text-xs lg:text-sm font-semibold text-[#0F2942] block uppercase tracking-wider">Pergerakan Kargo Udara</span>
                    <span class="text-xs text-[#1E4E79]/90 block font-medium">Pertukaran Data Real-Time per Tahun</span>
                </div>
            </div>

            <!-- Metric 3: Box Icon -->
            <div class="flex flex-col lg:flex-row items-center gap-6 p-6 rounded-2xl bg-white/70 backdrop-blur-md border border-white hover:bg-white/90 transition-all shadow-lg shadow-[#1E4E79]/10">
                <div class="p-3 rounded-2xl bg-[#0F2942] shadow-md flex-shrink-0"><img src="assets/img/injourney/box-icon-kyphuuRe.svg" alt="Box Icon" class="h-12 lg:h-14"></div>
                <div class="space-y-1 text-center lg:text-left">
                    <div class="flex items-baseline justify-center lg:justify-start gap-1 font-extrabold">
                        <span class="text-4xl 2xl:text-5xl tracking-tight">1.295.162</span>
                    </div>
                    <span class="text-xs lg:text-sm font-semibold text-[#0F2942] block uppercase tracking-wider">Ton Kargo Termonitor</span>
                    <span class="text-xs text-[#1E4E79]/90 block font-medium">Dukungan GS1 SSCC Berstandar Internasional</span>
                </div>
            </div>

        </div>

        <!-- Secondary SLA KPI Badges -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 sm:gap-4 pt-6 border-t border-[#0F2942]/15 text-center">
            <div class="p-3 rounded-xl bg-white/60 border border-white shadow-xs">
                <span class="text-xl sm:text-2xl lg:text-3xl font-black text-[#0F2942] block">&minus;81%</span>
                <span class="text-[11px] sm:text-xs text-[#1E4E79] uppercase tracking-wider font-semibold">Penurunan Dwell Time</span>
            </div>
            <div class="p-3 rounded-xl bg-white/60 border border-white shadow-xs">
                <span class="text-xl sm:text-2xl lg:text-3xl font-black text-[#0F2942] block">99.8%</span>
                <span class="text-[11px] sm:text-xs text-[#1E4E79] uppercase tracking-wider font-semibold">Akurasi Pembacaan AIDC</span>
            </div>
            <div class="p-3 rounded-xl bg-white/60 border border-white shadow-xs">
                <span class="text-xl sm:text-2xl lg:text-3xl font-black text-[#1E4E79] block">&lt; 45 Mnt</span>
                <span class="text-[11px] sm:text-xs text-[#1E4E79] uppercase tracking-wider font-semibold">Turnaround Kargo</span>
            </div>
            <div class="p-3 rounded-xl bg-white/60 border border-white shadow-xs">
                <span class="text-xl sm:text-2xl lg:text-3xl font-black text-[#0F2942] block">100% CSD</span>
                <span class="text-[11px] sm:text-xs text-[#1E4E79] uppercase tracking-wider font-semibold">Kepatuhan Regulasi ICAO</span>
            </div>
        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 3: LAYANAN & BISNIS KONSULTANSI (GRADASI PUTIH KE BIRU MUDA)
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="py-12 sm:py-16 lg:py-24 px-4 sm:px-6 lg:px-16 2xl:px-32 bg-gradient-to-b from-white via-[#F7F7ED]/65 to-white">
    <div class="max-w-7xl mx-auto space-y-10 sm:space-y-12">
        
        <!-- Header -->
        <div class="flex flex-col-reverse lg:flex-row justify-between items-start gap-6 sm:gap-8 border-b border-[#A1D0F7]/75 pb-6 sm:pb-8">
            <div class="text-slate-600 text-sm sm:text-base lg:text-lg max-w-2xl text-left sm:text-justify leading-relaxed">
                Kami menyediakan enam pilar konsultansi terpadu untuk merancang transformasi terminal kargo bandara menuju era otomasi penuh, memastikan kesinambungan antara aspek legal, keamanan aviasi, dan efisiensi waktu operasional.
            </div>
            <h2 class="text-2xl sm:text-3xl lg:text-5xl font-extrabold text-[#0F2942] tracking-tight text-left lg:text-right flex-shrink-0">
                Pilar Rekomendasi<br><span class="bg-gradient-to-r from-[#1E4E79] via-[#1E4E79] to-[#2B6CB0] bg-clip-text text-transparent">Sistem Kargo</span>
            </h2>
        </div>

        <!-- Grid 6 Layanan / Bisnis Konsultansi -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-8">
            
            <!-- Item 1: Airport Cargo Terminal -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-warehouse"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Terminal Kargo Bandara</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Perancangan alur kargo inbound dan outbound, pengelolaan zonasi gudang domestik dan internasional, serta integrasi platform Cargo Management System (CMS) berstandar IATA e-AWB.
                </p>
                <a href="dashboard" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Lihat Dashboard Terminal</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

            <!-- Item 2: Intermodal Connectivity -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-truck-ramp-box"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Konektivitas Intermodal</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Penyelarasan sistem transportasi darat (TMS) armada truk dengan Truck Appointment System (TAS) gerbang bandara, memastikan waktu tiba terjadwal dan bebas antrean panjang.
                </p>
                <a href="simulation" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Simulasikan Gerbang Truk</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

            <!-- Item 3: AVSEC Screening -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Keamanan AVSEC Dual-View</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Rekomendasi mesin X-Ray dual-view berkemampuan identifikasi barang berbahaya (Dangerous Goods) dan penerbitan otomatis Cargo Security Declaration (CSD) sesuai mandat ICAO.
                </p>
                <a href="simulation" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Protokol CSD &bull; Cleared / Suspect</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

            <!-- Item 4: Smart ULD Weighing -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-scale-balanced"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Penimbangan ULD Presisi</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Sistem timbangan digital kapasitas 15 Ton dengan sertifikasi OIML R76, menghubungkan data berat kotor dan tara secara real-time ke modul Weight and Balance penerbangan.
                </p>
                <a href="database_viewer" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Lihat Rekor Timbangan Live</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

            <!-- Item 5: GS1 SSCC Serialization -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-qrcode"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Standardisasi GS1 SSCC</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Implementasi barcode 18-digit Serial Shipping Container Code (AI 00) dan Global Trade Item Number (GTIN) guna meniadakan duplikasi data dan human error pelabelan.
                </p>
                <a href="database_viewer" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Lihat Data Serial GS1 Live</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

            <!-- Item 6: Executive Advisory & ROI -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 hover:border-blue-400/80 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all duration-300 space-y-4 group relative overflow-hidden">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#A1D0F7]/40 via-[#BAE9F4]/40 to-[#FFDCA9]/40 text-[#0F2942] group-hover:from-[#A1D0F7] group-hover:via-[#BAE9F4] group-hover:to-[#FFDCA9] flex items-center justify-center text-xl transition-all shadow-xs">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
                <h3 class="font-bold text-xl text-[#0F2942]">Kajian Kelayakan &amp; ROI</h3>
                <p class="text-sm text-slate-600 text-left sm:text-justify leading-relaxed">
                    Analisis Return on Investment (ROI), pemetaan risiko implementasi bertahap (Phased Rollout), serta strategi manajemen perubahan bagi operator lapangan dan maskapai.
                </p>
                <a href="dashboard" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] pt-2">
                    <span>Lihat Metrik ROI Eksekutif</span>
                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>

        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 4: INTERACTIVE SELECTOR (BANNER GRADASI BIRU ROYAL - CERULEAN)
     ═══════════════════════════════════════════════════════════════════════════ -->
<section style="background-color: #BAE9F4; background-image: linear-gradient(125deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 74%, #FFDCA9 100%);" class="py-10 sm:py-12 px-4 sm:px-6 lg:px-16 2xl:px-32 relative select-none border-y border-white">
    <div class="max-w-7xl mx-auto flex flex-col lg:flex-row items-center justify-between gap-6">
        
        <div class="text-center lg:text-left space-y-1">
            <span class="text-xs uppercase font-extrabold tracking-widest text-[#1E4E79]">Laboratorium Uji Alur</span>
            <h3 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-[#0F2942]">Temukan Informasi &amp; Uji Alur Data Kargo</h3>
        </div>

        <!-- Aero Blue Styled Trigger Bar -->
        <div class="w-full lg:w-auto relative">
            <button id="selector-trigger" class="w-full lg:w-96 py-3.5 px-5 sm:px-6 rounded-full lg:rounded-xl bg-white/85 hover:bg-white text-[#0F2942] font-extrabold text-sm lg:text-base flex items-center justify-between shadow-xl shadow-blue-950/35 border border-white/25 transition-all cursor-pointer">
                <span>Pilih Tahapan Alur Kargo</span>
                <i class="fa-solid fa-chevron-down text-xs ml-3 transition-transform" id="selector-chevron"></i>
            </button>

            <!-- Dropdown Menu Box -->
            <div id="selector-dropdown" class="hidden absolute left-0 right-0 mt-3 p-3 sm:p-4 rounded-2xl bg-gradient-to-b from-[#0F2942] to-[#0F2942] text-white shadow-2xl z-30 border border-sky-300/35 backdrop-blur-xl space-y-1.5 sm:space-y-2 max-h-[65vh] overflow-y-auto">
                <a href="simulation?stage=1" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">1. Kedatangan Truk (TMS Gate Inbound)</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold flex-shrink-0">READY</span>
                </a>
                <a href="simulation?stage=2" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">2. Pemindaian Gerbang RFID (GS1 SSCC 18D)</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold flex-shrink-0">READY</span>
                </a>
                <a href="simulation?stage=3" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">3. Registrasi Kargo CMS (e-AWB Match)</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold flex-shrink-0">READY</span>
                </a>
                <a href="simulation?stage=4" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">4. Pemeriksaan Keamanan AVSEC (CSD)</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-sky-500/25 text-sky-200 font-bold flex-shrink-0">ACTIVE</span>
                </a>
                <a href="simulation?stage=5" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">5. Penimbangan ULD Smart Scale (15T)</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-slate-500/20 text-slate-300 font-bold flex-shrink-0">STANDBY</span>
                </a>
                <a href="simulation?stage=6" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">6. Build-Up ULD &amp; Weight/Balance Plan</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-slate-500/20 text-slate-300 font-bold flex-shrink-0">STANDBY</span>
                </a>
                <a href="simulation?stage=7" class="flex items-center justify-between gap-2 p-2.5 rounded-lg hover:bg-white/10 transition-colors">
                    <span class="text-xs sm:text-sm font-semibold">7. Pemuatan Pesawat &amp; Manifes Final</span>
                    <span class="text-[10px] px-2 py-0.5 rounded bg-slate-500/20 text-slate-300 font-bold flex-shrink-0">STANDBY</span>
                </a>
                <div class="pt-2 border-t border-white/20 text-center">
                    <a href="simulation" class="text-xs font-bold text-sky-200 hover:text-white underline">
                        Buka Laboratorium Simulasi Lengkap &rarr;
                    </a>
                </div>
            </div>
        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 5: ARSITEKTUR 4-LAYER IT LOGISTIK
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="py-12 sm:py-16 lg:py-24 px-4 sm:px-6 lg:px-16 2xl:px-32 bg-gradient-to-b from-[#F7F7ED] via-[#BAE9F4]/25 to-white">
    <div class="max-w-7xl mx-auto space-y-12">
        
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-end gap-6">
            <div>
                <span class="text-xs uppercase font-bold tracking-widest text-[#1E4E79]">Kerangka Kerja Rekomendasi</span>
                <h2 class="text-3xl lg:text-4xl font-extrabold text-[#0F2942]">Taksonomi 4-Layer IT Logistik</h2>
            </div>
            <p class="text-sm lg:text-base text-slate-600 max-w-md text-left sm:text-justify">
                Struktur arsitektur modular yang menjamin pemisahan fungsi operasional antara perangkat keras lapangan, jaringan transmisi, logika perangkat lunak, dan format data pertukaran.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            
            <!-- Layer 1 -->
            <div class="p-6 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#A1D0F7]/20 border border-[#A1D0F7]/75 border-t-4 border-t-[#FFDCA9] shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-0.5 transition-all space-y-3">
                <span class="text-xs font-bold uppercase tracking-wider text-[#2B6CB0]">Layer 01 &bull; Fisik</span>
                <h3 class="font-bold text-lg text-[#0F2942]">Sensing &amp; Capture</h3>
                <p class="text-xs text-slate-600 text-left sm:text-justify leading-relaxed">
                    Pengambilan data fisik otomatis tanpa entri manual melalui RFID UHF, Barcode Scanner 2D, Dual-View X-Ray, dan timbangan digital.
                </p>
                <div class="pt-2 flex flex-wrap gap-1.5">
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">RFID UHF</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">X-Ray CSD</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">Scale 15T</span>
                </div>
            </div>

            <!-- Layer 2 -->
            <div class="p-6 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#A1D0F7]/20 border border-[#A1D0F7]/75 border-t-4 border-t-[#BAE9F4] shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-0.5 transition-all space-y-3">
                <span class="text-xs font-bold uppercase tracking-wider text-[#2B6CB0]">Layer 02 &bull; Jaringan</span>
                <h3 class="font-bold text-lg text-[#0F2942]">Network Connectivity</h3>
                <p class="text-xs text-slate-600 text-left sm:text-justify leading-relaxed">
                    Transmisi data berlatensi rendah dan tahan interferensi melalui Industrial Wi-Fi 6, kabel Ethernet, serial RS-232, dan koneksi seluler 4G/5G.
                </p>
                <div class="pt-2 flex flex-wrap gap-1.5">
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">Wi-Fi 6</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">RS-232</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">Ethernet</span>
                </div>
            </div>

            <!-- Layer 3 -->
            <div class="p-6 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#A1D0F7]/20 border border-[#A1D0F7]/75 border-t-4 border-t-[#A1D0F7] shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-0.5 transition-all space-y-3">
                <span class="text-xs font-bold uppercase tracking-wider text-[#1E4E79]">Layer 03 &bull; Aplikasi</span>
                <h3 class="font-bold text-lg text-[#0F2942]">Software Engine</h3>
                <p class="text-xs text-slate-600 text-left sm:text-justify leading-relaxed">
                    Pusat pemrosesan keputusan operasional mencakup Cargo Management System (CMS), Truck Appointment (TAS), dan modul kalkulasi Weight &amp; Balance.
                </p>
                <div class="pt-2 flex flex-wrap gap-1.5">
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">CMS e-AWB</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">TMS Gateway</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">W&amp;B Loadplan</span>
                </div>
            </div>

            <!-- Layer 4 -->
            <div class="p-6 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#A1D0F7]/20 border border-[#A1D0F7]/75 border-t-4 border-t-[#1E4E79] shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-0.5 transition-all space-y-3">
                <span class="text-xs font-bold uppercase tracking-wider text-[#0F2942]">Layer 04 &bull; Protokol</span>
                <h3 class="font-bold text-lg text-[#0F2942]">Integration &amp; GS1</h3>
                <p class="text-xs text-slate-600 text-left sm:text-justify leading-relaxed">
                    Standar pertukaran universal berbasis REST API dengan payload JSON, mematuhi format GS1 SSCC (00), GTIN (01), dan protokol e-AWB IATA.
                </p>
                <div class="pt-2 flex flex-wrap gap-1.5">
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">GS1 SSCC</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">REST JSON</span>
                    <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-blue-50 border border-[#A1D0F7]/75 font-semibold text-[#1E4E79]">IATA Standard</span>
                </div>
            </div>

        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 6: TIM KONSULTAN (PT AEROSPACE CONSULTANT)
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="py-12 sm:py-16 lg:py-24 px-4 sm:px-6 lg:px-16 2xl:px-32 bg-white">
    <div class="max-w-7xl mx-auto space-y-10 sm:space-y-12">
        
        <div class="text-center max-w-2xl mx-auto space-y-3">
            <span class="text-xs uppercase font-bold tracking-widest text-[#1E4E79]">Penasihat Teknis Proyek</span>
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-[#0F2942]"><?= $companyName ?></h2>
            <p class="text-sm lg:text-base text-slate-600">
                Susunan tim spesialis penasihat arsitektur dan integrasi sistem digital Air Cargo &amp; Intermodal Terminal.
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 sm:gap-8">
            
            <!-- Member 1: Lead Architect -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 text-center space-y-4 hover:border-blue-400/70 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all group">
                <div class="w-20 h-20 rounded-full mx-auto bg-gradient-to-tr from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-white flex items-center justify-center font-black text-2xl shadow-lg shadow-blue-700/20 group-hover:scale-105 transition-transform">
                    RP
                </div>
                <div>
                    <h4 class="font-extrabold text-lg text-[#0F2942]">Raden Panji Atha Firjatullah</h4>
                    <span class="text-xs font-bold text-[#1E4E79] block uppercase tracking-wider mt-1">Lead System Architect</span>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Penanggung jawab arsitektur makro sistem, perancangan To-Be flow, dan kepatuhan standar internasional IATA/ICAO.
                </p>
            </div>

            <!-- Member 2: Data Integration -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 text-center space-y-4 hover:border-blue-400/70 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all group">
                <div class="w-20 h-20 rounded-full mx-auto bg-gradient-to-tr from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-white flex items-center justify-center font-black text-2xl shadow-lg shadow-blue-700/20 group-hover:scale-105 transition-transform">
                    MF
                </div>
                <div>
                    <h4 class="font-extrabold text-lg text-[#0F2942]">Muhammad Fathir Septianto</h4>
                    <span class="text-xs font-bold text-[#1E4E79] block uppercase tracking-wider mt-1">Data Integration Specialist</span>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Spesialis struktur data relasional MySQL, protokol pertukaran REST API JSON, dan standardisasi kode GS1 SSCC 18-digit.
                </p>
            </div>

            <!-- Member 3: Software Process -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 text-center space-y-4 hover:border-blue-400/70 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all group">
                <div class="w-20 h-20 rounded-full mx-auto bg-gradient-to-tr from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-white flex items-center justify-center font-black text-2xl shadow-lg shadow-blue-700/20 group-hover:scale-105 transition-transform">
                    RT
                </div>
                <div>
                    <h4 class="font-extrabold text-lg text-[#0F2942]">Riepka Tiara</h4>
                    <span class="text-xs font-bold text-[#1E4E79] block uppercase tracking-wider mt-1">Software Process Specialist</span>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Penyusun proses bisnis operasional kargo, perancangan antarmuka simulasi, dan integrasi modul CMS-TAS.
                </p>
            </div>

            <!-- Member 4: Hardware & QA -->
            <div class="p-8 rounded-2xl bg-gradient-to-br from-white via-[#F7F7ED]/80 to-[#BAE9F4]/30 border border-[#A1D0F7]/75 text-center space-y-4 hover:border-blue-400/70 hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all group">
                <div class="w-20 h-20 rounded-full mx-auto bg-gradient-to-tr from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-white flex items-center justify-center font-black text-2xl shadow-lg shadow-blue-700/20 group-hover:scale-105 transition-transform">
                    NA
                </div>
                <div>
                    <h4 class="font-extrabold text-lg text-[#0F2942]">Nessa Amanda Ghassani</h4>
                    <span class="text-xs font-bold text-[#1E4E79] block uppercase tracking-wider mt-1">Hardware &amp; QA Specialist</span>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Kajian spesifikasi teknis perangkat sensor (RFID, X-Ray, timbangan digital) serta pengujian validasi alur sistem (QA).
                </p>
            </div>

        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 7: BERITA & PUBLIKASI
     ═══════════════════════════════════════════════════════════════════════════ -->
<section class="py-12 sm:py-16 lg:py-24 px-4 sm:px-6 lg:px-16 2xl:px-32 bg-gradient-to-b from-[#F7F7ED] to-[#BAE9F4]/35">
    <div class="max-w-7xl mx-auto space-y-10 sm:space-y-12">
        
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 border-b border-[#A1D0F7]/70 pb-6">
            <div>
                <span class="text-xs uppercase font-bold tracking-widest text-[#1E4E79]">Publikasi &bull; Berita Terkini</span>
                <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-[#0F2942]">Wawasan Industri &amp; Regulasi</h2>
            </div>
            <a href="dashboard" class="text-xs font-bold text-[#1E4E79] hover:text-[#2B6CB0] flex items-center gap-1">
                <span>Lihat Seluruh Publikasi</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 sm:gap-8">
            
            <!-- Article 1 -->
            <div class="bg-gradient-to-b from-white via-[#F7F7ED]/70 to-[#BAE9F4]/25 rounded-2xl overflow-hidden border border-[#A1D0F7]/75 shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all flex flex-col justify-between group">
                <div class="relative h-48 overflow-hidden bg-[#0F2942]">
                    <img src="assets/img/news_cargo_airside.jpg" alt="Fasilitas Sisi Udara dan Landside Kargo Bandara" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F2942]/50 via-transparent to-transparent pointer-events-none"></div>
                    <span class="absolute top-4 left-4 px-3 py-1 rounded-full bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-white text-[10px] font-bold uppercase tracking-wider shadow-md">
                        Operasional Bandara
                    </span>
                </div>
                <div class="p-6 space-y-3 flex-grow flex flex-col justify-between">
                    <div class="space-y-2">
                        <span class="text-xs text-slate-400 font-semibold block">08 September 2026</span>
                        <h4 class="font-bold text-base text-[#0F2942] group-hover:text-[#1E4E79] transition-colors line-clamp-2">
                            Kesiapan Fasilitas Sisi Udara dan Landside Kargo di Tiga Bandara Utama InJourney Airports
                        </h4>
                        <p class="text-xs text-slate-500 line-clamp-3 text-left sm:text-justify">
                            Pemulihan operasional kargo dan lalu lintas penerbangan dilakukan bertahap dengan penerapan Air Traffic Flow Management (ATFM) dan koordinasi sistem keselamatan aviasi.
                        </p>
                    </div>
                    <div class="pt-4 border-t border-[#A1D0F7]/75/70">
                        <a href="simulation" class="text-xs font-bold text-[#1E4E79] flex items-center gap-1.5 group-hover:text-[#2B6CB0]">
                            <span>Simulasikan Alur Kargo</span>
                            <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Article 2 -->
            <div class="bg-gradient-to-b from-white via-[#F7F7ED]/70 to-[#BAE9F4]/25 rounded-2xl overflow-hidden border border-[#A1D0F7]/75 shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all flex flex-col justify-between group">
                <div class="relative h-48 overflow-hidden bg-[#0F2942]">
                    <img src="assets/img/news_gs1_barcode.jpg" alt="Penerapan SSCC dan AIDC Barcode Kargo" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F2942]/50 via-transparent to-transparent pointer-events-none"></div>
                    <span class="absolute top-4 left-4 px-3 py-1 rounded-full bg-gradient-to-r from-[#BAE9F4] to-[#FFDCA9] text-white text-[10px] font-bold uppercase tracking-wider shadow-md">
                        GS1 Standard
                    </span>
                </div>
                <div class="p-6 space-y-3 flex-grow flex flex-col justify-between">
                    <div class="space-y-2">
                        <span class="text-xs text-slate-400 font-semibold block">14 Agustus 2026</span>
                        <h4 class="font-bold text-base text-[#0F2942] group-hover:text-[#1E4E79] transition-colors line-clamp-2">
                            Penerapan SSCC 18-Digit sebagai Syarat Mutlak Akselerasi Dwell Time Kargo Udara
                        </h4>
                        <p class="text-xs text-slate-500 line-clamp-3 text-left sm:text-justify">
                            Studi kasus implementasi AIDC membuktikan bahwa eliminasi manual barcode scan mampu menghemat waktu proses penerimaan kargo dari 180 detik menjadi 15 detik per palet.
                        </p>
                    </div>
                    <div class="pt-4 border-t border-[#A1D0F7]/75/70">
                        <a href="database_viewer" class="text-xs font-bold text-[#1E4E79] flex items-center gap-1.5 group-hover:text-[#2B6CB0]">
                            <span>Lihat Database SSCC Live</span>
                            <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Article 3 -->
            <div class="bg-gradient-to-b from-white via-[#F7F7ED]/70 to-[#BAE9F4]/25 rounded-2xl overflow-hidden border border-[#A1D0F7]/75 shadow-sm hover:shadow-xl hover:shadow-blue-600/10 hover:-translate-y-1 transition-all flex flex-col justify-between group">
                <div class="relative h-48 overflow-hidden bg-[#0F2942]">
                    <img src="assets/img/news_uld_aircraft.jpg" alt="Pemuatan ULD dan Keseimbangan Pesawat" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F2942]/50 via-transparent to-transparent pointer-events-none"></div>
                    <span class="absolute top-4 left-4 px-3 py-1 rounded-full bg-gradient-to-r from-[#A1D0F7] to-[#FFDCA9] text-white text-[10px] font-bold uppercase tracking-wider shadow-md">
                        ICAO &bull; CSD
                    </span>
                </div>
                <div class="p-6 space-y-3 flex-grow flex flex-col justify-between">
                    <div class="space-y-2">
                        <span class="text-xs text-slate-400 font-semibold block">02 Juli 2026</span>
                        <h4 class="font-bold text-base text-[#0F2942] group-hover:text-[#1E4E79] transition-colors line-clamp-2">
                            Korelasi Berat Aktual ULD dengan Titik Keseimbangan Pesawat (Center of Gravity)
                        </h4>
                        <p class="text-xs text-slate-500 line-clamp-3 text-left sm:text-justify">
                            Integrasi data otomatis dari Smart Scale ke sistem kalkulasi loadsheet meminimalisasi risiko kelebihan muatan serta menjamin efisiensi konsumsi bahan bakar armada.
                        </p>
                    </div>
                    <div class="pt-4 border-t border-[#A1D0F7]/75/70">
                        <a href="simulation" class="text-xs font-bold text-[#1E4E79] flex items-center gap-1.5 group-hover:text-[#2B6CB0]">
                            <span>Uji Penimbangan Smart Scale</span>
                            <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </a>
                    </div>
                </div>
            </div>

        </div>

    </div>
</section>


<!-- ═══════════════════════════════════════════════════════════════════════════
     FOOTER (GRADASI BIRU AEROSPACE & PUTIH)
     ═══════════════════════════════════════════════════════════════════════════ -->
<footer style="background-color: #BAE9F4; background-image: radial-gradient(circle at 10% 10%, rgba(161, 208, 247, 0.95) 0%, transparent 55%), radial-gradient(circle at 90% 12%, rgba(186, 233, 244, 0.95) 0%, transparent 55%), radial-gradient(circle at 12% 90%, rgba(255, 220, 169, 0.96) 0%, transparent 58%), radial-gradient(circle at 90% 88%, rgba(186, 233, 244, 0.95) 0%, transparent 55%), radial-gradient(circle at 50% 50%, rgba(247, 247, 237, 0.85) 0%, transparent 65%), linear-gradient(135deg, #A1D0F7 0%, #BAE9F4 42%, #F7F7ED 74%, #FFDCA9 100%);" class="bg-sexy-blue-mesh text-[#0F2942] pt-12 sm:pt-16 pb-8 sm:pb-10 px-4 sm:px-6 lg:px-16 2xl:px-32 select-none relative overflow-hidden border-t border-white">
    <div class="max-w-7xl mx-auto space-y-12 relative z-10">
        
        <!-- 5-Column Footer Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-8 lg:gap-10 pb-12 border-b border-[#0F2942]/15">
            
            <!-- Col 1: Brand & Advisory Mission -->
            <div class="lg:col-span-2 space-y-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-white/90 text-[#0F2942] flex items-center justify-center font-black text-lg shadow-sm ring-1 ring-white">
                        <?= $companyShort ?>
                    </div>
                    <div>
                        <span class="font-extrabold text-xl block leading-tight text-[#0F2942]"><?= $companyName ?></span>
                        <span class="text-xs text-[#1E4E79] block uppercase tracking-wider font-bold"><?= $companyTagline ?></span>
                    </div>
                </div>
                <p class="text-xs text-[#0F2942]/85 leading-relaxed text-left sm:text-justify max-w-sm font-medium">
                    Firma konsultan independen spesialis rancang bangun arsitektur teknologi kargo udara, integrasi alur logistik multimoda, dan implementasi otomasi alur fisik-digital bandara berstandar global.
                </p>
                <div class="pt-2 space-y-1.5 text-xs text-[#0F2942]/90 font-medium">
                    <p class="flex items-start">
                        <i class="fa-solid fa-location-dot mr-2 mt-0.5 text-[#1E4E79] text-xs"></i>
                        <span>Treasury Tower Lt. 28, District 8 SCBD, Jakarta Selatan</span>
                    </p>
                    <p class="flex items-center">
                        <i class="fa-solid fa-envelope mr-2 text-[#1E4E79] text-xs"></i>
                        <span>corporate@aerospace-consultant.co.id</span>
                    </p>
                    <p class="flex items-center">
                        <i class="fa-solid fa-phone mr-2 text-[#1E4E79] text-xs"></i>
                        <span>+62 (21) 5088-2890 | Hotline Konsultansi</span>
                    </p>
                </div>
            </div>

            <!-- Col 2: Navigation Links -->
            <div class="space-y-3">
                <h4 class="font-extrabold text-sm tracking-wider uppercase text-[#0F2942]">Navigasi Utama</h4>
                <ul class="space-y-2 text-xs text-[#0F2942]/85 font-semibold">
                    <li><a href="./" class="hover:text-[#1E4E79] transition-colors">Beranda Konsultansi</a></li>
                    <li><a href="dashboard" class="hover:text-[#1E4E79] transition-colors">Dashboard Eksekutif</a></li>
                    <li><a href="simulation" class="hover:text-[#1E4E79] transition-colors">Simulasi 7-Tahap PoC</a></li>
                    <li><a href="database_viewer" class="hover:text-[#1E4E79] transition-colors">Database Viewer Live</a></li>
                    <li><a href="simulation_live" class="hover:text-[#1E4E79] transition-colors">Simulasi Live (3D Studio)</a></li>
                </ul>
            </div>

            <!-- Col 3: Standar & Regulasi -->
            <div class="space-y-3">
                <h4 class="font-extrabold text-sm tracking-wider uppercase text-[#0F2942]">Standar &amp; Ekosistem</h4>
                <ul class="space-y-2 text-xs text-[#0F2942]/85 font-semibold">
                    <li><span>GS1 SSCC 18-Digit (AI 00)</span></li>
                    <li><span>IATA Cargo Services (e-AWB)</span></li>
                    <li><span>ICAO Security CSD Protocol</span></li>
                    <li><span>OIML R76 Weighing Standard</span></li>
                    <li><span>Truck Appointment System (TAS)</span></li>
                    <li><span>REST API Integration Spec</span></li>
                </ul>
            </div>

            <!-- Col 4: Corporate Office Address & Contact Center -->
            <div class="space-y-3">
                <h4 class="font-extrabold text-sm tracking-wider uppercase text-[#0F2942]">Kontak &amp; Alamat</h4>
                <div class="space-y-1.5 text-xs text-[#0F2942]/85 font-medium">
                    <p class="font-extrabold text-[#0F2942]">Kantor Pusat PT Aerospace Consultant</p>
                    <p class="text-[#0F2942]">Treasury Tower Lt. 28, District 8 SCBD</p>
                    <p class="text-[#0F2942]/80">Jl. Jend. Sudirman Kav. 52-53, Senayan, Kebayoran Baru, Jakarta Selatan 12190</p>
                    <div class="pt-2">
                        <span class="block text-[#1E4E79] text-[10px] uppercase font-extrabold">Layanan Contact Center</span>
                        <span class="text-lg font-extrabold text-[#0F2942]">(081) 4567-8910</span>
                        <span class="block text-[10px] text-[#0F2942]/80">(081) 4567-8910 / WA: 0811-9840-2890</span>
                    </div>
                </div>
            </div>

        </div>

        <!-- Copyright Row -->
        <div class="flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#0F2942]/80 font-medium text-center sm:text-left">
            <div>
                &copy; <?= date('Y') ?> <strong class="text-[#0F2942]"><?= $companyName ?></strong>. Seluruh Hak Cipta Dilindungi &bull; Air Cargo &amp; Intermodal Terminal Advisory.
            </div>
            <div class="flex items-center gap-4 text-[11px]">
                <span>Pastel Sky &amp; Peach Gradient Architecture</span>
            </div>
        </div>

    </div>
</footer>

<!-- ═══════════════════════════════════════════════════════════════════════════
     SCRIPTS: HEADER SCROLL DYNAMICS, VIDEO AUTOPLAY & SELECTOR ACCORDION
     ═══════════════════════════════════════════════════════════════════════════ -->
<script>
    // Pastikan video langsung bermain begitu halaman dibuka
    const heroVideo = document.getElementById('hero-video');
    if (heroVideo) {
        heroVideo.play().catch(e => {
            console.log('Video autoplay prevented, clicking or interacting will resume playback', e);
        });
    }

    // Header Dynamic Scroll Behavior (Sama persis dengan InJourney: transparent di atas, solid teal saat scroll)
    const header = document.getElementById('main-header');
    const brandTitle = document.getElementById('brand-title');
    const brandSubtitle = document.getElementById('brand-subtitle');
    const navItems = document.querySelectorAll('.nav-item');

    function updateHeaderOnScroll() {
        const scrolled = window.scrollY > 40;
        if (scrolled) {
            header.style.background = 'linear-gradient(108deg, #A1D0F7 0%, #BAE9F4 38%, #F7F7ED 74%, #FFDCA9 100%)';
            header.classList.add('shadow-lg', 'py-2.5');
            header.classList.remove('pt-4', 'sm:pt-5', 'lg:pt-6', 'pb-3');
            if (brandTitle) { brandTitle.style.color = '#0F2942'; brandTitle.classList.remove('hero-desc-shadow'); }
            if (brandSubtitle) { brandSubtitle.style.color = '#1E4E79'; brandSubtitle.classList.remove('hero-desc-shadow'); }
        } else {
            header.style.background = 'linear-gradient(to bottom, rgba(15, 41, 66, 0.25) 0%, rgba(15, 41, 66, 0.05) 65%, transparent 100%)';
            header.classList.remove('shadow-lg', 'py-2.5');
            header.classList.add('pt-4', 'sm:pt-5', 'lg:pt-6', 'pb-3');
            if (brandTitle) { brandTitle.style.color = '#ffffff'; brandTitle.classList.add('hero-desc-shadow'); }
            if (brandSubtitle) { brandSubtitle.style.color = ''; brandSubtitle.classList.add('hero-desc-shadow'); }
        }
    }

    window.addEventListener('scroll', updateHeaderOnScroll, { passive: true });
    updateHeaderOnScroll();

    // InJourney Style Simulator Dropdown Trigger
    const trigger = document.getElementById('selector-trigger');
    const dropdown = document.getElementById('selector-dropdown');
    const chevron = document.getElementById('selector-chevron');

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const isOpen = !dropdown.classList.contains('hidden');
        if (isOpen) {
            dropdown.classList.add('hidden');
            chevron.classList.remove('rotate-180');
        } else {
            dropdown.classList.remove('hidden');
            chevron.classList.add('rotate-180');
        }
    });

    document.addEventListener('click', () => {
        if (!dropdown.classList.contains('hidden')) {
            dropdown.classList.add('hidden');
            chevron.classList.remove('rotate-180');
        }
    });
</script>

</body>
</html>
