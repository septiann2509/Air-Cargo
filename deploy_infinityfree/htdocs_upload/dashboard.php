<?php
// dashboard.php — Executive & Operations Dashboard (InJourney Airports Design System)
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/cargo_payload.php';

$user = getCurrentUser();
$db = getDb();
ensureDefaultAirportFlightNetwork($db);

// Ambil data flights
$flightsStmt = $db->query("SELECT * FROM flight_manifests ORDER BY departure_time ASC");
$flights = $flightsStmt->fetchAll();

// Ambil data ULDs
$uldsStmt = $db->query("SELECT u.*, f.flight_number FROM uld_containers u LEFT JOIN flight_manifests f ON u.flight_id = f.id ORDER BY u.uld_code ASC");
$ulds = $uldsStmt->fetchAll();

// Ambil kargo terbaru
$cargoStmt = $db->query("
    SELECT c.*, t.truck_plate, t.dock_slot, u.uld_code, f.flight_number 
    FROM cargo_shipments c
    LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
    LEFT JOIN uld_containers u ON c.uld_id = u.id
    LEFT JOIN flight_manifests f ON u.flight_id = f.id
    ORDER BY c.created_at DESC
");
$cargos = $cargoStmt->fetchAll();

$pageTitle = 'Executive & Operations Dashboard';
$bodyClass = 'bg-batik-canvas text-slate-800';
include __DIR__ . '/includes/header.php';
?>

<style>
    .dash-thin-scroll {
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }
    .dash-thin-scroll::-webkit-scrollbar {
        width: 5px;
        height: 5px;
    }
    .dash-thin-scroll::-webkit-scrollbar-track {
        background: transparent;
    }
    .dash-thin-scroll::-webkit-scrollbar-thumb {
        background-color: #cbd5e1;
        border-radius: 9999px;
    }
    .dash-thin-scroll::-webkit-scrollbar-thumb:hover {
        background-color: #1E4E79;
    }
</style>

<div class="relative w-full overflow-x-hidden min-h-screen bg-batik-canvas">

    <!-- ═══════════════════════════════════════════════════════════════════════════
         MOTIF BATIK INJOURNEY RESMI (SISI KIRI & KANAN MENGALIR KE BAWAH)
         Continuous Full-Height InJourney Kawung Flanks — Mengalir Rapi dari Atas ke Bawah
         ═══════════════════════════════════════════════════════════════════════════ -->

    <!-- Kolom Motif Sisi Kiri (Full Height Mengalir ke Bawah, Mirrored Symmetrical) -->
    <div class="absolute inset-y-0 left-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90 transform -scale-x-100 origin-center"
             style="background-image: url('assets/img/injourney/pattern-blue-gradient.svg'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>

    <!-- Kolom Motif Sisi Kanan (Full Height Mengalir ke Bawah, Natural Orientation) -->
    <div class="absolute inset-y-0 right-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90"
             style="background-image: url('assets/img/injourney/pattern-blue-gradient.svg'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>

    <!-- KONTEN UTAMA DASHBOARD (Tengah) -->
    <div class="relative z-10 max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-6 lg:py-8 space-y-6">
    
    <!-- Top Greeting & Header Bar (InJourney Executive Card) -->
    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 backdrop-blur-sm p-4 sm:p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-start sm:items-center gap-2.5">
                <span class="w-2 h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <h1 class="text-xl sm:text-2xl lg:text-[26px] font-extrabold text-[#0F2942] tracking-tight leading-snug">Executive Dashboard Konsultan</h1>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200/80 uppercase tracking-wider flex-shrink-0">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Live Operations
                    </span>
                </div>
            </div>
            <p class="text-xs lg:text-sm text-slate-500 mt-1.5 pl-0 sm:pl-4 leading-relaxed">
                Pemantauan Real-Time Alur Kargo Udara &amp; Rekomendasi Solusi untuk <strong class="text-[#0F2942] font-semibold"><?= htmlspecialchars($user['organization']) ?></strong>
            </p>
        </div>

        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full lg:w-auto flex-shrink-0">
            <a href="simulation_live" class="col-span-2 sm:col-span-1 justify-center px-3.5 py-2.5 sm:py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-extrabold text-xs shadow-md shadow-sky-500/20 transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                <i class="fa-solid fa-gamepad text-xs text-[#0F2942]"></i>
                <span>Simulasi Live 3D</span>
            </a>
            <a href="cargo_input" class="justify-center px-3 sm:px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-xs border border-gray-200/90 shadow-xs transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                <i class="fa-solid fa-plus text-xs text-[#1E4E79]"></i>
                <span>Input Kargo</span>
            </a>
            <a href="simulation" class="justify-center px-3 sm:px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-xs border border-gray-200/90 shadow-xs transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                <i class="fa-solid fa-microchip text-xs text-[#1E4E79]"></i>
                <span>Lab 7-Tahap</span>
            </a>
            <button type="button" onclick="switchDashboardPanel('financial', true)" class="justify-center px-3 sm:px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs border border-emerald-200/80 shadow-xs transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5 cursor-pointer">
                <i class="fa-solid fa-calculator text-xs text-emerald-600"></i>
                <span>Kalkulator ROI</span>
            </button>
            <button onclick="refreshDashboardData()" class="justify-center px-3 py-2 rounded-xl bg-slate-50 hover:bg-sky-50 text-slate-600 hover:text-[#1E4E79] border border-gray-200/90 text-xs font-bold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer" title="Perbarui Data Sekarang">
                <i class="fa-solid fa-arrows-rotate"></i>
                <span class="sm:hidden">Refresh</span>
            </button>
        </div>
    </div>

    <!-- KPI Summary Grid (InJourney White Cards with Uniform Height) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        
        <!-- Metric 1: Total Inbound -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-[#A1D0F7]/60 transition-all group flex flex-col justify-between h-full">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Total Inbound Kargo</span>
                    <h3 id="stat-total-cargos" class="text-3xl font-black text-[#0F2942] mt-1.5 font-mono tabular-nums"><?= count($cargos) ?></h3>
                </div>
                <div class="w-11 h-11 rounded-xl bg-gradient-to-tr from-[#A1D0F7]/10 to-[#1E4E79]/20 text-[#1E4E79] border border-[#A1D0F7]/25 flex items-center justify-center text-lg flex-shrink-0 group-hover:scale-105 transition-transform">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between">
                <span class="text-[11px] font-bold text-[#1E4E79] bg-sky-50 px-2.5 py-0.5 rounded-full border border-sky-200/60 inline-flex items-center">
                    <i class="fa-solid fa-barcode mr-1.5 text-[10px]"></i> Standar GS1 SSCC
                </span>
            </div>
        </div>

        <!-- Metric 2: AVSEC Status -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-emerald-400/60 transition-all group flex flex-col justify-between h-full">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Pemeriksaan AVSEC X-Ray</span>
                    <div class="flex items-baseline flex-wrap gap-x-1.5 mt-1.5">
                        <span id="stat-avsec-cleared" class="text-3xl font-black text-emerald-600 font-mono tabular-nums">0</span>
                        <span class="text-[11px] text-slate-500 font-semibold">Cleared /</span>
                        <span id="stat-avsec-suspect" class="text-xl font-bold text-rose-600 font-mono tabular-nums">0</span>
                        <span class="text-[10.5px] text-rose-600 font-bold">Suspect</span>
                    </div>
                </div>
                <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center text-lg flex-shrink-0 group-hover:scale-105 transition-transform">
                    <i class="fa-solid fa-person-military-pointing"></i>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between">
                <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200 inline-flex items-center">
                    <i class="fa-solid fa-shield-halved mr-1.5 text-[10px]"></i> CSD Digital Ready
                </span>
            </div>
        </div>

        <!-- Metric 3: ULD Build-Up Status -->
        <?php
            $activeUldsInit = count(array_filter($ulds, fn($u) => ($u['status'] ?? 'EMPTY') !== 'EMPTY'));
            $activeFlightsInit = count(array_filter($flights, fn($f) => ((float)($f['current_total_weight_kg'] ?? 0) > 0 || ($f['status'] ?? 'OPEN') !== 'OPEN')));
        ?>
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-[#1E4E79]/60 transition-all group flex flex-col justify-between h-full">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Kontainer ULD Aktif</span>
                    <h3 id="stat-uld-count" class="text-3xl font-black text-[#0F2942] mt-1.5 font-mono tabular-nums"><?= $activeUldsInit ?></h3>
                </div>
                <div class="w-11 h-11 rounded-xl bg-sky-50 text-[#0F2942] border border-sky-200 flex items-center justify-center text-lg flex-shrink-0 group-hover:scale-105 transition-transform">
                    <i class="fa-solid fa-box-open"></i>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between">
                <span id="stat-uld-sub" class="text-[11px] font-bold text-[#0F2942] bg-sky-50 px-2.5 py-0.5 rounded-full border border-sky-200/60 inline-flex items-center truncate">
                    <i class="fa-solid fa-weight-hanging mr-1.5 text-[10px]"></i> <?= $activeUldsInit ?>/<?= count($ulds) ?> Terisi &bull; 0 kg (0%)
                </span>
            </div>
        </div>

        <!-- Metric 4: Flight Manifests -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-amber-400/60 transition-all group flex flex-col justify-between h-full">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Penerbangan Terisi</span>
                    <h3 id="stat-flight-count" class="text-3xl font-black text-[#0F2942] mt-1.5 font-mono tabular-nums"><?= $activeFlightsInit ?></h3>
                </div>
                <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center text-lg flex-shrink-0 group-hover:scale-105 transition-transform">
                    <i class="fa-solid fa-plane"></i>
                </div>
            </div>
            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between">
                <span id="stat-flight-sub" class="text-[11px] font-bold text-amber-800 bg-amber-50 px-2.5 py-0.5 rounded-full border border-amber-200 inline-flex items-center truncate">
                    <i class="fa-solid fa-plane-up mr-1.5 text-[10px]"></i> <?= count($flights) ?> Rute Siap &bull; 0% Load
                </span>
            </div>
        </div>

    </div>

    <!-- Quantitative e-Logistics KPI Grid (OTIF, Cycle Time, MAE & MAPE) -->
    <div class="space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="w-2 h-5 rounded-full bg-gradient-to-b from-emerald-500 to-[#1E4E79]"></span>
                <h2 class="text-sm lg:text-base font-extrabold text-[#0F2942] tracking-tight">Indikator Kinerja Kuantitatif e-Logistics</h2>
            </div>
            <span id="kpi-sync-summary-pill" class="text-[11px] font-mono text-slate-500 bg-white px-3 py-1 rounded-full border border-gray-200 shadow-xs">
                Sinkron DB: OTIF &bull; Cycle Time &bull; MAE &bull; MAPE
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <!-- Metric 5: OTIF Rate -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-emerald-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">OTIF Rate (Loaded SLA)</span>
                        <h3 id="stat-otif-pct" class="text-3xl font-black text-emerald-600 mt-1.5 font-mono tabular-nums">-</h3>
                        <p id="stat-otif-sub" class="text-[11px] text-slate-500 mt-1 font-medium leading-snug">Memuat data pengiriman...</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-bullseye"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px] gap-2">
                    <span id="stat-avsec-clean-rate" class="text-slate-500 font-mono truncate">Clear AVSEC: -</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold flex-shrink-0">Target &ge; 95.0%</span>
                </div>
            </div>

            <!-- Metric 6: Cycle Time Efficiency -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-[#A1D0F7]/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Efisiensi Cycle Time</span>
                        <div class="flex items-baseline gap-1.5 mt-1.5">
                            <h3 id="stat-cycletime-tobe" class="text-3xl font-black text-[#1E4E79] font-mono tabular-nums">22 mnt</h3>
                            <span id="stat-cycletime-reduction" class="text-xs font-extrabold text-emerald-600 font-mono">-81.7%</span>
                        </div>
                        <p id="stat-cycletime-live" class="text-[11px] text-slate-500 mt-1 font-medium leading-snug">Digital Handshake DB: -</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-sky-50 text-[#1E4E79] border border-sky-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-stopwatch"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px] gap-2">
                    <span class="text-slate-500">As-Is: <strong class="text-slate-700 font-mono">120 mnt</strong></span>
                    <span class="px-2 py-0.5 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold flex-shrink-0">SLA &le; 45 mnt</span>
                </div>
            </div>

            <!-- Metric 7: Weight Accuracy MAE / MAPE -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-indigo-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Akurasi Berat (Live Scale)</span>
                        <div class="flex items-baseline gap-2 mt-1.5">
                            <h3 id="stat-weight-mape" class="text-3xl font-black text-indigo-700 font-mono tabular-nums">-</h3>
                            <span class="text-[10.5px] font-bold text-indigo-600 uppercase">MAPE</span>
                        </div>
                        <p id="stat-weight-mae" class="text-[11px] text-slate-500 mt-1 font-medium leading-snug">MAE: - kg &bull; n = 0</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-scale-balanced"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px] gap-2">
                    <span id="stat-weight-rmse" class="text-slate-500 font-mono truncate">RMSE: - kg</span>
                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold flex-shrink-0">IATA &plusmn;5.0%</span>
                </div>
            </div>

            <!-- Metric 8: Demand Forecast MAPE / MAE -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-amber-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Forecast DB Live (MAPE)</span>
                        <div class="flex items-baseline gap-2 mt-1.5">
                            <h3 id="stat-forecast-mape" class="text-3xl font-black text-amber-600 font-mono tabular-nums">-</h3>
                            <span id="stat-forecast-acc" class="text-[11px] font-extrabold text-emerald-600 font-mono">-</span>
                        </div>
                        <p id="stat-forecast-mae" class="text-[11px] text-slate-500 mt-1 font-medium leading-snug">MAE: - kg</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-chart-line"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px] gap-2">
                    <span id="stat-forecast-next" class="text-slate-600 font-semibold truncate">Berikutnya: - kg</span>
                    <span id="stat-forecast-ake" class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-bold flex-shrink-0">- ULD AKE</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Executive Dashboard Panel Switcher -->
    <div class="bg-white p-2 sm:p-2.5 rounded-2xl border border-gray-200/85 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 sm:gap-3">
        <div class="flex flex-wrap items-center gap-1.5" id="dashboardTabStrip">
            <button type="button" onclick="switchDashboardPanel('all')" id="dtab-all" class="dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-extrabold transition-all flex items-center gap-1.5 sm:gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15 cursor-pointer">
                <i class="fa-solid fa-layer-group"></i>
                <span>Tampilkan Semua Panel</span>
            </button>
            <button type="button" onclick="switchDashboardPanel('operational')" id="dtab-operational" class="dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-1.5 sm:gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200/90 cursor-pointer">
                <i class="fa-solid fa-network-wired"></i>
                <span>1. Operasional &amp; Pipeline</span>
            </button>
            <button type="button" onclick="switchDashboardPanel('forecasting')" id="dtab-forecasting" class="dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-1.5 sm:gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200/90 cursor-pointer">
                <i class="fa-solid fa-chart-area"></i>
                <span>2. Forecasting (MAE/MAPE) &amp; Cycle Time</span>
            </button>
            <button type="button" onclick="switchDashboardPanel('financial')" id="dtab-financial" class="dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-1.5 sm:gap-2 bg-slate-50 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 border border-gray-200/90 cursor-pointer">
                <i class="fa-solid fa-coins"></i>
                <span>3. Kalkulator Finansial &amp; ROI</span>
            </button>
        </div>
        <span id="dashActiveModeLabel" class="text-[11px] text-slate-500 font-semibold px-2.5 flex items-center gap-1.5 self-start lg:self-auto">
            <span class="w-1.5 h-1.5 rounded-full bg-[#A1D0F7]"></span>
            Menampilkan seluruh modul eksekutif
        </span>
    </div>

    <!-- PANEL 1: OPERASIONAL & PIPELINE LIVE -->
    <div id="panel-operational" class="dash-panel space-y-6">

    <!-- 7-Stage Pipeline Live Breakdown Tracker (InJourney Clean White Card) -->
    <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5 pb-3.5 border-b border-gray-100">
            <h3 class="text-base font-extrabold text-[#0F2942] flex items-center gap-2">
                <i class="fa-solid fa-network-wired text-[#1E4E79]"></i>
                Status Pipeline Kargo di 7 Tahapan Rekomendasi
            </h3>
            <span class="text-[11px] font-mono font-bold px-3 py-1 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 self-start sm:self-auto flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-[#A1D0F7] animate-pulse"></span>
                <span>Real-Time Sync</span>
            </span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3" id="pipeline-counters-container">
            <!-- Stage 1 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">1. Truk Tiba</span>
                <span id="stage-count-1" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">TMS / TAS</span>
            </div>
            <!-- Stage 2 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">2. Scan RFID</span>
                <span id="stage-count-2" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">Gate AIDC</span>
            </div>
            <!-- Stage 3 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">3. CMS e-AWB</span>
                <span id="stage-count-3" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">Registrasi</span>
            </div>
            <!-- Stage 4 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">4. AVSEC X-Ray</span>
                <span id="stage-count-4" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">Dual-View</span>
            </div>
            <!-- Stage 5 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">5. Penimbangan</span>
                <span id="stage-count-5" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">Scale 15T</span>
            </div>
            <!-- Stage 6 -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-[#A1D0F7] hover:bg-sky-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">6. Build ULD</span>
                <span id="stage-count-6" class="text-2xl font-black text-[#1E4E79] font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-slate-500 bg-white px-2.5 py-0.5 rounded-md border border-gray-200 inline-block">Weight &amp; Bal</span>
            </div>
            <!-- Stage 7 -->
            <div class="col-span-2 sm:col-span-1 bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 p-3 sm:p-3.5 rounded-xl border border-gray-200/80 text-center hover:border-emerald-400 hover:bg-emerald-50/30 hover:shadow-sm transition-all flex flex-col items-center justify-between">
                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">7. Flight Load</span>
                <span id="stage-count-7" class="text-2xl font-black text-emerald-600 font-mono tabular-nums my-1.5 block">0</span>
                <span class="text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-md border border-emerald-200 inline-block">Departed</span>
            </div>
        </div>
    </div>

    <!-- Cross-Module Live Telemetry Strip (TMS Docks, AI AVSEC Agent, AI Loadmaster Agent) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col justify-between gap-2.5 h-full">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <i class="fa-solid fa-truck-ramp-box text-[#1E4E79]"></i>
                    <span>Alokasi Dock TMS (<code class="font-mono text-[#1E4E79]">truck_arrivals</code>)</span>
                </span>
                <span id="tel-truck-total" class="px-2.5 py-0.5 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 font-mono text-[10.5px] font-bold flex-shrink-0">0 Truk</span>
            </div>
            <div id="tel-dock-pills" class="flex flex-wrap gap-1.5 text-[11px] font-mono">
                <span class="text-slate-400">Memuat data dock...</span>
            </div>
        </div>

        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col justify-between gap-2.5 h-full">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <i class="fa-solid fa-shield-halved text-emerald-600"></i>
                    <span>AI AVSEC (<code class="font-mono text-emerald-700">avsec_agent</code>)</span>
                </span>
                <span id="tel-avsec-ai-total" class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono text-[10.5px] font-bold flex-shrink-0">0 Audit</span>
            </div>
            <p id="tel-avsec-ai-detail" class="text-xs font-mono font-bold text-[#0F2942]">Memuat keputusan AI AVSEC...</p>
        </div>

        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col justify-between gap-2.5 h-full">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <i class="fa-solid fa-scale-balanced text-indigo-600"></i>
                    <span>AI Loadmaster (<code class="font-mono text-indigo-700">loadmaster_agent</code>)</span>
                </span>
                <span id="tel-lm-ai-total" class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono text-[10.5px] font-bold flex-shrink-0">0 Audit</span>
            </div>
            <p id="tel-lm-ai-detail" class="text-xs font-mono font-bold text-[#0F2942]">Memuat validasi berat &amp; ULD...</p>
        </div>
    </div>

    <!-- Middle Row: Charts & Flight Status (Proporsi Seimbang Tanpa Ruang Kosong) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-stretch">
        
        <!-- Chart 1: Commodity Types -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col h-full">
            <div class="pb-3 mb-4 border-b border-gray-100 flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-chart-pie text-[#1E4E79]"></i>
                        Komposisi Kargo per Komoditas
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Distribusi jenis kargo pada manifes aktif</p>
                </div>
                <span class="px-2 py-0.5 rounded-md bg-sky-50 text-[#1E4E79] border border-sky-200 text-[10px] font-bold font-mono flex-shrink-0">Live</span>
            </div>
            <div class="flex-1 flex items-center justify-center min-h-[240px]">
                <div class="w-full h-56 relative flex items-center justify-center">
                    <canvas id="commodityChart"></canvas>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between text-[11px] text-slate-500">
                <span>Klasifikasi IATA / GS1</span>
                <a href="cargo_input" class="text-[#1E4E79] hover:text-[#A1D0F7] font-bold inline-flex items-center gap-1">
                    <span>Input Kargo</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>

        <!-- Chart 2: ULD Capacities -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col h-full">
            <div class="pb-3 mb-4 border-b border-gray-100 flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-chart-bar text-[#1E4E79]"></i>
                        Status Utilisasi Kontainer ULD
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Kondisi muatan (Empty, Loading, Full, Loaded)</p>
                </div>
                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-gray-200 text-[10px] font-bold font-mono flex-shrink-0"><?= count($ulds) ?> Unit</span>
            </div>
            <div class="flex-1 flex items-center justify-center min-h-[240px]">
                <div class="w-full h-56 relative">
                    <canvas id="uldWeightChart"></canvas>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between text-[11px] text-slate-500">
                <span>PMC &amp; AKE Fleet</span>
                <a href="layout_3d" class="text-[#1E4E79] hover:text-[#A1D0F7] font-bold inline-flex items-center gap-1">
                    <span>Lihat Denah 3D</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>

        <!-- Panel 3: Active Flights & Loadsheet Status -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col h-full">
            <div class="pb-3 mb-4 border-b border-gray-100 flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-plane-departure text-[#1E4E79]"></i>
                        Jadwal Penerbangan &amp; Manifes
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Monitoring kapasitas dan loadsheet pesawat</p>
                </div>
                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold font-mono flex-shrink-0"><?= count($flights) ?> Rute</span>
            </div>
            
            <div class="flex-1 space-y-2.5 max-h-[268px] overflow-y-auto pr-1.5 dash-thin-scroll">
                <?php foreach ($flights as $f): ?>
                    <div class="p-3 rounded-xl bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 border border-gray-200/90 text-xs hover:border-[#A1D0F7] transition-all">
                        <div class="flex items-center justify-between">
                            <span class="font-extrabold text-sm text-[#0F2942]"><?= htmlspecialchars($f['flight_number']) ?></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $f['status'] === 'CLOSED' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-emerald-100 text-emerald-800 border border-emerald-300' ?>">
                                <?= htmlspecialchars($f['status']) ?>
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-1">
                            Rute: <strong class="text-[#0F2942]"><?= htmlspecialchars($f['origin']) ?> &rarr; <?= htmlspecialchars($f['destination']) ?></strong>
                        </p>
                        <div class="mt-1.5 flex items-center justify-between text-[10.5px] text-slate-500">
                            <span>Pesawat: <strong class="text-slate-700"><?= htmlspecialchars($f['aircraft_type']) ?></strong></span>
                            <span class="font-mono text-[#1E4E79] font-bold"><?= number_format($f['current_total_weight_kg']) ?> / <?= number_format($f['max_cargo_weight_kg']) ?> kg</span>
                        </div>
                        <div class="w-full bg-gray-200 h-1.5 rounded-full mt-1.5 overflow-hidden">
                            <?php 
                                $pct = $f['max_cargo_weight_kg'] > 0 ? min(100, round(($f['current_total_weight_kg'] / $f['max_cargo_weight_kg']) * 100)) : 0;
                            ?>
                            <div class="bg-gradient-to-r from-[#BAE9F4] to-[#1E4E79] h-full rounded-full transition-all" style="width: <?= $pct ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-4 pt-3 border-t border-gray-100">
                <a href="simulation" class="block text-center py-2 px-3 rounded-xl bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 hover:bg-sky-50 text-[#1E4E79] hover:text-[#0F2942] text-xs font-bold border border-gray-200 hover:border-sky-300 transition-all shadow-xs">
                    <i class="fa-solid fa-arrow-up-right-from-square mr-1"></i> Buka Simulasi Pemuatan ULD
                </a>
            </div>
        </div>

    </div>

    <!-- Active Cargo Shipments Table (InJourney Modern Clean Table) -->
    <div class="bg-white rounded-2xl border border-gray-200/85 shadow-sm overflow-hidden">
        <div class="p-5 lg:p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-extrabold text-[#0F2942] flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-[#1E4E79]"></i>
                    Daftar Kargo Masuk &amp; Status Tahapan Terkini
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Pilih kargo untuk melanjutkan atau menguji simulasinya di laboratorium sistem</p>
            </div>
            <a href="database_viewer?table=cargo_shipments" class="text-xs text-[#1E4E79] hover:text-[#A1D0F7] font-bold flex items-center gap-1 self-start sm:self-auto">
                <span>Buka di Database Explorer</span>
                <i class="fa-solid fa-chevron-right text-[10px]"></i>
            </a>
        </div>

        <div class="overflow-x-auto dash-thin-scroll">
            <table class="w-full mobile-card-table text-left text-xs text-slate-600">
                <thead class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 text-slate-600 font-bold border-b border-gray-200 uppercase text-[10.5px] tracking-wider">
                    <tr>
                        <th class="py-3.5 px-5">AWB &amp; ID Kargo</th>
                        <th class="py-3.5 px-5">GS1 SSCC (18-Digit)</th>
                        <th class="py-3.5 px-5">Shipper &amp; Komoditas</th>
                        <th class="py-3.5 px-5">Koli / Berat</th>
                        <th class="py-3.5 px-5">Tahapan &amp; Status</th>
                        <th class="py-3.5 px-5">Alokasi Dock / ULD</th>
                        <th class="py-3.5 px-5 text-center">Aksi Simulasi</th>
                    </tr>
                </thead>
                <tbody id="dashboard-cargo-tbody" class="divide-y divide-gray-100 font-mono text-[11.5px]">
                    <?php if (empty($cargos)): ?>
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-500 font-sans">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-xl">
                                    <i class="fa-solid fa-box-open"></i>
                                </div>
                                <p class="font-bold text-slate-600 text-sm">Belum ada data kargo aktif</p>
                                <p class="text-xs text-slate-400 mt-1 mb-4">Input data truk &amp; kargo satu kali di Single Entry untuk memulai simulasi.</p>
                                <a href="cargo_input" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] text-xs font-bold shadow-sm transition-all">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>Input Kargo</span>
                                </a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($cargos as $c): ?>
                            <tr class="hover:bg-sky-50/40 transition-colors">
                                <td class="py-3.5 px-5">
                                    <div class="font-extrabold text-[#0F2942]"><?= htmlspecialchars($c['awb_number']) ?></div>
                                    <div class="flex items-center gap-1.5 mt-0.5">
                                        <span class="text-[10px] text-slate-400 font-mono"><?= htmlspecialchars($c['id']) ?></span>
                                        <button type="button" onclick="viewDashboardMasterPayload('<?= htmlspecialchars((string)$c['id'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars((string)$c['awb_number'], ENT_QUOTES, 'UTF-8') ?>')" class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 hover:bg-sky-100 text-[#1E4E79] font-mono text-[9.5px] font-bold border border-sky-200 transition-colors cursor-pointer" title="Lihat Master JSON Payload Kargo Ini">
                                            <i class="fa-solid fa-code mr-1"></i>CMP-<?= substr($c['id'], -3) ?>
                                        </button>
                                    </div>
                                </td>
                                <td class="py-3.5 px-5">
                                    <span class="text-[#1E4E79] font-bold"><?= htmlspecialchars($c['sscc']) ?></span>
                                    <span class="text-[10px] text-slate-400 block font-mono">GTIN: <?= htmlspecialchars($c['gtin']) ?></span>
                                </td>
                                <td class="py-3.5 px-5 font-sans">
                                    <div class="text-slate-800 font-bold"><?= htmlspecialchars($c['shipper']) ?></div>
                                    <div class="text-[11px] text-slate-500 truncate max-w-xs"><?= htmlspecialchars($c['description']) ?></div>
                                </td>
                                <td class="py-3.5 px-5">
                                    <span class="text-slate-900 font-bold"><?= $c['quantity'] ?> koli</span>
                                    <span class="text-[10.5px] text-slate-500 block"><?= number_format($c['actual_weight_kg'] ?? $c['declared_weight_kg'], 1) ?> kg</span>
                                </td>
                                <td class="py-3.5 px-5 font-sans">
                                    <div class="flex items-center space-x-2">
                                        <span class="w-6 h-6 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 text-[11px] font-bold flex items-center justify-center font-mono">
                                            <?= $c['current_stage'] ?>
                                        </span>
                                        <?php
                                            $badgeClass = 'bg-slate-100 text-slate-700 border-slate-300';
                                            $statusLabel = $c['status'];
                                            if ($c['status'] === 'CLEARED') $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                                            elseif ($c['status'] === 'SUSPECT') $badgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                                            elseif ($c['status'] === 'RETURNED_TO_TRUCK') {
                                                $badgeClass = 'bg-orange-100 text-orange-900 border-orange-300';
                                                $statusLabel = 'DITOLAK · Kembali ke Truk';
                                            }
                                            elseif ($c['status'] === 'LOADED') {
                                                $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                                                $statusLabel = 'LOADED · Terkirim';
                                            }
                                            elseif ($c['status'] === 'ALLOCATED') $badgeClass = 'bg-blue-100 text-blue-800 border-blue-300';
                                        ?>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border <?= $badgeClass ?>">
                                            <?= htmlspecialchars($statusLabel) ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-5 font-sans">
                                    <div class="text-slate-700">Dock: <span class="text-[#1E4E79] font-bold font-mono"><?= htmlspecialchars($c['dock_slot'] ?? '-') ?></span></div>
                                    <div class="text-[10.5px] text-slate-400 font-mono">ULD: <?= htmlspecialchars($c['uld_code'] ?? 'Belum Di-build') ?></div>
                                </td>
                                <td class="py-3.5 px-5 text-center font-sans space-x-1">
                                    <a href="simulation?cargo_id=<?= urlencode($c['id']) ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-[#1E4E79] text-[#1E4E79] hover:text-white border border-sky-200 hover:border-[#1E4E79] text-xs font-bold transition-all shadow-sm" title="Lanjutkan Simulasi 7-Tahap">
                                        <i class="fa-solid fa-play mr-1.5 text-[10px]"></i> Simulasi
                                    </a>
                                    <button type="button" onclick="viewDashboardMasterPayload('<?= htmlspecialchars((string)$c['id'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars((string)$c['awb_number'], ENT_QUOTES, 'UTF-8') ?>')" class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold border border-gray-200 transition-all shadow-sm cursor-pointer" title="Lihat Master JSON Payload (Hardware Surrogate)">
                                        <i class="fa-solid fa-file-code text-[#1E4E79]"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    </div><!-- /#panel-operational -->

    <!-- ═══════════════════════════════════════════════════════════════════════════
         PANEL 2: PERAMALAN THROUGHPUT (MAE/MAPE) & EFISIENSI CYCLE TIME
         ═══════════════════════════════════════════════════════════════════════════ -->
    <div id="panel-forecasting" class="dash-panel space-y-6">

        <!-- Forecasting & Cycle Time Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">

            <!-- Left (7 cols): Real MySQL Throughput Forecasting Chart + Interactive MAE/MAPE Controls -->
            <div class="lg:col-span-7 bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col gap-4 h-full">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-gray-100">
                    <h3 class="text-base font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-chart-line text-[#1E4E79]"></i>
                        Peramalan Volume &amp; Tonase Kargo Nyata DB (MAE &amp; MAPE)
                    </h3>
                    <span id="fc-eval-window-badge" class="text-[10.5px] font-mono font-bold px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 self-start sm:self-auto flex-shrink-0">
                        Evaluasi Live DB
                    </span>
                </div>

                <!-- Interactive Series Mode, Method & Alpha Controls -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200/80 grid grid-cols-1 sm:grid-cols-12 gap-3.5 items-center text-xs">
                    <div class="sm:col-span-4">
                        <label for="forecastSeriesMode" class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                            Sumber Seri Nyata (MySQL)
                        </label>
                        <select id="forecastSeriesMode" onchange="recomputeForecastUI(event)" class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-bold text-[#0F2942] focus:outline-none focus:ring-2 focus:ring-[#A1D0F7]">
                            <option value="daily" selected>Per Tanggal Operasi DB</option>
                            <option value="shipment">Per Transaksi e-AWB DB</option>
                        </select>
                    </div>
                    <div class="sm:col-span-4">
                        <label for="forecastMethodSelect" class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                            Metode Peramalan Utama
                        </label>
                        <select id="forecastMethodSelect" onchange="recomputeForecastUI()" class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-bold text-[#0F2942] focus:outline-none focus:ring-2 focus:ring-[#A1D0F7]">
                            <option value="ses" selected>Exponential Smoothing (SES)</option>
                            <option value="ma3">Moving Average (MA-3)</option>
                        </select>
                    </div>
                    <div class="sm:col-span-4" id="sesAlphaControlWrap">
                        <div class="flex items-center justify-between mb-1">
                            <label for="forecastAlphaRange" class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500">
                                Alpha (&alpha;)
                            </label>
                            <span id="forecastAlphaLabel" class="font-mono font-black text-[#1E4E79] bg-sky-50 px-2 py-0.5 rounded border border-sky-200">0.35</span>
                        </div>
                        <input type="range" id="forecastAlphaRange" min="0.10" max="0.90" step="0.05" value="0.35" oninput="recomputeForecastUI()" class="w-full accent-[#1E4E79] cursor-pointer">
                        <div class="flex justify-between text-[9.5px] text-slate-400 font-mono">
                            <span>0.10</span>
                            <span>0.50</span>
                            <span>0.90</span>
                        </div>
                    </div>
                </div>

                <!-- Chart Container (Flex-grow agar tidak meninggalkan ruang kosong saat kolom kanan lebih tinggi) -->
                <div class="flex-1 min-h-[250px] relative">
                    <canvas id="forecastChart"></canvas>
                </div>

                <!-- Forecast Metrics Comparison Strip -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3.5 border-t border-gray-100 text-xs">
                    <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-200">
                        <span class="text-[10px] font-bold uppercase text-[#1E4E79] block">MAE Model Aktif</span>
                        <span id="fc-detail-mae" class="text-lg font-black text-[#0F2942] font-mono">- kg</span>
                    </div>
                    <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200">
                        <span class="text-[10px] font-bold uppercase text-amber-700 block">MAPE Model Aktif</span>
                        <span id="fc-detail-mape" class="text-lg font-black text-amber-700 font-mono">- %</span>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200">
                        <span id="fc-next-title" class="text-[10px] font-bold uppercase text-emerald-700 block">Prediksi Berikutnya</span>
                        <span id="fc-detail-next" class="text-lg font-black text-emerald-700 font-mono">- kg</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span id="fc-ake-title" class="text-[10px] font-bold uppercase text-slate-500 block">Alokasi ULD AKE</span>
                        <span id="fc-detail-ake" class="text-lg font-black text-[#0F2942] font-mono">- unit</span>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-[#0F2942] text-slate-200 text-[11px] font-mono flex flex-wrap items-center justify-between gap-2">
                    <span>Rumus: <strong class="text-sky-300">MAE</strong> = &Sigma;|A<sub>t</sub> &minus; F<sub>t</sub>|/n &nbsp;|&nbsp; <strong class="text-amber-300">MAPE</strong> = (100%/n)&Sigma;|(A<sub>t</sub> &minus; F<sub>t</sub>)/A<sub>t</sub>|</span>
                    <span id="fc-compare-badge" class="text-[10px] text-emerald-300">SES vs MA-3 aktif</span>
                </div>
            </div>

            <!-- Right (5 cols): Cycle Time As-Is vs To-Be + Weight Records Live Accuracy -->
            <div class="lg:col-span-5 flex flex-col gap-5">

                <!-- Cycle Time Comparison Card -->
                <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-4">
                    <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                                <i class="fa-solid fa-clock text-[#1E4E79]"></i>
                                Analisis Cycle Time per Tahap (As-Is vs To-Be)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Total waktu Gate-to-Ramp: 120 mnt &rarr; 22 mnt (-81.7%)</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold font-mono flex-shrink-0">
                            SLA &le; 45 mnt
                        </span>
                    </div>

                    <div class="h-52 relative">
                        <canvas id="cycleTimeChart"></canvas>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200/80 text-xs flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Eksekusi Digital Live (Database scan_logs)</span>
                            <span id="ct-live-db-summary" class="font-mono font-bold text-[#0F2942] text-xs">Memuat log...</span>
                        </div>
                        <span id="ct-completed-badge" class="px-2.5 py-1 rounded-lg bg-sky-50 text-[#1E4E79] border border-sky-200 font-mono text-[10.5px] font-bold">0 Selesai</span>
                    </div>
                </div>

                <!-- Weight Verification Accuracy Card (Live MySQL weight_records) -->
                <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex-1 flex flex-col justify-between gap-3">
                    <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                                <i class="fa-solid fa-weight-scale text-indigo-600"></i>
                                Akurasi Deklarasi vs Smart Scale (Live DB)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Dihitung langsung dari tabel <code class="font-mono text-[#1E4E79]">weight_records</code></p>
                        </div>
                        <span id="wacc-sample-badge" class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-mono font-bold flex-shrink-0">n = 0</span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 sm:gap-2.5 text-center text-xs">
                        <div class="p-2 sm:p-3 rounded-xl bg-slate-50 border border-gray-200/80">
                            <span class="text-[9.5px] sm:text-[10px] font-bold text-slate-400 uppercase block">MAE Berat</span>
                            <span id="wacc-mae" class="text-sm sm:text-lg font-black text-[#0F2942] font-mono tabular-nums">- kg</span>
                        </div>
                        <div class="p-2 sm:p-3 rounded-xl bg-indigo-50/70 border border-indigo-200">
                            <span class="text-[9.5px] sm:text-[10px] font-bold text-indigo-600 uppercase block">MAPE Berat</span>
                            <span id="wacc-mape" class="text-sm sm:text-lg font-black text-indigo-700 font-mono tabular-nums">- %</span>
                        </div>
                        <div class="p-2 sm:p-3 rounded-xl bg-slate-50 border border-gray-200/80">
                            <span class="text-[9.5px] sm:text-[10px] font-bold text-slate-400 uppercase block">RMSE Berat</span>
                            <span id="wacc-rmse" class="text-sm sm:text-lg font-black text-slate-700 font-mono tabular-nums">- kg</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600 pt-2 border-t border-gray-100">
                        <span>Lolos Toleransi IATA (&plusmn;5%): <strong id="wacc-within-count" class="text-emerald-700 font-mono">0</strong></span>
                        <span>Peringatan Deviasi / e-CCA: <strong id="wacc-disc-count" class="text-amber-700 font-mono">0</strong></span>
                    </div>
                </div>

            </div>
        </div>

        <!-- OTIF & Cycle Time Stage Breakdown Table -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100">
                <div>
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-table-list text-[#1E4E79]"></i>
                        Rincian Pengukuran OTIF &amp; Cycle Time per Tahap Operasional
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Perbandingan metode manual terisolasi (As-Is) vs integrasi Zero Re-entry (To-Be)</p>
                </div>
                <div id="otif-breakdown-pills" class="flex flex-wrap items-center gap-2 text-[11px] font-mono">
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">On-Time: -</span>
                    <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold">In-Full: -</span>
                    <span class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold">Karantina AVSEC: -</span>
                </div>
            </div>

            <div class="overflow-x-auto dash-thin-scroll rounded-xl border border-gray-100">
                <table class="w-full mobile-card-table text-left text-xs">
                    <thead class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 text-slate-600 font-bold uppercase text-[10.5px] border-b border-gray-200">
                        <tr>
                            <th class="py-3 px-4">Tahapan Alur Data</th>
                            <th class="py-3 px-4">Sistem Terintegrasi</th>
                            <th class="py-3 px-4 text-right">Log DB (<code class="font-mono text-[#1E4E79]">scan_logs</code>)</th>
                            <th class="py-3 px-4 text-right">Jeda Step DB</th>
                            <th class="py-3 px-4 text-right">As-Is Manual (Mnt)</th>
                            <th class="py-3 px-4 text-right">To-Be Otomatis (Mnt)</th>
                            <th class="py-3 px-4 text-right">Hemat Waktu</th>
                        </tr>
                    </thead>
                    <tbody id="cycleBreakdownTbody" class="divide-y divide-gray-100 text-[11.5px]">
                        <tr><td colspan="7" class="py-4 text-center text-slate-400">Memuat rincian tahapan...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div><!-- /#panel-forecasting -->

    <!-- ═══════════════════════════════════════════════════════════════════════════
         PANEL 3: KALKULATOR FINANSIAL & ANALISIS KELAYAKAN ROI (CAPEX / OPEX)
         ═══════════════════════════════════════════════════════════════════════════ -->
    <div id="panel-financial" class="dash-panel space-y-6">

        <!-- Header & Scale Preset Bar -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-4 sm:p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-4">
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <span class="w-2 h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-emerald-500 to-[#1E4E79]"></span>
                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                        <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] tracking-tight leading-snug">Kalkulator Finansial &amp; Kelayakan Investasi (CAPEX / OPEX / ROI)</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase whitespace-nowrap flex-shrink-0">Tersinkronisasi Proyek</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 xl:justify-end flex-shrink-0">
                    <button type="button" onclick="applyFinancialPreset('live_db')" id="btn-preset-live_db" class="px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] font-bold text-[11px] sm:text-xs shadow-sm transition-all cursor-pointer">
                        <i class="fa-solid fa-database mr-1.5"></i>Sync Data DB Live
                    </button>
                    <button type="button" onclick="applyFinancialPreset('fleet_target')" id="btn-preset-fleet_target" class="px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-[11px] sm:text-xs border border-gray-300 transition-all cursor-pointer">
                        <i class="fa-solid fa-plane-departure mr-1.5 text-[#1E4E79]"></i>Target 2 Armada (GA-707 &amp; SQ-801)
                    </button>
                    <button type="button" onclick="applyFinancialPreset('hub')" id="btn-preset-hub" class="px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-[11px] sm:text-xs border border-gray-300 transition-all cursor-pointer">
                        <i class="fa-solid fa-warehouse mr-1.5 text-[#1E4E79]"></i>Ekspansi Hub Besar (8 Dock)
                    </button>
                    <button type="button" onclick="exportFinancialCsv()" class="px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-[11px] sm:text-xs border border-emerald-200 transition-all cursor-pointer" title="Ekspor proyeksi arus kas 5 tahun ke CSV">
                        <i class="fa-solid fa-file-csv mr-1.5"></i>CSV
                    </button>
                </div>
            </div>

            <!-- Banner Audit Integrasi Data DB ke Parameter Kalkulator -->
            <div id="fin-sync-banner" class="p-3 rounded-xl bg-sky-50/70 border border-sky-200/80 text-[11px] font-mono text-[#0F2942] flex flex-wrap items-center gap-x-5 gap-y-1.5">
                <span>Menyinkronkan baseline dari MySQL <code class="font-bold">air_cargo_db</code>...</span>
            </div>
        </div>

        <!-- Financial Output Summary Strip (4 Highlight Cards) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="bg-white p-5 rounded-2xl border border-gray-200/90 shadow-sm">
                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 block">Total Investasi Awal (CAPEX)</span>
                <h3 id="fin-out-capex" class="text-2xl lg:text-3xl font-black text-[#0F2942] font-mono mt-1.5">-</h3>
                <p id="fin-out-opex-sub" class="text-[11px] text-slate-500 mt-1">OPEX Tahunan: -</p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-gray-200/90 shadow-sm">
                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 block">Penghematan Bersih / Tahun</span>
                <h3 id="fin-out-net" class="text-2xl lg:text-3xl font-black text-emerald-600 font-mono mt-1.5">-</h3>
                <p id="fin-out-gross-sub" class="text-[11px] text-slate-500 mt-1">Gross Savings: - / thn</p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-gray-200/90 shadow-sm">
                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 block">Payback Period (Titik Impas)</span>
                <h3 id="fin-out-payback" class="text-2xl lg:text-3xl font-black text-[#1E4E79] font-mono mt-1.5">-</h3>
                <p id="fin-out-bcr-sub" class="text-[11px] text-slate-500 mt-1">BCR (5 Thn, r=10%): -</p>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-gray-200/90 shadow-sm">
                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 block">ROI Kumulatif (3 Thn / 5 Thn)</span>
                <h3 id="fin-out-roi" class="text-2xl lg:text-3xl font-black text-amber-600 font-mono mt-1.5">-</h3>
                <p id="fin-out-npv-sub" class="text-[11px] text-slate-500 mt-1">NPV (5 Thn, 10%): -</p>
            </div>
        </div>

        <!-- Calculator Inputs + Break-Even Chart Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">

            <!-- Left (5 cols): Editable Assumptions & CAPEX/OPEX Inputs -->
            <div class="lg:col-span-5 min-w-0 bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-3.5 sm:p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-5 text-xs">
                <div>
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="fa-solid fa-sliders text-[#1E4E79]"></i>
                        Parameter Operasional &amp; Biaya (Dapat Diubah)
                    </h3>
                </div>

                <!-- Group A: Operational Baseline -->
                <div class="space-y-3 p-3.5 sm:p-4 rounded-xl bg-slate-50 border border-gray-200/80">
                    <span class="text-[10.5px] font-extrabold uppercase tracking-wider text-[#1E4E79] block">A. Skala Operasi Terminal (As-Is vs To-Be)</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-tons-day">Tonase/Hari (Ton)</label>
                            <input type="number" id="fin-tons-day" min="0.1" step="0.01" value="1.73" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-awb-day">e-AWB/Hari</label>
                            <input type="number" id="fin-awb-day" min="0.1" step="0.1" value="4.9" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-tariff-kg">Tarif Handling (Rp/kg)</label>
                            <input type="number" id="fin-tariff-kg" min="100" step="50" value="1850" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-leakage-pct">Weight Leakage (%) <span class="text-[9px] text-indigo-600 font-normal">MAPE DB</span></label>
                            <input type="number" id="fin-leakage-pct" min="0" max="15" step="0.01" value="1.17" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-delay-cases">Kasus Delay/Bulan</label>
                            <input type="number" id="fin-delay-cases" min="0" step="1" value="5" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-delay-cost">Denda/Kasus (Rp Juta)</label>
                            <input type="number" id="fin-delay-cost" min="0" step="0.5" value="4.5" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-misroute-cases">Salah Kirim/Karantina/Bln</label>
                            <input type="number" id="fin-misroute-cases" min="0" step="1" value="7" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-labor-fte">Staf Re-entry Terhemat</label>
                            <input type="number" id="fin-labor-fte" min="0" step="1" value="3" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                    </div>
                </div>

                <!-- Group B: CAPEX & OPEX -->
                <div class="space-y-3 p-3.5 sm:p-4 rounded-xl bg-sky-50/50 border border-sky-200/80">
                    <span class="text-[10.5px] font-extrabold uppercase tracking-wider text-[#0F2942] block">B. Rincian CAPEX &amp; OPEX (Dalam Rp Juta)</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-capex-aidc">CAPEX RFID &amp; Scale 15T</label>
                            <input type="number" id="fin-capex-aidc" min="0" step="10" value="320" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-capex-xray">CAPEX X-Ray &amp; AVSEC</label>
                            <input type="number" id="fin-capex-xray" min="0" step="10" value="680" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-capex-asrs">CAPEX Conveyor &amp; ETV/AS-RS</label>
                            <input type="number" id="fin-capex-asrs" min="0" step="10" value="380" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-capex-soft">CAPEX Software, AI &amp; API</label>
                            <input type="number" id="fin-capex-soft" min="0" step="10" value="270" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-[#0F2942]">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-opex-hw">OPEX Maintenance/Thn</label>
                            <input type="number" id="fin-opex-hw" min="0" step="10" value="90" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-rose-700">
                        </div>
                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-1" for="fin-opex-sw">OPEX Cloud &amp; Lisensi/Thn</label>
                            <input type="number" id="fin-opex-sw" min="0" step="10" value="70" oninput="recalculateFinancials()" class="w-full px-3 py-1.5 rounded-lg border border-gray-300 bg-white font-mono font-bold text-rose-700">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right (7 cols): Savings Breakdown + 5-Year Break-Even Chart + Cashflow Table -->
            <div class="lg:col-span-7 min-w-0 flex flex-col gap-5">

                <!-- Break-Even Chart Card -->
                <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-3.5 sm:p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                                <i class="fa-solid fa-chart-area text-emerald-600"></i>
                                Proyeksi Arus Kas Kumulatif &amp; Break-Even Point (5 Tahun)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Titik perpotongan garis 0 menandakan modal CAPEX sudah kembali (Payback)</p>
                        </div>
                        <span id="fin-bep-badge" class="px-3 py-1 rounded-full text-[10.5px] font-mono font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 flex-shrink-0">
                            BEP: - Bulan
                        </span>
                    </div>

                    <div class="h-60 relative">
                        <canvas id="roiBreakEvenChart"></canvas>
                    </div>
                </div>

                <!-- Annual Savings Breakdown & 5-Year Cashflow Table -->
                <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex-1 flex flex-col justify-between gap-4">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2 pb-2.5 border-b border-gray-100">
                            <i class="fa-solid fa-piggy-bank text-[#1E4E79]"></i>
                            Rincian Sumber Efisiensi Biaya Tahunan &amp; Proyeksi 5 Tahun
                        </h3>

                        <div id="finSavingsBreakdownGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs mt-4">
                            <!-- Rendered via JS -->
                        </div>
                    </div>

                    <div class="overflow-x-auto dash-thin-scroll rounded-xl border border-gray-100">
                        <table class="w-full mobile-card-table text-left text-xs">
                            <thead class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 text-slate-600 font-bold uppercase text-[10px] border-b border-gray-200">
                                <tr>
                                    <th class="py-2.5 px-3">Tahun</th>
                                    <th class="py-2.5 px-3 text-right">CAPEX / OPEX</th>
                                    <th class="py-2.5 px-3 text-right">Penghematan Bruto</th>
                                    <th class="py-2.5 px-3 text-right">Arus Kas Bersih</th>
                                    <th class="py-2.5 px-3 text-right">Kumulatif</th>
                                </tr>
                            </thead>
                            <tbody id="finCashflowTbody" class="divide-y divide-gray-100 font-mono text-[11px]">
                                <!-- Rendered via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

    </div><!-- /#panel-financial -->

</div>

</div>

<!-- Dashboard Scripts -->
<script>
    let commChart = null;
    let uldChart = null;
    let forecastChart = null;
    let cycleTimeChart = null;
    let roiChart = null;
    let cachedDashboardStats = null;
    let currentDashboardPanel = 'all';
    let lastFinancialExportRows = [];
    let hasSyncedFinancialBaseline = false;
    let activeFinancialPreset = 'live_db';

    let FINANCIAL_PRESETS = {
        live_db: {
            tonsDay: 1.73, awbDay: 4.9, tariffKg: 1850, leakagePct: 1.17,
            delayCases: 5, delayCost: 4.5, misrouteCases: 7, laborFte: 3,
            capexAidc: 320, capexXray: 680, capexAsrs: 380, capexSoft: 270,
            opexHw: 90, opexSw: 70
        },
        fleet_target: {
            tonsDay: 41.0, awbDay: 115, tariffKg: 1500, leakagePct: 1.17,
            delayCases: 14, delayCost: 5.0, misrouteCases: 10, laborFte: 6,
            capexAidc: 550, capexXray: 1050, capexAsrs: 950, capexSoft: 550,
            opexHw: 200, opexSw: 160
        },
        hub: {
            tonsDay: 120, awbDay: 337, tariffKg: 1350, leakagePct: 1.17,
            delayCases: 38, delayCost: 6.5, misrouteCases: 26, laborFte: 18,
            capexAidc: 1800, capexXray: 3800, capexAsrs: 4200, capexSoft: 1700,
            opexHw: 650, opexSw: 500
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        refreshDashboardData();
        recalculateFinancials();
        setInterval(() => {
            if (!document.hidden && (typeof Swal === 'undefined' || !Swal.isVisible())) {
                refreshDashboardData(false);
            }
        }, 4000);
        try {
            const dashCh = new BroadcastChannel('aircargo_live_sim');
            dashCh.onmessage = (evt) => {
                if (evt?.data?.type === 'NEW_CARGO' || evt?.data?.type === 'DB_STAGE_UPDATED') {
                    refreshDashboardData(false);
                }
            };
        } catch (e) {}
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshDashboardData(false);
        });
    });

    function switchDashboardPanel(panelKey, scrollToPanel = false) {
        currentDashboardPanel = panelKey;
        const panels = {
            operational: document.getElementById('panel-operational'),
            forecasting: document.getElementById('panel-forecasting'),
            financial: document.getElementById('panel-financial')
        };

        Object.keys(panels).forEach(k => {
            if (!panels[k]) return;
            if (panelKey === 'all' || panelKey === k) {
                panels[k].classList.remove('hidden');
            } else {
                panels[k].classList.add('hidden');
            }
        });

        ['all', 'operational', 'forecasting', 'financial'].forEach(btnKey => {
            const btn = document.getElementById('dtab-' + btnKey);
            if (!btn) return;
            if (btnKey === panelKey) {
                btn.className = 'dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-extrabold transition-all flex items-center gap-1.5 sm:gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15 cursor-pointer';
            } else {
                btn.className = 'dash-tab-btn px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-1.5 sm:gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200/90 cursor-pointer';
            }
        });

        const modeLabels = {
            all: 'Menampilkan seluruh modul eksekutif',
            operational: 'Fokus: Operasional Pipeline & ULD Live',
            forecasting: 'Fokus: Forecasting (MAE/MAPE) & Cycle Time',
            financial: 'Fokus: Kalkulator Kelayakan Finansial & ROI'
        };
        const lbl = document.getElementById('dashActiveModeLabel');
        if (lbl) {
            lbl.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-[#A1D0F7]"></span>${escapeDashHtml(modeLabels[panelKey] || '')}`;
        }

        if (scrollToPanel && panels[panelKey]) {
            panels[panelKey].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function escapeDashHtml(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function refreshDashboardCargosTable() {
        const tbody = document.getElementById('dashboard-cargo-tbody');
        if (!tbody) return;
        fetch(`api/cargo.php?action=list&_t=${Date.now()}`, { cache: 'no-store' })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.success || !Array.isArray(res.data)) return;
                const rows = res.data;
                if (rows.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="7" class="py-10 text-center text-slate-500 font-sans"><div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-xl"><i class="fa-solid fa-box-open"></i></div><p class="font-bold text-slate-600 text-sm">Belum ada data kargo aktif</p><p class="text-xs text-slate-400 mt-1 mb-4">Input data truk &amp; kargo satu kali di Single Entry untuk memulai simulasi.</p><a href="cargo_input" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] text-xs font-bold shadow-sm transition-all"><i class="fa-solid fa-plus text-[10px]"></i><span>Input Kargo</span></a></td></tr>`;
                    return;
                }
                tbody.innerHTML = rows.map(c => {
                    const wt = Number(c.actual_weight_kg ?? c.declared_weight_kg ?? 0).toFixed(1);
                    let badgeClass = 'bg-slate-100 text-slate-700 border-slate-300';
                    let statusLabel = c.status || 'REGISTERED';
                    if (statusLabel === 'CLEARED') badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                    else if (statusLabel === 'SUSPECT') badgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                    else if (statusLabel === 'RETURNED_TO_TRUCK') {
                        badgeClass = 'bg-orange-100 text-orange-900 border-orange-300';
                        statusLabel = 'DITOLAK · Kembali ke Truk';
                    }
                    else if (statusLabel === 'LOADED') {
                        badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                        statusLabel = 'LOADED · Terkirim';
                    } else if (statusLabel === 'ALLOCATED') badgeClass = 'bg-blue-100 text-blue-800 border-blue-300';
                    return `
                        <tr class="hover:bg-sky-50/40 transition-colors">
                            <td class="py-3.5 px-5">
                                <div class="font-extrabold text-[#0F2942]">${escapeDashHtml(c.awb_number)}</div>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="text-[10px] text-slate-400 font-mono">${escapeDashHtml(c.id)}</span>
                                    <button type="button" onclick="viewDashboardMasterPayload('${escapeDashHtml(c.id)}', '${escapeDashHtml(c.awb_number)}')" class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 hover:bg-sky-100 text-[#1E4E79] font-mono text-[9.5px] font-bold border border-sky-200 transition-colors cursor-pointer"><i class="fa-solid fa-code mr-1"></i>CMP-${escapeDashHtml(String(c.id).slice(-3))}</button>
                                </div>
                            </td>
                            <td class="py-3.5 px-5"><span class="text-[#1E4E79] font-bold">${escapeDashHtml(c.sscc)}</span><span class="text-[10px] text-slate-400 block font-mono">GTIN: ${escapeDashHtml(c.gtin)}</span></td>
                            <td class="py-3.5 px-5 font-sans"><div class="text-slate-800 font-bold">${escapeDashHtml(c.shipper)}</div><div class="text-[11px] text-slate-500 truncate max-w-xs">${escapeDashHtml(c.description)}</div></td>
                            <td class="py-3.5 px-5"><span class="text-slate-900 font-bold">${Number(c.quantity || 1)} koli</span><span class="text-[10.5px] text-slate-500 block">${wt} kg</span></td>
                            <td class="py-3.5 px-5 font-sans"><div class="flex flex-wrap items-center gap-1.5"><span class="w-6 h-6 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 text-[11px] font-bold flex items-center justify-center font-mono flex-shrink-0">${Number(c.current_stage || 1)}</span><span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${badgeClass}">${escapeDashHtml(statusLabel)}</span></div></td>
                            <td class="py-3.5 px-5 font-sans"><div class="text-slate-700">Dock: <span class="text-[#1E4E79] font-bold font-mono">${escapeDashHtml(c.dock_slot || '-')}</span></div><div class="text-[10.5px] text-slate-400 font-mono">ULD: ${escapeDashHtml(c.uld_code || 'Belum Di-build')}</div></td>
                            <td class="py-3.5 px-5 text-center font-sans">
                                <div class="flex flex-wrap items-center justify-start md:justify-center gap-1.5">
                                    <a href="simulation?cargo_id=${encodeURIComponent(c.id)}" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-[#1E4E79] text-[#1E4E79] hover:text-white border border-sky-200 hover:border-[#1E4E79] text-xs font-bold transition-all shadow-sm"><i class="fa-solid fa-play mr-1.5 text-[10px]"></i> Simulasi</a>
                                    <button type="button" onclick="viewDashboardMasterPayload('${escapeDashHtml(c.id)}', '${escapeDashHtml(c.awb_number)}')" class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold border border-gray-200 transition-all shadow-sm cursor-pointer"><i class="fa-solid fa-file-code text-[#1E4E79]"></i></button>
                                </div>
                            </td>
                        </tr>`;
                }).join('');
            })
            .catch(() => {});
    }

    let lastDashStatsSig = '';

    function refreshDashboardData(forceChartRedraw = true) {
        const alphaEl = document.getElementById('forecastAlphaRange');
        const modeEl = document.getElementById('forecastSeriesMode');
        const alpha = alphaEl ? alphaEl.value : '0.35';
        const fcMode = modeEl ? modeEl.value : 'auto';
        refreshDashboardCargosTable();
        fetch(`api/stats.php?alpha=${encodeURIComponent(alpha)}&fc_mode=${encodeURIComponent(fcMode)}&_t=${Date.now()}`, { cache: 'no-store' })
            .then(res => res.json())
            .then(response => {
                if (response.success) {
                    const d = response.data;
                    const newSig = JSON.stringify([d.total_shipments, d.total_logs, d.stages_breakdown, d.avsec_stats, d.uld_stats, d.commodities]);
                    const dataChanged = (newSig !== lastDashStatsSig);
                    lastDashStatsSig = newSig;
                    cachedDashboardStats = d;

                    if (!dataChanged && !forceChartRedraw) return;

                    document.getElementById('stat-total-cargos').textContent = d.total_shipments;
                    document.getElementById('stat-avsec-cleared').textContent = d.avsec_stats.CLEARED || 0;
                    document.getElementById('stat-avsec-suspect').textContent = d.avsec_stats.SUSPECT || 0;

                    for (let s = 1; s <= 7; s++) {
                        const el = document.getElementById('stage-count-' + s);
                        if (el) el.textContent = d.stages_breakdown[s] || 0;
                    }

                    renderCommodityChart(d.commodities);
                    renderUldChart(d.uld_stats);

                    if (d.project_summary) {
                        renderProjectTelemetry(d);
                    }
                    if (d.kpi_metrics) {
                        renderQuantitativeKpis(d.kpi_metrics);
                    }
                    if (d.forecasting) {
                        const selMode = document.getElementById('forecastSeriesMode');
                        if (selMode && d.forecasting.active_mode && !selMode.dataset.userChanged) {
                            selMode.value = d.forecasting.active_mode;
                        }
                        recomputeForecastUI();
                    }
                    if (d.financial_baseline) {
                        FINANCIAL_PRESETS = Object.assign({}, FINANCIAL_PRESETS, d.financial_baseline);
                        renderFinancialSyncBanner(d);
                        if (!hasSyncedFinancialBaseline) {
                            hasSyncedFinancialBaseline = true;
                            applyFinancialPreset('live_db');
                        }
                    }
                }
            })
            .catch(err => console.error('Error fetching stats:', err));
    }

    function renderProjectTelemetry(d) {
        const ps = d.project_summary || {};
        // Top Card 3: ULD live summary
        const uldCntEl = document.getElementById('stat-uld-count');
        const uldSubEl = document.getElementById('stat-uld-sub');
        const activeUlds = ps.ulds_active_count ?? 0;
        const totalUlds = ps.ulds_count ?? 0;
        if (uldCntEl) uldCntEl.textContent = activeUlds;
        if (uldSubEl) {
            const utilPct = ps.uld_net_max_kg > 0 ? Math.round((ps.uld_current_kg / ps.uld_net_max_kg) * 1000) / 10 : 0;
            uldSubEl.innerHTML = `<i class="fa-solid fa-weight-hanging mr-1 text-xs"></i> ${activeUlds}/${totalUlds} Terisi &bull; ${Math.round(ps.uld_current_kg || 0).toLocaleString('id-ID')} kg (${utilPct}%)`;
        }

        // Top Card 4: Flights live summary
        const flCntEl = document.getElementById('stat-flight-count');
        const flSubEl = document.getElementById('stat-flight-sub');
        if (flCntEl) flCntEl.textContent = ps.flights_active_count ?? 0;
        if (flSubEl) {
            const domCnt = ps.domestic_flights_count ?? 0;
            const intlCnt = ps.intl_flights_count ?? 0;
            const totalFl = ps.flights_count ?? ((ps.flight_codes || []).length);
            flSubEl.innerHTML = `<i class="fa-solid fa-plane-up mr-1 text-xs"></i> ${totalFl} Rute (${domCnt} Dom · ${intlCnt} Intl · ${ps.flight_load_factor_pct || 0}%)`;
        }

        // KPI header summary pill
        const pill = document.getElementById('kpi-sync-summary-pill');
        if (pill) {
            pill.textContent = `${d.total_shipments} Kargo · ${(ps.total_cargo_weight_kg || 0).toLocaleString('id-ID')} kg · ${d.total_logs || 0} Scan Logs`;
        }

        // Cross-Module Telemetry Strip
        const trkTotal = document.getElementById('tel-truck-total');
        const dockPills = document.getElementById('tel-dock-pills');
        if (trkTotal) trkTotal.textContent = `${d.total_trucks || 0} Truk`;
        if (dockPills && ps.dock_breakdown) {
            const entries = Object.entries(ps.dock_breakdown);
            dockPills.innerHTML = entries.length
                ? entries.map(([dock, cnt]) => `<span class="px-2.5 py-1 rounded-lg bg-slate-50 border border-gray-200 text-[#0F2942] font-bold">${dock}: <span class="text-[#1E4E79]">${cnt}</span></span>`).join('')
                : '<span class="text-slate-400">Belum ada dock tercatat</span>';
        }

        const avAiTotal = document.getElementById('tel-avsec-ai-total');
        const avAiDet = document.getElementById('tel-avsec-ai-detail');
        const avAi = ps.avsec_ai || {};
        if (avAiTotal) avAiTotal.textContent = `${avAi.total || 0} Audit AI`;
        if (avAiDet) {
            avAiDet.textContent = avAi.total > 0
                ? `${avAi.cleared} Cleared / ${avAi.suspect} Suspect · Avg Risk ${avAi.avg_risk_score} · Conf ${avAi.avg_confidence}%`
                : 'Belum ada audit AI AVSEC tercatat';
        }

        const lmTotal = document.getElementById('tel-lm-ai-total');
        const lmDet = document.getElementById('tel-lm-ai-detail');
        const lmAi = ps.loadmaster_ai || {};
        if (lmTotal) lmTotal.textContent = `${lmAi.total || 0} Audit AI`;
        if (lmDet) {
            lmDet.textContent = lmAi.total > 0
                ? `Conf ${lmAi.avg_confidence}% · ${lmAi.uld_overload} Overload · Net ULD ${Math.round(ps.uld_current_kg || 0).toLocaleString('id-ID')} kg`
                : 'Belum ada audit AI Loadmaster tercatat';
        }
    }

    function renderFinancialSyncBanner(d) {
        const banner = document.getElementById('fin-sync-banner');
        if (!banner) return;
        const ps = d.project_summary || {};
        const wa = (d.kpi_metrics && d.kpi_metrics.weight_accuracy) ? d.kpi_metrics.weight_accuracy : {};
        const totalTons = ((ps.total_cargo_weight_kg || 0) / 1000).toFixed(2);
        const avgDailyTons = ((ps.avg_daily_kg || 0) / 1000).toFixed(2);
        const mapeStr = wa.has_data ? `${wa.mape_pct.toFixed(2)}% (n=${wa.sample_size})` : '-';
        const fleetTons = ((ps.flight_max_kg || 0) / 1000).toFixed(0);
        const activeDocksUsed = ps.dock_breakdown ? Object.keys(ps.dock_breakdown).length : 0;
        banner.innerHTML = `
            <span><i class="fa-solid fa-link text-[#1E4E79] mr-1"></i><strong>Live DB:</strong> ${d.total_shipments} AWB (${totalTons} Ton di ${ps.active_operational_days || 0} Tgl)</span>
            <span><strong>Rata² Harian:</strong> ${avgDailyTons} T/hr · ${ps.avg_daily_awb || 0} AWB/hr</span>
            <span><strong>Leakage (MAPE Scale):</strong> ${mapeStr}</span>
            <span><strong>Armada:</strong> ${ps.flights_count || 0} Rute (${fleetTons} Ton) · ${activeDocksUsed} Dock Aktif</span>
        `;
    }

    function renderQuantitativeKpis(kpi) {
        // 1. OTIF Card & Pills
        const otif = kpi.otif || {};
        const otifPctEl = document.getElementById('stat-otif-pct');
        const otifSubEl = document.getElementById('stat-otif-sub');
        const avCleanEl = document.getElementById('stat-avsec-clean-rate');
        if (otif.has_data) {
            if (otifPctEl) otifPctEl.textContent = otif.otif_rate_pct.toFixed(1) + '%';
            if (otifSubEl) otifSubEl.textContent = `${otif.otif_compliant_count}/${otif.evaluated_count} Loaded · ${otif.suspect_quarantined_count} Karantina · ${otif.in_progress_count} Proses`;
        } else {
            if (otifPctEl) otifPctEl.textContent = '0.0%';
            if (otifSubEl) otifSubEl.textContent = 'Belum ada kargo selesai (LOADED)';
        }
        if (avCleanEl) {
            avCleanEl.innerHTML = otif.avsec_clearance_rate_pct !== null && otif.avsec_clearance_rate_pct !== undefined
                ? `Lolos AVSEC: <strong class="text-[#0F2942]">${otif.avsec_clearance_rate_pct.toFixed(1)}%</strong>`
                : 'Lolos AVSEC: -';
        }

        const otifPills = document.getElementById('otif-breakdown-pills');
        if (otifPills) {
            const onTimeStr = otif.has_data ? `${otif.on_time_pct.toFixed(1)}% (${otif.on_time_count}/${otif.evaluated_count})` : 'Belum ada';
            const inFullStr = otif.has_data ? `${otif.in_full_pct.toFixed(1)}% (${otif.in_full_count}/${otif.evaluated_count})` : 'Belum ada';
            otifPills.innerHTML = `
                <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">On-Time: ${onTimeStr}</span>
                <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold">In-Full: ${inFullStr}</span>
                <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 border border-sky-200 font-bold">Selesai E2E: ${otif.end_to_end_completion_pct || 0}%</span>
                <span class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold">Karantina AVSEC: ${otif.suspect_quarantined_count || 0}</span>
            `;
        }

        // 2. Cycle Time Card & Chart & Table
        const ct = kpi.cycle_time || {};
        const ctToBeEl = document.getElementById('stat-cycletime-tobe');
        const ctRedEl = document.getElementById('stat-cycletime-reduction');
        const ctLiveEl = document.getElementById('stat-cycletime-live');
        if (ctToBeEl) ctToBeEl.textContent = `${ct.to_be_target_min || 22} mnt`;
        if (ctRedEl) ctRedEl.textContent = `-${ct.reduction_pct || 81.7}%`;
        const digitalSummary = ct.interactive_shipments > 0
            ? `Sesi Interaktif DB: ${ct.avg_interactive_sec} dtk (${ct.interactive_shipments} kargo)`
            : (ct.completed_shipments > 0 ? `Avg Digital DB: ${ct.avg_digital_sec} dtk (${ct.completed_shipments} kargo)` : 'Belum ada kargo selesai Tahap 7');
        if (ctLiveEl) ctLiveEl.textContent = digitalSummary;

        const ctDbSum = document.getElementById('ct-live-db-summary');
        const ctCompBadge = document.getElementById('ct-completed-badge');
        if (ctDbSum) {
            if (ct.completed_shipments > 0) {
                const interTxt = ct.interactive_shipments > 0 ? ` · Interaktif (${ct.interactive_shipments}): avg ${ct.avg_interactive_sec} dtk` : '';
                ctDbSum.textContent = `All (${ct.completed_shipments}): avg ${ct.avg_digital_sec} dtk (maks ${ct.max_digital_sec} dtk)${interTxt}`;
            } else {
                ctDbSum.textContent = 'Menunggu kargo selesai di Lab 7-Tahap';
            }
        }
        if (ctCompBadge) ctCompBadge.textContent = `${ct.completed_shipments || 0} Selesai`;

        if (Array.isArray(ct.stage_breakdown)) {
            renderCycleTimeChart(ct.stage_breakdown);
            renderCycleBreakdownTable(ct.stage_breakdown, ct.as_is_manual_min, ct.to_be_target_min);
        }

        // 3. Weight Accuracy Card (Live MySQL weight_records)
        const wa = kpi.weight_accuracy || {};
        const wMapeEl = document.getElementById('stat-weight-mape');
        const wMaeEl = document.getElementById('stat-weight-mae');
        const wRmseEl = document.getElementById('stat-weight-rmse');
        if (wa.has_data) {
            if (wMapeEl) wMapeEl.textContent = wa.mape_pct.toFixed(2) + '%';
            if (wMaeEl) wMaeEl.textContent = `MAE: ${wa.mae_kg.toFixed(2)} kg · n = ${wa.sample_size}`;
            if (wRmseEl) wRmseEl.textContent = `RMSE: ${wa.rmse_kg.toFixed(2)} kg`;
        } else {
            if (wMapeEl) wMapeEl.textContent = '-';
            if (wMaeEl) wMaeEl.textContent = 'Belum ada data penimbangan';
            if (wRmseEl) wRmseEl.textContent = 'RMSE: - kg';
        }

        const wSampleBadge = document.getElementById('wacc-sample-badge');
        const wMaeDetail = document.getElementById('wacc-mae');
        const wMapeDetail = document.getElementById('wacc-mape');
        const wRmseDetail = document.getElementById('wacc-rmse');
        const wWithin = document.getElementById('wacc-within-count');
        const wDisc = document.getElementById('wacc-disc-count');
        if (wSampleBadge) wSampleBadge.textContent = `n = ${wa.sample_size || 0}`;
        if (wMaeDetail) wMaeDetail.textContent = wa.has_data ? `${wa.mae_kg.toFixed(2)} kg` : '-';
        if (wMapeDetail) wMapeDetail.textContent = wa.has_data ? `${wa.mape_pct.toFixed(2)} %` : '-';
        if (wRmseDetail) wRmseDetail.textContent = wa.has_data ? `${wa.rmse_kg.toFixed(2)} kg` : '-';
        if (wWithin) wWithin.textContent = wa.within_tolerance_count || 0;
        if (wDisc) wDisc.textContent = wa.discrepancy_count || 0;
    }

    function recomputeForecastUI(evt = null) {
        if (!cachedDashboardStats || !cachedDashboardStats.forecasting) return;
        const fc = cachedDashboardStats.forecasting;
        const method = document.getElementById('forecastMethodSelect')?.value || 'ses';
        const alpha = parseFloat(document.getElementById('forecastAlphaRange')?.value || '0.35');
        const seriesSel = document.getElementById('forecastSeriesMode');
        const seriesMode = seriesSel ? seriesSel.value : (fc.active_mode || 'daily');
        if (seriesSel && evt && evt.target === seriesSel) {
            seriesSel.dataset.userChanged = '1';
        }

        const alphaLbl = document.getElementById('forecastAlphaLabel');
        if (alphaLbl) alphaLbl.textContent = alpha.toFixed(2);
        const alphaWrap = document.getElementById('sesAlphaControlWrap');
        if (alphaWrap) {
            alphaWrap.style.opacity = method === 'ses' ? '1' : '0.45';
            alphaWrap.style.pointerEvents = method === 'ses' ? 'auto' : 'none';
        }

        const modeObj = (fc.series_by_mode && fc.series_by_mode[seriesMode]) ? fc.series_by_mode[seriesMode] : null;
        const actual = modeObj ? (modeObj.actual_kg || []) : (fc.actual_kg || []);
        const labels = modeObj ? (modeObj.labels || []) : (fc.dates || []);
        const shipCnts = modeObj ? (modeObj.shipments || []) : (fc.shipments_per_period || []);
        const n = actual.length;
        if (n === 0) {
            const elMape = document.getElementById('stat-forecast-mape');
            const elAcc = document.getElementById('stat-forecast-acc');
            const elMae = document.getElementById('stat-forecast-mae');
            const elNext = document.getElementById('stat-forecast-next');
            const elAke = document.getElementById('stat-forecast-ake');
            if (elMape) elMape.textContent = '0.00%';
            if (elAcc) elAcc.textContent = '-';
            if (elMae) elMae.textContent = 'MAE: 0 kg';
            if (elNext) elNext.textContent = 'Berikutnya: 0 kg';
            if (elAke) elAke.textContent = '0 ULD AKE';

            const dMae = document.getElementById('fc-detail-mae');
            const dMape = document.getElementById('fc-detail-mape');
            const dNext = document.getElementById('fc-detail-next');
            const dAke = document.getElementById('fc-detail-ake');
            const cmpBadge = document.getElementById('fc-compare-badge');
            const winBadge = document.getElementById('fc-eval-window-badge');
            if (dMae) dMae.textContent = '0 kg';
            if (dMape) dMape.textContent = '0.00 %';
            if (dNext) dNext.textContent = '0 kg';
            if (dAke) dAke.textContent = '0 unit';
            if (cmpBadge) cmpBadge.textContent = 'Belum ada data untuk evaluasi (0 kargo)';
            if (winBadge) winBadge.textContent = '0 Periode DB';
            renderForecastChart([], [], [], [], method, seriesMode, []);
            return;
        }

        // Recompute SES client-side using exact same formula as api/stats.php
        const sesSeries = [Math.round(actual[0] * 10) / 10];
        for (let t = 1; t < n; t++) {
            sesSeries[t] = Math.round(((alpha * actual[t - 1]) + ((1 - alpha) * sesSeries[t - 1])) * 10) / 10;
        }
        const nextSes = Math.round(((alpha * actual[n - 1]) + ((1 - alpha) * sesSeries[n - 1])) * 10) / 10;

        // Recompute MA-3
        const ma3Series = [];
        for (let t = 0; t < n; t++) {
            ma3Series[t] = t < 3 ? null : Math.round(((actual[t - 1] + actual[t - 2] + actual[t - 3]) / 3) * 10) / 10;
        }
        const nextMa3 = n >= 3
            ? Math.round(((actual[n - 1] + actual[n - 2] + actual[n - 3]) / 3) * 10) / 10
            : Math.round((actual.reduce((s, v) => s + v, 0) / n) * 10) / 10;

        // Evaluate MAE & MAPE
        let sesAbs = 0, sesPct = 0, maAbs = 0, maPct = 0, evalN = 0;
        if (n >= 4) {
            evalN = n - 3;
            for (let t = 3; t < n; t++) {
                const a = actual[t];
                const eSes = Math.abs(a - sesSeries[t]);
                sesAbs += eSes;
                if (a > 0) sesPct += (eSes / a) * 100;

                const eMa = Math.abs(a - ma3Series[t]);
                maAbs += eMa;
                if (a > 0) maPct += (eMa / a) * 100;
            }
        } else if (n >= 2) {
            evalN = n - 1;
            for (let t = 1; t < n; t++) {
                const a = actual[t];
                const eSes = Math.abs(a - sesSeries[t]);
                sesAbs += eSes;
                if (a > 0) sesPct += (eSes / a) * 100;
            }
            maAbs = sesAbs;
            maPct = sesPct;
        }

        const sesMae = evalN > 0 ? Math.round((sesAbs / evalN) * 10) / 10 : 0;
        const sesMape = evalN > 0 ? Math.round((sesPct / evalN) * 100) / 100 : 0;
        const maMae = evalN > 0 ? Math.round((maAbs / evalN) * 10) / 10 : 0;
        const maMape = evalN > 0 ? Math.round((maPct / evalN) * 100) / 100 : 0;

        const activeMae = method === 'ses' ? sesMae : maMae;
        const activeMape = method === 'ses' ? sesMape : maMape;
        const activeNext = method === 'ses' ? nextSes : nextMa3;
        const activeAcc = Math.round(Math.max(0, 100 - activeMape) * 100) / 100;
        const akeNetCap = fc.ake_net_capacity_kg || 1513;
        const akeUnits = Math.ceil(activeNext / akeNetCap);

        const unitSuffix = seriesMode === 'daily' ? 'kg/hari' : 'kg/e-AWB';
        const nextPrefix = seriesMode === 'daily' ? 'Esok' : 'Next';

        const winBadge = document.getElementById('fc-eval-window-badge');
        if (winBadge) {
            winBadge.textContent = evalN > 0
                ? `Evaluasi ${evalN} dari ${n} Periode DB`
                : `${n} Periode DB`;
        }

        // Update Top KPI Card #8
        const elMape = document.getElementById('stat-forecast-mape');
        const elAcc = document.getElementById('stat-forecast-acc');
        const elMae = document.getElementById('stat-forecast-mae');
        const elNext = document.getElementById('stat-forecast-next');
        const elAke = document.getElementById('stat-forecast-ake');
        if (elMape) elMape.textContent = activeMape.toFixed(2) + '%';
        if (elAcc) elAcc.textContent = `Akurasi ${activeAcc.toFixed(1)}%`;
        if (elMae) elMae.textContent = `MAE: ${activeMae.toLocaleString('id-ID')} ${unitSuffix}`;
        if (elNext) elNext.textContent = `${nextPrefix}: ${Math.round(activeNext).toLocaleString('id-ID')} kg`;
        if (elAke) elAke.textContent = `${akeUnits} ULD AKE`;

        // Update Panel 2 Summary Cards
        const dMae = document.getElementById('fc-detail-mae');
        const dMape = document.getElementById('fc-detail-mape');
        const dNext = document.getElementById('fc-detail-next');
        const dAke = document.getElementById('fc-detail-ake');
        const dNextTitle = document.getElementById('fc-next-title');
        const dAkeTitle = document.getElementById('fc-ake-title');
        const cmpBadge = document.getElementById('fc-compare-badge');
        if (dMae) dMae.textContent = `${activeMae.toLocaleString('id-ID')} kg`;
        if (dMape) dMape.textContent = `${activeMape.toFixed(2)} %`;
        if (dNext) dNext.textContent = `${Math.round(activeNext).toLocaleString('id-ID')} kg`;
        if (dAke) dAke.textContent = `${akeUnits} unit`;
        if (dNextTitle) dNextTitle.textContent = seriesMode === 'daily' ? 'Prediksi Hari Berikutnya' : 'Prediksi e-AWB Berikutnya';
        if (dAkeTitle) dAkeTitle.textContent = `Alokasi AKE (@${Math.round(akeNetCap)} kg)`;
        if (cmpBadge) cmpBadge.textContent = `SES(${alpha.toFixed(2)}) MAPE ${sesMape.toFixed(2)}% vs MA-3 MAPE ${maMape.toFixed(2)}%`;

        renderForecastChart(labels, actual, sesSeries, ma3Series, method, seriesMode, shipCnts);
    }

    function renderForecastChart(rawLabels, actual, sesSeries, ma3Series, activeMethod, seriesMode, shipCnts) {
        const ctxEl = document.getElementById('forecastChart');
        if (!ctxEl) return;
        const ctx = ctxEl.getContext('2d');
        const labels = rawLabels.map((lbl, idx) => {
            if (seriesMode === 'daily') {
                const cnt = shipCnts[idx] ? ` (${shipCnts[idx]})` : '';
                return lbl.slice(5) + cnt;
            }
            return lbl.replace(/^126-/, '#');
        });

        if (forecastChart) forecastChart.destroy();
        forecastChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: seriesMode === 'daily' ? 'Aktual DB (kg/tgl)' : 'Berat Aktual DB (kg/AWB)',
                        data: actual,
                        borderColor: '#0F2942',
                        backgroundColor: 'rgba(13, 28, 66, 0.08)',
                        borderWidth: 2.5,
                        pointRadius: seriesMode === 'daily' ? 4.5 : 2.5,
                        tension: 0.25,
                        fill: true
                    },
                    {
                        label: 'Prediksi SES',
                        data: sesSeries,
                        borderColor: '#1E4E79',
                        backgroundColor: 'transparent',
                        borderWidth: activeMethod === 'ses' ? 3 : 1.5,
                        borderDash: activeMethod === 'ses' ? [] : [5, 5],
                        pointRadius: activeMethod === 'ses' ? 3.5 : 1.5,
                        tension: 0.25
                    },
                    {
                        label: 'Prediksi MA-3',
                        data: ma3Series,
                        borderColor: '#f59e0b',
                        backgroundColor: 'transparent',
                        borderWidth: activeMethod === 'ma3' ? 3 : 1.5,
                        borderDash: activeMethod === 'ma3' ? [] : [4, 4],
                        pointRadius: activeMethod === 'ma3' ? 3.5 : 1.5,
                        tension: 0.25
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: '#334155', font: { family: 'Barlow', size: 11, weight: '600' }, boxWidth: 14 }
                    },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                const i = items[0]?.dataIndex ?? 0;
                                const raw = rawLabels[i] || '';
                                const cnt = shipCnts[i] || 0;
                                return seriesMode === 'daily'
                                    ? `Tanggal DB: ${raw} (${cnt} kargo)`
                                    : `AWB: ${raw}`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: '#64748b',
                            font: { family: 'JetBrains Mono', size: 10 },
                            callback: v => v >= 1000 ? (v / 1000).toFixed(1) + 't' : v + 'kg'
                        },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { color: '#64748b', font: { family: 'JetBrains Mono', size: 9.5 } },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    function formatCycleStageShortLabel(stageText) {
        const clean = String(stageText || '').replace(/^\d+\.\s*/, '');
        const shortMap = [
            ['Gate', 'Gate & TAS'],
            ['AIDC', 'Scan RFID'],
            ['Registrasi', 'CMS e-AWB'],
            ['X-Ray', 'AVSEC X-Ray'],
            ['Smart Scale', 'Smart Scale'],
            ['Build-Up', 'Build ULD'],
            ['Loadsheet', 'Loadsheet']
        ];
        for (const [needle, label] of shortMap) {
            if (clean.includes(needle)) return label;
        }
        return clean.slice(0, 12);
    }

    function renderCycleTimeChart(breakdown) {
        const ctxEl = document.getElementById('cycleTimeChart');
        if (!ctxEl) return;
        const ctx = ctxEl.getContext('2d');
        const labels = breakdown.map(b => formatCycleStageShortLabel(b.stage));
        const asIsVals = breakdown.map(b => b.as_is_min);
        const toBeVals = breakdown.map(b => b.to_be_min);

        if (cycleTimeChart) cycleTimeChart.destroy();
        cycleTimeChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'As-Is Manual (mnt)',
                        data: asIsVals,
                        backgroundColor: '#94A3B8',
                        hoverBackgroundColor: '#64748B',
                        borderRadius: 6,
                        barPercentage: 0.72,
                        categoryPercentage: 0.68
                    },
                    {
                        label: 'To-Be Otomatis (mnt)',
                        data: toBeVals,
                        backgroundColor: '#1E4E79',
                        hoverBackgroundColor: '#A1D0F7',
                        borderRadius: 6,
                        barPercentage: 0.72,
                        categoryPercentage: 0.68
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#334155',
                            font: { family: 'Barlow', size: 10.5, weight: '600' },
                            boxWidth: 12,
                            usePointStyle: true,
                            pointStyle: 'rectRounded'
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#64748b', font: { family: 'JetBrains Mono', size: 10 } },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { color: '#475569', font: { family: 'Barlow', size: 10, weight: '600' } },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    function renderCycleBreakdownTable(breakdown, totalAsIs, totalToBe) {
        const tbody = document.getElementById('cycleBreakdownTbody');
        if (!tbody) return;
        let html = '';
        let sumLiveLogs = 0;
        let sumActiveSec = 0;
        breakdown.forEach(b => {
            const saved = Math.round(((b.as_is_min - b.to_be_min) / b.as_is_min) * 1000) / 10;
            const logsCnt = b.live_logs_count || 0;
            sumLiveLogs += logsCnt;
            const liveSecStr = (b.live_avg_sec !== null && b.live_avg_sec !== undefined)
                ? `${b.live_avg_sec.toFixed(1)} dtk`
                : 'Instan / Gate';
            if (b.live_avg_sec) sumActiveSec += b.live_avg_sec;
            html += `
                <tr class="hover:bg-sky-50/30 transition-colors">
                    <td class="py-2.5 px-4 font-bold text-[#0F2942]">${b.stage}</td>
                    <td class="py-2.5 px-4 text-slate-600">${b.system}</td>
                    <td class="py-2.5 px-4 text-right font-mono text-[#1E4E79] font-bold">${logsCnt} log</td>
                    <td class="py-2.5 px-4 text-right font-mono text-slate-600">${liveSecStr}</td>
                    <td class="py-2.5 px-4 text-right font-mono text-slate-500 font-semibold">${b.as_is_min.toFixed(1)} mnt</td>
                    <td class="py-2.5 px-4 text-right font-mono text-[#1E4E79] font-bold">${b.to_be_min.toFixed(1)} mnt</td>
                    <td class="py-2.5 px-4 text-right font-mono text-emerald-700 font-bold">-${saved.toFixed(1)}%</td>
                </tr>
            `;
        });
        const totalSaved = Math.round(((totalAsIs - totalToBe) / totalAsIs) * 1000) / 10;
        html += `
            <tr class="bg-slate-50 font-extrabold border-t-2 border-gray-200">
                <td class="py-3 px-4 text-[#0F2942]" colspan="2">TOTAL TURNAROUND (GATE-TO-RAMP)</td>
                <td class="py-3 px-4 text-right font-mono text-[#1E4E79]">${sumLiveLogs} log</td>
                <td class="py-3 px-4 text-right font-mono text-slate-600">${sumActiveSec > 0 ? sumActiveSec.toFixed(1) + ' dtk' : '-'}</td>
                <td class="py-3 px-4 text-right font-mono text-slate-600">${totalAsIs.toFixed(1)} mnt</td>
                <td class="py-3 px-4 text-right font-mono text-[#1E4E79]">${totalToBe.toFixed(1)} mnt</td>
                <td class="py-3 px-4 text-right font-mono text-emerald-700">-${totalSaved.toFixed(1)}%</td>
            </tr>
        `;
        tbody.innerHTML = html;
    }

    function applyFinancialPreset(key) {
        const p = FINANCIAL_PRESETS[key];
        if (!p) return;
        activeFinancialPreset = key;
        document.getElementById('fin-tons-day').value = p.tonsDay;
        document.getElementById('fin-awb-day').value = p.awbDay;
        document.getElementById('fin-tariff-kg').value = p.tariffKg;
        document.getElementById('fin-leakage-pct').value = p.leakagePct;
        document.getElementById('fin-delay-cases').value = p.delayCases;
        document.getElementById('fin-delay-cost').value = p.delayCost;
        document.getElementById('fin-misroute-cases').value = p.misrouteCases;
        document.getElementById('fin-labor-fte').value = p.laborFte;
        document.getElementById('fin-capex-aidc').value = p.capexAidc;
        document.getElementById('fin-capex-xray').value = p.capexXray;
        document.getElementById('fin-capex-asrs').value = p.capexAsrs;
        document.getElementById('fin-capex-soft').value = p.capexSoft;
        document.getElementById('fin-opex-hw').value = p.opexHw;
        document.getElementById('fin-opex-sw').value = p.opexSw;

        ['live_db', 'fleet_target', 'hub'].forEach(btnKey => {
            const btn = document.getElementById('btn-preset-' + btnKey);
            if (!btn) return;
            if (btnKey === key) {
                btn.className = 'px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] font-bold text-[11px] sm:text-xs shadow-sm transition-all cursor-pointer';
            } else {
                btn.className = 'px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-[11px] sm:text-xs border border-gray-300 transition-all cursor-pointer';
            }
        });

        recalculateFinancials();
    }

    function formatIdrMillion(valMillion) {
        const abs = Math.abs(valMillion);
        const sign = valMillion < 0 ? '-' : '';
        if (abs >= 1000) {
            return sign + 'Rp ' + (abs / 1000).toFixed(2) + ' M';
        }
        return sign + 'Rp ' + Math.round(abs).toLocaleString('id-ID') + ' Jt';
    }

    function recalculateFinancials() {
        const num = (id) => Math.max(0, parseFloat(document.getElementById(id)?.value || '0') || 0);

        const tonsDay = num('fin-tons-day');
        const awbDay = num('fin-awb-day');
        const tariffKg = num('fin-tariff-kg');
        const leakagePct = num('fin-leakage-pct');
        const delayCases = num('fin-delay-cases');
        const delayCostMillion = num('fin-delay-cost');
        const misrouteCases = num('fin-misroute-cases');
        const laborFte = num('fin-labor-fte');

        const capexAidc = num('fin-capex-aidc');
        const capexXray = num('fin-capex-xray');
        const capexAsrs = num('fin-capex-asrs');
        const capexSoft = num('fin-capex-soft');
        const opexHw = num('fin-opex-hw');
        const opexSw = num('fin-opex-sw');

        const opDays = 360;
        const laborMonthlyCostMillion = 6.0;
        const misrouteCostMillion = 3.5;
        const paperCostPerAwbIdr = 12000;

        // Annual Gross Cost Savings / Revenue Recovery (in Million IDR)
        const saveLabor = laborFte * laborMonthlyCostMillion * 12;
        const saveDelay = delayCases * 12 * delayCostMillion * 0.90; // 90% reduction
        const saveLeakage = (tonsDay * 1000 * opDays * (leakagePct / 100) * tariffKg) / 1e6;
        const saveMisroute = misrouteCases * 12 * misrouteCostMillion * 0.95; // 95% reduction
        const savePaper = (awbDay * opDays * paperCostPerAwbIdr) / 1e6;

        const grossSavings = saveLabor + saveDelay + saveLeakage + saveMisroute + savePaper;
        const totalCapex = capexAidc + capexXray + capexAsrs + capexSoft;
        const totalOpex = opexHw + opexSw;
        const netBenefit = grossSavings - totalOpex;

        const paybackYears = netBenefit > 0 ? (totalCapex / netBenefit) : null;
        const paybackMonths = paybackYears !== null ? (paybackYears * 12) : null;
        const roi3Yr = totalCapex > 0 ? (((netBenefit * 3 - totalCapex) / totalCapex) * 100) : 0;
        const roi5Yr = totalCapex > 0 ? (((netBenefit * 5 - totalCapex) / totalCapex) * 100) : 0;

        // 5-Year NPV & BCR (discount rate r = 10%)
        const r = 0.10;
        let pvGrossSavings = 0;
        let pvOpex = 0;
        for (let y = 1; y <= 5; y++) {
            const df = Math.pow(1 + r, y);
            pvGrossSavings += grossSavings / df;
            pvOpex += totalOpex / df;
        }
        const npv5Yr = (pvGrossSavings - pvOpex) - totalCapex;
        const bcr5Yr = (totalCapex + pvOpex) > 0 ? (pvGrossSavings / (totalCapex + pvOpex)) : 0;

        // Update Summary Cards
        document.getElementById('fin-out-capex').textContent = formatIdrMillion(totalCapex);
        document.getElementById('fin-out-opex-sub').textContent = `OPEX Tahunan: ${formatIdrMillion(totalOpex)} / thn`;
        document.getElementById('fin-out-net').textContent = formatIdrMillion(netBenefit);
        document.getElementById('fin-out-net').className = 'text-2xl lg:text-3xl font-black font-mono mt-1.5 ' + (netBenefit >= 0 ? 'text-emerald-600' : 'text-rose-600');
        document.getElementById('fin-out-gross-sub').textContent = `Gross Savings: ${formatIdrMillion(grossSavings)} / thn`;

        const pbStr = paybackMonths !== null ? `${paybackMonths.toFixed(1)} Bln` : 'Tidak Impas';
        const pbYrStr = paybackYears !== null ? `(${paybackYears.toFixed(2)} Thn)` : '';
        document.getElementById('fin-out-payback').textContent = pbStr;
        document.getElementById('fin-out-bcr-sub').textContent = `BCR (5 Thn, r=10%): ${bcr5Yr.toFixed(2)}x`;
        document.getElementById('fin-out-roi').textContent = `${roi5Yr >= 0 ? '+' : ''}${roi5Yr.toFixed(0)}%`;
        document.getElementById('fin-out-npv-sub').textContent = `ROI 3-Thn: ${roi3Yr.toFixed(0)}% · NPV: ${formatIdrMillion(npv5Yr)}`;

        const bepBadge = document.getElementById('fin-bep-badge');
        if (bepBadge) bepBadge.textContent = paybackMonths !== null ? `BEP: ${paybackMonths.toFixed(1)} Bulan ${pbYrStr}` : 'Belum Tercapai';

        // Savings Breakdown Grid
        const breakdownItems = [
            { label: 'Efisiensi Staf Data Entry', val: saveLabor, sub: `${laborFte} FTE dialihkan (Zero Re-entry)`, color: 'text-[#1E4E79]' },
            { label: 'Cegah Denda Delay & Demurrage', val: saveDelay, sub: `-90% dari ${delayCases} kasus/bln`, color: 'text-emerald-700' },
            { label: 'Recovery Leakage Berat', val: saveLeakage, sub: `${leakagePct}% × ${tonsDay}t/hr × Rp ${tariffKg}`, color: 'text-indigo-700' },
            { label: 'Kurangi Klaim Salah Kirim', val: saveMisroute, sub: `-95% dari ${misrouteCases} kasus/bln`, color: 'text-sky-700' },
            { label: 'Paperless (e-AWB/e-CSD/EFB)', val: savePaper, sub: `${awbDay} AWB/hr × Rp 12rb`, color: 'text-amber-700' },
            { label: 'Total Penghematan Bruto', val: grossSavings, sub: `Dikurangi OPEX ${formatIdrMillion(totalOpex)}`, color: 'text-[#0F2942]' }
        ];

        const gridEl = document.getElementById('finSavingsBreakdownGrid');
        if (gridEl) {
            gridEl.innerHTML = breakdownItems.map(item => `
                <div class="p-3 rounded-xl bg-slate-50 border border-gray-200/80">
                    <span class="text-[10px] font-bold text-slate-500 uppercase block truncate">${item.label}</span>
                    <span class="text-sm font-black font-mono ${item.color} block mt-0.5">${formatIdrMillion(item.val)}</span>
                    <span class="text-[10px] text-slate-400 block truncate">${item.sub}</span>
                </div>
            `).join('');
        }

        // 5-Year Cashflow Table & Chart
        const years = ['Thn 0 (Investasi)', 'Tahun 1', 'Tahun 2', 'Tahun 3', 'Tahun 4', 'Tahun 5'];
        const cumulativeArr = [];
        const rowsData = [];
        let cum = -totalCapex;
        cumulativeArr.push(Math.round(cum));
        rowsData.push({ year: 'Tahun 0', cost: -totalCapex, gross: 0, net: -totalCapex, cum: cum });

        for (let y = 1; y <= 5; y++) {
            cum += netBenefit;
            cumulativeArr.push(Math.round(cum));
            rowsData.push({ year: `Tahun ${y}`, cost: -totalOpex, gross: grossSavings, net: netBenefit, cum: cum });
        }
        lastFinancialExportRows = rowsData;

        const tbody = document.getElementById('finCashflowTbody');
        if (tbody) {
            tbody.innerHTML = rowsData.map(rw => `
                <tr class="hover:bg-slate-50/70">
                    <td class="py-2 px-3 font-sans font-bold text-[#0F2942]">${rw.year}</td>
                    <td class="py-2 px-3 text-right text-rose-600">${formatIdrMillion(rw.cost)}</td>
                    <td class="py-2 px-3 text-right text-slate-700">${formatIdrMillion(rw.gross)}</td>
                    <td class="py-2 px-3 text-right font-bold ${rw.net >= 0 ? 'text-emerald-700' : 'text-rose-600'}">${formatIdrMillion(rw.net)}</td>
                    <td class="py-2 px-3 text-right font-extrabold ${rw.cum >= 0 ? 'text-emerald-700' : 'text-amber-700'}">${formatIdrMillion(rw.cum)}</td>
                </tr>
            `).join('');
        }

        renderRoiBreakEvenChart(years, cumulativeArr);
    }

    function renderRoiBreakEvenChart(labels, cumulativeMillion) {
        const ctxEl = document.getElementById('roiBreakEvenChart');
        if (!ctxEl) return;
        const ctx = ctxEl.getContext('2d');
        const zeroLine = labels.map(() => 0);

        if (roiChart) roiChart.destroy();
        roiChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Arus Kas Kumulatif (Rp Juta)',
                        data: cumulativeMillion,
                        borderColor: '#1E4E79',
                        backgroundColor: 'rgba(12, 161, 175, 0.14)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointBackgroundColor: cumulativeMillion.map(v => v >= 0 ? '#10b981' : '#f59e0b'),
                        tension: 0.2,
                        fill: true
                    },
                    {
                        label: 'Garis Break-Even (Rp 0)',
                        data: zeroLine,
                        borderColor: '#94a3b8',
                        borderWidth: 1.5,
                        borderDash: [6, 4],
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: '#334155', font: { family: 'Barlow', size: 11, weight: '600' } }
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            color: '#64748b',
                            font: { family: 'JetBrains Mono', size: 10 },
                            callback: v => 'Rp ' + v.toLocaleString('id-ID') + ' Jt'
                        },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { color: '#64748b', font: { family: 'Barlow', size: 10.5, weight: '600' } },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    function exportFinancialCsv() {
        if (!lastFinancialExportRows.length) return;
        let csv = 'Tahun,CAPEX_OPEX_Juta_IDR,Gross_Savings_Juta_IDR,Net_Cashflow_Juta_IDR,Cumulative_Cashflow_Juta_IDR\r\n';
        lastFinancialExportRows.forEach(r => {
            csv += `"${r.year}",${r.cost.toFixed(2)},${r.gross.toFixed(2)},${r.net.toFixed(2)},${r.cum.toFixed(2)}\r\n`;
        });
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `proyeksi_roi_air_cargo_${Date.now()}.csv`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    function renderCommodityChart(commodities) {
        const ctx = document.getElementById('commodityChart').getContext('2d');
        const hasData = commodities && Object.keys(commodities).length > 0;
        const labels = hasData ? Object.keys(commodities) : ['Belum Ada Kargo (0)'];
        const dataValues = hasData ? Object.values(commodities) : [1];
        const bgColors = hasData ? ['#1E4E79', '#A1D0F7', '#0F2942', '#f59e0b', '#10b981'] : ['#e2e8f0'];

        if (commChart) commChart.destroy();
        commChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: dataValues,
                    backgroundColor: bgColors,
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (item) => hasData ? ` ${item.label}: ${item.raw} kargo` : ' Belum ada data (0 kargo)'
                        }
                    },
                    legend: {
                        position: 'bottom',
                        labels: { 
                            color: '#404042', 
                            font: { family: 'Barlow', size: 11, weight: '600' },
                            padding: 12
                        }
                    }
                }
            }
        });
    }

    function renderUldChart(uldStats) {
        const ctx = document.getElementById('uldWeightChart').getContext('2d');
        if (uldChart) uldChart.destroy();
        uldChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Empty', 'Loading', 'Full', 'Loaded'],
                datasets: [{
                    label: 'Jumlah ULD',
                    data: [uldStats.EMPTY || 0, uldStats.LOADING || 0, uldStats.FULL || 0, uldStats.LOADED || 0],
                    backgroundColor: ['#94a3b8', '#1E4E79', '#A1D0F7', '#10b981'],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1, color: '#64748b', font: { family: 'Barlow' } },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { color: '#64748b', font: { family: 'Barlow', weight: '600' } },
                        grid: { display: false }
                    }
                }
            }
        });
    }

</script>

<!-- Modal Master JSON Payload Kargo di Dashboard -->
<div id="dashboardMasterPayloadModal" class="fixed inset-0 z-50 hidden bg-black/60 backdrop-blur-sm flex items-center justify-center p-2.5 sm:p-4">
    <div class="bg-white w-full max-w-4xl rounded-2xl border border-gray-200 p-4 sm:p-6 shadow-2xl relative flex flex-col max-h-[92vh] sm:max-h-[90vh]">
        <button onclick="closeDashboardMasterPayloadModal()" class="absolute top-3.5 right-3.5 sm:top-5 sm:right-5 w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-lg transition-colors cursor-pointer" title="Tutup Modal">
            <i class="fa-solid fa-xmark"></i>
        </button>
        
        <div class="pb-3 border-b border-gray-100 mb-3 sm:mb-4 pr-8">
            <div class="flex items-start sm:items-center gap-2">
                <span class="w-2 sm:w-2.5 h-5 sm:h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <h3 class="text-sm sm:text-base font-extrabold text-[#0F2942] leading-snug">
                        Master JSON Payload Kargo (Hardware Surrogate PoC)
                    </h3>
                    <span id="dashModalPayloadBadge" class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-sky-50 text-[#1E4E79] border border-sky-200">
                        CMP-...
                    </span>
                </div>
            </div>
            <p class="text-[11px] sm:text-xs text-slate-500 mt-1.5 pl-0 sm:pl-4 leading-relaxed">
                Satu bundle dokumen JSON terintegrasi yang merekam spesifikasi kargo, pembacaan 7 sensor virtual Layer 1, dan riwayat perpindahan data terminal bandara.
            </p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 mb-3 text-xs">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-[11px] text-slate-600">
                <span class="font-bold">Protokol:</span>
                <span class="font-mono bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-lg border border-emerald-200 font-semibold text-[10px] sm:text-[10.5px]">GS1 SSCC-18 / JSON Schema</span>
                <span class="text-slate-300 hidden sm:inline">|</span>
                <span class="text-slate-500">AWB: <strong id="dashModalCargoAwb" class="text-[#0F2942] font-mono">-</strong></span>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto">
                <button type="button" onclick="copyDashboardMasterPayload()" class="w-full sm:w-auto justify-center px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs border border-gray-200 transition-all flex items-center gap-1.5 shadow-sm cursor-pointer">
                    <i class="fa-solid fa-copy text-[#1E4E79]"></i>
                    <span>Salin JSON</span>
                </button>
            </div>
        </div>

        <!-- Scrollable Code Box -->
        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner min-h-[200px] sm:min-h-[350px]">
            <pre id="dashModalJsonDisplay" class="text-emerald-300 leading-relaxed text-[10.5px] sm:text-[11px] whitespace-pre">// Memuat data Master JSON Payload kargo...</pre>
        </div>

        <div class="mt-3 sm:mt-4 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-[11px] sm:text-xs text-slate-500">
            <span>Proof of Concept &bull; PT Aerospace Consultant Advisory &bull; ITL Trisakti</span>
            <button type="button" onclick="closeDashboardMasterPayloadModal()" class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs border border-gray-200 transition-all cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<script>
    let currentDashboardModalPayload = null;

    function viewDashboardMasterPayload(cargoId, awbNumber = '') {
        Swal.fire({
            title: 'Memuat Master JSON Payload...',
            text: 'Mengambil data terintegrasi hardware surrogate...',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); },
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        });

        fetch(`api/cargo.php?action=master_payload&id=${encodeURIComponent(cargoId)}`)
            .then(r => r.json())
            .then(res => {
                Swal.close();
                if (res.success && res.payload) {
                    currentDashboardModalPayload = res.payload;
                    const badge = document.getElementById('dashModalPayloadBadge');
                    const awbEl = document.getElementById('dashModalCargoAwb');
                    const disp = document.getElementById('dashModalJsonDisplay');
                    if (badge) badge.textContent = 'CMP-' + cargoId;
                    if (awbEl) awbEl.textContent = awbNumber || cargoId;
                    if (disp) disp.textContent = JSON.stringify(res.payload, null, 2);
                    document.getElementById('dashboardMasterPayloadModal').classList.remove('hidden');
                } else {
                    Swal.fire('Error', res.message || 'Gagal memuat master payload', 'error');
                }
            })
            .catch(err => {
                Swal.fire('Error', 'Gagal memuat payload: ' + err, 'error');
            });
    }

    function closeDashboardMasterPayloadModal() {
        const modal = document.getElementById('dashboardMasterPayloadModal');
        if (modal) modal.classList.add('hidden');
    }

    function copyDashboardMasterPayload() {
        if (!currentDashboardModalPayload) return;
        navigator.clipboard.writeText(JSON.stringify(currentDashboardModalPayload, null, 2)).then(() => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                title: 'Master JSON Payload berhasil disalin!',
                icon: 'success',
                showConfirmButton: false,
                timer: 2000,
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
            });
        });
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
