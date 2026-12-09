<?php
// layout_3d.php
// Denah 3D Terminal Kargo Intermodal — Sesuai Kondisi Operasional Lapangan Nyata
// Properti Realistis, Ruang Karantina Fisik Lengkap, Animasi Kargo Tidak Lolos X-Ray, & Bebas Pusing
require_once __DIR__ . '/config/database.php';

$user = getCurrentUser();
$db = getDb();

// Ambil data kargo terbaru dari database untuk integrasi simulasi 3D real-time
$cargosQuery = $db->query("
    SELECT c.*, 
           t.truck_plate, t.driver_name, t.dock_slot, t.booking_code,
           s.xray_result, s.notes as xray_notes,
           w.actual_weight_kg as scale_weight, w.tolerance_status
    FROM cargo_shipments c
    LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
    LEFT JOIN security_checks s ON s.cargo_id = c.id
    LEFT JOIN weight_records w ON w.cargo_id = c.id
    ORDER BY c.created_at DESC
    LIMIT 25
");
$dbCargos = $cargosQuery->fetchAll();
foreach ($dbCargos as &$cgRow) {
    $preAlertXray = 'CLEARED';
    if (!empty($cgRow['cargo_payload'])) {
        $decodedPayload = json_decode($cgRow['cargo_payload'], true);
        if (!empty($decodedPayload['system_metadata']['pre_alert_xray_scenario'])) {
            $preAlertXray = $decodedPayload['system_metadata']['pre_alert_xray_scenario'];
        }
    }
    $cgRow['pre_alert_xray'] = $preAlertXray;
    unset($cgRow['cargo_payload']);
}
unset($cgRow);
$selectedCargoId = sanitizePlainText($_GET['cargo_id'] ?? '', 64);
$rawXrayParam = strtoupper(trim((string)($_GET['xray'] ?? '')));
$initialXrayParam = in_array($rawXrayParam, ['CLEARED', 'SUSPECT'], true) ? $rawXrayParam : '';

$pageTitle = 'Denah 3D Terminal Kargo — Sesuai Lapangan & Blueprint';
$bodyClass = 'bg-[#06132C] text-white';
include __DIR__ . '/includes/header.php';
?>

<style>
    body { background: #06132C !important; overflow-x: hidden; }
    main { padding: 0 !important; }

    #sub-toolbar {
        position: relative;
        width: 100%;
        height: 48px;
        z-index: 30;
        background: rgba(11, 37, 69, 0.96);
        border-bottom: 1px solid rgba(0, 123, 255, 0.28);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        display: flex;
        align-items: center;
        justify-content: flex-start;
        padding: 0 8px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
    }

    #canvas-container {
        position: relative;
        width: 100%;
        height: calc(100vh - 118px);
        height: calc(100dvh - 118px);
        overflow: hidden;
        background: #06132C;
    }
    #three-canvas {
        width: 100%;
        height: 100%;
        display: block;
        cursor: grab;
    }
    #three-canvas:active { cursor: grabbing; }

    /* Glass Panels */
    .glass-panel {
        background: rgba(11, 37, 69, 0.88);
        border: 1px solid rgba(0, 123, 255, 0.28);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        box-shadow: 0 16px 40px rgba(0, 0, 0, 0.55);
    }

    /* Step Navigation Chips */
    .step-chip {
        background: rgba(11, 37, 69, 0.7);
        border: 1px solid rgba(255, 255, 255, 0.12);
        color: rgba(255, 255, 255, 0.85);
        padding: 7px 14px;
        border-radius: 99px;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        white-space: nowrap;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .step-chip:hover {
        background: rgba(0, 123, 255, 0.25);
        border-color: #1E4E79;
        color: #fff;
        transform: translateY(-1px);
    }
    .step-chip.active {
        background: linear-gradient(135deg, #1E4E79 0%, #1E4E79 100%);
        border-color: #A1D0F7;
        color: #fff;
        box-shadow: 0 4px 14px rgba(0, 123, 255, 0.4);
    }

    /* Action Buttons */
    .ctrl-btn {
        padding: 6px 12px;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.16);
        color: #fff;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .ctrl-btn:hover {
        background: #1E4E79;
        border-color: #A1D0F7;
    }
    .ctrl-btn.active {
        background: linear-gradient(135deg, #1E4E79 0%, #1E4E79 100%);
        border-color: #A1D0F7;
    }

    /* Live Activity Log */
    .log-entry {
        font-family: 'JetBrains Mono', monospace;
        font-size: 10px;
        line-height: 1.4;
        padding: 4px 8px;
        border-left: 2px solid #1E4E79;
        background: rgba(0, 123, 255, 0.08);
        border-radius: 0 4px 4px 0;
        animation: logAnim 0.3s ease;
    }
    .log-entry.alert {
        border-left-color: #EF4444;
        background: rgba(239, 68, 68, 0.15);
        color: #FCA5A5;
    }
    @keyframes logAnim {
        from { opacity: 0; transform: translateX(-5px); }
        to { opacity: 1; transform: translateX(0); }
    }

    /* Loading Overlay */
    #loading-screen {
        position: absolute;
        inset: 0;
        background: #06132C;
        z-index: 100;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        transition: opacity 0.5s ease;
    }
    .spinner {
        width: 50px;
        height: 50px;
        border: 4px solid rgba(0, 123, 255, 0.2);
        border-top-color: #1E4E79;
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* Tooltip */
    #hover-tooltip {
        position: absolute;
        pointer-events: none;
        opacity: 0;
        transition: opacity 0.15s ease;
        z-index: 60;
    }
</style>

<!-- SUB-TOOLBAR: 8 TAHAP ALUR OPERASIONAL (LEGA, UTUH, BEBAS TABRAKAN) -->
<div id="sub-toolbar">
    <div class="flex items-center justify-start lg:justify-center gap-1.5 sm:gap-2 overflow-x-auto min-w-0 w-full py-1 px-1 sm:px-2" style="scrollbar-width: none; -ms-overflow-style: none;">
        <button class="step-chip active flex-shrink-0" id="chip-overview" onclick="goToStep('overview')">
            <i class="fa-solid fa-map text-xs text-sky-300"></i>
            <span>Overview Denah</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-dock" onclick="goToStep('dock')">
            <i class="fa-solid fa-truck text-xs text-blue-400"></i>
            <span>1. Truck Docks</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-rfid" onclick="goToStep('rfid')">
            <i class="fa-solid fa-wifi text-xs text-sky-300"></i>
            <span>2. Scan RFID</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-xray" onclick="goToStep('xray')">
            <i class="fa-solid fa-shield-halved text-xs text-amber-400"></i>
            <span>3. X-Ray AVSEC</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-quarantine" onclick="goToStep('quarantine')">
            <i class="fa-solid fa-triangle-exclamation text-xs text-rose-400"></i>
            <span>3B. Ruang Karantina</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-storage" onclick="goToStep('storage')">
            <i class="fa-solid fa-boxes-stacked text-xs text-emerald-400"></i>
            <span>4. Storage &amp; WS</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-scale" onclick="goToStep('scale')">
            <i class="fa-solid fa-scale-balanced text-xs text-purple-400"></i>
            <span>5. Timbangan ULD</span>
        </button>
        <button class="step-chip flex-shrink-0" id="chip-loading" onclick="goToStep('loading')">
            <i class="fa-solid fa-plane-departure text-xs text-sky-400"></i>
            <span>6. Pemuatan Pesawat</span>
        </button>
    </div>
</div>

<div id="canvas-container">
    
    <!-- 3D WebGL Canvas -->
    <canvas id="three-canvas"></canvas>

    <!-- FLOATING CAMERA PRESET CONTROLS (Top Right of 3D Canvas, Standalone Glass Widget) -->
    <div class="absolute top-2.5 right-2.5 left-2.5 sm:left-auto sm:top-3 sm:right-4 z-20 flex items-center justify-start sm:justify-end gap-1.5 p-1.5 rounded-xl glass-panel shadow-2xl overflow-x-auto max-w-full" style="scrollbar-width: none;">
        <button onclick="setViewPreset('topdown')" id="btn-topdown" class="ctrl-btn" title="Tampak Atas 2D (Sesuai Blueprint)">
            <i class="fa-solid fa-arrows-to-dot text-xs"></i>
            <span class="hidden sm:inline text-xs">Tampak Atas 2D</span>
        </button>
        <button onclick="setViewPreset('isometric')" id="btn-isometric" class="ctrl-btn active" title="3D Isometrik Sinematik">
            <i class="fa-solid fa-cube text-xs"></i>
            <span class="hidden sm:inline text-xs">3D Isometrik</span>
        </button>
        <button onclick="toggleFollowCamera()" id="btn-follow-cam" class="ctrl-btn" title="Kamera Otomatis Mengikuti Pergerakan Kargo Secara Real-Time">
            <i class="fa-solid fa-video text-sky-300 text-xs"></i>
            <span class="hidden sm:inline text-xs">Ikuti Kargo</span>
        </button>
        <button onclick="toggleTourMode()" id="btn-tour" class="ctrl-btn" title="Tur Otomatis Mengikuti Alur Kargo Secara Halus">
            <i class="fa-solid fa-person-walking-arrow-right text-sky-300 text-xs"></i>
            <span class="hidden sm:inline text-xs">Tur Alur Halus</span>
        </button>
        <button onclick="resetCamera()" class="ctrl-btn" title="Reset Kamera">
            <i class="fa-solid fa-house text-slate-300 text-xs"></i>
        </button>
    </div>

    <!-- LOADING SCREEN -->
    <div id="loading-screen" onclick="this.style.pointerEvents='none'; this.style.opacity='0'; setTimeout(()=>{this.style.display='none'}, 350);" title="Klik untuk langsung masuk jika sudah siap">
        <div class="spinner"></div>
        <p class="mt-4 font-bold text-sm tracking-wider text-sky-300 uppercase">Memuat Arsitektur Lapangan Terminal Kargo...</p>
        <p class="text-xs text-white/50 mt-1">Mengonfigurasi Ruang Karantina, X-Ray Lines, Conveyor ULD &amp; Pemuatan Pesawat</p>
    </div>
    <script>
    // Failsafe independen: memastikan overlay loading selalu tertutup dan tidak memblokir pengguna
    setTimeout(function() {
        var ls = document.getElementById('loading-screen');
        if (ls && ls.style.display !== 'none') {
            ls.style.pointerEvents = 'none';
            ls.style.transition = 'opacity 0.4s ease';
            ls.style.opacity = '0';
            setTimeout(function(){ ls.style.display = 'none'; }, 420);
        }
    }, 1000);
    </script>

    <!-- BOTTOM LEFT: SIMULATION CONTROLS & STAGE DETAILS PANEL -->
    <div class="absolute bottom-2.5 left-2.5 right-2.5 md:right-auto md:bottom-5 md:left-5 z-30 flex flex-col gap-2 md:gap-3 md:max-w-sm md:w-full max-h-[42dvh] md:max-h-[calc(100vh-130px)] overflow-y-auto pr-0.5 md:pr-1" style="scrollbar-width: thin; scrollbar-color: rgba(0, 123, 255, 0.4) transparent;">
        
        <!-- CARD 1: SIMULASI ALUR KARGO REAL-TIME -->
        <div class="glass-panel p-3 sm:p-3.5 rounded-2xl flex-shrink-0 transition-all duration-300">
            <div class="flex items-center justify-between gap-1.5 pb-1.5 border-b border-white/10 cursor-pointer select-none min-w-0" onclick="toggleSimCard()" title="Klik untuk Sembunyikan/Tampilkan Panel Simulasi">
                <div class="flex items-center gap-1.5 sm:gap-2 min-w-0">
                    <span class="w-2 h-2 sm:w-2.5 sm:h-2.5 rounded-full bg-emerald-400 animate-pulse flex-shrink-0"></span>
                    <span class="text-[10.5px] sm:text-xs font-black tracking-wider uppercase text-sky-300 truncate">Simulasi Alur Kargo</span>
                </div>
                <div class="flex items-center gap-1 flex-shrink-0" onclick="event.stopPropagation()">
                    <span id="badge-flow-stage" class="px-1.5 sm:px-2 py-0.5 rounded text-[9px] sm:text-[10px] font-bold bg-blue-500/20 text-sky-300 border border-blue-500/40 whitespace-nowrap">
                        TAHAP 1/6: 3 TRUK SIMULTAN
                    </span>
                    <button onclick="toggleSimCard()" id="btn-toggle-sim" class="text-white/60 hover:text-white p-1 rounded hover:bg-white/10 transition-colors flex-shrink-0" title="Sembunyikan / Tampilkan Panel Simulasi">
                        <i class="fa-solid fa-chevron-up text-xs transition-transform duration-300" id="icon-toggle-sim"></i>
                    </button>
                </div>
            </div>

            <!-- Collapsible Body for Card 1 -->
            <div id="sim-collapsible-body" class="transition-all duration-300 overflow-hidden" style="max-height: 580px; opacity: 1;">
                
                <!-- WIDGET INTEGRASI DATABASE KARGO -->
                <div class="mt-2.5 p-2 rounded-xl bg-blue-950/50 border border-blue-500/40">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[9.5px] font-bold text-sky-300 uppercase tracking-wider flex items-center gap-1.5">
                            <i class="fa-solid fa-database text-[10px] text-sky-400"></i>
                            Pilih Kargo Input Data:
                        </span>
                        <a href="cargo_input" class="text-[8.5px] px-2 py-0.5 rounded-md bg-gradient-to-r from-[#1E4E79] to-[#A1D0F7] hover:opacity-95 text-white font-bold transition-all flex items-center gap-1 shadow-sm" title="Buka Form Input Kargo Baru">
                            <i class="fa-solid fa-plus text-[7px]"></i> Input Baru
                        </a>
                    </div>
                    <select id="select-db-cargo" onchange="applyCargoFromDb(this.value)" class="w-full py-1 px-1.5 rounded-lg bg-[#081226] text-white text-[9.5px] border border-blue-500/40 focus:border-sky-300 focus:outline-none font-mono cursor-pointer">
                        <option value="">-- Mode Simulasi Standar (Demo Multi-Truk) --</option>
                        <?php foreach ($dbCargos as $cg): 
                            $dockNum = '1';
                            if (strpos($cg['dock_slot'] ?? '', '02') !== false || strpos($cg['dock_slot'] ?? '', '2') !== false) $dockNum = '2';
                            if (strpos($cg['dock_slot'] ?? '', '03') !== false || strpos($cg['dock_slot'] ?? '', '3') !== false) $dockNum = '3';
                            $isSusp = ($cg['xray_result'] === 'SUSPECT' || $cg['status'] === 'SUSPECT' || ($cg['pre_alert_xray'] ?? '') === 'SUSPECT');
                            $statusIcon = $isSusp ? '⚠️' : '✅';
                        ?>
                            <option value="<?= htmlspecialchars($cg['id']) ?>" <?= ($cg['id'] === $selectedCargoId) ? 'selected' : '' ?>>
                                <?= $statusIcon ?> <?= htmlspecialchars($cg['awb_number']) ?> &bull; <?= htmlspecialchars(mb_strimwidth($cg['description'], 0, 16, '...')) ?> (Truk <?= $dockNum ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Cargo Detail Mini Banner (Muncul saat kargo database dipilih) -->
                    <div id="db-cargo-detail-banner" class="mt-1.5 p-1.5 rounded-lg bg-black/40 border border-white/10 text-[9px] space-y-1" style="display: none;">
                        <div class="flex items-center justify-between">
                            <span class="text-white/60">AWB:</span>
                            <span id="db-c-awb" class="font-mono font-bold text-sky-300">-</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-white/60">Barang:</span>
                            <span id="db-c-desc" class="font-semibold text-white truncate max-w-[170px]">-</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-white/60">Truk / Sopir:</span>
                            <span id="db-c-truck" class="text-amber-300 font-mono">-</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-white/60">Status X-Ray:</span>
                            <span id="db-c-xray" class="px-1.5 py-0.2 rounded font-bold text-[8.5px]">-</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-white/60">Tujuan Akhir:</span>
                            <span id="db-c-dest" class="font-bold text-[8.5px]">-</span>
                        </div>
                    </div>
                </div>

                <!-- Controls (Play, Reset, Step) -->
                <div class="flex items-center justify-between gap-3 mt-2.5">
                    <div class="flex items-center gap-1.5">
                        <button onclick="toggleFlow()" id="btn-flow-play" class="w-8 h-8 rounded-lg bg-[#1E4E79] hover:bg-[#1E4E79] text-white flex items-center justify-center text-xs font-bold transition-all" title="Play/Pause Aliran Kargo">
                            <i class="fa-solid fa-pause" id="icon-flow-play"></i>
                        </button>
                        <button onclick="restartFlow()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs font-bold transition-all" title="Ulangi dari Truk Datang">
                            <i class="fa-solid fa-backward-step"></i>
                        </button>
                        <button onclick="stepNextFlow()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs font-bold transition-all" title="Langkah Berikutnya">
                            <i class="fa-solid fa-forward-step"></i>
                        </button>
                    </div>

                    <!-- Speed Selection -->
                    <div class="flex items-center gap-1 bg-white/5 p-1 rounded-lg border border-white/10 text-[10px]">
                        <button onclick="setSpeed(1)" id="spd-1" class="px-2 py-0.5 rounded font-bold bg-[#1E4E79] text-white">1x</button>
                        <button onclick="setSpeed(2)" id="spd-2" class="px-2 py-0.5 rounded font-bold text-white/70 hover:text-white">2x</button>
                        <button onclick="setSpeed(4)" id="spd-4" class="px-2 py-0.5 rounded font-bold text-white/70 hover:text-white">4x</button>
                    </div>
                </div>

                <!-- SCENARIO TOGGLE BUTTONS (Normal vs Suspect) -->
                <div class="mt-2.5 pt-2 border-t border-white/10 flex items-center gap-1.5">
                    <button onclick="setScenario('normal')" id="btn-scen-normal" class="flex-1 py-1.5 px-2 rounded-lg text-[10px] font-bold bg-[#1E4E79] text-white flex items-center justify-center gap-1 transition-all shadow-sm">
                        <i class="fa-solid fa-circle-check"></i> Alur Lolos (Normal)
                    </button>
                    <button onclick="setScenario('suspect')" id="btn-scen-suspect" class="flex-1 py-1.5 px-2 rounded-lg text-[10px] font-bold bg-white/10 hover:bg-rose-900/40 text-rose-300 hover:text-white border border-rose-500/30 flex items-center justify-center gap-1 transition-all">
                        <i class="fa-solid fa-triangle-exclamation"></i> Skenario SUSPECT
                    </button>
                </div>

                <!-- TOMBOL KHUSUS: SIMULASI TRUK 3 MASUK RUANG KARANTINA -->
                <button onclick="simulateTruckQuarantine(3)" id="btn-sim-truck3-quarantine" class="w-full mt-2 py-2 px-2.5 rounded-xl bg-gradient-to-r from-rose-600 via-red-600 to-amber-600 hover:from-rose-500 hover:to-amber-500 text-white font-black text-[10.5px] border border-rose-400 flex items-center justify-center gap-2 shadow-lg shadow-rose-950/50 transition-all ring-2 ring-rose-500/40 hover:scale-[1.01] active:scale-95 cursor-pointer" title="Jalankan Simulasi Lengkap: Kargo Truk 3 (Dock 3) Mengalami Anomali di Line 3 dan Masuk ke Ruang Karantina (3B)">
                    <i class="fa-solid fa-radiation text-xs text-amber-200"></i>
                    <span>SIMULASI TRUK 3 → RUANG KARANTINA</span>
                    <span class="text-[8px] px-1.5 py-0.5 rounded bg-white/20 text-white border border-white/30 font-mono font-bold">3B</span>
                </button>

                <!-- TRUCK SELECTION BUTTONS (3 TRUK SIMULTAN, DOCK 1, 2, 3, ROTASI) -->
                <div class="mt-2.5 pt-2 border-t border-white/10">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[9.5px] font-bold text-sky-300 uppercase tracking-wider">Simulasi Sumber Paket:</span>
                        <span id="badge-active-truck" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold border border-emerald-500/40 animate-pulse">
                            3 Truk Sekaligus (Simultan)
                        </span>
                    </div>
                    <!-- Tombol Utama: 3 Truk Sekaligus (Simultan) -->
                    <button onclick="setTruckSource('all')" id="btn-truck-all" class="w-full py-1.5 px-2 mb-1.5 rounded-lg bg-gradient-to-r from-emerald-600 to-blue-600 text-white font-black text-[10px] border border-emerald-400 flex items-center justify-center gap-1.5 shadow-md shadow-emerald-900/40 transition-all ring-2 ring-emerald-400/50 hover:brightness-110" title="Simulasikan 3 Paket Keluar Bersamaan dari Ketiga Truk">
                        <i class="fa-solid fa-boxes-stacked text-[11px] animate-bounce"></i>
                        <span>3 TRUK SEKALIGUS (SIMULTAN)</span>
                        <span class="text-[8px] px-1.5 py-0.5 rounded-full bg-emerald-400/30 text-emerald-100 border border-emerald-300/40 font-mono">AKTIF</span>
                    </button>
                    <div class="grid grid-cols-4 gap-1 text-[9px] font-bold">
                        <button onclick="setTruckSource(1)" id="btn-truck-1" class="py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate" title="Simulasikan Hanya Truk 1 (Dock 1)">
                            <i class="fa-solid fa-truck text-[8px] mr-0.5"></i> Truk 1
                        </button>
                        <button onclick="setTruckSource(2)" id="btn-truck-2" class="py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate" title="Simulasikan Hanya Truk 2 (Dock 2)">
                            <i class="fa-solid fa-truck text-[8px] mr-0.5"></i> Truk 2
                        </button>
                        <button onclick="setTruckSource(3)" id="btn-truck-3" class="py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate" title="Simulasikan Hanya Truk 3 (Dock 3)">
                            <i class="fa-solid fa-truck text-[8px] mr-0.5"></i> Truk 3
                        </button>
                        <button onclick="setTruckSource('auto')" id="btn-truck-auto" class="py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate" title="Otomatis Bergantian dari Ketiga Truk">
                            <i class="fa-solid fa-arrows-rotate text-[8px] mr-0.5"></i> Rotasi
                        </button>
                    </div>
                </div>

                <!-- DIRECT 6-STAGE STEP BUTTONS -->
                <div class="mt-2.5 pt-2 border-t border-white/10">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[9.5px] font-bold text-sky-300 uppercase tracking-wider">Lompat ke Tahap Alur:</span>
                        <button onclick="toggleFollowCamera()" id="btn-follow-cargo-card" class="text-[9px] px-2 py-0.5 rounded bg-blue-500/20 text-sky-300 border border-blue-500/30 hover:bg-blue-500/40 font-bold transition-all">
                            <i class="fa-solid fa-video mr-1 text-[8px]"></i> Ikuti Kargo
                        </button>
                    </div>
                    <div class="grid grid-cols-3 gap-1 text-[9.5px]">
                        <button onclick="jumpToProcessStep(1)" class="p-1 rounded bg-white/5 hover:bg-blue-600/30 text-white border border-white/10 hover:border-blue-400 font-bold text-center transition-all truncate" title="Tahap 1: Bongkar dari Truk">1. Turun Truk</button>
                        <button onclick="jumpToProcessStep(2)" class="p-1 rounded bg-white/5 hover:bg-blue-600/30 text-white border border-white/10 hover:border-sky-400 font-bold text-center transition-all truncate" title="Tahap 2: Scan RFID Portal">2. Scan RFID</button>
                        <button onclick="jumpToProcessStep(3)" class="p-1 rounded bg-white/5 hover:bg-amber-600/30 text-white border border-white/10 hover:border-amber-400 font-bold text-center transition-all truncate" title="Tahap 3: X-Ray AVSEC">3. X-Ray</button>
                        <button onclick="jumpToProcessStep(4)" class="p-1 rounded bg-white/5 hover:bg-emerald-600/30 text-white border border-white/10 hover:border-emerald-400 font-bold text-center transition-all truncate" title="Tahap 4: Central Storage & Build-Up ULD">4. Storage</button>
                        <button onclick="jumpToProcessStep(5)" class="p-1 rounded bg-white/5 hover:bg-purple-600/30 text-white border border-white/10 hover:border-purple-400 font-bold text-center transition-all truncate" title="Tahap 5: Timbangan ULD 15T">5. Timbangan</button>
                        <button onclick="jumpToProcessStep(6)" class="p-1 rounded bg-white/5 hover:bg-sky-600/30 text-white border border-white/10 hover:border-sky-400 font-bold text-center transition-all truncate" title="Tahap 6: Loading Pesawat">6. Pesawat</button>
                    </div>
                </div>

                <!-- Flow Progress Bar -->
                <div class="mt-2.5">
                    <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                        <div id="bar-flow-progress" class="bg-gradient-to-r from-[#1E4E79] via-[#A1D0F7] to-[#10B981] h-1.5 rounded-full transition-all duration-300" style="width: 15%;"></div>
                    </div>
                    <div class="flex justify-between gap-1 text-[8px] sm:text-[9px] text-white/50 mt-1 font-mono">
                        <span>1. Truk</span>
                        <span>2. RFID</span>
                        <span>3. X-Ray</span>
                        <span>4. Storage</span>
                        <span>5. Timbang</span>
                        <span id="label-flow-end">6. Pesawat</span>
                    </div>
                </div>

                <!-- Event Feed -->
                <div class="mt-2.5 pt-2 border-t border-white/10">
                    <span class="text-[10px] text-white/60 font-bold uppercase tracking-wider block mb-1">Audit Trail Operasional Lapangan:</span>
                    <div id="live-log-box" class="space-y-1.5 max-h-16 overflow-y-auto pr-1 text-[10px]">
                        <div class="log-entry text-sky-300">[00:00] Truk B 9481 KGA merapat di Truck Dock 2 (TAS Verified).</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- CARD 2: PENJELASAN TAHAPAN OPERASIONAL LAPANGAN (BISA DI-HIDE / DILIPAT KE BAWAH) -->
        <div id="inspector-card" class="glass-panel p-3.5 rounded-2xl flex-shrink-0 transition-all duration-300">
            <!-- Header Bar (Selalu Muncul - Berfungsi sebagai Toggle Bar ke Bawah) -->
            <div class="flex items-center justify-between cursor-pointer select-none" onclick="toggleInspectorCard()" title="Klik untuk Sembunyikan / Tampilkan Informasi Tahapan">
                <div class="flex items-center gap-2 min-w-0 pr-2">
                    <span id="ins-stage-tag" class="text-[9px] font-black uppercase tracking-wider text-sky-300 px-2 py-0.5 rounded bg-blue-500/20 border border-blue-500/30 whitespace-nowrap flex-shrink-0">
                        OVERVIEW TERMINAL
                    </span>
                    <h4 id="ins-title-header" class="text-xs font-bold text-white truncate hidden">Denah Terpadu Terminal</h4>
                </div>
                <div class="flex items-center gap-1 flex-shrink-0" onclick="event.stopPropagation()">
                    <button onclick="goToStep('overview')" title="Kembali ke Ringkasan" class="text-white/60 hover:text-white p-1 rounded hover:bg-white/10 transition-colors">
                        <i class="fa-solid fa-rotate-left text-xs"></i>
                    </button>
                    <button onclick="toggleInspectorCard()" id="btn-toggle-ins" title="Sembunyikan / Tampilkan ke Bawah" class="text-white/80 hover:text-white p-1 rounded hover:bg-white/10 transition-colors flex items-center justify-center w-6 h-6">
                        <i class="fa-solid fa-chevron-down text-xs transition-transform duration-300" id="icon-toggle-ins"></i>
                    </button>
                </div>
            </div>

            <!-- Collapsible Body Section (Akan Melipat Mulus Saat Di-Hide) -->
            <div id="ins-collapsible-body" class="transition-all duration-300 overflow-hidden" style="max-height: 600px; opacity: 1;">
                <h3 id="ins-title" class="text-sm font-extrabold text-white mt-2 leading-tight">Denah Terpadu Terminal Kargo Intermodal</h3>
                
                <p id="ins-desc" class="text-[11px] text-white/80 leading-relaxed mt-1 text-justify">
                    Tampilan terpadu seluruh area terminal: dari sisi darat (Landside Truck Docks), area inspeksi keamanan AVSEC, fasilitas ruang karantina kargo suspect, gudang penyimpanan &amp; perakitan ULD, timbangan lantai 15 Ton, hingga pemuatan ke pesawat di sisi udara (Airside).
                </p>

                <!-- Hardware & Software Badges -->
                <div class="grid grid-cols-2 gap-2 mt-2 pt-2 border-t border-white/10 text-[10px]">
                    <div class="p-2 rounded-lg bg-white/5 border border-white/10">
                        <span class="text-[8px] uppercase font-bold text-sky-300 block">Layer 1: Perangkat</span>
                        <span id="ins-hw" class="font-bold text-white block mt-0.5 leading-snug">Seluruh Ekosistem Hardware Layer 1</span>
                    </div>
                    <div class="p-2 rounded-lg bg-white/5 border border-white/10">
                        <span class="text-[8px] uppercase font-bold text-blue-300 block">Layer 3: Software</span>
                        <span id="ins-sw" class="font-bold text-white block mt-0.5 leading-snug">CMS Core Integration &amp; TMS Hub</span>
                    </div>
                </div>

                <!-- Data Protocol -->
                <div class="mt-2 p-2 rounded-lg bg-blue-500/10 border border-blue-500/20 text-[10px]">
                    <span class="text-[8px] uppercase font-bold text-sky-300 block">Layer 4: Standar Data</span>
                    <span id="ins-data" class="font-mono text-emerald-300 block mt-0.5 text-[9.5px]">GS1 SSCC, IATA e-AWB, ICAO CSD, OIML R76</span>
                </div>

                <div class="mt-2.5 flex gap-2">
                    <a href="simulation" id="ins-sim-link" class="flex-1 text-center py-1.5 rounded-xl bg-gradient-to-r from-[#1E4E79] to-[#A1D0F7] hover:from-[#A1D0F7] hover:to-[#1E4E79] text-white text-xs font-bold transition-all shadow-md">
                        <i class="fa-solid fa-play mr-1.5 text-[10px]"></i> Buka Simulator PoC
                    </a>
                    <button onclick="resetCamera()" class="px-2.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold transition-all">
                        Reset
                    </button>
                </div>
            </div>
        </div>

    </div>

    <!-- HOVER TOOLTIP -->
    <div id="hover-tooltip" class="glass-panel p-2.5 rounded-xl shadow-xl pointer-events-none max-w-xs">
        <span id="tt-tag" class="text-[9px] font-black uppercase text-sky-300 block">ZONA</span>
        <h4 id="tt-name" class="text-xs font-bold text-white">-</h4>
        <p id="tt-sub" class="text-[10px] text-white/70 mt-0.5">-</p>
    </div>

    <!-- BOTTOM CENTER: REAL FIELD WORKFLOW INTERACTIVE STEPPER -->
    <div class="absolute bottom-4 left-1/2 -translate-x-1/2 z-20 hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-2xl glass-panel text-[11px] shadow-2xl backdrop-blur-md border border-white/10">
        <button onclick="jumpToProcessStep(1)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 1: Turun dari Truk">
            <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shadow-sm shadow-blue-500/50"></span> 1. Truk
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="jumpToProcessStep(2)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 2: Scan RFID Portal">
            <span class="w-2.5 h-2.5 rounded-full bg-sky-400 shadow-sm shadow-sky-400/50"></span> 2. RFID
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="jumpToProcessStep(3)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 3: X-Ray AVSEC">
            <span class="w-2.5 h-2.5 rounded-full bg-amber-400 shadow-sm shadow-amber-400/50"></span> 3. X-Ray
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="goToStep('quarantine')" class="flex items-center gap-1.5 px-2 py-1 rounded-xl hover:bg-white/10 transition-colors text-rose-300 font-bold" title="Tahap 3B: Ruang Karantina Suspect">
            <span class="w-2 h-2 rounded-full bg-rose-500"></span> 3B. Karantina
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="jumpToProcessStep(4)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 4: Central Storage & Build-Up ULD">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shadow-sm shadow-emerald-500/50"></span> 4. Central Storage
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="jumpToProcessStep(5)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 5: Timbangan Lantai ULD 15T">
            <span class="w-2.5 h-2.5 rounded-full bg-purple-500 shadow-sm shadow-purple-500/50"></span> 5. Timbangan ULD
        </button>
        <i class="fa-solid fa-chevron-right text-[8px] text-white/30"></i>
        <button onclick="jumpToProcessStep(6)" class="flex items-center gap-1.5 px-2.5 py-1 rounded-xl hover:bg-white/10 transition-colors text-white font-bold" title="Tahap 6: Cargo High-Loader & Pemuatan Boeing 777F">
            <span class="w-2.5 h-2.5 rounded-full bg-sky-400 shadow-sm shadow-sky-400/50"></span> 6. Loading Pesawat
        </button>
    </div>

</div>

<!-- Three.js + OrbitControls (CDN r128 UMD) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>

<script>
// ─────────────────────────────────────────────────────────────────────────────
// DATA STASIUN KERJA DI LAPANGAN — SUDUT PANDANG KONSISTEN (BEBAS PUSING)
// Seluruh sudut kamera diarahkan ke arah yang sama (Looking Northward)
// ─────────────────────────────────────────────────────────────────────────────
const FIELD_STATIONS = {
    overview: {
        id: 'overview',
        num: 'OVERVIEW TERMINAL',
        title: 'Denah Terpadu Terminal Kargo Intermodal',
        desc: 'Tampilan terpadu seluruh 6 alur proses terminal kargo: (1) Bongkar barang dari truk di sisi darat, (2) Pemindaian nirkabel RFID Portal, (3) Pemeriksaan keamanan X-Ray AVSEC, (4) Central Storage & Perakitan kontainer ULD, (5) Penimbangan timbangan lantai 15 Ton, hingga (6) Pemuatan ke pesawat Boeing 777F di apron sisi udara.',
        hw: 'Seluruh Ekosistem Hardware Layer 1 (Scanner, X-Ray, ETD, Scale, Loader)',
        sw: 'CMS Core Integration & TMS/TAS Hub',
        data: 'GS1 SSCC, IATA e-AWB, ICAO CSD, OIML R76, Electronic Loadsheet',
        camPos: [0, 68, 48],
        camTarget: [0, 2, -4]
    },
    dock: {
        id: 'dock',
        num: 'TAHAP 1: SISI DARAT (LANDSIDE)',
        title: '1. Bongkar Barang dari Truk (Truck Docks 1 - 3)',
        desc: 'Truk kontainer tiba di Truck Dock 2 setelah diverifikasi jadwal dan bookingnya melalui Truck Appointment System (TAS). Koli/palet kargo diturunkan dari dalam bak truk melewati dock leveler hidrolik menuju jalur penerimaan kargo terminal.',
        hw: 'Hydraulic Dock Leveler, Industrial Roller Door, RFID Gate Reader, Electric Forklift',
        sw: 'TMS / TAS (Truck Appointment System) Inbound Gate',
        data: 'Plat Nomor Truk, Slot Dock ID, Driver ID, Surat Jalan / Booking ID',
        camPos: [0, 22, -12],
        camTarget: [0, 2, -32]
    },
    rfid: {
        id: 'rfid',
        num: 'TAHAP 2: PEMERIKSAAN AWAL',
        title: '2. Gerbang Portal High-Speed RFID Scan',
        desc: 'Palet kargo dialirkan di atas konveyor melintasi Portal Gantry RFID dengan kecepatan 2.5 m/s. Antena RFID membaca tag GS1 SSCC 18-digit secara nirkabel dan seketika mencocokkannya ke database CMS untuk memvalidasi manifest & e-AWB.',
        hw: 'High-Speed RFID Tunnel Antenna, Barcode Omnidirectional Scanner, LED Status Gate',
        sw: 'CMS Inbound Ingestion Service & GS1 SSCC Validator',
        data: '(00) SSCC 18-Digit, (01) GTIN-14, (10) Batch, (17) Expiry Date',
        camPos: [-28, 18, -10],
        camTarget: [-28, 2, -27]
    },
    xray: {
        id: 'xray',
        num: 'TAHAP 3: PEMERIKSAAN KEAMANAN',
        title: '3. Mesin Dual-View X-Ray Screening (Lines 1 - 3)',
        desc: '3 Jalur terowongan X-Ray berjejer memeriksa kerapatan fisik isi kargo dari dua sudut pandang (horizontal & vertikal). Kargo yang aman mendapat status CLEARED dan diterbitkan sertifikat Cargo Security Declaration (CSD). Kargo yang dicurigai dialihkan ke Ruang Karantina.',
        hw: 'Dual-View X-Ray Screening (180x180cm), Lead Curtains, Operator Console',
        sw: 'AVSEC Core System & Cargo Security Declaration (CSD) Generator',
        data: 'Status CLEARED/SUSPECT, Density Scan Hash, CSD Digital Certificate',
        camPos: [-5, 18, 3],
        camTarget: [-5, 2, -18]
    },
    quarantine: {
        id: 'quarantine',
        num: 'TAHAP 3B: FASILITAS ISOLASI',
        title: '3B. Ruang Karantina & Uji Lanjutan ETD (Kargo Suspect)',
        desc: 'Ruang tertutup berpartisi fisik khusus kargo suspect yang tidak lolos X-Ray. Kargo diperiksa manual di meja stainless steel dan diuji usapan bahan peledak (Explosive Trace Detector / ETD). Status kargo: SUSPECT & HOLD, DILARANG KERAS ke pesawat.',
        hw: 'Explosive Trace Detector (ETD), Stainless Steel Inspection Table, Diverter Conveyor Spur, Red Strobe Alarm, Hazmat Evidence Vault',
        sw: 'AVSEC Incident Logging & Customs/Police Escalation Protocol',
        data: 'Status: SUSPECT / HOLD, Nomor e-AWB, Alasan Penolakan X-Ray, ID Petugas Pemeriksa, Sertifikat CSD: REJECTED',
        camPos: [22, 18, 4],
        camTarget: [22, 2, -16.5]
    },
    storage: {
        id: 'storage',
        num: 'TAHAP 4: CENTRAL STORAGE & BUILD-UP',
        title: '4. Central Storage & Perakitan Kontainer ULD',
        desc: 'Kargo yang lolos inspeksi X-Ray disimpan sementara di Central Storage, kemudian disusun dan dirakit (build-up) di area perakitan tengah ke dalam kontainer khusus pesawat (ULD AKE) dengan mematuhi Center of Gravity (CoG). Setelah siap, kontainer dialirkan langsung menuju stasiun penimbangan.',
        hw: 'Industrial Storage Racks, Central ULD Build-Up Bed, Roller Transfer Conveyor, Electric Forklift',
        sw: 'Weight & Balance Engine / CoG Calculation System',
        data: 'Nomor Kontainer ULD (AKE/PMC), Posisi Kompartemen, Center of Gravity (CoG)',
        camPos: [0, 24, 30],
        camTarget: [0, 2, 8]
    },
    scale: {
        id: 'scale',
        num: 'TAHAP 5: PENIMBANGAN SEBELUM TERBANG',
        title: '5. Smart ULD Weighing Station (Timbangan Lantai 15 Ton)',
        desc: 'Kontainer ULD AKE yang telah selesai dirakit meluncur ke atas timbangan lantai beroda rol (Smart ULD Floor Scale 15T). Sistem membaca berat aktual kotor (1,580 kg) dan membandingkannya dengan toleransi berat e-AWB (maks deviasi 0.2%). Setelah dinyatakan PASS, kontainer diizinkan meluncur ke sisi udara (Airside).',
        hw: 'Smart ULD Floor Scale (15 Ton OIML R76), Omnidirectional Roller Bed, Digital Display Tower',
        sw: 'CMS Weight Module & Tolerance Verifier (Maks deviasi 0.2%)',
        data: 'Actual Gross Weight: 1,580 kg, Tare Weight: 120 kg, Status: PASS (+0.06%)',
        camPos: [35, 18, 30],
        camTarget: [35, 2, 8]
    },
    loading: {
        id: 'loading',
        num: 'TAHAP 6: SISI UDARA (AIRSIDE APRON)',
        title: '6. Cargo High-Loader & Pemuatan ke Boeing 777F',
        desc: 'Melalui Gerbang Kargo Airside terbuka, ULD yang telah lolos verifikasi timbangan meluncur langsung ke platform Cargo High-Loader. Platform hidrolik mengangkat kontainer setinggi pintu palka pesawat (3.85m), lalu mendorong ULD masuk ke dalam kompartemen kargo utama Boeing 777F. Status penerbangan resmi terbit menjadi DEPARTED.',
        hw: 'Cargo High-Loader Transporter, Commercial Cargo Freighter (Boeing 777F / Airbus A330F), EFB Tablet',
        sw: 'CMS Flight Ops Integration & Electronic Loadsheet Release',
        data: 'Loadsheet Final, Compartment Pos (e.g. 11L, 22R), Status DEPARTED',
        camPos: [50, 11, 24],
        camTarget: [59, 4.2, 8]
    }
};

// ─────────────────────────────────────────────────────────────────────────────
// SETUP SCENE, CAMERA, RENDERER
// ─────────────────────────────────────────────────────────────────────────────
const container = document.getElementById('canvas-container');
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
scene.background = new THREE.Color(0x091424);
scene.fog = new THREE.FogExp2(0x091424, 0.0075);

const camera = new THREE.PerspectiveCamera(45, container.clientWidth / container.clientHeight, 0.5, 600);
const DEFAULT_CAM_POS = new THREE.Vector3(0, 68, 48);
const DEFAULT_CAM_TARGET = new THREE.Vector3(0, 2, -4);
camera.position.copy(DEFAULT_CAM_POS);

const controls = new THREE.OrbitControls(camera, renderer.domElement);
controls.target.copy(DEFAULT_CAM_TARGET);
controls.enableDamping = true;
controls.dampingFactor = 0.06;
controls.screenSpacePanning = true; // Izinkan pan bebas 2D ke segala arah
controls.maxPolarAngle = Math.PI * 0.495; // Rotasi vertikal penuh hingga sejajar tanah
controls.minPolarAngle = 0.01; // Pandangan bird-eye lurus ke bawah
controls.minDistance = 2.0; // Zoom sangat dekat
controls.maxDistance = 550; // Zoom jauh menyeluruh
controls.rotateSpeed = 0.85;
controls.panSpeed = 0.95;
controls.zoomSpeed = 1.15;
controls.listenToKeyEvents(window);
controls.keyPanSpeed = 16.0;

controls.addEventListener('start', () => {
    if (typeof followCargoCam !== 'undefined' && followCargoCam) {
        followCargoCam = false;
        const btn = document.getElementById('btn-cam-follow');
        if (btn) btn.classList.remove('active');
    }
});
controls.update();

// ─────────────────────────────────────────────────────────────────────────────
// PENCAHAYAAN (LIGHTING)
// ─────────────────────────────────────────────────────────────────────────────
const ambientLight = new THREE.AmbientLight(0xdce7f5, 0.75);
scene.add(ambientLight);

const mainSun = new THREE.DirectionalLight(0xffffff, 1.45);
mainSun.position.set(45, 80, -35);
mainSun.castShadow = true;
mainSun.shadow.mapSize.set(2048, 2048);
mainSun.shadow.camera.near = 10;
mainSun.shadow.camera.far = 220;
mainSun.shadow.camera.left = -65;
mainSun.shadow.camera.right = 65;
mainSun.shadow.camera.top = 65;
mainSun.shadow.camera.bottom = -65;
mainSun.shadow.bias = -0.0006;
scene.add(mainSun);

const fillBlue = new THREE.DirectionalLight(0x0CA1AF, 0.45);
fillBlue.position.set(-50, 40, 50);
scene.add(fillBlue);

const hallLight = new THREE.PointLight(0x38bdf8, 1.6, 80);
hallLight.position.set(0, 16, 0);
scene.add(hallLight);

// Lampu Alarm Karantina Khusus (Akan Berkedip Saat Skenario Suspect Aktif)
const quarantineAlarmLight = new THREE.PointLight(0xEF4444, 0, 25);
quarantineAlarmLight.position.set(22, 4.2, -16.5);
scene.add(quarantineAlarmLight);

// ─────────────────────────────────────────────────────────────────────────────
// MATERIAL REALISTIS & TAHAN SILAU
// ─────────────────────────────────────────────────────────────────────────────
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
const tailFinTex = createTailFinTexture();

const MAT = {
    floorTerminal: new THREE.MeshStandardMaterial({ color: 0xEEF2F6, roughness: 0.65, metalness: 0.08 }),
    floorTarmac: new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.95, metalness: 0.05 }),
    floorQuarantine: new THREE.MeshStandardMaterial({ color: 0xFEF2F2, roughness: 0.75 }),
    wallBuilding: new THREE.MeshStandardMaterial({ color: 0xE2E8F0, roughness: 0.7 }),
    wallGlass: new THREE.MeshStandardMaterial({ color: 0xBAE6FD, transparent: true, opacity: 0.35, roughness: 0.1 }),
    metalSilver: new THREE.MeshStandardMaterial({ color: 0xD1D5DB, metalness: 0.85, roughness: 0.28 }),
    metalDark: new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.7, roughness: 0.4 }),
    yellowSafety: new THREE.MeshStandardMaterial({ color: 0xF59E0B, roughness: 0.5 }),
    redHazard: new THREE.MeshStandardMaterial({ color: 0xEF4444, roughness: 0.4 }),
    injourneyTeal: new THREE.MeshStandardMaterial({ color: 0x0CA1AF, metalness: 0.3, roughness: 0.4 }),
    conveyorRoller: new THREE.MeshStandardMaterial({ color: 0x94A3B8, metalness: 0.85, roughness: 0.3 }),
    palletWood: new THREE.MeshStandardMaterial({ color: 0xB45309, roughness: 0.9 }),
    cardboardBox: new THREE.MeshStandardMaterial({ color: 0xD97706, roughness: 0.9 }),
    cardboardBoxSuspect: new THREE.MeshStandardMaterial({ color: 0xDC2626, roughness: 0.5 }),
    uldAluminum: new THREE.MeshStandardMaterial({ color: 0xE2E8F0, metalness: 0.92, roughness: 0.2 }),
    uldCanvasBlue: new THREE.MeshStandardMaterial({ color: 0x1D4ED8, roughness: 0.7 }),
    truckCabBlue: new THREE.MeshStandardMaterial({ color: 0x0284C7, roughness: 0.3, metalness: 0.5 }),
    truckTire: new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.9 }),
    planeWhite: new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.25, metalness: 0.28, side: THREE.DoubleSide }),
    planeTailFin: new THREE.MeshStandardMaterial({ map: tailFinTex, roughness: 0.25, metalness: 0.2, side: THREE.DoubleSide }),
    planeNavy: new THREE.MeshStandardMaterial({ color: 0x0A2540, roughness: 0.35, metalness: 0.25, side: THREE.DoubleSide }),
    cockpitGlass: new THREE.MeshStandardMaterial({ color: 0x07111E, roughness: 0.08, metalness: 0.92 }),
    chromeIntake: new THREE.MeshStandardMaterial({ color: 0xE2E8F0, metalness: 0.95, roughness: 0.12 }),
    engineCore: new THREE.MeshStandardMaterial({ color: 0x1E293B, metalness: 0.8, roughness: 0.4 }),
};

const interactiveMeshes = [];
function bindInteractive(mesh, stationKey) {
    mesh.userData = { stationKey, isInteractive: true };
    interactiveMeshes.push(mesh);
}

// ─────────────────────────────────────────────────────────────────────────────
// 3D FLOATING BILLBOARD LABELS
// ─────────────────────────────────────────────────────────────────────────────
function makeLabelSprite(text, subtext, color = '#1E4E79') {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 140;
    const ctx = c.getContext('2d');

    ctx.fillStyle = 'rgba(11, 37, 69, 0.92)';
    ctx.strokeStyle = color;
    ctx.lineWidth = 4;
    ctx.beginPath();
    ctx.roundRect(8, 8, 496, 124, 20);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = color;
    ctx.font = 'bold 24px Barlow, sans-serif';
    ctx.fillText(text, 24, 46);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 28px Barlow, sans-serif';
    ctx.fillText(subtext, 24, 94);

    const tex = new THREE.CanvasTexture(c);
    const spriteMat = new THREE.SpriteMaterial({ map: tex, transparent: true });
    const sprite = new THREE.Sprite(spriteMat);
    sprite.scale.set(12, 3.3, 1);
    return sprite;
}

// ─────────────────────────────────────────────────────────────────────────────
// TATA RUANG DASAR (LANTAI & DINDING PEMBAGI AREA NYATA)
// ─────────────────────────────────────────────────────────────────────────────
const layoutGroup = new THREE.Group();
scene.add(layoutGroup);

// 1. Aspal Luar (Tarmac / Apron Airside & Landside Road)
const tarmacGeo = new THREE.PlaneGeometry(160, 140);
const tarmac = new THREE.Mesh(tarmacGeo, MAT.floorTarmac);
tarmac.rotation.x = -Math.PI / 2;
tarmac.position.set(0, -0.05, 10);
tarmac.receiveShadow = true;
layoutGroup.add(tarmac);

// 2. Lantai Dalam Terminal Kargo (Indoor Floor Epoxy)
// Membentang tepat dari garis dermaga bongkar (Z = -35.75) sampai sisi selatan gedung (Z = 29.0)
const termGeo = new THREE.PlaneGeometry(88, 64.75);
const termFloor = new THREE.Mesh(termGeo, MAT.floorTerminal);
termFloor.rotation.x = -Math.PI / 2;
termFloor.position.set(-6, 0.02, -3.375);
termFloor.receiveShadow = true;
layoutGroup.add(termFloor);

// ─────────────────────────────────────────────────────────────────────────────
// PINTU AKSES PERSONEL & PINTU DARURAT (SECURITY PERSONNEL & EMERGENCY DOORS)
// ─────────────────────────────────────────────────────────────────────────────
function createPersonnelDoor(x, z, rotY = 0, label = 'AKSES PETUGAS') {
    const doorGroup = new THREE.Group();
    doorGroup.position.set(x, 0, z);
    doorGroup.rotation.y = rotY;

    // Kusen Baja Pintu (Dark Industrial Metal Frame)
    const frameWidth = 1.4;
    const frameHeight = 2.25;
    const postMat = MAT.metalDark;
    const leafMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, metalness: 0.6, roughness: 0.4 });
    const silverMat = MAT.metalSilver;

    // Tiang Kusen Kiri & Kanan
    [-frameWidth / 2, frameWidth / 2].forEach(fx => {
        const jamb = new THREE.Mesh(new THREE.BoxGeometry(0.12, frameHeight, 0.14), postMat);
        jamb.position.set(fx, frameHeight / 2, 0);
        doorGroup.add(jamb);
    });

    // Balok Ambang Atas (Header/Lintel)
    const header = new THREE.Mesh(new THREE.BoxGeometry(frameWidth + 0.12, 0.12, 0.14), postMat);
    header.position.set(0, frameHeight + 0.06, 0);
    doorGroup.add(header);

    // Daun Pintu Baja (Door Leaf dengan Bukaan Anggun 15 Derajat untuk Tampilan Realistis)
    const leafW = frameWidth - 0.14;
    const leafH = frameHeight - 0.06;
    const leafGroup = new THREE.Group();
    leafGroup.position.set(-frameWidth / 2 + 0.07, 0, 0);
    leafGroup.rotation.y = 0.26; // Terbuka anggun 15 derajat

    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(leafW, leafH, 0.05), leafMat);
    doorLeaf.position.set(leafW / 2, leafH / 2, 0);
    doorLeaf.castShadow = true;
    leafGroup.add(doorLeaf);

    // Kaca Pengintai Kawat Keamanan (Vision Panel Window)
    const glassWin = new THREE.Mesh(new THREE.BoxGeometry(0.28, 0.85, 0.07), MAT.wallGlass);
    glassWin.position.set(leafW * 0.65, leafH * 0.62, 0);
    leafGroup.add(glassWin);

    // Gagang Pintu Baja / Push Bar Panjang
    const handle = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.85, 0.09), silverMat);
    handle.position.set(leafW - 0.12, leafH * 0.48, 0.05);
    leafGroup.add(handle);

    doorGroup.add(leafGroup);

    // Sensor Card Reader Akses RFID Keamanan di Samping Kusen
    const reader = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.18, 0.06), postMat);
    reader.position.set(frameWidth / 2 + 0.14, 1.25, 0.07);
    const ledIndicator = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, 0.07), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    ledIndicator.position.set(frameWidth / 2 + 0.14, 1.30, 0.07);
    doorGroup.add(reader, ledIndicator);

    // Plang Identitas Pintu di Atas Kusen
    const signBox = new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.22, 0.06), new THREE.MeshStandardMaterial({ color: 0x0CA1AF, roughness: 0.35 }));
    signBox.position.set(0, frameHeight + 0.20, 0);
    doorGroup.add(signBox);

    return doorGroup;
}

// ─────────────────────────────────────────────────────────────────────────────
// PORTAL GERBANG SISI UDARA (AIRSIDE HIGH-SPEED CARGO OVERHEAD SHUTTER GATE)
// ─────────────────────────────────────────────────────────────────────────────
function createAirsideCargoPortal(x, z, spanLen = 7.0) {
    const portalGroup = new THREE.Group();
    portalGroup.position.set(x, 0, z);

    const postMat = MAT.metalDark;
    const silverMat = MAT.metalSilver;
    const portalH = 4.8;

    // Tiang Baja Gerbang Kiri & Kanan (Z = -spanLen/2 dan +spanLen/2)
    [-spanLen / 2, spanLen / 2].forEach(pz => {
        const post = new THREE.Mesh(new THREE.BoxGeometry(0.45, portalH, 0.45), postMat);
        post.position.set(0, portalH / 2, pz);
        post.castShadow = true;

        // Bumper Proteksi Bawah Tiang
        const base = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.6, 0.65), MAT.metalDark);
        base.position.set(0, 0.3, pz);

        portalGroup.add(post, base);
    });

    // Balok Kusen Atas (Overhead Heavy Lintel)
    const lintel = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.5, spanLen + 0.9), postMat);
    lintel.position.set(0, portalH, 0);
    portalGroup.add(lintel);

    // Tabung Canister Pintu Gulung Industri (Industrial Roll-Up Drum)
    const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, spanLen - 0.2, 24), silverMat);
    drum.rotateX(Math.PI / 2);
    drum.position.set(0, portalH - 0.45, 0);
    portalGroup.add(drum);

    // Tirai Pintu Bergulir Terbuka Sebagian (High-Speed Industrial Roll-Up Curtain)
    const curtainH = 0.95;
    const curtain = new THREE.Mesh(new THREE.BoxGeometry(0.08, curtainH, spanLen - 0.4), new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.5 }));
    curtain.position.set(0, portalH - 0.45 - curtainH / 2, 0);
    portalGroup.add(curtain);

    // Plang Identitas Gerbang Sisi Udara
    const sign = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.6, Math.min(5.5, spanLen - 1.0)), new THREE.MeshStandardMaterial({ color: 0x0CA1AF, roughness: 0.3 }));
    sign.position.set(0.32, portalH, 0);
    portalGroup.add(sign);

    // Lampu Sinyal Status Operasional (Hijau = Siap Muat)
    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.2, 12), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    beacon.position.set(0, portalH + 0.35, 0);
    portalGroup.add(beacon);

    return portalGroup;
}

// ─────────────────────────────────────────────────────────────────────────────
// SISTEM PAGAR PENGAMAN KELILING TERMINAL (AIRPORT PERIMETER SECURITY FENCE)
// Terhubung presisi ke 3 Dermaga Truk di Z = -35.75 dan bebas dari sayap Boeing 777F
// Dilengkapi pintu akses personel, pintu darurat, dan portal gerbang konveyor
// ─────────────────────────────────────────────────────────────────────────────
function createPerimeterSecurityFence() {
    const fenceGroup = new THREE.Group();

    // Material Pagar Bersih & Modern (Baja Gelap & Perak Industrial)
    const curbMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.85 });
    const postMat = MAT.metalDark;
    const railMat = MAT.metalSilver;
    const meshMat = new THREE.MeshStandardMaterial({
        color: 0x94A3B8,
        wireframe: true,
        transparent: true,
        opacity: 0.35,
        roughness: 0.4
    });
    const capMat = MAT.metalSilver;
    const stripeMat = MAT.metalSilver;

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

        // 1. Kanstin / Pondasi Beton Bawah
        const curb = new THREE.Mesh(new THREE.BoxGeometry(curbWidth, curbHeight, len), curbMat);
        curb.position.y = curbHeight / 2;
        curb.receiveShadow = true;
        spanGroup.add(curb);

        // 2. Palang Pipa Horizontal (Atas, Tengah, Bawah)
        const topRail = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, len, 8), railMat);
        topRail.rotateX(Math.PI / 2);
        topRail.position.set(0, fenceHeight - 0.06, 0);

        const midRail = new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.028, len, 8), railMat);
        midRail.rotateX(Math.PI / 2);
        midRail.position.set(0, fenceHeight * 0.52, 0);

        const botRail = new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.028, len, 8), railMat);
        botRail.rotateX(Math.PI / 2);
        botRail.position.set(0, 0.24, 0);

        spanGroup.add(topRail, midRail, botRail);

        // 3. Panel Kawat Mesh Keamanan (Semi-Transparan)
        const meshPanelHeight = fenceHeight - 0.32;
        const meshPanel = new THREE.Mesh(new THREE.BoxGeometry(0.02, meshPanelHeight, len), meshMat);
        meshPanel.position.set(0, 0.24 + meshPanelHeight / 2, 0);
        spanGroup.add(meshPanel);

        // 4. Tiang-tiang Pipa Baja Tegak
        const numPosts = Math.max(1, Math.round(len / postSpacing));
        for (let k = 0; k <= numPosts; k++) {
            const lz = -len / 2 + (k / numPosts) * len;
            
            const post = new THREE.Mesh(new THREE.CylinderGeometry(postRadius, postRadius, fenceHeight, 10), postMat);
            post.position.set(0, fenceHeight / 2, lz);
            post.castShadow = true;

            const cap = new THREE.Mesh(new THREE.SphereGeometry(postRadius * 1.25, 8, 8), capMat);
            cap.position.set(0, fenceHeight + 0.04, lz);

            const collar = new THREE.Mesh(new THREE.CylinderGeometry(postRadius * 1.15, postRadius * 1.15, 0.12, 10), stripeMat);
            collar.position.set(0, fenceHeight - 0.14, lz);

            spanGroup.add(post, cap, collar);
        }

        fenceGroup.add(spanGroup);
    }

    // A. SISI BARAT (WEST FENCE: X = -50, dari garis dermaga Z = -35.75 sampai Z = 29.0)
    addFenceSpan(-50, -35.75, -50, 29.0, 3.4);

    // B. SISI SELATAN (SOUTH FENCE: Z = 29.0, dengan Pintu Evakuasi Darurat di X = -8.0)
    addFenceSpan(-50, 29.0, -8.7, 29.0, 3.4);
    // Pintu Darurat Evakuasi Selatan
    fenceGroup.add(createPersonnelDoor(-8.0, 29.0, Math.PI, 'PINTU DARURAT SELATAN'));
    addFenceSpan(-7.3, 29.0, 33.0, 29.0, 3.4);

    // C. SISI TIMUR BAGIAN SELATAN (EAST FENCE SOUTH: X = 33.0, mundur 5m ke dalam menjauh dari ujung sayap pesawat)
    // Ujung sayap Boeing 777F berada di X = 36.1, Z = 25.5. Pagar di X = 33 memberikan clearance aman 3.1 meter (Bebas Tabrakan!)
    addFenceSpan(33.0, 29.0, 33.0, 11.5, 3.0);

    // Konektor penghubung dari X = 33.0 ke X = 38.0 pada Z = 11.5 (Tepat di bibir portal gerbang konveyor)
    addFenceSpan(33.0, 11.5, 38.0, 11.5, 2.5);

    // [PORTAL GERBANG KARGO SISI UDARA: Z = 11.5 hingga Z = 4.5 di X = 38.0 (Lebar 7.0m untuk lintasan ULD keluar)]
    fenceGroup.add(createAirsideCargoPortal(38.0, 8.0, 7.0));

    // D. SISI TIMUR BAGIAN UTARA (EAST FENCE NORTH: X = 38.0, dari Z = 4.5 hingga Z = -35.75)
    addFenceSpan(38.0, 4.5, 38.0, -35.75, 3.4);

    // E. SISI UTARA DERMAGA TRUK (NORTH DOCK LINE: Z = -35.75)
    // Pagar menempel presisi pada pilar portal dermaga truk tanpa memotong badan truk!
    
    // 1. Sudut Timur ke Dermaga 3 (X = 38.0 s.d. 28.1)
    addFenceSpan(38.0, -35.75, 28.1, -35.75, 3.0);
    // [PINTU DERMAGA 3: X = 28.1 s.d. 23.9 — Truk 3 terparkir di luar merapat ke pintu dermaga!]

    // 2. Antara Dermaga 3 dan Dermaga 2 (X = 23.9 s.d. 2.1) dilengkapi Pintu Akses Petugas 2 di X = 13.0
    addFenceSpan(23.9, -35.75, 13.7, -35.75, 3.2);
    fenceGroup.add(createPersonnelDoor(13.0, -35.75, 0, 'AKSES DERMAGA 3'));
    addFenceSpan(12.3, -35.75, 2.1, -35.75, 3.2);
    // [PINTU DERMAGA 2: X = 2.1 s.d. -2.1 — Truk 2 terparkir di luar merapat ke pintu dermaga!]

    // 3. Antara Dermaga 2 dan Dermaga 1 (X = -2.1 s.d. -23.9) dilengkapi Pintu Akses Petugas 1 di X = -13.0
    addFenceSpan(-2.1, -35.75, -12.3, -35.75, 3.2);
    fenceGroup.add(createPersonnelDoor(-13.0, -35.75, 0, 'AKSES DERMAGA 1'));
    addFenceSpan(-13.7, -35.75, -23.9, -35.75, 3.2);
    // [PINTU DERMAGA 1: X = -23.9 s.d. -28.1 — Truk 1 terparkir di luar merapat ke pintu dermaga!]

    // 4. Dermaga 1 ke Sudut Barat Laut (X = -28.1 s.d. -50.0)
    addFenceSpan(-28.1, -35.75, -50.0, -35.75, 3.4);

    // KARET BANTALAN SEAL DERMAGA (INDUSTRIAL DOCK SHELTER PADS) DI KETIGA DERMAGA TRUK
    // Menempel erat mengelilingi bagian belakang trailer truk untuk tampilan logistik realistis
    const rubberMat = new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.95 });
    [-26, 0, 26].forEach(dx => {
        // Bantalan Samping Kiri & Kanan
        [-1.85, 1.85].forEach(px => {
            const sidePad = new THREE.Mesh(new THREE.BoxGeometry(0.42, 3.8, 0.45), rubberMat);
            sidePad.position.set(dx + px, 2.3, -36.0);
            fenceGroup.add(sidePad);
        });
        // Bantalan Kanopi Atas
        const topPad = new THREE.Mesh(new THREE.BoxGeometry(4.12, 0.55, 0.45), rubberMat);
        topPad.position.set(dx, 4.25, -36.0);
        fenceGroup.add(topPad);
    });

    return fenceGroup;
}
layoutGroup.add(createPerimeterSecurityFence());



// Area Penghubung Sisi Udara (Terbuka Tanpa Tembok Penghalang, Modern & Bersih)
const airsideGateGroup = new THREE.Group();
airsideGateGroup.position.set(38, 0, 8);

// Rel Konveyor Rol Penghubung Timbangan ke High-Loader di Apron Luar
// Mulai tepat di tepi timbangan (X = 37.5) sampai bibir High-Loader (X = 50.4), Panjang 12.9m, Sumbu Z = 8.0
// Posisi lokal di airsideGateGroup (X = 38): X = 43.95 - 38 = 5.95, Y = 0.16 (permukaan atas tepat di Y = 0.32)
const apronTrackLen = 12.9;
const apronTrackLocalX = 5.95;
const apronTransferTrack = new THREE.Mesh(new THREE.BoxGeometry(apronTrackLen, 0.32, 2.6), MAT.conveyorRoller);
apronTransferTrack.position.set(apronTrackLocalX, 0.16, 0);
apronTransferTrack.receiveShadow = true;
airsideGateGroup.add(apronTransferTrack);

// Kaki Penopang Baja Konveyor Apron
const numApronLegs = Math.round(apronTrackLen / 3.0);
for (let i = 0; i <= numApronLegs; i++) {
    const lx = -apronTrackLen / 2 + 0.4 + (i / numApronLegs) * (apronTrackLen - 0.8);
    [-1.1, 1.1].forEach(oz => {
        const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), MAT.metalDark);
        leg.position.set(apronTrackLocalX + lx, 0.16, oz);
        airsideGateGroup.add(leg);
    });
}

// Pelindung Samping Rel Konveyor Apron (Baja Gelap Industrial)
[-1.3, 1.3].forEach(gz => {
    const rail = new THREE.Mesh(new THREE.BoxGeometry(apronTrackLen, 0.22, 0.1), MAT.metalDark);
    rail.position.set(apronTrackLocalX, 0.38, gz);
    airsideGateGroup.add(rail);
});

layoutGroup.add(airsideGateGroup);

// ─────────────────────────────────────────────────────────────────────────────
// JARINGAN CONVEYOR UTUH TANPA CELAH (100% KONTINU DARI DOCK TRUK KE PESAWAT)
// Menghubungkan seluruh stasiun: Dock 2 -> RFID -> X-Ray (3 Lines) -> Central Storage -> Timbangan -> Apron
// ─────────────────────────────────────────────────────────────────────────────
function createConnectingConveyorSystem() {
    const net = new THREE.Group();
    const cMat = MAT.conveyorRoller;
    const rMat = MAT.yellowSafety;
    const legMat = MAT.metalDark;

    function makeSegment(w, h, d, x, y, z, rails = true, railAxis = 'z') {
        const seg = new THREE.Group();
        const conv = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), cMat);
        conv.position.set(x, y, z);
        conv.receiveShadow = true;
        seg.add(conv);

        // Kaki Penopang Baja Konveyor ke Lantai
        const numLegsX = Math.max(2, Math.round(w / 3.5));
        const numLegsZ = Math.max(2, Math.round(d / 3.5));
        for (let ix = 0; ix < numLegsX; ix++) {
            for (let iz = 0; iz < numLegsZ; iz++) {
                const lx = x - w / 2 + 0.3 + (ix / Math.max(1, numLegsX - 1)) * (w - 0.6);
                const lz = z - d / 2 + 0.3 + (iz / Math.max(1, numLegsZ - 1)) * (d - 0.6);
                const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, y + h / 2, 8), legMat);
                leg.position.set(lx, (y + h / 2) / 2, lz);
                seg.add(leg);
            }
        }

        if (rails) {
            if (railAxis === 'x') {
                [-d / 2, d / 2].forEach(offsetZ => {
                    const r = new THREE.Mesh(new THREE.BoxGeometry(w, 0.22, 0.1), rMat);
                    r.position.set(x, y + h / 2 + 0.11, z + offsetZ);
                    seg.add(r);
                });
            } else {
                [-w / 2, w / 2].forEach(offsetX => {
                    const r = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, d), rMat);
                    r.position.set(x + offsetX, y + h / 2 + 0.11, z);
                    seg.add(r);
                });
            }
        }
        return seg;
    }

    // 1. FEEDER RAMPS & ARSITEKTUR DERMAGA MUAT 3 TRUK (Dock 1: X = -26, Dock 2: X = 0, Dock 3: X = 26)
    [-26, 0, 26].forEach((dx, idx) => {
        const dNum = idx + 1;

        // Feeder Conveyor Bed (Z = -35.5 s.d. Z = -32.25)
        const feederLen = 3.25;
        const feederCenterZ = -33.875;
        const feeder = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.32, feederLen), cMat);
        feeder.position.set(dx, 0.16, feederCenterZ);
        feeder.receiveShadow = true;
        net.add(feeder);

        // Kaki Penopang Feeder
        [-0.95, 0.95].forEach(ox => {
            [-1.0, 1.0].forEach(oz => {
                const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
                leg.position.set(dx + ox, 0.16, feederCenterZ + oz);
                net.add(leg);
            });
        });

        // Rel Pengaman Sisi Kiri & Kanan Feeder (Berhenti presisi di Z = -32.25, tidak memotong rel trunk)
        [-1.25, 1.25].forEach(ox => {
            const sideRail = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, feederLen), rMat);
            sideRail.position.set(dx + ox, 0.38, feederCenterZ);
            net.add(sideRail);
        });

        // Plat Pembimbing Belokan Deflector Guide di Merge Rel Trunk (Z = -32.2)
        const deflector = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, 0.85), rMat);
        deflector.position.set(dx + 1.15, 0.38, -32.1);
        deflector.rotation.y = -Math.PI / 4;
        net.add(deflector);

        // Plat Baja Hydraulic Dock Leveler (Menghubungkan Lantai Bak Truk ke Feeder)
        const levelerPit = new THREE.Mesh(new THREE.BoxGeometry(2.6, 0.08, 1.5), MAT.metalDark);
        levelerPit.position.set(dx, 0.04, -36.25);
        const levelerLip = new THREE.Mesh(new THREE.BoxGeometry(2.5, 0.05, 1.5), MAT.metalSilver);
        levelerLip.position.set(dx, 0.36, -36.25);
        levelerLip.rotation.x = -0.06;
        net.add(levelerPit, levelerLip);

        // Sepasang Karet Penahan Benturan Truk (Heavy-Duty Compression Dock Bumpers)
        [-1.5, 1.5].forEach(bx => {
            const bumper = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.85, 0.25), MAT.metalDark);
            bumper.position.set(dx + bx, 0.45, -35.8);
            net.add(bumper);
        });

        // Industrial Safety Bollards (Tiang Pipa Baja Pengaman Kuning-Hitam)
        [-1.85, 1.85].forEach(bx => {
            const bollard = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 1.1, 14), MAT.yellowSafety);
            bollard.position.set(dx + bx, 0.55, -35.2);
            const ring = new THREE.Mesh(new THREE.CylinderGeometry(0.095, 0.095, 0.2, 14), MAT.metalDark);
            ring.position.set(dx + bx, 0.8, -35.2);
            net.add(bollard, ring);
        });

        // Rangka Portal Arsitektural Dermaga Muat (Terbuka, Modern & Elegan Tanpa Tembok Padat)
        const pColL = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.6, 0.3), MAT.metalDark);
        pColL.position.set(dx - 2.1, 2.3, -35.75);
        const pColR = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.6, 0.3), MAT.metalDark);
        pColR.position.set(dx + 2.1, 2.3, -35.75);
        const pLintel = new THREE.Mesh(new THREE.BoxGeometry(4.5, 0.35, 0.35), MAT.metalDark);
        pLintel.position.set(dx, 4.6, -35.75);
        // Roll-Up Door Canister (Tergulung rapi di atas)
        const rollerCan = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 3.9, 16), MAT.metalSilver);
        rollerCan.rotateZ(Math.PI / 2);
        rollerCan.position.set(dx, 4.3, -35.75);
        // Indikator LED Status Dermaga (Hijau Terang = READY / AKTIF)
        const ledBeacon = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.35, 0.1), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
        ledBeacon.position.set(dx + 2.1, 2.6, -35.58);
        net.add(pColL, pColR, pLintel, rollerCan, ledBeacon);
    });

    // 2. MASTER RECEIVING TRUNK CONVEYOR (MENGHUBUNGKAN KETIGA TRUK KE PORTAL RFID)
    // Membentang kontinu dari bibir Dock 3 (X = 27.3) melewati Dock 2 (X = 0) dan Dock 1 (X = -26)
    // sampai ke belokan Portal RFID (X = -28.0), Panjang total 55.3 meter!
    const trunkLen = 55.3;
    const trunkCenterX = -0.35;
    const receivingTrunk = new THREE.Mesh(new THREE.BoxGeometry(trunkLen, 0.32, 2.6), cMat);
    receivingTrunk.position.set(trunkCenterX, 0.16, -31.0);
    receivingTrunk.receiveShadow = true;
    net.add(receivingTrunk);

    // Kaki-kaki Penopang Baja Konveyor Trunk
    const numTrunkLegs = Math.round(trunkLen / 3.5);
    for (let i = 0; i <= numTrunkLegs; i++) {
        const lx = trunkCenterX - trunkLen / 2 + 0.4 + (i / numTrunkLegs) * (trunkLen - 0.8);
        [-1.1, 1.1].forEach(oz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
            leg.position.set(lx, 0.16, -31.0 + oz);
            net.add(leg);
        });
    }

    // Rail Pengaman Sisi Selatan (Z = -29.7) - Utuh Sepanjang 55.3 Meter
    const trunkSouthRail = new THREE.Mesh(new THREE.BoxGeometry(trunkLen, 0.22, 0.1), rMat);
    trunkSouthRail.position.set(trunkCenterX, 0.38, -29.7);
    net.add(trunkSouthRail);

    // Rail Pengaman Sisi Utara (Z = -32.3) - Dilengkapi Bukaan Pas di Depan Dock 1, 2, dan 3
    // Bukaan di: X = -26 ± 1.3, X = 0 ± 1.3, X = 26 ± 1.3
    // Segmen 1: X = -28.0 s.d. -27.3 (ujung barat, panjang 0.7m, center -27.65)
    const northRailW = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.22, 0.1), rMat);
    northRailW.position.set(-27.65, 0.38, -32.3);
    // Segmen 2: antara Dock 1 dan Dock 2 (X = -24.7 s.d. -1.3, panjang 23.4m, center -13.0)
    const dockTrunkNorthRail12 = new THREE.Mesh(new THREE.BoxGeometry(23.4, 0.22, 0.1), rMat);
    dockTrunkNorthRail12.position.set(-13.0, 0.38, -32.3);
    // Segmen 3: antara Dock 2 dan Dock 3 (X = 1.3 s.d. 24.7, panjang 23.4m, center 13.0)
    const dockTrunkNorthRail23 = new THREE.Mesh(new THREE.BoxGeometry(23.4, 0.22, 0.1), rMat);
    dockTrunkNorthRail23.position.set(13.0, 0.38, -32.3);
    // Bumper Pengaman Ujung Timur di X = 27.3
    const eastTrunkBumper = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.26, 2.6), rMat);
    eastTrunkBumper.position.set(27.3, 0.38, -31.0);
    net.add(northRailW, dockTrunkNorthRail12, dockTrunkNorthRail23, eastTrunkBumper);

    // Belokan Sambungan Trunk Penerimaan ke Lorong Portal RFID (X = -28, Z = -31)
    const rfidTurn = new THREE.Mesh(new THREE.BoxGeometry(3.0, 0.32, 3.0), cMat);
    rfidTurn.position.set(-28, 0.16, -31);
    net.add(rfidTurn);
    // 3. HEADER DISTRIBUSI RFID KE SEMUA 3 JALUR X-RAY (Z = -24.0)
    // Membentang kontinu dari Portal RFID (X = -28) melewati Line 1 (X = -13), Line 2 (X = -5), hingga Line 3 (X = 3)
    const infeedHeader = new THREE.Mesh(new THREE.BoxGeometry(33.0, 0.32, 2.6), cMat);
    infeedHeader.position.set(-11.5, 0.16, -24.0);
    infeedHeader.receiveShadow = true;
    net.add(infeedHeader);

    // Kaki penopang infeed header
    const numHeaderLegs = Math.round(33.0 / 4.0);
    for (let i = 0; i <= numHeaderLegs; i++) {
        const lx = -11.5 - 16.5 + 0.5 + (i / numHeaderLegs) * 32.0;
        [-1.1, 1.1].forEach(oz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
            leg.position.set(lx, 0.16, -24.0 + oz);
            net.add(leg);
        });
    }

    // Rail pengaman sisi utara header distribusi (Z = -25.3)
    // Terbuka di X = -28.0 s.d. -26.5 untuk menyambut kargo yang keluar dari Lorong RFID Portal
    const infeedNorthRail = new THREE.Mesh(new THREE.BoxGeometry(31.5, 0.22, 0.1), rMat);
    infeedNorthRail.position.set(-10.75, 0.38, -25.3);
    net.add(infeedNorthRail);

    // Plat Deflector Guide di sudut keluar RFID (X = -29.1, Z = -23.1) memandu palet berbelok ke timur
    const rfidExitGuide = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, 1.2), rMat);
    rfidExitGuide.position.set(-29.1, 0.38, -23.1);
    rfidExitGuide.rotation.y = Math.PI / 4;
    net.add(rfidExitGuide);

    // Rail pengaman sisi selatan header (Z = -22.7) dengan bukaan presisi di depan tiap infeed X-ray
    [
        { x: -21.15, w: 13.7 }, // Dari RFID s.d. Line 1
        { x: -9.0, w: 5.4 },    // Antara Line 1 dan Line 2
        { x: -1.0, w: 5.4 }     // Antara Line 2 dan Line 3
    ].forEach(({ x, w }) => {
        const r = new THREE.Mesh(new THREE.BoxGeometry(w, 0.22, 0.1), rMat);
        r.position.set(x, 0.38, -22.7);
        net.add(r);
    });

    // Bumper pengaman ujung timur header di X = 5.0
    const eastHeaderBumper = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.26, 2.6), rMat);
    eastHeaderBumper.position.set(5.0, 0.38, -24.0);
    net.add(eastHeaderBumper);

    // Jalur Infeed Masuk ke Masing-Masing Terowongan X-Ray
    [-13, -5, 3].forEach(lx => {
        const branchIn = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.32, 4.0), cMat);
        branchIn.position.set(lx, 0.16, -22.0);
        net.add(branchIn);

        // Guide vanes / sayap pengarah di persimpangan
        [-1.25, 1.25].forEach(ox => {
            const guide = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, 4.0), rMat);
            guide.position.set(lx + ox, 0.38, -22.0);
            net.add(guide);
        });
    });

    // 4. OUTFEED LENGKAP UNTUK SEMUA 3 JALUR X-RAY (Z = -17.25 s.d. Z = -11.30)
    // Desain Industri Terpadu: Side Channel Baja C-Beam, 3D Stainless Steel Rollers, dan Guide Rails Mulus
    [-13, -5, 3].forEach(lx => {
        const outLen = 5.95;
        const outCenterZ = -14.275;

        // Bed Konveyor Outfeed
        const outBed = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.32, outLen), cMat);
        outBed.position.set(lx, 0.16, outCenterZ);
        outBed.receiveShadow = true;
        net.add(outBed);

        // Frame Pelindung Samping Baja (C-Channel Frames)
        [-1.22, 1.22].forEach(fx => {
            const sideChannel = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.34, outLen), MAT.metalDark);
            sideChannel.position.set(lx + fx, 0.17, outCenterZ);
            net.add(sideChannel);
        });

        // Kaki-kaki Penopang Baja Outfeed
        [-0.95, 0.95].forEach(ox => {
            [-1.8, 1.8].forEach(oz => {
                const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
                leg.position.set(lx + ox, 0.16, outCenterZ + oz);
                net.add(leg);
            });
        });

        // Rol-Rol Baja Stainless Steel 3D Berputar:
        // Untuk Line 1 dan Line 2: Deretan rol sepanjang outfeed (-17.0 s.d. -11.5)
        // Untuk Line 3: Rol dimulai setelah zona diverter transfer (-15.2 s.d. -11.5)
        const rollerStartZ = (lx === 3) ? -15.1 : -17.0;
        for (let rz = rollerStartZ; rz <= -11.5; rz += 0.32) {
            const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.042, 0.042, 2.2, 12), MAT.metalSilver);
            roller.rotation.z = Math.PI / 2;
            roller.position.set(lx, 0.34, rz);
            net.add(roller);
        }

        // Rel Pengaman Samping:
        // Rel Kiri (ox = -1.25): Utuh lurus sepanjang Z = -17.25 s.d. -11.30 untuk semua jalur
        const leftRail = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.22, outLen), rMat);
        leftRail.position.set(lx - 1.25, 0.38, outCenterZ);
        net.add(leftRail);

        // Rel Kanan (ox = +1.25):
        // Line 1 & Line 2: Utuh lurus sepanjang Z = -17.25 s.d. -11.30
        // Line 3: Terbuka untuk mulut Diverter Spur (Z = -17.25 s.d. -15.30),
        //         rel kanan Line 3 dimulai dari Z = -15.30 s.d. -11.30 dengan deflector bullnose!
        if (lx !== 3) {
            const rightRail = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.22, outLen), rMat);
            rightRail.position.set(lx + 1.25, 0.38, outCenterZ);
            net.add(rightRail);
        } else {
            // Line 3 Sisi Kanan: Dimulai dari Z = -15.30 s.d. -11.30 (panjang 4.0m, center -13.30)
            const rightRailL3 = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.22, 4.0), rMat);
            rightRailL3.position.set(lx + 1.25, 0.38, -13.30);

            // Deflector Bullnose (Lengkungan Pembimbing Halus di Bibir Percabangan)
            const bullnose = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.22, 16), rMat);
            bullnose.position.set(lx + 1.25, 0.38, -15.30);

            net.add(rightRailL3, bullnose);
        }
    });

    // 5. MASTER COLLECTOR CONVEYOR / REL PENGUMPUL UTAMA (Z = -10.0)
    // Menghubungkan outfeed ketiga jalur X-ray secara kontinu menuju koridor tengah (X = 0)
    // Membentang presisi dari X = -14.5 (ujung barat) sampai X = 4.5 (ujung timur), total 19.0 meter
    const collectorConv = new THREE.Mesh(new THREE.BoxGeometry(19.0, 0.32, 2.6), cMat);
    collectorConv.position.set(-5.0, 0.16, -10.0);
    collectorConv.receiveShadow = true;
    net.add(collectorConv);

    // Kaki-kaki penopang baja rel pengumpul
    for (let cx = -14.0; cx <= 4.0; cx += 3.6) {
        [-1.1, 1.1].forEach(oz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
            leg.position.set(cx, 0.16, -10.0 + oz);
            net.add(leg);
        });
    }

    // Rail Pengaman Sisi Utara (Z = -11.30): Terbuka pas di mulut Line 1, 2, 3
    // Rail antara Line 1 dan Line 2 (X = -11.75 s.d. -6.25, panjang 5.5m, center -9.0)
    const northRail12 = new THREE.Mesh(new THREE.BoxGeometry(5.5, 0.22, 0.1), rMat);
    northRail12.position.set(-9.0, 0.38, -11.3);
    // Rail antara Line 2 dan Line 3 (X = -3.75 s.d. 1.75, panjang 5.5m, center -1.0)
    const northRail23 = new THREE.Mesh(new THREE.BoxGeometry(5.5, 0.22, 0.1), rMat);
    northRail23.position.set(-1.0, 0.38, -11.3);
    net.add(northRail12, northRail23);

    // Rail Pengaman Sisi Selatan (Z = -8.70): Menutupi sisi kiri & kanan, TERBUKA PAS di X = -1.30 s.d. +1.30 untuk jalur tengah
    // Sisi kiri exit (X = -14.5 s.d. -1.30, panjang 13.2m, center -7.9)
    const southRailLeft = new THREE.Mesh(new THREE.BoxGeometry(13.2, 0.22, 0.1), rMat);
    southRailLeft.position.set(-7.9, 0.38, -8.7);
    // Sisi kanan exit (X = 1.30 s.d. 4.5, panjang 3.2m, center 2.9)
    const southRailRight = new THREE.Mesh(new THREE.BoxGeometry(3.2, 0.22, 0.1), rMat);
    southRailRight.position.set(2.9, 0.38, -8.7);
    net.add(southRailLeft, southRailRight);

    // End caps pengaman ujung rel pengumpul (Barat: X = -14.5, Timur: X = 4.5)
    [-14.5, 4.5].forEach(ex => {
        const endBumper = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.26, 2.6), rMat);
        endBumper.position.set(ex, 0.38, -10.0);
        net.add(endBumper);
    });

    // Tiang Bollard Kuning Pengaman di 4 Sudut Luar Rel Pengumpul
    [
        [-14.5, -11.3],
        [-14.5, -8.7],
        [4.5, -11.3],
        [4.5, -8.7]
    ].forEach(([bx, bz]) => {
        const bPost = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.5, 12), rMat);
        bPost.position.set(bx, 0.45, bz);
        net.add(bPost);
    });

    // 6. KORIDOR UTAMA MENUJU CENTRAL STORAGE (X = 0, DARI Z = -8.70 SAMPAI Z = +5.80)
    // Panjang 14.5 meter, 100% lurus, terhubung mulus tanpa tumpang tindih rel
    const corridorLen = 14.5;
    const corridorCenterZ = -1.45;
    const centralCorridor = new THREE.Mesh(new THREE.BoxGeometry(2.6, 0.32, corridorLen), cMat);
    centralCorridor.position.set(0, 0.16, corridorCenterZ);
    centralCorridor.receiveShadow = true;
    net.add(centralCorridor);

    // Kaki-kaki penopang koridor tengah
    for (let cz = -7.0; cz <= 4.5; cz += 3.5) {
        [-1.1, 1.1].forEach(ox => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
            leg.position.set(ox, 0.16, cz);
            net.add(leg);
        });
    }

    // Rel pengaman samping koridor tengah (mulai presisi dari Z = -8.70 sampai Z = +5.80)
    [-1.35, 1.35].forEach(ox => {
        const sideRail = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, corridorLen), rMat);
        sideRail.position.set(ox, 0.38, corridorCenterZ);
        net.add(sideRail);
    });

    // Corner Deflectors (Chamfer Pembimbing Belokan) di Pertemuan Rel Pengumpul ke Koridor Tengah
    const defL = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, 0.65), rMat);
    defL.position.set(-1.52, 0.38, -8.48);
    defL.rotation.y = Math.PI / 4;
    const defR = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.22, 0.65), rMat);
    defR.position.set(1.52, 0.38, -8.48);
    defR.rotation.y = -Math.PI / 4;
    net.add(defL, defR);

    // 7. DIVERTER SPUR KE RUANG KARANTINA (JALUR REJECT KARGO SUSPECT 3B)
    // Desain Industri Bandara Presisi Tinggi: 100% Selaras di Sumbu Z = -16.50
    // Menghubungkan langsung X-Ray Line 3 (X = 4.25) ke Pintu Ruang Karantina (X = 14.0) secara lurus, mulus, dan kokoh
    
    // a. Meja Caster Transfer Multi-Arah di Mulut Percabangan Line 3 (Z = -16.50)
    // Membantu palet meluncur mulus ke arah timur saat didorong oleh pusher pneumatik
    const casterDeck = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.04, 2.2), MAT.metalDark);
    casterDeck.position.set(3.0, 0.32, -16.5);
    net.add(casterDeck);
    
    // Grid Bola Transfer Baja Kromium (Omnidirectional Ball Transfer Units)
    for (let bx = -0.95; bx <= 0.95; bx += 0.38) {
        for (let bz = -0.85; bz <= 0.85; bz += 0.38) {
            const ballCup = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 0.04, 10), MAT.metalDark);
            ballCup.position.set(3.0 + bx, 0.34, -16.5 + bz);
            const ballSphere = new THREE.Mesh(new THREE.SphereGeometry(0.042, 12, 12), MAT.metalSilver);
            ballSphere.position.set(3.0 + bx, 0.365, -16.5 + bz);
            net.add(ballCup, ballSphere);
        }
    }

    // b. Rel Konveyor Pengumpan Lurus Masuk ke Ruang Karantina (X = 4.25 s.d. X = 14.0, Z = -16.50)
    // Panjang total: 9.75 meter, menghubungkan Line 3 langsung ke pintu Karantina tanpa sambungan miring
    const spurLen = 9.75;
    const spurCenterX = 9.125;
    const spurBed = new THREE.Mesh(new THREE.BoxGeometry(spurLen, 0.32, 2.2), cMat);
    spurBed.position.set(spurCenterX, 0.16, -16.5);
    spurBed.receiveShadow = true;
    net.add(spurBed);

    // Frame Samping Baja Struktural (Dark Industrial C-Channels)
    [-1.13, 1.13].forEach(oz => {
        const sideFrame = new THREE.Mesh(new THREE.BoxGeometry(spurLen, 0.34, 0.06), MAT.metalDark);
        sideFrame.position.set(spurCenterX, 0.17, -16.5 + oz);
        // Garis Aksen Teal InJourney di Sepanjang Frame
        const accentStrip = new THREE.Mesh(new THREE.BoxGeometry(spurLen, 0.06, 0.065), MAT.injourneyTeal);
        accentStrip.position.set(spurCenterX, 0.28, -16.5 + oz);
        net.add(sideFrame, accentStrip);
    });

    // Rol-Rol Baja Stainless Steel 3D Presisi (30 Rol, Panjang 2.05m Pas di Dalam Frame)
    // Sumbu rol sejajar Z, berputar mengalirkan palet ke arah +X (menuju Ruang Karantina)
    for (let rx = 4.5; rx <= 13.8; rx += 0.32) {
        const qRoller = new THREE.Mesh(new THREE.CylinderGeometry(0.042, 0.042, 2.05, 16), MAT.metalSilver);
        qRoller.rotation.x = Math.PI / 2;
        qRoller.position.set(rx, 0.34, -16.5);
        net.add(qRoller);
    }

    // Kaki-kaki Penopang Baja Konveyor Karantina dengan Plat Landasan
    [5.5, 7.8, 10.1, 12.4].forEach(kx => {
        [-0.95, 0.95].forEach(kz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), legMat);
            leg.position.set(kx, 0.16, -16.5 + kz);
            const foot = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.02, 0.2), MAT.metalDark);
            foot.position.set(kx, 0.01, -16.5 + kz);
            net.add(leg, foot);
        });
    });

    // Rel Pengaman Samping Kuning Keselamatan (Z = -16.50 ± 1.13, X = 4.25 s.d. 14.0)
    // Rel Utara (Z = -17.63): Mulai dari sudut terowongan X-Ray (X = 4.25) langsung ke dinding karantina (X = 14.0)
    const spurNorthRail = new THREE.Mesh(new THREE.BoxGeometry(spurLen, 0.22, 0.08), rMat);
    spurNorthRail.position.set(spurCenterX, 0.38, -17.63);
    // Rel Selatan (Z = -15.37): Mulai dari bullnose Line 3 (X = 4.25) langsung ke dinding karantina (X = 14.0)
    const spurSouthRail = new THREE.Mesh(new THREE.BoxGeometry(spurLen, 0.22, 0.08), rMat);
    spurSouthRail.position.set(spurCenterX, 0.38, -15.37);
    net.add(spurNorthRail, spurSouthRail);

    // Tiang-Tiang Penegak Rel Pengaman (Stanchions)
    for (let sx = 4.5; sx <= 13.8; sx += 1.85) {
        [-1.13, 1.13].forEach(sz => {
            const post = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.24, 8), rMat);
            post.position.set(sx, 0.38, -16.5 + sz);
            net.add(post);
        });
    }

    // Marka Keselamatan Lantai Hazard (Yellow-Black Demarcation Border Underneath)
    const hazardFloor = new THREE.Mesh(
        new THREE.PlaneGeometry(spurLen + 0.6, 2.8),
        new THREE.MeshBasicMaterial({ color: 0xF59E0B, transparent: true, opacity: 0.2 })
    );
    hazardFloor.rotation.x = -Math.PI / 2;
    hazardFloor.position.set(spurCenterX, 0.02, -16.5);
    net.add(hazardFloor);

    // Portal Gantry Peringatan di Tengah Jalur Karantina (X = 8.8, Z = -16.5)
    const gantryL = new THREE.Mesh(new THREE.BoxGeometry(0.18, 3.2, 0.18), MAT.metalDark);
    gantryL.position.set(8.8, 1.6, -17.75);
    const gantryR = new THREE.Mesh(new THREE.BoxGeometry(0.18, 3.2, 0.18), MAT.metalDark);
    gantryR.position.set(8.8, 1.6, -15.25);
    const gantryTop = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.35, 2.7), MAT.metalDark);
    gantryTop.position.set(8.8, 3.2, -16.5);
    const gantrySign = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.45, 2.3), new THREE.MeshBasicMaterial({ color: 0x991B1B }));
    gantrySign.position.set(8.78, 2.8, -16.5);
    const gantryStrobe = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.2, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    gantryStrobe.position.set(8.8, 3.45, -16.5);
    net.add(gantryL, gantryR, gantryTop, gantrySign, gantryStrobe);

    // c. Stasiun Pengalih Pneumatik Otomatis (High-Velocity Industrial Diverter Station)
    // Kolom Pedestal Baja Kontrol di Sisi Kiri Line 3 (X = 1.35, Z = -16.5)
    const diverterCol = new THREE.Mesh(new THREE.BoxGeometry(0.45, 1.15, 0.65), MAT.metalDark);
    diverterCol.position.set(1.35, 0.575, -16.5);
    diverterCol.castShadow = true;

    // Panel Kontrol & Sakelar Darurat (E-Stop Mushroom Button)
    const eStop = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.05, 12), new THREE.MeshStandardMaterial({ color: 0xDC2626, roughness: 0.3 }));
    eStop.rotation.z = Math.PI / 2;
    eStop.position.set(1.58, 0.88, -16.5);
    const panelStatus = new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.18, 0.14), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    panelStatus.position.set(1.58, 0.65, -16.5);
    net.add(diverterCol, eStop, panelStatus);

    // Rel Pandu Silinder Pneumatik Chrome (Dual Chrome Guide Rods)
    const rodTop = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.022, 1.4, 8), MAT.metalSilver);
    rodTop.rotation.z = Math.PI / 2;
    rodTop.position.set(2.05, 0.48, -16.7);
    const rodBtm = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.022, 1.4, 8), MAT.metalSilver);
    rodBtm.rotation.z = Math.PI / 2;
    rodBtm.position.set(2.05, 0.38, -16.3);
    net.add(rodTop, rodBtm);

    // Silinder Piston Hidrolik / Pneumatik Pusat (Stainless Steel Piston)
    const divPiston = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 0.85, 12), MAT.metalSilver);
    divPiston.rotation.z = Math.PI / 2;
    divPiston.position.set(1.8, 0.43, -16.5);
    net.add(divPiston);

    // Lengan Pengalih Lurus dengan Bantalan Karet Benturan (Diverter Pusher Paddle)
    const diverterArm = new THREE.Group();
    diverterArm.position.set(1.8, 0.43, -16.5);

    // Badan Pendorong Kuning Pengaman (Safety Yellow Pusher Body)
    const armBody = new THREE.Mesh(
        new THREE.BoxGeometry(0.14, 0.28, 1.8),
        new THREE.MeshStandardMaterial({ color: 0xF59E0B, metalness: 0.6, roughness: 0.3 })
    );
    armBody.castShadow = true;

    // Bantalan Karet Hitam Peredam Benturan di Sisi Timur Paddle
    const rubberFace = new THREE.Mesh(
        new THREE.BoxGeometry(0.04, 0.26, 1.76),
        new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.9 })
    );
    rubberFace.position.set(0.09, 0, 0);
    diverterArm.add(armBody, rubberFace);
    net.add(diverterArm);

    // Sensor Optik Photo-Eye Deteksi Kargo (Laser Beam Sensor)
    const sensorBoxL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.12, 0.08), MAT.metalDark);
    sensorBoxL.position.set(1.72, 0.45, -16.5);
    const laserBeam = new THREE.Mesh(
        new THREE.CylinderGeometry(0.006, 0.006, 2.4, 6),
        new THREE.MeshBasicMaterial({ color: 0xEF4444, transparent: true, opacity: 0.75 })
    );
    laserBeam.rotation.z = Math.PI / 2;
    laserBeam.position.set(2.95, 0.45, -16.5);
    net.add(sensorBoxL, laserBeam);

    // Lampu Rotari Strobe Alarm Merah di Puncak Kolom Diverter (Strobe Siren Beacon)
    const beaconStem = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.12), MAT.metalSilver);
    beaconStem.position.set(1.35, 1.21, -16.5);
    const diverterBeacon = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 0.18, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    diverterBeacon.position.set(1.35, 1.36, -16.5);
    net.add(beaconStem, diverterBeacon);

    // Simpan referensi global untuk animasi diverter
    window._diverterArmMesh = diverterArm;
    window._diverterPistonMesh = divPiston;
    window._diverterBeaconMesh = diverterBeacon;

    // 8. INDIKATOR LAMPU PANAH ALUR HIJAU (LED FLOW ARROWS DI BINGKAI KONVEYOR)
    const arrowMat = new THREE.MeshBasicMaterial({ color: 0x10B981 });
    [-7, -3, 1].forEach(az => {
        const arrow = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.45, 3), arrowMat);
        arrow.rotation.x = Math.PI / 2;
        arrow.position.set(0, 0.34, az);
        net.add(arrow);
    });

    return net;
}
layoutGroup.add(createConnectingConveyorSystem());

// ─────────────────────────────────────────────────────────────────────────────
// 1. AREA TRUCK DOCK (SISI DARAT - LANDSIDE) DENGAN DETAIL REALISTIS
// ─────────────────────────────────────────────────────────────────────────────
const dockGroup = new THREE.Group();
scene.add(dockGroup);

function createRealisticTruck(xPos, dockNum) {
    const dock = new THREE.Group();
    dock.position.set(xPos, 0, -41.5);

    // KABIN TRUK (Sisi Depan Luar Tarmac)
    const cabGroup = new THREE.Group();
    cabGroup.position.set(0, 0, -4.5);

    const cabMain = new THREE.Mesh(new THREE.BoxGeometry(3.0, 3.2, 3.6), MAT.truckCabBlue);
    cabMain.position.y = 2.0;
    cabMain.castShadow = true;
    cabGroup.add(cabMain);

    const spoiler = new THREE.Mesh(new THREE.BoxGeometry(2.9, 0.5, 2.2), MAT.truckCabBlue);
    spoiler.position.set(0, 3.7, 0.2);
    cabGroup.add(spoiler);

    const grill = new THREE.Mesh(new THREE.BoxGeometry(2.4, 1.4, 0.15), MAT.metalDark);
    grill.position.set(0, 1.4, -1.82);
    cabGroup.add(grill);

    const bBumper = new THREE.Mesh(new THREE.BoxGeometry(3.1, 0.6, 0.4), MAT.metalSilver);
    bBumper.position.set(0, 0.6, -1.8);
    cabGroup.add(bBumper);

    const winFront = new THREE.Mesh(new THREE.BoxGeometry(2.7, 1.2, 0.15), new THREE.MeshStandardMaterial({ color: 0x93C5FD, roughness: 0.1 }));
    winFront.position.set(0, 2.6, -1.82);
    cabGroup.add(winFront);

    [-1.65, 1.65].forEach(mx => {
        const mirrorArm = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.05, 0.3), MAT.metalDark);
        mirrorArm.position.set(mx, 2.5, -1.5);
        const mirror = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.6, 0.3), MAT.metalSilver);
        mirror.position.set(mx + (mx > 0 ? 0.15 : -0.15), 2.5, -1.5);
        cabGroup.add(mirrorArm, mirror);
    });

    dock.add(cabGroup);

    // TRAILER KONTENER (Panjang 8.5m, Center Z = 1.5, Belakang Trailer di Z = 5.75 -> World Z = -35.75)
    const trailerGroup = new THREE.Group();
    trailerGroup.position.set(0, 0, 1.5);

    const box = new THREE.Mesh(new THREE.BoxGeometry(3.2, 3.6, 8.5), new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.45 }));
    box.position.y = 2.4;
    box.castShadow = true;
    box.receiveShadow = true;
    trailerGroup.add(box);

    const stripe = new THREE.Mesh(new THREE.BoxGeometry(3.25, 0.6, 7.5), MAT.injourneyTeal);
    stripe.position.y = 2.4;
    trailerGroup.add(stripe);

    // Pintu Belakang Terbuka Rapi Bersandar ke Dinding Trailer (Swing Doors Open)
    const doorL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 3.4, 1.55), MAT.metalDark);
    doorL.position.set(-1.64, 2.4, 4.3);
    const doorR = new THREE.Mesh(new THREE.BoxGeometry(0.08, 3.4, 1.55), MAT.metalDark);
    doorR.position.set(1.64, 2.4, 4.3);
    trailerGroup.add(doorL, doorR);

    dock.add(trailerGroup);

    // RODA BERVELG REALISTIS (Tersusun rapi di bawah sasis truk, jauh dari konveyor)
    const wheelGeo = new THREE.CylinderGeometry(0.55, 0.55, 0.4, 20);
    wheelGeo.rotateZ(Math.PI / 2);
    const rimGeo = new THREE.CylinderGeometry(0.35, 0.35, 0.42, 16);
    rimGeo.rotateZ(Math.PI / 2);

    const wheelLocs = [
        [-1.6, 0.55, -4.5], [1.6, 0.55, -4.5], // Roda Depan Kabin (World Z = -46.0)
        [-1.6, 0.55, 1.2],  [1.6, 0.55, 1.2],  // Roda Tandem Trailer 1 (World Z = -40.3)
        [-1.6, 0.55, 3.2],  [1.6, 0.55, 3.2]   // Roda Tandem Trailer 2 (World Z = -38.3)
    ];
    wheelLocs.forEach(([wx, wy, wz]) => {
        const tire = new THREE.Mesh(wheelGeo, MAT.truckTire);
        tire.position.set(wx, wy, wz);
        const rim = new THREE.Mesh(rimGeo, MAT.metalSilver);
        rim.position.set(wx, wy, wz);
        dock.add(tire, rim);
    });

    // Pipa Panduan Roda di Lantai Aspal (Wheel Guide Curbs)
    [-1.9, 1.9].forEach(gx => {
        const curb = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 8.5, 12), MAT.yellowSafety);
        curb.rotateX(Math.PI / 2);
        curb.position.set(gx, 0.08, -1.0);
        dock.add(curb);
    });

    // Garis Parkir Kuning di Tarmac
    const parkLine = new THREE.Mesh(new THREE.PlaneGeometry(3.6, 12), new THREE.MeshBasicMaterial({ color: 0xF59E0B, wireframe: true }));
    parkLine.rotation.x = -Math.PI / 2;
    parkLine.position.set(0, 0.02, -1.0);
    dock.add(parkLine);

    // Palet Kargo Aktif Siap Bongkar di Dalam Bak Truk (World Z = -38.5)
    const stagedBedPal = new THREE.Mesh(new THREE.BoxGeometry(1.8, 0.16, 1.8), MAT.palletWood);
    stagedBedPal.position.set(0, 0.68, 3.0);
    const stagedBedBox = new THREE.Mesh(new THREE.BoxGeometry(1.5, 1.0, 1.5), MAT.cardboardBox);
    stagedBedBox.position.set(0, 1.28, 3.0);
    stagedBedBox.castShadow = true;
    dock.add(stagedBedPal, stagedBedBox);

    bindInteractive(box, 'dock');
    bindInteractive(cabMain, 'dock');
    return dock;
}

[-26, 0, 26].forEach((x, idx) => dockGroup.add(createRealisticTruck(x, idx + 1)));

// Forklift Lapangan Realistis dengan Kokpit Lengkap, Mast & Roda Industri
function createDetailedForklift(x, z, rotY, withCargo = false) {
    const fl = new THREE.Group();
    fl.position.set(x, 0, z);
    fl.rotation.y = rotY;

    // Sasis Utama Kuning Keselamatan
    const chassis = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.6, 2.0), MAT.yellowSafety);
    chassis.position.set(0, 0.45, -0.2);
    chassis.castShadow = true;
    fl.add(chassis);

    // Counterweight Belakang Baja Gelap
    const cw = new THREE.Mesh(new THREE.BoxGeometry(1.38, 0.55, 0.55), MAT.metalDark);
    cw.position.set(0, 0.5, -1.05);
    fl.add(cw);

    // Area Operator & Kursi Ergonomis
    const floorPlate = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.08, 0.95), MAT.metalDark);
    floorPlate.position.set(0, 0.76, 0.0);
    const seat = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.4, 0.45), MAT.metalDark);
    seat.position.set(0, 1.0, -0.25);
    const seatBack = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.5, 0.1), MAT.metalDark);
    seatBack.position.set(0, 1.35, -0.45);
    const steerCol = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.6, 8), MAT.metalSilver);
    steerCol.position.set(0, 1.05, 0.28);
    steerCol.rotation.x = -0.3;
    const steerWheel = new THREE.Mesh(new THREE.TorusGeometry(0.16, 0.025, 8, 16), MAT.metalDark);
    steerWheel.position.set(0, 1.28, 0.2);
    steerWheel.rotation.x = 1.25;
    fl.add(floorPlate, seat, seatBack, steerCol, steerWheel);

    // Kandang Pelindung Pengemudi (ROPS Protective Cage) & Suar Kuning
    const cage = new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.5, 1.1), new THREE.MeshStandardMaterial({ color: 0x1E293B, wireframe: true }));
    cage.position.set(0, 1.8, -0.15);
    const cageRoof = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.05, 1.15), MAT.metalDark);
    cageRoof.position.set(0, 2.55, -0.15);
    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.14, 12), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    beacon.position.set(0, 2.65, -0.15);
    fl.add(cage, cageRoof, beacon);

    // Tiang Mast Vertikal & Plat Carriage
    [-0.42, 0.42].forEach(mx => {
        const mast = new THREE.Mesh(new THREE.BoxGeometry(0.09, 2.2, 0.1), MAT.metalDark);
        mast.position.set(mx, 1.25, 0.85);
        fl.add(mast);
    });
    const carriage = new THREE.Mesh(new THREE.BoxGeometry(1.05, 0.35, 0.06), MAT.metalDark);
    carriage.position.set(0, 0.45, 0.92);
    fl.add(carriage);

    // Sepasang Garpu Besi (Forks)
    [-0.3, 0.3].forEach(fx => {
        const forkV = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.55, 0.04), MAT.metalSilver);
        forkV.position.set(fx, 0.45, 0.95);
        const forkH = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.04, 1.1), MAT.metalSilver);
        forkH.position.set(fx, 0.14, 1.48);
        fl.add(forkV, forkH);
    });

    // 4 Roda Karet Industri
    const wGeoF = new THREE.CylinderGeometry(0.32, 0.32, 0.22, 16);
    wGeoF.rotateZ(Math.PI / 2);
    const wGeoR = new THREE.CylinderGeometry(0.24, 0.24, 0.18, 16);
    wGeoR.rotateZ(Math.PI / 2);
    [-0.65, 0.65].forEach(wx => {
        const wf = new THREE.Mesh(wGeoF, MAT.truckTire);
        wf.position.set(wx, 0.32, 0.6);
        const wr = new THREE.Mesh(wGeoR, MAT.truckTire);
        wr.position.set(wx * 0.9, 0.24, -0.85);
        fl.add(wf, wr);
    });

    // Opsional Muatan Palet & Kargo di Atas Garpu
    if (withCargo) {
        const pal = new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.12, 1.0), MAT.palletWood);
        pal.position.set(0, 0.22, 1.48);
        const b1 = new THREE.Mesh(new THREE.BoxGeometry(1.0, 0.55, 0.85), MAT.cardboardBox);
        b1.position.set(0, 0.56, 1.48);
        b1.castShadow = true;
        fl.add(pal, b1);
    }

    return fl;
}

// 1. Forklift Operasional di Jalur Transportasi Bebas (Z = -26.0)
dockGroup.add(createDetailedForklift(-12, -26.0, Math.PI / 2, true));

// 2. Area Khusus Parkir & Stasiun Pengisian Daya Baterai Forklift (Z = -25.5)
const chargerBay = new THREE.Group();
chargerBay.position.set(16, 0, -25.5);

// Lantai Khusus Staging Bergaris Kuning-Hitam
const padCharger = new THREE.Mesh(new THREE.PlaneGeometry(3.6, 3.8), new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.8 }));
padCharger.rotation.x = -Math.PI / 2;
padCharger.position.set(0, 0.03, 0);
const padLine = new THREE.Mesh(new THREE.PlaneGeometry(3.8, 4.0), new THREE.MeshBasicMaterial({ color: 0xF59E0B, wireframe: true }));
padLine.rotation.x = -Math.PI / 2;
padLine.position.set(0, 0.04, 0);
chargerBay.add(padCharger, padLine);

// Lemari Kabinet Rapid Battery Charger (InJourney Teal)
const chargerUnit = new THREE.Mesh(new THREE.BoxGeometry(0.8, 1.6, 0.6), MAT.injourneyTeal);
chargerUnit.position.set(1.4, 0.8, -1.2);
const chargerScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.25), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
chargerScreen.position.set(1.4, 1.25, -0.89);
const chargerCable = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 1.2, 8), MAT.metalDark);
chargerCable.position.set(1.1, 0.8, -0.8);
chargerBay.add(chargerUnit, chargerScreen, chargerCable);

// Kerucut Pengaman (Safety Cones) di Samping Staging Bay
[-1.6, 1.6].forEach(cx => {
    const cone = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.6, 12), new THREE.MeshStandardMaterial({ color: 0xF97316, roughness: 0.5 }));
    cone.position.set(cx, 0.3, 1.6);
    chargerBay.add(cone);
});

// Forklift 2 Parkir Rapi Menghadap Koridor di Dalam Staging Bay
chargerBay.add(createDetailedForklift(-0.2, 0, 0, false));
dockGroup.add(chargerBay);

// Label Utama Area Lokasi 1 (Posisikan Elegan di Ketinggian Aman)
const dockLabel = makeLabelSprite("LOKASI 1", "TRUCK INBOUND DOCKS (BAY 1 - 3)", "#3B82F6");
dockLabel.position.set(0, 9.5, -34.0);
dockGroup.add(dockLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 2. AREA RFID SCAN PORTAL (GERBANG PENERIMAAN KONTROL)
// ─────────────────────────────────────────────────────────────────────────────
const rfidGroup = new THREE.Group();
scene.add(rfidGroup);
let rfidScanLight = null;

function createDetailedRfidPortal() {
    const portal = new THREE.Group();
    portal.position.set(-28, 0, -27);

    const colGeo = new THREE.BoxGeometry(0.5, 4.2, 0.6);
    const cL = new THREE.Mesh(colGeo, MAT.metalDark);
    cL.position.set(-2.2, 2.1, 0);
    const cR = new THREE.Mesh(colGeo, MAT.metalDark);
    cR.position.set(2.2, 2.1, 0);
    portal.add(cL, cR);

    const beam = new THREE.Mesh(new THREE.BoxGeometry(4.9, 0.6, 0.6), MAT.metalDark);
    beam.position.set(0, 4.2, 0);
    portal.add(beam);

    const antGeo = new THREE.BoxGeometry(0.2, 1.6, 1.2);
    const antMat = new THREE.MeshStandardMaterial({ color: 0x087F8A, emissive: 0x0CA1AF, emissiveIntensity: 0.4 });
    const aL = new THREE.Mesh(antGeo, antMat);
    aL.position.set(-1.9, 2.2, 0);
    const aR = new THREE.Mesh(antGeo, antMat);
    aR.position.set(1.9, 2.2, 0);
    portal.add(aL, aR);

    const beacon = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.18, 0.35, 12), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    beacon.position.set(0, 4.65, 0);
    portal.add(beacon);

    const scanLight = new THREE.PointLight(0x0CA1AF, 2.8, 10);
    scanLight.position.set(0, 3.4, 0);
    portal.add(scanLight);
    rfidScanLight = scanLight;

    const conv = new THREE.Mesh(new THREE.BoxGeometry(3.0, 0.32, 8.0), MAT.conveyorRoller);
    conv.position.set(0, 0.16, 0);
    portal.add(conv);

    bindInteractive(beam, 'rfid');
    bindInteractive(cL, 'rfid');
    return portal;
}
rfidGroup.add(createDetailedRfidPortal());

const rfidLabel = makeLabelSprite("LOKASI 2", "AIDC RFID SCAN PORTAL", "#1E4E79");
rfidLabel.position.set(-28, 8.0, -27);
rfidGroup.add(rfidLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 3. AREA X-RAY AVSEC (3 JALUR) & JALUR CONVEYOR DIVERTER KE RUANG KARANTINA
// ─────────────────────────────────────────────────────────────────────────────
const xrayGroup = new THREE.Group();
scene.add(xrayGroup);

const xrayLeds = []; // Array indikator LED X-Ray

function createDetailedXrayTunnel(xPos, lineNum) {
    const xr = new THREE.Group();
    xr.position.set(xPos, 0, -20);

    // Bodi Terowongan X-Ray Dual-View Industri
    const tunnel = new THREE.Mesh(new THREE.BoxGeometry(3.4, 3.8, 5.5), new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.7, roughness: 0.35 }));
    tunnel.position.set(0, 1.9, 0);
    tunnel.castShadow = true;
    xr.add(tunnel);

    // Panel aksen biru/teal InJourney pada bodi pemindai
    [-1.71, 1.71].forEach(px => {
        const sidePanel = new THREE.Mesh(new THREE.BoxGeometry(0.04, 2.6, 4.8), MAT.injourneyTeal);
        sidePanel.position.set(px, 1.9, 0);
        xr.add(sidePanel);
    });

    const cavity = new THREE.Mesh(new THREE.BoxGeometry(2.3, 2.7, 5.52), new THREE.MeshBasicMaterial({ color: 0x090D16 }));
    cavity.position.set(0, 1.8, 0);
    xr.add(cavity);

    // Tirai Timbal Penahan Radiasi di Mulut Masuk & Keluar (Lead Curtains Z = -2.75 & +2.75)
    [-2.75, 2.75].forEach(cz => {
        const curtain = new THREE.Mesh(new THREE.BoxGeometry(2.15, 2.4, 0.08), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.9 }));
        curtain.position.set(0, 1.75, cz);
        xr.add(curtain);
    });

    const dome = new THREE.Mesh(new THREE.CylinderGeometry(0.7, 0.7, 0.6, 16), new THREE.MeshStandardMaterial({ color: 0xF59E0B, metalness: 0.6 }));
    dome.position.set(0, 4.0, 0);
    xr.add(dome);

    // Bed Konveyor Internal Terowongan (Rata & Selaras di Y = 0.16, Panjang pas 5.5m)
    const conv = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.32, 5.5), MAT.metalDark);
    conv.position.set(0, 0.16, 0);
    conv.receiveShadow = true;
    xr.add(conv);

    // Deretan Rol Baja Stainless Steel Internal di Dalam Terowongan
    for (let rz = -2.4; rz <= 2.4; rz += 0.3) {
        const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 2.1, 12), MAT.metalSilver);
        roller.rotation.z = Math.PI / 2;
        roller.position.set(0, 0.34, rz);
        xr.add(roller);
    }

    // Lampu Status X-Ray (Hijau normal, Merah saat suspect)
    const ledMat = new THREE.MeshBasicMaterial({ color: 0x10B981 });
    const led = new THREE.Mesh(new THREE.SphereGeometry(0.18, 12, 12), ledMat);
    led.position.set(1.5, 3.4, 2.75);
    xr.add(led);
    xrayLeds.push({ mesh: led, lineNum });

    bindInteractive(tunnel, 'xray');
    return xr;
}

[-13, -5, 3].forEach((x, idx) => xrayGroup.add(createDetailedXrayTunnel(x, idx + 1)));

// Bilik Meja Operator AVSEC Lengkap dengan Monitor Dual-Screen (Ditempatkan ergonomis di antara jalur konveyor)
function createAvsecOperatorStation(x, z) {
    const st = new THREE.Group();
    st.position.set(x, 0, z);

    // Platform Karpet Antistatis
    const mat = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.04, 2.2), new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.85 }));
    mat.position.y = 0.02;
    st.add(mat);

    // Meja Kerja Stainless Steel
    const desk = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.95, 1.1), MAT.metalSilver);
    desk.position.set(0, 0.475, 0);
    desk.castShadow = true;
    st.add(desk);

    // Layar Monitor 1: Deteksi Senyawa Organik (Orange / Z-eff 7-8)
    const monLFrame = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.55, 0.06), MAT.metalDark);
    monLFrame.position.set(-0.48, 1.25, -0.1);
    monLFrame.rotation.y = 0.12;
    const monLScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.78, 0.48), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    monLScreen.position.set(-0.48, 1.25, -0.06);
    monLScreen.rotation.y = 0.12;

    // Layar Monitor 2: Deteksi Kepadatan Logam Anorganik (Blue / High Z-eff)
    const monRFrame = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.55, 0.06), MAT.metalDark);
    monRFrame.position.set(0.48, 1.25, -0.1);
    monRFrame.rotation.y = -0.12;
    const monRScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.78, 0.48), new THREE.MeshBasicMaterial({ color: 0x0284C7 }));
    monRScreen.position.set(0.48, 1.25, -0.06);
    monRScreen.rotation.y = -0.12;

    st.add(monLFrame, monLScreen, monRFrame, monRScreen);

    // Konsol Tombol Kendali AVSEC & E-Stop
    const kbd = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.04, 0.25), MAT.metalDark);
    kbd.position.set(0, 0.97, 0.2);
    const eStop = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.07, 0.06, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    eStop.position.set(0.75, 0.98, 0.2);
    st.add(kbd, eStop);

    // Kursi Ergonomis Operator
    const chair = new THREE.Group();
    chair.position.set(0, 0, 0.75);
    const seat = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.08, 0.55), new THREE.MeshStandardMaterial({ color: 0x0F172A }));
    seat.position.y = 0.55;
    const back = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.55, 0.08), new THREE.MeshStandardMaterial({ color: 0x0F172A }));
    back.position.set(0, 0.82, 0.25);
    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.5), MAT.metalSilver);
    stem.position.y = 0.25;
    chair.add(seat, back, stem);
    st.add(chair);

    bindInteractive(desk, 'xray');
    return st;
}

// 2 Stasiun Operator Berjaga di antara Jalur: Meja 1 di antara Line 1 & Line 2, Meja 2 di antara Line 2 & Line 3
xrayGroup.add(createAvsecOperatorStation(-9, -13));
xrayGroup.add(createAvsecOperatorStation(-1, -13));

// Portal Rangka Gantry Indikator Status di Atas Rel Pengumpul (Z = -10)
const gantryArch = new THREE.Group();
gantryArch.position.set(-5.0, 0, -10.0);
const gP1 = new THREE.Mesh(new THREE.BoxGeometry(0.35, 4.4, 0.35), MAT.metalDark);
gP1.position.set(-9.8, 2.2, 0);
const gP2 = new THREE.Mesh(new THREE.BoxGeometry(0.35, 4.4, 0.35), MAT.metalDark);
gP2.position.set(9.8, 2.2, 0);

// Baseplates Pengaman Kuning di Kaki Tiang Gantry
[-9.8, 9.8].forEach(px => {
    const baseP = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.06, 0.85), MAT.yellowSafety);
    baseP.position.set(px, 0.03, 0);
    gantryArch.add(baseP);
});

const gBeam = new THREE.Mesh(new THREE.BoxGeometry(20.0, 0.45, 0.4), MAT.metalDark);
gBeam.position.set(0, 4.4, 0);

function makeGantrySignboard() {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 90;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#081428';
    ctx.fillRect(0, 0, 512, 90);
    ctx.strokeStyle = '#1E4E79';
    ctx.lineWidth = 4;
    ctx.strokeRect(4, 4, 504, 82);
    ctx.fillStyle = '#1E4E79';
    ctx.font = '900 24px Barlow, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('AVSEC CLEARANCE GANTRY', 256, 38);
    ctx.fillStyle = '#10B981';
    ctx.font = 'bold 15px monospace';
    ctx.fillText('● LINE 1: ACTIVE  ● LINE 2: ACTIVE  ● LINE 3: ACTIVE', 256, 66);
    const tex = new THREE.CanvasTexture(c);
    const signMat = new THREE.MeshBasicMaterial({ map: tex });
    const signMesh = new THREE.Mesh(new THREE.PlaneGeometry(12.0, 0.85), signMat);
    signMesh.position.set(0, 4.4, 0.22);
    return signMesh;
}
gantryArch.add(gP1, gP2, gBeam, makeGantrySignboard());
xrayGroup.add(gantryArch);

const xrayLabel = makeLabelSprite("LOKASI 3", "X-RAY AVSEC (LINES 1 - 3)", "#F59E0B");
xrayLabel.position.set(-5, 8.0, -20);
xrayGroup.add(xrayLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 3B. RUANG FISIK KARANTINA & FASILITAS PENANGANAN LANJUTAN (REAL ENCLOSED ROOM)
// Dinding partisi fisik, kaca inspeksi, pintu restricted, konveyor diverter,
// meja bongkar sekunder, alat uji ETD, dan figur petugas AVSEC
// ─────────────────────────────────────────────────────────────────────────────
function createRealisticQuarantineRoom() {
    const q = new THREE.Group();
    q.position.set(22, 0, -16.5);

    // ─────────────────────────────────────────────────────────────────────────
    // 1. LANTAI EPOKSI ANTI-STATIK & MARKA KESELAMATAN TINGGI (HIGH HAZARD ZONING)
    // ─────────────────────────────────────────────────────────────────────────
    // Lantai Ruang Karantina Epoksi Dark Charcoal Anti-Statik
    const floorGeo = new THREE.PlaneGeometry(16, 10);
    const floorMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.45, metalness: 0.18 });
    const f = new THREE.Mesh(floorGeo, floorMat);
    f.rotation.x = -Math.PI / 2;
    f.position.y = 0.04;
    f.receiveShadow = true;
    q.add(f);

    // Garis Hazard Kuning-Hitam Diagonal di Seluruh Perimeter Dinding Lantai
    const zebY = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const zebB = new THREE.MeshBasicMaterial({ color: 0x0F172A });
    // Tepi Utara (Z = -4.9) & Selatan (Z = 4.9)
    for (let zx = -7.8; zx < 7.8; zx += 0.8) {
        const isY = (Math.round((zx + 8) / 0.8) % 2 === 0);
        const zN = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.22), isY ? zebY : zebB);
        zN.rotation.x = -Math.PI / 2;
        zN.position.set(zx + 0.2, 0.045, -4.85);
        const zS = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.22), isY ? zebY : zebB);
        zS.rotation.x = -Math.PI / 2;
        zS.position.set(zx + 0.2, 0.045, 4.85);
        q.add(zN, zS);
    }
    // Tepi Timur (X = 7.9)
    for (let zz = -4.8; zz < 4.8; zz += 0.8) {
        const isY = (Math.round((zz + 5) / 0.8) % 2 === 0);
        const zE = new THREE.Mesh(new THREE.PlaneGeometry(0.22, 0.4), isY ? zebY : zebB);
        zE.rotation.x = -Math.PI / 2;
        zE.position.set(7.85, 0.045, zz + 0.2);
        q.add(zE);
    }

    // Kotak Merah Zona Isolasi Bahaya Tinggi (High-Risk Containment Bay)
    const hazPts = [
        new THREE.Vector3(-6.8, 0.05, -4.4),
        new THREE.Vector3(-2.8, 0.05, -4.4),
        new THREE.Vector3(-2.8, 0.05, -1.2),
        new THREE.Vector3(-6.8, 0.05, -1.2),
        new THREE.Vector3(-6.8, 0.05, -4.4)
    ];
    const hazLine = new THREE.Line(new THREE.BufferGeometry().setFromPoints(hazPts), new THREE.LineBasicMaterial({ color: 0xEF4444 }));
    q.add(hazLine);

    // ─────────────────────────────────────────────────────────────────────────
    // 2. DINDING PARTISI, KACA BALISTIK ANTI-LEDAKAN & PINTU BULKHEAD RESTRICTED
    // ─────────────────────────────────────────────────────────────────────────
    // DINDING BELAKANG (Solid Wall: Z = -5)
    const backW = new THREE.Mesh(new THREE.BoxGeometry(16, 3.8, 0.4), MAT.wallBuilding);
    backW.position.set(0, 1.9, -5);
    backW.receiveShadow = true;
    q.add(backW);

    // DINDING KANAN (Solid Wall: X = 8)
    const rightW = new THREE.Mesh(new THREE.BoxGeometry(0.4, 3.8, 10), MAT.wallBuilding);
    rightW.position.set(8, 1.9, 0);
    rightW.receiveShadow = true;
    q.add(rightW);

    // DINDING KIRI (Partisi dengan Bukaan Masuk Konveyor dari X-Ray: X = -8)
    const leftBack = new THREE.Mesh(new THREE.BoxGeometry(0.4, 3.8, 3.2), MAT.wallBuilding);
    leftBack.position.set(-8, 1.9, -3.4);
    const leftFront = new THREE.Mesh(new THREE.BoxGeometry(0.4, 3.8, 3.2), MAT.wallBuilding);
    leftFront.position.set(-8, 1.9, 3.4);
    const leftLintel = new THREE.Mesh(new THREE.BoxGeometry(0.4, 1.4, 3.6), MAT.metalDark);
    leftLintel.position.set(-8, 3.1, 0);
    q.add(leftBack, leftFront, leftLintel);

    // Tirai Plastik Industri PVC Kuning Transparan di Pintu Konveyor
    const pvcCurtain = new THREE.Mesh(new THREE.PlaneGeometry(0.1, 2.4), new THREE.MeshStandardMaterial({ color: 0xFDE047, transparent: true, opacity: 0.45 }));
    pvcCurtain.position.set(-8, 1.2, 0);
    q.add(pvcCurtain);

    // DINDING DEPAN (Kaca Balistik Transparan & Pintu Heavy Steel Restricted: Z = 5)
    const glassW = new THREE.Mesh(new THREE.BoxGeometry(10.5, 3.6, 0.15), MAT.wallGlass);
    glassW.position.set(-2.75, 1.8, 5);
    q.add(glassW);

    // Rangka Tiang Baja Dinding Kaca
    [-8, -2.75, 2.5].forEach(kx => {
        const post = new THREE.Mesh(new THREE.BoxGeometry(0.2, 3.8, 0.25), MAT.metalDark);
        post.position.set(kx, 1.9, 5);
        q.add(post);
    });

    // Pintu Baja Akses Khusus Tahan Ledakan (Heavy Steel Bulkhead Restricted Door: X = 5.25)
    const doorFrame = new THREE.Mesh(new THREE.BoxGeometry(4.0, 3.8, 0.35), MAT.metalDark);
    doorFrame.position.set(5.5, 1.9, 5);
    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(3.4, 3.3, 0.16), new THREE.MeshStandardMaterial({ color: 0x991B1B, metalness: 0.6, roughness: 0.4 }));
    doorLeaf.position.set(5.5, 1.65, 5);
    const doorVis = new THREE.Mesh(new THREE.BoxGeometry(0.8, 1.2, 0.22), MAT.wallGlass);
    doorVis.position.set(5.5, 2.2, 5);
    // Handle Pintu & Scanner Biometrik Hijau
    const doorHandle = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.5, 8), MAT.metalSilver);
    doorHandle.position.set(4.0, 1.5, 5.15);
    const keypad = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.32, 0.06), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    keypad.position.set(3.6, 1.5, 5.15);
    q.add(doorFrame, doorLeaf, doorVis, doorHandle, keypad);

    // RANGKA ATAP & VENTILASI INDUSTRIAL (HVAC Exhaust Duct & Steel Trusses)
    [-3.5, 0, 3.5].forEach(tz => {
        const truss = new THREE.Mesh(new THREE.BoxGeometry(16, 0.18, 0.22), MAT.metalDark);
        truss.position.set(0, 3.75, tz);
        q.add(truss);
    });

    // Pipa Saluran Exhaust Ventilasi Udara Baja (HVAC Stainless Duct)
    const hvacDuct = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.32, 15.6, 16), MAT.metalSilver);
    hvacDuct.rotation.z = Math.PI / 2;
    hvacDuct.position.set(0, 3.4, -2.5);
    [-4, 0, 4].forEach(dx => {
        const ventDrop = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.24, 0.6, 12), MAT.metalSilver);
        ventDrop.position.set(dx, 3.1, -2.5);
        q.add(ventDrop);
    });
    q.add(hvacDuct);

    // Lampu LED Gantung Terang di Atas Meja & Konsol
    [-3, 0, 3.5].forEach(lx => {
        const fixture = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.08, 0.35), MAT.metalDark);
        fixture.position.set(lx, 3.55, 0);
        const tube = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.04, 0.25), new THREE.MeshBasicMaterial({ color: 0xFFFBEB }));
        tube.position.set(lx, 3.49, 0);
        q.add(fixture, tube);
    });

    // SUAR SIRINE MERAH ALARM (Strobe Beacon di Atas Pintu Karantina)
    const siren = new THREE.Mesh(new THREE.CylinderGeometry(0.25, 0.28, 0.45, 12), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    siren.position.set(5.5, 4.0, 5);
    q.add(siren);

    // ─────────────────────────────────────────────────────────────────────────
    // 3. BEJANA PENJINAK BOM / LEDAKAN (BLAST CONTAINMENT VESSEL)
    // ─────────────────────────────────────────────────────────────────────────
    const blastVessel = new THREE.Group();
    blastVessel.position.set(-4.8, 0, -2.8);

    const vBase = new THREE.Mesh(new THREE.BoxGeometry(2.0, 0.2, 2.0), MAT.metalDark);
    vBase.position.y = 0.1;
    const vCyl = new THREE.Mesh(new THREE.CylinderGeometry(0.85, 0.85, 1.8, 20), new THREE.MeshStandardMaterial({ color: 0x475569, metalness: 0.8, roughness: 0.3 }));
    vCyl.position.y = 1.05;
    vCyl.castShadow = true;
    [-0.4, 0.0, 0.4].forEach(ry => {
        const ring = new THREE.Mesh(new THREE.TorusGeometry(0.88, 0.05, 8, 20), MAT.yellowSafety);
        ring.rotation.x = Math.PI / 2;
        ring.position.y = 1.05 + ry;
        blastVessel.add(ring);
    });
    const dome = new THREE.Mesh(new THREE.SphereGeometry(0.85, 20, 10, 0, Math.PI * 2, 0, Math.PI / 2), new THREE.MeshStandardMaterial({ color: 0xDC2626, metalness: 0.6, roughness: 0.3 }));
    dome.position.y = 1.95;
    const vVent = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.3, 8), MAT.metalSilver);
    vVent.position.set(0, 2.85, 0);
    blastVessel.add(vBase, vCyl, dome, vVent);
    q.add(blastVessel);

    // ─────────────────────────────────────────────────────────────────────────
    // 4. LEMARI BRANKAS BUKTI BERBAHAYA (HAZMAT & EVIDENCE VAULT)
    // ─────────────────────────────────────────────────────────────────────────
    const hazmatCabinet = new THREE.Group();
    hazmatCabinet.position.set(-1.2, 0, -4.3);

    const cabBody = new THREE.Mesh(new THREE.BoxGeometry(2.2, 2.4, 0.8), new THREE.MeshStandardMaterial({ color: 0xDC2626, metalness: 0.5, roughness: 0.4 }));
    cabBody.position.y = 1.2;
    cabBody.castShadow = true;
    const lDoor = new THREE.Mesh(new THREE.BoxGeometry(1.0, 2.2, 0.05), new THREE.MeshStandardMaterial({ color: 0xB91C1C, metalness: 0.6 }));
    lDoor.position.set(-0.52, 1.2, 0.42);
    const rDoor = new THREE.Mesh(new THREE.BoxGeometry(1.0, 2.2, 0.05), new THREE.MeshStandardMaterial({ color: 0xB91C1C, metalness: 0.6 }));
    rDoor.position.set(0.52, 1.2, 0.42);
    const hazDiamond = new THREE.Mesh(new THREE.PlaneGeometry(0.45, 0.45), new THREE.MeshBasicMaterial({ color: 0xFDE047 }));
    hazDiamond.rotation.z = Math.PI / 4;
    hazDiamond.position.set(0, 1.7, 0.46);
    hazmatCabinet.add(cabBody, lDoor, rDoor, hazDiamond);
    q.add(hazmatCabinet);

    // ─────────────────────────────────────────────────────────────────────────
    // 5. KONVEYOR DIVERTER & MEJA PEMERIKSAAN SEKUNDER DENGAN TIMBANGAN & SNORKEL
    // ─────────────────────────────────────────────────────────────────────────
    // Konveyor Rol Pengalihan Masuk (Diverter Spur Conveyor)
    const spurConv = new THREE.Mesh(new THREE.BoxGeometry(8.5, 0.35, 2.2), MAT.conveyorRoller);
    spurConv.position.set(-3.75, 0.2, 0);
    spurConv.receiveShadow = true;
    [-1.15, 1.15].forEach(rz => {
        const rail = new THREE.Mesh(new THREE.BoxGeometry(8.5, 0.2, 0.08), MAT.yellowSafety);
        rail.position.set(-3.75, 0.42, rz);
        q.add(rail);
    });
    q.add(spurConv);

    // Meja Stainless Steel Pemeriksaan Sekunder Manual
    const examGroup = new THREE.Group();
    examGroup.position.set(2.2, 0, 0);

    const examTable = new THREE.Mesh(new THREE.BoxGeometry(4.2, 0.85, 2.2), MAT.metalSilver);
    examTable.position.y = 0.425;
    examTable.castShadow = true;
    examGroup.add(examTable);

    // Pelat Timbangan Digital Terintegrasi di Meja
    const builtInScale = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.04, 1.4), MAT.metalDark);
    builtInScale.position.set(-0.8, 0.87, 0);
    const scaleScreen = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.2, 0.04), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    scaleScreen.position.set(-0.8, 1.05, -0.9);
    examGroup.add(builtInScale, scaleScreen);

    // Lengan Penghisap Asap / Snorkel Fume Extractor Arm
    const snorkelBase = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.4, 12), MAT.metalDark);
    snorkelBase.position.set(1.6, 1.05, -0.85);
    const snorkelArm1 = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 1.1, 8), MAT.yellowSafety);
    snorkelArm1.position.set(1.4, 1.6, -0.6);
    snorkelArm1.rotation.z = 0.45;
    const snorkelHood = new THREE.Mesh(new THREE.ConeGeometry(0.3, 0.4, 12, 1, true), MAT.metalSilver);
    snorkelHood.position.set(0.8, 1.6, 0);
    snorkelHood.rotation.x = Math.PI;
    examGroup.add(snorkelBase, snorkelArm1, snorkelHood);

    // Kargo Suspect Sedang Dibongkar & Diinspeksi
    const suspectBox = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.7, 0.9), MAT.cardboardBoxSuspect);
    suspectBox.position.set(-0.8, 1.25, 0);
    suspectBox.castShadow = true;
    examGroup.add(suspectBox);
    q.add(examGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 6. KONSOL ANALISIS DETEKSI JEJAK BAHAN PELEDAK (ETD INSTRUMENT STATION)
    // ─────────────────────────────────────────────────────────────────────────
    const etdGroup = new THREE.Group();
    etdGroup.position.set(5.2, 0, -2.8);

    const etdDesk = new THREE.Mesh(new THREE.BoxGeometry(2.8, 0.85, 1.4), MAT.metalDark);
    etdDesk.position.y = 0.425;
    const etdTop = new THREE.Mesh(new THREE.BoxGeometry(2.85, 0.04, 1.45), MAT.metalSilver);
    etdTop.position.y = 0.87;

    // Mesin ETD Desktop Analyzer (Smiths IONSCAN)
    const etdUnit = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.55, 0.75), new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.25 }));
    etdUnit.position.set(-0.7, 1.165, 0.1);
    const etdDisplay = new THREE.Mesh(new THREE.PlaneGeometry(0.45, 0.3), new THREE.MeshBasicMaterial({ color: 0xEF4444 }));
    etdDisplay.position.set(-0.7, 1.25, 0.48);
    const slot = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.06, 0.02), MAT.metalDark);
    slot.position.set(-0.7, 1.0, 0.48);

    // Dual Monitor Operator Console
    const monFrameL = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.45, 0.04), MAT.metalDark);
    monFrameL.position.set(0.4, 1.22, 0);
    const monScrL = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.4), new THREE.MeshBasicMaterial({ color: 0x0284C7 }));
    monScrL.position.set(0.4, 1.22, 0.03);

    const monFrameR = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.45, 0.04), MAT.metalDark);
    monFrameR.position.set(1.1, 1.22, -0.05);
    monFrameR.rotation.y = -0.2;
    const monScrR = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.4), new THREE.MeshBasicMaterial({ color: 0x10B981 }));
    monScrR.position.set(1.1, 1.22, -0.02);
    monScrR.rotation.y = -0.2;

    const etdChair = new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.3, 0.55, 12), MAT.metalDark);
    etdChair.position.set(0.6, 0.28, 1.1);
    etdGroup.add(etdDesk, etdTop, etdUnit, etdDisplay, slot, monFrameL, monScrL, monFrameR, monScrR, etdChair);
    q.add(etdGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 7. TAMENG BAJA BERODA PELINDUNG LEDAKAN (MOBILE BALLISTIC BLAST SHIELD)
    // ─────────────────────────────────────────────────────────────────────────
    const shieldGroup = new THREE.Group();
    shieldGroup.position.set(0.2, 0, 1.8);
    shieldGroup.rotation.y = -0.25;

    const sPlate = new THREE.Mesh(new THREE.BoxGeometry(2.0, 2.2, 0.08), new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.8, roughness: 0.3 }));
    sPlate.position.y = 1.15;
    sPlate.castShadow = true;
    const sWindow = new THREE.Mesh(new THREE.BoxGeometry(0.8, 0.35, 0.1), MAT.wallGlass);
    sWindow.position.set(0, 1.6, 0);
    const sLegL = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.1, 0.8), MAT.metalDark);
    sLegL.position.set(-0.8, 0.08, 0);
    const sLegR = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.1, 0.8), MAT.metalDark);
    sLegR.position.set(0.8, 0.08, 0);
    const sHandle = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 1.2, 8), MAT.metalSilver);
    sHandle.rotation.z = Math.PI / 2;
    sHandle.position.set(0, 1.2, 0.2);
    shieldGroup.add(sPlate, sWindow, sLegL, sLegR, sHandle);
    q.add(shieldGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 8. TANGGAP DARURAT: PANCURAN DEKONTAMINASI, SPILL KIT & ALAT PEMADAM
    // ─────────────────────────────────────────────────────────────────────────
    // Pancuran Dekontaminasi & Pencuci Mata Darurat
    const showerGroup = new THREE.Group();
    showerGroup.position.set(7.2, 0, 3.5);
    const sPipe = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 2.6, 8), MAT.yellowSafety);
    sPipe.position.y = 1.3;
    const sShowerHead = new THREE.Mesh(new THREE.ConeGeometry(0.22, 0.15, 12, 1, true), MAT.metalSilver);
    sShowerHead.position.set(0, 2.5, 0.3);
    sShowerHead.rotation.x = Math.PI;
    const sEyewashBowl = new THREE.Mesh(new THREE.CylinderGeometry(0.25, 0.2, 0.18, 12), new THREE.MeshStandardMaterial({ color: 0x10B981 }));
    sEyewashBowl.position.set(0, 1.05, 0.25);
    showerGroup.add(sPipe, sShowerHead, sEyewashBowl);
    q.add(showerGroup);

    // Drum Kuning Penanganan Tumpahan Kimia (Chemical Spill Kit Drum)
    const spillDrum = new THREE.Mesh(new THREE.CylinderGeometry(0.35, 0.32, 0.95, 16), MAT.yellowSafety);
    spillDrum.position.set(7.0, 0.48, 1.6);
    spillDrum.castShadow = true;
    const drumLid = new THREE.Mesh(new THREE.CylinderGeometry(0.36, 0.36, 0.08, 16), MAT.metalDark);
    drumLid.position.set(7.0, 0.98, 1.6);
    q.add(spillDrum, drumLid);

    // Tabung Pemadam Api CO2 Merah
    const exting = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 0.65, 12), new THREE.MeshStandardMaterial({ color: 0xDC2626, metalness: 0.6 }));
    exting.position.set(7.5, 1.1, -1.0);
    const extingHose = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.4, 6), MAT.metalDark);
    extingHose.position.set(7.4, 1.2, -1.0);
    q.add(exting, extingHose);

    // ─────────────────────────────────────────────────────────────────────────
    // 9. DUA FIGUR PETUGAS AVSEC REALISTIS (INSPECTOR & FORENSIC SPECIALIST)
    // ─────────────────────────────────────────────────────────────────────────
    function createAvsecOfficer(ox, oz, rotY, role = 'inspector') {
        const off = new THREE.Group();
        off.position.set(ox, 0, oz);
        off.rotation.y = rotY;

        [-0.14, 0.14].forEach(bx => {
            const boot = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.14, 0.28), MAT.metalDark);
            boot.position.set(bx, 0.07, 0.04);
            off.add(boot);
        });

        const pants = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.9, 0.3), new THREE.MeshStandardMaterial({ color: 0x0D1C42 }));
        pants.position.y = 0.55;
        off.add(pants);

        const vestMat = (role === 'inspector') ? new THREE.MeshStandardMaterial({ color: 0xEA580C }) : new THREE.MeshStandardMaterial({ color: 0xFACC15 });
        const torso = new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.75, 0.38), vestMat);
        torso.position.y = 1.35;
        torso.castShadow = true;
        const stripe = new THREE.Mesh(new THREE.BoxGeometry(0.64, 0.1, 0.4), MAT.metalSilver);
        stripe.position.y = 1.35;
        off.add(torso, stripe);

        const head = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.34, 0.32), new THREE.MeshStandardMaterial({ color: 0xFDE047, roughness: 0.8 }));
        head.position.y = 1.9;
        const cap = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.12, 0.42), new THREE.MeshStandardMaterial({ color: 0x0D1C42 }));
        cap.position.set(0, 2.05, 0.04);
        off.add(head, cap);

        if (role === 'inspector') {
            const armR = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.5, 0.12), vestMat);
            armR.position.set(0.36, 1.25, 0.2);
            armR.rotation.x = Math.PI / 3;
            const wand = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.5, 8), new THREE.MeshBasicMaterial({ color: 0x0CA1AF }));
            wand.position.set(0.36, 1.45, 0.45);
            wand.rotation.x = Math.PI / 4;
            off.add(armR, wand);
        } else {
            const armL = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.45, 0.12), vestMat);
            armL.position.set(-0.35, 1.2, 0.25);
            armL.rotation.x = Math.PI / 4;
            const armR = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.45, 0.12), vestMat);
            armR.position.set(0.35, 1.2, 0.25);
            armR.rotation.x = Math.PI / 4;
            off.add(armL, armR);
        }
        return off;
    }

    // Petugas 1: AVSEC Inspector di Samping Meja Pemeriksaan
    q.add(createAvsecOfficer(2.2, 1.4, Math.PI, 'inspector'));

    // Petugas 2: Specialist Operator di Depan Konsol ETD
    q.add(createAvsecOfficer(5.8, -1.8, Math.PI / 2, 'specialist'));

    bindInteractive(examTable, 'quarantine');
    bindInteractive(doorLeaf, 'quarantine');
    bindInteractive(backW, 'quarantine');
    return q;
}
xrayGroup.add(createRealisticQuarantineRoom());

const qLabel = makeLabelSprite("LOKASI 3B", "RUANG KARANTINA & PENANGANAN LANJUTAN", "#EF4444");
qLabel.position.set(22, 7.5, -16.5);
xrayGroup.add(qLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 4. CENTRAL STORAGE & ULD BUILD-UP (WS 1 - 24)
// ─────────────────────────────────────────────────────────────────────────────
const storageGroup = new THREE.Group();
scene.add(storageGroup);

function createDetailedStorage() {
    const cs = new THREE.Group();
    cs.position.set(0, 0, 0); // Menggunakan koordinat dunia langsung agar 100% presisi dan lurus

    // ─────────────────────────────────────────────────────────────────────────
    // 1. LANTAI EPOKSI INDUSTRI & MARKA KESELAMATAN (INDUSTRIAL EPOXY & ZONING)
    // ─────────────────────────────────────────────────────────────────────────
    // Lantai Pad Gudang Central Storage (Epoksi Abu-abu Industri Halus)
    const pad = new THREE.Mesh(
        new THREE.PlaneGeometry(30, 22), 
        new THREE.MeshStandardMaterial({ color: 0xCBD5E1, roughness: 0.55, metalness: 0.12 })
    );
    pad.rotation.x = -Math.PI / 2;
    pad.position.set(0, 0.04, 6);
    pad.receiveShadow = true;
    cs.add(pad);

    // Garis Batas Perimeter Hazard Gudang Kuning Tebal
    const pPts = [
        new THREE.Vector3(-15, 0.06, -5),
        new THREE.Vector3(15, 0.06, -5),
        new THREE.Vector3(15, 0.06, 17),
        new THREE.Vector3(-15, 0.06, 17),
        new THREE.Vector3(-15, 0.06, -5)
    ];
    const pLine = new THREE.Line(new THREE.BufferGeometry().setFromPoints(pPts), new THREE.LineBasicMaterial({ color: 0xF59E0B }));
    cs.add(pLine);

    // Garis Zebra Hazard Kuning-Hitam di Tepi Batas Gudang
    const zebraMatY = new THREE.MeshBasicMaterial({ color: 0xF59E0B });
    const zebraMatB = new THREE.MeshBasicMaterial({ color: 0x1E293B });
    for (let zx = -14.5; zx < 14.5; zx += 1.2) {
        const isY = (Math.round((zx + 15) / 1.2) % 2 === 0);
        // Tepi Utara (Z = -4.9)
        const zN = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.22), isY ? zebraMatY : zebraMatB);
        zN.rotation.x = -Math.PI / 2;
        zN.position.set(zx + 0.3, 0.05, -4.85);
        // Tepi Selatan (Z = 16.9)
        const zS = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.22), isY ? zebraMatY : zebraMatB);
        zS.rotation.x = -Math.PI / 2;
        zS.position.set(zx + 0.3, 0.05, 16.85);
        cs.add(zN, zS);
    }

    // Jalur Hijau Pejalan Kaki (Pedestrian Safety Walkway) - Bebas dari Jalur Forklift
    const walkway = new THREE.Mesh(
        new THREE.PlaneGeometry(1.2, 18.0),
        new THREE.MeshStandardMaterial({ color: 0x059669, roughness: 0.65 })
    );
    walkway.rotation.x = -Math.PI / 2;
    walkway.position.set(-4.5, 0.045, 6.0);
    cs.add(walkway);

    // Garis Batas Putih Jalur Pejalan Kaki
    [-0.6, 0.6].forEach(wx => {
        const wLine = new THREE.Mesh(new THREE.PlaneGeometry(0.06, 18.0), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        wLine.rotation.x = -Math.PI / 2;
        wLine.position.set(-4.5 + wx, 0.05, 6.0);
        cs.add(wLine);
    });

    // Helper: Garis Kotak Staging Bay di Lantai
    function addBayMarking(bx, bz, bw, bd) {
        const bPts = [
            new THREE.Vector3(-bw/2, 0.05, -bd/2),
            new THREE.Vector3(bw/2, 0.05, -bd/2),
            new THREE.Vector3(bw/2, 0.05, bd/2),
            new THREE.Vector3(-bw/2, 0.05, bd/2),
            new THREE.Vector3(-bw/2, 0.05, -bd/2)
        ];
        const line = new THREE.Line(new THREE.BufferGeometry().setFromPoints(bPts), new THREE.LineBasicMaterial({ color: 0xF59E0B }));
        line.position.set(bx, 0, bz);
        cs.add(line);
    }

    addBayMarking(-10.6, 10.0, 5.2, 3.2); // Bay A1 (Barat)
    addBayMarking(-10.6, 14.5, 5.2, 3.2); // Bay A2 (Barat)
    addBayMarking(10.0, 2.0, 5.5, 3.2);   // Bay B1 (Timur Laut)
    addBayMarking(9.8, 13.5, 6.0, 4.0);   // Bay C1 (Staging ULD Kosong)

    // ─────────────────────────────────────────────────────────────────────────
    // 2. SISTEM RAK GUDANG BAJA BERTIANG TINGGI (HEAVY-DUTY PALLET RACKING)
    // ─────────────────────────────────────────────────────────────────────────
    const rackBlueMat = new THREE.MeshStandardMaterial({ color: 0x1E40AF, metalness: 0.6, roughness: 0.4 });
    const rackOrangeMat = new THREE.MeshStandardMaterial({ color: 0xEA580C, metalness: 0.5, roughness: 0.4 });
    const wireMeshMat = new THREE.MeshStandardMaterial({ color: 0x94A3B8, metalness: 0.7, roughness: 0.3, wireframe: true });

    function createPalletRack(rx, rz, bayCount, bayWidth, bayDepth, height, rotY = 0) {
        const rack = new THREE.Group();
        rack.position.set(rx, 0, rz);
        rack.rotation.y = rotY;

        const totalLength = bayCount * bayWidth;
        const postGeo = new THREE.BoxGeometry(0.1, height, 0.1);
        const braceGeo = new THREE.CylinderGeometry(0.02, 0.02, bayDepth, 6);
        braceGeo.rotateX(Math.PI / 2);

        // Tiang-tiang Vertikal (Upright Frames)
        for (let i = 0; i <= bayCount; i++) {
            const px = -totalLength / 2 + i * bayWidth;
            [-bayDepth / 2, bayDepth / 2].forEach(pz => {
                const post = new THREE.Mesh(postGeo, rackBlueMat);
                post.position.set(px, height / 2, pz);
                post.castShadow = true;
                rack.add(post);
            });
            for (let hy = 0.5; hy < height; hy += 1.2) {
                const br = new THREE.Mesh(braceGeo, rackBlueMat);
                br.position.set(px, hy, 0);
                rack.add(br);
            }
        }

        // Balok Horizontal Oranye (Load Beams) pada Tiap Tingkat
        const beamGeo = new THREE.BoxGeometry(totalLength, 0.12, 0.08);
        const beamLevels = [0.25, 1.6, 2.95];

        beamLevels.forEach((by, lvlIdx) => {
            [-bayDepth / 2, bayDepth / 2].forEach(bz => {
                const beam = new THREE.Mesh(beamGeo, rackOrangeMat);
                beam.position.set(0, by, bz);
                beam.castShadow = true;
                rack.add(beam);
            });

            // Wire Mesh Decking & Muatan Palet di Tiap Bay
            for (let b = 0; b < bayCount; b++) {
                const bx = -totalLength / 2 + (b + 0.5) * bayWidth;
                const meshDeck = new THREE.Mesh(new THREE.BoxGeometry(bayWidth - 0.15, 0.02, bayDepth - 0.1), wireMeshMat);
                meshDeck.position.set(bx, by + 0.06, 0);
                rack.add(meshDeck);

                // Muatan Palet & Kargo di rak
                const pal = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.14, 1.2), MAT.palletWood);
                pal.position.set(bx, by + 0.14, 0);
                rack.add(pal);

                const cargoType = (b + lvlIdx) % 3;
                if (cargoType === 0) {
                    // Drum Biru Kimia / Minyak Industri (2 drum)
                    [-0.35, 0.35].forEach(dx => {
                        const drum = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.28, 0.85, 12), MAT.truckCabBlue);
                        drum.position.set(bx + dx, by + 0.65, 0);
                        drum.castShadow = true;
                        rack.add(drum);
                    });
                } else if (cargoType === 1) {
                    // Kotak Karton Berlapis Plastik Wrapping (Shrink-wrap)
                    const wrapBox = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.9, 1.05), new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.35 }));
                    wrapBox.position.set(bx, by + 0.66, 0);
                    wrapBox.castShadow = true;
                    rack.add(wrapBox);
                } else {
                    // Tumpukan Box Karton Standar (4 box kecil rapi)
                    [-0.3, 0.3].forEach(cx => {
                        [-0.25, 0.25].forEach(cz => {
                            const cBox = new THREE.Mesh(new THREE.BoxGeometry(0.55, 0.55, 0.45), MAT.cardboardBox);
                            cBox.position.set(bx + cx, by + 0.48, cz);
                            cBox.castShadow = true;
                            rack.add(cBox);
                        });
                    });
                }
            }
        });

        return rack;
    }

    // 1. Rak Barat Utama (Heavy-duty 4 Bay, Panjang 9.6m, Tinggi 4.2m) di X = -13.0
    cs.add(createPalletRack(-13.0, 1.3, 4, 2.4, 1.4, 4.2, Math.PI / 2));

    // 2. Rak Barat Kedua (Parallel Aisle Rack: 3 Bay, Panjang 7.2m, Tinggi 4.2m) di X = -8.2 -> Membentuk Lorong Forklift!
    cs.add(createPalletRack(-8.2, 0.1, 3, 2.4, 1.4, 4.2, Math.PI / 2));

    // 3. Rak Timur Laut (3 Bay, Panjang 7.5m, Tinggi 4.2m) di Z = -3.2
    cs.add(createPalletRack(10.0, -3.2, 3, 2.5, 1.4, 4.2, 0));

    // Palet Staging di Lantai Bay A1 & Bay A2
    function addFloorPallet(px, pz, boxHeight = 2) {
        const fStack = new THREE.Group();
        fStack.position.set(px, 0, pz);
        const p = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.16, 1.4), MAT.palletWood);
        p.position.y = 0.08;
        fStack.add(p);
        for (let i = 0; i < boxHeight; i++) {
            const b = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.7, 1.2), MAT.cardboardBox);
            b.position.y = 0.16 + 0.35 + i * 0.72;
            b.castShadow = true;
            fStack.add(b);
        }
        return fStack;
    }
    cs.add(addFloorPallet(-11.5, 10.0, 2));
    cs.add(addFloorPallet(-9.5, 10.0, 1));
    cs.add(addFloorPallet(-11.5, 14.5, 2));
    cs.add(addFloorPallet(-9.5, 14.5, 3));
    cs.add(addFloorPallet(8.5, 2.0, 2));
    cs.add(addFloorPallet(11.5, 2.0, 2));

    // ─────────────────────────────────────────────────────────────────────────
    // STASIUN PERAKITAN ULD UTAMA (CENTRAL WORKSTATION TURNTABLE / CASTER DECK)
    // Berada tepat di persimpangan $X = 0, Z = 8$!
    // Menerima kargo dari Utara (Z = 5.8) dan mengalirkan kontainer ke Timur (Z = 8.0)
    // ─────────────────────────────────────────────────────────────────────────
    const bedGroup = new THREE.Group();
    bedGroup.position.set(0, 0, 8);

    // Meja Transfer Bola Omnidirectional Caster Bed (Ukuran 4.4m x 4.4m, Tinggi 0.32m)
    const bed = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.32, 4.4), MAT.conveyorRoller);
    bed.position.y = 0.16;
    bed.receiveShadow = true;
    bedGroup.add(bed);

    // Pelat Baja Permukaan Roda Caster
    const casterPlate = new THREE.Mesh(new THREE.BoxGeometry(4.2, 0.04, 4.2), MAT.metalSilver);
    casterPlate.position.y = 0.34;
    bedGroup.add(casterPlate);

    // Grid Caster Balls (Bola-bola transfer omnidirectional berputar)
    const ballGeo = new THREE.SphereGeometry(0.06, 8, 8);
    for (let bx = -1.8; bx <= 1.8; bx += 0.6) {
        for (let bz = -1.8; bz <= 1.8; bz += 0.6) {
            const ball = new THREE.Mesh(ballGeo, MAT.metalSilver);
            ball.position.set(bx, 0.38, bz);
            bedGroup.add(ball);
        }
    }

    // Lis Pengaman Pembatas Kuning (Yellow Safety Rim) dengan bukaan pas di Utara (masuk) dan Timur (keluar)
    // Sisi Barat (Utuh): X = -2.2
    const rimWest = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 4.4), MAT.yellowSafety);
    rimWest.position.set(-2.2, 0.44, 0);
    // Sisi Selatan (Utuh): Z = +2.2
    const rimSouth = new THREE.Mesh(new THREE.BoxGeometry(4.4, 0.25, 0.15), MAT.yellowSafety);
    rimSouth.position.set(0, 0.44, 2.2);
    // Sisi Utara (Terbuka di tengah untuk kargo masuk dari X = -1.3 s.d. +1.3)
    const rimNorthLeft = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.25, 0.15), MAT.yellowSafety);
    rimNorthLeft.position.set(-1.75, 0.44, -2.2);
    const rimNorthRight = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.25, 0.15), MAT.yellowSafety);
    rimNorthRight.position.set(1.75, 0.44, -2.2);
    // Sisi Timur (Terbuka di tengah untuk kargo keluar ke timbangan dari Z = -1.3 s.d. +1.3)
    const rimEastTop = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimEastTop.position.set(2.2, 0.44, -1.75);
    const rimEastBottom = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.25, 0.9), MAT.yellowSafety);
    rimEastBottom.position.set(2.2, 0.44, 1.75);

    bedGroup.add(rimWest, rimSouth, rimNorthLeft, rimNorthRight, rimEastTop, rimEastBottom);

    // Tiang Sudut Pelindung Bumper Tugas Berat (Corner Bumper Posts)
    [
        [-2.2, -2.2], // NW
        [-2.2, 2.2],  // SW
        [2.2, 2.2]    // SE
    ].forEach(([cx, cz]) => {
        const post = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 1.2, 12), MAT.yellowSafety);
        post.position.set(cx, 0.6, cz);
        bedGroup.add(post);
    });

    // Rangka Hoist Derek Pengangkat Kontainer ULD (Overhead Assembly Jib Crane)
    const craneMast = new THREE.Mesh(new THREE.BoxGeometry(0.3, 4.8, 0.3), MAT.metalDark);
    craneMast.position.set(-2.0, 2.4, 2.0);
    const craneBoom = new THREE.Mesh(new THREE.BoxGeometry(4.0, 0.3, 0.3), MAT.metalDark);
    craneBoom.position.set(0, 4.7, 2.0);
    const hoist = new THREE.Mesh(new THREE.BoxGeometry(0.6, 0.4, 0.4), new THREE.MeshStandardMaterial({ color: 0xF59E0B }));
    hoist.position.set(0, 4.4, 2.0);
    bedGroup.add(craneMast, craneBoom, hoist);

    cs.add(bedGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // REL PENGELUARAN KE TIMBANGAN (CENTERLANE OUT)
    // Tepat di $Z = 8.0$ kontinu dari tepi Meja ULD ($X = 2.2$) sampai bibir masuk Timbangan ($X = 32.5$)
    // Panjang 30.3m, 100% lurus, rata, simetris, dan bertemu persis di bibir timbangan tanpa tumpang tindih!
    // ─────────────────────────────────────────────────────────────────────────
    const outLaneLen = 30.3;
    const outLaneX = 2.2 + outLaneLen / 2; // = 17.35
    const centerLaneOut = new THREE.Mesh(new THREE.BoxGeometry(outLaneLen, 0.32, 2.6), MAT.conveyorRoller);
    centerLaneOut.position.set(outLaneX, 0.16, 8.0);
    centerLaneOut.receiveShadow = true;
    cs.add(centerLaneOut);

    // Kaki-kaki Penopang Baja Konveyor Rel Keluar
    const numOutLegs = Math.round(outLaneLen / 3.0);
    for (let i = 0; i <= numOutLegs; i++) {
        const lx = 2.4 + (i / numOutLegs) * (outLaneLen - 0.4);
        [-1.1, 1.1].forEach(oz => {
            const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.32, 8), MAT.metalDark);
            leg.position.set(lx, 0.16, 8.0 + oz);
            cs.add(leg);
        });
    }

    // Rel Pengaman Samping Sisi Utara (Z = 8 - 1.3 = 6.7) - Baja Gelap Industrial
    const outRailNorth = new THREE.Mesh(new THREE.BoxGeometry(outLaneLen, 0.22, 0.1), MAT.metalDark);
    outRailNorth.position.set(outLaneX, 0.38, 6.7);
    // Rel Pengaman Samping Sisi Selatan (Z = 8 + 1.3 = 9.3) - Baja Gelap Industrial
    const outRailSouth = new THREE.Mesh(new THREE.BoxGeometry(outLaneLen, 0.22, 0.1), MAT.metalDark);
    outRailSouth.position.set(outLaneX, 0.38, 9.3);
    cs.add(outRailNorth, outRailSouth);

    // Rel Pemandu Lengkung di Belokan Sudut Dalam (Inner Corner Guide Vane)
    // Mengarahkan palet belok mulus dari Selatan (+Z) ke Timur (+X)
    const curveRadius = 0.9;
    const curveGeo = new THREE.CylinderGeometry(curveRadius, curveRadius, 0.22, 16, 1, true, Math.PI, Math.PI / 2);
    const curveMesh = new THREE.Mesh(curveGeo, MAT.metalDark);
    curveMesh.position.set(1.3 + curveRadius, 0.38, 5.8 + curveRadius);
    cs.add(curveMesh);

    // ─────────────────────────────────────────────────────────────────────────
    // 3. ARMADA FORKLIFT & MATERIAL HANDLING EQUIPMENT (MHE)
    // ─────────────────────────────────────────────────────────────────────────
    // Forklift 1: Sedang beroperasi di lorong rak barat (mengambil palet di rak)
    cs.add(createDetailedForklift(-10.6, 1.8, Math.PI / 2, true));

    // Forklift 2: Sedang mengangkut kargo menuju meja perakitan ULD (Build-up)
    cs.add(createDetailedForklift(-6.0, 12.0, Math.PI / 4, true));

    // Forklift 3: Parkir rapi di stasiun pengisian daya / parking bay timur laut
    cs.add(createDetailedForklift(12.0, 1.8, -Math.PI / 2, false));

    // Helper: Dongkrak Palet Manual (Hand Pallet Jack Kuning Industri)
    function createHandPalletJack(jx, jz, rotY) {
        const pj = new THREE.Group();
        pj.position.set(jx, 0, jz);
        pj.rotation.y = rotY;

        // Garpu Kembar (Twin Forks)
        [-0.18, 0.18].forEach(fx => {
            const fork = new THREE.Mesh(new THREE.BoxGeometry(0.14, 0.06, 1.15), MAT.yellowSafety);
            fork.position.set(fx, 0.08, 0.45);
            fork.castShadow = true;
            pj.add(fork);
            // Roda Depan di Bawah Garpu
            const rRoll = new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.04, 0.08, 10), MAT.truckTire);
            rRoll.rotation.z = Math.PI / 2;
            rRoll.position.set(fx, 0.04, 0.9);
            pj.add(rRoll);
        });

        // Tabung Pompa Hidrolik & Badan Sasis
        const pump = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 0.36, 12), MAT.metalDark);
        pump.position.set(0, 0.24, -0.12);
        const chassisBox = new THREE.Mesh(new THREE.BoxGeometry(0.52, 0.22, 0.28), MAT.yellowSafety);
        chassisBox.position.set(0, 0.20, -0.05);
        pj.add(pump, chassisBox);

        // Gagang Pengarah / Tiller Kemudi Miring
        const handle = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.85, 8), MAT.metalDark);
        handle.position.set(0, 0.62, -0.32);
        handle.rotation.x = -0.45;
        const grip = new THREE.Mesh(new THREE.TorusGeometry(0.12, 0.02, 6, 12), MAT.yellowSafety);
        grip.position.set(0, 0.95, -0.48);
        grip.rotation.x = 1.1;
        pj.add(handle, grip);

        // Roda Kemudi Belakang
        [-0.14, 0.14].forEach(wx => {
            const sWheel = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 0.08, 12), MAT.truckTire);
            sWheel.rotation.z = Math.PI / 2;
            sWheel.position.set(wx, 0.09, -0.14);
            pj.add(sWheel);
        });

        return pj;
    }

    // Hand Pallet Jack 1: Dekat meja ULD build-up (siap memindahkan koli)
    cs.add(createHandPalletJack(-3.4, 7.5, Math.PI / 3));

    // Hand Pallet Jack 2: Di staging bay tenggara
    cs.add(createHandPalletJack(6.5, 12.0, -Math.PI / 2));

    // ─────────────────────────────────────────────────────────────────────────
    // 4. STAGING AREA KONTAINER ULD KOSONG (EMPTY AKE CONTAINERS & SLAVE PALLETS)
    // ─────────────────────────────────────────────────────────────────────────
    function createDetailedUldModel(ux, uz, rotY) {
        const uld = new THREE.Group();
        uld.position.set(ux, 0, uz);
        uld.rotation.y = rotY;

        // Bodi Utama Aluminium ULD AKE (Ukuran Standar: 1.56m x 1.53m x 1.6m)
        const bodyGeo = new THREE.BoxGeometry(1.56, 1.55, 1.53);
        const body = new THREE.Mesh(bodyGeo, MAT.uldAluminum);
        body.position.y = 0.82;
        body.castShadow = true;
        uld.add(body);

        // Pintu Tirai Kanvas Biru InJourney
        const door = new THREE.Mesh(new THREE.PlaneGeometry(1.4, 1.35), MAT.uldCanvasBlue);
        door.position.set(0, 0.82, 0.78);
        uld.add(door);

        // Label Kode IATA AKE pada Kontainer
        const iataStrip = new THREE.Mesh(new THREE.PlaneGeometry(1.2, 0.14), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        iataStrip.position.set(0, 1.4, 0.79);
        uld.add(iataStrip);

        // Pelat Landasan Bawah / Dudukan Palet Caster
        const basePlate = new THREE.Mesh(new THREE.BoxGeometry(1.65, 0.08, 1.6), MAT.metalDark);
        basePlate.position.y = 0.04;
        uld.add(basePlate);

        return uld;
    }

    // 2 Kontainer ULD AKE Kosong Siaga di Bay Tenggara (Z = 13.5, X = 8.2 & X = 11.2)
    cs.add(createDetailedUldModel(8.2, 13.5, 0));
    cs.add(createDetailedUldModel(11.2, 13.5, 0));

    // Tumpukan Dudukan Slave Pallet Aluminium Kosong (Slave Pallet Stacks)
    for (let sp = 0; sp < 3; sp++) {
        const slavePlt = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.06, 1.6), MAT.metalSilver);
        slavePlt.position.set(6.0, 0.04 + sp * 0.07, 14.5);
        cs.add(slavePlt);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. STASIUN KERJA OPERATOR CMS & AKSESORIS KESELAMATAN GUDANG
    // ─────────────────────────────────────────────────────────────────────────
    // Meja Operator CMS Build-Up (Posisi Strategis di Samping Meja Caster Bed: X = -3.2, Z = 4.0)
    const opStation = new THREE.Group();
    opStation.position.set(-3.2, 0, 4.0);
    opStation.rotation.y = Math.PI / 2;

    const opDesk = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.85, 0.75), MAT.metalDark);
    opDesk.position.y = 0.425;
    const opTop = new THREE.Mesh(new THREE.BoxGeometry(1.45, 0.04, 0.8), MAT.metalSilver);
    opTop.position.y = 0.87;
    const opMon = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.35, 0.04), MAT.metalDark);
    opMon.position.set(0, 1.15, 0.1);
    const opScr = new THREE.Mesh(new THREE.PlaneGeometry(0.46, 0.3), new THREE.MeshBasicMaterial({ color: 0x0CA1AF }));
    opScr.position.set(0, 1.15, 0.13);
    const opKb = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.02, 0.16), MAT.metalDark);
    opKb.position.set(0, 0.9, 0.25);
    opStation.add(opDesk, opTop, opMon, opScr, opKb);
    cs.add(opStation);

    // Tiang Bollard Keselamatan Bergaris Kuning-Hitam (Safety Guard Bollards)
    function createSafetyBollard(bx, bz) {
        const bg = new THREE.Group();
        bg.position.set(bx, 0, bz);
        const bBase = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.2, 0.08, 12), MAT.metalDark);
        bBase.position.y = 0.04;
        const bPost = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 1.05, 12), MAT.yellowSafety);
        bPost.position.y = 0.55;
        for (let ry = 0.3; ry <= 0.8; ry += 0.25) {
            const rRing = new THREE.Mesh(new THREE.CylinderGeometry(0.105, 0.105, 0.08, 12), MAT.metalDark);
            rRing.position.y = ry;
            bg.add(rRing);
        }
        bg.add(bBase, bPost);
        return bg;
    }

    [
        [-6.5, -4.5], // Ujung lorong rak barat
        [-6.5, 4.5],  // Ujung lorong rak barat
        [-3.6, 9.8],  // Pelindung sudut caster bed
        [-3.6, 6.2],  // Pelindung sudut caster bed
        [4.8, 6.5],   // Pelindung rel keluar
        [4.8, 9.5]    // Pelindung rel keluar
    ].forEach(([bx, bz]) => {
        cs.add(createSafetyBollard(bx, bz));
    });

    // Papan Rambu Zona Gantung (Overhead Zone Signboards)
    function createZoneSign(zx, zy, zz, textTitle, colorHex) {
        const sign = makeLabelSprite(textTitle, "LOGISTICS BUFFER", colorHex);
        sign.position.set(zx, zy, zz);
        sign.scale.set(3.8, 1.9, 1);
        return sign;
    }
    cs.add(createZoneSign(-10.5, 4.8, 1.3, "ZONE A: RACK STORAGE", "#3B82F6"));
    cs.add(createZoneSign(10.0, 4.8, -3.2, "ZONE B: BUFFER STAGING", "#F59E0B"));
    cs.add(createZoneSign(10.0, 4.8, 13.5, "ZONE C: ULD STAGING", "#10B981"));

    bindInteractive(pad, 'storage');
    bindInteractive(bed, 'storage');
    return cs;
}
storageGroup.add(createDetailedStorage());

const storageLabel = makeLabelSprite("LOKASI 4", "CENTRAL STORAGE & ULD BUILD-UP", "#10B981");
storageLabel.position.set(0, 9.0, 8);
storageGroup.add(storageLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 5. SMART ULD WEIGHING STATION (TIMBANGAN LANTAI 15 TON)
// ─────────────────────────────────────────────────────────────────────────────
// 5. SMART ULD WEIGHING STATION (TIMBANGAN LANTAI 15 TON DENGAN DETAIL REALISTIS)
// ─────────────────────────────────────────────────────────────────────────────
const scaleGroup = new THREE.Group();
scene.add(scaleGroup);

let scaleDisplayObj = null;
let scaleStatusRing = null;
let scaleStackLightGreen = null;
let scaleStackLightYellow = null;
let scaleChocks = [];

function createDetailedSmartScale() {
    const sc = new THREE.Group();
    sc.position.set(35, 0, 8); // Pusat timbangan di X = 35.0, Z = 8.0

    // 1. Pit Frame / Dudukan Baja Pondasi Timbangan (5.2m x 4.8m) - Hitam Pekat
    const pitBase = new THREE.Mesh(new THREE.BoxGeometry(5.2, 0.08, 4.8), new THREE.MeshStandardMaterial({ color: 0x09090B, roughness: 0.85 }));
    pitBase.position.y = 0.04;
    pitBase.receiveShadow = true;
    sc.add(pitBase);

    // Pondasi Perimeter Timbangan (Baja Gelap Presisi)
    const pitRim = new THREE.Mesh(new THREE.BoxGeometry(5.3, 0.09, 4.9), MAT.metalDark);
    pitRim.position.y = 0.035;
    sc.add(pitRim);

    // 2. 4 Unit Sensor Load Cell Tugas Berat di 4 Sudut Pondasi (Baja Gelap)
    const loadCellMat = new THREE.MeshStandardMaterial({ color: 0x27272A, metalness: 0.7, roughness: 0.35 });
    [
        [-2.2, -1.9], [2.2, -1.9],
        [-2.2, 1.9],  [2.2, 1.9]
    ].forEach(([cx, cz]) => {
        const cellBody = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.18, 16), loadCellMat);
        cellBody.position.set(cx, 0.12, cz);
        const cellFlange = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.04, 0.35), new THREE.MeshStandardMaterial({ color: 0x18181B }));
        cellFlange.position.set(cx, 0.04, cz);
        sc.add(cellBody, cellFlange);
    });

    // 3. Meja Timbang Utama (Floating Weighbridge Deck) - Warna Hitam Elegan
    // Dimensi: Panjang X = 5.0m (X = -2.5 s.d. +2.5 -> Dunia: X = 32.5 s.d. 37.5), Lebar Z = 4.4m
    // Ketinggian permukaan atas deck tepat di Y = 0.31m
    const deck = new THREE.Mesh(new THREE.BoxGeometry(5.0, 0.24, 4.4), new THREE.MeshStandardMaterial({
        color: 0x111827,
        metalness: 0.5,
        roughness: 0.4
    }));
    deck.position.y = 0.19;
    deck.castShadow = true;
    deck.receiveShadow = true;
    sc.add(deck);

    // Pelat Permukaan Meja Timbang Hitam (Industrial Satin Black Plate)
    const topPlate = new THREE.Mesh(new THREE.BoxGeometry(4.9, 0.02, 4.3), new THREE.MeshStandardMaterial({
        color: 0x0A0F1D,
        metalness: 0.4,
        roughness: 0.4
    }));
    topPlate.position.y = 0.315;
    sc.add(topPlate);

    // 4. Roller Grid: 11 Rol Baja Hitam (Black Carbon-Coated Steel Rollers)
    // Berwarna hitam pekat dengan kilau logam halus
    const rollerMat = new THREE.MeshStandardMaterial({
        color: 0x181F2E,
        metalness: 0.85,
        roughness: 0.25
    });
    for (let rx = -2.0; rx <= 2.0; rx += 0.4) {
        const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 4.1, 16), rollerMat);
        roller.rotateX(Math.PI / 2);
        roller.position.set(rx, 0.33, 0);
        sc.add(roller);
    }

    // 5. Pagar Pengaman Samping Sisi Utara & Selatan (Baja Gelap Industrial)
    // Membatasi kontainer agar tidak keluar dari jalur timbangan
    [-2.2, 2.2].forEach(rz => {
        const curb = new THREE.Mesh(new THREE.BoxGeometry(5.0, 0.22, 0.14), MAT.metalDark);
        curb.position.set(0, 0.40, rz);
        sc.add(curb);
    });

    // 6. Penahan / Wheel Chocks Pneumatik di Ujung Keluar
    scaleChocks = [];
    [-1.2, 1.2].forEach(cz => {
        const chock = new THREE.Mesh(new THREE.BoxGeometry(0.25, 0.15, 0.5), MAT.metalDark);
        chock.position.set(2.35, 0.38, cz);
        sc.add(chock);
        scaleChocks.push(chock);
    });

    // 7. Marka Crosshair Target Titik Pusat Berat (Putih Presisi)
    const crossX = new THREE.Mesh(new THREE.PlaneGeometry(3.6, 0.08), new THREE.MeshBasicMaterial({ color: 0xE2E8F0 }));
    crossX.rotation.x = -Math.PI / 2;
    crossX.position.set(0, 0.335, 0);
    const crossZ = new THREE.Mesh(new THREE.PlaneGeometry(0.08, 3.2), new THREE.MeshBasicMaterial({ color: 0xE2E8F0 }));
    crossZ.rotation.x = -Math.PI / 2;
    crossZ.position.set(0, 0.335, 0);
    sc.add(crossX, crossZ);

    // 8. Menara Display Digital & Kios Operator Smart Scale
    // Ditempatkan di sisi Utara (Z = -2.8) menghadap ke arah pandang kamera
    const kioskGroup = new THREE.Group();
    kioskGroup.position.set(0, 0, -2.8);

    // Tiang Stanchion Tegak
    const tower = new THREE.Mesh(new THREE.BoxGeometry(0.35, 3.2, 0.35), MAT.metalDark);
    tower.position.y = 1.6;
    kioskGroup.add(tower);

    // Kaki Base Plate Tiang
    const towerBase = new THREE.Mesh(new THREE.BoxGeometry(0.8, 0.08, 0.8), MAT.metalDark);
    towerBase.position.y = 0.04;
    kioskGroup.add(towerBase);

    // Housing Layar Digital
    const screenBox = new THREE.Mesh(new THREE.BoxGeometry(1.9, 1.15, 0.22), MAT.metalDark);
    screenBox.position.set(0, 3.1, 0.1);
    screenBox.rotation.x = 0.12;
    kioskGroup.add(screenBox);

    // Kanvas Tekstur LED High-Resolution (512x256)
    const scaleCanvas = document.createElement('canvas');
    scaleCanvas.width = 512;
    scaleCanvas.height = 256;
    const sCtx = scaleCanvas.getContext('2d');

    const sTex = new THREE.CanvasTexture(scaleCanvas);
    const ledDisp = new THREE.Mesh(new THREE.PlaneGeometry(1.8, 1.05), new THREE.MeshBasicMaterial({ map: sTex }));
    ledDisp.position.set(0, 3.1, 0.22);
    ledDisp.rotation.x = 0.12;
    kioskGroup.add(ledDisp);
    scaleDisplayObj = { canvas: scaleCanvas, ctx: sCtx, texture: sTex, mesh: ledDisp };

    // Industrial 3-Tier Stack Light (Andon Tower) di Atas Layar
    const stackPole = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.5), MAT.metalSilver);
    stackPole.position.set(0, 3.85, 0.1);
    const redLight = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.12, 12), new THREE.MeshBasicMaterial({ color: 0x450A0A }));
    redLight.position.set(0, 4.18, 0.1);
    scaleStackLightYellow = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.12, 12), new THREE.MeshBasicMaterial({ color: 0x78350F }));
    scaleStackLightYellow.position.set(0, 4.04, 0.1);
    scaleStackLightGreen = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 0.12, 12), new THREE.MeshBasicMaterial({ color: 0x052E16 }));
    scaleStackLightGreen.position.set(0, 3.90, 0.1);
    kioskGroup.add(stackPole, redLight, scaleStackLightYellow, scaleStackLightGreen);

    sc.add(kioskGroup);

    // 9. Garis Cahaya Status Lantai (Smart LED Floor Zone)
    const glowPts = [
        new THREE.Vector3(-2.6, 0.06, -2.4),
        new THREE.Vector3(2.6, 0.06, -2.4),
        new THREE.Vector3(2.6, 0.06, 2.4),
        new THREE.Vector3(-2.6, 0.06, 2.4),
        new THREE.Vector3(-2.6, 0.06, -2.4)
    ];
    const glowGeo = new THREE.BufferGeometry().setFromPoints(glowPts);
    const glowMat = new THREE.LineBasicMaterial({ color: 0xA855F7, linewidth: 2 });
    scaleStatusRing = new THREE.Line(glowGeo, glowMat);
    sc.add(scaleStatusRing);

    bindInteractive(deck, 'scale');
    bindInteractive(tower, 'scale');
    return sc;
}
scaleGroup.add(createDetailedSmartScale());

function updateScaleScreen(weightKg = 0, status = 'READY', sub = '0.00 kg') {
    if (!scaleDisplayObj) return;
    const { canvas, ctx, texture } = scaleDisplayObj;
    ctx.clearRect(0, 0, 512, 256);

    if (status === 'PASS') {
        const grad = ctx.createLinearGradient(0, 0, 0, 256);
        grad.addColorStop(0, '#064E3B');
        grad.addColorStop(1, '#022C22');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, 512, 256);

        ctx.fillStyle = '#6EE7B7';
        ctx.font = 'bold 20px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        ctx.fillText('✈ SMART ULD WEIGHING PLATFORM (OIML R76)', 24, 38);

        ctx.strokeStyle = '#059669';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(24, 52);
        ctx.lineTo(488, 52);
        ctx.stroke();

        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 54px monospace';
        ctx.fillText('1,580.00 kg', 24, 118);

        ctx.fillStyle = '#10B981';
        ctx.beginPath();
        ctx.roundRect(24, 142, 260, 44, 8);
        ctx.fill();
        ctx.fillStyle = '#064E3B';
        ctx.font = 'bold 24px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        ctx.fillText('✔ STATUS: PASS (OK)', 38, 172);

        ctx.fillStyle = '#A7F3D0';
        ctx.font = 'bold 18px monospace';
        ctx.fillText('TARE : 120.00 kg', 300, 160);
        ctx.fillText('NET  : 1,460.00 kg', 300, 182);

        ctx.fillStyle = '#6EE7B7';
        ctx.font = '16px monospace';
        ctx.fillText('DEV: +0.06% | TOLERANSI e-AWB SESUAI | AIRSIDE GRANTED', 24, 226);

        if (scaleStatusRing) scaleStatusRing.material.color.setHex(0x10B981);
        if (scaleStackLightGreen) scaleStackLightGreen.material.color.setHex(0x22C55E);
        if (scaleStackLightYellow) scaleStackLightYellow.material.color.setHex(0x78350F);
        scaleChocks.forEach(c => c.position.y = 0.26);
    } else {
        const grad = ctx.createLinearGradient(0, 0, 0, 256);
        grad.addColorStop(0, '#0F172A');
        grad.addColorStop(1, '#020617');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, 512, 256);

        ctx.fillStyle = '#94A3B8';
        ctx.font = 'bold 20px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        ctx.fillText('✈ SMART ULD WEIGHING PLATFORM (OIML R76)', 24, 38);

        ctx.strokeStyle = '#334155';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(24, 52);
        ctx.lineTo(488, 52);
        ctx.stroke();

        ctx.fillStyle = '#BAE9F4';
        ctx.font = 'bold 54px monospace';
        ctx.fillText('0.00 kg', 24, 118);

        ctx.fillStyle = '#A1D0F7';
        ctx.beginPath();
        ctx.roundRect(24, 142, 240, 44, 8);
        ctx.fill();
        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 24px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        ctx.fillText('● SYSTEM READY', 42, 172);

        ctx.fillStyle = '#94A3B8';
        ctx.font = '18px monospace';
        ctx.fillText('CAPACITY: 15,000 kg', 285, 160);
        ctx.fillText('CALIBRATED: OIML R76', 285, 182);

        ctx.fillStyle = '#64748B';
        ctx.font = '16px monospace';
        ctx.fillText('MENUNGGU KONTAINER ULD AKE DARI CENTRAL STORAGE...', 24, 226);

        if (scaleStatusRing) scaleStatusRing.material.color.setHex(0xA855F7);
        if (scaleStackLightGreen) scaleStackLightGreen.material.color.setHex(0x052E16);
        if (scaleStackLightYellow) scaleStackLightYellow.material.color.setHex(0xF59E0B);
        scaleChocks.forEach(c => c.position.y = 0.38);
    }
    texture.needsUpdate = true;
}

const scaleLabel = makeLabelSprite("LOKASI 5", "SMART ULD WEIGHING SCALE (15T)", "#A855F7");
scaleLabel.position.set(35, 8.0, 8);
scaleGroup.add(scaleLabel);

// ─────────────────────────────────────────────────────────────────────────────
// 6. AIRSIDE APRON: CARGO HIGH-LOADER & PESAWAT KARGO
// ─────────────────────────────────────────────────────────────────────────────
const airsideGroup = new THREE.Group();
scene.add(airsideGroup);

let hlElevatorGroup = null;
let hlScissorArm1 = null;
let hlScissorArm2 = null;
let planeCargoDoorHatch = null;
let planeCargoDoorTargetAngle = -Math.PI * 0.42;

function openPlaneCargoDoor() {
    planeCargoDoorTargetAngle = -Math.PI * 0.42;
    if (planeCargoDoorHatch) {
        planeCargoDoorHatch.rotation.z = -Math.PI * 0.42;
    }
}
function closePlaneCargoDoor() {
    planeCargoDoorTargetAngle = 0;
    if (planeCargoDoorHatch) {
        planeCargoDoorHatch.rotation.z = 0;
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// MODEL KONTAINER PESAWAT IATA AKE (LD3) ASLI DENGAN KONTUR BEVEL 45° AEROSPACE
// ─────────────────────────────────────────────────────────────────────────────
function createAuthenticAkeUld(cfg = {}) {
    const {
        code = 'AKE 14922 GA',
        flight = 'GA-882',
        dest = 'AMS',
        tare = '78 KG',
        maxGross = '1588 KG'
    } = cfg;
    const uld = new THREE.Group();

    // 1. KONTUR KHAS ULD AKE / LD3 (Chamfer 45 Derajat di Sisi Bawah Kanan)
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

    // 2. PALLET BASE TRAY & CORNER CASTINGS (ALUMINUM BASE DENGAN KUNCI SUDUT IATA)
    const baseTray = new THREE.Mesh(new THREE.BoxGeometry(1.58, 0.08, 1.54), MAT.metalSilver);
    baseTray.position.set(-0.20, 0.04, 0);
    uld.add(baseTray);

    // 4 Corner Castings (Kunci Restraint Kontainer di Palka Pesawat)
    [[-0.95, -0.74], [0.55, -0.74], [-0.95, 0.74], [0.55, 0.74]].forEach(([cx, cz]) => {
        const cCast = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.12, 0.12), MAT.metalDark);
        cCast.position.set(cx, 0.06, cz);
        uld.add(cCast);
    });

    // 3. TIRAI KANVAS BIRU TAHAN CUACA DENGAN TENSION STRAPS & BUCKLES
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

    // 4. DEKAL STENSIL RESMI IATA DI DINDING SAMPING ALUMINUM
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

    // Hazard warning symbol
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

    return uld;
}

// Kontainer Statis untuk Interior Palka Pesawat
function createRealisticAkeUld() {
    return createAuthenticAkeUld({ code: 'AKE 09144 GA', flight: 'GA-882', dest: 'AMS' });
}

// ─────────────────────────────────────────────────────────────────────────────
// CARGO HIGH-LOADER DUAL-PLATFORM PROFESIONAL (TREPEL / FMC COMMANDER STYLE)
// Terdiri dari: Sasis Roda Berat, Outrigger Stabilizer, Scissor Lift Hidrolik Dinamis,
// Platform Elevator Pengangkut, Jembatan Depan Mulus ke Palka Pesawat (Zero-Gap), & Kabin Operator
// ─────────────────────────────────────────────────────────────────────────────
// ─────────────────────────────────────────────────────────────────────────────
// CARGO HIGH-LOADER DUAL-PLATFORM PROFESIONAL (TREPEL / FMC COMMANDER STYLE)
// Terdiri dari: Sasis Roda Berat, Outrigger Stabilizer, Scissor Lift Hidrolik Kinematika Presisi,
// Platform Elevator Pengangkut, Jembatan Depan Mulus ke Palka Pesawat (Zero-Gap), & Bebas Kotak Penghalang
// ─────────────────────────────────────────────────────────────────────────────
function createDetailedHighLoader() {
    const hl = new THREE.Group();
    // Berada di apron airside (Pusat X = 53, Z = 8)
    hl.position.set(53, 0, 8);

    // ─────────────────────────────────────────────────────────────────────────
    // 1. SASIS UTAMA & RUNNING GEAR (HEAVY INDUSTRIAL LOW-PROFILE CHASSIS)
    // ─────────────────────────────────────────────────────────────────────────
    // Sasis Utama Baja Gelap Industri (Dark Graphite Steel Chassis)
    const chas = new THREE.Mesh(
        new THREE.BoxGeometry(9.4, 0.45, 3.6),
        new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.6, metalness: 0.4 })
    );
    chas.position.set(1.4, 0.45, 0);
    chas.castShadow = true;
    hl.add(chas);

    // Skirting Keselamatan Kuning dengan Garis Hazard di Sekeliling Sasis Bawah
    const skirtL = new THREE.Mesh(new THREE.BoxGeometry(9.4, 0.22, 0.08), MAT.yellowSafety);
    skirtL.position.set(1.4, 0.22, -1.82);
    const skirtR = new THREE.Mesh(new THREE.BoxGeometry(9.4, 0.22, 0.08), MAT.yellowSafety);
    skirtR.position.set(1.4, 0.22, 1.82);
    hl.add(skirtL, skirtR);

    // 4 Roda Karet Berat GSE dengan Velg Baut Baja
    const wGeo = new THREE.CylinderGeometry(0.55, 0.55, 0.42, 24);
    wGeo.rotateZ(Math.PI / 2);
    const rimGeo = new THREE.CylinderGeometry(0.35, 0.35, 0.44, 16);
    rimGeo.rotateZ(Math.PI / 2);

    [[-2.2, -1.88], [4.4, -1.88], [-2.2, 1.88], [4.4, 1.88]].forEach(([wx, wz]) => {
        const tire = new THREE.Mesh(wGeo, MAT.truckTire);
        tire.position.set(wx, 0.55, wz);
        const rim = new THREE.Mesh(rimGeo, MAT.metalSilver);
        rim.position.set(wx, 0.55, wz);
        hl.add(tire, rim);
    });

    // 4 Dongkrak Hidrolik Outrigger Penyeimbang (Stabilizer Jacks Menapak di Aspal Apron)
    [[-2.8, -1.88], [5.5, -1.88], [-2.8, 1.88], [5.5, 1.88]].forEach(([jx, jz]) => {
        const jackCyl = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.65, 12), MAT.metalDark);
        jackCyl.position.set(jx, 0.55, jz);
        const jackRod = new THREE.Mesh(new THREE.CylinderGeometry(0.065, 0.065, 0.35, 12), MAT.metalSilver);
        jackRod.position.set(jx, 0.20, jz);
        const footPad = new THREE.Mesh(new THREE.CylinderGeometry(0.25, 0.25, 0.06, 16), MAT.metalDark);
        footPad.position.set(jx, 0.03, jz);
        hl.add(jackCyl, jackRod, footPad);
    });

    // Rel Pandu Baja Dasar untuk Sepatu Scissor Meluncur (Lower Scissor Guide Channels)
    [-1.45, 1.45].forEach(gz => {
        const guideTrack = new THREE.Mesh(new THREE.BoxGeometry(5.4, 0.10, 0.16), MAT.metalDark);
        guideTrack.position.set(0, 0.70, gz);
        hl.add(guideTrack);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 2. JEMBATAN DEPAN DOCKING KONTINU (FRONT BRIDGE PLATFORM - ZERO-GAP TO 777F)
    // ─────────────────────────────────────────────────────────────────────────
    // Membentang mulus dari X = 3.0 (World 56.0) sampai X = 7.88 (World 60.88)
    const bridgeGroup = new THREE.Group();
    bridgeGroup.position.set(5.44, 3.85, 0); // Center X = 5.44 (World 58.44), Y = 3.85

    // Rangka Dek Baja Jembatan Depan (Bridge Steel Deck Frame)
    const bridgeDeck = new THREE.Mesh(new THREE.BoxGeometry(4.88, 0.28, 3.4), MAT.conveyorRoller);
    bridgeDeck.position.set(0, -0.14, 0);
    bridgeGroup.add(bridgeDeck);

    // 18 Rol Baja Melintang di Sepanjang Jembatan
    for (let rx = -2.2; rx <= 2.2; rx += 0.28) {
        const roller = new THREE.Mesh(new THREE.CylinderGeometry(0.038, 0.038, 3.2, 12), MAT.metalSilver);
        roller.rotateX(Math.PI / 2);
        roller.position.set(rx, 0.01, 0);
        bridgeGroup.add(roller);
    }

    // Bantalan Karet Pelindung Lambung Pesawat (Soft Rubber Fuselage Docking Bumper)
    const dockBumper = new THREE.Mesh(
        new THREE.BoxGeometry(0.08, 0.32, 3.42),
        new THREE.MeshStandardMaterial({ color: 0x0F172A, roughness: 0.9 })
    );
    dockBumper.position.set(2.44, -0.12, 0);
    bridgeGroup.add(dockBumper);

    // Pagar Pengaman Tubular Baja Kuning di Sisi Jembatan (Bebas Halangan - Tanpa Kotak Kuning!)
    [-1.72, 1.72].forEach(bz => {
        const bRailTop = new THREE.Mesh(new THREE.BoxGeometry(4.85, 0.05, 0.05), MAT.yellowSafety);
        bRailTop.position.set(0, 0.85, bz);
        const bRailMid = new THREE.Mesh(new THREE.BoxGeometry(4.85, 0.04, 0.04), MAT.yellowSafety);
        bRailMid.position.set(0, 0.45, bz);
        const bToe = new THREE.Mesh(new THREE.BoxGeometry(4.85, 0.15, 0.03), MAT.yellowSafety);
        bToe.position.set(0, 0.05, bz);
        bridgeGroup.add(bRailTop, bRailMid, bToe);

        // 4 Tiang Penegak Pagar
        [-2.3, -0.8, 0.8, 2.3].forEach(px => {
            const bPost = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.95, 0.06), MAT.yellowSafety);
            bPost.position.set(px, 0.43, bz);
            bridgeGroup.add(bPost);
        });
    });

    // Panel Kontrol Operasi Ramping (Slim Low-Profile Operator Pedestal - Integrated to Rail)
    const ctrlPedestal = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.95, 0.16), MAT.metalDark);
    ctrlPedestal.position.set(1.4, 0.45, -1.68);
    const ctrlScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.18, 0.12), new THREE.MeshBasicMaterial({ color: 0x0CA1AF }));
    ctrlScreen.position.set(1.4, 0.78, -1.59);
    const eStopBtn = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.04, 12), new THREE.MeshStandardMaterial({ color: 0xDC2626 }));
    eStopBtn.position.set(1.4, 0.94, -1.68);
    bridgeGroup.add(ctrlPedestal, ctrlScreen, eStopBtn);

    // Rangka Penopang Kolom Baja Kokoh Jembatan (Heavy Steel Gantry Columns - 4 Tiang Kokoh)
    [-1.55, 1.55].forEach(cz => {
        const col1 = new THREE.Mesh(new THREE.BoxGeometry(0.32, 3.1, 0.32), MAT.metalDark);
        col1.position.set(3.6, 2.05, cz);
        const col2 = new THREE.Mesh(new THREE.BoxGeometry(0.32, 3.1, 0.32), MAT.metalDark);
        col2.position.set(7.0, 2.05, cz);

        // Balok Pengikat Horizontal (Tie Beam)
        const tieTop = new THREE.Mesh(new THREE.BoxGeometry(3.6, 0.20, 0.20), MAT.metalDark);
        tieTop.position.set(5.3, 3.5, cz);
        const tieMid = new THREE.Mesh(new THREE.BoxGeometry(3.6, 0.16, 0.16), MAT.metalDark);
        tieMid.position.set(5.3, 2.0, cz);

        // Penguat Diagonal (K-Truss Brace)
        const diag1 = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.12, 0.12), MAT.metalDark);
        diag1.position.set(4.5, 1.4, cz);
        diag1.rotation.z = 0.58;
        const diag2 = new THREE.Mesh(new THREE.BoxGeometry(2.4, 0.12, 0.12), MAT.metalDark);
        diag2.position.set(6.1, 1.4, cz);
        diag2.rotation.z = -0.58;

        hl.add(col1, col2, tieTop, tieMid, diag1, diag2);
    });

    hl.add(bridgeGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 3. PLATFORM ELEVATOR PENGANGKUT DINAMIS (DYNAMIC MAIN ELEVATOR PLATFORM)
    // ─────────────────────────────────────────────────────────────────────────
    // Membentang X = -3.0 (World 50.0) sampai X = +3.0 (World 56.0), panjang 6.0m
    // Bergerak vertikal dari Y = 0.55m (sejajar konveyor gerbang) ke Y = 3.85m (sejajar jembatan)
    hlElevatorGroup = new THREE.Group();
    hlElevatorGroup.position.set(0, 0.55, 0);

    // Lantai Roller Bed Elevator dengan Skirt Pengaman
    const elevBed = new THREE.Mesh(new THREE.BoxGeometry(6.0, 0.32, 3.4), MAT.conveyorRoller);
    elevBed.position.set(0, 0, 0);
    elevBed.castShadow = true;
    hlElevatorGroup.add(elevBed);

    // 22 Rol Transversal Stainless Steel di Lantai Elevator
    for (let ex = -2.8; ex <= 2.8; ex += 0.28) {
        const eRoll = new THREE.Mesh(new THREE.CylinderGeometry(0.038, 0.038, 3.2, 12), MAT.metalSilver);
        eRoll.rotateX(Math.PI / 2);
        eRoll.position.set(ex, 0.165, 0);
        hlElevatorGroup.add(eRoll);
    }

    // Pagar Pengaman Tubular Kuning di Sisi Elevator
    [-1.72, 1.72].forEach(ez => {
        const eRailTop = new THREE.Mesh(new THREE.BoxGeometry(5.95, 0.05, 0.05), MAT.yellowSafety);
        eRailTop.position.set(0, 0.90, ez);
        const eRailMid = new THREE.Mesh(new THREE.BoxGeometry(5.95, 0.04, 0.04), MAT.yellowSafety);
        eRailMid.position.set(0, 0.50, ez);
        const eToe = new THREE.Mesh(new THREE.BoxGeometry(5.95, 0.15, 0.03), MAT.yellowSafety);
        eToe.position.set(0, 0.20, ez);
        hlElevatorGroup.add(eRailTop, eRailMid, eToe);

        [-2.8, -1.0, 1.0, 2.8].forEach(px => {
            const ePost = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.85, 0.06), MAT.yellowSafety);
            ePost.position.set(px, 0.55, ez);
            hlElevatorGroup.add(ePost);
        });
    });

    // 4 Lampu Strobe Amber di 4 Sudut Platform Elevator (Berkedip Dinamis Saat Elevasi)
    window._hlStrobeMeshes = [];
    [[-2.95, -1.72], [2.95, -1.72], [-2.95, 1.72], [2.95, 1.72]].forEach(([sx, sz]) => {
        const strobe = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 0.08, 8), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
        strobe.position.set(sx, 0.22, sz);
        hlElevatorGroup.add(strobe);
        window._hlStrobeMeshes.push(strobe);
    });

    hl.add(hlElevatorGroup);

    // ─────────────────────────────────────────────────────────────────────────
    // 4. MEKANISME SCISSOR-LIFT & HIDROLIK PRESISI KONTROL KINEMATIKA ASLI
    // Tidak ada batang menonjol di langit atau tembus lantai!
    // Lengan gunting selalu tepat diapit antara sasis bawah dan platform elevator!
    // ─────────────────────────────────────────────────────────────────────────
    const scissorGroup = new THREE.Group();
    hl.add(scissorGroup);

    // Panjang geometris tiap batang gunting L = 4.8m
    const SCISSOR_L = 4.8;
    const scissorPairs = [];

    [-1.45, 1.45].forEach(sz => {
        // Lengan A (Miring ke Kanan)
        const armGeo = new THREE.BoxGeometry(SCISSOR_L, 0.20, 0.09);
        const armA = new THREE.Mesh(armGeo, MAT.metalSilver);
        armA.castShadow = true;

        // Lengan B (Miring ke Kiri)
        const armB = new THREE.Mesh(armGeo, MAT.metalSilver);
        armB.castShadow = true;

        // Pin Poros Tengah (Bronze Pivot Bushing)
        const pin = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.22, 16), MAT.metalDark);
        pin.rotateX(Math.PI / 2);

        // Silinder Hidrolik Pengangkat (Chrome Lift Ram)
        const cylBarrel = new THREE.Mesh(new THREE.CylinderGeometry(0.11, 0.11, 2.0, 14), MAT.metalDark);
        const cylPiston = new THREE.Mesh(new THREE.CylinderGeometry(0.065, 0.065, 1.8, 14), MAT.metalSilver);

        scissorGroup.add(armA, armB, pin, cylBarrel, cylPiston);
        scissorPairs.push({ armA, armB, pin, cylBarrel, cylPiston, sz });
    });

    // Pipa Torsi Melintang Penghubung Gunting Kiri & Kanan (Cross Torsion Torque Tube)
    const crossTube = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 2.95, 16), MAT.metalDark);
    crossTube.rotateX(Math.PI / 2);
    scissorGroup.add(crossTube);

    // Update Kinematika Scissor yang Akurat Setiap Frame
    window._updateHighLoaderScissors = function(elevY) {
        // Ketinggian sasis dasar Y = 0.55m, ketinggian platform elevator = elevY
        const yBase = 0.55;
        const yPlat = Math.max(yBase + 0.08, elevY);
        const H = yPlat - yBase; // Rentang elevasi sesaat (0.08m sampai 3.30m)
        const yMid = yBase + H * 0.5; // Titik tengah selalu tepat di separuh tinggi!

        // Sudut matematis presisi: sin(theta) = H / L
        const sinTheta = THREE.MathUtils.clamp(H / SCISSOR_L, 0.015, 0.75);
        const theta = Math.asin(sinTheta);

        scissorPairs.forEach(({ armA, armB, pin, cylBarrel, cylPiston, sz }) => {
            // Posisi pusat lengan selalu di (0, yMid, sz)
            // Ujung atas selalu tepat menyentuh yPlat!
            // Ujung bawah selalu tepat menyentuh yBase!
            armA.position.set(0, yMid, sz);
            armA.rotation.z = theta;

            armB.position.set(0, yMid, sz);
            armB.rotation.z = -theta;

            pin.position.set(0, yMid, sz);

            // Silinder Hidrolik Mengangkat dari Dudukan Sasis (-1.8, yBase) ke Poros Tengah (0, yMid)
            const dx = 1.8;
            const dy = yMid - yBase;
            const ramDist = Math.sqrt(dx * dx + dy * dy);
            const ramAngle = Math.atan2(dy, dx);

            cylBarrel.position.set(-1.8 + dx * 0.35, yBase + dy * 0.35, sz * 0.75);
            cylBarrel.rotation.z = ramAngle - Math.PI / 2;

            cylPiston.position.set(-1.8 + dx * 0.72, yBase + dy * 0.72, sz * 0.75);
            cylPiston.rotation.z = ramAngle - Math.PI / 2;
        });

        crossTube.position.set(0, yMid, 0);
    };

    window._updateHighLoaderScissors(0.55);

    bindInteractive(chas, 'loading');
    bindInteractive(elevBed, 'loading');
    bindInteractive(bridgeDeck, 'loading');
    return hl;
}
airsideGroup.add(createDetailedHighLoader());

function createDetailedCargoPlane() {
    const plane = new THREE.Group();
    // Posisi pesawat di apron airside (fuselage membujur sepanjang sumbu Z, pusat di X = 64)
    plane.position.set(64, 0, 0);

    // ─────────────────────────────────────────────────────────────────────────
    // 1. FUSELAGE / BADAN PESAWAT BOEING 777F FREIGHTER
    // ─────────────────────────────────────────────────────────────────────────
    const fuseGroup = new THREE.Group();
    plane.add(fuseGroup);

    // Tabung Utama Fuselage dengan Cut-out Pintu Kargo Port Terbuka Nyata (Open Cargo Doorway Z = 5.8 to 10.2)
    // 1. Bagian Depan (Forward Main Fuselage: Z = -2.0 sampai Z = 5.8, panjang 7.8m)
    const fwdMainFuseGeo = new THREE.CylinderGeometry(3.1, 3.1, 7.8, 48);
    fwdMainFuseGeo.rotateX(Math.PI / 2);
    const fwdMainFuselage = new THREE.Mesh(fwdMainFuseGeo, MAT.planeWhite);
    fwdMainFuselage.position.set(0, 5.2, 1.9);
    fwdMainFuselage.castShadow = true;
    fwdMainFuselage.receiveShadow = true;
    fuseGroup.add(fwdMainFuselage);

    // 2. Bagian Belakang (Aft Main Fuselage: Z = 10.2 sampai Z = 32.0, panjang 21.8m)
    const aftMainFuseGeo = new THREE.CylinderGeometry(3.1, 3.1, 21.8, 48);
    aftMainFuseGeo.rotateX(Math.PI / 2);
    const aftMainFuselage = new THREE.Mesh(aftMainFuseGeo, MAT.planeWhite);
    aftMainFuselage.position.set(0, 5.2, 21.1);
    aftMainFuselage.castShadow = true;
    aftMainFuselage.receiveShadow = true;
    fuseGroup.add(aftMainFuselage);

    // 3. Selubung Sisi Kanan / Starboard di Area Pintu Kargo (Z = 5.8 sampai Z = 10.2, panjang 4.4m, X >= 0 Tertutup Mulus)
    const stbdGeo = new THREE.CylinderGeometry(3.1, 3.1, 4.4, 32, 1, true, 0, Math.PI);
    stbdGeo.rotateX(Math.PI / 2);
    const stbdShell = new THREE.Mesh(stbdGeo, new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.35, metalness: 0.15, side: THREE.DoubleSide }));
    stbdShell.position.set(0, 5.2, 8.0);
    stbdShell.castShadow = true;
    stbdShell.receiveShadow = true;
    fuseGroup.add(stbdShell);

    // 4. Mahkota Atap di Atas Pintu Kargo Port (Crown Roof Shell di Atas Y = 6.75)
    const crownGeo = new THREE.CylinderGeometry(3.1, 3.1, 4.4, 16, 1, true, Math.PI, Math.PI * 0.33);
    crownGeo.rotateX(Math.PI / 2);
    const crownShell = new THREE.Mesh(crownGeo, new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.35, metalness: 0.15, side: THREE.DoubleSide }));
    crownShell.position.set(0, 5.2, 8.0);
    crownShell.castShadow = true;
    crownShell.receiveShadow = true;
    fuseGroup.add(crownShell);

    // 5. Lengkungan Bawah Belly di Bawah Lantai Kargo Port (Belly Keel Shell di Bawah Y = 3.85)
    const bellyGeo = new THREE.CylinderGeometry(3.1, 3.1, 4.4, 16, 1, true, Math.PI * 1.67, Math.PI * 0.33);
    bellyGeo.rotateX(Math.PI / 2);
    const bellyShell = new THREE.Mesh(bellyGeo, new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.35, metalness: 0.15, side: THREE.DoubleSide }));
    bellyShell.position.set(0, 5.2, 8.0);
    bellyShell.castShadow = true;
    bellyShell.receiveShadow = true;
    fuseGroup.add(bellyShell);
    // CATATAN: Sisi KIRI (Port side X < 0) antara Y = 3.85 dan Y = 6.75 dibiarkan TERBUKA LEBAR sebagai Pintu Kargo Masuk Nyata!

    // ─────────────────────────────────────────────────────────────────────────────
    // 1B. FORWARD FUSELAGE, NOSE CONE & RADOME SEAMLESS AERODINAMIS (BOEING 777F)
    // ─────────────────────────────────────────────────────────────────────────────
    const noseStations = [
        { z: -2.0,  rx: 3.10, yc: 5.20, ry: 3.10 }, // Sambungan mulus ke main fuselage di Z = -2.0
        { z: -4.0,  rx: 3.08, yc: 5.20, ry: 3.08 },
        { z: -6.0,  rx: 3.02, yc: 5.18, ry: 3.04 }, // Area L1 Crew Door & NLG Bay
        { z: -8.0,  rx: 2.88, yc: 5.14, ry: 2.92 }, // Sekat kokpit belakang
        { z: -9.8,  rx: 2.65, yc: 5.06, ry: 2.70 }, // Jendela samping kokpit
        { z: -11.2, rx: 2.38, yc: 4.96, ry: 2.45 }, // Kusen atas kaca depan kokpit
        { z: -12.4, rx: 2.10, yc: 4.84, ry: 2.18 }, // Kusen bawah kaca depan kokpit
        { z: -13.6, rx: 1.78, yc: 4.70, ry: 1.86 }, // Lereng aerodinamis hidung depan
        { z: -14.8, rx: 1.42, yc: 4.54, ry: 1.50 }, // Lengkungan hidung depan
        { z: -15.8, rx: 1.05, yc: 4.40, ry: 1.12 }, // Garis sekat radome (radome partition line)
        { z: -16.8, rx: 0.68, yc: 4.30, ry: 0.72 }, // Kubah lengkung radome
        { z: -17.6, rx: 0.32, yc: 4.25, ry: 0.35 }, // Kerucut depan radome
        { z: -18.1, rx: 0.08, yc: 4.22, ry: 0.09 }, // Tutup apex hidung
        { z: -18.3, rx: 0.00, yc: 4.22, ry: 0.00 }  // Titik ujung hidung absolut
    ];

    function getNoseProfileAt(z) {
        if (z >= -2.0) return { rx: 3.10, yc: 5.20, ry: 3.10 };
        if (z <= -18.3) return { rx: 0.00, yc: 4.22, ry: 0.00 };
        for (let i = 0; i < noseStations.length - 1; i++) {
            const s0 = noseStations[i];
            const s1 = noseStations[i + 1];
            if (z <= s0.z && z >= s1.z) {
                const frac = (z - s0.z) / (s1.z - s0.z);
                const t = frac * frac * (3 - 2 * frac);
                return {
                    rx: s0.rx + (s1.rx - s0.rx) * t,
                    yc: s0.yc + (s1.yc - s0.yc) * t,
                    ry: s0.ry + (s1.ry - s0.ry) * t
                };
            }
        }
        return { rx: 0, yc: 4.22, ry: 0 };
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

        for (let i = 0; i < noseStations.length; i++) {
            const s = noseStations[i];
            for (let j = 0; j < RAD; j++) {
                const ang = (j / RAD) * Math.PI * 2;
                const px = Math.cos(ang) * s.rx;
                const py = s.yc + Math.sin(ang) * s.ry;
                const pz = s.z;
                pos.push(px, py, pz);

                const u = j / RAD;
                const v = (s.z - (-18.3)) / ((-2.0) - (-18.3));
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

        // Penutup Ujung Apex Hidung di Z = -18.3
        const tipOff = (noseStations.length - 1) * RAD;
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

        // Garis Sambungan Sekat Radome di Z = -15.8 (Radome Partition Bulkhead Ring)
        const radomeSeam = new THREE.Mesh(
            new THREE.CylinderGeometry(1.06, 1.06, 0.035, 48, 1, true),
            MAT.engineCore
        );
        radomeSeam.rotateX(Math.PI / 2);
        radomeSeam.position.set(0, 4.40, -15.8);
        group.add(radomeSeam);

        // 4 Pita Penangkal Petir Radome (Lightning Diverter Strips)
        [0, 90, 180, 270].forEach(deg => {
            const rad = deg * Math.PI / 180;
            const pts = [];
            for (let z = -18.25; z >= -15.8; z += 0.3) {
                const p = getNoseProfileAt(z);
                pts.push(new THREE.Vector3(
                    (p.rx + 0.012) * Math.sin(rad),
                    p.yc + (p.ry + 0.012) * Math.cos(rad),
                    z
                ));
            }
            const stripGeo = new THREE.BufferGeometry().setFromPoints(pts);
            const stripLine = new THREE.Line(stripGeo, new THREE.LineBasicMaterial({ color: 0x94A3B8, linewidth: 2 }));
            group.add(stripLine);
        });

        // Lubang & Pintu Roda Pendarat Depan (NLG Wheel Well & Doors di Perut Z = -6.5)
        const nlgBay = new THREE.Mesh(new THREE.BoxGeometry(1.3, 0.22, 2.9), MAT.engineCore);
        nlgBay.position.set(0, 2.15, -6.5);
        group.add(nlgBay);

        // Pintu Kiri & Kanan NLG Terbuka Miring 35 Derajat
        [-0.62, 0.62].forEach(dx => {
            const isLeft = (dx < 0);
            const door = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.55, 2.7), MAT.planeWhite);
            door.position.set(dx, 1.95, -6.5);
            door.rotation.z = isLeft ? 0.61 : -0.61; // 35 derajat keluar
            group.add(door);
        });

        return group;
    }
    const seamlessNoseGroup = createSeamlessNoseFuselage();
    fuseGroup.add(seamlessNoseGroup);

    // Aerodynamic Belly Fairing (Wing-to-Body Fairing: Z = 11.5 sampai Z = 24.5, bersih dari area pintu kargo Z = 8.0)
    const bellyFairing = new THREE.Mesh(new THREE.BoxGeometry(6.4, 1.25, 13.0), MAT.planeWhite);
    bellyFairing.position.set(0, 3.75, 18.0);
    bellyFairing.castShadow = true;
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

        // 1. Visor Mask Hitam Anti-Glare Melengkung Sempurna di Bawah Kaca
        const maskGeo = buildCurvedPatchGeometry(-58, 58, -12.55, -9.60, 16, 6, 0.008);
        const visorMat = new THREE.MeshStandardMaterial({ color: 0x07111E, roughness: 0.35, metalness: 0.45 });
        const maskMesh = new THREE.Mesh(maskGeo, visorMat);
        group.add(maskMesh);

        // 2. 6 Kaca Kokpit Presisi Mengikuti Lengkungan Hidung (Conforming Curved Panes)
        const panes = [
            { thMin: -14.5, thMax: -2.5,  zMin: -12.30, zMax: -11.10, u: 4, v: 4 }, // Kaca Depan Kiri (Center Left)
            { thMin: 2.5,   thMax: 14.5,  zMin: -12.30, zMax: -11.10, u: 4, v: 4 }, // Kaca Depan Kanan (Center Right)
            { thMin: -40.0, thMax: -18.5, zMin: -12.00, zMax: -10.30, u: 4, v: 4 }, // Jendela Geser Kiri (Slide Left)
            { thMin: 18.5,  thMax: 40.0,  zMin: -12.00, zMax: -10.30, u: 4, v: 4 }, // Jendela Geser Kanan (Slide Right)
            { thMin: -53.0, thMax: -43.0, zMin: -11.35, zMax: -9.90,  u: 3, v: 3 }, // Jendela Alis Kiri (Aft Eyebrow Left)
            { thMin: 43.0,  thMax: 53.0,  zMin: -11.35, zMax: -9.90,  u: 3, v: 3 }  // Jendela Alis Kanan (Aft Eyebrow Right)
        ];

        panes.forEach(p => {
            const pGeo = buildCurvedPatchGeometry(p.thMin, p.thMax, p.zMin, p.zMax, p.u, p.v, 0.016);
            const paneMesh = new THREE.Mesh(pGeo, MAT.cockpitGlass);
            group.add(paneMesh);
        });

        // 3. Sepasang Wiper Kaca Depan yang Menempel Rapi di Kusen Bawah Kaca
        [-1, 1].forEach(side => {
            const pStart = getPointOnNose(side * 13, -12.32, 0.024);
            const pEnd = getPointOnNose(side * 3, -12.28, 0.024);
            const wiperPts = [new THREE.Vector3(pStart.x, pStart.y, pStart.z), new THREE.Vector3(pEnd.x, pEnd.y, pEnd.z)];
            const wiperGeo = new THREE.BufferGeometry().setFromPoints(wiperPts);
            const wiperLine = new THREE.Line(wiperGeo, new THREE.LineBasicMaterial({ color: 0x1E293B, linewidth: 3 }));
            group.add(wiperLine);
        });

        // 4. Panel Pelindung Silau Matahari Kokpit Dalam (Glare Shield Silhouette)
        const shieldPt = getPointOnNose(0, -11.6, -0.05);
        const glareShield = new THREE.Mesh(new THREE.BoxGeometry(1.8, 0.08, 1.2), MAT.engineCore);
        glareShield.position.set(0, shieldPt.y - 0.2, -11.6);
        group.add(glareShield);

        return group;
    }
    const cockpitAssembly = createCurvedCockpitAssembly();
    fuseGroup.add(cockpitAssembly);

    // 4 Probe Sensor Pitot & AoA di Permukaan Hidung (Surface-Mounted Avionics)
    [
        { th: -65, z: -13.8 },
        { th: 65,  z: -13.8 },
        { th: -62, z: -14.4 },
        { th: 62,  z: -14.4 }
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
    // 3. LIVERY & DEKORASI INJOURNEY CARGO (STRIPES & TYPOGRAPHY)
    // ─────────────────────────────────────────────────────────────────────────
    // Garis Cheatline InJourney Teal & Navy di Kedua Sisi Fuselage
    // Sisi Kanan / Starboard: Garis memanjang utuh dari hidung ke awal taper ekor (Z = -2 sampai Z = 32)
    const tealBandStbd = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.55, 34), MAT.injourneyTeal);
    tealBandStbd.position.set(3.12, 4.6, 15);
    const navyBandStbd = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.22, 34), MAT.planeNavy);
    navyBandStbd.position.set(3.12, 4.18, 15);
    fuseGroup.add(tealBandStbd, navyBandStbd);

    // Sisi Kiri / Port: Garis terputus di area pintu kargo (Z = 5.8 sampai 10.2) agar pintu kargo terbuka bersih
    // Garis Depan (Forward Cheatline: Z = -2 sampai Z = 5.8)
    const tealBandPortFwd = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.55, 7.8), MAT.injourneyTeal);
    tealBandPortFwd.position.set(-3.12, 4.6, 1.9);
    const navyBandPortFwd = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.22, 7.8), MAT.planeNavy);
    navyBandPortFwd.position.set(-3.12, 4.18, 1.9);

    // Garis Belakang (Aft Cheatline: Z = 10.2 sampai Z = 32.0)
    const tealBandPortAft = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.55, 21.8), MAT.injourneyTeal);
    tealBandPortAft.position.set(-3.12, 4.6, 21.1);
    const navyBandPortAft = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.22, 21.8), MAT.planeNavy);
    navyBandPortAft.position.set(-3.12, 4.18, 21.1);
    fuseGroup.add(tealBandPortFwd, navyBandPortFwd, tealBandPortAft, navyBandPortAft);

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
            new THREE.PlaneGeometry(3.6, 0.9),
            new THREE.MeshBasicMaterial({ map: aftRegTex, transparent: true, opacity: 0.92, side: THREE.DoubleSide })
        );
        regMesh.position.set(side * 2.82, 5.85, 34.2);
        regMesh.rotation.y = isLeft ? -Math.PI / 2 : Math.PI / 2;
        regMesh.rotation.x = 0.0667; // Mengikuti sudut elevasi bodi aft fuselage
        fuseGroup.add(regMesh);
    });

    // Pintu Masuk Kru Pesawat (L1 Crew Entry Door di Sisi Port Z = -6.5 Menempel Rapat)
    const doorPt = getPointOnNose(-90, -6.5, 0.012);
    const crewDoor = new THREE.Mesh(new THREE.BoxGeometry(0.04, 1.9, 1.1), MAT.metalSilver);
    crewDoor.position.set(doorPt.x, doorPt.y, doorPt.z);
    crewDoor.rotation.y = 0.035; // Mengikuti sudut taper bodi hidung

    const crewWindow = new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.36, 0.24), MAT.cockpitGlass);
    crewWindow.position.set(doorPt.x - 0.005, doorPt.y + 0.35, doorPt.z);
    crewWindow.rotation.y = 0.035;
    fuseGroup.add(crewDoor, crewWindow);

    // ─────────────────────────────────────────────────────────────────────────
    // 4. PINTU MASUK KARGO UTAMA TERBUKA NYATA & INTERIOR PALKA BOEING 777F
    // Main Deck Cargo Door (MDCD) Terbuka Lebar ke Atas & Palka Kargo Terang Benderang
    // ─────────────────────────────────────────────────────────────────────────
    const cargoHold = new THREE.Group();
    fuseGroup.add(cargoHold);

    // A. LANTAI ROL UTAMA PALKA (MAIN FREIGHT DECK ROLLER FLOOR - SEJAJAR PRESISI Y = 3.85)
    // Permukaan atas lantai tepat di Y = 3.85m, terhubung mulus tanpa celah ke jembatan High-Loader
    const deckFloor = new THREE.Mesh(
        new THREE.BoxGeometry(5.6, 0.12, 17.5),
        new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.6, metalness: 0.4 })
    );
    deckFloor.position.set(0, 3.79, 9.5);
    deckFloor.receiveShadow = true;
    cargoHold.add(deckFloor);

    // Matriks Rol Caster Ball Omnidirectional di Ambang Pintu Masuk Kargo (Ball Transfer Unit Mat)
    const ballMat = new THREE.Mesh(
        new THREE.BoxGeometry(2.6, 0.13, 4.35),
        new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.4, metalness: 0.5 })
    );
    ballMat.position.set(-1.45, 3.80, 8.0);
    cargoHold.add(ballMat);

    // Puluhan Bola Caster Baja Berkilau di Lantai Pintu Masuk
    for (let bx = -2.55; bx <= -0.35; bx += 0.44) {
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

    // B. DINDING & BULKHEAD INTERIOR PALKA (ILLUMINATED INTERIOR CABIN)
    // Dinding Kanan Starboard Dalam (White Composite Acoustic Wall Lining)
    const stbdWall = new THREE.Mesh(
        new THREE.BoxGeometry(0.12, 2.92, 17.4),
        new THREE.MeshStandardMaterial({ color: 0xF1F5F9, roughness: 0.7 })
    );
    stbdWall.position.set(2.76, 5.31, 9.5);
    cargoHold.add(stbdWall);

    // Ribs / Formers Vertikal Titanium di Dinding Dalam
    for (let rz = 1.6; rz <= 17.4; rz += 1.8) {
        const rib = new THREE.Mesh(new THREE.BoxGeometry(0.08, 2.92, 0.08), MAT.metalDark);
        rib.position.set(2.70, 5.31, rz);
        cargoHold.add(rib);
    }

    // Bulkhead Depan dengan Jaring Pengaman 9G (Forward Bulkhead Z = 0.8)
    const fwdBulkhead = new THREE.Mesh(
        new THREE.BoxGeometry(5.5, 2.92, 0.12),
        new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 })
    );
    fwdBulkhead.position.set(0, 5.31, 0.8);
    cargoHold.add(fwdBulkhead);

    // Bulkhead Belakang Palka (Aft Bulkhead Z = 18.2)
    const aftBulkhead = new THREE.Mesh(
        new THREE.BoxGeometry(5.5, 2.92, 0.12),
        new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.8 })
    );
    aftBulkhead.position.set(0, 5.31, 18.2);
    cargoHold.add(aftBulkhead);

    // Plafon Interior Palka (Ceiling Panel)
    const ceilPanel = new THREE.Mesh(
        new THREE.BoxGeometry(5.5, 0.08, 17.4),
        new THREE.MeshStandardMaterial({ color: 0xE2E8F0, roughness: 0.7 })
    );
    ceilPanel.position.set(0, 6.78, 9.5);
    cargoHold.add(ceilPanel);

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

    // 2 Kontainer ULD AKE yang Sudah Terkunci Rapi di Palka Depan (Stowed Cargo)
    const stowedUld1 = createAuthenticAkeUld({ code: 'AKE 09144 GA', flight: 'GA-882', dest: 'AMS' });
    stowedUld1.position.set(0.8, 3.85, 13.5);
    const stowedUld2 = createAuthenticAkeUld({ code: 'AKE 05812 GA', flight: 'GA-882', dest: 'AMS' });
    stowedUld2.position.set(-0.8, 3.85, 15.6);
    cargoHold.add(stowedUld1, stowedUld2);

    // C. KUSEN & AMBANG PINTU KARGO AEROSPACE (DOOR SURROUND & THRESHOLD SILL)
    // Ambang Bawah Pintu (Threshold Plate Baja Stainless Steel dengan Bevel & Bumper)
    const doorThreshold = new THREE.Mesh(
        new THREE.BoxGeometry(0.35, 0.10, 4.45),
        new THREE.MeshStandardMaterial({ color: 0x94A3B8, roughness: 0.3, metalness: 0.8 })
    );
    doorThreshold.position.set(-2.85, 3.85, 8.0);
    cargoHold.add(doorThreshold);

    // Garis Zebra Hazard Kuning Ambang Pintu
    const hazardSill = new THREE.Mesh(new THREE.BoxGeometry(0.10, 0.02, 4.40), MAT.yellowSafety);
    hazardSill.position.set(-2.75, 3.91, 8.0);
    cargoHold.add(hazardSill);

    // Tiang Kusen Depan (Forward Door Jamb Z = 5.8)
    const jambFwd = new THREE.Mesh(new THREE.BoxGeometry(0.24, 2.92, 0.16), MAT.metalSilver);
    jambFwd.position.set(-2.82, 5.31, 5.8);
    const jambFwdSeal = new THREE.Mesh(new THREE.BoxGeometry(0.06, 2.90, 0.06), new THREE.MeshStandardMaterial({ color: 0x0F172A }));
    jambFwdSeal.position.set(-2.90, 5.31, 5.8);
    cargoHold.add(jambFwd, jambFwdSeal);

    // Tiang Kusen Belakang (Aft Door Jamb Z = 10.2)
    const jambAft = new THREE.Mesh(new THREE.BoxGeometry(0.24, 2.92, 0.16), MAT.metalSilver);
    jambAft.position.set(-2.82, 5.31, 10.2);
    const jambAftSeal = new THREE.Mesh(new THREE.BoxGeometry(0.06, 2.90, 0.06), new THREE.MeshStandardMaterial({ color: 0x0F172A }));
    jambAftSeal.position.set(-2.90, 5.31, 10.2);
    cargoHold.add(jambAft, jambAftSeal);

    // Balok Header Atas Ambang Pintu (Upper Door Header Y = 6.75)
    const headerBeam = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.16, 4.45), MAT.metalDark);
    headerBeam.position.set(-2.82, 6.75, 8.0);
    cargoHold.add(headerBeam);

    // Lubang Soket Kunci Pin Pengaman (14 Latch Sockets di Kusen Pintu)
    [-1.6, -0.8, 0, 0.8, 1.6].forEach(sz => {
        const sockFwd = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.06, 8), MAT.metalDark);
        sockFwd.position.set(-2.72, 4.2 + (sz + 1.6) * 0.7, 5.8);
        sockFwd.rotateZ(Math.PI / 2);
        const sockAft = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.06, 8), MAT.metalDark);
        sockAft.position.set(-2.72, 4.2 + (sz + 1.6) * 0.7, 10.2);
        sockAft.rotateZ(Math.PI / 2);
        cargoHold.add(sockFwd, sockAft);
    });

    // D. DAUN PINTU KARGO RAKSASA MEMBUKA KE ATAS & KE LUAR (OUTWARD-SWUNG MAIN DECK CARGO DOOR)
    // Engsel Terletak di Puncak Pintu (X = -2.82, Y = 6.75, Z = 8.0)
    const doorHingeGroup = new THREE.Group();
    doorHingeGroup.position.set(-2.82, 6.75, 8.0);

    // Daun Pintu (Tergantung dari engsel ke bawah sepanjang 2.90m)
    const hatchPanel = new THREE.Mesh(
        new THREE.BoxGeometry(0.14, 2.88, 4.38),
        new THREE.MeshStandardMaterial({ color: 0xF8FAFC, roughness: 0.35, metalness: 0.15 })
    );
    hatchPanel.position.set(0, -1.44, 0);
    hatchPanel.castShadow = true;
    doorHingeGroup.add(hatchPanel);

    // Garis Livery InJourney Teal Melintasi Daun Pintu
    const hatchStripe = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.52, 4.38), MAT.injourneyTeal);
    hatchStripe.position.set(0, -2.15, 0);
    doorHingeGroup.add(hatchStripe);

    // Garis Navy Livery Bawah di Daun Pintu
    const hatchNavy = new THREE.Mesh(new THREE.BoxGeometry(0.15, 0.20, 4.38), MAT.planeNavy);
    hatchNavy.position.set(0, -2.52, 0);
    doorHingeGroup.add(hatchNavy);

    // Rangka Grid Penguat Struktural Dalam (Internal Waffle Stiffeners Aluminium)
    for (let hy = -0.5; hy >= -2.6; hy -= 0.65) {
        const ribH = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.06, 4.30), MAT.metalSilver);
        ribH.position.set(0.08, hy, 0);
        doorHingeGroup.add(ribH);
    }
    for (let hz = -1.8; hz <= 1.8; hz += 0.9) {
        const ribV = new THREE.Mesh(new THREE.BoxGeometry(0.06, 2.75, 0.06), MAT.metalSilver);
        ribV.position.set(0.08, -1.44, hz);
        doorHingeGroup.add(ribV);
    }

    // Garis Peringatan Hazard Merah/Putih di Bibir Bawah Daun Pintu
    const doorEdgeWarning = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.08, 4.38), new THREE.MeshStandardMaterial({ color: 0xEF4444 }));
    doorEdgeWarning.position.set(0, -2.84, 0);
    doorHingeGroup.add(doorEdgeWarning);

    // Lampu Strobe Amber Peringatan Pintu Terbuka
    const doorBeacon = new THREE.Mesh(new THREE.SphereGeometry(0.08, 12, 12), new THREE.MeshBasicMaterial({ color: 0xF59E0B }));
    doorBeacon.position.set(0, -2.85, 2.1);
    doorHingeGroup.add(doorBeacon);
    window._doorBeaconMesh = doorBeacon;

    // BUKA PINTU KE ATAS & KE LUAR SEBESAR -76 DERAJAT (-Math.PI * 0.42)
    // Menghadap ke luar apron menaungi jembatan High-Loader bagai kanopi pelindung!
    doorHingeGroup.rotation.z = -Math.PI * 0.42;
    cargoHold.add(doorHingeGroup);
    planeCargoDoorHatch = doorHingeGroup;

    // E. 2 SILINDER HIDROLIK RAKSASA PENAHAN PINTU (DUAL TELESCOPIC DOOR ACTUATORS)
    [-1.75, 1.75].forEach(az => {
        const hydBase = new THREE.Mesh(new THREE.CylinderGeometry(0.07, 0.07, 1.6, 12), MAT.metalDark);
        hydBase.position.set(-2.82, 5.2, 8.0 + az);
        hydBase.rotation.z = -Math.PI * 0.28;

        const hydPiston = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 1.5, 12), MAT.metalSilver);
        hydPiston.position.set(-3.45, 6.2, 8.0 + az);
        hydPiston.rotation.z = -Math.PI * 0.28;

        cargoHold.add(hydBase, hydPiston);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 5. SAYAP SWEPT-WING AERODINAMIS MULUS (CLEAN AERO AIRFOIL - ZERO CLIPPING)
    // Pangkal sayap (Wing Root) berawal di Z = 12.8, bersih 2.65m di belakang pintu kargo (Z = 8.0)
    // ─────────────────────────────────────────────────────────────────────────
    function createSmoothAirfoilWing(isLeft) {
        const wingGroup = new THREE.Group();
        const side = isLeft ? -1 : 1;

        const SPAN_STATIONS = 12;
        const positions = [];
        const indices = [];

        for (let i = 0; i <= SPAN_STATIONS; i++) {
            const t = i / SPAN_STATIONS;
            const x = side * (3.15 + t * 24.5);
            const z_le = 12.8 + t * 14.2;
            const chord = 8.8 * (1.0 - 0.72 * t);
            const z_te = z_le + chord;
            const y_c = 4.20 + t * 1.85;
            const th = 0.75 * (1.0 - 0.68 * t);

            positions.push(
                x, y_c, z_le,                             // 0
                x, y_c + th * 0.52, z_le + chord * 0.28,  // 1
                x, y_c + th * 0.45, z_le + chord * 0.70,  // 2
                x, y_c, z_te,                             // 3
                x, y_c - th * 0.42, z_le + chord * 0.70,  // 4
                x, y_c - th * 0.48, z_le + chord * 0.28   // 5
            );

            if (i > 0) {
                const cOff = i * 6;
                const pOff = (i - 1) * 6;

                for (let k = 0; k < 6; k++) {
                    const nextK = (k + 1) % 6;
                    const p1 = pOff + k;
                    const p2 = pOff + nextK;
                    const c1 = cOff + k;
                    const c2 = cOff + nextK;

                    indices.push(p1, p2, c2);
                    indices.push(p1, c2, c1);
                }
            }
        }

        const tipOff = SPAN_STATIONS * 6;
        indices.push(0, 1, 2); indices.push(0, 2, 3); indices.push(0, 3, 4); indices.push(0, 4, 5);
        indices.push(tipOff, tipOff + 2, tipOff + 1); indices.push(tipOff, tipOff + 3, tipOff + 2);
        indices.push(tipOff, tipOff + 4, tipOff + 3); indices.push(tipOff, tipOff + 5, tipOff + 4);

        const wingGeo = new THREE.BufferGeometry();
        wingGeo.setAttribute('position', new THREE.BufferAttribute(new Float32Array(positions), 3));
        wingGeo.setIndex(indices);
        wingGeo.computeVertexNormals();

        const wingMesh = new THREE.Mesh(wingGeo, MAT.planeWhite);
        wingMesh.castShadow = true;
        wingMesh.receiveShadow = true;
        wingGroup.add(wingMesh);

        // Leading Edge Slat (Bilah Tepi Depan Logam Mengkilap)
        const slatGeo = new THREE.BufferGeometry();
        const slatPos = [];
        const slatInd = [];
        for (let i = 0; i <= SPAN_STATIONS; i++) {
            const t = i / SPAN_STATIONS;
            const x = side * (3.15 + t * 24.5);
            const z_le = 12.8 + t * 14.2;
            const y_c = 4.20 + t * 1.85;
            const th = 0.75 * (1.0 - 0.68 * t);
            slatPos.push(
                x, y_c, z_le - 0.05,
                x, y_c + th * 0.35, z_le + 0.55
            );
            if (i > 0) {
                const c = i * 2;
                const p = (i - 1) * 2;
                slatInd.push(p, p + 1, c + 1);
                slatInd.push(p, c + 1, c);
            }
        }
        slatGeo.setAttribute('position', new THREE.BufferAttribute(new Float32Array(slatPos), 3));
        slatGeo.setIndex(slatInd);
        slatGeo.computeVertexNormals();
        const slatMesh = new THREE.Mesh(slatGeo, MAT.metalSilver);
        wingGroup.add(slatMesh);

        // 3 Flap Track Fairings ("Canoe" Pods Aerodinamis di Bawah Sayap)
        [0.24, 0.52, 0.78].forEach(ft => {
            const fx = side * (3.15 + ft * 24.5);
            const fz = (12.8 + ft * 14.2) + (8.8 * (1.0 - 0.72 * ft)) * 0.95;
            const fy = (4.20 + ft * 1.85) - 0.35;

            const canoeGroup = new THREE.Group();
            canoeGroup.position.set(fx, fy, fz);

            const cBody = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.16, 4.2, 16), MAT.metalSilver);
            cBody.rotateX(Math.PI / 2);
            const cSpike = new THREE.Mesh(new THREE.ConeGeometry(0.16, 1.2, 16), MAT.metalDark);
            cSpike.rotateX(-Math.PI / 2);
            cSpike.position.z = 2.7;

            canoeGroup.add(cBody, cSpike);
            wingGroup.add(canoeGroup);
        });

        // Sharklet / Raked Wingtip Aerodinamis di Ujung Sayap (InJourney Teal)
        const tipX = side * (3.15 + 24.5);
        const tipZ = 12.8 + 14.2 + 1.2;
        const tipY = 4.20 + 1.85;

        const sharklet = new THREE.Mesh(new THREE.BoxGeometry(0.14, 2.5, 1.8), MAT.injourneyTeal);
        sharklet.position.set(tipX + side * 0.25, tipY + 1.15, tipZ + 0.8);
        sharklet.rotation.z = side * 0.22;
        sharklet.rotation.x = -0.35;
        sharklet.castShadow = true;
        wingGroup.add(sharklet);

        // Lampu Navigasi Sayap (Kiri = Merah, Kanan = Hijau) & Strobe Putih
        const navCol = isLeft ? 0xEF4444 : 0x10B981;
        const navLight = new THREE.Mesh(new THREE.SphereGeometry(0.2, 12, 12), new THREE.MeshBasicMaterial({ color: navCol }));
        navLight.position.set(tipX + side * 0.35, tipY + 0.6, tipZ);
        const strobeLight = new THREE.Mesh(new THREE.SphereGeometry(0.15, 8, 8), new THREE.MeshBasicMaterial({ color: 0xFFFFFF }));
        strobeLight.position.set(tipX + side * 0.35, tipY + 2.2, tipZ + 1.4);
        wingGroup.add(navLight, strobeLight);

        return wingGroup;
    }

    plane.add(createSmoothAirfoilWing(true));
    plane.add(createSmoothAirfoilWing(false));

    // ─────────────────────────────────────────────────────────────────────────
    // 6. MESIN JET TURBOFAN GE90 HIGH-BYPASS DENGAN 3D ROTOR FAN BLADES
    // ─────────────────────────────────────────────────────────────────────────
    function createHighBypassEngine(isLeft) {
        const eng = new THREE.Group();
        const side = isLeft ? -1 : 1;
        eng.position.set(side * 9.8, 2.85, 16.8);

        // Pylon Aerodinamis Penyangga Mesin ke Bawah Sayap
        const pylon = new THREE.Mesh(new THREE.BoxGeometry(0.42, 1.6, 5.0), MAT.metalSilver);
        pylon.position.set(0, 1.3, 0.4);
        pylon.rotation.x = 0.08;
        eng.add(pylon);

        // Cowling Nacelle Utama Mesin
        const nacelleGeo = new THREE.CylinderGeometry(1.65, 1.55, 6.4, 32);
        nacelleGeo.rotateX(Math.PI / 2);
        const nacelle = new THREE.Mesh(nacelleGeo, MAT.planeWhite);
        nacelle.castShadow = true;
        eng.add(nacelle);

        // Aksen Livery InJourney Teal di Cowling Mesin
        const nacelleBand = new THREE.Mesh(new THREE.CylinderGeometry(1.66, 1.66, 0.8, 32), MAT.injourneyTeal);
        nacelleBand.rotateX(Math.PI / 2);
        nacelleBand.position.set(0, 0, 0.2);
        eng.add(nacelleBand);

        // Bibir Saluran Masuk Logam Mengkilap (Chrome Inlet Lip)
        const inletLip = new THREE.Mesh(new THREE.TorusGeometry(1.6, 0.14, 20, 36), MAT.chromeIntake);
        inletLip.position.set(0, 0, -3.2);
        eng.add(inletLip);

        // Terowongan Intake Gelap Bagian Dalam
        const duct = new THREE.Mesh(new THREE.CylinderGeometry(1.5, 1.5, 1.6, 32), MAT.engineCore);
        duct.rotateX(Math.PI / 2);
        duct.position.set(0, 0, -2.4);
        eng.add(duct);

        // Fan Hub Spinner Kerucut Titanium dengan Garis Putih Spiral
        const spinner = new THREE.Mesh(new THREE.ConeGeometry(0.45, 1.1, 20), MAT.engineCore);
        spinner.rotateX(-Math.PI / 2);
        spinner.position.set(0, 0, -2.1);
        eng.add(spinner);

        // Rotor Kipas 3D (18 Bilah Titanium Fan Blades)
        const bladeGeo = new THREE.BoxGeometry(0.12, 0.85, 0.04);
        for (let b = 0; b < 18; b++) {
            const angle = (b / 18) * Math.PI * 2;
            const blade = new THREE.Mesh(bladeGeo, MAT.metalSilver);
            blade.position.set(Math.cos(angle) * 0.9, Math.sin(angle) * 0.9, -2.35);
            blade.rotation.z = angle + 0.45;
            eng.add(blade);
        }

        // Saluran Pembuangan Knalpot Inti (Exhaust Core Nozzle & Center Spike)
        const exhaustCore = new THREE.Mesh(new THREE.CylinderGeometry(1.05, 1.25, 1.4, 32), MAT.engineCore);
        exhaustCore.rotateX(Math.PI / 2);
        exhaustCore.position.set(0, 0, 3.5);
        eng.add(exhaustCore);

        const exhaustSpike = new THREE.Mesh(new THREE.ConeGeometry(0.42, 1.4, 20), MAT.metalSilver);
        exhaustSpike.rotateX(Math.PI / 2);
        exhaustSpike.position.set(0, 0, 4.6);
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
    // 8. RODA PENDARAT REALISTIS (AUTHENTIC 6-WHEEL TRIPLE-AXLE BOGIES)
    // ─────────────────────────────────────────────────────────────────────────
    // Roda Depan (Nose Landing Gear - NLG): 2 Roda di Y = 0
    const nlg = new THREE.Group();
    nlg.position.set(0, 0, -6.5);

    const nlgStrut = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.14, 4.3, 16), MAT.metalSilver);
    nlgStrut.position.y = 2.15;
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

                mlg.add(mTire, mRim, brake);
            });
        });

        plane.add(mlg);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 9. MARKA KESELAMATAN APRON & SAFETY CONES
    // ─────────────────────────────────────────────────────────────────────────


    // Kerucut Keselamatan Apron Oranye Bergaris Putih (High-Intensity Safety Cones)
    const CONE_COORDS = [
        [-9.8, 10.5], [9.8, 10.5],
        [-27.6, 24.5], [27.6, 24.5],
        [0, -17.5]
    ];
    CONE_COORDS.forEach(([cx, cz]) => {
        const cone = new THREE.Mesh(new THREE.ConeGeometry(0.24, 0.8, 14), new THREE.MeshStandardMaterial({ color: 0xF97316, roughness: 0.5 }));
        cone.position.set(cx, 0.4, cz);
        const coneStripe = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.18, 0.22, 14), new THREE.MeshStandardMaterial({ color: 0xFFFFFF }));
        coneStripe.position.set(cx, 0.4, cz);
        plane.add(cone, coneStripe);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 10. GROUND SUPPORT EQUIPMENT (GSE) TAMBAHAN APRON
    // GPU (Ground Power Unit) 400Hz, Wheel Chocks, & Cargo Tug
    // ─────────────────────────────────────────────────────────────────────────
    // GPU Cart Trailer (Mobile 400Hz Aircraft Ground Power Generator - Modern GSE)
    const gpuCart = new THREE.Group();
    gpuCart.position.set(-4.0, 0, -11.0); // Di sisi port dekat hidung pesawat

    const gpuBody = new THREE.Mesh(
        new THREE.BoxGeometry(2.2, 1.2, 1.4),
        new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.5, metalness: 0.3 })
    );
    gpuBody.position.y = 0.8;
    gpuBody.castShadow = true;

    // Aksen Stripe Teal InJourney di Bodi GPU
    const gpuStripe = new THREE.Mesh(new THREE.BoxGeometry(2.22, 0.16, 1.42), MAT.injourneyTeal);
    gpuStripe.position.y = 0.95;

    const gpuRoof = new THREE.Mesh(new THREE.BoxGeometry(2.25, 0.08, 1.45), MAT.metalDark);
    gpuRoof.position.y = 1.44;
    const gpuLouvers = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.65, 0.95), MAT.metalDark);
    gpuLouvers.position.set(-1.12, 0.85, 0);

    // Panel Digital & Tombol Operasi GPU
    const gpuPanel = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.35, 0.04), MAT.metalDark);
    gpuPanel.position.set(0.4, 0.85, 0.72);
    const gpuScreen = new THREE.Mesh(new THREE.PlaneGeometry(0.32, 0.18), new THREE.MeshBasicMaterial({ color: 0x0CA1AF }));
    gpuScreen.position.set(0.4, 0.87, 0.75);
    gpuCart.add(gpuBody, gpuStripe, gpuRoof, gpuLouvers, gpuPanel, gpuScreen);

    // 4 Roda Trailer GPU
    const gWheelGeo = new THREE.CylinderGeometry(0.28, 0.28, 0.18, 14);
    gWheelGeo.rotateZ(Math.PI / 2);
    [[-0.8, -0.75], [0.8, -0.75], [-0.8, 0.75], [0.8, 0.75]].forEach(([gx, gz]) => {
        const gw = new THREE.Mesh(gWheelGeo, MAT.truckTire);
        gw.position.set(gx, 0.28, gz);
        gpuCart.add(gw);
    });

    // Kabel Daya 400Hz Kuning Berat Terhubung ke Hidung Pesawat
    const cableCurve = new THREE.CatmullRomCurve3([
        new THREE.Vector3(0.9, 0.6, 0.6),
        new THREE.Vector3(2.0, 0.1, 1.2),
        new THREE.Vector3(3.2, 0.15, 2.5),
        new THREE.Vector3(3.8, 2.4, 4.2)
    ]);
    const cableGeo = new THREE.TubeGeometry(cableCurve, 20, 0.04, 8, false);
    const cableMesh = new THREE.Mesh(cableGeo, MAT.yellowSafety);
    gpuCart.add(cableMesh);
    plane.add(gpuCart);

    // Wheel Chocks Karet Ganjal Roda Nose Gear
    [-0.55, 0.55].forEach(cwz => {
        const chock = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.16, 0.22), MAT.yellowSafety);
        chock.position.set(0, 0.08, -6.5 + cwz);
        plane.add(chock);
    });

    // Interaktivitas: Mengklik badan atau pintu pesawat mengaktifkan stage loading
    bindInteractive(fwdMainFuselage, 'loading');
    bindInteractive(aftMainFuselage, 'loading');
    bindInteractive(hatchPanel, 'loading');
    if (typeof seamlessNoseMesh !== 'undefined' && seamlessNoseMesh) {
        bindInteractive(seamlessNoseMesh, 'loading');
    }

    return plane;
}
airsideGroup.add(createDetailedCargoPlane());

const loadingLabel = makeLabelSprite("LOKASI 6", "PEMUATAN PESAWAT (AIRSIDE)", "#BAE9F4");
loadingLabel.position.set(56, 10.5, 8);
airsideGroup.add(loadingLabel);

// ─────────────────────────────────────────────────────────────────────────────
// SIMULASI ALUR KARGO REALISTIS 6-TAHAP (TRUK -> RFID -> X-RAY -> WS -> TIMBANGAN -> PESAWAT)
// ─────────────────────────────────────────────────────────────────────────────
// SIMULASI ALUR KARGO MULTI-TRUK REALISTIS (3 TRUK BONGKAR BERSAMAAN)
// ─────────────────────────────────────────────────────────────────────────────
const flowSimGroup = new THREE.Group();
scene.add(flowSimGroup);

// Model Kontainer Pesawat AKE Nyata Bersertifikasi IATA untuk Unit Kargo yang Bergerak
function createMovingAkeUld(truckNum = 1) {
    const configs = {
        1: { code: 'AKE 14922 GA', flight: 'GA-882', dest: 'AMS', tare: '78 KG', maxGross: '1588 KG' },
        2: { code: 'AKE 28415 GA', flight: 'GA-882', dest: 'AMS', tare: '79 KG', maxGross: '1588 KG' },
        3: { code: 'AKE 39104 GA', flight: 'GA-882', dest: 'AMS', tare: '77 KG', maxGross: '1588 KG' }
    };
    return createAuthenticAkeUld(configs[truckNum] || configs[1]);
}

// Badge Identitas Melayang di Atas Masing-Masing Paket (TRUK 1, TRUK 2, TRUK 3)
function makeUnitTagSprite(title, sub, color = '#1E4E79') {
    const c = document.createElement('canvas');
    c.width = 256;
    c.height = 96;
    const ctx = c.getContext('2d');

    function draw(t, s) {
        ctx.clearRect(0, 0, 256, 96);
        ctx.fillStyle = 'rgba(8, 20, 42, 0.94)';
        ctx.strokeStyle = color;
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.roundRect(6, 6, 244, 84, 14);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = color;
        ctx.font = '900 22px Barlow, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(t, 128, 38);

        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 15px monospace';
        ctx.textAlign = 'center';
        ctx.fillText(s, 128, 68);
    }
    draw(title, sub);

    const tex = new THREE.CanvasTexture(c);
    const spriteMat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: true });
    const sprite = new THREE.Sprite(spriteMat);
    sprite.scale.set(2.7, 1.0, 1);
    sprite.position.y = 2.65;
    return { sprite, canvas: c, ctx, texture: tex, draw, color };
}

// Pembangun Unit Kargo Mandiri untuk Tiap Truk
function createCargoUnit(truckNum, badgeColor = '#1E4E79') {
    const root = new THREE.Group();

    // 1. PALLET MODE
    const palletGroup = new THREE.Group();
    const pWood = new THREE.Mesh(new THREE.BoxGeometry(2.0, 0.2, 2.0), MAT.palletWood);
    pWood.position.y = 0.1;

    // Material kotak kloningan agar warna skenario dapat diubah per unit
    const boxMat1 = MAT.cardboardBox.clone();
    const cBox1 = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.9, 1.6), boxMat1);
    cBox1.position.y = 0.65;
    cBox1.castShadow = true;

    const boxMat2 = MAT.cardboardBox.clone();
    const cBox2 = new THREE.Mesh(new THREE.BoxGeometry(0.85, 0.65, 0.85), boxMat2);
    cBox2.position.set(-0.35, 1.42, 0.35);
    cBox2.castShadow = true;

    const cBox3 = new THREE.Mesh(new THREE.BoxGeometry(0.75, 0.65, 0.75), new THREE.MeshStandardMaterial({ color: 0xC26A05, roughness: 0.85 }));
    cBox3.position.set(0.38, 1.42, -0.35);
    cBox3.castShadow = true;

    const strapMat = new THREE.MeshStandardMaterial({ color: 0x1E293B, roughness: 0.5 });
    const strap1 = new THREE.Mesh(new THREE.BoxGeometry(1.62, 0.92, 0.04), strapMat);
    strap1.position.y = 0.65;
    const strap2 = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.92, 1.62), strapMat);
    strap2.position.y = 0.65;

    const tagMat = new THREE.MeshBasicMaterial({ color: 0x0CA1AF });
    const mTag = new THREE.Mesh(new THREE.SphereGeometry(0.18, 12, 12), tagMat);
    mTag.position.set(0.82, 0.75, 0);

    palletGroup.add(pWood, cBox1, cBox2, cBox3, strap1, strap2, mTag);
    root.add(palletGroup);

    // 2. ULD MODE (Authentic Contoured AKE Container)
    const uldGroup = new THREE.Group();
    uldGroup.add(createMovingAkeUld(truckNum));
    uldGroup.visible = false;
    root.add(uldGroup);

    // 3. Compact Unit Badge Sprite dengan Kedalaman 3D Rapi
    const badgeObj = makeUnitTagSprite(`TRUK ${truckNum}`, `DOCK 0${truckNum}`, badgeColor);
    root.add(badgeObj.sprite);

    flowSimGroup.add(root);

    return {
        id: truckNum,
        truckNum,
        root,
        palletGroup,
        uldGroup,
        cBox1,
        cBox2,
        mTag,
        badge: badgeObj.sprite,
        badgeObj,
        _lastIsUld: false,
        wpIdx: 0,
        wpT: 0,
        active: true,
        waypoints: []
    };
}

// Inisialisasi 3 Unit Kargo Simultan untuk Ketiga Truk
const cargoUnits = [
    createCargoUnit(1, '#1E4E79'),
    createCargoUnit(2, '#3B82F6'),
    createCargoUnit(3, '#F59E0B')
];

// Alias Kompatibilitas Sistem
const movingCargo = cargoUnits[0].root;
const palletModeGroup = cargoUnits[0].palletGroup;
const uldModeGroup = cargoUnits[0].uldGroup;
const cBox1 = cargoUnits[0].cBox1;
const cBox2 = cargoUnits[0].cBox2;
const mTag = cargoUnits[0].mTag;

// 3. FLOATING 3D HUD BILLBOARD: Melayang di atas kargo terfokus
function makeCargoHudSprite(title, sub, color = '#3B82F6') {
    const c = document.createElement('canvas');
    c.width = 512;
    c.height = 160;
    const ctx = c.getContext('2d');

    ctx.fillStyle = 'rgba(8, 20, 42, 0.94)';
    ctx.strokeStyle = color;
    ctx.lineWidth = 5;
    ctx.beginPath();
    ctx.roundRect(10, 10, 492, 140, 24);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = color;
    ctx.font = '900 24px Barlow, sans-serif';
    ctx.fillText(title, 28, 52);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 22px Barlow, sans-serif';
    ctx.fillText(sub, 28, 96);

    ctx.fillStyle = 'rgba(255, 255, 255, 0.12)';
    ctx.beginPath();
    ctx.roundRect(28, 114, 456, 26, 8);
    ctx.fill();
    ctx.fillStyle = color;
    ctx.font = 'bold 15px monospace';
    ctx.fillText('● REAL-TIME OPERATIONAL STAGE', 38, 132);

    const tex = new THREE.CanvasTexture(c);
    const spriteMat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: false });
    const sprite = new THREE.Sprite(spriteMat);
    sprite.scale.set(6.8, 2.1, 1);
    sprite.position.y = 4.8;
    return { sprite, canvas: c, ctx, texture: tex };
}
const cargoHud = makeCargoHudSprite("1. BONGKAR DARI TRUK", "Menurunkan palet dari Dock 1 - 3", "#3B82F6");
cargoUnits[0].root.add(cargoHud.sprite);

function updateCargoHudText(title, sub, color = '#1E4E79') {
    if (!cargoHud) return;
    const { canvas, ctx, texture } = cargoHud;
    ctx.clearRect(0, 0, 512, 160);

    ctx.fillStyle = 'rgba(8, 20, 42, 0.94)';
    ctx.strokeStyle = color;
    ctx.lineWidth = 5;
    ctx.beginPath();
    ctx.roundRect(10, 10, 492, 140, 24);
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = color;
    ctx.font = '900 24px Barlow, sans-serif';
    ctx.fillText(title, 28, 52);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 22px Barlow, sans-serif';
    ctx.fillText(sub, 28, 96);

    ctx.fillStyle = 'rgba(255, 255, 255, 0.12)';
    ctx.beginPath();
    ctx.roundRect(28, 114, 456, 26, 8);
    ctx.fill();
    ctx.fillStyle = color;
    ctx.font = 'bold 15px monospace';
    ctx.fillText('● REAL-TIME OPERATIONAL STAGE', 38, 132);

    texture.needsUpdate = true;
}

// ─────────────────────────────────────────────────────────────────────────────
// WAYPOINTS 6-TAHAP ALUR OPERASIONAL LENGKAP
// ─────────────────────────────────────────────────────────────────────────────
// ─────────────────────────────────────────────────────────────────────────────
// WAYPOINTS ENGINE ANTREAN KONVOI REALISTIS 3 KOLI (30 WAYPOINTS TERSINKRONISASI RAPAT)
// Seluruh kargo mengalir berurutan dalam antrean konveyor murni (jarak 2.5m - 3.5m)
// tanpa pernah melompat/berpindah mendadak, bergerak dengan kecepatan konveyor konstan.
// ─────────────────────────────────────────────────────────────────────────────
// STATE KONTROL SIMULASI ALUR KARGO & TRUK
let currentTruckMode = 'all'; // Default: 3 TRUK SEKALIGUS (SIMULTAN BONGKAR BERSAMAAN)!
let currentTruckNum = 1;
let isAutoRotateTrucks = false;
let currentScenario = 'normal';
let isFlowActive = true;
let flowVelocity = 1.0;
let wpIdx = 0;
let wpT = 0;

function buildWaypoints(truckNum = 1, scenario = 'normal') {
    if (truckNum === 1) {
        if (scenario === 'suspect') {
            // Skenario Suspect Truk 1: Terdeteksi Anomali di Line 1 -> Dialihkan ke Ruang Karantina (3B)
            return [
                { pos: new THREE.Vector3(-26.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 1', text: '[PALET 1] Kargo dibongkar dari bak Truk 1 (Dermaga 01)', subtext: 'Koli diverifikasi jadwal TAS & dibongkar dari Truk 1', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-26.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 1', text: '[PALET 1] Meluncur di jembatan dock leveler baja Dermaga 1', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-26.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 1', text: '[PALET 1] Meluncur di jalur pengumpan feeder conveyor Dermaga 1', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-26.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 1] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Membelok ke barat memimpin antrean menuju Gerbang RFID', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 1] Membelok ke selatan masuk jalur pemindaian RFID Portal', subtext: 'Memimpin antrean ke gantry AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
                { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 1] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC terverifikasi valid di CMS', isUld: false, color: '#1E4E79' },
                { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 1] Tiba di Header Distribusi (Z = -24) berbelok ke timur', subtext: 'Membuka rute percabangan menuju Mesin X-Ray AVSEC Line 1', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-13.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 1', text: '[PALET 1] Tiba di percabangan Line 1 membelok ke infeed tunnel', subtext: 'Sistem pengarah otomatis membelokkan koli ke Line 1', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-13.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. MASUK TEROWONGAN LINE 1', text: '[PALET 1] Masuk terowongan Dual-View X-Ray Screening Line 1', subtext: 'Pemindaian keamanan fisik sudut horizontal & vertikal 160kV', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-13.0, 0.35, -17.0), step: 3, stage: 'xray', title: '3. ⚠️ ANOMALI TERDETEKSI DI LINE 1!', text: '⚠️ PERINGATAN X-RAY LINE 1: Terdeteksi Anomali Kerapatan & Bahan Berbahaya!', subtext: 'Sensor AVSEC mendeteksi zat terlarang! Status: SUSPECT & HOLD', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(3.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. DIVERTER SPUR LINE 1 AKTIF', text: '🚨 DIVERTER SPUR AKTIF: Palet Truk 1 otomatis dialihkan ke Karantina!', subtext: 'Lengan pendorong pneumatik aktif mendorong palet ke jalur isolasi', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(8.5, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. REL TRANSFER DIVERTER SPUR', text: 'Palet Truk 1 meluncur di rel transfer baja menuju Ruang Karantina', subtext: 'Jalur isolasi bebas hambatan berkecepatan 1.5 m/s dengan perlindungan rel pengaman', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(14.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. MASUK PINTU RUANG KARANTINA', text: 'Palet Truk 1 meluncur melewati pintu masuk Ruang Karantina (3B)', subtext: 'Menembus tirai PVC memasuki ruangan inspeksi bertekanan negatif', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(22.0, 0.45, -16.5), step: 3, stage: 'quarantine', title: '3B. MEJA PEMERIKSAAN SEKUNDER', text: 'Palet Truk 1 tiba di Meja Pemeriksaan Fisik Sekunder', subtext: 'Petugas AVSEC & Teknisi Forensik bersiap melakukan uji usap ETD', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(24.2, 0.70, -16.5), step: 3, stage: 'quarantine', title: '3B. 🛑 STATUS: SUSPECT & HOLD', text: '🛑 STATUS: SUSPECT & HOLD! DILARANG KERAS ke Pesawat!', subtext: 'Kargo ditahan dalam lemari brankas bukti. Laporan insiden diterbitkan.', isUld: false, color: '#EF4444' }
            ];
        }
        // UNIT 1: Truk 1 (Dock 1, X = -26) -> Feeder -> Master Trunk -> RFID Portal -> Header -> X-Ray Line 1 -> Collector -> Koridor Tengah -> Meja Caster Build-up -> Scale -> Gate -> High-Loader -> Boeing 777F (Palka Depan)
        return [
            // 0 - 3: TAHAP 1 - BONGKAR TRUK 1 & FEEDER (X = -26.0)
            { pos: new THREE.Vector3(-26.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 1', text: '[PALET 1] Kargo dibongkar serentak dari bak Truk 1 (Dermaga 01)', subtext: 'Koli pertama diverifikasi jadwal & dibongkar serentak dari Truk 1', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-26.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 1', text: '[PALET 1] Meluncur di jembatan dock leveler baja Dermaga 1', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-26.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 1', text: '[PALET 1] Meluncur di jalur pengumpan feeder conveyor Dermaga 1', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-26.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 1] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Membelok ke barat memimpin antrean menuju Gerbang RFID', isUld: false, color: '#3B82F6' },

            // 4 - 6: TAHAP 2 - AIDC RFID SCAN PORTAL (LOKASI 2: X = -28.0, Z = -27.0)
            { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 1] Membelok ke selatan masuk jalur pemindaian RFID Portal', subtext: 'Memimpin antrean ke gantry AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 1] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC: (00) 08901234567890128 terverifikasi valid di CMS', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 1] Tiba di Header Distribusi (Z = -24) berbelok ke timur', subtext: 'Membuka rute percabangan menuju 3 Mesin X-Ray AVSEC', isUld: false, color: '#F59E0B' },

            // 7 - 11: TAHAP 3 - PEMERIKSAAN X-RAY LINE 1 (X = -13.0)
            { pos: new THREE.Vector3(-20.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. HEADER DISTRIBUSI KE TIMUR', text: '[PALET 1] Meluncur di rel header pembagi menuju X-Ray Line 1', subtext: 'Mengalir tenang pada kecepatan stabil 1.8 m/s', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-13.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 1', text: '[PALET 1] Tiba di percabangan Line 1 membelok ke infeed tunnel', subtext: 'Sistem pengarah otomatis membelokkan koli ke Line 1', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-13.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. MASUK TEROWONGAN LINE 1', text: '[PALET 1] Masuk terowongan Dual-View X-Ray Screening Line 1', subtext: 'Pemindaian keamanan fisik sudut horizontal & vertikal 160kV', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-13.0, 0.35, -17.0), step: 3, stage: 'xray', title: '3. PEMINDAIAN DUAL-VIEW LINE 1', text: '[PALET 1] Pemindaian keamanan fisik Line 1 berlangsung simultan', subtext: 'Algoritma AI menganalisis kerapatan atom Z-effective: AMAN', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-13.0, 0.35, -13.5), step: 3, stage: 'xray', title: '3. OUTFEED LINE 1 (CLEARED)', text: '[PALET 1] Inspeksi Line 1 lolos sempurna: Status CLEARED', subtext: 'Cargo Security Declaration (CSD) resmi diterbitkan', isUld: false, color: '#F59E0B' },

            // 12 - 16: TAHAP 4 - COLLECTOR, KORIDOR TENGAH & WORKSTATION BUILD-UP
            { pos: new THREE.Vector3(-13.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. TIBA DI REL PENGUMPUL', text: '[PALET 1] Tiba di Rel Pengumpul (Collector Conveyor Z = -10)', subtext: 'Membelok ke timur memimpin antrean menuju koridor tengah', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(-6.5, 0.35, -10.0), step: 4, stage: 'storage', title: '4. REL PENGUMPUL KE TIMUR', text: '[PALET 1] Meluncur di rel pengumpul memimpin antrean ke koridor tengah', subtext: 'Mengalir halus menuju persimpangan koridor tengah', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. MASUK KORIDOR TENGAH', text: '[PALET 1] Membelok ke selatan masuk ke koridor tengah terminal', subtext: 'Memimpin jalur tengah menuju area perakitan kargo', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -1.0), step: 4, stage: 'storage', title: '4. ANTREAN CENTRAL STORAGE', text: '[PALET 1] Meluncur di staging area Central Storage Flight GA-882', subtext: 'Penataan kargo berurutan sesuai Flight GA-882', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.55, 8.0), step: 4, stage: 'storage', title: '4. BUILD-UP: DIRAKIT KE ULD AKE', text: '[PALET 1] Koli disusun & dikunci ke Kontainer ULD AKE di meja caster', subtext: 'Transformasi: Kargo selesai dirakit menjadi Kontainer ULD Pesawat', isUld: true, color: '#10B981' },

            // 17 - 20: TAHAP 5 - OUTFEED & SMART WEIGHING SCALE 15T
            { pos: new THREE.Vector3(12.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ULD 1 MENUJU TIMBANGAN', text: '[PALET 1] Kontainer ULD meluncur di rel transfer memimpin ke timbangan', subtext: 'Keluar dari Central Storage menuju Smart Weighing Station', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(24.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ULD 1 MENDEKATI TIMBANGAN', text: '[PALET 1] Mendekati platform timbangan lantai 15 Ton', subtext: 'Rel roller otomatis mengatur laju masuk ke timbangan', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(35.0, 0.45, 8.0), step: 5, stage: 'scale', title: '5. PENIMBANGAN ULD LANTAI 15T', text: '[PALET 1] Ditimbang di Smart Scale: 1,580 kg (Toleransi PASS)', subtext: 'Deviasi +0.06% (Toleransi e-AWB PASS) -> Izin Airside OK', isUld: true, isWeighing: true, color: '#A855F7' },
            { pos: new THREE.Vector3(44.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. KELUAR GERBANG AIRSIDE #1', text: '[PALET 1] Meluncur keluar melewati Gerbang Kargo Airside #1', subtext: 'Pintu gerbang terbuka menghubungkan terminal ke apron', isUld: true, color: '#BAE9F4' },

            // 21 - 25: TAHAP 6 - HIGH-LOADER ELEVATOR, BRIDGE & BOEING 777F MAIN HOLD
            { pos: new THREE.Vector3(53.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. MASUK PLATFORM HIGH-LOADER', text: '[PALET 1] Kontainer ULD berpindah ke platform Cargo High-Loader', subtext: 'Platform menerima ULD 1 dari rel transfer sisi gerbang apron', isUld: true, isHighLoader: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(53.0, 3.85, 8.0), step: 6, stage: 'loading', title: '6. ELEVATOR HIGH-LOADER NAIK (3.85m)', text: '[PALET 1] Platform elevator naik presisi setinggi pintu pesawat (3.85m)', subtext: 'Sistem hidrolik mengangkat ULD ke level lantai palka 777F', isUld: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(57.5, 3.85, 8.0), step: 6, stage: 'loading', title: '6. TRANSFER JEMBATAN DOCKING', text: '[PALET 1] ULD 1 meluncur di jembatan penghubung High-Loader ke pesawat', subtext: 'Roller bermotor PDU menggerakkan kontainer melintasi jembatan docking', isUld: true, isHighLoaderBridge: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(61.15, 3.85, 8.0), step: 6, stage: 'loading', title: '6. MELUNCUR MASUK PINTU PALKA', text: '[PALET 1] ULD 1 meluncur melewati ambang pintu kargo Boeing 777F', subtext: 'Melewati pintu kargo utama masuk ke dek kargo utama yang terang benderang', isUld: true, isLoaded: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(63.8, 3.85, 11.2), step: 6, stage: 'loading', title: '6. DIMUAT KE BOEING 777F (DEPARTED)', text: '[PALET 1] ULD 1 terkunci aman di palka depan Boeing 777F!', subtext: 'Kunci lantai kargo aktif. High-Loader turun menjemput ULD 2.', isUld: true, isLoaded: true, color: '#BAE9F4' }
        ];
    } else if (truckNum === 2) {
        if (scenario === 'suspect') {
            // Skenario Suspect Khusus Truk 2: Terdeteksi Anomali di Line 2 -> Dialihkan ke Karantina (3B)
            return [
                // 0 - 3: TAHAP 1 - BONGKAR TRUK 2 & FEEDER
                { pos: new THREE.Vector3(0.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 2', text: '[PALET 2] Kargo dibongkar serentak dari bak Truk 2 (Dermaga 02)', subtext: 'Koli kedua diverifikasi jadwal & dibongkar serentak dari Truk 2', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(0.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 2', text: '[PALET 2] Meluncur di jembatan dock leveler baja Dermaga 2', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(0.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 2', text: '[PALET 2] Meluncur di jalur pengumpan feeder conveyor Dermaga 2', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(0.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 2] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Meluncur ke arah barat mengantri tertib di belakang Palet 1', isUld: false, color: '#3B82F6' },

                // 4 - 6: TAHAP 2 - AIDC RFID SCAN PORTAL
                { pos: new THREE.Vector3(-14.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELUNCUR DI REL TRUNK', text: '[PALET 2] Meluncur di rel trunk barat mengantri di belakang Palet 1', subtext: 'Kecepatan konveyor stabil 1.8 m/s menuju gerbang RFID', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 2] Tiba di belokan RFID berbelok ke selatan mengikuti Palet 1', subtext: 'Memasuki antrean infeed AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
                { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 2] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC: (00) 08901234567890129 terverifikasi valid di CMS', isUld: false, color: '#1E4E79' },

                // 7 - 11: TAHAP 3 - X-RAY LINE 2 ANOMALI & DIVERTER
                { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 2] Keluar RFID ke Header Distribusi berbelok ke timur menuju Line 2', subtext: 'Sistem rute memandu palet menuju mesin X-Ray Line 2', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-16.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. HEADER DISTRIBUSI KE LINE 2', text: '[PALET 2] Meluncur di rel header melewati Line 1 menuju Line 2', subtext: 'Sensor optik memandu palet mendekati terowongan inspeksi', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-5.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 2', text: '[PALET 2] Tiba di percabangan Line 2 membelok ke infeed tunnel', subtext: 'Di infeed roller bed mendekati tirai timbal Line 2', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-5.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. INFEED BED X-RAY LINE 2', text: '[PALET 2] Masuk ke terowongan Dual-View X-Ray Screening Line 2', subtext: 'Sensor AVSEC mendeteksi indikasi zat tidak terdaftar', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-5.0, 0.35, -17.0), step: 3, stage: 'xray', title: '3. ⚠️ ANOMALI TERDETEKSI DI LINE 2!', text: '⚠️ PERINGATAN X-RAY LINE 2: Terdeteksi Anomali Kerapatan Mencurigakan!', subtext: 'Sensor AVSEC membunyikan alarm: Status SUSPECT', isUld: false, color: '#EF4444' },

                // 12 - 24: TAHAP 3B - DIALIHKAN KE RUANG KARANTINA (TERISOLASI)
                { pos: new THREE.Vector3(5.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. DIVERTER SPUR AKTIF', text: '🚨 DIVERTER SPUR AKTIF: Palet 2 otomatis dialihkan ke Karantina', subtext: 'Lengan pengalih mekanis membelokkan palet dari jalur utama', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(14.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. MASUK RUANG KARANTINA', text: 'Palet meluncur melewati pintu masuk Ruang Karantina (3B)', subtext: 'Memasuki ruangan terisolasi khusus penanganan lanjutan', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(21.0, 0.45, -16.5), step: 3, stage: 'quarantine', title: '3B. MEJA PEMERIKSAAN SEKUNDER', text: 'Palet tiba di Meja Pemeriksaan Fisik Sekunder', subtext: 'Petugas AVSEC melakukan inspeksi manual & uji usap ETD', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(24.2, 0.70, -16.5), step: 3, stage: 'quarantine', title: '3B. 🛑 STATUS: SUSPECT & HOLD', text: '🛑 STATUS: SUSPECT & HOLD! DILARANG KERAS ke Pesawat!', subtext: 'Kargo ditahan dalam brankas bukti. Laporan insiden diterbitkan.', isUld: false, color: '#EF4444' }
            ];
        }
        // NORMAL TRUK 2: Masuk Line 2 -> Collector -> Koridor Tengah -> Workstation Caster Bed -> Scale -> Gate -> High-Loader -> Boeing 777F (Palka Tengah)
        return [
            // 0 - 3: TAHAP 1 - BONGKAR TRUK 2 & FEEDER (X = 0.0)
            { pos: new THREE.Vector3(0.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 2', text: '[PALET 2] Kargo dibongkar serentak dari bak Truk 2 (Dermaga 02)', subtext: 'Koli kedua diverifikasi jadwal & dibongkar serentak dari Truk 2', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(0.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 2', text: '[PALET 2] Meluncur di jembatan dock leveler baja Dermaga 2', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(0.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 2', text: '[PALET 2] Meluncur di jalur pengumpan feeder conveyor Dermaga 2', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(0.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 2] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Meluncur ke arah barat mengantri tertib di belakang Palet 1', isUld: false, color: '#3B82F6' },

            // 4 - 6: TAHAP 2 - AIDC RFID SCAN PORTAL
            { pos: new THREE.Vector3(-14.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELUNCUR DI REL TRUNK', text: '[PALET 2] Meluncur di rel trunk barat mengantri di belakang Palet 1', subtext: 'Kecepatan konveyor stabil 1.8 m/s menuju gerbang RFID', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 2] Tiba di belokan RFID berbelok ke selatan mengikuti Palet 1', subtext: 'Memasuki antrean infeed AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 2] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC: (00) 08901234567890129 terverifikasi valid di CMS', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 2] Keluar RFID ke Header Distribusi berbelok ke timur menuju Line 2', subtext: 'Sistem rute memandu palet menuju mesin X-Ray Line 2', isUld: false, color: '#F59E0B' },

            // 7 - 11: TAHAP 3 - PEMERIKSAAN X-RAY LINE 2 (X = -5.0)
            { pos: new THREE.Vector3(-16.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. HEADER DISTRIBUSI KE LINE 2', text: '[PALET 2] Meluncur di rel header melewati Line 1 menuju Line 2', subtext: 'Aliran konveyor membagi beban kargo secara cerdas', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-5.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 2', text: '[PALET 2] Tiba di percabangan Line 2 membelok ke infeed tunnel', subtext: 'Membelok ke selatan masuk jalur infeed mesin Line 2', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-5.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. INFEED BED X-RAY LINE 2', text: '[PALET 2] Di infeed roller bed mendekati tirai timbal Line 2', subtext: 'Meluncur berbarengan di samping Palet 1 dan Palet 3', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-5.0, 0.35, -17.0), step: 3, stage: 'xray', title: '3. PEMINDAIAN DUAL-VIEW LINE 2', text: '[PALET 2] Pemindaian keamanan fisik Line 2 berlangsung simultan', subtext: 'Algoritma AI menganalisis kerapatan atom Z-effective: AMAN', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(-5.0, 0.35, -13.5), step: 3, stage: 'xray', title: '3. OUTFEED LINE 2 (CLEARED)', text: '[PALET 2] Inspeksi Line 2 lolos sempurna: Status CLEARED', subtext: 'Cargo Security Declaration (CSD) resmi diterbitkan', isUld: false, color: '#F59E0B' },

            // 12 - 16: TAHAP 4 - COLLECTOR, KORIDOR TENGAH & CENTRAL WORKSTATION
            { pos: new THREE.Vector3(-5.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. TIBA DI REL PENGUMPUL', text: '[PALET 2] Tiba di Rel Pengumpul mengantri di belakang Palet 1', subtext: 'Mengalir ke timur menuju persimpangan koridor tengah', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(-2.5, 0.35, -10.0), step: 4, stage: 'storage', title: '4. ANTREAN REL PENGUMPUL', text: '[PALET 2] Mengantri di rel pengumpul mendekati koridor tengah', subtext: 'Jarak antrean terjaga presisi di belakang Palet 1', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. MASUK KORIDOR TENGAH', text: '[PALET 2] Masuk ke koridor tengah terminal mengantri di belakang Palet 1', subtext: 'Menyatu dalam antrean rapi mengalir ke koridor tengah', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -7.5), step: 4, stage: 'storage', title: '4. ANTREAN CENTRAL STORAGE', text: '[PALET 2] Mengantri 6.5m di belakang Palet 1 di Central Storage', subtext: 'Penataan kargo berurutan sesuai Flight GA-882', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, 1.5), step: 4, stage: 'storage', title: '4. ANTREAN WORKSTATION BUFFER', text: '[PALET 2] Mengantri 6.5m di belakang meja caster perakitan ULD', subtext: 'Menunggu Palet 1 selesai dirakit sebelum maju ke meja caster', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.55, 8.0), step: 4, stage: 'storage', title: '4. BUILD-UP: DIRAKIT KE ULD AKE', text: '[PALET 2] Koli disusun & dikunci ke Kontainer ULD AKE di meja caster', subtext: 'Transformasi: Kargo selesai dirakit menjadi Kontainer ULD Pesawat', isUld: true, color: '#10B981' },

            // 17 - 20: TAHAP 4 & 5 - BUILD-UP & OUTFEED TO SCALE
            { pos: new THREE.Vector3(12.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ULD 2 MENUJU TIMBANGAN', text: '[PALET 2] Kontainer ULD 2 meluncur di rel transfer menuju Timbangan', subtext: 'Keluar dari Central Storage menuju Smart Weighing Station', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(23.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ANTREAN TIMBANGAN ULD 15T', text: '[PALET 2] Antre tepat di infeed platform Smart Scale 15T', subtext: 'Menjaga jarak aman di belakang ULD 1 yang sedang ditimbang', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(35.0, 0.45, 8.0), step: 5, stage: 'scale', title: '5. PENIMBANGAN ULD LANTAI 15T', text: '[PALET 2] Ditimbang di Smart Scale: 1,578 kg (Toleransi PASS)', subtext: 'Deviasi +0.05% (Toleransi e-AWB PASS) -> Izin Airside OK', isUld: true, isWeighing: true, color: '#A855F7' },
            { pos: new THREE.Vector3(44.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. MENUNGGU DI GERBANG AIRSIDE #1', text: '[PALET 2] ULD 2 berhenti di Gerbang Airside: Menunggu giliran loading', subtext: 'Menunggu High-Loader memuat ULD 1 dan kembali turun ke lantai apron', isUld: true, color: '#BAE9F4', isAirsideWait: true },

            // 21 - 25: TAHAP 6 - AIRSIDE GATE, HIGH-LOADER, BRIDGE & BOEING 777F
            { pos: new THREE.Vector3(53.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. MASUK PLATFORM HIGH-LOADER', text: '[PALET 2] ULD 2 berpindah ke platform Cargo High-Loader', subtext: 'Platform menerima ULD 2 setelah menurunkan platform ke lantai', isUld: true, isHighLoader: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(53.0, 3.85, 8.0), step: 6, stage: 'loading', title: '6. ELEVATOR HIGH-LOADER NAIK (3.85m)', text: '[PALET 2] Platform elevator mengangkat ULD 2 setinggi pintu pesawat (3.85m)', subtext: 'ULD 3 mengantri di gerbang menunggu giliran berikutnya', isUld: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(57.5, 3.85, 8.0), step: 6, stage: 'loading', title: '6. TRANSFER JEMBATAN DOCKING', text: '[PALET 2] ULD 2 meluncur di jembatan penghubung High-Loader ke pesawat', subtext: 'Roller bermotor PDU memandu kontainer ke pintu palka 777F', isUld: true, isHighLoaderBridge: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(61.15, 3.85, 8.0), step: 6, stage: 'loading', title: '6. MELUNCUR MASUK PINTU PALKA', text: '[PALET 2] ULD 2 meluncur melewati jembatan transfer masuk ke Boeing 777F', subtext: 'Roller bermotor mendorong ULD 2 ke kompartemen tengah palka', isUld: true, isLoaded: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(63.8, 3.85, 8.0), step: 6, stage: 'loading', title: '6. DIMUAT KE BOEING 777F (DEPARTED)', text: '[PALET 2] ULD 2 terkunci aman di palka tengah Boeing 777F!', subtext: 'Palka Tengah Terisi. High-Loader turun menjemput ULD 3.', isUld: true, isLoaded: true, color: '#BAE9F4' }
        ];
    } else {
        // UNIT 3: Truk 3 (Dock 3, X = 26)
        // Truk 3 beroperasi dengan skenario Suspect (Karantina) bila mode suspect aktif ATAU jika mode Truk 3 dipilih
        if (scenario === 'suspect' || (currentTruckMode === 3 && scenario !== 'normal')) {
            // Skenario Suspect Truk 3: Terdeteksi Anomali di Line 3 -> Dialihkan ke Karantina (3B)
            return [
                // 0 - 3: TAHAP 1 - BONGKAR TRUK 3 & FEEDER (X = 26.0)
                { pos: new THREE.Vector3(26.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 3', text: '[PALET 3] Kargo dibongkar dari bak Truk 3 (Dermaga 03)', subtext: 'Koli ketiga diverifikasi jadwal TAS & dibongkar dari Truk 3', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(26.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 3', text: '[PALET 3] Meluncur di jembatan dock leveler baja Dermaga 3', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(26.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 3', text: '[PALET 3] Meluncur di jalur pengumpan feeder conveyor Dermaga 3', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(26.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 3] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Meluncur ke arah barat menuju portal pemindai RFID', isUld: false, color: '#3B82F6' },

                // 4 - 8: TAHAP 1 & 2 - REL TRUNK MENUJU RFID PORTAL
                { pos: new THREE.Vector3(13.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELUNCUR DI REL TRUNK', text: '[PALET 3] Meluncur di rel trunk barat melewati Dermaga 2', subtext: 'Kecepatan konveyor stabil 1.8 m/s menuju gerbang RFID', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(0.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELINTASI DERMAGA 2', text: '[PALET 3] Meluncur di rel trunk barat melewati Dermaga 2', subtext: 'Mengalir di rel konveyor penerimaan terpadu', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-14.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. REL TRUNK DERMAGA 1', text: '[PALET 3] Melintasi rel trunk di depan Dermaga 1', subtext: 'Mendekati belokan masuk scan portal AIDC RFID', isUld: false, color: '#3B82F6' },
                { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 3] Tiba di belokan RFID berbelok ke selatan', subtext: 'Memasuki antrean infeed AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
                { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 3] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC: (00) 08901234567890130 terverifikasi di Cargo System', isUld: false, color: '#1E4E79' },

                // 9 - 13: TAHAP 3 - HEADER DISTRIBUSI & X-RAY LINE 3
                { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 3] Keluar RFID ke Header Distribusi berbelok ke timur menuju Line 3', subtext: 'Sistem rute memandu palet menuju mesin pemindai Line 3', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(-12.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. HEADER DISTRIBUSI KE LINE 3', text: '[PALET 3] Meluncur di rel header melewati Line 1 & 2 menuju Line 3', subtext: 'Sensor optik memandu palet mendekati terowongan Line 3', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(3.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 3', text: '[PALET 3] Tiba di percabangan Line 3 membelok ke infeed tunnel', subtext: 'Membelok ke selatan masuk jalur infeed mesin Line 3', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(3.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. MASUK TEROWONGAN LINE 3', text: '[PALET 3] Masuk ke terowongan Dual-View X-Ray Screening Line 3', subtext: 'Pemindaian sinar-X ganda 160kV sudut horizontal & vertikal', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(3.0, 0.35, -17.25), step: 3, stage: 'xray', title: '3. ⚠️ ANOMALI TERDETEKSI DI LINE 3!', text: '⚠️ PERINGATAN X-RAY LINE 3: Terdeteksi Anomali Kerapatan & Bahan Berbahaya!', subtext: 'Sensor AVSEC mendeteksi indikasi zat terlarang! Status: SUSPECT & HOLD', isUld: false, color: '#EF4444' },

                // 14 - 19: TAHAP 3B - DIVERTER SPUR & RUANG KARANTINA (Jalur Lurus Z = -16.50)
                { pos: new THREE.Vector3(3.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. DIVERTER SPUR LINE 3 AKTIF', text: '🚨 DIVERTER SPUR AKTIF: Palet Truk 3 otomatis dialihkan ke Karantina!', subtext: 'Lengan pendorong pneumatik berkecepatan tinggi aktif mendorong palet ke jalur isolasi', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(4.8, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. DIALIHKAN KE JALUR REJECT', text: 'Palet Truk 3 berbelok 90° masuk rel transfer rol Karantina', subtext: 'Meninggalkan jalur utama dan meluncur di rel khusus kargo suspect', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(8.5, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. REL TRANSFER DIVERTER SPUR', text: 'Palet Truk 3 meluncur di rel transfer baja menuju Ruang Karantina', subtext: 'Jalur isolasi bebas hambatan berkecepatan 1.5 m/s dengan perlindungan rel pengaman', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(11.5, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. MENDEKATI GERBANG ISOLASI', text: 'Palet melintasi portal gantry pengawasan kargo berbahaya', subtext: 'Sensor verifikasi memvalidasi barcode kargo masuk zona dekontaminasi', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(14.0, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. MASUK PINTU RUANG KARANTINA', text: 'Palet Truk 3 meluncur melewati pintu masuk Ruang Karantina (3B)', subtext: 'Menembus tirai PVC memasuki ruangan inspeksi bertekanan negatif', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(18.5, 0.35, -16.5), step: 3, stage: 'quarantine', title: '3B. KONVEYOR INSPEKSI INTERNAL', text: 'Palet meluncur di konveyor internal ruang karantina', subtext: 'Mendekati meja pemeriksaan sekunder untuk penanganan forensik', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(22.0, 0.45, -16.5), step: 3, stage: 'quarantine', title: '3B. MEJA PEMERIKSAAN SEKUNDER', text: 'Palet Truk 3 tiba di Meja Pemeriksaan Fisik Sekunder', subtext: 'Petugas AVSEC & Teknisi Forensik bersiap melakukan uji usap ETD', isUld: false, color: '#EF4444' },
                { pos: new THREE.Vector3(24.2, 0.70, -16.5), step: 3, stage: 'quarantine', title: '3B. 🛑 STATUS: SUSPECT & HOLD', text: '🛑 STATUS: SUSPECT & HOLD! DILARANG KERAS ke Pesawat!', subtext: 'Kargo ditahan dalam lemari brankas bukti. Laporan insiden diterbitkan.', isUld: false, color: '#EF4444' }
            ];
        }

        // UNIT 3 NORMAL: Truk 3 (Dock 3, X = 26) -> Feeder -> Master Trunk -> RFID Portal -> Header -> X-Ray Line 3 -> Collector -> Koridor Tengah -> Workstation Caster Bed -> Scale -> Gate -> High-Loader -> Boeing 777F (Palka Belakang)
        return [
            // 0 - 3: TAHAP 1 - BONGKAR TRUK 3 & FEEDER (X = 26.0)
            { pos: new THREE.Vector3(26.0, 0.55, -38.5), step: 1, stage: 'dock', title: '1. BONGKAR DARI TRUK 3', text: '[PALET 3] Kargo dibongkar serentak dari bak Truk 3 (Dermaga 03)', subtext: 'Koli ketiga diverifikasi jadwal & dibongkar serentak dari Truk 3', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(26.0, 0.50, -35.5), step: 1, stage: 'dock', title: '1. DOCK LEVELER 3', text: '[PALET 3] Meluncur di jembatan dock leveler baja Dermaga 3', subtext: 'Menghubungkan lantai bak truk langsung ke jalur konveyor', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(26.0, 0.35, -33.0), step: 1, stage: 'dock', title: '1. FEEDER CONVEYOR 3', text: '[PALET 3] Meluncur di jalur pengumpan feeder conveyor Dermaga 3', subtext: 'Sensor optik mendeteksi aliran kargo masuk dermaga', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(26.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MASTER RECEIVING TRUNK', text: '[PALET 3] Bergabung ke rel penerimaan utama (Trunk Z = -31)', subtext: 'Meluncur ke arah barat mengantri tertib di belakang Palet 2', isUld: false, color: '#3B82F6' },

            // 4 - 6: TAHAP 2 - AIDC RFID SCAN PORTAL
            { pos: new THREE.Vector3(13.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELUNCUR DI REL TRUNK', text: '[PALET 3] Meluncur di rel trunk barat mengantri di belakang Palet 2', subtext: 'Kecepatan konveyor stabil 1.8 m/s menuju gerbang RFID', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(0.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. MELINTASI DERMAGA 2', text: '[PALET 3] Meluncur di rel trunk barat melewati Dermaga 2', subtext: 'Mengalir beriringan dalam antrean konveyor terpadu', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-14.0, 0.35, -31.0), step: 1, stage: 'dock', title: '1. REL TRUNK DERMAGA 1', text: '[PALET 3] Melintasi rel trunk di depan Dermaga 1', subtext: 'Mengalir beriringan dalam antrean konveyor terpadu', isUld: false, color: '#3B82F6' },
            { pos: new THREE.Vector3(-28.0, 0.35, -31.0), step: 2, stage: 'rfid', title: '2. BELOKAN PORTAL RFID', text: '[PALET 3] Tiba di belokan RFID berbelok ke selatan mengikuti Palet 2', subtext: 'Memasuki antrean infeed AIDC RFID Scan Portal (Lokasi 2)', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -27.0), step: 2, stage: 'rfid', title: '2. SCANNING RFID PORTAL', text: '[PALET 3] Tag GS1 SSCC 18-digit terdeteksi di Portal RFID!', subtext: 'SSCC: (00) 08901234567890130 terverifikasi valid di CMS', isUld: false, color: '#1E4E79' },
            { pos: new THREE.Vector3(-28.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. MASUK HEADER DISTRIBUSI', text: '[PALET 3] Keluar RFID ke Header Distribusi berbelok ke timur menuju Line 3', subtext: 'Sistem rute memandu palet menuju mesin X-Ray Line 3', isUld: false, color: '#F59E0B' },

            // 7 - 11: TAHAP 3 - PEMERIKSAAN X-RAY LINE 3 (X = 3.0)
            { pos: new THREE.Vector3(-12.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. HEADER DISTRIBUSI KE LINE 3', text: '[PALET 3] Meluncur di rel header melewati Line 1 & 2 menuju Line 3', subtext: 'Aliran konveyor membagi beban kargo secara cerdas', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(3.0, 0.35, -24.0), step: 3, stage: 'xray', title: '3. PERCABANGAN X-RAY LINE 3', text: '[PALET 3] Tiba di percabangan Line 3 membelok ke infeed tunnel', subtext: 'Membelok ke selatan masuk jalur infeed mesin Line 3', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(3.0, 0.35, -20.0), step: 3, stage: 'xray', title: '3. MASUK TEROWONGAN LINE 3', text: '[PALET 3] Masuk terowongan Dual-View X-Ray Screening Line 3', subtext: 'Pemindaian keamanan fisik sudut horizontal & vertikal 160kV: AMAN', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(3.0, 0.35, -17.0), step: 3, stage: 'xray', title: '3. PEMINDAIAN DUAL-VIEW LINE 3', text: '[PALET 3] Pemindaian keamanan fisik Line 3 berlangsung serentak', subtext: 'Algoritma AI menganalisis kerapatan atom Z-effective: AMAN', isUld: false, color: '#F59E0B' },
            { pos: new THREE.Vector3(3.0, 0.35, -13.5), step: 3, stage: 'xray', title: '3. OUTFEED LINE 3 (CLEARED)', text: '[PALET 3] Inspeksi Line 3 lolos sempurna: Status CLEARED', subtext: 'Cargo Security Declaration (CSD) resmi diterbitkan', isUld: false, color: '#F59E0B' },

            // 12 - 16: TAHAP 4 - COLLECTOR, KORIDOR TENGAH & CENTRAL WORKSTATION
            { pos: new THREE.Vector3(3.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. TIBA DI REL PENGUMPUL', text: '[PALET 3] Tiba di Rel Pengumpul mengantri di belakang Palet 2', subtext: 'Mengalir ke barat menuju persimpangan koridor tengah', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -10.0), step: 4, stage: 'storage', title: '4. MASUK KORIDOR TENGAH', text: '[PALET 3] Membelok ke koridor tengah mengantri di belakang Palet 2', subtext: 'Penataan kargo berurutan sesuai Flight GA-882', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, -5.0), step: 4, stage: 'storage', title: '4. ANTREAN CENTRAL STORAGE', text: '[PALET 3] Mengantri 6.5m di belakang Palet 2 di Central Storage', subtext: 'Penataan kargo berurutan sesuai Flight GA-882', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.35, 1.5), step: 4, stage: 'storage', title: '4. ANTREAN WORKSTATION BUFFER', text: '[PALET 3] Mendekati meja caster build-up di belakang Palet 2', subtext: 'Persiapan kargo dirakit ke kontainer bersertifikasi IATA', isUld: false, color: '#10B981' },
            { pos: new THREE.Vector3(0.0, 0.55, 8.0), step: 4, stage: 'storage', title: '4. BUILD-UP: DIRAKIT KE ULD AKE', text: '[PALET 3] Koli disusun & dikunci ke Kontainer ULD AKE di meja caster', subtext: 'Transformasi: Kargo selesai dirakit menjadi Kontainer ULD Pesawat', isUld: true, color: '#10B981' },

            // 17 - 20: TAHAP 4 & 5 - BUILD-UP & OUTFEED TO SCALE
            { pos: new THREE.Vector3(12.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ULD 3 MENUJU TIMBANGAN', text: '[PALET 3] Kontainer ULD 3 meluncur di rel transfer menuju Timbangan', subtext: 'Keluar dari Central Storage menuju Smart Weighing Station', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(23.0, 0.55, 8.0), step: 5, stage: 'scale', title: '5. ANTREAN TIMBANGAN ULD 15T', text: '[PALET 3] Antre di rel transfer mendekati timbangan 15T', subtext: 'Menjaga jarak aman di belakang ULD 2', isUld: true, color: '#A855F7' },
            { pos: new THREE.Vector3(35.0, 0.45, 8.0), step: 5, stage: 'scale', title: '5. PENIMBANGAN ULD LANTAI 15T', text: '[PALET 3] Ditimbang di Smart Scale: 1,582 kg (Toleransi PASS)', subtext: 'Deviasi +0.07% (Toleransi e-AWB PASS) -> Izin Airside OK - Menunggu di Timbangan', isUld: true, isWeighing: true, color: '#A855F7', isScaleWait: true },
            { pos: new THREE.Vector3(44.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. MENUNGGU DI GERBANG AIRSIDE #1', text: '[PALET 3] ULD 3 berhenti di Gerbang Airside: Menunggu giliran loading', subtext: 'Menunggu High-Loader memuat ULD 2 dan kembali turun ke lantai apron', isUld: true, color: '#BAE9F4', isAirsideWait: true },

            // 21 - 25: TAHAP 6 - AIRSIDE GATE, HIGH-LOADER, BRIDGE & BOEING 777F
            { pos: new THREE.Vector3(53.0, 0.55, 8.0), step: 6, stage: 'loading', title: '6. MASUK PLATFORM HIGH-LOADER', text: '[PALET 3] ULD 3 berpindah ke platform Cargo High-Loader', subtext: 'Platform menerima ULD 3 setelah menurunkan platform ke lantai', isUld: true, isHighLoader: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(53.0, 3.85, 8.0), step: 6, stage: 'loading', title: '6. ELEVATOR HIGH-LOADER NAIK (3.85m)', text: '[PALET 3] Platform elevator mengangkat ULD 3 setinggi pintu pesawat (3.85m)', subtext: 'ULD 3 siap didorong masuk melengkapi seluruh muatan GA-882', isUld: true, isElevating: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(57.5, 3.85, 8.0), step: 6, stage: 'loading', title: '6. TRANSFER JEMBATAN DOCKING', text: '[PALET 3] ULD 3 meluncur di jembatan penghubung High-Loader ke pesawat', subtext: 'Roller bermotor PDU mendorong kontainer melintasi jembatan docking', isUld: true, isHighLoaderBridge: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(61.15, 3.85, 8.0), step: 6, stage: 'loading', title: '6. MELUNCUR MASUK PINTU PALKA', text: '[PALET 3] ULD 3 meluncur melewati jembatan transfer masuk ke Boeing 777F', subtext: 'Roller bermotor mendorong ULD 3 ke kompartemen belakang palka', isUld: true, isLoaded: true, color: '#BAE9F4' },
            { pos: new THREE.Vector3(63.8, 3.85, 4.8), step: 6, stage: 'loading', title: '6. DIMUAT KE BOEING 777F (DEPARTED)', text: '[PALET 3] ULD 3 terkunci aman di palka belakang Boeing 777F!', subtext: '3/3 ULD Selesai Dimuat! e-Loadsheet final valid. Siap lepas landas!', isUld: true, isLoaded: true, color: '#BAE9F4' }
        ];
    }
}

// Inisialisasi waypoints dan posisi awal untuk ketiga unit kargo truk
cargoUnits.forEach(u => {
    u.waypoints = buildWaypoints(u.truckNum, 'normal');
    if (u.waypoints[0]) u.root.position.copy(u.waypoints[0].pos);
});

const WAYPOINTS_NORMAL = cargoUnits[0].waypoints;
const WAYPOINTS_SUSPECT = buildWaypoints(2, 'suspect');
const WAYPOINTS_SUSPECT_3 = buildWaypoints(3, 'suspect');
let activeWaypoints = cargoUnits[0].waypoints;

function setTruckSource(truckId) {
    if (truckId === 'all') {
        currentTruckMode = 'all';
        isAutoRotateTrucks = false;
        cargoUnits.forEach(u => {
            u.active = true;
            u.root.visible = true;
            u.waypoints = buildWaypoints(u.truckNum, currentScenario);
        });
        activeWaypoints = cargoUnits[0].waypoints;
        updateTruckButtonUI();
        restartFlow();
        addLogEntry('📦📦📦 Simulasi SIMULTAN 3 TRUK AKTIF: 3 paket keluar serentak dari Truk 1, 2, dan 3!');
        return;
    }
    if (truckId === 'auto') {
        currentTruckMode = 'auto';
        isAutoRotateTrucks = true;
        currentTruckNum = 1;
        cargoUnits.forEach(u => {
            const isThis = (u.truckNum === 1);
            u.active = isThis;
            u.root.visible = isThis;
            u.waypoints = buildWaypoints(u.truckNum, currentScenario);
        });
        activeWaypoints = cargoUnits[0].waypoints;
        updateTruckButtonUI();
        restartFlow();
        addLogEntry('🔄 Mode Rotasi Bergantian diaktifkan (Truk 1 → 2 → 3 bergiliran).');
        return;
    }
    const tNum = parseInt(truckId);
    currentTruckMode = tNum;
    isAutoRotateTrucks = false;
    currentTruckNum = tNum;

    // SINKRONISASI SKENARIO:
    // Jika Truk 3 dipilih, otomatis aktifkan Skenario Suspect (Karantina)
    const btnNorm = document.getElementById('btn-scen-normal');
    const btnSusp = document.getElementById('btn-scen-suspect');
    const lblEnd = document.getElementById('label-flow-end');
    if (tNum === 3) {
        currentScenario = 'suspect';
        if (btnSusp) {
            btnSusp.classList.remove('bg-white/10', 'text-rose-300');
            btnSusp.classList.add('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (btnNorm) {
            btnNorm.classList.remove('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.add('bg-white/10', 'text-slate-300');
        }
        if (lblEnd) lblEnd.textContent = 'Karantina';
    } else {
        currentScenario = 'normal';
        if (btnNorm) {
            btnNorm.classList.add('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.remove('bg-white/10', 'text-slate-300');
        }
        if (btnSusp) {
            btnSusp.classList.add('bg-white/10', 'text-rose-300');
            btnSusp.classList.remove('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (lblEnd) lblEnd.textContent = 'Pesawat';
    }

    cargoUnits.forEach(u => {
        const isThis = (u.truckNum === tNum);
        u.active = isThis;
        u.root.visible = isThis;
        u.waypoints = buildWaypoints(u.truckNum, currentScenario);
    });
    activeWaypoints = cargoUnits[tNum - 1].waypoints;
    updateTruckButtonUI();
    restartFlow();
    if (tNum === 3) {
        flyCameraSmooth(new THREE.Vector3(34, 18, -24), new THREE.Vector3(26, 2, -35), 1400);
        addLogEntry('🚨 [TRUK 3 AKTIF] Kargo Truk 3 dibongkar di Dock 3, terdeteksi anomali di X-Ray Line 3, dan dialihkan masuk Ruang Karantina (3B)!');
    } else {
        addLogEntry(`🚚 Simulasi paket dialihkan hanya ke TRUK ${tNum} (Dock 0${tNum}).`);
    }
}

function updateTruckButtonUI() {
    const btnAll = document.getElementById('btn-truck-all');
    if (btnAll) {
        if (currentTruckMode === 'all') {
            btnAll.className = 'w-full py-1.5 px-2 mb-1.5 rounded-lg bg-gradient-to-r from-emerald-600 to-blue-600 text-white font-black text-[10px] border border-emerald-400 flex items-center justify-center gap-1.5 shadow-md shadow-emerald-900/40 transition-all ring-2 ring-emerald-400/50 hover:brightness-110';
            const badgeSpan = btnAll.querySelector('span:last-child');
            if (badgeSpan) badgeSpan.textContent = 'AKTIF';
        } else {
            btnAll.className = 'w-full py-1.5 px-2 mb-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white font-bold text-[10px] border border-white/10 flex items-center justify-center gap-1.5 transition-all';
            const badgeSpan = btnAll.querySelector('span:last-child');
            if (badgeSpan) badgeSpan.textContent = 'PILIH';
        }
    }
    [1, 2, 3].forEach(t => {
        const btn = document.getElementById(`btn-truck-${t}`);
        if (!btn) return;
        if (t === 3 && currentTruckMode === 3) {
            btn.className = 'py-1 px-1 rounded bg-rose-600 text-white font-bold border border-rose-400 text-center transition-all truncate shadow-sm ring-1 ring-rose-300';
        } else if (currentTruckMode === t) {
            btn.className = 'py-1 px-1 rounded bg-[#1E4E79] text-white font-bold border border-sky-400 text-center transition-all truncate shadow-sm ring-1 ring-sky-300';
        } else {
            btn.className = 'py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate';
        }
    });
    const btnAuto = document.getElementById('btn-truck-auto');
    if (btnAuto) {
        if (currentTruckMode === 'auto') {
            btnAuto.className = 'py-1 px-1 rounded bg-blue-600 text-white font-bold border border-sky-400 text-center transition-all truncate shadow-sm ring-1 ring-sky-300';
        } else {
            btnAuto.className = 'py-1 px-1 rounded bg-white/10 hover:bg-white/20 text-white/70 hover:text-white border border-white/10 text-center transition-all truncate';
        }
    }
    const badge = document.getElementById('badge-active-truck');
    if (badge) {
        if (currentTruckMode === 'all') {
            if (currentScenario === 'suspect') {
                badge.textContent = 'Simultan: Truk 1-2 (Pesawat) + Truk 3 (Karantina)';
                badge.className = 'text-[9px] px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 font-bold border border-amber-500/40 animate-pulse';
            } else {
                badge.textContent = '3 Truk Sekaligus (Simultan)';
                badge.className = 'text-[9px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-bold border border-emerald-500/40 animate-pulse';
            }
        } else if (currentTruckMode === 'auto') {
            badge.textContent = `Rotasi (Truk ${currentTruckNum})`;
            badge.className = 'text-[9px] px-1.5 py-0.5 rounded bg-blue-500/20 text-sky-300 font-bold border border-blue-500/40';
        } else if (currentTruckMode === 3) {
            badge.textContent = 'Truk 3 (Suspect → Karantina)';
            badge.className = 'text-[9px] px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300 font-bold border border-rose-500/40 animate-pulse';
        } else {
            badge.textContent = `Truk ${currentTruckMode} Saja`;
            badge.className = 'text-[9px] px-1.5 py-0.5 rounded bg-blue-500/20 text-blue-300 font-bold border border-blue-500/40';
        }
    }
}

function setScenario(scen) {
    currentScenario = scen;
    const btnNorm = document.getElementById('btn-scen-normal');
    const btnSusp = document.getElementById('btn-scen-suspect');
    const lblEnd = document.getElementById('label-flow-end');

    cargoUnits.forEach(u => {
        u.waypoints = buildWaypoints(u.truckNum, currentScenario);
    });
    activeWaypoints = (currentTruckMode === 3 ? cargoUnits[2].waypoints : (currentTruckMode === 2 ? cargoUnits[1].waypoints : cargoUnits[0].waypoints));

    updateTruckButtonUI();

    if (scen === 'suspect') {
        if (btnSusp) {
            btnSusp.classList.remove('bg-white/10', 'text-rose-300');
            btnSusp.classList.add('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (btnNorm) {
            btnNorm.classList.remove('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.add('bg-white/10', 'text-slate-300');
        }
        if (lblEnd) lblEnd.textContent = 'Karantina';

        addLogEntry('⚠️ Skenario Kargo SUSPECT (Tidak Lolos X-Ray) diaktifkan!');
        restartFlow();
        if (currentTruckMode === 3) {
            flyCameraSmooth(new THREE.Vector3(34, 18, -24), new THREE.Vector3(26, 2, -35), 1400);
        } else if (currentTruckMode === 2) {
            flyCameraSmooth(new THREE.Vector3(10, 18, -24), new THREE.Vector3(0, 2, -35), 1400);
        } else {
            flyCameraSmooth(new THREE.Vector3(12, 22, 12), new THREE.Vector3(10, 2, -20), 1300);
        }
    } else {
        if (btnNorm) {
            btnNorm.classList.add('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.remove('bg-white/10', 'text-slate-300');
        }
        if (btnSusp) {
            btnSusp.classList.add('bg-white/10', 'text-rose-300');
            btnSusp.classList.remove('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (lblEnd) lblEnd.textContent = 'Pesawat';

        cargoUnits.forEach(u => {
            u.cBox1.material.color.setHex(0xD97706);
            u.cBox2.material.color.setHex(0xD97706);
            u.mTag.material.color.setHex(0x0CA1AF);
        });
        quarantineAlarmLight.intensity = 0;

        addLogEntry('Alur kargo normal (CLEARED Lolos ke Pesawat) diaktifkan.');
        restartFlow();
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// FUNGSI KHUSUS SIMULASI TRUK 3 MASUK RUANG KARANTINA
// ─────────────────────────────────────────────────────────────────────────────
function simulateTruckQuarantine(truckNum = 3) {
    currentTruckMode = truckNum;
    isAutoRotateTrucks = false;
    currentTruckNum = truckNum;
    currentScenario = 'suspect';

    cargoUnits.forEach(u => {
        const isThis = (u.truckNum === truckNum);
        u.active = isThis;
        u.root.visible = isThis;
        u.waypoints = buildWaypoints(u.truckNum, 'suspect');
    });

    activeWaypoints = cargoUnits[truckNum - 1].waypoints;
    updateTruckButtonUI();

    const btnNorm = document.getElementById('btn-scen-normal');
    const btnSusp = document.getElementById('btn-scen-suspect');
    const lblEnd = document.getElementById('label-flow-end');
    if (btnSusp) {
        btnSusp.classList.remove('bg-white/10', 'text-rose-300');
        btnSusp.classList.add('bg-rose-600', 'text-white', 'shadow-lg');
    }
    if (btnNorm) {
        btnNorm.classList.remove('bg-[#1E4E79]', 'text-white');
        btnNorm.classList.add('bg-white/10', 'text-slate-300');
    }
    if (lblEnd) lblEnd.textContent = 'Karantina';

    restartFlow();

    // Arahkan kamera awal ke Dock truk yang bersangkutan
    if (truckNum === 3) {
        flyCameraSmooth(new THREE.Vector3(34, 18, -24), new THREE.Vector3(26, 2, -35), 1400);
        addLogEntry('🚨 [SIMULASI TRUK 3] Kargo Truk 3 dibongkar di Dock 3, terdeteksi anomali di X-Ray Line 3, dan dialihkan masuk Ruang Karantina (3B)!');
    } else {
        flyCameraSmooth(new THREE.Vector3(10, 18, -24), new THREE.Vector3(0, 2, -35), 1400);
        addLogEntry(`🚨 [SIMULASI TRUK ${truckNum}] Kargo Truk ${truckNum} dibongkar di Dock 0${truckNum}, terdeteksi anomali di X-Ray Line ${truckNum}, dan dialihkan masuk Ruang Karantina (3B)!`);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// INTEGRASI SIMULASI DATABASE LIVE (INPUT FORM -> SIMULASI 3D REAL-TIME)
// ─────────────────────────────────────────────────────────────────────────────
let DB_CARGOS = <?= json_encode($dbCargos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const INITIAL_CARGO_ID = <?= json_encode((string)$selectedCargoId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const INITIAL_XRAY_PARAM = <?= json_encode((string)$initialXrayParam, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let activeDbCargo = null;

function syncLayout3dDbStage(cargo, wp, wpIndex, totalWps) {
    if (!cargo || !cargo.id || cargo._l3dReplayOnly) return;
    if (['LOADED', 'SUSPECT', 'RETURNED_TO_TRUCK'].includes(cargo.status)) {
        cargo._l3dReplayOnly = true;
        return;
    }

    const pushStage = (stageNum, extra = {}) => {
        cargo._l3dQueued = cargo._l3dQueued || {};
        if (cargo._l3dQueued[stageNum]) return;
        if (stageNum < Number(cargo.current_stage || 1)) {
            cargo._l3dQueued[stageNum] = true;
            return;
        }
        cargo._l3dQueued[stageNum] = true;
        cargo._syncChain = (cargo._syncChain || Promise.resolve()).then(async () => {
            if (cargo._l3dReplayOnly) return;
            if (stageNum < Number(cargo.current_stage || 1)) return;
            if (stageNum === 7 && cargo.status === 'LOADED') return;
            try {
                const resp = await fetch('api/simulate.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(Object.assign({ cargo_id: cargo.id, stage: stageNum, action: 'advance' }, extra))
                });
                const res = await resp.json();
                if (res.cargo) {
                    cargo.current_stage = Number(res.cargo.current_stage || cargo.current_stage);
                    cargo.status = res.cargo.status || cargo.status;
                    if (res.cargo.actual_weight_kg) cargo.scale_weight = res.cargo.actual_weight_kg;
                }
                if (res.overload) {
                    cargo._l3dReplayOnly = true;
                    addLogEntry(`⛔ [DB STAGE 6 OVERLOAD] ${cargo.awb_number}: ${res.message || 'Melebihi kapasitas ULD!'}`);
                } else if (res.success) {
                    addLogEntry(`💾 [DB SYNC] ${cargo.awb_number} → Stage ${cargo.current_stage}/7 (${cargo.status})`);
                    if (cargo.status === 'LOADED' || cargo.status === 'SUSPECT') {
                        cargo._l3dReplayOnly = true;
                    }
                }
            } catch (err) {
                console.warn('Layout3D DB sync failed:', err);
            }
        });
    };

    if (!wp || !wp.stage) return;
    const ensureThrough = (maxStage, extraMap = {}) => {
        for (let s = 1; s <= maxStage; s++) {
            pushStage(s, extraMap[s] || {});
        }
    };
    if (wp.stage === 'dock') {
        ensureThrough(1);
    } else if (wp.stage === 'rfid' && wpIndex >= 5) {
        ensureThrough(3);
    } else if (wp.stage === 'quarantine') {
        ensureThrough(4, { 4: { avsec_decision: 'SUSPECT' } });
    } else if (wp.stage === 'storage') {
        ensureThrough(4, { 4: { avsec_decision: 'CLEARED' } });
    } else if (wp.stage === 'scale') {
        ensureThrough(6, { 4: { avsec_decision: 'CLEARED' } });
    } else if (wp.stage === 'loading' && wpIndex >= totalWps - 1) {
        ensureThrough(7, { 4: { avsec_decision: 'CLEARED' } });
    }
}

async function refreshLayout3dCargoList(focusCargoId = '') {
    try {
        const resp = await fetch('api/cargo.php?action=live_queue' + (focusCargoId ? '&cargo_id=' + encodeURIComponent(focusCargoId) : ''));
        const res = await resp.json();
        if (!res.success) return;
        const incoming = [...(res.queue || []), ...(res.priority_item ? [res.priority_item] : [])];
        const sel = document.getElementById('select-db-cargo');
        incoming.forEach(item => {
            if (!DB_CARGOS.some(x => x.id === item.id)) {
                DB_CARGOS.unshift(item);
                if (sel) {
                    const opt = document.createElement('option');
                    opt.value = item.id;
                    opt.textContent = `${item.awb_number} — ${item.description} (${item.truck_plate || 'Truk'})`;
                    sel.insertBefore(opt, sel.children[1] || null);
                }
            }
        });
        if (focusCargoId) {
            applyCargoFromDb(focusCargoId);
        }
    } catch (e) {}
}

function applyCargoFromDb(cargoId) {
    if (!cargoId) {
        activeDbCargo = null;
        const banner = document.getElementById('db-cargo-detail-banner');
        if (banner) banner.style.display = 'none';
        setTruckSource('all');
        addLogEntry('Mengembalikan simulasi ke mode standar multi-truk simultan.');
        return;
    }

    const c = DB_CARGOS.find(item => item.id === cargoId);
    if (!c) return;

    activeDbCargo = c;

    // Tentukan truk mana berdasarkan dock_slot
    let tNum = 1;
    const dockStr = (c.dock_slot || '').toUpperCase();
    if (dockStr.includes('02') || dockStr.includes('2')) tNum = 2;
    else if (dockStr.includes('03') || dockStr.includes('3')) tNum = 3;

    // Tentukan skenario berdasarkan xray_result, status kargo, atau pre-alert cargo_input
    const isSuspect = (c.xray_result === 'SUSPECT' || c.status === 'SUSPECT' || c.pre_alert_xray === 'SUSPECT' || INITIAL_XRAY_PARAM === 'SUSPECT');
    const scenario = isSuspect ? 'suspect' : 'normal';

    // Update Dropdown UI jika belum cocok
    const sel = document.getElementById('select-db-cargo');
    if (sel && sel.value !== cargoId) sel.value = cargoId;

    // Update Banner UI
    const banner = document.getElementById('db-cargo-detail-banner');
    if (banner) {
        banner.style.display = 'block';
        const awbEl = document.getElementById('db-c-awb');
        if (awbEl) awbEl.textContent = c.awb_number;
        const descEl = document.getElementById('db-c-desc');
        if (descEl) descEl.textContent = `${c.description} (${c.declared_weight_kg || 0} kg)`;
        const truckEl = document.getElementById('db-c-truck');
        if (truckEl) truckEl.textContent = `${c.truck_plate || 'Truk ' + tNum} (${c.dock_slot || 'DOCK-0' + tNum})`;
        
        const xrayEl = document.getElementById('db-c-xray');
        const destEl = document.getElementById('db-c-dest');
        if (isSuspect) {
            if (xrayEl) {
                xrayEl.textContent = '⚠️ SUSPECT (BAHAYA)';
                xrayEl.className = 'px-1.5 py-0.5 rounded font-bold text-[8.5px] bg-rose-500/30 text-rose-300 border border-rose-500/50 animate-pulse';
            }
            if (destEl) {
                destEl.textContent = '🛑 Dialihkan ke Ruang Karantina (3B)';
                destEl.className = 'font-bold text-[8.5px] text-rose-400';
            }
        } else {
            if (xrayEl) {
                xrayEl.textContent = '✅ CLEARED (AMAN)';
                xrayEl.className = 'px-1.5 py-0.5 rounded font-bold text-[8.5px] bg-emerald-500/30 text-emerald-300 border border-emerald-500/50';
            }
            if (destEl) {
                destEl.textContent = '✈️ Dimuat ke Palka Boeing 777F';
                destEl.className = 'font-bold text-[8.5px] text-emerald-400';
            }
        }
    }

    // Update Unit Badge 3D (Truk & AWB)
    const targetUnit = cargoUnits[tNum - 1];
    if (targetUnit && targetUnit.badgeObj) {
        targetUnit.badgeObj.draw(c.awb_number, c.truck_plate || `TRUK ${tNum}`);
        targetUnit.badgeObj.texture.needsUpdate = true;
    }

    // Update Floating HUD Billboard di atas paket
    if (cargoHud) {
        const hudColor = isSuspect ? '#EF4444' : '#1E4E79';
        const hudTitle = isSuspect ? `⚠️ ANOMALI: ${c.awb_number}` : `📦 KARGO: ${c.awb_number}`;
        const hudSub = `${c.description} — ${c.truck_plate || 'Truk ' + tNum}`;
        updateCargoHudText(hudTitle, hudSub, hudColor);
    }

    // Aktifkan truk tunggal ini
    currentTruckMode = tNum;
    isAutoRotateTrucks = false;
    currentTruckNum = tNum;
    currentScenario = scenario;

    cargoUnits.forEach(u => {
        const isThis = (u.truckNum === tNum);
        u.active = isThis;
        u.root.visible = isThis;
        u.waypoints = buildWaypoints(u.truckNum, scenario);
    });
    activeWaypoints = cargoUnits[tNum - 1].waypoints;

    updateTruckButtonUI();

    const btnNorm = document.getElementById('btn-scen-normal');
    const btnSusp = document.getElementById('btn-scen-suspect');
    const lblEnd = document.getElementById('label-flow-end');
    if (isSuspect) {
        if (btnSusp) {
            btnSusp.classList.remove('bg-white/10', 'text-rose-300');
            btnSusp.classList.add('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (btnNorm) {
            btnNorm.classList.remove('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.add('bg-white/10', 'text-slate-300');
        }
        if (lblEnd) lblEnd.textContent = 'Karantina';
    } else {
        if (btnNorm) {
            btnNorm.classList.add('bg-[#1E4E79]', 'text-white');
            btnNorm.classList.remove('bg-white/10', 'text-slate-300');
        }
        if (btnSusp) {
            btnSusp.classList.add('bg-white/10', 'text-rose-300');
            btnSusp.classList.remove('bg-rose-600', 'text-white', 'shadow-lg');
        }
        if (lblEnd) lblEnd.textContent = 'Pesawat';
    }

    restartFlow();

    // Arahkan kamera awal ke Dock truk yang bersangkutan
    if (tNum === 3) {
        flyCameraSmooth(new THREE.Vector3(34, 18, -24), new THREE.Vector3(26, 2, -35), 1400);
    } else if (tNum === 2) {
        flyCameraSmooth(new THREE.Vector3(10, 18, -24), new THREE.Vector3(0, 2, -35), 1400);
    } else {
        flyCameraSmooth(new THREE.Vector3(-14, 18, -24), new THREE.Vector3(-26, 2, -35), 1400);
    }

    if (isSuspect) {
        addLogEntry(`🚨 [DATABASE KARGO: ${c.awb_number}] Kargo terindikasi BAHAYA (${c.description}) dari ${c.truck_plate}! Melalui Scan RFID → X-Ray terdeteksi anomali → Masuk Ruang Karantina (3B).`);
    } else {
        addLogEntry(`📦 [DATABASE KARGO: ${c.awb_number}] Kargo AMAN (${c.description}) dari ${c.truck_plate}! Melalui Scan RFID → Lolos X-Ray → Storage → Timbangan ULD → Dimuat ke Pesawat.`);
    }
}

function updateCargoFlow(dt) {
    if (!isFlowActive) return;

    // Kecepatan conveyor murni realistis: 1.8 meter/detik
    const conveyorSpeed = 1.8 * flowVelocity;

    const u1 = cargoUnits[0];
    const u2 = cargoUnits[1];
    const u3 = cargoUnits[2];

    // Cek unit mana yang saat ini sedang aktif di atas platform High-Loader (elevasi / transfer ke palka)
    let unitOnElevator = null;
    let unitTransferring = null;
    cargoUnits.forEach(u => {
        if (!u.active || !u.root.visible) return;
        const curW = u.waypoints[u.wpIdx];
        const nextW = u.waypoints[Math.min(u.waypoints.length - 1, u.wpIdx + 1)];
        // Sedang di platform elevator dan dalam proses naik vertikal
        if (curW && (curW.isElevating || (curW.isHighLoader && nextW && nextW.isElevating))) {
            unitOnElevator = u;
        } else if (u.root.position.x >= 51.0 && u.root.position.x < 55.5 && (u.root.position.y > 0.58 || (curW && curW.isElevating))) {
            unitOnElevator = u;
        }
        // Sedang transfer di jembatan penghubung High-Loader (X antara 55.5 sampai 60.8)
        if (u.root.position.x >= 55.5 && u.root.position.x < 60.8 && u.root.position.y > 3.0) {
            unitTransferring = u;
        }
    });

    // Kontrol pergerakan hidrolik elevator High-Loader
    if (hlElevatorGroup) {
        if (unitOnElevator) {
            // Naik bersama kargo: kunci ketinggian platform tepat sejajar di bawah kargo tanpa desinkronisasi!
            hlElevatorGroup.position.y = THREE.MathUtils.clamp(unitOnElevator.root.position.y, 0.55, 3.85);
        } else if (unitTransferring) {
            // Kargo sedang berjalan di jembatan docking: platform elevator tetap standby di atas (3.85m)
            hlElevatorGroup.position.y = 3.85;
        } else {
            // Elevator kosong (atau kargo sudah masuk palka pesawat X >= 60.8): turun mulus kembali ke level 0.55m
            hlElevatorGroup.position.y = THREE.MathUtils.lerp(hlElevatorGroup.position.y, 0.55, dt * 1.8);
        }

        // Sinkronkan pergerakan dinamis gunting hidrolik (Pantograph Scissors)
        if (typeof window._updateHighLoaderScissors === 'function') {
            window._updateHighLoaderScissors(hlElevatorGroup.position.y);
        }

        // Kedipkan lampu strobe amber di sudut platform elevator saat sedang bergerak naik/turun
        if (window._hlStrobeMeshes && window._hlStrobeMeshes.length) {
            const isMovingElev = Boolean(unitOnElevator || (hlElevatorGroup.position.y > 0.65 && hlElevatorGroup.position.y < 3.80));
            const flashOn = isMovingElev && (Math.sin(Date.now() * 0.02) > 0);
            window._hlStrobeMeshes.forEach(strobe => {
                strobe.material.color.setHex(flashOn ? 0xFBBF24 : 0x78350F);
            });
        }
    }

    const isElevatorDown = (!hlElevatorGroup || hlElevatorGroup.position.y <= 0.62);

    let didAdvance = false;

    // Evaluasi pergerakan ketiga unit kargo
    cargoUnits.forEach((u) => {
        if (!u.active || !u.root.visible) return;

        // Cek apakah unit sudah mencapai titik akhir di dalam palka Boeing 777F
        const isAtEnd = (u.wpIdx >= u.waypoints.length - 1);
        const curWp = u.waypoints[u.wpIdx];
        const nextIdx = Math.min(u.waypoints.length - 1, u.wpIdx + 1);
        const pA = curWp.pos;
        const pB = u.waypoints[nextIdx].pos;
        const segDist = Math.max(0.1, pA.distanceTo(pB));

        let canAdvance = true;

        if (!isAtEnd) {
            // ─────────────────────────────────────────────────────────────
            // ATURAN ANTREAN & MENUNGGU DI SISI UDARA (AIRSIDE SEQUENTIAL LOADING)
            // ─────────────────────────────────────────────────────────────
            if (u.truckNum === 2) {
                // Truk 2 menunggu di Gerbang Airside (X = 44) jika ULD 1 belum mencapai jembatan transfer
                // atau jika platform elevator belum turun kembali ke lantai
                if (curWp.isAirsideWait && u1 && u1.active && u1.root.visible) {
                    const u1Done = (u1.wpIdx >= u1.waypoints.length - 1 || u1.root.position.x >= 57.0);
                    if (!u1Done || !isElevatorDown) {
                        canAdvance = false;
                        u.wpT = 0; // Tahan di gerbang airside
                    }
                }
            } else if (u.truckNum === 3) {
                // Truk 3 Checkpoint 1: Menunggu di Smart Scale 15T (X = 35) selama Truk 2 masih di Gerbang Airside (X <= 44)
                if (curWp.isScaleWait && u2 && u2.active && u2.root.visible && currentScenario !== 'suspect') {
                    const u2PastGate = (u2.root.position.x >= 48.0 || u2.wpIdx >= u2.waypoints.length - 1);
                    if (!u2PastGate) {
                        canAdvance = false;
                        u.wpT = 0; // Tahan di timbangan
                    }
                }
                // Truk 3 Checkpoint 2: Menunggu di Gerbang Airside (X = 44) jika ULD 2 belum mencapai jembatan transfer
                // atau jika elevator belum turun kembali ke lantai
                if (curWp.isAirsideWait) {
                    const relevantPrev = (currentScenario === 'suspect') ? u1 : u2;
                    if (relevantPrev && relevantPrev.active && relevantPrev.root.visible) {
                        const prevDone = (relevantPrev.wpIdx >= relevantPrev.waypoints.length - 1 || relevantPrev.root.position.x >= 57.0);
                        if (!prevDone || !isElevatorDown) {
                            canAdvance = false;
                            u.wpT = 0; // Tahan di gerbang airside
                        }
                    }
                }
            }

            // Sensor Anti-Tabrakan Tambahan (Zero-Pressure Accumulation - ZPA)
            if (canAdvance) {
                cargoUnits.forEach((other) => {
                    if (other === u || !other.active || !other.root.visible) return;
                    if (other.truckNum >= u.truckNum) return; // Hanya unit terdahulu yang memimpin antrean
                    if (other.wpIdx >= other.waypoints.length - 1) return; // Unit lain sudah selesai parkir di tujuan akhir

                    const uCurWp = u.waypoints[u.wpIdx];
                    const oCurWp = other.waypoints[other.wpIdx];
                    const uInQuarantine = uCurWp && (uCurWp.stage === 'quarantine' || (uCurWp.title && uCurWp.title.includes('KARANTINA')));
                    const oInQuarantine = oCurWp && (oCurWp.stage === 'quarantine' || (oCurWp.title && oCurWp.title.includes('KARANTINA')));

                    // Jika unit berada di rute berbeda (satu ke karantina, satu ke airside/storage) setelah melewati X-Ray
                    if (uInQuarantine !== oInQuarantine && (u.root.position.z > -22.0 || other.root.position.z > -22.0)) return;

                    // Jika berada di jalur X-Ray yang berbeda (Line 1: X=-13, Line 2: X=-5, Line 3: X=3)
                    const diffX = Math.abs(u.root.position.x - other.root.position.x);
                    if (diffX > 3.5 && u.root.position.z > -23.5 && u.root.position.z < -10.5) return;

                    // Cek jarak Euclidean hanya jika berada pada koridor konveyor yang sama
                    const dist = u.root.position.distanceTo(other.root.position);
                    if (dist < 4.2) {
                        canAdvance = false;
                    }
                });
            }
        }

        // Majukan kargo secara linier presisi jika jalur aman
        if (canAdvance && !isAtEnd) {
            u.wpT += (dt * conveyorSpeed) / segDist;
            if (u.wpT >= 1.0) {
                u.wpT = 0;
                u.wpIdx = Math.min(u.waypoints.length - 1, u.wpIdx + 1);
                didAdvance = true;
            }
            const pA2 = u.waypoints[u.wpIdx].pos;
            const pB2 = u.waypoints[Math.min(u.waypoints.length - 1, u.wpIdx + 1)].pos;
            u.root.position.lerpVectors(pA2, pB2, u.wpT);

            // Orientasi Halus: Hadapkan kargo ke arah aliran conveyor
            const dirX = pB2.x - pA2.x;
            const dirZ = pB2.z - pA2.z;
            if (Math.abs(dirX) > 0.05 || Math.abs(dirZ) > 0.05) {
                const targetRotY = Math.atan2(dirX, dirZ);
                u.root.rotation.y = THREE.MathUtils.lerp(u.root.rotation.y, targetRotY, 0.15);
            }
        }

        // Transformasi Tampilan: Pallet Kayu vs Kontainer ULD & Sinkronisasi Badge
        const wpNow = u.waypoints[u.wpIdx];
        if (wpNow) {
            if (wpNow.isUld) {
                u.palletGroup.visible = false;
                u.uldGroup.visible = true;
            } else {
                u.palletGroup.visible = true;
                u.uldGroup.visible = false;
            }

            if (wpNow.isUld !== u._lastIsUld) {
                u._lastIsUld = wpNow.isUld;
                if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                    if (wpNow.isUld) {
                        u.badgeObj.draw(`ULD ${u.truckNum}`, `AKE-GA0${u.truckNum}`);
                    } else {
                        u.badgeObj.draw(`TRUK ${u.truckNum}`, `DOCK 0${u.truckNum}`);
                    }
                    u.badgeObj.texture.needsUpdate = true;
                }
            }
        }

        // Penyesuaian Warna Skenario Suspect (Dinamis untuk Unit yang Mengalami Anomali)
        if (currentScenario === 'suspect') {
            const anomalyIdx = u.waypoints.findIndex(w => w.title && w.title.includes('ANOMALI'));
            if (anomalyIdx !== -1 && u.wpIdx >= anomalyIdx) {
                u.cBox1.material.color.setHex(0xDC2626);
                u.cBox2.material.color.setHex(0xDC2626);
                u.mTag.material.color.setHex(0xFF0000);
            } else {
                u.cBox1.material.color.setHex(0xD97706);
                u.cBox2.material.color.setHex(0xD97706);
                u.mTag.material.color.setHex(0x0CA1AF);
            }
        } else {
            u.cBox1.material.color.setHex(0xD97706);
            u.cBox2.material.color.setHex(0xD97706);
            u.mTag.material.color.setHex(0x0CA1AF);
        }

        u.mTag.scale.setScalar(1 + Math.sin(Date.now() * 0.009) * 0.35);
    });

    // Animasi Lengan Pengalih Pneumatik (Automatic Diverter Pusher Arm) Line 3
    if (window._diverterArmMesh) {
        const isDiverting = cargoUnits.some(u => {
            if (!u.active || !u.root.visible) return false;
            const wp = u.waypoints[u.wpIdx];
            return wp && (wp.title && (wp.title.includes('DIVERTER') || wp.title.includes('ANOMALI') || wp.title.includes('DIALIHKAN')));
        });
        const targetArmX = isDiverting ? 3.10 : 1.80;
        window._diverterArmMesh.position.x = THREE.MathUtils.lerp(window._diverterArmMesh.position.x, targetArmX, dt * 6.0);
        if (window._diverterPistonMesh) {
            const currentArmX = window._diverterArmMesh.position.x;
            window._diverterPistonMesh.position.x = (1.35 + currentArmX) / 2;
            window._diverterPistonMesh.scale.y = Math.max(0.1, (currentArmX - 1.35) / 0.85);
        }
        if (window._diverterBeaconMesh) {
            const beaconOn = isDiverting && (Math.sin(Date.now() * 0.02) > 0);
            window._diverterBeaconMesh.material.color.setHex(beaconOn ? 0xFF0000 : 0x7F1D1D);
        }
    }

    // Kontrol bukaan pintu kargo utama Boeing 777F (Terbuka mulus ke atas/luar saat loading aktif)
    const anyLoading = cargoUnits.some(u => {
        if (!u.active || !u.root.visible) return false;
        return u.waypoints[u.wpIdx] && u.waypoints[u.wpIdx].stage === 'loading';
    });
    const targetDoorRotZ = anyLoading ? -Math.PI * 0.42 : 0;
    if (planeCargoDoorHatch) {
        planeCargoDoorHatch.rotation.z = THREE.MathUtils.lerp(planeCargoDoorHatch.rotation.z, targetDoorRotZ, dt * 2.5);
    }
    if (window._doorBeaconMesh) {
        const doorBeaconOn = anyLoading && (Math.sin(Date.now() * 0.015) > 0);
        window._doorBeaconMesh.material.color.setHex(doorBeaconOn ? 0xF59E0B : 0x78350F);
    }

    // Cek jika seluruh koli telah tiba di tujuan akhir (Boeing 777F atau Karantina), beri jeda 4 detik lalu ulangi siklus
    const allDone = cargoUnits.every(u => !u.active || !u.root.visible || u.wpIdx >= u.waypoints.length - 1);
    if (allDone) {
        if (!window._cargoRestartTimer) {
            window._cargoRestartTimer = setTimeout(() => {
                window._cargoRestartTimer = null;
                restartFlow();
            }, 4000);
        }
    } else {
        if (window._cargoRestartTimer) {
            clearTimeout(window._cargoRestartTimer);
            window._cargoRestartTimer = null;
        }
    }

    // Tentukan leadUnit: jika skenario suspect aktif dan Truk 3 mengalami anomali/karantina, utamakan Truk 3
    const activeUnits = cargoUnits.filter(u => u.active && u.root.visible);
    const unfinishedUnits = activeUnits.filter(u => u.wpIdx < u.waypoints.length - 1);
    let leadUnit;
    if (currentScenario === 'suspect') {
        const suspectUnit = unfinishedUnits.find(u => {
            const wp = u.waypoints[u.wpIdx];
            return wp && (wp.stage === 'quarantine' || (wp.title && wp.title.includes('ANOMALI')));
        });
        leadUnit = suspectUnit || (unfinishedUnits.length > 0 ? unfinishedUnits[0] : (activeUnits[activeUnits.length - 1] || cargoUnits[0]));
    } else {
        leadUnit = unfinishedUnits.length > 0 ? unfinishedUnits[0] : (activeUnits[activeUnits.length - 1] || cargoUnits[0]);
    }

    // Feed Log Interaktif Terpadu
    if (didAdvance) {
        if (u1 && u1.wpIdx === 0 && !u1._log0) { u1._log0 = true; addLogEntry('📦 [BONGKAR DERMAGA 1-3] Kargo dibongkar serentak dari Truk 1, Truk 2, dan Truk 3!'); }
        if (u1 && u1.wpIdx === 3 && !u1._log3) { u1._log3 = true; addLogEntry('🔄 [MASTER TRUNK] Seluruh kargo bergabung ke rel trunk utama menuju Gerbang RFID!'); }
        if (u1 && u1.wpIdx === 5 && !u1._log5) { u1._log5 = true; addLogEntry('📡 [AIDC RFID PORTAL] Kargo melewati gerbang pemindaian nirkabel GS1 SSCC berurutan!'); }
        if (u1 && u1.wpIdx === 7 && !u1._log7) { u1._log7 = true; addLogEntry('🔀 [HEADER DISTRIBUSI] Kargo keluar dari RFID dan berbelok ke rel pembagi 3 Jalur X-Ray!'); }
        if (u1 && u1.wpIdx === 10 && !u1._log10) { u1._log10 = true; addLogEntry('🔍 [3 JALUR X-RAY] Palet 1, 2, dan 3 dipindai serentak di mesin X-Ray Line 1, 2, dan 3!'); }
        if (u1 && u1.wpIdx === 14 && !u1._log14) { u1._log14 = true; addLogEntry('🔄 [KORIDOR TENGAH] Kargo lolos inspeksi menyatu di Koridor Tengah dalam antrean berjarak aman!'); }
        if (u1 && u1.wpIdx === 16 && !u1._log16) { u1._log16 = true; addLogEntry('📦 [BUILD-UP ULD] Kargo dirakit ke Kontainer ULD AKE di meja caster turntable!'); }
        if (u1 && u1.wpIdx === 19 && !u1._log19) { u1._log19 = true; addLogEntry('⚖️ [SMART SCALE] ULD 1 ditimbang presisi di platform Smart Scale 15T: 1,580 kg (PASS)!'); }
        if (u1 && u1.wpIdx === 21 && !u1._log21) { u1._log21 = true; addLogEntry('✈️ [HIGH-LOADER] ULD 1 memasuki platform High-Loader. ULD 2 & 3 mengantri di belakang!'); }
        if (u1 && u1.wpIdx === 22 && !u1._log22) { u1._log22 = true; addLogEntry('🔼 [ELEVASI 3.85m] High-Loader mengangkat ULD 1 setinggi pintu pesawat. ULD 2 menunggu di gerbang!'); }
        if (u1 && u1.wpIdx === 24 && !u1._log24) { u1._log24 = true; addLogEntry('✅ [BOEING 777F] ULD 1 berhasil dimuat ke palka depan! Elevator turun menjemput ULD 2.'); }
        if (u2 && u2.wpIdx === 21 && !u2._log21) { u2._log21 = true; addLogEntry('✈️ [HIGH-LOADER] Elevator telah turun: ULD 2 bergerak masuk platform High-Loader!'); }
        if (u2 && u2.wpIdx === 22 && !u2._log22) { u2._log22 = true; addLogEntry('🔼 [ELEVASI 3.85m] High-Loader mengangkat ULD 2 setinggi pintu pesawat. ULD 3 menunggu di gerbang!'); }
        if (u2 && u2.wpIdx === 24 && !u2._log24) { u2._log24 = true; addLogEntry('✅ [BOEING 777F] ULD 2 berhasil dimuat ke palka tengah! Elevator turun menjemput ULD 3.'); }
        if (u3 && u3.wpIdx === 21 && !u3._log21 && currentScenario !== 'suspect') { u3._log21 = true; addLogEntry('✈️ [HIGH-LOADER] Elevator telah turun: ULD 3 bergerak masuk platform High-Loader!'); }
        if (u3 && u3.wpIdx === 22 && !u3._log22 && currentScenario !== 'suspect') { u3._log22 = true; addLogEntry('🔼 [ELEVASI 3.85m] High-Loader mengangkat ULD 3 setinggi pintu pesawat!'); }
        if (u3 && u3.wpIdx === 24 && !u3._log24 && currentScenario !== 'suspect') { u3._log24 = true; addLogEntry('🎉 [DEPARTED] Seluruh 3 ULD selesai dimuat ke Boeing 777F! Manifes e-Loadsheet Flight GA-882 siap lepas landas.'); }

        // Log Khusus Alur Suspect Truk 3 ke Ruang Karantina
        if (u3 && u3.wpIdx === 0 && !u3._log0_s && currentScenario === 'suspect') { u3._log0_s = true; addLogEntry('📦 [BONGKAR DERMAGA 3] Kargo Truk 3 diturunkan melewati dock leveler menuju jalur konveyor.'); }
        if (u3 && u3.wpIdx === 12 && !u3._log12_s && currentScenario === 'suspect') { u3._log12_s = true; addLogEntry('🔍 [LINE 3 X-RAY] Palet 3 memasuki terowongan pemindai Dual-View X-Ray Line 3...'); }
        if (u3 && u3.wpIdx === 13 && !u3._log13_s && currentScenario === 'suspect') { u3._log13_s = true; addLogEntry('⚠️ [ALARM X-RAY LINE 3] Terdeteksi anomali densitas mencurigakan pada Palet 3! Status: SUSPECT & HOLD!'); }
        if (u3 && u3.wpIdx === 14 && !u3._log14_s && currentScenario === 'suspect') { u3._log14_s = true; addLogEntry('🚨 [DIVERTER SPUR] Lengan pneumatik Line 3 aktif! Palet 3 dibelokkan keluar dari jalur utama menuju Ruang Karantina.'); }
        if (u3 && u3.wpIdx === 16 && !u3._log16_s && currentScenario === 'suspect') { u3._log16_s = true; addLogEntry('🚪 [RUANG KARANTINA 3B] Palet 3 meluncur melewati tirai PVC masuk ke ruang isolasi.'); }
        if (u3 && u3.wpIdx === 17 && !u3._log17_s && currentScenario === 'suspect') { u3._log17_s = true; addLogEntry('🛑 [INSPEKSI SEKUNDER] Palet 3 tiba di Meja Stainless Steel. Petugas AVSEC memulai uji usap ETD & isolasi bukti.'); }
    }

    // Telemetri Utama Berdasarkan Unit Terdepan (Lead Unit)
    if (typeof cargoHud !== 'undefined' && cargoHud && cargoHud.sprite && leadUnit && cargoHud.sprite.parent !== leadUnit.root) {
        if (cargoHud.sprite.parent) cargoHud.sprite.parent.remove(cargoHud.sprite);
        leadUnit.root.add(cargoHud.sprite);
    }
    const cur = leadUnit.waypoints[leadUnit.wpIdx];
    if (activeDbCargo && leadUnit && cur) {
        syncLayout3dDbStage(activeDbCargo, cur, leadUnit.wpIdx, leadUnit.waypoints.length);
    }

    // Progress bar & stage badge
    const pct = Math.round(((leadUnit.wpIdx + 1) / leadUnit.waypoints.length) * 100);
    const bar = document.getElementById('bar-flow-progress');
    if (bar) bar.style.width = pct + '%';
    const badge = document.getElementById('badge-flow-stage');
    if (badge) badge.textContent = `TAHAP ${cur.step}/6: ${cur.stage.toUpperCase()} (${pct}%)`;

    // Update 3D HUD Billboard
    updateCargoHudText(cur.title, cur.subtext, cur.color);

    // Update active chip
    document.querySelectorAll('.step-chip').forEach(c => c.classList.remove('active'));
    const chip = document.getElementById(`chip-${cur.stage}`);
    if (chip) chip.classList.add('active');

    // Buka info inspektor otomatis
    const st = FIELD_STATIONS[cur.stage];
    if (st && !tourActive) {
        openInspector(st);
    }

    // Animasi Penimbangan Smart ULD Scale Real-Time Sesuai Unit Aktif
    const weighingUnit = cargoUnits.find(u => {
        if (!u.active || !u.root.visible) return false;
        return u.waypoints[u.wpIdx] && u.waypoints[u.wpIdx].isWeighing;
    });
    if (weighingUnit) {
        const wt = weighingUnit.truckNum === 1 ? 1580 : (weighingUnit.truckNum === 2 ? 1578 : 1582);
        updateScaleScreen(wt, 'PASS');
    } else {
        updateScaleScreen(0, 'READY');
    }

    // Efek Pemindaian RFID
    const anyRfid = cargoUnits.some(u => {
        if (!u.active || !u.root.visible) return false;
        return u.waypoints[u.wpIdx] && u.waypoints[u.wpIdx].stage === 'rfid';
    });
    if (anyRfid) {
        cargoUnits.forEach(u => {
            if (u.waypoints[u.wpIdx] && u.waypoints[u.wpIdx].stage === 'rfid') {
                u.mTag.material.color.setHex(0x10B981);
            }
        });
    }
    if (rfidScanLight) {
        rfidScanLight.intensity = anyRfid ? (2.8 + Math.sin(Date.now() * 0.015) * 1.5) : 1.2;
    }

    // Indikator Lampu LED Status pada ketiga Jalur X-Ray (Line 1, Line 2, Line 3)
    if (currentScenario === 'suspect') {
        const hasSuspect = cargoUnits.some(u => {
            if (!u.active || !u.root.visible) return false;
            const anomalyIdx = u.waypoints.findIndex(w => w.title && w.title.includes('ANOMALI'));
            return anomalyIdx !== -1 && u.wpIdx >= anomalyIdx;
        });
        quarantineAlarmLight.intensity = hasSuspect ? ((Math.sin(Date.now() * 0.015) > 0) ? 3.5 : 0.2) : 0;
        xrayLeds.forEach(led => {
            const isSuspectLine = cargoUnits.some(u => {
                if (!u.active || !u.root.visible) return false;
                const anomalyIdx = u.waypoints.findIndex(w => w.title && w.title.includes('ANOMALI'));
                return anomalyIdx !== -1 && u.wpIdx >= anomalyIdx && u.truckNum === led.lineNum;
            });
            led.mesh.material.color.setHex(isSuspectLine ? 0xEF4444 : 0x10B981);
        });

        // Kamera otomatis beralih halus ke Ruang Karantina saat kargo suspect mencapai percabangan diverter
        if (!followCargoCam) {
            const suspectUnit = cargoUnits.find(u => u.active && u.root.visible && u.waypoints[u.wpIdx] && (u.waypoints[u.wpIdx].stage === 'quarantine' || (u.waypoints[u.wpIdx].title && u.waypoints[u.wpIdx].title.includes('DIVERTER'))));
            if (suspectUnit && !suspectUnit._camQuarantineDone) {
                suspectUnit._camQuarantineDone = true;
                flyCameraSmooth(new THREE.Vector3(20, 16, -4), new THREE.Vector3(16, 2, -20), 1600);
                addLogEntry(`🚪 [RUANG KARANTINA 3B] Kamera beralih memantau Fasilitas Karantina (Kargo Truk ${suspectUnit.truckNum} dialihkan ke Meja Inspeksi Sekunder).`);
            }
        }
    } else {
        quarantineAlarmLight.intensity = 0;
        xrayLeds.forEach(led => {
            const hasCargoInLine = cargoUnits.some(u => {
                if (!u.active || !u.root.visible) return false;
                const wp = u.waypoints[u.wpIdx];
                return wp && wp.stage === 'xray' && u.truckNum === led.lineNum;
            });
            if (hasCargoInLine) {
                const pulse = (Math.sin(Date.now() * 0.015) > 0);
                led.mesh.material.color.setHex(pulse ? 0x10B981 : 0x34D399);
            } else {
                led.mesh.material.color.setHex(0x10B981);
            }
        });
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// TRANSISI KAMERA ULTRA SMOOTH & MODE IKUTI KARGO (FOLLOW CAM)
// ─────────────────────────────────────────────────────────────────────────────
let tweenAnimId = null;
let followCargoCam = false;

function flyCameraSmooth(destPos, destTarget, duration = 1400) {
    if (tweenAnimId) cancelAnimationFrame(tweenAnimId);
    
    controls.enabled = false;

    const startPos = camera.position.clone();
    const startTarget = controls.target.clone();
    const startTime = performance.now();

    function step() {
        const elapsed = performance.now() - startTime;
        const p = Math.min(elapsed / duration, 1);

        const ease = p < 0.5 
            ? 16 * p * p * p * p * p 
            : 1 - Math.pow(-2 * p + 2, 5) / 2;

        camera.position.lerpVectors(startPos, destPos, ease);
        controls.target.lerpVectors(startTarget, destTarget, ease);
        controls.update();

        if (p < 1) {
            tweenAnimId = requestAnimationFrame(step);
        } else {
            if (!followCargoCam) controls.enabled = true;
        }
    }
    step();
}

function getStageWpIndex(stageKey) {
    const idx = activeWaypoints.findIndex(w => w.stage === stageKey);
    return idx !== -1 ? idx : 0;
}

function goToStep(key) {
    document.querySelectorAll('.step-chip').forEach(c => c.classList.remove('active'));
    const chip = document.getElementById(`chip-${key}`);
    if (chip) chip.classList.add('active');

    if (key === 'overview') {
        followCargoCam = false;
        const btn1 = document.getElementById('btn-follow-cam');
        if (btn1) btn1.classList.remove('active');
        controls.enabled = true;
        resetCamera();
        return;
    }

    if (key === 'quarantine' && currentScenario !== 'suspect') {
        setScenario('suspect');
    }

    // Singkronkan kargo ke awal stasiun yang dipilih secara dinamis
    cargoUnits.forEach((u, i) => {
        const targetIdx = u.waypoints.findIndex(w => w.stage === key);
        if (targetIdx !== -1) {
            u.wpIdx = targetIdx;
            u.wpT = 0;
            const curWp = u.waypoints[u.wpIdx];
            if (curWp) {
                if (curWp.pos) u.root.position.copy(curWp.pos);
                if (curWp.isUld) {
                    if (u.palletGroup) u.palletGroup.visible = false;
                    if (u.uldGroup) u.uldGroup.visible = true;
                    if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                        u.badgeObj.draw(`ULD ${u.truckNum}`, `AKE-GA0${u.truckNum}`);
                        u.badgeObj.texture.needsUpdate = true;
                    }
                } else {
                    if (u.palletGroup) u.palletGroup.visible = true;
                    if (u.uldGroup) u.uldGroup.visible = false;
                    if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                        u.badgeObj.draw(`TRUK ${u.truckNum}`, `DOCK 0${u.truckNum}`);
                        u.badgeObj.texture.needsUpdate = true;
                    }
                }
            }
        }
    });

    const leadUnit = cargoUnits.find(u => u.active && u.root.visible) || cargoUnits[0];
    const cur = leadUnit.waypoints[leadUnit.wpIdx];
    if (cur) {
        updateCargoHudText(cur.title, cur.subtext, cur.color);
        addLogEntry(`[PILIH TAHAP] Melompat ke ${cur.title}`);
    }

    const st = FIELD_STATIONS[key];
    if (st) {
        flyCameraSmooth(new THREE.Vector3(...st.camPos), new THREE.Vector3(...st.camTarget));
        openInspector(st);
    }
}

function jumpToProcessStep(stepNum) {
    const stepMap = {
        1: 'dock',
        2: 'rfid',
        3: 'xray',
        4: 'storage',
        5: 'scale',
        6: 'loading'
    };
    const key = stepMap[stepNum] || 'dock';
    goToStep(key);
}

function toggleFollowCamera() {
    followCargoCam = !followCargoCam;
    const btn1 = document.getElementById('btn-follow-cam');
    if (btn1) btn1.classList.toggle('active', followCargoCam);
    const btn2 = document.getElementById('btn-follow-cargo-card');
    if (btn2) {
        btn2.classList.toggle('bg-[#1E4E79]', followCargoCam);
        btn2.classList.toggle('text-white', followCargoCam);
    }
    if (followCargoCam) {
        controls.enabled = false;
        addLogEntry('🎥 Mode Kamera Mengikuti Kargo aktif.');
    } else {
        controls.enabled = true;
        addLogEntry('Mode Kamera Mengikuti Kargo dinonaktifkan.');
    }
}

function setViewPreset(preset) {
    document.getElementById('btn-topdown').classList.toggle('active', preset === 'topdown');
    document.getElementById('btn-isometric').classList.toggle('active', preset === 'isometric');

    if (preset === 'topdown') {
        flyCameraSmooth(new THREE.Vector3(0, 95, 0.01), new THREE.Vector3(0, 0, 0), 1500);
    } else {
        flyCameraSmooth(DEFAULT_CAM_POS.clone(), DEFAULT_CAM_TARGET.clone(), 1400);
    }
}

function resetCamera() {
    flyCameraSmooth(DEFAULT_CAM_POS.clone(), DEFAULT_CAM_TARGET.clone(), 1400);
    document.querySelectorAll('.step-chip').forEach(c => c.classList.remove('active'));
    const chip = document.getElementById('chip-overview');
    if (chip) chip.classList.add('active');
    openInspector(FIELD_STATIONS['overview']);
}

// Mode Tur Lapangan Halus Otomatis
let tourActive = false;
let tourStepIdx = 0;
const tourSequence = ['dock', 'rfid', 'xray', 'quarantine', 'storage', 'scale', 'loading'];
let tourTimer = null;

function toggleTourMode() {
    tourActive = !tourActive;
    const btn = document.getElementById('btn-tour');
    btn.classList.toggle('active', tourActive);

    if (tourActive) {
        tourStepIdx = 0;
        runTourStep();
    } else {
        clearTimeout(tourTimer);
        resetCamera();
    }
}

function runTourStep() {
    if (!tourActive) return;
    const stageKey = tourSequence[tourStepIdx];
    goToStep(stageKey);

    tourTimer = setTimeout(() => {
        if (!tourActive) return;
        tourStepIdx = (tourStepIdx + 1) % tourSequence.length;
        runTourStep();
    }, 5200);
}

// ─────────────────────────────────────────────────────────────────────────────
// RAYCASTING HOVER & CLICK INSPECTOR
// ─────────────────────────────────────────────────────────────────────────────
const raycaster = new THREE.Raycaster();
const mouse = new THREE.Vector2(-999, -999);
const tooltip = document.getElementById('hover-tooltip');

canvas.addEventListener('mousemove', e => {
    const rect = canvas.getBoundingClientRect();
    mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
    mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;

    raycaster.setFromCamera(mouse, camera);
    const hits = raycaster.intersectObjects(interactiveMeshes, true);

    if (hits.length > 0) {
        const top = hits.find(h => h.object.userData && h.object.userData.stationKey);
        if (top) {
            const st = FIELD_STATIONS[top.object.userData.stationKey];
            if (st) {
                tooltip.style.left = (e.clientX + 14) + 'px';
                tooltip.style.top = (e.clientY + 14) + 'px';
                tooltip.style.opacity = '1';
                document.getElementById('tt-tag').textContent = st.num;
                document.getElementById('tt-name').textContent = st.title;
                document.getElementById('tt-sub').textContent = st.hw;
                canvas.style.cursor = 'pointer';
                return;
            }
        }
    }
    tooltip.style.opacity = '0';
    canvas.style.cursor = 'grab';
});

canvas.addEventListener('click', e => {
    raycaster.setFromCamera(mouse, camera);
    const hits = raycaster.intersectObjects(interactiveMeshes, true);
    if (hits.length > 0) {
        const top = hits.find(h => h.object.userData && h.object.userData.stationKey);
        if (top) {
            goToStep(top.object.userData.stationKey);
        }
    }
});

const isMobileLayout3d = (typeof window !== 'undefined' && window.innerWidth < 768);
let savedInsCol = null;
try { savedInsCol = localStorage.getItem('aircargo_ins_collapsed'); } catch (e) {}
let isInspectorCollapsed = (savedInsCol !== null) ? (savedInsCol === 'true') : isMobileLayout3d;

function toggleInspectorCard() {
    isInspectorCollapsed = !isInspectorCollapsed;
    try { localStorage.setItem('aircargo_ins_collapsed', isInspectorCollapsed); } catch (e) {}
    updateInspectorCollapseState();
}

function expandInspector() {
    isInspectorCollapsed = false;
    try { localStorage.setItem('aircargo_ins_collapsed', isInspectorCollapsed); } catch (e) {}
    updateInspectorCollapseState();
}

function collapseInspector() {
    isInspectorCollapsed = true;
    try { localStorage.setItem('aircargo_ins_collapsed', isInspectorCollapsed); } catch (e) {}
    updateInspectorCollapseState();
}

function updateInspectorCollapseState() {
    const body = document.getElementById('ins-collapsible-body');
    const icon = document.getElementById('icon-toggle-ins');
    const headerTitle = document.getElementById('ins-title-header');
    const btn = document.getElementById('btn-toggle-ins');

    if (!body) return;

    if (isInspectorCollapsed) {
        body.style.maxHeight = '0px';
        body.style.opacity = '0';
        body.style.marginTop = '0px';
        body.style.pointerEvents = 'none';
        if (icon) {
            icon.className = 'fa-solid fa-chevron-up text-xs transition-transform duration-300';
        }
        if (btn) btn.title = 'Tampilkan Detail Tahapan';
        if (headerTitle) headerTitle.classList.remove('hidden');
    } else {
        body.style.maxHeight = '600px';
        body.style.opacity = '1';
        body.style.marginTop = '0.5rem';
        body.style.pointerEvents = 'auto';
        if (icon) {
            icon.className = 'fa-solid fa-chevron-down text-xs transition-transform duration-300';
        }
        if (btn) btn.title = 'Sembunyikan Detail Tahapan ke Bawah';
        if (headerTitle) headerTitle.classList.add('hidden');
    }
}

let savedSimCol = null;
try { savedSimCol = localStorage.getItem('aircargo_sim_collapsed'); } catch (e) {}
let isSimCollapsed = (savedSimCol !== null) ? (savedSimCol === 'true') : isMobileLayout3d;

function toggleSimCard() {
    isSimCollapsed = !isSimCollapsed;
    try { localStorage.setItem('aircargo_sim_collapsed', isSimCollapsed); } catch (e) {}
    updateSimCollapseState();
}

function updateSimCollapseState() {
    const body = document.getElementById('sim-collapsible-body');
    const icon = document.getElementById('icon-toggle-sim');
    const btn = document.getElementById('btn-toggle-sim');
    if (!body) return;

    if (isSimCollapsed) {
        body.style.maxHeight = '0px';
        body.style.opacity = '0';
        body.style.marginTop = '0px';
        body.style.pointerEvents = 'none';
        if (icon) icon.className = 'fa-solid fa-chevron-down text-xs transition-transform duration-300';
        if (btn) btn.title = 'Tampilkan Panel Simulasi';
    } else {
        body.style.maxHeight = '500px';
        body.style.opacity = '1';
        body.style.marginTop = '0.625rem';
        body.style.pointerEvents = 'auto';
        if (icon) icon.className = 'fa-solid fa-chevron-up text-xs transition-transform duration-300';
        if (btn) btn.title = 'Sembunyikan Panel Simulasi';
    }
}

updateSimCollapseState();
updateInspectorCollapseState();

function openInspector(st) {
    if (!st) return;
    const card = document.getElementById('inspector-card');
    if (!card) return;

    const elTag = document.getElementById('ins-stage-tag');
    const elTitle = document.getElementById('ins-title');
    const elHeaderTitle = document.getElementById('ins-title-header');
    const elDesc = document.getElementById('ins-desc');
    const elHw = document.getElementById('ins-hw');
    const elSw = document.getElementById('ins-sw');
    const elData = document.getElementById('ins-data');
    const elSimLink = document.getElementById('ins-sim-link');

    if (elTag) elTag.textContent = st.num;
    if (elTitle) elTitle.textContent = st.title;
    if (elHeaderTitle) elHeaderTitle.textContent = st.title;
    if (elDesc) elDesc.textContent = st.desc;
    if (elHw) elHw.textContent = st.hw;
    if (elSw) elSw.textContent = st.sw;
    if (elData) elData.textContent = st.data;

    if (elSimLink) {
        const stageMap = { dock: 1, rfid: 2, xray: 4, quarantine: 4, storage: 4, scale: 5, loading: 7 };
        const stageNum = stageMap[st.id] || 1;
        if (st.id === 'overview') {
            elSimLink.href = 'simulation';
            elSimLink.innerHTML = `<i class="fa-solid fa-play mr-1.5 text-[10px]"></i> Buka Simulator PoC`;
        } else {
            elSimLink.href = `simulation?stage=${stageNum}`;
            elSimLink.innerHTML = `<i class="fa-solid fa-play mr-1.5 text-[10px]"></i> Buka Tahap ${stageNum} di Simulator`;
        }
    }

    card.classList.remove('opacity-0', 'translate-y-3', 'pointer-events-none');
    card.classList.add('opacity-100', 'translate-y-0');

    // Pertahankan status collapse yang dipilih secara manual oleh pengguna (jangan otomatis terbuka jika sudah di-hide)
    updateInspectorCollapseState();

    // Feedback visual halus saat konten tahap diperbarui
    card.style.borderColor = 'rgba(0, 123, 255, 0.8)';
    card.style.boxShadow = '0 0 16px rgba(0, 123, 255, 0.35)';
    setTimeout(() => {
        card.style.borderColor = '';
        card.style.boxShadow = '';
    }, 500);
}

function closeInspector() {
    collapseInspector();
}

// ─────────────────────────────────────────────────────────────────────────────
// KONTROL PLAYBACK & FEED LOG
// ─────────────────────────────────────────────────────────────────────────────
function toggleFlow() {
    isFlowActive = !isFlowActive;
    const icon = document.getElementById('icon-flow-play');
    icon.className = isFlowActive ? 'fa-solid fa-pause' : 'fa-solid fa-play';
    addLogEntry(isFlowActive ? 'Simulasi dilanjutkan.' : 'Simulasi dijeda.');
}

function restartFlow() {
    wpIdx = 0;
    wpT = 0;
    if (typeof cargoUnits !== 'undefined' && cargoUnits && cargoUnits.length) {
        cargoUnits.forEach(u => {
            u.wpIdx = 0;
            u.wpT = 0;
            u._lastIsUld = false;
            if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                u.badgeObj.draw(`TRUK ${u.truckNum}`, `DOCK 0${u.truckNum}`);
                u.badgeObj.texture.needsUpdate = true;
            }
            if (u.palletGroup) u.palletGroup.visible = true;
            if (u.uldGroup) u.uldGroup.visible = false;
            delete u._log0;
            delete u._log3;
            delete u._log5;
            delete u._log7;
            delete u._log10;
            delete u._log14;
            delete u._log16;
            delete u._log19;
            delete u._log21;
            delete u._log22;
            delete u._log24;
            delete u._log0_s;
            delete u._log12_s;
            delete u._log13_s;
            delete u._log14_s;
            delete u._log16_s;
            delete u._log17_s;
            delete u._camQuarantineDone;
            if (u.waypoints && u.waypoints[0]) {
                u.root.position.copy(u.waypoints[0].pos);
                u.root.visible = (currentTruckMode === 'all' || currentTruckMode === u.truckNum || (currentTruckMode === 'auto' && u.truckNum === 1));
            }
        });
    }
    if (hlElevatorGroup) {
        hlElevatorGroup.position.set(0, 0.55, 0);
    }
    isFlowActive = true;
    const playIcon = document.getElementById('icon-flow-play');
    if (playIcon) playIcon.className = 'fa-solid fa-pause';
    addLogEntry(currentTruckMode === 'all' ? '📦 Aliran kargo simultan 3 truk diulang serentak dari Truck Dock.' : 'Aliran kargo diulang kembali dari Truck Dock.');
}

function stepNextFlow() {
    wpIdx = (wpIdx + 1) % activeWaypoints.length;
    wpT = 0;
    if (typeof cargoUnits !== 'undefined' && cargoUnits && cargoUnits.length) {
        cargoUnits.forEach(u => {
            if (u.waypoints && u.waypoints.length) {
                u.wpIdx = (u.wpIdx + 1) % u.waypoints.length;
                u.wpT = 0;
                u.root.position.copy(u.waypoints[u.wpIdx].pos);
                const curWp = u.waypoints[u.wpIdx];
                if (curWp) {
                    if (curWp.isUld) {
                        if (u.palletGroup) u.palletGroup.visible = false;
                        if (u.uldGroup) u.uldGroup.visible = true;
                        if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                            u.badgeObj.draw(`ULD ${u.truckNum}`, `AKE-GA0${u.truckNum}`);
                            u.badgeObj.texture.needsUpdate = true;
                        }
                    } else {
                        if (u.palletGroup) u.palletGroup.visible = true;
                        if (u.uldGroup) u.uldGroup.visible = false;
                        if (u.badgeObj && typeof u.badgeObj.draw === 'function') {
                            u.badgeObj.draw(`TRUK ${u.truckNum}`, `DOCK 0${u.truckNum}`);
                            u.badgeObj.texture.needsUpdate = true;
                        }
                    }
                }
            }
        });
    }
    const cur = activeWaypoints[wpIdx];
    const isAlert = cur.text.includes('⚠️') || cur.text.includes('🚨') || cur.text.includes('🛑');
    addLogEntry(`[Lompat Manual] ${cur.text}`, isAlert);
    goToStep(cur.stage);
}

function setSpeed(spd) {
    flowVelocity = spd;
    ['spd-1', 'spd-2', 'spd-4'].forEach(id => {
        const btn = document.getElementById(id);
        btn.classList.remove('bg-[#1E4E79]', 'text-white');
        btn.classList.add('text-white/70');
    });
    const act = document.getElementById(`spd-${spd}`);
    if (act) {
        act.classList.add('bg-[#1E4E79]', 'text-white');
        act.classList.remove('text-white/70');
    }
}

function addLogEntry(msg, isAlert = false) {
    const box = document.getElementById('live-log-box');
    const row = document.createElement('div');
    row.className = 'log-entry' + (isAlert ? ' alert' : '');
    const t = new Date().toLocaleTimeString('id-ID', { hour12: false });
    row.textContent = `[${t}] ${msg}`;
    box.insertBefore(row, box.firstChild);
    while (box.children.length > 5) box.removeChild(box.lastChild);
}

// ─────────────────────────────────────────────────────────────────────────────
// RENDER LOOP & RESIZE
// ─────────────────────────────────────────────────────────────────────────────
function handleResize() {
    const w = container.clientWidth;
    const h = container.clientHeight;
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setSize(w, h);
}
window.addEventListener('resize', handleResize);

let prevTime = performance.now();
function animate() {
    requestAnimationFrame(animate);
    const now = performance.now();
    const dt = (now - prevTime) / 1000;
    prevTime = now;

    if (followCargoCam && isFlowActive) {
        const leadUnit = (typeof cargoUnits !== 'undefined' && cargoUnits && cargoUnits.find(u => u.active && u.root.visible)) || (typeof cargoUnits !== 'undefined' ? cargoUnits[0] : null);
        const targetPos = leadUnit ? leadUnit.root.position.clone() : (typeof movingCargo !== 'undefined' ? movingCargo.position.clone() : new THREE.Vector3(0,0,0));
        const camOffset = new THREE.Vector3(14, 11, 14);
        camera.position.lerp(targetPos.clone().add(camOffset), dt * 2.8);
        controls.target.lerp(targetPos, dt * 2.8);
    }

    controls.update();
    updateCargoFlow(dt);
    renderer.render(scene, camera);
}
animate();

// Sembunyikan Loading Screen & Inisialisasi Kartu Tahap Overview
function hideLoadingScreen() {
    try {
        if (typeof FIELD_STATIONS !== 'undefined' && FIELD_STATIONS['overview']) {
            openInspector(FIELD_STATIONS['overview']);
        }
        if (typeof updateInspectorCollapseState === 'function') updateInspectorCollapseState();
        if (typeof updateSimCollapseState === 'function') updateSimCollapseState();
        if (typeof updateTruckButtonUI === 'function') updateTruckButtonUI();
        if (typeof INITIAL_CARGO_ID !== 'undefined' && INITIAL_CARGO_ID) {
            setTimeout(() => {
                applyCargoFromDb(INITIAL_CARGO_ID);
            }, 500);
        }
    } catch(e) {
        console.warn('Init state notice:', e);
    }

    const scr = document.getElementById('loading-screen');
    if (scr && scr.style.display !== 'none') {
        scr.style.pointerEvents = 'none';
        scr.style.transition = 'opacity 0.35s cubic-bezier(0.16, 1, 0.3, 1)';
        scr.style.opacity = '0';
        setTimeout(() => { 
            scr.style.display = 'none'; 
        }, 360);
    }
}

// Langsung sembunyikan loading screen setelah render frame pertama
requestAnimationFrame(() => {
    hideLoadingScreen();
});

if (document.readyState === 'complete' || document.readyState === 'interactive') {
    hideLoadingScreen();
} else {
    window.addEventListener('load', hideLoadingScreen);
    document.addEventListener('DOMContentLoaded', hideLoadingScreen);
}
// Fallback keselamatan absolut agar loading screen tidak pernah menggantung
setTimeout(hideLoadingScreen, 600);

// Dengarkan kargo baru dari Input Kargo secara real-time
try {
    const ch3d = new BroadcastChannel('aircargo_live_sim');
    ch3d.onmessage = (evt) => {
        if (evt?.data?.type === 'NEW_CARGO') {
            refreshLayout3dCargoList(evt.data.cargo_id || '');
        }
    };
} catch (e) {}
window.addEventListener('storage', (evt) => {
    if (evt.key === 'aircargo_live_signal') {
        refreshLayout3dCargoList();
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
