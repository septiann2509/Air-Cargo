<?php
// simulation.php
// Laboratorium Simulasi Interaktif 7 Tahapan Perpindahan Data Kargo (InJourney Airports Design System)
// Dedicated System Dashboards: TMS, CMS, AVSEC System, Load & Balance / Load Planning System + Alur Terpadu
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/cargo_payload.php';

$user = getCurrentUser();
$db = getDb();
ensureDefaultAirportFlightNetwork($db);

// Dapatkan daftar kargo
$cargosStmt = $db->query("SELECT id, awb_number, sscc, shipper, description, current_stage, status FROM cargo_shipments ORDER BY created_at DESC");
$cargos = $cargosStmt->fetchAll();

// Kargo terpilih & Tahap awal & Sistem aktif
$selectedCargoId = $_GET['cargo_id'] ?? ($cargos[0]['id'] ?? '');
$initialStage = (int)($_GET['stage'] ?? 0);
$activeSystem = $_GET['system'] ?? 'all';
if (!in_array($activeSystem, ['all', 'tms', 'cms', 'avsec', 'load_balance', 'flight_dispatch'])) {
    $activeSystem = 'all';
}

// Data pendukung untuk Dashboard Fitur Spesifik
$trucks = $db->query("SELECT id, truck_plate, driver_name, transporter_company, dock_slot, booking_code, arrival_time, status FROM truck_arrivals ORDER BY arrival_time DESC, created_at DESC LIMIT 15")->fetchAll();
$totalTrucksCount = (int)$db->query("SELECT COUNT(*) FROM truck_arrivals")->fetchColumn();
$tmsStatusCounts = ['SCHEDULED' => 0, 'ARRIVED' => 0, 'UNLOADING' => 0, 'COMPLETED' => 0];
foreach ($db->query("SELECT status, COUNT(*) as cnt FROM truck_arrivals GROUP BY status")->fetchAll() as $stRow) {
    $stKey = (string)$stRow['status'];
    if (array_key_exists($stKey, $tmsStatusCounts)) {
        $tmsStatusCounts[$stKey] = (int)$stRow['cnt'];
    }
}
$ulds = $db->query("SELECT u.*, f.flight_number, f.destination FROM uld_containers u LEFT JOIN flight_manifests f ON u.flight_id = f.id ORDER BY u.uld_code ASC")->fetchAll();
$flights = $db->query("SELECT * FROM flight_manifests ORDER BY departure_time ASC")->fetchAll();
$secChecks = $db->query("SELECT s.*, c.awb_number, c.commodity_type, c.sscc FROM security_checks s JOIN cargo_shipments c ON s.cargo_id = c.id ORDER BY s.check_time DESC LIMIT 6")->fetchAll();
$weightRecords = $db->query("SELECT w.*, c.awb_number FROM weight_records w JOIN cargo_shipments c ON w.cargo_id = c.id ORDER BY w.weigh_time DESC LIMIT 6")->fetchAll();

$pageTitle = 'Laboratorium Simulasi 7-Tahap & Dedicated System Dashboards';
$bodyClass = 'bg-batik-canvas text-slate-800';
include __DIR__ . '/includes/header.php';
?>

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

    <!-- KONTEN UTAMA SIMULASI (Tengah) -->
    <div class="relative z-10 max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-4 sm:space-y-6">
    
        <!-- Top Bar: Title & Cargo Selector (InJourney White Card) -->
        <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 min-w-0">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                <span class="w-1.5 sm:w-2.5 h-6 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79] flex-shrink-0 mt-0.5 sm:mt-0"></span>
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 min-w-0">
                    <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-[#0F2942] tracking-tight leading-snug">Laboratorium Simulasi Aliran Data (PoC)</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/30 uppercase tracking-wider whitespace-nowrap">
                        Interactive Engine
                    </span>
                </div>
            </div>

            <!-- Selector & Global Action Buttons -->
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3 w-full lg:w-auto min-w-0">
                <div class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-2 bg-slate-50 px-3 py-2 rounded-xl border border-gray-200 shadow-inner w-full sm:w-auto sm:max-w-[360px] lg:max-w-[380px] min-w-0 overflow-hidden">
                    <label for="cargoSelect" class="text-[10px] sm:text-xs text-slate-500 font-bold uppercase sm:normal-case tracking-wider sm:tracking-normal whitespace-nowrap flex-shrink-0">Pilih Kargo:</label>
                    <select id="cargoSelect" onchange="changeCargo(this.value)" class="w-full min-w-0 max-w-full sm:flex-1 bg-transparent text-xs font-bold text-[#0F2942] focus:outline-none cursor-pointer truncate block">
                        <?php if (empty($cargos)): ?>
                            <option value="" class="bg-white text-slate-500">Belum ada kargo (0 data)</option>
                        <?php else: ?>
                            <?php foreach ($cargos as $cg): ?>
                                <option value="<?= htmlspecialchars($cg['id']) ?>" class="bg-white text-slate-800" <?= $cg['id'] === $selectedCargoId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cg['awb_number']) ?> &bull; <?= htmlspecialchars($cg['description']) ?> (Tahap <?= $cg['current_stage'] ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 sm:gap-3 w-full sm:w-auto">
                    <!-- Auto-Run Demo Button -->
                    <button onclick="triggerAutoRun()" class="px-3 sm:px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-[11px] sm:text-xs shadow-lg shadow-sky-500/25 transition-all flex items-center justify-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                        <i class="fa-solid fa-wand-magic-sparkles mr-1.5 flex-shrink-0"></i>
                        <span class="truncate">Auto-Run Demo <span class="hidden sm:inline">(1-Click)</span></span>
                    </button>

                    <!-- Reset Button -->
                    <button onclick="confirmResetData()" class="px-3 sm:px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-rose-600 text-[11px] sm:text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center justify-center cursor-pointer">
                        <i class="fa-solid fa-rotate-left mr-1.5 flex-shrink-0"></i>
                        <span>Reset Demo</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Active Cargo Header Banner -->
        <div id="cargoHeaderCard" class="bg-white p-4 sm:p-5 rounded-2xl border border-gray-200/90 shadow-sm relative overflow-hidden">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4 text-xs">
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">Nomor Air Waybill</span>
                    <span id="card-awb" class="text-[#0F2942] font-mono font-black text-xs sm:text-sm tracking-tight break-all block">-</span>
                </div>
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">GS1 SSCC (18-Digit)</span>
                    <span id="card-sscc" class="text-[#1E4E79] font-mono font-bold text-[11px] sm:text-xs break-all block">-</span>
                </div>
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">Shipper &amp; Penerima</span>
                    <span id="card-shipper" class="text-slate-700 truncate block font-medium">-</span>
                </div>
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">Komoditas &amp; Koli</span>
                    <span id="card-commodity" class="text-slate-700 block font-semibold break-words">-</span>
                </div>
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">Berat (Deklarasi / Timbang)</span>
                    <span id="card-weight" class="text-slate-700 font-mono block font-semibold break-words">-</span>
                </div>
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider mb-1">Status Operasional</span>
                    <span id="card-status-badge" class="inline-block max-w-full px-2.5 sm:px-3 py-1 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-600 border border-slate-200 break-words">
                        <?= empty($cargos) ? 'KOSONG · 0 DATA' : 'LOADING...' ?>
                    </span>
                </div>
            </div>

            <!-- Master Cargo JSON Payload Sub-Banner (Hardware Surrogate PoC) -->
            <div class="mt-3.5 pt-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="px-2.5 py-1 rounded-lg bg-sky-50 border border-sky-200 text-[#1E4E79] font-bold text-[11px] flex flex-wrap items-center gap-1.5 max-w-full">
                        <i class="fa-solid fa-microchip text-[#A1D0F7] flex-shrink-0"></i>
                        <span>Kode JSON Payload Kargo:</span>
                        <span id="card-payload-id" class="font-mono font-black text-[#0F2942] break-all">-</span>
                    </span>
                    <span class="text-[11px] text-slate-500 hidden sm:inline">&bull; 1 Dokumen JSON Terpadu Pengganti Hardware Lapangan (Tahap 1 s/d 7)</span>
                </div>
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <button type="button" onclick="openMasterCargoPayloadModal()" class="flex-1 sm:flex-initial px-3 py-1.5 sm:py-1 rounded-lg bg-slate-100 hover:bg-sky-50 text-slate-700 hover:text-[#1E4E79] font-bold text-[11px] border border-gray-200 hover:border-sky-300 transition-all flex items-center justify-center gap-1.5 shadow-sm cursor-pointer">
                        <i class="fa-solid fa-code text-[#1E4E79]"></i>
                        <span>Lihat Master JSON Kargo</span>
                    </button>
                    <button type="button" onclick="copyMasterPayloadJson()" class="px-3 py-1.5 sm:px-2.5 sm:py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-[11px] font-semibold border border-gray-200 transition-all cursor-pointer flex-shrink-0" title="Salin Master JSON Kargo">
                        <i class="fa-solid fa-copy"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- SYSTEM DASHBOARD SWITCHER TABS (Pembagian Khusus Sesuai Alur: Kedatangan Truk s/d Flight Loading) -->
        <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-3 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0 sm:flex-wrap sm:overflow-visible" id="systemTabSwitcher">
                <!-- Tab 1: Alur Terpadu 7-Tahap -->
                <button type="button" onclick="switchSystemDashboard('all')" id="tabBtn-all" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15">
                    <i class="fa-solid fa-arrows-split-up-and-left text-sm"></i>
                    <span>Alur Terpadu 7-Tahap</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-white/80 text-[#0F2942] border border-white font-extrabold tracking-wide uppercase">All-in-One</span>
                </button>

                <!-- Tab 2: Transport Management System & TAS Gate -->
                <button type="button" onclick="switchSystemDashboard('tms')" id="tabBtn-tms" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200">
                    <i class="fa-solid fa-truck text-sm"></i>
                    <span>Transport Management System &amp; TAS Gate</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold">Tahap 1</span>
                </button>

                <!-- Tab 3: Cargo Management System & Inbound AIDC -->
                <button type="button" onclick="switchSystemDashboard('cms')" id="tabBtn-cms" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200">
                    <i class="fa-solid fa-laptop-code text-sm"></i>
                    <span>Cargo Management System &amp; Inbound AIDC</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold">Tahap 2-3</span>
                </button>

                <!-- Tab 4: Aviation Security & Screening -->
                <button type="button" onclick="switchSystemDashboard('avsec')" id="tabBtn-avsec" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200">
                    <i class="fa-solid fa-shield-halved text-sm"></i>
                    <span>Aviation Security &amp; Screening</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold">Tahap 4</span>
                </button>

                <!-- Tab 5: Load & Balance — Smart Scale & ULD Build-Up -->
                <button type="button" onclick="switchSystemDashboard('load_balance')" id="tabBtn-load_balance" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200">
                    <i class="fa-solid fa-scale-balanced text-sm"></i>
                    <span>Load &amp; Balance — Smart Scale &amp; ULD Build-Up</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold">Tahap 5-6</span>
                </button>

                <!-- Tab 6: Flight Dispatch, CEISA 4.0 & ERP Settlement -->
                <button type="button" onclick="switchSystemDashboard('flight_dispatch')" id="tabBtn-flight_dispatch" class="system-tab-btn flex-shrink-0 whitespace-nowrap px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-[11px] sm:text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200">
                    <i class="fa-solid fa-plane-departure text-sm"></i>
                    <span>Flight Dispatch, CEISA 4.0 &amp; ERP Settlement</span>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold">Tahap 7</span>
                </button>
            </div>

            <!-- Active Indicator Pill -->
            <div class="flex items-center gap-2 text-[11px] sm:text-xs text-slate-600 bg-slate-50 px-3 py-1.5 rounded-xl border border-gray-200/80 flex-shrink-0 self-start xl:self-auto max-w-full">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse flex-shrink-0"></span>
                <span id="activeSystemIndicatorText" class="font-bold text-[#0F2942] truncate">Alur Terpadu End-to-End</span>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- VIEW 1: ALUR TERPADU 7-TAHAP (DEFAULT MASTER FLOW VIEW)                    -->
        <!-- ========================================================================= -->
        <div id="view-system-all" class="system-view space-y-4 sm:space-y-6">
            
            <!-- 7-Stage Interactive Progress Bar -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4 pb-3 border-b border-gray-100">
                    <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                        <i class="fa-solid fa-arrows-split-up-and-left text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                        <span>Progres 7 Tahapan Perpindahan Data Kargo</span>
                    </h3>
                    <span id="currentStageBadge" class="text-[10.5px] sm:text-[11px] font-mono px-3 py-1 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold self-start sm:self-auto max-w-full">
                        Tahap Aktif: 1
                    </span>
                </div>

                <!-- Visual Stepper -->
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-7 gap-2 sm:gap-2.5" id="stepperContainer">
                    <?php
                    $stagesConfig = [
                        1 => ['icon' => 'fa-truck', 'name' => '1. Kedatangan Truk', 'sub' => 'TMS / TAS Gate'],
                        2 => ['icon' => 'fa-code', 'name' => '2. Ingest JSON Data', 'sub' => 'AIDC JSON Stream'],
                        3 => ['icon' => 'fa-laptop-code', 'name' => '3. Registrasi CMS', 'sub' => 'e-AWB Matching'],
                        4 => ['icon' => 'fa-shield-halved', 'name' => '4. X-Ray AVSEC', 'sub' => 'Dual-View Scan'],
                        5 => ['icon' => 'fa-scale-balanced', 'name' => '5. Penimbangan', 'sub' => 'Smart ULD Scale'],
                        6 => ['icon' => 'fa-boxes-packing', 'name' => '6. Build-Up ULD', 'sub' => 'Weight & Balance'],
                        7 => ['icon' => 'fa-plane-departure', 'name' => '7. Flight Loading', 'sub' => 'Manifes Final']
                    ];
                    foreach ($stagesConfig as $num => $stg):
                    ?>
                        <button type="button" onclick="selectStageView(<?= $num ?>)" id="step-btn-<?= $num ?>" class="stage-step-card <?= $num === 7 ? 'col-span-2 sm:col-span-1' : '' ?> text-left p-2.5 sm:p-3.5 rounded-xl border border-gray-200 bg-slate-50/70 hover:border-[#A1D0F7] hover:bg-sky-50/30 transition-all flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-1.5 sm:mb-2">
                                <span id="step-circle-<?= $num ?>" class="w-6 h-6 rounded-full bg-slate-200 text-slate-600 text-xs font-bold flex items-center justify-center font-mono">
                                    <?= $num ?>
                                </span>
                                <i class="fa-solid <?= $stg['icon'] ?> text-slate-400 text-xs" id="step-icon-<?= $num ?>"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[11px] font-bold text-slate-700 leading-snug" id="step-title-<?= $num ?>"><?= $stg['name'] ?></div>
                                <div class="text-[10px] text-slate-500 mt-0.5 truncate"><?= $stg['sub'] ?></div>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Main Workspace: Stage Action Simulator & JSON Payload Inspector -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                
                <!-- Left Column: Stage Visualizer & Interactive Triggers (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- Stage Detail & Execution Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <!-- Stage Header -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-4 mb-4 sm:mb-5 border-b border-gray-100">
                            <div class="flex items-center space-x-3 min-w-0">
                                <div id="activeStageIconWrap" class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-xl bg-sky-50 border border-sky-200 text-[#1E4E79] flex items-center justify-center text-base sm:text-xl shadow-sm">
                                    <i id="activeStageIcon" class="fa-solid fa-truck"></i>
                                </div>
                                <div class="min-w-0">
                                    <span id="activeStageNumber" class="text-[10px] font-mono uppercase tracking-wider text-[#1E4E79] font-bold">Tahap 1 dari 7</span>
                                    <h2 id="activeStageTitle" class="text-sm sm:text-base lg:text-lg font-bold text-[#0F2942] leading-snug">Kedatangan Truk &amp; Booking Slot (TMS/TAS)</h2>
                                </div>
                            </div>
                            <span id="stageCompleteBadge" class="text-[11px] sm:text-xs px-3 py-1 rounded-full font-bold bg-slate-100 text-slate-600 border border-slate-200 self-start sm:self-auto flex-shrink-0">
                                Status: Pending
                            </span>
                        </div>

                        <!-- Hardware & Software Badges (Layer 1 Virtual Sensing via JSON Payload) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Layer 1: Hardware Lapangan</span>
                                    <span class="text-[9px] font-mono font-bold text-[#1E4E79] bg-sky-50 px-2 py-0.5 rounded border border-sky-200 inline-flex items-center gap-1 whitespace-nowrap">
                                        <i class="fa-solid fa-code text-[8px]"></i> JSON Payload Surrogate
                                    </span>
                                </div>
                                <span id="activeHardwareName" class="text-[#0F2942] font-bold block mt-1.5">-</span>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200 min-w-0">
                                <span class="text-[10px] text-slate-500 font-bold block uppercase tracking-wider">Layer 3: Software Sistem</span>
                                <span id="activeSoftwareName" class="text-[#0F2942] font-bold block mt-1.5">-</span>
                            </div>
                        </div>

                        <!-- Interactive Stage Visual Graphics -->
                        <div id="stageVisualGraphic" class="p-3.5 sm:p-6 rounded-xl bg-gradient-to-br from-slate-50 to-sky-50/30 border border-gray-200 mb-5 sm:mb-6 flex flex-col items-center justify-center text-center relative overflow-hidden min-h-[140px] sm:min-h-[175px] shadow-inner">
                            <!-- Dynamic Graphic inserted via JS -->
                        </div>

                        <!-- Stage Explanation / Advisory Recommendation -->
                        <div class="mb-5 sm:mb-6 p-3.5 sm:p-4 rounded-xl bg-sky-50/50 border border-sky-100 text-xs">
                            <h4 class="text-[#0F2942] font-bold mb-1 flex items-center text-xs">
                                <i class="fa-solid fa-lightbulb text-amber-500 mr-2"></i>
                                Penjelasan Konsultan (To-Be Architecture):
                            </h4>
                            <p id="activeStageExplanation" class="text-slate-600 leading-relaxed text-[11.5px]">
                                -
                            </p>
                        </div>

                        <!-- Action Buttons Container -->
                        <div id="stageActionButtons" class="pt-2 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3">
                            <!-- Dynamic Buttons rendered via JS based on current stage -->
                        </div>

                        <!-- Anti-Duplicate & Idempotency Guard Strip -->
                        <div id="resilienceLabStrip" class="mt-4 p-3 sm:p-3.5 rounded-xl bg-slate-50/90 border border-slate-200/90">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                                <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#0F2942] flex items-center gap-1.5">
                                    <i class="fa-solid fa-fingerprint text-[#1E4E79] flex-shrink-0"></i>
                                    <span>Penjaga Klik Ganda &amp; Anti-Duplikat (Idempotency-Key)</span>
                                </span>
                                <span id="resilienceStatusBadge" class="text-[10px] font-mono px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">
                                    Idempotent Strict Lock &middot; Zero Double Write
                                </span>
                            </div>
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2">
                                <button type="button" id="btn-resilience-idemp" onclick="runIdempotencyDuplicateTest()" class="w-full sm:w-auto px-3.5 py-2 sm:py-1.5 rounded-lg bg-white hover:bg-sky-50 text-[#1E4E79] border border-sky-300 text-[11px] font-bold shadow-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                                    <i class="fa-solid fa-fingerprint"></i>
                                    <span>Uji Klik Ganda / Anti-Duplikat (2x Request)</span>
                                </button>
                                <span class="text-[11px] text-slate-500">
                                    Mengirim 2 request paralel identik agar 1x diproses DB &amp; klik ke-2 diblokir aman (<code>idempotent_replay=true</code>).
                                </span>
                            </div>
                            <div id="resilienceResultSummary" class="hidden mt-2.5 pt-2.5 border-t border-slate-200 text-[11px] leading-relaxed"></div>
                        </div>

                        <!-- Quick Stage Navigation Toolbar -->
                        <div class="mt-5 pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2.5 sm:gap-3 text-xs">
                            <div class="grid grid-cols-2 gap-2 sm:contents">
                                <button type="button" onclick="navigateStep(-1)" id="btnNavPrev" class="px-3 sm:px-3.5 py-2 rounded-xl border border-gray-200 bg-white hover:bg-slate-50 text-slate-700 font-bold flex items-center justify-center gap-1.5 shadow-sm transition-all cursor-pointer" title="Kembali ke Tahap Sebelumnya">
                                    <i class="fa-solid fa-arrow-left text-[11px]"></i>
                                    <span>Sebelumnya</span>
                                </button>
                                <button type="button" onclick="navigateStep(1)" id="btnNavNext" class="sm:order-3 px-3 sm:px-3.5 py-2 rounded-xl border border-sky-200 bg-sky-50 hover:bg-sky-100 text-[#1E4E79] font-bold flex items-center justify-center gap-1.5 shadow-sm transition-all cursor-pointer" title="Lanjut ke Tahap Selanjutnya">
                                    <span>Selanjutnya</span>
                                    <i class="fa-solid fa-arrow-right text-[11px]"></i>
                                </button>
                            </div>
                            <div class="sm:order-2 flex items-center justify-center flex-wrap gap-1 font-mono text-[11px]">
                                <span class="text-[10px] uppercase font-bold text-slate-400 mr-1 font-sans">Lompat:</span>
                                <?php for($i = 1; $i <= 7; $i++): ?>
                                    <button type="button" onclick="selectStageView(<?= $i ?>)" id="quick-stage-<?= $i ?>" class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl border border-gray-200 bg-white hover:bg-sky-50 hover:border-sky-300 hover:text-[#1E4E79] font-bold text-slate-700 transition-all flex items-center justify-center cursor-pointer" title="Buka Langsung Tahap <?= $i ?>">
                                        <?= $i ?>
                                    </button>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>

                    <!-- GS1 e-Label Anatomy Visualization -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3 pb-2 border-b border-gray-100">
                            <h3 class="text-xs font-bold text-[#0F2942] flex items-center">
                                <i class="fa-solid fa-tag text-[#1E4E79] mr-2"></i>
                                Anatomi Standar GS1 e-Label (Pallet &amp; Cargo Unit)
                            </h3>
                            <span class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded border border-gray-200 font-semibold">GS1-128 / SSCC-18</span>
                        </div>
                        
                        <div class="bg-white text-slate-900 p-3 sm:p-4 rounded-xl font-mono text-[11px] shadow-sm border-2 border-dashed border-gray-300">
                            <div class="border-b border-gray-200 pb-2 mb-2 grid grid-cols-1 sm:grid-cols-2 gap-1.5 sm:gap-2 text-[10px]">
                                <div class="min-w-0 break-words">
                                    <strong class="text-slate-800">SHIP TO:</strong> <span id="label-dest" class="text-slate-700">DPS - DENPASAR</span><br>
                                    <strong class="text-slate-800">CONSIGNEE:</strong> <span id="label-consignee" class="text-slate-700">-</span>
                                </div>
                                <div class="sm:text-right min-w-0 break-words">
                                    <strong class="text-slate-800">AWB:</strong> <span id="label-awb" class="text-slate-700">-</span><br>
                                    <strong class="text-slate-800">PIECES:</strong> <span id="label-qty" class="text-slate-700">-</span> | <strong class="text-slate-800">WEIGHT:</strong> <span id="label-weight" class="text-slate-700">-</span>
                                </div>
                            </div>
                            <div class="border-b border-gray-200 pb-2 mb-2 text-center">
                                <div class="h-8 barcode-stripe rounded w-full mb-1"></div>
                                <div class="text-[9px] text-slate-600 font-bold break-all">
                                    (01) <span id="label-gtin">-</span> (10) <span id="label-batch">-</span> (17) <span id="label-exp">-</span>
                                </div>
                            </div>
                            <div class="text-center pt-1">
                                <div class="h-10 barcode-stripe rounded w-full mb-1"></div>
                                <div class="text-[11px] sm:text-xs font-black tracking-wider sm:tracking-widest text-[#0F2942] break-all">
                                    (00) <span id="label-sscc">-</span>
                                </div>
                                <span class="text-[8px] text-slate-500 uppercase tracking-tighter block mt-0.5">Serial Shipping Container Code (SSCC) — Primary Key Unit Logistik</span>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Right Column: Live JSON Payload Inspector & Transaction Logs (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- JSON Payload Inspector Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[360px] sm:h-[520px] min-w-0">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942]">REST API &amp; JSON Payload Inspector</h3>
                            </div>
                            <button onclick="copyPayloadToClipboard()" class="text-[10px] text-slate-600 hover:text-[#1E4E79] px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 border border-gray-200 transition-colors font-semibold flex items-center cursor-pointer">
                                <i class="fa-solid fa-copy mr-1.5 text-[#1E4E79]"></i> Salin JSON
                            </button>
                        </div>

                        <!-- Sub-Tabs: Request vs Response vs Master JSON -->
                        <div class="flex gap-1.5 mb-3">
                            <button id="tabBtnRequest" onclick="switchPayloadTab('request')" class="flex-1 py-1.5 px-1.5 sm:px-2 rounded-lg text-[11px] sm:text-xs font-bold bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] shadow-sm transition-all flex items-center justify-center cursor-pointer whitespace-nowrap">
                                <i class="fa-solid fa-arrow-up-right-from-square mr-1 text-[10px] sm:text-[11px]"></i> Request
                            </button>
                            <button id="tabBtnResponse" onclick="switchPayloadTab('response')" class="flex-1 py-1.5 px-1.5 sm:px-2 rounded-lg text-[11px] sm:text-xs font-semibold bg-slate-100 text-slate-600 hover:text-slate-800 border border-gray-200 transition-all flex items-center justify-center cursor-pointer whitespace-nowrap">
                                <i class="fa-solid fa-arrow-down-left-and-up-right-to-center mr-1 text-[10px] sm:text-[11px]"></i> Response
                            </button>
                            <button id="tabBtnMaster" onclick="switchPayloadTab('master')" class="flex-1 py-1.5 px-1.5 sm:px-2 rounded-lg text-[11px] sm:text-xs font-semibold bg-slate-100 text-[#1E4E79] hover:bg-sky-50 hover:text-[#0F2942] border border-gray-200 transition-all flex items-center justify-center font-bold cursor-pointer whitespace-nowrap" title="Lihat Satu Dokumen JSON Terpadu untuk Kargo Ini">
                                <i class="fa-solid fa-box-open mr-1 text-[10px] sm:text-[11px]"></i> Master JSON
                            </button>
                        </div>

                        <!-- Code Container with Scrollbar -->
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="jsonPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat data JSON payload...</pre>
                        </div>

                        <!-- Standard Compliance Indicator -->
                        <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                            <span class="text-slate-500 font-medium">Standar Protokol:</span>
                            <span id="payloadStandardBadge" class="font-mono text-emerald-700 font-bold bg-emerald-50 px-2.5 py-0.5 rounded-lg border border-emerald-200 text-[10px]">
                                GS1 AIDC / JSON Schema
                            </span>
                        </div>
                    </div>

                    <!-- Transaction Audit Trail Logs (Timeline) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3 pb-2 border-b border-gray-100">
                            <h3 class="text-xs font-bold text-[#0F2942] flex items-center">
                                <i class="fa-solid fa-clock-rotate-left text-[#1E4E79] mr-2"></i>
                                Audit Trail Perpindahan Data (Database Log)
                            </h3>
                            <span id="logCountBadge" class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded-full border border-gray-200 font-bold">0 Record</span>
                        </div>

                        <div id="auditTimelineContainer" class="space-y-2.5 max-h-60 overflow-y-auto pr-1">
                            <p class="text-slate-400 text-xs text-center py-4">Belum ada aktivitas terekam.</p>
                        </div>
                    </div>

                </div>

            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- VIEW 2: DASHBOARD TMS (TRANSPORT MANAGEMENT SYSTEM & TAS GATE - TAHAP 1) -->
        <!-- ========================================================================= -->
        <div id="view-system-tms" class="system-view space-y-4 sm:space-y-6 hidden">
            
            <!-- TMS System Header Banner -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4 pb-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-3.5 min-w-0">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-2xl bg-sky-50 border border-sky-200 text-[#1E4E79] flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                            <i class="fa-solid fa-truck"></i>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] leading-snug">Transport Management System &amp; TAS Gate</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 whitespace-nowrap">
                                Tahap 1 Operasional
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 self-start md:self-auto">
                        <span class="text-[11px] sm:text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-bold flex items-center gap-1.5 whitespace-nowrap">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                            TAS Portal Online
                        </span>
                    </div>
                </div>

                <!-- 4-Layer Architecture Pill Strip -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 sm:gap-3 mt-4 text-[11px]">
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 1 (Hardware)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Long-Range RFID &amp; Boom Barrier</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 2 (Network)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Wi-Fi 6 Industrial &amp; Fiber Optic</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 3 (Software)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Intermodal TMS / TAS Web Portal</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 4 (Protocol)</span>
                        <span class="font-bold text-[#1E4E79] block mt-0.5">EDIFACT / REST API Ingest</span>
                    </div>
                </div>
            </div>

            <!-- TMS Live KPI Strip -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 text-xs">
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Truk Terjadwal Hari Ini</span>
                        <span id="tms-total-trucks-kpi" class="text-lg sm:text-2xl font-black text-[#0F2942] font-mono mt-1 block leading-tight"><?= $totalTrucksCount ?> <span class="text-[11px] sm:text-xs text-slate-500 font-sans font-normal">Armada</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-truck-moving"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Alokasi Dock Slot</span>
                        <span id="tms-dock-summary-stat" class="text-base sm:text-2xl font-black text-emerald-600 font-mono mt-1 block leading-tight">0/3 Terisi <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">3 Kosong</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-warehouse"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Efisiensi Dwell Time</span>
                        <span class="text-lg sm:text-2xl font-black text-[#1E4E79] font-mono mt-1 block leading-tight">-81% <span class="block sm:inline text-[11px] sm:text-xs text-emerald-600 font-sans font-bold">15 mnt</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-gauge-high"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Status Barrier Gate</span>
                        <span id="tms-barrier-status-kpi" class="text-base sm:text-2xl font-black text-emerald-700 font-mono mt-1 block leading-tight">READY <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">1.2s Boom</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-torii-gate"></i>
                    </div>
                </div>
            </div>

            <!-- TMS Main Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                <!-- Left Column: Dock Management & Auto-Synced Truck Console (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- Visual Dock Allocation Cards -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                    <i class="fa-solid fa-dolly text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                                    <span>Status Live Terminal Cargo Docks (Inbound Unloading Bay)</span>
                                </h3>
                                <p class="text-[10px] text-slate-500 mt-0.5">Alokasi dock otomatis tersinkron dari database <code class="font-mono text-[#1E4E79]">truck_arrivals</code> &mdash; klik kartu untuk inspeksi detail armada</p>
                            </div>
                            <div class="flex items-center space-x-2 flex-shrink-0">
                                <span id="tms-dock-occupied-badge" class="text-[10px] font-mono text-rose-700 bg-rose-50 px-2 py-0.5 rounded-full border border-rose-200 font-bold">0 Terisi</span>
                                <span id="tms-dock-available-badge" class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 font-bold">3 Kosong</span>
                            </div>
                        </div>

                        <!-- 3 Interactive Inspection Dock Cards (Read-Only Sync dari Database) -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" id="tmsDockCardsContainer">
                            <?php foreach (['DOCK-01', 'DOCK-02', 'DOCK-03'] as $dockName): ?>
                                <div id="dock-card-<?= $dockName ?>" onclick="handleDockCardClick('<?= $dockName ?>')" class="p-3.5 rounded-xl border-2 border-dashed border-emerald-300 bg-emerald-50/20 text-center transition-all cursor-pointer hover:border-emerald-500 hover:bg-emerald-50 hover:shadow-md relative overflow-hidden group select-none" title="Klik untuk lihat rincian dock">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[10px] font-bold text-emerald-700 uppercase font-mono"><?= str_replace('-', ' ', $dockName) ?></span>
                                        <span id="dock-badge-<?= $dockName ?>" class="text-[8.5px] px-1.5 py-0.5 rounded font-extrabold uppercase bg-emerald-100 text-emerald-700 border border-emerald-200">KOSONG</span>
                                    </div>
                                    <div id="dock-icon-<?= $dockName ?>" class="my-2 text-2xl text-emerald-500 group-hover:scale-105 transition-transform">
                                        <i class="fa-solid fa-circle-check"></i>
                                    </div>
                                    <span id="dock-plate-<?= $dockName ?>" class="text-xs font-bold text-emerald-700 block font-mono truncate">TERSEDIA</span>
                                    <span id="dock-status-<?= $dockName ?>" class="text-[9px] text-emerald-700 font-semibold block mt-0.5 truncate">Standby Leveler</span>
                                    <span id="dock-sub-<?= $dockName ?>" class="text-[8.5px] text-slate-400 font-semibold block mt-1">Klik Info</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Auto-Synced TMS Truck Arrival Console (Zero Re-Entry Read-Only View) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 relative overflow-hidden">
                        
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="flex items-center gap-2 flex-wrap min-w-0">
                                <i class="fa-solid fa-id-card-clip text-[#1E4E79] text-base flex-shrink-0"></i>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider">
                                    Data Kedatangan Truk di TMS (Auto-Sync)
                                </h3>
                                <span class="px-2.5 py-0.5 rounded-full text-[9.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase tracking-wide">
                                    Zero Re-entry &bull; Khusus TMS
                                </span>
                            </div>
                            <div class="flex items-center space-x-2 flex-shrink-0">
                                <span id="tms-cargo-stage-badge" class="text-[10px] font-mono text-[#1E4E79] bg-sky-50 px-2.5 py-1 rounded-full border border-sky-200 font-bold">
                                    Tahap 1: SCHEDULED
                                </span>
                            </div>
                        </div>

                        <!-- Zero Re-entry & Data Filtering Info Strip -->
                        <div class="mb-4 p-3 sm:p-3.5 rounded-xl bg-sky-50/70 border border-sky-200/90 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="space-y-0.5 min-w-0">
                                <div class="font-bold text-[#0F2942] flex items-center gap-1.5">
                                    <i class="fa-solid fa-diagram-project text-[#1E4E79] flex-shrink-0"></i>
                                    <span>Sinkronisasi Otomatis dari Input Kargo (Single Entry Point)</span>
                                </div>
                                <p class="text-[11px] text-slate-600 leading-relaxed">
                                    Tidak ada pengisian ulang data di TMS. Sistem hanya menerima atribut transportasi &amp; slot dock yang dibutuhkan modul TMS (detail komoditas, berat, &amp; SSCC tetap di CMS/W&amp;B).
                                </p>
                            </div>
                            <a href="cargo_input" class="w-full sm:w-auto flex-shrink-0 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-white hover:bg-sky-50 text-[#1E4E79] font-bold text-[11px] border border-sky-300 shadow-xs transition-all">
                                <i class="fa-solid fa-plus"></i>
                                <span>Input Kargo Baru</span>
                            </a>
                        </div>

                        <!-- Read-Only TMS Data Grid (Hanya Data yang Dibutuhkan TMS) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5 mb-5 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-car text-[#1E4E79] mr-1"></i> Nomor Plat Polisi
                                </span>
                                <span id="tms-view-plate" class="text-sm font-mono font-black text-[#0F2942] block">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-user text-[#1E4E79] mr-1"></i> Nama Supir Terdaftar
                                </span>
                                <span id="tms-view-driver" class="text-xs font-bold text-slate-800 block mt-0.5">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-building text-[#1E4E79] mr-1"></i> Vendor Transportasi
                                </span>
                                <span id="tms-view-transporter" class="text-xs font-semibold text-slate-800 block mt-0.5 truncate" title="-">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-warehouse text-[#1E4E79] mr-1"></i> Alokasi Dock Unloading
                                </span>
                                <span id="tms-view-dock" class="text-sm font-mono font-black text-[#1E4E79] block">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-barcode text-[#1E4E79] mr-1"></i> Kode Booking TAS
                                </span>
                                <span id="tms-view-booking" class="text-xs font-mono font-bold text-[#1E4E79] block mt-0.5">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-shield text-[#1E4E79] mr-1"></i> Status TAS Gate
                                </span>
                                <span id="tms-view-status" class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200 mt-0.5">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200 sm:col-span-2 lg:col-span-1">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-hashtag text-[#1E4E79] mr-1"></i> ID Armada (TMS)
                                </span>
                                <span id="tms-view-truck-id" class="text-[11px] font-mono font-bold text-slate-700 block mt-0.5 truncate">-</span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200 sm:col-span-2">
                                <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider mb-1">
                                    <i class="fa-solid fa-clock text-[#1E4E79] mr-1"></i> Waktu Pre-Alert / Kedatangan (ETA)
                                </span>
                                <span id="tms-view-arrival" class="text-xs font-mono font-semibold text-slate-700 block mt-0.5">-</span>
                            </div>
                        </div>

                        <!-- Papan Instruksi LED VMS Gerbang Masuk untuk Supir Truk -->
                        <div id="tms-driver-vms-banner" class="mb-4 p-3 sm:p-3.5 rounded-xl bg-[#0F2942] text-white border border-slate-700 shadow-inner flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                                <span class="w-8 h-8 rounded-lg bg-[#1E4E79]/30 border border-sky-400/40 text-sky-300 flex items-center justify-center text-sm shrink-0">
                                    <i class="fa-solid fa-tv"></i>
                                </span>
                                <div class="min-w-0">
                                    <span class="text-[9.5px] uppercase font-mono font-bold text-sky-300 tracking-wider block">Papan LED VMS Gerbang Masuk (Panduan Supir Truk)</span>
                                    <span id="tms-driver-vms-text" class="font-mono font-bold text-amber-300 text-xs block mt-0.5 break-words">Menunggu Check-In ANPR / Scan TAS di Gerbang...</span>
                                </div>
                            </div>
                            <span id="tms-driver-vms-badge" class="text-[9.5px] font-mono px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 border border-slate-600 font-bold shrink-0 self-start sm:self-center">PRE-GATE</span>
                        </div>

                        <!-- TMS Operational Action Buttons (Hanya Trigger Gate Verification, Tanpa Re-entry Form) -->
                        <div class="pt-2 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2.5 sm:gap-3 border-t border-gray-100">
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5">
                                <button type="button" id="btn-tms-verify-gate" onclick="submitTMSCheckIn()" class="w-full sm:w-auto px-4 sm:px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center justify-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                                    <i id="btn-tms-verify-icon" class="fa-solid fa-torii-gate mr-2 flex-shrink-0"></i>
                                    <span id="btn-tms-verify-text">Verifikasi Kedatangan Truk di Gate (Tahap 1)</span>
                                </button>
                            </div>
                            <button type="button" onclick="switchSystemDashboard('cms')" class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-[#1E4E79] text-xs font-bold border border-sky-200 shadow-sm transition-all flex items-center justify-center text-center cursor-pointer">
                                <span>Lanjut ke Cargo Management System &amp; Inbound AIDC</span>
                                <i class="fa-solid fa-arrow-right ml-1.5 text-xs flex-shrink-0"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Inbound Trucks Feed Table -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3.5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100">
                            <div>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                    <i class="fa-solid fa-list-check text-[#1E4E79] mr-2 text-sm"></i>
                                    Log Antrean Kedatangan Truk (Database: truck_arrivals)
                                </h3>
                                <p class="text-[10px] text-slate-500 mt-0.5">Terisi otomatis saat data dimasukkan pada halaman Input Kargo (Zero Re-entry)</p>
                            </div>
                            <span id="tms-truck-count-badge" class="text-[10px] font-mono text-[#1E4E79] bg-sky-50 px-2.5 py-0.5 rounded-full border border-sky-200 font-bold self-start sm:self-auto">
                                Menampilkan <?= count($trucks) ?> dari <?= $totalTrucksCount ?> Armada
                            </span>
                        </div>

                        <!-- Filter Status, Pencarian & Batas Baris -->
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-2.5 text-[11px]">
                            <div class="flex flex-wrap items-center gap-1" id="tmsStatusFilterBar">
                                <button type="button" onclick="setTmsStatusFilter('ALL')" data-tms-filter="ALL" class="tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] border border-transparent transition-all cursor-pointer">
                                    Semua <span class="font-mono opacity-85" id="tms-cnt-ALL">(<?= $totalTrucksCount ?>)</span>
                                </button>
                                <button type="button" onclick="setTmsStatusFilter('SCHEDULED')" data-tms-filter="SCHEDULED" class="tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-slate-50 text-slate-600 hover:bg-amber-50 hover:text-amber-700 border border-gray-200 transition-all cursor-pointer">
                                    SCHEDULED <span class="font-mono opacity-80" id="tms-cnt-SCHEDULED">(<?= $tmsStatusCounts['SCHEDULED'] ?>)</span>
                                </button>
                                <button type="button" onclick="setTmsStatusFilter('ARRIVED')" data-tms-filter="ARRIVED" class="tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-slate-50 text-slate-600 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200 transition-all cursor-pointer">
                                    ARRIVED <span class="font-mono opacity-80" id="tms-cnt-ARRIVED">(<?= $tmsStatusCounts['ARRIVED'] ?>)</span>
                                </button>
                                <button type="button" onclick="setTmsStatusFilter('UNLOADING')" data-tms-filter="UNLOADING" class="tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-slate-50 text-slate-600 hover:bg-blue-50 hover:text-blue-700 border border-gray-200 transition-all cursor-pointer">
                                    UNLOADING <span class="font-mono opacity-80" id="tms-cnt-UNLOADING">(<?= $tmsStatusCounts['UNLOADING'] ?>)</span>
                                </button>
                                <button type="button" onclick="setTmsStatusFilter('COMPLETED')" data-tms-filter="COMPLETED" class="tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-slate-50 text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 border border-gray-200 transition-all cursor-pointer">
                                    COMPLETED <span class="font-mono opacity-80" id="tms-cnt-COMPLETED">(<?= $tmsStatusCounts['COMPLETED'] ?>)</span>
                                </button>
                            </div>

                            <div class="flex items-center gap-2">
                                <div class="relative flex-1 sm:w-44">
                                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-[10px] absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                    <input type="text" id="tmsQueueSearchInput" oninput="handleTmsSearchInput(this.value)" placeholder="Cari plat / supir / booking..." class="w-full pl-7 pr-2.5 py-1.5 rounded-lg border border-gray-200 bg-slate-50 text-[11px] text-[#0F2942] focus:outline-none focus:ring-1 focus:ring-[#1E4E79]">
                                </div>
                                <select id="tmsQueueLimitSelect" onchange="changeTmsQueueLimit(this.value)" class="px-2 py-1.5 rounded-lg border border-gray-200 bg-slate-50 text-[11px] font-bold text-slate-700 focus:outline-none cursor-pointer" title="Jumlah baris per halaman">
                                    <option value="10">10 / hal</option>
                                    <option value="15" selected>15 / hal</option>
                                    <option value="25">25 / hal</option>
                                    <option value="all">Semua</option>
                                </select>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full md:min-w-[600px] mobile-card-table text-left text-xs">
                                <thead>
                                    <tr class="text-[10px] uppercase font-bold text-slate-400 border-b border-gray-100 bg-slate-50/50">
                                        <th class="py-2.5 px-3">Plat Nomor</th>
                                        <th class="py-2.5 px-3">Supir</th>
                                        <th class="py-2.5 px-3">Transporter</th>
                                        <th class="py-2.5 px-3">Dock</th>
                                        <th class="py-2.5 px-3">Kode Booking</th>
                                        <th class="py-2.5 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="tmsTruckArrivalsTbody" class="divide-y divide-gray-100 text-slate-700">
                                    <?php foreach ($trucks as $trk):
                                        $stUpper = strtoupper((string)$trk['status']);
                                        $stBadgeCls = match ($stUpper) {
                                            'ARRIVED' => 'bg-sky-50 text-[#1E4E79] border-sky-200',
                                            'UNLOADING' => 'bg-blue-50 text-blue-700 border-blue-200',
                                            'COMPLETED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                            default => 'bg-amber-50 text-amber-700 border-amber-200',
                                        };
                                    ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-2 px-3 font-mono font-bold text-[#0F2942]"><?= htmlspecialchars($trk['truck_plate']) ?></td>
                                            <td class="py-2 px-3"><?= htmlspecialchars($trk['driver_name']) ?></td>
                                            <td class="py-2 px-3 text-slate-500"><?= htmlspecialchars($trk['transporter_company']) ?></td>
                                            <td class="py-2 px-3 font-mono font-bold text-[#1E4E79]"><?= htmlspecialchars($trk['dock_slot']) ?></td>
                                            <td class="py-2 px-3 font-mono text-[11px] text-slate-500"><?= htmlspecialchars($trk['booking_code']) ?></td>
                                            <td class="py-2 px-3">
                                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border <?= $stBadgeCls ?>">
                                                    <?= htmlspecialchars($trk['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination Footer -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2.5 border-t border-gray-100 text-[11px] text-slate-500">
                            <span id="tms-queue-range-info">Menampilkan 1–<?= count($trucks) ?> dari <?= $totalTrucksCount ?> armada</span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" id="tms-page-prev" onclick="loadTmsQueuePage(tmsQueueState.page - 1)" class="px-2.5 py-1 rounded-lg border border-gray-200 bg-white hover:bg-slate-50 text-slate-700 font-bold disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                                    <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                                </button>
                                <span id="tms-page-indicator" class="px-2.5 py-1 rounded-lg bg-slate-100 text-[#0F2942] font-mono font-bold">Hal 1 / 1</span>
                                <button type="button" id="tms-page-next" onclick="loadTmsQueuePage(tmsQueueState.page + 1)" class="px-2.5 py-1 rounded-lg border border-gray-200 bg-white hover:bg-slate-50 text-slate-700 font-bold disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                                    Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Right Column: TMS Dedicated Payload Inspector & Advisory (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- TMS JSON Payload Inspector -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[340px] sm:h-[460px]">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942]">TMS Inbound Gate API Payload</h3>
                            </div>
                            <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-bold">TMS-ONLY FILTERED</span>
                        </div>
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="tmsPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat JSON TMS Gate Ingest...</pre>
                        </div>
                    </div>

                    <!-- To-Be Consultant Recommendation Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3">
                        <div class="flex items-center space-x-2 text-xs font-bold text-[#0F2942]">
                            <i class="fa-solid fa-graduation-cap text-[#1E4E79]"></i>
                            <span>Rekomendasi Konsultan (To-Be TMS/TAS &amp; Zero Re-entry):</span>
                        </div>
                        <p class="text-slate-600 text-[11.5px] leading-relaxed">
                            Penerapan <strong>Truck Appointment System (TAS)</strong> terintegrasi dengan prinsip <strong>Zero Re-entry Data</strong> membuat data armada dari Input Kargo langsung mengalir ke gerbang bandara tanpa input ulang. TMS hanya menyerap data kendaraan &amp; slot dock, sementara detail komoditas diproses oleh CMS, AVSEC, dan Weight &amp; Balance.
                        </p>
                        <div class="pt-2">
                            <button onclick="switchSystemDashboard('cms')" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#1E4E79] hover:to-[#0F2942] text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-2 cursor-pointer">
                                <span>Lanjut ke CMS Dashboard (Tahap 2 &amp; 3)</span>
                                <i class="fa-solid fa-arrow-right text-xs"></i>
                            </button>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- VIEW 3: DASHBOARD CMS (CARGO MANAGEMENT SYSTEM & INBOUND AIDC - TAHAP 2-3)-->
        <!-- ========================================================================= -->
        <div id="view-system-cms" class="system-view space-y-4 sm:space-y-6 hidden">
            
            <!-- CMS Header Banner -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4 pb-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-3.5 min-w-0">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-2xl bg-sky-50 border border-sky-200 text-[#1E4E79] flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                            <i class="fa-solid fa-laptop-code"></i>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] leading-snug">Cargo Management System &amp; Inbound AIDC</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 whitespace-nowrap">
                                Tahap 2 &amp; 3 Operasional
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 self-start md:self-auto">
                        <span class="text-[11px] sm:text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-bold flex items-center gap-1.5 whitespace-nowrap">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                            CMS Core Active
                        </span>
                    </div>
                </div>

                <!-- 4-Layer Architecture Pill Strip -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 sm:gap-3 mt-4 text-[11px]">
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 1 (Ingest Format)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">JSON Payload (AIDC Inbound)</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 2 (Network)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Industrial Ethernet (REST / MQTT)</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 3 (Software)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">CMS Core &amp; Inbound Edge Service</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 4 (Protocol)</span>
                        <span class="font-bold text-[#1E4E79] block mt-0.5">GS1 AI (00) SSCC &amp; IATA e-AWB</span>
                    </div>
                </div>
            </div>

            <!-- CMS Live KPI Strip -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 text-xs">
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Format Stream Ingest</span>
                        <span class="text-lg sm:text-2xl font-black text-[#0F2942] font-mono mt-1 block leading-tight">JSON <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">Payload</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-code"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">GS1 SSCC Validasi</span>
                        <span class="text-lg sm:text-2xl font-black text-emerald-600 font-mono mt-1 block leading-tight">100% <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">Captured</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-barcode"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">e-AWB Match Rate</span>
                        <span class="text-lg sm:text-2xl font-black text-[#1E4E79] font-mono mt-1 block leading-tight">100% <span class="block sm:inline text-[11px] sm:text-xs text-emerald-600 font-sans font-bold">Matched</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-file-circle-check"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Routing Alur Keamanan</span>
                        <span class="text-base sm:text-2xl font-black text-emerald-700 font-mono mt-1 block leading-tight">LANE-02 <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">AVSEC</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-arrows-turn-to-dots"></i>
                    </div>
                </div>
            </div>

            <!-- CMS Main Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                <!-- Left Column (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- Scanner & e-AWB Workstation Card (JSON Ingestion) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 relative overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="flex items-center space-x-2 min-w-0">
                                <i class="fa-solid fa-code text-[#1E4E79] text-base flex-shrink-0"></i>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider">
                                    Pemindaian Inbound Data Ingest (JSON) &amp; Pencocokan e-AWB
                                </h3>
                            </div>
                            <span id="cms-scanner-status-badge" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 uppercase tracking-wide self-start sm:self-auto flex-shrink-0">
                                <i class="fa-solid fa-hourglass-start mr-1"></i>Menunggu Ingest JSON
                            </span>
                        </div>

                        <!-- JSON Ingestion Stream Console (Menggantikan Hardware Fisik RFID dengan Data JSON) -->
                        <div class="p-3 sm:p-4 rounded-xl bg-[#0A1628] border border-slate-800 mb-5 shadow-inner relative overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-800 text-xs font-mono">
                                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 min-w-0">
                                    <span class="flex h-2.5 w-2.5 relative flex-shrink-0">
                                        <span id="cms-json-indicator-ping" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                                        <span id="cms-json-indicator-dot" class="relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500"></span>
                                    </span>
                                    <span class="text-slate-200 font-bold text-[10.5px] sm:text-[11px] tracking-wide break-all">STREAM: AIDC_INBOUND_INGEST.json</span>
                                    <span class="text-[10px] text-sky-400 bg-teal-950/60 px-1.5 py-0.5 rounded border border-sky-800/60">application/json</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span id="cms-json-status-tag" class="text-[10px] font-mono text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/80">STANDBY - WAITING JSON INGEST</span>
                                    <span class="hidden sm:inline-block text-[10px] font-mono text-slate-400 bg-slate-800/60 px-2 py-0.5 rounded border border-slate-700">REST API / MQTT</span>
                                </div>
                            </div>

                            <!-- JSON Raw Viewer -->
                            <pre id="cms-json-payload-display" class="font-mono text-[11px] leading-relaxed text-emerald-400 bg-[#060D1A] p-3 sm:p-3.5 rounded-xl border border-slate-800/90 overflow-x-auto max-h-52 scrollbar-thin select-all"><code>// Memuat stream JSON pemindaian...</code></pre>

                            <!-- Console Bottom Metadata -->
                            <div class="mt-3 pt-2.5 border-t border-slate-800/80 flex flex-wrap items-center justify-between gap-2.5 text-xs font-mono">
                                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                    <span class="text-slate-400 text-[11px]">Primary Key (SSCC):</span>
                                    <span id="cms-captured-sscc" class="text-slate-400 font-semibold bg-slate-800/80 px-2.5 py-0.5 rounded border border-slate-700 font-mono italic text-[11px] break-all">[ Menunggu Ingest JSON ]</span>
                                </div>
                                <div id="cms-gs1-pill-strip" class="hidden flex flex-wrap items-center gap-2 text-[10.5px]">
                                    <span class="bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-800/70 text-emerald-400 font-mono">AI (01) GTIN: <strong id="cms-gs1-gtin">-</strong></span>
                                    <span class="bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/70 text-sky-300 font-mono">Batch: <strong id="cms-gs1-batch">-</strong></span>
                                </div>
                            </div>
                        </div>

                        <!-- Sequential Action Buttons: Step 1 (Ingest JSON) -> Step 2 (Validate e-AWB) -->
                        <div class="pt-2 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2.5 sm:gap-3 border-t border-gray-100">
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5">
                                <!-- Tombol Tahap 2: Ingest Data Pemindaian JSON -->
                                <button type="button" id="btn-cms-scan-rfid" onclick="executeStage2Scan()" class="w-full sm:w-auto px-4 sm:px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center justify-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                                    <i class="fa-solid fa-code mr-2 text-sm flex-shrink-0"></i>
                                    <span id="btn-cms-scan-text">Kirim / Ingest Payload JSON (Tahap 2)</span>
                                </button>

                                <!-- Tombol Tahap 3: Validasi e-AWB (Awalnya Terkunci) -->
                                <button type="button" id="btn-cms-validate-awb" onclick="executeStage3Validate()" class="w-full sm:w-auto px-4 sm:px-5 py-2.5 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold border border-gray-200 cursor-not-allowed shadow-none flex items-center justify-center text-center transition-all opacity-70">
                                    <i id="btn-cms-validate-icon" class="fa-solid fa-lock mr-2 text-slate-400 flex-shrink-0"></i>
                                    <span id="btn-cms-validate-text">Validasi &amp; Registrasi e-AWB (Terkunci - Ingest JSON Dulu)</span>
                                </button>
                            </div>

                            <button type="button" onclick="switchSystemDashboard('tms')" class="w-full sm:w-auto px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center justify-center cursor-pointer">
                                <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                                <span>Kembali ke TMS</span>
                            </button>
                        </div>
                    </div>

                    <?php
                    // Filter cargos yang telah tervalidasi e-AWB dan teregistrasi di CMS (Stage >= 4, artinya Tahap 3 selesai)
                    $cmsRegisteredCargos = array_filter($cargos, function($cg) {
                        return (int)$cg['current_stage'] >= 4;
                    });
                    ?>

                    <!-- Inbound Cargo Ingestion Queue Table -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 mb-3 border-b border-gray-100">
                            <div>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                    <i class="fa-solid fa-boxes-stacked text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                                    <span>Antrean Masuk Kargo di CMS (Database: cargo_shipments)</span>
                                </h3>
                                <p class="text-[10px] text-slate-500 mt-0.5">Kargo otomatis masuk ke antrean ini setelah divalidasi dan registrasi di e-AWB (Tahap 3)</p>
                            </div>
                            <span id="cms-cargo-count-badge" class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2.5 py-0.5 rounded-full border border-gray-200 font-bold self-start sm:self-auto flex-shrink-0"><?= count($cmsRegisteredCargos) ?> Shipment</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full md:min-w-[600px] mobile-card-table text-left text-xs">
                                <thead>
                                    <tr class="text-[10px] uppercase font-bold text-slate-400 border-b border-gray-100 bg-slate-50/50">
                                        <th class="py-2.5 px-3">Air Waybill (e-AWB)</th>
                                        <th class="py-2.5 px-3">SSCC (18-Digit)</th>
                                        <th class="py-2.5 px-3">Komoditas</th>
                                        <th class="py-2.5 px-3">Shipper</th>
                                        <th class="py-2.5 px-3">Tahap</th>
                                        <th class="py-2.5 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="cmsCargoQueueTbody" class="divide-y divide-gray-100 text-slate-700">
                                    <?php if (empty($cmsRegisteredCargos)): ?>
                                        <tr id="cms-empty-queue-row">
                                            <td colspan="6" class="py-8 text-center text-slate-400">
                                                <div class="w-12 h-12 rounded-2xl bg-slate-50 border border-gray-200 text-slate-400 flex items-center justify-center text-xl mx-auto mb-2">
                                                    <i class="fa-solid fa-inbox"></i>
                                                </div>
                                                <span class="font-bold text-[#0F2942] block text-xs">Belum Ada Antrean Kargo Terdaftar di CMS</span>
                                                <span class="text-[11px] text-slate-400 mt-0.5 block">Kargo akan masuk ke antrean ini secara otomatis setelah berhasil dipindai via Ingest JSON (Tahap 2) &amp; divalidasi registrasi e-AWB (Tahap 3).</span>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($cmsRegisteredCargos as $cg): ?>
                                            <tr id="cms-cargo-row-<?= htmlspecialchars($cg['id']) ?>" class="hover:bg-slate-50/70 transition-colors">
                                                <td class="py-2 px-3 font-mono font-bold text-[#0F2942]"><?= htmlspecialchars($cg['awb_number']) ?></td>
                                                <td class="py-2 px-3 font-mono text-[11px] text-[#1E4E79] font-bold"><?= htmlspecialchars($cg['sscc']) ?></td>
                                                <td class="py-2 px-3 truncate max-w-[120px]"><?= htmlspecialchars($cg['description']) ?></td>
                                                <td class="py-2 px-3 text-slate-500 truncate max-w-[120px]"><?= htmlspecialchars($cg['shipper']) ?></td>
                                                <td class="py-2 px-3 font-bold text-[#1E4E79]">Tahap <?= htmlspecialchars($cg['current_stage']) ?></td>
                                                <td class="py-2 px-3">
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200">
                                                        <?= htmlspecialchars($cg['status']) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <!-- Right Column: Dedicated Payload Inspector & Recommendations (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- CMS JSON Payload Inspector -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[340px] sm:h-[460px]">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942]">CMS AIDC &amp; e-AWB JSON Payload</h3>
                            </div>
                            <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-bold">GS1 / IATA e-AWB</span>
                        </div>
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="cmsPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat JSON CMS Ingest...</pre>
                        </div>
                    </div>

                    <!-- To-Be Consultant Recommendation Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3">
                        <div class="flex items-center space-x-2 text-xs font-bold text-[#0F2942]">
                            <i class="fa-solid fa-graduation-cap text-[#1E4E79]"></i>
                            <span>Rekomendasi Konsultan (To-Be Inbound AIDC):</span>
                        </div>
                        <p class="text-slate-600 text-[11.5px] leading-relaxed">
                            Pencocokan otomatis tag <strong>GS1 SSCC 18-digit</strong> ke dokumen <strong>e-AWB IATA</strong> mengeliminasi seluruh kesalahan entri data manual (human error = 0%). Data fisik dan digital seketika tersinkronisasi, dan kargo langsung diteruskan ke jalur conveyor menuju X-Ray AVSEC tanpa tertahan di area receiving.
                        </p>
                        <div class="pt-2 flex items-center gap-2">
                            <button onclick="switchSystemDashboard('tms')" class="flex-1 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-arrow-left text-xs"></i>
                                <span>TMS</span>
                            </button>
                            <button onclick="switchSystemDashboard('avsec')" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#1E4E79] hover:to-[#0F2942] text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-1.5">
                                <span>AVSEC System</span>
                                <i class="fa-solid fa-arrow-right text-xs"></i>
                            </button>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- VIEW 4: DASHBOARD AVSEC SYSTEM (AVIATION SECURITY & SCREENING - TAHAP 4)   -->
        <!-- ========================================================================= -->
        <div id="view-system-avsec" class="system-view space-y-4 sm:space-y-6 hidden">
            
            <!-- AVSEC Header Banner -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4 pb-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-3.5 min-w-0">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-2xl bg-sky-50 border border-sky-200 text-[#1E4E79] flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] leading-snug">Aviation Security &amp; Screening</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 whitespace-nowrap">
                                Tahap 4 Operasional
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 self-start md:self-auto">
                        <span class="text-[11px] sm:text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-bold flex items-center gap-1.5 whitespace-nowrap">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                            ICAO Annex 17 Active
                        </span>
                    </div>
                </div>

                <!-- 4-Layer Architecture Pill Strip -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 sm:gap-3 mt-4 text-[11px]">
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 1 (Hardware)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Dual-View X-Ray (180x180cm, 320kV)</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 2 (Network)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Secure AVSEC Industrial Network</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 3 (Software)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Aviation Security System (AVSEC)</span>
                    </div>
                    <div class="p-2.5 sm:p-3 rounded-xl bg-slate-50 border border-gray-200 min-w-0 break-words">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 4 (Protocol)</span>
                        <span class="font-bold text-[#1E4E79] block mt-0.5">ICAO CSD Certificate &amp; REST Alert</span>
                    </div>
                </div>
            </div>

            <!-- AVSEC Live KPI Strip -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 text-xs">
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Penetrasi Baja X-Ray</span>
                        <span class="text-lg sm:text-2xl font-black text-[#0F2942] font-mono mt-1 block leading-tight">80 <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">mm Baja 320kV</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-atom"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Tingkat Kelolosan (Pass)</span>
                        <span class="text-lg sm:text-2xl font-black text-emerald-600 font-mono mt-1 block leading-tight">98.5% <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">CLEARED</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-shield-check"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Sertifikat CSD Digital</span>
                        <span class="text-base sm:text-2xl font-black text-[#1E4E79] font-mono mt-1 block leading-tight">ACTIVE <span class="block sm:inline text-[11px] sm:text-xs text-emerald-600 font-sans font-bold">Encrypted</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-certificate"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0 flex-1">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Protokol Karantina</span>
                        <span class="text-base sm:text-2xl font-black text-rose-600 font-mono mt-1 block leading-tight">AUTO-LOCK <span class="block sm:inline text-[11px] sm:text-xs text-slate-500 font-sans font-normal">Spur Vault</span></span>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-sm sm:text-lg">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                </div>
            </div>

            <!-- AVSEC Main Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                <!-- Left Column: Dual-View Console & CSD Certificate (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- AVSEC X-Ray Screening Stream Console (Menggantikan Hardware Fisik dengan Data JSON) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="flex items-center space-x-2 min-w-0">
                                <i class="fa-solid fa-shield-halved text-[#1E4E79] text-base flex-shrink-0"></i>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider">
                                    Pemeriksaan Keamanan AVSEC (Data Stream JSON &amp; Sertifikasi CSD)
                                </h3>
                            </div>
                            <span id="avsec-status-indicator" class="text-[10px] font-mono px-3 py-1 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 self-start sm:self-auto max-w-full">
                                STATUS: CLEARED
                            </span>
                        </div>

                        <!-- Dark JSON Stream Console for AVSEC -->
                        <div class="p-3 sm:p-4 rounded-xl bg-[#0A1628] border border-slate-800 mb-5 shadow-inner relative overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-800 text-xs font-mono">
                                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 min-w-0">
                                    <span class="flex h-2.5 w-2.5 relative flex-shrink-0">
                                        <span id="avsec-json-indicator-ping" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                        <span id="avsec-json-indicator-dot" class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                                    </span>
                                    <span class="text-slate-200 font-bold text-[10.5px] sm:text-[11px] tracking-wide break-all">STREAM: AVSEC_XRAY_SECURITY_EVALUATION.json</span>
                                    <span class="text-[10px] text-sky-400 bg-teal-950/60 px-1.5 py-0.5 rounded border border-sky-800/60">ICAO Annex 17 / JSON</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span id="avsec-json-status-tag" class="text-[10px] font-mono text-emerald-300 bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-800/80">LIVE SCREENING ACTIVE</span>
                                </div>
                            </div>

                            <!-- JSON Raw Viewer for AVSEC -->
                            <pre id="avsec-json-stream-display" class="font-mono text-[11px] leading-relaxed text-emerald-400 bg-[#060D1A] p-3 sm:p-3.5 rounded-xl border border-slate-800/90 overflow-x-auto max-h-56 scrollbar-thin select-all"><code>// Memuat stream data keamanan AVSEC...</code></pre>
                        </div>

                        <!-- AI Agent AVSEC Reasoning Card (LangGraph Perceive → Think → Act) -->
                        <div id="avsec-ai-agent-box" class="hidden p-3.5 sm:p-4 rounded-2xl border border-violet-200 bg-violet-50/75 shadow-sm mb-5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-violet-200/70">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-7 h-7 flex-shrink-0 rounded-lg bg-violet-600 text-white flex items-center justify-center text-xs shadow-sm"><i class="fa-solid fa-robot"></i></span>
                                    <div class="min-w-0">
                                        <h4 class="text-xs font-black text-[#0F2942]">Penalaran Otonom AI Agent AVSEC</h4>
                                        <p class="text-[10px] text-slate-500">Perceive (Manifes &amp; X-Ray) &rarr; Think (DGR / ICAO Annex 17) &rarr; Act (Karantina &amp; CSD)</p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
                                    <span id="avsec-agent-engine-badge" class="px-2 py-0.5 rounded-full font-bold bg-violet-100 text-violet-800 border border-violet-200">langgraph-js</span>
                                    <span id="avsec-agent-metrics" class="px-2 py-0.5 rounded-full font-bold bg-white text-slate-700 border border-slate-200">Risiko 0% &bull; Keyakinan 0%</span>
                                </div>
                            </div>
                            <div id="avsec-agent-headline" class="text-xs font-bold text-[#0F2942] bg-white px-3 py-2 rounded-xl border border-violet-100">-</div>
                            <div id="avsec-agent-trace" class="grid grid-cols-1 md:grid-cols-3 gap-2 text-[11px]"></div>
                        </div>

                        <!-- Interactive CSD Certificate Card (Ditampilkan saat CLEARED) -->
                        <div id="avsec-certificate-wrap" class="p-4 sm:p-5 rounded-2xl border border-emerald-300 bg-emerald-50/50 shadow-sm mb-5">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2.5">
                                <div class="flex items-center space-x-3 min-w-0">
                                    <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                                        <i class="fa-solid fa-file-shield"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-[10px] font-mono uppercase tracking-wider text-emerald-700 font-bold block">ICAO Standard Security Document</span>
                                        <h4 class="text-sm font-black text-[#0F2942] leading-snug">Consignment Security Declaration (CSD)</h4>
                                        <span id="avsec-csd-number" class="text-xs font-mono font-bold text-emerald-800 break-all block">CSD-ID-20261017-9482</span>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-200 text-emerald-800 uppercase tracking-wider self-start flex-shrink-0">
                                    SPX - CARGO AIRCRAFT ONLY
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mt-4 pt-3 border-t border-emerald-200/80 text-[11px] text-slate-700">
                                <div><span class="text-slate-400 block text-[9px] font-bold">PETUGAS SCREENER:</span> <strong id="avsec-inspector-id">AVSEC-OPR-07</strong></div>
                                <div><span class="text-slate-400 block text-[9px] font-bold">METODE SCREENING:</span> <strong>XRY (Dual-View 320kV)</strong></div>
                                <div><span class="text-slate-400 block text-[9px] font-bold">WAKTU CLEARANCE:</span> <strong id="avsec-clearance-time">LIVE VALIDATED</strong></div>
                            </div>
                        </div>

                        <!-- Suspect Warning & Ruang Khusus Karantina Box (Ditampilkan saat SUSPECT) -->
                        <div id="avsec-suspect-warning-wrap" class="p-4 sm:p-5 rounded-2xl border-2 border-rose-400 bg-rose-50 shadow-md mb-5 hidden">
                            <div class="flex items-start space-x-3 text-rose-700 mb-3">
                                <i class="fa-solid fa-triangle-exclamation text-2xl sm:text-3xl mt-0.5 animate-bounce flex-shrink-0"></i>
                                <div class="min-w-0">
                                    <h4 class="text-sm font-black text-rose-800">PERINGATAN AVSEC: KARGO DIKUNCI DI RUANG KHUSUS KARANTINA</h4>
                                    <p class="text-xs text-rose-600 mt-0.5">Terdeteksi anomali kepadatan tinggi (Z &gt; 20). Kargo diisolasi otomatis di ruang karantina dan dilarang masuk apron!</p>
                                </div>
                            </div>
                            
                            <div class="p-3 bg-white/90 rounded-xl border border-rose-200 text-xs text-slate-700 mb-3 space-y-1">
                                <div class="font-bold text-rose-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-shield text-rose-600"></i>
                                    <span>SOP Penanganan Khusus Ruang Karantina:</span>
                                </div>
                                <p class="text-[11.5px] text-slate-600">
                                    Silakan tentukan tindak lanjut kargo: lakukan <strong>pemeriksaan fisik sekunder</strong> untuk me-release jika aman, atau <strong>tolak kargo</strong> untuk dikembalikan ke truk pengangkut asal.
                                </p>
                            </div>

                            <!-- Tombol Penanganan Khusus Karantina -->
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5">
                                <button type="button" onclick="executeStageAction(4, 'RELEASE')" class="w-full sm:w-auto px-4 py-2.5 sm:py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition-all flex items-center justify-center text-center cursor-pointer">
                                    <i class="fa-solid fa-user-shield mr-1.5 flex-shrink-0"></i>
                                    <span>Pemeriksaan Fisik Sekunder (Hand Search / ETD) &rarr; Rilis CLEARED</span>
                                </button>
                                <button type="button" onclick="executeStageAction(4, 'RETURN_TO_TRUCK')" class="w-full sm:w-auto px-4 py-2.5 sm:py-2 rounded-xl bg-slate-800 hover:bg-black text-white font-bold text-xs shadow-sm transition-all flex items-center justify-center text-center cursor-pointer">
                                    <i class="fa-solid fa-truck-arrow-right mr-1.5 flex-shrink-0"></i>
                                    <span>Tolak &amp; Kembalikan Barang ke Truk Semula</span>
                                </button>
                            </div>
                        </div>

                        <!-- Status Otonom AI Agent AVSEC (Zero Manual SUSPECT / CLEARED Click) -->
                        <div id="avsec-auto-status-panel" class="pt-1">
                            <div class="p-3.5 rounded-xl bg-violet-50/90 border border-violet-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-2 text-violet-900 font-semibold">
                                    <i class="fa-solid fa-robot text-violet-600"></i>
                                    <span>Mode Otonom AI Agent Aktif — Evaluasi langsung dari data manifes &amp; fisik kargo (tanpa pemilihan manual CLEARED/SUSPECT).</span>
                                </div>
                                <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-violet-700 border border-violet-200">AUTONOMOUS AI</span>
                            </div>
                        </div>
                    </div>

                    <!-- AVSEC Security Inspection Log Table -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-gray-100">
                            <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                <i class="fa-solid fa-clipboard-check text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                                <span>Audit Pemeriksaan AVSEC (Database: security_checks)</span>
                            </h3>
                            <span class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded border border-gray-200 font-bold"><?= count($secChecks) ?> Record</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full md:min-w-[600px] mobile-card-table text-left text-xs">
                                <thead>
                                    <tr class="text-[10px] uppercase font-bold text-slate-400 border-b border-gray-100 bg-slate-50/50">
                                        <th class="py-2.5 px-3">Air Waybill</th>
                                        <th class="py-2.5 px-3">Hasil X-Ray</th>
                                        <th class="py-2.5 px-3">Nomor CSD</th>
                                        <th class="py-2.5 px-3">Inspector</th>
                                        <th class="py-2.5 px-3">Density Reading</th>
                                        <th class="py-2.5 px-3">Waktu</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-slate-700">
                                    <?php foreach ($secChecks as $sc): ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-2 px-3 font-mono font-bold text-[#0F2942]"><?= htmlspecialchars($sc['awb_number']) ?></td>
                                            <td class="py-2 px-3">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($sc['xray_result'] === 'CLEARED') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-300 animate-pulse' ?>">
                                                    <?= htmlspecialchars($sc['xray_result']) ?>
                                                </span>
                                            </td>
                                            <td class="py-2 px-3 font-mono text-[11px] text-[#1E4E79]"><?= htmlspecialchars($sc['csd_number'] ?? 'DITAHAN') ?></td>
                                            <td class="py-2 px-3"><?= htmlspecialchars($sc['inspector_id']) ?></td>
                                            <td class="py-2 px-3 text-slate-500 truncate max-w-[120px]"><?= htmlspecialchars($sc['density_reading']) ?></td>
                                            <td class="py-2 px-3 text-[10px] text-slate-400"><?= htmlspecialchars($sc['check_time']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <!-- Right Column: AVSEC Dedicated Payload & Advisory (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-4 sm:space-y-6">
                    
                    <!-- AVSEC JSON Payload Inspector -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[340px] sm:h-[460px]">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942]">AVSEC Screening &amp; CSD JSON Payload</h3>
                            </div>
                            <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-bold">ICAO CSD</span>
                        </div>
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="avsecPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat JSON AVSEC Screening...</pre>
                        </div>
                    </div>

                    <!-- To-Be Consultant Recommendation Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3">
                        <div class="flex items-center space-x-2 text-xs font-bold text-[#0F2942]">
                            <i class="fa-solid fa-graduation-cap text-[#1E4E79]"></i>
                            <span>Rekomendasi Konsultan (To-Be AVSEC Protocol):</span>
                        </div>
                        <p class="text-slate-600 text-[11.5px] leading-relaxed">
                            Integrasi otomatis antara X-Ray Dual-View dan CMS menerbitkan sertifikat <strong>CSD (Consignment Security Declaration)</strong> secara digital seketika kargo dinyatakan lolos. Bila terdeteksi anomali (SUSPECT), kargo secara otomatis dikunci di sistem database sehingga <em>secara sistemik mustahil</em> dapat ditimbang atau dimuat ke pesawat.
                        </p>
                        <div class="pt-2 flex items-center gap-2">
                            <button onclick="switchSystemDashboard('cms')" class="flex-1 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-arrow-left text-xs"></i>
                                <span>CMS</span>
                            </button>
                            <button onclick="switchSystemDashboard('load_balance')" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#1E4E79] hover:to-[#0F2942] text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-1.5">
                                <span>Load &amp; Balance</span>
                                <i class="fa-solid fa-arrow-right text-xs"></i>
                            </button>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- ================================================================================== -->
        <!-- VIEW 5: DASHBOARD LOAD & BALANCE — SMART SCALE & ULD BUILD-UP (TAHAP 5 & 6)        -->
        <!-- ================================================================================== -->
        <div id="view-system-load_balance" class="system-view space-y-5 sm:space-y-6 hidden">
            
            <!-- Load & Balance Header Banner -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4 pb-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-3.5 min-w-0">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-2xl bg-sky-50 border border-sky-200 text-[#1E4E79] flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                            <i class="fa-solid fa-scale-balanced"></i>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] leading-snug">Load &amp; Balance — Smart Scale &amp; ULD Build-Up</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 flex-shrink-0">
                                Tahap 5 &amp; 6 Operasional
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span id="lb-flight-ops-badge" class="text-xs font-mono text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl border border-gray-200 font-bold inline-flex items-center gap-1.5">
                            <span id="lb-flight-ops-dot" class="w-2 h-2 rounded-full bg-slate-400"></span>
                            <span id="lb-flight-ops-text">Menunggu Penimbangan</span>
                        </span>
                    </div>
                </div>

                <!-- 4-Layer Architecture Pill Strip (Tahap 5-6) -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 text-[11px]">
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 1 (Hardware)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Smart Floor Scale 15T &amp; ULD Station</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 2 (Control)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">WCS PLC &bull; ETV / AS-RS Rack</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 3 (Software)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">AI Loadmaster &amp; Weight Balance</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 4 (Protocol)</span>
                        <span class="font-bold text-[#1E4E79] block mt-0.5">OIML R76 &amp; IATA ULD / e-CCA</span>
                    </div>
                </div>
            </div>

            <!-- Load & Balance Live KPI Strip (Tahap 5-6) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 text-xs">
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Akurasi Smart Floor Scale</span>
                        <span class="text-lg sm:text-2xl font-black text-[#0F2942] font-mono mt-1 block">&plusmn;1 <span class="text-[11px] sm:text-xs text-slate-500 font-sans font-normal block sm:inline">kg OIML R76</span></span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-base sm:text-lg">
                        <i class="fa-solid fa-weight-scale"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Center of Gravity (% MAC)</span>
                        <span class="text-lg sm:text-2xl font-black text-emerald-600 font-mono mt-1 block">28.4% <span class="text-[11px] sm:text-xs text-slate-500 font-sans font-normal block sm:inline">Trim Safe</span></span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-base sm:text-lg">
                        <i class="fa-solid fa-crosshairs"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Batas Beban ULD AKE / PMC</span>
                        <span class="text-lg sm:text-2xl font-black text-[#1E4E79] font-mono mt-1 block">1.588 <span class="text-[11px] sm:text-xs text-emerald-600 font-sans font-bold block sm:inline">kg AKE</span></span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-base sm:text-lg">
                        <i class="fa-solid fa-boxes-packing"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Ambang Heavy Cargo (HEA)</span>
                        <span class="text-lg sm:text-2xl font-black text-amber-600 font-mono mt-1 block">&ge; 150 <span class="text-[11px] sm:text-xs text-slate-500 font-sans font-normal block sm:inline">kg / 0.90 m&sup3;</span></span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 flex-shrink-0 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-base sm:text-lg">
                        <i class="fa-solid fa-weight-hanging"></i>
                    </div>
                </div>
            </div>

            <!-- Load & Balance Main Grid (Tahap 5-6) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6">
                <!-- Left Column: Workstation & Controls (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-5 sm:space-y-6">
                    
                    <!-- Smart Floor Scale & ULD Build-Up Workstation Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="flex items-start sm:items-center space-x-2 min-w-0">
                                <i class="fa-solid fa-scale-balanced text-[#1E4E79] text-base mt-0.5 sm:mt-0 flex-shrink-0"></i>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider leading-snug">
                                    Penimbangan Smart Scale (Tahap 5) &amp; Konsolidasi ULD / CoG (Tahap 6)
                                </h3>
                            </div>
                            <span class="self-start sm:self-auto text-[10px] font-mono text-[#1E4E79] bg-sky-50 px-2 py-0.5 rounded border border-sky-200 font-bold flex-shrink-0">Tahap 5 &amp; 6</span>
                        </div>

                        <!-- Dark JSON Stream Console for Smart Scale -->
                        <div class="p-3 sm:p-4 rounded-xl bg-[#0A1628] border border-slate-800 mb-5 shadow-inner relative overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-800 text-xs font-mono">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="flex h-2.5 w-2.5 relative flex-shrink-0">
                                        <span id="lb-json-indicator-ping" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-sky-400 opacity-75"></span>
                                        <span id="lb-json-indicator-dot" class="relative inline-flex rounded-full h-2.5 w-2.5 bg-sky-500"></span>
                                    </span>
                                    <span class="text-slate-200 font-bold text-[10.5px] sm:text-[11px] tracking-wide break-all">STREAM: SMART_SCALE_ULD_BALANCE.json</span>
                                    <span class="text-[10px] text-sky-400 bg-teal-950/60 px-1.5 py-0.5 rounded border border-sky-800/60">OIML R76 / WCS</span>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <span id="lb-json-status-tag" class="text-[10px] font-mono text-sky-300 bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/80">SCALE SYNC ACTIVE</span>
                                </div>
                            </div>

                            <!-- JSON Raw Viewer for Scale & ULD Weight -->
                            <pre id="lb-json-stream-display" class="font-mono text-[11px] leading-relaxed text-emerald-400 bg-[#060D1A] p-3.5 rounded-xl border border-slate-800/90 overflow-x-auto max-h-56 scrollbar-thin select-all"><code>// Memuat stream penimbangan Smart Floor Scale & ULD...</code></pre>
                        </div>

                        <!-- AI Agent Loadmaster Reasoning Card (LangGraph Perceive -> Think -> Act) -->
                        <div id="loadmaster-ai-agent-box" class="hidden p-4 rounded-2xl border border-sky-200 bg-sky-50/75 shadow-sm mb-5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-sky-200/70">
                                <div class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-lg bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] flex items-center justify-center text-xs shadow-sm"><i class="fa-solid fa-robot"></i></span>
                                    <div>
                                        <h4 class="text-xs font-black text-[#0F2942]">Penalaran Otonom AI Agent Loadmaster</h4>
                                        <p class="text-[10px] text-slate-500">Perceive (e-AWB &amp; IoT Scale) &rarr; Think (IATA &plusmn;5%, HEA, ULD Limit) &rarr; Act (e-CCA &amp; Lock CoG)</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 text-[10px] font-mono">
                                    <span id="lm-agent-engine-badge" class="px-2 py-0.5 rounded-full font-bold bg-sky-100 text-[#1E4E79] border border-sky-200">langgraph-js</span>
                                    <span id="lm-agent-metrics" class="px-2 py-0.5 rounded-full font-bold bg-white text-slate-700 border border-slate-200">Risiko 0% &bull; Keyakinan 0%</span>
                                </div>
                            </div>
                            <div id="lm-agent-headline" class="text-xs font-bold text-[#0F2942] bg-white px-3 py-2 rounded-xl border border-sky-100">-</div>
                            <div id="lm-agent-chips" class="flex flex-wrap items-center gap-1.5 text-[10px]"></div>
                            <div id="lm-agent-trace" class="grid grid-cols-1 md:grid-cols-3 gap-2 text-[11px]"></div>
                        </div>

                        <!-- 3-Col Visual Cards: Smart Scale (Tahap 5), ULD (Tahap 6), & WCS AS-RS/CoG (Tahap 6) -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
                            
                            <!-- Scale Visual: Toleransi IATA +-5% & HEA Tag -->
                            <div class="p-4 rounded-xl bg-slate-50 border border-gray-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] uppercase tracking-wider text-slate-500 font-bold">Smart Floor Scale 15T</span>
                                        <span id="lb-hea-badge" class="hidden text-[9px] text-purple-700 font-bold bg-purple-50 px-2 py-0.5 rounded border border-purple-200">
                                            <i class="fa-solid fa-weight-hanging mr-1"></i> HEA
                                        </span>
                                    </div>
                                    <div id="lb-scale-weight" class="text-2xl font-black font-mono text-[#0F2942] my-1 text-center">- KG</div>
                                    <div class="text-center my-1">
                                        <span id="lb-tolerance-badge" class="text-[9px] text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 inline-block">
                                            Batas Toleransi IATA &plusmn;5%
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-gray-200 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Deklarasi e-AWB:</span>
                                        <strong id="lb-scale-declared" class="text-[#0F2942] font-mono">-</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Volume / Batas HEA:</span>
                                        <strong id="lb-scale-volume" class="text-[#0F2942] font-mono">- / 0.90 m&sup3;</strong>
                                    </div>
                                    <div class="flex justify-between text-[9px] text-slate-400">
                                        <span>Standar Akurasi:</span>
                                        <span class="font-mono text-slate-600">OIML R76 Class III</span>
                                    </div>
                                </div>
                            </div>

                            <!-- ULD Container Visual: Max Berat ULD AKE & Breakdown Tare/Net/Gross -->
                            <div class="p-4 rounded-xl bg-sky-50/60 border border-sky-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span id="lb-uld-type-hdr" class="text-[9px] uppercase tracking-wider text-[#1E4E79] font-bold">Kontainer ULD (AKE/LD3)</span>
                                        <span id="lb-uld-status-badge" class="text-[9px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                            Layak Dimuat
                                        </span>
                                    </div>
                                    <div id="lb-uld-code" class="text-lg font-black font-mono text-[#0F2942] my-1 text-center truncate">AKE-12345-GA</div>
                                    <!-- Progress Bar ULD Capacity -->
                                    <div class="my-1">
                                        <div class="flex justify-between text-[9px] text-slate-500 mb-0.5">
                                            <span>Utilisasi Kapasitas</span>
                                            <span id="lb-uld-utilization" class="font-bold text-[#1E4E79]">0.0% Terisi</span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-1.5 overflow-hidden">
                                            <div id="lb-uld-progress-bar" class="bg-sky-500 h-1.5 rounded-full transition-all duration-500" style="width: 0%"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-sky-200/60 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Net Kargo:</span>
                                        <span id="lb-cargo-net-wt" class="font-mono font-bold text-slate-700">-</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span id="lb-uld-tare-lbl" class="text-slate-500">Tare ULD (AKE):</span>
                                        <span id="lb-uld-tare-wt" class="font-mono text-slate-600">75.0 kg</span>
                                    </div>
                                    <div class="flex justify-between border-t border-sky-200/40 pt-0.5 font-bold">
                                        <span class="text-[#0F2942]">Total Gross:</span>
                                        <span id="lb-uld-gross-wt" class="font-mono text-emerald-700">- / 1.588 kg</span>
                                    </div>
                                </div>
                            </div>

                            <!-- WCS MHE AS-RS & Center of Gravity (CoG) Visual (Tahap 6) -->
                            <div class="p-4 rounded-xl bg-slate-50 border border-gray-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] uppercase tracking-wider text-slate-500 font-bold">Trim CoG &amp; WCS AS-RS</span>
                                        <span id="lb-flight-code" class="text-[9px] text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-mono">
                                            GA-707
                                        </span>
                                    </div>
                                    <div id="lb-flight-max" class="text-2xl font-black font-mono text-emerald-600 my-1 text-center">18.500 KG</div>
                                    <div class="text-center my-1">
                                        <span id="lb-aircraft-model" class="text-[9px] text-[#1E4E79] font-bold bg-sky-50 px-2 py-0.5 rounded border border-sky-200 inline-block">
                                            Boeing 737-800F Belly Cargo
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-gray-200 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Kompartemen:</span>
                                        <strong id="lb-compartment" class="text-[#0F2942] font-mono">AFT-LOWER-1</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Center of Gravity:</span>
                                        <strong id="lb-cg-mac" class="text-emerald-700 font-mono">28.4% MAC (Safe)</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Zona WCS AS-RS:</span>
                                        <strong id="lb-wcs-thermal" class="text-[#1E4E79] font-mono">AMBIENT_HIGHBAY</strong>
                                    </div>
                                    <div class="flex justify-between text-[9px] text-slate-400">
                                        <span>Envelope Limit:</span>
                                        <span class="font-mono text-slate-600">18.0% - 34.0% MAC</span>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- Notifikasi Tambahan Pembayaran Heavy Cargo (HEA) oleh Volume / Berat -->
                        <div id="lb-heavy-payment-alert" class="hidden mb-4 p-4 rounded-xl bg-amber-50 border-2 border-amber-300 text-amber-950 shadow-sm">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-start gap-2.5 text-xs">
                                    <span class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0">
                                        <i class="fa-solid fa-file-invoice-dollar"></i>
                                    </span>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <strong class="text-amber-900">NOTIFIKASI TAMBAHAN PEMBAYARAN: HEAVY CARGO (HEA)</strong>
                                            <span id="lb-heavy-billing-code" class="px-2 py-0.5 rounded bg-white text-amber-800 border border-amber-300 font-mono text-[10px] font-bold">HEA-PAY</span>
                                        </div>
                                        <p id="lb-heavy-payment-desc" class="text-[11px] text-amber-900/90 mt-1">
                                            Kargo melebihi ambang volume (&ge; 0.90 m&sup3;) atau berat (&ge; 150 kg). Biaya tambahan handling forklift &amp; ULD diterbitkan otomatis ke ERP.
                                        </p>
                                    </div>
                                </div>
                                <div class="text-left sm:text-right flex-shrink-0 pl-10 sm:pl-0">
                                    <span class="block text-[9px] uppercase font-bold text-amber-700 tracking-wider">Tambahan Biaya HEA</span>
                                    <span id="lb-heavy-payment-amount" class="text-base font-black font-mono text-rose-700">Rp 250.000</span>
                                </div>
                            </div>
                        </div>

                        <!-- Banner Kargo Ditolak & Diretur ke Truk (Berhenti di Tahap Penolakan) -->
                        <div id="lb-returned-completed-banner" class="hidden mb-4 p-3.5 rounded-xl bg-orange-50 border border-orange-300 text-orange-950 flex flex-wrap items-center justify-between gap-2.5 shadow-sm">
                            <div class="flex items-start gap-2.5 text-xs">
                                <span class="w-8 h-8 rounded-lg bg-orange-600 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0"><i class="fa-solid fa-truck-arrow-right"></i></span>
                                <div>
                                    <strong id="lb-returned-title" class="block text-orange-950">DITOLAK &amp; DIKEMBALIKAN KE TRUK (ALUR KARGO SELESAI)</strong>
                                    <span id="lb-returned-detail" class="text-[11px] text-orange-800 block mt-0.5">Kargo berhenti di titik penolakan dan tidak dapat dilanjutkan ke pesawat.</span>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" onclick="openReturnedCargoLiveReplay(true)" class="px-4 py-2 rounded-xl bg-gradient-to-r from-orange-600 to-rose-600 hover:from-orange-500 hover:to-rose-500 text-white font-bold text-xs shadow-sm transition-all flex items-center gap-1.5 cursor-pointer" title="Khusus kargo gagal: tonton visualisasi 3D hingga titik penolakan & retur ke truk">
                                    <i class="fa-solid fa-film text-amber-200"></i>
                                    <span>Lihat Simulasi Live Retur</span>
                                </button>
                                <button type="button" onclick="switchToNextPendingTruck()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] font-bold text-xs shadow-sm transition-all flex items-center gap-1.5 cursor-pointer">
                                    <i class="fa-solid fa-forward"></i>
                                    <span>Lanjut Verifikasi Truk Berikutnya</span>
                                </button>
                            </div>
                        </div>

                        <!-- Banner Overload ULD: Opsi Retur Kargo ke Truk -->
                        <div id="lb-overload-return-banner" class="hidden mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-950 flex flex-wrap items-center justify-between gap-2.5 shadow-sm">
                            <div class="flex items-start gap-2.5 text-xs">
                                <span class="w-8 h-8 rounded-lg bg-rose-600 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0"><i class="fa-solid fa-triangle-exclamation"></i></span>
                                <div>
                                    <strong class="block text-rose-900">TAHAP 6 OVERLOAD ULD &mdash; TIDAK LAYAK MUAT PESAWAT</strong>
                                    <span id="lb-overload-return-detail" class="text-[11px] text-rose-800 block mt-0.5">Bobot melebihi kapasitas kontainer ULD pada evaluasi Build-Up ULD (Tahap 6). Hentikan proses &amp; kembalikan barang via Karantina 3B ke truk pengangkut.</span>
                                </div>
                            </div>
                            <button id="lb-btn-reject-return" type="button" onclick="triggerStage5Or6Return()" class="px-4 py-2 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs shadow-sm transition-all flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-truck-arrow-right text-amber-300"></i>
                                <span>Tolak &amp; Kembalikan ke Truk</span>
                            </button>
                        </div>

                        <!-- Banner Siap Masuk Tahap 7 (Ditampilkan saat Tahap 6 selesai ALLOCATED / LOADED) -->
                        <div id="lb-stage6-ready-banner" class="hidden mb-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 flex flex-wrap items-center justify-between gap-2 shadow-sm">
                            <div class="flex items-center gap-2.5 text-xs">
                                <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0"><i class="fa-solid fa-circle-check"></i></span>
                                <div>
                                    <strong class="block text-emerald-900">TAHAP 5 &amp; 6 SELESAI &mdash; ULD TERKONSOLIDASI &amp; CoG TERKUNCI</strong>
                                    <span id="lb-stage6-ready-detail" class="text-[11px] text-emerald-700 block">Kargo siap dilanjutkan ke Flight Dispatch, CEISA 4.0 &amp; ERP Settlement (Tahap 7).</span>
                                </div>
                            </div>
                            <button type="button" onclick="switchSystemDashboard('flight_dispatch')" class="px-3.5 py-1.5 rounded-lg bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] font-bold text-[11px] shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                                <span>Lanjut ke Tahap 7 (Dispatch)</span>
                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                            </button>
                        </div>

                        <!-- Interactive Action Triggers STRICTLY for Stages 5 & 6 -->
                        <div class="pt-1 flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2.5">
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 w-full sm:w-auto">
                                <button id="lb-btn-weigh-stage5" onclick="executeStageAction(5, 'CLEARED')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#BAE9F4] hover:to-[#A1D0F7] text-white text-xs font-bold shadow-md shadow-sky-500/20 transition-all flex items-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                                    <i class="fa-solid fa-robot mr-1.5"></i>
                                    <span>Timbang Otomatis AI Loadmaster (Tahap 5)</span>
                                </button>
                                <button id="lb-btn-buildup-stage6" onclick="executeStageAction(6, 'CLEARED')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-white hover:bg-sky-50 text-[#1E4E79] hover:text-[#A1D0F7] text-xs font-bold border border-sky-300 shadow-sm transition-all flex items-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                                    <i class="fa-solid fa-boxes-packing mr-1.5"></i>
                                    <span>Konsolidasi ULD &amp; Weight Balance (Tahap 6)</span>
                                </button>
                                <button id="lb-btn-go-dispatch" type="button" onclick="switchSystemDashboard('flight_dispatch')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-[#0F2942] hover:bg-slate-800 text-white font-bold text-xs shadow-md transition-all flex items-center text-center gap-1.5 transform hover:-translate-y-0.5 cursor-pointer">
                                    <i class="fa-solid fa-plane-departure"></i>
                                    <span>Buka Flight Dispatch (Tahap 7)</span>
                                </button>
                            </div>
                            <button id="lb-btn-tolerance-test" onclick="openToleranceTestModal()" class="w-full sm:w-auto justify-center px-3 py-2 rounded-xl bg-slate-50 hover:bg-amber-50 text-slate-600 hover:text-amber-800 text-[11px] font-bold border border-gray-200 hover:border-amber-300 transition-all flex items-center cursor-pointer" title="Opsional: Mode penguji untuk mensimulasikan kasus deviasi >5% atau overload ULD">
                                <i class="fa-solid fa-flask mr-1.5 text-amber-600"></i>
                                <span>Mode Uji Skenario</span>
                            </button>
                        </div>
                    </div>

                    <!-- ULD Containers Table -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-gray-100">
                            <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                <i class="fa-solid fa-boxes-packing text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                                Status Kontainer ULD &amp; Kompartemen (Database: uld_containers)
                            </h3>
                            <span class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded border border-gray-200 font-bold flex-shrink-0"><?= count($ulds) ?> ULD</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full md:min-w-[600px] mobile-card-table text-left text-xs">
                                <thead>
                                    <tr class="text-[10px] uppercase font-bold text-slate-400 border-b border-gray-100 bg-slate-50/50">
                                        <th class="py-2.5 px-3">Kode ULD</th>
                                        <th class="py-2.5 px-3">Tipe</th>
                                        <th class="py-2.5 px-3">Berat Aktual</th>
                                        <th class="py-2.5 px-3">Kapasitas Maks</th>
                                        <th class="py-2.5 px-3">Flight &amp; Kompartemen</th>
                                        <th class="py-2.5 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="lb-uld-table-body" class="divide-y divide-gray-100 text-slate-700">
                                    <?php foreach ($ulds as $u): ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-2 px-3 font-mono font-bold text-[#0F2942]"><?= htmlspecialchars($u['uld_code']) ?></td>
                                            <td class="py-2 px-3 font-semibold"><?= htmlspecialchars($u['uld_type']) ?></td>
                                            <td class="py-2 px-3 font-mono text-emerald-700 font-bold"><?= number_format($u['current_weight_kg'], 1) ?> kg</td>
                                            <td class="py-2 px-3 font-mono text-slate-500"><?= number_format($u['max_weight_kg'], 1) ?> kg</td>
                                            <td class="py-2 px-3">
                                                <span class="font-bold text-[#1E4E79]"><?= htmlspecialchars($u['flight_number'] ?? 'GA-707') ?></span> &bull; 
                                                <span class="text-slate-500 font-mono"><?= htmlspecialchars($u['compartment']) ?></span>
                                            </td>
                                            <td class="py-2 px-3">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($u['status'] === 'LOADED' || $u['status'] === 'FULL') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-sky-50 text-[#1E4E79] border border-sky-200' ?>">
                                                    <?= $u['status'] === 'LOADED' ? 'LOADED (Terkirim)' : htmlspecialchars($u['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <!-- Right Column: Dedicated Weight & ULD Payload & Advisory (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-5 sm:space-y-6">
                    
                    <!-- Weight & Balance JSON Payload Inspector -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[340px] sm:h-[460px]">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2 min-w-0">
                                <span class="w-2.5 h-2.5 flex-shrink-0 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942] truncate">Weight &amp; Balance JSON Payload (Tahap 5-6)</h3>
                            </div>
                            <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-bold flex-shrink-0">OIML / IATA ULD</span>
                        </div>
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="lbPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat JSON Weight & Balance & ULD...</pre>
                        </div>
                    </div>

                    <!-- To-Be Consultant Recommendation Card -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3">
                        <div class="flex items-center space-x-2 text-xs font-bold text-[#0F2942]">
                            <i class="fa-solid fa-graduation-cap text-[#1E4E79]"></i>
                            <span>Rekomendasi Konsultan (To-Be Weight &amp; ULD Engineering):</span>
                        </div>
                        <p class="text-slate-600 text-[11.5px] leading-relaxed">
                            Smart Floor Scale otomatis memverifikasi deviasi bobot terhadap toleransi <strong>IATA &plusmn;5%</strong> dan mendeteksi <strong>Heavy Cargo (HEA)</strong> sebelum AI Loadmaster mengunci konsolidasi ke kontainer <strong>AKE/PMC</strong> dengan titik keseimbangan optimal (<strong>28.4% MAC</strong>) di rak AS-RS, siap diteruskan ke Tahap 7.
                        </p>
                        <div class="pt-2 flex items-center gap-2">
                            <button onclick="switchSystemDashboard('avsec')" class="flex-1 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-arrow-left text-xs"></i>
                                <span>AVSEC</span>
                            </button>
                            <button onclick="switchSystemDashboard('flight_dispatch')" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#1E4E79] hover:to-[#0F2942] text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-1.5">
                                <span>Flight Dispatch (Tahap 7)</span>
                                <i class="fa-solid fa-arrow-right text-xs"></i>
                            </button>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- ================================================================================== -->
        <!-- VIEW 6: DASHBOARD FLIGHT DISPATCH, CEISA 4.0 & ERP SETTLEMENT (TAHAP 7 DEDICATED)  -->
        <!-- ================================================================================== -->
        <div id="view-system-flight_dispatch" class="system-view space-y-5 sm:space-y-6 hidden">

            <!-- Flight Dispatch Header Banner -->
            <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4 pb-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center space-x-3 sm:space-x-3.5 min-w-0">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 flex-shrink-0 rounded-2xl bg-[#0F2942]/5 border border-[#0F2942]/20 text-[#0F2942] flex items-center justify-center text-xl sm:text-2xl shadow-sm">
                            <i class="fa-solid fa-plane-departure text-[#1E4E79]"></i>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942] leading-snug">Flight Dispatch, CEISA 4.0 &amp; ERP Settlement</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/30 flex-shrink-0">
                                Tahap 7 Finalisasi &amp; Airside Dispatch
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span id="fd-dispatch-status-badge" class="text-xs font-mono text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl border border-gray-200 font-bold inline-flex items-center gap-1.5">
                            <span id="fd-dispatch-dot" class="w-2 h-2 rounded-full bg-slate-400"></span>
                            <span id="fd-dispatch-text">Menunggu Tahap 6 (Build-Up ULD)</span>
                        </span>
                    </div>
                </div>

                <!-- 4-Layer Architecture Pill Strip (Tahap 7) -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 text-[11px]">
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 1 (Airside)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">High-Loader Ramp &amp; Cockpit EFB</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 2 (Integrasi)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Airline DCS, CEISA Host-to-Host &amp; ERP</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 3 (Software)</span>
                        <span class="font-bold text-[#0F2942] block mt-0.5">Flight Ops DCS, CEISA 4.0 &amp; ERP Finance</span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <span class="text-[9px] uppercase font-bold text-slate-400 block tracking-wider">Layer 4 (Settlement)</span>
                        <span class="font-bold text-[#1E4E79] block mt-0.5">Electronic Loadsheet, NPE &amp; Auto-Invoice</span>
                    </div>
                </div>
            </div>

            <!-- Flight Dispatch Live KPI Strip (Tahap 7) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 text-xs">
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Nomor Loadsheet (EFB)</span>
                        <span id="fd-kpi-loadsheet" class="text-sm sm:text-base lg:text-lg font-black text-[#0F2942] font-mono mt-1 block truncate">Menunggu Tahap 7</span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-sky-50 text-[#1E4E79] flex items-center justify-center text-base sm:text-lg shrink-0">
                        <i class="fa-solid fa-tablet-screen-button"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Ref. Kepabeanan CEISA 4.0</span>
                        <span id="fd-kpi-ceisa" class="text-xs sm:text-sm lg:text-base font-black text-[#1E4E79] font-mono mt-1 block truncate">-</span>
                        <span id="fd-kpi-ceisa-sub" class="text-[10px] text-slate-500 block truncate">Status Dokumen Pabean</span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-base sm:text-lg shrink-0">
                        <i class="fa-solid fa-landmark"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Auto-Invoice ERP Finance</span>
                        <span id="fd-kpi-erp-total" class="text-sm sm:text-base lg:text-lg font-black text-[#0F2942] font-mono mt-1 block truncate">Rp 0</span>
                        <span id="fd-kpi-erp-inv" class="text-[10px] text-slate-500 font-mono block truncate">INV-ERP-...</span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-base sm:text-lg shrink-0">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                </div>
                <div class="bg-white p-3 sm:p-4 rounded-2xl border border-gray-200/90 shadow-sm flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider block leading-tight">Penerbangan &amp; Status Ramp</span>
                        <span id="fd-kpi-flight" class="text-sm sm:text-base lg:text-lg font-black text-emerald-700 font-mono mt-1 block truncate">GA-707</span>
                        <span id="fd-kpi-aircraft-status" class="text-[10px] text-slate-500 block truncate">Boeing 737-800F</span>
                    </div>
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-base sm:text-lg shrink-0">
                        <i class="fa-solid fa-plane"></i>
                    </div>
                </div>
            </div>

            <!-- Flight Dispatch Main Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6">
                <!-- Left Column: Stage 7 Execution & Flight Manifests (7 cols) -->
                <div class="lg:col-span-7 min-w-0 space-y-5 sm:space-y-6">

                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 mb-4 border-b border-gray-100 gap-2">
                            <div class="flex items-start sm:items-center space-x-2 min-w-0">
                                <i class="fa-solid fa-plane-departure text-[#1E4E79] text-base mt-0.5 sm:mt-0 flex-shrink-0"></i>
                                <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider leading-snug">
                                    Finalisasi Manifes Penerbangan, CEISA 4.0 &amp; Auto-Billing ERP
                                </h3>
                            </div>
                            <span class="self-start sm:self-auto text-[10px] font-mono text-[#1E4E79] bg-sky-50 px-2 py-0.5 rounded border border-sky-200 font-bold flex-shrink-0">Tahap 7</span>
                        </div>

                        <!-- Dark JSON Stream Console for Stage 7 Flight Manifest Finalization -->
                        <div class="p-3 sm:p-4 rounded-xl bg-[#0A1628] border border-slate-800 mb-5 shadow-inner relative overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-800 text-xs font-mono">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="flex h-2.5 w-2.5 relative flex-shrink-0">
                                        <span id="fd-json-indicator-ping" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-sky-400 opacity-75"></span>
                                        <span id="fd-json-indicator-dot" class="relative inline-flex rounded-full h-2.5 w-2.5 bg-sky-500"></span>
                                    </span>
                                    <span class="text-slate-200 font-bold text-[10.5px] sm:text-[11px] tracking-wide break-all">STREAM: FLIGHT_MANIFEST_FINALIZATION.json</span>
                                    <span class="text-[10px] text-sky-400 bg-teal-950/60 px-1.5 py-0.5 rounded border border-sky-800/60">DCS / CEISA / ERP</span>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <span id="fd-json-status-tag" class="text-[10px] font-mono text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/80">AWAITING DISPATCH</span>
                                </div>
                            </div>
                            <pre id="fd-json-stream-display" class="font-mono text-[11px] leading-relaxed text-emerald-400 bg-[#060D1A] p-3.5 rounded-xl border border-slate-800/90 overflow-x-auto max-h-56 scrollbar-thin select-all"><code>// Memuat payload finalisasi Tahap 7 (EFB, CEISA 4.0, ERP)...</code></pre>
                        </div>

                        <!-- 3 Dedicated Stage 7 Cards: Airline EFB, CEISA 4.0, ERP Finance -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
                            <!-- Card A: Airline DCS & Cockpit EFB -->
                            <div class="p-4 rounded-xl bg-slate-50 border border-gray-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] uppercase tracking-wider text-slate-500 font-bold">Airline DCS &amp; EFB</span>
                                        <span id="fd-efb-badge" class="text-[9px] font-bold px-2 py-0.5 rounded border bg-amber-50 text-amber-700 border-amber-200">Menunggu</span>
                                    </div>
                                    <div id="fd-loadsheet-code" class="text-sm font-black font-mono text-[#0F2942] my-2 text-center truncate">LS-PENDING</div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-gray-200 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Rute Flight:</span>
                                        <strong id="fd-flight-route" class="text-[#0F2942] font-mono">CGK &rarr; DPS</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">ULD Dimuat:</span>
                                        <strong id="fd-uld-loaded" class="text-[#1E4E79] font-mono">-</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Status Kokpit:</span>
                                        <strong id="fd-efb-status" class="text-amber-600 font-mono">Siap Kirim</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Card B: Kepabeanan CEISA 4.0 -->
                            <div class="p-4 rounded-xl bg-sky-50/50 border border-sky-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] uppercase tracking-wider text-[#1E4E79] font-bold">Kepabeanan CEISA 4.0</span>
                                        <span id="fd-ceisa-badge" class="text-[9px] font-bold px-2 py-0.5 rounded border bg-white text-[#1E4E79] border-sky-200">DOM / INTL</span>
                                    </div>
                                    <div id="fd-ceisa-doc" class="text-xs font-black font-mono text-[#0F2942] my-2 text-center truncate">-</div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-sky-200/60 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Portal:</span>
                                        <strong id="fd-ceisa-portal" class="text-[#0F2942] truncate max-w-[110px]">CEISA 4.0</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Status Pabean:</span>
                                        <strong id="fd-ceisa-status" class="text-emerald-700 font-mono">VERIFIED</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Card C: Auto-Billing ERP Finance -->
                            <div class="p-4 rounded-xl bg-slate-50 border border-gray-200 shadow-sm flex flex-col justify-between">
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] uppercase tracking-wider text-slate-500 font-bold">ERP Finance Billing</span>
                                        <span id="fd-erp-badge" class="text-[9px] font-bold px-2 py-0.5 rounded border bg-slate-100 text-slate-700 border-gray-200">AUTO-INV</span>
                                    </div>
                                    <div id="fd-erp-total-detail" class="text-base font-black font-mono text-emerald-700 my-1.5 text-center truncate">Rp 0</div>
                                </div>
                                <div class="mt-2 text-[10px] text-slate-600 border-t border-gray-200 pt-1.5 space-y-0.5">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">No. Invoice:</span>
                                        <strong id="fd-erp-invoice" class="text-[#0F2942] font-mono truncate max-w-[100px]">-</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Chargeable Wt:</span>
                                        <strong id="fd-erp-chargeable" class="text-[#0F2942] font-mono">-</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Biaya Khusus:</span>
                                        <strong id="fd-erp-surcharges" class="text-amber-700 font-mono">-</strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Banner Belum Masuk Tahap 7 -->
                        <div id="fd-waiting-banner" class="hidden mb-4 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-semibold"><i class="fa-solid fa-lock text-amber-600 mr-1.5"></i> Selesaikan Tahap 5 (Penimbangan) &amp; Tahap 6 (Build-Up ULD) di Load &amp; Balance — Smart Scale &amp; ULD Build-Up terlebih dahulu sebelum finalisasi manifes pesawat.</span>
                            <button type="button" onclick="switchSystemDashboard('load_balance')" class="px-3 py-1.5 rounded-lg bg-white hover:bg-sky-50 text-[#1E4E79] font-bold text-[11px] border border-sky-300 shadow-xs cursor-pointer">
                                Buka Load &amp; Balance (Tahap 5-6)
                            </button>
                        </div>

                        <!-- Banner Status Selesai & Terkirim (Ditampilkan saat Tahap 7 LOADED) -->
                        <div id="fd-stage7-completed-banner" class="hidden mb-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 flex flex-wrap items-center justify-between gap-2 shadow-sm">
                            <div class="flex items-center gap-2.5 text-xs">
                                <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0"><i class="fa-solid fa-paper-plane"></i></span>
                                <div>
                                    <strong class="block text-emerald-900">MANIFES TERKIRIM &amp; KARGO DIMUAT KE PESAWAT (SELESAI)</strong>
                                    <span id="fd-stage7-completed-detail" class="text-[11px] text-emerald-700 block">Electronic Loadsheet resmi telah terkirim ke Kokpit (EFB) &amp; Flight Operations.</span>
                                    <div id="fd-ceisa-erp-badges" class="flex flex-wrap items-center gap-1.5 mt-1.5"></div>
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-mono font-extrabold bg-emerald-600 text-white uppercase tracking-wider">LOADED &bull; DISPATCHED</span>
                        </div>

                        <!-- Stage 7 Interactive Action Buttons -->
                        <div class="pt-1 flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2.5">
                            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 w-full sm:w-auto">
                                <button id="fd-btn-finalize-stage7" onclick="executeStageAction(7, 'CLEARED')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-[#0F2942] hover:bg-slate-800 text-white font-bold text-xs shadow-md transition-all flex items-center text-center transform hover:-translate-y-0.5 cursor-pointer">
                                    <i class="fa-solid fa-plane-departure mr-1.5"></i>
                                    <span>Finalisasi Manifes, CEISA &amp; ERP (Tahap 7)</span>
                                </button>
                                <button id="fd-btn-open-live" type="button" onclick="sendAndOpenLiveSimulation()" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl font-extrabold text-white shadow-xl shadow-sky-900/25 hover:opacity-95 transition-all text-xs flex items-center text-center gap-2 cursor-pointer ring-2 ring-sky-400/40 transform hover:-translate-y-0.5 disabled:opacity-45 disabled:cursor-not-allowed disabled:transform-none" style="background: linear-gradient(135deg, #A1D0F7 0%, #1E4E79 50%, #0F2942 100%);" title="Selesaikan Tahap 1-6 terlebih dahulu untuk mengirim &amp; membuka Simulasi Live 3D">
                                    <i class="fa-solid fa-gamepad text-amber-300 text-sm"></i>
                                    <span id="fd-btn-open-live-label">Kirim &amp; Buka Simulasi Live (All-in-One)</span>
                                </button>
                            </div>
                            <button type="button" onclick="switchSystemDashboard('load_balance')" class="w-full sm:w-auto justify-center px-3.5 py-2 rounded-xl bg-slate-50 hover:bg-sky-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-200 transition-all flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-arrow-left text-[11px]"></i>
                                <span>Kembali ke Tahap 5-6</span>
                            </button>
                        </div>
                    </div>

                    <!-- Flight Manifests Table (Database: flight_manifests) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-gray-100">
                            <h3 class="text-xs font-bold text-[#0F2942] uppercase tracking-wider flex items-center">
                                <i class="fa-solid fa-plane-up text-[#1E4E79] mr-2 text-sm flex-shrink-0"></i>
                                Jadwal &amp; Manifes Penerbangan Kargo (Database: flight_manifests)
                            </h3>
                            <span class="text-[10px] font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded border border-gray-200 font-bold flex-shrink-0"><?= count($flights) ?> Flight</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full md:min-w-[600px] mobile-card-table text-left text-xs">
                                <thead>
                                    <tr class="text-[10px] uppercase font-bold text-slate-400 border-b border-gray-100 bg-slate-50/50">
                                        <th class="py-2.5 px-3">Flight</th>
                                        <th class="py-2.5 px-3">Pesawat &amp; Rute</th>
                                        <th class="py-2.5 px-3">Muatan Total</th>
                                        <th class="py-2.5 px-3">Berangkat</th>
                                        <th class="py-2.5 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-slate-700">
                                    <?php foreach ($flights as $fl): ?>
                                        <tr class="hover:bg-slate-50/70 transition-colors">
                                            <td class="py-2 px-3 font-mono font-bold text-[#0F2942]"><?= htmlspecialchars($fl['flight_number']) ?></td>
                                            <td class="py-2 px-3">
                                                <span class="font-semibold"><?= htmlspecialchars($fl['aircraft_type']) ?></span>
                                                <span class="text-[11px] text-slate-400 block"><?= htmlspecialchars($fl['origin'] ?: 'CGK') ?> &rarr; <?= htmlspecialchars($fl['destination']) ?></span>
                                            </td>
                                            <td class="py-2 px-3 font-mono text-[#1E4E79] font-bold">
                                                <?= number_format((float)$fl['current_total_weight_kg'], 1) ?> / <?= number_format((float)$fl['max_cargo_weight_kg'], 0) ?> kg
                                            </td>
                                            <td class="py-2 px-3 text-[11px] font-mono text-slate-500"><?= htmlspecialchars($fl['departure_time']) ?></td>
                                            <td class="py-2 px-3">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($fl['status'] === 'CLOSED' || $fl['status'] === 'DEPARTED') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?>">
                                                    <?= htmlspecialchars($fl['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

                <!-- Right Column: Stage 7 Dedicated Payload & Advisory (5 cols) -->
                <div class="lg:col-span-5 min-w-0 space-y-5 sm:space-y-6">

                    <!-- Flight Dispatch JSON Payload Inspector -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col h-[340px] sm:h-[460px]">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100 mb-3">
                            <div class="flex items-center space-x-2 min-w-0">
                                <span class="w-2.5 h-2.5 flex-shrink-0 rounded-full bg-[#1E4E79]"></span>
                                <h3 class="text-xs font-bold text-[#0F2942] truncate">Flight Loadsheet, CEISA &amp; ERP Payload (Tahap 7)</h3>
                            </div>
                            <span class="text-[10px] font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-bold flex-shrink-0">IATA / CEISA 4.0</span>
                        </div>
                        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner">
                            <pre id="fdPayloadDisplay" class="text-emerald-300 leading-relaxed text-[11px]">// Memuat JSON Flight Dispatch Tahap 7...</pre>
                        </div>
                    </div>

                    <!-- To-Be Consultant Recommendation Card (Stage 7) -->
                    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 space-y-3">
                        <div class="flex items-center space-x-2 text-xs font-bold text-[#0F2942]">
                            <i class="fa-solid fa-graduation-cap text-[#1E4E79]"></i>
                            <span>Rekomendasi Konsultan (To-Be Airside Dispatch &amp; Settlement):</span>
                        </div>
                        <p class="text-slate-600 text-[11.5px] leading-relaxed">
                            Pemisahan <strong>Flight Dispatch, CEISA 4.0 &amp; ERP Settlement (Tahap 7)</strong> menyatukan koordinasi pelepasan sisi udara: <strong>Electronic Loadsheet</strong> terkirim nirkabel ke EFB kokpit, dokumen pabean sinkron dengan <strong>CEISA 4.0</strong>, dan komponen tarif (termasuk <em>Heavy Cargo HEA</em> &amp; <em>Cold Chain</em>) langsung masuk ke <strong>ERP Finance</strong> tanpa input ulang.
                        </p>
                        <div class="pt-2 flex items-center gap-2">
                            <button onclick="switchSystemDashboard('load_balance')" class="flex-1 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-arrow-left text-xs"></i>
                                <span>Load &amp; Balance</span>
                            </button>
                            <button onclick="switchSystemDashboard('all')" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#1E4E79] hover:from-[#1E4E79] hover:to-[#0F2942] text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-1.5">
                                <span>Alur Terpadu 7-Tahap</span>
                                <i class="fa-solid fa-arrow-right text-xs"></i>
                            </button>
                        </div>
                    </div>

                </div>
            </div>

        </div>

    </div>

</div>

<!-- Modal Master Cargo JSON Payload (Hardware Replacement Surrogate PoC) -->
<div id="masterCargoPayloadModal" class="fixed inset-0 z-50 hidden bg-black/60 backdrop-blur-sm flex items-center justify-center p-2.5 sm:p-4">
    <div class="bg-white w-full max-w-4xl rounded-2xl border border-gray-200 p-4 sm:p-6 shadow-2xl relative flex flex-col max-h-[92vh] sm:max-h-[90vh]">
        <button onclick="closeMasterCargoPayloadModal()" class="absolute top-3.5 right-3.5 sm:top-5 sm:right-5 w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-lg transition-colors cursor-pointer" title="Tutup Modal">
            <i class="fa-solid fa-xmark"></i>
        </button>
        
        <div class="pb-3 border-b border-gray-100 mb-3 sm:mb-4 pr-8">
            <div class="flex items-start sm:items-center gap-2">
                <span class="w-2 sm:w-2.5 h-5 sm:h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <h3 class="text-sm sm:text-base font-extrabold text-[#0F2942] leading-snug">
                        Master JSON Payload Kargo (Hardware Surrogate PoC)
                    </h3>
                    <span id="modal-payload-badge" class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-sky-50 text-[#1E4E79] border border-sky-200">
                        CMP-...
                    </span>
                </div>
            </div>
            <p class="text-[11px] sm:text-xs text-slate-500 mt-1.5 pl-0 sm:pl-4 leading-relaxed">
                Satu dokumen JSON terintegrasi per kargo yang merepresentasikan pembacaan 7 perangkat sensor Layer 1 &amp; riwayat perpindahan data di seluruh tahapan terminal.
            </p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 mb-3 text-xs">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-[11px] text-slate-600">
                <span class="font-bold">Standar:</span>
                <span class="font-mono bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-lg border border-emerald-200 font-semibold text-[10px] sm:text-[10.5px]">GS1 SSCC-18 / JSON Schema</span>
                <span class="text-slate-300 hidden sm:inline">|</span>
                <span class="text-slate-500">Kargo: <strong id="modal-cargo-awb" class="text-[#0F2942] font-mono">-</strong></span>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto">
                <button type="button" onclick="copyMasterPayloadJson()" class="flex-1 sm:flex-initial justify-center px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs border border-gray-200 transition-all flex items-center gap-1.5 shadow-sm cursor-pointer">
                    <i class="fa-solid fa-copy text-[#1E4E79]"></i>
                    <span>Salin JSON</span>
                </button>
                <button type="button" onclick="downloadMasterPayloadJson()" class="flex-1 sm:flex-initial justify-center px-3 py-1.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/20 transition-all flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-download"></i>
                    <span>Download .json</span>
                </button>
            </div>
        </div>

        <!-- Scrollable Code Box -->
        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700 rounded-xl p-3 sm:p-4 text-xs font-mono relative shadow-inner min-h-[220px] sm:min-h-[350px]">
            <pre id="modalJsonDisplay" class="text-emerald-300 leading-relaxed text-[10.5px] sm:text-[11px] whitespace-pre">// Memuat data Master JSON Payload kargo...</pre>
        </div>

        <div class="mt-3 sm:mt-4 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-[11px] sm:text-xs text-slate-500">
            <span>Proof of Concept &bull; PT Aerospace Consultant Advisory &bull; ITL Trisakti</span>
            <button type="button" onclick="closeMasterCargoPayloadModal()" class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs border border-gray-200 transition-all cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- Simulation Engine Scripts -->
<script src="assets/js/simulation.js?v=<?= filemtime(__DIR__ . '/assets/js/simulation.js') ?>"></script>
<script>
    // Inisialisasi simulasi dengan kargo terpilih, tahap awal, dan sistem awal
    document.addEventListener('DOMContentLoaded', () => {
        initSimulation(
            <?= json_encode((string)$selectedCargoId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
            <?= $initialStage > 0 ? $initialStage : 'null' ?>,
            <?= json_encode((string)$activeSystem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
        );
        if (typeof startSimulationDbSyncWatcher === 'function') {
            startSimulationDbSyncWatcher();
        }
        try {
            const bcpTest = new URLSearchParams(window.location.search).get('bcp_test');
            if (bcpTest === 'idemp') {
                const strip = document.getElementById('resilienceLabStrip');
                const btn = document.getElementById('btn-resilience-idemp');
                strip?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (btn) btn.classList.add('ring-4', 'ring-sky-300');
            }
        } catch (e) {}
    });

    function changeCargo(cargoId) {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('cargo_id', cargoId);
        window.location.href = 'simulation?' + urlParams.toString();
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
