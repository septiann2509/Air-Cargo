<?php
// simulation_live.php
// Studio Simulasi Kargo Terpadu (All-in-One Live Input & Visual 3D Engine)
// Menggabungkan Form Kendali Kargo, Kinematika Presisi, & Visualisasi 3D Interaktif Realistis
require_once __DIR__ . '/config/database.php';

$user = getCurrentUser();
$db = getDb();

$selectedCargoId = sanitizePlainText($_GET['cargo_id'] ?? '', 64);
$initialCargo = null;
if ($selectedCargoId) {
    $cStmt = $db->prepare("
        SELECT c.*, t.truck_plate, t.driver_name, t.dock_slot, s.xray_result, w.actual_weight_kg
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        LEFT JOIN security_checks s ON s.cargo_id = c.id
        LEFT JOIN weight_records w ON w.cargo_id = c.id
        WHERE c.id = ?
    ");
    $cStmt->execute([$selectedCargoId]);
    $initialCargo = $cStmt->fetch();
}

// Jika belum ada cargo_id spesifik, ambil data kargo paling terkini dari database
if (!$initialCargo) {
    $cStmt = $db->query("
        SELECT c.*, t.truck_plate, t.driver_name, t.dock_slot, s.xray_result, w.actual_weight_kg
        FROM cargo_shipments c
        LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
        LEFT JOIN security_checks s ON s.cargo_id = c.id
        LEFT JOIN weight_records w ON w.cargo_id = c.id
        ORDER BY c.created_at DESC
        LIMIT 1
    ");
    $initialCargo = $cStmt->fetch();
}

// Fallback aman jika database belum memiliki entri kargo sama sekali
if (!$initialCargo) {
    $initialCargo = [
        'id' => 'CRG-DEMO',
        'awb_number' => '126-88492019',
        'description' => 'Vaksin & Peralatan Medis Biofarma',
        'commodity_type' => 'PHARMA',
        'quantity' => 48,
        'declared_weight_kg' => 350.0,
        'xray_result' => 'CLEARED',
        'truck_plate' => 'B 9482 KXA',
        'driver_name' => 'Suryadi Pratama',
        'dock_slot' => 'DOCK-02'
    ];
}

// Fallback ke pre_alert_xray_scenario dari cargo_payload bila belum ada record AVSEC
if (empty($initialCargo['xray_result']) && !empty($initialCargo['cargo_payload'])) {
    $decodedPayload = json_decode($initialCargo['cargo_payload'], true);
    if (!empty($decodedPayload['system_metadata']['pre_alert_xray_scenario'])) {
        $initialCargo['xray_result'] = $decodedPayload['system_metadata']['pre_alert_xray_scenario'];
    }
}

// Override status X-Ray jika diteruskan via parameter URL (?xray=SUSPECT atau ?xray=CLEARED)
$rawXrayOverride = strtoupper(trim((string)($_GET['xray'] ?? '')));
if (in_array($rawXrayOverride, ['CLEARED', 'SUSPECT'], true)) {
    $initialCargo['xray_result'] = $rawXrayOverride;
}

$pageTitle = 'Simulasi Kargo Live — Studio 3D Interaktif';
$bodyClass = 'bg-[#06132C] text-white overflow-hidden';
include __DIR__ . '/includes/header.php';
?>

<!-- STYLE SHEET STUDIO SIMULASI LIVE -->
<style>
    body {
        background: #06132C !important;
        overflow: hidden;
    }
    main {
        padding: 0 !important;
        margin: 0 !important;
    }

    /* Container Split-Screen */
    #studio-container {
        display: flex;
        height: calc(100vh - 70px);
        height: calc(100dvh - 70px);
        width: 100%;
        overflow: hidden;
        position: relative;
    }

    /* Sidebar Panel Kiri & Toggle Button (Dihapus/Disembunyikan) */
    #sidebar-panel, #sidebar-toggle-btn {
        display: none !important;
    }

    /* Tombol Toggle Collapse Sidebar */
    #sidebar-toggle-btn {
        position: absolute;
        top: 20px;
        right: -36px;
        width: 36px;
        height: 40px;
        background: rgba(8, 18, 42, 0.95);
        border: 1px solid rgba(0, 123, 255, 0.45);
        border-left: none;
        border-radius: 0 12px 12px 0;
        color: #BAE9F4;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        z-index: 35;
        box-shadow: 6px 4px 16px rgba(0, 0, 0, 0.45);
        transition: all 0.2s;
    }
    #sidebar-toggle-btn:hover {
        background: linear-gradient(135deg, #1E4E79, #1E4E79);
        color: #fff;
        box-shadow: 0 0 15px rgba(0, 123, 255, 0.5);
    }

    /* Scrollable Area */
    .sidebar-scroll {
        flex: 1;
        overflow-y: auto;
        padding: 16px 18px;
        scrollbar-width: thin;
        scrollbar-color: #1E4E79 rgba(11, 37, 69, 0.5);
    }
    .sidebar-scroll::-webkit-scrollbar { width: 5px; }
    .sidebar-scroll::-webkit-scrollbar-thumb {
        background: #1E4E79;
        border-radius: 99px;
    }

    /* Panel Kanan (3D Viewport) */
    #viewport-container {
        flex: 1;
        height: 100%;
        position: relative;
        background: #06132C;
        overflow: hidden;
    }
    #three-canvas {
        width: 100%;
        height: 100%;
        display: block;
        cursor: grab;
    }
    #three-canvas:active { cursor: grabbing; }

    /* Glass Cards */
    .card-glass {
        background: rgba(12, 25, 58, 0.82);
        border: 1px solid rgba(0, 123, 255, 0.28);
        border-radius: 14px;
        padding: 13px 14px;
        margin-bottom: 11px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        position: relative;
        overflow: hidden;
    }
    .card-glass::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 2px;
        background: linear-gradient(90deg, #1E4E79 0%, #A1D0F7 45%, transparent 100%);
        opacity: 0.85;
    }

    /* Input Fields */
    .in-label {
        font-size: 10.5px;
        font-weight: 800;
        color: #93C5FD;
        display: block;
        margin-bottom: 4px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .in-field {
        width: 100%;
        background: rgba(7, 16, 36, 0.9);
        border: 1px solid rgba(0, 123, 255, 0.4);
        border-radius: 10px;
        color: #FFFFFF;
        padding: 8px 12px;
        font-size: 12px;
        font-weight: 600;
        outline: none;
        transition: all 0.2s ease;
    }
    .in-field:focus {
        border-color: #A1D0F7;
        box-shadow: 0 0 10px rgba(25, 168, 255, 0.45);
        background: rgba(6, 14, 32, 0.98);
    }

    /* Radio Tiles */
    .radio-tile {
        cursor: pointer;
        border: 1.5px solid rgba(255, 255, 255, 0.15);
        border-radius: 10px;
        padding: 8px 10px;
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 11px;
        font-weight: 700;
        transition: all 0.2s;
        background: rgba(7, 16, 36, 0.7);
    }
    .radio-tile:hover {
        border-color: #1E4E79;
        background: rgba(0, 123, 255, 0.15);
    }
    .radio-tile.selected-cleared {
        border-color: #10B981;
        background: rgba(16, 185, 129, 0.22);
        color: #34D399;
        box-shadow: 0 0 12px rgba(16, 185, 129, 0.35);
    }
    .radio-tile.selected-suspect {
        border-color: #EF4444;
        background: rgba(239, 68, 68, 0.26);
        color: #F87171;
        box-shadow: 0 0 14px rgba(239, 68, 68, 0.45);
    }

    /* Preset Buttons */
    .btn-preset {
        padding: 8px 9px;
        border-radius: 10px;
        font-size: 10.5px;
        font-weight: 800;
        cursor: pointer;
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        align-items: center;
        gap: 6px;
        border: 1px solid rgba(255, 255, 255, 0.14);
        background: rgba(255, 255, 255, 0.05);
        position: relative;
    }
    .btn-preset:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.35);
    }

    /* Stage Stepper */
    .step-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        position: relative;
        padding-bottom: 12px;
    }
    .step-item:last-child { padding-bottom: 0; }
    .step-item:not(:last-child)::after {
        content: '';
        position: absolute;
        left: 13px;
        top: 26px;
        bottom: 2px;
        width: 2px;
        background: rgba(255, 255, 255, 0.12);
    }
    .step-item.active-step:not(:last-child)::after {
        background: linear-gradient(to bottom, #1E4E79, rgba(255, 255, 255, 0.12));
    }
    .step-item.done-step:not(:last-child)::after {
        background: #10B981;
    }

    .step-circle {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.08);
        border: 2px solid rgba(255, 255, 255, 0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 10.5px;
        font-weight: 800;
        color: #94A3B8;
        flex-shrink: 0;
        transition: all 0.3s;
        z-index: 2;
    }
    .step-item.active-step .step-circle {
        background: linear-gradient(135deg, #1E4E79 0%, #1E4E79 100%);
        border-color: #A1D0F7;
        color: #FFFFFF;
        box-shadow: 0 0 14px rgba(25, 168, 255, 0.65);
        animation: pulseStep 1.5s infinite;
    }
    .step-item.done-step .step-circle {
        background: #10B981;
        border-color: #34D399;
        color: #FFFFFF;
    }
    .step-item.alert-step .step-circle {
        background: #EF4444;
        border-color: #F87171;
        color: #FFFFFF;
        animation: pulseAlert 1s infinite;
    }
    @keyframes pulseStep {
        0%, 100% { transform: scale(1); box-shadow: 0 0 10px rgba(25, 168, 255, 0.5); }
        50% { transform: scale(1.1); box-shadow: 0 0 18px rgba(25, 168, 255, 0.9); }
    }
    @keyframes pulseAlert {
        0%, 100% { transform: scale(1); box-shadow: 0 0 10px rgba(239, 68, 68, 0.5); }
        50% { transform: scale(1.12); box-shadow: 0 0 20px rgba(239, 68, 68, 0.9); }
    }

    /* Floating Top HUD */
    .hud-chip {
        background: rgba(8, 18, 42, 0.92);
        border: 1px solid rgba(0, 123, 255, 0.35);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border-radius: 12px;
        padding: 6px 14px;
        font-size: 11px;
        font-weight: 700;
        color: #FFFFFF;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
    }

    /* Stage Quick-Nav Chips */
    .stage-pill {
        padding: 5px 11px;
        border-radius: 99px;
        background: rgba(11, 37, 69, 0.8);
        border: 1px solid rgba(255, 255, 255, 0.14);
        color: rgba(255, 255, 255, 0.85);
        font-size: 10.5px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }
    .stage-pill:hover {
        background: rgba(0, 123, 255, 0.3);
        border-color: #1E4E79;
        color: #fff;
    }
    .stage-pill.active {
        background: linear-gradient(135deg, #1E4E79 0%, #1E4E79 100%);
        border-color: #A1D0F7;
        color: #fff;
        box-shadow: 0 0 12px rgba(0, 123, 255, 0.5);
    }

    /* Camera Switch Buttons */
    .cam-btn {
        padding: 6px 10px;
        border-radius: 9px;
        background: rgba(11, 37, 69, 0.88);
        border: 1px solid rgba(255, 255, 255, 0.16);
        color: #E2E8F0;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .cam-btn:hover {
        background: #1E4E79;
        border-color: #A1D0F7;
        color: #fff;
    }
    .cam-btn.active {
        background: linear-gradient(135deg, #1E4E79 0%, #1E4E79 100%);
        border-color: #A1D0F7;
        color: #fff;
        box-shadow: 0 0 10px rgba(0, 123, 255, 0.5);
    }

    /* Milestone Notification Toast */
    #milestone-banner {
        position: absolute;
        top: 205px;
        left: 50%;
        transform: translateX(-50%) translateY(-20px);
        opacity: 0;
        pointer-events: none;
        transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
        z-index: 50;
        max-width: calc(100vw - 24px);
    }
    @media (min-width: 768px) {
        #milestone-banner {
            top: 68px;
        }
    }
    #milestone-banner.show {
        opacity: 1;
        transform: translateX(-50%) translateY(0);
    }
</style>

<div id="studio-container">

    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- PANEL KIRI: FORM INPUT KARGO & KONTROL SIMULASI INTERAKTIF             -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <div id="sidebar-panel" style="display: none !important;">

        <!-- Header Panel -->
        <!-- Header Panel -->
        <div class="p-3.5 border-b border-blue-500/25 bg-gradient-to-r from-blue-950/70 to-navy-950/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-xl bg-gradient-to-br from-[#1E4E79] to-[#0F2942] flex items-center justify-center text-white shadow-md shadow-blue-900/40 border border-sky-400/40">
                    <i class="fa-solid fa-gamepad text-xs"></i>
                </div>
                <div>
                    <h2 class="text-xs font-black text-white tracking-tight flex items-center gap-1.5">
                        <span>STUDIO SIMULASI LIVE</span>
                    </h2>
                    <p class="text-[9.5px] text-blue-200/80">Visualisasi 3D Real-Time</p>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <a href="cargo_input" class="px-2 py-1 rounded-lg bg-blue-500/20 hover:bg-blue-500/30 text-sky-300 hover:text-white border border-blue-500/40 text-[10px] font-bold flex items-center gap-1 transition-colors" title="Input Kargo Baru">
                    <i class="fa-solid fa-plus text-[9px]"></i>
                    <span>Input Kargo</span>
                </a>
                <button onclick="toggleAudio()" id="btn-audio" class="w-6 h-6 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs transition-colors" title="Toggle Efek Audio">
                    <i class="fa-solid fa-volume-high text-sky-300 text-[10px]"></i>
                </button>
            </div>
        </div>

        <!-- Scrollable Body Content -->
        <div class="sidebar-scroll">

            <!-- STEPPER 6 TAHAPAN OPERASIONAL LAPANGAN -->
            <div class="card-glass">
                <div class="flex items-center justify-between mb-3 border-b border-white/10 pb-2">
                    <span class="text-xs font-black text-white flex items-center gap-1.5">
                        <i class="fa-solid fa-list-check text-sky-400"></i>
                        <span>PROGRES ALUR TERMINAL</span>
                    </span>
                    <span id="sim-progress-pct" class="text-[10px] font-mono text-sky-300 font-bold">0%</span>
                </div>

                <div class="space-y-1 text-xs">
                    <div class="step-item" id="step-ui-1">
                        <div class="step-circle" id="circle-1">1</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span>Truk Mundur ke Dermaga</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">STANDBY</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate">Truk mundur merapat ke Dermaga Bay 2</p>
                        </div>
                    </div>

                    <div class="step-item" id="step-ui-2">
                        <div class="step-circle" id="circle-2">2</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span>Docking Bay 2 &amp; Scan RFID</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">PENDING</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate">Merapat di dok, validasi RFID &amp; buka pintu</p>
                        </div>
                    </div>

                    <div class="step-item" id="step-ui-3">
                        <div class="step-circle" id="circle-3">3</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span>Bongkar Kargo &amp; X-Ray AVSEC</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">PENDING</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate">Kargo meluncur ke feeder &amp; discan X-Ray</p>
                        </div>
                    </div>

                    <div class="step-item" id="step-ui-4">
                        <div class="step-circle" id="circle-4">4</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span id="label-step-4">Karantina / Storage</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">PENDING</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate" id="desc-step-4">Diverter arm / Central Storage ULD</p>
                        </div>
                    </div>

                    <div class="step-item" id="step-ui-5">
                        <div class="step-circle" id="circle-5">5</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span>Timbangan ULD Lantai 15T</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">PENDING</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate" id="desc-step-5">Uji batas berat e-AWB vs toleransi</p>
                        </div>
                    </div>

                    <div class="step-item" id="step-ui-6">
                        <div class="step-circle" id="circle-6">6</div>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-white flex items-center justify-between">
                                <span>Pemuatan ke Boeing 777F</span>
                                <span class="step-status text-[9px] text-white/40 font-mono">PENDING</span>
                            </div>
                            <p class="text-[10px] text-white/60 truncate">High-Loader elevasi 3.85m ke palka</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AUDIT LOG FEED REAL-TIME -->
            <div class="card-glass">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black text-white flex items-center gap-1.5">
                        <i class="fa-solid fa-terminal text-sky-400"></i>
                        <span>LOG OPERASIONAL SISTEM</span>
                    </span>
                    <button onclick="clearSimLogs()" class="text-[9px] text-sky-300 hover:text-white transition-colors">Hapus</button>
                </div>
                <div id="sim-log-feed" class="h-28 overflow-y-auto space-y-1.5 font-mono text-[10px] pr-1" style="scrollbar-width: thin;">
                    <div class="text-sky-400/80">[SYSTEM READY] Engine Simulasi 3D siap menerima input kargo.</div>
                </div>
            </div>

        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- PANEL KANAN: 3D VIEWPORT CANVAS & HUD OVERLAYS                         -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <div id="viewport-container">
        
        <!-- 3D Canvas WebGL -->
        <canvas id="three-canvas"></canvas>

        <!-- TOP HUD STACK (Di HP tertata rapi ke bawah; di Desktop tetap mengambang di posisinya) -->
        <div id="live-top-hud-stack" class="absolute top-2 inset-x-2 z-20 flex flex-col gap-1.5 pointer-events-none md:contents">

            <!-- FLOATING TOP BAR 1: TAHAPAN QUICK-NAV BAR (INTERAKTIF KLIK LANGSUNG) -->
            <div class="pointer-events-auto flex items-center gap-1 sm:gap-1.5 p-1 rounded-xl md:rounded-2xl bg-slate-900/90 backdrop-blur-md border border-blue-500/30 shadow-xl w-full md:w-auto md:absolute md:top-3 md:left-4 md:max-w-[calc(100vw-500px)] overflow-x-auto" style="scrollbar-width: none;">
                <button class="stage-pill active flex-shrink-0" id="spill-1" onclick="jumpToProcessStep(1)">
                    <i class="fa-solid fa-truck text-xs text-blue-400"></i>
                    <span>1. Truk</span>
                </button>
                <button class="stage-pill flex-shrink-0" id="spill-2" onclick="jumpToProcessStep(2)">
                    <i class="fa-solid fa-wifi text-xs text-sky-300"></i>
                    <span>2. RFID</span>
                </button>
                <button class="stage-pill flex-shrink-0" id="spill-3" onclick="jumpToProcessStep(3)">
                    <i class="fa-solid fa-shield-halved text-xs text-amber-400"></i>
                    <span>3. X-Ray</span>
                </button>
                <button class="stage-pill flex-shrink-0" id="spill-4" onclick="jumpToProcessStep(4)">
                    <i class="fa-solid fa-triangle-exclamation text-xs text-rose-400"></i>
                    <span>3B/4. Karantina / Storage</span>
                </button>
                <button class="stage-pill flex-shrink-0" id="spill-5" onclick="jumpToProcessStep(5)">
                    <i class="fa-solid fa-scale-balanced text-xs text-purple-400"></i>
                    <span>5. Timbangan</span>
                </button>
                <button class="stage-pill flex-shrink-0" id="spill-6" onclick="jumpToProcessStep(6)">
                    <i class="fa-solid fa-plane-departure text-xs text-sky-400"></i>
                    <span>6. Boeing 777F</span>
                </button>
            </div>

            <!-- FLOATING TOP BAR 2: CAMERA PRESETS & FULLSCREEN (POJOK KANAN ATAS) -->
            <div class="pointer-events-auto flex items-center gap-1 p-1 rounded-xl bg-slate-900/90 backdrop-blur-md border border-blue-500/30 shadow-xl w-full md:w-auto md:absolute md:top-3 md:right-4 overflow-x-auto" style="scrollbar-width: none;">
                <button onclick="toggleAudio()" id="btn-audio" class="cam-btn text-white flex-shrink-0" title="Toggle Efek Audio">
                    <i class="fa-solid fa-volume-high text-sky-300 text-xs"></i>
                </button>
                <div class="h-4 w-px bg-white/20 mx-0.5 flex-shrink-0"></div>
                <button onclick="setCameraView('follow')" id="cam-follow" class="cam-btn active flex-shrink-0" title="Kamera Otomatis Mengikuti Kargo">
                    <i class="fa-solid fa-video text-sky-300 text-xs"></i>
                    <span class="hidden xl:inline">Ikuti Kargo</span>
                </button>
                <button onclick="setCameraView('iso')" id="cam-iso" class="cam-btn flex-shrink-0" title="Tampak 3D Isometrik Keseluruhan">
                    <i class="fa-solid fa-cube text-xs"></i>
                    <span class="hidden xl:inline">Isometrik</span>
                </button>
                <button onclick="setCameraView('dock')" id="cam-dock" class="cam-btn flex-shrink-0" title="Fokus Area Truk Docking">
                    <i class="fa-solid fa-truck text-xs"></i>
                    <span class="hidden 2xl:inline">Truk</span>
                </button>
                <button onclick="setCameraView('rfid')" id="cam-rfid" class="cam-btn flex-shrink-0" title="Fokus Gerbang Portal RFID">
                    <i class="fa-solid fa-wifi text-xs text-sky-300"></i>
                    <span class="hidden 2xl:inline">RFID</span>
                </button>
                <button onclick="setCameraView('xray')" id="cam-xray" class="cam-btn flex-shrink-0" title="Fokus X-Ray AVSEC &amp; Karantina">
                    <i class="fa-solid fa-shield-halved text-xs"></i>
                    <span class="hidden 2xl:inline">X-Ray</span>
                </button>
                <button onclick="setCameraView('scale')" id="cam-scale" class="cam-btn flex-shrink-0" title="Fokus Timbangan ULD">
                    <i class="fa-solid fa-scale-balanced text-xs"></i>
                    <span class="hidden 2xl:inline">Timbangan</span>
                </button>
                <button onclick="setCameraView('plane')" id="cam-plane" class="cam-btn flex-shrink-0" title="Fokus High-Loader &amp; Boeing 777F">
                    <i class="fa-solid fa-plane-departure text-xs"></i>
                    <span class="hidden 2xl:inline">Boeing 777F</span>
                </button>
                <button onclick="setCameraView('toc')" id="cam-toc" class="cam-btn flex-shrink-0" title="Fokus Ruang Kontrol TOC &amp; AVSEC (Lantai 2)">
                    <i class="fa-solid fa-desktop text-xs text-sky-300"></i>
                    <span class="hidden 2xl:inline">TOC</span>
                </button>
                <button onclick="resetCameraAngle()" class="cam-btn flex-shrink-0" title="Reset Sudut Kamera">
                    <i class="fa-solid fa-house text-slate-300 text-xs"></i>
                </button>
                <button onclick="toggleVisualLabels()" id="btn-labels-toggle" class="cam-btn text-sky-300 hover:text-white active flex-shrink-0" title="Tampilkan/Sembunyikan Marka Lantai &amp; Label Arsitektur">
                    <i class="fa-solid fa-tags text-xs"></i>
                    <span class="hidden 2xl:inline">Marka 3D</span>
                </button>
                <button onclick="toggleFullscreen3D()" id="btn-fullscreen-toggle" class="cam-btn text-amber-300 hover:text-white flex-shrink-0" title="Layar Penuh (Fullscreen 3D)">
                    <i class="fa-solid fa-expand text-xs"></i>
                </button>
            </div>

            <!-- FLOATING MOUSE CONTROLS HINT -->
            <div id="mouse-hint-pill" class="absolute bottom-20 left-1/2 -translate-x-1/2 z-20 hidden md:flex items-center gap-2.5 px-3.5 py-1.5 rounded-full bg-slate-900/85 backdrop-blur-md border border-blue-500/35 text-[10.5px] text-slate-200 shadow-2xl pointer-events-auto transition-opacity">
                <i class="fa-solid fa-computer-mouse text-sky-400"></i>
                <span><strong class="text-white">Klik Kiri:</strong> Putar 360°</span>
                <span class="text-sky-400/50">•</span>
                <span><strong class="text-white">Klik Kanan / Shift+Klik:</strong> Geser (Pan)</span>
                <span class="text-sky-400/50">•</span>
                <span><strong class="text-white">Scroll:</strong> Zoom (2m - 650m)</span>
                <button onclick="document.getElementById('mouse-hint-pill').remove()" class="text-slate-400 hover:text-white ml-1 text-xs cursor-pointer" title="Tutup panduan">&times;</button>
            </div>

            <!-- FIDS FLIGHT & CARGO GLASS BILLBOARD + PILIHAN TRUK AKTIF -->
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-1.5 sm:gap-2 pointer-events-none w-full md:w-auto md:absolute md:top-14 md:left-4 md:max-w-[calc(100vw-420px)]">
                <div class="hud-chip flex items-center justify-between sm:justify-start gap-2 sm:gap-3 bg-slate-900/90 border border-blue-500/40 !px-2.5 !py-1.5 md:!px-3.5 md:!py-2 min-w-0">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse flex-shrink-0" id="hud-pulse-dot"></span>
                        <div class="min-w-0">
                            <div class="text-[8.5px] sm:text-[9px] text-sky-300 uppercase font-black tracking-wider flex items-center gap-1.5 flex-wrap" id="hud-stage-name">
                                <span class="truncate">TAHAP 1: KEDATANGAN TRUK</span>
                                <span class="text-[8px] px-1 py-0.2 rounded bg-blue-500/30 text-blue-200">INBOUND</span>
                            </div>
                            <div class="text-[11px] sm:text-xs font-black text-white truncate" id="hud-cargo-title">Memuat antrean kargo live...</div>
                        </div>
                    </div>
                    <div class="pl-2 sm:pl-3 border-l border-white/20 text-right flex-shrink-0">
                        <div class="text-[8px] sm:text-[9px] text-slate-400 flex items-center justify-end gap-1">
                            <span class="hidden sm:inline">FLIGHT / AWB</span>
                            <span id="hud-db-stage-badge" class="px-1.5 py-0.2 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-400/30 font-mono text-[8px] sm:text-[8.5px] font-bold">DB: STAGE 1/7</span>
                        </div>
                        <div class="text-[10px] sm:text-[11px] font-mono text-amber-300 font-extrabold whitespace-nowrap" id="hud-awb-code">GA-777F &bull; 126-88492019</div>
                    </div>
                </div>
                <div class="hud-chip pointer-events-auto flex items-center gap-1 bg-slate-900/90 border border-blue-500/40 !py-1 !px-2 sm:!py-1.5 sm:!px-2.5 overflow-x-auto max-w-full" style="scrollbar-width: none;" title="Fokus ke bay dermaga atau ubah mode simulasi">
                    <span class="text-[9px] text-sky-300 font-black uppercase tracking-wider mr-0.5 flex items-center whitespace-nowrap flex-shrink-0"><i class="fa-solid fa-truck mr-1"></i>Truk:</span>
                    <button type="button" onclick="selectSimDock(1)" id="bay-btn-1" class="px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-white/15 bg-white/10 text-white/80 hover:bg-white/20 transition-all cursor-pointer whitespace-nowrap flex-shrink-0">Truk 1</button>
                    <button type="button" onclick="selectSimDock(2)" id="bay-btn-2" class="px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-sky-300/60 bg-[#1E4E79] text-white shadow transition-all cursor-pointer whitespace-nowrap flex-shrink-0">Truk 2</button>
                    <button type="button" onclick="selectSimDock(3)" id="bay-btn-3" class="px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-white/15 bg-white/10 text-white/80 hover:bg-white/20 transition-all cursor-pointer whitespace-nowrap flex-shrink-0">Truk 3</button>
                    <span class="h-3.5 w-px bg-white/20 mx-0.5 flex-shrink-0"></span>
                    <button type="button" id="hud-top-mode-btn" onclick="toggleLiveSyncMode()" class="px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-sky-400/40 bg-blue-950/90 text-sky-200 hover:bg-amber-500/25 hover:text-amber-200 transition-all cursor-pointer whitespace-nowrap flex-shrink-0" title="Ubah antara Follow Stage (tunggu klik Tahap 1-7 di simulation) dan Autopilot (jalan otomatis 1-7)">
                        🔗 Follow DB ⇄ Auto
                    </button>
                </div>
            </div>

            <!-- FLOATING LIVE MULTI-TRUCK QUEUE & DB SYNC HUD (TOP RIGHT) -->
            <div id="live-queue-panel" class="pointer-events-auto w-full rounded-xl md:rounded-2xl bg-slate-900/92 backdrop-blur-xl border border-blue-500/40 shadow-2xl text-white overflow-hidden md:absolute md:top-14 md:right-4 md:w-[330px]">
                <div class="flex items-center justify-between px-3 sm:px-3.5 py-1.5 sm:py-2 border-b border-white/10 bg-gradient-to-r from-blue-950/90 to-slate-900/90">
                    <div class="flex items-center gap-2">
                        <span class="relative flex h-2 w-2 flex-shrink-0">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-400 shadow-[0_0_6px_#34d399]"></span>
                        </span>
                        <span class="text-[10px] sm:text-[10.5px] font-black uppercase tracking-wider text-blue-200">Live Terminal Stream</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span id="live-queue-summary" class="text-[9px] sm:text-[9.5px] font-mono font-bold px-2 py-0.5 rounded-full bg-blue-500/20 text-blue-200 border border-sky-400/30">0 Aktif</span>
                        <button type="button" onclick="toggleLiveQueueCollapse()" class="text-slate-400 hover:text-white text-xs px-1 cursor-pointer" title="Minimalkan / Perbesar Panel Antrean">
                            <i id="live-queue-chevron" class="fa-solid fa-chevron-down"></i>
                        </button>
                    </div>
                </div>
                <div id="live-queue-body" class="hidden p-2.5 space-y-2 max-h-[36dvh] md:max-h-[440px] overflow-y-auto" style="scrollbar-width: thin;">
                <!-- LIVE SYNC MODE SWITCH (FOLLOW STAGE vs AUTOPILOT) -->
                <div id="live-sync-mode-bar" class="rounded-xl px-2.5 py-1.5 bg-blue-950/80 border border-sky-400/45 flex items-center justify-between gap-2 shadow-sm">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-[9.5px] font-black text-blue-200 tracking-wide" id="live-mode-title">
                            <i class="fa-solid fa-link text-emerald-400"></i>
                            <span>MODE: FOLLOW STAGE (LIVE)</span>
                        </div>
                        <div class="text-[8.5px] text-slate-300 truncate" id="live-mode-desc">Mengikuti klik Tahap 1→7 dari Simulasi secara real-time</div>
                    </div>
                    <button type="button" id="btn-toggle-live-mode" onclick="toggleLiveSyncMode()" class="px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20 text-[9px] font-extrabold text-amber-300 flex-shrink-0 cursor-pointer transition-all" title="Ubah antara Follow Stage (ikuti klik 1→7) dan Autopilot (otomatis penuh)">
                        ⇄ Autopilot
                    </button>
                </div>

                <!-- BOEING 777F CARGO CAPACITY & TAKEOFF CONTROL -->
                <div id="plane-load-hud-card" class="rounded-xl bg-slate-800/90 border border-sky-400/35 p-2.5 space-y-2 shadow-inner">
                    <div class="flex items-center justify-between gap-1.5">
                        <span class="text-[10px] font-black uppercase tracking-wider text-sky-300 flex items-center gap-1.5">
                            <i class="fa-solid fa-plane-up text-sky-400"></i>
                            <span>Muatan Boeing 777F</span>
                        </span>
                        <span id="plane-load-slot-badge" class="px-2 py-0.5 rounded-full text-[9px] font-mono font-black bg-sky-500/20 text-sky-200 border border-sky-400/40">
                            0 / 6 ULD (0%)
                        </span>
                    </div>

                    <div class="space-y-1">
                        <div class="w-full h-2 rounded-full bg-slate-900 border border-white/10 overflow-hidden">
                            <div id="plane-load-progress-bar" class="h-full bg-gradient-to-r from-sky-400 via-[#1E4E79] to-emerald-400 transition-all duration-300" style="width: 0%;"></div>
                        </div>
                        <div class="flex items-center justify-between text-[9px] font-mono">
                            <span id="plane-load-status-text" class="text-slate-300 font-sans font-semibold truncate">Palka kosong — muat 6 ULD agar siap terbang</span>
                            <span id="plane-load-weight-text" class="text-amber-300 font-bold ml-1 flex-shrink-0">0 kg</span>
                        </div>
                    </div>

                    <!-- 6 Visual Slot Indicators -->
                    <div id="plane-slot-pills" class="grid grid-cols-6 gap-1 text-center font-mono text-[8.5px] font-bold">
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S1</div>
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S2</div>
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S3</div>
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S4</div>
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S5</div>
                        <div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-400">S6</div>
                    </div>

                    <div id="plane-loaded-list-summary" class="text-[9px] text-slate-300/90 max-h-14 overflow-y-auto space-y-0.5 hidden" style="scrollbar-width: thin;"></div>

                    <!-- Actions: Muat Barang & Terbangkan Pesawat -->
                    <div class="grid grid-cols-2 gap-1.5 pt-0.5">
                        <button type="button" id="btn-quick-load-1" onclick="spawnQuickLoadCargo(1)" class="px-2 py-1.5 rounded-lg bg-[#1E4E79] hover:bg-[#1E4E79] text-white font-bold text-[9.5px] shadow transition-all flex items-center justify-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-box-open"></i>
                            <span>+1 Muat Kargo</span>
                        </button>
                        <button type="button" id="btn-fill-plane-full" onclick="fillAircraftToFull()" class="px-2 py-1.5 rounded-lg bg-amber-500/90 hover:bg-amber-400 text-slate-950 font-black text-[9.5px] shadow transition-all flex items-center justify-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-bolt"></i>
                            <span>Isi Penuh (6/6)</span>
                        </button>
                    </div>

                    <button type="button" id="btn-plane-takeoff" onclick="onTakeoffButtonClick()" class="w-full px-2.5 py-1.5 rounded-lg bg-slate-700/80 hover:bg-slate-600 text-slate-200 border border-white/15 font-black text-[10px] shadow transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plane-departure"></i>
                        <span>Terbangkan Pesawat (Belum Penuh 0/6)</span>
                    </button>
                </div>

                <div id="live-active-trucks-list" class="space-y-1.5 text-[10.5px]">
                    <div class="text-slate-400 text-[10px] py-1 text-center">Menunggu sinkronisasi antrean...</div>
                </div>
                <div class="pt-1.5 border-t border-white/10">
                    <div class="flex items-center justify-between text-[9px] uppercase font-bold text-slate-400 mb-1">
                        <span>Log Aktivitas &amp; Sync DB</span>
                        <a href="cargo_input" class="text-sky-300 hover:text-white underline">+ Input Kargo</a>
                    </div>
                    <div id="hud-mini-log-feed" class="space-y-1 font-mono text-[9.5px] max-h-24 overflow-y-auto pr-1" style="scrollbar-width: thin;">
                        <div class="text-sky-300/80">[READY] Terminal Live siap memproses armada masuk...</div>
                    </div>
                </div>
            </div>
            </div>
        </div><!-- end #live-top-hud-stack -->

        <!-- AI AGENT PANEL (AVSEC & LOADMASTER: Perceive → Think → Act) -->
        <div id="ai-agent-panel" class="hidden absolute bottom-[112px] left-2 right-2 md:bottom-auto md:top-[122px] md:left-4 md:right-auto z-20 md:w-[260px] max-w-[calc(100vw-16px)] max-h-[36dvh] md:max-h-[calc(100%-192px)] overflow-y-auto rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-violet-400/40 shadow-2xl text-white" style="scrollbar-width: thin;">
            <div id="ai-agent-header" class="flex items-center justify-between gap-2 px-3.5 py-2 border-b border-white/10 bg-gradient-to-r from-violet-900/70 to-slate-900/60 sticky top-0 z-10">
                <div class="flex items-center gap-2 min-w-0">
                    <span id="ai-agent-icon" class="w-6 h-6 rounded-lg bg-violet-500/25 border border-violet-300/40 flex items-center justify-center text-violet-200 text-xs"><i class="fa-solid fa-robot"></i></span>
                    <div class="min-w-0">
                        <div id="ai-agent-title" class="text-[11px] font-black tracking-wide leading-tight">AI AGENT AVSEC</div>
                        <div id="ai-agent-subtitle" class="text-[8.5px] text-violet-200/80 leading-tight truncate">Petugas keamanan otonom · ICAO Annex 17</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 flex-shrink-0">
                    <span id="ai-engine-badge" class="px-1.5 py-0.5 rounded text-[8px] font-extrabold bg-violet-500/25 text-violet-100 border border-violet-300/30">LangGraph</span>
                    <button type="button" id="ai-agent-min-btn" onclick="toggleAiAgentMinimize()" class="w-5 h-5 rounded bg-white/10 hover:bg-white/20 text-slate-300 hover:text-white flex items-center justify-center text-[10px] cursor-pointer transition-colors" title="Perbesar panel AI">
                        <i id="ai-agent-min-icon" class="fa-solid fa-chevron-down"></i>
                    </button>
                    <button onclick="document.getElementById('ai-agent-panel').classList.add('hidden')" class="text-slate-400 hover:text-white text-sm leading-none cursor-pointer" title="Tutup panel">&times;</button>
                </div>
            </div>
            <div id="ai-agent-body" class="hidden p-3 space-y-2 text-[10px]">
                <div id="ai-step-perceive" class="flex gap-2">
                    <span class="ai-dot w-2 h-2 rounded-full mt-1 flex-shrink-0 bg-slate-600"></span>
                    <div class="min-w-0"><div class="font-extrabold text-sky-300 tracking-wide">1 · PERCEIVE <span id="ai-label-perceive" class="font-medium text-white/50">— baca manifes &amp; X-Ray</span></div><div class="ai-detail text-white/75 leading-snug mt-0.5">-</div></div>
                </div>
                <div id="ai-step-think" class="flex gap-2">
                    <span class="ai-dot w-2 h-2 rounded-full mt-1 flex-shrink-0 bg-slate-600"></span>
                    <div class="min-w-0"><div class="font-extrabold text-amber-300 tracking-wide">2 · THINK <span id="ai-label-think" class="font-medium text-white/50">— cocokkan DGR / ICAO</span></div><div class="ai-detail text-white/75 leading-snug mt-0.5">-</div></div>
                </div>
                <div id="ai-step-act" class="flex gap-2">
                    <span class="ai-dot w-2 h-2 rounded-full mt-1 flex-shrink-0 bg-slate-600"></span>
                    <div class="min-w-0"><div class="font-extrabold text-emerald-300 tracking-wide">3 · ACT <span id="ai-label-act" class="font-medium text-white/50">— perintah aktuator</span></div><div class="ai-detail text-white/75 leading-snug mt-0.5">-</div></div>
                </div>
                <div id="ai-decision-block" class="hidden pt-2 border-t border-white/10 space-y-1.5"></div>
            </div>
        </div>

        <!-- FLOATING KARANTINA 3B DECISION BANNER (MUNCUL SAAT ADA KARGO SUSPECT) -->
        <div id="quarantine-decision-banner" class="hidden absolute bottom-[112px] md:bottom-24 left-1/2 -translate-x-1/2 z-30 w-[540px] max-w-[calc(100vw-20px)] max-h-[38dvh] md:max-h-none overflow-y-auto rounded-2xl bg-slate-950/95 backdrop-blur-xl border-2 border-rose-500/80 shadow-[0_12px_40px_rgba(225,29,72,0.45)] p-3 sm:p-3.5 text-white">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-xl bg-rose-500/25 border border-rose-400/60 text-rose-300 flex items-center justify-center flex-shrink-0 animate-pulse">
                        <i class="fa-solid fa-shield-exclamation text-xs"></i>
                    </span>
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <span class="text-[10px] font-black uppercase tracking-wider text-rose-300">KARANTINA 3B · KEPUTUSAN AVSEC</span>
                        <span id="qdb-badge" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-rose-500/30 text-rose-100 border border-rose-400/40">SUSPECT</span>
                    </div>
                </div>
                <button type="button" id="qdb-btn-minimize" onclick="toggleBottomBannerMinimize('quarantine')" class="w-6 h-6 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center text-[10px] cursor-pointer flex-shrink-0 transition-colors" title="Minimalkan panel">
                    <i id="qdb-min-icon" class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div id="qdb-body" class="mt-1.5">
                <div id="qdb-title" class="text-xs font-extrabold text-white truncate">Kargo ditahan — tidak layak muat sebelum pemeriksaan</div>
                <div id="qdb-sub" class="text-[10px] text-rose-200/80 truncate">Pilih kembalikan barang ke truk pengirim atau rilis sekunder jika aman.</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-2.5">
                    <button type="button" id="qdb-btn-return" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-extrabold text-xs shadow-lg shadow-rose-900/40 transition-all cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-truck-arrow-right"></i>
                        <span>Tolak &amp; Kembalikan Barang</span>
                    </button>
                    <button type="button" id="qdb-btn-release" class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg shadow-emerald-900/30 transition-all cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-user-shield"></i>
                        <span>Rilis Sekunder (CLEARED)</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- FLOATING OVERLOAD / TAHAP 5-6 DECISION BANNER (MUNCUL SAAT KARGO KELEBIHAN MUATAN / TIDAK LAYAK DI SMART SCALE / ULD) -->
        <div id="overload-decision-banner" class="hidden absolute bottom-[112px] md:bottom-24 left-1/2 -translate-x-1/2 z-30 w-[560px] max-w-[calc(100vw-20px)] max-h-[38dvh] md:max-h-none overflow-y-auto rounded-2xl bg-slate-950/95 backdrop-blur-xl border-2 border-amber-500/85 shadow-[0_12px_40px_rgba(245,158,11,0.45)] p-3 sm:p-3.5 text-white">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-xl bg-amber-500/25 border border-amber-400/60 text-amber-300 flex items-center justify-center flex-shrink-0 animate-pulse">
                        <i class="fa-solid fa-weight-scale text-xs"></i>
                    </span>
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <span class="text-[10px] font-black uppercase tracking-wider text-amber-300">TAHAP 6 · OVERLOAD ULD / TIDAK LAYAK MUAT</span>
                        <span id="odb-badge" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-rose-500/30 text-rose-100 border border-rose-400/40">OVERLOAD</span>
                    </div>
                </div>
                <button type="button" id="odb-btn-minimize" onclick="toggleBottomBannerMinimize('overload')" class="w-6 h-6 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center text-[10px] cursor-pointer flex-shrink-0 transition-colors" title="Minimalkan panel">
                    <i id="odb-min-icon" class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div id="odb-body" class="mt-1.5">
                <div id="odb-title" class="text-xs font-extrabold text-white truncate">Kargo melebihi kapasitas ULD — tidak layak dimuat</div>
                <div id="odb-sub" class="text-[10px] text-amber-100/85 truncate">Klik tombol untuk memobilisasi pengembalian melalui Ruang Karantina 3B → Truk Bay 04.</div>
                <div class="mt-2.5">
                    <button type="button" id="odb-btn-return" class="w-full px-3.5 py-2 rounded-xl bg-gradient-to-r from-rose-600 to-orange-600 hover:from-rose-500 hover:to-orange-500 text-white font-extrabold text-xs shadow-lg shadow-rose-900/40 transition-all cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-truck-arrow-right"></i>
                        <span>Tolak Overload (Thp 6) &amp; Kembalikan via Karantina 3B → Truk Bay 04</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- FLOATING REPLAY KARGO GAGAL BANNER (KHUSUS RETURNED_TO_TRUCK REPLAY) -->
        <div id="replay-return-banner" class="hidden absolute bottom-[112px] md:bottom-24 left-1/2 -translate-x-1/2 z-30 w-[590px] max-w-[calc(100vw-20px)] max-h-[38dvh] md:max-h-none overflow-y-auto rounded-2xl bg-slate-950/95 backdrop-blur-xl border-2 border-orange-500/85 shadow-[0_12px_40px_rgba(234,88,12,0.45)] p-3 sm:p-3.5 text-white">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-xl bg-orange-500/25 border border-orange-400/60 text-orange-300 flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-film text-xs"></i>
                    </span>
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <span class="text-[10px] font-black uppercase tracking-wider text-orange-300 truncate">SIMULASI LIVE KHUSUS KARGO GAGAL</span>
                        <span id="rrb-badge" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-orange-500/30 text-orange-100 border border-orange-400/50">REPLAY TAHAP 4</span>
                    </div>
                </div>
                <div class="flex items-center gap-1 flex-shrink-0">
                    <button type="button" id="rrb-btn-minimize" onclick="toggleBottomBannerMinimize('replay')" class="w-6 h-6 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center text-[10px] cursor-pointer transition-colors" title="Minimalkan panel">
                        <i id="rrb-min-icon" class="fa-solid fa-chevron-down"></i>
                    </button>
                    <button type="button" id="rrb-btn-close" class="w-6 h-6 rounded-lg bg-white/10 hover:bg-white/20 text-white/70 hover:text-white flex items-center justify-center text-xs cursor-pointer flex-shrink-0" title="Tutup banner">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
            <div id="rrb-body" class="mt-1.5">
                <div id="rrb-title" class="text-xs font-extrabold text-white truncate">-</div>
                <div id="rrb-sub" class="text-[10px] text-orange-100/85 truncate">-</div>
                <div class="flex flex-wrap items-center gap-2 mt-2.5">
                    <button type="button" id="rrb-btn-jump" class="flex-1 px-3 py-2 rounded-xl bg-gradient-to-r from-orange-600 to-rose-600 hover:from-orange-500 hover:to-rose-500 text-white font-extrabold text-xs shadow-lg shadow-orange-950/50 transition-all cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-forward-fast"></i>
                        <span>Lompat ke Adegan Retur Bay 04</span>
                    </button>
                    <button type="button" id="rrb-btn-restart" class="px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold text-xs border border-white/15 transition-all cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-rotate-left text-amber-300"></i>
                        <span>Putar Ulang dari Awal</span>
                    </button>
                    <button type="button" onclick="window.close()" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs border border-white/10 transition-all cursor-pointer" title="Kembali ke Simulasi 7-Tahap">
                        <span>Tutup Tab</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- FLOATING MILESTONE BANNER TOAST -->
        <div id="milestone-banner" class="hud-chip !px-6 !py-3 bg-gradient-to-r from-blue-950 via-slate-900 to-blue-950 border-2 border-sky-400 shadow-2xl flex items-center gap-3">
            <div id="milestone-icon" class="w-8 h-8 rounded-full bg-blue-500/20 text-sky-300 flex items-center justify-center text-sm font-black border border-sky-400">
                <i class="fa-solid fa-bell"></i>
            </div>
            <div>
                <div id="milestone-title" class="text-xs font-black text-white">CHECKPOINT TERCAPAI</div>
                <div id="milestone-desc" class="text-[11px] text-blue-200">Keterangan checkpoint tampil di sini.</div>
            </div>
        </div>

        <!-- BOTTOM HUD STACK (Di HP tersusun vertikal bebas tabrakan; di Desktop kiri-kanan bawah) -->
        <div id="live-bottom-hud-stack" class="absolute bottom-2 inset-x-2 z-20 flex flex-col gap-1.5 pointer-events-none md:contents">

            <!-- BOTTOM RIGHT TELEMETRY READOUT (Di HP muncul tepat di atas Playback Bar) -->
            <div class="order-1 md:order-none md:absolute md:bottom-4 md:right-4 z-20 flex items-center pointer-events-none">
                <div class="hud-chip w-full md:w-auto grid grid-cols-3 sm:grid-cols-5 gap-x-1.5 gap-y-1 !px-2 !py-1.5 md:flex md:items-center md:gap-3.5 md:!px-3.5 md:!py-2 text-[10px] md:text-xs bg-slate-900/95 border border-blue-500/40 shadow-[0_8px_32px_rgba(0,0,0,0.65)] backdrop-blur-xl">
                    <div class="px-0.5 md:px-1 text-center min-w-0">
                        <span class="text-[7px] sm:text-[8.5px] text-sky-300 block font-black uppercase tracking-wider truncate">RFID AIDC</span>
                        <span id="telemetry-rfid" class="font-black text-emerald-400 font-mono text-[9px] sm:text-xs block truncate">STANDBY</span>
                    </div>
                    <div class="h-6 w-px bg-blue-500/30 hidden md:block"></div>
                    <div class="px-0.5 md:px-1 text-center min-w-0">
                        <span class="text-[7px] sm:text-[8.5px] text-sky-300 block font-black uppercase tracking-wider truncate">AVSEC X-RAY</span>
                        <span id="telemetry-xray" class="font-black text-emerald-400 font-mono text-[9px] sm:text-xs block truncate">CLEARED</span>
                    </div>
                    <div class="h-6 w-px bg-blue-500/30 hidden md:block"></div>
                    <div class="px-0.5 md:px-1 text-center min-w-0">
                        <span class="text-[7px] sm:text-[8.5px] text-sky-300 block font-black uppercase tracking-wider truncate">SCALE 15T</span>
                        <span id="telemetry-scale" class="font-black text-amber-300 font-mono text-[9px] sm:text-xs block truncate">0 kg</span>
                    </div>
                    <div class="h-6 w-px bg-blue-500/30 hidden md:block"></div>
                    <div class="px-0.5 md:px-1 text-center min-w-0">
                        <span class="text-[7px] sm:text-[8.5px] text-sky-300 block font-black uppercase tracking-wider truncate">ELEVASI</span>
                        <span id="telemetry-elevator" class="font-black text-sky-400 font-mono text-[9px] sm:text-xs block truncate">0.55 m</span>
                    </div>
                    <div class="h-6 w-px bg-blue-500/30 hidden md:block"></div>
                    <div class="col-span-2 sm:col-span-1 px-0.5 md:px-1 text-center min-w-0">
                        <span class="text-[7px] sm:text-[8.5px] text-sky-300 block font-black uppercase tracking-wider truncate">PALKA</span>
                        <span id="telemetry-door" class="font-black text-slate-300 font-mono text-[9px] sm:text-xs block truncate whitespace-nowrap">CLOSED</span>
                    </div>
                </div>
            </div>

            <!-- FLOATING TIMELINE SCRUBBER & PLAYBACK CONTROLLER -->
            <div class="order-2 md:order-none pointer-events-auto md:absolute md:bottom-4 md:left-4 z-20 flex items-center gap-1.5 sm:gap-2 p-1.5 sm:p-2 rounded-xl sm:rounded-2xl bg-slate-900/95 backdrop-blur-md border border-blue-500/35 shadow-2xl w-full md:w-auto md:max-w-lg">
                <button onclick="togglePauseSimulation()" id="scrub-play-btn" class="w-8 h-8 flex-shrink-0 rounded-xl bg-gradient-to-r from-[#1E4E79] to-[#A1D0F7] hover:from-[#A1D0F7] hover:to-[#1E4E79] text-white flex items-center justify-center text-xs shadow-md shadow-blue-900/40 hover:scale-105 active:scale-95 transition-all cursor-pointer" title="Play / Pause Simulasi">
                    <i class="fa-solid fa-play text-[11px]" id="scrub-play-icon"></i>
                </button>
                <button onclick="resetLiveSimulation()" class="w-8 h-8 flex-shrink-0 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs transition-colors cursor-pointer" title="Reset / Ulangi Simulasi">
                    <i class="fa-solid fa-rotate-left text-[11px] text-amber-300"></i>
                </button>
                <div class="flex-1 min-w-[90px] sm:min-w-[170px] flex flex-col justify-center gap-1">
                    <div class="flex items-center justify-between text-[9px] sm:text-[9.5px] font-mono">
                        <span id="scrub-stage-label" class="text-sky-300 font-sans font-bold truncate">Tahap 1: Inbound Truk</span>
                        <span id="scrub-pct-label" class="text-amber-300 font-bold ml-1.5 flex-shrink-0">0%</span>
                    </div>
                    <div class="relative w-full h-2 bg-slate-800 rounded-full cursor-pointer overflow-hidden border border-white/10" onclick="onTimelineScrubClick(event, this)" title="Klik untuk melompat alur proses">
                        <div id="timeline-progress-fill" class="h-full bg-gradient-to-r from-blue-500 via-sky-400 to-amber-400 rounded-full transition-all duration-150" style="width: 0%;"></div>
                    </div>
                </div>
                <div class="flex items-center gap-1 flex-shrink-0">
                    <button onclick="jumpToProcessStep(Math.max(1, (simPhase || 1) - 1))" class="w-7 h-7 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs transition-colors cursor-pointer" title="Tahap Sebelumnya">
                        <i class="fa-solid fa-step-backward text-[10px]"></i>
                    </button>
                    <button onclick="jumpToProcessStep(Math.min(6, (simPhase || 0) + 1))" class="w-7 h-7 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs transition-colors cursor-pointer" title="Tahap Selanjutnya">
                        <i class="fa-solid fa-step-forward text-[10px]"></i>
                    </button>
                </div>
                <div class="flex items-center bg-white/10 rounded-lg p-0.5 border border-white/10 ml-0.5 flex-shrink-0">
                    <button type="button" onclick="setSpeed(0.5)" id="scrub-spd-05" class="hidden sm:inline-block px-1.5 py-0.5 rounded text-[9px] font-extrabold text-white/70 hover:text-white" title="0.5x Mode Detail">0.5x</button>
                    <button type="button" onclick="setSpeed(1)" id="scrub-spd-1" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-[#1E4E79] text-white shadow" title="1x Realistis">1x</button>
                    <button type="button" onclick="setSpeed(2)" id="scrub-spd-2" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold text-white/70 hover:text-white" title="2x Cepat">2x</button>
                    <button type="button" onclick="setSpeed(4)" id="scrub-spd-4" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold text-white/70 hover:text-white" title="4x Kilat">4x</button>
                </div>
            </div>

        </div><!-- end #live-bottom-hud-stack -->

    </div>

</div>

<!-- Three.js Libraries -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>

<script>
// ─────────────────────────────────────────────────────────────────────────────
// AUDIO SYNTHESIZER ENGINE (Web Audio API — Zero Dependencies)
// ─────────────────────────────────────────────────────────────────────────────
let audioCtx = null;
let isAudioEnabled = true;

function initAudio() {
    if (!audioCtx) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        audioCtx = new AudioContext();
    }
    if (audioCtx.state === 'suspended') {
        audioCtx.resume();
    }
}

function playSound(type) {
    if (!isAudioEnabled) return;
    try {
        initAudio();
        const now = audioCtx.currentTime;

        if (type === 'beep') {
            // Scanner RFID Beep
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1860, now);
            gain.gain.setValueAtTime(0.14, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.14);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(now);
            osc.stop(now + 0.14);
        } else if (type === 'pass') {
            // Success / Clear Chime (Double bell)
            [1046.5, 1318.5].forEach((freq, idx) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, now + idx * 0.1);
                gain.gain.setValueAtTime(0.18, now + idx * 0.1);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.1 + 0.35);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.1);
                osc.stop(now + idx * 0.1 + 0.35);
            });
        } else if (type === 'alert') {
            // Warning / Hazard Siren
            [620, 880, 620, 880].forEach((freq, idx) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sawtooth';
                osc.frequency.setValueAtTime(freq, now + idx * 0.12);
                gain.gain.setValueAtTime(0.18, now + idx * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.01, now + idx * 0.12 + 0.11);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.12);
                osc.stop(now + idx * 0.12 + 0.11);
            });
        } else if (type === 'hydraulic') {
            // Low hum of hydraulic lift
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(80, now);
            osc.frequency.linearRampToValueAtTime(140, now + 1.2);
            gain.gain.setValueAtTime(0.14, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 1.2);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(now);
            osc.stop(now + 1.2);
        } else if (type === 'takeoff') {
            // Jet spool-up & departure chime
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'triangle';
            osc.frequency.setValueAtTime(110, now);
            osc.frequency.exponentialRampToValueAtTime(440, now + 1.8);
            gain.gain.setValueAtTime(0.18, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 2.0);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(now);
            osc.stop(now + 2.0);
        }
    } catch (e) {
        console.warn('Audio FX note:', e);
    }
}

function toggleAudio() {
    isAudioEnabled = !isAudioEnabled;
    const btn = document.getElementById('btn-audio');
    if (isAudioEnabled) {
        btn.innerHTML = '<i class="fa-solid fa-volume-high text-sky-300"></i>';
        playSound('beep');
    } else {
        btn.innerHTML = '<i class="fa-solid fa-volume-xmark text-slate-400"></i>';
    }
}

function toggleSidebar() {
    const sb = document.getElementById('sidebar-panel');
    const icon = document.getElementById('sidebar-toggle-icon');
    sb.classList.toggle('collapsed');
    if (sb.classList.contains('collapsed')) {
        icon.className = 'fa-solid fa-chevron-right';
    } else {
        icon.className = 'fa-solid fa-chevron-left';
    }
    setTimeout(() => {
        camera.aspect = container.clientWidth / container.clientHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(container.clientWidth, container.clientHeight);
    }, 360);
}

function toggleFullscreen3D() {
    const vp = document.getElementById('viewport-container');
    if (!document.fullscreenElement) {
        if (vp.requestFullscreen) {
            vp.requestFullscreen();
        } else if (vp.webkitRequestFullscreen) {
            vp.webkitRequestFullscreen();
        }
    } else {
        if (document.exitFullscreen) {
            document.exitFullscreen();
        }
    }
}
document.addEventListener('fullscreenchange', () => {
    const btn = document.getElementById('btn-fullscreen-toggle');
    if (btn) {
        if (document.fullscreenElement) {
            btn.innerHTML = '<i class="fa-solid fa-compress text-xs"></i>';
            btn.title = "Keluar dari Layar Penuh";
        } else {
            btn.innerHTML = '<i class="fa-solid fa-expand text-xs"></i>';
            btn.title = "Layar Penuh (Fullscreen 3D)";
        }
    }
    setTimeout(() => {
        camera.aspect = container.clientWidth / container.clientHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(container.clientWidth, container.clientHeight);
    }, 150);
});

// ─────────────────────────────────────────────────────────────────────────────
// STATE & PRESETS KENDALI SIMULASI
// ─────────────────────────────────────────────────────────────────────────────
let simSpeed = 1.0;
let isSimPaused = false;
let simActive = false;
let simPhase = 0; // 0=idle, 1=truck, 2=rfid, 3=xray, 4=branch, 5=scale, 6=loading
let simProgress = 0;
let simCameraMode = 'follow';

const activeCargoData = {
    cargoId: <?= json_encode(($initialCargo['id'] ?? '') !== 'CRG-DEMO' ? ($initialCargo['id'] ?? '') : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    name: <?= json_encode($initialCargo['description'] ?? 'Vaksin & Peralatan Medis Biofarma', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    commodity: <?= json_encode($initialCargo['commodity_type'] ?? 'PHARMA', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    qty: <?= (int)($initialCargo['quantity'] ?? 48) ?>,
    weight: <?= (float)($initialCargo['declared_weight_kg'] ?? 350.0) ?>,
    maxWeight: 1588.0,
    xrayResult: <?= json_encode($initialCargo['xray_result'] ?? 'CLEARED', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    truckPlate: <?= json_encode($initialCargo['truck_plate'] ?? 'B 9482 KXA', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    driver: <?= json_encode($initialCargo['driver_name'] ?? 'Suryadi Pratama', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    dockSlot: <?= json_encode($initialCargo['dock_slot'] ?? 'DOCK-02', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    awb: <?= json_encode($initialCargo['awb_number'] ?? '126-88492019', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
};

// ─────────────────────────────────────────────────────────────────────────────
// AI AGENT AVSEC (LangGraph.js via api/cargo_input.php): Perceive → Think → Act
// Keputusan CLEARED/SUSPECT diambil oleh agen; hasilnya mengendalikan diverter arm,
// sirine merah, dan status kargo di terowongan X-Ray (Tahap 3).
// ─────────────────────────────────────────────────────────────────────────────
let pendingAgent = null;        // hasil keputusan agen AVSEC dari server
let agentFailed = false;        // true bila layanan/API gagal
let agentRevealed = false;      // keputusan sudah diterapkan ke 3D
let agentPanelStarted = false;
let agentWaitStart = 0;
let agentThinkShown = false;
let agentRunId = 0;             // mencegah respons lama menimpa run baru

// State AI Agent Loadmaster (Tahap 5 Smart Scale & Tahap 6 ULD Weight & Balance)
let pendingLoadmaster = null;
let loadmasterFailed = false;
let loadmasterStarted = false;
let loadmasterRevealed = false;
let loadmasterWaitStart = 0;
let loadmasterThinkShown = false;
let liveActualWeightKg = null;

function agentEsc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function resetAgentState() {
    agentRunId++;
    pendingAgent = null;
    agentFailed = false;
    agentRevealed = false;
    agentPanelStarted = false;
    agentThinkShown = false;
    agentWaitStart = 0;

    pendingLoadmaster = null;
    loadmasterFailed = false;
    loadmasterStarted = false;
    loadmasterRevealed = false;
    loadmasterWaitStart = 0;
    loadmasterThinkShown = false;
    liveActualWeightKg = null;

    const p = document.getElementById('ai-agent-panel');
    if (p) p.classList.add('hidden');
}

function setAgentStep(key, state, detailHtml) {
    const row = document.getElementById('ai-step-' + key);
    if (!row) return;
    const cls = { idle: 'bg-slate-600', active: 'bg-amber-400 animate-pulse', done: 'bg-emerald-400', alert: 'bg-rose-500' };
    row.querySelector('.ai-dot').className = 'ai-dot w-2.5 h-2.5 rounded-full mt-1 flex-shrink-0 ' + (cls[state] || cls.idle);
    if (detailHtml !== undefined) row.querySelector('.ai-detail').innerHTML = detailHtml;
}

function setAgentPanelTheme(mode) {
    const panel = document.getElementById('ai-agent-panel');
    const hdr = document.getElementById('ai-agent-header');
    const icon = document.getElementById('ai-agent-icon');
    const title = document.getElementById('ai-agent-title');
    const sub = document.getElementById('ai-agent-subtitle');
    const lp = document.getElementById('ai-label-perceive');
    const lt = document.getElementById('ai-label-think');
    const la = document.getElementById('ai-label-act');
    const widthCls = aiAgentMinimized ? 'md:w-[260px]' : 'md:w-[345px]';
    if (mode === 'loadmaster') {
        if (panel) panel.className = `absolute bottom-[112px] left-2 right-2 md:bottom-auto md:top-[122px] md:left-4 md:right-auto z-20 ${widthCls} max-w-[calc(100vw-16px)] max-h-[36dvh] md:max-h-[calc(100%-192px)] overflow-y-auto rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-sky-400/45 shadow-2xl text-white`;
        if (hdr) hdr.className = 'flex items-center justify-between gap-2 px-3.5 py-2 border-b border-white/10 bg-gradient-to-r from-blue-900/75 to-slate-900/60 sticky top-0 z-10';
        if (icon) icon.className = 'w-6 h-6 rounded-lg bg-blue-500/25 border border-sky-300/40 flex items-center justify-center text-blue-200 text-xs';
        if (title) title.textContent = 'AI AGENT LOADMASTER';
        if (sub) sub.textContent = 'Smart Scale & Balance · IATA Res. 600b ±5%';
        if (lp) lp.textContent = '— baca e-AWB & IoT Scale';
        if (lt) lt.textContent = '— uji ±5%, HEA & ULD';
        if (la) la.textContent = '— kunci CoG / CCA';
    } else {
        if (panel) panel.className = `absolute bottom-[112px] left-2 right-2 md:bottom-auto md:top-[122px] md:left-4 md:right-auto z-20 ${widthCls} max-w-[calc(100vw-16px)] max-h-[36dvh] md:max-h-[calc(100%-192px)] overflow-y-auto rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-violet-400/40 shadow-2xl text-white`;
        if (hdr) hdr.className = 'flex items-center justify-between gap-2 px-3.5 py-2 border-b border-white/10 bg-gradient-to-r from-violet-900/70 to-slate-900/60 sticky top-0 z-10';
        if (icon) icon.className = 'w-6 h-6 rounded-lg bg-violet-500/25 border border-violet-300/40 flex items-center justify-center text-violet-200 text-xs';
        if (title) title.textContent = 'AI AGENT AVSEC';
        if (sub) sub.textContent = 'Petugas keamanan otonom · ICAO Annex 17';
        if (lp) lp.textContent = '— baca manifes & X-Ray';
        if (lt) lt.textContent = '— cocokkan DGR / ICAO';
        if (la) la.textContent = '— perintah aktuator';
    }
}

function startAgentPanel() {
    agentPanelStarted = true;
    agentWaitStart = Date.now();
    setAgentPanelTheme('avsec');
    const p = document.getElementById('ai-agent-panel');
    if (p) p.classList.remove('hidden');
    const dec = document.getElementById('ai-decision-block');
    if (dec) { dec.classList.add('hidden'); dec.innerHTML = ''; }
    const eb = document.getElementById('ai-engine-badge');
    if (eb) { eb.textContent = 'LangGraph'; eb.className = 'px-1.5 py-0.5 rounded text-[8px] font-extrabold bg-violet-500/25 text-violet-100 border border-violet-300/30'; }
    setAgentStep('perceive', 'active', `Memindai manifes <b>"${agentEsc(activeCargoData.name)}"</b> dan citra dual-view X-Ray…`);
    setAgentStep('think', 'idle', 'Menunggu data persepsi…');
    setAgentStep('act', 'idle', 'Menunggu keputusan…');
    addSimLog('🤖 [AI AGENT] Agen AVSEC otonom aktif: membaca manifes & citra X-Ray.');
}

function startLoadmasterAgentPanel() {
    loadmasterStarted = true;
    loadmasterWaitStart = Date.now();
    setAgentPanelTheme('loadmaster');
    const dec = document.getElementById('ai-decision-block');
    if (dec) { dec.classList.add('hidden'); dec.innerHTML = ''; }
    const eb = document.getElementById('ai-engine-badge');
    if (eb) { eb.textContent = 'LangGraph'; eb.className = 'px-1.5 py-0.5 rounded text-[8px] font-extrabold bg-blue-500/25 text-blue-100 border border-sky-300/30'; }

    const declared = Number(activeCargoData.weight || 350);
    // Simulasi pembacaan fisik sensor Load Cell IoT (deviasi normal +1.8% s/d +3.2% bila tidak melebihi batas)
    if (!liveActualWeightKg) {
        liveActualWeightKg = declared >= 100
            ? Math.round((declared * 1.024) * 10) / 10
            : Math.round((declared + 0.8) * 10) / 10;
    }

    setAgentStep('perceive', 'active', `Membaca e-AWB <b>${declared} kg</b> &amp; telemetri IoT Smart Scale 15T…`);
    setAgentStep('think', 'idle', 'Menunggu stabilisasi sensor Load Cell…');
    setAgentStep('act', 'idle', 'Menunggu keputusan Loadmaster…');
    addSimLog(`🤖 [AI LOADMASTER] Agen Loadmaster aktif: membandingkan e-AWB (${declared} kg) vs Smart Floor Scale IoT.`);

    const runId = agentRunId;
    fetch('api/loadmaster_agent.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            cargo_id: activeCargoData.cargoId || 'CRG-DEMO',
            actual_weight_kg: liveActualWeightKg,
            stage: 5,
            cargo: {
                cargo_id: activeCargoData.cargoId || 'CRG-DEMO',
                awb: activeCargoData.awb || '126-DEMO',
                description: activeCargoData.name,
                commodity_type: activeCargoData.commodity || 'GENERAL_CARGO',
                quantity: activeCargoData.qty || 1,
                declared_weight_kg: declared
            },
            uld: {
                uld_code: 'AKE-12345-GA',
                uld_type: 'AKE',
                tare_weight_kg: 75,
                max_weight_kg: activeCargoData.maxWeight || 1588,
                compartment: 'AFT-LOWER-1'
            }
        })
    })
    .then(r => r.json())
    .then(res => {
        if (runId !== agentRunId) return;
        if (res.success && res.agent) pendingLoadmaster = res.agent;
        else loadmasterFailed = true;
    })
    .catch(() => { if (runId === agentRunId) loadmasterFailed = true; });
}

function agentTickWeighing() {
    if (!loadmasterStarted) startLoadmasterAgentPanel();
    if (loadmasterRevealed) return;

    if (!loadmasterThinkShown && simProgress > 0.35) {
        loadmasterThinkShown = true;
        const m = pendingLoadmaster?.perception?.manifest || { declared_weight_kg: activeCargoData.weight, quantity: activeCargoData.qty };
        const st = pendingLoadmaster?.perception?.scale_telemetry || { actual_weight_kg: liveActualWeightKg || activeCargoData.weight };
        setAgentStep('perceive', 'done',
            `e-AWB: <b>${agentEsc(m.declared_weight_kg)} kg</b> (${agentEsc(m.quantity)} koli).<br>IoT Load Cell: <b>${agentEsc(st.actual_weight_kg)} kg</b> + Tare ULD 75 kg.`);
        setAgentStep('think', 'active', 'Mengevaluasi toleransi IATA &plusmn;5%, tag HEA, &amp; batas ULD AKE 1.588 kg…');
    }

    if (simProgress >= 0.72) {
        const timedOut = loadmasterWaitStart && (Date.now() - loadmasterWaitStart) > 8000;
        if (pendingLoadmaster || loadmasterFailed || timedOut) {
            applyLoadmasterDecision();
        }
    }
}

function applyLoadmasterDecision() {
    if (loadmasterRevealed) return;
    loadmasterRevealed = true;
    const a = pendingLoadmaster;
    if (!a) {
        setAgentStep('think', 'done', 'Mode lokal: menghitung deviasi toleransi IATA &amp; batas ULD.');
        setAgentStep('act', 'done', 'Bobot aktual dikunci ke sistem Weight &amp; Balance.');
        return;
    }
    const isOver = a.decision === 'OVERLOAD_REJECTED' || !!a.uld_overload;
    const isCca = a.decision === 'CCA_AMENDMENT' || !!a.cca_required;

    const bullets = (a.reasoning || []).slice(0, 3).map(r => `<li>${agentEsc(r)}</li>`).join('');
    setAgentStep('think', isOver ? 'alert' : 'done', `<ul class="list-disc pl-3.5 space-y-0.5">${bullets}</ul>`);

    const acts = (a.actions || []).map(x => `<li><span class="font-mono text-[9.5px] text-blue-200">${agentEsc(x.device)}</span> → <b>${agentEsc(x.command)}</b>${x.target ? ' · ' + agentEsc(x.target) : ''}</li>`).join('');
    setAgentStep('act', isOver ? 'alert' : 'done', `<ul class="list-none space-y-0.5">${acts}</ul>`);

    const eb = document.getElementById('ai-engine-badge');
    if (eb) {
        const llmTxt = a.llm && a.llm.used ? ` + ${agentEsc(a.llm.model)}` : '';
        eb.textContent = a.engine === 'langgraph-js' ? ('LangGraph' + llmTxt) : 'Fallback';
        eb.className = 'px-1.5 py-0.5 rounded text-[8px] font-extrabold border ' + (a.engine === 'langgraph-js'
            ? 'bg-blue-500/25 text-blue-100 border-sky-300/30'
            : 'bg-amber-500/25 text-amber-100 border-amber-300/40');
    }

    const risk = Math.round((a.risk_score || 0) * 100);
    const conf = Math.round((a.confidence || 0) * 100);
    const refs = (a.regulation_refs || []).slice(0, 2).map(r => `<div class="text-[9.5px] text-white/55 leading-snug">• ${agentEsc(r)}</div>`).join('');
    const dec = document.getElementById('ai-decision-block');
    if (dec) {
        dec.classList.remove('hidden');
        dec.innerHTML = `
            <div class="rounded-xl px-3 py-2 border ${isOver ? 'bg-rose-500/15 border-rose-400/50' : (isCca ? 'bg-amber-500/15 border-amber-400/50' : 'bg-emerald-500/15 border-emerald-400/50')}">
                <div class="text-[11px] font-black leading-snug ${isOver ? 'text-rose-300' : (isCca ? 'text-amber-300' : 'text-emerald-300')}">${agentEsc(a.headline)}</div>
                ${a.is_hea ? '<div class="mt-1 inline-block px-1.5 py-0.5 rounded bg-purple-600 text-white text-[9px] font-extrabold">HEA HEAVY CARGO (&ge;150KG)</div>' : ''}
            </div>
            <div>
                <div class="flex justify-between text-[9.5px] text-white/70 mb-0.5"><span>Skor risiko muatan</span><span class="font-mono font-bold ${isOver ? 'text-rose-300' : 'text-emerald-300'}">${risk}%</span></div>
                <div class="h-1.5 rounded-full bg-slate-700 overflow-hidden"><div class="h-full ${isOver ? 'bg-rose-500' : 'bg-sky-400'}" style="width:${risk}%"></div></div>
                <div class="flex justify-between text-[9.5px] text-white/70 mt-1"><span>Keyakinan agen · CoG ${agentEsc(String(a.cg_mac ?? 28.4))}% MAC</span><span class="font-mono font-bold text-sky-300">${conf}%</span></div>
            </div>
            <div>${refs}</div>`;
    }

    addSimLog(`🤖 [AI LOADMASTER] ${a.headline}`, isOver);
    (a.actions || []).forEach(x => addSimLog(`⚙️ [ACT] ${x.device} → ${x.command}${x.target ? ' (' + x.target + ')' : ''}: ${x.description}`, isOver));
}

// Dipanggil tiap frame pada Fase 3 (kargo di terowongan X-Ray).
function agentTickXray() {
    if (!agentPanelStarted) startAgentPanel();
    if (agentRevealed) return;

    if (!agentThinkShown && simProgress > 0.18) {
        agentThinkShown = true;
        if (pendingAgent) {
            const s = pendingAgent.perception?.xray?.summary || {};
            const m = pendingAgent.perception?.manifest || {};
            setAgentStep('perceive', 'done',
                `Manifes: <b>${agentEsc(m.description)}</b> (${agentEsc(m.commodity_type)}).<br>X-Ray: ${agentEsc(s.object_count ?? '-')} objek · Z-eff rata-rata ${agentEsc(s.mean_z_eff ?? '-')} · densitas maks ${agentEsc(s.max_density_gcm3 ?? '-')} g/cm³.`);
        } else {
            setAgentStep('perceive', 'done', 'Data manifes & citra X-Ray terbaca.');
        }
        setAgentStep('think', 'active', 'Mencocokkan dengan basis aturan IATA DGR &amp; ICAO Annex 17…');
    }

    if (simProgress >= 0.5) {
        const timedOut = agentWaitStart && (Date.now() - agentWaitStart) > 15000;
        if (pendingAgent || agentFailed || timedOut) {
            applyAgentDecision();
        } else {
            simProgress = 0.5; // tahan kargo di tengah terowongan sampai agen memutuskan
        }
    }
}

function applyAgentDecisionVisuals(decision) {
    activeCargoData.xrayResult = decision;
    const beaconMat = getActiveXrBeaconMat();
    if (decision === 'SUSPECT') {
        cBox1.material = MAT.cardboardBoxSuspect;
        cTag.material.color.setHex(0xEF4444);
        if (beaconMat) beaconMat.color.setHex(0xEF4444);
        redAlarmStrobe.intensity = 6.0; // sirine merah dinyalakan oleh agen
        playSound('alert');
    } else {
        cBox1.material = MAT.cardboardBox;
        cTag.material.color.setHex(0x0CA1AF);
        if (beaconMat) beaconMat.color.setHex(0x10B981);
    }
}

function applyAgentDecision() {
    if (agentRevealed) return;
    agentRevealed = true;
    if (!agentPanelStarted) startAgentPanel();
    const a = pendingAgent;

    if (!a) {
        const d = activeCargoData.xrayResult === 'SUSPECT' ? 'SUSPECT' : 'CLEARED';
        setAgentStep('perceive', 'done', 'Layanan AI Agent tidak dapat dihubungi.');
        setAgentStep('think', 'alert', `Mode lokal: memakai skenario simulasi (<b>${d}</b>).`);
        setAgentStep('act', d === 'SUSPECT' ? 'alert' : 'done', 'Aktuator dikendalikan oleh logika simulasi lokal.');
        addSimLog('⚠️ [AI AGENT] Layanan agen tidak tersedia — memakai skenario lokal.', d === 'SUSPECT');
        applyAgentDecisionVisuals(d);
        setXrayChoice(d);
        return;
    }

    const isSus = a.decision === 'SUSPECT';
    const s = a.perception?.xray?.summary || {};
    const m = a.perception?.manifest || {};
    setAgentStep('perceive', 'done',
        `Manifes: <b>${agentEsc(m.description)}</b> (${agentEsc(m.commodity_type)}).<br>X-Ray: ${agentEsc(s.object_count ?? '-')} objek · Z-eff rata-rata ${agentEsc(s.mean_z_eff ?? '-')} · densitas maks ${agentEsc(s.max_density_gcm3 ?? '-')} g/cm³.`);

    const bullets = (a.reasoning || []).slice(0, 4).map(r => `<li>${agentEsc(r)}</li>`).join('');
    setAgentStep('think', isSus ? 'alert' : 'done', `<ul class="list-disc pl-3.5 space-y-0.5">${bullets}</ul>`);

    const acts = (a.actions || []).map(x => `<li><span class="font-mono text-[9.5px] text-violet-200">${agentEsc(x.device)}</span> → <b>${agentEsc(x.command)}</b>${x.target ? ' · ' + agentEsc(x.target) : ''}</li>`).join('');
    setAgentStep('act', isSus ? 'alert' : 'done', `<ul class="list-none space-y-0.5">${acts}</ul>`);

    const eb = document.getElementById('ai-engine-badge');
    if (eb) {
        const llmTxt = a.llm && a.llm.used ? ` + ${agentEsc(a.llm.model)}` : '';
        eb.textContent = a.engine === 'langgraph-js' ? ('LangGraph' + llmTxt) : 'Fallback';
        eb.className = 'px-1.5 py-0.5 rounded text-[8px] font-extrabold border ' + (a.engine === 'langgraph-js'
            ? 'bg-violet-500/25 text-violet-100 border-violet-300/30'
            : 'bg-amber-500/25 text-amber-100 border-amber-300/40');
    }

    const risk = Math.round((a.risk_score || 0) * 100);
    const conf = Math.round((a.confidence || 0) * 100);
    const refs = (a.regulation_refs || []).slice(0, 2).map(r => `<div class="text-[9.5px] text-white/55 leading-snug">• ${agentEsc(r)}</div>`).join('');
    const dec = document.getElementById('ai-decision-block');
    if (dec) {
        dec.classList.remove('hidden');
        dec.innerHTML = `
            <div class="rounded-xl px-3 py-2 border ${isSus ? 'bg-rose-500/15 border-rose-400/50' : 'bg-emerald-500/15 border-emerald-400/50'}">
                <div class="text-[11px] font-black leading-snug ${isSus ? 'text-rose-300' : 'text-emerald-300'}">${agentEsc(a.headline)}</div>
                ${a.mismatch ? '<div class="mt-1 inline-block px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-extrabold">KETIDAKSESUAIAN DEKLARASI</div>' : ''}
            </div>
            <div>
                <div class="flex justify-between text-[9.5px] text-white/70 mb-0.5"><span>Skor risiko</span><span class="font-mono font-bold ${isSus ? 'text-rose-300' : 'text-emerald-300'}">${risk}%</span></div>
                <div class="h-1.5 rounded-full bg-slate-700 overflow-hidden"><div class="h-full ${isSus ? 'bg-rose-500' : 'bg-emerald-400'}" style="width:${risk}%"></div></div>
                <div class="flex justify-between text-[9.5px] text-white/70 mt-1"><span>Keyakinan agen</span><span class="font-mono font-bold text-sky-300">${conf}%</span></div>
            </div>
            ${a.human_review_required ? '<div class="text-[9.5px] text-amber-200"><i class="fa-solid fa-user-shield mr-1"></i>Menunggu pemeriksaan sekunder supervisor AVSEC (human-in-the-loop).</div>' : ''}
            <div>${refs}</div>`;
    }

    addSimLog(`🤖 [AI AGENT] ${a.headline}`, isSus);
    (a.actions || []).forEach(x => addSimLog(`⚙️ [ACT] ${x.device} → ${x.command}${x.target ? ' (' + x.target + ')' : ''}: ${x.description}`, isSus && x.command !== 'OFF'));

    applyAgentDecisionVisuals(a.decision);
    setXrayChoice(a.decision);
}

function onSelectDbCargo(selectEl) {
    if (!selectEl || !selectEl.value) return;
    try {
        const item = JSON.parse(selectEl.value);
        activeCargoData.cargoId = item.id || '';
        activeCargoData.name = item.description || '';
        activeCargoData.commodity = item.commodity_type || 'GENERAL_CARGO';
        activeCargoData.qty = item.quantity || 40;
        activeCargoData.weight = item.declared_weight_kg || 350;
        activeCargoData.truckPlate = item.truck_plate || 'B 9482 KXA';
        activeCargoData.driver = item.driver_name || 'Suryadi Pratama';
        activeCargoData.awb = item.awb_number || '126-88492019';
        liveActualWeightKg = null;
        setXrayChoice(item.xray_result === 'SUSPECT' ? 'SUSPECT' : 'CLEARED');
        addSimLog(`📥 [LOAD DB] Memuat data kargo ${item.awb_number}: "${item.description}" (${item.declared_weight_kg} kg).`);
    } catch(e) { console.error(e); }
}

function setXrayChoice(choice) {
    activeCargoData.xrayResult = choice;
    const tileC = document.getElementById('tile-cleared');
    const tileS = document.getElementById('tile-suspect');
    if (tileC && tileS) {
        if (choice === 'CLEARED') {
            tileC.className = 'radio-tile selected-cleared';
            tileS.className = 'radio-tile';
        } else {
            tileC.className = 'radio-tile';
            tileS.className = 'radio-tile selected-suspect';
        }
    }
    const telem = document.getElementById('telemetry-xray');
    if (telem) {
        telem.textContent = choice;
        telem.className = choice === 'CLEARED' ? 'font-black text-emerald-400 font-mono text-xs' : 'font-black text-rose-400 font-mono text-xs';
    }
}

function loadScenarioPreset(type) {
    activeCargoData.cargoId = '';
    liveActualWeightKg = null;
    if (type === 'normal') {
        activeCargoData.name = 'Garmen & Tekstil Ekspor Premium';
        activeCargoData.commodity = 'GENERAL_CARGO';
        activeCargoData.qty = 60;
        activeCargoData.weight = 350;
        activeCargoData.maxWeight = 1588;
        activeCargoData.truckPlate = 'B 9102 SXZ';
        activeCargoData.driver = 'Budi Santoso';
        setXrayChoice('CLEARED');
        addSimLog('⚡ [PRESET] Dimuat: Skenario 1 - Barang Aman, lolos hingga Boeing 777F.');
    } else if (type === 'suspect') {
        activeCargoData.name = 'Baterai Lithium & Aerosol Kimia DG';
        activeCargoData.commodity = 'DANGEROUS_GOODS';
        activeCargoData.qty = 24;
        activeCargoData.weight = 480;
        activeCargoData.maxWeight = 1588;
        activeCargoData.truckPlate = 'B 9941 DGX';
        activeCargoData.driver = 'Hendrawan';
        setXrayChoice('SUSPECT');
        addSimLog('⚡ [PRESET] Dimuat: Skenario 2 - Barang Berbahaya (DG) → Masuk Karantina.');
    } else if (type === 'overweight') {
        activeCargoData.name = 'Suku Cadang Kompresor Turbin Berat';
        activeCargoData.commodity = 'GENERAL_CARGO';
        activeCargoData.qty = 8;
        activeCargoData.weight = 2200;
        activeCargoData.maxWeight = 1588;
        activeCargoData.truckPlate = 'B 9044 HVY';
        activeCargoData.driver = 'Agus Suprayogi';
        setXrayChoice('CLEARED');
        addSimLog('⚡ [PRESET] Dimuat: Skenario 3 - Kelebihan Beban (2,200 kg) → Ditolak di Timbangan.');
    }
}

function setSpeed(spd) {
    simSpeed = spd;
    const speedItems = [
        { id: 'scrub-spd-05', val: 0.5 }, { id: 'scrub-spd-1', val: 1 }, { id: 'scrub-spd-2', val: 2 }, { id: 'scrub-spd-4', val: 4 }
    ];
    speedItems.forEach(item => {
        const el = document.getElementById(item.id);
        if (!el) return;
        const isMatch = Math.abs(item.val - spd) < 0.05;
        el.className = isMatch 
            ? 'px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-[#1E4E79] text-white shadow'
            : 'px-1.5 py-0.5 rounded text-[9px] font-extrabold text-white/70 hover:text-white';
    });
    addSimLog(`⏩ Kecepatan simulasi: ${spd}x.`);
}

function togglePauseSimulation() {
    if (!simActive && simPhase === 0) {
        startLiveSimulation();
        return;
    }
    isSimPaused = !isSimPaused;
    const playIcon = document.getElementById('scrub-play-icon');
    if (playIcon) {
        playIcon.className = isSimPaused ? 'fa-solid fa-play text-[11px]' : 'fa-solid fa-pause text-[11px]';
    }
    const btnText = document.getElementById('btn-pause-text');
    if (btnText) btnText.textContent = isSimPaused ? 'Lanjut' : 'Pause';
    const btnPause = document.getElementById('btn-pause');
    if (btnPause) {
        btnPause.innerHTML = isSimPaused 
            ? '<i class="fa-solid fa-play text-[10px] text-emerald-400"></i> <span>Lanjut</span>' 
            : '<i class="fa-solid fa-pause text-[10px]"></i> <span>Pause</span>';
    }
    addSimLog(isSimPaused ? '⏸️ Simulasi di-pause.' : '▶️ Simulasi dilanjutkan.');
    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
}

function toggleLiveQueueCollapse() {
    const body = document.getElementById('live-queue-body');
    const chev = document.getElementById('live-queue-chevron');
    if (!body) return;
    const isHidden = body.classList.toggle('hidden');
    if (chev) chev.className = isHidden ? 'fa-solid fa-chevron-down' : 'fa-solid fa-chevron-up';
}

let aiAgentMinimized = true;
function toggleAiAgentMinimize() {
    aiAgentMinimized = !aiAgentMinimized;
    const panel = document.getElementById('ai-agent-panel');
    const body = document.getElementById('ai-agent-body');
    const icon = document.getElementById('ai-agent-min-icon');
    const btn = document.getElementById('ai-agent-min-btn');
    if (body) body.classList.toggle('hidden', aiAgentMinimized);
    if (panel) {
        panel.classList.toggle('md:w-[345px]', !aiAgentMinimized);
        panel.classList.toggle('md:w-[260px]', aiAgentMinimized);
    }
    if (icon) icon.className = aiAgentMinimized ? 'fa-solid fa-chevron-down' : 'fa-solid fa-chevron-up';
    if (btn) btn.title = aiAgentMinimized ? 'Perbesar panel AI' : 'Minimalkan panel AI';
}

const BOTTOM_BANNER_CFG = {
    replay:     { bannerId: 'replay-return-banner',       bodyId: 'rrb-body', iconId: 'rrb-min-icon', btnId: 'rrb-btn-minimize', fullWidthClass: 'w-[590px]', minimized: false },
    quarantine: { bannerId: 'quarantine-decision-banner', bodyId: 'qdb-body', iconId: 'qdb-min-icon', btnId: 'qdb-btn-minimize', fullWidthClass: 'w-[540px]', minimized: false },
    overload:   { bannerId: 'overload-decision-banner',   bodyId: 'odb-body', iconId: 'odb-min-icon', btnId: 'odb-btn-minimize', fullWidthClass: 'w-[560px]', minimized: false }
};

function toggleBottomBannerMinimize(key) {
    const cfg = BOTTOM_BANNER_CFG[key];
    if (!cfg) return;
    cfg.minimized = !cfg.minimized;
    const banner = document.getElementById(cfg.bannerId);
    const body = document.getElementById(cfg.bodyId);
    const icon = document.getElementById(cfg.iconId);
    const btn = document.getElementById(cfg.btnId);
    if (body) body.classList.toggle('hidden', cfg.minimized);
    if (banner) {
        banner.classList.toggle(cfg.fullWidthClass, !cfg.minimized);
        banner.classList.toggle('p-3.5', !cfg.minimized);
        banner.classList.toggle('bottom-[112px]', !cfg.minimized);
        banner.classList.toggle('md:bottom-24', !cfg.minimized);
        banner.classList.toggle('!w-auto', cfg.minimized);
        banner.classList.toggle('!px-3.5', cfg.minimized);
        banner.classList.toggle('!py-2', cfg.minimized);
        banner.classList.toggle('!bottom-[112px]', cfg.minimized);
        banner.classList.toggle('md:!bottom-16', cfg.minimized);
    }
    if (icon) icon.className = cfg.minimized ? 'fa-solid fa-chevron-up' : 'fa-solid fa-chevron-down';
    if (btn) btn.title = cfg.minimized ? 'Perbesar panel' : 'Minimalkan panel';
}

function toggleReplayBannerMinimize() {
    toggleBottomBannerMinimize('replay');
}

function addSimLog(msg, isAlert = false) {
    const time = new Date().toTimeString().split(' ')[0];
    const html = `<span class="text-sky-400/80">[${time}]</span> ${msg}`;
    const feed = document.getElementById('sim-log-feed');
    if (feed) {
        const el = document.createElement('div');
        el.className = isAlert ? 'text-rose-400 font-bold' : 'text-slate-300';
        el.innerHTML = html;
        feed.appendChild(el);
        feed.scrollTop = feed.scrollHeight;
    }
    const mini = document.getElementById('hud-mini-log-feed');
    if (mini) {
        const mel = document.createElement('div');
        mel.className = (isAlert ? 'text-rose-300 font-bold ' : 'text-slate-200 ') + 'leading-snug';
        mel.innerHTML = html;
        mini.appendChild(mel);
        while (mini.children.length > 25) mini.removeChild(mini.firstChild);
        mini.scrollTop = mini.scrollHeight;
    }
}

function clearSimLogs() {
    const feed = document.getElementById('sim-log-feed');
    if (feed) feed.innerHTML = '';
}

function showMilestone(title, desc, iconClass = 'fa-bell', isAlert = false) {
    const banner = document.getElementById('milestone-banner');
    if (!banner) return;
    const tEl = document.getElementById('milestone-title');
    const dEl = document.getElementById('milestone-desc');
    const iEl = document.getElementById('milestone-icon');
    if (tEl) tEl.textContent = title;
    if (dEl) dEl.textContent = desc;
    if (iEl) iEl.innerHTML = `<i class="fa-solid ${iconClass}"></i>`;
    
    if (isAlert) {
        banner.style.borderColor = '#EF4444';
        if (iEl) iEl.style.color = '#EF4444';
        playSound('alert');
    } else {
        banner.style.borderColor = '#1E4E79';
        if (iEl) iEl.style.color = '#BAE9F4';
        playSound('pass');
    }

    banner.classList.add('show');
    clearTimeout(banner._hideTimer);
    banner._hideTimer = setTimeout(() => {
        banner.classList.remove('show');
    }, 4500);
}

function updateStepperUI(currentStep, alertStep = null) {
    for (let i = 1; i <= 6; i++) {
        const item = document.getElementById('step-ui-' + i);
        const pill = document.getElementById('spill-' + i);
        if (item) {
            const statusSpan = item.querySelector('.step-status');
            item.classList.remove('active-step', 'done-step', 'alert-step');
            if (alertStep === i) {
                item.classList.add('alert-step');
                if (statusSpan) {
                    statusSpan.textContent = 'ALERT/HOLD';
                    statusSpan.className = 'step-status text-[9px] text-rose-400 font-mono font-bold animate-pulse';
                }
            } else if (i < currentStep) {
                item.classList.add('done-step');
                if (statusSpan) {
                    statusSpan.textContent = 'DONE';
                    statusSpan.className = 'step-status text-[9px] text-emerald-400 font-mono font-bold';
                }
            } else if (i === currentStep) {
                item.classList.add('active-step');
                if (statusSpan) {
                    statusSpan.textContent = 'ACTIVE';
                    statusSpan.className = 'step-status text-[9px] text-sky-300 font-mono font-bold';
                }
            } else {
                if (statusSpan) {
                    statusSpan.textContent = 'PENDING';
                    statusSpan.className = 'step-status text-[9px] text-white/40 font-mono';
                }
            }
        }
        if (pill) {
            pill.classList.remove('active');
            if (alertStep === i || i === currentStep) {
                pill.classList.add('active');
            }
        }
    }
    const pct = Math.min(100, Math.round(((currentStep - 1) / 5) * 100));
    const pctEl = document.getElementById('sim-progress-pct');
    if (pctEl) pctEl.textContent = pct + '%';
}

// ─────────────────────────────────────────────────────────────────────────────
// 3D SCENE SETUP (THREE.JS)
// ─────────────────────────────────────────────────────────────────────────────
const container = document.getElementById('viewport-container');
const canvas = document.getElementById('three-canvas');

const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
renderer.setSize(container.clientWidth, container.clientHeight);
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;

if ('outputColorSpace' in renderer && typeof THREE.SRGBColorSpace !== 'undefined') {
    renderer.outputColorSpace = THREE.SRGBColorSpace;
} else if ('outputEncoding' in renderer && typeof THREE.sRGBEncoding !== 'undefined') {
    renderer.outputEncoding = THREE.sRGBEncoding;
}
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.15;

const scene = new THREE.Scene();
scene.background = new THREE.Color(0x9FD3EC);
scene.fog = new THREE.FogExp2(0xBAE6FD, 0.00018);

const camera = new THREE.PerspectiveCamera(45, container.clientWidth / container.clientHeight, 0.5, 3200);
camera.position.set(-38, 32, -45);

const controls = new THREE.OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
controls.dampingFactor = 0.06;
controls.screenSpacePanning = true; // Izinkan pan bebas 2D (kiri, kanan, atas, bawah) ke segala arah
controls.maxPolarAngle = Math.PI * 0.492; // Memungkinkan rotasi vertikal penuh dari atas hingga mendekati horizon
controls.minPolarAngle = 0.01; // Memungkinkan pandangan vertikal 90 derajat lurus ke bawah (bird-eye)
controls.minDistance = 2.0; // Zoom dekat untuk inspeksi kargo dan sensor
controls.maxDistance = 680; // Zoom jauh untuk melihat seluruh kawasan bandara secara utuh tanpa menembus kubah langit
controls.rotateSpeed = 0.85; // Kecepatan putar mouse yang presisi dan halus
controls.panSpeed = 0.95; // Kecepatan geser/pan mouse yang responsif
controls.zoomSpeed = 1.15; // Kecepatan zoom mouse wheel yang nyaman
controls.target.set(12, 3, -2);

// Deteksi Interaksi Mouse User — Berikan kendali bebas 100% tanpa hambatan
let isUserInteracting = false;
let isCamTransitioning = false;

controls.addEventListener('start', () => {
    isUserInteracting = true;
    isCamTransitioning = false;
    if (simCameraMode === 'follow') {
        simCameraMode = 'free';
        if (typeof setCameraViewUI === 'function') setCameraViewUI('free');
    }
});

controls.addEventListener('end', () => {
    isUserInteracting = false;
});

// Keyboard Navigation Support (Pan dengan tombol panah keyboard)
controls.listenToKeyEvents(window);
controls.keyPanSpeed = 16.0;

// Switch Mode Drag Mouse (Putar 360° vs Geser / Pan)
let currentMouseDragMode = 'rotate'; // 'rotate' | 'pan'

function setMouseDragMode(mode) {
    currentMouseDragMode = mode;
    const bRot = document.getElementById('btn-mode-rotate');
    const bPan = document.getElementById('btn-mode-pan');
    if (mode === 'pan') {
        controls.mouseButtons.LEFT = THREE.MOUSE.PAN;
        controls.mouseButtons.RIGHT = THREE.MOUSE.ROTATE;
        if (bPan) {
            bPan.className = 'px-2 py-1 rounded text-[10px] font-bold bg-[#1E4E79] text-white shadow flex items-center gap-1 transition-all cursor-pointer';
        }
        if (bRot) {
            bRot.className = 'px-2 py-1 rounded text-[10px] font-bold text-slate-300 hover:text-white flex items-center gap-1 transition-all cursor-pointer';
        }
        canvas.style.cursor = 'move';
    } else {
        controls.mouseButtons.LEFT = THREE.MOUSE.ROTATE;
        controls.mouseButtons.RIGHT = THREE.MOUSE.PAN;
        if (bRot) {
            bRot.className = 'px-2 py-1 rounded text-[10px] font-bold bg-[#1E4E79] text-white shadow flex items-center gap-1 transition-all cursor-pointer';
        }
        if (bPan) {
            bPan.className = 'px-2 py-1 rounded text-[10px] font-bold text-slate-300 hover:text-white flex items-center gap-1 transition-all cursor-pointer';
        }
        canvas.style.cursor = 'grab';
    }
}

// Navigasi Kamera Presisi (Pan & Zoom dengan On-Screen Controller)
function panCamera(dx, dz) {
    camera.updateMatrixWorld();
    const right = new THREE.Vector3(camera.matrixWorld.elements[0], 0, camera.matrixWorld.elements[2]).normalize();
    const forward = new THREE.Vector3(-camera.matrixWorld.elements[8], 0, -camera.matrixWorld.elements[10]).normalize();

    const delta = new THREE.Vector3()
        .addScaledVector(right, dx)
        .addScaledVector(forward, dz);

    camera.position.add(delta);
    controls.target.add(delta);
    controls.update();

    isCamTransitioning = false;
    if (simCameraMode === 'follow') {
        simCameraMode = 'free';
        if (typeof setCameraViewUI === 'function') setCameraViewUI('free');
    }
}

function zoomCamera(amount) {
    const offset = new THREE.Vector3().subVectors(controls.target, camera.position);
    const dist = offset.length();
    if (dist > 3.0 || amount < 0) {
        const step = Math.min(amount, dist - 2.5);
        const dir = offset.clone().normalize();
        camera.position.addScaledVector(dir, step);
        controls.update();
    }
    isCamTransitioning = false;
    if (simCameraMode === 'follow') {
        simCameraMode = 'free';
        if (typeof setCameraViewUI === 'function') setCameraViewUI('free');
    }
}

// Lighting — Balanced Atmospheric Contrast (No Overexposure)
const ambientLight = new THREE.AmbientLight(0xdce7f5, 0.85);
scene.add(ambientLight);

const skyHemi = new THREE.HemisphereLight(0x7DD3FC, 0x0F172A, 0.65);
scene.add(skyHemi);

const mainSun = new THREE.DirectionalLight(0xffffff, 1.45);
mainSun.position.set(40, 75, -20);
mainSun.castShadow = true;
mainSun.shadow.mapSize.width = 2048;
mainSun.shadow.mapSize.height = 2048;
mainSun.shadow.camera.near = 10;
mainSun.shadow.camera.far = 280;
mainSun.shadow.camera.left = -75;
mainSun.shadow.camera.right = 85;
mainSun.shadow.camera.top = 75;
mainSun.shadow.camera.bottom = -75;
mainSun.shadow.bias = -0.00005;
mainSun.shadow.normalBias = 0.04;
scene.add(mainSun);

const fillBlue = new THREE.DirectionalLight(0x0CA1AF, 0.45);
fillBlue.position.set(-50, 40, 50);
scene.add(fillBlue);

// Interior Terminal Hall Point Light (Warm/Cyan Skylight Glow)
const hallLight = new THREE.PointLight(0x38bdf8, 1.8, 85);
hallLight.position.set(0, 16, 0);
scene.add(hallLight);

// Strobe Lights
const redAlarmStrobe = new THREE.PointLight(0xEF4444, 0, 40);
redAlarmStrobe.position.set(22, 5.5, -12.0);
scene.add(redAlarmStrobe);

const xrayScanLight = new THREE.PointLight(0x06B6D4, 0, 20);
xrayScanLight.position.set(-5, 2.5, -19.0);
scene.add(xrayScanLight);

// Lampu Sorot Floodlight Menara Apron
const apronSpot = new THREE.SpotLight(0xFFFFFF, 2.8, 90, Math.PI / 4, 0.35);
apronSpot.position.set(40, 32, 35);
apronSpot.target.position.set(55, 3, 8);
scene.add(apronSpot, apronSpot.target);

// ─────────────────────────────────────────────────────────────────────────────
// TEKSTUR PROCEDURAL TINGKAT TINGGI (PROCEDURAL PBR-LIKE SURFACE TEXTURES)
// ─────────────────────────────────────────────────────────────────────────────
function createEpoxyGridTexture() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#E8ECEF';
    ctx.fillRect(0, 0, 512, 512);

    ctx.strokeStyle = '#CBD5E1';
    ctx.lineWidth = 2.5;
    for (let i = 0; i <= 512; i += 128) {
        ctx.beginPath(); ctx.moveTo(i, 0); ctx.lineTo(i, 512); ctx.stroke();
        ctx.beginPath(); ctx.moveTo(0, i); ctx.lineTo(512, i); ctx.stroke();
    }

    for (let i = 0; i < 450; i++) {
        const x = Math.random() * 512;
        const y = Math.random() * 512;
        ctx.fillStyle = Math.random() > 0.4 ? 'rgba(255, 255, 255, 0.4)' : 'rgba(100, 116, 139, 0.15)';
        ctx.fillRect(x, y, 1.5, 1.5);
    }

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(22, 16);
    return tex;
}

function createTarmacAsphaltTexture() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#1A2230';
    ctx.fillRect(0, 0, 512, 512);

    ctx.strokeStyle = '#0F1622';
    ctx.lineWidth = 3.5;
    ctx.strokeRect(2, 2, 254, 254);
    ctx.strokeRect(258, 2, 254, 254);
    ctx.strokeRect(2, 258, 254, 254);
    ctx.strokeRect(258, 258, 254, 254);

    for (let i = 0; i < 800; i++) {
        const x = Math.random() * 512;
        const y = Math.random() * 512;
        ctx.fillStyle = Math.random() > 0.5 ? 'rgba(255, 255, 255, 0.05)' : 'rgba(0, 0, 0, 0.22)';
        ctx.fillRect(x, y, 2, 2);
    }

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(28, 24);
    return tex;
}

function createFineAsphaltTexture() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#222A35';
    ctx.fillRect(0, 0, 512, 512);

    for (let i = 0; i < 2200; i++) {
        const x = Math.random() * 512;
        const y = Math.random() * 512;
        ctx.fillStyle = Math.random() > 0.5 ? 'rgba(255, 255, 255, 0.05)' : 'rgba(0, 0, 0, 0.22)';
        ctx.fillRect(x, y, 1.5, 1.5);
    }

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(16, 16);
    return tex;
}

function createCorrugatedWallTexture() {
    const c = document.createElement('canvas');
    c.width = 256;
    c.height = 256;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#E2E8F0';
    ctx.fillRect(0, 0, 256, 256);

    for (let y = 0; y < 256; y += 32) {
        ctx.fillStyle = 'rgba(71, 85, 105, 0.28)';
        ctx.fillRect(0, y, 256, 3);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.55)';
        ctx.fillRect(0, y + 3, 256, 2);
    }

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(6, 4);
    return tex;
}

function createAircraftLiveryTexture() {
    const c = document.createElement('canvas');
    c.width = 1024;
    c.height = 256;
    const ctx = c.getContext('2d');

    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, 1024, 256);

    ctx.fillStyle = '#0F2942';
    ctx.beginPath();
    ctx.moveTo(0, 155);
    ctx.lineTo(820, 155);
    ctx.quadraticCurveTo(920, 150, 1024, 80);
    ctx.lineTo(1024, 115);
    ctx.quadraticCurveTo(920, 180, 820, 180);
    ctx.lineTo(0, 180);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = '#1E4E79';
    ctx.beginPath();
    ctx.moveTo(0, 183);
    ctx.lineTo(820, 183);
    ctx.quadraticCurveTo(920, 183, 1024, 125);
    ctx.lineTo(1024, 145);
    ctx.quadraticCurveTo(920, 200, 820, 200);
    ctx.lineTo(0, 200);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = '#334155';
    ctx.fillRect(0, 228, 1024, 28);

    ctx.fillStyle = '#0F2942';
    ctx.font = '900 32px Barlow, sans-serif';
    ctx.textAlign = 'left';
    ctx.fillText('INJOURNEY', 280, 115);
    ctx.fillStyle = '#1E4E79';
    ctx.font = 'bold 24px Barlow, sans-serif';
    ctx.fillText('AIR CARGO', 475, 115);

    ctx.fillStyle = '#64748B';
    ctx.font = 'bold 16px monospace';
    ctx.fillText('BOEING 777-200LRF • PK-ACF', 280, 142);

    const fx = 180, fy = 100, fw = 36, fh = 22;
    ctx.fillStyle = '#DC2626';
    ctx.fillRect(fx, fy, fw, fh / 2);
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(fx, fy + fh / 2, fw, fh / 2);
    ctx.strokeStyle = '#94A3B8';
    ctx.lineWidth = 1;
    ctx.strokeRect(fx, fy, fw, fh);

    ctx.fillStyle = '#0F172A';
    ctx.beginPath();
    ctx.moveTo(60, 90);
    ctx.lineTo(140, 95);
    ctx.lineTo(135, 120);
    ctx.lineTo(55, 110);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = '#BAE9F4';
    for (let w = 0; w < 3; w++) {
        ctx.fillRect(70 + w * 22, 98, 18, 16);
    }

    ctx.strokeStyle = '#F59E0B';
    ctx.lineWidth = 3;
    ctx.strokeRect(400, 70, 90, 80);
    ctx.fillStyle = '#F59E0B';
    ctx.font = 'bold 10px monospace';
    ctx.fillText('MAIN CARGO DOOR', 402, 65);

    ctx.strokeStyle = '#64748B';
    ctx.lineWidth = 2;
    ctx.strokeRect(260, 165, 55, 45);
    ctx.strokeRect(700, 165, 60, 45);

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.ClampToEdgeWrapping;
    return tex;
}

function createTailFinTexture() {
    const c = document.createElement('canvas');
    c.width = 1024;
    c.height = 1024;
    const ctx = c.getContext('2d');

    // 1. Ultra-Deep Royal Aviation Midnight Navy Gradient
    const bgGrad = ctx.createLinearGradient(0, 0, 1024, 1024);
    bgGrad.addColorStop(0.0, '#041024');
    bgGrad.addColorStop(0.35, '#0A2540');
    bgGrad.addColorStop(0.70, '#061933');
    bgGrad.addColorStop(1.0, '#020A17');
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, 1024, 1024);

    // 2. High-Gloss Clear Coat Specular Sheen (Composite Aero Finish)
    const glossGrad = ctx.createLinearGradient(350, 0, 950, 800);
    glossGrad.addColorStop(0.0, 'rgba(255, 255, 255, 0.0)');
    glossGrad.addColorStop(0.42, 'rgba(255, 255, 255, 0.055)');
    glossGrad.addColorStop(0.50, 'rgba(255, 255, 255, 0.02)');
    glossGrad.addColorStop(0.65, 'rgba(255, 255, 255, 0.0)');
    ctx.fillStyle = glossGrad;
    ctx.fillRect(0, 0, 1024, 1024);

    // 3. Smooth Fuselage Spine Transition (Dorsal Fillet Soft Fade at Bottom-Left)
    const baseGrad = ctx.createRadialGradient(80, 990, 20, 220, 860, 400);
    baseGrad.addColorStop(0.0, 'rgba(248, 250, 252, 0.98)');
    baseGrad.addColorStop(0.40, 'rgba(248, 250, 252, 0.55)');
    baseGrad.addColorStop(0.80, 'rgba(10, 37, 64, 0.15)');
    baseGrad.addColorStop(1.0, 'rgba(10, 37, 64, 0.0)');
    ctx.fillStyle = baseGrad;
    ctx.fillRect(0, 580, 650, 444);

    // 4. Dynamic Streamline Speed Swooshes (Refined & Graceful, Following Fin Sweep)
    // Primary Ribbon: Signature InJourney Teal Gradient
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(380, 1024);
    ctx.bezierCurveTo(520, 850, 680, 620, 800, 380);
    ctx.bezierCurveTo(845, 300, 885, 250, 925, 220);
    ctx.lineTo(940, 250);
    ctx.bezierCurveTo(900, 290, 840, 380, 770, 560);
    ctx.bezierCurveTo(680, 790, 540, 940, 460, 1024);
    ctx.closePath();
    const tealGrad = ctx.createLinearGradient(400, 1000, 940, 220);
    tealGrad.addColorStop(0.0, '#1E4E79');
    tealGrad.addColorStop(0.5, '#1E4E79');
    tealGrad.addColorStop(1.0, '#0F2942');
    ctx.fillStyle = tealGrad;
    ctx.shadowColor = 'rgba(0, 123, 255, 0.40)';
    ctx.shadowBlur = 18;
    ctx.fill();
    ctx.restore();

    // Secondary Ribbon: Electric Cyan Accent Streamline
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(470, 1024);
    ctx.bezierCurveTo(590, 860, 725, 650, 840, 390);
    ctx.bezierCurveTo(875, 320, 910, 260, 945, 240);
    ctx.lineTo(955, 262);
    ctx.bezierCurveTo(920, 295, 875, 390, 810, 570);
    ctx.bezierCurveTo(735, 780, 610, 940, 530, 1024);
    ctx.closePath();
    const cyanGrad = ctx.createLinearGradient(480, 1000, 955, 240);
    cyanGrad.addColorStop(0.0, '#BAE9F4');
    cyanGrad.addColorStop(0.6, '#A1D0F7');
    cyanGrad.addColorStop(1.0, '#A1D0F7');
    ctx.fillStyle = cyanGrad;
    ctx.shadowColor = 'rgba(56, 189, 248, 0.50)';
    ctx.shadowBlur = 14;
    ctx.fill();
    ctx.restore();

    // Tertiary Accent: Ultra-thin Metallic Gold Pinstripe
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(535, 1024);
    ctx.bezierCurveTo(625, 930, 745, 770, 815, 570);
    ctx.bezierCurveTo(875, 410, 920, 310, 955, 265);
    ctx.strokeStyle = 'rgba(245, 158, 11, 0.85)';
    ctx.lineWidth = 3.0;
    ctx.stroke();
    ctx.restore();

    // 5. Perfectly Proportioned 3D Beveled Jewel InJourney Star Emblem (Refined Scale)
    // Sized elegantly to fit the fin with dignity (arm length 54px, diameter 108px)
    ctx.save();
    const cx = 745, cy = 340;
    const armLen = 54;
    const shoulder = 16;
    const coreR = 12;

    // Ambient Luminous Radial Glow
    const haloGrad = ctx.createRadialGradient(cx, cy, 4, cx, cy, 80);
    haloGrad.addColorStop(0.0, 'rgba(56, 189, 248, 0.45)');
    haloGrad.addColorStop(0.4, 'rgba(0, 123, 255, 0.20)');
    haloGrad.addColorStop(1.0, 'rgba(0, 123, 255, 0.0)');
    ctx.fillStyle = haloGrad;
    ctx.beginPath();
    ctx.arc(cx, cy, 80, 0, Math.PI * 2);
    ctx.fill();

    // Drop Shadow for 3D Bevel Depth
    ctx.shadowColor = 'rgba(0, 0, 0, 0.70)';
    ctx.shadowBlur = 14;
    ctx.shadowOffsetX = 3;
    ctx.shadowOffsetY = 4;

    // --- TOP ARM (Pure Aviation White / Pearl Silver Prism) ---
    ctx.beginPath();
    ctx.moveTo(cx, cy - coreR);
    ctx.lineTo(cx - shoulder, cy - coreR * 0.7);
    ctx.lineTo(cx, cy - armLen);
    ctx.closePath();
    ctx.fillStyle = '#CBD5E1';
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(cx, cy - coreR);
    ctx.lineTo(cx + shoulder, cy - coreR * 0.7);
    ctx.lineTo(cx, cy - armLen);
    ctx.closePath();
    ctx.fillStyle = '#FFFFFF';
    ctx.fill();

    // --- RIGHT ARM (Warm Indonesian Gold / Amber Prism) ---
    ctx.beginPath();
    ctx.moveTo(cx + coreR, cy);
    ctx.lineTo(cx + coreR * 0.7, cy - shoulder);
    ctx.lineTo(cx + armLen, cy);
    ctx.closePath();
    ctx.fillStyle = '#FBBF24';
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(cx + coreR, cy);
    ctx.lineTo(cx + coreR * 0.7, cy + shoulder);
    ctx.lineTo(cx + armLen, cy);
    ctx.closePath();
    ctx.fillStyle = '#D97706';
    ctx.fill();

    // --- BOTTOM ARM (Signature InJourney Teal Prism) ---
    ctx.beginPath();
    ctx.moveTo(cx, cy + coreR);
    ctx.lineTo(cx - shoulder, cy + coreR * 0.7);
    ctx.lineTo(cx, cy + armLen);
    ctx.closePath();
    ctx.fillStyle = '#1E4E79';
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(cx, cy + coreR);
    ctx.lineTo(cx + shoulder, cy + coreR * 0.7);
    ctx.lineTo(cx, cy + armLen);
    ctx.closePath();
    ctx.fillStyle = '#065F68';
    ctx.fill();

    // --- LEFT ARM (Electric Aero Sky Blue Prism) ---
    ctx.beginPath();
    ctx.moveTo(cx - coreR, cy);
    ctx.lineTo(cx - coreR * 0.7, cy - shoulder);
    ctx.lineTo(cx - armLen, cy);
    ctx.closePath();
    ctx.fillStyle = '#BAE9F4';
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(cx - coreR, cy);
    ctx.lineTo(cx - coreR * 0.7, cy + shoulder);
    ctx.lineTo(cx - armLen, cy);
    ctx.closePath();
    ctx.fillStyle = '#A1D0F7';
    ctx.fill();

    // --- CENTER CORE DIAMOND (Brilliant Crisp White) ---
    ctx.shadowBlur = 4;
    ctx.beginPath();
    ctx.moveTo(cx, cy - (coreR + 2));
    ctx.lineTo(cx + (coreR + 2), cy);
    ctx.lineTo(cx, cy + (coreR + 2));
    ctx.lineTo(cx - (coreR + 2), cy);
    ctx.closePath();
    ctx.fillStyle = '#FFFFFF';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.95)';
    ctx.lineWidth = 1;
    ctx.stroke();

    ctx.restore();

    // 6. Realistic Rudder Aero Hinge Seam Line & Trim Tabs
    ctx.strokeStyle = 'rgba(3, 10, 22, 0.9)';
    ctx.lineWidth = 3.5;
    ctx.beginPath();
    ctx.moveTo(905, 0);
    ctx.lineTo(918, 1024);
    ctx.stroke();

    ctx.strokeStyle = 'rgba(255, 255, 255, 0.12)';
    ctx.lineWidth = 1.5;
    ctx.strokeRect(925, 450, 28, 70);
    ctx.strokeRect(925, 620, 28, 70);

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.ClampToEdgeWrapping;
    tex.wrapT = THREE.ClampToEdgeWrapping;
    return tex;
}

function createAviationSkyDome() {
    const skyGeo = new THREE.SphereGeometry(1480, 36, 20);
    const c = document.createElement('canvas');
    c.width = 1024;
    c.height = 512;
    const ctx = c.getContext('2d');
    const grad = ctx.createLinearGradient(0, 0, 0, 512);
    grad.addColorStop(0.0, '#133C6B');
    grad.addColorStop(0.28, '#2B6EA3');
    grad.addColorStop(0.46, '#7CC5E6');
    grad.addColorStop(0.51, '#C5E9F8');
    grad.addColorStop(0.60, '#9AD0EA');
    grad.addColorStop(1.0, '#4F889F');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 1024, 512);

    // Awan tipis di langit siang hari yang natural (tanpa memotong horizon tanah)
    for (let i = 0; i < 42; i++) {
        const cx = Math.random() * 1024;
        const cy = 95 + Math.random() * 135;
        const rx = 28 + Math.random() * 64;
        const ry = 7 + Math.random() * 14;
        const cg = ctx.createRadialGradient(cx, cy, 1, cx, cy, rx);
        cg.addColorStop(0, 'rgba(255, 255, 255, 0.34)');
        cg.addColorStop(1, 'rgba(255, 255, 255, 0)');
        ctx.fillStyle = cg;
        ctx.beginPath();
        ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
        ctx.fill();
    }

    const skyTex = new THREE.CanvasTexture(c);
    const skyMat = new THREE.MeshBasicMaterial({ map: skyTex, side: THREE.BackSide, fog: false });
    const skyMesh = new THREE.Mesh(skyGeo, skyMat);
    return skyMesh;
}

function linearHex(hex) {
    const c = new THREE.Color(hex);
    if (typeof c.convertSRGBToLinear === 'function') c.convertSRGBToLinear();
    return c;
}

function createAirfieldGrassTexture() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 512;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#2E6A38';
    ctx.fillRect(0, 0, 512, 512);

    // Strip rumput terpangkas ala lapangan udara bandara (kontras natural)
    for (let i = 0; i < 16; i++) {
        ctx.fillStyle = (i % 2 === 0) ? 'rgba(62, 126, 70, 0.36)' : 'rgba(26, 68, 36, 0.34)';
        ctx.fillRect(i * 32, 0, 32, 512);
    }
    for (let i = 0; i < 2400; i++) {
        const x = Math.random() * 512;
        const y = Math.random() * 512;
        ctx.fillStyle = (i % 3 === 0) ? 'rgba(78, 146, 82, 0.28)' : 'rgba(18, 48, 26, 0.28)';
        ctx.fillRect(x, y, 3, 3);
    }
    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(44, 44);
    if ('encoding' in tex && typeof THREE.sRGBEncoding !== 'undefined') tex.encoding = THREE.sRGBEncoding;
    return tex;
}

scene.add(createAviationSkyDome());
const airfieldGrassTex = createAirfieldGrassTexture();

const epoxyTex = createEpoxyGridTexture();
const tarmacTex = createTarmacAsphaltTexture();
const fineAsphaltTex = createFineAsphaltTexture();
const wallTex = createCorrugatedWallTexture();
const planeLiveryTex = createAircraftLiveryTexture();
const tailFinTex = createTailFinTexture();

// ─────────────────────────────────────────────────────────────────────────────
// MATERIALS
// ─────────────────────────────────────────────────────────────────────────────
const MAT = {
    floorTerminal: new THREE.MeshStandardMaterial({ map: epoxyTex, color: 0xF8FAFC, roughness: 0.22, metalness: 0.18 }),
    floorTarmac: new THREE.MeshStandardMaterial({ map: tarmacTex, color: 0x334155, roughness: 0.85, metalness: 0.15 }),
    floorQuarantine: new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.45, metalness: 0.2 }),
    airfieldGrass: new THREE.MeshStandardMaterial({ map: airfieldGrassTex, color: linearHex(0x8CC489), roughness: 0.94, metalness: 0.02 }),
    asphaltRoad: new THREE.MeshStandardMaterial({ map: fineAsphaltTex, color: 0x283344, roughness: 0.82, metalness: 0.12 }),
    concreteCurb: new THREE.MeshStandardMaterial({ color: 0x94A3B8, roughness: 0.7, metalness: 0.15 }),
    sidewalkPaver: new THREE.MeshStandardMaterial({ color: 0xCBD5E1, roughness: 0.8, metalness: 0.1 }),
    concreteApron: new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.75, metalness: 0.15 }),
    wallBuilding: new THREE.MeshStandardMaterial({ map: wallTex, color: 0xE2E8F0, roughness: 0.55, metalness: 0.25 }),
    wallBasePlinth: new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8, metalness: 0.2 }),
    wallPanel: new THREE.MeshStandardMaterial({ map: wallTex, color: 0xF1F5F9, roughness: 0.5, metalness: 0.1 }),
    wallAccentTeal: new THREE.MeshStandardMaterial({ color: 0x0CA1AF, roughness: 0.3, metalness: 0.2 }),
    wallGlass: new THREE.MeshStandardMaterial({ color: 0xBAE6FD, transparent: true, opacity: 0.35, roughness: 0.1 }),
    curtainGlass: new THREE.MeshStandardMaterial({ color: 0x93C5FD, transparent: true, opacity: 0.32, roughness: 0.08, metalness: 0.1 }),
    roofTruss: new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.75, roughness: 0.35 }),
    safetyGreen: new THREE.MeshStandardMaterial({ color: 0x10B981, roughness: 0.45 }),
    hazardBlack: new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.5 }),
    safetyOrange: new THREE.MeshStandardMaterial({ color: 0xF97316, roughness: 0.4 }),
    metalSilver: new THREE.MeshStandardMaterial({ color: 0xD1D5DB, metalness: 0.85, roughness: 0.25 }),
    metalDark: new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.7, roughness: 0.4 }),
    yellowSafety: new THREE.MeshStandardMaterial({ color: 0xF59E0B, roughness: 0.5 }),
    redHazard: new THREE.MeshStandardMaterial({ color: 0xEF4444, roughness: 0.4 }),
    injourneyTeal: new THREE.MeshStandardMaterial({ color: 0x0CA1AF, metalness: 0.4, roughness: 0.3 }),
    conveyorRoller: new THREE.MeshStandardMaterial({ color: 0x94A3B8, metalness: 0.85, roughness: 0.3 }),
    palletWood: new THREE.MeshStandardMaterial({ color: 0xB45309, roughness: 0.9 }),
    cardboardBox: new THREE.MeshStandardMaterial({ color: 0xD97706, roughness: 0.8 }),
    cardboardBoxSuspect: new THREE.MeshStandardMaterial({ color: 0xDC2626, roughness: 0.5 }),
    uldAluminum: new THREE.MeshStandardMaterial({ color: 0xE2E8F0, metalness: 0.92, roughness: 0.2 }),
    uldCanvasBlue: new THREE.MeshStandardMaterial({ color: 0x1D4ED8, roughness: 0.7 }),
    truckCabBlue: new THREE.MeshStandardMaterial({ color: 0x0284C7, roughness: 0.25, metalness: 0.6 }),
    truckTire: new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.9 }),
    planeWhite: new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.25, metalness: 0.25, side: THREE.DoubleSide }),
    planeLivery: new THREE.MeshStandardMaterial({ map: planeLiveryTex, roughness: 0.25, metalness: 0.2, side: THREE.DoubleSide }),
    planeTailFin: new THREE.MeshStandardMaterial({ map: tailFinTex, roughness: 0.25, metalness: 0.2, side: THREE.DoubleSide }),
    planeNavy: new THREE.MeshStandardMaterial({ color: 0x0A2540, roughness: 0.35, metalness: 0.25, side: THREE.DoubleSide }),
    cockpitGlass: new THREE.MeshStandardMaterial({ color: 0x07111E, roughness: 0.08, metalness: 0.92 }),
    chromeIntake: new THREE.MeshStandardMaterial({ color: 0xE2E8F0, metalness: 0.95, roughness: 0.12 }),
    engineCore: new THREE.MeshStandardMaterial({ color: 0x1E293B, metalness: 0.8, roughness: 0.4 })
};

// Master Group for All Station Stencils & Architectural Signs
const signsGroup = new THREE.Group();
scene.add(signsGroup);

let visualLabelsVisible = true;
function toggleVisualLabels() {
    visualLabelsVisible = !visualLabelsVisible;
    signsGroup.visible = visualLabelsVisible;
    const btn = document.getElementById('btn-labels-toggle');
    if (btn) {
        if (visualLabelsVisible) {
            btn.classList.add('active');
            btn.classList.remove('opacity-50');
        } else {
            btn.classList.remove('active');
            btn.classList.add('opacity-50');
        }
    }
}

// 1. High-Precision Painted Floor Decal / Zone Stencil (Lies flat on floor, ZERO camera occlusion)
function makeFloorDecal(title, subtitle, width = 6, height = 3, strokeColor = '#FACC15', fillColor = 'rgba(11, 37, 69, 0.65)') {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 256;
    const ctx = c.getContext('2d');

    // Fill background pad
    ctx.fillStyle = fillColor;
    ctx.fillRect(4, 4, 504, 248);

    // Border
    ctx.strokeStyle = strokeColor;
    ctx.lineWidth = 6;
    ctx.strokeRect(6, 6, 500, 244);

    // Industrial Corner Chevrons
    ctx.fillStyle = strokeColor;
    const cw = 22, ch = 22;
    ctx.fillRect(6, 6, cw, 6); ctx.fillRect(6, 6, 6, ch);
    ctx.fillRect(506 - cw, 6, cw, 6); ctx.fillRect(500, 6, 6, ch);
    ctx.fillRect(6, 244, cw, 6); ctx.fillRect(6, 250 - ch, 6, ch);
    ctx.fillRect(506 - cw, 244, cw, 6); ctx.fillRect(500, 250 - ch, 6, ch);

    // Title
    ctx.fillStyle = strokeColor;
    ctx.font = '900 42px Barlow, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(title, 256, subtitle ? 96 : 128);

    // Subtitle
    if (subtitle) {
        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 24px Barlow, sans-serif';
        ctx.fillText(subtitle, 256, 168);
    }

    const tex = new THREE.CanvasTexture(c);
    const mat = new THREE.MeshBasicMaterial({
        map: tex,
        transparent: true,
        polygonOffset: true,
        polygonOffsetFactor: -1,
        polygonOffsetUnits: -1
    });
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, height), mat);
    mesh.rotation.x = -Math.PI / 2;
    mesh.position.y = 0.035;
    return mesh;
}

// 2. Physical 3D Signboard (Flush on walls, canopy fascia, or portal crossbeams)
function makeMountedSignboard(title, subtitle, width = 8, height = 1.4, accentColor = '#1E4E79') {
    const group = new THREE.Group();

    const backing = new THREE.Mesh(
        new THREE.BoxGeometry(width, height, 0.08),
        new THREE.MeshStandardMaterial({ color: 0x0B1528, metalness: 0.8, roughness: 0.3 })
    );

    const c = document.createElement('canvas');
    c.width = 1024;
    c.height = 256;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#060D1A';
    ctx.fillRect(0, 0, 1024, 256);

    ctx.strokeStyle = accentColor;
    ctx.lineWidth = 10;
    ctx.strokeRect(8, 8, 1008, 240);

    ctx.fillStyle = accentColor;
    ctx.font = '900 64px Barlow, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(title, 512, 105);

    if (subtitle) {
        ctx.fillStyle = '#E2E8F0';
        ctx.font = 'bold 36px Barlow, sans-serif';
        ctx.fillText(subtitle, 512, 185);
    }

    const tex = new THREE.CanvasTexture(c);
    const faceMat = new THREE.MeshBasicMaterial({ map: tex });
    const face = new THREE.Mesh(new THREE.PlaneGeometry(width * 0.98, height * 0.94), faceMat);
    face.position.z = 0.045;

    group.add(backing, face);
    return group;
}

// 3. Overhead Hanging Aisle Sign (Hung from steel roof trusses with cables)
function makeHangingAisleSign(zoneName, desc, width = 4.2, height = 1.2, color = '#BAE9F4') {
    const group = new THREE.Group();

    [-width * 0.38, width * 0.38].forEach(cx => {
        const cable = new THREE.Mesh(
            new THREE.CylinderGeometry(0.015, 0.015, 1.4, 6),
            MAT.metalDark
        );
        cable.position.set(cx, 0.7, 0);
        group.add(cable);
    });

    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 160;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#091326';
    ctx.fillRect(0, 0, 512, 160);
    ctx.strokeStyle = color;
    ctx.lineWidth = 8;
    ctx.strokeRect(6, 6, 500, 148);

    ctx.fillStyle = color;
    ctx.font = '900 48px Barlow, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(zoneName, 256, 68);

    ctx.fillStyle = '#F8FAFC';
    ctx.font = 'bold 24px Barlow, sans-serif';
    ctx.fillText(desc, 256, 122);

    const tex = new THREE.CanvasTexture(c);
    const signGeo = new THREE.BoxGeometry(width, height, 0.06);
    const signMat = new THREE.MeshStandardMaterial({
        map: tex,
        color: 0xFFFFFF,
        roughness: 0.3,
        metalness: 0.4
    });
    const signBoard = new THREE.Mesh(signGeo, signMat);
    group.add(signBoard);

    return group;
}

// 4. Compact Moving Cargo Tracking Badge (Small & Non-Intrusive)
function makeLabelSprite(text, subtext, color = '#1E4E79') {
    const c = document.createElement('canvas');
    c.width = 384;
    c.height = 110;
    const ctx = c.getContext('2d');

    ctx.fillStyle = 'rgba(6, 13, 26, 0.90)';
    ctx.strokeStyle = color;
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.roundRect(4, 4, 376, 102, 12);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = color;
    ctx.font = 'bold 22px Barlow, sans-serif';
    ctx.fillText(text, 18, 40);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 26px monospace';
    ctx.fillText(subtext, 18, 82);

    const tex = new THREE.CanvasTexture(c);
    const spriteMat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false });
    const sprite = new THREE.Sprite(spriteMat);
    sprite.scale.set(3.2, 0.9, 1);
    return sprite;
}

// 5. Painted Tarmac Text
function makeTarmacText(text, width = 6, height = 3, color = '#FACC15') {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 256;
    const ctx = c.getContext('2d');
    ctx.clearRect(0, 0, 512, 256);
    ctx.fillStyle = color;
    ctx.font = '900 70px Barlow, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, 256, 128);

    const tex = new THREE.CanvasTexture(c);
    const mat = new THREE.MeshBasicMaterial({ map: tex, transparent: true, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 });
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, height), mat);
    mesh.rotation.x = -Math.PI / 2;
    mesh.position.y = 0.025;
    return mesh;
}

// ─────────────────────────────────────────────────────────────────────────────
// ARSITEKTUR LENGKAP TERMINAL KARGO (FULL AIRPORT CARGO TERMINAL LAYOUT)
// ─────────────────────────────────────────────────────────────────────────────
const layoutGroup = new THREE.Group();
scene.add(layoutGroup);

const dockGroup = new THREE.Group();
scene.add(dockGroup);

const rfidGroup = new THREE.Group();
scene.add(rfidGroup);

const xrayGroup = new THREE.Group();
scene.add(xrayGroup);

const storageGroup = new THREE.Group();
scene.add(storageGroup);

const scaleGroup = new THREE.Group();
scene.add(scaleGroup);

const airsideGroup = new THREE.Group();
scene.add(airsideGroup);

const conveyorGroup = new THREE.Group();
scene.add(conveyorGroup);

function bindInteractive(mesh, stationKey) {
    if (mesh) mesh.userData = { stationKey, isInteractive: true };
}

// Global animation arrays for warehouse fans, workers, forklifts, reach trucks & tugs
const hvlsFans = [];
const ambientWorkers = [];
const ambientVehicles = [];
const ambientMarshalWands = [];

// ─────────────────────────────────────────────────────────────────────────────
// 1. LANTAI INDUSTRI & TARMAC APRON (INDUSTRIAL FLOORS & MARKINGS)
// ─────────────────────────────────────────────────────────────────────────────
function createAsphaltArrowMesh(x, z, rotY = 0) {
    const c = document.createElement('canvas');
    c.width = 256;
    c.height = 512;
    const ctx = c.getContext('2d');
    ctx.clearRect(0, 0, 256, 512);

    ctx.fillStyle = '#FFFFFF';
    ctx.beginPath();
    ctx.moveTo(128, 40);
    ctx.lineTo(220, 220);
    ctx.lineTo(160, 220);
    ctx.lineTo(160, 460);
    ctx.lineTo(96, 460);
    ctx.lineTo(96, 220);
    ctx.lineTo(36, 220);
    ctx.closePath();
    ctx.fill();

    const tex = new THREE.CanvasTexture(c);
    const mat = new THREE.MeshBasicMaterial({
        map: tex,
        transparent: true,
        polygonOffset: true,
        polygonOffsetFactor: -1,
        polygonOffsetUnits: -1
    });
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(1.8, 3.6), mat);
    mesh.rotation.x = -Math.PI / 2;
    mesh.rotation.z = rotY;
    mesh.position.set(x, 0.018, z);
    return mesh;
}

// 1. Hamparan Rumput Hijau Kawasan Bandara Luas (2800m x 2800m tanpa tepi terpotong lingkaran langit)
const grassGeo = new THREE.PlaneGeometry(2800, 2800);
const grassMesh = new THREE.Mesh(grassGeo, MAT.airfieldGrass);
grassMesh.rotation.x = -Math.PI / 2;
grassMesh.position.set(70, -0.09, -150);
grassMesh.receiveShadow = true;
layoutGroup.add(grassMesh);

// 2. Pad Beton Apron Komersial Luas (Stand 11L, 12R Utama, Stand 14 & Terminal Selatan)
const apronGeo = new THREE.PlaneGeometry(205, 240);
const apronMesh = new THREE.Mesh(apronGeo, MAT.floorTarmac);
apronMesh.rotation.x = -Math.PI / 2;
apronMesh.position.set(140.5, -0.045, 28);
apronMesh.receiveShadow = true;
layoutGroup.add(apronMesh);

// 2B. Landasan Pacu Utama Departure RWY 36L (X = 74, Z = -67 s/d -880 agar lepas landas panjang realistis)
(function buildDepartureRunway() {
    const rwyGroup = new THREE.Group();
    const rwyLen = 813;
    const rwyCenterZ = -67.0 - rwyLen / 2;
    const rwyBase = new THREE.Mesh(
        new THREE.PlaneGeometry(36, rwyLen),
        new THREE.MeshStandardMaterial({ map: fineAsphaltTex, color: 0x1E293B, roughness: 0.86, metalness: 0.1 })
    );
    rwyBase.rotation.x = -Math.PI / 2;
    rwyBase.position.set(74.0, -0.035, rwyCenterZ);
    rwyBase.receiveShadow = true;
    rwyGroup.add(rwyBase);

    // Bahu aspal tepi kiri-kanan runway (Runway Shoulders)
    [-21.5, 21.5].forEach(sx => {
        const shoulder = new THREE.Mesh(
            new THREE.PlaneGeometry(7, rwyLen),
            new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.9 })
        );
        shoulder.rotation.x = -Math.PI / 2;
        shoulder.position.set(74.0 + sx, -0.038, rwyCenterZ);
        shoulder.receiveShadow = true;
        rwyGroup.add(shoulder);
    });

    // Marka Garis Tepi Putih & Centerline Runway
    [-16.5, 16.5].forEach(rx => {
        const edgeLine = new THREE.Mesh(new THREE.PlaneGeometry(0.55, rwyLen - 12), new THREE.MeshBasicMaterial({ color: 0xF8FAFC }));
        edgeLine.rotation.x = -Math.PI / 2;
        edgeLine.position.set(74.0 + rx, -0.02, rwyCenterZ);
        rwyGroup.add(edgeLine);
    });
    for (let rz = -88; rz >= -855; rz -= 22) {
        const dash = new THREE.Mesh(new THREE.PlaneGeometry(0.85, 11.0), new THREE.MeshBasicMaterial({ color: 0xF8FAFC }));
        dash.rotation.x = -Math.PI / 2;
        dash.position.set(74.0, -0.018, rz);
        rwyGroup.add(dash);
    }
    // Piano keys ambang landasan Selatan (-73) & Utara (-872)
    [-73.0, -872.0].forEach(thz => {
        for (let px = -13.5; px <= 13.5; px += 3.0) {
            if (Math.abs(px) < 1.5) continue;
            const bar = new THREE.Mesh(new THREE.PlaneGeometry(1.45, 9.0), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
            bar.rotation.x = -Math.PI / 2;
            bar.position.set(74.0 + px, -0.016, thz);
            rwyGroup.add(bar);
        }
    });
    // Aiming point blocks (Z = -135)
    [-7.5, 7.5].forEach(ax => {
        const aim = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 16.0), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        aim.rotation.x = -Math.PI / 2;
        aim.position.set(74.0 + ax, -0.016, -135.0);
        rwyGroup.add(aim);
    });
    // Lampu Tepi Runway
    for (let lz = -75; lz >= -870; lz -= 35) {
        [56.5, 91.5].forEach(lx => {
            const rLight = new THREE.Mesh(new THREE.SphereGeometry(0.24, 6, 6), new THREE.MeshBasicMaterial({ color: lz > -250 ? 0x38BDF8 : 0xFBBF24 }));
            rLight.position.set(lx, 0.25, lz);
            rwyGroup.add(rLight);
        });
    }
    layoutGroup.add(rwyGroup);
})();

// 3. Pelataran Aspal Dermaga Truk Landside (Truck Maneuvering Staging Apron)
// Membentang tepat dari dinding dermaga (Z = -35.75) ke gerbang keamanan (Z = -70.0)
// Lebar X dari -46.0 s.d. +38.0 (Lebar 84m), tanpa tumpang tindih Z dengan jalan
const yardGeo = new THREE.PlaneGeometry(84, 34.25);
const yardMesh = new THREE.Mesh(yardGeo, MAT.asphaltRoad);
yardMesh.rotation.x = -Math.PI / 2;
yardMesh.position.set(-4.0, -0.04, -52.875);
yardMesh.receiveShadow = true;
layoutGroup.add(yardMesh);

// 4. Jalan Raya Akses Truk Masuk & Keluar (Landside Access Highway ke Selatan)
// Membentang tepat dari Z = -70.0 s.d. Z = -140.0 (Panjang 70m, Lebar 22m, X = -15.0 s.d. +7.0, Center Z = -105.0)
// Disesuaikan proporsional, rapi, dan berlabuh kokoh di dalam batas rumput bandara
const roadGeo = new THREE.PlaneGeometry(22, 70);
const roadMesh = new THREE.Mesh(roadGeo, MAT.asphaltRoad);
roadMesh.rotation.x = -Math.PI / 2;
roadMesh.position.set(-4.0, -0.04, -105.0);
roadMesh.receiveShadow = true;
layoutGroup.add(roadMesh);

// ─────────────────────────────────────────────────────────────────────────────
// KANSTIN BETON 3D, TROTOAR PEJALAN KAKI SIMETRIS & PERIMETER PELATARAN
// ─────────────────────────────────────────────────────────────────────────────
const curbGroup = new THREE.Group();

// Kanstin Lurus Sisi Barat Jalan (West Road Curb X = -15.15, Z = -70 s.d. -140)
const westCurb = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, 70), MAT.concreteCurb);
westCurb.position.set(-15.15, 0.04, -105.0);
westCurb.receiveShadow = true;
curbGroup.add(westCurb);

// Trotoar Pejalan Kaki Sisi Barat (West Pedestrian Sidewalk di Sisi Barat Jalan)
const westSidewalk = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.12, 70), MAT.sidewalkPaver);
westSidewalk.position.set(-16.5, 0.02, -105.0);
westSidewalk.receiveShadow = true;
curbGroup.add(westSidewalk);

// Kanstin Belokan Sudut Barat Menuju Pelataran (-15.15, -70) ke (-46.15, -55)
const westFlareLength = Math.hypot(31, 15);
const westFlareAngle = Math.atan2(31, 15);
const westFlare = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, westFlareLength), MAT.concreteCurb);
westFlare.position.set((-15.15 - 46.15) / 2, 0.04, (-70.0 - 55.0) / 2);
westFlare.rotation.y = westFlareAngle;
westFlare.receiveShadow = true;
curbGroup.add(westFlare);

// Kanstin Sisi Barat Pelataran Dermaga (X = -46.15, Z = -55 s.d. -35.75)
const westYardCurb = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, 19.25), MAT.concreteCurb);
westYardCurb.position.set(-46.15, 0.04, -45.375);
westYardCurb.receiveShadow = true;
curbGroup.add(westYardCurb);

// Kanstin Lurus Sisi Timur Jalan (East Road Curb X = +7.15, Z = -70 s.d. -140)
const eastCurb = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, 70), MAT.concreteCurb);
eastCurb.position.set(7.15, 0.04, -105.0);
eastCurb.receiveShadow = true;
curbGroup.add(eastCurb);

// Kanstin Belokan Sudut Timur Menuju Pelataran (+7.15, -70) ke (+38.15, -55)
const eastFlareLength = Math.hypot(31, 15);
const eastFlareAngle = -Math.atan2(31, 15);
const eastFlare = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, eastFlareLength), MAT.concreteCurb);
eastFlare.position.set((7.15 + 38.15) / 2, 0.04, (-70.0 - 55.0) / 2);
eastFlare.rotation.y = eastFlareAngle;
eastFlare.receiveShadow = true;
curbGroup.add(eastFlare);

// Kanstin Sisi Timur Pelataran Dermaga (X = +38.15, Z = -55 s.d. -35.75)
const eastYardCurb = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.16, 19.25), MAT.concreteCurb);
eastYardCurb.position.set(38.15, 0.04, -45.375);
eastYardCurb.receiveShadow = true;
curbGroup.add(eastYardCurb);

// Trotoar Pejalan Kaki Sisi Timur (East Pedestrian Sidewalk di Sisi Timur Jalan)
const sidewalk = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.12, 70), MAT.sidewalkPaver);
sidewalk.position.set(8.5, 0.02, -105.0);
sidewalk.receiveShadow = true;
curbGroup.add(sidewalk);

layoutGroup.add(curbGroup);

// ─────────────────────────────────────────────────────────────────────────────
// MARKA JALAN RAYA & PELATARAN LOGISTIK (STANDAR MARKA DISHUB / ICAO)
// ─────────────────────────────────────────────────────────────────────────────
const roadMarkGroup = new THREE.Group();

// 1. Garis Tepi Kuning Solid (Yellow Outer Curb Lines)
[-14.6, 6.6].forEach(rx => {
    const yellowEdge = new THREE.Mesh(
        new THREE.PlaneGeometry(0.22, 69.2),
        new THREE.MeshBasicMaterial({ color: 0xFACC15, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
    );
    yellowEdge.rotation.x = -Math.PI / 2;
    yellowEdge.position.set(rx, 0.012, -105.0);
    roadMarkGroup.add(yellowEdge);
});

// 2. Pembatas Ganda Tengah Jalan Pemisah Jalur Kedatangan (X = -5.5) & Jalur Keluar (X = +3.85) di X = -0.5
[-0.82, -0.18].forEach(dx => {
    const centerLine = new THREE.Mesh(
        new THREE.PlaneGeometry(0.18, 61.0),
        new THREE.MeshBasicMaterial({ color: 0xFACC15, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
    );
    centerLine.rotation.x = -Math.PI / 2;
    centerLine.position.set(dx, 0.015, -108.5);
    roadMarkGroup.add(centerLine);
});

// 3. Garis Koridor Lajur Masuk & Lajur Keluar Solid Putih
const inboundLine = new THREE.Mesh(
    new THREE.PlaneGeometry(0.2, 60.5),
    new THREE.MeshBasicMaterial({ color: 0xFFFFFF, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
);
inboundLine.rotation.x = -Math.PI / 2;
inboundLine.position.set(-9.5, 0.014, -106.5);
roadMarkGroup.add(inboundLine);

// 4. Garis Henti & Label Jalur Kedatangan (X = -5.5, arah +Z masuk terminal)
const stopBar = new THREE.Mesh(
    new THREE.PlaneGeometry(7.2, 0.45),
    new THREE.MeshBasicMaterial({ color: 0xFFFFFF, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
);
stopBar.rotation.x = -Math.PI / 2;
stopBar.position.set(-5.5, 0.016, -74.5);
roadMarkGroup.add(stopBar);

const stopText = makeTarmacText("STOP • MASUK", 4.6, 1.5, "#34D399");
stopText.position.set(-5.5, 0.018, -78.2);
roadMarkGroup.add(stopText);

const inboundLaneLbl = makeTarmacText("INBOUND", 4.4, 1.5, "#FFFFFF");
inboundLaneLbl.position.set(-5.5, 0.018, -86.5);
roadMarkGroup.add(inboundLaneLbl);

// 4B. Garis Henti & Label Jalur Keluar (X = +3.85, arah -Z keluar terminal)
const stopBarOut = new THREE.Mesh(
    new THREE.PlaneGeometry(5.6, 0.45),
    new THREE.MeshBasicMaterial({ color: 0xFACC15, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
);
stopBarOut.rotation.x = -Math.PI / 2;
stopBarOut.position.set(3.85, 0.016, -68.2);
roadMarkGroup.add(stopBarOut);

const outboundLaneLbl = makeTarmacText("KELUAR / EXIT", 4.8, 1.5, "#FBBF24");
outboundLaneLbl.position.set(3.85, 0.018, -63.0);
roadMarkGroup.add(outboundLaneLbl);

// 5. Zebra Cross Penyeberangan Personel di Depan Pos Gerbang (Z = -68.0)
for (let zx = -13.0; zx <= 5.0; zx += 1.4) {
    const zStripe = new THREE.Mesh(
        new THREE.PlaneGeometry(0.55, 3.8),
        new THREE.MeshBasicMaterial({ color: 0xFFFFFF, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
    );
    zStripe.rotation.x = -Math.PI / 2;
    zStripe.position.set(zx, 0.015, -68.0);
    roadMarkGroup.add(zStripe);
}

// 6. Marka Batas Kecepatan "MAX 20" Stencil di Permukaan Aspal (Z = -112.0)
const speedLimitText = makeTarmacText("MAX 20", 3.4, 1.8, "#FACC15");
speedLimitText.position.set(-5.5, 0.018, -112.0);
roadMarkGroup.add(speedLimitText);

// 7. Marka Panah Pengarah 2 Lajur Terpisah: Kedatangan (+Z) vs Keluar (-Z)
[-128.0, -98.0].forEach(az => {
    roadMarkGroup.add(createAsphaltArrowMesh(-5.5, az, Math.PI));
});
[-60.0, -88.0, -118.0].forEach(az => {
    roadMarkGroup.add(createAsphaltArrowMesh(3.85, az, 0));
});

layoutGroup.add(roadMarkGroup);

// ─────────────────────────────────────────────────────────────────────────────
// MONUMEN GERBANG AKSES UTAMA BANDARA & LANDSCAPING (MAIN AIRPORT ENTRANCE PORTAL)
// Berdiri kokoh di ujung selatan jalan akses (Z = -140.0), menutup ujung jalan secara elegan
// ─────────────────────────────────────────────────────────────────────────────
const mainEntranceGroup = new THREE.Group();
mainEntranceGroup.position.set(0, 0, -140.0);

// 1. Portal Rangka Baja Arsitektural (Overhead Gantry Arch)
[-16.2, 8.2].forEach(px => {
    // Pedestal Beton
    const basePylon = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.8, 1.6), MAT.concreteCurb);
    basePylon.position.set(px, 0.4, 0);
    basePylon.castShadow = true;
    basePylon.receiveShadow = true;
    mainEntranceGroup.add(basePylon);

    // Tiang Portal Baja Galvanis
    const colMesh = new THREE.Mesh(new THREE.BoxGeometry(0.7, 7.6, 0.7), MAT.roofTruss);
    colMesh.position.set(px, 4.4, 0);
    colMesh.castShadow = true;
    mainEntranceGroup.add(colMesh);

    // Aksen Brand InJourney Teal di Kolom
    const accentCol = new THREE.Mesh(new THREE.BoxGeometry(0.75, 1.8, 0.75), MAT.injourneyTeal);
    accentCol.position.set(px, 4.4, 0);
    mainEntranceGroup.add(accentCol);
});

// Balok Melintang Portal Utama (Span Lebar 25.4m dari Barat ke Timur)
const mainSpan = new THREE.Mesh(new THREE.BoxGeometry(25.4, 1.4, 1.2), MAT.roofTruss);
mainSpan.position.set(-4.0, 7.8, 0);
mainSpan.castShadow = true;
mainEntranceGroup.add(mainSpan);

// Kanopi Atap Lengkung Futuristik InJourney di Atas Balok
const canopyTop = new THREE.Mesh(new THREE.BoxGeometry(26.2, 0.25, 3.2), MAT.injourneyTeal);
canopyTop.position.set(-4.0, 8.6, 0);
canopyTop.castShadow = true;
mainEntranceGroup.add(canopyTop);

// Array untuk Animasi Kibaran Bendera Realistis di Render Loop
const animatedFlags = [];

// Helper Membuat Tekstur Terbalik Horizontal untuk Sisi Belakang Bendera (Agar Terbaca Normal dari Kedua Arah)
function makeFlippedTexture(srcCanvas) {
    const c = document.createElement('canvas');
    c.width = srcCanvas.width;
    c.height = srcCanvas.height;
    const ctx = c.getContext('2d');
    ctx.translate(c.width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(srcCanvas, 0, 0);
    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.ClampToEdgeWrapping;
    tex.wrapT = THREE.ClampToEdgeWrapping;
    return tex;
}

// Helper Membuat Bendera Kain Dua Sisi (Dual-Sided Non-Mirrored Waved Cloth)
function createDualSidedWavingFlag(texFront, texBack, width = 1.95, height = 1.30, phaseOffset = 0) {
    const flagGroup = new THREE.Group();

    // Sisi Depan (Front Face)
    const geoFront = new THREE.PlaneGeometry(width, height, 24, 12);
    geoFront.translate(width / 2, 0, 0); // Titik pivot di tiang (x = 0)

    const posF = geoFront.attributes.position;
    for (let i = 0; i < posF.count; i++) {
        const u = posF.getX(i) / width;
        const ripple = Math.sin(u * 5.2 + phaseOffset) * (0.12 * u);
        posF.setZ(i, ripple);
    }
    geoFront.computeVertexNormals();

    const matFront = new THREE.MeshStandardMaterial({
        map: texFront,
        side: THREE.FrontSide,
        roughness: 0.65,
        metalness: 0.05
    });
    const meshFront = new THREE.Mesh(geoFront, matFront);
    meshFront.position.z = 0.003;
    meshFront.castShadow = true;
    flagGroup.add(meshFront);

    // Sisi Belakang (Back Face — Menggunakan tekstur pre-flipped sehingga saat dilihat dari belakang teks tetap terbaca normal!)
    const geoBack = geoFront.clone();
    const matBack = new THREE.MeshStandardMaterial({
        map: texBack,
        side: THREE.BackSide,
        roughness: 0.65,
        metalness: 0.05
    });
    const meshBack = new THREE.Mesh(geoBack, matBack);
    meshBack.position.z = -0.003;
    meshBack.castShadow = true;
    flagGroup.add(meshBack);

    animatedFlags.push({
        front: meshFront,
        back: meshBack,
        width: width,
        phase: phaseOffset
    });

    return flagGroup;
}

// ─────────────────────────────────────────────────────────────────────────────
// PAPAN NAMA SIGNBOARD GERBANG "SELAMAT DATANG" (DUAL-VIEW HD CANVAS TEXTURE)
// Menampilkan tulisan SELAMAT DATANG yang megah di KEDUA sisi gerbang
// ─────────────────────────────────────────────────────────────────────────────

// 1. Sisi Luar (Menghadap Lalu Lintas Masuk / Inbound dari Arah Luar -Z)
const signCanvasInbound = document.createElement('canvas');
signCanvasInbound.width = 2048;
signCanvasInbound.height = 256;
const sci = signCanvasInbound.getContext('2d');

const gradIn = sci.createLinearGradient(0, 0, 2048, 0);
gradIn.addColorStop(0, '#013D43');
gradIn.addColorStop(0.2, '#0F2942');
gradIn.addColorStop(0.5, '#1E4E79');
gradIn.addColorStop(0.8, '#1E4E79');
gradIn.addColorStop(1, '#013D43');
sci.fillStyle = gradIn;
sci.fillRect(0, 0, 2048, 256);

sci.strokeStyle = '#FACC15';
sci.lineWidth = 10;
sci.strokeRect(10, 10, 2028, 236);
sci.strokeStyle = 'rgba(255, 255, 255, 0.4)';
sci.lineWidth = 3;
sci.strokeRect(22, 22, 2004, 212);

sci.fillStyle = '#FEF08A';
sci.font = 'bold 36px sans-serif';
sci.textAlign = 'center';
sci.fillText('✈ INJOURNEY AIRPORTS • LOGISTICS & INTERMODAL HUB', 1024, 68);

sci.fillStyle = '#FFFFFF';
sci.font = '900 86px sans-serif';
sci.shadowColor = 'rgba(0, 0, 0, 0.7)';
sci.shadowBlur = 14;
sci.shadowOffsetY = 4;
sci.fillText('SELAMAT DATANG', 1024, 156);

sci.shadowColor = 'transparent';
sci.fillStyle = '#E0F2FE';
sci.font = 'bold 40px sans-serif';
sci.fillText('AIR CARGO INTERMODAL TERMINAL', 1024, 216);

const signTexInbound = new THREE.CanvasTexture(signCanvasInbound);
const signMeshInbound = new THREE.Mesh(
    new THREE.PlaneGeometry(21.0, 1.25),
    new THREE.MeshBasicMaterial({ map: signTexInbound })
);
signMeshInbound.rotation.y = Math.PI; // Menghadap arah luar (-Z) ke arah jalan kedatangan truk
signMeshInbound.position.set(-4.0, 7.8, -0.62);
mainEntranceGroup.add(signMeshInbound);

// 2. Sisi Dalam (Menghadap ke Dalam Kawasan Terminal / +Z)
const signCanvasOutbound = document.createElement('canvas');
signCanvasOutbound.width = 2048;
signCanvasOutbound.height = 256;
const sco = signCanvasOutbound.getContext('2d');

const gradOut = sco.createLinearGradient(0, 0, 2048, 0);
gradOut.addColorStop(0, '#0B1736');
gradOut.addColorStop(0.3, '#0F2942');
gradOut.addColorStop(0.7, '#1E4E79');
gradOut.addColorStop(1, '#0B1736');
sco.fillStyle = gradOut;
sco.fillRect(0, 0, 2048, 256);

sco.strokeStyle = '#FACC15';
sco.lineWidth = 10;
sco.strokeRect(10, 10, 2028, 236);
sco.strokeStyle = 'rgba(255, 255, 255, 0.4)';
sco.lineWidth = 3;
sco.strokeRect(22, 22, 2004, 212);

sco.fillStyle = '#FEF08A';
sco.font = 'bold 36px sans-serif';
sco.textAlign = 'center';
sco.fillText('✈ AIR CARGO INTERMODAL TERMINAL', 1024, 68);

sco.fillStyle = '#FFFFFF';
sco.font = '900 86px sans-serif';
sco.shadowColor = 'rgba(0, 0, 0, 0.7)';
sco.shadowBlur = 14;
sco.shadowOffsetY = 4;
sco.fillText('SELAMAT DATANG', 1024, 156);

sco.shadowColor = 'transparent';
sco.fillStyle = '#E0F2FE';
sco.font = 'bold 40px sans-serif';
sco.fillText('PINTU GERBANG UTAMA • INJOURNEY AIRPORTS', 1024, 216);

const signTexOutbound = new THREE.CanvasTexture(signCanvasOutbound);
const signMeshOutbound = new THREE.Mesh(
    new THREE.PlaneGeometry(21.0, 1.25),
    new THREE.MeshBasicMaterial({ map: signTexOutbound })
);
signMeshOutbound.position.set(-4.0, 7.8, 0.62); // Menghadap arah dalam (+Z)
mainEntranceGroup.add(signMeshOutbound);

// Lampu Sorot LED Portal (Downlights)
const gantryLight = new THREE.PointLight(0xFFFFFF, 1.2, 35);
gantryLight.position.set(-4.0, 7.0, 1.5);
mainEntranceGroup.add(gantryLight);

// ─────────────────────────────────────────────────────────────────────────────
// PLAZA MONUMEN 3 TIANG BENDERA RESMI (INDONESIA, INJOURNEY, BUMN)
// Tertata rapi, megah, proporsional, dan berkibar alami ditiup angin
// ─────────────────────────────────────────────────────────────────────────────

// 1. Texture Bendera Merah Putih (Proporsi Resmi Kenegaraan 3:2)
const idFlagCanvas = document.createElement('canvas');
idFlagCanvas.width = 512;
idFlagCanvas.height = 341;
const idCtx = idFlagCanvas.getContext('2d');
idCtx.fillStyle = '#DC2626'; // Merah Bendera RI
idCtx.fillRect(0, 0, 512, 171);
idCtx.fillStyle = '#FFFFFF'; // Putih Bendera RI
idCtx.fillRect(0, 170, 512, 171);
idCtx.strokeStyle = 'rgba(0, 0, 0, 0.12)';
idCtx.lineWidth = 2;
idCtx.strokeRect(0, 0, 512, 341);
const idFlagTex = new THREE.CanvasTexture(idFlagCanvas);
const idFlagTexRev = makeFlippedTexture(idFlagCanvas);

// 2. Texture Bendera Korporat InJourney Airports
const ijFlagCanvas = document.createElement('canvas');
ijFlagCanvas.width = 512;
ijFlagCanvas.height = 341;
const ijCtx = ijFlagCanvas.getContext('2d');
const ijGrad = ijCtx.createLinearGradient(0, 0, 512, 341);
ijGrad.addColorStop(0, '#0F2942');
ijGrad.addColorStop(0.5, '#1E4E79');
ijGrad.addColorStop(1, '#1E4E79');
ijCtx.fillStyle = ijGrad;
ijCtx.fillRect(0, 0, 512, 341);
ijCtx.strokeStyle = '#FACC15';
ijCtx.lineWidth = 8;
ijCtx.strokeRect(8, 8, 496, 325);
ijCtx.fillStyle = '#FFFFFF';
ijCtx.font = 'bold 42px sans-serif';
ijCtx.textAlign = 'center';
ijCtx.fillText('injourney', 256, 145);
ijCtx.font = 'bold 26px sans-serif';
ijCtx.fillStyle = '#E0F2FE';
ijCtx.fillText('AIRPORTS', 256, 192);
ijCtx.font = 'bold 15px sans-serif';
ijCtx.fillStyle = '#FACC15';
ijCtx.fillText('INDONESIA AVIATION & TOURISM', 256, 235);
const ijFlagTex = new THREE.CanvasTexture(ijFlagCanvas);
const ijFlagTexRev = makeFlippedTexture(ijFlagCanvas);

// 3. Texture Bendera BUMN / Kargo Logistik
const bumnFlagCanvas = document.createElement('canvas');
bumnFlagCanvas.width = 512;
bumnFlagCanvas.height = 341;
const bCtx = bumnFlagCanvas.getContext('2d');
bCtx.fillStyle = '#0F2942';
bCtx.fillRect(0, 0, 512, 341);
bCtx.strokeStyle = '#1E4E79';
bCtx.lineWidth = 8;
bCtx.strokeRect(8, 8, 496, 325);
bCtx.fillStyle = '#FFFFFF';
bCtx.font = 'bold 44px sans-serif';
bCtx.textAlign = 'center';
bCtx.fillText('BUMN', 256, 140);
bCtx.font = 'bold 22px sans-serif';
bCtx.fillStyle = '#BAE9F4';
bCtx.fillText('AIR CARGO LOGISTICS', 256, 185);
bCtx.font = 'bold 15px sans-serif';
bCtx.fillStyle = '#94A3B8';
bCtx.fillText('INTERMODAL TERMINAL', 256, 225);
const bumnFlagTex = new THREE.CanvasTexture(bumnFlagCanvas);
const bumnFlagTexRev = makeFlippedTexture(bumnFlagCanvas);

// Podium Monumental Bertingkat di Sisi Barat Luar Gerbang (X = -21.0, Z = -1.5)
const flagPlazaGroup = new THREE.Group();
flagPlazaGroup.position.set(-21.0, 0, -1.5);

// Tingkat 1: Pedestal Beton Arsitektural
const podT1 = new THREE.Mesh(new THREE.BoxGeometry(6.6, 0.35, 3.4), MAT.concreteCurb);
podT1.position.set(0, 0.175, 0);
podT1.receiveShadow = true;
flagPlazaGroup.add(podT1);

// Tingkat 2: Granit Gelap & Trim Aksen InJourney Teal
const podT2 = new THREE.Mesh(new THREE.BoxGeometry(6.0, 0.25, 2.8), MAT.metalDark);
podT2.position.set(0, 0.45, 0);
podT2.receiveShadow = true;
flagPlazaGroup.add(podT2);

const podTrim = new THREE.Mesh(new THREE.BoxGeometry(6.05, 0.06, 2.85), MAT.injourneyTeal);
podTrim.position.set(0, 0.58, 0);
flagPlazaGroup.add(podTrim);

// Konfigurasi 3 Tiang Bendera:
// - Kiri: InJourney Airports (Tinggi 10.0m)
// - Tengah: Merah Putih Indonesia (Tinggi 11.4m, Tertinggi & Gagah di pusat kehormatan)
// - Kanan: BUMN Kargo Logistik (Tinggi 10.0m)
const flagSpecs = [
    {
        name: 'InJourney',
        relX: -2.2,
        poleHeight: 10.0,
        flagTopY: 8.9,
        texFront: ijFlagTex,
        texBack: ijFlagTexRev,
        phase: 0.5
    },
    {
        name: 'Indonesia',
        relX: 0.0,
        poleHeight: 11.4,
        flagTopY: 10.3,
        texFront: idFlagTex,
        texBack: idFlagTexRev,
        phase: 0.0
    },
    {
        name: 'BUMN',
        relX: 2.2,
        poleHeight: 10.0,
        flagTopY: 8.9,
        texFront: bumnFlagTex,
        texBack: bumnFlagTexRev,
        phase: 1.0
    }
];

const goldBallMat = new THREE.MeshStandardMaterial({ color: 0xF59E0B, metalness: 0.88, roughness: 0.18 });

flagSpecs.forEach(spec => {
    // Dudukan Flange Tiang Stainless Steel
    const fFlange = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.32, 0.18, 16), MAT.metalSilver);
    fFlange.position.set(spec.relX, 0.65, 0);
    fFlange.castShadow = true;
    flagPlazaGroup.add(fFlange);

    // Tiang Bendera Tirus Stainless Steel Berkilau
    const fPole = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.075, spec.poleHeight, 16), MAT.metalSilver);
    fPole.position.set(spec.relX, 0.65 + spec.poleHeight / 2, 0);
    fPole.castShadow = true;
    flagPlazaGroup.add(fPole);

    // Bola Pucuk Tiang Emas (Gold Brass Finial Ball)
    const fBall = new THREE.Mesh(new THREE.SphereGeometry(0.13, 16, 16), goldBallMat);
    fBall.position.set(spec.relX, 0.65 + spec.poleHeight + 0.12, 0);
    flagPlazaGroup.add(fBall);

    // Tali Kerekan Bendera (Halyard)
    const fRope = new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, spec.poleHeight - 0.5, 6), MAT.metalDark);
    fRope.position.set(spec.relX + 0.08, 0.65 + (spec.poleHeight - 0.5) / 2, 0);
    flagPlazaGroup.add(fRope);

    // Bendera Berkibar Alami Dua Sisi (Dual-Sided Non-Mirrored Waved Cloth) — Terbaca Normal dari Kedua Arah
    const flagObj = createDualSidedWavingFlag(spec.texFront, spec.texBack, 1.95, 1.30, spec.phase);
    flagObj.position.set(spec.relX + 0.05, spec.flagTopY, 0);
    flagObj.rotation.y = Math.PI * 0.38; // Berkibar mengarah ke depan (+Z)
    flagPlazaGroup.add(flagObj);

    // Lampu Sorot Bawah Podium (Ground Uplight Fixture)
    const spotFixture = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.14, 0.15, 12), MAT.metalDark);
    spotFixture.position.set(spec.relX, 0.65, 0.6);
    flagPlazaGroup.add(spotFixture);

    const uplight = new THREE.PointLight(0xFFF7ED, 0.85, 14);
    uplight.position.set(spec.relX, 1.2, 0.7);
    flagPlazaGroup.add(uplight);
});

mainEntranceGroup.add(flagPlazaGroup);

// 4. Rambu Delineator Reflektif Penutup Ujung Jalan
[-15.0, 6.8].forEach(dx => {
    const delPost = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 1.2, 8), MAT.metalDark);
    delPost.position.set(dx, 0.6, 0.5);
    mainEntranceGroup.add(delPost);

    const chevron = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.8, 0.05), new THREE.MeshBasicMaterial({ color: 0xFACC15 }));
    chevron.position.set(dx, 0.9, 0.5);
    mainEntranceGroup.add(chevron);
});

// 5. Pohon Palem Tropis Hias di Bahu Jalan
[-19.5, 11.5].forEach(lx => {
    for (let lz = 10; lz <= 60; lz += 15) {
        const palmGroup = new THREE.Group();
        palmGroup.position.set(lx, 0, lz);

        const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.26, 5.5, 8), new THREE.MeshStandardMaterial({ color: 0x78350F, roughness: 0.9 }));
        trunk.position.y = 2.75;
        trunk.castShadow = true;
        palmGroup.add(trunk);

        for (let a = 0; a < 6; a++) {
            const frondAngle = (a / 6) * Math.PI * 2;
            const frond = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.08, 2.8), new THREE.MeshStandardMaterial({ color: 0x15803D, roughness: 0.6 }));
            frond.position.set(Math.sin(frondAngle) * 1.2, 5.3, Math.cos(frondAngle) * 1.2);
            frond.rotation.y = frondAngle;
            frond.rotation.x = 0.35;
            palmGroup.add(frond);
        }
        mainEntranceGroup.add(palmGroup);
    }
});

layoutGroup.add(mainEntranceGroup);

// ─────────────────────────────────────────────────────────────────────────────
// POS PEMERIKSAAN KEAMANAN & GERBANG MASUK TERPADU (SECURITY GATEHOUSE COMPLEX)
// ─────────────────────────────────────────────────────────────────────────────
const gateHouse = new THREE.Group();
gateHouse.position.set(0, 0, -72.0);

// 1. Pulau Pengaman Jalan Beton (Traffic Median Island di X = -0.5)
const islandBase = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.22, 10.0), MAT.concreteCurb);
islandBase.position.set(-0.5, 0.11, 0);
islandBase.receiveShadow = true;
gateHouse.add(islandBase);

// Ujung Bulat Pulau dengan Marka Reflektif Kuning
[-5.0, 5.0].forEach(iz => {
    const cap = new THREE.Mesh(new THREE.CylinderGeometry(1.2, 1.2, 0.22, 16), MAT.yellowSafety);
    cap.position.set(-0.5, 0.11, iz);
    gateHouse.add(cap);
});

// 2. Bangunan Pos Jaga Modern (Glass Security Booth)
const ghBuilding = new THREE.Mesh(new THREE.BoxGeometry(2.2, 3.0, 4.4), MAT.wallBuilding);
ghBuilding.position.set(-0.5, 1.6, 0);
ghBuilding.castShadow = true;
ghBuilding.receiveShadow = true;

const ghRoof = new THREE.Mesh(new THREE.BoxGeometry(3.2, 0.3, 5.4), MAT.metalDark);
ghRoof.position.set(-0.5, 3.25, 0);
ghRoof.castShadow = true;

// Jendela Kaca Panoramik
const ghFrontWin = new THREE.Mesh(new THREE.BoxGeometry(1.9, 1.3, 0.08), MAT.wallGlass);
ghFrontWin.position.set(-0.5, 1.8, -2.22);
const ghSideWinL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 1.3, 3.2), MAT.wallGlass);
ghSideWinL.position.set(-1.62, 1.8, 0);
const ghSideWinR = new THREE.Mesh(new THREE.BoxGeometry(0.08, 1.3, 3.2), MAT.wallGlass);
ghSideWinR.position.set(0.62, 1.8, 0);

// Unit AC Outdoor & Kamera CCTV di Atas Pos
const acUnit = new THREE.Mesh(new THREE.BoxGeometry(0.8, 0.6, 0.45), MAT.metalSilver);
acUnit.position.set(-0.5, 3.7, 1.2);
const cctvPost = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.5), MAT.metalDark);
cctvPost.position.set(-0.5, 3.65, -2.4);
const cctvDome = new THREE.Mesh(new THREE.SphereGeometry(0.12, 12, 12), MAT.hazardBlack);
cctvDome.position.set(-0.5, 3.35, -2.4);

// 3. Palang Pintu Otomatis Masuk Truk dengan Engsel Pivot Naik-Turun (Inbound Boom Barrier di X = -1.8, Z = -1.5)
const boomPostIn = new THREE.Mesh(new THREE.BoxGeometry(0.42, 1.25, 0.42), MAT.safetyOrange);
boomPostIn.position.set(-1.8, 0.72, -1.5);
const boomInPivot = new THREE.Group();
boomInPivot.position.set(-1.8, 1.18, -1.5);
for (let bi = 0; bi < 6; bi++) {
    const seg = new THREE.Mesh(
        new THREE.BoxGeometry(1.18, 0.13, 0.13),
        (bi % 2 === 0)
            ? new THREE.MeshBasicMaterial({ color: 0xEF4444 })
            : new THREE.MeshBasicMaterial({ color: 0xFFFFFF })
    );
    seg.position.set(-0.65 - bi * 1.18, 0, 0);
    boomInPivot.add(seg);
}

// Palang Pintu Otomatis Keluar dengan Engsel Pivot Naik-Turun (Outbound Boom Barrier di X = +0.8)
const boomPostOut = new THREE.Mesh(new THREE.BoxGeometry(0.4, 1.2, 0.4), MAT.safetyOrange);
boomPostOut.position.set(0.8, 0.7, 1.5);
const boomOutPivot = new THREE.Group();
boomOutPivot.position.set(0.8, 1.15, 1.5);
for (let bo = 0; bo < 5; bo++) {
    const segOut = new THREE.Mesh(
        new THREE.BoxGeometry(1.16, 0.12, 0.12),
        (bo % 2 === 0)
            ? new THREE.MeshBasicMaterial({ color: 0xEF4444 })
            : new THREE.MeshBasicMaterial({ color: 0xFFFFFF })
    );
    segOut.position.set(0.6 + bo * 1.16, 0, 0);
    boomOutPivot.add(segOut);
}
const boomArmOut = boomOutPivot;

// 4. Portal Rangka Baja Gantry Informasi Gerbang (Overhead Gantry di Z = -74.0)
const gantryGroup = new THREE.Group();
gantryGroup.position.set(0, 0, -2.0);

[-14.8, 6.8].forEach(gx => {
    const pylon = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.22, 6.8, 12), MAT.roofTruss);
    pylon.position.set(gx, 3.4, 0);
    pylon.castShadow = true;
    gantryGroup.add(pylon);
});

const crossBeam = new THREE.Mesh(new THREE.BoxGeometry(22.0, 0.35, 0.35), MAT.roofTruss);
crossBeam.position.set(-4.0, 6.65, 0);
crossBeam.castShadow = true;
gantryGroup.add(crossBeam);

// Papan Signboard Digital LED Gantry & Instruksi VMS Supir
const signCanvas = document.createElement('canvas');
signCanvas.width = 1024;
signCanvas.height = 128;
const sctx = signCanvas.getContext('2d');
const signTex = new THREE.CanvasTexture(signCanvas);

window._updateGateVmsBoard = function(plateText = '', dockText = '', bookingText = '') {
    sctx.fillStyle = '#0F2942';
    sctx.fillRect(0, 0, 1024, 128);
    if (plateText && dockText) {
        sctx.fillStyle = '#10B981';
        sctx.fillRect(0, 0, 1024, 10);
        sctx.fillStyle = '#34D399';
        sctx.font = 'bold 28px monospace';
        sctx.textAlign = 'center';
        sctx.fillText(`ANPR / TAS GATE VERIFIED • BOOKING ${bookingText || 'TAS-VALID'}`, 512, 46);
        sctx.fillStyle = '#FACC15';
        sctx.font = 'bold 40px monospace';
        sctx.fillText(`TRUK ${plateText}   ==>   MASUK KE ${dockText}`, 512, 102);
    } else {
        sctx.fillStyle = '#1E4E79';
        sctx.fillRect(0, 0, 1024, 8);
        sctx.fillStyle = '#BAE9F4';
        sctx.font = 'bold 36px Barlow, sans-serif';
        sctx.textAlign = 'center';
        sctx.fillText('INJOURNEY AIR CARGO TERMINAL • TMS / ANPR GATE', 512, 50);
        sctx.fillStyle = '#FACC15';
        sctx.font = 'bold 24px monospace';
        sctx.fillText('▼ LANE 1: INBOUND [VMS AUTO-DOCK]     |     ▲ LANE 2: OUTBOUND', 512, 98);
    }
    signTex.needsUpdate = true;
};
window._updateGateVmsBoard();

const signMat = new THREE.MeshBasicMaterial({ map: signTex });
const signBoard = new THREE.Mesh(new THREE.PlaneGeometry(16.0, 2.0), signMat);
signBoard.position.set(-4.0, 5.45, 0.2);
const signBoardBack = new THREE.Mesh(new THREE.PlaneGeometry(16.0, 2.0), signMat);
signBoardBack.position.set(-4.0, 5.45, -0.2);
signBoardBack.rotation.y = Math.PI;
gantryGroup.add(signBoard, signBoardBack);

// Lampu Sinyal Hijau/Merah Overhead di Atas Tiap Lajur
const laneSignalInMat = new THREE.MeshBasicMaterial({ color: 0xEF4444 });
const laneSignalIn = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.62, 0.28), laneSignalInMat);
laneSignalIn.position.set(-5.5, 6.2, 0.0);
const laneSignalOutMat = new THREE.MeshBasicMaterial({ color: 0xEF4444 });
const laneSignalOut = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.62, 0.28), laneSignalOutMat);
laneSignalOut.position.set(3.85, 6.2, 0.0);
gantryGroup.add(laneSignalIn, laneSignalOut);

// Tiang Sensor Pemindai Kartu RFID (RFID Reader Gantry Post)
const rfidPost = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 2.4), MAT.yellowSafety);
rfidPost.position.set(-9.2, 1.2, 0);
const rfidHead = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.45, 0.2), MAT.injourneyTeal);
rfidHead.position.set(-9.2, 2.2, 0);
gantryGroup.add(rfidPost, rfidHead);

gateHouse.add(ghBuilding, ghRoof, ghFrontWin, ghSideWinL, ghSideWinR, acUnit, cctvPost, cctvDome, boomPostIn, boomInPivot, boomPostOut, boomArmOut, gantryGroup);
layoutGroup.add(gateHouse);

// ─────────────────────────────────────────────────────────────────────────────
// TIANG LAMPU JALAN PJU BANDARA (MODERN AIRPORT LED STREETLIGHTS)
// ─────────────────────────────────────────────────────────────────────────────
function createAirportStreetLight(x, z, armAngle = 0) {
    const lightPole = new THREE.Group();
    lightPole.position.set(x, 0, z);

    // Fondasi Beton Silindris
    const base = new THREE.Mesh(new THREE.CylinderGeometry(0.35, 0.4, 0.45, 12), MAT.concreteCurb);
    base.position.y = 0.225;
    lightPole.add(base);

    // Tiang Baja Tapered Galvanis
    const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.2, 8.5, 12), MAT.roofTruss);
    mast.position.y = 4.7;
    mast.castShadow = true;
    lightPole.add(mast);

    // Lengan Kantilever Melengkung & Rumah Lampu LED
    const armGroup = new THREE.Group();
    armGroup.position.set(0, 8.8, 0);
    armGroup.rotation.y = armAngle;

    const arm = new THREE.Mesh(new THREE.CylinderGeometry(0.07, 0.07, 2.4), MAT.roofTruss);
    arm.rotation.z = Math.PI / 4;
    arm.position.set(0.85, 0.4, 0);

    const lampHead = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.16, 0.45), MAT.metalDark);
    lampHead.position.set(1.85, 0.9, 0);

    const lampGlass = new THREE.Mesh(new THREE.PlaneGeometry(0.9, 0.35), new THREE.MeshBasicMaterial({ color: 0xFEF08A }));
    lampGlass.rotation.x = Math.PI / 2;
    lampGlass.position.set(1.85, 0.81, 0);

    armGroup.add(arm, lampHead, lampGlass);
    lightPole.add(armGroup);

    // Soft Light Glow
    const streetPnt = new THREE.PointLight(0xFEF08A, 0.7, 24);
    streetPnt.position.set(x + Math.sin(armAngle) * 1.8, 8.0, z + Math.cos(armAngle) * 1.8);
    layoutGroup.add(streetPnt);

    return lightPole;
}

[
    { x: -15.8, z: -130.0, a: -Math.PI / 2 },
    { x: -15.8, z: -105.0, a: -Math.PI / 2 },
    { x: -15.8, z: -80.0,  a: -Math.PI / 2 },
    { x: 7.8,   z: -130.0, a: Math.PI / 2 },
    { x: 7.8,   z: -105.0, a: Math.PI / 2 },
    { x: 7.8,   z: -80.0,  a: Math.PI / 2 },
    { x: -46.5, z: -55.0,  a: -Math.PI / 2 },
    { x: 38.5,  z: -55.0,  a: Math.PI / 2 }
].forEach(sp => {
    layoutGroup.add(createAirportStreetLight(sp.x, sp.z, sp.a));
});

// ─────────────────────────────────────────────────────────────────────────────
// GANJALAN RODA DERMAGA MUAT TRUK (RUBBER WHEEL STOPPERS DI BAY 1 - 3)
// ─────────────────────────────────────────────────────────────────────────────
[-26.0, -5.0, 22.0].forEach(bx => {
    [-1.6, 1.6].forEach(ox => {
        const chock = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.16, 1.8), MAT.metalDark);
        chock.position.set(bx + ox, 0.08, -38.5);
        chock.receiveShadow = true;
        layoutGroup.add(chock);

        const chockStripe = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.08, 0.4), MAT.yellowSafety);
        chockStripe.position.set(bx + ox, 0.08, -38.5);
        layoutGroup.add(chockStripe);
    });
});

// 4. Lantai Epoksi Terminal Kargo Indoor (High-Gloss Epoxy Floor 88m x 64.75m)
const termGeo = new THREE.PlaneGeometry(88, 64.75);
const termFloor = new THREE.Mesh(termGeo, MAT.floorTerminal);
termFloor.rotation.x = -Math.PI / 2;
termFloor.position.set(-6, 0.02, -3.375);
termFloor.receiveShadow = true;
layoutGroup.add(termFloor);

// ─────────────────────────────────────────────────────────────────────────────
// DINDING DERMAGA UTARA MODULAR & PINTU SECTIONAL (NORTH DOCK WALL & SEALS)
// ─────────────────────────────────────────────────────────────────────────────
// Bangunan membentang dari X = -50.0 sampai X = 38.0 (Lebar 88m, Z = -35.75)
// Bukaan Pintu Dermaga (Dock Portals) di Bay 1 (X = -26), Bay 2 (X = -5), Bay 3 (X = 22)
const northDockGroup = new THREE.Group();
northDockGroup.position.set(0, 0, -35.75);

// 1. Dinding Infill Cladding & Base Plinth Antara Bukaan Dermaga
const dockWallSlices = [
    { x: -39.1, w: 21.8 }, // Sisi Barat ke Bay 1 (-50 s.d. -28.2)
    { x: -15.5, w: 16.6 }, // Antara Bay 1 dan Bay 2 (-23.8 s.d. -7.2)
    { x: 8.5,   w: 22.6 }, // Antara Bay 2 dan Bay 3 (-2.8 s.d. 19.8)
    { x: 24.75, w: 1.1 },  // Pilaster Pemisah antara Bay 3 dan Bay 4 Reject (24.2 s.d. 25.3)
    { x: 33.85, w: 8.3 }   // Sisi Timur setelah Bay 4 Reject (29.7 s.d. 38.0)
];

dockWallSlices.forEach(slice => {
    // Base Plinth Beton Gelap Tahan Benturan
    const plinth = new THREE.Mesh(new THREE.BoxGeometry(slice.w, 0.8, 0.5), MAT.wallBasePlinth);
    plinth.position.set(slice.x, 0.4, 0);
    plinth.receiveShadow = true;

    // Panel Dinding Cladding Berinsulasi
    const panel = new THREE.Mesh(new THREE.BoxGeometry(slice.w, 3.6, 0.4), MAT.wallPanel);
    panel.position.set(slice.x, 2.6, 0);
    panel.receiveShadow = true;

    // Reveal Joint Garis Shadow Horizontal Metalik
    [1.6, 2.8, 4.0].forEach(jy => {
        const joint = new THREE.Mesh(new THREE.BoxGeometry(slice.w + 0.05, 0.04, 0.42), MAT.metalDark);
        joint.position.set(slice.x, jy, 0);
        northDockGroup.add(joint);
    });

    northDockGroup.add(plinth, panel);
});

// 2. Dinding Header Atas Menerus di Atas Semua Dermaga (Y = 4.4 s.d. 7.5, Tinggi 3.1m)
const headerWall = new THREE.Mesh(new THREE.BoxGeometry(88.0, 3.1, 0.4), MAT.wallBuilding);
headerWall.position.set(-6.0, 5.95, 0);
headerWall.receiveShadow = true;

// Parapet Fascia Atas InJourney Navy & Top Coping Trim Cyan
const topFascia = new THREE.Mesh(new THREE.BoxGeometry(88.2, 0.8, 0.48), MAT.planeNavy);
topFascia.position.set(-6.0, 7.2, 0);
const topCornice = new THREE.Mesh(new THREE.BoxGeometry(88.4, 0.14, 0.52), MAT.injourneyTeal);
topCornice.position.set(-6.0, 7.62, 0);
northDockGroup.add(headerWall, topFascia, topCornice);

// 3. Pintu Sectional Industri Overhead & Bantalan Karet Dock Seals (Bay 1-3 + Bay 4 Reject Return)
[-26, -5, 22, 27.5].forEach((dx, idx) => {
    const isBay2Active = (dx === -5);
    const isRejectBay = (dx === 27.5);
    const flapStripeMat = isRejectBay ? MAT.redHazard : MAT.yellowSafety;

    // Karet Bantalan Dermaga Samping (Rubber Inflatable Dock Flaps)
    [-2.25, 2.25].forEach(px => {
        const flap = new THREE.Mesh(new THREE.BoxGeometry(0.48, 4.3, 0.38), MAT.hazardBlack);
        flap.position.set(dx + px, 2.2, -0.22);
        const flapStripe = new THREE.Mesh(new THREE.BoxGeometry(0.08, 4.2, 0.4), flapStripeMat);
        flapStripe.position.set(dx + px, 2.2, -0.23);
        northDockGroup.add(flap, flapStripe);
    });

    // Top Drape Canopy Karet Pelindung Hujan
    const topDrape = new THREE.Mesh(new THREE.BoxGeometry(4.9, 0.65, 0.38), MAT.hazardBlack);
    topDrape.position.set(dx, 4.15, -0.22);
    northDockGroup.add(topDrape);

    // Pintu Sectional Industri Roll-Up (Dinamis per Bay 1-4: buka otomatis pada truk aktif):
    const bayNum = idx + 1;
    const rollDrum = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.32, 4.3, 16), MAT.metalSilver);
    rollDrum.rotateZ(Math.PI / 2);
    rollDrum.position.set(dx, 4.4, 0);
    rollDrum.visible = isBay2Active;
    northDockGroup.add(rollDrum);

    const closedDoorGroup = new THREE.Group();
    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(4.3, 3.8, 0.08), MAT.metalSilver);
    doorLeaf.position.set(dx, 2.0, 0);
    const botStripe = new THREE.Mesh(new THREE.BoxGeometry(4.3, 0.3, 0.09), flapStripeMat);
    botStripe.position.set(dx, 0.25, 0);
    const viewSlat = new THREE.Mesh(new THREE.BoxGeometry(3.6, 0.35, 0.1), MAT.wallGlass);
    viewSlat.position.set(dx, 2.6, 0);
    closedDoorGroup.add(doorLeaf, botStripe, viewSlat);
    closedDoorGroup.visible = !isBay2Active;
    northDockGroup.add(closedDoorGroup);

    window._simBayDoors = window._simBayDoors || {};
    window._simBayDoors[bayNum] = { openDrum: rollDrum, closedDoorGroup };

    // Signboard Papan Nama Dermaga di Atas Tiap Pintu
    const bayLabels = [
        { title: "DOCK BAY 01", sub: "PHARMA & COLD CHAIN", color: "#BAE9F4" },
        { title: "DOCK BAY 02", sub: "INBOUND CARGO [ACTIVE]", color: "#10B981" },
        { title: "DOCK BAY 03", sub: "GENERAL EXPORT LOGISTICS", color: "#F59E0B" },
        { title: "REJECT RETURN BAY", sub: "PENGEMBALIAN KARANTINA 3B", color: "#EF4444" }
    ];
    const bInfo = bayLabels[idx];
    const baySign = makeMountedSignboard(bInfo.title, bInfo.sub, isRejectBay ? 4.8 : 5.2, 0.95, bInfo.color);
    if (isRejectBay) {
        // Sisi utara menghadap yard truk & sisi selatan menghadap dalam gudang
        baySign.position.set(dx, 5.2, -36.02);
        baySign.rotation.y = Math.PI;
        const baySignInner = makeMountedSignboard(bInfo.title, bInfo.sub, 4.8, 0.95, bInfo.color);
        baySignInner.position.set(dx, 5.2, -35.48);
        signsGroup.add(baySign, baySignInner);
    } else {
        baySign.position.set(dx, 5.2, -0.25);
        signsGroup.add(baySign);
    }
});

layoutGroup.add(northDockGroup);

// Kolom Baja Struktural Bangunan Terminal dengan Bumper Kuning & APAR Fire Safety
[-38, -22, 8, 31].forEach((cx, cIdx) => {
    [-22, 0, 18].forEach((cz, rIdx) => {
        const col = new THREE.Mesh(new THREE.BoxGeometry(0.5, 7.5, 0.5), MAT.metalDark);
        col.position.set(cx, 3.75, cz);
        const colBase = new THREE.Mesh(new THREE.BoxGeometry(0.95, 0.65, 0.95), MAT.yellowSafety);
        colBase.position.set(cx, 0.325, cz);

        // Garis Bahaya Hitam pada Bumper Kolom
        const colStripe = new THREE.Mesh(new THREE.BoxGeometry(0.97, 0.18, 0.97), MAT.hazardBlack);
        colStripe.position.set(cx, 0.325, cz);
        layoutGroup.add(col, colBase, colStripe);

        // Tabung APAR (Alat Pemadam Api Ringan) pada Kolom Terpilih
        if ((cIdx + rIdx) % 2 === 0) {
            const aparBox = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.65, 0.15), MAT.redHazard);
            aparBox.position.set(cx + 0.32, 1.4, cz);
            const aparSign = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.18, 0.05), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
            aparSign.position.set(cx + 0.32, 1.9, cz);
            layoutGroup.add(aparBox, aparSign);
        }
    });
});

// Menara Lampu Sorot Apron (Apron High-Mast Light Tower di X = 40, Z = 35)
const mastTower = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.48, 28, 12), MAT.metalSilver);
mastTower.position.set(40, 14, 35);
const mastHead = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.6, 1.4), MAT.metalDark);
mastHead.position.set(40, 28, 35);
const floodMesh1 = new THREE.Mesh(new THREE.PlaneGeometry(2.2, 0.5), new THREE.MeshBasicMaterial({ color: 0xFEF08A }));
floodMesh1.position.set(40, 28, 34.25);
floodMesh1.rotation.y = Math.PI;
layoutGroup.add(mastTower, mastHead, floodMesh1);

// ─────────────────────────────────────────────────────────────────────────────
// 2. PINTU AKSES PERSONEL & PORTAL SISI UDARA
// ─────────────────────────────────────────────────────────────────────────────
function createPersonnelDoor(x, z, rotY = 0, label = 'AKSES PETUGAS') {
    const doorGroup = new THREE.Group();
    doorGroup.position.set(x, 0, z);
    doorGroup.rotation.y = rotY;

    const frameWidth = 1.4;
    const frameHeight = 2.25;
    const postMat = MAT.metalDark;
    const leafMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, metalness: 0.6, roughness: 0.4 });

    [-frameWidth / 2, frameWidth / 2].forEach(fx => {
        const jamb = new THREE.Mesh(new THREE.BoxGeometry(0.12, frameHeight, 0.14), postMat);
        jamb.position.set(fx, frameHeight / 2, 0);
        doorGroup.add(jamb);
    });

    const header = new THREE.Mesh(new THREE.BoxGeometry(frameWidth + 0.12, 0.12, 0.14), postMat);
    header.position.set(0, frameHeight + 0.06, 0);
    doorGroup.add(header);

    const leafW = frameWidth - 0.14;
    const leafH = frameHeight - 0.06;
    const leafGroup = new THREE.Group();
    leafGroup.position.set(-frameWidth / 2 + 0.07, 0, 0);
    leafGroup.rotation.y = 0.26;

    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(leafW, leafH, 0.05), leafMat);
    doorLeaf.position.set(leafW / 2, leafH / 2, 0);
    leafGroup.add(doorLeaf);

    const glassWin = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.85, 0.07), MAT.wallGlass);
    glassWin.position.set(leafW * 0.65, leafH * 0.62, 0);
    leafGroup.add(glassWin);

    doorGroup.add(leafGroup);

    const reader = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.18, 0.06), postMat);
    reader.position.set(frameWidth / 2 + 0.14, 1.25, 0.07);
    const ledIndicator = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, 0.07), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    ledIndicator.position.set(frameWidth / 2 + 0.14, 1.30, 0.07);
    doorGroup.add(reader, ledIndicator);

    const signBox = new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.22, 0.06), new THREE.MeshStandardMaterial({ color: 0x0CA1AF, roughness: 0.35 }));
    signBox.position.set(0, frameHeight + 0.20, 0);
    doorGroup.add(signBox);

    return doorGroup;
}

function createAirsideCargoPortal(x, z, spanLen = 7.0) {
    const portalGroup = new THREE.Group();
    portalGroup.position.set(x, 0, z);

    const postMat = MAT.metalDark;
    const portalH = 4.8;

    [-spanLen / 2, spanLen / 2].forEach(pz => {
        const post = new THREE.Mesh(new THREE.BoxGeometry(0.45, portalH, 0.45), postMat);
        post.position.set(0, portalH / 2, pz);
        const base = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.6, 0.65), MAT.metalDark);
        base.position.set(0, 0.3, pz);
        portalGroup.add(post, base);
    });

    const lintel = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.5, spanLen + 0.9), postMat);
    lintel.position.set(0, portalH, 0);
    portalGroup.add(lintel);

    const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, spanLen - 0.2, 24), MAT.metalSilver);
    drum.rotateX(Math.PI / 2);
    drum.position.set(0, portalH - 0.45, 0);
    portalGroup.add(drum);

    const curtainH = 0.95;
    const curtain = new THREE.Mesh(new THREE.BoxGeometry(0.08, curtainH, spanLen - 0.4), new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.5 }));
    curtain.position.set(0, portalH - 0.45 - curtainH / 2, 0);
    portalGroup.add(curtain);

    const sign = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.6, Math.min(5.5, spanLen - 1.0)), new THREE.MeshStandardMaterial({ color: 0x0CA1AF, roughness: 0.3 }));
    sign.position.set(0.32, portalH, 0);
    portalGroup.add(sign);

    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.2, 12), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    beacon.position.set(0, portalH + 0.35, 0);
    portalGroup.add(beacon);

    return portalGroup;
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. PAGAR PENGAMAN KELILING TERMINAL (AIRPORT PERIMETER SECURITY FENCE)
// ─────────────────────────────────────────────────────────────────────────────
function createPerimeterSecurityFence() {
    const fenceGroup = new THREE.Group();
    const curbMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.85 });
    const postMat = MAT.metalDark;
    const railMat = MAT.metalSilver;
    const meshMat = new THREE.MeshStandardMaterial({ color: 0x94A3B8, wireframe: true, transparent: true, opacity: 0.35 });

    const fenceHeight = 2.1;
    const postRadius = 0.055;
    const curbWidth = 0.22;
    const curbHeight = 0.12;

    function addFenceSpan(x1, z1, x2, z2, postSpacing = 3.2) {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        if (len < 0.2) return;

        const midX = (x1 + x2) / 2;
        const midZ = (z1 + z2) / 2;
        const angle = Math.atan2(dx, dz);

        const spanGroup = new THREE.Group();
        spanGroup.position.set(midX, 0, midZ);
        spanGroup.rotation.y = angle;

        const curb = new THREE.Mesh(new THREE.BoxGeometry(curbWidth, curbHeight, len), curbMat);
        curb.position.y = curbHeight / 2;
        spanGroup.add(curb);

        const topRail = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, len, 8), railMat);
        topRail.rotateX(Math.PI / 2);
        topRail.position.set(0, fenceHeight - 0.06, 0);

        const midRail = new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.028, len, 8), railMat);
        midRail.rotateX(Math.PI / 2);
        midRail.position.set(0, fenceHeight * 0.52, 0);

        const botRail = new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.028, len, 8), railMat);
        botRail.rotateX(Math.PI / 2);
        botRail.position.set(0, 0.24, 0);

        const meshPanelHeight = fenceHeight - 0.32;
        const meshPanel = new THREE.Mesh(new THREE.BoxGeometry(0.02, meshPanelHeight, len), meshMat);
        meshPanel.position.set(0, 0.24 + meshPanelHeight / 2, 0);
        spanGroup.add(curb, topRail, midRail, botRail, meshPanel);

        const numPosts = Math.max(1, Math.round(len / postSpacing));
        for (let k = 0; k <= numPosts; k++) {
            const lz = -len / 2 + (k / numPosts) * len;
            const post = new THREE.Mesh(new THREE.CylinderGeometry(postRadius, postRadius, fenceHeight, 10), postMat);
            post.position.set(0, fenceHeight / 2, lz);
            spanGroup.add(post);
        }
        fenceGroup.add(spanGroup);
    }

    // 1. Pagar Pembatas Halaman Truk Sisi Darat (Landside Truck Yard Perimeter)
    // Sisi Barat
    addFenceSpan(-50.0, -36.15, -50.0, -68.0, 3.4);
    // Sisi Selatan (di sebelah barat pos sekuriti gerbang masuk)
    addFenceSpan(-50.0, -68.0, -10.0, -68.0, 3.4);
    // Sisi Selatan (di sebelah timur pos sekuriti gerbang keluar)
    addFenceSpan(10.0, -68.0, 38.0, -68.0, 3.4);
    // Sisi Timur Halaman Truk
    addFenceSpan(38.0, -68.0, 38.0, -36.15, 3.4);

    // Area Apron Sisi Udara (Airside Apron & Taxiway) DIBIARKAN 100% TERBUKA LEPAS
    // Tanpa pagar/tembok penghalang agar pesawat Boeing 777F bebas bermanuver, pushback, dan terbang!

    // Garis Dermaga Utara & Bantalan Karet Penahan Truk (Bay 1-3 + Bay 4 Reject Return)
    const rubberMat = new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.95 });
    [-26, -5, 22, 27.5].forEach(dx => {
        [-1.85, 1.85].forEach(px => {
            const sidePad = new THREE.Mesh(new THREE.BoxGeometry(0.42, 3.8, 0.45), rubberMat);
            sidePad.position.set(dx + px, 2.3, -36.0);
            fenceGroup.add(sidePad);
        });
        const topPad = new THREE.Mesh(new THREE.BoxGeometry(4.12, 0.55, 0.45), rubberMat);
        topPad.position.set(dx, 4.25, -36.0);
        fenceGroup.add(topPad);
    });

    return fenceGroup;
}
layoutGroup.add(createPerimeterSecurityFence());

// ─────────────────────────────────────────────────────────────────────────────
// 3B. LINGKUNGAN BANDARA INTERNASIONAL NYATA (DUAL RUNWAY, TAXIWAY, ATC, TERMINAL PENUMPANG, HANGGAR MRO, LOGISTICS PARK & PEPOPOHONAN)
// Seluruh bangunan ditempatkan aman di luar koridor jalur truk (-46..42, -140..32) dan koridor terbang Boeing 777F (X=52..96, Z=0..-1050)
// ─────────────────────────────────────────────────────────────────────────────
let airportAtcRadarDish = null;
let airportAtcBeaconMesh = null;
let airportFollowMeCar = null;
const airportApproachStrobes = [];

function buildRealAirportSurroundings() {
    const env = new THREE.Group();

    const mAsphalt = new THREE.MeshStandardMaterial({ map: fineAsphaltTex, color: 0x1E293B, roughness: 0.88, metalness: 0.08 });
    const mApron = new THREE.MeshStandardMaterial({ map: tarmacTex, color: 0x475569, roughness: 0.84, metalness: 0.12 });
    const mShoulder = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.92 });
    const mYellow = new THREE.MeshBasicMaterial({ color: 0xFACC15 });
    const mWhite = new THREE.MeshBasicMaterial({ color: 0xF8FAFC });
    const mBlueLight = new THREE.MeshBasicMaterial({ color: 0x38BDF8 });
    const mRoofLight = new THREE.MeshStandardMaterial({ color: 0xE2E8F0, roughness: 0.45, metalness: 0.25 });
    const mRoofBlue = new THREE.MeshStandardMaterial({ color: 0x0EA5E9, roughness: 0.35, metalness: 0.28 });
    const mRoofDark = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.55, metalness: 0.4 });
    const mGlass = new THREE.MeshStandardMaterial({ color: 0x7DD3FC, roughness: 0.12, metalness: 0.55, transparent: true, opacity: 0.78 });
    const mWallWhite = new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.55, metalness: 0.15 });
    const mWallSlate = new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.65, metalness: 0.25 });
    const mTankWhite = new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.35, metalness: 0.3 });
    const mRed = new THREE.MeshStandardMaterial({ color: 0xDC2626, roughness: 0.4, metalness: 0.2 });

    // A. JARINGAN JALAN TOL AKSES BANDARA BERKELANJUTAN (Z = -140 s/d -640) + BUNDARAN LOGISTIK (Z = -220)
    const hwyLen = 500;
    const hwyMesh = new THREE.Mesh(new THREE.PlaneGeometry(24, hwyLen), mAsphalt);
    hwyMesh.rotation.x = -Math.PI / 2;
    hwyMesh.position.set(-4.0, -0.042, -140 - hwyLen / 2);
    hwyMesh.receiveShadow = true;
    env.add(hwyMesh);

    // Jalan Raya Lingkar Barat-Timur Landside (Z = -210, X = -270 s/d +38)
    const crossRoad = new THREE.Mesh(new THREE.PlaneGeometry(310, 16), mAsphalt);
    crossRoad.rotation.x = -Math.PI / 2;
    crossRoad.position.set(-116, -0.040, -210);
    crossRoad.receiveShadow = true;
    env.add(crossRoad);

    // Jalan Sekunder Zona Kargo & Logistik Sisi Barat (X = -72, Z = -210 s/d +45)
    const westLoopRoad = new THREE.Mesh(new THREE.PlaneGeometry(14, 260), mAsphalt);
    westLoopRoad.rotation.x = -Math.PI / 2;
    westLoopRoad.position.set(-72, -0.040, -80);
    westLoopRoad.receiveShadow = true;
    env.add(westLoopRoad);

    // Bundaran Taman Hijau Akses Gerbang Bandara (X = -4, Z = -210)
    const rbtOuter = new THREE.Mesh(new THREE.CircleGeometry(18, 28), mAsphalt);
    rbtOuter.rotation.x = -Math.PI / 2;
    rbtOuter.position.set(-4, -0.036, -210);
    const rbtIsland = new THREE.Mesh(new THREE.CylinderGeometry(8.5, 9.2, 0.35, 24), MAT.airfieldGrass);
    rbtIsland.position.set(-4, 0.14, -210);
    const rbtMonument = new THREE.Mesh(new THREE.ConeGeometry(2.2, 8.5, 6), mRoofBlue);
    rbtMonument.position.set(-4, 4.4, -210);
    env.add(rbtOuter, rbtIsland, rbtMonument);

    // Marka garis tengah putus-putus jalan tol akses selatan
    for (let z = -148; z >= -625; z -= 14) {
        if (z < -190 && z > -230) continue;
        const dash = new THREE.Mesh(new THREE.PlaneGeometry(0.26, 6.0), mYellow);
        dash.rotation.x = -Math.PI / 2;
        dash.position.set(-4.0, -0.025, z);
        env.add(dash);
    }

    // B. TAXIWAY PARALEL ALPHA, KONEKTOR, & RUNWAY KEDUA (RWY 36R di X = 250)
    // Taxiway Alpha (X = 148, lebar 18m, Z = -880 s/d +180)
    const twyAlpha = new THREE.Mesh(new THREE.PlaneGeometry(18, 1060), mAsphalt);
    twyAlpha.rotation.x = -Math.PI / 2;
    twyAlpha.position.set(148, -0.038, -350);
    twyAlpha.receiveShadow = true;
    const twyAlphaLine = new THREE.Mesh(new THREE.PlaneGeometry(0.32, 1045), mYellow);
    twyAlphaLine.rotation.x = -Math.PI / 2;
    twyAlphaLine.position.set(148, -0.024, -350);
    env.add(twyAlpha, twyAlphaLine);

    // Rapid-exit & cross taxiways menghubungkan RWY 36L (X=74) -> Taxiway Alpha (148) -> RWY 36R (250)
    [-855, -560, -300, -185, 90].forEach(tz => {
        const cross = new THREE.Mesh(new THREE.PlaneGeometry(180, 16), mAsphalt);
        cross.rotation.x = -Math.PI / 2;
        cross.position.set(162, -0.037, tz);
        cross.receiveShadow = true;
        const cl = new THREE.Mesh(new THREE.PlaneGeometry(172, 0.30), mYellow);
        cl.rotation.x = -Math.PI / 2;
        cl.position.set(162, -0.022, tz);
        env.add(cross, cl);
    });

    // Runway Kedua RWY 36R di Timur (X = 250, lebar 38m, panjang 1120m: Z = -880 s/d +240)
    const rwy2Len = 1120;
    const rwy2Z = -320;
    const rwy2 = new THREE.Mesh(new THREE.PlaneGeometry(38, rwy2Len), mAsphalt);
    rwy2.rotation.x = -Math.PI / 2;
    rwy2.position.set(250, -0.035, rwy2Z);
    rwy2.receiveShadow = true;
    env.add(rwy2);

    [-22.5, 22.5].forEach(sx => {
        const sh2 = new THREE.Mesh(new THREE.PlaneGeometry(7, rwy2Len), mShoulder);
        sh2.rotation.x = -Math.PI / 2;
        sh2.position.set(250 + sx, -0.038, rwy2Z);
        env.add(sh2);
    });
    [-17.2, 17.2].forEach(rx => {
        const el2 = new THREE.Mesh(new THREE.PlaneGeometry(0.55, rwy2Len - 14), mWhite);
        el2.rotation.x = -Math.PI / 2;
        el2.position.set(250 + rx, -0.02, rwy2Z);
        env.add(el2);
    });
    for (let rz = 220; rz >= -860; rz -= 22) {
        const d2 = new THREE.Mesh(new THREE.PlaneGeometry(0.85, 11), mWhite);
        d2.rotation.x = -Math.PI / 2;
        d2.position.set(250, -0.018, rz);
        env.add(d2);
    }
    [225, -868].forEach(thz => {
        for (let px = -14; px <= 14; px += 3.0) {
            if (Math.abs(px) < 1.5) continue;
            const b2 = new THREE.Mesh(new THREE.PlaneGeometry(1.45, 9), mWhite);
            b2.rotation.x = -Math.PI / 2;
            b2.position.set(250 + px, -0.016, thz);
            env.add(b2);
        }
    });

    // ALS Approach Lights berurutan di ujung utara RWY 36L (X=74) & RWY 36R (X=250)
    [74, 250].forEach(rwyX => {
        for (let idx = 0; idx < 7; idx++) {
            const az = -895 - idx * 24;
            const crossbar = new THREE.Mesh(new THREE.BoxGeometry(idx === 2 ? 16 : 6, 0.35, 0.45), mRoofDark);
            crossbar.position.set(rwyX, 0.2, az);
            const strobeMat = new THREE.MeshBasicMaterial({ color: 0xFFFFFF });
            const strobe = new THREE.Mesh(new THREE.SphereGeometry(0.45, 6, 6), strobeMat);
            strobe.position.set(rwyX, 0.55, az);
            airportApproachStrobes.push({ mat: strobeMat, idx });
            env.add(crossbar, strobe);
        }
    });

    // Garis panduan kuning Taxilane Apron (Stand 11L, 12R, 14 & East Passenger Concourse)
    [
        [105, -67, 0.3, 210],
        [188, -67, 0.3, 210],
    ].forEach(([lx, lz, lw, ll]) => {
        const line = new THREE.Mesh(new THREE.PlaneGeometry(lw, ll), mYellow);
        line.rotation.x = -Math.PI / 2;
        line.position.set(lx, -0.022, lz + ll / 2);
        env.add(line);
    });

    // Apron Timur & Taxiway Konektor Terminal Penumpang T3 (bebas di timur RWY 36R: X = 282..340, Z = -105..+105)
    const paxApron = new THREE.Mesh(new THREE.PlaneGeometry(58, 210), mApron);
    paxApron.rotation.x = -Math.PI / 2;
    paxApron.position.set(311, -0.042, 0);
    paxApron.receiveShadow = true;
    env.add(paxApron);
    [-82, 78].forEach(tz => {
        const paxConn = new THREE.Mesh(new THREE.PlaneGeometry(24, 16), mAsphalt);
        paxConn.rotation.x = -Math.PI / 2;
        paxConn.position.set(277, -0.037, tz);
        const paxCl = new THREE.Mesh(new THREE.PlaneGeometry(22, 0.3), mYellow);
        paxCl.rotation.x = -Math.PI / 2;
        paxCl.position.set(277, -0.022, tz);
        env.add(paxConn, paxCl);
    });
    const paxDropoffRoad = new THREE.Mesh(new THREE.PlaneGeometry(18, 220), mAsphalt);
    paxDropoffRoad.rotation.x = -Math.PI / 2;
    paxDropoffRoad.position.set(392, -0.04, 0);
    paxDropoffRoad.receiveShadow = true;
    env.add(paxDropoffRoad);

    // C. TERMINAL PENUMPANG UTAMA + 3 GARBARATA (Sisi Timur RWY 36R: X = 340..380, Z = -82..+82 — 100% BEBAS LANDASAN!)
    const paxGroup = new THREE.Group();
    const paxBase = new THREE.Mesh(new THREE.BoxGeometry(40, 13.5, 164), mWallWhite);
    paxBase.position.set(360, 6.75, 0);
    paxBase.receiveShadow = true;
    const paxGlass = new THREE.Mesh(new THREE.BoxGeometry(40.6, 8.5, 165), mGlass);
    paxGlass.position.set(360, 7.6, 0);
    // 5 Atap lengkung gelombang khas Terminal 3 Soekarno-Hatta / InJourney membentang sejajar North-South
    for (let i = 0; i < 5; i++) {
        const roofWing = new THREE.Mesh(new THREE.CylinderGeometry(18, 18, 38, 14, 1, false, 0, Math.PI), mRoofLight);
        roofWing.rotation.z = Math.PI / 2;
        roofWing.scale.set(0.32, 1.12, 0.86);
        roofWing.position.set(360, 13.5, -62 + i * 31);
        paxGroup.add(roofWing);
    }
    const paxBoard = makeMountedSignboard("TERMINAL PENUMPANG INTERNASIONAL T3", "DOMESTIK & INTERNASIONAL • INJOURNEY AIRPORTS", 38, 3.6, "#0F2942", "#BAE9F4");
    paxBoard.position.set(339.4, 15.8, 0);
    paxBoard.rotation.y = -Math.PI / 2;
    paxGroup.add(paxBase, paxGlass, paxBoard);

    // 3 Garbarata (Jetbridge) menghadap Apron Barat (-X) menuju pesawat di Stand Timur
    [-50, 0, 50].forEach(jz => {
        const rotunda = new THREE.Mesh(new THREE.CylinderGeometry(2.4, 2.4, 7.5, 12), mWallSlate);
        rotunda.position.set(338, 3.75, jz);
        const bridge = new THREE.Mesh(new THREE.BoxGeometry(20, 2.8, 2.6), mWallWhite);
        bridge.position.set(326, 5.1, jz);
        const bridgeGlass = new THREE.Mesh(new THREE.BoxGeometry(17, 1.4, 2.7), mGlass);
        bridgeGlass.position.set(326, 5.3, jz);
        const head = new THREE.Mesh(new THREE.BoxGeometry(3.8, 3.0, 3.2), mRoofDark);
        head.position.set(315.5, 5.1, jz);
        paxGroup.add(rotunda, bridge, bridgeGlass, head);
    });
    env.add(paxGroup);

    // D. PESAWAT KOMERSIAL STATIS DI STAND TETANGGA (agar Apron terasa ramai & nyata)
    function createStaticParkedJet(x, z, rotY, fuselageColor = 0xF8FAFC, tailColor = 0x0EA5E9, scale = 0.85) {
        const g = new THREE.Group();
        g.position.set(x, 0, z);
        g.rotation.y = rotY;
        g.scale.setScalar(scale);

        const fMat = new THREE.MeshStandardMaterial({ color: fuselageColor, roughness: 0.3, metalness: 0.35 });
        const tMat = new THREE.MeshStandardMaterial({ color: tailColor, roughness: 0.35, metalness: 0.25 });
        const wMat = new THREE.MeshStandardMaterial({ color: 0xE2E8F0, roughness: 0.35, metalness: 0.4 });
        const eMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.4, metalness: 0.65 });

        const body = new THREE.Mesh(new THREE.CylinderGeometry(2.1, 2.1, 29, 16), fMat);
        body.rotation.x = Math.PI / 2;
        body.position.set(0, 3.6, 0);
        const nose = new THREE.Mesh(new THREE.SphereGeometry(2.1, 14, 12), fMat);
        nose.scale.set(1, 1, 1.8);
        nose.position.set(0, 3.5, -14.5);
        const tailCone = new THREE.Mesh(new THREE.ConeGeometry(2.05, 8.5, 14), fMat);
        tailCone.rotation.x = Math.PI / 2;
        tailCone.position.set(0, 3.9, 18.2);
        const vStab = new THREE.Mesh(new THREE.BoxGeometry(0.32, 6.2, 5.2), tMat);
        vStab.position.set(0, 7.6, 17.5);
        vStab.rotation.x = -0.38;
        const hStab = new THREE.Mesh(new THREE.BoxGeometry(11.5, 0.25, 2.6), wMat);
        hStab.position.set(0, 4.4, 18.8);
        const wings = new THREE.Mesh(new THREE.BoxGeometry(33.5, 0.38, 4.6), wMat);
        wings.position.set(0, 3.0, 1.0);
        [-6.2, 6.2].forEach(ex => {
            const eng = new THREE.Mesh(new THREE.CylinderGeometry(0.95, 0.88, 3.4, 12), eMat);
            eng.rotation.x = Math.PI / 2;
            eng.position.set(ex, 2.1, -1.6);
            g.add(eng);
        });
        g.add(body, nose, tailCone, vStab, hStab, wings);
        return g;
    }
    // Stand 14: Widebody Freighter tetangga di timur Apron Kargo (antara Taxiway Alpha & RWY 36R)
    env.add(createStaticParkedJet(188, 22, Math.PI, 0xF8FAFC, 0x0284C7, 0.92));
    // Stand 16A & 16B (Garbarata Passenger Terminal T3): Dua pesawat penumpang parkir menghadap jetbridge timur
    env.add(createStaticParkedJet(300, -50, -Math.PI / 2, 0xFFFFFF, 0x0F766E, 0.78));
    env.add(createStaticParkedJet(300, 50, -Math.PI / 2, 0xF8FAFC, 0x1D4ED8, 0.76));

    // E. MENARA PENGAWAS ATC (AIR TRAFFIC CONTROL TOWER) IKONIK DI SELATAN TERMINAL (X = 24, Z = +52, TINGGI 56m)
    const atc = new THREE.Group();
    atc.position.set(24, 0, 52);
    const atcPlinth = new THREE.Mesh(new THREE.BoxGeometry(16, 4.5, 16), mWallSlate);
    atcPlinth.position.y = 2.25;
    const atcShaft = new THREE.Mesh(new THREE.CylinderGeometry(3.1, 4.5, 42, 12), mWallWhite);
    atcShaft.position.y = 25.5;
    const atcNeck = new THREE.Mesh(new THREE.CylinderGeometry(6.8, 3.4, 4.5, 12), mRoofDark);
    atcNeck.position.y = 48.0;
    const atcCab = new THREE.Mesh(new THREE.CylinderGeometry(7.8, 6.4, 5.2, 12), mGlass);
    atcCab.position.y = 52.6;
    const atcCap = new THREE.Mesh(new THREE.CylinderGeometry(5.5, 8.2, 2.4, 12), mRoofDark);
    atcCap.position.y = 56.2;
    const atcMast = new THREE.Mesh(new THREE.CylinderGeometry(0.25, 0.4, 7.0, 8), mWallSlate);
    atcMast.position.y = 60.5;
    airportAtcRadarDish = new THREE.Group();
    airportAtcRadarDish.position.set(0, 58.6, 0);
    const dishBar = new THREE.Mesh(new THREE.BoxGeometry(5.6, 1.1, 0.45), mRoofBlue);
    airportAtcRadarDish.add(dishBar);
    const bcnMat = new THREE.MeshBasicMaterial({ color: 0xEF4444 });
    airportAtcBeaconMesh = new THREE.Mesh(new THREE.SphereGeometry(0.55, 8, 8), bcnMat);
    airportAtcBeaconMesh.position.y = 64.2;
    atc.add(atcPlinth, atcShaft, atcNeck, atcCab, atcCap, atcMast, airportAtcRadarDish, airportAtcBeaconMesh);
    env.add(atc);

    // F. HANGGAR PERAWATAN PESAWAT MRO BESAR (X = -26, Z = +95)
    const hangar = new THREE.Group();
    hangar.position.set(-26, 0, 95);
    const hBody = new THREE.Mesh(new THREE.BoxGeometry(68, 17, 46), mWallWhite);
    hBody.position.y = 8.5;
    const hRoof = new THREE.Mesh(new THREE.CylinderGeometry(23.5, 23.5, 68, 16, 1, false, 0, Math.PI), mRoofBlue);
    hRoof.rotation.z = Math.PI / 2;
    hRoof.scale.set(0.32, 1, 1);
    hRoof.position.y = 17.0;
    const hDoorOpen = new THREE.Mesh(new THREE.BoxGeometry(1.0, 14.2, 34), new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.9 }));
    hDoorOpen.position.set(34.1, 7.1, 0);
    const hSign = makeMountedSignboard("GMF MRO HANGAR 04", "MAINTENANCE, REPAIR & OVERHAUL FACILITY", 28, 3.0, "#1E4E79", "#BAE9F4");
    hSign.position.set(34.2, 16.5, 0);
    hSign.rotation.y = Math.PI / 2;
    hangar.add(hBody, hRoof, hDoorOpen, hSign);
    env.add(hangar);
    // Apron penghubung hanggar ke apron utama
    const hApron = new THREE.Mesh(new THREE.PlaneGeometry(55, 56), mApron);
    hApron.rotation.x = -Math.PI / 2;
    hApron.position.set(22, -0.042, 95);
    env.add(hApron);

    // G. STASIUN PEMADAM KEBAKARAN BANDARA (ARFF PKP-PK) DI (X = 24, Z = -112)
    const arff = new THREE.Group();
    arff.position.set(24, 0, -112);
    const arffPad = new THREE.Mesh(new THREE.PlaneGeometry(34, 28), mApron);
    arffPad.rotation.x = -Math.PI / 2;
    arffPad.position.y = -0.036;
    const arffHall = new THREE.Mesh(new THREE.BoxGeometry(18, 7.5, 20), mWallWhite);
    arffHall.position.set(-5, 3.75, 0);
    const arffStripe = new THREE.Mesh(new THREE.BoxGeometry(18.3, 1.4, 20.3), mRed);
    arffStripe.position.set(-5, 6.2, 0);
    // 2 Truk Pemadam Kebakaran Bandara Merah Siaga
    [-4.5, 4.5].forEach(fz => {
        const ft = new THREE.Mesh(new THREE.BoxGeometry(7.2, 2.8, 2.7), mRed);
        ft.position.set(8.5, 1.5, fz);
        const ftCab = new THREE.Mesh(new THREE.BoxGeometry(2.1, 2.3, 2.5), mGlass);
        ftCab.position.set(11.4, 1.8, fz);
        arff.add(ft, ftCab);
    });
    arff.add(arffPad, arffHall, arffStripe);
    env.add(arff);

    // H. DEPOT BAHAN BAKAR AVTUR PERTAMINA AVIATION (X = 122, Z = -128 — aman di timur jauh RWY 36L, barat Taxiway Alpha)
    const fuelFarm = new THREE.Group();
    fuelFarm.position.set(122, 0, -128);
    const fuelPad = new THREE.Mesh(new THREE.PlaneGeometry(30, 34), mApron);
    fuelPad.rotation.x = -Math.PI / 2;
    fuelPad.position.y = -0.036;
    fuelFarm.add(fuelPad);
    [[-6, -7], [6, -7], [-6, 7], [6, 7]].forEach(([fx, fz]) => {
        const tank = new THREE.Mesh(new THREE.CylinderGeometry(4.4, 4.4, 8.2, 16), mTankWhite);
        tank.position.set(fx, 4.1, fz);
        const band = new THREE.Mesh(new THREE.CylinderGeometry(4.46, 4.46, 1.1, 16), mRoofBlue);
        band.position.set(fx, 6.8, fz);
        const bandRed = new THREE.Mesh(new THREE.CylinderGeometry(4.46, 4.46, 0.7, 16), mRed);
        bandRed.position.set(fx, 5.8, fz);
        fuelFarm.add(tank, band, bandRed);
    });
    env.add(fuelFarm);

    // I. KAWASAN PERKANTORAN LOGISTIK, BEA CUKAI & PARKIR TRUK SISI BARAT (X = -95 .. -175)
    function createLogisticsWarehouse(x, z, w, d, h, title, colorMat) {
        const lg = new THREE.Group();
        lg.position.set(x, 0, z);
        const pad = new THREE.Mesh(new THREE.PlaneGeometry(w + 18, d + 18), mApron);
        pad.rotation.x = -Math.PI / 2;
        pad.position.y = -0.04;
        const box = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mWallWhite);
        box.position.y = h / 2;
        const band = new THREE.Mesh(new THREE.BoxGeometry(w + 0.4, 1.6, d + 0.4), colorMat);
        band.position.y = h - 1.1;
        const glassBand = new THREE.Mesh(new THREE.BoxGeometry(w + 0.3, 3.2, d * 0.65), mGlass);
        glassBand.position.y = h * 0.45;
        const sign = makeMountedSignboard(title, "INTEGRATED LOGISTICS & CUSTOMS ZONE", Math.min(26, w * 0.75), 2.4, "#0F2942", "#BAE9F4");
        sign.position.set(w / 2 + 0.25, h - 1.2, 0);
        sign.rotation.y = Math.PI / 2;
        lg.add(pad, box, band, glassBand, sign);
        return lg;
    }
    env.add(createLogisticsWarehouse(-115, -18, 42, 54, 11.5, "BEA CUKAI & INTEGRATED CARGO WAREHOUSE", mRoofBlue));
    env.add(createLogisticsWarehouse(-118, -108, 40, 48, 10.5, "EXPRESS COURIER & FREIGHT FORWARDER HUB", new THREE.MeshStandardMaterial({ color: 0xD97706, roughness: 0.4 })));

    // Area Parkir Truk Staging & Mobil Staf di Sisi Barat Jalan Masuk
    const truckParkPad = new THREE.Mesh(new THREE.PlaneGeometry(46, 48), mAsphalt);
    truckParkPad.rotation.x = -Math.PI / 2;
    truckParkPad.position.set(-106, -0.036, -168);
    env.add(truckParkPad);
    // 4 Truk Kargo statis parkir rapi menunggu slot TAS
    for (let i = 0; i < 4; i++) {
        const px = -120 + i * 9;
        const pz = -168;
        const tBox = new THREE.Mesh(new THREE.BoxGeometry(2.5, 2.8, 7.6), mWallWhite);
        tBox.position.set(px, 1.9, pz);
        const tCab = new THREE.Mesh(new THREE.BoxGeometry(2.4, 2.4, 2.3), mRoofBlue);
        tCab.position.set(px, 1.5, pz + 5.1);
        env.add(tBox, tCab);
    }

    // Area Parkir Mobil Pengunjung & Staf dekat gerbang (X = -38, Z = -165)
    const carPark = new THREE.Mesh(new THREE.PlaneGeometry(36, 36), mAsphalt);
    carPark.rotation.x = -Math.PI / 2;
    carPark.position.set(-38, -0.036, -165);
    env.add(carPark);
    const carCols = [0xE2E8F0, 0x334155, 0x0284C7, 0xDC2626, 0x0F172A, 0x94A3B8];
    for (let r = 0; r < 2; r++) {
        for (let cIdx = 0; cIdx < 6; cIdx++) {
            const car = new THREE.Mesh(
                new THREE.BoxGeometry(1.9, 1.25, 4.1),
                new THREE.MeshStandardMaterial({ color: carCols[(r * 6 + cIdx) % carCols.length], roughness: 0.4 })
            );
            car.position.set(-50 + cIdx * 4.8, 0.72, -173 + r * 14);
            env.add(car);
        }
    }

    // J. WIND SOCK BANDARA (KANTONG ANGIN ORANYE-PUTIH) & RADAR CUACA DI TEPI RUNWAY (X = 44, Z = -195)
    const wsGroup = new THREE.Group();
    wsGroup.position.set(44, 0, -195);
    const wsPole = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.16, 7.5, 8), mWallWhite);
    wsPole.position.y = 3.75;
    const wsCone = new THREE.Mesh(new THREE.ConeGeometry(0.55, 2.8, 10), new THREE.MeshStandardMaterial({ color: 0xF97316, roughness: 0.5 }));
    wsCone.rotation.z = -Math.PI / 2;
    wsCone.position.set(1.5, 7.1, 0);
    wsGroup.add(wsPole, wsCone);
    env.add(wsGroup);

    // Marka Angka Runway Besar (36L & 36R) + Hold-Short Lines di cross-taxiways
    function addRunwayDesignator(rx, rz, text, rotY = 0) {
        const rc = document.createElement('canvas');
        rc.width = 256;
        rc.height = 256;
        const rctx = rc.getContext('2d');
        rctx.clearRect(0, 0, 256, 256);
        rctx.fillStyle = '#F8FAFC';
        rctx.font = '900 112px Barlow, Arial, sans-serif';
        rctx.textAlign = 'center';
        rctx.textBaseline = 'middle';
        rctx.fillText(text, 128, 128);
        const rTex = new THREE.CanvasTexture(rc);
        const rMesh = new THREE.Mesh(
            new THREE.PlaneGeometry(16, 18),
            new THREE.MeshBasicMaterial({ map: rTex, transparent: true, depthWrite: false })
        );
        rMesh.rotation.x = -Math.PI / 2;
        rMesh.rotation.z = rotY;
        rMesh.position.set(rx, -0.014, rz);
        env.add(rMesh);
    }
    addRunwayDesignator(74, -95, '36L');
    addRunwayDesignator(74, -844, '18R', Math.PI);
    addRunwayDesignator(250, 202, '36R');
    addRunwayDesignator(250, -844, '18L', Math.PI);

    // Gapura Selamat Datang Jalan Tol Bandara (X = -4, Z = -265)
    const tollArch = new THREE.Group();
    tollArch.position.set(-4, 0, -265);
    [-13.2, 13.2].forEach(px => {
        const pillar = new THREE.Mesh(new THREE.BoxGeometry(1.4, 9.2, 1.8), mWallWhite);
        pillar.position.set(px, 4.6, 0);
        const trim = new THREE.Mesh(new THREE.BoxGeometry(1.5, 1.4, 1.9), mRoofBlue);
        trim.position.set(px, 8.2, 0);
        tollArch.add(pillar, trim);
    });
    const gantryBeam = new THREE.Mesh(new THREE.BoxGeometry(28.0, 2.2, 1.8), mRoofDark);
    gantryBeam.position.set(0, 8.8, 0);
    const gantryBoard = makeMountedSignboard("SOEKARNO-HATTA CARGO & AIRPORT GATE", "AIRPORT LOGISTICS BOULEVARD • TMS ZONE", 22, 2.2, "#0F2942");
    gantryBoard.position.set(0, 8.8, -1.0);
    gantryBoard.rotation.y = Math.PI;
    const gantryBoardFront = makeMountedSignboard("THANK YOU FOR VISITING AIRPORT CARGO HUB", "OUTBOUND TOLL HIGHWAY", 22, 2.2, "#1E4E79");
    gantryBoardFront.position.set(0, 8.8, 1.0);
    tollArch.add(gantryBeam, gantryBoard, gantryBoardFront);
    env.add(tollArch);

    // K. LANSKAP PEPOPOHONAN TROPIS MULTI-SPESIES REALISTIS (PALEM KIPAS MELENGKUNG, TREMBESI RINDANG BERCABANG, CEMARA & POHON BUNGA)
    function createCurvedPalmFrondGeometry() {
        const segs = 7;
        const len = 4.3;
        const positions = [];
        const indices = [];
        for (let i = 0; i <= segs; i++) {
            const t = i / segs;
            const z = t * len;
            const yCenter = Math.sin(t * Math.PI * 0.72) * 1.15 - Math.pow(t, 2.2) * 1.55;
            const halfW = (i === segs) ? 0.02 : (0.14 + Math.sin(Math.pow(t, 0.55) * Math.PI) * 0.92);
            const wingDroop = halfW * 0.28;
            positions.push(-halfW, yCenter - wingDroop, z);
            positions.push(0, yCenter, z);
            positions.push(halfW, yCenter - wingDroop, z);
        }
        for (let i = 0; i < segs; i++) {
            const r = i * 3;
            const n = (i + 1) * 3;
            indices.push(r, n, r + 1, r + 1, n, n + 1);
            indices.push(r + 1, n + 1, r + 2, r + 2, n + 1, n + 2);
        }
        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        geo.setIndex(indices);
        geo.computeVertexNormals();
        return geo;
    }

    function createOrganicLeafClusterGeometry() {
        const geo = new THREE.IcosahedronGeometry(1.0, 2);
        const pos = geo.attributes.position;
        for (let i = 0; i < pos.count; i++) {
            const x = pos.getX(i);
            const y = pos.getY(i);
            const z = pos.getZ(i);
            const ripple = 1.0 + 0.16 * Math.sin(x * 4.2 + y * 3.1) * Math.cos(z * 4.4 - y * 2.1) + 0.08 * Math.cos((x + z) * 6.0);
            pos.setXYZ(i, x * ripple * 1.24, y * ripple * 0.72, z * ripple * 1.20);
        }
        geo.computeVertexNormals();
        return geo;
    }

    function createScallopedPineTierGeometry() {
        const geo = new THREE.ConeGeometry(1.0, 1.0, 9);
        const pos = geo.attributes.position;
        for (let i = 0; i < pos.count; i++) {
            const x = pos.getX(i);
            const y = pos.getY(i);
            const z = pos.getZ(i);
            if (y < 0.45) {
                const ang = Math.atan2(z, x);
                const rScale = 1.0 + 0.18 * Math.sin(ang * 5.0);
                pos.setXYZ(i, x * rScale, y - (rScale - 1.0) * 0.12, z * rScale);
            }
        }
        geo.computeVertexNormals();
        return geo;
    }

    function canPlantTree(x, z, pad = 4.0) {
        if (x > -62 - pad && x < 44 + pad && z > -145 - pad && z < 130 + pad) return false;
        if (x > 36 - pad && x < 228 + pad && z > -95 - pad && z < 150 + pad) return false;
        if (x > 46 - pad && x < 102 + pad && z > -1060 && z < 15) return false;
        if (x > 134 - pad && x < 162 + pad && z > -890 && z < 190) return false;
        if (x > 218 - pad && x < 282 + pad && z > -1060 && z < 254) return false;
        if (x > 276 - pad && x < 403 + pad && z > -115 - pad && z < 115 + pad) return false;
        if (x > -19 - pad && x < 11 + pad && z > -650 && z < -135) return false;
        const rDist = Math.hypot(x + 4, z + 210);
        if (rDist > 7.4 && rDist < 22 + pad) return false;
        if (x > -278 - pad && x < 44 + pad && z > -221 - pad && z < -199 + pad) return false;
        if (x > -82 - pad && x < -62 + pad && z > -220 && z < 55 + pad) return false;
        if (x > -152 - pad && x < -80 + pad && z > -196 - pad && z < 22 + pad) return false;
        if (x > -58 - pad && x < -18 + pad && z > -186 - pad && z < -144 + pad) return false;
        if (x > 105 - pad && x < 140 + pad && z > -148 - pad && z < -108 + pad) return false;
        if (x > 5 - pad && x < 43 + pad && z > -128 - pad && z < -96 + pad) return false;
        if (x > 70 && x < 278) {
            const crossZ = [-855, -560, -300, -185, 90];
            for (let k = 0; k < crossZ.length; k++) {
                if (Math.abs(z - crossZ[k]) < 14 + pad) return false;
            }
        }
        return true;
    }

    // K.1 — Pohon Palem Tropis Bandara (Batang + Crownshaft + 10 Pelepah Daun Melengkung Berdahan V)
    const palmSpots = [];
    for (let pz = -148; pz >= -620; pz -= 15) {
        if (pz < -184 && pz > -236) continue;
        if (Math.abs(pz - (-265)) < 8) continue;
        palmSpots.push([-19.2, pz], [11.2, pz]);
    }
    for (let k = 0; k < 8; k++) {
        const ang = (k / 8) * Math.PI * 2;
        palmSpots.push([-4 + Math.cos(ang) * 5.6, -210 + Math.sin(ang) * 5.6]);
    }
    // Boulevard Palem di depan Terminal Penumpang T3 sisi timur
    for (let pz = -88; pz <= 88; pz += 16) {
        palmSpots.push([406, pz]);
    }
    for (let px = -56; px <= 38; px += 19) {
        if (px > -24 && px < 16) continue;
        palmSpots.push([px, -142]);
    }

    if (palmSpots.length > 0) {
        const pTrunkGeo = new THREE.CylinderGeometry(0.19, 0.42, 8.6, 8);
        const pTrunkMat = new THREE.MeshStandardMaterial({ color: linearHex(0x6E4E37), roughness: 0.9 });
        const pShaftGeo = new THREE.CylinderGeometry(0.28, 0.23, 1.3, 7);
        const pShaftMat = new THREE.MeshStandardMaterial({ color: linearHex(0x36692A), roughness: 0.78 });
        const frondGeo = createCurvedPalmFrondGeometry();
        const frondMat = new THREE.MeshStandardMaterial({ color: 0xFFFFFF, roughness: 0.66, side: THREE.DoubleSide });

        const pTrunks = new THREE.InstancedMesh(pTrunkGeo, pTrunkMat, palmSpots.length);
        const pShafts = new THREE.InstancedMesh(pShaftGeo, pShaftMat, palmSpots.length);
        const pFronds = new THREE.InstancedMesh(frondGeo, frondMat, palmSpots.length * 10);
        const palmGreenOuter = [linearHex(0x1E6B34), linearHex(0x23783C), linearHex(0x185B2C)];
        const palmGreenInner = [linearHex(0x2C8A46), linearHex(0x35964E)];
        const pDum = new THREE.Object3D();

        palmSpots.forEach(([px, pz], i) => {
            const hSc = 0.90 + ((i * 13) % 5) * 0.08;
            const tiltX = (((i % 3) - 1) * 0.035);
            const tiltZ = ((((i + 1) % 3) - 1) * 0.035);
            const topY = 8.4 * hSc;

            pDum.position.set(px, topY / 2, pz);
            pDum.rotation.set(tiltX, i * 0.85, tiltZ);
            pDum.scale.set(hSc, hSc, hSc);
            pDum.updateMatrix();
            pTrunks.setMatrixAt(i, pDum.matrix);

            pDum.position.set(px + tiltZ * 2.2, topY + 0.3 * hSc, pz - tiltX * 2.2);
            pDum.rotation.set(tiltX, i * 0.85, tiltZ);
            pDum.scale.set(hSc, hSc, hSc);
            pDum.updateMatrix();
            pShafts.setMatrixAt(i, pDum.matrix);

            // 6 Pelepah Bawah Lebar Melengkung
            for (let f = 0; f < 6; f++) {
                const yaw = (f / 6) * Math.PI * 2 + (i * 0.43);
                pDum.position.set(px, topY + 0.5 * hSc, pz);
                pDum.rotation.set(0, yaw, 0);
                pDum.rotateX(0.16);
                pDum.scale.set(hSc * 1.05, hSc * 1.05, hSc * 1.05);
                pDum.updateMatrix();
                pFronds.setMatrixAt(i * 10 + f, pDum.matrix);
                pFronds.setColorAt(i * 10 + f, palmGreenOuter[(i + f) % palmGreenOuter.length]);
            }
            // 4 Pelepah Atas Muda Lebih Tegak
            for (let f = 0; f < 4; f++) {
                const yaw = (f / 4) * Math.PI * 2 + 0.4 + (i * 0.43);
                pDum.position.set(px, topY + 0.85 * hSc, pz);
                pDum.rotation.set(0, yaw, 0);
                pDum.rotateX(-0.36);
                pDum.scale.set(hSc * 0.82, hSc * 0.82, hSc * 0.82);
                pDum.updateMatrix();
                pFronds.setMatrixAt(i * 10 + 6 + f, pDum.matrix);
                pFronds.setColorAt(i * 10 + 6 + f, palmGreenInner[(i + f) % palmGreenInner.length]);
            }
        });
        pTrunks.instanceMatrix.needsUpdate = true;
        pShafts.instanceMatrix.needsUpdate = true;
        pFronds.instanceMatrix.needsUpdate = true;
        if (pFronds.instanceColor) pFronds.instanceColor.needsUpdate = true;
        env.add(pTrunks, pShafts, pFronds);
    }

    // K.2 — Pohon Peneduh Rindang Trembesi / Angsana (Batang Bercabang-Y + 5 Rumpun Tajuk Daun Berlapis)
    const shadeSpots = [];
    const pineSpots = [];
    function plantWoodland(x, z, indexHint = 0) {
        if (!canPlantTree(x, z, 4.2)) return;
        if (indexHint % 4 === 1) pineSpots.push([x, z]);
        else shadeSpots.push([x, z]);
    }

    let seedIdx = 0;
    // Boulevard Lingkar Barat, sekitar Logistics Park, Cargo Terminal & MRO Hangar
    for (let tx = -270; tx <= 34; tx += 15) {
        plantWoodland(tx, -193, seedIdx++);
        plantWoodland(tx, -229, seedIdx++);
    }
    for (let tz = -184; tz <= 125; tz += 15) {
        plantWoodland(-154, tz, seedIdx++);
        plantWoodland(-60, tz, seedIdx++);
    }
    for (let tx = -148; tx <= 25; tx += 15) {
        plantWoodland(tx, 138, seedIdx++);
    }

    // Sabuk Hutan Tropis Rindang Multi-Baris di Perimeter Barat, Selatan, Timur & Utara Jauh
    for (let tz = -620; tz <= 320; tz += 18) {
        const j1 = Math.sin(tz * 0.13) * 5.0;
        const j2 = Math.cos(tz * 0.17) * 5.5;
        plantWoodland(-205 + j1, tz, seedIdx++);
        plantWoodland(-228 - j2, tz + 8, seedIdx++);
        plantWoodland(-256 + j2, tz - 6, seedIdx++);
        plantWoodland(-288 + j1, tz + 10, seedIdx++);

        plantWoodland(424 + j1, tz, seedIdx++);
        plantWoodland(448 - j2, tz + 9, seedIdx++);
        plantWoodland(474 + j2, tz - 5, seedIdx++);
    }
    for (let tx = -260; tx <= 450; tx += 18) {
        const jz = Math.sin(tx * 0.14) * 5.0;
        plantWoodland(tx, 260 + jz, seedIdx++);
        plantWoodland(tx + 9, 282 - jz, seedIdx++);
        plantWoodland(tx - 6, 306 + jz, seedIdx++);
        plantWoodland(tx + 5, 332 - jz, seedIdx++);
    }
    // Gugusan Hutan Taman Hijau Utara (Antara Jalan Tol & RWY 36L) & Zona Timurnya Terminal T3
    for (let gx = -190; gx <= -28; gx += 22) {
        for (let gz = -250; gz >= -620; gz -= 24) {
            const ox = Math.sin(gx * 0.3 + gz * 0.2) * 7.0;
            const oz = Math.cos(gz * 0.25 - gx * 0.1) * 7.0;
            plantWoodland(gx + ox, gz + oz, seedIdx++);
        }
    }
    // Taman Kaki Bukit & Taman Kawasan Hotel Barat Daya
    for (let gx = -510; gx <= -310; gx += 28) {
        for (let gz = -560; gz <= -320; gz += 28) {
            const dHotel = (gx > -510 && gx < -325 && gz > -535 && gz < -375);
            if (dHotel && ((gx + gz) % 56 === 0)) continue;
            plantWoodland(gx + (gz % 9), gz + (gx % 7), seedIdx++);
        }
    }

    const organicLeafGeo = createOrganicLeafClusterGeometry();

    if (shadeSpots.length > 0) {
        const sTrunkGeo = new THREE.CylinderGeometry(0.36, 0.65, 4.4, 7);
        const sBranchGeo = new THREE.CylinderGeometry(0.14, 0.28, 3.6, 5);
        const sBarkMat = new THREE.MeshStandardMaterial({ color: linearHex(0x4E3422), roughness: 0.92 });
        const sLeafMat = new THREE.MeshStandardMaterial({ color: 0xFFFFFF, roughness: 0.82, metalness: 0.02 });

        const sTrunks = new THREE.InstancedMesh(sTrunkGeo, sBarkMat, shadeSpots.length);
        const sBranches = new THREE.InstancedMesh(sBranchGeo, sBarkMat, shadeSpots.length * 3);
        const sCrowns = new THREE.InstancedMesh(organicLeafGeo, sLeafMat, shadeSpots.length * 5);
        const dummy = new THREE.Object3D();

        const darkLeafPalette = [linearHex(0x134220), linearHex(0x164C25), linearHex(0x19542A)];
        const midLeafPalette = [linearHex(0x1B5E2E), linearHex(0x216E36), linearHex(0x26793D), linearHex(0x1E6533)];
        const sunLeafPalette = [linearHex(0x2D8845), linearHex(0x36964F), linearHex(0x3FA356)];

        shadeSpots.forEach(([tx, tz], idx) => {
            const sc = 0.90 + ((idx * 17) % 7) * 0.10;
            const rotY = ((idx * 1.41) % (Math.PI * 2));

            // Batang utama
            dummy.position.set(tx, 2.2 * sc, tz);
            dummy.rotation.set(0, rotY, 0);
            dummy.scale.set(sc, sc, sc);
            dummy.updateMatrix();
            sTrunks.setMatrixAt(idx, dummy.matrix);

            // 3 Dahan bercabang Y keluar menopang tajuk payung Trembesi
            for (let b = 0; b < 3; b++) {
                const bYaw = rotY + (b / 3) * Math.PI * 2;
                const bx = tx + Math.sin(bYaw) * 1.05 * sc;
                const bz = tz + Math.cos(bYaw) * 1.05 * sc;
                dummy.position.set(bx, 4.1 * sc, bz);
                dummy.rotation.set(0, bYaw, 0);
                dummy.rotateX(0.58);
                dummy.scale.set(sc, sc, sc);
                dummy.updateMatrix();
                sBranches.setMatrixAt(idx * 3 + b, dummy.matrix);
            }

            // Rumpun 0: Inti tajuk bawah lebar rindang (ternaungi lebih gelap)
            dummy.position.set(tx, 5.1 * sc, tz);
            dummy.rotation.set(0.05, rotY, -0.05);
            dummy.scale.set(sc * 3.15, sc * 2.15, sc * 3.10);
            dummy.updateMatrix();
            sCrowns.setMatrixAt(idx * 5 + 0, dummy.matrix);
            sCrowns.setColorAt(idx * 5 + 0, darkLeafPalette[idx % darkLeafPalette.length]);

            // Rumpun 1, 2, 3: Tiga mahkota samping melebar asimetris
            for (let k = 0; k < 3; k++) {
                const cYaw = rotY + (k / 3) * Math.PI * 2 + 0.35;
                const rad = (2.15 + (k % 2) * 0.45) * sc;
                dummy.position.set(tx + Math.sin(cYaw) * rad, (5.55 + (k % 2) * 0.45) * sc, tz + Math.cos(cYaw) * rad);
                dummy.rotation.set(0.1 * (k - 1), cYaw, -0.08);
                dummy.scale.set(sc * 2.45, sc * 1.75, sc * 2.40);
                dummy.updateMatrix();
                sCrowns.setMatrixAt(idx * 5 + 1 + k, dummy.matrix);
                sCrowns.setColorAt(idx * 5 + 1 + k, midLeafPalette[(idx + k) % midLeafPalette.length]);
            }

            // Rumpun 4: Puncak tajuk tersinari matahari hangat
            dummy.position.set(tx + Math.sin(rotY) * 0.35 * sc, 6.95 * sc, tz + Math.cos(rotY) * 0.35 * sc);
            dummy.rotation.set(-0.08, rotY + 1.2, 0.08);
            dummy.scale.set(sc * 2.25, sc * 1.65, sc * 2.20);
            dummy.updateMatrix();
            sCrowns.setMatrixAt(idx * 5 + 4, dummy.matrix);
            sCrowns.setColorAt(idx * 5 + 4, sunLeafPalette[idx % sunLeafPalette.length]);
        });
        sTrunks.instanceMatrix.needsUpdate = true;
        sBranches.instanceMatrix.needsUpdate = true;
        sCrowns.instanceMatrix.needsUpdate = true;
        if (sCrowns.instanceColor) sCrowns.instanceColor.needsUpdate = true;
        env.add(sTrunks, sBranches, sCrowns);
    }

    // K.2B — Pohon Cemara / Araucaria Tropis (3 Tingkat Kerucut Berlekuk Hijau Tua)
    if (pineSpots.length > 0) {
        const pineTrunkGeo = new THREE.CylinderGeometry(0.24, 0.46, 5.4, 6);
        const pineTrunkMat = new THREE.MeshStandardMaterial({ color: linearHex(0x452F21), roughness: 0.92 });
        const pineTierGeo = createScallopedPineTierGeometry();
        const pineLeafMat = new THREE.MeshStandardMaterial({ color: 0xFFFFFF, roughness: 0.84 });

        const pineTrunks = new THREE.InstancedMesh(pineTrunkGeo, pineTrunkMat, pineSpots.length);
        const pineTiers = new THREE.InstancedMesh(pineTierGeo, pineLeafMat, pineSpots.length * 3);
        const pineColors = [linearHex(0x104023), linearHex(0x15522D), linearHex(0x1C6537)];
        const pDum = new THREE.Object3D();

        pineSpots.forEach(([px, pz], idx) => {
            const sc = 0.95 + ((idx * 11) % 5) * 0.12;
            const rotY = idx * 0.95;

            pDum.position.set(px, 2.7 * sc, pz);
            pDum.rotation.set(0, rotY, 0);
            pDum.scale.set(sc, sc, sc);
            pDum.updateMatrix();
            pineTrunks.setMatrixAt(idx, pDum.matrix);

            [
                [5.0, 3.25, 4.4, 0],
                [7.6, 2.55, 4.0, 1],
                [10.0, 1.75, 3.6, 2],
            ].forEach(([ty, rad, ht, tIdx]) => {
                pDum.position.set(px, ty * sc, pz);
                pDum.rotation.set(0, rotY + tIdx * 0.65, 0);
                pDum.scale.set(rad * sc, ht * sc, rad * sc);
                pDum.updateMatrix();
                pineTiers.setMatrixAt(idx * 3 + tIdx, pDum.matrix);
                pineTiers.setColorAt(idx * 3 + tIdx, pineColors[(idx + tIdx) % pineColors.length]);
            });
        });
        pineTrunks.instanceMatrix.needsUpdate = true;
        pineTiers.instanceMatrix.needsUpdate = true;
        if (pineTiers.instanceColor) pineTiers.instanceColor.needsUpdate = true;
        env.add(pineTrunks, pineTiers);
    }

    // K.2C — Pohon Taman Berbunga Tropis (Tabebuia Kuning & Bougainvillea/Flamboyan di Gerbang, Bundaran & Boulevard)
    const flowerSpots = [
        [-22, -196, 0xF59E0B], [14, -196, 0xEC4899], [-22, -224, 0xEC4899], [14, -224, 0xF59E0B],
        [-22, -262, 0xF59E0B], [14, -262, 0xEF4444], [-55, -142, 0xEC4899], [36, -142, 0xF59E0B],
        [406, -98, 0xF59E0B], [406, -16, 0xEC4899], [406, 40, 0xF59E0B], [406, 98, 0xEF4444],
        [-90, -142, 0xF59E0B], [-145, -142, 0xEC4899], [-148, 32, 0xF59E0B], [-60, -135, 0xEC4899],
    ];
    if (flowerSpots.length > 0) {
        const fTrunkGeo = new THREE.CylinderGeometry(0.24, 0.42, 4.0, 6);
        const fTrunkMat = new THREE.MeshStandardMaterial({ color: linearHex(0x523726), roughness: 0.9 });
        const fGreenMat = new THREE.MeshStandardMaterial({ color: linearHex(0x1E6532), roughness: 0.84 });
        const fBlossomMat = new THREE.MeshStandardMaterial({ color: 0xFFFFFF, roughness: 0.72 });

        const fTrunks = new THREE.InstancedMesh(fTrunkGeo, fTrunkMat, flowerSpots.length);
        const fLeaves = new THREE.InstancedMesh(organicLeafGeo, fGreenMat, flowerSpots.length);
        const fBlooms = new THREE.InstancedMesh(organicLeafGeo, fBlossomMat, flowerSpots.length * 2);
        const fDum = new THREE.Object3D();

        flowerSpots.forEach(([fx, fz, fHex], i) => {
            const sc = 0.85 + (i % 3) * 0.1;
            const rotY = i * 1.1;

            fDum.position.set(fx, 2.0 * sc, fz);
            fDum.rotation.set(0, rotY, 0);
            fDum.scale.set(sc, sc, sc);
            fDum.updateMatrix();
            fTrunks.setMatrixAt(i, fDum.matrix);

            fDum.position.set(fx, 4.3 * sc, fz);
            fDum.rotation.set(0, rotY, 0);
            fDum.scale.set(2.3 * sc, 1.5 * sc, 2.3 * sc);
            fDum.updateMatrix();
            fLeaves.setMatrixAt(i, fDum.matrix);

            const bloomCol = linearHex(fHex);
            for (let b = 0; b < 2; b++) {
                const ang = rotY + b * 2.3;
                fDum.position.set(fx + Math.cos(ang) * 0.9 * sc, (4.9 + b * 0.45) * sc, fz + Math.sin(ang) * 0.9 * sc);
                fDum.rotation.set(0.1, ang, -0.1);
                fDum.scale.set(1.75 * sc, 1.2 * sc, 1.75 * sc);
                fDum.updateMatrix();
                fBlooms.setMatrixAt(i * 2 + b, fDum.matrix);
                fBlooms.setColorAt(i * 2 + b, bloomCol);
            }
        });
        fTrunks.instanceMatrix.needsUpdate = true;
        fLeaves.instanceMatrix.needsUpdate = true;
        fBlooms.instanceMatrix.needsUpdate = true;
        if (fBlooms.instanceColor) fBlooms.instanceColor.needsUpdate = true;
        env.add(fTrunks, fLeaves, fBlooms);
    }

    // K.3 — Semak Taman Hias & Pagar Tanaman Hidup Rapat (Bundaran, Median Parkir, T3 & Gerbang)
    const bushSpots = [];
    for (let k = 0; k < 20; k++) {
        const ang = (k / 20) * Math.PI * 2;
        bushSpots.push([-4 + Math.cos(ang) * 7.6, -210 + Math.sin(ang) * 7.6]);
    }
    for (let bx = -54; bx <= -22; bx += 4.2) {
        bushSpots.push([bx, -145], [bx, -185]);
    }
    for (let bz = -142; bz >= -190; bz -= 4.5) {
        bushSpots.push([-17.8, bz], [9.8, bz]);
    }
    for (let bz = -82; bz <= 82; bz += 6.5) {
        bushSpots.push([402.5, bz]);
    }
    if (bushSpots.length > 0) {
        const bMat = new THREE.MeshStandardMaterial({ color: 0xFFFFFF, roughness: 0.88 });
        const bushes = new THREE.InstancedMesh(organicLeafGeo, bMat, bushSpots.length);
        const bushPalette = [linearHex(0x1B5E30), linearHex(0x23733B), linearHex(0x2B8445)];
        const bDum = new THREE.Object3D();
        bushSpots.forEach(([bx, bz], i) => {
            bDum.position.set(bx, 0.72, bz);
            bDum.rotation.set(0, i * 0.7, 0);
            bDum.scale.set(1.35, 0.92, 1.30);
            bDum.updateMatrix();
            bushes.setMatrixAt(i, bDum.matrix);
            bushes.setColorAt(i, bushPalette[i % bushPalette.length]);
        });
        bushes.instanceMatrix.needsUpdate = true;
        if (bushes.instanceColor) bushes.instanceColor.needsUpdate = true;
        env.add(bushes);
    }

    // L. PERBUKITAN HIJAU ALAMI BERTINGKAT & KAWASAN BISNIS HOTEL BANDARA (TERKALIBRASI LINEAR GREEN)
    const hillSpecs = [
        [-780, -320, 260, 44, 220, 0x1E542E],
        [-910, 70,   320, 58, 280, 0x1A4B28],
        [-580, 520,  290, 48, 240, 0x225C33],
        [780,  260,  310, 54, 260, 0x1D502D],
        [860, -160,  280, 42, 240, 0x246036],
        [-840, -140, 210, 32, 190, 0x27683B],
    ];
    hillSpecs.forEach(([hx, hz, rx, hy, rz, hcol]) => {
        const hillGeo = new THREE.SphereGeometry(1, 20, 14, 0, Math.PI * 2, 0, Math.PI * 0.52);
        const hillMat = new THREE.MeshStandardMaterial({ color: linearHex(hcol), roughness: 0.96, metalness: 0.0 });
        const hill = new THREE.Mesh(hillGeo, hillMat);
        hill.position.set(hx, -2.0, hz);
        hill.scale.set(rx, hy, rz);
        env.add(hill);
    });

    // Gugusan Kawasan Hotel & Bisnis Bandara dengan Podium, Band Kaca & Atap Terang (X = -340..-490, Z = -385..-520)
    const skyDistrict = [
        [-360, -400, 36, 38, 32, 0x475569],
        [-415, -425, 28, 54, 28, 0x334155],
        [-340, -465, 42, 26, 36, 0x64748B],
        [-455, -385, 32, 34, 30, 0x1E4E79],
        [-490, -470, 38, 44, 34, 0x475569],
        [-385, -520, 44, 24, 32, 0x334155],
    ];
    skyDistrict.forEach(([sx, sz, sw, sh, sd, scol]) => {
        const bGroup = new THREE.Group();
        bGroup.position.set(sx, 0, sz);
        const b = new THREE.Mesh(
            new THREE.BoxGeometry(sw, sh, sd),
            new THREE.MeshStandardMaterial({ color: linearHex(scol), roughness: 0.45, metalness: 0.35 })
        );
        b.position.y = sh / 2 - 0.1;
        const winBand = new THREE.Mesh(
            new THREE.BoxGeometry(sw + 0.4, sh * 0.65, sd + 0.4),
            new THREE.MeshStandardMaterial({ color: linearHex(0x38BDF8), roughness: 0.2, metalness: 0.65, transparent: true, opacity: 0.65 })
        );
        winBand.position.y = sh * 0.52;
        const crownCap = new THREE.Mesh(
            new THREE.BoxGeometry(sw * 0.72, 2.2, sd * 0.72),
            mWallWhite
        );
        crownCap.position.y = sh + 1.0;
        bGroup.add(b, winBand, crownCap);
        env.add(bGroup);
    });

    // M. MOBIL PATROLI FOLLOW-ME APRON SISI TIMUR (BERPATROLI HALUS DI TEPI APRON X = 126)
    const fmGroup = new THREE.Group();
    const fmBody = new THREE.Mesh(new THREE.BoxGeometry(2.1, 1.35, 4.4), new THREE.MeshStandardMaterial({ color: 0xFACC15, roughness: 0.35 }));
    fmBody.position.y = 0.85;
    const fmCab = new THREE.Mesh(new THREE.BoxGeometry(1.9, 0.75, 2.0), mRoofDark);
    fmCab.position.set(0, 1.75, -0.2);
    const fmLight = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.25, 0.35), mBlueLight);
    fmLight.position.set(0, 2.22, -0.2);
    fmGroup.add(fmBody, fmCab, fmLight);
    fmGroup.position.set(126, 0, 0);
    airportFollowMeCar = fmGroup;
    env.add(fmGroup);

    layoutGroup.add(env);
}
buildRealAirportSurroundings();

// ─────────────────────────────────────────────────────────────────────────────
// ARSITEKTUR LENGKAP GEDUNG TERMINAL KARGO (ARCHITECTURAL TERMINAL STRUCTURE)
// ─────────────────────────────────────────────────────────────────────────────
function createModernTerminalArchitecture() {
    const archGroup = new THREE.Group();

    // 1. KANOPI DERMAGA TRUK (LANDSIDE DOCK CANTILEVER CANOPY)
    // Melindungi Truk di Bay 1, Bay 2, Bay 3 dari cuaca (Z = -35.75 s.d. -47.0, X = -36 s.d. 28)
    const canopyW = 66.0;
    const canopyD = 12.0;
    const canopyH = 7.2;
    const canopyGroup = new THREE.Group();
    canopyGroup.position.set(-4.0, canopyH, -41.75);

    // Atap Kanopi Metal Gelombang / Panel Insulasi
    const canopyRoof = new THREE.Mesh(new THREE.BoxGeometry(canopyW, 0.35, canopyD), MAT.metalDark);
    canopyRoof.castShadow = true;
    canopyRoof.receiveShadow = true;

    // Fascia Depan Kanopi dengan Garis Cyan InJourney
    const fasciaFront = new THREE.Mesh(new THREE.BoxGeometry(canopyW + 0.2, 0.75, 0.25), new THREE.MeshStandardMaterial({ color: 0x0A192F, roughness: 0.3 }));
    fasciaFront.position.set(0, 0, -canopyD / 2);
    const fasciaStripe = new THREE.Mesh(new THREE.BoxGeometry(canopyW + 0.3, 0.12, 0.27), MAT.injourneyTeal);
    fasciaStripe.position.set(0, -0.2, -canopyD / 2);

    // Rangka Baja Cantilever Penopang Kanopi
    for (let bx = -canopyW / 2 + 3.0; bx <= canopyW / 2 - 3.0; bx += 10.0) {
        const rafter = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.45, canopyD), MAT.metalDark);
        rafter.position.set(bx, -0.3, 0);
        // Strut diagonal penopang ke dinding
        const strut = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 5.2, 8), MAT.metalSilver);
        strut.rotation.x = Math.PI / 4;
        strut.position.set(bx, -1.8, canopyD / 2 - 1.8);
        canopyGroup.add(rafter, strut);

        // Lampu Downlight LED Recessed di Bawah Kanopi Dermaga
        const downlight = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 0.08, 12), new THREE.MeshBasicMaterial({ color: 0xFEF08A }));
        downlight.position.set(bx, -0.4, 0);
        canopyGroup.add(downlight);
    }


    canopyGroup.add(canopyRoof, fasciaFront, fasciaStripe);
    archGroup.add(canopyGroup);

    // 2. DINDING SISI BARAT BERTEKSTUR CLADDING (WEST EXTERIOR WALL di X = -50.0)
    // Menutup warehouse dari Z = -35.75 sampai Z = 29.0 (Panjang 64.75m, Tinggi 7.6m)
    const westWallGroup = new THREE.Group();
    westWallGroup.position.set(-50.0, 0, -3.375);

    // Base Plinth Beton Gelap Tahan Cuaca
    const westPlinth = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.8, 64.75), MAT.wallBasePlinth);
    westPlinth.position.set(0, 0.4, 0);
    westPlinth.receiveShadow = true;

    // Panel Sandwich Insulasi Arsitektural
    const westPanel = new THREE.Mesh(new THREE.BoxGeometry(0.4, 5.4, 64.75), MAT.wallPanel);
    westPanel.position.set(0, 3.5, 0);
    westPanel.receiveShadow = true;

    // Reveal Joint Garis Shadow Horizontal Metalik
    [2.0, 3.4, 4.8].forEach(jy => {
        const joint = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.04, 64.75), MAT.metalDark);
        joint.position.set(0, jy, 0);
        westWallGroup.add(joint);
    });

    // Parapet Atas InJourney Navy & Lis Cornice Teal
    const westParapet = new THREE.Mesh(new THREE.BoxGeometry(0.48, 1.4, 64.75), MAT.planeNavy);
    westParapet.position.set(0, 6.9, 0);
    const westCornice = new THREE.Mesh(new THREE.BoxGeometry(0.52, 0.14, 64.85), MAT.injourneyTeal);
    westCornice.position.set(0, 7.62, 0);
    westWallGroup.add(westPlinth, westPanel, westParapet, westCornice);

    // Pintu Darurat & Akses Mezzanine di Dinding Barat
    archGroup.add(westWallGroup);
    archGroup.add(createPersonnelDoor(-49.8, -12.0, Math.PI / 2, "PINTU DARURAT (EGRESS)"));
    archGroup.add(createPersonnelDoor(-49.8, 14.0, Math.PI / 2, "AKSES MEZZANINE"));

    // Signboard Megah Sisi Luar Dinding Barat Menghadap Akses Masuk
    const westSign = makeMountedSignboard("INJOURNEY LOGISTICS TERMINAL", "INTERNATIONAL AIR CARGO HUB & CUSTOMS", 22.0, 2.0, "#1E4E79");
    westSign.position.set(-50.35, 5.5, -3.375);
    westSign.rotation.y = -Math.PI / 2;
    signsGroup.add(westSign);

    // 3. DINDING SISI SELATAN DENGAN JENDELA CLERESTORY & SUN LOUVERS (SOUTH WALL di Z = 29.0)
    // Menutup dari X = -50.0 sampai X = 38.0 (Panjang 88m, Tinggi 7.6m)
    const southWallGroup = new THREE.Group();
    southWallGroup.position.set(-6.0, 0, 29.0);

    // Base Plinth Beton Gelap
    const southPlinth = new THREE.Mesh(new THREE.BoxGeometry(88.4, 0.8, 0.6), MAT.wallBasePlinth);
    southPlinth.position.set(0, 0.4, 0);
    southPlinth.receiveShadow = true;

    // Panel Dinding Cladding Bawah
    const southPanel = new THREE.Mesh(new THREE.BoxGeometry(88.0, 4.4, 0.4), MAT.wallPanel);
    southPanel.position.set(0, 3.0, 0);
    southPanel.receiveShadow = true;

    // Reveal Joint Garis Horizontal
    [1.8, 3.2, 4.6].forEach(jy => {
        const joint = new THREE.Mesh(new THREE.BoxGeometry(88.1, 0.04, 0.44), MAT.metalDark);
        joint.position.set(0, jy, 0);
        southWallGroup.add(joint);
    });

    // Jendela Clerestory Kaca Atas Dinding Selatan
    const southWin = new THREE.Mesh(new THREE.BoxGeometry(86.0, 1.6, 0.35), MAT.wallGlass);
    southWin.position.set(0, 6.0, 0);
    southWallGroup.add(southWin);

    // Mullions Vertikal Jendela Clerestory
    for (let wx = -42.0; wx <= 42.0; wx += 4.0) {
        const mullion = new THREE.Mesh(new THREE.BoxGeometry(0.12, 1.6, 0.38), MAT.metalDark);
        mullion.position.set(wx, 6.0, 0);
        southWallGroup.add(mullion);
    }

    // Sirip Kerai Penangkal Surya (Brise-Soleil Architectural Sun Louvers)
    [5.4, 5.8, 6.2, 6.6].forEach(ly => {
        const louverF = new THREE.Mesh(new THREE.BoxGeometry(86.2, 0.05, 0.55), MAT.metalSilver);
        louverF.position.set(0, ly, 0.38);
        southWallGroup.add(louverF);
    });

    // Parapet Atas Navy & Lis Cyan
    const southParapet = new THREE.Mesh(new THREE.BoxGeometry(88.2, 0.8, 0.48), MAT.planeNavy);
    southParapet.position.set(0, 7.2, 0);
    const southCornice = new THREE.Mesh(new THREE.BoxGeometry(88.4, 0.14, 0.52), MAT.injourneyTeal);
    southCornice.position.set(0, 7.62, 0);
    southWallGroup.add(southPlinth, southPanel, southParapet, southCornice);
    archGroup.add(southWallGroup);

    // Lampu Sorot Keamanan Exterior Wall-Pack di Dinding Selatan
    for (let lx = -40.0; lx <= 36.0; lx += 14.0) {
        const pack = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.25, 0.2), MAT.metalDark);
        pack.position.set(lx, 4.8, 29.25);
        const packLight = new THREE.Mesh(new THREE.PlaneGeometry(0.3, 0.12), new THREE.MeshBasicMaterial({ color: 0xFEF08A }));
        packLight.rotation.x = Math.PI / 3;
        packLight.position.set(lx, 4.75, 29.35);
        archGroup.add(pack, packLight);
    }

    // 4. DINDING SISI UDARA ARSITEKTURAL / EAST APRON WALL (EAST WALL di X = 38.0)
    // Tembok bangunan rapi memisahkan gudang indoor dengan apron (Z = -35.75 s.d. 29.0, Panjang Presisi 64.75m)
    // Sesuai batas arsitektural gedung tanpa menjorok/kelebihan keluar ke apron pesawat
    const eastWallGroup = new THREE.Group();
    eastWallGroup.position.set(38.0, 0, 0);

    // A. PILAR KOLOM STRUKTURAL SUDUT BANGUNAN (CORNER COLUMNS - RAPIH & PRESISI)
    // Menghubungkan dinding utara, selatan, dan timur secara rata tanpa celah/tonjolan
    const cornerMat = MAT.metalDark;
    const cornerPlinthMat = MAT.wallBasePlinth;
    const cornerCapMat = MAT.injourneyTeal;

    [-35.75, 29.0].forEach(cz => {
        // Kolom Baja Sudut (tinggi 7.7m)
        const cCol = new THREE.Mesh(new THREE.BoxGeometry(0.68, 7.7, 0.68), cornerMat);
        cCol.position.set(0, 3.85, cz);
        cCol.castShadow = true;
        cCol.receiveShadow = true;

        // Pedestal Dasar Beton Gelap
        const cPed = new THREE.Mesh(new THREE.BoxGeometry(0.86, 0.82, 0.86), cornerPlinthMat);
        cPed.position.set(0, 0.41, cz);
        cPed.receiveShadow = true;

        // Mahkota Penutup Atas Lis Cyan
        const cCap = new THREE.Mesh(new THREE.BoxGeometry(0.86, 0.16, 0.86), cornerCapMat);
        cCap.position.set(0, 7.63, cz);

        eastWallGroup.add(cCol, cPed, cCap);
    });

    // B. BALOK PARAPET FASIA ATAS & LIS CORNICE TEAL (MENERUS DARI UTARA KE SELATAN TEPAT 64.75m)
    // Ketinggian Y = 7.2m dan Y = 7.62m menyambung rata (flush 90-degree miter) dengan dinding selatan dan utara
    const eParapet = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.8, 64.75), MAT.planeNavy);
    eParapet.position.set(0, 7.2, -3.375);
    const eCornice = new THREE.Mesh(new THREE.BoxGeometry(0.52, 0.14, 64.75), MAT.injourneyTeal);
    eCornice.position.set(0, 7.62, -3.375);
    eastWallGroup.add(eParapet, eCornice);

    // C. SEGMEN TEMBOK UTARA (NORTH SECTION: Z = -35.75 s.d. Z = 4.5, Panjang 40.25m, Pusat Z = -15.625)
    const nSecLen = 40.25;
    const nSecCenterZ = -15.625;

    // Plinth Dasar Beton Gelap Tahan Cuaca
    const nPlinth = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.8, nSecLen), MAT.wallBasePlinth);
    nPlinth.position.set(0, 0.4, nSecCenterZ);
    nPlinth.receiveShadow = true;

    // Dinding Panel Cladding Komposit Putih/Off-White (Solid Architectural Wall Panel)
    const nPanel = new THREE.Mesh(new THREE.BoxGeometry(0.4, 4.4, nSecLen), MAT.wallPanel);
    nPanel.position.set(0, 3.0, nSecCenterZ);
    nPanel.receiveShadow = true;

    // Reveal Joint Garis Shadow Horizontal Metalik
    [1.8, 3.2, 4.6].forEach(jy => {
        const joint = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.04, nSecLen), MAT.metalDark);
        joint.position.set(0, jy, nSecCenterZ);
        eastWallGroup.add(joint);
    });

    // Jendela Kaca Clerestory / Apron Observation Ribbon Window
    const nWin = new THREE.Mesh(new THREE.BoxGeometry(0.35, 1.6, nSecLen - 0.75), MAT.wallGlass);
    nWin.position.set(0, 6.0, nSecCenterZ);
    eastWallGroup.add(nWin);

    // Mullions Vertikal Jendela Clerestory
    for (let wz = -34.0; wz <= 3.0; wz += 4.0) {
        const mullion = new THREE.Mesh(new THREE.BoxGeometry(0.38, 1.6, 0.12), MAT.metalDark);
        mullion.position.set(0, 6.0, wz);
        eastWallGroup.add(mullion);
    }

    // Sirip Kerai Penangkal Surya (Brise-Soleil Architectural Sun Louvers) Menghadap Apron
    [5.4, 5.8, 6.2, 6.6].forEach(ly => {
        const louver = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.05, nSecLen - 0.75), MAT.metalSilver);
        louver.position.set(0.38, ly, nSecCenterZ);
        eastWallGroup.add(louver);
    });

    eastWallGroup.add(nPlinth, nPanel);

    // D. SEGMEN TEMBOK SELATAN (SOUTH SECTION: Z = 11.5 s.d. Z = 29.0, Panjang 17.5m, Pusat Z = 20.25)
    const sSecLen = 17.5;
    const sSecCenterZ = 20.25;

    // Plinth Dasar Beton Gelap
    const sPlinth = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.8, sSecLen), MAT.wallBasePlinth);
    sPlinth.position.set(0, 0.4, sSecCenterZ);
    sPlinth.receiveShadow = true;

    // Dinding Panel Cladding Komposit Putih
    const sPanel = new THREE.Mesh(new THREE.BoxGeometry(0.4, 4.4, sSecLen), MAT.wallPanel);
    sPanel.position.set(0, 3.0, sSecCenterZ);
    sPanel.receiveShadow = true;

    // Reveal Joint Garis Horizontal
    [1.8, 3.2, 4.6].forEach(jy => {
        const joint = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.04, sSecLen), MAT.metalDark);
        joint.position.set(0, jy, sSecCenterZ);
        eastWallGroup.add(joint);
    });

    // Jendela Clerestory Kaca Atas
    const sWin = new THREE.Mesh(new THREE.BoxGeometry(0.35, 1.6, sSecLen - 0.5), MAT.wallGlass);
    sWin.position.set(0, 6.0, sSecCenterZ);
    eastWallGroup.add(sWin);

    // Mullions Vertikal
    for (let wz = 13.5; wz <= 27.0; wz += 4.0) {
        const mullion = new THREE.Mesh(new THREE.BoxGeometry(0.38, 1.6, 0.12), MAT.metalDark);
        mullion.position.set(0, 6.0, wz);
        eastWallGroup.add(mullion);
    }

    // Sirip Kerai Penangkal Surya Menghadap Apron
    [5.4, 5.8, 6.2, 6.6].forEach(ly => {
        const louver = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.05, sSecLen - 0.5), MAT.metalSilver);
        louver.position.set(0.38, ly, sSecCenterZ);
        eastWallGroup.add(louver);
    });

    eastWallGroup.add(sPlinth, sPanel);

    // E. GERBANG BUKAAN KARGO SISI UDARA (INTEGRATED AIRSIDE CARGO PORTAL: Z = 4.5 s.d. 11.5, Pusat Z = 8.0)
    // Jalur konveyor rol meluncur leluasa setinggi 4.8m tanpa hambatan fisik
    const portalSpan = 7.0;
    const portalZ = 8.0;

    // Tiang Portal Baja Pelindung & Bantalan Karet Pengaman
    [-portalSpan / 2, portalSpan / 2].forEach(pz => {
        const pPost = new THREE.Mesh(new THREE.BoxGeometry(0.52, 4.8, 0.52), MAT.metalDark);
        pPost.position.set(0, 2.4, portalZ + pz);
        const pBase = new THREE.Mesh(new THREE.BoxGeometry(0.72, 0.8, 0.72), MAT.wallBasePlinth);
        pBase.position.set(0, 0.4, portalZ + pz);
        // Garis Keselamatan Bahaya Kuning/Hitam pada Tiang Portal
        const pStripe = new THREE.Mesh(new THREE.BoxGeometry(0.54, 1.8, 0.54), MAT.yellowSafety);
        pStripe.position.set(0, 1.4, portalZ + pz);
        eastWallGroup.add(pPost, pBase, pStripe);
    });

    // Balok Lintel Ambang Pintu Gerbang (Lintel Beam di Y = 4.8m)
    const pLintel = new THREE.Mesh(new THREE.BoxGeometry(0.58, 0.5, portalSpan + 0.9), MAT.metalDark);
    pLintel.position.set(0, 4.8, portalZ);
    // Lis Strip Bahaya Reflektif Kuning
    const pLintelStripe = new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.1, portalSpan), MAT.yellowSafety);
    pLintelStripe.position.set(0, 4.8, portalZ);

    // Dinding Header Pengisi di Atas Gerbang (Y = 5.05 s.d. 6.8m)
    const pHeaderWall = new THREE.Mesh(new THREE.BoxGeometry(0.4, 1.75, portalSpan - 0.05), MAT.wallPanel);
    pHeaderWall.position.set(0, 5.925, portalZ);

    // Box Gulungan Pintu Rana Industri Otomatis (Overhead Roll-Up Shutter Housing)
    const pShutterDrum = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, portalSpan - 0.3, 24), MAT.metalSilver);
    pShutterDrum.rotateX(Math.PI / 2);
    pShutterDrum.position.set(0, 4.4, portalZ);

    // Tirai Pelindung PVC Bening Fleksibel
    const pPvc = new THREE.Mesh(
        new THREE.PlaneGeometry(portalSpan - 0.4, 0.9),
        new THREE.MeshStandardMaterial({ color: 0x93C5FD, transparent: true, opacity: 0.38, roughness: 0.1, side: THREE.DoubleSide })
    );
    pPvc.rotation.y = Math.PI / 2;
    pPvc.position.set(0, 4.0, portalZ);

    // Lampu Sinyal Status Hijau Siap Muat
    const pBeacon = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 0.22, 12), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    pBeacon.position.set(0.32, 5.25, portalZ);

    eastWallGroup.add(pLintel, pLintelStripe, pHeaderWall, pShutterDrum, pPvc, pBeacon);

    // F. PINTU AKSES PERSONEL OPERASIONAL SISI UDARA (AIRSIDE STAFF ACCESS)
    // Di Z = -12.0, pintu baja bersegel avsec lengkap dengan kanopi penahan hujan
    archGroup.add(createPersonnelDoor(37.9, -12.0, -Math.PI / 2, "AKSES APRON SISI UDARA"));

    // H. LAMPU SOROT KEAMANAN EXTERIOR WALL-PACK MENYOROT KE APRON
    [-30.0, -20.0, -6.0, 18.0, 26.0].forEach(lz => {
        const pack = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.25, 0.35), MAT.metalDark);
        pack.position.set(0.35, 4.8, lz);
        const packLight = new THREE.Mesh(new THREE.PlaneGeometry(0.12, 0.3), new THREE.MeshBasicMaterial({ color: 0xFEF08A }));
        packLight.rotation.y = -Math.PI / 3;
        packLight.position.set(0.46, 4.75, lz);
        eastWallGroup.add(pack, packLight);
    });

    archGroup.add(eastWallGroup);

    // 5. TERMINAL OPERATIONS CENTER (TOC) & AVSEC COMMAND MEZZANINE (LANTAI 2)
    // Ruang kontrol operasional modern di X = -48 s.d. -26, Z = 16 s.d. 28, Y = 3.6 s.d. 7.2
    const tocGroup = new THREE.Group();
    tocGroup.position.set(-37.0, 0, 22.0);

    // Texture Generator untuk Video Wall Pengawas TOC
    function createTocVideoWallTexture() {
        const c = document.createElement('canvas');
        c.width = 1024;
        c.height = 512;
        const ctx = c.getContext('2d');

        // Latar Belakang High-Tech Deep Navy Blue
        ctx.fillStyle = '#060D1A';
        ctx.fillRect(0, 0, 1024, 512);

        // Garis Kisi Grid HUD
        ctx.strokeStyle = '#0E2A47';
        ctx.lineWidth = 1;
        for (let x = 0; x < 1024; x += 32) {
            ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, 512); ctx.stroke();
        }
        for (let y = 0; y < 512; y += 32) {
            ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(1024, y); ctx.stroke();
        }

        // Header Bar Atas
        ctx.fillStyle = '#0A1C36';
        ctx.fillRect(0, 0, 1024, 48);
        ctx.fillStyle = '#1E4E79';
        ctx.fillRect(0, 44, 1024, 4);

        ctx.fillStyle = '#BAE9F4';
        ctx.font = 'bold 20px "Segoe UI", sans-serif';
        ctx.fillText('INJOURNEY CARGO TERMINAL • TOC CENTRAL DISPATCH & AVSEC COMMAND', 24, 32);

        ctx.fillStyle = '#10B981';
        ctx.font = 'bold 13px monospace';
        ctx.fillText('● SYSTEM STATUS: ONLINE | SECURITY: DEFCON GREEN | SCADA ACTIVE', 530, 32);

        // 6 Panel Monitor CCTV & Telemetri
        const monitors = [
            { x: 16,  y: 60, w: 312, h: 200, title: 'CAM-01 • INBOUND TRUCKS (BAY 1-3)', tag: 'REC 60FPS', col: '#1E4E79', type: 'cctv' },
            { x: 344, y: 60, w: 336, h: 200, title: 'RFID PORTAL • GS1 SSCC-18 AIDC', tag: 'VERIFIED', col: '#10B981', type: 'rfid' },
            { x: 696, y: 60, w: 312, h: 200, title: 'AVSEC DUAL-ENERGY X-RAY MATRIX', tag: 'CLEARED', col: '#F59E0B', type: 'xray' },
            { x: 16,  y: 280, w: 312, h: 216, title: 'ZONE 4 • ULD BUILD-UP RACKS', tag: 'OPTIMAL', col: '#BAE9F4', type: 'storage' },
            { x: 344, y: 280, w: 336, h: 216, title: 'SMART SCALE 15T TELEMETRY', tag: 'WEIGHT OK', col: '#A855F7', type: 'scale' },
            { x: 696, y: 280, w: 312, h: 216, title: 'AIRSIDE APRON • BOEING 777F', tag: 'STAND 12R', col: '#A1D0F7', type: 'flight' }
        ];

        monitors.forEach(m => {
            ctx.fillStyle = '#081426';
            ctx.fillRect(m.x, m.y, m.w, m.h);
            ctx.strokeStyle = '#1E3A5F';
            ctx.lineWidth = 2;
            ctx.strokeRect(m.x, m.y, m.w, m.h);

            ctx.fillStyle = '#0F2744';
            ctx.fillRect(m.x + 2, m.y + 2, m.w - 4, 26);
            ctx.fillStyle = m.col;
            ctx.font = 'bold 12px monospace';
            ctx.fillText(m.title, m.x + 10, m.y + 19);

            ctx.fillStyle = '#065F46';
            ctx.fillRect(m.x + m.w - 82, m.y + 5, 76, 20);
            ctx.fillStyle = '#34D399';
            ctx.font = 'bold 10px monospace';
            ctx.fillText(m.tag, m.x + m.w - 76, m.y + 19);

            if (m.type === 'cctv') {
                ctx.fillStyle = '#0F172A';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.strokeStyle = 'rgba(56, 189, 248, 0.4)';
                ctx.strokeRect(m.x + 20, m.y + 46, m.w - 40, m.h - 68);
                ctx.fillStyle = '#BAE9F4';
                ctx.font = '11px monospace';
                ctx.fillText('LIVE DOCK FEED • 3 TRUCKS ACTIVE', m.x + 28, m.y + 70);
                ctx.fillText('BAY 1: B 9281 XX [DOCKED]', m.x + 28, m.y + 92);
                ctx.fillText('BAY 2: B 9482 XX [ACTIVE]', m.x + 28, m.y + 114);
                ctx.fillText('BAY 3: B 9812 XX [STANDBY]', m.x + 28, m.y + 136);
            } else if (m.type === 'rfid') {
                ctx.fillStyle = '#092520';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.fillStyle = '#10B981';
                ctx.font = 'bold 12px monospace';
                ctx.fillText('AIDC RFID SENSOR ARRAY', m.x + 25, m.y + 65);
                ctx.font = '11px monospace';
                ctx.fillText('SSCC: 389201948201928410', m.x + 25, m.y + 88);
                ctx.fillText('EPC: Gen2 UHF 920.5 MHz', m.x + 25, m.y + 110);
                ctx.fillText('SIGNAL STRENGTH: -42 dBm [STRONG]', m.x + 25, m.y + 132);
                ctx.fillText('VALIDATION: MATCHED WITH MANIFEST', m.x + 25, m.y + 154);
            } else if (m.type === 'xray') {
                ctx.fillStyle = '#261C09';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.fillStyle = '#F59E0B';
                ctx.font = 'bold 12px monospace';
                ctx.fillText('DUAL-ENERGY SPECTRUM', m.x + 25, m.y + 65);
                ctx.font = '11px monospace';
                ctx.fillText('ORGANIC DENSITY: 1.14 g/cm³', m.x + 25, m.y + 88);
                ctx.fillText('Z-EFFECTIVE NUMBER: 7.42', m.x + 25, m.y + 110);
                ctx.fillText('THREAT LEVEL: 0 / NO ANOMALY', m.x + 25, m.y + 132);
                ctx.fillText('ETD TRACE: NEGATIVE [PASS]', m.x + 25, m.y + 154);
            } else if (m.type === 'storage') {
                ctx.fillStyle = '#081D33';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.fillStyle = '#BAE9F4';
                ctx.font = 'bold 12px monospace';
                ctx.fillText('ULD MATRIX STORAGE', m.x + 25, m.y + 65);
                ctx.font = '11px monospace';
                ctx.fillText('CONTAINER TYPE: AKE / LD3', m.x + 25, m.y + 90);
                ctx.fillText('CAPACITY: 4.3 m³ / 1588 KG', m.x + 25, m.y + 115);
                ctx.fillText('CENTER OF GRAVITY: BALANCED', m.x + 25, m.y + 140);
                ctx.fillText('SLOT: A-04 [READY FOR SCALE]', m.x + 25, m.y + 165);
            } else if (m.type === 'scale') {
                ctx.fillStyle = '#1A0C2E';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.fillStyle = '#C084FC';
                ctx.font = 'bold 12px monospace';
                ctx.fillText('DIGITAL 15T LOAD CELLS', m.x + 25, m.y + 65);
                ctx.font = 'bold 20px monospace';
                ctx.fillStyle = '#E9D5FF';
                ctx.fillText('GROSS: 350.0 KG', m.x + 25, m.y + 105);
                ctx.font = '11px monospace';
                ctx.fillStyle = '#C084FC';
                ctx.fillText('TARE WEIGHT: 82.0 KG (ULD)', m.x + 25, m.y + 135);
                ctx.fillText('NET CARGO: 268.0 KG', m.x + 25, m.y + 155);
                ctx.fillText('TOLERANCE: WITHIN LIMITS [PASS]', m.x + 25, m.y + 175);
            } else if (m.type === 'flight') {
                ctx.fillStyle = '#091E36';
                ctx.fillRect(m.x + 10, m.y + 36, m.w - 20, m.h - 48);
                ctx.fillStyle = '#BAE9F4';
                ctx.font = 'bold 12px monospace';
                ctx.fillText('FLIGHT OPS • GA-777F / ACF', m.x + 25, m.y + 65);
                ctx.font = '11px monospace';
                ctx.fillText('DESTINATION: NRT / TOKYO', m.x + 25, m.y + 90);
                ctx.fillText('LOAD SHEET: ELECTRONIC RELEASED', m.x + 25, m.y + 115);
                ctx.fillText('DECK POS: 12R MAIN PAIRED', m.x + 25, m.y + 140);
                ctx.fillText('STATUS: AIRSIDE LOADING ACTIVE', m.x + 25, m.y + 165);
            }
        });

        const tex = new THREE.CanvasTexture(c);
        return tex;
    }

    const videoWallTex = createTocVideoWallTexture();

    // 1. STRUKTUR LANTAI MEZZANINE (RAISED ACCESS HIGH-TECH SLATE FLOOR)
    // Rangka Baja Perimeter I-Beam
    const tocFrame = new THREE.Mesh(new THREE.BoxGeometry(22.4, 0.45, 12.4), MAT.metalDark);
    tocFrame.position.set(0, 3.4, 0);

    // Lantai Anti-Statis Dark Slate
    const tocFloorMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.65, metalness: 0.25 });
    const tocFloor = new THREE.Mesh(new THREE.BoxGeometry(22.0, 0.15, 12.0), tocFloorMat);
    tocFloor.position.set(0, 3.65, 0);
    tocFloor.receiveShadow = true;

    // Lis Strip Bahaya Kuning di Sepanjang Bibir Depan Mezzanine
    const tocEdgeStrip = new THREE.Mesh(new THREE.BoxGeometry(22.1, 0.08, 0.15), MAT.yellowSafety);
    tocEdgeStrip.position.set(0, 3.68, -6.0);

    tocGroup.add(tocFrame, tocFloor, tocEdgeStrip);

    // 2. 6 PILAR STRUKTURAL PENYANGGA BAJA DENGAN PEDESTAL CRASH BARRIER
    const tocColMat = MAT.metalDark;
    const tocPedMat = MAT.wallBasePlinth;
    [
        [-10.2, -5.5], [0, -5.5], [10.2, -5.5],
        [-10.2, 5.5], [0, 5.5], [10.2, 5.5]
    ].forEach(([cx, cz]) => {
        // Kolom Baja Tubular
        const col = new THREE.Mesh(new THREE.BoxGeometry(0.5, 3.6, 0.5), tocColMat);
        col.position.set(cx, 1.8, cz);
        col.castShadow = true;
        // Pedestal Beton Tahan Benturan
        const ped = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.8, 0.85), tocPedMat);
        ped.position.set(cx, 0.4, cz);
        // Garis Reflektif Keselamatan Kuning
        const stripe = new THREE.Mesh(new THREE.BoxGeometry(0.87, 0.16, 0.87), MAT.yellowSafety);
        stripe.position.set(cx, 0.75, cz);
        tocGroup.add(col, ped, stripe);
    });

    // 3. FASAD KACA OBSERVASI MENARA KONTROL (PENGGANTI KACA KOSONG LAMA)
    // Dinding Knee-wall Spandrel di Bawah Kaca
    const spandrel = new THREE.Mesh(new THREE.BoxGeometry(22.0, 0.75, 0.25), MAT.wallPanel);
    spandrel.position.set(0, 4.05, -5.95);

    // Balok Header Parapet Atas Navy & Lis InJourney Teal
    const tocHeader = new THREE.Mesh(new THREE.BoxGeometry(22.2, 0.45, 0.3), MAT.planeNavy);
    tocHeader.position.set(0, 7.0, -5.95);
    const tocCornice = new THREE.Mesh(new THREE.BoxGeometry(22.3, 0.12, 0.32), MAT.injourneyTeal);
    tocCornice.position.set(0, 7.22, -5.95);

    // Kaca Observasi Tempered Jernih Tinted Biru Modern
    const tocGlassMat = new THREE.MeshStandardMaterial({
        color: 0xBAE6FD,
        transparent: true,
        opacity: 0.38,
        roughness: 0.05,
        metalness: 0.15,
        side: THREE.DoubleSide
    });
    const tocObsGlass = new THREE.Mesh(new THREE.BoxGeometry(21.8, 2.5, 0.08), tocGlassMat);
    tocObsGlass.position.set(0, 5.65, -5.95);

    // Mullions Baja Hitam Arsitektural Menara Kontrol
    [-9.0, -5.4, -1.8, 1.8, 5.4, 9.0].forEach(mx => {
        const mullion = new THREE.Mesh(new THREE.BoxGeometry(0.14, 2.5, 0.22), MAT.metalDark);
        mullion.position.set(mx, 5.65, -5.95);
        tocGroup.add(mullion);
    });

    // Transom Bar Horizontal Pembagi Kaca
    const transom = new THREE.Mesh(new THREE.BoxGeometry(21.9, 0.08, 0.18), MAT.metalDark);
    transom.position.set(0, 5.5, -5.95);

    tocGroup.add(spandrel, tocHeader, tocCornice, tocObsGlass, transom);

    // 4. DINDING BELAKANG AKUSTIK & DINDING SAMPING MEZZANINE
    // Dinding Belakang (South Wall Interior Lining)
    const backWall = new THREE.Mesh(new THREE.BoxGeometry(21.8, 3.5, 0.3), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
    backWall.position.set(0, 5.45, 5.9);
    // Dinding Samping Barat
    const westWall = new THREE.Mesh(new THREE.BoxGeometry(0.3, 3.5, 11.8), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
    westWall.position.set(-10.9, 5.45, 0);

    // Dinding Samping Timur (Menghubungkan ke Bordes Landing & Pintu Masuk Tangga)
    const eastPlinth = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.8, 12.0), MAT.wallBasePlinth);
    eastPlinth.position.set(10.9, 4.0, 0);
    // Segmen Dinding Depan Pintu (Z = -6.0 s.d. 2.15, Panjang 8.15m)
    const eastWallFront = new THREE.Mesh(new THREE.BoxGeometry(0.3, 3.5, 8.15), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
    eastWallFront.position.set(10.9, 5.45, -1.925);
    // Segmen Dinding Belakang Pintu (Z = 3.85 s.d. 6.0, Panjang 2.15m)
    const eastWallBack = new THREE.Mesh(new THREE.BoxGeometry(0.3, 3.5, 2.15), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
    eastWallBack.position.set(10.9, 5.45, 4.925);
    // Dinding Lintel di Atas Pintu (Z = 2.15 s.d. 3.85)
    const eastDoorLintel = new THREE.Mesh(new THREE.BoxGeometry(0.3, 1.0, 1.7), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
    eastDoorLintel.position.set(10.9, 6.7, 3.0);

    // Kusen Pintu Akses Keamanan AVSEC (Presisi di Samping Bordes Tangga pada Z = 3.0)
    const eastDoorFrame = new THREE.Mesh(new THREE.BoxGeometry(0.35, 2.5, 1.6), MAT.metalDark);
    eastDoorFrame.position.set(10.9, 4.9, 3.0);
    const eastDoorLeaf = new THREE.Mesh(new THREE.BoxGeometry(0.12, 2.38, 1.45), new THREE.MeshStandardMaterial({ color: 0x0A192F, roughness: 0.5, metalness: 0.5 }));
    eastDoorLeaf.position.set(10.9, 4.84, 3.0);
    const eastDoorGlass = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.85, 0.35), tocGlassMat);
    eastDoorGlass.position.set(10.9, 5.2, 3.0);
    const eastPushBar = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, 0.9), MAT.metalSilver);
    eastPushBar.position.set(10.98, 4.65, 3.0);

    // RFID Card Reader & Lampu Indikator Akses Hijau
    const badgeReader = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.18, 0.12), MAT.metalDark);
    badgeReader.position.set(11.08, 4.8, 2.1);
    const badgeLed = new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.04, 0.04), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    badgeLed.position.set(11.12, 4.85, 2.1);

    tocGroup.add(backWall, westWall, eastPlinth, eastWallFront, eastWallBack, eastDoorLintel, eastDoorFrame, eastDoorLeaf, eastDoorGlass, eastPushBar, badgeReader, badgeLed);

    // 5. COMMAND VIDEO WALL RAKSASA DI DINDING BELAKANG (BERKILAU REALISTIS)
    const videoWallMat = new THREE.MeshBasicMaterial({ map: videoWallTex });
    const videoWall = new THREE.Mesh(new THREE.BoxGeometry(14.0, 2.4, 0.1), videoWallMat);
    videoWall.position.set(0, 5.5, 5.72);
    // Bezel Bingkai Aluminium Gelap Video Wall
    const videoBezel = new THREE.Mesh(new THREE.BoxGeometry(14.2, 2.55, 0.08), MAT.metalDark);
    videoBezel.position.set(0, 5.5, 5.74);
    tocGroup.add(videoBezel, videoWall);

    // 6. MEJA KONSOL KONTROL OPERATOR WORKSTATION LENGKAP
    const deskMat = new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.5, metalness: 0.4 });
    const deskLegMat = MAT.metalDark;
    const screenMat = new THREE.MeshBasicMaterial({ color: 0x0284C7 });

    // Baris 1: Meja Konsol Depan (Panjang 12.0m, Z = -2.5)
    const deskFront = new THREE.Mesh(new THREE.BoxGeometry(12.0, 0.1, 1.4), deskMat);
    deskFront.position.set(0, 4.45, -2.5);
    // Kaki Meja & Panel Modesty
    const deskModesty = new THREE.Mesh(new THREE.BoxGeometry(11.8, 0.65, 0.08), deskMat);
    deskModesty.position.set(0, 4.08, -1.9);
    [-5.6, -1.8, 1.8, 5.6].forEach(dx => {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.72, 1.3), deskLegMat);
        leg.position.set(dx, 4.08, -2.5);
        tocGroup.add(leg);
    });
    tocGroup.add(deskFront, deskModesty);

    // 4 Unit Monitor Layar Lebar Ganda di Baris Depan
    [-4.5, -1.5, 1.5, 4.5].forEach(mx => {
        // Monitor Kiri
        const monL = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.52, 0.05), screenMat);
        monL.position.set(mx - 0.45, 4.88, -2.8);
        monL.rotation.y = 0.18;
        const standL = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.08, 0.35, 8), MAT.metalDark);
        standL.position.set(mx - 0.45, 4.62, -2.8);
        // Monitor Kanan
        const monR = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.52, 0.05), screenMat);
        monR.position.set(mx + 0.45, 4.88, -2.8);
        monR.rotation.y = -0.18;
        const standR = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.08, 0.35, 8), MAT.metalDark);
        standR.position.set(mx + 0.45, 4.62, -2.8);
        // Keyboard & Mouse
        const kb = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.02, 0.22), MAT.metalDark);
        kb.position.set(mx, 4.51, -2.35);

        // Kursi Kerja Putar Ergonomis
        const chairSeat = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.1, 0.55), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 }));
        chairSeat.position.set(mx, 4.25, -1.35);
        const chairBack = new THREE.Mesh(new THREE.BoxGeometry(0.58, 0.65, 0.1), new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.8 }));
        chairBack.position.set(mx, 4.65, -1.05);
        const chairBase = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.35, 0.45, 5), MAT.metalDark);
        chairBase.position.set(mx, 3.95, -1.35);

        tocGroup.add(monL, standL, monR, standR, kb, chairSeat, chairBack, chairBase);
    });

    // Baris 2: Meja Supervisor di Tengah (Z = 1.2, Panjang 6.0m)
    const deskSup = new THREE.Mesh(new THREE.BoxGeometry(6.0, 0.1, 1.2), deskMat);
    deskSup.position.set(0, 4.45, 1.5);
    const supModesty = new THREE.Mesh(new THREE.BoxGeometry(5.8, 0.65, 0.08), deskMat);
    supModesty.position.set(0, 4.08, 2.05);
    [-2.7, 2.7].forEach(dx => {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.72, 1.1), deskLegMat);
        leg.position.set(dx, 4.08, 1.5);
        tocGroup.add(leg);
    });
    // Monitor Supervisor Layar Lengkung Ultrawide
    const supMon = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.6, 0.06), new THREE.MeshBasicMaterial({ color: 0x38BDF8 }));
    supMon.position.set(0, 4.95, 1.3);
    const supStand = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.15, 0.4, 8), MAT.metalDark);
    supStand.position.set(0, 4.65, 1.3);
    // Kursi Eksekutif Supervisor
    const supChairSeat = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.12, 0.65), new THREE.MeshStandardMaterial({ color: 0x0A192F }));
    supChairSeat.position.set(0, 4.25, 2.3);
    const supChairBack = new THREE.Mesh(new THREE.BoxGeometry(0.68, 0.8, 0.12), new THREE.MeshStandardMaterial({ color: 0x0A192F }));
    supChairBack.position.set(0, 4.75, 2.65);
    const supChairBase = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.4, 0.45, 5), MAT.metalDark);
    supChairBase.position.set(0, 3.95, 2.3);

    tocGroup.add(deskSup, supModesty, supMon, supStand, supChairSeat, supChairBack, supChairBase);

    // 7. RAK SERVER TELEKOMUNIKASI & SCADA (KABINET SERVER 19 INCH DI SUDUT BARAT)
    [-8.5, -9.6].forEach(rx => {
        const rackFrame = new THREE.Mesh(new THREE.BoxGeometry(0.85, 2.4, 0.95), new THREE.MeshStandardMaterial({ color: 0x0F172A, metalness: 0.7, roughness: 0.3 }));
        rackFrame.position.set(rx, 4.9, 4.2);
        const rackGlass = new THREE.Mesh(new THREE.PlaneGeometry(0.75, 2.2), new THREE.MeshBasicMaterial({ color: 0x1E3A8A, transparent: true, opacity: 0.5 }));
        rackGlass.position.set(rx, 4.9, 3.72);
        // Lampu LED Server Berkedip
        for (let l = 0; l < 8; l++) {
            const led = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.03, 0.02), new THREE.MeshBasicMaterial({ color: (l % 2 === 0) ? 0x10B981 : 0x38BDF8 }));
            led.position.set(rx - 0.25 + (l % 4) * 0.16, 4.1 + Math.floor(l / 4) * 0.4, 3.71);
            tocGroup.add(led);
        }
        tocGroup.add(rackFrame, rackGlass);
    });

    // 8. PETUGAS OPERASIONAL TOC (DISPATCH SUPERVISOR & OPERATOR DI MEJA)
    function createTocPerson(px, pz, py = 3.65, rotY = 0, isStanding = false) {
        const person = new THREE.Group();
        person.position.set(px, py, pz);
        person.rotation.y = rotY;

        const legMat = new THREE.MeshStandardMaterial({ color: 0x0D1C42 });
        let legLPivot = null, legRPivot = null;
        if (isStanding) {
            [-0.12, 0.12].forEach((lx, idx) => {
                const piv = new THREE.Group();
                piv.position.set(lx, 0.95, 0);
                const lMesh = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.95, 0.24), legMat);
                lMesh.position.y = -0.45;
                piv.add(lMesh);
                person.add(piv);
                if (idx === 0) legLPivot = piv; else legRPivot = piv;
            });
        } else {
            const legs = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.65, 0.32), legMat);
            legs.position.y = 0.35;
            person.add(legs);
        }

        // Kemeja Putih Seragam Dinas AVSEC / Airport Ops
        const upperGroup = new THREE.Group();
        upperGroup.position.y = isStanding ? 1.35 : 0.95;
        const torso = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.75, 0.36), new THREE.MeshStandardMaterial({ color: 0xF8FAFC }));
        // Dasi Biru / Epaulet Pundak
        const tie = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.45, 0.04), new THREE.MeshStandardMaterial({ color: 0x0284C7 }));
        tie.position.set(0, 0.05, 0.19);
        const headGroup = new THREE.Group();
        headGroup.position.y = 0.5;
        const head = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.3, 0.28), new THREE.MeshStandardMaterial({ color: 0xFDE047, roughness: 0.8 }));
        const hair = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.12, 0.3), new THREE.MeshStandardMaterial({ color: 0x1E293B }));
        hair.position.y = 0.15;
        const headset = new THREE.Mesh(new THREE.BoxGeometry(0.34, 0.08, 0.18), MAT.metalDark);
        headset.position.y = 0.03;
        headGroup.add(head, hair, headset);
        upperGroup.add(torso, tie, headGroup);

        person.add(upperGroup);
        person.userData.anim = {
            baseY: py,
            legL: legLPivot,
            legR: legRPivot,
            head: headGroup,
            upper: upperGroup,
            baseRotY: rotY
        };
        return person;
    }

    // 2 Petugas: 1 Operator Sedang Memantau di Meja, 1 Supervisor Berjalan Memantau TOC
    const tocOp1 = createTocPerson(-1.5, -1.8, 3.65, Math.PI, false);
    const tocOp2 = createTocPerson(1.5, -1.8, 3.65, Math.PI, false);
    const tocSup = createTocPerson(2.2, 0.8, 3.65, -0.4, true);
    tocGroup.add(tocOp1, tocOp2, tocSup);
    ambientWorkers.push(
        { group: tocOp1, mode: 'desk', phase: 0.3 },
        { group: tocOp2, mode: 'desk', phase: 2.1 },
        { group: tocSup, mode: 'patrol', waypoints: [[-2.4, 0.9, Math.PI], [3.6, 0.9, Math.PI]], speed: 0.95, dwellSec: 2.4, idx: 0, progress: 0, wait: 0.5, stridePhase: 0 }
    );

    // 9. PLAFON DROP CEILING DENGAN 8 PANEL LAMPU LED TERANG
    const tocCeilMat = new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.8 });
    const tocCeil = new THREE.Mesh(new THREE.BoxGeometry(22.0, 0.18, 12.0), tocCeilMat);
    tocCeil.position.set(0, 7.2, 0);
    tocGroup.add(tocCeil);

    // Panel Lampu LED Recessed Plafon (Memberi Cahaya Mewah ke Dalam Ruangan)
    [
        [-7.0, -3.0], [0.0, -3.0], [7.0, -3.0],
        [-7.0, 0.0],  [0.0, 0.0],  [7.0, 0.0],
        [-4.0, 3.5],  [4.0, 3.5]
    ].forEach(([lx, lz]) => {
        const lightBox = new THREE.Mesh(new THREE.PlaneGeometry(1.8, 0.8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        lightBox.rotation.x = Math.PI / 2;
        lightBox.position.set(lx, 7.1, lz);
        // Diffuser Frame
        const lightFrame = new THREE.Mesh(new THREE.BoxGeometry(1.9, 0.04, 0.9), MAT.metalDark);
        lightFrame.position.set(lx, 7.11, lz);
        tocGroup.add(lightBox, lightFrame);
    });

    // 10. TANGGA AKSES BAJA INDUSTRI KOKOH DENGAN BORDES LANDING & DOUBLE HANDRAIL
    // Tangga naik dari lantai dasar (Z = -4.5) lurus menuju Bordes Landing Lantai 2 (Z = 1.5 s.d. 4.5) di depan Pintu TOC (Z = 3.0)
    const stairGroup = new THREE.Group();
    stairGroup.position.set(11.85, 0, 0);

    const numSteps = 16;
    const stairRise = 3.65;
    const stairRun = 6.0;
    const stairZStart = -4.5;
    const stairZEnd = 1.5;
    const stairSlopeLen = Math.hypot(stairRise, stairRun); // ~7.023m
    const stairAngle = Math.atan2(stairRise, stairRun);    // ~0.5464 rad (~31.3 deg)
    const stairMidY = stairRise / 2;                      // 1.825m
    const stairMidZ = (stairZStart + stairZEnd) / 2;       // -1.5m

    // A. STRINGER BAJA KANAL C GANDA (KIRI & KANAN - KEMIRINGAN TEPAT MENGIKUTI ANAK TANGGA)
    [-0.64, 0.64].forEach(sx => {
        const stringer = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.32, stairSlopeLen + 0.35), MAT.metalDark);
        stringer.position.set(sx, stairMidY, stairMidZ);
        stringer.rotation.x = -stairAngle;
        stairGroup.add(stringer);
    });

    // B. 16 ANAK TANGGA BAJA DENGAN SAFETY NOSING KUNING & RISER TERTUTUP
    for (let s = 0; s < numSteps; s++) {
        const t = (s + 0.5) / numSteps;
        const stepY = t * stairRise;
        const stepZ = stairZStart + t * stairRun;

        // Plat Tapak Anak Tangga Anti-Selip
        const tread = new THREE.Mesh(new THREE.BoxGeometry(1.22, 0.05, 0.40), MAT.metalSilver);
        tread.position.set(0, stepY, stepZ);

        // Strip Lis Kuning Keselamatan di Tepi Depan Tapak
        const nosing = new THREE.Mesh(new THREE.BoxGeometry(1.23, 0.055, 0.07), MAT.yellowSafety);
        nosing.position.set(0, stepY, stepZ - 0.17);

        // Plat Vertikal Riser Penutup Celah Bawah
        const riser = new THREE.Mesh(new THREE.BoxGeometry(1.22, 0.22, 0.03), MAT.metalDark);
        riser.position.set(0, stepY - 0.11, stepZ - 0.19);

        stairGroup.add(tread, nosing, riser);
    }

    // C. RAILING PENGAMAN GANDA KUNING KESELAMATAN (HANDRAIL ATAS & TENGAH SEJAJAR TANGGA)
    const cosA = Math.cos(stairAngle);
    const sinA = Math.sin(stairAngle);

    [-0.68, 0.68].forEach(rx => {
        // Handrail Atas (Tinggi 1.05m tegak lurus kemiringan)
        const h1 = 1.05;
        const hRailTop = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.06, stairSlopeLen + 0.4), MAT.yellowSafety);
        hRailTop.position.set(rx, stairMidY + h1 * cosA, stairMidZ - h1 * sinA);
        hRailTop.rotation.x = -stairAngle;

        // Railing Tengah (Tinggi 0.52m tegak lurus kemiringan)
        const h2 = 0.52;
        const hRailMid = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, stairSlopeLen + 0.4), MAT.yellowSafety);
        hRailMid.position.set(rx, stairMidY + h2 * cosA, stairMidZ - h2 * sinA);
        hRailMid.rotation.x = -stairAngle;

        stairGroup.add(hRailTop, hRailMid);

        // Tiang Stanchion Vertikal Baja
        for (let k = 0; k <= 4; k++) {
            const u = k / 4;
            const py = u * stairRise;
            const pz = stairZStart + u * stairRun;
            const post = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.08, 0.05), MAT.metalDark);
            post.position.set(rx, py + 0.54, pz);
            stairGroup.add(post);
        }
    });

    // D. BORDES LANDING PLATFORM LANTAI 2 (Z = 1.5 s.d. 4.5, Tepat di Depan Pintu TOC Z = 3.0)
    // Lantai Bordes Rata dengan Lantai TOC (Y = 3.65m)
    const landingFrame = new THREE.Mesh(new THREE.BoxGeometry(1.5, 0.2, 3.0), MAT.metalDark);
    landingFrame.position.set(0, 3.55, 3.0);
    const landingDeck = new THREE.Mesh(new THREE.BoxGeometry(1.46, 0.02, 2.96), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.7 }));
    landingDeck.position.set(0, 3.66, 3.0);
    // Pilar Penyangga Baja Bordes ke Lantai Bawah
    const landingCol = new THREE.Mesh(new THREE.BoxGeometry(0.28, 3.55, 0.28), MAT.metalDark);
    landingCol.position.set(0.6, 1.775, 4.35);

    // Guardrail Pengaman Sisi Luar Bordes (Sisi Timur: X = +0.7, Z = 1.5 s.d. 4.5)
    const gTopE = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.06, 3.05), MAT.yellowSafety);
    gTopE.position.set(0.7, 4.7, 3.0);
    const gMidE = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, 3.05), MAT.yellowSafety);
    gMidE.position.set(0.7, 4.18, 3.0);
    const gKickE = new THREE.Mesh(new THREE.BoxGeometry(0.03, 0.12, 3.0), MAT.metalDark);
    gKickE.position.set(0.7, 3.73, 3.0);
    [1.5, 3.0, 4.5].forEach(pz => {
        const p = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.08, 0.05), MAT.metalDark);
        p.position.set(0.7, 4.2, pz);
        stairGroup.add(p);
    });

    // Guardrail Pengaman Ujung Selatan Bordes (Z = +4.5, X = -0.7 s.d. +0.7)
    const gTopS = new THREE.Mesh(new THREE.BoxGeometry(1.44, 0.06, 0.06), MAT.yellowSafety);
    gTopS.position.set(0, 4.7, 4.5);
    const gMidS = new THREE.Mesh(new THREE.BoxGeometry(1.44, 0.04, 0.04), MAT.yellowSafety);
    gMidS.position.set(0, 4.18, 4.5);
    const gKickS = new THREE.Mesh(new THREE.BoxGeometry(1.44, 0.12, 0.03), MAT.metalDark);
    gKickS.position.set(0, 3.73, 4.5);
    [-0.7, 0].forEach(px => {
        const p = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.08, 0.05), MAT.metalDark);
        p.position.set(px, 4.2, 4.5);
        stairGroup.add(p);
    });

    stairGroup.add(landingFrame, landingDeck, landingCol, gTopE, gMidE, gKickE, gTopS, gMidS, gKickS);

    // E. LANDING PAD DASAR & BOLLARD KESELAMATAN (LANTAI DASAR Z = -5.0)
    const basePad = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.1, 1.4), MAT.wallBasePlinth);
    basePad.position.set(0, 0.05, -5.1);
    [-0.78, 0.78].forEach(bx => {
        const b = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.95, 12), MAT.yellowSafety);
        b.position.set(bx, 0.475, -5.2);
        const bStrip = new THREE.Mesh(new THREE.CylinderGeometry(0.085, 0.085, 0.18, 12), MAT.metalDark);
        bStrip.position.set(bx, 0.7, -5.2);
        stairGroup.add(b, bStrip);
    });

    stairGroup.add(basePad);
    tocGroup.add(stairGroup);

    // 11. PAPAN NAMA ARSITEKTURAL RAMPING FLUSH MOUNTED DI HEADER (TIDAK MENGHALANGI KACA)
    const tocSign = makeMountedSignboard("TOC OPERATIONS CENTER", "AVSEC DISPATCH & AIRPORT CARGO CONTROL", 10.0, 0.75, "#1E4E79");
    tocSign.position.set(0, 7.0, -6.12);
    tocGroup.add(tocSign);

    archGroup.add(tocGroup);

    // 6. RANGKA KUDA-KUDA ATAP BAJA (OVERHEAD STEEL ROOF TRUSSES & UTILITIES)
    // Bentang Kuda-kuda Baja di Y = 8.4m
    [-28.0, -14.0, 0.0, 14.0].forEach(tz => {
        const trussGroup = new THREE.Group();
        trussGroup.position.set(-6.0, 8.4, tz);

        const chordT = new THREE.Mesh(new THREE.BoxGeometry(88.0, 0.18, 0.18), MAT.metalDark);
        chordT.position.y = 0.6;
        const chordB = new THREE.Mesh(new THREE.BoxGeometry(88.0, 0.18, 0.18), MAT.metalDark);
        chordB.position.y = -0.6;
        trussGroup.add(chordT, chordB);

        for (let tx = -42.0; tx <= 42.0; tx += 4.0) {
            const diag = new THREE.Mesh(new THREE.BoxGeometry(0.1, 1.4, 0.1), MAT.metalSilver);
            diag.rotation.z = Math.PI / 4;
            diag.position.set(tx, 0, 0);
            trussGroup.add(diag);
        }

        // Lampu Industri Gantung High-Bay UFO LED
        [-28.0, -8.0, 12.0, 28.0].forEach(lx => {
            const cable = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 1.2, 6), MAT.metalDark);
            cable.position.set(lx, -1.2, 0);
            const ufo = new THREE.Mesh(new THREE.CylinderGeometry(0.55, 0.35, 0.22, 16), MAT.metalDark);
            ufo.position.set(lx, -1.8, 0);
            const bulb = new THREE.Mesh(new THREE.CircleGeometry(0.48, 16), new THREE.MeshBasicMaterial({ color: 0xF8FAFC }));
            bulb.rotation.x = Math.PI / 2;
            bulb.position.set(lx, -1.92, 0);
            trussGroup.add(cable, ufo, bulb);
        });

        // Pipa Sprinkler Pemadam Kebakaran Merah (Fire Sprinkler Main Pipe)
        const sprinklerPipe = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 88.0, 8), MAT.redHazard);
        sprinklerPipe.rotateZ(Math.PI / 2);
        sprinklerPipe.position.set(0, -0.3, 0.2);
        trussGroup.add(sprinklerPipe);

        archGroup.add(trussGroup);
    });

    // 7. SALURAN VENTILASI UDARA SPIRAL HVAC (SPIRAL AIR DUCTS & DIFFUSERS)
    [-14.0, 7.0].forEach(dz => {
        const ductGroup = new THREE.Group();
        ductGroup.position.set(-6.0, 7.6, dz);

        // Pipa Utama Spiral Duct Perak
        const mainDuct = new THREE.Mesh(new THREE.CylinderGeometry(0.4, 0.4, 82.0, 16), MAT.metalSilver);
        mainDuct.rotateZ(Math.PI / 2);
        ductGroup.add(mainDuct);

        // Register Diffuser Drop Down Setiap 14 Meter
        for (let dx = -35.0; dx <= 35.0; dx += 14.0) {
            const drop = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.18, 0.6, 12), MAT.metalSilver);
            drop.position.set(dx, -0.35, 0);
            const diffuser = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.08, 0.7), MAT.metalDark);
            diffuser.position.set(dx, -0.68, 0);
            ductGroup.add(drop, diffuser);
        }
        archGroup.add(ductGroup);
    });

    // 8. KIPAS ANGIN INDUSTRI RAKSASA HVLS (HIGH-VOLUME LOW-SPEED CEILING FANS)
    function createIndustrialHVLSFan(fx, fz, fy = 7.9) {
        const fanGroup = new THREE.Group();
        fanGroup.position.set(fx, fy, fz);

        // Batang Gantung & Housing Motor Listrik
        const dropRod = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 1.2, 8), MAT.metalDark);
        dropRod.position.y = 0.6;
        const motorHousing = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.42, 0.35, 16), MAT.metalDark);
        motorHousing.position.y = 0;
        const motorCap = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.38, 0.12, 16), MAT.injourneyTeal);
        motorCap.position.y = -0.2;
        fanGroup.add(dropRod, motorHousing, motorCap);

        // Rotor Kipas Berputar (6 Bilah Sayap Aerodinamis Diameter 6.4 Meter)
        const rotor = new THREE.Group();
        rotor.position.y = -0.22;
        const numBlades = 6;
        const bladeRadius = 3.2;

        for (let b = 0; b < numBlades; b++) {
            const bAngle = (b / numBlades) * Math.PI * 2;
            const bladeArm = new THREE.Group();
            bladeArm.rotation.y = bAngle;

            // Bilah Aluminium Aerofoil
            const blade = new THREE.Mesh(new THREE.BoxGeometry(bladeRadius, 0.02, 0.24), MAT.metalSilver);
            blade.position.set(bladeRadius / 2 + 0.25, 0, 0);
            blade.rotation.x = 0.14;

            // Winglet Kuning Keselamatan di Ujung Bilah
            const winglet = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.18, 0.25), MAT.yellowSafety);
            winglet.position.set(bladeRadius + 0.28, 0.06, 0);

            bladeArm.add(blade, winglet);
            rotor.add(bladeArm);
        }
        fanGroup.add(rotor);
        hvlsFans.push(rotor);
        return fanGroup;
    }

    // 2 Unit Kipas HVLS di Zona Gudang Barat dan Zona Gudang Timur
    archGroup.add(createIndustrialHVLSFan(-20.0, -10.0));
    archGroup.add(createIndustrialHVLSFan(12.0, 5.0));

    return archGroup;
}
layoutGroup.add(createModernTerminalArchitecture());

// ─────────────────────────────────────────────────────────────────────────────
// DENAH MARKA LANTAI INDUSTRI LENGKAP (EPOXY SAFETY WALKWAYS & HATCHING)
// ─────────────────────────────────────────────────────────────────────────────
// Helper 3D Industrial Equipment Builders
function createSafetyBollard(x, z) {
    const bg = new THREE.Group();
    bg.position.set(x, 0, z);

    const post = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 1.25, 16), MAT.yellowSafety);
    post.position.y = 0.625;

    [0.75, 0.95].forEach(sy => {
        const stripe = new THREE.Mesh(new THREE.CylinderGeometry(0.125, 0.125, 0.1, 16), MAT.hazardBlack);
        stripe.position.y = sy;
        bg.add(stripe);
    });

    const dome = new THREE.Mesh(new THREE.SphereGeometry(0.12, 16, 8, 0, Math.PI * 2, 0, Math.PI / 2), MAT.yellowSafety);
    dome.position.y = 1.25;

    bg.add(post, dome);
    return bg;
}

function createColumnFireStation(colX, colZ) {
    const fg = new THREE.Group();
    fg.position.set(colX, 0, colZ);

    const body = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 0.55, 12), new THREE.MeshStandardMaterial({ color: 0xDC2626, metalness: 0.3, roughness: 0.3 }));
    body.position.set(0.32, 1.4, 0);

    const valve = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.12, 8), MAT.metalSilver);
    valve.position.set(0.32, 1.72, 0);
    const hose = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 0.45, 6), MAT.metalDark);
    hose.position.set(0.38, 1.45, 0);

    const sign = new THREE.Mesh(new THREE.PlaneGeometry(0.28, 0.28), new THREE.MeshBasicMaterial({ color: 0xDC2626 }));
    sign.position.set(0.33, 1.88, 0);
    sign.rotation.y = Math.PI / 2;

    fg.add(body, valve, hose, sign);
    return fg;
}

function createHandPalletJack(x, z, rotY) {
    const pj = new THREE.Group();
    pj.position.set(x, 0, z);
    pj.rotation.y = rotY;

    [-0.22, 0.22].forEach(fx => {
        const fork = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.06, 1.2), MAT.yellowSafety);
        fork.position.set(fx, 0.08, 0.6);
        pj.add(fork);
    });

    const pump = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.14, 0.5, 12), MAT.metalDark);
    pump.position.set(0, 0.3, 0);

    const handleBar = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.95, 8), MAT.metalDark);
    handleBar.rotation.x = -0.4;
    handleBar.position.set(0, 0.68, -0.2);
    const tGrip = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 0.35, 8), MAT.yellowSafety);
    tGrip.rotation.z = Math.PI / 2;
    tGrip.position.set(0, 1.05, -0.4);

    const wGeo = new THREE.CylinderGeometry(0.08, 0.08, 0.06, 12);
    wGeo.rotateZ(Math.PI / 2);
    [[-0.15, -0.05], [0.15, -0.05]].forEach(([wx, wz]) => {
        const w = new THREE.Mesh(wGeo, MAT.truckTire);
        w.position.set(wx, 0.08, wz);
        pj.add(w);
    });

    pj.add(pump, handleBar, tGrip);
    return pj;
}

function createContainerDolly(x, z, rotY) {
    const dolly = new THREE.Group();
    dolly.position.set(x, 0, z);
    dolly.rotation.y = rotY;

    const frame = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.16, 2.2), MAT.metalDark);
    frame.position.y = 0.35;

    const bed = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.04, 2.0), MAT.metalSilver);
    bed.position.y = 0.44;

    for (let rz = -0.7; rz <= 0.7; rz += 0.35) {
        const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 2.1, 12), MAT.conveyorRoller);
        roller.rotation.z = Math.PI / 2;
        roller.position.set(0, 0.48, rz);
        dolly.add(roller);
    }

    [[-1.1, -1.0], [1.1, -1.0], [-1.1, 1.0], [1.1, 1.0]].forEach(([cx, cz]) => {
        const stop = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.22, 0.12), MAT.yellowSafety);
        stop.position.set(cx, 0.52, cz);
        dolly.add(stop);
    });

    const wGeo = new THREE.CylinderGeometry(0.18, 0.18, 0.14, 16);
    wGeo.rotateZ(Math.PI / 2);
    [[-1.05, -0.7], [1.05, -0.7], [-1.05, 0.7], [1.05, 0.7]].forEach(([wx, wz]) => {
        const tire = new THREE.Mesh(wGeo, MAT.truckTire);
        tire.position.set(wx, 0.18, wz);
        dolly.add(tire);
    });

    const towbar = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 1.4, 8), MAT.yellowSafety);
    towbar.rotation.x = Math.PI / 2;
    towbar.position.set(0, 0.24, -1.7);
    const hitchEye = new THREE.Mesh(new THREE.TorusGeometry(0.08, 0.025, 8, 16), MAT.metalSilver);
    hitchEye.rotation.x = Math.PI / 2;
    hitchEye.position.set(0, 0.24, -2.4);

    dolly.add(frame, bed, towbar, hitchEye);
    return dolly;
}

function createAirportTowTractor(x, z, rotY) {
    const tug = new THREE.Group();
    tug.position.set(x, 0, z);
    tug.rotation.y = rotY;

    const body = new THREE.Mesh(new THREE.BoxGeometry(2.4, 1.1, 4.2), new THREE.MeshStandardMaterial({ color: 0xF59E0B, metalness: 0.5, roughness: 0.4 }));
    body.position.y = 0.8;

    const cab = new THREE.Mesh(new THREE.BoxGeometry(2.1, 1.2, 1.8), new THREE.MeshStandardMaterial({ color: 0x0F172A, metalness: 0.7, roughness: 0.3 }));
    cab.position.set(0, 1.9, 0.4);

    const cabGlass = new THREE.Mesh(new THREE.BoxGeometry(2.0, 0.7, 0.1), MAT.cockpitGlass);
    cabGlass.position.set(0, 2.0, -0.55);

    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.14, 0.22, 12), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    beacon.position.set(0, 2.6, 0.4);

    const wGeo = new THREE.CylinderGeometry(0.48, 0.48, 0.36, 16);
    wGeo.rotateZ(Math.PI / 2);
    [[-1.25, -1.2], [1.25, -1.2], [-1.25, 1.2], [1.25, 1.2]].forEach(([wx, wz]) => {
        const tire = new THREE.Mesh(wGeo, MAT.truckTire);
        tire.position.set(wx, 0.48, wz);
        tug.add(tire);
    });

    const frontHitch = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.4, 0.35), MAT.metalDark);
    frontHitch.position.set(0, 0.6, -2.2);
    const rearHitch = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.4, 0.35), MAT.metalDark);
    rearHitch.position.set(0, 0.6, 2.2);

    tug.add(body, cab, cabGlass, beacon, frontHitch, rearHitch);
    return tug;
}

function createAviationSafetyCone(x, z) {
    const cg = new THREE.Group();
    cg.position.set(x, 0, z);

    const base = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.04, 0.4), new THREE.MeshStandardMaterial({ color: 0xEA580C, roughness: 0.5 }));
    base.position.y = 0.02;

    const cone = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.18, 0.75, 16), new THREE.MeshStandardMaterial({ color: 0xEA580C, roughness: 0.5 }));
    cone.position.y = 0.395;

    const band1 = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.12, 0.12, 16), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    band1.position.y = 0.32;
    const band2 = new THREE.Mesh(new THREE.CylinderGeometry(0.055, 0.075, 0.1, 16), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    band2.position.y = 0.52;

    cg.add(base, cone, band1, band2);
    return cg;
}

// ─────────────────────────────────────────────────────────────────────────────
// DENAH MARKA LANTAI INDUSTRI LENGKAP & DETAIL ARSITEKTUR
// ─────────────────────────────────────────────────────────────────────────────
function createCompleteDenahFloorMarkings() {
    const markGroup = new THREE.Group();

    // 1. TARMAC DOCK BAY GUIDE LINES & STOP LIMITS (LANDSIDE BAY 1 - 3)
    [
        { x: -26.0, bay: 'BAY 01' },
        { x: -5.0,  bay: 'BAY 02' },
        { x: 22.0,  bay: 'BAY 03' }
    ].forEach(dock => {
        [-2.2, 2.2].forEach(ox => {
            const line = new THREE.Mesh(
                new THREE.PlaneGeometry(0.18, 14.0),
                new THREE.MeshBasicMaterial({ color: 0xFACC15, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
            );
            line.rotation.x = -Math.PI / 2;
            line.position.set(dock.x + ox, 0.015, -45.0);
            markGroup.add(line);
        });
        const stopBar = new THREE.Mesh(
            new THREE.PlaneGeometry(4.4, 0.35),
            new THREE.MeshBasicMaterial({ color: 0xEF4444, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 })
        );
        stopBar.rotation.x = -Math.PI / 2;
        stopBar.position.set(dock.x, 0.018, -36.5);
        markGroup.add(stopBar);

        const dockText = makeTarmacText(dock.bay, 3.4, 1.6, '#FACC15');
        dockText.position.set(dock.x, 0.02, -50.0);
        markGroup.add(dockText);
    });

    // 2. JALUR PEJALAN KAKI HIJAU KESELAMATAN (SAFETY GREEN WALKWAY CORRIDORS)
    const walkMat = MAT.safetyGreen;
    const walkBorderMat = new THREE.MeshBasicMaterial({ color: 0xF59E0B });

    function createWalkwayCorridor(x1, z1, x2, z2, width = 1.35) {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        const angle = Math.atan2(dx, dz);

        const wGrp = new THREE.Group();
        wGrp.position.set((x1 + x2) / 2, 0.038, (z1 + z2) / 2);
        wGrp.rotation.y = angle;

        const surface = new THREE.Mesh(new THREE.PlaneGeometry(width, len), walkMat);
        surface.rotation.x = -Math.PI / 2;

        [-width / 2, width / 2].forEach(bx => {
            const border = new THREE.Mesh(new THREE.PlaneGeometry(0.09, len), walkBorderMat);
            border.rotation.x = -Math.PI / 2;
            border.position.set(bx, 0.002, 0);
            wGrp.add(border);
        });

        wGrp.add(surface);
        return wGrp;
    }

    // Koridor Pejalan Kaki Terhubung Penuh Antar Pintu, Tangga TOC, & Zona Kerja (di atas pad gudang)
    markGroup.add(createWalkwayCorridor(-47.0, -32.0, -47.0, 24.5, 1.4));   // Koridor Utama Barat
    markGroup.add(createWalkwayCorridor(-47.0, -12.0, -21.0, -12.0, 1.3));  // Pintu Darurat Barat -> Staging
    markGroup.add(createWalkwayCorridor(-47.0, 15.8, 37.2, 15.8, 1.3));     // Koridor Lintas Tengah Utara-Selatan Gudang
    markGroup.add(createWalkwayCorridor(-20.15, 15.8, -20.15, 18.2, 1.4));  // Cabang Langsung ke Kaki Tangga TOC
    markGroup.add(createWalkwayCorridor(-47.0, 24.0, -26.5, 24.0, 1.2));    // Jalur Teknisi Area Maintenance Selatan

    // Zebra Crosswalk Putih pada Titik Perlintasan Jalur Kendaraan Material Handling
    const zebraMatW = new THREE.MeshBasicMaterial({ color: 0xFFFFFF });
    [-33.5, -32.5, -31.5, -30.5, -29.5, -28.5, -27.5, -26.5, -25.5].forEach(zx => {
        const zCrossWest = new THREE.Mesh(new THREE.PlaneGeometry(0.5, 1.35), zebraMatW);
        zCrossWest.rotation.x = -Math.PI / 2;
        zCrossWest.position.set(zx, 0.041, 15.8);
        markGroup.add(zCrossWest);
    });
    [24.3, 25.1, 25.9, 26.7].forEach(zx => {
        const zCrossEast = new THREE.Mesh(new THREE.PlaneGeometry(0.45, 1.35), zebraMatW);
        zCrossEast.rotation.x = -Math.PI / 2;
        zCrossEast.position.set(zx, 0.041, 15.8);
        markGroup.add(zCrossEast);
    });

    // 3. JALUR FORKLIFT & TUGGER TERSTRUKTUR (TANPA GARIS TERPUTUS / MEMOTONG KORIDOR)
    const forkYellowMat = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const addLaneLine = (x1, z1, x2, z2, thickness = 0.12) => {
        const dx = x2 - x1, dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        const lMesh = new THREE.Mesh(new THREE.PlaneGeometry(thickness, len), forkYellowMat);
        lMesh.rotation.x = -Math.PI / 2;
        lMesh.rotation.z = Math.atan2(dx, dz);
        lMesh.position.set((x1 + x2) / 2, 0.034, (z1 + z2) / 2);
        markGroup.add(lMesh);
    };

    // A. Koridor Logistik Utama Barat (Jalur Tow Tractor Train & Forklift Staging Bay 1)
    addLaneLine(-35.8, -28.5, -35.8, 14.4, 0.14);
    addLaneLine(-24.2, -28.5, -24.2, 14.4, 0.14);
    for (let dz = -27.0; dz <= 12.8; dz += 3.2) {
        addLaneLine(-30.0, dz, -30.0, Math.min(13.8, dz + 1.5), 0.12);
    }
    [-22.0, -7.0, 6.0].forEach(pz => {
        const upArr = makeTarmacText("▲", 1.6, 1.6, '#F59E0B');
        upArr.position.set(-27.1, 0.036, pz);
        const dnArr = makeTarmacText("▼", 1.6, 1.6, '#F59E0B');
        dnArr.position.set(-32.9, 0.036, pz);
        markGroup.add(upArr, dnArr);
    });

    // B. Koridor Transfer Rak Selatan & East Rack (Bersih di Selatan Kolom Z=18, Terkoneksi ke Rak Timur)
    addLaneLine(-16.5, 19.3, 23.8, 19.3, 0.14);
    addLaneLine(-16.5, 23.1, 23.8, 23.1, 0.14);
    for (let dx = -15.0; dx <= 22.0; dx += 3.2) {
        addLaneLine(dx, 21.2, Math.min(23.2, dx + 1.5), 21.2, 0.12);
    }
    [-11.0, -3.0, 5.0, 14.0].forEach(px => {
        const arrFwd = makeTarmacText("▶", 1.4, 1.4, '#F59E0B');
        arrFwd.position.set(px, 0.036, 20.25);
        const arrRev = makeTarmacText("◀", 1.4, 1.4, '#F59E0B');
        arrRev.position.set(px, 0.036, 22.15);
        markGroup.add(arrFwd, arrRev);
    });

    // C. Lajur Kerja Reach Truck Timur & Staging Bay 3 Utara
    addLaneLine(23.8, 17.0, 23.8, 24.6, 0.12);
    addLaneLine(18.5, -26.8, 30.8, -26.8, 0.12);
    addLaneLine(18.5, -23.2, 30.8, -23.2, 0.12);

    // 4. KOTAK KESELAMATAN ARSIR KUNING-HITAM (SAFETY HATCHING)
    function createHatchedZone(cx, cz, w, h, label = "") {
        const hz = new THREE.Group();
        hz.position.set(cx, 0.034, cz);

        const borderMat = new THREE.MeshBasicMaterial({ color: 0xFACC15 });
        const bTop = new THREE.Mesh(new THREE.PlaneGeometry(w, 0.16), borderMat);
        bTop.rotation.x = -Math.PI / 2;
        bTop.position.set(0, 0, -h / 2);
        const bBtm = new THREE.Mesh(new THREE.PlaneGeometry(w, 0.16), borderMat);
        bBtm.rotation.x = -Math.PI / 2;
        bBtm.position.set(0, 0, h / 2);
        const bL = new THREE.Mesh(new THREE.PlaneGeometry(0.16, h), borderMat);
        bL.rotation.x = -Math.PI / 2;
        bL.position.set(-w / 2, 0, 0);
        const bR = new THREE.Mesh(new THREE.PlaneGeometry(0.16, h), borderMat);
        bR.rotation.x = -Math.PI / 2;
        bR.position.set(w / 2, 0, 0);
        hz.add(bTop, bBtm, bL, bR);

        const numStripes = Math.floor((w + h) / 1.6);
        for (let s = 0; s < numStripes; s++) {
            const stripe = new THREE.Mesh(new THREE.PlaneGeometry(0.16, Math.min(w, h) * 0.95), borderMat);
            stripe.rotation.x = -Math.PI / 2;
            stripe.rotation.z = Math.PI / 4;
            const sx = -w / 2 + (s / numStripes) * w;
            stripe.position.set(sx, 0, 0);
            hz.add(stripe);
        }

        if (label) {
            hz.add(makeTarmacText(label, Math.min(5.5, w * 0.8), 1.2, "#FACC15"));
            hz.children[hz.children.length - 1].position.set(0, 0.005, 0);
        }
        return hz;
    }

    markGroup.add(createHatchedZone(-5.0, -19.0, 20.6, 6.8));
    markGroup.add(createHatchedZone(3.2, -12.0, 20.8, 3.4));
    markGroup.add(createHatchedZone(35.0, 8.0, 8.5, 5.5, "15T SCALE ZONE"));
    markGroup.add(createHatchedZone(45.0, 8.0, 8.0, 4.5, "AIRSIDE LOADING GATE"));

    // 5. STAGING BAYS OUTLINES PADA LANTAI GUDANG
    function createStagingBayOutline(bx, bz, bw, bd, bayName, accentColor = 0x38BDF8) {
        const bg = new THREE.Group();
        bg.position.set(bx, 0.034, bz);
        const bMat = new THREE.MeshBasicMaterial({ color: accentColor });
        const bTop = new THREE.Mesh(new THREE.PlaneGeometry(bw, 0.12), bMat);
        bTop.rotation.x = -Math.PI / 2;
        bTop.position.set(0, 0, -bd / 2);
        const bBtm = new THREE.Mesh(new THREE.PlaneGeometry(bw, 0.12), bMat);
        bBtm.rotation.x = -Math.PI / 2;
        bBtm.position.set(0, 0, bd / 2);
        const bL = new THREE.Mesh(new THREE.PlaneGeometry(0.12, bd), bMat);
        bL.rotation.x = -Math.PI / 2;
        bL.position.set(-bw / 2, 0, 0);
        const bR = new THREE.Mesh(new THREE.PlaneGeometry(0.12, bd), bMat);
        bR.rotation.x = -Math.PI / 2;
        bR.position.set(bw / 2, 0, 0);
        bg.add(bTop, bBtm, bL, bR);

        bg.add(makeTarmacText(bayName, Math.min(5.0, bw * 0.8), 1.0, '#' + bMat.color.getHexString()));
        bg.children[bg.children.length - 1].position.set(0, 0.005, 0);
        return bg;
    }

    markGroup.add(createStagingBayOutline(-18.0, -18.0, 6.0, 4.2, "BAY 01 : PHARMA", 0x06B6D4));
    markGroup.add(createStagingBayOutline(-18.0, -11.5, 6.0, 4.2, "BAY 02 : DANGEROUS GOODS", 0xF59E0B));
    markGroup.add(createStagingBayOutline(-18.0, 4.0, 6.0, 4.2, "BAY 03 : GENERAL EXPORT", 0x3B82F6));
    markGroup.add(createStagingBayOutline(0.0, 12.2, 7.2, 3.2, "BAY 04 : ULD BUILD-UP", 0x10B981));
    markGroup.add(createStagingBayOutline(-8.0, 26.0, 11.2, 2.8, "BAY 05 : SOUTH BULK RACK", 0x3B82F6));
    markGroup.add(createStagingBayOutline(28.0, 20.0, 3.2, 8.2, "BAY 06 : EAST RACK", 0xF59E0B));

    // 6. TIANG PENGAMAN CRASH BOLLARDS
    [
        [-15.6, -22.6], [-15.6, -15.6], [5.6, -22.6], [5.6, -15.6],
        [31.0, 5.0], [31.0, 11.0], [39.0, 5.0], [39.0, 11.0],
        [-25.5, 16.0], [44.5, 5.5], [44.5, 10.5]
    ].forEach(([bx, bz]) => {
        markGroup.add(createSafetyBollard(bx, bz));
    });

    // 7. TABUNG PEMADAM KEBAKARAN (APAR) PADA KOLOM
    [-38, -22, 8, 31].forEach(cx => {
        [-22, 0, 18].forEach(cz => {
            markGroup.add(createColumnFireStation(cx, cz));
        });
    });

    // 8. HYDRAULIC HAND PALLET JACKS
    markGroup.add(createHandPalletJack(-14.5, 4.0, Math.PI / 4));
    markGroup.add(createHandPalletJack(6.5, -2.5, -Math.PI / 3));

    // 9. GROUND SUPPORT EQUIPMENT (GSE) APRON PESAWAT BOEING 777F
    // Aviation Safety Cones mengelilingi Pesawat Boeing 777F
    [
        [46.5, 25.5], [101.5, 25.5],  // Wingtips Kiri & Kanan (Clearance Stand 12R Bebas Dinding)
        [63.8, 11.5], [84.2, 11.5],   // Mesin GE90 Kiri & Kanan
        [74.0, -13.0], [74.0, 42.0]   // Nose Gear & Tail
    ].forEach(([cx, cz]) => {
        markGroup.add(createAviationSafetyCone(cx, cz));
    });

    return markGroup;
}
layoutGroup.add(createCompleteDenahFloorMarkings());

// ─────────────────────────────────────────────────────────────────────────────
// 4. DERMAGA MUAT TRUK, PARKED TRUCKS & FORKLIFTS (DOCK BAYS 1 - 3)
// ─────────────────────────────────────────────────────────────────────────────
function createParkedRealisticTruck(xPos, dockNum) {
    const truck = new THREE.Group();
    truck.position.set(xPos, 0, -41.5);

    const cab = new THREE.Mesh(new THREE.BoxGeometry(3.0, 3.2, 3.6), MAT.truckCabBlue);
    cab.position.set(0, 2.0, -4.5);
    cab.castShadow = true;

    const spoiler = new THREE.Mesh(new THREE.BoxGeometry(2.9, 0.5, 2.2), MAT.truckCabBlue);
    spoiler.position.set(0, 3.7, -4.3);

    const grill = new THREE.Mesh(new THREE.BoxGeometry(2.4, 1.4, 0.15), MAT.metalDark);
    grill.position.set(0, 1.4, -6.32);

    const bBumper = new THREE.Mesh(new THREE.BoxGeometry(3.1, 0.6, 0.4), MAT.metalSilver);
    bBumper.position.set(0, 0.6, -6.3);

    const winFront = new THREE.Mesh(new THREE.BoxGeometry(2.7, 1.2, 0.15), MAT.cockpitGlass);
    winFront.position.set(0, 2.6, -6.32);

    truck.add(cab, spoiler, grill, bBumper, winFront);

    // Trailer Box
    const box = new THREE.Mesh(new THREE.BoxGeometry(3.2, 3.6, 8.5), new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.45 }));
    box.position.set(0, 2.4, 1.5);
    box.castShadow = true;

    const stripe = new THREE.Mesh(new THREE.BoxGeometry(3.25, 0.6, 7.5), MAT.injourneyTeal);
    stripe.position.set(0, 2.4, 1.5);

    const doorL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 3.4, 1.55), MAT.metalDark);
    doorL.position.set(-1.64, 2.4, 5.8);
    const doorR = new THREE.Mesh(new THREE.BoxGeometry(0.08, 3.4, 1.55), MAT.metalDark);
    doorR.position.set(1.64, 2.4, 5.8);

    truck.add(box, stripe, doorL, doorR);

    // Roda Truk
    const wheelGeo = new THREE.CylinderGeometry(0.55, 0.55, 0.4, 20);
    wheelGeo.rotateZ(Math.PI / 2);
    [[-1.6, -4.5], [1.6, -4.5], [-1.6, 1.2], [1.6, 1.2], [-1.6, 3.2], [1.6, 3.2]].forEach(([wx, wz]) => {
        const tire = new THREE.Mesh(wheelGeo, MAT.truckTire);
        tire.position.set(wx, 0.55, wz);
        truck.add(tire);
    });

    // Pipa Panduan Roda di Aspal (Wheel Guide Curbs)
    [-1.9, 1.9].forEach(gx => {
        const curb = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 8.5, 12), MAT.yellowSafety);
        curb.rotateX(Math.PI / 2);
        curb.position.set(gx, 0.08, 0.5);
        truck.add(curb);
    });

    return truck;
}

// Truk Terparkir di semua Bay (1, 2, 3); bay yang aktif simulasi akan menyembunyikan versi parkirnya
const parkedTrucksByBay = {
    1: createParkedRealisticTruck(-26.0, 1),
    2: createParkedRealisticTruck(-5.0, 2),
    3: createParkedRealisticTruck(22.0, 3)
};
parkedTrucksByBay[2].visible = false; // default awal Bay 2 aktif
dockGroup.add(parkedTrucksByBay[1], parkedTrucksByBay[2], parkedTrucksByBay[3]);

// Dermaga 2 (X = -5.0) adalah Jalur Aktif Simulasi untuk Truk Inbound
[-26, -5, 22].forEach((dx, idx) => {
    // Leveler Lip Baja Dermaga
    const leveler = new THREE.Mesh(new THREE.BoxGeometry(2.5, 0.06, 1.5), MAT.metalSilver);
    leveler.position.set(dx, 0.36, -36.25);
    leveler.rotation.x = -0.06;
    dockGroup.add(leveler);

    // Rangka Portal Dermaga
    const pColL = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.6, 0.3), MAT.metalDark);
    pColL.position.set(dx - 2.1, 2.3, -35.75);
    const pColR = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.6, 0.3), MAT.metalDark);
    pColR.position.set(dx + 2.1, 2.3, -35.75);
    const pLintel = new THREE.Mesh(new THREE.BoxGeometry(4.5, 0.35, 0.35), MAT.metalDark);
    pLintel.position.set(dx, 4.6, -35.75);
    const rollerCan = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 3.9, 16), MAT.metalSilver);
    rollerCan.rotateZ(Math.PI / 2);
    rollerCan.position.set(dx, 4.3, -35.75);
    dockGroup.add(pColL, pColR, pLintel, rollerCan);

    // Lampu Status Dermaga (Hijau)
    const ledB = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.35, 0.1), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    ledB.position.set(dx + 2.1, 2.6, -35.58);
    dockGroup.add(ledB);
});

// ─────────────────────────────────────────────────────────────────────────────
// PERALATAN MATERIAL HANDLING & LOGISTIK GUDANG LENGKAP (FORKLIFTS & WAREHOUSE FLEET)
// ─────────────────────────────────────────────────────────────────────────────
// 1. Forklift Counterbalance Lapangan Realistis dengan Operator & Lampu
function createDetailedForklift(x, z, rotY, withCargo = false, bodyColorHex = 0xF59E0B, cargoType = 'boxes') {
    const fl = new THREE.Group();
    fl.position.set(x, 0, z);
    fl.rotation.y = rotY;

    const bodyMat = new THREE.MeshStandardMaterial({ color: bodyColorHex, roughness: 0.35, metalness: 0.25 });

    // Sasis Utama
    const chassis = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.6, 2.0), bodyMat);
    chassis.position.set(0, 0.45, -0.2);
    const cw = new THREE.Mesh(new THREE.BoxGeometry(1.38, 0.55, 0.55), MAT.metalDark);
    cw.position.set(0, 0.5, -1.05);

    // Garis Hazard Hitam-Kuning di Sisi Sasis
    [-0.71, 0.71].forEach(sx => {
        const skirt = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.12, 1.8), MAT.yellowSafety);
        skirt.position.set(sx, 0.22, -0.2);
        fl.add(skirt);
    });

    // Kursi Operator & Konsol Kemudi
    const seat = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.4, 0.45), MAT.metalDark);
    seat.position.set(0, 1.0, -0.25);
    const steerCol = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.6, 8), MAT.metalSilver);
    steerCol.position.set(0, 1.05, 0.28);
    steerCol.rotation.x = -0.3;
    const steerWheel = new THREE.Mesh(new THREE.TorusGeometry(0.12, 0.02, 8, 16), MAT.metalDark);
    steerWheel.position.set(0, 1.25, 0.2);
    steerWheel.rotation.x = 0.8;

    // Operator Forklift (Stylized Low-Poly Figure)
    const opGroup = new THREE.Group();
    opGroup.position.set(0, 1.0, -0.22);
    const opPants = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.35, 0.4), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.7 }));
    opPants.position.y = 0.18;
    const opTorso = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.45, 0.26), new THREE.MeshStandardMaterial({ color: 0xFACC15, roughness: 0.4 }));
    opTorso.position.set(0, 0.55, 0);
    const opVestStripe = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.06, 0.27), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    opVestStripe.position.set(0, 0.55, 0);
    const opHeadGroup = new THREE.Group();
    opHeadGroup.position.set(0, 0.9, 0);
    const opHead = new THREE.Mesh(new THREE.SphereGeometry(0.12, 10, 10), new THREE.MeshStandardMaterial({ color: 0xD4A373, roughness: 0.6 }));
    const opHelmet = new THREE.Mesh(new THREE.SphereGeometry(0.14, 10, 10), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
    opHelmet.position.set(0, 0.05, 0);
    opHeadGroup.add(opHead, opHelmet);
    opGroup.add(opPants, opTorso, opVestStripe, opHeadGroup);
    fl.add(opGroup);

    // Roll Cage Pelindung Atas (Safety Cage)
    const cage = new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.5, 1.1), new THREE.MeshStandardMaterial({ color: 0x1E293B, wireframe: true }));
    cage.position.set(0, 1.8, -0.15);
    const cageRoof = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.06, 1.15), MAT.metalDark);
    cageRoof.position.set(0, 2.55, -0.15);

    // Lampu Rotari Oranye di Atap Cage
    const beaconMat = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.12, 10), beaconMat);
    beacon.position.set(0, 2.65, -0.5);

    // Lampu Sorot Depan LED di Rangka Atas
    [-0.45, 0.45].forEach(hx => {
        const headL = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.08, 0.08), MAT.metalDark);
        headL.position.set(hx, 2.45, 0.42);
        const bulb = new THREE.Mesh(new THREE.PlaneGeometry(0.08, 0.06), new THREE.MeshBasicMaterial({ color: 0xFFFBEB }));
        bulb.position.set(hx, 2.45, 0.47);
        fl.add(headL, bulb);
    });

    // Tiang Mast & Silinder Hidrolik
    [-0.42, 0.42].forEach(mx => {
        const mast = new THREE.Mesh(new THREE.BoxGeometry(0.09, 2.4, 0.1), MAT.metalDark);
        mast.position.set(mx, 1.35, 0.85);
        fl.add(mast);
    });
    const hydroCyl = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 2.2, 8), MAT.metalSilver);
    hydroCyl.position.set(0, 1.35, 0.85);
    fl.add(hydroCyl);

    // Carriage Garpu Angkat Baja + Muatan Opsional (bisa naik-turun realistis saat mengangkut)
    const forkCarriage = new THREE.Group();
    [-0.3, 0.3].forEach(fx => {
        const forkV = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.6, 0.04), MAT.metalSilver);
        forkV.position.set(fx, 0.48, 0.95);
        const forkH = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.04, 1.15), MAT.metalSilver);
        forkH.position.set(fx, 0.14, 1.5);
        forkCarriage.add(forkV, forkH);
    });

    // 4 Roda Karet Industri (dapat berputar proporsional kecepatan)
    const wheels = [];
    const wGeo = new THREE.CylinderGeometry(0.3, 0.3, 0.2, 16);
    wGeo.rotateZ(Math.PI / 2);
    [[-0.65, 0.5], [0.65, 0.5], [-0.6, -0.8], [0.6, -0.8]].forEach(([wx, wz]) => {
        const w = new THREE.Mesh(wGeo, MAT.truckTire);
        w.position.set(wx, 0.3, wz);
        fl.add(w);
        wheels.push(w);
    });

    // Muatan Kargo Opsional (Pallet, Drums, Crate, Boxes)
    if (withCargo) {
        const pal = new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.12, 1.0), MAT.palletWood);
        pal.position.set(0, 0.22, 1.5);
        forkCarriage.add(pal);

        if (cargoType === 'drums') {
            [-0.3, 0.3].forEach(dx => {
                const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.24, 0.85, 12), MAT.truckCabBlue);
                drum.position.set(dx, 0.72, 1.5);
                forkCarriage.add(drum);
            });
        } else if (cargoType === 'crate') {
            const crate = new THREE.Mesh(new THREE.BoxGeometry(1.05, 0.75, 0.85), new THREE.MeshStandardMaterial({ color: 0xD97706, roughness: 0.8 }));
            crate.position.set(0, 0.66, 1.5);
            const band1 = new THREE.Mesh(new THREE.BoxGeometry(1.07, 0.04, 0.87), MAT.metalDark);
            band1.position.set(0, 0.5, 1.5);
            forkCarriage.add(crate, band1);
        } else {
            const b1 = new THREE.Mesh(new THREE.BoxGeometry(1.0, 0.55, 0.85), MAT.cardboardBox);
            b1.position.set(0, 0.56, 1.5);
            const b2 = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.45, 0.65), MAT.cardboardBox);
            b2.position.set(0.1, 1.05, 1.5);
            forkCarriage.add(b1, b2);
        }
    }

    fl.add(forkCarriage, chassis, cw, seat, steerCol, steerWheel, cage, cageRoof, beacon);
    fl.userData.anim = {
        wheels,
        wheelRadius: 0.3,
        beaconMat,
        forkCarriage,
        head: opHeadGroup
    };
    return fl;
}

// 2. High-Mast Electric Reach Truck (Forklift Lorong Sempit Rak Tinggi)
function createReachTruck(x, z, rotY, liftHeight = 2.8, cargoType = 'boxes') {
    const rt = new THREE.Group();
    rt.position.set(x, 0, z);
    rt.rotation.y = rotY;

    // Sasis Ramping Reach Truck (Navy & Sky Blue)
    const chassis = new THREE.Mesh(new THREE.BoxGeometry(1.15, 0.55, 1.8), new THREE.MeshStandardMaterial({ color: 0x0284C7, roughness: 0.35 }));
    chassis.position.set(0, 0.4, -0.1);

    const wheels = [];
    // Kaki Penopang Roda Depan (Outrigger Legs)
    [-0.45, 0.45].forEach(ox => {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.28, 1.4), MAT.metalDark);
        leg.position.set(ox, 0.2, 0.6);
        const loadWheel = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.14, 12), MAT.truckTire);
        loadWheel.rotateZ(Math.PI / 2);
        loadWheel.position.set(ox, 0.14, 1.2);
        rt.add(leg, loadWheel);
        wheels.push(loadWheel);
    });

    // Roda Penggerak Belakang
    const driveWheel = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.22, 0.18, 16), MAT.truckTire);
    driveWheel.rotateZ(Math.PI / 2);
    driveWheel.position.set(0, 0.22, -0.75);
    rt.add(driveWheel);
    wheels.push(driveWheel);

    // Kompartemen Operator Berdiri & Panel Kontrol Joystick
    const cabWall = new THREE.Mesh(new THREE.BoxGeometry(0.95, 1.2, 0.08), MAT.metalDark);
    cabWall.position.set(0, 1.1, -0.85);
    const consoleM = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.35, 0.3), MAT.metalDark);
    consoleM.position.set(0.15, 1.05, -0.4);
    rt.add(cabWall, consoleM);

    // Operator Reach Truck
    const opTorso = new THREE.Mesh(new THREE.BoxGeometry(0.38, 0.48, 0.24), new THREE.MeshStandardMaterial({ color: 0xFACC15 }));
    opTorso.position.set(0, 1.15, -0.4);
    const opHeadGroup = new THREE.Group();
    opHeadGroup.position.set(0, 1.55, -0.4);
    const opHead = new THREE.Mesh(new THREE.SphereGeometry(0.12, 8, 8), new THREE.MeshStandardMaterial({ color: 0xD4A373 }));
    const opHelm = new THREE.Mesh(new THREE.SphereGeometry(0.14, 8, 8), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
    opHelm.position.set(0, 0.05, 0);
    opHeadGroup.add(opHead, opHelm);
    rt.add(opTorso, opHeadGroup);

    // Mast Teleskopik Tinggi Triplex (Mencapai 4.8m)
    const mastH = 4.8;
    [-0.35, 0.35].forEach(mx => {
        const outerMast = new THREE.Mesh(new THREE.BoxGeometry(0.08, mastH, 0.08), MAT.metalDark);
        outerMast.position.set(mx, mastH / 2, 0.45);
        rt.add(outerMast);
    });
    const mastCross = new THREE.Mesh(new THREE.BoxGeometry(0.8, 0.12, 0.06), MAT.metalDark);
    mastCross.position.set(0, mastH - 0.1, 0.45);
    rt.add(mastCross);

    // Carriage Garpu Terangkat Tinggi Sesuai Rak
    const carriage = new THREE.Group();
    carriage.position.set(0, liftHeight, 0.45);
    const cPlate = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.35, 0.06), MAT.metalSilver);
    cPlate.position.set(0, 0.2, 0);
    [-0.22, 0.22].forEach(fx => {
        const forkV = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.55, 0.04), MAT.metalSilver);
        forkV.position.set(fx, 0.28, 0.05);
        const forkH = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.04, 1.1), MAT.metalSilver);
        forkH.position.set(fx, 0.02, 0.55);
        carriage.add(forkV, forkH);
    });

    // Kargo Terangkat di Atas Garpu
    const pal = new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.12, 1.0), MAT.palletWood);
    pal.position.set(0, 0.1, 0.55);
    const box = new THREE.Mesh(new THREE.BoxGeometry(1.0, 0.65, 0.85), (cargoType === 'drums') ? MAT.truckCabBlue : MAT.cardboardBox);
    box.position.set(0, 0.48, 0.55);
    carriage.add(pal, box);
    rt.add(carriage);

    // Blue Pedestrian Safety Spotlight (Sorot Lampu Keselamatan Biru di Lantai)
    const blueSpotMat = new THREE.MeshBasicMaterial({ color: 0x38BDF8, transparent: true, opacity: 0.65 });
    const blueSpot = new THREE.Mesh(new THREE.CircleGeometry(0.45, 16), blueSpotMat);
    blueSpot.rotation.x = -Math.PI / 2;
    blueSpot.position.set(0, 0.03, 2.8);
    rt.add(chassis, blueSpot);

    rt.userData.anim = {
        wheels,
        wheelRadius: 0.22,
        carriage,
        baseLift: liftHeight,
        blueSpotMat,
        head: opHeadGroup
    };
    return rt;
}

// 3. Electric Industrial Tow Tractor & Cargo Carts (Kereta Tarik Kargo Dalam Gudang)
function createWarehouseTowTractor(x, z, rotY) {
    const train = new THREE.Group();
    train.position.set(x, 0, z);
    train.rotation.y = rotY;

    const allWheels = [];
    // Tugger Tractor
    const tug = new THREE.Group();
    const tugBody = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.55, 1.6), MAT.yellowSafety);
    tugBody.position.set(0, 0.38, 0);
    const bumper = new THREE.Mesh(new THREE.BoxGeometry(1.15, 0.25, 0.15), MAT.metalDark);
    bumper.position.set(0, 0.25, 0.85);
    const tSeat = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.35, 0.4), MAT.metalDark);
    tSeat.position.set(0, 0.8, -0.2);

    // Operator Pengemudi Tow Tractor
    const drvTorso = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.45, 0.24), new THREE.MeshStandardMaterial({ color: 0xFACC15 }));
    drvTorso.position.set(0, 1.15, -0.2);
    const drvHeadGroup = new THREE.Group();
    drvHeadGroup.position.set(0, 1.52, -0.2);
    const drvHead = new THREE.Mesh(new THREE.SphereGeometry(0.12, 8, 8), new THREE.MeshStandardMaterial({ color: 0xD4A373 }));
    const drvHelm = new THREE.Mesh(new THREE.SphereGeometry(0.14, 8, 8), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
    drvHelm.position.set(0, 0.04, 0);
    drvHeadGroup.add(drvHead, drvHelm);
    tug.add(tugBody, bumper, tSeat, drvTorso, drvHeadGroup);

    // Roda Tug
    const twGeo = new THREE.CylinderGeometry(0.22, 0.22, 0.15, 12);
    twGeo.rotateZ(Math.PI / 2);
    [[-0.52, 0.45], [0.52, 0.45], [-0.52, -0.45], [0.52, -0.45]].forEach(([wx, wz]) => {
        const tw = new THREE.Mesh(twGeo, MAT.truckTire);
        tw.position.set(wx, 0.22, wz);
        tug.add(tw);
        allWheels.push({ mesh: tw, radius: 0.22 });
    });
    train.add(tug);

    // Gandengan Gerobak Flatbed Cart 1 & Cart 2
    const carts = [];
    [-2.2, -4.6].forEach((cz, cIdx) => {
        const cart = new THREE.Group();
        cart.position.set(0, 0, cz);

        const towBar = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.06, 0.9), MAT.metalDark);
        towBar.position.set(0, 0.18, 0.65);
        const cBed = new THREE.Mesh(new THREE.BoxGeometry(1.3, 0.1, 1.5), MAT.metalDark);
        cBed.position.set(0, 0.24, 0);
        const cRim = new THREE.Mesh(new THREE.BoxGeometry(1.34, 0.06, 1.54), MAT.yellowSafety);
        cRim.position.set(0, 0.3, 0);
        cart.add(towBar, cBed, cRim);

        // 4 Roda Kastor Cart
        const cwGeo = new THREE.CylinderGeometry(0.12, 0.12, 0.08, 10);
        cwGeo.rotateZ(Math.PI / 2);
        [[-0.55, 0.5], [0.55, 0.5], [-0.55, -0.5], [0.55, -0.5]].forEach(([wx, wz]) => {
            const cw = new THREE.Mesh(cwGeo, MAT.truckTire);
            cw.position.set(wx, 0.12, wz);
            cart.add(cw);
            allWheels.push({ mesh: cw, radius: 0.12 });
        });

        // Muatan Cart
        if (cIdx === 0) {
            [-0.28, 0.28].forEach(dx => {
                const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.22, 0.75, 12), MAT.truckCabBlue);
                drum.position.set(dx, 0.68, 0);
                cart.add(drum);
            });
        } else {
            const b1 = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.45, 0.7), MAT.cardboardBox);
            b1.position.set(0, 0.52, -0.15);
            const b2 = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.35, 0.55), MAT.cardboardBox);
            b2.position.set(0.1, 0.92, -0.1);
            cart.add(b1, b2);
        }
        train.add(cart);
        carts.push({ mesh: cart, trailDist: Math.abs(cz) + 0.15 });
    });

    train.userData.anim = { tug, carts, wheels: allWheels, head: drvHeadGroup };
    return train;
}

// 4. Stylized 3D Logistics Worker (Petugas Gudang Terartikulasi dengan Rompi & Helm)
function createWarehouseWorker(x, z, rotY, activity = 'checker') {
    const worker = new THREE.Group();
    worker.position.set(x, 0, z);
    worker.rotation.y = rotY;

    const pantsMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.7 });
    const vestMat = new THREE.MeshStandardMaterial({ color: 0xFACC15, roughness: 0.4 });
    const skinMat = new THREE.MeshStandardMaterial({ color: 0xD4A373, roughness: 0.6 });
    const helmetMat = new THREE.MeshStandardMaterial({ color: (activity === 'supervisor') ? 0xFFFFFF : 0xFACC15 });

    // Kaki & Sepatu Safety Berengsel Pinggul (Hip Pivot Y = 0.82 untuk Animasi Jalan)
    let legLPivot = null, legRPivot = null;
    [-0.13, 0.13].forEach((lx, idx) => {
        const legPivot = new THREE.Group();
        legPivot.position.set(lx, 0.82, 0);
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.78, 0.17), pantsMat);
        leg.position.set(0, -0.39, 0);
        const boot = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.14, 0.24), MAT.metalDark);
        boot.position.set(0, -0.75, 0.03);
        legPivot.add(leg, boot);
        worker.add(legPivot);
        if (idx === 0) legLPivot = legPivot; else legRPivot = legPivot;
    });

    // Tubuh & Rompi Keselamatan Fluorescent
    const torso = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.55, 0.26), vestMat);
    torso.position.set(0, 1.08, 0);
    const stripe1 = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.06, 0.27), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    stripe1.position.set(0, 1.15, 0);
    const stripe2 = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.06, 0.27), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    stripe2.position.set(0, 0.95, 0);
    worker.add(torso, stripe1, stripe2);

    // Kepala & Helm Keselamatan dalam Head Pivot
    const headGroup = new THREE.Group();
    headGroup.position.set(0, 1.5, 0);
    const head = new THREE.Mesh(new THREE.SphereGeometry(0.12, 10, 10), skinMat);
    const helmet = new THREE.Mesh(new THREE.SphereGeometry(0.14, 10, 10), helmetMat);
    helmet.position.set(0, 0.05, 0);
    headGroup.add(head, helmet);
    worker.add(headGroup);

    // Lengan Berengsel Bahu & Aksesoris Sesuai Peran
    const armLPivot = new THREE.Group();
    armLPivot.position.set(-0.28, 1.30, 0);
    const armRPivot = new THREE.Group();
    armRPivot.position.set(0.28, 1.30, 0);
    let laserMesh = null;

    if (activity === 'checker') {
        const rArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.38, 0.11), vestMat);
        rArm.position.set(0, -0.12, 0.16);
        rArm.rotation.x = -0.7;
        const scanner = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.14, 0.16), MAT.metalDark);
        scanner.position.set(0, -0.05, 0.36);
        laserMesh = new THREE.Mesh(new THREE.CylinderGeometry(0.008, 0.008, 1.2, 6), new THREE.MeshBasicMaterial({ color: 0xEF4444, transparent: true, opacity: 0.9 }));
        laserMesh.rotateX(Math.PI / 2);
        laserMesh.position.set(0, -0.05, 0.98);
        armRPivot.add(rArm, scanner, laserMesh);

        const lArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.38, 0.11), vestMat);
        lArm.position.set(0, -0.16, 0.14);
        lArm.rotation.x = -0.5;
        const tablet = new THREE.Mesh(new THREE.BoxGeometry(0.22, 0.16, 0.02), MAT.metalDark);
        tablet.position.set(0, -0.14, 0.28);
        tablet.rotation.x = 0.5;
        const screen = new THREE.Mesh(new THREE.PlaneGeometry(0.19, 0.13), new THREE.MeshBasicMaterial({ color: 0x38BDF8 }));
        screen.position.set(0, -0.14, 0.29);
        screen.rotation.x = 0.5;
        armLPivot.add(lArm, tablet, screen);
    } else if (activity === 'clipboard') {
        const lArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.38, 0.11), vestMat);
        lArm.position.set(0, -0.16, 0.14);
        lArm.rotation.x = -0.6;
        const rArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.38, 0.11), vestMat);
        rArm.position.set(0, -0.16, 0.14);
        rArm.rotation.x = -0.6;
        const board = new THREE.Mesh(new THREE.BoxGeometry(0.26, 0.34, 0.02), new THREE.MeshStandardMaterial({ color: 0x92400E }));
        board.position.set(-0.26, -0.14, 0.28);
        board.rotation.x = 0.6;
        const paper = new THREE.Mesh(new THREE.PlaneGeometry(0.22, 0.28), new THREE.MeshBasicMaterial({ color: 0xF8FAFC }));
        paper.position.set(-0.26, -0.14, 0.29);
        paper.rotation.x = 0.6;
        armLPivot.add(lArm);
        armRPivot.add(rArm, board, paper);
    } else {
        const lArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.44, 0.11), vestMat);
        lArm.position.set(0, -0.22, 0);
        const rArm = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.44, 0.11), vestMat);
        rArm.position.set(0, -0.22, 0);
        armLPivot.add(lArm);
        armRPivot.add(rArm);
    }
    worker.add(armLPivot, armRPivot);

    worker.userData.anim = {
        legL: legLPivot,
        legR: legRPivot,
        armL: armLPivot,
        armR: armRPivot,
        head: headGroup,
        laser: laserMesh,
        activity
    };
    return worker;
}

// 5. Pallet Staging Stack (Tumpukan Palet Kayu Kosong)
function createEmptyPalletStack(x, z, count = 7) {
    const stack = new THREE.Group();
    stack.position.set(x, 0, z);
    for (let i = 0; i < count; i++) {
        const pal = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.12, 1.2), MAT.palletWood);
        pal.position.y = 0.06 + i * 0.13;
        stack.add(pal);
    }
    return stack;
}

// 6. Secondary Spill Containment Station (Bantalan Penangkal Tumpahan Bahan Kimia / DG)
function createSpillContainmentStation(x, z) {
    const sc = new THREE.Group();
    sc.position.set(x, 0, z);

    const bund = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.25, 1.6), MAT.yellowSafety);
    bund.position.y = 0.125;
    const grate = new THREE.Mesh(new THREE.BoxGeometry(1.5, 0.04, 1.5), MAT.metalDark);
    grate.position.y = 0.25;
    sc.add(bund, grate);

    [[-0.4, -0.4], [0.4, -0.4], [-0.4, 0.4], [0.4, 0.4]].forEach(([dx, dz], idx) => {
        const drumMat = (idx % 2 === 0) ? new THREE.MeshStandardMaterial({ color: 0xDC2626 }) : MAT.truckCabBlue;
        const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.26, 0.26, 0.9, 14), drumMat);
        drum.position.set(dx, 0.72, dz);
        const label = new THREE.Mesh(new THREE.PlaneGeometry(0.18, 0.18), new THREE.MeshBasicMaterial({ color: 0xFACC15 }));
        label.position.set(dx, 0.8, dz + 0.27);
        sc.add(drum, label);
    });

    const kitDrum = new THREE.Mesh(new THREE.CylinderGeometry(0.25, 0.25, 0.85, 12), MAT.yellowSafety);
    kitDrum.position.set(1.4, 0.45, 0);
    const kitSign = new THREE.Mesh(new THREE.BoxGeometry(0.25, 0.14, 0.05), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    kitSign.position.set(1.4, 0.65, 0.26);
    sc.add(kitDrum, kitSign);

    return sc;
}

// 7. Meja Kerja Perawatan Gudang & Lemari Alat (Maintenance Workbench & Tool Roll Cab)
function createMaintenanceWorkbench(x, z) {
    const wb = new THREE.Group();
    wb.position.set(x, 0, z);

    const tableTop = new THREE.Mesh(new THREE.BoxGeometry(2.6, 0.1, 1.0), MAT.palletWood);
    tableTop.position.set(0, 0.95, 0);
    const frameL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.9, 0.9), MAT.metalDark);
    frameL.position.set(-1.2, 0.45, 0);
    const frameR = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.9, 0.9), MAT.metalDark);
    frameR.position.set(1.2, 0.45, 0);
    const vise = new THREE.Mesh(new THREE.BoxGeometry(0.22, 0.18, 0.22), MAT.metalSilver);
    vise.position.set(-0.95, 1.1, 0.25);
    wb.add(tableTop, frameL, frameR, vise);

    const pegboard = new THREE.Mesh(new THREE.BoxGeometry(2.6, 1.2, 0.04), MAT.metalDark);
    pegboard.position.set(0, 1.6, -0.45);
    wb.add(pegboard);

    const toolCab = new THREE.Mesh(new THREE.BoxGeometry(0.95, 1.05, 0.65), MAT.redHazard);
    toolCab.position.set(1.8, 0.55, 0);
    wb.add(toolCab);

    return wb;
}

// 8. Stasiun Pembersih Mata & Pancuran Darurat (Emergency Shower & Eyewash)
function createEmergencyEyeWashStation(x, z) {
    const ew = new THREE.Group();
    ew.position.set(x, 0, z);

    const pipeMat = new THREE.MeshStandardMaterial({ color: 0x059669 });
    const bowlMat = MAT.metalSilver;

    const vPipe = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 2.3, 8), pipeMat);
    vPipe.position.set(0, 1.15, 0);
    const bowl = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.14, 0.12, 12), bowlMat);
    bowl.position.set(0, 1.05, 0.15);
    const showerHead = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.14, 12), bowlMat);
    showerHead.position.set(0, 2.25, 0.25);
    showerHead.rotation.x = Math.PI;

    const sign = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.3, 0.04), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    sign.position.set(0, 2.5, 0);
    ew.add(vPipe, bowl, showerHead, sign);

    return ew;
}

// 9. Tempat Sampah Daur Ulang Industri (Industrial 3-Bin Recycling Station)
function createTrashRecyclingStation(x, z) {
    const tr = new THREE.Group();
    tr.position.set(x, 0, z);

    const bins = [
        { color: 0x10B981, label: 'ORGANIC' },
        { color: 0x0284C7, label: 'PAPER/BOX' },
        { color: 0xEF4444, label: 'HAZMAT' }
    ];

    bins.forEach((b, idx) => {
        const binMesh = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.85, 0.48), new THREE.MeshStandardMaterial({ color: b.color, roughness: 0.5 }));
        binMesh.position.set((idx - 1) * 0.65, 0.425, 0);
        tr.add(binMesh);
    });

    return tr;
}

// 10. Kaca Cembung Keselamatan Persimpangan Lorong (Convex Traffic Safety Mirror)
function createConvexSafetyMirror(x, z, rotY) {
    const cm = new THREE.Group();
    cm.position.set(x, 2.8, z);
    cm.rotation.y = rotY;

    const arm = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 0.7, 8), MAT.metalDark);
    arm.rotation.x = Math.PI / 4;
    arm.position.set(0, 0, 0.25);
    const rim = new THREE.Mesh(new THREE.CylinderGeometry(0.48, 0.48, 0.08, 16), MAT.yellowSafety);
    rim.rotation.x = Math.PI / 2;
    rim.position.set(0, 0.25, 0.5);
    const mirror = new THREE.Mesh(new THREE.SphereGeometry(0.45, 16, 8, 0, Math.PI * 2, 0, Math.PI / 3), new THREE.MeshStandardMaterial({ color: 0xE2E8F0, metalness: 0.95, roughness: 0.05 }));
    mirror.position.set(0, 0.25, 0.54);
    mirror.rotation.x = Math.PI;

    cm.add(arm, rim, mirror);
    return cm;
}

// FORKLIFT & PETUGAS DERMAGA INBOUND (BAY 1, 2, 3) - BERGERAK AKTIF
// Forklift 1 di Bay 1 Staging (Warna Oranye Linde - Mengangkut Palet Drum Farmasi)
const flBay1 = createDetailedForklift(-26.5, -27.5, 0, true, 0xEA580C, 'drums');
dockGroup.add(flBay1);
ambientVehicles.push({ type: 'shuttle', group: flBay1, p0: [-26.5, -27.5], p1: [-26.5, -16.5], speed: 2.1, dwellSec: 1.8, turnSec: 0.85, t: 0.1, forkAmp: 0.18 });

const wkDock1 = createWarehouseWorker(-22.0, -24.5, Math.PI / 2, 'checker');
dockGroup.add(wkDock1);
ambientWorkers.push({ group: wkDock1, mode: 'patrol', waypoints: [[-22.0, -24.5, Math.PI], [-17.5, -24.5, Math.PI]], speed: 1.25, dwellSec: 2.0, idx: 0, progress: 0, wait: 0.2, stridePhase: 0 });

// Forklift 2 di Jalur Penghubung Dermaga Inbound (Warna Kuning - Mengangkut Paket Ekspor)
const flInbound = createDetailedForklift(-22.5, -27.4, Math.PI / 2, true, 0xF59E0B, 'boxes');
dockGroup.add(flInbound);
ambientVehicles.push({ type: 'shuttle', group: flInbound, p0: [-22.5, -27.4], p1: [-13.5, -27.4], speed: 2.3, dwellSec: 1.6, turnSec: 0.85, t: 0.45, forkAmp: 0.16 });

// Forklift 3 di Bay 3 Staging (Warna Biru Still - Mengangkut Peti Kayu Ekspor)
const flBay3 = createDetailedForklift(19.8, -25.0, Math.PI / 2, true, 0x0284C7, 'crate');
dockGroup.add(flBay3);
ambientVehicles.push({ type: 'shuttle', group: flBay3, p0: [19.8, -25.0], p1: [29.2, -25.0], speed: 2.2, dwellSec: 1.9, turnSec: 0.85, t: 0.3, forkAmp: 0.2 });

const wkDock3 = createWarehouseWorker(18.2, -27.5, 0, 'clipboard');
dockGroup.add(wkDock3);
ambientWorkers.push({ group: wkDock3, mode: 'patrol', waypoints: [[18.2, -27.5, Math.PI / 2], [18.2, -20.5, -Math.PI / 2]], speed: 1.15, dwellSec: 2.2, idx: 0, progress: 0, wait: 0.7, stridePhase: 0 });

// Tumpukan Palet Kosong untuk Staging Cepat
dockGroup.add(createEmptyPalletStack(-30.0, -28.0, 7));
dockGroup.add(createEmptyPalletStack(26.5, -28.0, 7));

// Stasiun Pengisian Baterai Forklift (Battery Charger Bay)
const chargerBay = new THREE.Group();
chargerBay.position.set(15, 0, -25.5);
const padCharger = new THREE.Mesh(new THREE.PlaneGeometry(3.6, 3.8), new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.8 }));
padCharger.rotation.x = -Math.PI / 2;
padCharger.position.y = 0.03;
const chargerUnit = new THREE.Mesh(new THREE.BoxGeometry(0.8, 1.6, 0.6), MAT.injourneyTeal);
chargerUnit.position.set(1.4, 0.8, -1.2);
const chargerScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.25), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
chargerScreen.position.set(1.4, 1.25, -0.89);
chargerBay.add(padCharger, chargerUnit, chargerScreen);
chargerBay.add(createDetailedForklift(-0.2, 0, 0, false, 0xF59E0B));
dockGroup.add(chargerBay);

const dockDecal = makeFloorDecal("INBOUND DOCKS", "RECEIVING BAY 1 - 3", 8.0, 3.2, "#BAE9F4");
dockDecal.position.set(-5.0, 0.03, -40.0);
signsGroup.add(dockDecal);

// ─────────────────────────────────────────────────────────────────────────────
// 5. GERBANG SCAN RFID AIDC (Z = -27.5)
// ─────────────────────────────────────────────────────────────────────────────
let rfidScanCurtain = null;
let rfidPointLight = null;
let rfidBeaconMat = new THREE.MeshBasicMaterial({ color: 0x0CA1AF });

const rfidPortalGroup = new THREE.Group();
rfidPortalGroup.position.set(-5.0, 0, -27.5);

// Tiang Penyangga Kiri & Kanan (InJourney Teal & Baja Industri)
const pPostL = new THREE.Mesh(new THREE.BoxGeometry(0.4, 5.6, 0.4), MAT.injourneyTeal);
pPostL.position.set(-3.2, 2.8, 0);
const pPostR = new THREE.Mesh(new THREE.BoxGeometry(0.4, 5.6, 0.4), MAT.injourneyTeal);
pPostR.position.set(3.2, 2.8, 0);
const pArch = new THREE.Mesh(new THREE.BoxGeometry(6.8, 0.45, 0.45), MAT.injourneyTeal);
pArch.position.set(0, 5.5, 0);

// Basis Pondasi Tiang Portal Baja Hitam
[-3.2, 3.2].forEach(bx => {
    const pBase = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.15, 0.85), MAT.metalDark);
    pBase.position.set(bx, 0.075, 0);
    rfidPortalGroup.add(pBase);
});

// Bilah Emisi Sinar Laser Scan Cyan Neon
const scanBarMat = new THREE.MeshBasicMaterial({ color: 0x00F5FF });
const scanBarL = new THREE.Mesh(new THREE.BoxGeometry(0.12, 3.8, 0.12), scanBarMat);
scanBarL.position.set(-2.9, 2.8, 0);
const scanBarR = new THREE.Mesh(new THREE.BoxGeometry(0.12, 3.8, 0.12), scanBarMat);
scanBarR.position.set(2.9, 2.8, 0);

// Tirai Laser Scan Holografik Transparan (Menyala saat kargo melintas)
const curtainGeo = new THREE.PlaneGeometry(5.6, 4.0);
const curtainMat = new THREE.MeshBasicMaterial({
    color: 0x00F5FF,
    transparent: true,
    opacity: 0,
    side: THREE.DoubleSide
});
rfidScanCurtain = new THREE.Mesh(curtainGeo, curtainMat);
rfidScanCurtain.position.set(0, 2.8, 0);

// 4 Antena Patch Array High-Speed RFID Tunnel (2 Kiri, 2 Kanan)
[-3.0, 3.0].forEach(ax => {
    [1.8, 3.8].forEach(ay => {
        const patch = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.8, 0.8), new THREE.MeshStandardMaterial({ color: 0xE2E8F0, roughness: 0.3 }));
        patch.position.set(ax, ay, 0);
        const patchLed = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.08, 0.16), new THREE.MeshBasicMaterial({ color: 0x00F5FF }));
        patchLed.position.set(ax, ay, 0.35);
        rfidPortalGroup.add(patch, patchLed);
    });
});

// Sensor Fotoelektrik Inframerah (Detektor Kedatangan Koli)
[-3.0, 3.0].forEach(sx => {
    const eye = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.16, 0.14), MAT.metalDark);
    eye.position.set(sx, 0.75, 0);
    const eyeLens = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.06, 0.06), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    eyeLens.position.set(sx, 0.75, 0);
    rfidPortalGroup.add(eye, eyeLens);
});

// Lampu Beacon Indikator & Spotlight Terang di Atas Gerbang
const beaconPole = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.4), MAT.metalSilver);
beaconPole.position.set(0, 5.85, 0);
const beaconBulb = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.22, 16), rfidBeaconMat);
beaconBulb.position.set(0, 6.1, 0);
rfidPointLight = new THREE.PointLight(0x00F5FF, 0, 16, 1.2);
rfidPointLight.position.set(0, 5.0, 0);

// Gelombang Denyut Pemindai Nirkabel di Lantai (Local Position = 0, 0.05, 0)
const rfidWaveGeo = new THREE.RingGeometry(0.3, 3.4, 32);
const rfidWaveMat = new THREE.MeshBasicMaterial({ color: 0x00F5FF, transparent: true, opacity: 0, side: THREE.DoubleSide });
const rfidWaveMesh = new THREE.Mesh(rfidWaveGeo, rfidWaveMat);
rfidWaveMesh.rotation.x = Math.PI / 2;
rfidWaveMesh.position.set(0, 0.05, 0);

// Papan Nama Signboard Dua Sisi (Menghadap Selatan & Menghadap Utara)
const rfidPlaqueSouth = makeMountedSignboard("AIDC RFID SCANNER", "GS1 SSCC-18 MANIFEST VALIDATOR", 5.2, 0.7, "#1E4E79");
rfidPlaqueSouth.position.set(0, 5.5, 0.25);

const rfidPlaqueNorth = makeMountedSignboard("AIDC RFID SCANNER", "GS1 SSCC-18 MANIFEST VALIDATOR", 5.2, 0.7, "#1E4E79");
rfidPlaqueNorth.position.set(0, 5.5, -0.25);
rfidPlaqueNorth.rotation.y = Math.PI;

const rfidFloorDecal = makeFloorDecal("AIDC RFID PORTAL", "AUTOMATED SCANNER", 5.2, 2.2, "#1E4E79");
rfidFloorDecal.position.set(-5.0, 0.035, -27.5);
signsGroup.add(rfidFloorDecal);

rfidPortalGroup.add(pPostL, pPostR, pArch, scanBarL, scanBarR, rfidScanCurtain, beaconPole, beaconBulb, rfidPointLight, rfidWaveMesh, rfidPlaqueSouth, rfidPlaqueNorth);
rfidGroup.add(rfidPortalGroup);

bindInteractive(pPostL, 'rfid');
bindInteractive(pPostR, 'rfid');
bindInteractive(pArch, 'rfid');

// ─────────────────────────────────────────────────────────────────────────────
// 6. JARINGAN KONVEYOR KONTINU & PNEUMATIC DIVERTER ARM
// ─────────────────────────────────────────────────────────────────────────────
const animatedRollers = [];

function createConveyorSegment(x, z, lenX, lenZ, options = {}) {
    const cg = new THREE.Group();
    cg.position.set(x, 0.4, z);

    // Bed Utama Konveyor (Struktur Baja C-Channel Hitam Industri)
    const bed = new THREE.Mesh(new THREE.BoxGeometry(lenX, 0.25, lenZ), MAT.metalDark);
    bed.position.y = -0.12;
    bed.receiveShadow = true;
    cg.add(bed);

    const isZAxis = options.axis ? (options.axis === 'z') : (lenZ >= lenX);

    // Rel Pengaman Samping Baja & Aksen Teal InJourney
    if (isZAxis) {
        [-lenX / 2 - 0.03, lenX / 2 + 0.03].forEach(px => {
            const sideChannel = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.32, lenZ), MAT.metalDark);
            sideChannel.position.set(px, 0.02, 0);
            const stripe = new THREE.Mesh(new THREE.BoxGeometry(0.065, 0.06, lenZ), MAT.injourneyTeal);
            stripe.position.set(px, 0.12, 0);
            cg.add(sideChannel, stripe);

            if (options.rails !== false) {
                const rail = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.16, lenZ), MAT.yellowSafety);
                rail.position.set(px, 0.26, 0);
                cg.add(rail);
            }
        });
    } else {
        [-lenZ / 2 - 0.03, lenZ / 2 + 0.03].forEach(pz => {
            const sideChannel = new THREE.Mesh(new THREE.BoxGeometry(lenX, 0.32, 0.06), MAT.metalDark);
            sideChannel.position.set(0, 0.02, pz);
            const stripe = new THREE.Mesh(new THREE.BoxGeometry(lenX, 0.06, 0.065), MAT.injourneyTeal);
            stripe.position.set(0, 0.12, pz);
            cg.add(sideChannel, stripe);

            if (options.rails !== false) {
                const rail = new THREE.Mesh(new THREE.BoxGeometry(lenX, 0.16, 0.05), MAT.yellowSafety);
                rail.position.set(0, 0.26, pz);
                cg.add(rail);
            }
        });
    }

    // Kaki Baja Konveyor dengan Plat Landasan Lantai
    const numLegsX = Math.max(2, Math.round(lenX / 3.8));
    const numLegsZ = Math.max(2, Math.round(lenZ / 3.8));
    for (let ix = 0; ix < numLegsX; ix++) {
        for (let iz = 0; iz < numLegsZ; iz++) {
            const lx = -lenX / 2 + 0.25 + (ix / Math.max(1, numLegsX - 1)) * (lenX - 0.5);
            const lz = -lenZ / 2 + 0.25 + (iz / Math.max(1, numLegsZ - 1)) * (lenZ - 0.5);
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.055, 0.055, 0.4, 8), MAT.metalDark);
            leg.position.set(lx, -0.2, lz);
            const baseFoot = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.03, 0.18), MAT.metalDark);
            baseFoot.position.set(lx, -0.39, lz);
            cg.add(leg, baseFoot);
        }
    }

    // Rollers Berputar Presisi Stainless Steel
    // Rotasi geometri langsung diterapkan di level BufferGeometry sehingga mesh.rotation selalu murni (0,0,0)
    if (isZAxis) {
        const rollerLen = lenX - 0.16;
        const rollerGeo = new THREE.CylinderGeometry(0.055, 0.055, rollerLen, 14);
        rollerGeo.rotateZ(Math.PI / 2); // Panjang silinder membentang sepanjang sumbu X

        for (let rz = -lenZ / 2 + 0.25; rz <= lenZ / 2 - 0.25; rz += 0.38) {
            const rol = new THREE.Mesh(rollerGeo, MAT.conveyorRoller);
            rol.position.set(0, 0.06, rz);
            cg.add(rol);
            animatedRollers.push({ mesh: rol, axis: 'x', dir: 1 });
        }
    } else {
        const rollerLen = lenZ - 0.16;
        const rollerGeo = new THREE.CylinderGeometry(0.055, 0.055, rollerLen, 14);
        rollerGeo.rotateX(Math.PI / 2); // Panjang silinder membentang sepanjang sumbu Z

        for (let rx = -lenX / 2 + 0.25; rx <= lenX / 2 - 0.25; rx += 0.38) {
            const rol = new THREE.Mesh(rollerGeo, MAT.conveyorRoller);
            rol.position.set(rx, 0.06, 0);
            cg.add(rol);
            animatedRollers.push({ mesh: rol, axis: 'z', dir: -1 });
        }
    }
    return cg;
}

// Meja Belokan Caster 90 Derajat (Omnidirectional Ball Transfer Corner Bed)
function createCornerTransferBed(x, z, size = 2.8) {
    const cbg = new THREE.Group();
    cbg.position.set(x, 0.4, z);

    // Bed Platform
    const bed = new THREE.Mesh(new THREE.BoxGeometry(size, 0.25, size), MAT.metalDark);
    bed.position.y = -0.12;
    bed.receiveShadow = true;
    cbg.add(bed);

    // Plat Atas Kromium
    const plate = new THREE.Mesh(new THREE.BoxGeometry(size - 0.1, 0.02, size - 0.1), MAT.metalSilver);
    plate.position.y = 0.01;
    cbg.add(plate);

    // Grid Bola Transfer Baja Multi-Arah (Omnidirectional Ball Casters)
    const ballGeo = new THREE.SphereGeometry(0.048, 12, 10);
    const spacing = 0.38;
    for (let bx = -size / 2 + 0.35; bx <= size / 2 - 0.35; bx += spacing) {
        for (let bz = -size / 2 + 0.35; bz <= size / 2 - 0.35; bz += spacing) {
            const cup = new THREE.Mesh(new THREE.CylinderGeometry(0.058, 0.058, 0.04, 10), MAT.metalDark);
            cup.position.set(bx, 0.03, bz);
            const ball = new THREE.Mesh(ballGeo, MAT.metalSilver);
            ball.position.set(bx, 0.06, bz);
            cbg.add(cup, ball);
        }
    }

    // Pagar Pengarah Sudut Luar (Chamfer Deflector Guide 45 Derajat di Sudut Barat Daya)
    const outRailW = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.35, size), MAT.metalDark);
    outRailW.position.set(-size / 2 - 0.03, 0.12, 0);
    const outRailS = new THREE.Mesh(new THREE.BoxGeometry(size, 0.35, 0.06), MAT.metalDark);
    outRailS.position.set(0, 0.12, size / 2 + 0.03);
    const deflector = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.38, 1.4), MAT.yellowSafety);
    deflector.rotation.y = Math.PI / 4;
    deflector.position.set(-size / 2 + 0.45, 0.14, size / 2 - 0.45);
    cbg.add(outRailW, outRailS, deflector);

    // Kaki Penopang
    [-size / 2 + 0.3, size / 2 - 0.3].forEach(lx => {
        [-size / 2 + 0.3, size / 2 - 0.3].forEach(lz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.4, 8), MAT.metalDark);
            leg.position.set(lx, -0.2, lz);
            cbg.add(leg);
        });
    });

    return cbg;
}

// Meja Transfer Bola Multi-Arah (Simetris Tanpa Dinding Penghalang Samping)
function createJunctionTransferBed(x, z, size = 2.6) {
    const jg = new THREE.Group();
    jg.position.set(x, 0.4, z);
    const bed = new THREE.Mesh(new THREE.BoxGeometry(size, 0.25, size), MAT.metalDark);
    bed.position.y = -0.12;
    bed.receiveShadow = true;
    const plate = new THREE.Mesh(new THREE.BoxGeometry(size - 0.1, 0.02, size - 0.1), MAT.metalSilver);
    plate.position.y = 0.01;
    jg.add(bed, plate);
    const ballGeo = new THREE.SphereGeometry(0.048, 10, 8);
    for (let bx = -size / 2 + 0.35; bx <= size / 2 - 0.35; bx += 0.42) {
        for (let bz = -size / 2 + 0.35; bz <= size / 2 - 0.35; bz += 0.42) {
            const ball = new THREE.Mesh(ballGeo, MAT.metalSilver);
            ball.position.set(bx, 0.05, bz);
            jg.add(ball);
        }
    }
    [-size / 2 + 0.28, size / 2 - 0.28].forEach(lx => {
        [-size / 2 + 0.28, size / 2 - 0.28].forEach(lz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.4, 8), MAT.metalDark);
            leg.position.set(lx, -0.2, lz);
            jg.add(leg);
        });
    });
    return jg;
}

// 1. Jalur Infeed Utama Dermaga Bay 2 (-5.0, Z = -35.5 s.d. -32.4) sebelum penggabungan Feeder
conveyorGroup.add(createConveyorSegment(-5.0, -33.95, 2.4, 3.1, { axis: 'z' }));

// 2. Jalur Feeder Terpadu dari Dermaga 1 (-26.0) & Dermaga 3 (+22.0) bergabung ke (-5.0, -31.0) sebelum RFID
conveyorGroup.add(createConveyorSegment(-26.0, -33.9, 2.4, 3.2, { axis: 'z' }));
conveyorGroup.add(createJunctionTransferBed(-26.0, -31.0, 2.6));
conveyorGroup.add(createConveyorSegment(-15.55, -31.0, 18.3, 2.2, { axis: 'x' }));

conveyorGroup.add(createConveyorSegment(22.0, -33.9, 2.4, 3.2, { axis: 'z' }));
conveyorGroup.add(createJunctionTransferBed(22.0, -31.0, 2.6));
conveyorGroup.add(createConveyorSegment(8.55, -31.0, 24.3, 2.2, { axis: 'x' }));

conveyorGroup.add(createJunctionTransferBed(-5.0, -31.0, 2.8));

// 3. Jalur Utama Menuju & Melewati Gerbang Portal RFID AIDC (Z = -29.6 s.d. -25.7, Portal di Z = -27.5)
conveyorGroup.add(createConveyorSegment(-5.0, -27.65, 2.4, 3.9, { axis: 'z' }));

// 4. Manifold Distribusi Masuk X-Ray (Infeed Splitter di Z = -24.5 untuk Line 1, 2, 3)
const XRAY_LINE_X = { 1: -12.5, 2: -5.0, 3: 2.5 };
const XRAY_Z_RFID = -27.5;
const XRAY_Z_INFEED = -24.5;
const XRAY_Z_CENTER = -19.0;
const XRAY_Z_EXIT_READY = -14.8;
const XRAY_Z_OUTFEED = -12.0;

function getActiveXrayX(bayNum = activeBayNum) {
    return XRAY_LINE_X[bayNum] ?? -5.0;
}

[-12.5, -5.0, 2.5].forEach(lx => {
    conveyorGroup.add(createJunctionTransferBed(lx, -24.5, 2.4));
});
conveyorGroup.add(createConveyorSegment(-8.75, -24.5, 5.1, 2.2, { axis: 'x' }));
conveyorGroup.add(createConveyorSegment(-1.25, -24.5, 5.1, 2.2, { axis: 'x' }));

// 5. Tiga Jalur Screening X-Ray Lengkap: Lead-In (-23.3..-21.5), Tunnel (-21.5..-16.5), & Lead-Out (-16.5..-13.3)
[-12.5, -5.0, 2.5].forEach(lx => {
    conveyorGroup.add(createConveyorSegment(lx, -22.4, 2.2, 1.8, { axis: 'z' }));
    conveyorGroup.add(createConveyorSegment(lx, -19.0, 2.2, 5.0, { rails: false, axis: 'z' }));
    conveyorGroup.add(createConveyorSegment(lx, -14.9, 2.2, 3.2, { axis: 'z' }));
});

// 6. Manifold Keluar X-Ray & Jalur Diverter di Z = -12.0 (Sepenuhnya Bersih di Selatan Terowongan X-Ray)
[-12.5, -5.0, 2.5].forEach(lx => {
    conveyorGroup.add(createJunctionTransferBed(lx, -12.0, 2.6));
});
conveyorGroup.add(createConveyorSegment(-8.75, -12.0, 4.9, 2.2, { axis: 'x' }));
conveyorGroup.add(createConveyorSegment(-1.25, -12.0, 4.9, 2.2, { axis: 'x' }));

// 7. Dua Unit Pneumatic Swing Diverter Arm di Sisi Selatan Manifold (Tanpa Menghalangi Jalur Lain)
const diverterGroup = new THREE.Group();

// Diverter Utama Line 1/2 di pojok SW junction (-6.2, -10.75)
const divPed2 = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.24, 0.78, 12), MAT.yellowSafety);
divPed2.position.set(-6.2, 0.39, -10.75);
const divHead2 = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.22, 0.42), MAT.metalDark);
divHead2.position.set(-6.2, 0.88, -10.75);
const divArmPivot2 = new THREE.Group();
divArmPivot2.position.set(-6.2, 0.72, -10.75);
const divBlade2 = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.42, 2.7), MAT.redHazard);
divBlade2.position.set(0, 0, 1.35);
const divBladeCap2 = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.06, 2.7), MAT.yellowSafety);
divBladeCap2.position.set(0, 0.24, 1.35);
divArmPivot2.add(divBlade2, divBladeCap2);

// Diverter Line 3 di pojok SE junction (+3.6, -10.75)
const divPed3 = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.24, 0.78, 12), MAT.yellowSafety);
divPed3.position.set(3.6, 0.39, -10.75);
const divHead3 = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.22, 0.42), MAT.metalDark);
divHead3.position.set(3.6, 0.88, -10.75);
const divArmPivot3 = new THREE.Group();
divArmPivot3.position.set(3.6, 0.72, -10.75);
const divBlade3 = new THREE.Mesh(new THREE.BoxGeometry(2.7, 0.42, 0.14), MAT.redHazard);
divBlade3.position.set(-1.35, 0, 0);
const divBladeCap3 = new THREE.Mesh(new THREE.BoxGeometry(2.7, 0.06, 0.16), MAT.yellowSafety);
divBladeCap3.position.set(-1.35, 0.24, 0);
divArmPivot3.add(divBlade3, divBladeCap3);

diverterGroup.add(divPed2, divHead2, divArmPivot2, divPed3, divHead3, divArmPivot3);
scene.add(diverterGroup);

function resetDiverters() {
    divArmPivot2.rotation.y = 0;
    divArmPivot3.rotation.y = 0;
}

function setDiverterPush(bayNum, pushFactor) {
    if (bayNum === 1) {
        divArmPivot2.rotation.y = Math.PI * 0.50 * pushFactor;
        divArmPivot3.rotation.y = 0;
    } else if (bayNum === 2) {
        divArmPivot2.rotation.y = Math.PI * 0.74 * pushFactor;
        divArmPivot3.rotation.y = 0;
    } else if (bayNum === 3) {
        divArmPivot2.rotation.y = 0;
        divArmPivot3.rotation.y = -Math.PI * 0.25 * pushFactor;
    }
}

// 8. Jalur Konveyor Isolasi Masuk ke Ruang Karantina (Location 3B di X = 22, Z = -12.0)
// Membentang lurus & bersih ke timur (+X) dari X = 3.8 sampai tepi meja ETD Ruang Karantina di X = 22.2
conveyorGroup.add(createConveyorSegment(13.0, -12.0, 18.4, 2.2, { axis: 'x' }));

// 8B. Jalur Konveyor Pengembalian Barang Suspect (Reject Return Lane: Zona 3B -> Dock Bay 4 di X = 27.5)
// Menghubungkan ujung timur meja pemeriksaan sekunder (X=26.7, Z=-12.0) ke Roll-Up Reject Bay 4 (X=27.5, Z=-35.75)
conveyorGroup.add(createJunctionTransferBed(27.5, -12.0, 2.4));
conveyorGroup.add(createConveyorSegment(27.5, -24.4, 2.2, 22.4, { axis: 'z' }));
const rejectLaneDecal = makeFloorDecal("REJECT RETURN LANE", "KARANTINA 3B -> DOCK BAY 04", 3.6, 1.4, "#EF4444");
rejectLaneDecal.position.set(27.5, 0.035, -27.2);
signsGroup.add(rejectLaneDecal);

// 9. Jalur Utama Kargo Aman (CLEARED) Keluar Manifold LURUS Menuju Central Storage (Z = -10.7 s.d. Z = 6.6)
conveyorGroup.add(createConveyorSegment(-5.0, -2.05, 2.4, 17.3, { axis: 'z' }));

// 10. Meja Belokan Caster Bed 90 Derajat di Titik Pertemuan X = -5.0, Z = 8.0
conveyorGroup.add(createCornerTransferBed(-5.0, 8.0, 2.8));

// 11. Segmen Penghubung Masuk ke Meja Perakitan ULD (Dari X = -3.6 ke X = -2.2 pada Z = 8.0)
conveyorGroup.add(createConveyorSegment(-2.9, 8.0, 1.4, 2.4));

// 12. Konveyor Transfer Central Storage ke Smart Floor Scale 15T (Dari X = 2.2 ke X = 32.5 pada Z = 8.0)
// Panjang 30.3m, center X = 17.35, bertemu presisi di bibir timbangan tanpa tumpang tindih
conveyorGroup.add(createConveyorSegment(17.35, 8.0, 30.3, 2.4));

// 13. Rel Transfer Timbangan ke Gerbang Airside & High-Loader (Dari X = 37.5 ke X = 60.0 pada Z = 8.0)
// Panjang 22.5m, center X = 48.75, mulai tepat dari bibir keluar timbangan hingga platform High-Loader
conveyorGroup.add(createConveyorSegment(48.75, 8.0, 22.5, 2.4));

// ─────────────────────────────────────────────────────────────────────────────
// 7. TEROWONGAN X-RAY SCREENING (LINES 1, 2, 3) & STASIUN OPERATOR AVSEC
// ─────────────────────────────────────────────────────────────────────────────
const xrBeaconMats = {
    1: new THREE.MeshBasicMaterial({ color: 0x10B981 }),
    2: new THREE.MeshBasicMaterial({ color: 0x10B981 }),
    3: new THREE.MeshBasicMaterial({ color: 0x10B981 })
};
const xrBeaconMat = xrBeaconMats[2];

function getActiveXrBeaconMat() {
    return xrBeaconMats[activeBayNum] || xrBeaconMats[2];
}

function createDetailedXrayTunnel(xPos, lineNum) {
    const xr = new THREE.Group();
    xr.position.set(xPos, 0, -19.0);

    const tunnel = new THREE.Mesh(new THREE.BoxGeometry(3.6, 3.2, 5.0), MAT.metalDark);
    tunnel.position.y = 1.6;
    tunnel.castShadow = true;

    // Aksen Stripe Teal
    [-1.81, 1.81].forEach(px => {
        const sidePanel = new THREE.Mesh(new THREE.BoxGeometry(0.04, 2.2, 4.5), MAT.injourneyTeal);
        sidePanel.position.set(px, 1.6, 0);
        xr.add(sidePanel);
    });

    const core = new THREE.Mesh(new THREE.BoxGeometry(2.65, 2.4, 5.05), new THREE.MeshBasicMaterial({ color: 0x090D16 }));
    core.position.y = 1.5;

    // Tirai Timbal
    [-2.52, 2.52].forEach(cz => {
        const curtain = new THREE.Mesh(new THREE.BoxGeometry(2.42, 2.2, 0.08), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.9 }));
        curtain.position.set(0, 1.5, cz);
        xr.add(curtain);
    });

    // Generator Dome Oranye di Atas
    const dome = new THREE.Mesh(new THREE.CylinderGeometry(0.65, 0.65, 0.5, 16), new THREE.MeshStandardMaterial({ color: 0xF59E0B, metalness: 0.6 }));
    dome.position.set(0, 3.45, 0);

    // Papan Label Line 1 / 2 / 3 pada Lintel Depan & Belakang
    const badgeSouth = makeMountedSignboard('X-RAY LINE ' + lineNum, 'DUAL-VIEW AVSEC', 2.25, 0.44, '#F59E0B');
    badgeSouth.position.set(0, 2.9, 2.55);
    const badgeNorth = makeMountedSignboard('X-RAY LINE ' + lineNum, 'DUAL-VIEW AVSEC', 2.25, 0.44, '#F59E0B');
    badgeNorth.position.set(0, 2.9, -2.55);
    badgeNorth.rotation.y = Math.PI;

    // Beacon Status LED per Line
    const beaconMat = xrBeaconMats[lineNum] || xrBeaconMats[2];
    const beacon = new THREE.Mesh(new THREE.SphereGeometry(0.18, 12, 12), beaconMat);
    beacon.position.set(1.55, 3.1, 2.54);

    xr.add(tunnel, core, dome, badgeSouth, badgeNorth, beacon);
    return xr;
}

// 3 Unit Mesin Dual-View X-Ray Screening (Line 1, 2, 3 Terhubung Penuh ke Manifold)
[
    { x: -12.5, line: 1 },
    { x: -5.0,  line: 2 },
    { x: 2.5,   line: 3 }
].forEach(item => {
    xrayGroup.add(createDetailedXrayTunnel(item.x, item.line));
});

// Stasiun Meja Operator AVSEC Lengkap dengan Monitor Dual-Screen
function createAvsecOperatorStation(x, z) {
    const st = new THREE.Group();
    st.position.set(x, 0, z);

    const desk = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.95, 1.1), MAT.metalSilver);
    desk.position.set(0, 0.475, 0);

    // Dual Screens: Organik (Orange) & Logam (Blue)
    const monL = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.55, 0.06), MAT.metalDark);
    monL.position.set(-0.48, 1.25, -0.1);
    monL.rotation.y = 0.12;
    const scrL = new THREE.Mesh(new THREE.PlaneGeometry(0.78, 0.48), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    scrL.position.set(-0.48, 1.25, -0.06);
    scrL.rotation.y = 0.12;

    const monR = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.55, 0.06), MAT.metalDark);
    monR.position.set(0.48, 1.25, -0.1);
    monR.rotation.y = -0.12;
    const scrR = new THREE.Mesh(new THREE.PlaneGeometry(0.78, 0.48), new THREE.MeshBasicMaterial({ color: 0x0284C7 }));
    scrR.position.set(0.48, 1.25, -0.06);
    scrR.rotation.y = -0.12;

    const chair = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.55, 0.55), new THREE.MeshStandardMaterial({ color: 0x0F172A }));
    chair.position.set(0, 0.5, 0.85);

    st.add(desk, monL, scrL, monR, scrR, chair);
    return st;
}

xrayGroup.add(createAvsecOperatorStation(-9.0, -9.2));
xrayGroup.add(createAvsecOperatorStation(-1.0, -9.2));

// Gantry Arch "AVSEC CLEARANCE GANTRY" di Z = -7.2 (Di Selatan Area Operator & Jalur Karantina)
const gantryArch = new THREE.Group();
gantryArch.position.set(-5.0, 0, -7.2);
const gP1 = new THREE.Mesh(new THREE.BoxGeometry(0.35, 4.4, 0.35), MAT.metalDark);
gP1.position.set(-10.0, 2.2, 0);
const gP2 = new THREE.Mesh(new THREE.BoxGeometry(0.35, 4.4, 0.35), MAT.metalDark);
gP2.position.set(10.0, 2.2, 0);
const gBeam = new THREE.Mesh(new THREE.BoxGeometry(20.4, 0.45, 0.4), MAT.metalDark);
gBeam.position.set(0, 4.4, 0);

const gantryCanvas = document.createElement('canvas');
gantryCanvas.width = 512;
gantryCanvas.height = 90;
const gCtx = gantryCanvas.getContext('2d');
const gantryTex = new THREE.CanvasTexture(gantryCanvas);

function updateAvsecGantryStatus(activeLineNum = 2) {
    gCtx.fillStyle = '#081428';
    gCtx.fillRect(0, 0, 512, 90);
    gCtx.strokeStyle = '#1E4E79';
    gCtx.lineWidth = 4;
    gCtx.strokeRect(4, 4, 504, 82);
    gCtx.fillStyle = '#1E4E79';
    gCtx.font = '900 24px Barlow, sans-serif';
    gCtx.textAlign = 'center';
    gCtx.fillText('AVSEC CLEARANCE GANTRY', 256, 38);
    gCtx.fillStyle = '#10B981';
    gCtx.font = 'bold 15px monospace';
    const l1 = activeLineNum === 1 ? 'ACTIVE' : 'READY';
    const l2 = activeLineNum === 2 ? 'ACTIVE' : 'READY';
    const l3 = activeLineNum === 3 ? 'ACTIVE' : 'READY';
    gCtx.fillText(`● LINE 1: ${l1}  ● LINE 2: ${l2}  ● LINE 3: ${l3}`, 256, 66);
    gantryTex.needsUpdate = true;
}
updateAvsecGantryStatus(2);

const gantrySign = new THREE.Mesh(new THREE.PlaneGeometry(12.0, 0.85), new THREE.MeshBasicMaterial({ map: gantryTex }));
gantrySign.position.set(0, 4.4, 0.22);
const gantrySignNorth = new THREE.Mesh(new THREE.PlaneGeometry(12.0, 0.85), new THREE.MeshBasicMaterial({ map: gantryTex }));
gantrySignNorth.position.set(0, 4.4, -0.22);
gantrySignNorth.rotation.y = Math.PI;
gantryArch.add(gP1, gP2, gBeam, gantrySign, gantrySignNorth);
xrayGroup.add(gantryArch);

const xrFloorDecal = makeFloorDecal("SECURITY SCREENING", "DUAL-VIEW X-RAY MATRIX", 4.2, 1.6, "#F59E0B");
xrFloorDecal.position.set(-8.75, 0.035, -14.65);
signsGroup.add(xrFloorDecal);

const xrDivDecal = makeFloorDecal("PNEUMATIC DIVERTER", "AUTO ROUTE KARANTINA 3B", 4.2, 1.6, "#EF4444");
xrDivDecal.position.set(-1.25, 0.035, -14.65);
signsGroup.add(xrDivDecal);

// ─────────────────────────────────────────────────────────────────────────────
// 8. RUANG KARANTINA RESMI (LOCATION 3B DI X = 22, Z = -12.0)
// ─────────────────────────────────────────────────────────────────────────────
let sirenRotMesh = null;

function createRealisticQuarantineRoom() {
    const q = new THREE.Group();
    q.position.set(22, 0, -12.0);

    // Lantai Epoksi Dark Charcoal Anti-Statik
    const f = new THREE.Mesh(new THREE.PlaneGeometry(16, 10), MAT.floorQuarantine);
    f.rotation.x = -Math.PI / 2;
    f.position.y = 0.04;
    f.receiveShadow = true;
    q.add(f);

    // Garis Hazard Kuning di Tepi Lantai
    const hazMat = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    for (let hx = -7.5; hx <= 7.5; hx += 1.2) {
        const hStrip = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.18), hazMat);
        hStrip.rotation.x = -Math.PI / 2;
        hStrip.position.set(hx, 0.045, -4.85);
        q.add(hStrip);
    }

    const roomW = 16.0;
    const roomD = 10.0;
    const wallH = 4.0;

    // 2. Kolom Struktural Baja Industri di Semua Sudut & Bukaan (Rapih, Kokoh, Presisi)
    const colMat = MAT.metalDark;
    const colGeo = new THREE.BoxGeometry(0.38, wallH + 0.1, 0.38);
    [
        [-roomW / 2, -roomD / 2],
        [roomW / 2, -roomD / 2],
        [roomW / 2, roomD / 2],
        [-roomW / 2, roomD / 2],
        [-roomW / 2, -1.8], // Tiang sisi portal konveyor masuk
        [-roomW / 2, 1.8],  // Tiang sisi portal konveyor masuk
        [4.1, -roomD / 2],  // Tiang sisi barat portal konveyor keluar (Reject Return X=27.5)
        [6.9, -roomD / 2],  // Tiang sisi timur portal konveyor keluar (Reject Return X=27.5)
        [3.6, roomD / 2],   // Tiang kusen pintu akses
        [5.8, roomD / 2]    // Tiang kusen pintu akses
    ].forEach(([cx, cz]) => {
        const col = new THREE.Mesh(colGeo, colMat);
        col.position.set(cx, (wallH + 0.1) / 2, cz);
        q.add(col);
    });

    // 3. Base Plinth Beton Gelap Tahan Benturan di Seluruh Keliling Lantai (plus Bukaan Portal Reject Return)
    const plinthH = 0.6;
    const plinthMat = MAT.wallBasePlinth;

    const plinthBackW = new THREE.Mesh(new THREE.BoxGeometry(12.1, plinthH, 0.36), plinthMat);
    plinthBackW.position.set(-1.95, plinthH / 2, -roomD / 2);

    const plinthBackE = new THREE.Mesh(new THREE.BoxGeometry(1.1, plinthH, 0.36), plinthMat);
    plinthBackE.position.set(7.45, plinthH / 2, -roomD / 2);

    const plinthRight = new THREE.Mesh(new THREE.BoxGeometry(0.36, plinthH, roomD), plinthMat);
    plinthRight.position.set(roomW / 2, plinthH / 2, 0);

    const plinthLeftBack = new THREE.Mesh(new THREE.BoxGeometry(0.36, plinthH, 3.2), plinthMat);
    plinthLeftBack.position.set(-roomW / 2, plinthH / 2, -3.4);

    const plinthLeftFront = new THREE.Mesh(new THREE.BoxGeometry(0.36, plinthH, 3.2), plinthMat);
    plinthLeftFront.position.set(-roomW / 2, plinthH / 2, 3.4);

    const plinthFront = new THREE.Mesh(new THREE.BoxGeometry(11.6, plinthH, 0.36), plinthMat);
    plinthFront.position.set(-2.2, plinthH / 2, roomD / 2);

    q.add(plinthBackW, plinthBackE, plinthRight, plinthLeftBack, plinthLeftFront, plinthFront);

    // 4. Panel Dinding Komposit Industri Modular (#1E293B) — Rapih & Modern
    const wallMat = new THREE.MeshStandardMaterial({
        color: 0x1E293B,
        metalness: 0.45,
        roughness: 0.4
    });

    // A. Dinding Belakang / Utara dengan Bukaan Portal Konveyor Reject Return (local X = +5.5 -> World X = 27.5)
    const wallBackW = new THREE.Mesh(new THREE.BoxGeometry(12.1, wallH - plinthH, 0.3), wallMat);
    wallBackW.position.set(-1.95, plinthH + (wallH - plinthH) / 2, -roomD / 2);

    const wallBackE = new THREE.Mesh(new THREE.BoxGeometry(1.1, wallH - plinthH, 0.3), wallMat);
    wallBackE.position.set(7.45, plinthH + (wallH - plinthH) / 2, -roomD / 2);

    const winBack = new THREE.Mesh(new THREE.BoxGeometry(7.6, 1.4, 0.32), MAT.wallGlass);
    winBack.position.set(-2.4, 2.3, -roomD / 2);

    const wallBackLintel = new THREE.Mesh(new THREE.BoxGeometry(2.8, 1.7, 0.32), MAT.metalDark);
    wallBackLintel.position.set(5.5, wallH - 0.85, -roomD / 2);

    const rejShutterBox = new THREE.Mesh(new THREE.BoxGeometry(2.7, 0.38, 0.46), MAT.redHazard);
    rejShutterBox.position.set(5.5, 2.42, -roomD / 2);

    const rejPvcCurtain = new THREE.Mesh(
        new THREE.PlaneGeometry(2.4, 1.9),
        new THREE.MeshStandardMaterial({ color: 0xFCA5A5, transparent: true, opacity: 0.10, roughness: 0.1, depthWrite: false, side: THREE.DoubleSide })
    );
    rejPvcCurtain.position.set(5.5, 1.35, -roomD / 2);

    // B. Dinding Kanan / Timur (Sisi Airside)
    const wallRight = new THREE.Mesh(new THREE.BoxGeometry(0.3, wallH - plinthH, roomD), wallMat);
    wallRight.position.set(roomW / 2, plinthH + (wallH - plinthH) / 2, 0);

    const winRight = new THREE.Mesh(new THREE.BoxGeometry(0.32, 1.4, 6.0), MAT.wallGlass);
    winRight.position.set(roomW / 2, 2.3, 0);

    // C. Dinding Barat / Kiri (Sisi Konveyor Masuk dari Diverter)
    const wallLeftBack = new THREE.Mesh(new THREE.BoxGeometry(0.3, wallH - plinthH, 3.2), wallMat);
    wallLeftBack.position.set(-roomW / 2, plinthH + (wallH - plinthH) / 2, -3.4);

    const wallLeftFront = new THREE.Mesh(new THREE.BoxGeometry(0.3, wallH - plinthH, 3.2), wallMat);
    wallLeftFront.position.set(-roomW / 2, plinthH + (wallH - plinthH) / 2, 3.4);

    // Balok Lintel Header di atas Portal Konveyor
    const wallLeftLintel = new THREE.Mesh(new THREE.BoxGeometry(0.32, 1.2, 3.6), MAT.metalDark);
    wallLeftLintel.position.set(-roomW / 2, wallH - 0.6, 0);

    // Kotak Shutter Roll-up Konveyor Industri & Strip Tirai PVC Transparan
    const shutterBox = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.45, 3.5), MAT.metalDark);
    shutterBox.position.set(-roomW / 2, wallH - 1.25, 0);
    const shutterRoll = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.18, 3.3, 16), MAT.metalSilver);
    shutterRoll.rotateX(Math.PI / 2);
    shutterRoll.position.set(-roomW / 2, wallH - 1.25, 0);

    const pvcCurtain = new THREE.Mesh(
        new THREE.PlaneGeometry(3.2, 2.0),
        new THREE.MeshStandardMaterial({ color: 0x93C5FD, transparent: true, opacity: 0.08, roughness: 0.1, depthWrite: false, side: THREE.DoubleSide })
    );
    pvcCurtain.rotation.y = Math.PI / 2;
    pvcCurtain.position.set(-roomW / 2, 1.6, 0);

    // D. Dinding Depan / Selatan (Sisi Menghadap Gudang Utama) — kaca pengamatan transparan jernih
    const qGlassObsMat = new THREE.MeshStandardMaterial({ color: 0xBAE6FD, transparent: true, opacity: 0.18, roughness: 0.08, metalness: 0.1, depthWrite: false });
    const glassFront = new THREE.Mesh(new THREE.BoxGeometry(11.2, wallH - plinthH, 0.15), qGlassObsMat);
    glassFront.position.set(-2.2, plinthH + (wallH - plinthH) / 2, roomD / 2);

    [-6.0, -3.5, -1.0, 1.5].forEach(gx => {
        const mullion = new THREE.Mesh(new THREE.BoxGeometry(0.12, wallH - plinthH, 0.2), MAT.metalDark);
        mullion.position.set(gx, plinthH + (wallH - plinthH) / 2, roomD / 2);
        q.add(mullion);
    });

    // Pintu Akses Personel Otomatis (Airlock Door) di Sisi Kanan Depan
    const doorFrame = new THREE.Mesh(new THREE.BoxGeometry(2.0, 2.8, 0.25), MAT.metalDark);
    doorFrame.position.set(4.7, 1.4, roomD / 2);
    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(1.7, 2.6, 0.08), new THREE.MeshStandardMaterial({ color: 0x0F172A, metalness: 0.7, roughness: 0.3 }));
    doorLeaf.position.set(4.7, 1.3, roomD / 2);
    const doorWin = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.8, 0.1), MAT.wallGlass);
    doorWin.position.set(4.7, 1.8, roomD / 2);
    const doorWallFill = new THREE.Mesh(new THREE.BoxGeometry(2.2, wallH - plinthH - 2.8, 0.3), wallMat);
    doorWallFill.position.set(4.7, 2.8 + (wallH - plinthH - 2.8) / 2, roomD / 2);

    // 5. Rangka Balok Header Atas & Lis Parapet Karantina (Top Crown Fascia)
    const capMat = MAT.metalDark;
    const topCapBack = new THREE.Mesh(new THREE.BoxGeometry(roomW + 0.4, 0.25, 0.4), capMat);
    topCapBack.position.set(0, wallH + 0.125, -roomD / 2);
    const topCapFront = new THREE.Mesh(new THREE.BoxGeometry(roomW + 0.4, 0.25, 0.4), capMat);
    topCapFront.position.set(0, wallH + 0.125, roomD / 2);
    const topCapLeft = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.25, roomD), capMat);
    topCapLeft.position.set(-roomW / 2, wallH + 0.125, 0);
    const topCapRight = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.25, roomD), capMat);
    topCapRight.position.set(roomW / 2, wallH + 0.125, 0);

    // Lis Reflektif Kuning/Merah Bahaya di Sepanjang Parapet Depan
    const hazardStripe = new THREE.Mesh(new THREE.BoxGeometry(roomW + 0.45, 0.08, 0.42), MAT.yellowSafety);
    hazardStripe.position.set(0, wallH + 0.22, roomD / 2);

    // Plafon Kaca Panorama (Skylight Observation Cutaway) + Lampu Interior Ruang Karantina agar isi ruangan selalu terlihat jelas
    const ceilGlassMat = new THREE.MeshStandardMaterial({
        color: 0x93C5FD,
        transparent: true,
        opacity: 0.12,
        roughness: 0.1,
        metalness: 0.1,
        depthWrite: false,
        side: THREE.DoubleSide
    });
    const ceil = new THREE.Mesh(new THREE.BoxGeometry(roomW, 0.08, roomD), ceilGlassMat);
    ceil.position.set(0, wallH + 0.04, 0);

    const qInteriorLight = new THREE.PointLight(0xFFFFFF, 3.2, 28);
    qInteriorLight.position.set(1.5, wallH - 0.45, 0);
    q.add(qInteriorLight);

    [[-3.5, -2], [3.5, -2], [-3.5, 2], [3.5, 2]].forEach(([lx, lz]) => {
        const lightPan = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 0.8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        lightPan.rotation.x = Math.PI / 2;
        lightPan.position.set(lx, wallH - 0.02, lz);
        q.add(lightPan);
    });

    q.add(
        wallBackW, wallBackE, winBack, wallBackLintel, rejShutterBox, rejPvcCurtain,
        wallRight, winRight,
        wallLeftBack, wallLeftFront, wallLeftLintel, shutterBox, shutterRoll, pvcCurtain,
        glassFront, doorFrame, doorLeaf, doorWin, doorWallFill,
        topCapBack, topCapFront, topCapLeft, topCapRight, hazardStripe, ceil
    );

    // Meja Stainless Steel Pemeriksaan Sekunder (di X = 2.5, Z = 0 -> World: 24.5, -12.0)
    const examTable = new THREE.Mesh(new THREE.BoxGeometry(4.2, 0.85, 2.6), MAT.metalSilver);
    examTable.position.set(2.5, 0.425, 0);
    const examTop = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.08, 2.8), new THREE.MeshStandardMaterial({ color: 0xF8FAFC, metalness: 0.95, roughness: 0.1 }));
    examTop.position.set(2.5, 0.88, 0);
    q.add(examTable, examTop);

    // Alat Uji Forensik / Explosive Trace Detector (ETD)
    const etdBody = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.65, 0.65), MAT.metalDark);
    etdBody.position.set(3.8, 1.25, -0.7);
    const etdSc = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.3), new THREE.MeshBasicMaterial({ color: 0x38BDF8 }));
    etdSc.position.set(3.8, 1.35, -0.37);
    q.add(etdBody, etdSc);

    // Tabung Pengaman Bom / Ledakan (Blast Vessel)
    const blastVessel = new THREE.Mesh(new THREE.CylinderGeometry(0.8, 0.8, 1.8, 20), new THREE.MeshStandardMaterial({ color: 0x475569, metalness: 0.8 }));
    blastVessel.position.set(-4.5, 0.9, -2.8);
    const blastDome = new THREE.Mesh(new THREE.SphereGeometry(0.8, 16, 12, 0, Math.PI * 2, 0, Math.PI / 2), MAT.redHazard);
    blastDome.position.set(-4.5, 1.8, -2.8);
    q.add(blastVessel, blastDome);

    // Lemari Bukti Hazmat Merah
    const hazmatCab = new THREE.Mesh(new THREE.BoxGeometry(2.0, 2.4, 0.8), new THREE.MeshStandardMaterial({ color: 0xDC2626 }));
    hazmatCab.position.set(-1.2, 1.2, -4.3);
    q.add(hazmatCab);

    // 2 Figur Petugas AVSEC Terartikulasi (Inspector & Specialist)
    function createAvsecOfficer(ox, oz, rotY, role = 'inspector') {
        const off = new THREE.Group();
        off.position.set(ox, 0, oz);
        off.rotation.y = rotY;

        const legMat = new THREE.MeshStandardMaterial({ color: 0x0D1C42 });
        let legL = null, legR = null;
        [-0.12, 0.12].forEach((lx, idx) => {
            const lp = new THREE.Group();
            lp.position.set(lx, 0.9, 0);
            const lm = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.9, 0.24), legMat);
            lm.position.y = -0.45;
            lp.add(lm);
            off.add(lp);
            if (idx === 0) legL = lp; else legR = lp;
        });

        const vestMat = (role === 'inspector') ? new THREE.MeshStandardMaterial({ color: 0xEA580C }) : new THREE.MeshStandardMaterial({ color: 0xFACC15 });
        const torso = new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.75, 0.38), vestMat);
        torso.position.y = 1.35;

        const armL = new THREE.Group();
        armL.position.set(-0.39, 1.62, 0);
        const armLM = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.5, 0.16), vestMat);
        armLM.position.y = -0.24;
        armL.add(armLM);

        const armR = new THREE.Group();
        armR.position.set(0.39, 1.62, 0);
        const armRM = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.5, 0.16), vestMat);
        armRM.position.y = -0.24;
        armR.add(armRM);

        const headGroup = new THREE.Group();
        headGroup.position.y = 1.9;
        const head = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.34, 0.32), new THREE.MeshStandardMaterial({ color: 0xFDE047, roughness: 0.8 }));
        const cap = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.12, 0.42), new THREE.MeshStandardMaterial({ color: 0x0D1C42 }));
        cap.position.set(0, 0.15, 0.04);
        headGroup.add(head, cap);

        off.add(torso, armL, armR, headGroup);
        off.userData.anim = { legL, legR, armL, armR, head: headGroup, laser: null };
        return off;
    }
    const qOff1 = createAvsecOfficer(-4.0, 2.7, Math.PI, 'inspector');
    const qOff2 = createAvsecOfficer(5.8, -2.2, -Math.PI / 2, 'specialist');
    q.add(qOff1, qOff2);
    ambientWorkers.push(
        { group: qOff1, mode: 'patrol', waypoints: [[-4.0, 2.7, Math.PI], [3.0, 2.7, Math.PI]], speed: 1.05, dwellSec: 2.5, idx: 0, progress: 0, wait: 0.3, stridePhase: 0 },
        { group: qOff2, mode: 'patrol', waypoints: [[5.8, -2.2, -Math.PI / 2], [5.8, 1.8, -Math.PI / 2]], speed: 1.0, dwellSec: 2.8, idx: 0, progress: 0, wait: 1.2, stridePhase: 0 }
    );

    // Suar Sirine Merah Alarm Berputar di Puncak Parapet
    const qSiren = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.25, 0.45, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    sirenRotMesh = qSiren;
    qSiren.position.set(4.7, 4.45, 5.0);
    q.add(qSiren);

    const qPlaque = makeMountedSignboard("ZONE 3B: RESTRICTED QUARANTINE", "ETD FORENSIC & HAZMAT ISOLATION SUITE", 10.2, 1.1, "#EF4444");
    qPlaque.position.set(-1.5, 4.45, 5.22);
    q.add(qPlaque);

    const qFloorDecal = makeFloorDecal("QUARANTINE AREA", "AUTHORIZED AVSEC ONLY", 7.0, 3.0, "#EF4444");
    qFloorDecal.position.set(22.0, 0.045, -12.0);
    signsGroup.add(qFloorDecal);

    return q;
}
xrayGroup.add(createRealisticQuarantineRoom());

// ─────────────────────────────────────────────────────────────────────────────
// 9. CENTRAL STORAGE & ULD BUILD-UP WORKSTATION (X = 0, Z = 8.0)
// ─────────────────────────────────────────────────────────────────────────────
function createDetailedStorage() {
    const cs = new THREE.Group();
    cs.position.set(0, 0, 0);

    // Pad Epoksi Gudang Central Storage (diletakkan pada Y = 0.024 agar seluruh marka jalan tetap terlihat rapi di atasnya)
    const pad = new THREE.Mesh(new THREE.PlaneGeometry(30, 22), new THREE.MeshStandardMaterial({ color: 0xCBD5E1, roughness: 0.55, metalness: 0.12 }));
    pad.rotation.x = -Math.PI / 2;
    pad.position.set(0, 0.024, 6);
    cs.add(pad);

    // Garis Zebra Hazard Kuning-Hitam di Tepi Gudang
    const zebraMatY = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const zebraMatB = new THREE.MeshBasicMaterial({ color: 0x1E293B });
    for (let zx = -14.5; zx < 14.5; zx += 1.2) {
        const isY = (Math.round((zx + 15) / 1.2) % 2 === 0);
        const zN = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.22), isY ? zebraMatY : zebraMatB);
        zN.rotation.x = -Math.PI / 2;
        zN.position.set(zx + 0.3, 0.032, -4.85);
        const zS = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.22), isY ? zebraMatY : zebraMatB);
        zS.rotation.x = -Math.PI / 2;
        zS.position.set(zx + 0.3, 0.032, 16.85);
        cs.add(zN, zS);
    }

    // Sistem Rak Gudang Baja Bertiang Tinggi (Heavy-Duty Pallet Racking)
    const rackBlueMat = new THREE.MeshStandardMaterial({ color: 0x1E40AF, metalness: 0.6, roughness: 0.4 });
    const rackOrangeMat = new THREE.MeshStandardMaterial({ color: 0xEA580C, metalness: 0.5, roughness: 0.4 });
    const wireMeshMat = new THREE.MeshStandardMaterial({ color: 0x94A3B8, metalness: 0.7, roughness: 0.3, wireframe: true });

    function createPalletRack(rx, rz, bayCount, bayWidth, bayDepth, height, rotY = 0) {
        const rack = new THREE.Group();
        rack.position.set(rx, 0, rz);
        rack.rotation.y = rotY;

        const totalLength = bayCount * bayWidth;
        const postGeo = new THREE.BoxGeometry(0.1, height, 0.1);
        const beamGeo = new THREE.BoxGeometry(totalLength, 0.12, 0.08);

        for (let i = 0; i <= bayCount; i++) {
            const px = -totalLength / 2 + i * bayWidth;
            [-bayDepth / 2, bayDepth / 2].forEach(pz => {
                const post = new THREE.Mesh(postGeo, rackBlueMat);
                post.position.set(px, height / 2, pz);
                rack.add(post);
            });
        }

        [0.25, 1.6, 2.95].forEach((by, lvlIdx) => {
            [-bayDepth / 2, bayDepth / 2].forEach(bz => {
                const beam = new THREE.Mesh(beamGeo, rackOrangeMat);
                beam.position.set(0, by, bz);
                rack.add(beam);
            });

            for (let b = 0; b < bayCount; b++) {
                const bx = -totalLength / 2 + (b + 0.5) * bayWidth;
                const pal = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.14, 1.2), MAT.palletWood);
                pal.position.set(bx, by + 0.14, 0);
                rack.add(pal);

                const cType = (b + lvlIdx) % 3;
                if (cType === 0) {
                    [-0.35, 0.35].forEach(dx => {
                        const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, 0.85, 12), MAT.truckCabBlue);
                        drum.position.set(bx + dx, by + 0.65, 0);
                        rack.add(drum);
                    });
                } else if (cType === 1) {
                    const wrapBox = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.9, 1.05), new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.35 }));
                    wrapBox.position.set(bx, by + 0.66, 0);
                    rack.add(wrapBox);
                } else {
                    [-0.3, 0.3].forEach(cx => {
                        [-0.25, 0.25].forEach(cz => {
                            const cBox = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.55, 0.45), MAT.cardboardBox);
                            cBox.position.set(bx + cx, by + 0.48, cz);
                            rack.add(cBox);
                        });
                    });
                }
            }
        });
        return rack;
    }

    // Rak Barat Utama & Rak Paralel Lorong Forklift
    cs.add(createPalletRack(-13.0, 1.3, 4, 2.4, 1.4, 4.2, Math.PI / 2));
    cs.add(createPalletRack(-8.2, 0.1, 3, 2.4, 1.4, 4.2, Math.PI / 2));
    cs.add(createPalletRack(10.0, -3.2, 3, 2.5, 1.4, 4.2, 0));
    cs.add(createPalletRack(10.0, 3.2, 3, 2.5, 1.4, 4.2, 0));

    // Sistem Rak Dinding Barat (High-Bay Perimeter Racking di X = -43.0)
    cs.add(createPalletRack(-43.0, -18.0, 5, 2.4, 1.4, 5.0, Math.PI / 2));
    cs.add(createPalletRack(-43.0, 2.0, 5, 2.4, 1.4, 5.0, Math.PI / 2));

    // Sistem Rak Dinding Selatan & Timur (High-Bay South & East Racking)
    cs.add(createPalletRack(-8.0, 26.0, 4, 2.5, 1.4, 4.2, 0));
    cs.add(createPalletRack(34.5, -20.0, 3, 2.4, 1.4, 4.2, Math.PI / 2));
    cs.add(createPalletRack(28.0, 20.0, 3, 2.4, 1.4, 4.2, Math.PI / 2));

    // Forklift Elektrik Aktif di Lorong Rak Barat Central Storage (X = -10.6, Z = -2.0 .. +6.2)
    const flCentralW = createDetailedForklift(-10.6, 5.5, Math.PI, true);
    cs.add(flCentralW);
    ambientVehicles.push({ type: 'shuttle', group: flCentralW, p0: [-10.6, -2.0], p1: [-10.6, 6.2], speed: 1.9, dwellSec: 2.1, turnMode: 'reverse', t: 0.25, forkAmp: 0.22 });

    // Staging Palet di Lantai Bay
    function addFloorPallet(px, pz, count = 2) {
        const grp = new THREE.Group();
        grp.position.set(px, 0, pz);
        const p = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.16, 1.4), MAT.palletWood);
        p.position.y = 0.08;
        grp.add(p);
        for (let i = 0; i < count; i++) {
            const b = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.7, 1.2), MAT.cardboardBox);
            b.position.y = 0.16 + 0.35 + i * 0.72;
            grp.add(b);
        }
        return grp;
    }
    cs.add(addFloorPallet(-11.5, 10.0, 2));
    cs.add(addFloorPallet(-9.5, 14.5, 3));
    cs.add(addFloorPallet(8.5, 2.0, 2));

    // Meja Putar Caster Bed Pusat Perakitan ULD (di X = 0, Z = 8.0)
    const bed = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.32, 4.4), MAT.conveyorRoller);
    bed.position.set(0, 0.16, 8.0);
    const casterPlate = new THREE.Mesh(new THREE.BoxGeometry(4.2, 0.04, 4.2), MAT.metalSilver);
    casterPlate.position.set(0, 0.34, 8.0);
    cs.add(bed, casterPlate);

    // Grid Caster Balls (Bola-bola transfer baja omnidirectional)
    const ballGeo = new THREE.SphereGeometry(0.06, 8, 8);
    for (let bx = -1.8; bx <= 1.8; bx += 0.6) {
        for (let bz = -1.8; bz <= 1.8; bz += 0.6) {
            const ball = new THREE.Mesh(ballGeo, MAT.metalSilver);
            ball.position.set(bx, 0.38, 8.0 + bz);
            cs.add(ball);
        }
    }

    // Lis Pengaman Pembatas Kuning (Yellow Safety Rim)
    // Memberikan bukaan presisi di sisi barat (X = -2.2) dan timur (X = 2.2) pada sumbu Z = 8.0 agar rel konveyor masuk & keluar mulus
    const rimWestTop = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimWestTop.position.set(-2.2, 0.44, 6.25);
    const rimWestBottom = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimWestBottom.position.set(-2.2, 0.44, 9.75);
    const rimSouth = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.25, 0.15), MAT.yellowSafety);
    rimSouth.position.set(0, 0.44, 10.2);
    const rimNorthLeft = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.25, 0.15), MAT.yellowSafety);
    rimNorthLeft.position.set(-1.75, 0.44, 5.8);
    const rimNorthRight = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.25, 0.15), MAT.yellowSafety);
    rimNorthRight.position.set(1.75, 0.44, 5.8);
    const rimEastTop = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimEastTop.position.set(2.2, 0.44, 6.25);
    const rimEastBottom = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimEastBottom.position.set(2.2, 0.44, 9.75);
    cs.add(rimWestTop, rimWestBottom, rimSouth, rimNorthLeft, rimNorthRight, rimEastTop, rimEastBottom);

    // Tiang Sudut Pelindung Bumper Kuning
    [[-2.2, -2.2], [-2.2, 2.2], [2.2, 2.2]].forEach(([cx, cz]) => {
        const post = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 1.2, 12), MAT.yellowSafety);
        post.position.set(cx, 0.6, 8.0 + cz);
        cs.add(post);
    });

    // Rangka Hoist Derek Pengangkat Kontainer ULD (Overhead Assembly Jib Crane)
    const craneMast = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.8, 0.3), MAT.metalDark);
    craneMast.position.set(-2.0, 2.4, 10.0);
    const craneBoom = new THREE.Mesh(new THREE.BoxGeometry(4.0, 0.3, 0.3), MAT.metalDark);
    craneBoom.position.set(0, 4.7, 10.0);
    const hoist = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.4, 0.4), new THREE.MeshStandardMaterial({ color: 0xF59E0B }));
    hoist.position.set(0, 4.4, 10.0);
    cs.add(craneMast, craneBoom, hoist);

    // 3D Hanging Signs & Floor Stencils for Storage Zones
    const hangA = makeHangingAisleSign("ZONE A", "PALLET RACKS", 4.0, 1.0, "#3B82F6");
    hangA.position.set(-10.5, 7.2, 1.3);
    const hangB = makeHangingAisleSign("ZONE B", "BUFFER STAGING", 4.0, 1.0, "#F59E0B");
    hangB.position.set(10.0, 7.2, -3.2);
    const hangC = makeHangingAisleSign("ZONE C", "ULD STAGING", 4.0, 1.0, "#10B981");
    hangC.position.set(10.0, 7.2, 13.5);
    signsGroup.add(hangA, hangB, hangC);

    const bayADecal = makeFloorDecal("ZONE A : PALLET RACKS", "BULK STORAGE AISLE", 7.0, 3.2, "#3B82F6");
    bayADecal.position.set(-10.5, 0.045, 1.3);
    const bayBDecal = makeFloorDecal("ZONE B : BUFFER STAGING", "EXPORT READY PALLETS", 6.2, 3.0, "#F59E0B");
    bayBDecal.position.set(10.0, 0.045, -3.2);
    const bayCDecal = makeFloorDecal("ZONE C : ULD ASSEMBLY", "AKE-GA WORKSTATION", 5.8, 2.2, "#10B981");
    bayCDecal.position.set(10.0, 0.045, 11.8);
    signsGroup.add(bayADecal, bayBDecal, bayCDecal);

    return cs;
}
storageGroup.add(createDetailedStorage());

// ─────────────────────────────────────────────────────────────────────────────
// ARMADA FORKLIFT RAK TINGGI & PERALATAN GUDANG PUSAT (CENTRAL WAREHOUSE FLEET)
// ─────────────────────────────────────────────────────────────────────────────
// 1. High-Reach Truck di Rak Tinggi Barat (Terangkat Tinggi Level 3 dengan Palet Boks)
const rtWest1 = createReachTruck(-40.2, -22.0, 0, 3.2, 'boxes');
storageGroup.add(rtWest1);
ambientVehicles.push({ type: 'shuttle', group: rtWest1, p0: [-40.2, -22.2], p1: [-40.2, -12.8], speed: 1.75, dwellSec: 2.6, turnMode: 'reverse', rackFaceYaw: -Math.PI / 2, liftRange: [1.5, 3.4], t: 0.15 });

// 2. High-Reach Truck di Rak Barat Tengah (Terangkat Level 2 dengan Palet Drum Farmasi)
const rtWest2 = createReachTruck(-40.2, -2.5, 0, 1.8, 'drums');
storageGroup.add(rtWest2);
ambientVehicles.push({ type: 'shuttle', group: rtWest2, p0: [-40.2, -3.2], p1: [-40.2, 7.2], speed: 1.8, dwellSec: 2.4, turnMode: 'reverse', rackFaceYaw: -Math.PI / 2, liftRange: [1.4, 3.1], t: 0.6 });

// 3. High-Reach Truck di Rak Timur (Zona Export Buffer)
const rtEast = createReachTruck(25.4, 17.2, 0, 2.4, 'boxes');
storageGroup.add(rtEast);
ambientVehicles.push({ type: 'shuttle', group: rtEast, p0: [25.4, 17.2], p1: [25.4, 23.8], speed: 1.7, dwellSec: 2.5, turnMode: 'reverse', rackFaceYaw: Math.PI / 2, liftRange: [1.6, 3.2], t: 0.4 });

// 4. Kereta Tarik Kargo Terartikulasi (Industrial Tow Tractor Train mengelilingi Koridor Barat)
const whTowTrain = createWarehouseTowTractor(0, 0, 0);
storageGroup.add(whTowTrain);
ambientVehicles.push({
    type: 'loopTrain',
    tug: whTowTrain.userData.anim.tug,
    carts: whTowTrain.userData.anim.carts,
    wheels: whTowTrain.userData.anim.wheels,
    head: whTowTrain.userData.anim.head,
    loopSpec: { xMin: -33.5, xMax: -26.5, zMin: -13.0, zMax: 10.5, r: 3.2 },
    speed: 2.7,
    dist: 4.0
});

// 5. Forklift Elektrik Oranye di Lorong Tengah (Dekat Zone B - Export Ready Pallets)
const flCentralE = createDetailedForklift(16.5, 0.2, Math.PI / 2, true, 0xEA580C, 'boxes');
storageGroup.add(flCentralE);
ambientVehicles.push({ type: 'shuttle', group: flCentralE, p0: [16.5, 0.2], p1: [26.0, 0.2], speed: 2.2, dwellSec: 2.0, turnSec: 0.85, t: 0.2, forkAmp: 0.22 });

// 6. Petugas Supervisor di Dekat Caster Bed ULD (Mengawasi Perakitan Kontainer Pesawat)
const wkStorageUld = createWarehouseWorker(-3.5, 11.4, Math.PI / 2, 'supervisor');
storageGroup.add(wkStorageUld);
ambientWorkers.push({ group: wkStorageUld, mode: 'patrol', waypoints: [[-3.5, 11.4, Math.PI], [3.0, 11.4, Math.PI]], speed: 1.15, dwellSec: 2.2, idx: 0, progress: 0, wait: 0.4, stridePhase: 0 });

// 7. Petugas Zone C & Buffer Timur + Hand Pallet Jack Terparkir Aman
const wkZoneC = createWarehouseWorker(6.8, 13.8, Math.PI / 2, 'checker');
storageGroup.add(wkZoneC);
ambientWorkers.push({ group: wkZoneC, mode: 'patrol', waypoints: [[6.8, 13.8, 0], [13.5, 13.8, Math.PI]], speed: 1.3, dwellSec: 1.9, idx: 0, progress: 0, wait: 0.9, stridePhase: 0 });
storageGroup.add(createHandPalletJack(5.2, 12.4, -Math.PI / 3));

// 8. Stasiun Penampung Tumpahan Bahan Berbahaya (Spill Containment & DG) + Petugas Inspeksi
storageGroup.add(createSpillContainmentStation(-22.0, -11.0));
const wkHazmat = createWarehouseWorker(-19.5, -14.0, 0, 'clipboard');
storageGroup.add(wkHazmat);
ambientWorkers.push({ group: wkHazmat, mode: 'patrol', waypoints: [[-19.5, -14.2, -Math.PI / 2], [-19.5, -7.8, -Math.PI / 2]], speed: 1.2, dwellSec: 2.4, idx: 0, progress: 0, wait: 0.1, stridePhase: 0 });

// 8B. Petugas Pengawas Koridor AVSEC-Karantina & Teknisi Pemeliharaan Selatan
const wkAvsecCorr = createWarehouseWorker(6.2, -9.2, Math.PI / 2, 'supervisor');
storageGroup.add(wkAvsecCorr);
ambientWorkers.push({ group: wkAvsecCorr, mode: 'patrol', waypoints: [[6.2, -9.2, -Math.PI / 2], [12.5, -9.2, -Math.PI]], speed: 1.2, dwellSec: 2.1, idx: 0, progress: 0, wait: 0.8, stridePhase: 0 });

const wkMaint = createWarehouseWorker(-37.0, 24.0, Math.PI / 2, 'clipboard');
storageGroup.add(wkMaint);
ambientWorkers.push({ group: wkMaint, mode: 'patrol', waypoints: [[-37.0, 24.0, 0], [-27.5, 24.0, 0]], speed: 1.1, dwellSec: 2.6, idx: 0, progress: 0, wait: 1.4, stridePhase: 0 });

// 9. Bengkel & Meja Perawatan Alat di Bawah Mezzanine TOC
storageGroup.add(createMaintenanceWorkbench(-36.0, 26.0));
storageGroup.add(createEmergencyEyeWashStation(-44.0, 26.0));
storageGroup.add(createTrashRecyclingStation(-30.0, 26.0));

// 10. Kaca Cembung Keselamatan Persimpangan Lorong pada Kolom Struktural
storageGroup.add(createConvexSafetyMirror(-38.0, 0.0, Math.PI / 4));
storageGroup.add(createConvexSafetyMirror(-22.0, 0.0, -Math.PI / 4));

// ─────────────────────────────────────────────────────────────────────────────
// 10. SMART FLOOR SCALE 15 TON & DIGITAL DISPLAY (X = 35.0, Z = 8.0)
// MODEL RESMI TIMBANGAN LANTAI ULD BANDARA (IATA / OIML R76 CERTIFIED WEIGHBRIDGE)
// ─────────────────────────────────────────────────────────────────────────────
let scaleStackLightGreen = null;
let scaleStackLightYellow = null;
let scaleStackLightRed = null;
let scaleStatusRing = null;

function createWeighbridgeDeckTexture() {
    const c = document.createElement('canvas');
    c.width = 1024;
    c.height = 768;
    const ctx = c.getContext('2d');

    // 1. Plat Dasar Baja Hitam Pekat (Deep Industrial Black Steel)
    ctx.fillStyle = '#0B0F17';
    ctx.fillRect(0, 0, 1024, 768);

    // 2. Tekstur Timbul Plat Bordes / Diamond Treadplate Hitam Karbon
    ctx.fillStyle = 'rgba(255, 255, 255, 0.035)';
    for (let y = 12; y < 768; y += 24) {
        for (let x = 12; x < 1024; x += 24) {
            ctx.beginPath();
            ctx.ellipse(x, y, 6, 2, Math.PI / 4, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.ellipse(x + 12, y + 12, 6, 2, -Math.PI / 4, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    // 3. Perimeter Border Hitam Metalik & Garis Belang Gelap (Sleek Dark Graphite Border)
    const bThickness = 32;
    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, 1024, bThickness);
    ctx.rect(0, 768 - bThickness, 1024, bThickness);
    ctx.rect(0, 0, bThickness, 768);
    ctx.rect(1024 - bThickness, 0, bThickness, 768);
    ctx.clip();

    ctx.fillStyle = '#070A0F';
    ctx.fillRect(0, 0, 1024, 768);

    for (let i = -768; i < 1024 + 768; i += 32) {
        ctx.beginPath();
        ctx.strokeStyle = '#1E293B';
        ctx.lineWidth = 16;
        ctx.moveTo(i, 0);
        ctx.lineTo(i + 768, 768);
        ctx.stroke();
    }
    ctx.restore();

    // Garis Lis Baja Gelap Bagian Dalam
    ctx.strokeStyle = '#334155';
    ctx.lineWidth = 3;
    ctx.strokeRect(bThickness + 4, bThickness + 4, 1024 - (bThickness + 4) * 2, 768 - (bThickness + 4) * 2);

    // 4. Marka Sasaran Titik Pusat Berat (Center of Gravity / CoG Target) Minimalis Perak / Slate
    const cx = 512, cy = 384;
    // Lingkaran Target Luar
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.2)';
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.arc(cx, cy, 180, 0, Math.PI * 2);
    ctx.stroke();
    // Lingkaran Target Tengah
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.35)';
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.arc(cx, cy, 90, 0, Math.PI * 2);
    ctx.stroke();
    // Titik Pusat Bullseye Slate
    ctx.fillStyle = 'rgba(148, 163, 184, 0.45)';
    ctx.beginPath();
    ctx.arc(cx, cy, 12, 0, Math.PI * 2);
    ctx.fill();

    // Garis Silang Crosshairs Perak Halus
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.25)';
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.moveTo(80, cy); ctx.lineTo(944, cy);
    ctx.moveTo(cx, 60); ctx.lineTo(cx, 708);
    ctx.stroke();

    // Garis Skala Pengukuran (Tick Marks) pada Crosshairs
    for (let d = -300; d <= 300; d += 60) {
        if (d === 0) continue;
        ctx.beginPath();
        ctx.moveTo(cx + d, cy - 8); ctx.lineTo(cx + d, cy + 8);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(cx - 8, cy + d); ctx.lineTo(cx + 8, cy + d);
        ctx.stroke();
    }

    // 5. 4 Bracket Siku Sudut Pemosisi Kontainer ULD [ L ] (Warna Perak Gelap)
    const bx1 = 160, bx2 = 864, by1 = 120, by2 = 648;
    const lLen = 80;
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.45)';
    ctx.lineWidth = 6;
    ctx.lineCap = 'square';
    ctx.beginPath(); ctx.moveTo(bx1 + lLen, by1); ctx.lineTo(bx1, by1); ctx.lineTo(bx1, by1 + lLen); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(bx2 - lLen, by1); ctx.lineTo(bx2, by1); ctx.lineTo(bx2, by1 + lLen); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(bx1 + lLen, by2); ctx.lineTo(bx1, by2); ctx.lineTo(bx1, by2 - lLen); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(bx2 - lLen, by2); ctx.lineTo(bx2, by2); ctx.lineTo(bx2, by2 - lLen); ctx.stroke();

    // 6. Stensil Teks Tipografi Hitam/Abu-Abu Elegan
    ctx.fillStyle = '#64748B';
    ctx.font = 'bold 22px monospace';
    ctx.textAlign = 'center';
    ctx.fillText('SMART ULD WEIGHBRIDGE 15T — HEAVY DUTY DECK', cx, 66);

    ctx.fillStyle = '#475569';
    ctx.font = 'bold 16px monospace';
    ctx.fillText('MAX CAPACITY: 15,000 KG | VERIFIED OIML R76 CLASS III | S/N: WBG-15T-08', cx, 722);

    // Panah Alur Masuk & Keluar Muted
    ctx.fillStyle = 'rgba(148, 163, 184, 0.35)';
    ctx.font = 'bold 18px monospace';
    ctx.textAlign = 'left';
    ctx.fillText('◀ INFEED', 46, cy - 8);
    ctx.textAlign = 'right';
    ctx.fillText('OUTFEED ▶', 978, cy - 8);

    const tex = new THREE.CanvasTexture(c);
    tex.anisotropy = 8;
    return tex;
}

function createDetailedSmartScale() {
    const sc = new THREE.Group();
    sc.position.set(35.0, 0, 8.0);

    // 1. Pit Frame / Dudukan Pondasi Timbangan Lantai Hitam Pekat
    const pitBase = new THREE.Mesh(
        new THREE.BoxGeometry(5.4, 0.08, 4.0),
        new THREE.MeshStandardMaterial({ color: 0x07090E, roughness: 0.95 })
    );
    pitBase.position.y = 0.04;

    const pitRim = new THREE.Mesh(new THREE.BoxGeometry(5.48, 0.09, 4.08), MAT.metalDark);
    pitRim.position.y = 0.045;
    sc.add(pitBase, pitRim);

    // 2. 4 Unit Sensor Load Cell Canister Baja Hitam / Dark Carbon Steel di 4 Sudut
    const loadCellMat = new THREE.MeshStandardMaterial({ color: 0x18181B, metalness: 0.8, roughness: 0.3 });
    [[-2.25, -1.55], [2.25, -1.55], [-2.25, 1.55], [2.25, 1.55]].forEach(([cx, cz]) => {
        const cell = new THREE.Mesh(new THREE.CylinderGeometry(0.13, 0.13, 0.22, 16), loadCellMat);
        cell.position.set(cx, 0.14, cz);
        const cellFlange = new THREE.Mesh(new THREE.BoxGeometry(0.38, 0.04, 0.38), MAT.metalDark);
        cellFlange.position.set(cx, 0.04, cz);
        // Kabel Grounding / Signal Conduit Fleksibel
        const conduit = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 0.55, 8), MAT.metalDark);
        conduit.position.set(cx + (cx > 0 ? -0.2 : 0.2), 0.08, cz);
        sc.add(cell, cellFlange, conduit);
    });

    // Kotak Sambungan Summing Card / Junction Box Sensor (Hitam Pekat)
    const jBox = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.22, 0.14), new THREE.MeshStandardMaterial({ color: 0x18181B, metalness: 0.6, roughness: 0.4 }));
    jBox.position.set(-2.0, 0.18, -1.95);
    sc.add(jBox);

    // 3. Meja Timbang Mengambang Baja Hitam Pekat (Deep Black Floating Deck)
    const deckH = 0.26;
    const deckY = 0.35;
    const deck = new THREE.Mesh(
        new THREE.BoxGeometry(5.0, deckH, 3.6),
        new THREE.MeshStandardMaterial({ color: 0x090D16, metalness: 0.7, roughness: 0.35 })
    );
    deck.position.y = deckY;
    deck.castShadow = true;
    deck.receiveShadow = true;

    // Pelat Baja Permukaan Timbangan dengan Tekstur Hitam Metalik & Stensil Monokrom
    const topPlateMat = new THREE.MeshStandardMaterial({
        map: createWeighbridgeDeckTexture(),
        roughness: 0.35,
        metalness: 0.65
    });
    const topPlate = new THREE.Mesh(new THREE.PlaneGeometry(5.0, 3.6), topPlateMat);
    topPlate.rotation.x = -Math.PI / 2;
    topPlate.position.set(0, deckY + deckH / 2 + 0.01, 0);
    sc.add(deck, topPlate);

    // 4. Grid Unit Bola Transfer Baja Hitam / Dark Titanium Ball Units
    const btuCupGeo = new THREE.CylinderGeometry(0.065, 0.065, 0.02, 12);
    const btuBallGeo = new THREE.SphereGeometry(0.045, 12, 12);
    const btuBallMat = new THREE.MeshStandardMaterial({ color: 0x27272A, metalness: 0.9, roughness: 0.2 });
    for (let bx = -1.8; bx <= 1.8; bx += 0.6) {
        for (let bz = -1.2; bz <= 1.2; bz += 0.6) {
            const cup = new THREE.Mesh(btuCupGeo, MAT.metalDark);
            cup.position.set(bx, deckY + deckH / 2 + 0.015, bz);
            const ball = new THREE.Mesh(btuBallGeo, btuBallMat);
            ball.position.set(bx, deckY + deckH / 2 + 0.038, bz);
            sc.add(cup, ball);
        }
    }

    // 5. Penahan Roda Pneumatik Baja Hitam Industrial (Hitam Metalik, Bukan Kuning)
    [-2.35, 2.35].forEach(cx => {
        [-0.9, 0.9].forEach(cz => {
            const chock = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.12, 0.42), MAT.metalDark);
            chock.position.set(cx, deckY + deckH / 2 + 0.06, cz);
            const cyl = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.16, 8), MAT.metalDark);
            cyl.position.set(cx, deckY + deckH / 2 - 0.04, cz);
            sc.add(chock, cyl);
        });
    });

    // 6. Lis Pengaman Samping Baja Hitam Industrial (Hitam Metalik, Bukan Kuning)
    [-1.76, 1.76].forEach(cz => {
        const curb = new THREE.Mesh(new THREE.BoxGeometry(5.0, 0.12, 0.08), MAT.metalDark);
        curb.position.set(0, deckY + deckH / 2 + 0.06, cz);
        sc.add(curb);
    });

    // 7. Kios Terminal Display Digital & Menara Lampu Status Andon
    const kioskGroup = new THREE.Group();
    kioskGroup.position.set(0, 0, -2.35);

    // Tiang Pedestal Baja Hitam
    const tower = new THREE.Mesh(new THREE.BoxGeometry(0.35, 3.2, 0.35), MAT.metalDark);
    tower.position.y = 1.6;
    const towerBase = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.08, 0.85), MAT.metalDark);
    towerBase.position.y = 0.04;
    kioskGroup.add(tower, towerBase);

    // Housing Layar Display Monitor Hitam
    const screenBox = new THREE.Mesh(new THREE.BoxGeometry(2.2, 1.3, 0.28), MAT.metalDark);
    screenBox.position.set(0, 3.2, 0);
    kioskGroup.add(screenBox);

    // Kanvas Tekstur LED High-Resolution (512x256)
    const scaleCanvas = document.createElement('canvas');
    scaleCanvas.width = 512;
    scaleCanvas.height = 256;
    const scaleCtx = scaleCanvas.getContext('2d');
    const scaleTex = new THREE.CanvasTexture(scaleCanvas);

    // Layar Sisi Depan
    const screenFront = new THREE.Mesh(new THREE.PlaneGeometry(2.05, 1.15), new THREE.MeshBasicMaterial({ map: scaleTex }));
    screenFront.position.set(0, 3.2, 0.145);
    screenFront.rotation.x = 0.12;

    // Layar Sisi Belakang
    const screenBack = new THREE.Mesh(new THREE.PlaneGeometry(2.05, 1.15), new THREE.MeshBasicMaterial({ map: scaleTex }));
    screenBack.position.set(0, 3.2, -0.145);
    screenBack.rotation.y = Math.PI;
    screenBack.rotation.x = -0.12;
    kioskGroup.add(screenFront, screenBack);

    // Menara Lampu Sinyal Industri 3-Tingkat
    const stackPole = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.6, 12), MAT.metalSilver);
    stackPole.position.set(0, 4.05, 0);
    scaleStackLightRed = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.13, 14), new THREE.MeshBasicMaterial({ color: 0x450A0A }));
    scaleStackLightRed.position.set(0, 4.45, 0);
    scaleStackLightYellow = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.13, 14), new THREE.MeshBasicMaterial({ color: 0x78350F }));
    scaleStackLightYellow.position.set(0, 4.30, 0);
    scaleStackLightGreen = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.13, 14), new THREE.MeshBasicMaterial({ color: 0x052E16 }));
    scaleStackLightGreen.position.set(0, 4.15, 0);
    kioskGroup.add(stackPole, scaleStackLightRed, scaleStackLightYellow, scaleStackLightGreen);

    // Pemindai Barcode / Optical e-AWB Scanner pada Tiang Kios
    const scannerArm = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.04, 0.04), MAT.metalSilver);
    scannerArm.position.set(0.28, 1.9, 0.12);
    const scannerHead = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.18, 0.12), MAT.metalDark);
    scannerHead.position.set(0.48, 1.9, 0.12);
    kioskGroup.add(scannerArm, scannerHead);

    sc.add(kioskGroup);

    // 8. Garis Cahaya Status Lantai Neon Minimalis (Dark Slate / Subtle Accent)
    const glowPts = [
        new THREE.Vector3(-2.7, 0.05, -2.05),
        new THREE.Vector3(2.7, 0.05, -2.05),
        new THREE.Vector3(2.7, 0.05, 2.05),
        new THREE.Vector3(-2.7, 0.05, 2.05),
        new THREE.Vector3(-2.7, 0.05, -2.05)
    ];
    const glowGeo = new THREE.BufferGeometry().setFromPoints(glowPts);
    const glowMat = new THREE.LineBasicMaterial({ color: 0x334155, linewidth: 2 });
    scaleStatusRing = new THREE.Line(glowGeo, glowMat);
    sc.add(scaleStatusRing);

    // Fungsi Update Tampilan LED & Lampu Andon Real-Time
    window._updateScaleTex = function(weight, maxWeight, status = 'IDLE') {
        scaleCtx.fillStyle = '#060D1A';
        scaleCtx.fillRect(0, 0, 512, 256);

        const isPass = (status === 'PASS');
        const isOver = (status === 'OVERWEIGHT');
        const isWeigh = (status === 'WEIGHING');
        const statusCol = isOver ? '#EF4444' : (isPass ? '#10B981' : (isWeigh ? '#F59E0B' : '#1E4E79'));

        // Bingkai Luar Neon
        scaleCtx.strokeStyle = statusCol;
        scaleCtx.lineWidth = 6;
        scaleCtx.strokeRect(6, 6, 500, 244);

        // Header Band InJourney
        scaleCtx.fillStyle = 'rgba(0, 123, 255, 0.15)';
        scaleCtx.fillRect(10, 10, 492, 42);

        scaleCtx.fillStyle = '#1E4E79';
        scaleCtx.font = 'bold 20px monospace';
        scaleCtx.textAlign = 'left';
        scaleCtx.fillText('✈ SMART ULD FLOOR SCALE 15T (OIML R76)', 22, 38);

        // Angka Berat Digital LED Utama
        scaleCtx.fillStyle = statusCol;
        scaleCtx.font = '900 56px monospace';
        scaleCtx.fillText(`${weight.toFixed(1)} KG`, 22, 115);

        // Spesifikasi Penimbangan (Max Gross, Tare, Net)
        scaleCtx.fillStyle = '#94A3B8';
        scaleCtx.font = 'bold 18px monospace';
        scaleCtx.fillText(`MAX GROSS : ${maxWeight.toFixed(0)} KG`, 22, 155);
        scaleCtx.fillText(`TARE : 120.0 KG  |  NET : ${Math.max(0, weight - 120).toFixed(1)} KG`, 22, 185);

        // Badge Status Interaktif
        scaleCtx.fillStyle = isOver ? 'rgba(239, 68, 68, 0.25)' : (isPass ? 'rgba(16, 185, 129, 0.25)' : 'rgba(0, 123, 255, 0.25)');
        scaleCtx.fillRect(20, 202, 472, 36);
        scaleCtx.strokeStyle = statusCol;
        scaleCtx.lineWidth = 2;
        scaleCtx.strokeRect(20, 202, 472, 36);

        scaleCtx.fillStyle = statusCol;
        scaleCtx.font = '900 22px monospace';
        const statusText = isOver ? '⛔ STATUS: REJECT (OVERWEIGHT)' : (isPass ? '✔ STATUS: PASS (TOLERANCE OK)' : (isWeigh ? '● STATUS: WEIGHING IN PROGRESS...' : '● STATUS: SYSTEM READY'));
        scaleCtx.fillText(statusText, 32, 228);

        scaleTex.needsUpdate = true;

        // Sinkronisasi Lampu Andon 3-Warna
        if (scaleStackLightGreen && scaleStackLightYellow && scaleStackLightRed) {
            if (isPass) {
                scaleStackLightGreen.material.color.setHex(0x10B981);
                scaleStackLightYellow.material.color.setHex(0x78350F);
                scaleStackLightRed.material.color.setHex(0x450A0A);
            } else if (isOver) {
                scaleStackLightGreen.material.color.setHex(0x052E16);
                scaleStackLightYellow.material.color.setHex(0x78350F);
                scaleStackLightRed.material.color.setHex(0xEF4444);
            } else if (isWeigh) {
                scaleStackLightGreen.material.color.setHex(0x052E16);
                scaleStackLightYellow.material.color.setHex(0xF59E0B);
                scaleStackLightRed.material.color.setHex(0x450A0A);
            } else {
                scaleStackLightGreen.material.color.setHex(0x052E16);
                scaleStackLightYellow.material.color.setHex(0x78350F);
                scaleStackLightRed.material.color.setHex(0x450A0A);
            }
        }

        // Sinkronisasi Ring Sinar Neon di Lantai
        if (scaleStatusRing) {
            const ringCol = isOver ? 0xEF4444 : (isPass ? 0x10B981 : (isWeigh ? 0xF59E0B : 0x334155));
            scaleStatusRing.material.color.setHex(ringCol);
        }
    };
    window._updateScaleTex(0, 1588, 'IDLE');

    const scaleFloorDecal = makeFloorDecal("15,000 KG ULD SCALE", "CENTRAL WEIGHING & BALANCE", 6.2, 4.0, "#334155");
    scaleFloorDecal.position.set(35.0, 0.035, 8.0);
    signsGroup.add(scaleFloorDecal);

    bindInteractive(deck, 'scale');
    bindInteractive(tower, 'scale');
    bindInteractive(screenBox, 'scale');

    return sc;
}

function updateScaleDisplayTexture(weight, maxWeight, status = 'IDLE') {
    if (window._updateScaleTex) {
        window._updateScaleTex(weight, maxWeight, status);
    }
}

scaleGroup.add(createDetailedSmartScale());

// ─────────────────────────────────────────────────────────────────────────────
// 11. AIRSIDE GATE, SHUTTER & CARGO HIGH-LOADER GSE
// ─────────────────────────────────────────────────────────────────────────────
// Portal Gerbang Airside Pemisah Terminal & Apron (Dinding Solid Pemotong Rel Dihilangkan Total)
// Jalur konveyor dari timbangan 15T menuju High-Loader & palka Boeing 777F kini 100% terbuka bersih tanpa hambatan fisik
const airsideGateFrame = new THREE.Group();
const airsideShutter = new THREE.Group();
airsideShutter.position.set(45.0, 2.1, 8.0);
airsideGroup.add(airsideGateFrame, airsideShutter);

let hlElevatorGroup = null;
let updateHighLoaderScissors = null;
let hlStrobeMeshes = [];

function createRealisticHighLoader() {
    const hl = new THREE.Group();
    hl.position.set(63, 0, 8);

    const chas = new THREE.Mesh(new THREE.BoxGeometry(9.4, 0.45, 3.6), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.6, metalness: 0.4 }));
    chas.position.set(1.4, 0.45, 0);
    hl.add(chas);

    const skirtL = new THREE.Mesh(new THREE.BoxGeometry(9.4, 0.22, 0.08), MAT.yellowSafety);
    skirtL.position.set(1.4, 0.22, -1.82);
    const skirtR = new THREE.Mesh(new THREE.BoxGeometry(9.4, 0.22, 0.08), MAT.yellowSafety);
    skirtR.position.set(1.4, 0.22, 1.82);
    hl.add(skirtL, skirtR);

    // 4 Roda Karet GSE
    const wGeo = new THREE.CylinderGeometry(0.55, 0.55, 0.42, 24);
    wGeo.rotateZ(Math.PI / 2);
    [[-2.2, -1.88], [4.4, -1.88], [-2.2, 1.88], [4.4, 1.88]].forEach(([wx, wz]) => {
        const tire = new THREE.Mesh(wGeo, MAT.truckTire);
        tire.position.set(wx, 0.55, wz);
        hl.add(tire);
    });

    // Jembatan Depan Docking ke Boeing 777F (Ketinggian 3.85m)
    const bridgeGroup = new THREE.Group();
    bridgeGroup.position.set(5.44, 3.85, 0);
    const bridgeDeck = new THREE.Mesh(new THREE.BoxGeometry(4.88, 0.28, 3.4), MAT.conveyorRoller);
    bridgeDeck.position.set(0, -0.14, 0);
    bridgeGroup.add(bridgeDeck);

    for (let rx = -2.2; rx <= 2.2; rx += 0.28) {
        const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.038, 0.038, 3.2, 12), MAT.metalSilver);
        roller.rotateX(Math.PI / 2);
        roller.position.set(rx, 0.01, 0);
        bridgeGroup.add(roller);
    }

    const dockBumper = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.32, 3.42), new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.9 }));
    dockBumper.position.set(2.44, -0.12, 0);
    bridgeGroup.add(dockBumper);

    [-1.72, 1.72].forEach(bz => {
        const bRailTop = new THREE.Mesh(new THREE.BoxGeometry(4.85, 0.05, 0.05), MAT.yellowSafety);
        bRailTop.position.set(0, 0.85, bz);
        bridgeGroup.add(bRailTop);
    });

    [-1.55, 1.55].forEach(cz => {
        const col1 = new THREE.Mesh(new THREE.BoxGeometry(0.32, 3.1, 0.32), MAT.metalDark);
        col1.position.set(3.6, 2.05, cz);
        const col2 = new THREE.Mesh(new THREE.BoxGeometry(0.32, 3.1, 0.32), MAT.metalDark);
        col2.position.set(7.0, 2.05, cz);
        hl.add(col1, col2);
    });
    hl.add(bridgeGroup);

    // Platform Elevator Pengangkut Dinamis
    hlElevatorGroup = new THREE.Group();
    hlElevatorGroup.position.set(0, 0.55, 0);

    const elevBed = new THREE.Mesh(new THREE.BoxGeometry(6.0, 0.32, 3.4), MAT.conveyorRoller);
    elevBed.position.set(0, 0, 0);
    hlElevatorGroup.add(elevBed);

    for (let ex = -2.8; ex <= 2.8; ex += 0.28) {
        const eRoll = new THREE.Mesh(new THREE.CylinderGeometry(0.038, 0.038, 3.2, 12), MAT.metalSilver);
        eRoll.rotateX(Math.PI / 2);
        eRoll.position.set(ex, 0.165, 0);
        hlElevatorGroup.add(eRoll);
    }

    [-1.72, 1.72].forEach(ez => {
        const eRailTop = new THREE.Mesh(new THREE.BoxGeometry(5.95, 0.05, 0.05), MAT.yellowSafety);
        eRailTop.position.set(0, 0.90, ez);
        hlElevatorGroup.add(eRailTop);
    });

    hlStrobeMeshes = [];
    [[-2.95, -1.72], [2.95, -1.72], [-2.95, 1.72], [2.95, 1.72]].forEach(([sx, sz]) => {
        const strobe = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.1, 8), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
        strobe.position.set(sx, 0.22, sz);
        hlElevatorGroup.add(strobe);
        hlStrobeMeshes.push(strobe);
    });

    hl.add(hlElevatorGroup);

    // Mekanisme Pantograf Gunting Dinamis (Kinematic Scissor Arms)
    const scissorGroup = new THREE.Group();
    hl.add(scissorGroup);

    const SCISSOR_L = 4.8;
    const scissorPairs = [];

    [-1.45, 1.45].forEach(sz => {
        const armGeo = new THREE.BoxGeometry(SCISSOR_L, 0.20, 0.09);
        const armA = new THREE.Mesh(armGeo, MAT.metalSilver);
        const armB = new THREE.Mesh(armGeo, MAT.metalSilver);
        const pin = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.22, 16), MAT.metalDark);
        pin.rotateX(Math.PI / 2);
        scissorGroup.add(armA, armB, pin);
        scissorPairs.push({ armA, armB, pin, sz });
    });

    updateHighLoaderScissors = function(elevY) {
        const yBase = 0.55;
        const yPlat = Math.max(yBase + 0.08, elevY);
        const H = yPlat - yBase;
        const yMid = yBase + H * 0.5;
        const sinTheta = THREE.MathUtils.clamp(H / SCISSOR_L, 0.02, 0.75);
        const theta = Math.asin(sinTheta);

        scissorPairs.forEach(({ armA, armB, pin, sz }) => {
            armA.position.set(0, yMid, sz);
            armA.rotation.z = theta;
            armB.position.set(0, yMid, sz);
            armB.rotation.z = -theta;
            pin.position.set(0, yMid, sz);
        });
    };
    updateHighLoaderScissors(0.55);

    return hl;
}
let highLoaderGroup = createRealisticHighLoader();
airsideGroup.add(highLoaderGroup);

// ─────────────────────────────────────────────────────────────────────────────
// 12. BOEING 777F FREIGHTER, GPU 400Hz & APRON MARKINGS
// ─────────────────────────────────────────────────────────────────────────────
// 12. BOEING 777F FREIGHTER, GPU 400Hz & APRON MARKINGS
// ─────────────────────────────────────────────────────────────────────────────
let planeCargoDoorHatch = null;
let planeFanBlades = [];
let planeAviationLights = null;
let boeingPlaneGroup = null;
let planeHoldGroup = null;
let planeStowedMeshGroup = null;
let planeStandPropsGroup = null;
let planeUpperGlassMat = null;
let planeGearWheels = [];
let planeFanRpm = 15.0;
const PLANE_MAX_SLOTS = 6;
const PLANE_MAX_PAYLOAD_KG = 6000.0;
const PLANE_ULD_SLOTS = [
    { slot: 1, code: 'POS-1R', label: 'FWD-R', x: 1.18,  z: 4.0 },
    { slot: 2, code: 'POS-1L', label: 'FWD-L', x: -1.18, z: 4.0 },
    { slot: 3, code: 'POS-2R', label: 'MID-R', x: 1.18,  z: 9.5 },
    { slot: 4, code: 'POS-2L', label: 'MID-L', x: -1.18, z: 9.5 },
    { slot: 5, code: 'POS-3R', label: 'AFT-R', x: 1.18,  z: 15.0 },
    { slot: 6, code: 'POS-3L', label: 'AFT-L', x: -1.18, z: 15.0 }
];
const planeSlotMarkers = [];
let planeLoadedItems = [];
let planeFlightState = 'LOADING'; // LOADING | COUNTDOWN | PREP_DEPART | TAXI_ROLL | ROTATE_CLIMB | AIRBORNE_DONE
let planeFlightTimer = 0;
let planeTakeoffCountdown = 0;
let isFillingPlaneAuto = false;
let autoFillTimer = 0;

// Helper: Model Kontainer Pesawat IATA AKE (LD3) Asli untuk Interior Palka & Airside
function createAuthenticAkeUld(cfg = {}) {
    const {
        code = 'AKE 14922 GA',
        flight = 'GA-882',
        dest = 'AMS',
        tare = '78 KG',
        maxGross = '1588 KG'
    } = cfg;
    const uld = new THREE.Group();

    // 1. Kontur Khas ULD AKE / LD3 (Chamfer 45 Derajat di Sisi Bawah Kanan)
    const shape = new THREE.Shape();
    shape.moveTo(-0.95, 0.0);
    shape.lineTo(0.55, 0.0);
    shape.lineTo(0.95, 0.40);
    shape.lineTo(0.95, 1.60);
    shape.lineTo(-0.95, 1.60);
    shape.closePath();

    const extrudeSettings = {
        steps: 1,
        depth: 1.50,
        bevelEnabled: true,
        bevelThickness: 0.02,
        bevelSize: 0.02,
        bevelSegments: 2
    };
    const bodyGeo = new THREE.ExtrudeGeometry(shape, extrudeSettings);
    bodyGeo.translate(0, 0, -0.75);
    bodyGeo.computeVertexNormals();

    const body = new THREE.Mesh(bodyGeo, MAT.uldAluminum);
    body.castShadow = true;
    body.receiveShadow = true;
    uld.add(body);

    // 2. Pallet Base Tray & Corner Castings (Aluminium Base dengan Kunci Sudut IATA)
    const baseTray = new THREE.Mesh(new THREE.BoxGeometry(1.58, 0.08, 1.54), MAT.metalSilver);
    baseTray.position.set(-0.20, 0.04, 0);
    uld.add(baseTray);

    // 4 Corner Castings (Kunci Restraint Kontainer di Palka Pesawat)
    [[-0.95, -0.74], [0.55, -0.74], [-0.95, 0.74], [0.55, 0.74]].forEach(([cx, cz]) => {
        const cCast = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.12, 0.12), MAT.metalDark);
        cCast.position.set(cx, 0.06, cz);
        uld.add(cCast);
    });

    // 3. Tirai Kanvas Biru Tahan Cuaca dengan Tension Straps & Buckles
    const curtainShape = new THREE.Shape();
    curtainShape.moveTo(-0.92, 0.08);
    curtainShape.lineTo(0.52, 0.08);
    curtainShape.lineTo(0.92, 0.45);
    curtainShape.lineTo(0.92, 1.55);
    curtainShape.lineTo(-0.92, 1.55);
    curtainShape.closePath();

    const curtainGeo = new THREE.ShapeGeometry(curtainShape);
    const curtain = new THREE.Mesh(curtainGeo, MAT.uldCanvasBlue);
    curtain.position.z = 0.765;
    uld.add(curtain);

    // 3 Lashing Webbing Straps Horizontal di Tirai
    [0.45, 0.90, 1.30].forEach(sy => {
        const strap = new THREE.Mesh(new THREE.BoxGeometry(1.78, 0.04, 0.01), MAT.metalDark);
        strap.position.set(0, sy, 0.772);
        const buckle = new THREE.Mesh(new THREE.BoxGeometry(0.10, 0.06, 0.02), MAT.metalSilver);
        buckle.position.set(0.15, sy, 0.778);
        uld.add(strap, buckle);
    });

    // Pouch Dokumen Transparan dengan Manifest GA-882
    const pouch = new THREE.Mesh(new THREE.PlaneGeometry(0.40, 0.30), MAT.wallGlass);
    pouch.position.set(-0.45, 1.05, 0.775);
    const manPaper = new THREE.Mesh(new THREE.PlaneGeometry(0.35, 0.25), new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.9 }));
    manPaper.position.set(-0.45, 1.05, 0.772);
    uld.add(pouch, manPaper);

    // 4. Dekal Stensil Resmi IATA di Dinding Samping Aluminium
    const sCanvas = document.createElement('canvas');
    sCanvas.width = 512;
    sCanvas.height = 256;
    const sctx = sCanvas.getContext('2d');
    sctx.fillStyle = '#E2E8F0';
    sctx.fillRect(0, 0, 512, 256);

    // Header Band Biru InJourney
    sctx.fillStyle = '#0A2540';
    sctx.fillRect(0, 0, 512, 44);
    sctx.fillStyle = '#1E4E79';
    sctx.fillRect(0, 44, 512, 8);

    sctx.fillStyle = '#FFFFFF';
    sctx.font = 'bold 24px Barlow, sans-serif';
    sctx.fillText('INJOURNEY AIR CARGO', 20, 32);

    sctx.fillStyle = '#0A2540';
    sctx.font = '900 38px monospace';
    sctx.fillText(code, 20, 105);

    sctx.fillStyle = '#334155';
    sctx.font = 'bold 20px monospace';
    sctx.fillText(`FLIGHT: ${flight} | DEST: ${dest}`, 20, 142);
    sctx.fillText(`TARE: ${tare} | MAX: ${maxGross}`, 20, 175);
    sctx.font = '16px sans-serif';
    sctx.fillText('IATA CERTIFIED CLASS 2 CONTAINER', 20, 205);

    // Barcode 128
    sctx.fillStyle = '#0F172A';
    for (let bx = 340; bx < 480; bx += 4) {
        if ((bx * 7) % 3 !== 0) sctx.fillRect(bx, 120, 2.5, 60);
    }
    sctx.font = '12px monospace';
    sctx.fillText('SSCC-1890214', 355, 195);

    // Hazard Warning Symbol
    sctx.fillStyle = '#DC2626';
    sctx.fillRect(450, 60, 42, 42);
    sctx.fillStyle = '#FFFFFF';
    sctx.font = 'bold 24px sans-serif';
    sctx.textAlign = 'center';
    sctx.fillText('!', 471, 90);
    sctx.textAlign = 'left';

    const sTex = new THREE.CanvasTexture(sCanvas);
    const sMesh = new THREE.Mesh(new THREE.PlaneGeometry(1.60, 0.80), new THREE.MeshBasicMaterial({ map: sTex }));
    sMesh.position.set(-0.975, 0.95, 0);
    sMesh.rotation.y = -Math.PI / 2;
    uld.add(sMesh);

    const uldRoofCanvas = document.createElement('canvas');
    uldRoofCanvas.width = 256;
    uldRoofCanvas.height = 192;
    const rctx = uldRoofCanvas.getContext('2d');
    rctx.fillStyle = '#0F172A';
    rctx.fillRect(0, 0, 256, 192);
    rctx.fillStyle = '#1E4E79';
    rctx.fillRect(0, 0, 256, 38);
    rctx.strokeStyle = '#BAE9F4';
    rctx.lineWidth = 6;
    rctx.strokeRect(3, 3, 250, 186);
    rctx.fillStyle = '#FFFFFF';
    rctx.font = 'bold 20px sans-serif';
    rctx.textAlign = 'center';
    rctx.fillText(code, 128, 26);
    rctx.fillStyle = '#6EE7B7';
    rctx.font = 'bold 24px monospace';
    rctx.fillText(flight, 128, 92);
    rctx.fillStyle = '#FDE047';
    rctx.font = 'bold 20px monospace';
    rctx.fillText(`DEST: ${dest}`, 128, 136);
    rctx.fillStyle = '#E2E8F0';
    rctx.font = 'bold 16px sans-serif';
    rctx.fillText('LOCKED IN HOLD', 128, 168);

    const roofMesh = new THREE.Mesh(
        new THREE.PlaneGeometry(1.75, 1.38),
        new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(uldRoofCanvas) })
    );
    roofMesh.position.set(0, 1.615, 0);
    roofMesh.rotation.x = -Math.PI / 2;
    uld.add(roofMesh);

    return uld;
}

function createDetailedCargoPlane() {
    const plane = new THREE.Group();
    // Posisi pesawat di apron Stand 12R (pusat fuselage di X = 74.0, sumbu Z membujur)
    plane.position.set(74, 0, 0);
    boeingPlaneGroup = plane;

    planeFanBlades = [];
    planeGearWheels = [];

    // ─────────────────────────────────────────────────────────────────────────
    // 1. FUSELAGE / BADAN PESAWAT BOEING 777F FREIGHTER UTUH & AERODINAMIS
    // ─────────────────────────────────────────────────────────────────────────
    const fuseGroup = new THREE.Group();
    plane.add(fuseGroup);

    const holdShellMat = new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.25, metalness: 0.22, side: THREE.DoubleSide });
    // Material kaca/dinding halus tetap didefinisikan aman untuk kompatibilitas referensi UI
    planeUpperGlassMat = new THREE.MeshStandardMaterial({
        color: 0xF8FAFC,
        roughness: 0.25,
        metalness: 0.22
    });

    // 1A. Bagian Depan Penuh (Z = -2.0 sampai Z = 5.6, panjang 7.6m, tersambung mulus dengan nose cone)
    const fwdMainFuseGeo = new THREE.CylinderGeometry(3.1, 3.1, 7.6, 64);
    fwdMainFuseGeo.rotateX(Math.PI / 2);
    const fwdMainFuselage = new THREE.Mesh(fwdMainFuseGeo, MAT.planeWhite);
    fwdMainFuselage.position.set(0, 5.2, 1.8);
    fwdMainFuselage.castShadow = true;
    fwdMainFuselage.receiveShadow = true;
    fuseGroup.add(fwdMainFuselage);

    // 1B. Bagian Tengah Zona Pintu Kargo Port (Z = 5.6 sampai Z = 10.4, panjang 4.8m):
    // Fuselage silinder penuh 290 derajat (atap atas, starboard & belly 100% utuh!), menyisakan HANYA bukaan Main Deck Cargo Door sisi kiri (theta 1.256*PI .. 1.643*PI)
    const doorZoneShellGeo = new THREE.CylinderGeometry(3.1, 3.1, 4.8, 56, 1, true, Math.PI * 1.643, Math.PI * 1.613);
    doorZoneShellGeo.rotateX(Math.PI / 2);
    const doorZoneShell = new THREE.Mesh(doorZoneShellGeo, holdShellMat);
    doorZoneShell.position.set(0, 5.2, 8.0);
    doorZoneShell.castShadow = true;
    doorZoneShell.receiveShadow = true;
    fuseGroup.add(doorZoneShell);

    // 1C. Bagian Belakang Penuh (Z = 10.4 sampai Z = 32.0, panjang 21.6m, tersambung mulus ke aft boat-tail)
    const aftMainFuseGeo = new THREE.CylinderGeometry(3.1, 3.1, 21.6, 64);
    aftMainFuseGeo.rotateX(Math.PI / 2);
    const aftMainFuselage = new THREE.Mesh(aftMainFuseGeo, MAT.planeWhite);
    aftMainFuselage.position.set(0, 5.2, 21.2);
    aftMainFuselage.castShadow = true;
    aftMainFuselage.receiveShadow = true;
    fuseGroup.add(aftMainFuselage);

    // Garis panel kulit pesawat tipis (Fuselage Skin Frame Rings) agar tampak detail aluminium pesawat asli
    [1.8, 5.6, 10.4, 15.0, 21.0, 27.5].forEach(rz => {
        const ringGeo = new THREE.TorusGeometry(3.103, 0.012, 6, 48);
        const ringMesh = new THREE.Mesh(ringGeo, MAT.metalSilver);
        ringMesh.position.set(0, 5.2, rz);
        if (Math.abs(rz - 5.6) > 0.1 && Math.abs(rz - 10.4) > 0.1) {
            fuseGroup.add(ringMesh);
        }
    });

    // ─────────────────────────────────────────────────────────────────────────────
    // 1B. FORWARD FUSELAGE, NOSE CONE & RADOME SEAMLESS AERODINAMIS (BOEING 777F)
    // ─────────────────────────────────────────────────────────────────────────────
    // Profil Hidung Asli Boeing 777F (Compact Convex Widebody Nose: Z = -2.0 s.d -11.00 m)
    // Kurva cembung mulus bebas cekungan yang memadukan mahkota kokpit ke kubah radome elips otentik
    const NOSE_START_Z = -2.0;
    const NOSE_TIP_Z = -11.00;
    const NOSE_LEN = NOSE_START_Z - NOSE_TIP_Z; // 9.00 m

    function getNoseProfileAt(z) {
        if (z >= NOSE_START_Z) return { rx: 3.10, yc: 5.20, ry: 3.10 };
        if (z <= NOSE_TIP_Z) return { rx: 0.00, yc: 3.55, ry: 0.00 };
        const s = Math.max(0, Math.min(1, (NOSE_START_Z - z) / NOSE_LEN));

        const rx = 3.10 * Math.sqrt(Math.max(0, 1 - Math.pow(s, 1.85)));
        const top = 3.55 + 4.75 * Math.sqrt(Math.max(0, 1 - Math.pow(s, 1.65)));
        const bot = 3.55 - 1.45 * Math.sqrt(Math.max(0, 1 - Math.pow(s, 2.25)));

        return {
            rx,
            yc: 0.5 * (top + bot),
            ry: Math.max(0, 0.5 * (top - bot))
        };
    }

    function getPointOnNose(thetaDeg, z, offset = 0.015) {
        const p = getNoseProfileAt(z);
        const rad = thetaDeg * Math.PI / 180;
        return {
            x: (p.rx + offset) * Math.sin(rad),
            y: p.yc + (p.ry + offset) * Math.cos(rad),
            z: z
        };
    }

    let seamlessNoseMesh;
    function createSeamlessNoseFuselage() {
        const group = new THREE.Group();
        const RAD = 48;
        const pos = [];
        const ind = [];
        const uvs = [];

        const zSamples = [];
        for (let z = -2.0; z > -9.2; z -= 0.35) {
            zSamples.push(Number(z.toFixed(3)));
        }
        for (let z = -9.2; z > -10.5; z -= 0.16) {
            zSamples.push(Number(z.toFixed(3)));
        }
        for (let z = -10.5; z > -10.92; z -= 0.06) {
            zSamples.push(Number(z.toFixed(3)));
        }
        [-10.95, -10.975, -10.992, NOSE_TIP_Z].forEach(z => zSamples.push(z));

        for (let i = 0; i < zSamples.length; i++) {
            const zCur = zSamples[i];
            const s = getNoseProfileAt(zCur);
            for (let j = 0; j < RAD; j++) {
                const ang = (j / RAD) * Math.PI * 2;
                const px = Math.cos(ang) * s.rx;
                const py = s.yc + Math.sin(ang) * s.ry;
                pos.push(px, py, zCur);

                const u = j / RAD;
                const v = (zCur - NOSE_TIP_Z) / (NOSE_START_Z - NOSE_TIP_Z);
                uvs.push(u, v);
            }

            if (i > 0) {
                const cOff = i * RAD;
                const pOff = (i - 1) * RAD;
                for (let j = 0; j < RAD; j++) {
                    const jNext = (j + 1) % RAD;
                    ind.push(pOff + j, cOff + j, cOff + jNext);
                    ind.push(pOff + j, cOff + jNext, pOff + jNext);
                }
            }
        }

        // Penutup Ujung Apex Radome di Z = -11.00
        const tipOff = (zSamples.length - 1) * RAD;
        for (let j = 1; j < RAD - 1; j++) {
            ind.push(tipOff, tipOff + j + 1, tipOff + j);
        }

        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
        geo.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
        geo.setIndex(ind);
        geo.computeVertexNormals();

        seamlessNoseMesh = new THREE.Mesh(geo, MAT.planeWhite);
        seamlessNoseMesh.castShadow = true;
        seamlessNoseMesh.receiveShadow = true;
        group.add(seamlessNoseMesh);

        // Garis Halus Sekat Radome di Z = -9.20 (Radome Partition Bulkhead Seam)
        const radZ = -9.20;
        const radP = getNoseProfileAt(radZ);
        const radomeSeam = new THREE.Mesh(
            new THREE.CylinderGeometry(radP.rx + 0.004, radP.rx + 0.004, 0.014, 48, 1, true),
            new THREE.MeshStandardMaterial({ color: 0x64748B, roughness: 0.6 })
        );
        radomeSeam.rotateX(Math.PI / 2);
        radomeSeam.scale.set(1.0, (radP.ry + 0.004) / (radP.rx + 0.004), 1.0);
        radomeSeam.position.set(0, radP.yc, radZ);
        group.add(radomeSeam);

        // 4 Pita Penangkal Petir Radome (Lightning Diverter Strips)
        [0, 90, 180, 270].forEach(deg => {
            const rad = deg * Math.PI / 180;
            const pts = [];
            for (let z = -10.94; z <= radZ; z += 0.22) {
                const p = getNoseProfileAt(z);
                pts.push(new THREE.Vector3(
                    (p.rx + 0.010) * Math.sin(rad),
                    p.yc + (p.ry + 0.010) * Math.cos(rad),
                    z
                ));
            }
            const pEnd = getNoseProfileAt(radZ);
            pts.push(new THREE.Vector3(
                (pEnd.rx + 0.010) * Math.sin(rad),
                pEnd.yc + (pEnd.ry + 0.010) * Math.cos(rad),
                radZ
            ));
            const stripGeo = new THREE.BufferGeometry().setFromPoints(pts);
            const stripLine = new THREE.Line(stripGeo, new THREE.LineBasicMaterial({ color: 0x94A3B8, linewidth: 2 }));
            group.add(stripLine);
        });

        // Lubang & Pintu Roda Pendarat Depan (NLG Wheel Well & Doors di Perut Z = -6.4)
        const nlgBayProfile = getNoseProfileAt(-6.4);
        const nlgBellyY = nlgBayProfile.yc - nlgBayProfile.ry;
        const nlgBay = new THREE.Mesh(new THREE.BoxGeometry(1.3, 0.22, 2.7), MAT.engineCore);
        nlgBay.position.set(0, nlgBellyY + 0.02, -6.4);
        group.add(nlgBay);

        // Pintu Kiri & Kanan NLG Terbuka Miring 35 Derajat
        [-0.62, 0.62].forEach(dx => {
            const isLeft = (dx < 0);
            const door = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.55, 2.5), MAT.planeWhite);
            door.position.set(dx, nlgBellyY - 0.18, -6.4);
            door.rotation.z = isLeft ? 0.61 : -0.61; // 35 derajat keluar
            group.add(door);
        });

        return group;
    }
    const seamlessNoseGroup = createSeamlessNoseFuselage();
    fuseGroup.add(seamlessNoseGroup);

    // Aerodynamic Belly Fairing (Wing-to-Body Ellipsoid Fairing aerodinamis halus di Z = 10.5..26.5)
    const bellyFairingGeo = new THREE.SphereGeometry(1.0, 28, 18);
    bellyFairingGeo.scale(3.45, 1.35, 8.2);
    const bellyFairing = new THREE.Mesh(bellyFairingGeo, MAT.planeWhite);
    bellyFairing.position.set(0, 3.15, 18.2);
    bellyFairing.castShadow = true;
    bellyFairing.receiveShadow = true;
    fuseGroup.add(bellyFairing);

    // AFT FUSELAGE & APU CONE KONTINU AERODINAMIS SEJATI (SEAMLESS LOFTED BOAT-TAIL)
    function createSeamlessAftFuselage() {
        const rings = [
            { z: 32.0, r: 3.10, y: 5.20 }, // Sambungan mulus tanpa patahan dengan main fuselage di Z = 32.0
            { z: 36.0, r: 2.65, y: 5.42 },
            { z: 40.0, r: 2.10, y: 5.68 },
            { z: 44.0, r: 1.45, y: 5.95 }, // Pertemuan tepat dengan pangkal rudder fin di Z = 44.0
            { z: 46.5, r: 1.00, y: 6.18 }, // Awal kerucut APU tailcone
            { z: 48.5, r: 0.55, y: 6.35 },
            { z: 49.6, r: 0.32, y: 6.42 }  // Ujung saluran pembuangan APU
        ];
        const RAD = 32;
        const pos = [];
        const ind = [];

        for (let i = 0; i < rings.length; i++) {
            const ring = rings[i];
            for (let j = 0; j < RAD; j++) {
                const ang = (j / RAD) * Math.PI * 2;
                pos.push(
                    Math.cos(ang) * ring.r,
                    ring.y + Math.sin(ang) * ring.r,
                    ring.z
                );
            }
            if (i > 0) {
                const cOff = i * RAD;
                const pOff = (i - 1) * RAD;
                for (let j = 0; j < RAD; j++) {
                    const jNext = (j + 1) % RAD;
                    ind.push(pOff + j, cOff + j, cOff + jNext);
                    ind.push(pOff + j, cOff + jNext, pOff + jNext);
                }
            }
        }

        // Penutup Ujung Saluran APU di Z = 49.6 (APU Exhaust Core Interior Cap)
        const endOff = (rings.length - 1) * RAD;
        for (let j = 1; j < RAD - 1; j++) {
            ind.push(endOff, endOff + j + 1, endOff + j);
        }

        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
        geo.setIndex(ind);
        geo.computeVertexNormals();

        const aftMesh = new THREE.Mesh(geo, MAT.planeWhite);
        aftMesh.castShadow = true;
        aftMesh.receiveShadow = true;

        // Pipa Knalpot APU Metalik Gelap di Dalam Lubang
        const pipeGeo = new THREE.CylinderGeometry(0.24, 0.28, 0.6, 24, 1, true);
        pipeGeo.rotateX(Math.PI / 2);
        const pipeMesh = new THREE.Mesh(pipeGeo, MAT.engineCore);
        pipeMesh.position.set(0, 6.42, 49.6);

        const group = new THREE.Group();
        group.add(aftMesh, pipeMesh);
        return group;
    }
    const aftFuselageGroup = createSeamlessAftFuselage();
    fuseGroup.add(aftFuselageGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 2. KOKPIT 6-KACA AERODINAMIS MELENGKUNG (AUTHENTIC BOEING 777F COCKPIT)
    // ─────────────────────────────────────────────────────────────────────────
    function buildCurvedPatchGeometry(thMin, thMax, zMin, zMax, segU = 4, segV = 4, offset = 0.015) {
        const pos = [];
        const ind = [];
        const uvs = [];

        for (let v = 0; v <= segV; v++) {
            const vFrac = v / segV;
            const z = zMin + vFrac * (zMax - zMin);
            for (let u = 0; u <= segU; u++) {
                const uFrac = u / segU;
                const th = thMin + uFrac * (thMax - thMin);
                const pt = getPointOnNose(th, z, offset);
                pos.push(pt.x, pt.y, pt.z);
                uvs.push(uFrac, vFrac);

                if (v > 0 && u > 0) {
                    const i00 = (v - 1) * (segU + 1) + (u - 1);
                    const i10 = (v - 1) * (segU + 1) + u;
                    const i01 = v * (segU + 1) + (u - 1);
                    const i11 = v * (segU + 1) + u;

                    ind.push(i00, i01, i11);
                    ind.push(i00, i11, i10);
                }
            }
        }
        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
        geo.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
        geo.setIndex(ind);
        geo.computeVertexNormals();
        return geo;
    }

    function createCurvedCockpitAssembly() {
        const group = new THREE.Group();

        // Kanvas transparan beresolusi tinggi (1024x512) untuk 6 kaca kokpit Boeing 777F mulus tanpa kotak masker atau z-fighting
        const wc = document.createElement('canvas');
        wc.width = 1024;
        wc.height = 512;
        const wctx = wc.getContext('2d');
        wctx.clearRect(0, 0, 1024, 512);

        function drawCockpitPane(pts) {
            wctx.beginPath();
            wctx.moveTo(pts[0][0], pts[0][1]);
            for (let k = 1; k < pts.length; k++) wctx.lineTo(pts[k][0], pts[k][1]);
            wctx.closePath();

            // Bingkai karet sealant gelap otentik di sekeliling kaca
            wctx.lineJoin = 'round';
            wctx.strokeStyle = '#1E293B';
            wctx.lineWidth = 12;
            wctx.stroke();

            // Gradasi kaca pesawat gelap mengkilap
            const grd = wctx.createLinearGradient(pts[0][0], pts[2][1], pts[1][0], pts[0][1]);
            grd.addColorStop(0.0, '#091526');
            grd.addColorStop(0.55, '#17375E');
            grd.addColorStop(1.0, '#0A192F');
            wctx.fillStyle = grd;
            wctx.fill();

            // Garis kilau refleksi langit tipis pada permukaan kaca
            wctx.save();
            wctx.clip();
            wctx.fillStyle = 'rgba(186, 233, 244, 0.16)';
            wctx.beginPath();
            wctx.moveTo(pts[0][0], pts[0][1] - 40);
            wctx.lineTo(pts[1][0], pts[1][1] - 75);
            wctx.lineTo(pts[1][0], pts[1][1] - 25);
            wctx.lineTo(pts[0][0], pts[0][1] + 5);
            wctx.closePath();
            wctx.fill();
            wctx.restore();
        }

        [-1, 1].forEach(side => {
            const cx = 512;
            // 1. Kaca Depan Utama (Front Windshield — garis alis datar horizontal otentik 777)
            drawCockpitPane([
                [cx + side * 12, 392],
                [cx + side * 164, 386],
                [cx + side * 158, 224],
                [cx + side * 12, 232]
            ]);
            // 2. Kaca Samping Geser (Direct-Vision Quarter Window)
            drawCockpitPane([
                [cx + side * 184, 382],
                [cx + side * 332, 344],
                [cx + side * 328, 206],
                [cx + side * 178, 220]
            ]);
            // 3. Kaca Belakang Kokpit (Aft Cockpit Window)
            drawCockpitPane([
                [cx + side * 352, 338],
                [cx + side * 476, 294],
                [cx + side * 484, 212],
                [cx + side * 348, 204]
            ]);
        });

        const winTex = new THREE.CanvasTexture(wc);
        if ('encoding' in winTex && typeof THREE.sRGBEncoding !== 'undefined') winTex.encoding = THREE.sRGBEncoding;
        const winGeo = buildCurvedPatchGeometry(-62, 62, -8.85, -5.65, 44, 16, 0.022);
        const winMat = new THREE.MeshStandardMaterial({
            map: winTex,
            transparent: true,
            alphaTest: 0.25,
            roughness: 0.16,
            metalness: 0.42,
            polygonOffset: true,
            polygonOffsetFactor: -1
        });
        const winMesh = new THREE.Mesh(winGeo, winMat);
        group.add(winMesh);

        // Sepasang Wiper Kaca Depan yang Menempel Rapi di Kusen Bawah Kaca
        [-1, 1].forEach(side => {
            const pStart = getPointOnNose(side * 12, -8.02, 0.032);
            const pEnd = getPointOnNose(side * 3, -7.98, 0.032);
            const wiperPts = [new THREE.Vector3(pStart.x, pStart.y, pStart.z), new THREE.Vector3(pEnd.x, pEnd.y, pEnd.z)];
            const wiperGeo = new THREE.BufferGeometry().setFromPoints(wiperPts);
            const wiperLine = new THREE.Line(wiperGeo, new THREE.LineBasicMaterial({ color: 0x0F172A, linewidth: 2 }));
            group.add(wiperLine);
        });

        return group;
    }
    const cockpitAssembly = createCurvedCockpitAssembly();
    fuseGroup.add(cockpitAssembly);

    // 4 Probe Sensor Pitot & AoA di Permukaan Hidung (Surface-Mounted Avionics)
    [
        { th: -68, z: -8.55 },
        { th: 68,  z: -8.55 },
        { th: -64, z: -9.00 },
        { th: 64,  z: -9.00 }
    ].forEach(pr => {
        const pt = getPointOnNose(pr.th, pr.z, 0.005);
        const basePlate = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.06, 0.12), MAT.metalDark);
        basePlate.position.set(pt.x, pt.y, pt.z);
        const needle = new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 0.35, 12), MAT.chromeIntake);
        needle.rotateX(Math.PI / 2);
        needle.position.set(pt.x, pt.y, pt.z - 0.18);
        fuseGroup.add(basePlate, needle);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 3. LIVERY & DEKORASI INJOURNEY CARGO (LENGKUNG MENGIKUTI BODI SILINDER 777F)
    // ─────────────────────────────────────────────────────────────────────────
    function addCurvedCheatlineArc(zCenter, len, thetaStart, thetaLen, mat, radius = 3.112) {
        const arcGeo = new THREE.CylinderGeometry(radius, radius, len, 40, 1, true, thetaStart, thetaLen);
        arcGeo.rotateX(Math.PI / 2);
        const arcMesh = new THREE.Mesh(arcGeo, mat);
        arcMesh.position.set(0, 5.2, zCenter);
        fuseGroup.add(arcMesh);
    }
    // Sisi Kanan / Starboard: Livery melingkar mulus mengikuti kontur silinder pesawat (Z = -2..32)
    addCurvedCheatlineArc(15.0, 34.0, Math.PI * 0.422, Math.PI * 0.056, MAT.injourneyTeal);
    addCurvedCheatlineArc(15.0, 34.0, Math.PI * 0.390, Math.PI * 0.026, MAT.planeNavy);

    // Sisi Kiri / Port: Livery melingkar depan pintu (Z = -2..5.6) & belakang pintu (Z = 10.4..32)
    addCurvedCheatlineArc(1.8, 7.6, Math.PI * 1.522, Math.PI * 0.056, MAT.injourneyTeal);
    addCurvedCheatlineArc(1.8, 7.6, Math.PI * 1.584, Math.PI * 0.026, MAT.planeNavy);
    addCurvedCheatlineArc(21.2, 21.6, Math.PI * 1.522, Math.PI * 0.056, MAT.injourneyTeal);
    addCurvedCheatlineArc(21.2, 21.6, Math.PI * 1.584, Math.PI * 0.026, MAT.planeNavy);

    // Detail Avionik Atap Fuselage (VHF Blade Antennas & SatCom Dome di Punggung Pesawat)
    const satcomFairing = new THREE.Mesh(new THREE.SphereGeometry(0.45, 16, 12), MAT.planeWhite);
    satcomFairing.scale.set(1.0, 0.52, 2.8);
    satcomFairing.position.set(0, 8.28, 3.2);
    const vhfAntFwd = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.42, 0.32), MAT.planeWhite);
    vhfAntFwd.position.set(0, 8.48, -3.5);
    const vhfAntAft = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.38, 0.28), MAT.planeWhite);
    vhfAntAft.position.set(0, 8.46, 20.5);
    fuseGroup.add(satcomFairing, vhfAntFwd, vhfAntAft);

    // Bendera Merah Putih Indonesia menempel melengkung di Kedua Sisi
    [-3.112, 3.112].forEach(lx => {
        const isLeft = (lx < 0);
        const flagRed = new THREE.Mesh(new THREE.PlaneGeometry(1.15, 0.38), new THREE.MeshBasicMaterial({ color: 0xDC2626 }));
        flagRed.rotation.y = isLeft ? -Math.PI / 2 : Math.PI / 2;
        flagRed.position.set(lx + (isLeft ? -0.01 : 0.01), 6.2, -1.8);
        const flagWhite = new THREE.Mesh(new THREE.PlaneGeometry(1.15, 0.38), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        flagWhite.rotation.y = isLeft ? -Math.PI / 2 : Math.PI / 2;
        flagWhite.position.set(lx + (isLeft ? -0.01 : 0.01), 5.82, -1.8);
        fuseGroup.add(flagRed, flagWhite);
    });

    // Pintu Masuk Kru Pesawat (L1 Crew Entry Door di Sisi Port Z = -3.4 Menempel Rapat)
    const doorPt = getPointOnNose(-90, -3.4, 0.014);
    const crewDoorSeal = new THREE.Mesh(new THREE.BoxGeometry(0.03, 1.96, 1.16), MAT.metalDark);
    crewDoorSeal.position.set(doorPt.x + 0.004, doorPt.y, doorPt.z);
    crewDoorSeal.rotation.y = -0.05;
    const crewDoor = new THREE.Mesh(new THREE.BoxGeometry(0.04, 1.88, 1.08), MAT.metalSilver);
    crewDoor.position.set(doorPt.x, doorPt.y, doorPt.z);
    crewDoor.rotation.y = -0.05; // Mengikuti sudut flare bodi hidung ke belakang

    const crewWindow = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.36, 0.24), MAT.cockpitGlass);
    crewWindow.position.set(doorPt.x - 0.005, doorPt.y + 0.35, doorPt.z);
    crewWindow.rotation.y = -0.05;
    fuseGroup.add(crewDoorSeal, crewDoor, crewWindow);

    // Registrasi Pesawat Resmi PK-ACF di Lambung Belakang (Aft Fuselage Flanks - Port & Starboard)
    function createAftRegLabelTex() {
        const rc = document.createElement('canvas');
        rc.width = 512;
        rc.height = 128;
        const rctx = rc.getContext('2d');
        rctx.fillStyle = '#0F2942';
        rctx.font = '900 68px "Barlow", "Arial Black", sans-serif';
        rctx.textAlign = 'center';
        rctx.textBaseline = 'middle';
        rctx.fillText('PK-ACF', 256, 48);

        rctx.fillStyle = '#1E4E79';
        rctx.font = 'bold 24px monospace';
        rctx.letterSpacing = '3px';
        rctx.fillText('BOEING 777F', 256, 96);

        const rTex = new THREE.CanvasTexture(rc);
        return rTex;
    }
    const aftRegTex = createAftRegLabelTex();
    [-1, 1].forEach(side => {
        const isLeft = (side < 0);
        const regMesh = new THREE.Mesh(
            new THREE.PlaneGeometry(3.8, 0.95),
            new THREE.MeshBasicMaterial({ map: aftRegTex, transparent: true, opacity: 0.94, side: THREE.DoubleSide })
        );
        regMesh.position.set(side * 3.125, 5.45, 28.0);
        regMesh.rotation.y = isLeft ? -Math.PI / 2 : Math.PI / 2;
        fuseGroup.add(regMesh);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 4. PINTU MASUK KARGO UTAMA TERBUKA NYATA & INTERIOR PALKA BOEING 777F
    // Main Deck Cargo Door (MDCD) Terbuka Lebar ke Atas & Palka Kargo Terang Benderang
    // ─────────────────────────────────────────────────────────────────────────
    const cargoHold = new THREE.Group();
    fuseGroup.add(cargoHold);

    // A. LANTAI ROL UTAMA PALKA (MAIN FREIGHT DECK ROLLER FLOOR - SEJAJAR PRESISI Y = 3.85)
    // Permukaan atas lantai tepat di Y = 3.85m, terhubung mulus tanpa celah ke jembatan High-Loader
    const deckFloor = new THREE.Mesh(
        new THREE.BoxGeometry(5.2, 0.12, 17.5),
        new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.6, metalness: 0.4 })
    );
    deckFloor.position.set(0, 3.79, 9.5);
    deckFloor.receiveShadow = true;
    cargoHold.add(deckFloor);

    // Matriks Rol Caster Ball Omnidirectional di Ambang Pintu Masuk Kargo (Ball Transfer Unit Mat)
    const ballMat = new THREE.Mesh(
        new THREE.BoxGeometry(2.5, 0.13, 4.4),
        new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.4, metalness: 0.5 })
    );
    ballMat.position.set(-1.42, 3.80, 8.0);
    cargoHold.add(ballMat);

    // Puluhan Bola Caster Baja Berkilau di Lantai Pintu Masuk
    for (let bx = -2.45; bx <= -0.35; bx += 0.44) {
        for (let bz = 6.1; bz <= 9.9; bz += 0.44) {
            const bBall = new THREE.Mesh(new THREE.SphereGeometry(0.038, 8, 8), MAT.metalSilver);
            bBall.position.set(bx, 3.875, bz);
            cargoHold.add(bBall);
        }
    }

    // 4 Jalur Rel Rol Longitudinal Bermotor (PDU Roller Conveyor Tracks)
    [-1.85, -0.65, 0.65, 1.85].forEach(rx => {
        const track = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.035, 17.0), MAT.metalDark);
        track.position.set(rx, 3.865, 9.5);
        cargoHold.add(track);

        // Kunci Penahan Kontainer (Cargo Restraint Floor Latches Kuning Hazard)
        for (let lz = 2.0; lz <= 17.0; lz += 2.8) {
            const latch = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.07, 0.18), MAT.yellowSafety);
            latch.position.set(rx, 3.89, lz);
            cargoHold.add(latch);
        }
    });

    // B. DINDING & BULKHEAD INTERIOR PALKA (RAPI DI DALAM SILINDER FUSELAGE R < 3.0m)
    const stbdWall = new THREE.Mesh(
        new THREE.BoxGeometry(0.10, 2.55, 17.4),
        new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.7 })
    );
    stbdWall.position.set(2.42, 5.15, 9.5);
    cargoHold.add(stbdWall);

    // Ribs / Formers Vertikal Titanium di Dinding Dalam
    for (let rz = 1.6; rz <= 17.4; rz += 1.8) {
        const rib = new THREE.Mesh(new THREE.BoxGeometry(0.08, 2.55, 0.08), MAT.metalDark);
        rib.position.set(2.36, 5.15, rz);
        cargoHold.add(rib);
    }

    // Bulkhead Depan dengan Jaring Pengaman 9G (Forward Bulkhead Z = 0.8)
    const fwdBulkhead = new THREE.Mesh(
        new THREE.BoxGeometry(4.6, 2.55, 0.12),
        new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 })
    );
    fwdBulkhead.position.set(0, 5.15, 0.8);
    cargoHold.add(fwdBulkhead);

    // Bulkhead Belakang Palka (Aft Bulkhead Z = 18.2)
    const aftBulkhead = new THREE.Mesh(
        new THREE.BoxGeometry(4.6, 2.55, 0.12),
        new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 })
    );
    aftBulkhead.position.set(0, 5.15, 18.2);
    cargoHold.add(aftBulkhead);

    // Lampu Penerangan Interior Palka Terang Benderang (Super Bright Interior Cargo Lighting)
    const holdLightCenter = new THREE.PointLight(0xFFFFFF, 3.5, 14.0);
    holdLightCenter.position.set(-0.5, 6.4, 8.0);
    const holdLightFwd = new THREE.PointLight(0xFEF08A, 2.5, 12.0);
    holdLightFwd.position.set(0.5, 6.4, 13.0);
    const holdLightAft = new THREE.PointLight(0xFEF08A, 2.5, 12.0);
    holdLightAft.position.set(0.5, 6.4, 4.0);

    // Lampu Sorot Palka Menembus Keluar ke Jembatan High-Loader
    const doorSpot = new THREE.SpotLight(0xFFFFFF, 4.0, 16.0, Math.PI / 3.8, 0.3);
    doorSpot.position.set(0.2, 6.4, 8.0);
    doorSpot.target.position.set(-5.5, 3.85, 8.0);
    cargoHold.add(holdLightCenter, holdLightFwd, holdLightAft, doorSpot, doorSpot.target);

    // Sistem 6 Slot Palka Dinamis (Terlihat Langsung dari Atas & Samping Pintu Kargo)
    planeHoldGroup = cargoHold;
    planeStowedMeshGroup = new THREE.Group();
    cargoHold.add(planeStowedMeshGroup);

    function createSlotFloorDecal(slotNum, label, occupied, awbText = '', wtKg = 0) {
        const sc = document.createElement('canvas');
        sc.width = 256;
        sc.height = 192;
        const sctx = sc.getContext('2d');
        sctx.fillStyle = occupied ? '#064E3B' : '#0F172A';
        sctx.fillRect(0, 0, 256, 192);
        sctx.strokeStyle = occupied ? '#10B981' : '#BAE9F4';
        sctx.lineWidth = 8;
        sctx.strokeRect(6, 6, 244, 180);

        sctx.textAlign = 'center';
        sctx.fillStyle = occupied ? '#6EE7B7' : '#7DD3FC';
        sctx.font = 'bold 28px monospace';
        sctx.fillText(`SLOT ${slotNum} · ${label}`, 128, 52);

        sctx.fillStyle = occupied ? '#FFFFFF' : '#94A3B8';
        sctx.font = 'bold 24px sans-serif';
        sctx.fillText(occupied ? (awbText || 'TERISI') : 'KOSONG (SIAP MUAT)', 128, 108);

        sctx.fillStyle = occupied ? '#FDE047' : '#BAE9F4';
        sctx.font = 'bold 20px monospace';
        sctx.fillText(occupied ? `${Number(wtKg).toFixed(0)} KG LOCKED` : 'MAX 1000 KG', 128, 152);
        return new THREE.CanvasTexture(sc);
    }

    PLANE_ULD_SLOTS.forEach((slotDef, idx) => {
        const tex = createSlotFloorDecal(slotDef.slot, slotDef.label, false);
        const padMat = new THREE.MeshBasicMaterial({ map: tex });
        const padMesh = new THREE.Mesh(new THREE.PlaneGeometry(1.95, 1.55), padMat);
        padMesh.rotation.x = -Math.PI / 2;
        padMesh.position.set(slotDef.x, 3.868, slotDef.z);
        cargoHold.add(padMesh);

        const outlinePts = [
            new THREE.Vector3(slotDef.x - 1.0, 3.875, slotDef.z - 0.8),
            new THREE.Vector3(slotDef.x + 1.0, 3.875, slotDef.z - 0.8),
            new THREE.Vector3(slotDef.x + 1.0, 3.875, slotDef.z + 0.8),
            new THREE.Vector3(slotDef.x - 1.0, 3.875, slotDef.z + 0.8),
            new THREE.Vector3(slotDef.x - 1.0, 3.875, slotDef.z - 0.8)
        ];
        const outlineMat = new THREE.LineBasicMaterial({ color: 0x38BDF8 });
        const outline = new THREE.Line(new THREE.BufferGeometry().setFromPoints(outlinePts), outlineMat);
        cargoHold.add(outline);

        planeSlotMarkers.push({
            slotDef,
            padMesh,
            padMat,
            outlineMat,
            updateDecal: (occupied, awbText, wtKg) => {
                padMat.map = createSlotFloorDecal(slotDef.slot, slotDef.label, occupied, awbText, wtKg);
                padMat.needsUpdate = true;
                outlineMat.color.setHex(occupied ? 0x10B981 : 0x38BDF8);
            }
        });
    });

    // C. KUSEN MELENGKUNG & AMBANG PINTU KARGO AEROSPACE (SEAMLESS FUSELAGE DOOR FRAME)
    const doorThreshold = new THREE.Mesh(
        new THREE.BoxGeometry(0.32, 0.10, 4.82),
        new THREE.MeshStandardMaterial({ color: 0x94A3B8, roughness: 0.3, metalness: 0.8 })
    );
    doorThreshold.position.set(-2.76, 3.85, 8.0);
    cargoHold.add(doorThreshold);

    const hazardSill = new THREE.Mesh(new THREE.BoxGeometry(0.10, 0.02, 4.72), MAT.yellowSafety);
    hazardSill.position.set(-2.70, 3.91, 8.0);
    cargoHold.add(hazardSill);

    // Bingkai melengkung kusen pintu depan & belakang menyatu rapi dengan kulit silinder (Z = 5.62 & 10.38)
    [5.62, 10.38].forEach(jz => {
        const jambArc = new THREE.Mesh(
            new THREE.TorusGeometry(3.095, 0.055, 8, 20, Math.PI * 0.387),
            MAT.metalSilver
        );
        jambArc.position.set(0, 5.2, jz);
        jambArc.rotation.z = Math.PI * 0.756;
        cargoHold.add(jambArc);
    });
    const upperHeaderTrim = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.10, 4.80), MAT.metalDark);
    upperHeaderTrim.position.set(-2.22, 7.33, 8.0);
    cargoHold.add(upperHeaderTrim);

    // D. PINTU KARGO MELENGKUNG ASLI BOEING 777F (CONTOURED MAIN DECK CARGO DOOR - TUTUP RAPAT MENYATU DENGAN BODI!)
    // Engsel di bahu atas kiri silinder: X = -2.23, Y = 7.35, Z = 8.0
    const doorHingeGroup = new THREE.Group();
    doorHingeGroup.position.set(-2.23, 7.35, 8.0);

    // Kulit luar pintu melengkung persis radius 3.105m (theta 1.256*PI .. 1.643*PI)
    const doorOuterGeo = new THREE.CylinderGeometry(3.105, 3.105, 4.76, 28, 1, true, Math.PI * 1.256, Math.PI * 0.387);
    doorOuterGeo.rotateX(Math.PI / 2);
    doorOuterGeo.translate(2.23, -2.15, 0);
    const hatchPanel = new THREE.Mesh(doorOuterGeo, holdShellMat);
    hatchPanel.castShadow = true;
    doorHingeGroup.add(hatchPanel);

    // Lapisan struktur dalam pintu warna perak aluminium (memberi ketebalan nyata saat dibuka ke atas)
    const doorInnerGeo = new THREE.CylinderGeometry(3.02, 3.02, 4.74, 24, 1, true, Math.PI * 1.256, Math.PI * 0.387);
    doorInnerGeo.rotateX(Math.PI / 2);
    doorInnerGeo.translate(2.23, -2.15, 0);
    const doorInner = new THREE.Mesh(doorInnerGeo, new THREE.MeshStandardMaterial({ color: 0xCBD5E1, roughness: 0.55, metalness: 0.35, side: THREE.DoubleSide }));
    doorHingeGroup.add(doorInner);

    // Livery Teal & Navy melengkung menyatu sempurna dengan garis fuselage saat pintu ditutup!
    const doorTealGeo = new THREE.CylinderGeometry(3.116, 3.116, 4.76, 24, 1, true, Math.PI * 1.522, Math.PI * 0.056);
    doorTealGeo.rotateX(Math.PI / 2);
    doorTealGeo.translate(2.23, -2.15, 0);
    doorHingeGroup.add(new THREE.Mesh(doorTealGeo, MAT.injourneyTeal));

    const doorNavyGeo = new THREE.CylinderGeometry(3.116, 3.116, 4.76, 24, 1, true, Math.PI * 1.584, Math.PI * 0.026);
    doorNavyGeo.rotateX(Math.PI / 2);
    doorNavyGeo.translate(2.23, -2.15, 0);
    doorHingeGroup.add(new THREE.Mesh(doorNavyGeo, MAT.planeNavy));

    // Garis peringatan & lampu beacon pintu di bibir bawah pintu (-0.56, -3.50 relative to hinge)
    const doorEdgeWarning = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.08, 4.74), new THREE.MeshStandardMaterial({ color: 0xEF4444 }));
    doorEdgeWarning.position.set(-0.54, -3.48, 0);
    const doorBeacon = new THREE.Mesh(new THREE.SphereGeometry(0.075, 10, 10), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    doorBeacon.position.set(-0.56, -3.49, 2.25);
    doorHingeGroup.add(doorEdgeWarning, doorBeacon);

    // Tertutup rapat (0 rad) saat standby/terbang; terbuka (-Math.PI * 0.42) hanya saat ada kargo masuk ke palka
    doorHingeGroup.rotation.z = 0;
    cargoHold.add(doorHingeGroup);
    planeCargoDoorHatch = doorHingeGroup;

    // E. 2 AKTUATOR HIDROLIK PENGGERAK PINTU (TERPASANG RAPI DI ENGSEL ATAS KUSEN)
    [-2.15, 2.15].forEach(az => {
        const hydRod = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.055, 1.35, 10), MAT.metalSilver);
        hydRod.position.set(-2.35, 7.10, 8.0 + az);
        hydRod.rotation.z = -Math.PI * 0.25;
        cargoHold.add(hydRod);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 5. SAYAP SWEPT-WING AERODINAMIS BOEING 777F + RAKED WINGTIPS SEJATI
    // ─────────────────────────────────────────────────────────────────────────
    let strobeWingL = null;
    let strobeWingR = null;

    function createSmoothAirfoilWing(isLeft) {
        const wingGroup = new THREE.Group();
        const side = isLeft ? -1 : 1;

        // 15 stasiun rentang: stasiun 0..11 sayap utama (X=2.85..26.0m), 12..15 raked wingtip khas Boeing 777F (X=26.0..30.2m)
        const TOTAL_STATIONS = 15;
        const positions = [];
        const indices = [];
        const slatPos = [];
        const slatInd = [];

        const pts = [
            { s: 0.00, yf:  0.00 }, // 0: Leading Edge
            { s: 0.06, yf:  0.34 }, // 1: Upper LE
            { s: 0.26, yf:  0.54 }, // 2: Upper Crest
            { s: 0.62, yf:  0.32 }, // 3: Upper Aft
            { s: 1.00, yf: -0.02 }, // 4: Trailing Edge
            { s: 0.62, yf: -0.26 }, // 5: Lower Aft
            { s: 0.26, yf: -0.44 }, // 6: Lower Crest
            { s: 0.06, yf: -0.30 }  // 7: Lower LE
        ];

        function getWingStation(i) {
            if (i <= 11) {
                const t = i / 11;
                const xAbs = 2.85 + t * 23.15;
                const z_le = 12.2 + t * 11.8;
                const chord = 9.4 * (1.0 - 0.69 * t);
                const y_c = 4.18 + t * 1.75 + Math.pow(t, 2.2) * 0.45;
                const th = 0.82 * (1.0 - 0.68 * t);
                return { x: side * xAbs, z_le, chord, y_c, th };
            }
            const r = (i - 11) / 4; // Raked wingtip 777F tersapu ke belakang & menekuk lembut ke atas
            const xAbs = 26.0 + r * 4.2;
            const z_le = 24.0 + r * 5.6;
            const chord = 2.91 * (1.0 - 0.80 * r);
            const y_c = 6.38 + r * 0.72;
            const th = 0.26 * (1.0 - 0.72 * r);
            return { x: side * xAbs, z_le, chord, y_c, th };
        }

        for (let i = 0; i <= TOTAL_STATIONS; i++) {
            const st = getWingStation(i);
            for (let k = 0; k < 8; k++) {
                positions.push(st.x, st.y_c + st.th * pts[k].yf, st.z_le + st.chord * pts[k].s);
            }
            slatPos.push(
                st.x, st.y_c + st.th * pts[7].yf - 0.006, st.z_le + st.chord * pts[7].s,
                st.x, st.y_c, st.z_le - 0.03,
                st.x, st.y_c + st.th * pts[1].yf + 0.006, st.z_le + st.chord * pts[1].s
            );

            if (i > 0) {
                const cOff = i * 8;
                const pOff = (i - 1) * 8;
                for (let k = 0; k < 8; k++) {
                    const nextK = (k + 1) % 8;
                    if (!isLeft) {
                        indices.push(pOff + k, pOff + nextK, cOff + nextK);
                        indices.push(pOff + k, cOff + nextK, cOff + k);
                    } else {
                        indices.push(pOff + k, cOff + nextK, pOff + nextK);
                        indices.push(pOff + k, cOff + k, cOff + nextK);
                    }
                }
                const cS = i * 3;
                const pS = (i - 1) * 3;
                for (let k = 0; k < 2; k++) {
                    if (!isLeft) {
                        slatInd.push(pS + k, cS + k, cS + k + 1);
                        slatInd.push(pS + k, cS + k + 1, pS + k + 1);
                    } else {
                        slatInd.push(pS + k, cS + k + 1, cS + k);
                        slatInd.push(pS + k, pS + k + 1, cS + k + 1);
                    }
                }
            }
        }

        const tipOff = TOTAL_STATIONS * 8;
        for (let k = 1; k < 7; k++) {
            if (!isLeft) indices.push(tipOff, tipOff + k, tipOff + k + 1);
            else indices.push(tipOff, tipOff + k + 1, tipOff + k);
        }

        const wingGeo = new THREE.BufferGeometry();
        wingGeo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        wingGeo.setIndex(indices);
        wingGeo.computeVertexNormals();

        const wingMesh = new THREE.Mesh(wingGeo, MAT.planeWhite);
        wingMesh.castShadow = true;
        wingMesh.receiveShadow = true;
        wingGroup.add(wingMesh);

        const slatGeo = new THREE.BufferGeometry();
        slatGeo.setAttribute('position', new THREE.Float32BufferAttribute(slatPos, 3));
        slatGeo.setIndex(slatInd);
        slatGeo.computeVertexNormals();
        wingGroup.add(new THREE.Mesh(slatGeo, MAT.chromeIntake));

        // 4 Flap Track Fairings ("Canoe" Pods Aerodinamis Proporsional di Bawah Sayap Utama)
        [0.24, 0.48, 0.72, 0.90].forEach(ft => {
            const fx = side * (2.85 + ft * 23.15);
            const zLeAt = 12.2 + ft * 11.8;
            const chordAt = 9.4 * (1.0 - 0.69 * ft);
            const fy = (4.18 + ft * 1.75 + Math.pow(ft, 2.2) * 0.45) - 0.30;
            const fz = zLeAt + chordAt * 0.80;

            const canoeGroup = new THREE.Group();
            canoeGroup.position.set(fx, fy, fz);
            const cBody = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.12, 2.1, 14), MAT.planeWhite);
            cBody.rotateX(Math.PI / 2);
            const cSpike = new THREE.Mesh(new THREE.ConeGeometry(0.12, 0.65, 14), MAT.metalSilver);
            cSpike.rotateX(Math.PI / 2);
            cSpike.position.z = 1.38;
            canoeGroup.add(cBody, cSpike);
            wingGroup.add(canoeGroup);
        });

        // Lampu Navigasi di Raked Wingtip (Kiri = Merah, Kanan = Hijau) & Strobe Putih
        const tipSt = getWingStation(TOTAL_STATIONS);
        const navCol = isLeft ? 0xEF4444 : 0x10B981;
        const navLight = new THREE.Mesh(new THREE.SphereGeometry(0.16, 10, 10), new THREE.MeshBasicMaterial({ color: navCol }));
        navLight.position.set(tipSt.x, tipSt.y_c, tipSt.z_le + 0.15);
        const strobeLight = new THREE.Mesh(new THREE.SphereGeometry(0.14, 8, 8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        strobeLight.position.set(tipSt.x, tipSt.y_c + 0.05, tipSt.z_le + tipSt.chord);
        wingGroup.add(navLight, strobeLight);

        if (isLeft) {
            strobeWingL = strobeLight;
        } else {
            strobeWingR = strobeLight;
        }

        return wingGroup;
    }

    plane.add(createSmoothAirfoilWing(true));
    plane.add(createSmoothAirfoilWing(false));

    // ─────────────────────────────────────────────────────────────────────────
    // 6. MESIN JET TURBOFAN GE90-110B AERODINAMIS + PYLON TERSEMBUNYI RAPI DI BAWAH SAYAP
    // ─────────────────────────────────────────────────────────────────────────
    function createHighBypassEngine(isLeft) {
        const eng = new THREE.Group();
        const side = isLeft ? -1 : 1;
        eng.position.set(side * 9.8, 2.55, 14.8);

        // Pylon Aerodinamis Tersapu Halus STRICTLY di Bawah Permukaan Sayap (tidak pernah menembus ke atas sayap!)
        const pShape = new THREE.Shape();
        pShape.moveTo(-0.85, 1.40);
        pShape.lineTo(1.25, 1.92);
        pShape.lineTo(2.15, 2.02);
        pShape.lineTo(4.35, 1.92);
        pShape.lineTo(4.85, 1.32);
        pShape.lineTo(2.15, 1.15);
        pShape.closePath();
        const pylonGeo = new THREE.ExtrudeGeometry(pShape, {
            depth: 0.40,
            bevelEnabled: true,
            bevelThickness: 0.08,
            bevelSize: 0.06,
            bevelSegments: 2
        });
        pylonGeo.translate(0, 0, -0.20);
        pylonGeo.rotateY(-Math.PI / 2); // X shape -> +Z, Y shape -> +Y, depth along X!
        const pylon = new THREE.Mesh(pylonGeo, MAT.metalSilver);
        eng.add(pylon);

        // Cowling Nacelle Melengkung Alami (LatheGeometry halus khas GE90)
        const cowlPts = [
            new THREE.Vector2(1.46, -2.55),
            new THREE.Vector2(1.52, -3.12),
            new THREE.Vector2(1.62, -3.28),
            new THREE.Vector2(1.72, -3.05),
            new THREE.Vector2(1.76, -1.65),
            new THREE.Vector2(1.75, -0.15),
            new THREE.Vector2(1.68,  1.35),
            new THREE.Vector2(1.48,  2.40),
            new THREE.Vector2(1.34,  2.72)
        ];
        const nacelleGeo = new THREE.LatheGeometry(cowlPts, 40);
        nacelleGeo.rotateX(Math.PI / 2);
        const nacelle = new THREE.Mesh(nacelleGeo, MAT.planeWhite);
        nacelle.castShadow = true;
        eng.add(nacelle);

        // Bibir Saluran Masuk Logam Mengkilap (Chrome Inlet Lip)
        const inletLip = new THREE.Mesh(new THREE.TorusGeometry(1.62, 0.13, 18, 40), MAT.chromeIntake);
        inletLip.position.set(0, 0, -3.22);
        eng.add(inletLip);

        // Terowongan Intake Gelap Bagian Dalam
        const duct = new THREE.Mesh(new THREE.CylinderGeometry(1.52, 1.48, 1.8, 32), MAT.engineCore);
        duct.rotateX(Math.PI / 2);
        duct.position.set(0, 0, -2.25);
        eng.add(duct);

        // Rotor Kipas 3D GE90 & Spinner Spiral
        const fanDisk = new THREE.Group();
        fanDisk.position.set(0, 0, -2.15);

        const spinner = new THREE.Mesh(new THREE.ConeGeometry(0.46, 1.15, 20), MAT.engineCore);
        spinner.rotateX(-Math.PI / 2);
        fanDisk.add(spinner);

        const spiralRing = new THREE.Mesh(new THREE.TorusGeometry(0.22, 0.025, 8, 16), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        spiralRing.position.set(0, 0, -0.4);
        fanDisk.add(spiralRing);

        const bladeGeo = new THREE.BoxGeometry(0.13, 0.92, 0.04);
        for (let b = 0; b < 20; b++) {
            const angle = (b / 20) * Math.PI * 2;
            const blade = new THREE.Mesh(bladeGeo, MAT.metalSilver);
            blade.position.set(Math.cos(angle) * 0.92, Math.sin(angle) * 0.92, -0.25);
            blade.rotation.z = angle + 0.48;
            fanDisk.add(blade);
        }
        eng.add(fanDisk);
        planeFanBlades.push(fanDisk);

        // Nozzle Exhaust Inti & Cone Ekor Mesin
        const exhaustCore = new THREE.Mesh(new THREE.CylinderGeometry(0.95, 1.18, 1.5, 32), MAT.engineCore);
        exhaustCore.rotateX(Math.PI / 2);
        exhaustCore.position.set(0, 0, 3.15);
        eng.add(exhaustCore);

        const exhaustSpike = new THREE.Mesh(new THREE.ConeGeometry(0.42, 1.5, 20), MAT.metalSilver);
        exhaustSpike.rotateX(Math.PI / 2);
        exhaustSpike.position.set(0, 0, 4.35);
        eng.add(exhaustSpike);

        return eng;
    }

    plane.add(createHighBypassEngine(true));
    plane.add(createHighBypassEngine(false));

    // ─────────────────────────────────────────────────────────────────────────
    // 7. EKOR PESAWAT AERODINAMIS (AERODYNAMIC EMPENNAGE: LOFTED 777F FIN & TAILPLANES)
    // ─────────────────────────────────────────────────────────────────────────
    const empennage = new THREE.Group();

    // A. VERTICAL STABILIZER DENGAN GEOMETRI LOFTED AERODINAMIS & PROYEKSI UV ORTOGONAL PRESISI
    function createLoftedVerticalFin() {
        const K = 16;
        const positions = [];
        const uvs = [];
        const indices = [];

        for (let i = 0; i <= K; i++) {
            const t = i / K;
            const y = 7.40 + t * 9.80; // 7.40m di spine fuselage sampai 17.20m di puncak ekor

            // Leading Edge Z: S-curve dorsal fillet di pangkal (t < 0.25), lalu sweepback 41.5 derajat
            let z_le;
            if (t < 0.25) {
                const u = t / 0.25;
                z_le = 28.5 + 5.0 * (1.0 - Math.cos(u * Math.PI * 0.5));
            } else {
                z_le = 33.5 + ((t - 0.25) / 0.75) * 7.0; // Puncak LE di Z = 40.5
            }

            // Trailing Edge Z: Rudder menyatu presisi tepat di Z = 44.5 (awal APU cone) tanpa bilah melayang
            const z_te = 44.5 - t * 0.90; // Pangkal TE di Z = 44.5, puncak TE di Z = 43.6
            const chord = Math.max(1.8, z_te - z_le);

            // Ketebalan Profil Aerofoil Symmetrical NACA (Mengecil aerodinamis ke arah puncak)
            const th = 0.48 * (1.0 - 0.55 * t);

            // 10 Titik Profil Aerofoil Keliling pada Ketinggian y
            const pts = [
                { s: 0.00, xf: 0.00, side: 1 },  // 0: Leading Edge
                { s: 0.12, xf: 0.38, side: 1 },  // 1: Stbd Front
                { s: 0.32, xf: 0.50, side: 1 },  // 2: Stbd Max Thickness
                { s: 0.65, xf: 0.30, side: 1 },  // 3: Stbd Rudder Hinge
                { s: 0.90, xf: 0.12, side: 1 },  // 4: Stbd Rear
                { s: 1.00, xf: 0.00, side: 1 },  // 5: Trailing Edge
                { s: 0.90, xf: 0.12, side: -1 }, // 6: Port Rear
                { s: 0.65, xf: 0.30, side: -1 }, // 7: Port Rudder Hinge
                { s: 0.32, xf: 0.50, side: -1 }, // 8: Port Max Thickness
                { s: 0.12, xf: 0.38, side: -1 }  // 9: Port Front
            ];

            for (let k = 0; k < 10; k++) {
                const px = pts[k].side * th * pts[k].xf;
                const pz = z_le + chord * pts[k].s;
                positions.push(px, y, pz);

                // Proyeksi UV Ortogonal Bebas Distorsi (World-Space UV Mapping)
                const u_uv = (pz - 28.5) / 16.0;
                const v_uv = (y - 7.4) / 9.8;
                uvs.push(u_uv, v_uv);
            }

            if (i > 0) {
                const cOff = i * 10;
                const pOff = (i - 1) * 10;
                for (let k = 0; k < 10; k++) {
                    const kNext = (k + 1) % 10;
                    indices.push(pOff + k, cOff + k, cOff + kNext);
                    indices.push(pOff + k, cOff + kNext, pOff + kNext);
                }
            }
        }

        // Penutup Puncak Fin (Top Tip Cap)
        const topOff = K * 10;
        for (let k = 1; k < 9; k++) {
            indices.push(topOff, topOff + k, topOff + k + 1);
        }

        // Penutup Dasar Fin (Bottom Root Cap)
        for (let k = 1; k < 9; k++) {
            indices.push(0, k + 1, k);
        }

        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        geo.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
        geo.setIndex(indices);
        geo.computeVertexNormals();

        const finMesh = new THREE.Mesh(geo, MAT.planeTailFin);
        finMesh.castShadow = true;
        finMesh.receiveShadow = true;
        return finMesh;
    }

    const verticalFin = createLoftedVerticalFin();
    empennage.add(verticalFin);

    // B. ELEMEN AVIONIK & STROBE PUNCAK FIN
    // Fairing Kubah Komunikasi Satelit (SatCom VHF Antenna Dome) di Puncak Fin
    const satcomDome = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.16, 2.4, 16), MAT.planeWhite);
    satcomDome.rotateX(Math.PI / 2);
    satcomDome.position.set(0, 17.22, 42.1);
    empennage.add(satcomDome);

    // Lampu Strobo Putih Ekor Berkedip
    const finStrobe = new THREE.Mesh(new THREE.SphereGeometry(0.14, 12, 12), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    finStrobe.position.set(0, 17.25, 43.5);
    empennage.add(finStrobe);
    if (typeof planeAviationLights !== 'undefined' && planeAviationLights) {
        planeAviationLights.strobeTail = finStrobe;
    }

    plane.add(empennage);

    // C. HORIZONTAL STABILIZERS AIRFOIL WATERTIGHT DENGAN INTEGRATED CHROME LEADING EDGE
    function createLoftedHorizontalStabilizer(isLeft) {
        const stabGroup = new THREE.Group();
        const side = isLeft ? -1 : 1;
        const N = 12;

        const wingPos = [];
        const wingInd = [];
        const slatPos = [];
        const slatInd = [];

        for (let i = 0; i <= N; i++) {
            const t = i / N;
            const x = side * (1.80 + t * 8.40); // 1.80m (dari dalam bodi) ke 10.20m (ujung tip)
            const y = 5.90 + t * 1.05;          // Dihedral upsweep +7 derajat
            const z_le = 36.5 + t * 5.45;       // Sweepback 32.5 derajat
            const chord = 5.00 - t * 3.35;      // Root chord 5.0m, Tip chord 1.65m
            const z_te = z_le + chord;
            const th = 0.38 * (1.0 - 0.60 * t); // Ketebalan aerofoil 38cm ke 15cm

            // 8 Titik Keliling Profil Aerofoil Symmetrical NACA
            // 0: LE, 1: Upper 15%, 2: Upper 35%, 3: Upper 72%, 4: TE, 5: Lower 72%, 6: Lower 35%, 7: Lower 15%
            const pts = [
                { z: z_le,                 yf: 0.00 },  // 0: LE
                { z: z_le + chord * 0.15,  yf: 0.38 },  // 1: Slat Upper Seam
                { z: z_le + chord * 0.35,  yf: 0.50 },  // 2: Upper Crest
                { z: z_le + chord * 0.72,  yf: 0.22 },  // 3: Elevator Hinge
                { z: z_te,                 yf: 0.00 },  // 4: TE
                { z: z_le + chord * 0.72,  yf: -0.22 }, // 5: Lower Elevator Hinge
                { z: z_le + chord * 0.35,  yf: -0.50 }, // 6: Lower Crest
                { z: z_le + chord * 0.15,  yf: -0.38 }  // 7: Slat Lower Seam
            ];

            // A. Titik untuk Badan Sayap Komposit Putih (Points 1, 2, 3, 4, 5, 6, 7)
            for (let k = 1; k <= 7; k++) {
                wingPos.push(x, y + th * pts[k].yf, pts[k].z);
            }

            // B. Titik untuk Bilah Anti-Ice Logam Krom Mengkilap (Points 7, 0, 1)
            slatPos.push(
                x, y + th * pts[7].yf, pts[7].z,
                x, y,                 pts[0].z - 0.015,
                x, y + th * pts[1].yf, pts[1].z
            );

            if (i > 0) {
                // Quads untuk Badan Sayap (6 segmen perimeter keliling)
                const cW = i * 7;
                const pW = (i - 1) * 7;
                for (let k = 0; k < 6; k++) {
                    if (!isLeft) {
                        wingInd.push(pW + k, cW + k, cW + k + 1);
                        wingInd.push(pW + k, cW + k + 1, pW + k + 1);
                    } else {
                        wingInd.push(pW + k, cW + k + 1, cW + k);
                        wingInd.push(pW + k, pW + k + 1, cW + k + 1);
                    }
                }

                // Quads untuk Bilah Chrome Slat (2 segmen perimeter di hidung sayap)
                const cS = i * 3;
                const pS = (i - 1) * 3;
                for (let k = 0; k < 2; k++) {
                    if (!isLeft) {
                        slatInd.push(pS + k, cS + k, cS + k + 1);
                        slatInd.push(pS + k, cS + k + 1, pS + k + 1);
                    } else {
                        slatInd.push(pS + k, cS + k + 1, cS + k);
                        slatInd.push(pS + k, pS + k + 1, cS + k + 1);
                    }
                }
            }
        }

        // Penutup Ujung Tip Sayap (Tip Cap)
        const tipW = N * 7;
        for (let k = 1; k < 6; k++) {
            if (!isLeft) wingInd.push(tipW, tipW + k, tipW + k + 1);
            else wingInd.push(tipW, tipW + k + 1, tipW + k);
        }

        const geoWing = new THREE.BufferGeometry();
        geoWing.setAttribute('position', new THREE.Float32BufferAttribute(wingPos, 3));
        geoWing.setIndex(wingInd);
        geoWing.computeVertexNormals();
        const meshWing = new THREE.Mesh(geoWing, MAT.planeWhite);
        meshWing.castShadow = true;
        meshWing.receiveShadow = true;
        stabGroup.add(meshWing);

        const geoSlat = new THREE.BufferGeometry();
        geoSlat.setAttribute('position', new THREE.Float32BufferAttribute(slatPos, 3));
        geoSlat.setIndex(slatInd);
        geoSlat.computeVertexNormals();
        const meshSlat = new THREE.Mesh(geoSlat, MAT.chromeIntake);
        meshSlat.castShadow = true;
        stabGroup.add(meshSlat);

        // Lampu Posisi Navigasi Putih di Ujung Sayap Ekor
        const tipX = side * 10.20;
        const tipY = 5.90 + 1.05;
        const tipZ = 36.5 + 5.45 + 0.8;
        const tipLight = new THREE.Mesh(new THREE.SphereGeometry(0.12, 12, 12), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        tipLight.position.set(tipX, tipY, tipZ);
        stabGroup.add(tipLight);

        return stabGroup;
    }

    plane.add(createLoftedHorizontalStabilizer(true));
    plane.add(createLoftedHorizontalStabilizer(false));

    // ─────────────────────────────────────────────────────────────────────────
    // 8. RODA PENDARAT REALISTIS (AUTHENTIC 6-WHEEL TRIPLE-AXLE BOGIES & NOSE GEAR)
    // ─────────────────────────────────────────────────────────────────────────
    // Roda Depan (Nose Landing Gear - NLG): 2 Roda di Y = 0, Z = -6.4
    const nlg = new THREE.Group();
    nlg.position.set(0, 0, -6.4);

    const nlgStrut = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.14, 4.1, 16), MAT.metalSilver);
    nlgStrut.position.y = 2.05;
    nlg.add(nlgStrut);

    // Lampu Sorot Taxi & Takeoff Depan (Dual High-Intensity Lights)
    [-0.2, 0.2].forEach(tx => {
        const nLight = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.2, 0.15), new THREE.MeshBasicMaterial({ color: 0xFFFBEB }));
        nLight.position.set(tx, 1.8, -0.2);
        nlg.add(nLight);
    });

    const nlgAxle = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 1.2, 12), MAT.metalDark);
    nlgAxle.rotateZ(Math.PI / 2);
    nlgAxle.position.y = 0.55;
    nlg.add(nlgAxle);

    [-0.45, 0.45].forEach(nx => {
        const nTire = new THREE.Mesh(new THREE.CylinderGeometry(0.55, 0.55, 0.32, 24), MAT.truckTire);
        nTire.rotateZ(Math.PI / 2);
        nTire.position.set(nx, 0.55, 0);

        const nRim = new THREE.Mesh(new THREE.CylinderGeometry(0.36, 0.36, 0.34, 16), MAT.metalSilver);
        nRim.rotateZ(Math.PI / 2);
        nRim.position.set(nx, 0.55, 0);

        planeGearWheels.push({ mesh: nTire, radius: 0.55 }, { mesh: nRim, radius: 0.55 });
        nlg.add(nTire, nRim);
    });
    plane.add(nlg);

    // Roda Pendarat Utama (Main Landing Gear - MLG): TRIPLE-AXLE 6-WHEEL BOGIES!
    // Kiri & Kanan (Port & Starboard) di X = ±4.3m, Z = 18.5m
    [-4.3, 4.3].forEach(gearX => {
        const mlg = new THREE.Group();
        mlg.position.set(gearX, 0, 18.5);

        // Shock Strut Utama Besar
        const mStrut = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.22, 4.4, 16), MAT.metalDark);
        mStrut.position.y = 2.2;
        mlg.add(mStrut);

        // Bogie Beam 3-Axle Panjang
        const bogieBeam = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.28, 3.8), MAT.metalSilver);
        bogieBeam.position.y = 0.65;
        mlg.add(bogieBeam);

        // 3 Gandar Roda (Depan, Tengah, Belakang) x 2 Roda = 6 Roda per Sisi
        const AXLE_Z_OFFSETS = [-1.3, 0.0, 1.3];
        AXLE_Z_OFFSETS.forEach(az => {
            const axle = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 1.45, 12), MAT.metalDark);
            axle.rotateZ(Math.PI / 2);
            axle.position.set(0, 0.65, az);
            mlg.add(axle);

            [-0.62, 0.62].forEach(wx => {
                const mTire = new THREE.Mesh(new THREE.CylinderGeometry(0.65, 0.65, 0.38, 24), MAT.truckTire);
                mTire.rotateZ(Math.PI / 2);
                mTire.position.set(wx, 0.65, az);

                const mRim = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.42, 0.40, 16), MAT.metalSilver);
                mRim.rotateZ(Math.PI / 2);
                mRim.position.set(wx, 0.65, az);

                // Brake Assembly Disk
                const brake = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.32, 0.12, 12), MAT.engineCore);
                brake.rotateZ(Math.PI / 2);
                brake.position.set(wx * 0.7, 0.65, az);

                planeGearWheels.push({ mesh: mTire, radius: 0.65 }, { mesh: mRim, radius: 0.65 });
                mlg.add(mTire, mRim, brake);
            });
        });

        plane.add(mlg);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 9. LAMPU NAVIGASI & BEACON KEDIRGANTARAAN (AVIATION LIGHTS)
    // ─────────────────────────────────────────────────────────────────────────
    const bcnTop = new THREE.Mesh(new THREE.SphereGeometry(0.20, 12, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    bcnTop.position.set(0, 8.36, 8.0);
    const bcnBtm = new THREE.Mesh(new THREE.SphereGeometry(0.24, 12, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    bcnBtm.position.set(0, 2.2, 10.0);
    plane.add(bcnTop, bcnBtm);

    planeAviationLights = {
        strobeWingL: strobeWingL || new THREE.Mesh(new THREE.SphereGeometry(0.15, 8, 8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF })),
        strobeWingR: strobeWingR || new THREE.Mesh(new THREE.SphereGeometry(0.15, 8, 8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF })),
        bcnTop,
        bcnBtm
    };

    // ─────────────────────────────────────────────────────────────────────────
    // 10 & 11. MARKA KESELAMATAN APRON, SAFETY CONES & WHEEL CHOCKS (TETAP DI LANDASAN)
    // ─────────────────────────────────────────────────────────────────────────
    planeStandPropsGroup = new THREE.Group();
    planeStandPropsGroup.position.set(74, 0, 0);
    const CONE_COORDS = [
        [-9.8, 10.5], [9.8, 10.5],
        [-27.6, 24.5], [27.6, 24.5],
        [0, -11.8]
    ];
    CONE_COORDS.forEach(([cx, cz]) => {
        const cone = new THREE.Mesh(new THREE.ConeGeometry(0.24, 0.8, 14), new THREE.MeshStandardMaterial({ color: 0xF97316, roughness: 0.5 }));
        cone.position.set(cx, 0.4, cz);
        const coneStripe = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.18, 0.22, 14), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
        coneStripe.position.set(cx, 0.4, cz);
        planeStandPropsGroup.add(cone, coneStripe);
    });

    // Wheel Chocks Karet Ganjal Roda Nose Gear (Z = -6.4)
    [-0.55, 0.55].forEach(cwz => {
        const chock = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.16, 0.22), MAT.yellowSafety);
        chock.position.set(0, 0.08, -6.4 + cwz);
        planeStandPropsGroup.add(chock);
    });
    airsideGroup.add(planeStandPropsGroup);



    // Interaktivitas
    bindInteractive(fwdMainFuselage, 'loading');
    bindInteractive(doorZoneShell, 'loading');
    bindInteractive(aftMainFuselage, 'loading');
    bindInteractive(hatchPanel, 'loading');
    if (typeof seamlessNoseMesh !== 'undefined' && seamlessNoseMesh) {
        bindInteractive(seamlessNoseMesh, 'loading');
    }

    return plane;
}
airsideGroup.add(createDetailedCargoPlane());

// Label Melayang LOKASI 6: PEMUATAN PESAWAT (AIRSIDE)
const loadingLabel = makeLabelSprite("LOKASI 6", "PEMUATAN PESAWAT (AIRSIDE)", "#BAE9F4");
loadingLabel.position.set(66, 10.5, 8);
airsideGroup.add(loadingLabel);



// Garis Berhenti Roda Depan (Nose Wheel Stop Line di Z = -11.6)
const stopLine = new THREE.Mesh(new THREE.BoxGeometry(4.5, 0.02, 0.35), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
stopLine.position.set(74.0, 0.025, -11.6);
airsideGroup.add(stopLine);

// Kotak Zona Merah Batas Keselamatan Pesawat (Aircraft Safety Clearance Envelope)
const envelopePts = [
    new THREE.Vector3(45.0, 0.025, -12.8),
    new THREE.Vector3(103.0, 0.025, -12.8),
    new THREE.Vector3(103.0, 0.025, 48.0),
    new THREE.Vector3(45.0, 0.025, 48.0),
    new THREE.Vector3(45.0, 0.025, -12.8)
];
const envLine = new THREE.Line(new THREE.BufferGeometry().setFromPoints(envelopePts), new THREE.LineBasicMaterial({ color: 0xEF4444 }));
airsideGroup.add(envLine);

// Lampu Tepi Taxiway Apron Biru LED (Taxiway Edge Blue Lights)
[-15, 0, 15, 30, 45].forEach(lz => {
    [43.0, 105.0].forEach(lx => {
        const fixture = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.08, 0.3, 8), MAT.metalDark);
        fixture.position.set(lx, 0.15, lz);
        const lBulb = new THREE.Mesh(new THREE.SphereGeometry(0.08, 8, 8), new THREE.MeshBasicMaterial({ color: 0x38BDF8 }));
        lBulb.position.set(lx, 0.32, lz);
        airsideGroup.add(fixture, lBulb);
    });
});



airsideGroup.add(makeTarmacText("NOSE WHEEL STOP", 6.0, 2.0, "#EF4444"));
airsideGroup.children[airsideGroup.children.length - 1].position.set(74.0, 0.025, -12.4);

airsideGroup.add(makeTarmacText("INJOURNEY CARGO APRON", 10.0, 2.5, "#1E4E79"));
airsideGroup.children[airsideGroup.children.length - 1].position.set(74.0, 0.025, 6.0);

// Marka Cat Dermaga Truk (Landside Dock Markings)
dockGroup.add(makeTarmacText("BAY 1", 3.2, 1.8, "#BAE9F4"));
dockGroup.children[dockGroup.children.length - 1].position.set(-26.0, 0.03, -33.2);

dockGroup.add(makeTarmacText("BAY 2 - LIVE", 4.2, 1.8, "#10B981"));
dockGroup.children[dockGroup.children.length - 1].position.set(-5.0, 0.03, -33.2);

dockGroup.add(makeTarmacText("BAY 3", 3.2, 1.8, "#BAE9F4"));
dockGroup.children[dockGroup.children.length - 1].position.set(22.0, 0.03, -33.2);

// Mobil Penarik Kargo Apron & Gandengan ULD Dolly (Airport Cargo Tug & Dollies)
function createAirportCargoTug(x, z, rotY) {
    const tugGroup = new THREE.Group();
    tugGroup.position.set(x, 0, z);
    tugGroup.rotation.y = rotY;

    const allWheels = [];
    const tugCore = new THREE.Group();

    // Body Tug Tractor
    const tugBody = new THREE.Mesh(new THREE.BoxGeometry(1.8, 1.0, 3.0), MAT.yellowSafety);
    tugBody.position.set(0, 0.6, 0);
    const bumperF = new THREE.Mesh(new THREE.BoxGeometry(1.85, 0.35, 0.25), MAT.metalDark);
    bumperF.position.set(0, 0.35, -1.55);
    const bumperR = new THREE.Mesh(new THREE.BoxGeometry(1.85, 0.35, 0.25), MAT.metalDark);
    bumperR.position.set(0, 0.35, 1.55);

    // Cabin Open Frame
    const cabRoof = new THREE.Mesh(new THREE.BoxGeometry(1.5, 0.06, 1.5), MAT.metalDark);
    cabRoof.position.set(0, 1.95, 0.2);
    [-0.65, 0.65].forEach(cx => {
        [-0.55, 0.55].forEach(cz => {
            const pillar = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 0.95, 8), MAT.metalSilver);
            pillar.position.set(cx, 1.48, 0.2 + cz);
            tugCore.add(pillar);
        });
    });

    const seat = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.45, 0.5), MAT.metalDark);
    seat.position.set(0, 1.25, 0.1);

    // Pengemudi Tow Tug di Dalam Kabin
    const drvTorso = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.48, 0.26), new THREE.MeshStandardMaterial({ color: 0xFACC15 }));
    drvTorso.position.set(0, 1.48, 0.1);
    const drvHead = new THREE.Mesh(new THREE.SphereGeometry(0.13, 10, 10), new THREE.MeshStandardMaterial({ color: 0xD4A373 }));
    drvHead.position.set(0, 1.84, 0.1);
    tugCore.add(drvTorso, drvHead);

    // Lampu Peringatan Beacon Kuning Berputar di Atas Kabin
    const beaconMat = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.18, 12), beaconMat);
    beacon.position.set(0, 2.08, 0.2);

    // 4 Roda Karet Tug
    const wGeo = new THREE.CylinderGeometry(0.35, 0.35, 0.26, 16);
    wGeo.rotateZ(Math.PI / 2);
    [[-0.95, 0.35, -0.9], [0.95, 0.35, -0.9], [-0.95, 0.35, 0.9], [0.95, 0.35, 0.9]].forEach(([wx, wy, wz]) => {
        const w = new THREE.Mesh(wGeo, MAT.truckTire);
        w.position.set(wx, wy, wz);
        tugCore.add(w);
        allWheels.push({ mesh: w, radius: 0.35 });
    });

    tugCore.add(tugBody, bumperF, bumperR, cabRoof, seat, beacon);
    tugGroup.add(tugCore);

    // Gandengan Dolly 1 & 2 (Low-Bed ULD Dollies with AKE Containers)
    const carts = [];
    [4.6, 8.8].forEach((offsetZ, dIdx) => {
        const dolly = new THREE.Group();
        dolly.position.set(0, 0, offsetZ);

        const towBar = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.06, 1.6), MAT.metalDark);
        towBar.position.set(0, 0.22, -0.9);
        dolly.add(towBar);

        const bed = new THREE.Mesh(new THREE.BoxGeometry(2.3, 0.18, 2.2), MAT.conveyorRoller);
        bed.position.set(0, 0.26, 0.1);
        const rim = new THREE.Mesh(new THREE.BoxGeometry(2.35, 0.08, 2.25), MAT.yellowSafety);
        rim.position.set(0, 0.36, 0.1);
        dolly.add(bed, rim);

        // Roda Dolly Kecil
        const dwGeo = new THREE.CylinderGeometry(0.18, 0.18, 0.14, 12);
        dwGeo.rotateZ(Math.PI / 2);
        [[-1.1, 0.18, -0.6], [1.1, 0.18, -0.6], [-1.1, 0.18, 0.8], [1.1, 0.18, 0.8]].forEach(([wx, wy, wz]) => {
            const dw = new THREE.Mesh(dwGeo, MAT.truckTire);
            dw.position.set(wx, wy, wz);
            dolly.add(dw);
            allWheels.push({ mesh: dw, radius: 0.18 });
        });

        // Kontainer ULD AKE di Atas Dolly
        const uldBox = new THREE.Mesh(new THREE.BoxGeometry(1.9, 1.5, 1.8), MAT.uldAluminum);
        uldBox.position.set(0, 1.15, 0.1);
        const uldCurtain = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 1.3), (dIdx === 0) ? MAT.uldCanvasBlue : new THREE.MeshStandardMaterial({ color: 0x059669 }));
        uldCurtain.position.set(0, 1.15, 1.01);
        dolly.add(uldBox, uldCurtain);

        tugGroup.add(dolly);
        carts.push({ mesh: dolly, trailDist: offsetZ });
    });

    tugGroup.userData.anim = { tug: tugCore, carts, wheels: allWheels, head: drvHead };
    return tugGroup;
}
const airsideTugTrain = createAirportCargoTug(0, 0, 0);
airsideGroup.add(airsideTugTrain);
ambientVehicles.push({
    type: 'loopTrain',
    tug: airsideTugTrain.userData.anim.tug,
    carts: airsideTugTrain.userData.anim.carts,
    wheels: airsideTugTrain.userData.anim.wheels,
    head: airsideTugTrain.userData.anim.head,
    forwardSign: -1,
    loopSpec: { xMin: 44.5, xMax: 58.5, zMin: 32.0, zMax: 41.0, r: 4.0 },
    speed: 3.1,
    dist: 5.0
});

// ─────────────────────────────────────────────────────────────────────────────
// PERALATAN KESELAMATAN APRON SISI UDARA & MARSHALLER (AIRSIDE GSE & SAFETY)
// ─────────────────────────────────────────────────────────────────────────────
let apronMarshalGroup = null;
function createApronGroundSafetyEquipment() {
    const gseGroup = new THREE.Group();

    // 1. PETUGAS MARSHALLER LAPANGAN (3D FIGURE DENGAN ROMPI REFLEKTIF & TONGKAT MARSHALLING)
    const marshalGroup = new THREE.Group();
    marshalGroup.position.set(74.0, 0, -13.4);
    apronMarshalGroup = marshalGroup;

    const vestMat = new THREE.MeshStandardMaterial({ color: 0xFACC15, roughness: 0.3 });
    const pantsMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.7 });
    const skinMat = new THREE.MeshStandardMaterial({ color: 0xD4A373, roughness: 0.6 });

    // Kaki & Celana
    [-0.14, 0.14].forEach(lx => {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.85, 0.18), pantsMat);
        leg.position.set(lx, 0.425, 0);
        marshalGroup.add(leg);
    });

    // Tubuh & Rompi Keselamatan
    const torso = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.65, 0.28), vestMat);
    torso.position.set(0, 1.15, 0);
    const stripeR1 = new THREE.Mesh(new THREE.BoxGeometry(0.49, 0.06, 0.29), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    stripeR1.position.set(0, 1.15, 0);
    const stripeR2 = new THREE.Mesh(new THREE.BoxGeometry(0.49, 0.06, 0.29), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
    stripeR2.position.set(0, 0.95, 0);
    marshalGroup.add(torso, stripeR1, stripeR2);

    // Kepala & Helm Putih
    const head = new THREE.Mesh(new THREE.SphereGeometry(0.14, 12, 12), skinMat);
    head.position.set(0, 1.62, 0);
    const helmet = new THREE.Mesh(new THREE.SphereGeometry(0.16, 12, 12), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
    helmet.position.set(0, 1.68, 0);
    marshalGroup.add(head, helmet);

    // Lengan Berengsel Bahu Mengacungkan Tongkat Marshalling Oranye Terang
    const mArms = [];
    [-0.32, 0.32].forEach((ax) => {
        const armPiv = new THREE.Group();
        armPiv.position.set(ax, 1.42, 0);
        const arm = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.45, 0.12), vestMat);
        arm.position.set(0, -0.17, 0.20);
        arm.rotation.x = -0.7;

        const wand = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 0.55, 8), new THREE.MeshBasicMaterial({ color: 0xFF5500 }));
        wand.position.set(0, 0.06, 0.38);
        wand.rotation.x = -0.2;
        armPiv.add(arm, wand);
        marshalGroup.add(armPiv);
        mArms.push(armPiv);
    });
    ambientMarshalWands.push({ armL: mArms[0], armR: mArms[1], group: marshalGroup });
    gseGroup.add(marshalGroup);

    // 2. KERUCUT KESELAMATAN PENERBANGAN (AVIATION TRAFFIC SAFETY CONES)
    function createSafetyCone(cx, cz) {
        const cone = new THREE.Group();
        cone.position.set(cx, 0, cz);

        const base = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.04, 0.45), MAT.hazardBlack);
        base.position.y = 0.02;

        const body = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.75, 16), MAT.safetyOrange);
        body.position.y = 0.38;

        const collar = new THREE.Mesh(new THREE.CylinderGeometry(0.11, 0.14, 0.16, 16), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        collar.position.y = 0.42;

        cone.add(base, body, collar);
        return cone;
    }

    [
        [61.0, 1.0], [63.5, 7.0],
        [84.5, 1.0], [87.0, 7.0],
        [72.5, -12.0], [75.5, -12.0],
        [44.0, 16.0], [104.0, 16.0]
    ].forEach(([cx, cz]) => {
        gseGroup.add(createSafetyCone(cx, cz));
    });

    // 3. GANJAL RODA PESAWAT (RUBBER WHEEL CHOCKS)
    function createWheelChock(cx, cz) {
        const chock = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.22, 0.25), new THREE.MeshStandardMaterial({ color: 0xF59E0B, roughness: 0.6 }));
        chock.position.set(cx, 0.11, cz);
        return chock;
    }
    gseGroup.add(createWheelChock(60.5, 0.6));
    gseGroup.add(createWheelChock(60.5, 3.2));
    gseGroup.add(createWheelChock(67.5, 0.6));
    gseGroup.add(createWheelChock(67.5, 3.2));

    // 4. TIANG WINDSOCK BANDARA
    const windGroup = new THREE.Group();
    windGroup.position.set(86.0, 0, 38.0);
    const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.12, 10.0, 8), MAT.metalSilver);
    mast.position.y = 5.0;
    const beaconLight = new THREE.Mesh(new THREE.SphereGeometry(0.12, 8, 8), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    beaconLight.position.y = 10.15;
    const sock = new THREE.Mesh(new THREE.ConeGeometry(0.35, 2.2, 12, 1, true), MAT.safetyOrange);
    sock.rotation.z = Math.PI / 2;
    sock.position.set(1.1, 9.6, 0);
    windGroup.add(mast, beaconLight, sock);
    gseGroup.add(windGroup);

    return gseGroup;
}
airsideGroup.add(createApronGroundSafetyEquipment());

// ─────────────────────────────────────────────────────────────────────────────
// MOVING TRUCK MODEL (TRUK KONTENER DETAIL DENGAN HEADLIGHT & PINTU BUKA)
// ─────────────────────────────────────────────────────────────────────────────
// MULTI-TRUCK & MULTI-CARGO ACTOR FACTORIES (MEMUNGKINKAN TRUK A, B, C JALAN BERSAMAAN)
// ─────────────────────────────────────────────────────────────────────────────
const simSharedWheelGeo = new THREE.CylinderGeometry(0.5, 0.5, 0.35, 16);
simSharedWheelGeo.rotateZ(Math.PI / 2);
const simSharedAkeExtrude = (() => {
    const s = new THREE.Shape();
    s.moveTo(-0.95, 0.0);
    s.lineTo(0.55, 0.0);
    s.lineTo(0.95, 0.40);
    s.lineTo(0.95, 1.60);
    s.lineTo(-0.95, 1.60);
    s.closePath();
    return new THREE.ExtrudeGeometry(s, { steps: 1, depth: 1.50, bevelEnabled: true, bevelThickness: 0.02, bevelSize: 0.02 });
})();

function createDynamicTruckRig(plateText = 'B 9482 KXA', bayNum = 2, withSpotLights = false) {
    const grp = new THREE.Group();
    grp.rotation.y = 0;
    grp.position.set(-5.0, 0, -82.0);
    grp.visible = false;

    const cab = new THREE.Mesh(new THREE.BoxGeometry(3.0, 3.2, 3.4), MAT.truckCabBlue);
    cab.position.set(0, 2.0, 3.6);
    const wind = new THREE.Mesh(new THREE.BoxGeometry(2.7, 1.2, 0.1), MAT.cockpitGlass);
    wind.position.set(0, 2.6, 5.32);
    const spoiler = new THREE.Mesh(new THREE.BoxGeometry(2.9, 0.5, 2.0), MAT.truckCabBlue);
    spoiler.position.set(0, 3.7, 3.4);
    const bumper = new THREE.Mesh(new THREE.BoxGeometry(3.1, 0.5, 0.3), MAT.metalSilver);
    bumper.position.set(0, 0.5, 5.35);

    const hlMat = new THREE.MeshBasicMaterial({ color: 0xFEF08A });
    const hlL = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.3, 0.1), hlMat);
    hlL.position.set(-1.1, 0.8, 5.36);
    const hlR = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.3, 0.1), hlMat);
    hlR.position.set(1.1, 0.8, 5.36);

    let spotL = null, spotR = null, revSpot = null;
    if (withSpotLights) {
        spotL = new THREE.SpotLight(0xFEF08A, 3.0, 45, Math.PI / 5, 0.4);
        spotL.position.set(-1.1, 0.8, 5.4);
        spotL.target.position.set(-1.1, 0.0, 18.0);
        spotR = new THREE.SpotLight(0xFEF08A, 3.0, 45, Math.PI / 5, 0.4);
        spotR.position.set(1.1, 0.8, 5.4);
        spotR.target.position.set(1.1, 0.0, 18.0);
        grp.add(spotL, spotL.target, spotR, spotR.target);
    }

    const trailer = new THREE.Mesh(new THREE.BoxGeometry(3.2, 3.6, 8.0), new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.4 }));
    trailer.position.set(0, 2.3, -2.4);
    const stripe = new THREE.Mesh(new THREE.BoxGeometry(3.25, 0.6, 7.2), MAT.injourneyTeal);
    stripe.position.set(0, 2.3, -2.4);

    const doorL = new THREE.Group();
    doorL.position.set(-1.58, 2.3, -6.4);
    const leafL = new THREE.Mesh(new THREE.BoxGeometry(1.54, 3.4, 0.08), MAT.metalDark);
    leafL.position.set(0.77, 0, 0);
    doorL.add(leafL);

    const doorR = new THREE.Group();
    doorR.position.set(1.58, 2.3, -6.4);
    const leafR = new THREE.Mesh(new THREE.BoxGeometry(1.54, 3.4, 0.08), MAT.metalDark);
    leafR.position.set(-0.77, 0, 0);
    doorR.add(leafR);

    const brakeMat = new THREE.MeshBasicMaterial({ color: 0x991B1B });
    const revMat = new THREE.MeshBasicMaterial({ color: 0x334155 });
    if (withSpotLights) {
        revSpot = new THREE.SpotLight(0xFFFFFF, 0, 28, Math.PI / 4, 0.5);
        revSpot.position.set(0, 1.2, -6.5);
        revSpot.target.position.set(0, 0.0, -25.0);
        grp.add(revSpot, revSpot.target);
    }

    [-1.42, 1.42].forEach(tx => {
        const bLight = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.35, 0.06), brakeMat);
        bLight.position.set(tx, 0.7, -6.43);
        const rLight = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.25, 0.06), revMat);
        rLight.position.set(tx - Math.sign(tx) * 0.26, 0.7, -6.43);
        grp.add(bLight, rLight);
    });

    const wheels = [];
    const steerPivots = [];
    const wheelLocs = [
        [-1.6, 0.5, 3.6], [1.6, 0.5, 3.6],
        [-1.6, 0.5, -1.8], [1.6, 0.5, -1.8],
        [-1.6, 0.5, -4.2], [1.6, 0.5, -4.2]
    ];
    wheelLocs.forEach(([wx, wy, wz], idx) => {
        const wheel = new THREE.Mesh(simSharedWheelGeo, MAT.truckTire);
        if (idx < 2) {
            const pivot = new THREE.Group();
            pivot.position.set(wx, wy, wz);
            pivot.add(wheel);
            grp.add(pivot);
            steerPivots.push(pivot);
        } else {
            wheel.position.set(wx, wy, wz);
            grp.add(wheel);
        }
        wheels.push(wheel);
    });

    const bedPal = new THREE.Mesh(new THREE.BoxGeometry(1.8, 0.16, 1.8), MAT.palletWood);
    bedPal.position.set(0, 0.7, -2.4);
    const bedBox = new THREE.Mesh(new THREE.BoxGeometry(1.5, 1.1, 1.5), MAT.cardboardBox);
    bedBox.position.set(0, 1.33, -2.4);

    const truckTag = makeLabelSprite(plateText || 'TRUK', `DOCK-0${bayNum}`, '#1E4E79');
    truckTag.scale.set(4.0, 1.1, 1);
    truckTag.position.set(0, 5.2, 0.5);

    grp.add(cab, wind, spoiler, bumper, hlL, hlR, trailer, stripe, doorL, doorR, bedPal, bedBox, truckTag);
    scene.add(grp);

    return {
        group: grp,
        tDoorL: doorL,
        tDoorR: doorR,
        wheels,
        steerPivots,
        brakeMat,
        revMat,
        reverseSpot: revSpot,
        bedPal,
        bedBox,
        tagSprite: truckTag
    };
}

function createDynamicCargoRig(awbText = '126-DEMO', weightKg = 350, plateText = '') {
    const grp = new THREE.Group();
    grp.position.set(-5.0, 0.65, -39.75);
    grp.visible = false;

    const palWood = new THREE.Group();
    const pWood = new THREE.Mesh(new THREE.BoxGeometry(1.8, 0.16, 1.8), MAT.palletWood);
    pWood.position.y = 0.08;
    const boxMat = MAT.cardboardBox.clone();
    const boxMesh = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.9, 1.4), boxMat);
    boxMesh.position.y = 0.61;
    const tagMat = new THREE.MeshBasicMaterial({ color: 0x0CA1AF });
    const tagMesh = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.3), tagMat);
    tagMesh.position.set(0, 0.7, 0.71);
    palWood.add(pWood, boxMesh, tagMesh);

    const palUld = new THREE.Group();
    palUld.visible = false;
    const akeMesh = new THREE.Mesh(simSharedAkeExtrude, MAT.uldAluminum);
    akeMesh.position.set(0, 0.08, -0.75);
    const uldCurtain = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 1.45), MAT.uldCanvasBlue);
    uldCurtain.position.set(0, 0.85, 0.77);
    palUld.add(akeMesh, uldCurtain);

    grp.add(palWood, palUld);
    scene.add(grp);

    return {
        group: grp,
        palWoodGroup: palWood,
        palUldGroup: palUld,
        cBox1: boxMesh,
        cTag: tagMesh
    };
}

// Fallback single template rig (untuk mode jumpToProcessStep / fallback manual)
const templateTruckRig = createDynamicTruckRig(activeCargoData.truckPlate || 'B 9482 KXA', 2, true);
const truckGroup = templateTruckRig.group;
const tDoorL = templateTruckRig.tDoorL;
const tDoorR = templateTruckRig.tDoorR;
const truckBrakeLightMat = templateTruckRig.brakeMat;
const reverseLightMat = templateTruckRig.revMat;
const reverseSpot = templateTruckRig.reverseSpot;
const truckWheels = templateTruckRig.wheels;
const truckSteerPivots = templateTruckRig.steerPivots;
const truckBedPallet = templateTruckRig.bedPal;
const truckBedBox = templateTruckRig.bedBox;

const templateCargoRig = createDynamicCargoRig(activeCargoData.awb || '126-88492019', activeCargoData.weight || 350, activeCargoData.truckPlate || '');
const activeCargoGroup = templateCargoRig.group;
const palWoodGroup = templateCargoRig.palWoodGroup;
const palUldGroup = templateCargoRig.palUldGroup;
const cBox1 = templateCargoRig.cBox1;
const cTag = templateCargoRig.cTag;

// Sembunyikan truk statis placeholder di awal agar bay dermaga hanya diisi oleh truk yang benar-benar datang dari database
if (typeof parkedTrucksByBay !== 'undefined') {
    [1, 2, 3].forEach(idx => {
        if (parkedTrucksByBay[idx]) parkedTrucksByBay[idx].visible = false;
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// WAYPOINTS KOORDINAT PROSES
// ─────────────────────────────────────────────────────────────────────────────
const BAY_X_COORDS = { 1: -26.0, 2: -5.0, 3: 22.0, 4: 27.5 };
function parseDockNum(slot) {
    const m = String(slot || '').match(/([1-3])/);
    return m ? parseInt(m[1], 10) : 2;
}
let activeBayNum = parseDockNum(<?= json_encode(sanitizePlainText($_GET['bay'] ?? ($_GET['dock'] ?? ($initialCargo['dock_slot'] ?? 'DOCK-02')), 20), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
let activeBayX = BAY_X_COORDS[activeBayNum] ?? -5.0;

function setActiveDockBay(bayNum) {
    const b = [1, 2, 3].includes(Number(bayNum)) ? Number(bayNum) : 2;
    activeBayNum = b;
    activeBayX = BAY_X_COORDS[b];
    if (typeof activeCargoData === 'object' && activeCargoData) {
        activeCargoData.dockSlot = 'DOCK-0' + b;
    }

    if (typeof WAYPOINTS !== 'undefined') {
        WAYPOINTS.truckDock.set(activeBayX, 0, -42.15);
        WAYPOINTS.cargoInTrailer.set(activeBayX, 0.65, -39.75);
        WAYPOINTS.cargoUnload.set(activeBayX, 0.65, -33.5);
        if (typeof getActiveXrayX === 'function') {
            const xrX = getActiveXrayX(b);
            WAYPOINTS.cargoXrayIn.set(xrX, 0.65, -21.5);
            WAYPOINTS.cargoXrayOut.set(xrX, 0.65, -14.8);
        }
    }

    if (typeof updateAvsecGantryStatus === 'function') {
        updateAvsecGantryStatus(b);
    }

    if (typeof parkedTrucksByBay !== 'undefined') {
        [1, 2, 3].forEach(idx => {
            if (parkedTrucksByBay[idx]) parkedTrucksByBay[idx].visible = false;
        });
    }

    if (window._simBayDoors) {
        [1, 2, 3, 4].forEach(idx => {
            const d = window._simBayDoors[idx];
            if (!d) return;
            const hasActiveBayJob = (typeof bayTruckBusy !== 'undefined' && bayTruckBusy[idx] !== null) || (idx <= 3 && idx === b);
            if (d.openDrum) d.openDrum.visible = hasActiveBayJob;
            if (d.closedDoorGroup) d.closedDoorGroup.visible = !hasActiveBayJob;
        });
    }

    [1, 2, 3].forEach(idx => {
        const btn = document.getElementById('bay-btn-' + idx);
        if (!btn) return;
        btn.className = (idx === b)
            ? 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-sky-300/60 bg-[#1E4E79] text-white shadow transition-all cursor-pointer whitespace-nowrap flex-shrink-0'
            : 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-white/15 bg-white/10 text-white/80 hover:bg-white/20 transition-all cursor-pointer whitespace-nowrap flex-shrink-0';
    });
}

function selectSimDock(bayNum) {
    setActiveDockBay(bayNum);
    if (typeof focusJobInBay === 'function' && focusJobInBay(bayNum)) {
        setCameraView('dock');
        return;
    }
    const job = (typeof getFocusedJob === 'function') ? getFocusedJob() : null;
    if (!job && typeof startLiveSimulation === 'function') {
        addSimLog(`🚛 [PILIH TRUK] Mengaktifkan Bay ${bayNum} (DOCK-0${bayNum}) untuk simulasi.`);
        setCameraView('dock');
    } else {
        setCameraView('dock');
        addSimLog(`🚛 [FOKUS BAY ${bayNum}] Menampilkan area Dermaga DOCK-0${bayNum}.`);
    }
}

const WAYPOINTS = {
    truckStart: new THREE.Vector3(-5.0, 0, -82.0),
    truckDock:  new THREE.Vector3(-5.0, 0, -42.15),
    
    cargoInTrailer: new THREE.Vector3(-5.0, 0.65, -39.75),
    cargoUnload:    new THREE.Vector3(-5.0, 0.65, -33.5),
    cargoRfid:      new THREE.Vector3(-5.0, 0.65, -27.5),
    cargoXrayIn:    new THREE.Vector3(-5.0, 0.65, -21.5),
    cargoXrayOut:   new THREE.Vector3(-5.0, 0.65, -14.8),
    
    cargoQuarantineTable: new THREE.Vector3(24.5, 1.05, -12.0),
    cargoTurnCorner:    new THREE.Vector3(-5.0, 0.65, 8.0),
    cargoStorageCenter: new THREE.Vector3(0.0, 0.65, 8.0),
    cargoScalePlatform: new THREE.Vector3(35.0, 0.65, 8.0),
    cargoHighLoaderUp: new THREE.Vector3(63.0, 3.85, 8.0),
    cargoPlaneHold: new THREE.Vector3(74.0, 3.85, 8.0)
};

// ─────────────────────────────────────────────────────────────────────────────
// MESIN ANTREAN & MULTI-TRUK LIVE TERMINAL (TERINTEGRASI DB CURRENT_STAGE 1→7)
// ─────────────────────────────────────────────────────────────────────────────
let liveJobs = [];
let pendingDbQueue = [];
const bayTruckBusy = { 1: null, 2: null, 3: null, 4: null };
let focusedJobId = null;
let livePollingTimer = null;
let liveQueueFetching = false;
let liveQueueRefetchQueued = false;
let liveChannel = null;
const INITIAL_PRIORITY_CARGO_ID = <?= json_encode($selectedCargoId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const HAS_AUTOSTART_PARAM = (() => {
    try {
        return new URLSearchParams(window.location.search).get('autostart') === '1';
    } catch (e) {
        return false;
    }
})();
const HAS_RETURN_REPLAY_PARAM = (() => {
    try {
        return new URLSearchParams(window.location.search).get('return_replay') === '1';
    } catch (e) {
        return false;
    }
})();
<?php
$detectedLanIp = '';
foreach ((gethostbynamel(gethostname()) ?: []) as $candIp) {
    if (filter_var($candIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($candIp, '127.') !== 0) {
        $detectedLanIp = $candIp;
        break;
    }
}
$effectiveServerHost = sanitizePlainText($_SERVER['HTTP_HOST'] ?? 'localhost', 120);
$lanUrlHint = $detectedLanIp ? ("http://{$detectedLanIp}" . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\') . '/') : ("http://{$effectiveServerHost}/");
?>
const SERVER_LAN_HINT = <?= json_encode($lanUrlHint, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const SERVER_CURRENT_HOST = <?= json_encode($effectiveServerHost, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let lastDbPollCounts = { total: 0, pending: 0, loaded: 0, suspect: 0 };
let lastDbSyncTimeStr = '';
const INITIAL_SYNC_MODE = (() => {
    try {
        const m = new URLSearchParams(window.location.search).get('mode');
        return (m === 'autopilot') ? 'autopilot' : 'follow';
    } catch (e) {
        return 'follow';
    }
})();
let liveSyncMode = INITIAL_SYNC_MODE; // 'follow' = Digital Twin mengikuti klik Tahap 1→7; 'autopilot' = jalan otomatis penuh

function isJobFollowMode(job) {
    if (!job) return false;
    if (liveSyncMode !== 'follow') return false;
    if (job.replayOnly || !job.cargoId || job.cargoId === 'CRG-DEMO' || String(job.id).startsWith('QUICK-LOAD-')) {
        return false;
    }
    return true;
}

function getJobFollowCheckpoint(job) {
    const s = Number(job.dbStage || 1);
    const st = String(job.dbStatus || 'REGISTERED').toUpperCase();
    if (st === 'RETURNED_TO_TRUCK') {
        const retSrcLabel = s >= 5 ? `Retur Tahap ${s} → Truk (Bay 04)` : 'Retur Karantina → Truk (Bay 04)';
        return { maxPhase: 7, maxProgress: 1.0, holdLabel: retSrcLabel, holdBadge: 'RETUR BAY 4' };
    }
    if (st === 'SUSPECT') {
        return { maxPhase: 4, maxProgress: 1.0, holdLabel: 'Karantina 3B · Menunggu Rilis / Retur', holdBadge: 'KARANTINA 3B' };
    }
    if (st === 'LOADED') {
        return { maxPhase: 6, maxProgress: 1.0, holdLabel: 'Dimuat di Boeing 777F (LOADED)', holdBadge: 'LOADED' };
    }
    if (st === 'ALLOCATED') {
        return { maxPhase: 6, maxProgress: 0.68, holdLabel: 'Siap di Pintu 777F · Tunggu Tahap 7', holdBadge: 'TUNGGU THP 7' };
    }
    if (s >= 6 || st === 'WEIGHED') {
        return { maxPhase: 5, maxProgress: 0.99, holdLabel: 'Smart Scale 15T · Tunggu Tahap 6 (ULD)', holdBadge: 'TUNGGU THP 6' };
    }
    if (s >= 5 || st === 'CLEARED') {
        return { maxPhase: 4, maxProgress: 1.0, holdLabel: 'ULD Siap · Tunggu Tahap 5 (Timbang 15T)', holdBadge: 'TUNGGU THP 5' };
    }
    if (s >= 4 || st === 'SECURITY_CHECK') {
        return { maxPhase: 3, maxProgress: 0.50, holdLabel: 'Di Terowongan X-Ray · Tunggu Tahap 4 (AVSEC)', holdBadge: 'TUNGGU THP 4' };
    }
    if (s >= 3 || st === 'SCANNED') {
        return { maxPhase: 2, maxProgress: 1.0, holdLabel: 'RFID Terpindai · Tunggu Tahap 3 (CMS)', holdBadge: 'TUNGGU THP 3' };
    }
    if (s >= 2 || st === 'ARRIVED') {
        return { maxPhase: 2, maxProgress: 0.0, holdLabel: `Terparkir di ${job.dockSlot} · Tunggu Tahap 2 (RFID)`, holdBadge: 'TUNGGU THP 2' };
    }
    return { maxPhase: 1, maxProgress: 0.22, holdLabel: 'Siaga Gate TMS · Tunggu Tahap 1 (ANPR)', holdBadge: 'TUNGGU THP 1' };
}

function renderLiveSyncModeUi() {
    const bar = document.getElementById('live-sync-mode-bar');
    const title = document.getElementById('live-mode-title');
    const desc = document.getElementById('live-mode-desc');
    const btn = document.getElementById('btn-toggle-live-mode');
    const topBtn = document.getElementById('hud-top-mode-btn');

    const syncSuffix = lastDbSyncTimeStr
        ? ` · Sync DB ${lastDbSyncTimeStr} (${lastDbPollCounts.total ?? 0} kargo di ${SERVER_CURRENT_HOST})`
        : '';

    if (liveSyncMode === 'follow') {
        if (bar && title && desc && btn) {
            bar.className = 'rounded-xl px-2.5 py-1.5 bg-blue-950/80 border border-sky-400/45 flex items-center justify-between gap-2 shadow-sm';
            title.className = 'flex items-center gap-1.5 text-[9.5px] font-black text-blue-200 tracking-wide';
            title.innerHTML = '<i class="fa-solid fa-link text-emerald-400"></i><span>MODE: FOLLOW STAGE (LIVE)</span>';
            desc.textContent = 'Ikuti Tahap 1→7 DB' + syncSuffix;
            btn.className = 'px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20 text-[9px] font-extrabold text-amber-300 flex-shrink-0 cursor-pointer transition-all';
            btn.textContent = '⇄ Autopilot';
        }
        if (topBtn) {
            topBtn.className = 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-sky-400/40 bg-blue-950/90 text-sky-200 hover:bg-amber-500/25 hover:text-amber-200 transition-all cursor-pointer whitespace-nowrap';
            topBtn.textContent = '🔗 Follow Stage ⇄ Auto';
        }
    } else {
        if (bar && title && desc && btn) {
            bar.className = 'rounded-xl px-2.5 py-1.5 bg-amber-950/75 border border-amber-400/45 flex items-center justify-between gap-2 shadow-sm';
            title.className = 'flex items-center gap-1.5 text-[9.5px] font-black text-amber-200 tracking-wide';
            title.innerHTML = '<i class="fa-solid fa-robot text-amber-400"></i><span>MODE: AUTOPILOT (1→7)</span>';
            desc.textContent = 'Otomatis Tahap 1→7' + syncSuffix;
            btn.className = 'px-2 py-1 rounded-lg bg-blue-500/25 hover:bg-blue-500/40 border border-sky-400/40 text-[9px] font-extrabold text-blue-200 flex-shrink-0 cursor-pointer transition-all';
            btn.textContent = '⇄ Follow Stage';
        }
        if (topBtn) {
            topBtn.className = 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold border border-amber-400/50 bg-amber-950/90 text-amber-200 hover:bg-blue-500/30 hover:text-blue-100 transition-all cursor-pointer whitespace-nowrap';
            topBtn.textContent = '🤖 Autopilot ⇄ Follow';
        }
    }
}

function toggleLiveSyncMode() {
    liveSyncMode = (liveSyncMode === 'follow') ? 'autopilot' : 'follow';
    renderLiveSyncModeUi();
    if (liveSyncMode === 'autopilot') {
        liveJobs.forEach(j => { j.waitingForDbStage = null; });
        addSimLog('🤖 [MODE AUTOPILOT] Simulasi 3D beralih ke autopilot penuh (menjalankan Tahap 1→7 otomatis).');
        showMilestone('MODE AUTOPILOT AKTIF', 'Terminal 3D berjalan otomatis dari Tahap 1 hingga 7.');
    } else {
        addSimLog('🔗 [FOLLOW STAGE] Simulasi 3D mengikuti progres klik Tahap 1→7 di Simulasi secara real-time.');
        showMilestone('MODE FOLLOW STAGE AKTIF', 'Animasi 3D akan bergerak persis mengikuti Tahap 1→7 di database.');
    }
    renderLiveQueueHud();
    if (typeof refreshLiveQueueFromServer === 'function') refreshLiveQueueFromServer(true);
}

function getFocusedJob() {
    if (focusedJobId) {
        const found = liveJobs.find(j => j.id === focusedJobId);
        if (found) return found;
    }
    const active = liveJobs.find(j => !j.finished);
    if (active) {
        focusedJobId = active.id;
        return active;
    }
    return liveJobs[liveJobs.length - 1] || null;
}

function focusJobById(jobId) {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job) return false;
    focusedJobId = job.id;
    activeBayNum = job.bay;
    activeBayX = BAY_X_COORDS[job.bay] ?? -5.0;
    syncFocusedCargoData(job);
    renderLiveQueueHud();
    renderAgentPanelForJob(job);
    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
    return true;
}

function focusJobInBay(bayNum) {
    const b = Number(bayNum);
    const jId = bayTruckBusy[b];
    if (jId && focusJobById(jId)) return true;
    const inBayJob = liveJobs.find(j => j.bay === b && !j.finished);
    if (inBayJob) return focusJobById(inBayJob.id);
    return false;
}

function syncFocusedCargoData(job) {
    if (!job) return;
    activeCargoData.cargoId = job.cargoId || '';
    activeCargoData.name = job.name;
    activeCargoData.commodity = job.commodity;
    activeCargoData.qty = job.qty;
    activeCargoData.weight = job.weight;
    activeCargoData.maxWeight = job.maxWeight || 1588.0;
    activeCargoData.xrayResult = job.xrayResult;
    activeCargoData.truckPlate = job.truckPlate;
    activeCargoData.driver = job.driver;
    activeCargoData.dockSlot = job.dockSlot;
    activeCargoData.awb = job.awb;

    const elAwb = document.getElementById('hud-awb-code');
    if (elAwb) elAwb.textContent = `${job.flightNumber || 'GA-777F'} • ${job.awb}`;
    const elTitle = document.getElementById('hud-cargo-title');
    if (elTitle) elTitle.textContent = `${job.truckPlate} • ${job.name} (${job.weight} kg)`;

    const stageBadge = document.getElementById('hud-db-stage-badge');
    if (stageBadge) {
        const st = job.replayOnly ? 'REPLAY' : `DB: STAGE ${Math.min(7, job.dbStage)}/7`;
        stageBadge.textContent = `${st} · ${job.dbStatus}`;
        stageBadge.className = job.dbStatus === 'LOADED'
            ? 'px-1.5 py-0.2 rounded bg-emerald-500/25 text-emerald-300 border border-emerald-400/40 font-mono text-[8.5px] font-bold'
            : (job.dbStatus === 'RETURNED_TO_TRUCK'
                ? 'px-1.5 py-0.2 rounded bg-orange-500/25 text-orange-200 border border-orange-400/50 font-mono text-[8.5px] font-bold'
                : (job.dbStatus === 'SUSPECT' || job.overloadRejected || job.overloadHold
                    ? 'px-1.5 py-0.2 rounded bg-rose-500/25 text-rose-300 border border-rose-400/40 font-mono text-[8.5px] font-bold'
                    : 'px-1.5 py-0.2 rounded bg-sky-500/25 text-sky-300 border border-sky-400/40 font-mono text-[8.5px] font-bold'));
    }

    const tScale = document.getElementById('telemetry-scale');
    if (tScale) tScale.textContent = `${(job.actualWeightKg || job.weight).toFixed(1)} kg`;
    setXrayChoice(job.xrayResult === 'SUSPECT' ? 'SUSPECT' : 'CLEARED');
}

function dbStageToInitialSim(dbStage, status) {
    const s = Number(dbStage || 1);
    const st = String(status || '').toUpperCase();
    if (st === 'LOADED') return { phase: 1, progress: 0, truckState: 'APPROACH', replayOnly: true };
    if (st === 'SUSPECT') return { phase: 4, progress: 1, truckState: 'DEPARTED', replayOnly: false };
    if (st === 'ALLOCATED') return { phase: 6, progress: 0.68, truckState: 'DEPARTED', replayOnly: false };
    if (s <= 1) return { phase: 1, progress: 0, truckState: 'APPROACH', replayOnly: false };
    if (s === 2) return { phase: 2, progress: 0, truckState: 'DOCKED', replayOnly: false };
    if (s === 3) return { phase: 3, progress: 0, truckState: 'DEPARTED', replayOnly: false };
    if (s === 4) return { phase: 3, progress: 0.50, truckState: 'DEPARTED', replayOnly: false };
    if (s === 5) return { phase: 4, progress: 1.0, truckState: 'DEPARTED', replayOnly: false };
    return { phase: 5, progress: 0.99, truckState: 'DEPARTED', replayOnly: false };
}

function buildJobFromDbRow(row, forceReplay = false, opts = {}) {
    const rawSlotStr = String(row.dock_slot || 'PENDING_TMS').toUpperCase();
    const hasAssignedDock = /^DOCK-0[1-3]$/.test(rawSlotStr);
    const bay = parseDockNum(hasAssignedDock ? rawSlotStr : 'DOCK-02');
    const dbStage = Number(row.current_stage || 1);
    const isReturnReplay = Boolean(forceReplay && opts.returnReplay);
    const init = dbStageToInitialSim(dbStage, row.status);
    if (forceReplay) {
        init.phase = 1;
        init.progress = 0;
        init.truckState = 'APPROACH';
        init.replayOnly = true;
    }

    let preAlertXray = row.xray_result || '';
    let preSimWeight = row.actual_weight_kg ? Number(row.actual_weight_kg) : null;
    let rowVolCbm = row.volume_cbm ? Number(row.volume_cbm) : null;
    let rejectedAtStage = opts.rejectStage ? Number(opts.rejectStage) : (row.rejected_at_stage ? Number(row.rejected_at_stage) : null);
    let rejectionReason = row.rejection_reason || '';
    if (row.cargo_payload) {
        try {
            const dec = JSON.parse(row.cargo_payload);
            if (!preAlertXray && dec?.system_metadata?.pre_alert_xray_scenario) {
                preAlertXray = dec.system_metadata.pre_alert_xray_scenario;
            }
            if (!preSimWeight && dec?.system_metadata?.simulated_scale_weight_kg) {
                preSimWeight = Number(dec.system_metadata.simulated_scale_weight_kg);
            }
            if (!rowVolCbm && (dec?.system_metadata?.volume_cbm || dec?.cargo_identity?.volume_cbm)) {
                rowVolCbm = Number(dec?.system_metadata?.volume_cbm || dec?.cargo_identity?.volume_cbm);
            }
            if (!rejectedAtStage && dec?.system_metadata?.rejected_at_stage) {
                rejectedAtStage = Number(dec.system_metadata.rejected_at_stage);
            }
            if (!rejectionReason && dec?.system_metadata?.rejection_reason) {
                rejectionReason = String(dec.system_metadata.rejection_reason);
            }
        } catch (e) {}
    }

    const estVolCbm = rowVolCbm || +(Math.max(0.15, (Number(row.quantity || 1) * 0.012) + (Number(row.declared_weight_kg || 350) / 450))).toFixed(2);
    const initialPayNotif = row.payment_notification || null;
    const initIsHea = !!(row.is_hea || estVolCbm >= 0.90 || Number(row.declared_weight_kg || 0) >= 150);
    const isSusHold = (!forceReplay && row.status === 'SUSPECT');
    const isRetTruck = (!forceReplay && row.status === 'RETURNED_TO_TRUCK');
    const resolvedRejStage = rejectedAtStage || ((isRetTruck || isReturnReplay) ? dbStage : 4);
    const isRetFromAvsec = isRetTruck && resolvedRejStage <= 4;
    const resolvedXrayStr = isReturnReplay
        ? (resolvedRejStage <= 4 ? 'SUSPECT' : 'CLEARED')
        : ((isSusHold || isRetFromAvsec || String(preAlertXray).toUpperCase() === 'SUSPECT') ? 'SUSPECT' : 'CLEARED');

    return {
        id: row.id,
        cargoId: row.id,
        flightNumber: row.flight_number || 'GA-777F',
        awb: row.awb_number || '126-DEMO',
        name: row.description || 'Kargo Udara',
        commodity: row.commodity_type || 'GENERAL_CARGO',
        qty: Number(row.quantity || 1),
        weight: Number(row.declared_weight_kg || 350),
        maxWeight: 1588.0,
        actualWeightKg: preSimWeight,
        volumeCbm: estVolCbm,
        isHea: initIsHea,
        heavySurchargeIdr: Number(row.heavy_cargo_surcharge_idr || (initialPayNotif?.amount_idr || 0)),
        paymentNotification: initialPayNotif,
        _heaPaymentAlerted: false,
        xrayResult: resolvedXrayStr,
        truckPlate: row.truck_plate || 'B 9482 KXA',
        driver: row.driver_name || 'Pengemudi',
        bookingCode: row.booking_code || '',
        dockSlot: hasAssignedDock ? rawSlotStr : 'GATE TMS',
        bay,
        originalBay: bay,
        dbStage,
        dbStatus: row.status || 'REGISTERED',
        replayOnly: init.replayOnly,
        replayReturnFlow: isReturnReplay,
        replayRejectStage: resolvedRejStage,
        _replayStage6Triggered: false,
        _rawDbRow: row,
        phase: init.phase,
        progress: init.progress,
        truckState: init.truckState,
        departProgress: 0,
        finished: isSusHold || isRetTruck,
        quarantined: isSusHold,
        overloadRejected: isRetTruck && resolvedRejStage >= 5,
        overloadHold: false,
        _overloadHandled: isRetTruck && resolvedRejStage >= 5,
        returnSource: (resolvedRejStage >= 5 ? 'SCALE' : 'QUARANTINE'),
        returnOriginStage: resolvedRejStage,
        rejectionReason,
        returnStartPos: null,
        waitingForDbStage: null,
        returnStep: null,
        truckReturnProgress: 0,
        returnInProgress: false,
        returnedToTruck: isRetTruck,
        releasingFromQuarantine: false,
        stage1Synced: isReturnReplay ? true : (dbStage >= 2),
        stage2Synced: isReturnReplay ? true : (dbStage >= 3),
        stage3Synced: isReturnReplay ? true : (dbStage >= 4),
        stage4Started: isReturnReplay ? false : (dbStage >= 5),
        stage5Started: isReturnReplay ? false : (dbStage >= 6),
        stage6Started: isReturnReplay ? false : (dbStage >= 7),
        stage7Synced: isReturnReplay ? false : (row.status === 'LOADED'),
        avsecApplied: isReturnReplay ? true : (dbStage >= 5 || isSusHold || isRetTruck),
        loadmasterApplied: isReturnReplay ? true : (dbStage >= 6),
        _quarantineLogged3b: false,
        avsecAgentResult: row.agent || null,
        loadmasterResult: row.loadmaster_agent || null,
        avsecWaitStart: 0,
        scaleWaitStart: 0,
        _syncPromise: Promise.resolve(),
        _rfidBeeped: false,
        _divSoundPlayed: false,
        _gateOpenedLog: false,
        _reverseLog: false,
        _scaleFollowPassLogged: false,
        _loggedHoldKey: '',
        truckRig: null,
        cargoRig: null
    };
}

function attachRigsToJob(job) {
    const bayX = BAY_X_COORDS[job.bay] ?? -5.0;
    job.truckRig = createDynamicTruckRig(job.truckPlate, job.bay, false);
    job.cargoRig = createDynamicCargoRig(job.awb, job.weight, job.truckPlate);

    if (job.phase === 1) {
        job.truckRig.group.visible = true;
        job.truckRig.group.position.set(-5.5, 0, -118.0);
        job.truckRig.group.rotation.y = 0;
        job.cargoRig.group.visible = false;
    } else if (job.phase === 2) {
        job.truckRig.group.visible = true;
        job.truckRig.group.position.set(bayX, 0, -42.15);
        job.truckRig.group.rotation.y = Math.PI;
        const doorsOpen = (job.progress >= 0.05);
        job.truckRig.tDoorL.rotation.y = doorsOpen ? -Math.PI * 0.65 : 0;
        job.truckRig.tDoorR.rotation.y = doorsOpen ? Math.PI * 0.65 : 0;
        job.truckRig.bedPal.visible = !doorsOpen;
        job.truckRig.bedBox.visible = !doorsOpen;
        job.cargoRig.group.visible = doorsOpen;
        job.cargoRig.group.position.set(bayX, 0.65, -39.75);
    } else {
        job.truckRig.group.visible = (job.truckState === 'DEPARTING');
        if (job.truckState === 'DEPARTING') {
            job.truckRig.group.position.set(bayX, 0, -42.15);
            job.truckRig.group.rotation.y = Math.PI;
        }
        job.cargoRig.group.visible = true;
        if (job.phase === 3) {
            if (job.progress >= 0.48) {
                job.cargoRig.group.position.set(getActiveXrayX(job.bay), 0.65, -19.0);
            } else {
                job.cargoRig.group.position.set(-5.0, 0.65, -27.5);
            }
        } else if (job.phase === 4) {
            if (job.quarantined) {
                const holdIdx = liveJobs.filter(j => j.quarantined).length;
                const holdOffZ = ((holdIdx % 3) - 1) * 0.72;
                job.cargoRig.group.position.set(WAYPOINTS.cargoQuarantineTable.x, WAYPOINTS.cargoQuarantineTable.y, WAYPOINTS.cargoQuarantineTable.z + holdOffZ);
            } else if (job.progress >= 0.99) {
                job.cargoRig.group.position.set(0.0, 0.65, 8.0);
                job.cargoRig.palWoodGroup.visible = false;
                job.cargoRig.palUldGroup.visible = true;
            } else {
                job.cargoRig.group.position.set(getActiveXrayX(job.bay), 0.65, -14.8);
            }
        } else if (job.phase === 5) {
            const initX5 = (job.progress >= 0.95) ? 35.0 : THREE.MathUtils.lerp(0.0, 35.0, easeInOutQuad(Math.min(1.0, job.progress || 0)));
            job.cargoRig.group.position.set(initX5, 0.65, 8.0);
            job.cargoRig.palWoodGroup.visible = false;
            job.cargoRig.palUldGroup.visible = true;
        } else if (job.phase === 6) {
            const initY6 = (job.progress >= 0.65) ? 3.95 : 0.65;
            const initX6 = (job.progress >= 0.65) ? 63.0 : 35.0;
            job.cargoRig.group.position.set(initX6, initY6, 8.0);
            job.cargoRig.palWoodGroup.visible = false;
            job.cargoRig.palUldGroup.visible = true;
        } else {
            job.cargoRig.group.position.set(22.0, 0.65, 8.0);
            job.cargoRig.palWoodGroup.visible = false;
            job.cargoRig.palUldGroup.visible = true;
        }
    }

    if ((job.dbStage >= 4 || job.quarantined) && job.xrayResult === 'SUSPECT') {
        job.cargoRig.cBox1.material = MAT.cardboardBoxSuspect;
        job.cargoRig.cTag.material.color.setHex(0xEF4444);
    }
}

function disposeJobRigs(job) {
    if (job.truckRig && job.truckRig.group) {
        scene.remove(job.truckRig.group);
    }
    if (job.cargoRig && job.cargoRig.group) {
        scene.remove(job.cargoRig.group);
    }
}

function applyDbRowUpdateToJob(job, row) {
    if (!job || !row || job.replayOnly) return false;

    const oldStage = Number(job.dbStage || 1);
    const oldStatus = String(job.dbStatus || 'REGISTERED').toUpperCase();
    const newStage = Number(row.current_stage || oldStage);
    const newStatus = String(row.status || oldStatus).toUpperCase();
    let changed = false;

    if (row.booking_code) job.bookingCode = row.booking_code;
    if (row.actual_weight_kg != null && isFinite(Number(row.actual_weight_kg))) {
        job.actualWeightKg = Number(row.actual_weight_kg);
    }
    if (row.volume_cbm != null && isFinite(Number(row.volume_cbm))) {
        job.volumeCbm = Number(row.volume_cbm);
    }
    if (typeof row.is_hea === 'boolean') job.isHea = row.is_hea;
    if (row.heavy_cargo_surcharge_idr != null) {
        job.heavySurchargeIdr = Number(row.heavy_cargo_surcharge_idr);
    }
    if (row.payment_notification) {
        job.paymentNotification = row.payment_notification;
    }
    if (row.agent) {
        job.avsecAgentResult = row.agent;
    }
    if (row.loadmaster_agent) {
        job.loadmasterResult = row.loadmaster_agent;
    }

    const rawSlot = String(row.dock_slot || '').toUpperCase();
    if (/^DOCK-0[1-3]$/.test(rawSlot) && (job.dockSlot !== rawSlot || (newStage >= 2 && bayTruckBusy[parseDockNum(rawSlot)] !== job.id))) {
        const newBay = parseDockNum(rawSlot);
        if (job.phase <= 2) {
            if (job.bay !== newBay && bayTruckBusy[job.bay] === job.id) bayTruckBusy[job.bay] = null;
            if (bayTruckBusy[newBay] === null || bayTruckBusy[newBay] === job.id) {
                bayTruckBusy[newBay] = job.id;
            } else {
                const blocker = liveJobs.find(b => b.id === bayTruckBusy[newBay]);
                if (!blocker || blocker.waitingForDbStage === 1) {
                    bayTruckBusy[newBay] = job.id;
                }
            }
            job.bay = newBay;
        }
        job.dockSlot = rawSlot;
        changed = true;
    }

    const serverXray = String(row.xray_result || '').toUpperCase();
    if ((serverXray === 'SUSPECT' || newStatus === 'SUSPECT') && job.xrayResult !== 'SUSPECT') {
        job.xrayResult = 'SUSPECT';
        if (job.cargoRig) {
            job.cargoRig.cBox1.material = MAT.cardboardBoxSuspect;
            job.cargoRig.cTag.material.color.setHex(0xEF4444);
        }
        changed = true;
    } else if (serverXray === 'CLEARED' && newStatus === 'CLEARED' && job.xrayResult !== 'CLEARED') {
        job.xrayResult = 'CLEARED';
        if (job.cargoRig) {
            job.cargoRig.cBox1.material = MAT.cardboardBox;
            job.cargoRig.cTag.material.color.setHex(0x0CA1AF);
        }
        changed = true;
    }

    if (newStage !== oldStage || newStatus !== oldStatus) {
        changed = true;
        job.dbStage = newStage;
        job.dbStatus = newStatus;
        job.waitingForDbStage = null;
        job._loggedHoldKey = '';

        job.stage1Synced = job.stage1Synced || newStage >= 2;
        job.stage2Synced = job.stage2Synced || newStage >= 3;
        job.stage3Synced = job.stage3Synced || newStage >= 4;
        job.stage4Started = job.stage4Started || newStage >= 5 || newStatus === 'SUSPECT';
        job.stage5Started = job.stage5Started || newStage >= 6;
        job.stage6Started = job.stage6Started || newStage >= 7 || newStatus === 'ALLOCATED';
        job.stage7Synced = job.stage7Synced || newStatus === 'LOADED';
        job.avsecApplied = job.avsecApplied || newStage >= 5 || newStatus === 'SUSPECT' || newStatus === 'RETURNED_TO_TRUCK';
        job.loadmasterApplied = job.loadmasterApplied || newStage >= 6;

        // Transisi antar tahap untuk log real-time & efek visual
        if (oldStage < 2 && newStage >= 2) {
            if (typeof window._updateGateVmsBoard === 'function' && /^DOCK-0[1-3]$/.test(job.dockSlot)) {
                window._updateGateVmsBoard(job.truckPlate, job.dockSlot, job.bookingCode || 'TAS-VALID');
            }
            addSimLog(`🔗 [FOLLOW TAHAP 1] ${job.truckPlate} terverifikasi TMS → VMS LED arahkan ke ${job.dockSlot}!`);
            if (getFocusedJob()?.id === job.id) {
                showMilestone(`TAHAP 1: GATE ${job.truckPlate} → ${job.dockSlot}`, 'Truk melintasi ANPR & bergerak menuju dermaga.', 'fa-tv');
            }
        } else if (oldStage < 3 && newStage >= 3) {
            addSimLog(`🔗 [FOLLOW TAHAP 2] ${job.awb}: Scan AIDC/RFID aktif — membongkar kargo dari ${job.dockSlot}.`);
        } else if (newStatus === 'SUSPECT' && oldStatus !== 'SUSPECT') {
            addSimLog(`🚨 [FOLLOW TAHAP 4] ${job.awb}: AI AVSEC SUSPECT — diverter mengarahkan ke Karantina 3B!`, true);
        } else if (oldStatus === 'SUSPECT' && newStatus === 'CLEARED' && !job.releasingFromQuarantine) {
            job.quarantined = false;
            job.finished = false;
            job.releasingFromQuarantine = true;
            job.xrayResult = 'CLEARED';
            job.phase = 4;
            job.progress = 0;
            if (job.cargoRig) {
                job.cargoRig.cBox1.material = MAT.cardboardBox;
                job.cargoRig.cTag.material.color.setHex(0x0CA1AF);
            }
            addSimLog(`✅ [FOLLOW RILIS 3B] ${job.awb} dirilis menjadi CLEARED — keluar dari Karantina menuju ULD Build-Up!`);
        } else if (newStatus === 'RETURNED_TO_TRUCK' && !job.returnInProgress && !job.returnedToTruck) {
            const rejStageFromDb = Number(row.rejected_at_stage || newStage || (oldStage >= 5 ? oldStage : 4));
            const isScaleReturn = (rejStageFromDb >= 5 || job.phase >= 5 || job.overloadRejected || job.overloadHold);
            initiateCargoReturnToTruck(job, {
                originStage: rejStageFromDb,
                source: isScaleReturn ? 'SCALE' : 'QUARANTINE',
                rejectReason: row.rejection_reason || ''
            });
            addSimLog(`🚛 [FOLLOW RETUR TAHAP ${rejStageFromDb}] ${job.awb} ditolak (${isScaleReturn ? 'Overload Smart Scale/ULD' : 'AVSEC Karantina'}) — memobilisasi barang kembali ke truk Bay 04!`, true);
        } else if (oldStage < 5 && newStage >= 5 && oldStatus !== 'SUSPECT') {
            addSimLog(`🔗 [FOLLOW TAHAP 3–4] ${job.awb}: e-AWB matched & AI AVSEC CLEARED → Storage & Build-Up ULD!`);
        } else if (oldStage < 6 && newStage >= 6) {
            addSimLog(`🔗 [FOLLOW TAHAP 5] ${job.awb}: Mengalir ke Smart Scale 15T (${Number(job.actualWeightKg || job.weight).toFixed(1)} kg).`);
        } else if (oldStatus !== 'ALLOCATED' && newStatus === 'ALLOCATED') {
            addSimLog(`🔗 [FOLLOW TAHAP 6] ${job.awb}: ULD terkonsolidasi (${job.uldCode || 'AKE'}) → High-Loader naik ke Boeing 777F!`);
        } else if (oldStatus !== 'LOADED' && newStatus === 'LOADED') {
            addSimLog(`✈️ [FOLLOW TAHAP 7] ${job.awb}: Loadsheet terkirim! Memasukkan ULD ke palka Boeing 777F...`);
        }

        if (getFocusedJob()?.id === job.id) {
            syncFocusedCargoData(job);
            renderAgentPanelForJob(job);
        } else if (!job.finished && (newStage > oldStage || (newStatus !== oldStatus && newStatus !== 'REGISTERED'))) {
            // Otomatis alihkan fokus kamera & HUD ke truk yang tahapnya baru saja digerakkan di DB
            focusJobById(job.id);
        }
        renderLiveQueueHud();
        if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
    }

    return changed;
}

function queueDbStageSync(job, targetStage, extraBody = {}) {
    if (!job || !job.cargoId || job.cargoId === 'CRG-DEMO' || job.replayOnly) return Promise.resolve(null);
    if (isJobFollowMode(job)) return Promise.resolve(null);
    job._syncPromise = job._syncPromise.then(() => syncSingleStageHttp(job, targetStage, extraBody));
    return job._syncPromise;
}

async function syncSingleStageHttp(job, targetStage, extraBody = {}) {
    if (!job || job.replayOnly) return null;
    // Jangan kirim ulang tahap yang sudah terlewati di DB
    if (targetStage < 7 && job.dbStage > targetStage) return null;
    if (targetStage === 7 && job.dbStatus === 'LOADED') return null;

    try {
        const body = Object.assign({
            cargo_id: job.cargoId,
            stage: targetStage,
            action: 'advance'
        }, extraBody);
        if (targetStage === 3 && typeof body.skip_auto_avsec === 'undefined') {
            body.skip_auto_avsec = true;
        }

        const resp = await fetch('api/simulate.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        });
        const res = await resp.json();

        if (res.cargo) {
            job.dbStage = Number(res.cargo.current_stage || job.dbStage);
            job.dbStatus = res.cargo.status || job.dbStatus;
            if (res.cargo.actual_weight_kg) {
                job.actualWeightKg = Number(res.cargo.actual_weight_kg);
            }
            if (targetStage === 1 && res.cargo.dock_slot && /^DOCK-0[1-3]$/i.test(res.cargo.dock_slot)) {
                const newDock = res.cargo.dock_slot.toUpperCase();
                const newBay = parseDockNum(newDock);
                if (newBay !== job.bay) {
                    if (bayTruckBusy[job.bay] === job.id) bayTruckBusy[job.bay] = null;
                    bayTruckBusy[newBay] = job.id;
                    job.bay = newBay;
                }
                job.dockSlot = newDock;
                if (typeof setActiveDockBay === 'function' && getFocusedJob()?.id === job.id) {
                    setActiveDockBay(newBay);
                }
            }
        }

        if (targetStage === 1 && res.success) {
            const dInfo = res.driver_dispatch_instruction || {};
            const finalDock = dInfo.assigned_dock || res.tms_data?.dock_slot || job.dockSlot;
            const bkCode = dInfo.booking_code || res.tms_data?.booking_code || '';
            if (typeof window._updateGateVmsBoard === 'function') {
                window._updateGateVmsBoard(job.truckPlate, finalDock, bkCode);
            }
            addSimLog(`📺 [VMS GATE LED] ANPR/TAS Check-In ${job.truckPlate} → TMS mengarahkan supir ke ${finalDock} (${bkCode || 'OK'}).`);
            if (getFocusedJob()?.id === job.id) {
                showMilestone(`VMS GATE: ${job.truckPlate} → ${finalDock}`, `ANPR/TAS Terverifikasi — Supir diarahkan LED ke ${finalDock}.`, 'fa-tv');
            }
        }

        if ((targetStage === 3 || targetStage === 4) && res.agent) {
            job.avsecAgentResult = res.agent;
            job.xrayResult = (res.agent.decision === 'SUSPECT' || job.dbStatus === 'SUSPECT') ? 'SUSPECT' : 'CLEARED';
        }

        if (targetStage === 4) {
            job.avsecApplied = true;
            if (job.cargoRig) {
                job.cargoRig.cBox1.material = (job.xrayResult === 'SUSPECT') ? MAT.cardboardBoxSuspect : MAT.cardboardBox;
                job.cargoRig.cTag.material.color.setHex((job.xrayResult === 'SUSPECT') ? 0xEF4444 : 0x0CA1AF);
            }
            if (getFocusedJob()?.id === job.id) renderAgentPanelForJob(job);
            addSimLog(`💾 [DB STAGE 4] ${job.awb}: AVSEC → ${job.xrayResult}`, job.xrayResult === 'SUSPECT');
        } else if (targetStage === 5 || targetStage === 6) {
            if (res.loadmaster_agent) job.loadmasterResult = res.loadmaster_agent;
            const payNotif = res.payment_notification || res.loadmaster_agent?.payment_notification || null;
            const heaMeta = res.heavy_cargo || res.loadmaster_agent?.heavy_cargo || null;
            if (heaMeta && heaMeta.volume_cbm != null) job.volumeCbm = Number(heaMeta.volume_cbm);
            else if (res.cargo && res.cargo.volume_cbm != null) job.volumeCbm = Number(res.cargo.volume_cbm);
            job.isHea = !!(heaMeta?.is_hea || payNotif?.required || res.loadmaster_agent?.is_hea || res.cargo?.is_heavy_cargo || job.isHea);
            if (payNotif) {
                job.paymentNotification = payNotif;
                job.heavySurchargeIdr = Number(payNotif.amount_idr || job.heavySurchargeIdr || 0);
            } else if (heaMeta?.surcharge_idr != null) {
                job.heavySurchargeIdr = Number(heaMeta.surcharge_idr);
            }
            if ((job.isHea || payNotif?.required) && !job._heaPaymentAlerted) {
                job._heaPaymentAlerted = true;
                const amtStr = 'Rp ' + Number(job.heavySurchargeIdr || 250000).toLocaleString('id-ID');
                const reasonStr = payNotif?.reason || ((job.volumeCbm >= 0.90) ? `Volume ${Number(job.volumeCbm).toFixed(2)} m³ (>= 0.90 m³)` : `Berat >= 150 kg`);
                const billCode = payNotif?.billing_code || `HEA-PAY-${String(job.id).slice(-5)}`;
                addSimLog(`💳 [NOTIFIKASI PEMBAYARAN HEA · STG ${targetStage}] ${job.awb}: Terindikasi HEAVY CARGO (${reasonStr}) — Tambahan biaya ${amtStr} (${billCode}).`, true);
                showMilestone('NOTIFIKASI TAMBAHAN PEMBAYARAN', `${job.awb} Heavy Cargo (${reasonStr}) → Tambahan ${amtStr} [${billCode}]`, 'fa-credit-card', true);
                renderLiveQueueHud();
            }
            if (targetStage === 5) {
                job.loadmasterApplied = true;
                if (res.overload) {
                    job.overloadRejected = true;
                    job.overloadMsg = res.overload_warning || res.message || 'Berat melebihi batas kontainer AKE';
                }
                addSimLog(`💾 [DB STAGE 5] ${job.awb}: Timbangan IoT ${Number(job.actualWeightKg || job.weight).toFixed(1)} kg${job.volumeCbm ? ' · Vol ' + Number(job.volumeCbm).toFixed(2) + ' m³' : ''}.`);
            } else {
                if (res.overload) {
                    job.overloadRejected = true;
                    job.overloadMsg = res.message || 'ULD Overload Rejected';
                    addSimLog(`⛔ [DB OVERLOAD] ${job.awb}: ${job.overloadMsg}`, true);
                } else {
                    addSimLog(`💾 [DB STAGE 6] ${job.awb}: ULD AKE ter-alokasi (DB Stage ${job.dbStage}/7).`);
                }
            }
            if (getFocusedJob()?.id === job.id) renderAgentPanelForJob(job);
        } else if (targetStage === 7 && res.success) {
            job.dbStage = 7;
            job.dbStatus = 'LOADED';
            if (res.aircraft_hold && typeof hydrateAircraftHoldFromServer === 'function') {
                hydrateAircraftHoldFromServer(res.aircraft_hold, false);
            }
            addSimLog(`✈️ [DB STAGE 7] ${job.awb}: Status resmi LOADED & tersimpan di palka Boeing 777F!`);
        } else if (res.success && targetStage !== 1) {
            const labelMap = { 2: 'SCANNED RFID', 3: 'CMS MATCHED (Truk Completed)' };
            addSimLog(`💾 [DB STAGE ${targetStage}] ${job.truckPlate} (${job.awb}) → ${labelMap[targetStage] || job.dbStatus}`);
        }

        if (getFocusedJob()?.id === job.id) syncFocusedCargoData(job);
        renderLiveQueueHud();
        try {
            if (liveChannel) {
                liveChannel.postMessage({ type: 'DB_STAGE_UPDATED', cargo_id: job.cargoId, stage: job.dbStage, status: job.dbStatus });
            }
            localStorage.setItem('aircargo_db_updated', String(Date.now()));
        } catch (e) {}
        return res;
    } catch (err) {
        console.warn('Stage DB sync err:', err);
        if (targetStage === 4) job.avsecApplied = true;
        if (targetStage === 5) job.loadmasterApplied = true;
        return null;
    }
}

function tryDispatchFromQueue() {
    if (!pendingDbQueue.length) {
        renderLiveQueueHud();
        return;
    }

    // Prioritaskan kargo yang sudah melaju ke Stage 2+ agar tidak tersalip antrean kargo Stage 1 yang masih standby
    pendingDbQueue.sort((a, b) => {
        const aAdv = (Number(a.current_stage || 1) > 1 || String(a.status || 'REGISTERED').toUpperCase() !== 'REGISTERED') ? 1 : 0;
        const bAdv = (Number(b.current_stage || 1) > 1 || String(b.status || 'REGISTERED').toUpperCase() !== 'REGISTERED') ? 1 : 0;
        if (aAdv !== bAdv) return bAdv - aAdv;
        return Number(b.current_stage || 1) - Number(a.current_stage || 1);
    });

    const remaining = [];
    for (const item of pendingDbQueue) {
        const alreadyRunning = liveJobs.some(j => j.cargoId === item.id && !j.finished);
        if (alreadyRunning) continue;

        const init = dbStageToInitialSim(item.current_stage, item.status);
        const needsBay = (init.phase <= 2);
        const dbStageNum = Number(item.current_stage || 1);
        const dbStatusStr = String(item.status || 'REGISTERED').toUpperCase();
        const isFollowStage1GateWait = (liveSyncMode === 'follow' && dbStageNum <= 1 && dbStatusStr === 'REGISTERED');

        const rawSlot = String(item.dock_slot || 'PENDING_TMS').toUpperCase();
        const isPendingAutoDock = (!/^DOCK-0[1-3]$/.test(rawSlot));
        let bay = 2;

        // Jangan biarkan truk Stage 1 yang belum check-in TMS mencuri kunci bayTruckBusy (DOCK-01/02/03)
        if (!isFollowStage1GateWait) {
            [1, 2, 3].forEach(b => {
                if (bayTruckBusy[b] !== null) {
                    const holder = liveJobs.find(j => j.id === bayTruckBusy[b]);
                    if (!holder || holder.finished || holder.waitingForDbStage === 1) {
                        bayTruckBusy[b] = null;
                    }
                }
            });
            if (isPendingAutoDock) {
                const freeBay = [2, 1, 3].find(b => bayTruckBusy[b] === null);
                if (needsBay && !freeBay) {
                    remaining.push(item);
                    continue;
                }
                bay = freeBay || 2;
            } else {
                bay = parseDockNum(rawSlot);
                if (needsBay && bayTruckBusy[bay] !== null) {
                    remaining.push(item);
                    continue;
                }
            }
        } else {
            // Untuk Stage 1 standby di Gate TMS, cukup batasi visual antre gerbang maks 2 truk agar slot jalan & bay selalu lapang
            const gateStandbyCount = liveJobs.filter(j => !j.finished && Number(j.dbStage || 1) <= 1 && j.dbStatus === 'REGISTERED').length;
            if (gateStandbyCount >= 2) {
                remaining.push(item);
                continue;
            }
        }

        // Pastikan titik masuk Jalur Kedatangan (-5.5, -118) aman, tetapi JANGAN tertahan oleh truk Stage 1 yang masih standby di Gate
        const hasGateStandbyBlockingEntry = liveJobs.some(o => {
            if (!o.truckRig || !o.truckRig.group.visible) return false;
            return o.waitingForDbStage === 1 || (liveSyncMode === 'follow' && Number(o.dbStage || 1) <= 1 && o.dbStatus === 'REGISTERED');
        });
        if (needsBay && isFollowStage1GateWait) {
            const entryBlocked = liveJobs.some(o => {
                if (!o.truckRig || !o.truckRig.group.visible) return false;
                const p = o.truckRig.group.position;
                return Math.abs(p.x - (-5.5)) < 4.5 && p.z < -99.5;
            });
            if (entryBlocked) {
                remaining.push(item);
                continue;
            }
        } else if (needsBay && !hasGateStandbyBlockingEntry) {
            const entryBlocked = liveJobs.some(o => {
                if (!o.truckRig || !o.truckRig.group.visible) return false;
                const p = o.truckRig.group.position;
                return Math.abs(p.x - (-5.5)) < 4.5 && p.z < -99.5;
            });
            if (entryBlocked) {
                remaining.push(item);
                continue;
            }
        }

        // Batasi total truk+kargo aktif paralel (maks 4 sekaligus); jika penuh oleh truk Stage 1 standby, sisihkan 1 agar Stage 2+ langsung masuk!
        if (liveJobs.filter(j => !j.finished).length >= 4) {
            if (!isFollowStage1GateWait) {
                const evictIdx = liveJobs.findIndex(j => !j.finished && (j.waitingForDbStage === 1 || (Number(j.dbStage || 1) <= 1 && j.dbStatus === 'REGISTERED')));
                if (evictIdx >= 0) {
                    const evicted = liveJobs.splice(evictIdx, 1)[0];
                    disposeJobRigs(evicted);
                    [1, 2, 3, 4].forEach(b => { if (bayTruckBusy[b] === evicted.id) bayTruckBusy[b] = null; });
                    if (evicted._rawDbRow) remaining.push(evicted._rawDbRow);
                } else {
                    remaining.push(item);
                    continue;
                }
            } else {
                remaining.push(item);
                continue;
            }
        }

        const itemResolved = (isPendingAutoDock && !isFollowStage1GateWait)
            ? Object.assign({}, item, { dock_slot: 'DOCK-0' + bay })
            : item;
        const job = buildJobFromDbRow(itemResolved, false);
        job._rawDbRow = item;
        // Jika truk sudah Stage 2+ sementara di gerbang ada truk Stage 1 standby, munculkan tepat setelah palang gate agar langsung meluncur ke bay
        if (!isFollowStage1GateWait && job.phase === 1 && hasGateStandbyBlockingEntry) {
            job.progress = 0.28;
            job._gateOpenedLog = true;
        }
        attachRigsToJob(job);
        if (!isFollowStage1GateWait && job.phase === 1 && hasGateStandbyBlockingEntry && job.truckRig?.group) {
            job.truckRig.group.position.set(-5.5, 0, -76);
            job.truckRig.group.rotation.y = 0;
        }
        if (needsBay && !isFollowStage1GateWait) {
            bayTruckBusy[job.bay] = job.id;
        }
        liveJobs.push(job);
        const dockTxt = isFollowStage1GateWait ? 'GERBANG TMS (Menunggu Tahap 1)' : (isPendingAutoDock ? 'GERBANG TMS (Auto-Alokasi Dock)' : job.dockSlot);
        addSimLog(`🚚 [DISPATCH] ${job.truckPlate} (${job.awb} · ${job.name}) menuju ${dockTxt} (Stage ${job.dbStage}/7).`);

        const curFocJob = getFocusedJob();
        const lockReturnReplayFocus = Boolean(curFocJob && (curFocJob.replayReturnFlow || curFocJob.phase === 7) && !curFocJob.finished);
        if (!lockReturnReplayFocus && (!focusedJobId || !liveJobs.some(j => j.id === focusedJobId && !j.finished) || (!isFollowStage1GateWait && dbStageNum >= 2))) {
            focusJobById(job.id);
        }
        if (typeof setActiveDockBay === 'function') setActiveDockBay(activeBayNum);
    }

    pendingDbQueue = remaining;
    renderLiveQueueHud();
}

async function refreshLiveQueueFromServer(autoStartIfIdle = false, priorityCargoId = '') {
    if (liveQueueFetching) {
        liveQueueRefetchQueued = true;
        return;
    }
    liveQueueFetching = true;
    try {
        const prio = priorityCargoId || INITIAL_PRIORITY_CARGO_ID || '';
        const trackIds = Array.from(new Set([
            ...liveJobs
                .filter(j => !j.replayOnly && j.cargoId && j.cargoId !== 'CRG-DEMO' && !String(j.id).startsWith('QUICK-LOAD-'))
                .map(j => j.cargoId),
            ...pendingDbQueue
                .filter(q => q && q.id)
                .map(q => q.id)
        ])).slice(0, 30);
        let url = 'api/cargo.php?action=live_queue' + (prio ? ('&cargo_id=' + encodeURIComponent(prio)) : '');
        if (trackIds.length > 0) {
            url += '&track_ids=' + encodeURIComponent(Array.from(new Set(trackIds)).join(','));
        }
        url += '&_t=' + Date.now();
        const resp = await fetch(url, { cache: 'no-store' });
        const res = await resp.json();
        if (!res.success) return;

        if (res.counts) lastDbPollCounts = res.counts;
        lastDbSyncTimeStr = new Date().toLocaleTimeString('id-ID', { hour12: false });
        if (typeof renderLiveSyncModeUi === 'function') renderLiveSyncModeUi();

        if (res.aircraft_hold && typeof hydrateAircraftHoldFromServer === 'function') {
            hydrateAircraftHoldFromServer(res.aircraft_hold, true);
        }

        const serverList = Array.isArray(res.queue) ? res.queue : [];
        const holdsList = Array.isArray(res.quarantined_holds) ? [...res.quarantined_holds] : [];
        const trackedList = Array.isArray(res.tracked_updates) ? res.tracked_updates : [];
        if (res.priority_item && res.priority_item.status === 'SUSPECT' && !holdsList.some(h => h.id === res.priority_item.id)) {
            holdsList.unshift(res.priority_item);
        }

        // 1. Sinkronkan perubahan tahap/status DB real-time untuk seluruh kargo aktif di liveJobs (Follow Stage!)
        const latestById = {};
        trackedList.forEach(r => { if (r && r.id) latestById[r.id] = r; });
        serverList.forEach(r => { if (r && r.id) latestById[r.id] = r; });
        holdsList.forEach(r => { if (r && r.id) latestById[r.id] = r; });
        if (res.priority_item && res.priority_item.id) latestById[res.priority_item.id] = res.priority_item;

        // Bersihkan kargo yang terhapus / di-reset dari database (misal Reset Demo dari laptop lain)
        let prunedCount = 0;
        if (trackIds.length > 0) {
            const queriedSet = new Set(trackIds);
            const keptJobs = [];
            liveJobs.forEach(j => {
                if (!j.replayOnly && j.cargoId && queriedSet.has(j.cargoId) && !latestById[j.cargoId]) {
                    disposeJobRigs(j);
                    [1, 2, 3, 4].forEach(b => { if (bayTruckBusy[b] === j.id) bayTruckBusy[b] = null; });
                    prunedCount++;
                } else {
                    keptJobs.push(j);
                }
            });
            if (prunedCount > 0) {
                liveJobs = keptJobs;
                pendingDbQueue = pendingDbQueue.filter(q => !!latestById[q.id]);
                if (focusedJobId && !liveJobs.some(j => j.id === focusedJobId)) {
                    focusedJobId = null;
                    const nextFoc = liveJobs.find(j => !j.finished) || liveJobs[0] || null;
                    if (nextFoc) {
                        focusJobById(nextFoc.id);
                    } else {
                        const ap = document.getElementById('ai-agent-panel');
                        if (ap) ap.classList.add('hidden');
                        renderLiveQueueHud();
                    }
                }
                addSimLog(`🔄 [DB SYNC] ${prunedCount} data kargo dibersihkan mengikuti penghapusan/reset database server.`);
            }
        }

        let updatedExistingCount = 0;
        liveJobs.forEach(j => {
            if (!j.replayOnly && j.cargoId && latestById[j.cargoId]) {
                if (applyDbRowUpdateToJob(j, latestById[j.cargoId])) {
                    updatedExistingCount++;
                }
            }
        });

        // Perbarui status/stage item yang sedang menunggu di pendingDbQueue agar perubahan dari laptop lain langsung memicu dispatch!
        if (pendingDbQueue.length > 0) {
            const refreshedWaitQueue = [];
            pendingDbQueue.forEach(q => {
                if (!q || !q.id) return;
                const fresh = latestById[q.id];
                if (!fresh) {
                    updatedExistingCount++;
                    return;
                }
                const freshStatus = String(fresh.status || 'REGISTERED').toUpperCase();
                if (freshStatus === 'SUSPECT' || freshStatus === 'RETURNED_TO_TRUCK' || freshStatus === 'LOADED') {
                    updatedExistingCount++;
                    return;
                }
                if (
                    Number(fresh.current_stage || 1) !== Number(q.current_stage || 1) ||
                    freshStatus !== String(q.status || 'REGISTERED').toUpperCase() ||
                    String(fresh.dock_slot || '') !== String(q.dock_slot || '')
                ) {
                    updatedExistingCount++;
                }
                refreshedWaitQueue.push(fresh);
            });
            pendingDbQueue = refreshedWaitQueue;
        }

        let addedCount = 0;
        serverList.forEach(row => {
            const inActive = liveJobs.some(j => j.cargoId === row.id);
            const inWait = pendingDbQueue.some(q => q.id === row.id);
            if (!inActive && !inWait) {
                if (prio && row.id === prio) pendingDbQueue.unshift(row);
                else pendingDbQueue.push(row);
                addedCount++;
            }
        });

        // 2. Muat kargo SUSPECT yang sedang ditahan di Ruang Karantina 3B (agar tombol Retur/Rilis muncul walau halaman di-refresh)
        let addedHoldJob = null;
        holdsList.forEach(hRow => {
            if (!liveJobs.some(j => j.cargoId === hRow.id) && !pendingDbQueue.some(q => q.id === hRow.id)) {
                const holdJob = buildJobFromDbRow(hRow, false);
                attachRigsToJob(holdJob);
                liveJobs.push(holdJob);
                if (!addedHoldJob || (prio && holdJob.cargoId === prio)) addedHoldJob = holdJob;
                addSimLog(`⛔ [KARANTINA 3B HOLD] ${holdJob.awb} (${holdJob.truckPlate}) tertahan di Ruang 3B — Menunggu keputusan AVSEC.`, true);
            }
        });
        if (addedHoldJob && (!focusedJobId || !liveJobs.some(j => j.id === focusedJobId && (!j.finished || j.quarantined)))) {
            focusJobById(addedHoldJob.id);
        }

        // Jika cargo_id dari URL sudah LOADED sebelum halaman dibuka, putar Replay 3D bila autostart=1 atau fokus ke Boeing 777F
        if (res.priority_item && res.priority_item.status === 'LOADED' && !liveJobs.some(j => j.cargoId === res.priority_item.id) && !window._notedLoadedPrioIds?.[res.priority_item.id]) {
            window._notedLoadedPrioIds = window._notedLoadedPrioIds || {};
            window._notedLoadedPrioIds[res.priority_item.id] = true;
            const stowedSlot = res.aircraft_hold?.slots?.find(s => s.cargo_id === res.priority_item.id);
            if (HAS_AUTOSTART_PARAM) {
                const replayJob = buildJobFromDbRow(res.priority_item, true);
                replayJob.id = 'REPLAY-' + res.priority_item.id;
                replayJob.progress = 0.30;
                replayJob._gateOpenedLog = true;
                attachRigsToJob(replayJob);
                if (replayJob.truckRig && replayJob.truckRig.group) {
                    replayJob.truckRig.group.position.set(-5.5, 0, -76);
                    replayJob.truckRig.group.rotation.y = 0;
                }
                liveJobs.push(replayJob);
                focusJobById(replayJob.id);
                if (typeof setCameraView === 'function') setCameraView('follow');
                addSimLog(`🎬 [REPLAY 3D] ${res.priority_item.awb_number} sudah LOADED di DB — memutar ulang animasi 3D Tahap 1→7.`);
            } else if (stowedSlot) {
                addSimLog(`✈️ [PALKA BOEING 777F · S${stowedSlot.slot_no}/${res.aircraft_hold.max_slots}] ${res.priority_item.awb_number} sudah dimuat di slot ${stowedSlot.slot_code}.`);
                if (typeof setCameraView === 'function' && serverList.length === 0) setCameraView('plane');
            } else {
                addSimLog(`✓ [SELESAI LOADED] ${res.priority_item.awb_number} sudah menyelesaikan seluruh 7 tahapan pada kloter sebelumnya.`);
            }
        }

        // Khusus Kargo Gagal/Retur: putar Replay 3D hanya sampai tahap penolakan (4/5/6) lalu kembali ke truk Bay 04
        if (res.priority_item && res.priority_item.status === 'RETURNED_TO_TRUCK' && (HAS_RETURN_REPLAY_PARAM || HAS_AUTOSTART_PARAM) && !liveJobs.some(j => j.cargoId === res.priority_item.id) && !window._notedReturnedReplayIds?.[res.priority_item.id]) {
            window._notedReturnedReplayIds = window._notedReturnedReplayIds || {};
            window._notedReturnedReplayIds[res.priority_item.id] = true;
            startReturnedCargoReplay(res.priority_item);
        }

        if (addedCount > 0 || updatedExistingCount > 0 || prunedCount > 0 || autoStartIfIdle) {
            tryDispatchFromQueue();
        } else {
            renderLiveQueueHud();
        }
    } catch (err) {
        console.warn('Live queue poll failed:', err);
    } finally {
        liveQueueFetching = false;
        if (liveQueueRefetchQueued) {
            liveQueueRefetchQueued = false;
            setTimeout(() => refreshLiveQueueFromServer(true), 25);
        }
    }
}

function getReturnPhasePct(job) {
    if (!job || job.phase !== 7) return 0;
    if (job.returnStep === 'WAIT_GATE_AND_BAY') return 5;
    if (job.returnStep === 'TRUCK_APPROACH') return 10 + Math.round(Math.min(1, job.truckReturnProgress || 0) * 35);
    if (job.returnStep === 'CARGO_RETURN') return 45 + Math.round(Math.min(1, job.progress || 0) * 43);
    if (job.returnStep === 'TRUCK_DEPART') return 88 + Math.round(Math.min(1, job.departProgress || 0) * 12);
    return 100;
}

function renderLiveQueueHud() {
    const listEl = document.getElementById('live-active-trucks-list');
    const sumEl = document.getElementById('live-queue-summary');
    if (!listEl || !sumEl) return;

    const waitingDbJobs = liveJobs.filter(j => !j.finished && !j.overloadHold && isJobFollowMode(j) && j.waitingForDbStage !== null);
    const movingJobs = liveJobs.filter(j => !j.finished && !j.overloadHold && !(isJobFollowMode(j) && j.waitingForDbStage !== null));
    const runningJobs = liveJobs.filter(j => !j.finished && !j.overloadHold);
    const holdJobs = liveJobs.filter(j => j.quarantined && !j.returnInProgress && !j.returnedToTruck);
    const overloadHoldJobs = liveJobs.filter(j => j.overloadHold && !j.returnInProgress && !j.returnedToTruck);
    const recentDone = liveJobs.filter(j => j.finished && !j.quarantined && !j.overloadHold).slice(-2);
    const totalWaiting = pendingDbQueue.length;

    const parts = [];
    if (movingJobs.length > 0) parts.push(`${movingJobs.length} Bergerak`);
    if (waitingDbJobs.length > 0) parts.push(`${waitingDbJobs.length} Standby Tahap`);
    if (holdJobs.length > 0) parts.push(`${holdJobs.length} Hold 3B`);
    if (overloadHoldJobs.length > 0) parts.push(`${overloadHoldJobs.length} Overload`);
    if (totalWaiting > 0) parts.push(`${totalWaiting} Antre`);
    sumEl.textContent = parts.length > 0 ? parts.join(' · ') : 'Standby';

    if (runningJobs.length === 0 && pendingDbQueue.length === 0 && holdJobs.length === 0 && overloadHoldJobs.length === 0 && recentDone.length === 0) {
        listEl.innerHTML = `
            <div class="rounded-xl bg-slate-800/80 border border-white/10 p-2.5 text-center space-y-1.5">
                <div class="text-slate-300 font-semibold text-[10.5px]">Belum ada kargo aktif (${lastDbPollCounts.total ?? 0} total di DB ${agentEsc(SERVER_CURRENT_HOST)}).</div>
                <div class="text-[9px] text-slate-400 leading-relaxed">Jika memakai 2 laptop, buka <span class="font-mono text-sky-300 select-all">${agentEsc(SERVER_LAN_HINT)}</span> di kedua laptop agar memakai database yang sama.</div>
                <div class="flex items-center justify-center gap-2 pt-1">
                    <a href="cargo_input" class="px-2.5 py-1 rounded-lg bg-[#1E4E79] hover:bg-[#A1D0F7] text-white font-bold text-[10px]">+ Input Kargo Baru</a>
                    <button type="button" onclick="runFallbackDemoJob()" class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-[10px] cursor-pointer">▶ Simulasi Demo</button>
                </div>
            </div>`;
        const qBanEmpty = document.getElementById('quarantine-decision-banner');
        if (qBanEmpty) qBanEmpty.classList.add('hidden');
        const oBanEmpty = document.getElementById('overload-decision-banner');
        if (oBanEmpty) oBanEmpty.classList.add('hidden');
        return;
    }

    const phaseLabel = {
        1: 'Masuk Gate / Bay',
        2: 'Docking & Scan RFID',
        3: 'X-Ray Screening',
        4: 'Storage / Karantina',
        5: 'Timbangan Smart Scale',
        6: 'High-Loader → 777F',
        7: 'Karantina 3B → Truk Bay 04'
    };

    const focusedId = getFocusedJob()?.id;
    let html = '';

    runningJobs.forEach(j => {
        const isFoc = j.id === focusedId;
        const pct = (j.phase === 7)
            ? getReturnPhasePct(j)
            : Math.min(100, Math.round((((j.phase - 1) + Math.min(1, j.progress)) / 6) * 100));
        const isRet = (j.phase === 7);
        const isWaitDb = (isJobFollowMode(j) && j.waitingForDbStage !== null);
        const waitCp = isWaitDb ? getJobFollowCheckpoint(j) : null;
        const statusSubLabel = isWaitDb ? `⏸ ${waitCp.holdLabel}` : (phaseLabel[j.phase] || 'Proses');
        const topBadgeTxt = isRet
            ? (j.replayReturnFlow ? `REPLAY BAY 4` : 'RETUR BAY 4')
            : (j.replayReturnFlow ? `REPLAY GAGAL · THP ${j.replayRejectStage || 4}` : (j.replayOnly ? 'REPLAY' : (isWaitDb ? waitCp.holdBadge : ('STG ' + j.dbStage + '/7'))));
        const topBadgeCls = isRet
            ? 'bg-rose-500/30 text-rose-200'
            : (j.replayOnly
                ? 'bg-purple-500/25 text-purple-200'
                : (isWaitDb
                    ? 'bg-amber-500/25 text-amber-200 border border-amber-400/40'
                    : 'bg-emerald-500/25 text-emerald-300'));
        const cardStyle = isRet
            ? (isFoc ? 'bg-rose-950/90 border-rose-400 shadow-lg' : 'bg-rose-950/55 border-rose-500/40 hover:border-rose-400')
            : (isFoc ? 'bg-blue-950/90 border-sky-400 shadow-lg' : 'bg-slate-800/75 border-white/10 hover:border-sky-400/50');
        const barStyle = isRet ? 'from-rose-500 to-amber-400' : (isWaitDb ? 'from-amber-400 to-sky-400' : 'from-sky-400 to-sky-400');
        html += `
            <div onclick="focusJobById('${agentEsc(j.id)}')" class="cursor-pointer rounded-xl px-2.5 py-2 border transition-all ${cardStyle}">
                <div class="flex items-center justify-between gap-1.5">
                    <span class="font-extrabold text-white truncate">${isRet ? '🚨 ' : (isWaitDb ? '⏸ ' : (isFoc ? '🎯 ' : '🚛 '))}${agentEsc(j.truckPlate)} <span class="${isRet ? 'text-rose-300' : 'text-sky-300'} font-mono text-[9.5px]">(${agentEsc(j.dockSlot)})</span></span>
                    <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono font-bold ${topBadgeCls}">${agentEsc(topBadgeTxt)}</span>
                </div>
                <div class="text-[9.5px] text-slate-300 truncate mt-0.5">${agentEsc(j.awb)} · ${agentEsc(j.name)}</div>
                ${j.isHea ? `<div class="mt-1 px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/40 text-amber-200 text-[8.5px] font-mono font-bold flex items-center justify-between gap-1"><span>⚠ HEA (${Number(j.volumeCbm || 0).toFixed(2)} m³)</span><span>+Rp ${Number(j.heavySurchargeIdr || 250000).toLocaleString('id-ID')}</span></div>` : ''}
                <div class="flex items-center justify-between text-[9px] ${isRet ? 'text-rose-200' : (isWaitDb ? 'text-amber-200 font-semibold' : 'text-blue-200/90')} mt-1 gap-1">
                    <span class="truncate">${agentEsc(statusSubLabel)}</span>
                    <span class="font-mono font-bold flex-shrink-0">${pct}%</span>
                </div>
                <div class="h-1 rounded-full bg-slate-700 overflow-hidden mt-1">
                    <div class="h-full bg-gradient-to-r ${barStyle} transition-all" style="width:${pct}%"></div>
                </div>
            </div>`;
    });

    if (holdJobs.length > 0) {
        html += `<div class="text-[9px] uppercase font-bold text-rose-300 pt-1">Karantina 3B — Keputusan AVSEC (${holdJobs.length})</div>`;
        holdJobs.forEach(h => {
            const isFoc = h.id === focusedId;
            html += `
                <div onclick="focusJobById('${agentEsc(h.id)}')" class="cursor-pointer rounded-xl px-2.5 py-2 border transition-all ${isFoc ? 'bg-rose-950/90 border-rose-400 shadow-lg' : 'bg-rose-950/45 border-rose-500/35 hover:border-rose-400'}">
                    <div class="flex items-center justify-between gap-1.5">
                        <span class="font-extrabold text-white truncate">⛔ ${agentEsc(h.truckPlate)} · ${agentEsc(h.awb)}</span>
                        <span class="px-1.5 py-0.2 rounded text-[8px] font-mono font-bold bg-rose-500/30 text-rose-200 border border-rose-400/40 flex-shrink-0">HOLD 3B</span>
                    </div>
                    <div class="text-[9px] text-rose-100/80 truncate mt-0.5">${agentEsc(h.name)} · Menunggu otorisasi pengembalian / rilis</div>
                    <div class="grid grid-cols-2 gap-1.5 mt-1.5">
                        <button type="button" onclick="event.stopPropagation(); promptAndTriggerQuarantineReturn('${agentEsc(h.id)}')" class="px-2 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-[9px] shadow cursor-pointer transition-all">🚛 Kembalikan Barang</button>
                        <button type="button" onclick="event.stopPropagation(); triggerQuarantineAction('${agentEsc(h.id)}', 'RELEASE')" class="px-2 py-1 rounded-lg bg-emerald-600/85 hover:bg-emerald-500 text-white font-bold text-[9px] shadow cursor-pointer transition-all">✓ Rilis Sekunder</button>
                    </div>
                </div>`;
        });
    }

    if (overloadHoldJobs.length > 0) {
        html += `<div class="text-[9px] uppercase font-bold text-amber-300 pt-1">Smart Scale / ULD — Overload (${overloadHoldJobs.length})</div>`;
        overloadHoldJobs.forEach(h => {
            const isFoc = h.id === focusedId;
            const grossKg = Number(h.actualWeightKg || h.weight) + 75.0;
            html += `
                <div onclick="focusJobById('${agentEsc(h.id)}')" class="cursor-pointer rounded-xl px-2.5 py-2 border transition-all ${isFoc ? 'bg-amber-950/90 border-amber-400 shadow-lg' : 'bg-amber-950/45 border-amber-500/35 hover:border-amber-400'}">
                    <div class="flex items-center justify-between gap-1.5">
                        <span class="font-extrabold text-white truncate">⚖️ ${agentEsc(h.truckPlate)} · ${agentEsc(h.awb)}</span>
                        <span class="px-1.5 py-0.2 rounded text-[8px] font-mono font-bold bg-rose-500/30 text-rose-200 border border-rose-400/40 flex-shrink-0">OVERLOAD</span>
                    </div>
                    <div class="text-[9px] text-amber-100/85 truncate mt-0.5">${agentEsc(h.name)} (${grossKg.toFixed(0)} / ${h.maxWeight} kg) · Tidak layak ULD</div>
                    <div class="mt-1.5">
                        <button type="button" onclick="event.stopPropagation(); promptAndTriggerOverloadReturn('${agentEsc(h.id)}')" class="w-full px-2 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-[9px] shadow cursor-pointer transition-all">🚛 Tolak &amp; Kembalikan ke Truk (Bay 04)</button>
                    </div>
                </div>`;
        });
    }

    if (pendingDbQueue.length > 0) {
        html += `<div class="text-[9px] uppercase font-bold text-amber-300/90 pt-1">Menunggu Giliran Bay (${pendingDbQueue.length})</div>`;
        pendingDbQueue.slice(0, 3).forEach(q => {
            html += `
                <div class="rounded-lg px-2 py-1.5 bg-slate-800/45 border border-amber-400/20 flex items-center justify-between text-[9.5px]">
                    <span class="text-slate-200 truncate">⏳ ${agentEsc(q.truck_plate || 'TRUK')} · ${agentEsc(q.awb_number)}</span>
                    <span class="text-amber-300 font-mono text-[8.5px] flex-shrink-0 ml-1">${agentEsc(q.dock_slot || 'DOCK-02')}</span>
                </div>`;
        });
    }

    recentDone.forEach(j => {
        const isRet = !!j.returnedToTruck;
        const isErr = j.quarantined || j.overloadRejected;
        const cls = isRet
            ? 'border-orange-500/35 text-orange-300'
            : (isErr ? 'border-rose-500/30 text-rose-300' : 'border-emerald-500/30 text-emerald-300');
        const iconLabel = isRet ? '🚛 RETURNED' : (isErr ? '⛔ HOLD' : '✈️ LOADED');
        html += `
            <div class="rounded-lg px-2 py-1 bg-slate-800/40 border ${cls} flex items-center justify-between text-[9px]">
                <span class="truncate">${iconLabel}: ${agentEsc(j.truckPlate)} (${agentEsc(j.awb)})</span>
                <span class="font-mono text-[8.5px]">${agentEsc(j.dbStatus)}</span>
            </div>`;
    });

    listEl.innerHTML = html;

    const focJobNow = getFocusedJob();
    const isFocReplayReturn = Boolean(focJobNow && focJobNow.replayReturnFlow);

    const qBanner = document.getElementById('quarantine-decision-banner');
    if (qBanner) {
        if (!isFocReplayReturn && holdJobs.length > 0) {
            const targetHold = holdJobs.find(h => h.id === focusedId) || holdJobs[0];
            const qBadge = document.getElementById('qdb-badge');
            const qTitle = document.getElementById('qdb-title');
            const qSub = document.getElementById('qdb-sub');
            const qBtnRet = document.getElementById('qdb-btn-return');
            const qBtnRel = document.getElementById('qdb-btn-release');
            if (qBadge) qBadge.textContent = `${targetHold.truckPlate} · ${targetHold.awb}`;
            if (qTitle) qTitle.textContent = `${targetHold.name} — Tidak Layak Muat (Karantina 3B)`;
            if (qSub) qSub.textContent = holdJobs.length > 1
                ? `${holdJobs.length} kargo ditahan di Zona 3B. Tentukan pengembalian ke truk atau rilis sekunder.`
                : 'Kargo diblokir dari pesawat. Tentukan pengembalian ke truk asal atau rilis sekunder.';
            if (qBtnRet) qBtnRet.onclick = () => promptAndTriggerQuarantineReturn(targetHold.id);
            if (qBtnRel) qBtnRel.onclick = () => triggerQuarantineAction(targetHold.id, 'RELEASE');
            qBanner.classList.remove('hidden');
        } else {
            qBanner.classList.add('hidden');
        }
    }

    const oBanner = document.getElementById('overload-decision-banner');
    if (oBanner) {
        if (!isFocReplayReturn && overloadHoldJobs.length > 0 && holdJobs.length === 0) {
            const targetOver = overloadHoldJobs.find(h => h.id === focusedId) || overloadHoldJobs[0];
            const oBadge = document.getElementById('odb-badge');
            const oTitle = document.getElementById('odb-title');
            const oSub = document.getElementById('odb-sub');
            const oBtnRet = document.getElementById('odb-btn-return');
            const grossO = Number(targetOver.actualWeightKg || targetOver.weight) + 75.0;
            if (oBadge) oBadge.textContent = `${targetOver.truckPlate} · ${grossO.toFixed(0)}/${targetOver.maxWeight} KG`;
            if (oTitle) oTitle.textContent = `${targetOver.name} — Overload ULD (${targetOver.awb})`;
            if (oSub) oSub.textContent = `Bobot aktual + tare (${grossO.toFixed(1)} kg) melebihi kapasitas ${targetOver.maxWeight} kg. Kembalikan via Ruang Karantina 3B → Bay 04.`;
            if (oBtnRet) oBtnRet.onclick = () => promptAndTriggerOverloadReturn(targetOver.id);
            oBanner.classList.remove('hidden');
        } else {
            oBanner.classList.add('hidden');
        }
    }

    const rBanner = document.getElementById('replay-return-banner');
    if (rBanner) {
        const activeReplayJob = isFocReplayReturn
            ? focJobNow
            : liveJobs.find(j => j.replayReturnFlow && !j._replayBannerDismissed);
        if (activeReplayJob && !activeReplayJob._replayBannerDismissed) {
            const rBadge = document.getElementById('rrb-badge');
            const rTitle = document.getElementById('rrb-title');
            const rSub = document.getElementById('rrb-sub');
            const rBtnJump = document.getElementById('rrb-btn-jump');
            const rBtnRestart = document.getElementById('rrb-btn-restart');
            const rBtnClose = document.getElementById('rrb-btn-close');
            const stNum = Number(activeReplayJob.replayRejectStage || 4);
            if (rBadge) {
                rBadge.textContent = activeReplayJob.returnedToTruck && activeReplayJob.finished
                    ? `SELESAI · GAGAL TAHAP ${stNum}`
                    : (activeReplayJob.returnStep === 'TRUCK_DEPART'
                        ? `KELUAR BANDARA · TAHAP ${stNum}`
                        : (activeReplayJob.returnInProgress ? `RETUR BAY 04 · TAHAP ${stNum}` : `REPLAY GAGAL · TAHAP ${stNum}`));
            }
            if (rTitle) rTitle.textContent = `${activeReplayJob.truckPlate} · ${activeReplayJob.awb} (${activeReplayJob.name})`;
            if (rSub) {
                if (activeReplayJob.returnedToTruck && activeReplayJob.finished) {
                    rSub.textContent = `Alur berhenti di Tahap ${stNum}, masuk Karantina 3B & truk ${activeReplayJob.truckPlate} sudah keluar dari bandara.`;
                } else if (activeReplayJob.returnStep === 'TRUCK_DEPART') {
                    rSub.textContent = `Kargo sudah dimuat ke ${activeReplayJob.truckPlate} — armada melaju keluar meninggalkan bandara (${Math.round((activeReplayJob.departProgress || 0) * 100)}%).`;
                } else if (activeReplayJob.returnInProgress) {
                    rSub.textContent = `Memobilisasi barang lewat Karantina 3B → truk Bay 04 · ${activeReplayJob.rejectionReason || 'Ditolak di Tahap ' + stNum}`;
                } else {
                    rSub.textContent = `Memutar otomatis Tahap 1→${stNum} lalu Karantina 3B → truk Bay 04 keluar bandara${activeReplayJob.rejectionReason ? ' · ' + activeReplayJob.rejectionReason : ''}`;
                }
            }
            if (rBtnJump) {
                const showJump = (!activeReplayJob.returnInProgress && !activeReplayJob.returnedToTruck && !activeReplayJob.finished);
                rBtnJump.classList.toggle('hidden', !showJump);
                rBtnJump.onclick = () => jumpReplayToReturnPhase(activeReplayJob.id);
            }
            if (rBtnRestart) rBtnRestart.onclick = () => restartReturnReplay(activeReplayJob.id);
            if (rBtnClose) {
                rBtnClose.onclick = () => {
                    activeReplayJob._replayBannerDismissed = true;
                    rBanner.classList.add('hidden');
                };
            }
            rBanner.classList.remove('hidden');
        } else {
            rBanner.classList.add('hidden');
        }
    }
}

function renderAgentPanelForJob(job) {
    if (!job) return;
    if (job.phase === 5 || job.loadmasterResult) {
        const a = job.loadmasterResult;
        if (job.phase === 5 || (job.phase === 6 && a)) {
            setAgentPanelTheme('loadmaster');
            const p = document.getElementById('ai-agent-panel');
            if (p) p.classList.remove('hidden');
            if (!a) {
                setAgentStep('perceive', 'active', `Membaca e-AWB <b>${job.weight} kg</b> &amp; Smart Scale 15T…`);
                setAgentStep('think', 'idle', 'Menguji toleransi &plusmn;5% &amp; batas AKE 1.588 kg…');
                setAgentStep('act', 'idle', 'Menunggu kunci CoG / Loadmaster…');
                const dec = document.getElementById('ai-decision-block');
                if (dec) dec.classList.add('hidden');
                return;
            }
            const m = a.perception?.manifest || { declared_weight_kg: job.weight, quantity: job.qty };
            const st = a.perception?.scale_telemetry || a.perception?.scale || { actual_weight_kg: job.actualWeightKg || job.weight, volume_cbm: job.volumeCbm };
            const isOver = a.decision === 'OVERLOAD_REJECTED' || !!a.uld_overload;
            const isCca = a.decision === 'CCA_AMENDMENT' || !!a.cca_required;
            const payNotif = a.payment_notification || job.paymentNotification || null;
            const isHeaFlag = !!(a.is_hea || job.isHea || (payNotif && payNotif.required));
            const volVal = a.volume_cbm ?? job.volumeCbm ?? st.volume_cbm ?? null;
            const heaSurcharge = Number(payNotif?.amount_idr || a.heavy_cargo_surcharge_idr || job.heavySurchargeIdr || 0);
            setAgentStep('perceive', 'done', `e-AWB: <b>${agentEsc(m.declared_weight_kg)} kg</b> (${agentEsc(m.quantity)} koli)${volVal != null ? ` · Vol: <b>${Number(volVal).toFixed(2)} m³</b>` : ''}. IoT Scale: <b>${agentEsc(st.actual_weight_kg)} kg</b>.`);
            const bullets = (a.reasoning || []).slice(0, 3).map(r => `<li>${agentEsc(r)}</li>`).join('');
            setAgentStep('think', isOver ? 'alert' : 'done', `<ul class="list-disc pl-3.5 space-y-0.5">${bullets}</ul>`);
            const acts = (a.actions || []).slice(0, 3).map(x => `<li><span class="font-mono text-[9.5px] text-blue-200">${agentEsc(x.device)}</span> → <b>${agentEsc(x.command)}</b></li>`).join('');
            setAgentStep('act', isOver ? 'alert' : 'done', `<ul class="list-none space-y-0.5">${acts}</ul>`);
            const dec = document.getElementById('ai-decision-block');
            if (dec) {
                dec.classList.remove('hidden');
                const heaAlertHtml = isHeaFlag
                    ? `<div class="mt-2 rounded-lg px-2.5 py-2 bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[10px] leading-snug"><div class="flex items-center justify-between gap-2 font-black text-amber-300"><span>⚠ TAMBAHAN PEMBAYARAN HEA</span><span>+Rp ${(heaSurcharge || 250000).toLocaleString('id-ID')}</span></div><div class="mt-0.5 text-[9.5px] text-amber-100/90">${agentEsc(payNotif?.message || 'Status Heavy Cargo aktif — biaya handling forklift & slot ULD HEA.')}</div></div>`
                    : '';
                const canOverloadReturn = (isOver || job.overloadHold) && !job.returnInProgress && !job.returnedToTruck;
                const overloadBtnHtml = canOverloadReturn
                    ? `<div class="mt-2 pt-2 border-t border-rose-400/30"><button type="button" onclick="promptAndTriggerOverloadReturn('${agentEsc(job.id)}')" class="w-full px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-extrabold text-[10.5px] shadow-md transition-all cursor-pointer flex items-center justify-center gap-1.5"><span>🚛</span><span>Tolak (Overload) &amp; Kembalikan ke Truk</span></button></div>`
                    : '';
                dec.innerHTML = `<div class="rounded-xl px-3 py-2 border ${isOver ? 'bg-rose-500/15 border-rose-400/50 text-rose-300' : ((isCca || isHeaFlag) ? 'bg-amber-500/15 border-amber-400/50 text-amber-300' : 'bg-emerald-500/15 border-emerald-400/50 text-emerald-300')}"><div class="text-[11px] font-black leading-snug">${agentEsc(a.headline)}</div>${heaAlertHtml}${overloadBtnHtml}</div>`;
            }
            return;
        }
    }

    if (job.phase === 7) {
        const isScaleRet = (job.returnSource === 'SCALE' || Number(job.returnOriginStage || 4) >= 5);
        setAgentPanelTheme(isScaleRet ? 'loadmaster' : 'avsec');
        const p = document.getElementById('ai-agent-panel');
        if (p) p.classList.remove('hidden');
        const stepDesc = {
            WAIT_GATE_AND_BAY: 'Menunggu gate masuk &amp; Reject Return Bay 04 kosong…',
            TRUCK_APPROACH: `Truk <b>${agentEsc(job.truckPlate)}</b> menuju Dock Bay 04 (Reject Return)…`,
            CARGO_RETURN: isScaleRet
                ? 'Memobilisasi barang tidak layak ke Ruang Karantina 3B → Jalur Reject Bay 04 ke bak truk…'
                : 'Menyalurkan kargo SUSPECT melalui Konveyor Reject Zona 3B ke bak truk…',
            TRUCK_DEPART: `Kargo termuat ke truk — armada <b>${agentEsc(job.truckPlate)}</b> keluar gate terminal.`
        }[job.returnStep] || 'Proses pengembalian kargo ke armada pengirim…';
        setAgentStep('perceive', 'alert', `AWB <b>${agentEsc(job.awb)}</b> (${agentEsc(job.name)}) dinyatakan <b>TIDAK LAYAK MUAT</b>.`);
        setAgentStep('think', 'alert', isScaleRet
            ? `Loadmaster Tahap ${job.returnOriginStage || 5}: Muatan melebihi kapasitas aman ULD — pengembalian permanen ke armada pengirim.`
            : 'Otorisasi AVSEC Sekunder: Penolakan muat Boeing 777F &amp; pengembalian paksa ke pengirim (ICAO Annex 17).');
        setAgentStep('act', job.returnStep === 'TRUCK_DEPART' ? 'done' : 'active', stepDesc);
        const dec = document.getElementById('ai-decision-block');
        if (dec) {
            dec.classList.remove('hidden');
            const modeTag = job.replayReturnFlow ? 'REPLAY GAGAL · ' : '';
            dec.innerHTML = `<div class="rounded-xl px-3 py-2 border bg-rose-500/20 border-rose-400/60 text-rose-200"><div class="flex items-center justify-between gap-2 mb-1 text-[9px] font-mono"><span>⛔ ${modeTag}PROTOKOL REJECT RETURN (${isScaleRet ? 'TAHAP ' + (job.returnOriginStage || 5) : 'AVSEC 3B'})</span><span>DOCK BAY 04</span></div><div class="text-[11px] font-black leading-snug">Dikembalikan ke Truk Pengirim (${agentEsc(job.truckPlate)})</div></div>`;
        }
        return;
    }

    if (job.phase === 3 || job.phase === 4) {
        setAgentPanelTheme('avsec');
        const p = document.getElementById('ai-agent-panel');
        if (p) p.classList.remove('hidden');
        const a = job.avsecAgentResult;
        const canQuarantineDecide = (job.phase === 4 && (job.quarantined || job.dbStatus === 'SUSPECT') && !job.returnInProgress && !job.returnedToTruck && !job.releasingFromQuarantine);
        const actionButtonsHtml = canQuarantineDecide
            ? `<div class="mt-2.5 pt-2 border-t border-rose-400/30 space-y-1.5">
                <div class="text-[9.5px] font-bold text-rose-200 uppercase tracking-wider">Keputusan Pemeriksaan Sekunder (Zona 3B):</div>
                <div class="grid grid-cols-1 gap-1.5">
                    <button type="button" onclick="promptAndTriggerQuarantineReturn('${agentEsc(job.id)}')" class="w-full px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-extrabold text-[10.5px] shadow-md transition-all cursor-pointer flex items-center justify-center gap-1.5"><span>🚛</span><span>Tolak &amp; Kembalikan Barang ke Truk (Bay 04)</span></button>
                    <button type="button" onclick="triggerQuarantineAction('${agentEsc(job.id)}', 'RELEASE')" class="w-full px-2.5 py-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 text-white font-bold text-[10px] shadow transition-all cursor-pointer flex items-center justify-center gap-1.5"><span>✓</span><span>Rilis Sekunder (CLEARED → Timbangan)</span></button>
                </div>
               </div>`
            : '';

        if (!a) {
            if (canQuarantineDecide) {
                setAgentStep('perceive', 'alert', `Kargo <b>"${agentEsc(job.name)}"</b> di Meja ETD Zona 3B.`);
                setAgentStep('think', 'alert', 'Status DB: <b>SUSPECT</b> — memerlukan keputusan fisik inspektur AVSEC.');
                setAgentStep('act', 'active', 'Menunggu instruksi: kembalikan ke truk atau rilis sekunder.');
                const dec = document.getElementById('ai-decision-block');
                if (dec) {
                    dec.classList.remove('hidden');
                    dec.innerHTML = `<div class="rounded-xl px-3 py-2 border bg-rose-500/15 border-rose-400/50 text-rose-300"><div class="text-[11px] font-black leading-snug">Karantina 3B Aktif — Tidak Layak Muat Sebelum Diperiksa</div>${actionButtonsHtml}</div>`;
                }
            } else {
                setAgentStep('perceive', 'active', `Memindai manifes <b>"${agentEsc(job.name)}"</b> &amp; X-Ray Line ${job.bay}…`);
                setAgentStep('think', 'idle', 'Mencocokkan IATA DGR &amp; ICAO Annex 17…');
                setAgentStep('act', 'idle', 'Menunggu keputusan diverter arm…');
                const dec = document.getElementById('ai-decision-block');
                if (dec) dec.classList.add('hidden');
            }
            return;
        }
        const isSus = a.decision === 'SUSPECT' || job.quarantined;
        const s = a.perception?.xray?.summary || {};
        const densVal = a.perception?.manifest?.density_kg_m3;
        setAgentStep('perceive', 'done', `Manifes: <b>${agentEsc(job.name)}</b>${densVal != null ? ` (${agentEsc(densVal)} kg/m³)` : ''} · Z-eff ${agentEsc(s.mean_z_eff ?? '-')}`);
        const bullets = (a.reasoning || []).slice(0, 3).map(r => `<li>${agentEsc(r)}</li>`).join('');
        setAgentStep('think', isSus ? 'alert' : 'done', `<ul class="list-disc pl-3.5 space-y-0.5">${bullets}</ul>`);
        const acts = (a.actions || []).slice(0, 3).map(x => `<li><span class="font-mono text-[9.5px] text-violet-200">${agentEsc(x.device)}</span> → <b>${agentEsc(x.command)}</b></li>`).join('');
        setAgentStep('act', isSus ? 'alert' : 'done', `<ul class="list-none space-y-0.5">${acts}</ul>`);
        const dec = document.getElementById('ai-decision-block');
        if (dec) {
            dec.classList.remove('hidden');
            const engineTag = agentEsc(a.llm?.used ? `${a.engine || 'hybrid'} · ${a.llm.model}` : (a.engine || 'langgraph'));
            dec.innerHTML = `<div class="rounded-xl px-3 py-2 border ${isSus ? 'bg-rose-500/15 border-rose-400/50 text-rose-300' : 'bg-emerald-500/15 border-emerald-400/50 text-emerald-300'}"><div class="flex items-center justify-between gap-2 mb-1 text-[9px] font-mono opacity-85"><span>${isSus ? '⚠ HASIL ANALISIS AVSEC' : '✓ TERVERIFIKASI AVSEC'}</span><span>${engineTag}</span></div><div class="text-[11px] font-black leading-snug">${agentEsc(a.headline)}</div>${actionButtonsHtml}</div>`;
        }
    } else {
        const p = document.getElementById('ai-agent-panel');
        if (p) p.classList.add('hidden');
    }
}

function initiateCargoReturnToTruck(job, opts = {}) {
    if (!job) return;
    [1, 2, 3].forEach(b => {
        if (bayTruckBusy[b] === job.id) bayTruckBusy[b] = null;
    });
    const originStage = Number(opts.originStage || job.returnOriginStage || (job.phase >= 5 ? (job.dbStage >= 6 ? 6 : 5) : 4));
    const source = opts.source || (originStage >= 5 ? 'SCALE' : 'QUARANTINE');
    job.quarantined = false;
    job.overloadRejected = originStage >= 5;
    job.overloadHold = false;
    job._quarantineLogged3b = false;
    job.waitingForDbStage = null;
    job.finished = false;
    job.returnInProgress = true;
    job.returnSource = source;
    job.returnOriginStage = originStage;
    job.rejectionReason = opts.rejectReason || job.rejectionReason || '';
    if (source === 'SCALE') {
        const curP = job.cargoRig && job.cargoRig.group ? job.cargoRig.group.position : null;
        job.returnStartPos = opts.startPos
            ? opts.startPos
            : (curP
                ? { x: Number(curP.x), y: Number(curP.y), z: Number(curP.z) }
                : { x: 35.0, y: 0.65, z: 8.0 });
        job.xrayResult = 'CLEARED';
        job.overloadRejected = true;
        if (job.cargoRig) {
            job.cargoRig.cBox1.material = MAT.cardboardBox;
            job.cargoRig.cTag.material.color.setHex(0xF59E0B);
        }
    } else {
        job.returnStartPos = { x: 24.5, y: 1.05, z: -12.0 };
        job.xrayResult = 'SUSPECT';
    }
    job.returnStep = 'WAIT_GATE_AND_BAY';
    job.truckReturnProgress = 0;
    job.progress = 0;
    job.phase = 7;
    job.bay = 4;
    job.dockSlot = 'BAY-04 (REJECT)';
    job.dbStatus = 'RETURNED_TO_TRUCK';
    job.truckState = 'DOCKED';
    if (job.truckRig) {
        job.truckRig.group.visible = false;
        job.truckRig.tDoorL.rotation.y = 0;
        job.truckRig.tDoorR.rotation.y = 0;
    }
}

function startReturnedCargoReplay(row) {
    if (!row || !row.id) return null;
    const rejSt = Number(row.rejected_at_stage || row.current_stage || 4);
    const replayJob = buildJobFromDbRow(row, true, { returnReplay: true, rejectStage: rejSt });
    replayJob.id = 'REPLAY-RET-' + row.id + '-' + Date.now();
    // Gunakan dock asal bila kosong, atau ambil bay bebas agar tidak menabrak truk aktif
    if (bayTruckBusy[replayJob.bay] !== null) {
        const freeB = [2, 1, 3].find(b => bayTruckBusy[b] === null);
        if (freeB) {
            replayJob.bay = freeB;
            replayJob.dockSlot = 'DOCK-0' + freeB;
        }
    }
    replayJob.progress = 0.28;
    replayJob._gateOpenedLog = true;
    attachRigsToJob(replayJob);
    if (replayJob.truckRig && replayJob.truckRig.group) {
        replayJob.truckRig.group.position.set(-5.5, 0, -76);
        replayJob.truckRig.group.rotation.y = 0;
    }
    if (bayTruckBusy[replayJob.bay] === null) {
        bayTruckBusy[replayJob.bay] = replayJob.id;
    }
    liveJobs.push(replayJob);
    focusJobById(replayJob.id);
    if (typeof setCameraView === 'function') setCameraView('follow');
    addSimLog(`🎬 [REPLAY GAGAL · TAHAP ${replayJob.replayRejectStage}] ${replayJob.awb} (${replayJob.truckPlate}) diputar ulang hingga titik penolakan Tahap ${replayJob.replayRejectStage} → retur Bay 04.`, true);
    showMilestone(`REPLAY KARGO GAGAL (TAHAP ${replayJob.replayRejectStage})`, `${replayJob.awb} akan berhenti di Tahap ${replayJob.replayRejectStage} lalu kembali ke truk.`, 'fa-film', true);
    renderLiveQueueHud();
    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
    return replayJob;
}

function jumpReplayToReturnPhase(jobId) {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job || !job.replayReturnFlow || job.returnInProgress || job.returnedToTruck) return;
    const rejSt = Number(job.replayRejectStage || 4);
    const isScaleSrc = rejSt >= 5;
    if (job.cargoRig && job.cargoRig.group) {
        job.cargoRig.group.visible = true;
        if (isScaleSrc) {
            const startX = rejSt >= 6 ? 45.0 : 35.0;
            job.cargoRig.group.position.set(startX, 0.65, 8.0);
            job.cargoRig.palWoodGroup.visible = false;
            job.cargoRig.palUldGroup.visible = true;
        } else {
            job.cargoRig.group.position.set(24.5, 1.05, -12.0);
            job.cargoRig.palWoodGroup.visible = true;
            job.cargoRig.palUldGroup.visible = false;
            job.cargoRig.cBox1.material = MAT.cardboardBoxSuspect;
            job.cargoRig.cTag.material.color.setHex(0xEF4444);
        }
    }
    if (isScaleSrc) {
        updateScaleDisplayTexture(Number(job.actualWeightKg || job.weight), job.maxWeight, 'OVERWEIGHT');
    }
    playSound('alert');
    addSimLog(`⏩ [LOMPAT REPLAY → BAY 04] Mempercepat ${job.awb} ke titik penolakan Tahap ${rejSt} → masuk Ruang Karantina 3B → retur ke truk Bay 04.`, true);
    initiateCargoReturnToTruck(job, {
        originStage: rejSt,
        source: isScaleSrc ? 'SCALE' : 'QUARANTINE',
        rejectReason: job.rejectionReason,
        startPos: isScaleSrc ? { x: (rejSt >= 6 ? 45.0 : 35.0), y: 0.65, z: 8.0 } : undefined
    });
    if (typeof setCameraView === 'function') setCameraView(isScaleSrc ? 'follow' : 'quarantine');
    if (isFocusedJob(job)) {
        updateStepperUI(rejSt, rejSt);
        renderAgentPanelForJob(job);
    }
    renderLiveQueueHud();
    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
}

function isFocusedJob(job) {
    return Boolean(job && getFocusedJob()?.id === job.id);
}

function restartReturnReplay(jobId) {
    const idx = liveJobs.findIndex(j => j.id === jobId);
    if (idx < 0) return;
    const oldJob = liveJobs[idx];
    const rawRow = oldJob._rawDbRow;
    if (typeof redAlarmStrobe !== 'undefined' && redAlarmStrobe) redAlarmStrobe.intensity = 0;
    [1, 2, 3, 4].forEach(b => {
        if (bayTruckBusy[b] === oldJob.id) bayTruckBusy[b] = null;
    });
    disposeJobRigs(oldJob);
    liveJobs.splice(idx, 1);
    if (rawRow) {
        startReturnedCargoReplay(rawRow);
    }
    renderLiveQueueHud();
}

async function promptAndTriggerOverloadReturn(jobId) {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job || job.returnInProgress || job.returnedToTruck || job._actionLock) return;
    const grossKg = Number(job.actualWeightKg || job.weight) + 75.0;
    const rejectStage = Number(job.dbStage >= 6 || job.phase >= 6 ? 6 : 6);
    const wasPaused = isSimPaused;
    const swRes = await Swal.fire({
        title: 'Tolak (Overload) & Kembalikan ke Truk?',
        width: '520px',
        html: `
            <div class="text-xs text-left space-y-3 mt-1">
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 space-y-1">
                    <div class="font-extrabold text-rose-700">⚖️ Kelebihan Muatan di Tahap ${rejectStage} (${agentEsc(job.awb)})</div>
                    <div>Gross ULD <strong>${grossKg.toFixed(1)} kg</strong> melebihi batas kontainer (${job.maxWeight} kg). Kargo akan diarahkan ke <strong>Ruang Karantina 3B</strong> lalu keluar ke <strong>Reject Return Bay 04</strong> dan masuk ke truk <strong>${agentEsc(job.truckPlate)}</strong>.</div>
                </div>
                <div>
                    <label for="live-over-reason" class="block font-bold text-[#0F2942] mb-1">Alasan Penolakan <span class="text-rose-500">*</span></label>
                    <select id="live-over-reason" class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-slate-800">
                        <option value="Kelebihan Muatan (Overload ULD melebihi batas 1.588 kg)">Kelebihan Muatan (Overload ULD melebihi batas kontainer)</option>
                        <option value="Selisih Berat Aktual & Manifes Tidak Layak Muat Pesawat">Selisih Berat Aktual &amp; Manifes Tidak Layak Muat Pesawat</option>
                        <option value="Dimensi / Volume Kargo Melebihi Kontur ULD Pesawat">Dimensi / Volume Kargo Melebihi Kontur ULD Pesawat</option>
                    </select>
                </div>
                <div>
                    <label for="live-over-note" class="block font-bold text-[#0F2942] mb-1">Catatan Loadmaster (Opsional)</label>
                    <input type="text" id="live-over-note" autocomplete="off" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-slate-800" placeholder="Misal: Kargo tidak dimuat AKE dan dikembalikan ke armada pengirim">
                </div>
            </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#be123c',
        cancelButtonColor: '#64748b',
        confirmButtonText: '🚛 Ya, Kembalikan ke Truk (Bay 04)',
        cancelButtonText: 'Batal',
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
        preConfirm: () => ({
            rejectReason: document.getElementById('live-over-reason')?.value || 'Kelebihan muatan ULD',
            rejectNote: (document.getElementById('live-over-note')?.value || '').trim()
        })
    });
    if (swRes.isConfirmed && swRes.value) {
        if (wasPaused && typeof togglePauseSimulation === 'function') isSimPaused = false;
        await triggerOverloadReturnAction(jobId, rejectStage, swRes.value.rejectReason, swRes.value.rejectNote);
    }
}

async function triggerOverloadReturnAction(jobId, rejectStage = 6, rejectReason = '', rejectNote = '') {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job || job.returnInProgress || job.returnedToTruck || job._actionLock) return;
    const stg = Number(rejectStage >= 6 ? 6 : 5);
    job._actionLock = true;
    try {
        focusJobById(job.id);
        if (!job.replayOnly && job.cargoId && !String(job.cargoId).startsWith('CRG-DEMO')) {
            try { await job._syncPromise; } catch (e) {}
            const resp = await fetch('api/simulate.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    cargo_id: job.cargoId,
                    stage: stg,
                    action: 'advance',
                    avsec_decision: 'RETURN_TO_TRUCK',
                    load_decision: 'RETURN_TO_TRUCK',
                    actual_weight: job.actualWeightKg || job.weight,
                    reject_reason: rejectReason || 'Kelebihan muatan ULD melebihi batas aman kontainer',
                    reject_note: rejectNote || undefined
                })
            });
            const res = await resp.json();
            if (res.cargo) {
                job.dbStage = Number(res.cargo.current_stage || stg);
                job.dbStatus = res.cargo.status || 'RETURNED_TO_TRUCK';
            }
            if (!res.success && !res.already_returned) {
                addSimLog(`⚠ [LOADMASTER API] ${res.message || 'Gagal memperbarui status retur di server.'}`, true);
            }
            try {
                if (liveChannel) {
                    liveChannel.postMessage({ type: 'DB_STAGE_UPDATED', cargo_id: job.cargoId, stage: job.dbStage, status: job.dbStatus });
                }
                localStorage.setItem('aircargo_db_updated', String(Date.now()));
            } catch (e) {}
        }

        initiateCargoReturnToTruck(job, {
            originStage: Number(job.dbStage >= 5 ? job.dbStage : stg),
            source: 'SCALE',
            rejectReason,
            startPos: job.returnStartPos || undefined
        });
        const reasonTag = rejectReason ? ` · ${rejectReason}` : '';
        addSimLog(`🚛 [RETUR TAHAP ${job.returnOriginStage}] ${job.awb} (${job.truckPlate}) ditolak${reasonTag} — menuju Ruang Karantina 3B → Bay 04!`, true);
        showMilestone('RETUR KE KARANTINA 3B → BAY 04', `${job.awb} tidak layak muat: diarahkan ke Karantina 3B lalu kembali ke ${job.truckPlate}`, 'fa-truck-ramp-box', true);
        syncFocusedCargoData(job);
        renderAgentPanelForJob(job);
        renderLiveQueueHud();
        if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
    } catch (err) {
        console.warn('Overload return err:', err);
        addSimLog(`⚠ [RETUR ERROR] ${err.message}`, true);
    } finally {
        job._actionLock = false;
    }
}

async function promptAndTriggerQuarantineReturn(jobId) {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job || job.returnInProgress || job.returnedToTruck || job._actionLock) return;

    const wasPaused = isSimPaused;
    const swRes = await Swal.fire({
        title: 'Tolak & Kembalikan Barang ke Truk?',
        width: '520px',
        html: `
            <div class="text-xs text-left space-y-3 mt-1">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1">
                    <div class="font-extrabold">⛔ Kargo Tidak Layak Muat Pesawat (${agentEsc(job.awb)})</div>
                    <div>Kargo <strong>${agentEsc(job.name)}</strong> akan dialihkan ke <strong>Reject Return Bay 04</strong> dan dikembalikan ke armada truk <strong>${agentEsc(job.truckPlate)}</strong>.</div>
                </div>
                <div>
                    <label for="live-reject-reason" class="block font-bold text-[#0F2942] mb-1">Alasan Penolakan (Berita Acara AVSEC) <span class="text-rose-500">*</span></label>
                    <select id="live-reject-reason" class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-rose-500">
                        <option value="Dangerous Goods Tak Terdeklarasi (Undeclared DGR)">Dangerous Goods Tak Terdeklarasi (Undeclared DGR)</option>
                        <option value="Anomali X-Ray / Kepadatan Tinggi Mencurigakan (Z-eff Tinggi)">Anomali X-Ray / Kepadatan Tinggi Mencurigakan (Z-eff Tinggi)</option>
                        <option value="Ketidaksesuaian Data Manifes e-AWB & Fisik Kargo">Ketidaksesuaian Data Manifes e-AWB &amp; Fisik Kargo</option>
                        <option value="Kemasan Rusak / Kebocoran Berbahaya">Kemasan Rusak / Kebocoran Berbahaya</option>
                        <option value="Tidak Lolos Uji ETD / Inspeksi Sekunder AVSEC">Tidak Lolos Uji ETD / Inspeksi Sekunder AVSEC</option>
                    </select>
                </div>
                <div>
                    <label for="live-reject-note" class="block font-bold text-[#0F2942] mb-1">Catatan Tambahan Inspektur (Opsional)</label>
                    <input type="text" id="live-reject-note" autocomplete="off" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-slate-800 focus:outline-none focus:border-rose-500" placeholder="Misal: Ditemukan aerosol bertekanan di koli #2">
                </div>
            </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#be123c',
        cancelButtonColor: '#64748b',
        confirmButtonText: '🚛 Ya, Kembalikan ke Truk',
        cancelButtonText: 'Batal',
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
        preConfirm: () => ({
            rejectReason: document.getElementById('live-reject-reason')?.value || 'Tidak layak dimuat ke pesawat',
            rejectNote: (document.getElementById('live-reject-note')?.value || '').trim()
        })
    });

    if (swRes.isConfirmed && swRes.value) {
        if (wasPaused && typeof togglePauseSimulation === 'function') {
            isSimPaused = false;
        }
        await triggerQuarantineAction(jobId, 'RETURN_TO_TRUCK', swRes.value.rejectReason, swRes.value.rejectNote);
    }
}

async function triggerQuarantineAction(jobId, decision, rejectReason = '', rejectNote = '') {
    const job = liveJobs.find(j => j.id === jobId);
    if (!job || job.returnInProgress || job.returnedToTruck || job._actionLock) return;
    const isReturn = (decision === 'RETURN_TO_TRUCK');
    job._actionLock = true;
    try {
        focusJobById(job.id);
        if (!job.replayOnly && job.cargoId && !String(job.cargoId).startsWith('CRG-DEMO')) {
            try { await job._syncPromise; } catch (e) {}
            const resp = await fetch('api/simulate.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    cargo_id: job.cargoId,
                    stage: 4,
                    action: 'advance',
                    avsec_decision: decision,
                    reject_reason: isReturn && rejectReason ? rejectReason : undefined,
                    reject_note: isReturn && rejectNote ? rejectNote : undefined
                })
            });
            const res = await resp.json();
            if (res.cargo) {
                job.dbStage = Number(res.cargo.current_stage || job.dbStage);
                job.dbStatus = res.cargo.status || job.dbStatus;
            }
            if (!res.success && !res.cargo) {
                addSimLog(`⚠ [AVSEC API] ${res.message || 'Gagal memperbarui keputusan karantina di server.'}`, true);
            }
            try {
                if (liveChannel) {
                    liveChannel.postMessage({ type: 'DB_STAGE_UPDATED', cargo_id: job.cargoId, stage: job.dbStage, status: job.dbStatus });
                }
                localStorage.setItem('aircargo_db_updated', String(Date.now()));
            } catch (e) {}
        }

        if (isReturn) {
            initiateCargoReturnToTruck(job, { originStage: 4, source: 'QUARANTINE', rejectReason });
            if (typeof setCameraView === 'function') setCameraView('quarantine');
            const reasonTag = rejectReason ? ` · Alasan: ${rejectReason}` : '';
            addSimLog(`🚨 [REJECT RETURN] Kargo ${job.awb} (${job.truckPlate}) ditolak AVSEC${reasonTag} — memanggil armada ke Reject Return Bay 04!`, true);
            showMilestone('PENGEMBALIAN KE TRUK', `${job.awb} ditolak (${rejectReason || 'tidak layak angkut'}) — jalur Reject Bay 04 aktif`, 'fa-truck-ramp-box', true);
            renderLiveQueueHud();
        } else {
            job.quarantined = false;
            job.finished = false;
            job.releasingFromQuarantine = true;
            job.xrayResult = 'CLEARED';
            job.dbStatus = 'CLEARED';
            job.phase = 4;
            job.progress = 0;
            if (job.cargoRig) {
                job.cargoRig.cBox1.material = MAT.cardboardBox;
                job.cargoRig.cTag.material.color.setHex(0x0CA1AF);
            }
            if (typeof setCameraView === 'function') setCameraView('quarantine');
            addSimLog(`✅ [RILIS SEKUNDER] Kargo ${job.awb} dinyatakan CLEARED di Zona 3B — dialirkan menuju Timbangan & Boeing 777F.`);
            showMilestone('RILIS SEKUNDER CLEARED', `${job.awb} lolos pemeriksaan ETD Zona 3B → Storage & Smart Scale`, 'fa-shield-check', false);
        }

        syncFocusedCargoData(job);
        renderAgentPanelForJob(job);
        renderLiveQueueHud();
        if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
    } catch (err) {
        console.warn('Quarantine decision err:', err);
        addSimLog(`⚠ [AVSEC ERROR] Gagal memproses keputusan karantina: ${err.message}`, true);
    } finally {
        job._actionLock = false;
    }
}

function runFallbackDemoJob() {
    const demoBay = [1, 2, 3].find(b => bayTruckBusy[b] === null) || 2;
    const demoRow = {
        id: 'CRG-DEMO-' + Date.now(),
        awb_number: '126-DEMO-' + Math.floor(100 + Math.random() * 899),
        description: activeCargoData.name || 'Kargo Demo Intermodal',
        commodity_type: activeCargoData.commodity || 'PHARMA',
        quantity: activeCargoData.qty || 40,
        declared_weight_kg: activeCargoData.weight || 350,
        xray_result: activeCargoData.xrayResult || 'CLEARED',
        truck_plate: activeCargoData.truckPlate || 'B 9482 KXA',
        driver_name: activeCargoData.driver || 'Suryadi Pratama',
        dock_slot: 'DOCK-0' + demoBay,
        current_stage: 1,
        status: 'REGISTERED'
    };
    const job = buildJobFromDbRow(demoRow, true);
    attachRigsToJob(job);
    bayTruckBusy[job.bay] = job.id;
    liveJobs.push(job);
    focusJobById(job.id);
    addSimLog(`🎬 [DEMO VISUAL] Memutar simulasi demo di ${job.dockSlot} (${job.truckPlate}).`);
}

// ─────────────────────────────────────────────────────────────────────────────
// EKSEKUSI SIMULASI LIVE
// ─────────────────────────────────────────────────────────────────────────────
function startLiveSimulation() {
    isSimPaused = false;
    simActive = true;

    const bStart = document.getElementById('btn-start-text');
    if (bStart) bStart.textContent = 'SEGARKAN ANTREAN LIVE';
    const bPause = document.getElementById('btn-pause');
    if (bPause) bPause.innerHTML = '<i class="fa-solid fa-pause text-[10px]"></i> <span>Pause</span>';
    const pIcon = document.getElementById('scrub-play-icon');
    if (pIcon) pIcon.className = 'fa-solid fa-pause text-[11px]';

    if (liveJobs.filter(j => !j.finished).length === 0) {
        refreshLiveQueueFromServer(true);
    } else {
        tryDispatchFromQueue();
    }
    showMilestone('TERMINAL LIVE AKTIF', 'Memantau & menjalankan antrean truk serta kargo dari database secara paralel.');
}

function saveToDatabaseApi() {
    // Sinkronisasi DB sekarang dijalankan bertahap otomatis (Stage 1 -> Stage 7) oleh queueDbStageSync pada masing-masing kargo.
}

function resetLiveSimulation(fullReset = true) {
    resetAgentState();
    liveJobs.forEach(disposeJobRigs);
    liveJobs = [];
    pendingDbQueue = [];
    bayTruckBusy[1] = null;
    bayTruckBusy[2] = null;
    bayTruckBusy[3] = null;
    bayTruckBusy[4] = null;
    focusedJobId = null;
    if (fullReset && typeof resetAircraftForNextFlight === 'function') {
        resetAircraftForNextFlight(true);
    }

    simActive = false;
    isSimPaused = false;
    simPhase = 0;
    simProgress = 0;

    truckGroup.visible = false;
    truckGroup.rotation.y = 0;
    truckGroup.position.set(-5.0, 0, -82.0);
    activeCargoGroup.visible = false;
    activeCargoGroup.position.copy(WAYPOINTS.cargoInTrailer);
    palWoodGroup.visible = true;
    palUldGroup.visible = false;

    if (typeof boomInPivot !== 'undefined' && boomInPivot) boomInPivot.rotation.z = 0;
    if (typeof boomOutPivot !== 'undefined' && boomOutPivot) boomOutPivot.rotation.z = 0;
    if (typeof laneSignalInMat !== 'undefined' && laneSignalInMat) laneSignalInMat.color.setHex(0xEF4444);

    if (typeof resetDiverters === 'function') resetDiverters();
    updateScaleDisplayTexture(activeCargoData.weight, activeCargoData.maxWeight, 'IDLE');

    airsideShutter.position.y = 2.1;
    if (hlElevatorGroup) hlElevatorGroup.position.y = 0.55;
    if (updateHighLoaderScissors) updateHighLoaderScissors(0.55);
    if (planeCargoDoorHatch) planeCargoDoorHatch.rotation.z = 0;

    redAlarmStrobe.intensity = 0;
    xrayScanLight.intensity = 0;
    Object.values(xrBeaconMats).forEach(m => m.color.setHex(0x10B981));
    if (typeof rfidBeaconMat !== 'undefined' && rfidBeaconMat) rfidBeaconMat.color.setHex(0x0CA1AF);
    if (typeof rfidScanCurtain !== 'undefined' && rfidScanCurtain) rfidScanCurtain.visible = false;
    if (typeof rfidWaveMesh !== 'undefined' && rfidWaveMesh) rfidWaveMesh.material.opacity = 0;
    if (typeof rfidPointLight !== 'undefined' && rfidPointLight) rfidPointLight.intensity = 0;

    const telemR = document.getElementById('telemetry-rfid');
    if (telemR) {
        telemR.textContent = 'STANDBY';
        telemR.className = 'font-black text-emerald-400 font-mono text-xs';
    }
    const telemXReset = document.getElementById('telemetry-xray');
    if (telemXReset) {
        telemXReset.textContent = 'STANDBY';
        telemXReset.className = 'font-black text-amber-300 font-mono text-xs';
    }
    const tDoor = document.getElementById('telemetry-door');
    if (tDoor) {
        tDoor.textContent = `DOOR CLOSED (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`;
        tDoor.className = 'font-black text-slate-300 font-mono text-xs';
    }
    const tEl = document.getElementById('telemetry-elevator');
    if (tEl) tEl.textContent = '0.55 m';

    if (fullReset) {
        updateStepperUI(1);
        const progEl = document.getElementById('sim-progress-pct');
        if (progEl) progEl.textContent = '0%';
        const pIcon = document.getElementById('scrub-play-icon');
        if (pIcon) pIcon.className = 'fa-solid fa-play text-[11px]';
        const stEl = document.getElementById('hud-stage-name');
        if (stEl) stEl.textContent = 'STANDBY';
        const cTitle = document.getElementById('hud-cargo-title');
        if (cTitle) cTitle.textContent = 'Klik Play untuk memuat & menjalankan antrean live DB.';
        addSimLog('🔄 Simulasi terminal di-reset.');
        renderLiveQueueHud();
    }
    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
}

// ─────────────────────────────────────────────────────────────────────────────
// KAMERA PRESETS DENGAN TRANSISI HALUS (SMOOTH LERP)
// ─────────────────────────────────────────────────────────────────────────────
const targetCamPos = new THREE.Vector3(-38, 32, -45);
const targetCamLook = new THREE.Vector3(12, 3, -2);

function setCameraViewUI(mode) {
    ['cam-follow', 'cam-iso', 'cam-dock', 'cam-rfid', 'cam-xray', 'cam-scale', 'cam-plane', 'cam-toc'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.remove('active');
    });
    const cur = document.getElementById('cam-' + mode);
    if (cur) cur.classList.add('active');
}

function setCameraView(mode) {
    simCameraMode = mode;
    setCameraViewUI(mode);

    if (mode === 'follow' || mode === 'free') {
        isCamTransitioning = false;
        return;
    }

    if (mode === 'iso') {
        smoothCam(-38, 32, -45, 12, 3, -2);
    } else if (mode === 'quarantine') {
        smoothCam(19.0, 2.60, -8.5, 25.0, 1.15, -12.0);
    } else if (mode === 'dock') {
        const camX = Math.min(-18.0, activeBayX - 14.0);
        const lookX = (activeBayX - 5.0) * 0.55;
        smoothCam(camX, 14.0, -76.0, lookX, 1.8, -53.0);
    } else if (mode === 'rfid') {
        smoothCam(3.5, 5.8, -21.0, -5.0, 2.0, -27.5);
    } else if (mode === 'xray') {
        smoothCam(-25.0, 17.5, -31.5, 1.5, 1.4, -15.5);
    } else if (mode === 'scale') {
        smoothCam(20, 12, -6, 35, 2, 8);
    } else if (mode === 'plane') {
        smoothCam(41, 17.5, -24, 74, 5.2, 12);
    } else if (mode === 'flight') {
        isCamTransitioning = false;
    } else if (mode === 'toc') {
        smoothCam(-20.0, 7.5, 14.0, -32.0, 4.2, 22.5);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// SISTEM MUATAN PALKA BOEING 777F (6 SLOT ULD) & ANIMASI LEPAS LANDAS PENUH
// ─────────────────────────────────────────────────────────────────────────────
function isCargoActivelyLoadingIntoAircraft() {
    if (typeof liveJobs === 'undefined' || !Array.isArray(liveJobs)) return false;
    return liveJobs.some(j =>
        !j.finished &&
        !j.overloadHold &&
        !j.overloadRejected &&
        !j.isReturning &&
        j.phase === 6 &&
        j.progress >= 0.17 &&
        j.cargoRig &&
        j.cargoRig.group &&
        j.cargoRig.group.visible
    );
}

function renderPlaneLoadHud() {
    const cnt = planeLoadedItems.length;
    const pct = Math.min(100, Math.round((cnt / PLANE_MAX_SLOTS) * 100));
    const totalWt = planeLoadedItems.reduce((sum, it) => sum + (Number(it.weight) || 0), 0);
    const isFull = (cnt >= PLANE_MAX_SLOTS);
    const inFlight = ['PREP_DEPART', 'TAXI_ROLL', 'ROTATE_CLIMB', 'AIRBORNE_DONE'].includes(planeFlightState);

    const badgeEl = document.getElementById('plane-load-slot-badge');
    const barEl = document.getElementById('plane-load-progress-bar');
    const statusEl = document.getElementById('plane-load-status-text');
    const wtEl = document.getElementById('plane-load-weight-text');
    const pillsEl = document.getElementById('plane-slot-pills');
    const listEl = document.getElementById('plane-loaded-list-summary');
    const btnTakeoff = document.getElementById('btn-plane-takeoff');
    const btnAdd1 = document.getElementById('btn-quick-load-1');
    const btnFill = document.getElementById('btn-fill-plane-full');

    if (badgeEl) {
        if (planeFlightState === 'AIRBORNE_DONE') {
            badgeEl.textContent = `TERBANG · ${cnt}/${PLANE_MAX_SLOTS} ULD`;
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-mono font-black bg-emerald-500/25 text-emerald-200 border border-emerald-400/50';
        } else if (isFull) {
            badgeEl.textContent = `${cnt} / ${PLANE_MAX_SLOTS} PENUH (100%)`;
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-mono font-black bg-emerald-500/30 text-emerald-200 border border-emerald-400/60 animate-pulse';
        } else {
            badgeEl.textContent = `${cnt} / ${PLANE_MAX_SLOTS} ULD (${pct}%)`;
            badgeEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-mono font-black bg-sky-500/20 text-sky-200 border border-sky-400/40';
        }
    }

    if (barEl) {
        barEl.style.width = pct + '%';
        barEl.className = isFull
            ? 'h-full bg-gradient-to-r from-emerald-400 to-sky-300 transition-all duration-300'
            : 'h-full bg-gradient-to-r from-sky-400 via-[#1E4E79] to-emerald-400 transition-all duration-300';
    }

    if (wtEl) wtEl.textContent = `${Math.round(totalWt).toLocaleString('id-ID')} kg`;

    if (statusEl) {
        if (planeFlightState === 'PREP_DEPART') {
            statusEl.textContent = 'Pintu ditutup & High-Loader mundur...';
            statusEl.className = 'text-amber-300 font-sans font-bold truncate';
        } else if (planeFlightState === 'TAXI_ROLL' || planeFlightState === 'ROTATE_CLIMB') {
            statusEl.textContent = '🛫 Boeing 777F sedang lepas landas di RWY 36L!';
            statusEl.className = 'text-sky-300 font-sans font-bold truncate';
        } else if (planeFlightState === 'AIRBORNE_DONE') {
            statusEl.textContent = '✓ Pesawat telah mengudara menuju tujuan!';
            statusEl.className = 'text-emerald-300 font-sans font-bold truncate';
        } else if (planeFlightState === 'COUNTDOWN') {
            statusEl.textContent = `PENUH 6/6! Lepas landas otomatis dalam ${Math.max(1, Math.ceil(planeTakeoffCountdown))} dtk...`;
            statusEl.className = 'text-emerald-300 font-sans font-bold truncate';
        } else if (isFull) {
            statusEl.textContent = '✓ PALKA PENUH (6/6)! Siap lepas landas!';
            statusEl.className = 'text-emerald-300 font-sans font-bold truncate';
        } else {
            const left = PLANE_MAX_SLOTS - cnt;
            statusEl.textContent = isFillingPlaneAuto
                ? `Mengisi palka... (${cnt}/${PLANE_MAX_SLOTS} slot terisi)`
                : `Menunggu ${left} ULD lagi agar palka penuh`;
            statusEl.className = 'text-slate-300 font-sans font-semibold truncate';
        }
    }

    if (pillsEl) {
        pillsEl.innerHTML = PLANE_ULD_SLOTS.map((s, idx) => {
            const loaded = planeLoadedItems[idx];
            if (loaded) {
                return `<div class="py-1 rounded bg-emerald-500/25 border border-emerald-400/60 text-emerald-200 font-black" title="Slot ${s.slot} (${s.label}): ${agentEsc(loaded.awb)} · ${loaded.weight} kg">✓ S${s.slot}</div>`;
            }
            return `<div class="py-1 rounded bg-slate-900/90 border border-slate-700 text-slate-500" title="Slot ${s.slot} (${s.label}): Kosong">S${s.slot}</div>`;
        }).join('');
    }

    if (listEl) {
        if (cnt > 0) {
            listEl.classList.remove('hidden');
            listEl.innerHTML = planeLoadedItems.map((it, i) => `
                <div class="flex items-center justify-between px-1.5 py-0.5 rounded bg-slate-900/70 border border-emerald-500/25 text-[8.5px]">
                    <span class="truncate text-emerald-200 font-mono">S${i + 1}: ${agentEsc(it.awb)} · ${agentEsc(it.name)}</span>
                    <span class="font-mono text-amber-300 font-bold flex-shrink-0 ml-1">${Math.round(it.weight)} kg</span>
                </div>
            `).join('');
        } else {
            listEl.classList.add('hidden');
            listEl.innerHTML = '';
        }
    }

    if (btnAdd1) btnAdd1.disabled = isFull || inFlight;
    if (btnFill) btnFill.disabled = isFull || inFlight;
    if (btnTakeoff) {
        if (planeFlightState === 'AIRBORNE_DONE') {
            btnTakeoff.className = 'w-full px-2.5 py-1.5 rounded-lg bg-gradient-to-r from-[#1E4E79] to-[#A1D0F7] hover:from-[#A1D0F7] hover:to-[#1E4E79] text-white font-black text-[10px] shadow-lg transition-all flex items-center justify-center gap-1.5 cursor-pointer';
            btnTakeoff.innerHTML = '<i class="fa-solid fa-plane-arrival"></i><span>Panggil Pesawat Baru (Stand 12R)</span>';
        } else if (inFlight) {
            btnTakeoff.className = 'w-full px-2.5 py-1.5 rounded-lg bg-sky-600/80 text-white font-black text-[10px] shadow transition-all flex items-center justify-center gap-1.5 cursor-not-allowed';
            btnTakeoff.innerHTML = '<i class="fa-solid fa-jet-fighter-up animate-pulse"></i><span>Boeing 777F Sedang Terbang...</span>';
        } else if (isFull) {
            btnTakeoff.className = 'w-full px-2.5 py-1.5 rounded-lg bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-400 hover:to-sky-400 text-slate-950 font-black text-[10px] shadow-lg shadow-emerald-500/30 transition-all flex items-center justify-center gap-1.5 cursor-pointer animate-pulse';
            btnTakeoff.innerHTML = '<i class="fa-solid fa-plane-departure"></i><span>TERBANGKAN BOEING 777F SEKARANG (PENUH 6/6)</span>';
        } else {
            btnTakeoff.className = 'w-full px-2.5 py-1.5 rounded-lg bg-slate-700/80 hover:bg-slate-600 text-slate-200 border border-white/15 font-black text-[10px] shadow transition-all flex items-center justify-center gap-1.5 cursor-pointer';
            btnTakeoff.innerHTML = `<i class="fa-solid fa-plane-departure"></i><span>Terbangkan Pesawat (Belum Penuh ${cnt}/${PLANE_MAX_SLOTS})</span>`;
        }
    }
}

let activeAircraftFlightId = null;
let activeAircraftFlightNum = 'GA-777F';

function hydrateAircraftHoldFromServer(holdState, isInitialHydration = false) {
    if (!holdState || !Array.isArray(holdState.slots) || !planeStowedMeshGroup) return;

    const flightChanged = (activeAircraftFlightId !== null && activeAircraftFlightId !== holdState.flight_id);
    const serverSlotNos = new Set(holdState.slots.map(s => Number(s.slot_no || 0)));
    const serverCargoIds = new Set(holdState.slots.map(s => s.cargo_id).filter(Boolean));
    const settledItemsCount = planeLoadedItems.filter(it => it && it.slideProgress >= 1.0).length;
    const holdClearedInDb = (holdState.slots.length === 0 && planeLoadedItems.some(it => it && !!it.cargoId && it.slideProgress >= 1.0));
    const holdRemovedInDb = (settledItemsCount > holdState.slots.length) || planeLoadedItems.some((it, idx) => {
        if (!it || it.slideProgress < 1.0) return false;
        if (it.cargoId && !serverCargoIds.has(it.cargoId)) return true;
        if (it.cargoId && !serverSlotNos.has(idx + 1)) return true;
        return false;
    });
    activeAircraftFlightId = holdState.flight_id || null;
    activeAircraftFlightNum = holdState.flight_number || 'GA-777F';

    if (flightChanged || holdClearedInDb || holdRemovedInDb) {
        planeLoadedItems = [];
        while (planeStowedMeshGroup.children.length > 0) {
            planeStowedMeshGroup.remove(planeStowedMeshGroup.children[0]);
        }
        planeSlotMarkers.forEach(m => m.updateDecal(false, '', 0));
    }

    holdState.slots.forEach((slotRow) => {
        const slotIdx = Math.max(0, Math.min(PLANE_MAX_SLOTS - 1, Number(slotRow.slot_no || 1) - 1));
        if (planeLoadedItems[slotIdx]) return;
        const alreadyByCargo = slotRow.cargo_id && planeLoadedItems.some(it => it.cargoId === slotRow.cargo_id);
        if (alreadyByCargo) return;
        // Jika ULD masih sedang meluncur masuk lewat High-Loader di 3D, tunggu animasinya selesai agar tidak tampil ganda
        const animatingIntoPlane = slotRow.cargo_id && liveJobs.some(j => j.cargoId === slotRow.cargo_id && !j.finished && j.phase <= 6);
        if (animatingIntoPlane) return;

        const slotDef = PLANE_ULD_SLOTS[slotIdx];
        if (!slotDef) return;

        const cargoWt = Number(slotRow.weight_kg || 380);
        const uldCode = slotRow.uld_code || ('AKE ' + (14900 + slotIdx * 113) + ' GA');

        const uldMesh = createAuthenticAkeUld({
            code: uldCode,
            flight: activeAircraftFlightNum,
            dest: 'SIN/AMS',
            tare: '75 KG',
            maxGross: '1588 KG'
        });
        uldMesh.position.set(slotDef.x, 3.85, slotDef.z);
        planeStowedMeshGroup.add(uldMesh);

        const rec = {
            slot: slotDef.slot,
            label: slotDef.label,
            cargoId: slotRow.cargo_id || null,
            awb: slotRow.awb_number || ('126-' + (880000 + slotIdx)),
            name: slotRow.description || 'Kargo Kontainer ULD',
            weight: cargoWt,
            mesh: uldMesh,
            slideProgress: 1.0,
            startX: slotDef.x,
            startZ: slotDef.z,
            targetX: slotDef.x,
            targetZ: slotDef.z
        };
        planeLoadedItems[slotIdx] = rec;

        if (planeSlotMarkers[slotIdx]) {
            planeSlotMarkers[slotIdx].updateDecal(true, rec.awb, cargoWt);
        }
    });

    // Padatkan index array bila slot berurutan
    planeLoadedItems = planeLoadedItems.filter(Boolean);

    if (isInitialHydration && planeLoadedItems.length > 0 && !window._notedHydratedHoldIds?.[activeAircraftFlightId]) {
        window._notedHydratedHoldIds = window._notedHydratedHoldIds || {};
        window._notedHydratedHoldIds[activeAircraftFlightId] = true;
        addSimLog(`✈️ [PALKA PERSISTEN] Dipulihkan ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} slot ULD di ${activeAircraftFlightNum} (${Math.round(holdState.total_weight_kg || 0)} kg) dari Database.`);
    }

    const activelyLoading = isCargoActivelyLoadingIntoAircraft();
    const tDoor = document.getElementById('telemetry-door');
    if (tDoor && planeFlightState === 'LOADING') {
        if (planeLoadedItems.length >= PLANE_MAX_SLOTS) {
            tDoor.textContent = `FULL (${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS})`;
            tDoor.className = 'font-black text-emerald-400 font-mono';
        } else if (!activelyLoading) {
            const doorClosed = !planeCargoDoorHatch || Math.abs(planeCargoDoorHatch.rotation.z) < 0.02;
            tDoor.textContent = doorClosed
                ? `DOOR CLOSED (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`
                : `CLOSING (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`;
            tDoor.className = doorClosed
                ? 'font-black text-slate-300 font-mono'
                : 'font-black text-amber-300 font-mono';
        }
    }
    if (planeCargoDoorHatch && planeFlightState === 'LOADING' && planeLoadedItems.length >= PLANE_MAX_SLOTS && !activelyLoading) {
        planeCargoDoorHatch.rotation.z = 0;
    }

    renderPlaneLoadHud();
}

async function persistDemoHoldSlotToServer(job) {
    try {
        const resp = await fetch('api/simulate.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'load_aircraft_slot',
                cargo_id: null,
                awb_number: job.awb,
                description: job.name,
                weight_kg: Number(job.actualWeightKg || job.weight || 420),
                is_demo: 1,
                reject_if_full: 1
            })
        });
        const res = await resp.json();
        if (res && res.aircraft_hold) {
            activeAircraftFlightId = res.aircraft_hold.flight_id || activeAircraftFlightId;
        }
    } catch (err) {
        console.warn('Demo slot persist error:', err);
    }
}

function loadCargoIntoPlaneHold(job) {
    if (!job || !planeStowedMeshGroup) return false;
    if (job.cargoId && !String(job.id).startsWith('QUICK-LOAD-') && planeLoadedItems.some(it => it.cargoId === job.cargoId)) {
        return true;
    }
    if (planeLoadedItems.length >= PLANE_MAX_SLOTS) return false;
    if (planeFlightState !== 'LOADING') return false;

    const slotIdx = planeLoadedItems.length;
    const slotDef = PLANE_ULD_SLOTS[slotIdx];
    const cargoWt = Number(job.actualWeightKg || job.weight || 380);
    const uldCode = 'AKE ' + (14900 + slotIdx * 113) + ' GA';

    const uldMesh = createAuthenticAkeUld({
        code: uldCode,
        flight: activeAircraftFlightNum || 'GA-777F',
        dest: 'SIN/AMS',
        tare: '75 KG',
        maxGross: '1588 KG'
    });
    uldMesh.position.set(-2.5, 3.85, 8.0);
    planeStowedMeshGroup.add(uldMesh);

    const record = {
        slot: slotDef.slot,
        label: slotDef.label,
        cargoId: (!job.cargoId || String(job.id).startsWith('QUICK-LOAD-')) ? null : job.cargoId,
        awb: job.awb || ('126-' + (880000 + slotIdx)),
        name: job.name || 'Kargo Kontainer ULD',
        weight: cargoWt,
        mesh: uldMesh,
        slideProgress: 0,
        startX: -2.5,
        startZ: 8.0,
        targetX: slotDef.x,
        targetZ: slotDef.z
    };
    planeLoadedItems.push(record);

    if (String(job.id).startsWith('QUICK-LOAD-') || !job.cargoId || job.cargoId === 'CRG-DEMO') {
        persistDemoHoldSlotToServer(job);
    }

    if (planeSlotMarkers[slotIdx]) {
        planeSlotMarkers[slotIdx].updateDecal(true, record.awb, cargoWt);
    }

    const totalDone = planeLoadedItems.length;
    if (totalDone >= PLANE_MAX_SLOTS) {
        isFillingPlaneAuto = false;
        planeFlightState = 'COUNTDOWN';
        planeTakeoffCountdown = 4.5;
        playSound('pass');
        const tDoor = document.getElementById('telemetry-door');
        if (tDoor) {
            tDoor.textContent = 'FULL (6/6 ULD)';
            tDoor.className = 'font-black text-emerald-400 font-mono';
        }
        addSimLog(`🛫 [PALKA PENUH 6/6] Seluruh ${PLANE_MAX_SLOTS} slot palka ${activeAircraftFlightNum} terisi penuh (${Math.round(planeLoadedItems.reduce((a, b) => a + b.weight, 0))} kg)! Pesawat siap lepas landas!`, true);
        showMilestone('KARGO PESAWAT PENUH (6/6 ULD)!', `Palka ${activeAircraftFlightNum} 100% terisi — bersiap menutup pintu & lepas landas!`, 'fa-plane-departure', true);
    }

    renderPlaneLoadHud();
    return true;
}

function createQuickPlaneDemoJob(quickMode = true) {
    const usedDemo = planeLoadedItems.length + liveJobs.filter(j => !j.finished && j.phase === 6).length;
    const samples = [
        { name: 'Farmasi Cold-Chain Vaksin', comm: 'PHARMA', wt: 420 },
        { name: 'Modul Avionik & Semikonduktor', comm: 'VALUABLE', wt: 680 },
        { name: 'Tekstil Garmen Ekspor Bali', comm: 'GENERAL_CARGO', wt: 510 },
        { name: 'Fillet Tuna Segar Premium', comm: 'PERISHABLE', wt: 590 },
        { name: 'Suku Cadang Turbin Energi', comm: 'GENERAL_CARGO', wt: 840 },
        { name: 'Perangkat Optik Presisi', comm: 'VALUABLE', wt: 465 }
    ];
    const sp = samples[usedDemo % samples.length];
    const demoBay = 2;
    const demoRow = {
        id: 'QUICK-LOAD-' + Date.now() + '-' + Math.floor(Math.random() * 99),
        awb_number: '126-' + Math.floor(10000000 + Math.random() * 89999999),
        description: sp.name,
        commodity_type: sp.comm,
        quantity: 25 + (usedDemo * 5),
        declared_weight_kg: sp.wt,
        actual_weight_kg: sp.wt,
        xray_result: 'CLEARED',
        truck_plate: 'ULD-TRANSFER-' + (usedDemo + 1),
        driver_name: 'Airside Loader Ops',
        dock_slot: 'DOCK-02',
        current_stage: 5,
        status: 'CLEARED'
    };
    const job = buildJobFromDbRow(demoRow, true);
    attachRigsToJob(job);
    job.truckRig.group.visible = false;
    job.phase = 5;
    job.progress = quickMode ? 0.62 : 0.25;
    job.quickLoadBoost = !!quickMode;
    job.stage5Started = true;
    job.stage6Started = true;
    job.loadmasterApplied = true;
    job.cargoRig.group.visible = true;
    job.cargoRig.palWoodGroup.visible = false;
    job.cargoRig.palUldGroup.visible = true;
    job.cargoRig.group.position.set(22.0, 0.65, 8.0);
    liveJobs.push(job);
    focusJobById(job.id);
    if (!['plane', 'flight', 'free'].includes(simCameraMode)) {
        setCameraView('plane');
    }
    addSimLog(`📦 [MUAT KE PESAWAT] ${job.awb} (${job.name} · ${sp.wt} kg) menuju Timbangan & High-Loader 777F.`);
    return job;
}

function spawnQuickLoadCargo(count = 1) {
    if (planeFlightState !== 'LOADING') {
        showMilestone('PESAWAT SEDANG TERBANG / PENUH', 'Tunggu atau panggil pesawat baru terlebih dahulu.', 'fa-plane', true);
        return;
    }
    const inFlightSlots = planeLoadedItems.length + liveJobs.filter(j => !j.finished && (j.phase === 6 || j.quickLoadBoost)).length;
    if (inFlightSlots >= PLANE_MAX_SLOTS) {
        addSimLog(`ℹ️ [PALKA PENUH] Slot pemuatan sudah mencapai ${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS}.`);
        return;
    }
    isSimPaused = false;
    simActive = true;
    const scaleOrLoaderBusy = liveJobs.some(j => !j.finished && (j.phase === 6 || (j.phase === 5 && j.quickLoadBoost)));
    if (!scaleOrLoaderBusy) {
        createQuickPlaneDemoJob(true);
    } else if (count >= 1) {
        isFillingPlaneAuto = true;
    }
    renderLiveQueueHud();
    renderPlaneLoadHud();
}

function fillAircraftToFull() {
    if (planeFlightState !== 'LOADING') {
        showMilestone('PESAWAT TIDAK DALAM MODE LOADING', 'Reset atau panggil pesawat baru untuk mengisi palka lagi.', 'fa-plane', true);
        return;
    }
    if (planeLoadedItems.length >= PLANE_MAX_SLOTS) {
        triggerAircraftTakeoff(true);
        return;
    }
    isSimPaused = false;
    simActive = true;
    isFillingPlaneAuto = true;
    autoFillTimer = 0;
    setCameraView('plane');
    addSimLog(`⚡ [ISI PENUH OTOMATIS] Memuat barang secara berurutan ke Boeing 777F hingga penuh (${PLANE_MAX_SLOTS} slot ULD)...`);
    const anyQuickActive = liveJobs.some(j => !j.finished && (j.phase === 6 || j.quickLoadBoost));
    if (!anyQuickActive) {
        createQuickPlaneDemoJob(true);
    }
    renderPlaneLoadHud();
}

function onTakeoffButtonClick() {
    if (planeFlightState === 'AIRBORNE_DONE') {
        resetAircraftForNextFlight(false);
        return;
    }
    if (planeLoadedItems.length < PLANE_MAX_SLOTS) {
        const kurang = PLANE_MAX_SLOTS - planeLoadedItems.length;
        showMilestone(
            'MUATAN PESAWAT BELUM PENUH!',
            `Baru ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} slot terisi (${kurang} slot kosong). Klik "Isi Penuh (6/6)" sebelum terbang!`,
            'fa-triangle-exclamation',
            true
        );
        addSimLog(`⚠ [TAXI DITAHAN] Pesawat belum boleh terbang: muatan baru ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} slot ULD.`, true);
        return;
    }
    triggerAircraftTakeoff(true);
}

function triggerAircraftTakeoff(forceNow = false) {
    if (planeLoadedItems.length < PLANE_MAX_SLOTS) return;
    if (['PREP_DEPART', 'TAXI_ROLL', 'ROTATE_CLIMB', 'AIRBORNE_DONE'].includes(planeFlightState)) return;
    isSimPaused = false;
    isFillingPlaneAuto = false;
    planeFlightState = 'PREP_DEPART';
    planeFlightTimer = 0;
    planeTakeoffCountdown = 0;
    simCameraMode = 'flight';
    if (typeof setCameraViewUI === 'function') setCameraViewUI('plane');
    playSound('takeoff');
    addSimLog(`🛫 [CLEAR FOR TAKEOFF] Boeing 777F penuh (${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS} ULD) — menutup palka & bersiap lepas landas di RWY 36L!`, true);
    showMilestone('CLEAR FOR TAKEOFF · BOEING 777F', 'Pintu palka ditutup — High-Loader mundur — menuju landasan RWY 36L!', 'fa-plane-departure');
    renderPlaneLoadHud();
}

function resetAircraftForNextFlight(silent = false) {
    isFillingPlaneAuto = false;
    planeFlightState = 'LOADING';
    planeFlightTimer = 0;
    planeTakeoffCountdown = 0;
    planeFanRpm = 15.0;
    planeLoadedItems = [];
    if (planeStowedMeshGroup) {
        while (planeStowedMeshGroup.children.length > 0) {
            planeStowedMeshGroup.remove(planeStowedMeshGroup.children[0]);
        }
    }
    planeSlotMarkers.forEach(m => m.updateDecal(false, '', 0));
    if (boeingPlaneGroup) {
        boeingPlaneGroup.visible = true;
        boeingPlaneGroup.position.set(74, 0, 0);
        boeingPlaneGroup.rotation.set(0, 0, 0);
    }
    if (highLoaderGroup) highLoaderGroup.position.set(63, 0, 8);
    if (hlElevatorGroup) hlElevatorGroup.position.y = 0.55;
    if (updateHighLoaderScissors) updateHighLoaderScissors(0.55);
    if (planeCargoDoorHatch) planeCargoDoorHatch.rotation.z = 0;
    if (planeStandPropsGroup) planeStandPropsGroup.visible = true;
    if (apronMarshalGroup) apronMarshalGroup.position.set(74.0, 0, -13.4);
    const tDoor = document.getElementById('telemetry-door');
    if (tDoor) {
        tDoor.textContent = 'DOOR CLOSED (0/6)';
        tDoor.className = 'font-black text-slate-300 font-mono';
    }
    if (!silent) {
        fetch('api/simulate.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'aircraft_new_flight' })
        })
        .then(r => r.json())
        .then(res => {
            if (res && res.aircraft_hold) {
                activeAircraftFlightId = res.aircraft_hold.flight_id || null;
                activeAircraftFlightNum = res.aircraft_hold.flight_number || 'GA-777F';
                hydrateAircraftHoldFromServer(res.aircraft_hold, false);
            }
        })
        .catch(() => {});
        setCameraView('plane');
        addSimLog('🛬 [STAND 12R READY] Pesawat Boeing 777F kosong (0/6 ULD) tiba di Stand 12R — siap menerima pemuatan baru.');
        showMilestone('PESAWAT BARU SIAP MUAT', 'Stand 12R siap menerima 6 kontainer ULD baru (0/6).');
    }
    renderPlaneLoadHud();
}

function updateAircraftFlightState(dt) {
    // 1. Geser halus ULD yang baru masuk ke slot targetnya di dalam palka pesawat
    for (let i = 0; i < planeLoadedItems.length; i++) {
        const it = planeLoadedItems[i];
        if (it.slideProgress < 1.0 && it.mesh) {
            it.slideProgress = Math.min(1.0, it.slideProgress + dt * 1.15);
            const u = easeInOutQuad(it.slideProgress);
            if (it.slideProgress < 0.45) {
                const subU = easeInOutQuad(it.slideProgress / 0.45);
                it.mesh.position.set(THREE.MathUtils.lerp(it.startX, it.targetX, subU), 3.85, it.startZ);
            } else {
                const subU = easeInOutQuad((it.slideProgress - 0.45) / 0.55);
                it.mesh.position.set(it.targetX, 3.85, THREE.MathUtils.lerp(it.startZ, it.targetZ, subU));
            }
        }
    }

    // 2. Pengisian berurutan otomatis ketika tombol "Isi Penuh (6/6)" ditekan
    if (isFillingPlaneAuto && planeFlightState === 'LOADING') {
        autoFillTimer += dt;
        const activeCount = planeLoadedItems.length + liveJobs.filter(j => !j.finished && (j.phase === 6 || j.quickLoadBoost)).length;
        if (activeCount >= PLANE_MAX_SLOTS) {
            isFillingPlaneAuto = false;
        } else {
            const busyLoaderOrQuick = liveJobs.some(j => !j.finished && (j.phase === 6 || j.quickLoadBoost));
            if (!busyLoaderOrQuick && autoFillTimer >= 0.25) {
                autoFillTimer = 0;
                createQuickPlaneDemoJob(true);
            }
        }
    }

    // 3. Countdown otomatis sebelum lepas landas begitu palka penuh 6/6
    if (planeFlightState === 'COUNTDOWN') {
        planeTakeoffCountdown -= dt;
        if (Math.ceil(planeTakeoffCountdown + dt) !== Math.ceil(planeTakeoffCountdown)) {
            renderPlaneLoadHud();
        }
        if (planeTakeoffCountdown <= 0) {
            triggerAircraftTakeoff(true);
        }
        return;
    }

    if (!boeingPlaneGroup) return;

    // 4. Fase Persiapan Keberangkatan (Tutup pintu palka, High-Loader mundur, Chocks & Marshaller menyingkir)
    if (planeFlightState === 'PREP_DEPART') {
        planeFlightTimer += dt;
        const u = Math.min(1.0, planeFlightTimer / 2.2);
        const smoothU = easeInOutCubic(u);
        if (planeCargoDoorHatch && planeCargoDoorHatch.rotation.z < 0) {
            planeCargoDoorHatch.rotation.z = Math.abs(planeCargoDoorHatch.rotation.z) < 0.005
                ? 0
                : THREE.MathUtils.lerp(planeCargoDoorHatch.rotation.z, 0, Math.min(1, dt * 4.5));
        }
        if (hlElevatorGroup) {
            const elevY = THREE.MathUtils.lerp(hlElevatorGroup.position.y, 0.55, Math.min(1, dt * 4.5));
            hlElevatorGroup.position.y = elevY;
            if (updateHighLoaderScissors) updateHighLoaderScissors(elevY);
        }
        if (highLoaderGroup) {
            highLoaderGroup.position.x = THREE.MathUtils.lerp(63.0, 57.5, smoothU);
        }
        if (planeStandPropsGroup) planeStandPropsGroup.visible = false;
        if (apronMarshalGroup) {
            apronMarshalGroup.position.x = THREE.MathUtils.lerp(apronMarshalGroup.position.x, 62.5, Math.min(1, dt * 3.0));
        }
        planeFanRpm = THREE.MathUtils.lerp(15.0, 48.0, smoothU);

        if (simCameraMode === 'flight' && !isUserInteracting) {
            camera.position.lerp(new THREE.Vector3(44, 16, -24), dt * 2.4);
            controls.target.lerp(new THREE.Vector3(74, 5.2, 4), dt * 2.4);
        }

        const tDoor = document.getElementById('telemetry-door');
        if (tDoor) {
            const locked = !planeCargoDoorHatch || Math.abs(planeCargoDoorHatch.rotation.z) < 0.02;
            tDoor.textContent = locked ? `DOOR LOCKED (${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS})` : 'CLOSING (' + Math.round(u * 100) + '%)';
            tDoor.className = locked ? 'font-black text-emerald-400 font-mono' : 'font-black text-amber-300 font-mono';
        }

        if (u >= 1.0) {
            planeFlightState = 'TAXI_ROLL';
            planeFlightTimer = 0;
            renderPlaneLoadHud();
            addSimLog('🚀 [TAKEOFF ROLL] Boeing 777F mempercepat laju di Runway 36L...');
        }
    }
    // 5. Fase Akselerasi di Runway (-Z)
    else if (planeFlightState === 'TAXI_ROLL') {
        planeFlightTimer += dt;
        const dur = 5.8;
        const u = Math.min(1.0, planeFlightTimer / dur);
        const prevZ = boeingPlaneGroup.position.z;
        const nextZ = -215.0 * (u * u);
        const stepDist = Math.abs(nextZ - prevZ);
        boeingPlaneGroup.position.z = nextZ;
        planeFanRpm = THREE.MathUtils.lerp(48.0, 72.0, u);

        // Putar seluruh roda pendarat NLG & MLG sesuai laju landasan
        if (planeGearWheels.length && stepDist > 0) {
            planeGearWheels.forEach(w => { w.mesh.rotation.x -= stepDist / (w.radius || 0.6); });
        }

        if (simCameraMode === 'flight' && !isUserInteracting) {
            const pPos = boeingPlaneGroup.position;
            camera.position.lerp(new THREE.Vector3(pPos.x - 32, 14.5, pPos.z + 36), dt * 3.2);
            controls.target.lerp(new THREE.Vector3(pPos.x, 5.5, pPos.z - 10), dt * 3.5);
        }

        const tDoor = document.getElementById('telemetry-door');
        if (tDoor) {
            tDoor.textContent = `ROLL ${Math.round(u * 165)} KT`;
            tDoor.className = 'font-black text-sky-300 font-mono';
        }

        if (u >= 1.0) {
            planeFlightState = 'ROTATE_CLIMB';
            planeFlightTimer = 0;
            playSound('takeoff');
            addSimLog('✈️ [AIRBORNE] Boeing 777F Rotate (VR)! Pesawat mengudara dari Bandara.');
            showMilestone('BOEING 777F LEPAS LANDAS!', 'Seluruh 6/6 ULD berhasil diterbangkan dengan aman!', 'fa-plane-up');
            renderPlaneLoadHud();
        }
    }
    // 6. Fase Rotasi Hidung (+X Pitch UP ke -Z) & Terbang Menanjak ke Langit
    else if (planeFlightState === 'ROTATE_CLIMB') {
        planeFlightTimer += dt;
        const dur = 9.0;
        const u = Math.min(1.0, planeFlightTimer / dur);
        const rotU = Math.min(1.0, planeFlightTimer / 2.2);

        // Positive rotation.x mengangkat hidung (-Z) naik ke (+Y)
        boeingPlaneGroup.rotation.x = THREE.MathUtils.lerp(0, 0.21, easeOutQuad(rotU));
        boeingPlaneGroup.rotation.z = THREE.MathUtils.lerp(0, 0.045, easeInOutQuad(u));
        boeingPlaneGroup.position.z = -215.0 - (planeFlightTimer * 68.0);
        boeingPlaneGroup.position.y = Math.pow(u, 1.45) * 145.0;
        planeFanRpm = 76.0;

        if (simCameraMode === 'flight' && !isUserInteracting) {
            const pPos = boeingPlaneGroup.position;
            camera.position.lerp(new THREE.Vector3(pPos.x - 36, Math.max(16, pPos.y + 10), pPos.z + 44), dt * 3.0);
            controls.target.lerp(new THREE.Vector3(pPos.x, pPos.y + 4, pPos.z - 12), dt * 3.2);
        }

        const tDoor = document.getElementById('telemetry-door');
        if (tDoor) {
            tDoor.textContent = `ALT +${Math.round(boeingPlaneGroup.position.y * 3.28)} FT`;
            tDoor.className = 'font-black text-emerald-300 font-mono';
        }

        if (u >= 1.0) {
            planeFlightState = 'AIRBORNE_DONE';
            boeingPlaneGroup.visible = false;
            renderPlaneLoadHud();
            if (simCameraMode === 'flight') {
                setCameraView('plane');
            }
            fetch('api/simulate.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'aircraft_depart' })
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.aircraft_hold) {
                    activeAircraftFlightId = res.aircraft_hold.flight_id || activeAircraftFlightId;
                    activeAircraftFlightNum = res.aircraft_hold.flight_number || activeAircraftFlightNum;
                }
            })
            .catch(() => {});
            addSimLog('☁️ [FLIGHT DEPARTED] Boeing 777F telah terbang meninggalkan terminal. Klik "Panggil Pesawat Baru" untuk muat kloter berikutnya.');
        }
    }
}

function resetCameraAngle() {
    setCameraView('iso');
}

function smoothCam(px, py, pz, tx, ty, tz) {
    targetCamPos.set(px, py, pz);
    targetCamLook.set(tx, ty, tz);
    isCamTransitioning = true;
}

function jumpToProcessStep(stepNum) {
    const step = Math.min(6, Math.max(1, Number(stepNum || 1)));
    const fj = getFocusedJob();

    if (!fj) {
        runFallbackDemoJob();
    }

    const job = getFocusedJob();
    if (!job) return;

    if (!job.replayOnly) {
        // Kargo DB real tetap berjalan sesuai urutan tahap linear 1..7 agar konsisten dengan database; arahkan kamera saja.
        const camMap = { 1: 'dock', 2: 'rfid', 3: 'xray', 4: 'xray', 5: 'scale', 6: 'plane' };
        setCameraView(camMap[step] || 'iso');
        addSimLog(`📷 [KAMERA TAHAP ${step}] Mengarahkan sudut pandang ke stasiun Tahap ${step} (Antrean DB ${job.awb} berjalan berurutan).`);
        return;
    }

    isSimPaused = false;
    simActive = true;
    job.phase = step;
    job.progress = 0;
    job.finished = false;
    if (job.replayOnly) {
        job.avsecApplied = true;
        job.loadmasterApplied = true;
    }
    const bayX = BAY_X_COORDS[job.bay] ?? -5.0;

    if (step === 1) {
        job.truckState = 'APPROACH';
        job.truckRig.group.visible = true;
        job.truckRig.group.rotation.y = 0;
        job.truckRig.group.position.set(-5.0, 0, -82.0);
        job.truckRig.tDoorL.rotation.y = 0;
        job.truckRig.tDoorR.rotation.y = 0;
        job.truckRig.bedPal.visible = true;
        job.truckRig.bedBox.visible = true;
        job.cargoRig.group.visible = false;
        setCameraView('dock');
    } else if (step === 2) {
        job.truckState = 'DOCKED';
        job.truckRig.group.visible = true;
        job.truckRig.group.rotation.y = Math.PI;
        job.truckRig.group.position.set(bayX, 0, -42.15);
        job.truckRig.tDoorL.rotation.y = -Math.PI * 0.65;
        job.truckRig.tDoorR.rotation.y = Math.PI * 0.65;
        job.truckRig.bedPal.visible = false;
        job.truckRig.bedBox.visible = false;
        job.cargoRig.group.visible = true;
        job.cargoRig.group.position.set(bayX, 0.65, -39.75);
        job.cargoRig.palWoodGroup.visible = true;
        job.cargoRig.palUldGroup.visible = false;
        setCameraView('rfid');
    } else if (step === 3 || step === 4) {
        job.cargoRig.group.visible = true;
        job.cargoRig.palWoodGroup.visible = true;
        job.cargoRig.palUldGroup.visible = false;
        job.cargoRig.group.position.set(step === 3 ? -5.0 : getActiveXrayX(job.bay), 0.65, step === 3 ? -27.5 : -14.8);
        setCameraView('xray');
    } else if (step === 5) {
        job.cargoRig.group.visible = true;
        job.cargoRig.palWoodGroup.visible = false;
        job.cargoRig.palUldGroup.visible = true;
        job.cargoRig.group.position.set(0.0, 0.65, 8.0);
        setCameraView('scale');
    } else if (step === 6) {
        job.cargoRig.group.visible = true;
        job.cargoRig.palWoodGroup.visible = false;
        job.cargoRig.palUldGroup.visible = true;
        job.cargoRig.group.position.set(35.0, 0.65, 8.0);
        airsideShutter.position.y = 5.2;
        setCameraView('plane');
    }

    syncFocusedCargoData(job);
    renderLiveQueueHud();
    updateStepperUI(step);
    updateTimelineHUD();
    addSimLog(`⏩ [JUMP DEMO] Melompat ke Tahap ${step} pada simulasi demo ${job.awb}.`);
}

function onTimelineScrubClick(event, containerEl) {
    const rect = containerEl.getBoundingClientRect();
    const clickX = event.clientX - rect.left;
    const ratio = Math.max(0, Math.min(1, clickX / rect.width));
    const targetStage = Math.min(6, Math.max(1, Math.floor(ratio * 6) + 1));
    jumpToProcessStep(targetStage);
}

function updateTimelineHUD() {
    const progressFill = document.getElementById('timeline-progress-fill');
    const scrubPct = document.getElementById('scrub-pct-label');
    const scrubStage = document.getElementById('scrub-stage-label');
    const playIcon = document.getElementById('scrub-play-icon');

    const fj = getFocusedJob();
    const phase = fj ? fj.phase : 0;
    const prog = fj ? fj.progress : 0;
    const anyActive = liveJobs.some(j => !j.finished);

    if (!fj || (!anyActive && phase === 0)) {
        if (progressFill) progressFill.style.width = '0%';
        if (scrubPct) scrubPct.textContent = '0%';
        if (scrubStage) scrubStage.textContent = pendingDbQueue.length > 0 ? 'Memuat Antrean...' : 'Standby - Siap Mulai';
        if (playIcon) playIcon.className = 'fa-solid fa-play text-[11px]';
        return;
    }

    const stageNames = [
        '',
        `Tahap 1: Truk ${fj.truckPlate} → Bay ${fj.bay}`,
        `Tahap 2: Docking Bay ${fj.bay} & Scan RFID`,
        `Tahap 3: X-Ray AVSEC Line ${fj.bay}`,
        fj.xrayResult === 'SUSPECT' ? 'Tahap 3B: Isolasi Karantina' : 'Tahap 4: Storage & Build-up ULD',
        'Tahap 5: Penimbangan Smart Scale 15T',
        'Tahap 6: Elevasi High-Loader & Muat 777F',
        fj.returnSource === 'SCALE'
            ? `Retur Tahap ${fj.returnOriginStage || 6} → Karantina 3B → Bay 04`
            : 'Retur Karantina 3B → Truk Bay 04'
    ];

    if (scrubStage) {
        if (fj.overloadHold) {
            scrubStage.textContent = '⛔ Overload ULD — Klik Kembalikan ke Truk';
        } else if (isJobFollowMode(fj) && fj.waitingForDbStage !== null) {
            scrubStage.textContent = `⏸ ${getJobFollowCheckpoint(fj).holdLabel}`;
        } else {
            scrubStage.textContent = stageNames[phase] || 'Proses Terminal';
        }
    }

    const basePct = ((Math.max(1, phase) - 1) / 6) * 100;
    const stepPct = (Math.min(1.0, prog) / 6) * 100;
    const totalPct = (phase === 7)
        ? getReturnPhasePct(fj)
        : (fj.finished ? 100 : Math.min(100, Math.round(basePct + stepPct)));

    if (progressFill) progressFill.style.width = totalPct + '%';
    if (scrubPct) scrubPct.textContent = totalPct + '%';
    const mainPct = document.getElementById('sim-progress-pct');
    if (mainPct) mainPct.textContent = totalPct + '%';

    if (playIcon) {
        if (isSimPaused || !anyActive) {
            playIcon.className = 'fa-solid fa-play text-[11px]';
        } else {
            playIcon.className = 'fa-solid fa-pause text-[11px]';
        }
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// SISTEM AKTIVITAS GUDANG & APRON OTONOM (PEKERJA, FORKLIFT, REACH TRUCK, TUG)
// ─────────────────────────────────────────────────────────────────────────────
function lerpAngleRad(a, b, alpha) {
    let diff = ((b - a + Math.PI) % (Math.PI * 2)) - Math.PI;
    if (diff < -Math.PI) diff += Math.PI * 2;
    return a + diff * alpha;
}

function evalRoundedLoop(spec, s) {
    const xMin = spec.xMin, xMax = spec.xMax, zMin = spec.zMin, zMax = spec.zMax;
    const r = Math.min(spec.r || 2.5, (xMax - xMin) * 0.45, (zMax - zMin) * 0.45);
    const wStr = Math.max(0.01, (xMax - xMin) - 2 * r);
    const hStr = Math.max(0.01, (zMax - zMin) - 2 * r);
    const cLen = (Math.PI * 0.5) * r;
    const total = 2 * wStr + 2 * hStr + 4 * cLen;
    let d = ((s % total) + total) % total;

    if (d < wStr) {
        return { x: xMin + r + d, z: zMin, dx: 1, dz: 0, total };
    }
    d -= wStr;
    if (d < cLen) {
        const phi = d / r;
        return { x: (xMax - r) + r * Math.sin(phi), z: (zMin + r) - r * Math.cos(phi), dx: Math.cos(phi), dz: Math.sin(phi), total };
    }
    d -= cLen;
    if (d < hStr) {
        return { x: xMax, z: zMin + r + d, dx: 0, dz: 1, total };
    }
    d -= hStr;
    if (d < cLen) {
        const phi = d / r;
        return { x: (xMax - r) + r * Math.cos(phi), z: (zMax - r) + r * Math.sin(phi), dx: -Math.sin(phi), dz: Math.cos(phi), total };
    }
    d -= cLen;
    if (d < wStr) {
        return { x: xMax - r - d, z: zMax, dx: -1, dz: 0, total };
    }
    d -= wStr;
    if (d < cLen) {
        const phi = d / r;
        return { x: (xMin + r) - r * Math.sin(phi), z: (zMax - r) + r * Math.cos(phi), dx: -Math.cos(phi), dz: -Math.sin(phi), total };
    }
    d -= cLen;
    if (d < hStr) {
        return { x: xMin, z: zMax - r - d, dx: 0, dz: -1, total };
    }
    d -= hStr;
    const phi = d / r;
    return { x: (xMin + r) - r * Math.cos(phi), z: (zMin + r) - r * Math.sin(phi), dx: Math.sin(phi), dz: -Math.cos(phi), total };
}

function updateAmbientWarehouseActivity(dt, elapsedSec) {
    // 1. Kendaraan Material Handling (Forklift, Reach Truck, Tow Tractor & Airside Tug)
    for (let i = 0; i < ambientVehicles.length; i++) {
        const v = ambientVehicles[i];
        if (v.type === 'loopTrain') {
            v.dist += v.speed * dt;
            const fwd = v.forwardSign || 1;
            const headPose = evalRoundedLoop(v.loopSpec, v.dist);
            v.tug.position.set(headPose.x, 0, headPose.z);
            v.tug.rotation.y = Math.atan2(headPose.dx * fwd, headPose.dz * fwd);
            if (v.carts) {
                v.carts.forEach(c => {
                    const cp = evalRoundedLoop(v.loopSpec, v.dist - c.trailDist);
                    c.mesh.position.set(cp.x, 0, cp.z);
                    c.mesh.rotation.y = Math.atan2(cp.dx * fwd, cp.dz * fwd);
                });
            }
            if (v.wheels) {
                const ds = v.speed * dt;
                v.wheels.forEach(w => { w.mesh.rotation.x += (ds / (w.radius || 0.22)) * fwd; });
            }
            if (v.head) v.head.rotation.y = Math.sin(elapsedSec * 1.1 + i) * 0.22;
            continue;
        }

        // Shuttle Vehicles (Forklift & Reach Truck)
        if (!v._init) {
            v._init = true;
            const dx0 = v.p1[0] - v.p0[0], dz0 = v.p1[1] - v.p0[1];
            v._dist = Math.hypot(dx0, dz0) || 1;
            v._yawFwd = Math.atan2(dx0, dz0);
            v._yawRev = v._yawFwd + Math.PI;
            v._phase = 'moveFwd'; // moveFwd -> dwellB -> moveBack -> dwellA
            v._u = (typeof v.t === 'number') ? v.t : 0;
            v._timer = 0;
            v._curYaw = v._yawFwd;
            v.group.position.set(
                THREE.MathUtils.lerp(v.p0[0], v.p1[0], v._u),
                0,
                THREE.MathUtils.lerp(v.p0[1], v.p1[1], v._u)
            );
            v.group.rotation.y = v._curYaw;
        }

        const anim = v.group.userData.anim || {};
        const stepU = (v.speed / v._dist) * dt;
        let rollDelta = 0;
        let targetYaw = v._curYaw;

        if (v._phase === 'moveFwd') {
            v._u = Math.min(1, v._u + stepU);
            rollDelta = v.speed * dt;
            targetYaw = v._yawFwd;
            if (v._u >= 1) { v._phase = 'dwellB'; v._timer = 0; }
        } else if (v._phase === 'dwellB') {
            v._timer += dt;
            const dwellTotal = v.dwellSec + (v.turnMode === 'reverse' ? 0 : (v.turnSec || 0.85));
            if (v.rackFaceYaw != null) {
                const half = dwellTotal * 0.5;
                targetYaw = (v._timer < half + 0.6) ? v.rackFaceYaw : v._yawFwd;
                if (anim.carriage && v.liftRange) {
                    const lt = Math.sin(Math.min(1, v._timer / dwellTotal) * Math.PI);
                    anim.carriage.position.y = THREE.MathUtils.lerp(anim.baseLift, v.liftRange[1], lt);
                }
            } else if (v.turnMode === 'reverse') {
                targetYaw = v._yawFwd;
            } else {
                const turnStart = v.dwellSec;
                targetYaw = (v._timer >= turnStart) ? v._yawRev : v._yawFwd;
                if (anim.forkCarriage && v.forkAmp) {
                    anim.forkCarriage.position.y = Math.sin(Math.min(1, v._timer / Math.max(0.1, turnStart)) * Math.PI) * v.forkAmp;
                }
            }
            if (v._timer >= dwellTotal) {
                v._phase = 'moveBack';
                v._timer = 0;
                if (anim.forkCarriage) anim.forkCarriage.position.y = 0;
            }
        } else if (v._phase === 'moveBack') {
            v._u = Math.max(0, v._u - stepU);
            if (v.turnMode === 'reverse') {
                rollDelta = -v.speed * dt;
                targetYaw = v._yawFwd;
            } else {
                rollDelta = v.speed * dt;
                targetYaw = v._yawRev;
            }
            if (v._u <= 0) { v._phase = 'dwellA'; v._timer = 0; }
        } else if (v._phase === 'dwellA') {
            v._timer += dt;
            const dwellTotal = v.dwellSec + (v.turnMode === 'reverse' ? 0 : (v.turnSec || 0.85));
            if (v.rackFaceYaw != null) {
                const half = dwellTotal * 0.5;
                targetYaw = (v._timer < half + 0.6) ? v.rackFaceYaw : v._yawFwd;
                if (anim.carriage && v.liftRange) {
                    const lt = Math.sin(Math.min(1, v._timer / dwellTotal) * Math.PI);
                    anim.carriage.position.y = THREE.MathUtils.lerp(anim.baseLift, v.liftRange[0], lt);
                }
            } else if (v.turnMode === 'reverse') {
                targetYaw = v._yawFwd;
            } else {
                const turnStart = v.dwellSec;
                targetYaw = (v._timer >= turnStart) ? v._yawFwd : v._yawRev;
                if (anim.forkCarriage && v.forkAmp) {
                    anim.forkCarriage.position.y = Math.sin(Math.min(1, v._timer / Math.max(0.1, turnStart)) * Math.PI) * v.forkAmp;
                }
            }
            if (v._timer >= dwellTotal) {
                v._phase = 'moveFwd';
                v._timer = 0;
                if (anim.forkCarriage) anim.forkCarriage.position.y = 0;
            }
        }

        const easeU = easeInOutQuad(v._u);
        v.group.position.x = THREE.MathUtils.lerp(v.p0[0], v.p1[0], easeU);
        v.group.position.z = THREE.MathUtils.lerp(v.p0[1], v.p1[1], easeU);
        v._curYaw = lerpAngleRad(v._curYaw, targetYaw, Math.min(1, dt * 5.0));
        v.group.rotation.y = v._curYaw;

        if (anim.wheels && rollDelta !== 0) {
            const rad = anim.wheelRadius || 0.3;
            const dRot = rollDelta / rad;
            anim.wheels.forEach(w => { w.rotation.x += dRot; });
        }
        if (anim.beaconMat) {
            anim.beaconMat.color.setHex((Math.sin(elapsedSec * 7.5 + i * 1.7) > 0) ? 0xF59E0B : 0x78350F);
        }
        if (anim.head) {
            anim.head.rotation.y = Math.sin(elapsedSec * 1.6 + i) * 0.25;
        }
    }

    // 2. Petugas Gudang, AVSEC Karantina & Dispatcher TOC
    for (let i = 0; i < ambientWorkers.length; i++) {
        const w = ambientWorkers[i];
        const anim = w.group.userData.anim || {};
        if (w.mode === 'desk') {
            if (anim.head) anim.head.rotation.y = Math.sin(elapsedSec * 0.9 + (w.phase || 0)) * 0.28;
            if (anim.upper) anim.upper.rotation.y = Math.sin(elapsedSec * 0.45 + (w.phase || 0)) * 0.1;
            continue;
        }

        const pts = w.waypoints;
        if (!pts || pts.length < 2) continue;
        const pFrom = pts[w.idx];
        const pTo = pts[(w.idx + 1) % pts.length];
        const segDx = pTo[0] - pFrom[0], segDz = pTo[1] - pFrom[1];
        const segLen = Math.hypot(segDx, segDz) || 1;
        const baseY = (anim.baseY !== undefined) ? anim.baseY : 0;

        if (w.wait > 0) {
            w.wait -= dt;
            const dwellYaw = (pFrom[2] !== undefined) ? pFrom[2] : w.group.rotation.y;
            w.group.rotation.y = lerpAngleRad(w.group.rotation.y, dwellYaw, Math.min(1, dt * 4.5));
            w.group.position.y = THREE.MathUtils.lerp(w.group.position.y, baseY, Math.min(1, dt * 8));
            if (anim.legL) anim.legL.rotation.x = THREE.MathUtils.lerp(anim.legL.rotation.x, 0, Math.min(1, dt * 10));
            if (anim.legR) anim.legR.rotation.x = THREE.MathUtils.lerp(anim.legR.rotation.x, 0, Math.min(1, dt * 10));
            if (anim.armL) anim.armL.rotation.x = THREE.MathUtils.lerp(anim.armL.rotation.x, 0, Math.min(1, dt * 8));
            if (anim.armR) anim.armR.rotation.x = THREE.MathUtils.lerp(anim.armR.rotation.x, -0.15 * Math.abs(Math.sin(elapsedSec * 2.5 + i)), Math.min(1, dt * 8));
            if (anim.head) anim.head.rotation.y = Math.sin(elapsedSec * 2.1 + i) * 0.32;
            if (anim.laser) {
                anim.laser.visible = true;
                anim.laser.material.opacity = (Math.sin(elapsedSec * 8 + i) > 0) ? 0.9 : 0.2;
            }
        } else {
            const stepFrac = (w.speed / segLen) * dt;
            w.progress += stepFrac;
            w.stridePhase += w.speed * dt * 3.1;
            if (w.progress >= 1.0) {
                w.progress = 0;
                w.idx = (w.idx + 1) % pts.length;
                w.wait = w.dwellSec || 2.0;
                w.group.position.set(pTo[0], baseY, pTo[1]);
            } else {
                const u = easeInOutQuad(w.progress);
                w.group.position.x = THREE.MathUtils.lerp(pFrom[0], pTo[0], u);
                w.group.position.z = THREE.MathUtils.lerp(pFrom[1], pTo[1], u);
                w.group.position.y = baseY + Math.abs(Math.sin(w.stridePhase)) * 0.035;
                w.group.rotation.y = lerpAngleRad(w.group.rotation.y, Math.atan2(segDx, segDz), Math.min(1, dt * 7));
                const swing = Math.sin(w.stridePhase);
                if (anim.legL) anim.legL.rotation.x = swing * 0.45;
                if (anim.legR) anim.legR.rotation.x = -swing * 0.45;
                if (anim.armL) anim.armL.rotation.x = -swing * 0.25;
                if (anim.armR) anim.armR.rotation.x = swing * 0.25;
                if (anim.head) anim.head.rotation.y = THREE.MathUtils.lerp(anim.head.rotation.y, 0, Math.min(1, dt * 6));
                if (anim.laser) anim.laser.visible = false;
            }
        }
    }

    // 3. Petugas Marshaller Apron Pesawat Mengayunkan Tongkat Pemandu
    for (let i = 0; i < ambientMarshalWands.length; i++) {
        const m = ambientMarshalWands[i];
        const s = Math.sin(elapsedSec * 4.2 + i);
        const wave = Math.abs(s);
        if (m.armL) {
            m.armL.rotation.z = -0.35 - wave * 0.72;
            m.armL.rotation.x = -0.35 - s * 0.28;
        }
        if (m.armR) {
            m.armR.rotation.z = 0.35 + wave * 0.72;
            m.armR.rotation.x = -0.35 + s * 0.28;
        }
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// MAIN ANIMATION LOOP
// ─────────────────────────────────────────────────────────────────────────────
const clock = new THREE.Clock();

function animate() {
    requestAnimationFrame(animate);
    const delta = clock.getDelta();
    const dt = Math.min(delta, 0.1) * simSpeed;
    const elapsedSec = clock.elapsedTime;

    updateAmbientWarehouseActivity(isSimPaused ? 0 : Math.min(delta, 0.1) * Math.max(1.0, simSpeed), elapsedSec);

    if (liveJobs && liveJobs.length > 0) {
        updateSimulationPipeline(dt);
    }
    updateAircraftFlightState(isSimPaused ? 0 : dt);

    // Kamera Lerp Halus (Hanya saat transisi klik tombol preset, tidak melawan mouse drag user)
    if (isCamTransitioning && !isUserInteracting) {
        camera.position.lerp(targetCamPos, dt * 4.2);
        controls.target.lerp(targetCamLook, dt * 4.2);
        // Selesai transisi saat sudah sangat dekat, berikan kendali mouse 100% bebas kepada user
        if (camera.position.distanceTo(targetCamPos) < 0.25 && controls.target.distanceTo(targetCamLook) < 0.25) {
            isCamTransitioning = false;
        }
    }

    // Putar Roller Konveyor saat ada kargo sedang bergerak di atasnya (termasuk alur retur Karantina 3B -> Bay 04)
    const anyCargoOnConveyor = !isSimPaused && liveJobs.some(j => !j.finished && ((j.phase >= 2 && j.phase <= 6) || (j.phase === 7 && j.returnStep === 'CARGO_RETURN')));
    if (anyCargoOnConveyor) {
        animatedRollers.forEach(r => {
            if (r.axis === 'x') {
                r.mesh.rotation.x += dt * 6.5 * (r.dir || 1);
            } else if (r.axis === 'z') {
                r.mesh.rotation.z += dt * 6.5 * (r.dir || 1);
            }
        });
    }

    // Putar Sirine Karantina Saat Bahaya
    if (sirenRotMesh && redAlarmStrobe.intensity > 0) {
        sirenRotMesh.rotation.y += dt * 12.0;
    }

    // Putar Kipas Industri Plafon HVLS (High-Volume Low-Speed)
    if (hvlsFans && hvlsFans.length) {
        hvlsFans.forEach(fan => { fan.rotation.y += dt * 1.8; });
    }

    // Putar Kipas Mesin GE90 Turbofan Boeing 777F
    if (planeFanBlades && planeFanBlades.length) {
        planeFanBlades.forEach(f => { f.rotation.z += dt * planeFanRpm; });
    }

    // Animasi Lampu Strobo & Beacon Pesawat Boeing 777F
    if (planeAviationLights) {
        const timeNow = Date.now();
        const bcnOn = (Math.sin(timeNow * 0.005) > 0.3);
        const bcnColor = bcnOn ? 0xFF2222 : 0x440000;
        planeAviationLights.bcnTop.material.color.setHex(bcnColor);
        planeAviationLights.bcnBtm.material.color.setHex(bcnColor);

        const strobeCycle = timeNow % 1400;
        const strobeOn = (strobeCycle < 60 || (strobeCycle > 140 && strobeCycle < 200));
        const strobeColor = strobeOn ? 0xFFFFFF : 0x222222;
        planeAviationLights.strobeWingL.material.color.setHex(strobeColor);
        planeAviationLights.strobeWingR.material.color.setHex(strobeColor);
        if (planeAviationLights.strobeTail) planeAviationLights.strobeTail.material.color.setHex(strobeColor);
    }

    // Animasi Radar ATC, Beacon Menara, Rabbit Approach Strobes & Mobil Patroli Apron
    if (airportAtcRadarDish) {
        airportAtcRadarDish.rotation.y += dt * 1.4;
    }
    if (airportAtcBeaconMesh) {
        const atcOn = Math.sin(elapsedSec * 4.2) > 0.1;
        airportAtcBeaconMesh.material.color.setHex(atcOn ? 0xFF2222 : 0x550000);
    }
    if (airportApproachStrobes.length) {
        const activeStep = Math.floor((elapsedSec * 10) % 7);
        airportApproachStrobes.forEach(s => {
            s.mat.color.setHex((s.idx === activeStep) ? 0xFFFFFF : 0x38BDF8);
        });
    }
    if (airportFollowMeCar) {
        const fmZ = Math.sin(elapsedSec * 0.28) * 52.0;
        const fmDir = Math.cos(elapsedSec * 0.28) >= 0 ? 0 : Math.PI;
        airportFollowMeCar.position.set(126, 0, fmZ);
        airportFollowMeCar.rotation.y = fmDir;
    }

    // Kibaran Bendera Realistis di Gerbang Utama (Wind Flutter Animation - Dual Sided)
    if (typeof animatedFlags !== 'undefined' && animatedFlags.length) {
        const flagTime = Date.now() * 0.0045;
        animatedFlags.forEach(f => {
            const posF = f.front.geometry.attributes.position;
            const posB = f.back.geometry.attributes.position;
            const w = f.width;
            for (let i = 0; i < posF.count; i++) {
                const u = posF.getX(i) / w; // 0 di tiang, 1 di ujung bebas bendera
                const ripple = Math.sin(u * 5.2 - flagTime * 3.8 + f.phase) * (0.13 * u);
                posF.setZ(i, ripple);
                posB.setZ(i, ripple);
            }
            f.front.geometry.computeVertexNormals();
            f.back.geometry.computeVertexNormals();
            f.front.geometry.attributes.position.needsUpdate = true;
            f.back.geometry.attributes.position.needsUpdate = true;
        });
    }

    controls.update();
    renderer.render(scene, camera);
}
animate();

// Easing Helpers for Cinematic Motion Kinematics
function easeInOutCubic(x) {
    return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2;
}
function easeOutQuad(x) {
    return 1 - (1 - x) * (1 - x);
}
function easeInOutQuad(x) {
    return x < 0.5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2;
}

function buildTruckBezierSpline(segments, samplesPerSeg = 64) {
    const pts = [];
    let cumS = 0;
    for (let si = 0; si < segments.length; si++) {
        const [p0, p1, p2, p3] = segments[si];
        const startI = (si === 0) ? 0 : 1;
        for (let i = startI; i <= samplesPerSeg; i++) {
            const t = i / samplesPerSeg;
            const u = 1 - t;
            const x = u * u * u * p0[0] + 3 * u * u * t * p1[0] + 3 * u * t * t * p2[0] + t * t * t * p3[0];
            const z = u * u * u * p0[1] + 3 * u * u * t * p1[1] + 3 * u * t * t * p2[1] + t * t * t * p3[1];
            let dx = 3 * u * u * (p1[0] - p0[0]) + 6 * u * t * (p2[0] - p1[0]) + 3 * t * t * (p3[0] - p2[0]);
            let dz = 3 * u * u * (p1[1] - p0[1]) + 6 * u * t * (p2[1] - p1[1]) + 3 * t * t * (p3[1] - p2[1]);
            const dLen = Math.hypot(dx, dz) || 1;
            dx /= dLen;
            dz /= dLen;
            if (pts.length > 0) {
                const prev = pts[pts.length - 1];
                cumS += Math.hypot(x - prev.x, z - prev.z);
            }
            pts.push({ s: cumS, x, z, dx, dz, kappa: 0 });
        }
    }
    for (let i = 1; i < pts.length; i++) {
        const a = pts[i - 1], b = pts[i];
        const ds = b.s - a.s;
        if (ds > 1e-4) {
            const cross = a.dx * b.dz - a.dz * b.dx;
            const dot = THREE.MathUtils.clamp(a.dx * b.dx + a.dz * b.dz, -1, 1);
            b.kappa = (Math.atan2(cross, dot)) / ds;
        }
    }
    if (pts.length > 1) pts[0].kappa = pts[1].kappa;
    return { pts, totalLen: cumS };
}

function evalTruckSpline(spline, uFrac) {
    const u = THREE.MathUtils.clamp(uFrac, 0, 1);
    const targetS = u * spline.totalLen;
    const pts = spline.pts;
    let lo = 0, hi = pts.length - 1;
    while (lo < hi - 1) {
        const mid = (lo + hi) >> 1;
        if (pts[mid].s <= targetS) lo = mid; else hi = mid;
    }
    const a = pts[lo], b = pts[hi];
    const span = b.s - a.s;
    const f = span > 1e-5 ? (targetS - a.s) / span : 0;
    const dx = THREE.MathUtils.lerp(a.dx, b.dx, f);
    const dz = THREE.MathUtils.lerp(a.dz, b.dz, f);
    const dl = Math.hypot(dx, dz) || 1;
    return {
        s: targetS,
        x: THREE.MathUtils.lerp(a.x, b.x, f),
        z: THREE.MathUtils.lerp(a.z, b.z, f),
        dx: dx / dl,
        dz: dz / dl,
        kappa: THREE.MathUtils.lerp(a.kappa, b.kappa, f)
    };
}

const TRUCK_MANEUVER_PATHS = (() => {
    const nrm = (x, z) => { const l = Math.hypot(x, z); return [x / l, z / l]; };
    const d1 = nrm(-0.46, -0.888), pStop1 = [-29.8, -53.8], p2_1 = [pStop1[0] - 4.5 * d1[0], pStop1[1] - 4.5 * d1[1]];
    const d2 = nrm(-0.38, -0.925), pStop2 = [-11.2, -55.0], p2_2 = [pStop2[0] - 4.8 * d2[0], pStop2[1] - 4.8 * d2[1]];
    const dB2Mid = nrm(0.24, 0.971), pB2Mid = [-1.4, -53.5];
    const pB2In  = [pB2Mid[0] - 3.8 * dB2Mid[0], pB2Mid[1] - 3.8 * dB2Mid[1]];
    const pB2Out = [pB2Mid[0] + 3.8 * dB2Mid[0], pB2Mid[1] + 3.8 * dB2Mid[1]];
    const d3 = nrm(0.45, -0.893),  pStop3 = [25.2, -53.2],  p2_3 = [pStop3[0] - 4.5 * d3[0], pStop3[1] - 4.5 * d3[1]];
    const d4 = nrm(0.45, -0.893),  pStop4 = [30.7, -53.2],  p2_4 = [pStop4[0] - 4.5 * d4[0], pStop4[1] - 4.5 * d4[1]];

    return {
        1: {
            fwd: buildTruckBezierSpline([
                [[-5.5, -118], [-5.5, -96], [-5.5, -78], [-5.5, -62]],
                [[-5.5, -62], [-5.5, -54.0], [-11.5, -50.2], [-19.5, -50.2]],
                [[-19.5, -50.2], [-24.5, -50.2], p2_1, pStop1]
            ]),
            rev: buildTruckBezierSpline([
                [pStop1, p2_1, [-26.0, -47.2], [-26.0, -42.15]]
            ])
        },
        2: {
            fwd: buildTruckBezierSpline([
                [[-5.5, -118], [-5.5, -96], [-5.5, -78], [-5.5, -62]],
                [[-5.5, -62], [-5.5, -57.5], pB2In, pB2Mid],
                [pB2Mid, pB2Out, [0.4, -47.0], [-4.8, -46.5]],
                [[-4.8, -46.5], [-8.8, -46.5], p2_2, pStop2]
            ]),
            rev: buildTruckBezierSpline([
                [pStop2, p2_2, [-5.0, -47.2], [-5.0, -42.15]]
            ])
        },
        3: {
            fwd: buildTruckBezierSpline([
                [[-5.5, -118], [-5.5, -96], [-5.5, -78], [-5.5, -62]],
                [[-5.5, -62], [-5.5, -54.5], [2.5, -49.2], [12.0, -49.2]],
                [[12.0, -49.2], [19.0, -49.5], p2_3, pStop3]
            ]),
            rev: buildTruckBezierSpline([
                [pStop3, p2_3, [22.0, -47.2], [22.0, -42.15]]
            ])
        },
        4: {
            fwd: buildTruckBezierSpline([
                [[-5.5, -118], [-5.5, -96], [-5.5, -78], [-5.5, -62]],
                [[-5.5, -62], [-5.5, -54.5], [4.5, -49.2], [17.0, -49.2]],
                [[17.0, -49.2], [24.0, -49.5], p2_4, pStop4]
            ]),
            rev: buildTruckBezierSpline([
                [pStop4, p2_4, [27.5, -47.2], [27.5, -42.15]]
            ])
        }
    };
})();

function checkTruckYield(job, candX, candZ, dirX, dirZ, isDeparting) {
    const myP = (job.truckState === 'RETURN_APPROACH') ? (job.truckReturnProgress || 0) : (job.progress || 0);
    for (const o of liveJobs) {
        if (!o || o.id === job.id || !o.truckRig || !o.truckRig.group.visible) continue;
        // Jangan biarkan truk yang sudah mendapat izin Stage 2+/Replay/Autopilot terkunci di belakang truk Stage 1 yang masih standby di Gate
        if (o.waitingForDbStage === 1 && (Number(job.dbStage || 1) >= 2 || job.replayOnly || !isJobFollowMode(job))) {
            continue;
        }
        const oPos = o.truckRig.group.position;
        const dx = oPos.x - candX;
        const dz = oPos.z - candZ;
        const dist = Math.hypot(dx, dz);

        const oIsDocked = (o.phase === 2 && o.truckState === 'DOCKED') || (o.phase === 7 && o.returnStep === 'CARGO_RETURN');
        const oIsApproaching = (o.phase === 1 || o.truckState === 'RETURN_APPROACH');
        const oIsActive = (oIsApproaching || o.truckState === 'DEPARTING');

        // 1. Jaga jarak konvoi berurutan di jalur yang sama / searah (16.5m center-to-center = ~4.7m gap aman)
        if (oIsActive) {
            const ahead = dx * dirX + dz * dirZ;
            const lat = Math.abs(dx * dirZ - dz * dirX);
            const oRot = o.truckRig.group.rotation.y;
            const oDirX = Math.sin(oRot);
            const oDirZ = Math.cos(oRot);
            const sameDir = (dirX * oDirX + dirZ * oDirZ) > 0.35;
            if (sameDir && ahead > -1.0 && ahead < 16.5 && lat < 4.4) {
                return true;
            }
        }

        // 2. Prioritas persimpangan di apron (Z > -67): truk keluar diprioritaskan; sesama truk antre sesuai urutan
        if (candZ > -67.0 && oPos.z > -67.0 && !oIsDocked && dist < 13.5) {
            if (!isDeparting && o.truckState === 'DEPARTING') {
                return true;
            }
            const oP = (o.truckState === 'RETURN_APPROACH') ? (o.truckReturnProgress || 0) : (o.progress || 0);
            if (!isDeparting && oIsApproaching && (oP > myP + 0.001 || (Math.abs(oP - myP) <= 0.001 && o.id < job.id))) {
                return true;
            }
            if (isDeparting && o.truckState === 'DEPARTING' && (o.departProgress > job.departProgress + 0.001 || (Math.abs(o.departProgress - job.departProgress) <= 0.001 && o.id < job.id))) {
                return true;
            }
        }
    }
    return false;
}

function sampleDepartureState(bayX, dp) {
    let x = bayX, z = -42.15, dx = 0, dz = -1;
    if (dp < 0.22) {
        const u = easeInOutQuad(dp / 0.22);
        x = bayX;
        z = THREE.MathUtils.lerp(-42.15, -53.5, u);
        dx = 0; dz = -1;
    } else if (dp < 0.50) {
        const u = easeInOutQuad((dp - 0.22) / 0.28);
        x = THREE.MathUtils.lerp(bayX, 3.85, u);
        z = THREE.MathUtils.lerp(-53.5, -62.0, u);
        dx = 3.85 - bayX;
        dz = -8.5;
    } else {
        const u = easeInOutQuad((dp - 0.50) / 0.50);
        x = 3.85;
        z = THREE.MathUtils.lerp(-62.0, -126.0, u);
        dx = 0; dz = -1;
    }
    const dl = Math.hypot(dx, dz) || 1;
    return { x, z, dx: dx / dl, dz: dz / dl };
}

function updateGateBoomByTruckZ(zPos, inForwardStage) {
    if (typeof boomInPivot === 'undefined' || !boomInPivot) return;
    if (!inForwardStage) {
        boomInPivot.rotation.z = THREE.MathUtils.lerp(boomInPivot.rotation.z, 0, 0.15);
        if (typeof laneSignalInMat !== 'undefined' && laneSignalInMat) laneSignalInMat.color.setHex(0xEF4444);
        return;
    }
    let lift = 0;
    if (zPos >= -81.0 && zPos < -76.5) {
        lift = easeInOutQuad((zPos + 81.0) / 4.5);
    } else if (zPos >= -76.5 && zPos <= -64.5) {
        lift = 1.0;
    } else if (zPos > -64.5 && zPos <= -58.5) {
        lift = 1.0 - easeInOutQuad((zPos + 64.5) / 6.0);
    }
    boomInPivot.rotation.z = -Math.PI * 0.44 * lift;
    if (typeof laneSignalInMat !== 'undefined' && laneSignalInMat) {
        laneSignalInMat.color.setHex(lift > 0.35 ? 0x10B981 : 0xEF4444);
    }
}

function updateTruckDeparture(job, dt, isFocused = false) {
    if (!job || job.truckState !== 'DEPARTING' || !job.truckRig) return;
    const rig = job.truckRig;
    const bayX = BAY_X_COORDS[job.bay] ?? -5.0;

    // Tutup pintu belakang trailer
    const closeT = Math.min(1.0, Math.max(0.05, job.departProgress) * 4.5);
    rig.tDoorL.rotation.y = THREE.MathUtils.lerp(-Math.PI * 0.65, 0, closeT);
    rig.tDoorR.rotation.y = THREE.MathUtils.lerp(Math.PI * 0.65, 0, closeT);
    if (rig.reverseSpot) rig.reverseSpot.intensity = 0;
    rig.revMat.color.setHex(0x334155);

    const stepDp = Math.min(1.0, job.departProgress + dt * 0.145);
    const cand = sampleDepartureState(bayX, stepDp);
    const blocked = checkTruckYield(job, cand.x, cand.z, cand.dx, cand.dz, true);

    if (blocked) {
        rig.brakeMat.color.setHex(0xFF2222);
        return;
    }

    job.departProgress = stepDp;
    rig.brakeMat.color.setHex(0x991B1B);
    rig.group.position.set(cand.x, 0, cand.z);
    rig.group.rotation.y = lerpAngleRad(rig.group.rotation.y, Math.atan2(cand.dx, cand.dz), Math.min(1, dt * 8));
    rig.wheels.forEach(w => { w.rotation.x += dt * 8.0; });

    // Ikuti Kargo: jika truk mengangkut kargo retur (Phase 7), ikuti pergerakan truk keluar gerbang bandara!
    if (job.phase === 7 && isFocused && simCameraMode === 'follow' && !isUserInteracting) {
        camera.position.lerp(new THREE.Vector3(cand.x + 11.5, 6.2, cand.z + 12.5), dt * 3.0);
        controls.target.lerp(new THREE.Vector3(cand.x, 1.8, cand.z - 2.5), dt * 3.0);
    }

    // Bebaskan bay dermaga segera setelah truk keluar melewati Z = -48.5
    if (cand.z < -48.5 && bayTruckBusy[job.bay] === job.id) {
        bayTruckBusy[job.bay] = null;
        if (typeof setActiveDockBay === 'function') setActiveDockBay(activeBayNum);
        tryDispatchFromQueue();
    }

    if (job.departProgress >= 1.0) {
        rig.group.visible = false;
        job.truckState = 'DEPARTED';
        if (bayTruckBusy[job.bay] === job.id) {
            bayTruckBusy[job.bay] = null;
            if (typeof setActiveDockBay === 'function') setActiveDockBay(activeBayNum);
            tryDispatchFromQueue();
        }
    }
}

function updateGateAndTerminalSignals() {
    // 1. Inbound Boom Barrier: angkat jika ADA truk yang sedang masuk melalui gerbang (-81 .. -58.5)
    let maxInLift = 0;
    liveJobs.forEach(j => {
        if (!j.truckRig || !j.truckRig.group.visible) return;
        const isInApproach = (j.phase === 1 && j.progress < 0.72) || (j.truckState === 'RETURN_APPROACH' && (j.truckReturnProgress || 0) < 0.72);
        if (isInApproach) {
            const zPos = j.truckRig.group.position.z;
            const xPos = j.truckRig.group.position.x;
            if (xPos < -1.0 && zPos >= -82.0 && zPos <= -58.5) {
                let lift = 0;
                if (zPos >= -82.0 && zPos < -76.5) lift = easeInOutQuad((zPos + 82.0) / 5.5);
                else if (zPos >= -76.5 && zPos <= -64.5) lift = 1.0;
                else if (zPos > -64.5 && zPos <= -58.5) lift = 1.0 - easeInOutQuad((zPos + 64.5) / 6.0);
                if (lift > maxInLift) maxInLift = lift;
            }
        }
    });
    if (typeof boomInPivot !== 'undefined' && boomInPivot) {
        boomInPivot.rotation.z = THREE.MathUtils.lerp(boomInPivot.rotation.z, -Math.PI * 0.44 * maxInLift, 0.22);
    }
    if (typeof laneSignalInMat !== 'undefined' && laneSignalInMat) {
        laneSignalInMat.color.setHex(maxInLift > 0.35 ? 0x10B981 : 0xEF4444);
    }

    // 2. Outbound Boom Barrier: angkat jika ADA truk departing di Jalur Keluar (-58 .. -84)
    let maxOutLift = 0;
    liveJobs.forEach(j => {
        if (j.truckState === 'DEPARTING' && j.truckRig && j.truckRig.group.visible) {
            const zPos = j.truckRig.group.position.z;
            const xPos = j.truckRig.group.position.x;
            if (xPos > 0.5 && zPos <= -58.0 && zPos >= -84.0) {
                let lift = 1.0;
                if (zPos > -64.0) lift = easeInOutQuad((-58.0 - zPos) / 6.0);
                else if (zPos < -77.0) lift = easeInOutQuad((zPos + 84.0) / 7.0);
                if (lift > maxOutLift) maxOutLift = lift;
            }
        }
    });
    if (typeof boomOutPivot !== 'undefined' && boomOutPivot) {
        boomOutPivot.rotation.z = THREE.MathUtils.lerp(boomOutPivot.rotation.z, Math.PI * 0.44 * maxOutLift, 0.22);
    }
    if (typeof laneSignalOutMat !== 'undefined' && laneSignalOutMat) {
        laneSignalOutMat.color.setHex(maxOutLift > 0.35 ? 0x10B981 : 0xEF4444);
    }

    // 3. Portal RFID AIDC
    const rfidScanning = liveJobs.some(j => !j.finished && j.phase === 2 && j.cargoRig && j.cargoRig.group.visible && j.cargoRig.group.position.z >= -31.0);
    if (typeof rfidWaveMesh !== 'undefined' && rfidWaveMesh) {
        if (rfidScanning) {
            rfidWaveMesh.visible = true;
            rfidWaveMesh.position.set(0, 0.05, 0);
            rfidWaveMesh.material.opacity = Math.sin(Date.now() * 0.02) * 0.3 + 0.7;
            rfidWaveMesh.scale.setScalar(1 + ((Date.now() * 0.003) % 2.2));
        } else {
            rfidWaveMesh.material.opacity = 0;
        }
    }
    if (typeof rfidScanCurtain !== 'undefined' && rfidScanCurtain) {
        rfidScanCurtain.visible = rfidScanning;
        if (rfidScanning) rfidScanCurtain.material.opacity = 0.28 + Math.sin(Date.now() * 0.025) * 0.2;
    }
    if (typeof rfidBeaconMat !== 'undefined' && rfidBeaconMat) {
        rfidBeaconMat.color.setHex(rfidScanning ? 0x00F5FF : (liveJobs.some(j => j.stage2Synced) ? 0x10B981 : 0x0CA1AF));
    }
    if (typeof rfidPointLight !== 'undefined' && rfidPointLight) rfidPointLight.intensity = rfidScanning ? 3.5 : 0;
    const telemR = document.getElementById('telemetry-rfid');
    if (telemR) {
        if (rfidScanning) {
            telemR.textContent = 'SCANNING...';
            telemR.className = 'font-black text-amber-300 font-mono text-xs animate-pulse';
        } else if (liveJobs.some(j => j.phase >= 3)) {
            telemR.textContent = 'VERIFIED';
            telemR.className = 'font-black text-emerald-400 font-mono text-xs';
        }
    }

    // 4. X-Ray Beacons & Red Alarm Strobe
    let anyXrayTunnel = null;
    [1, 2, 3].forEach(line => {
        const lx = getActiveXrayX(line);
        const inLine = liveJobs.find(j => !j.finished && j.phase === 3 && j.bay === line && j.cargoRig && j.cargoRig.group.position.z >= -21.6 && j.cargoRig.group.position.z <= -16.4 && Math.abs(j.cargoRig.group.position.x - lx) < 0.6);
        if (xrBeaconMats[line]) {
            xrBeaconMats[line].color.setHex(inLine && inLine.xrayResult === 'SUSPECT' ? 0xEF4444 : (inLine ? 0x00F5FF : 0x10B981));
        }
        if (inLine) anyXrayTunnel = { job: inLine, lx };
    });
    if (anyXrayTunnel) {
        xrayScanLight.position.set(anyXrayTunnel.lx, 2.5, -19.0);
        xrayScanLight.intensity = 3.6 + Math.sin(Date.now() * 0.035) * 2.2;
    } else {
        xrayScanLight.intensity = 0;
    }

    const anySuspectAlarm = liveJobs.some(j => j.xrayResult === 'SUSPECT' && ((j.phase === 3 && j.avsecApplied) || (j.phase === 4 && !j.finished) || (j.phase === 7 && !j.finished)));
    redAlarmStrobe.intensity = anySuspectAlarm ? ((Math.sin(Date.now() * 0.02) > 0) ? 6.5 : 0.8) : 0;

    // 5. Diverter Arm & Pintu Palka / High-Loader saat idle
    const anyDiverting = liveJobs.find(j => !j.finished && j.phase === 4 && j.xrayResult === 'SUSPECT');
    if (anyDiverting) {
        const t = Math.min(1.0, anyDiverting.progress);
        const divStart = (anyDiverting.bay === 1) ? 0.22 : 0.08;
        const divEnd = (anyDiverting.bay === 1) ? 0.52 : 0.30;
        if (t >= divStart && t <= divEnd) {
            const pushT = Math.sin(((t - divStart) / (divEnd - divStart)) * Math.PI);
            setDiverterPush(anyDiverting.bay, pushT);
            if (!anyDiverting._divSoundPlayed && pushT > 0.25) {
                anyDiverting._divSoundPlayed = true;
                playSound('hydraulic');
            }
        } else {
            resetDiverters();
        }
    } else {
        resetDiverters();
    }

    const anyLoading = isCargoActivelyLoadingIntoAircraft();
    if (!anyLoading) {
        if (hlElevatorGroup && hlElevatorGroup.position.y > 0.56) {
            const nextY = THREE.MathUtils.lerp(hlElevatorGroup.position.y, 0.55, 0.08);
            hlElevatorGroup.position.y = nextY;
            if (updateHighLoaderScissors) updateHighLoaderScissors(nextY);
        }
        if (planeCargoDoorHatch && planeCargoDoorHatch.rotation.z < 0) {
            planeCargoDoorHatch.rotation.z = Math.abs(planeCargoDoorHatch.rotation.z) < 0.005
                ? 0
                : THREE.MathUtils.lerp(planeCargoDoorHatch.rotation.z, 0, 0.08);
        }
        if (planeFlightState === 'LOADING') {
            const tDoorIdle = document.getElementById('telemetry-door');
            if (tDoorIdle) {
                const doorClosed = !planeCargoDoorHatch || Math.abs(planeCargoDoorHatch.rotation.z) < 0.02;
                if (planeLoadedItems.length >= PLANE_MAX_SLOTS) {
                    tDoorIdle.textContent = `FULL (${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS})`;
                    tDoorIdle.className = 'font-black text-emerald-400 font-mono';
                } else if (doorClosed) {
                    tDoorIdle.textContent = `DOOR CLOSED (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`;
                    tDoorIdle.className = 'font-black text-slate-300 font-mono';
                } else {
                    tDoorIdle.textContent = `CLOSING (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`;
                    tDoorIdle.className = 'font-black text-amber-300 font-mono';
                }
            }
        }
        if (airsideShutter && airsideShutter.position.y > 2.15) {
            airsideShutter.position.y = THREE.MathUtils.lerp(airsideShutter.position.y, 2.1, 0.06);
        }
    }
}

/**
 * Menggerakkan truk pada jalur inbound spline -> persiapan mundur -> mundur ke bay (dipakai oleh Phase 1 & Phase 7 Reject Return).
 */
function driveTruckApproachStep(job, targetBayNum, dt, isFocused, progressKey = 'progress', stageTag = 'TAHAP 1', speedRate = 0.048) {
    const tRig = job.truckRig;
    if (!tRig) return false;
    const bayX = BAY_X_COORDS[targetBayNum] ?? -5.0;
    const pathPlan = TRUCK_MANEUVER_PATHS[targetBayNum] || TRUCK_MANEUVER_PATHS[2];
    const pCur = job[progressKey] || 0;
    const candP = Math.min(1.0, pCur + dt * speedRate);
    let p = pCur;
    let curX = tRig.group.position.x, curZ = tRig.group.position.z, steerAngle = 0;

    if (p < 0.68) {
        const uCandFwd = easeInOutQuad(Math.min(1.0, candP / 0.68));
        const candSample = evalTruckSpline(pathPlan.fwd, uCandFwd);
        const isBlocked = checkTruckYield(job, candSample.x, candSample.z, candSample.dx, candSample.dz, false);

        if (isBlocked) {
            tRig.brakeMat.color.setHex(0xFF2222);
            if (tRig.reverseSpot) tRig.reverseSpot.intensity = 0;
            tRig.revMat.color.setHex(0x334155);
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = `ANTRE BERURUTAN JALUR MASUK <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">SAFE GAP</span>`;
            }
        } else if (stageTag === 'TAHAP 1' && isJobFollowMode(job) && Number(job.dbStage || 1) <= 1 && candSample.z > -88.5) {
            tRig.brakeMat.color.setHex(0xFF2222);
            if (tRig.reverseSpot) tRig.reverseSpot.intensity = 0;
            tRig.revMat.color.setHex(0x334155);
            job.waitingForDbStage = 1;
            if (job._loggedHoldKey !== 'HOLD_S1') {
                job._loggedHoldKey = 'HOLD_S1';
                addSimLog(`⏳ [FOLLOW STAGE] Truk ${job.truckPlate} (${job.awb}) siaga di Gate TMS — menunggu klik Tahap 1.`);
            }
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = `TAHAP 1 STANDBY: SIAGA GATE TMS <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold" title="Jalankan Tahap 1 di simulation.php atau klik ⇄ Auto">TUNGGU KLIK TAHAP 1 / ⇄ AUTO</span>`;
            }
            return false;
        } else {
            job.waitingForDbStage = null;
            job[progressKey] = candP;
            p = candP;
            curX = candSample.x; curZ = candSample.z;
            tRig.group.position.set(curX, 0, curZ);
            tRig.group.rotation.y = Math.atan2(candSample.dx, candSample.dz);
            const ds = Math.max(0, candSample.s - (tRig.group._prevDist || 0));
            tRig.group._prevDist = candSample.s;
            tRig.wheels.forEach(w => { w.rotation.x += ds / 0.50; });
            steerAngle = THREE.MathUtils.clamp(-candSample.kappa * 6.5, -0.42, 0.42);
            tRig.brakeMat.color.setHex(p > 0.60 ? 0xFF2222 : 0x991B1B);
            if (tRig.reverseSpot) tRig.reverseSpot.intensity = 0;
            tRig.revMat.color.setHex(0x334155);

            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = `${stageTag}: TRUK ${job.truckPlate} → BAY ${targetBayNum} <span class="text-[8px] px-1.5 py-0.5 rounded bg-sky-500/30 text-sky-200 font-extrabold">INBOUND LANE</span>`;
            }

            if (!job._gateOpenedLog && curZ >= -82.5) {
                job._gateOpenedLog = true;
                if (stageTag === 'TAHAP 1' && !job.stage1Synced && !job.replayOnly && job.cargoId && job.cargoId !== 'CRG-DEMO') {
                    job.stage1Synced = true;
                    queueDbStageSync(job, 1);
                } else if (typeof window._updateGateVmsBoard === 'function') {
                    window._updateGateVmsBoard(job.truckPlate, job.dockSlot, 'TAS-ACTIVE');
                }
                addSimLog(`🚧 [GATE ACCESS] Truk ${job.truckPlate} (${job.awb}) melintasi Portal ANPR Gerbang TMS.`);
            }
        }
    } else if (p < 0.74) {
        job[progressKey] = candP;
        p = candP;
        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) stEl.innerHTML = `${stageTag}: PERSIAPAN MUNDUR BAY ${targetBayNum} <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">SHIFT R</span>`;
        }
        const stopSample = evalTruckSpline(pathPlan.fwd, 1.0);
        curX = stopSample.x; curZ = stopSample.z;
        tRig.group.position.set(curX, 0, curZ);
        tRig.group.rotation.y = Math.atan2(stopSample.dx, stopSample.dz);
        tRig.group._prevDist = 0;
        const revStartSample = evalTruckSpline(pathPlan.rev, 0.0);
        steerAngle = THREE.MathUtils.clamp(revStartSample.kappa * 6.5, -0.42, 0.42);
        tRig.brakeMat.color.setHex(0xFF2222);
        if (tRig.reverseSpot) tRig.reverseSpot.intensity = (p > 0.705) ? 2.4 : 0;
        tRig.revMat.color.setHex((p > 0.705) ? 0xFFFFFF : 0x334155);

        if (!job._reverseLog && p > 0.705) {
            job._reverseLog = true;
            addSimLog(`⏪ [REVERSING] ${job.truckPlate} mundur presisi masuk ke ${job.dockSlot}.`);
        }
    } else {
        job[progressKey] = candP;
        p = candP;
        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) stEl.innerHTML = `${stageTag}: TRUK ${job.truckPlate} KE BAY ${targetBayNum} <span class="text-[8px] px-1.5 py-0.5 rounded bg-blue-500/30 text-blue-200 font-extrabold">REVERSING</span>`;
        }
        const uRev = easeInOutQuad(Math.min(1.0, (p - 0.74) / 0.26));
        const sample = evalTruckSpline(pathPlan.rev, uRev);
        curX = sample.x; curZ = sample.z;
        tRig.group.position.set(curX, 0, curZ);
        tRig.group.rotation.y = Math.atan2(-sample.dx, -sample.dz);
        const ds = Math.max(0, sample.s - (tRig.group._prevDist || 0));
        tRig.group._prevDist = sample.s;
        tRig.wheels.forEach(w => { w.rotation.x -= ds / 0.50; });
        steerAngle = THREE.MathUtils.clamp(sample.kappa * 6.5, -0.42, 0.42);
        tRig.brakeMat.color.setHex(p > 0.94 ? 0xFF2222 : 0x991B1B);
        if (tRig.reverseSpot) tRig.reverseSpot.intensity = 2.8;
        tRig.revMat.color.setHex((Math.sin(Date.now() * 0.015) > 0) ? 0xFFFFFF : 0xAAAAAA);
    }

    tRig.steerPivots.forEach(pv => { pv.rotation.y = THREE.MathUtils.lerp(pv.rotation.y, steerAngle, Math.min(1, dt * 8)); });

    if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
        const camX = curX - 11.5;
        const camZ = Math.min(curZ - 13.5, -55.0);
        camera.position.lerp(new THREE.Vector3(camX, 11.2, camZ), dt * 2.8);
        controls.target.lerp(new THREE.Vector3(curX, 2.0, curZ + 2.5), dt * 2.8);
    }

    if ((job[progressKey] || 0) >= 1.0) {
        tRig.group.position.set(bayX, 0, -42.15);
        tRig.group.rotation.y = Math.PI;
        tRig.group._prevDist = 0;
        tRig.steerPivots.forEach(pv => { pv.rotation.y = 0; });
        tRig.brakeMat.color.setHex(0x991B1B);
        if (tRig.reverseSpot) tRig.reverseSpot.intensity = 0;
        tRig.revMat.color.setHex(0x334155);
        return true;
    }
    return false;
}

/**
 * Mengarahkan kamera Ikuti Kargo agar masuk ke dalam Ruang Karantina 3B (tanpa terhalang atap/dinding),
 * lalu menyusuri jalur Reject Bay 04 hingga masuk ke bak truk terbuka di sisi apron utara.
 */
function updateQuarantineAndBay04FollowCamera(curX, curZ, dt) {
    if (curZ >= -16.5 && curZ <= -7.5 && curX >= 6.0 && curX < 14.6) {
        // Mendekati & masuk melalui Portal Barat Ruang Karantina 3B (X = 14.0, Z = -12.0)
        camera.position.lerp(new THREE.Vector3(curX - 3.6, 2.40, -10.5), dt * 4.2);
        controls.target.lerp(new THREE.Vector3(Math.min(24.5, curX + 4.0), 1.15, -12.0), dt * 4.2);
    } else if (curZ >= -16.5 && curZ <= -7.5 && curX >= 14.6) {
        // Benar-benar berada DI DALAM Ruang Karantina 3B (X:14..30, Y<4.0, Z:-17..-7)
        const camInX = Math.max(15.2, Math.min(27.2, curX - 3.4));
        camera.position.lerp(new THREE.Vector3(camInX, 2.60, -8.6), dt * 4.5);
        controls.target.lerp(new THREE.Vector3(Math.min(27.2, curX + 1.0), 1.15, -12.0), dt * 4.5);
    } else if (curZ < -16.5 && curZ >= -33.2) {
        // Keluar Portal Utara Karantina menuju pintu Reject Bay 04 di dalam gedung gudang
        camera.position.lerp(new THREE.Vector3(24.0, 2.95, curZ + 5.2), dt * 3.8);
        controls.target.lerp(new THREE.Vector3(27.5, 1.15, curZ - 3.5), dt * 3.8);
    } else if (curZ < -33.2) {
        // Melewati pintu dermaga Bay 04 langsung ke dalam bak truk pengangkut di sisi apron
        camera.position.lerp(new THREE.Vector3(20.5, 4.6, -49.5), dt * 3.8);
        controls.target.lerp(new THREE.Vector3(27.5, 1.5, -40.5), dt * 3.8);
    } else {
        camera.position.lerp(new THREE.Vector3(curX - 7.5, 7.2, curZ + 8.5), dt * 3.0);
        controls.target.lerp(new THREE.Vector3(curX, 1.4, curZ), dt * 3.0);
    }
}

function updateSingleJobTick(job, dt, focusedId) {
    if (!job || job.finished) return;
    const bayNum = job.bay;
    const bayX = BAY_X_COORDS[bayNum] ?? -5.0;
    const tRig = job.truckRig;
    const cRig = job.cargoRig;
    const isFocused = (job.id === focusedId);

    if (job.truckState === 'DEPARTING' && job.phase !== 7) {
        updateTruckDeparture(job, dt, isFocused);
    }

    // ─── FASE 1: TRUK MASUK JALUR KEDATANGAN (-5.5) -> MANUVER YARD -> MUNDUR KE DERMAGA
    if (job.phase === 1) {
        const arrivedBay = driveTruckApproachStep(job, bayNum, dt, isFocused, 'progress', 'TAHAP 1', 0.048);
        if (arrivedBay) {
            if (!job.stage1Synced) {
                job.stage1Synced = true;
                queueDbStageSync(job, 1);
            }
            job.truckState = 'DOCKED';
            job.phase = 2;
            job.progress = 0;
            playSound('beep');
            addSimLog(`📡 [DOCKING BAY ${bayNum}] ${job.truckPlate} (${job.awb}) merapat di ${job.dockSlot}.`);
            if (isFocused) {
                updateStepperUI(2);
                showMilestone(`DOCKING ${job.dockSlot}`, `Truk ${job.truckPlate} tiba. Sinkron DB Stage 2 (ARRIVED).`);
            }
        }
    }

    // ─── FASE 2: BONGKAR KARGO & VALIDASI SCAN AIDC RFID PORTAL
    else if (job.phase === 2) {
        const followMode2 = isJobFollowMode(job);
        const cp2 = followMode2 ? getJobFollowCheckpoint(job) : null;
        if (followMode2 && (cp2.maxPhase < 2 || (cp2.maxPhase === 2 && cp2.maxProgress < 0.5))) {
            tRig.group.position.set(bayX, 0, -42.15);
            tRig.group.rotation.y = Math.PI;
            tRig.tDoorL.rotation.y = 0;
            tRig.tDoorR.rotation.y = 0;
            tRig.bedPal.visible = true;
            tRig.bedBox.visible = true;
            cRig.group.visible = false;
            job.waitingForDbStage = 2;
            if (job._loggedHoldKey !== 'HOLD_S2') {
                job._loggedHoldKey = 'HOLD_S2';
                addSimLog(`⏳ [FOLLOW STAGE] ${job.truckPlate} terparkir di ${job.dockSlot} — menunggu klik Tahap 2 (Scan RFID).`);
            }
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = `TAHAP 2 STANDBY: TERPARKIR DI ${agentEsc(job.dockSlot)} <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU TAHAP 2</span>`;
            }
            return;
        }
        job.waitingForDbStage = null;

        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) stEl.innerHTML = 'TAHAP 2: VALIDASI RFID &amp; UNLOAD KARGO <span class="text-[8px] px-1.5 py-0.5 rounded bg-blue-500/30 text-blue-200 font-extrabold animate-pulse">SCANNING RFID</span>';
        }
        const catchup2 = (followMode2 && cp2.maxPhase > 2) ? 1.45 : 1.0;
        job.progress += dt * (bayNum === 2 ? 0.075 : 0.062) * catchup2;
        tRig.group.position.set(bayX, 0, -42.15);
        tRig.group.rotation.y = Math.PI;

        const doorT = easeOutQuad(Math.min(1.0, job.progress * 2.5));
        tRig.tDoorL.rotation.y = THREE.MathUtils.lerp(0, -Math.PI * 0.65, doorT);
        tRig.tDoorR.rotation.y = THREE.MathUtils.lerp(0, Math.PI * 0.65, doorT);

        if (job.progress > 0.10) {
            tRig.bedPal.visible = false;
            tRig.bedBox.visible = false;
            cRig.group.visible = true;
            cRig.palWoodGroup.visible = true;
            cRig.palUldGroup.visible = false;

            const cargoT = Math.min(1.0, (job.progress - 0.10) / 0.90);
            let curX = -5.0, curZ = -27.5;
            if (bayNum === 2) {
                curX = -5.0;
                curZ = THREE.MathUtils.lerp(-39.75, -27.5, easeInOutQuad(cargoT));
            } else if (cargoT < 0.30) {
                curX = bayX;
                curZ = THREE.MathUtils.lerp(-39.75, -31.0, easeInOutQuad(cargoT / 0.30));
            } else if (cargoT < 0.78) {
                curX = THREE.MathUtils.lerp(bayX, -5.0, easeInOutQuad((cargoT - 0.30) / 0.48));
                curZ = -31.0;
            } else {
                curX = -5.0;
                curZ = THREE.MathUtils.lerp(-31.0, -27.5, easeInOutQuad((cargoT - 0.78) / 0.22));
            }
            cRig.group.position.set(curX, 0.65, curZ);

            if (curZ >= -29.0 && !job._rfidBeeped) {
                job._rfidBeeped = true;
                playSound('beep');
                addSimLog(`📡 [RFID SCAN] Tag GS1 SSCC ${job.awb} terbaca di Portal AIDC!`);
                if (!job.stage2Synced) {
                    job.stage2Synced = true;
                    queueDbStageSync(job, 2);
                }
            }
        }

        if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
            const trackX = cRig.group.visible ? cRig.group.position.x : bayX;
            const trackZ = cRig.group.visible ? cRig.group.position.z : -35.0;
            camera.position.lerp(new THREE.Vector3(trackX + 8.5, 6.5, trackZ + 7.5), dt * 2.8);
            controls.target.lerp(new THREE.Vector3(trackX, 1.8, trackZ), dt * 2.8);
        }

        if (job.progress >= 1.0) {
            cRig.group.position.set(-5.0, 0.65, -27.5);
            if (!job.stage2Synced) { job.stage2Synced = true; queueDbStageSync(job, 2); }
            if (!job.stage3Synced) { job.stage3Synced = true; queueDbStageSync(job, 3); }

            // Truk selesai bongkar → langsung berangkat keluar agar bay dapat menerima truk berikutnya
            if (job.truckState === 'DOCKED' || job.truckState === 'APPROACH') {
                job.truckState = 'DEPARTING';
                job.departProgress = 0;
            }

            job.phase = 3;
            job.progress = 0;
            addSimLog(`✅ [CMS MATCHED] ${job.awb} masuk X-Ray Line ${bayNum}. Truk ${job.truckPlate} keluar dermaga.`);
            if (isFocused) {
                updateStepperUI(3);
                showMilestone('RFID & CMS TERVERIFIKASI', `${job.awb} menuju X-Ray Line ${bayNum}. Truk ${job.truckPlate} selesai bongkar!`);
                renderAgentPanelForJob(job);
            }
        }
    }

    // ─── FASE 3: PEMERIKSAAN DUAL-VIEW X-RAY SCREENING (LINE 1 / 2 / 3)
    else if (job.phase === 3) {
        const lineX = getActiveXrayX(bayNum);
        const followMode3 = isJobFollowMode(job);
        const cp3 = followMode3 ? getJobFollowCheckpoint(job) : null;
        if (followMode3 && cp3.maxPhase < 3) {
            cRig.group.visible = true;
            cRig.group.position.set(-5.0, 0.65, -27.5);
            job.waitingForDbStage = 3;
            if (job._loggedHoldKey !== 'HOLD_S3') {
                job._loggedHoldKey = 'HOLD_S3';
                addSimLog(`⏳ [FOLLOW STAGE] ${job.awb} siap di feeder pra-X-Ray — menunggu klik Tahap 3 (Validasi e-AWB CMS).`);
            }
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = `TAHAP 3 STANDBY: SIAP MASUK X-RAY <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU TAHAP 3</span>`;
            }
            return;
        }

        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) stEl.innerHTML = `TAHAP 3: X-RAY LINE ${bayNum} (${job.awb}) <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">AI AVSEC</span>`;
        }

        if (!job.stage4Started && job.progress >= 0.08) {
            job.stage4Started = true;
            job.avsecWaitStart = Date.now();
            if (job.replayOnly || followMode3) {
                if (job.replayOnly) job.avsecApplied = true;
            } else {
                queueDbStageSync(job, 4, { avsec_decision: job.xrayResult });
            }
        }

        const catchup3 = (followMode3 && cp3.maxPhase > 3) ? 1.45 : 1.0;
        job.progress += dt * (bayNum === 2 ? 0.082 : 0.072) * catchup3;
        if (followMode3 && cp3.maxPhase === 3 && cp3.maxProgress <= 0.50) {
            if (job.progress >= 0.50) {
                job.progress = 0.50;
                job.waitingForDbStage = 4;
                if (job._loggedHoldKey !== 'HOLD_S4') {
                    job._loggedHoldKey = 'HOLD_S4';
                    addSimLog(`⏳ [FOLLOW STAGE] ${job.awb} di terowongan X-Ray — menunggu hasil Tahap 4 (AI AVSEC).`);
                }
                if (isFocused) {
                    const stEl = document.getElementById('hud-stage-name');
                    if (stEl) stEl.innerHTML = `TAHAP 4 STANDBY: TEROWONGAN X-RAY <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU AVSEC</span>`;
                }
            }
        } else {
            job.waitingForDbStage = null;
            if (job.replayOnly) {
                job.avsecApplied = true;
            }
            if (followMode3 && cp3.maxPhase >= 4) {
                job.avsecApplied = true;
            }
            if (job.progress >= 0.50 && !job.avsecApplied) {
                const timedOut = job.avsecWaitStart && (Date.now() - job.avsecWaitStart) > 14000;
                if (timedOut) job.avsecApplied = true;
                else job.progress = 0.50;
            }
        }

        const t = Math.min(1.0, job.progress);
        let curX = -5.0, curZ = -27.5;
        if (bayNum === 2) {
            curX = -5.0;
            curZ = (t < 0.50) ? THREE.MathUtils.lerp(-27.5, -19.0, easeInOutQuad(t / 0.50)) : THREE.MathUtils.lerp(-19.0, -14.8, easeInOutQuad((t - 0.50) / 0.50));
        } else if (t < 0.14) {
            curX = -5.0;
            curZ = THREE.MathUtils.lerp(-27.5, -24.5, easeInOutQuad(t / 0.14));
        } else if (t < 0.34) {
            curX = THREE.MathUtils.lerp(-5.0, lineX, easeInOutQuad((t - 0.14) / 0.20));
            curZ = -24.5;
        } else if (t < 0.50) {
            curX = lineX;
            curZ = THREE.MathUtils.lerp(-24.5, -19.0, easeInOutQuad((t - 0.34) / 0.16));
        } else {
            curX = lineX;
            curZ = THREE.MathUtils.lerp(-19.0, -14.8, easeInOutQuad((t - 0.50) / 0.50));
        }
        cRig.group.position.set(curX, 0.65, curZ);

        if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
            camera.position.lerp(new THREE.Vector3(curX + 6.5, 6.5, curZ + 5.5), dt * 2.8);
            controls.target.lerp(new THREE.Vector3(curX, 1.6, curZ), dt * 2.8);
        }

        if (job.progress >= 1.0) {
            cRig.group.position.set(lineX, 0.65, -14.8);
            job.phase = 4;
            job.progress = 0;
            job._divSoundPlayed = false;
            if (job.xrayResult === 'SUSPECT') {
                playSound('alert');
                addSimLog(`🚨 [AVSEC ALERT] ${job.awb} SUSPECT di Line ${bayNum}! Dialihkan ke Ruang Karantina.`, true);
                if (isFocused) {
                    updateStepperUI(4, 4);
                    showMilestone('KARANTINA AVSEC', `${job.awb} terdeteksi SUSPECT → Ruang Karantina (3B).`, 'fa-triangle-exclamation', true);
                }
            } else {
                playSound('pass');
                addSimLog(`✅ [AVSEC PASS] ${job.awb} dinyatakan CLEARED di Line ${bayNum}.`);
                if (isFocused) {
                    updateStepperUI(4);
                    showMilestone('X-RAY CLEARED', `${job.awb} aman → Central Storage & Build-Up ULD.`);
                }
            }
            if (isFocused) renderAgentPanelForJob(job);
        }
    }

    // ─── FASE 4: PERCABANGAN (RUANG KARANTINA vs CENTRAL STORAGE)
    else if (job.phase === 4) {
        const lineX = getActiveXrayX(bayNum);
        if (job.xrayResult === 'SUSPECT') {
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = 'TAHAP 3B: ISOLASI KARANTINA <span class="text-[8px] px-1.5 py-0.5 rounded bg-rose-500/30 text-rose-200 font-extrabold">HOLD</span>';
            }
            job.progress += dt * (bayNum === 1 ? 0.068 : 0.080);
            const t = Math.min(1.0, job.progress);
            let curX = lineX, curY = 0.65, curZ = -12.0;
            if (t < 0.14) {
                curX = lineX;
                curZ = THREE.MathUtils.lerp(-14.8, -12.0, easeInOutQuad(t / 0.14));
            } else if (t < 0.90) {
                curX = THREE.MathUtils.lerp(lineX, 22.0, easeInOutCubic((t - 0.14) / 0.76));
                curZ = -12.0;
            } else {
                const u = easeInOutQuad((t - 0.90) / 0.10);
                curX = THREE.MathUtils.lerp(22.0, 24.5, u);
                curY = THREE.MathUtils.lerp(0.65, 1.05, u);
                curZ = -12.0;
            }
            cRig.group.position.set(curX, curY, curZ);

            if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
                updateQuarantineAndBay04FollowCamera(curX, curZ, dt);
            }

            if (job.progress >= 1.0) {
                if (job.replayReturnFlow) {
                    addSimLog(`⛔ [REPLAY TAHAP 4] ${job.awb} ditolak di AVSEC Zone 3B — langsung memobilisasi barang kembali ke truk Bay 04!`, true);
                    showMilestone('REPLAY PENOLAKAN TAHAP 4', `${job.awb} ditolak AVSEC → memanggil truk & kembali ke Bay 04.`, 'fa-triangle-exclamation', true);
                    initiateCargoReturnToTruck(job, {
                        originStage: 4,
                        source: 'QUARANTINE',
                        rejectReason: job.rejectionReason
                    });
                    if (isFocused) {
                        updateStepperUI(4, 4);
                        renderAgentPanelForJob(job);
                    }
                    renderLiveQueueHud();
                    return;
                }
                const holdIdx = liveJobs.filter(j => j.quarantined && j.id !== job.id).length;
                const holdOffZ = ((holdIdx % 3) - 1) * 0.72;
                cRig.group.position.set(WAYPOINTS.cargoQuarantineTable.x, WAYPOINTS.cargoQuarantineTable.y, WAYPOINTS.cargoQuarantineTable.z + holdOffZ);
                job.quarantined = true;
                job.finished = true;
                addSimLog(`🛑 [KARANTINA] ${job.awb} ditahan di Zona 3B. Pilih Tolak (Kembalikan ke Truk) atau Rilis Sekunder.`, true);
                showMilestone('DITAHAN DI KARANTINA 3B', `${job.awb} menunggu keputusan inspektur AVSEC (Retur ke Truk / Rilis).`, 'fa-shield-halved', true);
                if (isFocused) renderAgentPanelForJob(job);
                renderLiveQueueHud();
                tryDispatchFromQueue();
            }
        } else {
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) {
                    stEl.innerHTML = job.releasingFromQuarantine
                        ? 'TAHAP 4: RILIS KARANTINA 3B → ULD <span class="text-[8px] px-1.5 py-0.5 rounded bg-emerald-500/30 text-emerald-200 font-extrabold">RELEASED</span>'
                        : 'TAHAP 4: STORAGE &amp; PERAKITAN ULD <span class="text-[8px] px-1.5 py-0.5 rounded bg-emerald-500/30 text-emerald-200 font-extrabold">BUILD-UP</span>';
                }
            }
            const prevP = job.progress;
            job.progress = Math.min(1.0, prevP + dt * (job.releasingFromQuarantine ? 0.064 : (bayNum === 2 ? 0.075 : 0.068)));
            const t = job.progress;

            if (job.releasingFromQuarantine) {
                if (t < 0.14) {
                    const u = easeInOutQuad(t / 0.14);
                    cRig.group.position.set(THREE.MathUtils.lerp(24.5, 22.0, u), THREE.MathUtils.lerp(1.05, 0.65, u), -12.0);
                } else if (t < 0.42) {
                    cRig.group.position.set(THREE.MathUtils.lerp(22.0, -5.0, easeInOutCubic((t - 0.14) / 0.28)), 0.65, -12.0);
                } else if (t < 0.70) {
                    cRig.group.position.set(-5.0, 0.65, THREE.MathUtils.lerp(-12.0, 8.0, easeInOutQuad((t - 0.42) / 0.28)));
                } else if (t < 0.86) {
                    cRig.group.position.set(THREE.MathUtils.lerp(-5.0, 0.0, easeInOutQuad((t - 0.70) / 0.16)), 0.65, 8.0);
                } else {
                    cRig.group.position.set(0.0, 0.65, 8.0);
                    if ((t - 0.86) / 0.14 > 0.4) { cRig.palWoodGroup.visible = false; cRig.palUldGroup.visible = true; }
                }
            } else if (bayNum === 2) {
                if (t < 0.55) cRig.group.position.set(-5.0, 0.65, THREE.MathUtils.lerp(-14.8, 8.0, easeInOutQuad(t / 0.55)));
                else if (t < 0.78) cRig.group.position.set(THREE.MathUtils.lerp(-5.0, 0.0, easeInOutQuad((t - 0.55) / 0.23)), 0.65, 8.0);
                else {
                    cRig.group.position.set(0.0, 0.65, 8.0);
                    if ((t - 0.78) / 0.22 > 0.4) { cRig.palWoodGroup.visible = false; cRig.palUldGroup.visible = true; }
                }
            } else {
                if (t < 0.10) cRig.group.position.set(lineX, 0.65, THREE.MathUtils.lerp(-14.8, -12.0, easeInOutQuad(t / 0.10)));
                else if (t < 0.28) cRig.group.position.set(THREE.MathUtils.lerp(lineX, -5.0, easeInOutQuad((t - 0.10) / 0.18)), 0.65, -12.0);
                else if (t < 0.62) cRig.group.position.set(-5.0, 0.65, THREE.MathUtils.lerp(-12.0, 8.0, easeInOutQuad((t - 0.28) / 0.34)));
                else if (t < 0.80) cRig.group.position.set(THREE.MathUtils.lerp(-5.0, 0.0, easeInOutQuad((t - 0.62) / 0.18)), 0.65, 8.0);
                else {
                    cRig.group.position.set(0.0, 0.65, 8.0);
                    if ((t - 0.80) / 0.20 > 0.4) { cRig.palWoodGroup.visible = false; cRig.palUldGroup.visible = true; }
                }
            }

            if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
                camera.position.lerp(new THREE.Vector3(cRig.group.position.x + 8.5, 8.5, cRig.group.position.z + 9.5), dt * 2.8);
                controls.target.lerp(new THREE.Vector3(cRig.group.position.x, 1.6, cRig.group.position.z), dt * 2.8);
            }

            if (t >= 1.0) {
                cRig.palWoodGroup.visible = false;
                cRig.palUldGroup.visible = true;
                cRig.group.position.set(0.0, 0.65, 8.0);
                if (isJobFollowMode(job) && getJobFollowCheckpoint(job).maxPhase < 5) {
                    job.waitingForDbStage = 5;
                    if (job._loggedHoldKey !== 'HOLD_S5') {
                        job._loggedHoldKey = 'HOLD_S5';
                        addSimLog(`⏳ [FOLLOW STAGE] ${job.awb} dirakit ke ULD — menunggu klik Tahap 5 (Timbangan Smart Scale).`);
                    }
                    if (isFocused) {
                        updateStepperUI(4);
                        const stEl = document.getElementById('hud-stage-name');
                        if (stEl) stEl.innerHTML = `TAHAP 5 STANDBY: ULD SIAP DITIMBANG <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU TAHAP 5</span>`;
                    }
                    return;
                }
                const scaleBusy = liveJobs.some(o => o.id !== job.id && !o.finished && o.phase === 5 && !o.overloadHold);
                if (!scaleBusy) {
                    job.waitingForDbStage = null;
                    job.releasingFromQuarantine = false;
                    job.phase = 5;
                    job.progress = 0;
                    addSimLog(`📦 [BUILD-UP] ${job.awb} dirakit ke ULD AKE. Menuju Smart Scale 15T.`);
                    if (isFocused) {
                        updateStepperUI(5);
                        renderAgentPanelForJob(job);
                        showMilestone('PERAKITAN ULD SELESAI', `${job.awb} masuk Smart Scale 15T.`);
                    }
                }
            }
        }
    }

    // ─── FASE 5: PENIMBANGAN ULD LANTAI 15 TON (SMART FLOOR SCALE)
    else if (job.phase === 5) {
        const followMode5 = isJobFollowMode(job);
        const cp5 = followMode5 ? getJobFollowCheckpoint(job) : null;
        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) stEl.innerHTML = 'TAHAP 5: PENIMBANGAN ULD 15T <span class="text-[8px] px-1.5 py-0.5 rounded bg-purple-500/30 text-purple-200 font-extrabold">AI LOADMASTER</span>';
        }

        if (!job.stage5Started && job.progress >= 0.30) {
            job.stage5Started = true;
            job.scaleWaitStart = Date.now();
            if (job.replayOnly || followMode5) {
                job.loadmasterApplied = true;
            } else {
                queueDbStageSync(job, 5);
            }
        }
        if (!job.stage6Started && job.progress >= 0.80 && (job.loadmasterApplied || job.replayOnly)) {
            job.stage6Started = true;
            if (!job.replayOnly && !followMode5) {
                queueDbStageSync(job, 6);
            }
        }

        const catchup5 = (followMode5 && cp5.maxPhase > 5) ? 1.45 : 1.0;
        const stage5Rate = ((job.quickLoadBoost || isFillingPlaneAuto) ? 0.45 : 0.080) * catchup5;
        job.progress = Math.min(1.0, job.progress + dt * stage5Rate);
        if (job.progress >= 0.94 && !job.replayOnly && !followMode5) {
            const ready = (job.loadmasterApplied && job.stage6Started && (job.dbStage >= 7 || job.overloadRejected));
            const timedOut = job.scaleWaitStart && (Date.now() - job.scaleWaitStart) > 14000;
            if (!ready && !timedOut) {
                job.progress = 0.94;
            }
        }

        const targetWt = job.actualWeightKg || job.weight;
        const curX = THREE.MathUtils.lerp(0.0, 35.0, easeInOutQuad(Math.min(1.0, job.progress)));
        if (!job.overloadHold) {
            cRig.group.position.set(curX, 0.65, 8.0);
        }

        if (curX > 18.0 && !job._scaleFollowPassLogged && !job._overloadHandled) {
            const countT = (curX - 18.0) / 17.0;
            const dynamicKg = THREE.MathUtils.lerp(0, targetWt, Math.min(1.0, countT * 1.25));
            updateScaleDisplayTexture(dynamicKg, job.maxWeight, 'WEIGHING');
            if (isFocused) {
                const tScale = document.getElementById('telemetry-scale');
                if (tScale) tScale.textContent = dynamicKg.toFixed(1) + ' kg';
            }
        }

        if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
            camera.position.lerp(new THREE.Vector3(curX - 7.5, 7.5, 17.5), dt * 2.8);
            controls.target.lerp(new THREE.Vector3(curX, 1.8, 8.0), dt * 2.8);
        }

        if (job.progress >= 0.999) {
            const grossUld = targetWt + 75.0;
            // Penolakan Overload dipusatkan pada Tahap 6 (Build-Up ULD); Tahap 5 hanya menghentikan replay warisan jika explicitly tagged Stage 5.
            const isReplayRejectAt5 = Boolean(job.replayReturnFlow && Number(job.replayRejectStage || 0) === 5);
            const isReplayProceedTo6 = Boolean(job.replayReturnFlow && Number(job.replayRejectStage || 0) >= 6);
            const isOverweightStage5Audit = (grossUld > job.maxWeight);

            if (isReplayRejectAt5) {
                job.overloadRejected = true;
                job.progress = 0.999;
                if (!job._overloadHandled) {
                    job._overloadHandled = true;
                    updateScaleDisplayTexture(targetWt, job.maxWeight, isOverweightStage5Audit ? 'OVERWEIGHT' : 'REJECTED');
                    playSound('alert');
                    addSimLog(`⛔ [REPLAY TAHAP 5] ${job.awb}: Gross ${grossUld.toFixed(1)} kg ditolak di Smart Scale → Karantina 3B → Bay 04!`, true);
                    if (isFocused) updateStepperUI(5, 5);
                    showMilestone('REPLAY PENOLAKAN TAHAP 5', `${job.awb} menuju Ruang Karantina 3B → kembali ke truk Bay 04.`, 'fa-weight-scale', true);
                    initiateCargoReturnToTruck(job, {
                        originStage: 5,
                        source: 'SCALE',
                        rejectReason: job.rejectionReason,
                        startPos: { x: 35.0, y: 0.65, z: 8.0 }
                    });
                    if (isFocused) renderAgentPanelForJob(job);
                    renderLiveQueueHud();
                }
                return;
            } else if (followMode5 && cp5.maxPhase < 6) {
                job.progress = 0.999;
                cRig.group.position.set(35.0, 0.65, 8.0);
                job.waitingForDbStage = 6;
                if (!job._scaleFollowPassLogged) {
                    job._scaleFollowPassLogged = true;
                    updateScaleDisplayTexture(targetWt, job.maxWeight, isOverweightStage5Audit ? 'OVERWEIGHT' : 'PASS');
                    if (isFocused) {
                        const tScale = document.getElementById('telemetry-scale');
                        if (tScale) tScale.textContent = targetWt.toFixed(1) + ' kg';
                        renderAgentPanelForJob(job);
                    }
                    if (job.isHea && !job._heaPaymentAlerted) {
                        job._heaPaymentAlerted = true;
                        const heaAmtStr = 'Rp ' + Number(job.heavySurchargeIdr || 250000).toLocaleString('id-ID');
                        addSimLog(`💳 [NOTIFIKASI HEA] ${job.awb}: Heavy Cargo (${Number(job.volumeCbm || 0).toFixed(2)} m³ / ${targetWt.toFixed(1)} kg) → Tambahan ${heaAmtStr}.`, true);
                        if (isFocused) {
                            showMilestone('TIMBANGAN PASS · HEAVY CARGO (HEA)', `${job.awb} (${targetWt.toFixed(1)} kg) → Tambahan biaya ${heaAmtStr}`, 'fa-credit-card', true);
                        }
                    }
                }
                if (job._loggedHoldKey !== 'HOLD_S6') {
                    job._loggedHoldKey = 'HOLD_S6';
                    addSimLog(`⏳ [FOLLOW STAGE] ${job.awb}: Smart Scale ${targetWt.toFixed(1)} kg tercatat — menunggu klik Tahap 6 (Build-Up ULD & Load Plan).`);
                }
                if (isFocused) {
                    updateStepperUI(5);
                    const stEl = document.getElementById('hud-stage-name');
                    if (stEl) stEl.innerHTML = `TAHAP 6 STANDBY: SCALE ${targetWt.toFixed(1)} KG <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU TAHAP 6</span>`;
                }
                return;
            } else {
                const loaderBusy = liveJobs.some(o => o.id !== job.id && !o.finished && o.phase === 6);
                const planeAccepting = (planeFlightState === 'LOADING' && planeLoadedItems.length < PLANE_MAX_SLOTS);
                const willRejectAtStage6 = isReplayProceedTo6 || isOverweightStage5Audit || !!job.overloadRejected;
                const canEnterPhase6 = !loaderBusy && (planeAccepting || willRejectAtStage6);
                if (canEnterPhase6) {
                    job.waitingForDbStage = null;
                    updateScaleDisplayTexture(targetWt, job.maxWeight, isOverweightStage5Audit ? 'OVERWEIGHT' : 'PASS');
                    playSound(isOverweightStage5Audit ? 'beep' : 'pass');
                    airsideShutter.position.y = 5.2;
                    if (hlElevatorGroup) hlElevatorGroup.position.y = 0.55;
                    if (updateHighLoaderScissors) updateHighLoaderScissors(0.55);

                    job.phase = 6;
                    job.progress = 0;
                    const heaAmtStr = job.isHea ? ('Rp ' + Number(job.heavySurchargeIdr || 250000).toLocaleString('id-ID')) : '';
                    if (job.isHea && !job._heaPaymentAlerted) {
                        job._heaPaymentAlerted = true;
                        addSimLog(`💳 [NOTIFIKASI PEMBAYARAN HEA] ${job.awb} (${job.truckPlate}): Heavy Cargo (${Number(job.volumeCbm || 0).toFixed(2)} m³ / ${targetWt.toFixed(1)} kg) — Tambahan biaya ${heaAmtStr}.`, true);
                    }
                    addSimLog(isOverweightStage5Audit
                        ? `⚖️ [SMART SCALE] ${job.awb}: Berat ${targetWt} kg tercatat (Gross ${grossUld.toFixed(1)} kg) → diteruskan ke Evaluasi Loadmaster Tahap 6.`
                        : `✅ [SMART SCALE PASS] ${job.awb}: ${targetWt} kg OK${job.isHea ? ` · HEA Surcharge ${heaAmtStr}` : ''}. Memasuki Build-Up ULD & High-Loader (Tahap 6)!`);
                    if (isFocused) {
                        updateStepperUI(6);
                        renderAgentPanelForJob(job);
                        if (job.isHea && !isOverweightStage5Audit) {
                            showMilestone('LOADMASTER PASS · TAMBAHAN PEMBAYARAN HEA', `${job.awb} berstatus Heavy Cargo (Vol ${Number(job.volumeCbm || 0).toFixed(2)} m³) → Tambahan biaya ${heaAmtStr}`, 'fa-credit-card', true);
                        } else if (!isOverweightStage5Audit) {
                            showMilestone('AI LOADMASTER PASS', `${job.awb} siap dimuat via High-Loader!`);
                        }
                    }
                }
            }
        }
    }

    // ─── FASE 6: ELEVASI HIGH-LOADER & PEMUATAN KE BOEING 777F
    else if (job.phase === 6) {
        const followMode6 = isJobFollowMode(job);
        const cp6 = followMode6 ? getJobFollowCheckpoint(job) : null;
        const holdAtDoor777F = (followMode6 && cp6.maxPhase === 6 && cp6.maxProgress <= 0.69);

        if (isFocused) {
            const stEl = document.getElementById('hud-stage-name');
            if (stEl) {
                stEl.innerHTML = holdAtDoor777F && job.progress >= 0.675
                    ? 'TAHAP 7 STANDBY: SIAP DI PINTU BOEING 777F <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">TUNGGU TAHAP 7</span>'
                    : 'TAHAP 6: HIGH-LOADER &amp; MUAT BOEING 777F <span class="text-[8px] px-1.5 py-0.5 rounded bg-sky-500/30 text-sky-200 font-extrabold">LOADING</span>';
            }
        }
        airsideShutter.position.y = 5.2;
        const stage6Rate = (job.quickLoadBoost || isFillingPlaneAuto) ? 0.28 : 0.095;
        if (holdAtDoor777F) {
            job.progress = Math.min(0.68, job.progress + dt * stage6Rate);
        } else {
            job.waitingForDbStage = null;
            job.progress += dt * stage6Rate;
        }

        const tDoor = document.getElementById('telemetry-door');
        const tElev = document.getElementById('telemetry-elevator');

        if (job.progress < 0.28) {
            const subT = job.progress / 0.28;
            cRig.group.position.x = THREE.MathUtils.lerp(35.0, 63.0, easeInOutQuad(subT));
            const targetWt6 = Number(job.actualWeightKg || job.weight);
            const grossUld6 = targetWt6 + 75.0;
            const isReplayReject6 = Boolean(job.replayReturnFlow && Number(job.replayRejectStage || 0) >= 6);
            const isDbAlreadyCleared6 = (job.dbStatus === 'ALLOCATED' || job.dbStatus === 'LOADED');
            const isOverload6 = isReplayReject6 || (!job.replayOnly && !isDbAlreadyCleared6 && ((grossUld6 > job.maxWeight) || !!job.overloadRejected || Boolean(job.loadmasterResult && job.loadmasterResult.uld_overload)));

            if (isOverload6 && job.progress >= 0.16 && !job._overloadHandled) {
                job._overloadHandled = true;
                job.overloadRejected = true;
                const stopX = cRig.group.position.x;
                cRig.group.position.set(stopX, 0.65, 8.0);
                updateScaleDisplayTexture(targetWt6, job.maxWeight, grossUld6 > job.maxWeight ? 'OVERWEIGHT' : 'REJECTED');
                playSound('alert');
                if (isFocused) updateStepperUI(6, 6);

                if (job.replayReturnFlow) {
                    addSimLog(`⛔ [REPLAY TAHAP 6 · BUILD-UP ULD REJECT] ${job.awb} ditolak Loadmaster — dialihkan masuk Ruang Karantina 3B → truk Bay 04!`, true);
                    showMilestone('REPLAY PENOLAKAN TAHAP 6', `${job.awb} ditolak di Build-Up ULD → masuk Ruang Karantina 3B → kembali ke Bay 04.`, 'fa-boxes-packing', true);
                    initiateCargoReturnToTruck(job, {
                        originStage: 6,
                        source: 'SCALE',
                        rejectReason: job.rejectionReason,
                        startPos: { x: stopX, y: 0.65, z: 8.0 }
                    });
                    if (isFocused) renderAgentPanelForJob(job);
                    renderLiveQueueHud();
                } else if (!followMode6 && !job.replayOnly) {
                    triggerOverloadReturnAction(job.id, 6, `Kelebihan muatan ULD AKE pada Build-Up Tahap 6 (${grossUld6.toFixed(1)} kg > ${job.maxWeight} kg)`);
                } else {
                    const holdIdx = liveJobs.filter(j => j.overloadHold && j.id !== job.id).length;
                    const holdOffZ = 11.4 + ((holdIdx % 3) * 1.35);
                    cRig.group.position.set(stopX, 0.65, holdOffZ);
                    cRig.cTag.material.color.setHex(0xEF4444);
                    job.returnStartPos = { x: stopX, y: 0.65, z: holdOffZ };
                    job.overloadHold = true;
                    job.finished = true;
                    addSimLog(`⛔ [OVERLOAD TAHAP 6] ${job.awb} melebihi kapasitas ULD (${grossUld6.toFixed(1)} kg > ${job.maxWeight} kg) — siap dikembalikan via Karantina 3B → Bay 04.`, true);
                    showMilestone('OVERLOAD TAHAP 6 REJECTED', `${job.awb} melebihi kapasitas ULD (${grossUld6.toFixed(1)} kg) — klik Kembalikan ke Truk.`, 'fa-weight-scale', true);
                    if (isFocused) renderAgentPanelForJob(job);
                    renderLiveQueueHud();
                    tryDispatchFromQueue();
                }
                return;
            }
            if (job.progress >= 0.17 && planeCargoDoorHatch) {
                planeCargoDoorHatch.rotation.z = THREE.MathUtils.lerp(planeCargoDoorHatch.rotation.z, -Math.PI * 0.42, Math.min(1, dt * 6.0));
                if (tDoor) {
                    const openPct = Math.min(100, Math.round(((job.progress - 0.17) / 0.11) * 100));
                    tDoor.textContent = 'HOLD OPEN (' + openPct + '%)';
                    tDoor.className = 'font-black text-amber-300 font-mono';
                }
            }
        } else if (holdAtDoor777F || job.progress < 0.68) {
            const subT = Math.min(1.0, (job.progress - 0.28) / 0.40);
            const curY = THREE.MathUtils.lerp(0.55, 3.85, easeInOutCubic(subT));
            cRig.group.position.x = 63.0;
            if (hlElevatorGroup) hlElevatorGroup.position.y = curY;
            if (updateHighLoaderScissors) updateHighLoaderScissors(curY);
            cRig.group.position.y = curY + 0.1;
            if (planeCargoDoorHatch) {
                planeCargoDoorHatch.rotation.z = THREE.MathUtils.lerp(planeCargoDoorHatch.rotation.z, -Math.PI * 0.42, Math.min(1, dt * 6.0));
            }
            if (tElev) tElev.textContent = curY.toFixed(2) + ' m';
            if (tDoor) {
                tDoor.textContent = holdAtDoor777F && job.progress >= 0.675 ? 'SIAP MUAT (TUNGGU THP 7)' : 'HOLD OPEN (3.85m)';
                tDoor.className = holdAtDoor777F && job.progress >= 0.675 ? 'font-black text-amber-300 font-mono' : 'font-black text-emerald-400 font-mono';
            }
            if (hlStrobeMeshes && hlStrobeMeshes.length) {
                const flashOn = (Math.sin(Date.now() * 0.025) > 0);
                hlStrobeMeshes.forEach(s => s.material.color.setHex(flashOn ? 0xFBBF24 : 0x78350F));
            }
            if (subT > 0.05 && subT < 0.12) playSound('hydraulic');
            if (holdAtDoor777F && job.progress >= 0.675) {
                job.waitingForDbStage = 7;
                if (job._loggedHoldKey !== 'HOLD_S7') {
                    job._loggedHoldKey = 'HOLD_S7';
                    addSimLog(`⏳ [FOLLOW STAGE] ${job.awb} terangkat di High-Loader (3.85m) depan palka 777F — menunggu klik Tahap 7 (Finalisasi & Loadsheet).`);
                }
            }
        } else {
            const subT = (job.progress - 0.68) / 0.32;
            cRig.group.position.x = THREE.MathUtils.lerp(63.0, 71.5, easeInOutQuad(subT));
            cRig.group.position.y = 3.95;
            if (tDoor) tDoor.textContent = 'HOLD TRANSFER (' + Math.round(subT * 100) + '%)';
        }

        if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
            camera.position.lerp(new THREE.Vector3(50.0, 9.5, -4.0), dt * 2.8);
            controls.target.lerp(new THREE.Vector3(68.0, 3.85, 8.0), dt * 2.8);
        }

        if (job.progress >= 1.0) {
            job.finished = true;
            cRig.group.visible = false;
            if (!job.stage7Synced) {
                job.stage7Synced = true;
                queueDbStageSync(job, 7);
            }
            loadCargoIntoPlaneHold(job);
            if (hlElevatorGroup) hlElevatorGroup.position.y = 0.55;
            if (updateHighLoaderScissors) updateHighLoaderScissors(0.55);
            const stillLoadingMore = (planeLoadedItems.length < PLANE_MAX_SLOTS);
            const anotherActiveLoading = liveJobs.some(o =>
                o.id !== job.id &&
                !o.finished &&
                !o.overloadHold &&
                !o.overloadRejected &&
                !o.isReturning &&
                o.phase === 6 &&
                o.progress >= 0.17
            );
            if (planeCargoDoorHatch && !stillLoadingMore && !anotherActiveLoading) {
                planeCargoDoorHatch.rotation.z = 0;
            }
            if (tDoor) {
                tDoor.textContent = !stillLoadingMore
                    ? `FULL (${PLANE_MAX_SLOTS}/${PLANE_MAX_SLOTS})`
                    : (anotherActiveLoading
                        ? `LOADED ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} ULD`
                        : `CLOSING (${planeLoadedItems.length}/${PLANE_MAX_SLOTS})`);
                tDoor.className = !stillLoadingMore || anotherActiveLoading
                    ? 'font-black text-emerald-400 font-mono'
                    : 'font-black text-amber-300 font-mono';
            }
            if (stillLoadingMore) {
                playSound('pass');
                addSimLog(`🎉 [SLOT ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} TERISI] Kargo ${job.awb} (${job.truckPlate}) dimuat ke palka Boeing 777F!`);
                showMilestone(`SLOT ${planeLoadedItems.length}/${PLANE_MAX_SLOTS} TERISI`, `${job.awb} masuk Boeing 777F — ${PLANE_MAX_SLOTS - planeLoadedItems.length} slot tersisa.`);
            }

            if (isFocused) {
                updateStepperUI(7);
                const nextActive = liveJobs.find(o => o.id !== job.id && !o.finished);
                if (nextActive) focusJobById(nextActive.id);
            }
            renderLiveQueueHud();
            tryDispatchFromQueue();
        }
    }

    // ─── FASE 7: PENGEMBALIAN KARGO SUSPECT KE TRUK (ZONA 3B -> EAST REJECT CONVEYOR -> DOCK BAY 04)
    else if (job.phase === 7) {
        if (job.returnStep === 'WAIT_GATE_AND_BAY') {
            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) stEl.innerHTML = 'RETUR KARANTINA 3B: ANTRE BAY 04 REJECT <span class="text-[8px] px-1.5 py-0.5 rounded bg-rose-500/30 text-rose-200 font-extrabold">HOLDING</span>';
            }
            const bay4Free = (bayTruckBusy[4] === null || bayTruckBusy[4] === job.id);
            const entryBlocked = liveJobs.some(o => {
                if (!o || o.id === job.id || !o.truckRig || !o.truckRig.group.visible) return false;
                const p = o.truckRig.group.position;
                return Math.abs(p.x - (-5.5)) < 4.5 && p.z < -99.5;
            });
            if (bay4Free && !entryBlocked && tRig) {
                bayTruckBusy[4] = job.id;
                job.bay = 4;
                job.truckState = 'RETURN_APPROACH';
                job.returnStep = 'TRUCK_APPROACH';
                job.truckReturnProgress = 0;
                job._gateOpenedLog = false;
                job._reverseLog = false;
                tRig.group.visible = true;
                tRig.group.position.set(-5.5, 0, -118.0);
                tRig.group.rotation.y = 0;
                tRig.group._prevDist = 0;
                tRig.bedPal.visible = false;
                tRig.bedBox.visible = false;
                tRig.tDoorL.rotation.y = 0;
                tRig.tDoorR.rotation.y = 0;
                if (typeof setActiveDockBay === 'function') setActiveDockBay(activeBayNum);
                if (isFocused) renderAgentPanelForJob(job);
            }
        } else if (job.returnStep === 'TRUCK_APPROACH') {
            const retTag = (job.returnSource === 'SCALE') ? `RETUR TAHAP ${job.returnOriginStage || 5}` : 'RETUR 3B';
            const arrivedBay4 = driveTruckApproachStep(job, 4, dt, isFocused, 'truckReturnProgress', retTag, 0.055);
            if (arrivedBay4) {
                job.truckState = 'DOCKED';
                job.returnStep = 'CARGO_RETURN';
                job.progress = 0;
                playSound('beep');
                addSimLog(`🚛 [BAY 04 DOCKED] Armada ${job.truckPlate} merapat di Reject Return Bay 04 — membuka pintu dermaga.`);
                if (isFocused) renderAgentPanelForJob(job);
            }
        } else if (job.returnStep === 'CARGO_RETURN') {
            const isScaleReturn = (job.returnSource === 'SCALE');
            const returnSpeed = isScaleReturn ? 0.036 : 0.082;
            job.progress = Math.min(1.0, job.progress + dt * returnSpeed);
            const t = job.progress;

            if (isFocused) {
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) {
                    if (isScaleReturn) {
                        stEl.innerHTML = (t >= 0.48 && t <= 0.76)
                            ? `KARANTINA 3B · PENOLAKAN TAHAP ${job.returnOriginStage || 6} <span class="text-[8px] px-1.5 py-0.5 rounded bg-rose-500/30 text-rose-200 font-extrabold">ISOLASI &amp; BA RETUR</span>`
                            : `RETUR TAHAP ${job.returnOriginStage || 6} → KARANTINA 3B → BAY 04 <span class="text-[8px] px-1.5 py-0.5 rounded bg-amber-500/30 text-amber-200 font-extrabold">REJECT CONVEYOR</span>`;
                    } else {
                        stEl.innerHTML = 'RETUR KARANTINA 3B → BAY 04 <span class="text-[8px] px-1.5 py-0.5 rounded bg-rose-500/30 text-rose-200 font-extrabold">REJECT CONVEYOR</span>';
                    }
                }
            }
            if (tRig) {
                tRig.group.position.set(27.5, 0, -42.15);
                tRig.group.rotation.y = Math.PI;
                const openT = easeOutQuad(Math.min(1.0, job.progress * 6.5));
                tRig.tDoorL.rotation.y = THREE.MathUtils.lerp(0, -Math.PI * 0.65, openT);
                tRig.tDoorR.rotation.y = THREE.MathUtils.lerp(0, Math.PI * 0.65, openT);
            }
            if (window._simBayDoors && window._simBayDoors[4]) {
                if (window._simBayDoors[4].openDrum) window._simBayDoors[4].openDrum.visible = true;
                if (window._simBayDoors[4].closedDoorGroup) window._simBayDoors[4].closedDoorGroup.visible = false;
            }

            let curX = 27.5, curY = 0.65, curZ = -12.0;
            let showUldShell = false;

            if (isScaleReturn) {
                const sPos = job.returnStartPos || { x: 45.0, y: 0.65, z: 8.0 };
                const entryX = Math.max(-5.0, Math.min(48.0, Number(sPos.x ?? 45.0)));
                if (t < 0.06) {
                    const u = easeInOutQuad(t / 0.06);
                    curX = THREE.MathUtils.lerp(Number(sPos.x ?? 45.0), entryX, u);
                    curY = THREE.MathUtils.lerp(Number(sPos.y ?? 0.65), 0.65, u);
                    curZ = THREE.MathUtils.lerp(Number(sPos.z ?? 8.0), 8.0, u);
                    showUldShell = (curX > 1.0);
                } else if (t < 0.25) {
                    const u = easeInOutCubic((t - 0.06) / 0.19);
                    curX = THREE.MathUtils.lerp(entryX, -5.0, u);
                    curY = 0.65;
                    curZ = 8.0;
                    showUldShell = (curX > 1.0);
                } else if (t < 0.42) {
                    const u = easeInOutQuad((t - 0.25) / 0.17);
                    curX = -5.0;
                    curY = 0.65;
                    curZ = THREE.MathUtils.lerp(8.0, -12.0, u);
                } else if (t < 0.62) {
                    const u = (t - 0.42) / 0.20;
                    curZ = -12.0;
                    if (u < 0.85) {
                        curX = THREE.MathUtils.lerp(-5.0, 22.0, easeInOutCubic(u / 0.85));
                        curY = 0.65;
                    } else {
                        const tU = easeInOutQuad((u - 0.85) / 0.15);
                        curX = THREE.MathUtils.lerp(22.0, 24.5, tU);
                        curY = THREE.MathUtils.lerp(0.65, 1.05, tU);
                    }
                    if (u >= 0.88 && !job._quarantineLogged3b) {
                        job._quarantineLogged3b = true;
                        cRig.cBox1.material = MAT.cardboardBoxSuspect;
                        cRig.cTag.material.color.setHex(0xEF4444);
                        if (typeof redAlarmStrobe !== 'undefined' && redAlarmStrobe) redAlarmStrobe.intensity = 1.6;
                        playSound('alert');
                        addSimLog(`🛑 [KARANTINA 3B · TAHAP ${job.returnOriginStage || 6}] ${job.awb} tiba di Ruang Karantina 3B — verifikasi BA penolakan sebelum retur ke Bay 04.`, true);
                        if (isFocused) {
                            showMilestone('KARANTINA 3B · PROSES RETUR', `${job.awb} diproses di Ruang Karantina 3B → keluar menuju truk Bay 04.`, 'fa-shield-halved', true);
                        }
                    }
                } else if (t < 0.72) {
                    curX = 24.5;
                    curY = 1.05;
                    curZ = -12.0;
                    cRig.cBox1.material = MAT.cardboardBoxSuspect;
                    cRig.cTag.material.color.setHex(0xEF4444);
                } else if (t < 0.80) {
                    if (typeof redAlarmStrobe !== 'undefined' && redAlarmStrobe) redAlarmStrobe.intensity = 0;
                    const u = easeInOutQuad((t - 0.72) / 0.08);
                    curX = THREE.MathUtils.lerp(24.5, 27.5, u);
                    curY = THREE.MathUtils.lerp(1.05, 0.65, u);
                    curZ = -12.0;
                } else if (t < 0.93) {
                    const u = easeInOutCubic((t - 0.80) / 0.13);
                    curX = 27.5;
                    curY = 0.65;
                    curZ = THREE.MathUtils.lerp(-12.0, -35.75, u);
                } else {
                    const u = easeInOutQuad((t - 0.93) / 0.07);
                    curX = 27.5;
                    curY = 0.65;
                    curZ = THREE.MathUtils.lerp(-35.75, -39.75, u);
                }
            } else {
                if (t < 0.16) {
                    const u = easeInOutQuad(t / 0.16);
                    curX = THREE.MathUtils.lerp(24.5, 27.5, u);
                    curY = THREE.MathUtils.lerp(1.05, 0.65, u);
                    curZ = -12.0;
                } else if (t < 0.80) {
                    const u = easeInOutCubic((t - 0.16) / 0.64);
                    curX = 27.5;
                    curY = 0.65;
                    curZ = THREE.MathUtils.lerp(-12.0, -35.75, u);
                } else {
                    const u = easeInOutQuad((t - 0.80) / 0.20);
                    curX = 27.5;
                    curY = 0.65;
                    curZ = THREE.MathUtils.lerp(-35.75, -39.75, u);
                }
            }
            cRig.group.visible = true;
            cRig.palWoodGroup.visible = !showUldShell;
            cRig.palUldGroup.visible = showUldShell;
            cRig.group.position.set(curX, curY, curZ);

            if (isFocused && simCameraMode === 'follow' && !isUserInteracting) {
                updateQuarantineAndBay04FollowCamera(curX, curZ, dt);
            }

            if (job.progress >= 1.0) {
                if (typeof redAlarmStrobe !== 'undefined' && redAlarmStrobe) redAlarmStrobe.intensity = 0;
                cRig.group.visible = false;
                if (tRig) {
                    tRig.bedPal.visible = true;
                    tRig.bedBox.visible = true;
                }
                job.returnInProgress = false;
                job.returnedToTruck = true;
                job.overloadHold = false;
                job.returnStep = 'TRUCK_DEPART';
                job.truckState = 'DEPARTING';
                job.departProgress = 0;
                job.finished = false;
                const rejOriginStage = Number(job.returnOriginStage || (isScaleReturn ? 6 : 4));
                playSound('pass');
                addSimLog(`🚛 [MUAT TRUK BAY 04 · TAHAP ${rejOriginStage}] Kargo ${job.awb} sudah dimuat kembali ke ${job.truckPlate} — truk menutup pintu & berangkat keluar bandara!`, true);
                showMilestone(`TRUK ${job.truckPlate} KELUAR BANDARA`, `${job.awb} dimuat di Bay 04 — kamera mengikuti truk keluar meninggalkan bandara.`, 'fa-truck-fast', true);
                if (isFocused) {
                    updateStepperUI(rejOriginStage, rejOriginStage);
                    renderAgentPanelForJob(job);
                }
                renderLiveQueueHud();
            }
        } else if (job.returnStep === 'TRUCK_DEPART') {
            if (isFocused) {
                const pctDep = Math.round((job.departProgress || 0) * 100);
                const stEl = document.getElementById('hud-stage-name');
                if (stEl) {
                    stEl.innerHTML = `TRUK ${agentEsc(job.truckPlate)} KELUAR BANDARA (${pctDep}%) <span class="text-[8px] px-1.5 py-0.5 rounded bg-orange-500/30 text-orange-200 font-extrabold">OUTBOUND GATE</span>`;
                }
            }
            updateTruckDeparture(job, dt, isFocused);
            if (job.truckState === 'DEPARTED' || (job.departProgress || 0) >= 1.0) {
                job.returnStep = 'COMPLETED';
                job.finished = true;
                const rejOriginStage = Number(job.returnOriginStage || (job.returnSource === 'SCALE' ? 6 : 4));
                addSimLog(`🏁 [SELESAI KELUAR BANDARA · TAHAP ${rejOriginStage}] Armada ${job.truckPlate} (${job.awb}) telah meninggalkan gerbang terminal kargo.`, true);
                showMilestone(`RETUR TAHAP ${rejOriginStage} SELESAI`, `${job.awb} & truk ${job.truckPlate} keluar bandara — siap lanjut ke truk berikutnya.`, 'fa-flag-checkered', true);
                if (isFocused) {
                    renderAgentPanelForJob(job);
                    if (!job.replayReturnFlow) {
                        const nextActive = liveJobs.find(o => o.id !== job.id && !o.finished);
                        if (nextActive) focusJobById(nextActive.id);
                    }
                }
                renderLiveQueueHud();
                tryDispatchFromQueue();
            }
        }
    }
}

let hudRefreshTick = 0;
let dispatchCheckTick = 0;
function updateSimulationPipeline(dt) {
    if (isSimPaused) {
        if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
        return;
    }

    const fj = getFocusedJob();
    const focusedId = fj ? fj.id : null;
    simPhase = fj ? fj.phase : 0;
    simProgress = fj ? fj.progress : 0;
    simActive = liveJobs.some(j => !j.finished);

    // Lepaskan antrean truk baru begitu ruang masuk (-5.5, -118) aman berjarak >= 18.5m
    dispatchCheckTick += dt;
    if (dispatchCheckTick > 0.45) {
        dispatchCheckTick = 0;
        if (pendingDbQueue.length > 0) tryDispatchFromQueue();
    }

    // Jalankan semua truk departing yang kargonya masih atau sudah jalan
    liveJobs.forEach(j => {
        if (j.finished && j.truckState === 'DEPARTING') {
            updateTruckDeparture(j, dt);
        }
    });

    // Jalankan seluruh pekerjaan kargo & truk aktif secara paralel
    liveJobs.forEach(job => {
        updateSingleJobTick(job, dt, focusedId);
    });

    updateGateAndTerminalSignals();

    hudRefreshTick += dt;
    if (hudRefreshTick > 0.35) {
        hudRefreshTick = 0;
        renderLiveQueueHud();
        if (fj) syncFocusedCargoData(fj);
    }

    if (typeof updateTimelineHUD === 'function') updateTimelineHUD();
}

// Window Resize Handler
window.addEventListener('resize', () => {
    camera.aspect = container.clientWidth / container.clientHeight;
    camera.updateProjectionMatrix();
    renderer.setSize(container.clientWidth, container.clientHeight);
});

// Sinkronisasi real-time antar tab dari halaman Input Kargo & Simulasi 7-Tahap (BroadcastChannel + localStorage event)
try {
    liveChannel = new BroadcastChannel('aircargo_live_sim');
    liveChannel.onmessage = (evt) => {
        const payload = evt?.data || {};
        if (payload.type === 'NEW_CARGO') {
            addSimLog(`⚡ [LIVE INPUT MASUK] Kargo baru diterima (${payload.awb || payload.cargo_id || 'BARU'}) — masuk antrean terminal!`);
            refreshLiveQueueFromServer(true, payload.cargo_id || '');
        } else if (payload.type === 'DB_ROWS_DELETED') {
            addSimLog(`🗑️ [DB DELETE SYNC] Data dihapus dari database live — menyinkronkan ulang antrean & palka 3D.`);
            refreshLiveQueueFromServer(true);
        } else if (payload.type === 'DB_STAGE_UPDATED') {
            if (payload.cargo_id) {
                const matched = liveJobs.find(j => j.cargoId === payload.cargo_id && !j.replayOnly);
                if (matched) {
                    applyDbRowUpdateToJob(matched, {
                        id: payload.cargo_id,
                        awb_number: payload.awb,
                        current_stage: payload.stage,
                        status: payload.status,
                        dock_slot: payload.dock_slot,
                        actual_weight_kg: payload.actual_weight_kg,
                        xray_result: payload.xray_result,
                        agent: payload.agent || null,
                        loadmaster_agent: payload.loadmaster_agent || null
                    });
                }
            }
            refreshLiveQueueFromServer(true, payload.cargo_id || '');
        }
    };
} catch (e) {}

window.addEventListener('storage', (evt) => {
    if (evt.key === 'aircargo_live_signal' || evt.key === 'aircargo_db_updated') {
        refreshLiveQueueFromServer(true);
    }
});

// Auto-start Live Terminal Stream begitu dashboard dibuka + polling otomatis setiap 1.8 detik
window.addEventListener('DOMContentLoaded', () => {
    setActiveDockBay(activeBayNum);
    if (typeof renderLiveSyncModeUi === 'function') renderLiveSyncModeUi();
    if (typeof renderPlaneLoadHud === 'function') renderPlaneLoadHud();
    setTimeout(() => {
        if (typeof startLiveSimulation === 'function') {
            startLiveSimulation();
        }
    }, 350);

    livePollingTimer = setInterval(() => {
        if (!isSimPaused) {
            refreshLiveQueueFromServer(true);
        }
    }, 1800);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !isSimPaused) {
            refreshLiveQueueFromServer(true);
        }
    });
    window.addEventListener('focus', () => {
        if (!isSimPaused) {
            refreshLiveQueueFromServer(true);
        }
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
