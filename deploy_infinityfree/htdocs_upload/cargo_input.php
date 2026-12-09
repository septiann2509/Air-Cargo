<?php
// cargo_input.php
// Form Input Data Kargo untuk Simulasi 3D Interaktif
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/cargo_payload.php';

$user = getCurrentUser();
$db = getDb();
ensureDefaultAirportFlightNetwork($db);

// Ambil daftar penerbangan aktif untuk dropdown (Domestik & Internasional)
$flightsStmt = $db->query("SELECT id, flight_number, airline, aircraft_type, origin, destination, departure_time, max_cargo_weight_kg, current_total_weight_kg, status FROM flight_manifests WHERE status IN ('OPEN','LOADING') ORDER BY departure_time ASC");
$flights = $flightsStmt->fetchAll();
if (empty($flights)) {
    $flights = $db->query("SELECT id, flight_number, airline, aircraft_type, origin, destination, departure_time, max_cargo_weight_kg, current_total_weight_kg, status FROM flight_manifests ORDER BY departure_time DESC LIMIT 14")->fetchAll();
}
$domesticFlights = [];
$internationalFlights = [];
foreach ($flights as $flRow) {
    if (isInternationalCargoRoute((string)($flRow['destination'] ?? ''), (string)($flRow['flight_number'] ?? ''))) {
        $internationalFlights[] = $flRow;
    } else {
        $domesticFlights[] = $flRow;
    }
}

// Ambil daftar kargo yang sudah dibuat
$cargosStmt = $db->query("
    SELECT c.*, t.truck_plate, t.dock_slot, t.driver_name, t.transporter_company, t.booking_code, t.status as truck_status
    FROM cargo_shipments c
    LEFT JOIN truck_arrivals t ON c.truck_arrival_id = t.id
    ORDER BY c.created_at DESC, c.id DESC
    LIMIT 30
");
$existingCargos = $cargosStmt->fetchAll();

$pageTitle = 'Input Data Kargo (Single Entry) — Terminal Terintegrasi';
$bodyClass = 'bg-batik-canvas text-slate-800';
include __DIR__ . '/includes/header.php';

if (!function_exists('getStatusBadgeClass')) {
    function getStatusBadgeClass($status) {
        switch (strtoupper((string)$status)) {
            case 'REGISTERED':
                return 'bg-blue-50 text-blue-700 border-blue-200';
            case 'SCANNED':
                return 'bg-sky-50 text-sky-700 border-sky-200';
            case 'SECURITY_CHECK':
                return 'bg-amber-50 text-amber-700 border-amber-200';
            case 'CLEARED':
                return 'bg-emerald-50 text-emerald-700 border-emerald-200';
            case 'SUSPECT':
                return 'bg-rose-50 text-rose-700 border-rose-300';
            case 'RETURNED_TO_TRUCK':
                return 'bg-orange-50 text-orange-800 border-orange-300';
            case 'WEIGHED':
                return 'bg-indigo-50 text-indigo-700 border-indigo-200';
            case 'ALLOCATED':
                return 'bg-cyan-50 text-cyan-700 border-cyan-200';
            case 'LOADED':
                return 'bg-purple-50 text-purple-700 border-purple-200';
            default:
                return 'bg-slate-50 text-slate-700 border-slate-200';
        }
    }
}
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

    <!-- KONTEN UTAMA (Tengah) -->
    <div class="relative z-10 max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-6 sm:space-y-8">

        <!-- Section 1: Page Header Card -->
        <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col lg:flex-row lg:items-center justify-between gap-3.5 sm:gap-4">
            <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                <span class="w-2 sm:w-2.5 h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-[#0F2942] tracking-tight leading-snug">Input Data Kargo (Single Entry Point)</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/30 uppercase tracking-wider flex-shrink-0">
                        ZERO RE-ENTRY
                    </span>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 sm:gap-3 w-full lg:w-auto flex-shrink-0">
                <a href="simulation?system=tms" class="col-span-2 sm:col-span-1 justify-center inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-900/10 hover:opacity-95 transition-all">
                    <i class="fa-solid fa-truck"></i>
                    <span>Buka Dashboard TMS</span>
                </a>
                <a href="simulation_live" class="justify-center inline-flex items-center gap-2 px-3 sm:px-4 py-2.5 rounded-xl border border-sky-300 bg-sky-50 text-[#1E4E79] hover:bg-sky-100 font-bold text-xs transition-all">
                    <i class="fa-solid fa-gamepad"></i>
                    <span>Simulasi Live</span>
                </a>
                <a href="simulation" class="justify-center inline-flex items-center gap-2 px-3 sm:px-4 py-2.5 rounded-xl border border-[#1E4E79]/30 bg-white text-[#1E4E79] hover:bg-[#1E4E79]/5 font-bold text-xs transition-all">
                    <i class="fa-solid fa-microchip"></i>
                    <span>Simulasi 7-Tahap</span>
                </a>
            </div>
        </div>

        <!-- Section 1B: Panel Mitigasi Risiko Web Error & Antrean Offline (BCP Anti-Duplikat) -->
        <div id="bcp-resilience-panel" class="bg-white p-4 sm:p-5 rounded-2xl border border-sky-200/90 shadow-sm space-y-3 transition-all">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-sky-50 border border-sky-200 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-shield-virus text-[#1E4E79] text-base"></i>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm lg:text-base font-extrabold text-[#0F2942]">Mitigasi Risiko: Mode Web Error &amp; Antrean Offline (BCP Anti-Duplikat)</h2>
                        <span id="bcp-connection-badge" class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            WEB NORMAL (ONLINE) &middot; RPO=0
                        </span>
                    </div>
                </div>
                <label class="inline-flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl border border-rose-200 bg-rose-50/60 hover:bg-rose-50 cursor-pointer shrink-0 select-none">
                    <input type="checkbox" id="toggle-web-error-mode" onchange="toggleWebErrorSimulationMode(this.checked)" class="w-4 h-4 text-rose-600 focus:ring-rose-500 border-gray-300 rounded cursor-pointer">
                    <div class="text-xs leading-tight">
                        <span class="font-extrabold text-rose-800 block">Simulasi Web Error (HTTP 503)</span>
                        <span class="text-[10px] text-rose-600">Aktifkan untuk uji error &amp; antrean darurat</span>
                    </div>
                </label>
            </div>

            <div id="bcp-offline-queue-box" class="p-3.5 rounded-xl bg-slate-50/90 border border-slate-200 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span id="bcp-queue-count" class="px-2.5 py-0.5 rounded-full font-mono font-extrabold text-[11px] bg-white text-[#0F2942] border border-slate-300">
                            0 Antrean Offline
                        </span>
                        <span id="bcp-queue-summary" class="text-[11px] text-slate-600 font-medium">
                            Belum ada data tertunda. Aktifkan "Simulasi Web Error" lalu simpan kargo untuk menguji mode offline.
                        </span>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2 w-full sm:w-auto">
                        <button type="button" id="btn-bcp-duplicate-test" onclick="runCargoInputIdempotencyProof()" class="justify-center px-3 py-2 sm:py-1.5 rounded-lg text-[11px] font-bold bg-white hover:bg-amber-50 text-amber-800 border border-amber-300 transition-all cursor-pointer flex items-center gap-1.5 shadow-xs" title="Kirim payload yang sama 2x bersamaan dengan Idempotency-Key identik untuk membuktikan DB hanya masuk 1 data">
                            <i class="fa-solid fa-fingerprint"></i>
                            <span>Uji Kirim Ganda 2x (Anti-Double)</span>
                        </button>
                        <button type="button" id="btn-bcp-sync-now" onclick="flushOfflineBcpQueue()" class="justify-center px-3.5 py-2 sm:py-1.5 rounded-lg text-[11px] font-extrabold bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] transition-all cursor-pointer flex items-center gap-1.5 shadow-xs disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                            <i class="fa-solid fa-rotate"></i>
                            <span>Sinkronkan Antrean ke DB</span>
                        </button>
                    </div>
                </div>
                <div id="bcp-idemp-proof-banner" class="hidden rounded-lg border px-3 py-2 text-[11px] leading-relaxed"></div>
                <div id="bcp-offline-queue-list" class="hidden space-y-1.5 max-h-48 overflow-y-auto pr-1"></div>
            </div>
        </div>

        <!-- Section 2: Input Form Card (2-column grid on large screens) -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-3.5 sm:p-6 lg:p-8 rounded-2xl border border-[#A1D0F7]/65 shadow-sm">
            <form id="cargoForm" action="api/cargo_input.php" method="POST" autocomplete="off" onsubmit="event.preventDefault(); submitCargoForm('live');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8">
                    
                    <!-- Left column (lg:col-span-7) -->
                    <div class="lg:col-span-7 min-w-0 space-y-5 sm:space-y-6">
                        
                        <!-- Group 1: Informasi Pengiriman -->
                        <div class="p-3.5 sm:p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4 min-w-0">
                            <h3 class="text-sm font-bold text-[#0F2942] mb-3 flex items-center gap-2">
                                <i class="fa-solid fa-truck-ramp-box text-[#1E4E79]"></i>
                                Informasi Pengiriman
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="shipper">
                                        Nama Pengirim (Shipper) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="shipper" name="shipper" required 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="consignee">
                                        Nama Penerima (Consignee) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="consignee" name="consignee" required 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="shipper_address">
                                        Alamat Pengirim <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="shipper_address" name="shipper_address" required 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="consignee_address">
                                        Alamat Penerima <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="consignee_address" name="consignee_address" required 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="flight_id">
                                        Penerbangan / Rute Bandara <span class="text-rose-500">*</span>
                                    </label>
                                    <select id="flight_id" name="flight_id" required 
                                            class="w-full min-w-0 max-w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                        <option value="" selected hidden></option>
                                        <?php
                                            $renderFlightOption = function(array $fl) {
                                                $flOrig = !empty($fl['origin']) ? $fl['origin'] : 'CGK (Jakarta)';
                                                $flDest = !empty($fl['destination']) ? $fl['destination'] : '-';
                                                $flAirline = !empty($fl['airline']) ? (' · ' . $fl['airline']) : '';
                                                $flLabel = $fl['flight_number'] . ' · ' . $flOrig . ' → ' . $flDest . ' · ' . $fl['aircraft_type'] . $flAirline;
                                                ?>
                                                <option value="<?= htmlspecialchars($fl['id']) ?>"
                                                        data-flight-number="<?= htmlspecialchars($fl['flight_number']) ?>"
                                                        data-origin="<?= htmlspecialchars($flOrig) ?>"
                                                        data-destination="<?= htmlspecialchars($flDest) ?>"
                                                        data-aircraft="<?= htmlspecialchars($fl['aircraft_type']) ?>">
                                                    <?= htmlspecialchars($flLabel) ?>
                                                </option>
                                                <?php
                                            };
                                        ?>
                                        <?php if (!empty($domesticFlights)): ?>
                                            <optgroup label="Rute Domestik (Indonesia)">
                                                <?php foreach ($domesticFlights as $fl) { $renderFlightOption($fl); } ?>
                                            </optgroup>
                                        <?php endif; ?>
                                        <?php if (!empty($internationalFlights)): ?>
                                            <optgroup label="Rute Internasional (Ekspor / Freighter)">
                                                <?php foreach ($internationalFlights as $fl) { $renderFlightOption($fl); } ?>
                                            </optgroup>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="description">
                                        Deskripsi Barang <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="description" name="description" required 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                            </div>
                        </div>

                        <!-- Group 2: Detail Kargo -->
                        <div class="p-3.5 sm:p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4 min-w-0">
                            <h3 class="text-sm font-bold text-[#0F2942] mb-3 flex items-center gap-2">
                                <i class="fa-solid fa-boxes-stacked text-[#1E4E79]"></i>
                                Detail Kargo
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="commodity_type">
                                        Tipe Komoditas <span class="text-rose-500">*</span>
                                    </label>
                                    <select id="commodity_type" name="commodity_type" required 
                                            class="w-full min-w-0 max-w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                        <option value="" selected hidden></option>
                                        <option value="GENERAL_CARGO">GENERAL_CARGO</option>
                                        <option value="PERISHABLE">PERISHABLE</option>
                                        <option value="DANGEROUS_GOODS">DANGEROUS_GOODS</option>
                                        <option value="VALUABLE">VALUABLE</option>
                                        <option value="PHARMA">PHARMA</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="quantity">
                                        Jumlah Koli <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="number" id="quantity" name="quantity" required min="1" max="500" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="declared_weight_kg">
                                        Berat Deklarasi (kg) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="number" id="declared_weight_kg" name="declared_weight_kg" required min="1" max="15000" step="0.1" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div class="sm:col-span-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                        <label class="block text-xs font-bold text-[#0F2942]" for="volume_cbm">
                                            Volume Kargo (m&sup3; / CBM) <span class="text-rose-500">*</span>
                                        </label>
                                        <span id="input-volume-hea-badge" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                            Ambang Heavy Cargo: &ge; 0.90 m&sup3; atau &ge; 150 kg
                                        </span>
                                    </div>
                                    <input type="number" id="volume_cbm" name="volume_cbm" required min="0.01" max="50" step="0.01" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                    <p class="text-[11px] text-slate-500 mt-1" id="input-volume-hea-hint">
                                        Jika volume &ge; <strong>0.90 m&sup3;</strong> (berat volumetrik IATA &ge; 150 kg) atau berat &ge; 150 kg, kargo otomatis berstatus <strong>Heavy Cargo (HEA)</strong> dan memicu notifikasi tambahan pembayaran pada tahap penimbangan &amp; ULD.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Group 3: Data Pre-Gate Truk (Diisi Pengirim / Transporter sebelum tiba — Dock oleh TMS di Gate) -->
                        <div class="p-3.5 sm:p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4 min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <div>
                                    <h3 class="text-sm font-bold text-[#0F2942] flex items-center gap-2">
                                        <i class="fa-solid fa-truck text-[#1E4E79]"></i>
                                        Data Truk &amp; Booking Pre-Gate (Forwarder / Transporter)
                                    </h3>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        Diisi sebelum truk berangkat ke bandara. Nomor dock diumumkan ke supir lewat <strong>LED VMS Gerbang</strong> saat check-in TMS (Tahap 1).
                                    </p>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200">
                                    Auto-Sync ke TMS
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="driver_name">
                                        Nama Sopir
                                    </label>
                                    <input type="text" id="driver_name" name="driver_name" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="truck_plate">
                                        Plat Nomor Truk
                                    </label>
                                    <input type="text" id="truck_plate" name="truck_plate" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all uppercase font-mono">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="transporter_company">
                                        Vendor / Perusahaan Transporter
                                    </label>
                                    <input type="text" id="transporter_company" name="transporter_company" 
                                           value="" 
                                           autocomplete="off"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0F2942] mb-1.5" for="dock_slot">
                                        Penentuan Dermaga (Dock Slot TMS)
                                    </label>
                                    <select id="dock_slot" name="dock_slot" 
                                            class="w-full min-w-0 max-w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none transition-all font-semibold">
                                        <option value="" selected hidden></option>
                                        <option value="AUTO">Otomatis Dialokasikan TMS di Gerbang (Rekomendasi)</option>
                                        <option value="DOCK-01">Override Manual: Dermaga 01 (DOCK-01)</option>
                                        <option value="DOCK-02">Override Manual: Dermaga 02 (DOCK-02)</option>
                                        <option value="DOCK-03">Override Manual: Dermaga 03 (DOCK-03)</option>
                                    </select>
                                    <p class="text-[10.5px] text-slate-500 mt-1">Dengan mode otomatis, TMS memilih bay kosong &amp; menampilkannya di papan LED Gerbang untuk supir saat tiba.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Group 4: Screening Otomatis Hybrid AI Agent (LangGraph + Google AI Studio) -->
                        <div class="p-3.5 sm:p-5 rounded-2xl bg-violet-50/70 border border-violet-200/90 space-y-3 min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-[#0F2942] flex items-center gap-2">
                                    <i class="fa-solid fa-robot text-violet-600"></i>
                                    Screening Keamanan Otomatis (Hybrid AI Agent)
                                </h3>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span id="avsec-hybrid-status-badge" class="text-[10px] font-extrabold text-violet-700 bg-white border border-violet-200 rounded-full px-2.5 py-0.5">
                                        LangGraph + Gemini AI
                                    </span>
                                    <button type="button" onclick="openGeminiConfigModal()" class="text-[10px] font-bold text-[#1E4E79] bg-white hover:bg-sky-50 border border-sky-300 rounded-full px-2.5 py-0.5 cursor-pointer transition-all flex items-center gap-1" title="Atur Google AI Studio GEMINI_API_KEY &amp; model Gemini">
                                        <i class="fa-solid fa-key text-[9px]"></i>
                                        <span>Atur API Key</span>
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                <strong>Tanpa tombol manual CLEARED / SUSPECT.</strong> Saat Anda mengisi atau mengirim data kargo, AI Agent Hybrid otomatis memeriksa kelengkapan manifes, kata kunci Dangerous Goods terselubung, kesesuaian kategori komoditas, serta rasio kepadatan fisik (berat &divide; volume).
                            </p>
                            <div id="live-ai-prescreen-box" class="p-3 rounded-xl bg-white border border-violet-200 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span id="live-ai-prescreen-badge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-600 border border-slate-200">
                                        <i class="fa-solid fa-hourglass-half"></i> Pra-Cek Lokal: Menunggu Input Data
                                    </span>
                                    <button type="button" id="btn-test-hybrid-ai" onclick="analyzeCargoWithHybridAi()" class="px-3 py-1 rounded-lg text-[11px] font-bold bg-violet-600 hover:bg-violet-700 text-white transition-all cursor-pointer flex items-center gap-1.5 shadow-xs">
                                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                                        <span>Analisis AI Sekarang</span>
                                    </button>
                                </div>
                                <p id="live-ai-prescreen-text" class="text-[11px] text-slate-600 leading-snug">
                                    Kepadatan fisik dan deskripsi barang akan otomatis dianalisis untuk mendeteksi data tidak sesuai atau barang berbahaya.
                                </p>
                                <div id="live-ai-remote-result" class="hidden pt-2 border-t border-slate-100 text-[11px]"></div>
                            </div>
                        </div>

                        <!-- Group 5: Generator Input Otomatis Pre-Gate (Campuran Normal & Anomali) -->
                        <div id="autoPreGateGeneratorBox" class="p-3.5 sm:p-5 rounded-2xl bg-gradient-to-br from-sky-50/80 via-white to-amber-50/60 border border-[#1E4E79]/30 space-y-3 shadow-xs min-w-0 overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-[#0F2942] flex items-center gap-2 min-w-0">
                                    <i class="fa-solid fa-bolt text-amber-500 shrink-0"></i>
                                    <span>Input Otomatis Data Pre-Gate (Normal + Anomali)</span>
                                </h3>
                                <span class="text-[10px] font-extrabold text-[#1E4E79] bg-sky-50 border border-sky-200 rounded-full px-2.5 py-0.5 uppercase tracking-wider whitespace-nowrap">
                                    PRE-GATE · TAS SCHEDULED
                                </span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Generate batch kargo &amp; armada truk otomatis dalam status <strong>PRE-GATE (REGISTERED)</strong>. Sebagian data valid dan sebagian sengaja memuat anomali (X-Ray Tersembunyi, DG Tak Terdeklarasi, Deviasi Berat &gt; &plusmn;5% e-CCA, atau Overload ULD AKE &gt; 1.588 kg) agar terdeteksi oleh sistem simulasi.
                            </p>
                            <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5 pt-1 min-w-0">
                                <select id="autoBatchCount" aria-label="Jumlah Data Batch Pre-Gate" class="w-full sm:w-auto min-w-0 max-w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-xs font-bold text-[#0F2942] focus:border-[#A1D0F7] focus:ring-2 focus:ring-[#A1D0F7]/20 focus:outline-none">
                                    <option value="3">3 Data Pre-Gate (2 Normal + 1 Anomali)</option>
                                    <option value="5" selected>5 Data Pre-Gate (3 Normal + 2 Anomali)</option>
                                    <option value="8">8 Data Pre-Gate (4 Normal + 4 Anomali Lengkap)</option>
                                </select>
                                <button type="button" id="btn-auto-pregate-batch" onclick="generateAutoPreGateBatch()" class="w-full sm:w-auto px-4 py-2.5 rounded-xl font-extrabold text-white bg-gradient-to-r from-[#1E4E79] to-[#0F2942] hover:opacity-95 shadow-md shadow-sky-900/15 transition-all text-xs flex items-center justify-center gap-2 cursor-pointer text-center">
                                    <i class="fa-solid fa-wand-magic-sparkles text-amber-300 shrink-0"></i>
                                    <span>Generate Batch Pre-Gate Otomatis</span>
                                </button>
                                <button type="button" id="btn-autofill-form" onclick="fillRandomPreGateForm()" class="w-full sm:w-auto px-3.5 py-2.5 rounded-xl font-bold text-[#1E4E79] bg-white hover:bg-sky-50 border border-sky-300 transition-all text-xs flex items-center justify-center gap-1.5 cursor-pointer text-center">
                                    <i class="fa-solid fa-shuffle shrink-0"></i>
                                    <span>Isi Form Acak</span>
                                </button>
                            </div>
                        </div>

                    </div>

                    <!-- Right column (lg:col-span-5): Preview Card & Flow Diagram -->
                    <div class="lg:col-span-5 min-w-0">
                        <div class="lg:sticky lg:top-24 bg-slate-50 border border-slate-200/90 rounded-2xl p-4 sm:p-5 space-y-4 shadow-sm min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-2 h-4 shrink-0 rounded-full bg-[#1E4E79]"></span>
                                    <h3 class="text-sm font-bold text-[#0F2942] whitespace-nowrap">Preview Data Kargo</h3>
                                </div>
                                <span id="prev-xray" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-violet-50 text-violet-700 border border-violet-200 whitespace-nowrap shrink-0">
                                    🤖 Evaluasi AI Agent
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">AWB Number</span>
                                    <span class="font-mono font-bold text-slate-700 text-xs">Auto-generated</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">SSCC</span>
                                    <span class="font-mono font-bold text-[#1E4E79] text-xs">Auto-generated</span>
                                </div>
                            </div>

                            <div class="bg-white p-3 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-[10px] uppercase font-bold text-slate-400">Rute Pengiriman</span>
                                    <span id="prev-commodity" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                        -
                                    </span>
                                </div>
                                <div class="text-xs font-semibold text-[#0F2942] flex items-center gap-1.5 flex-wrap">
                                    <i class="fa-solid fa-location-dot text-[10px] text-[#1E4E79]"></i>
                                    <span id="prev-shipper-address">-</span>
                                    <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                                    <span id="prev-consignee-address">-</span>
                                </div>
                                <div class="text-[11px] text-slate-600 pt-1.5 border-t border-slate-100 flex items-center gap-1.5 flex-wrap">
                                    <i class="fa-solid fa-plane-departure text-[#1E4E79] text-[10px]"></i>
                                    <span id="prev-flight-route" class="font-semibold text-[#0F2942]">-</span>
                                </div>
                            </div>

                            <div class="bg-white p-3 rounded-xl border border-slate-200 space-y-2">
                                <span class="text-[10px] uppercase font-bold text-slate-400 block">Pengirim, Penerima &amp; Deskripsi Barang</span>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 block">Nama Pengirim</span>
                                        <span id="prev-shipper" class="font-semibold text-[#0F2942] break-words">-</span>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 block">Nama Penerima</span>
                                        <span id="prev-consignee" class="font-semibold text-[#0F2942] break-words">-</span>
                                    </div>
                                </div>
                                <div class="text-xs text-slate-600 pt-1.5 border-t border-slate-100 flex items-start gap-1.5">
                                    <i class="fa-solid fa-box text-slate-400 text-xs mt-0.5"></i>
                                    <span id="prev-desc" class="line-clamp-2">-</span>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2 text-xs">
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Berat</span>
                                    <span id="prev-weight" class="font-bold text-[#0F2942] text-xs">-</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Volume (CBM)</span>
                                    <span id="prev-volume" class="font-bold text-[#0F2942] text-xs">-</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Kuantitas</span>
                                    <span id="prev-qty" class="font-bold text-[#0F2942] text-xs">-</span>
                                </div>
                            </div>
                            <div id="prev-hea-notice" class="hidden p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-[11px] text-amber-900 font-semibold flex items-center gap-2">
                                <i class="fa-solid fa-weight-hanging text-amber-600"></i>
                                <span id="prev-hea-notice-text">Status: Heavy Cargo (HEA)</span>
                            </div>

                            <div class="bg-white p-2.5 sm:p-3 rounded-xl border border-slate-200 text-xs space-y-1.5 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-[10px] uppercase font-bold text-slate-400">Data Masuk ke TMS (Filter Khusus TMS)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-sky-50 text-[#1E4E79] font-bold border border-sky-200 whitespace-nowrap">Zero Re-entry</span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span id="prev-plate" class="font-mono font-bold text-slate-800">-</span>
                                    <span class="text-slate-500 text-[11px] flex items-center gap-1 min-w-0">
                                        <i class="fa-solid fa-id-card text-slate-400 text-[10px] shrink-0"></i>
                                        <span id="prev-driver" class="truncate">-</span>
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-1.5 text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                                    <span id="prev-transporter" class="truncate min-w-0 flex-1">-</span>
                                    <span class="font-mono text-[#1E4E79] font-semibold whitespace-nowrap flex-shrink-0">TAS: Auto-generated</span>
                                </div>
                            </div>

                            <div class="pt-2">
                                <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-2 text-center">
                                    Visual Alur Jalur Kargo
                                </span>
                                <div id="flow-diagram" class="p-3 bg-white rounded-xl border border-slate-200">
                                    <!-- Diisi oleh JS updateFlowDiagram() -->
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Section 3: Submit Buttons Row -->
                <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center justify-end gap-3">
                    <button type="reset" onclick="resetCargoFormState()" class="px-4 py-3 rounded-xl font-bold text-slate-600 border border-slate-300 bg-white hover:bg-slate-50 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-rotate-left"></i>
                        <span>Reset</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('tms')" class="cargo-submit-btn px-4 py-3 rounded-xl font-bold text-[#0F2942] border border-slate-300 bg-white hover:bg-slate-50 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-truck text-[#1E4E79]"></i>
                        <span>Simpan &amp; TMS</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('stay')" class="cargo-submit-btn px-4 py-3 rounded-xl font-bold text-[#1E4E79] border-2 border-[#1E4E79] bg-sky-50/70 hover:bg-sky-100/70 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm" title="Simpan ke Database &amp; Antrean Live lalu langsung input truk berikutnya">
                        <i class="fa-solid fa-plus text-[#1E4E79]"></i>
                        <span>Simpan &amp; Input Truk Lagi</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('live')" class="cargo-submit-btn px-6 py-3 rounded-xl font-extrabold text-white shadow-xl shadow-sky-900/25 hover:opacity-95 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer ring-2 ring-sky-400/40" style="background: linear-gradient(135deg, #A1D0F7 0%, #1E4E79 50%, #0F2942 100%);">
                        <i class="fa-solid fa-play text-amber-300 text-sm"></i>
                        <span>Simpan &amp; Langsung Simulasi Live</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Section 4: Existing Cargo Table -->
        <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-3.5 sm:p-6 lg:p-8 rounded-2xl border border-[#A1D0F7]/65 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-gray-100">
                <div class="flex items-start sm:items-center gap-2.5 min-w-0">
                    <span class="w-2 sm:w-2.5 h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                    <div class="min-w-0">
                        <h2 class="text-base sm:text-lg lg:text-xl font-extrabold text-[#0F2942]">Kargo yang Sudah Terdaftar</h2>
                        <p class="text-xs text-slate-500 leading-relaxed">Daftar kargo hasil Single Entry Point yang otomatis terintegrasi ke Dashboard TMS, Simulasi 7-Tahap, dan Simulasi Live.</p>
                    </div>
                </div>
                <span id="registered-cargo-count" class="px-3 py-1 rounded-full text-xs font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/20 self-start sm:self-auto">
                    <?= count($existingCargos) ?> Kargo Tersedia
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full md:min-w-[820px] mobile-card-table text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-gray-200 text-slate-500 font-bold uppercase tracking-wider text-[11px]">
                            <th class="py-3 px-4">AWB &amp; SSCC</th>
                            <th class="py-3 px-4">Deskripsi</th>
                            <th class="py-3 px-4">Tipe</th>
                            <th class="py-3 px-4">Berat</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Truk (TMS)</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="registered-cargo-tbody" class="divide-y divide-gray-100">
                        <?php if (empty($existingCargos)): ?>
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-400">
                                    <i class="fa-solid fa-box-open text-2xl mb-2 text-slate-300 block"></i>
                                    Belum ada kargo terdaftar. Silakan isi formulir di atas untuk memulai simulasi.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($existingCargos as $cargo): 
                                $xrayHint = $cargo['status'];
                                $preGateProfile = null;
                                $preGateAnomalyLabel = null;
                                $rowShipperAddr = null;
                                $rowConsigneeAddr = null;
                                $rowFlightRoute = null;
                                if (!empty($cargo['cargo_payload'])) {
                                    $decodedPayload = json_decode($cargo['cargo_payload'], true);
                                    if (is_array($decodedPayload)) {
                                        $sysMeta = $decodedPayload['system_metadata'] ?? [];
                                        $ciMeta = $decodedPayload['cargo_identity'] ?? [];
                                        if (!empty($sysMeta['pre_alert_xray_scenario'])) {
                                            $xrayHint = $sysMeta['pre_alert_xray_scenario'];
                                        }
                                        $preGateProfile = $sysMeta['pre_gate_profile'] ?? null;
                                        $preGateAnomalyLabel = $sysMeta['pre_gate_anomaly_label'] ?? null;
                                        $rowShipperAddr = $sysMeta['shipper_address'] ?? ($ciMeta['shipper_address'] ?? null);
                                        $rowConsigneeAddr = $sysMeta['consignee_address'] ?? ($ciMeta['consignee_address'] ?? null);
                                        $flNum = $sysMeta['selected_flight_number'] ?? ($decodedPayload['lifecycle']['assigned_flight'] ?? null);
                                        $flDest = $sysMeta['selected_flight_destination'] ?? ($ciMeta['destination'] ?? null);
                                        if ($flNum && $flDest) {
                                            $rowFlightRoute = $flNum . ' → ' . $flDest;
                                        }
                                    }
                                }
                                $isRegistered = (strtoupper((string)$cargo['status']) === 'REGISTERED');
                            ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-[#0F2942] font-mono text-xs"><?= htmlspecialchars($cargo['awb_number']) ?></div>
                                        <div class="text-[10px] text-slate-400 font-mono"><?= htmlspecialchars($cargo['sscc']) ?></div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-slate-800 max-w-[220px] truncate" title="<?= htmlspecialchars($cargo['description']) ?>">
                                            <?= htmlspecialchars($cargo['description']) ?>
                                        </div>
                                        <div class="text-[10px] text-slate-500 truncate max-w-[220px]">
                                            <?= htmlspecialchars($cargo['shipper']) ?> &rarr; <?= htmlspecialchars($cargo['consignee']) ?>
                                        </div>
                                        <?php if ($rowFlightRoute || ($rowShipperAddr && $rowConsigneeAddr)): ?>
                                            <div class="text-[9.5px] text-slate-400 truncate max-w-[220px]" title="<?= htmlspecialchars(($rowFlightRoute ? $rowFlightRoute . ' · ' : '') . ($rowShipperAddr ? ($rowShipperAddr . ' → ' . $rowConsigneeAddr) : '')) ?>">
                                                <?= $rowFlightRoute ? '<span class="font-semibold text-[#1E4E79]">' . htmlspecialchars($rowFlightRoute) . '</span>' : '' ?>
                                                <?= ($rowFlightRoute && $rowShipperAddr && $rowConsigneeAddr) ? ' &middot; ' : '' ?>
                                                <?= ($rowShipperAddr && $rowConsigneeAddr) ? htmlspecialchars($rowShipperAddr . ' → ' . $rowConsigneeAddr) : '' ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700">
                                            <?= htmlspecialchars($cargo['commodity_type']) ?>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-700"><?= number_format($cargo['declared_weight_kg'], 1) ?> kg</div>
                                        <div class="text-[10px] text-slate-400"><?= (int)$cargo['quantity'] ?> koli</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <?php
                                            $statusUpperRow = strtoupper((string)$cargo['status']);
                                            $statusTextRow = $isRegistered
                                                ? 'PRE-GATE · REGISTERED'
                                                : ($statusUpperRow === 'RETURNED_TO_TRUCK' ? 'DITOLAK · Kembali ke Truk' : $cargo['status']);
                                        ?>
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border <?= getStatusBadgeClass($cargo['status']) ?>">
                                            <?= htmlspecialchars($statusTextRow) ?>
                                        </span>
                                        <?php if ($isRegistered): ?>
                                            <div class="text-[10px] text-slate-500 mt-1 flex items-center gap-1 flex-wrap">
                                                <span class="font-mono text-[#1E4E79] font-semibold">TAS: <?= htmlspecialchars($cargo['truck_status'] ?? 'SCHEDULED') ?></span>
                                                <?php if ($preGateProfile && $preGateProfile !== 'NORMAL_PREGATE'): ?>
                                                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold text-[9px]" title="<?= htmlspecialchars($preGateAnomalyLabel ?? 'Anomali Siap Uji Simulasi') ?>">
                                                        Anomali Uji
                                                    </span>
                                                <?php elseif ($preGateProfile === 'NORMAL_PREGATE'): ?>
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-[9px]">
                                                        Valid Pre-Gate
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-mono font-bold text-slate-700"><?= htmlspecialchars($cargo['truck_plate'] ?? '-') ?></div>
                                        <div class="text-[10px] text-slate-400"><?= htmlspecialchars($cargo['dock_slot'] ?? '-') ?> &bull; <?= htmlspecialchars($cargo['booking_code'] ?? '-') ?></div>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                            <a href="simulation?system=tms&cargo_id=<?= urlencode($cargo['id']) ?>" 
                                               class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-600 hover:text-white transition-all shadow-xs" 
                                               title="Lihat Data Truk di Dashboard TMS">
                                                <i class="fa-solid fa-truck"></i>
                                                <span>TMS</span>
                                            </a>
                                            <?php $liveModeSuffix = ((int)$cargo['current_stage'] <= 1 && strtoupper((string)($cargo['status'] ?? '')) === 'REGISTERED') ? '&mode=autopilot' : ''; ?>
                                            <a href="simulation_live?cargo_id=<?= urlencode($cargo['id']) . $liveModeSuffix ?>&autostart=1" 
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-sky-600 text-white hover:bg-sky-700 transition-all shadow-xs" 
                                               title="Simulasi Live (Input &amp; Visual)">
                                                <i class="fa-solid fa-gamepad text-amber-300"></i>
                                                <span>Live 3D</span>
                                            </a>
                                            <a href="simulation?cargo_id=<?= urlencode($cargo['id']) ?>" 
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-all shadow-xs" 
                                               title="Simulasi 7-Tahap">
                                                <i class="fa-solid fa-chart-column text-[#1E4E79]"></i>
                                                <span>7-Tahap</span>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script>
// Reset form state back to empty fields & clean preview
function resetCargoFormState() {
    singlePreGateOverride = null;
    const remoteBox = document.getElementById('live-ai-remote-result');
    if (remoteBox) {
        delete remoteBox.dataset.dirtyForm;
        remoteBox.classList.add('hidden');
        remoteBox.innerHTML = '';
    }
    setTimeout(() => {
        const form = document.getElementById('cargoForm');
        if (form) {
            if (form.flight_id) form.flight_id.value = '';
            if (form.commodity_type) form.commodity_type.value = '';
            if (form.dock_slot) form.dock_slot.value = '';
        }
        updatePreview();
    }, 50);
}

// Live preview update
function updatePreview() {
    const form = document.getElementById('cargoForm');
    const shipperVal = (form.shipper?.value || '').trim();
    const consigneeVal = (form.consignee?.value || '').trim();
    const shipperAddrVal = (form.shipper_address?.value || '').trim();
    const consigneeAddrVal = (form.consignee_address?.value || '').trim();
    const flightSel = form.flight_id;
    const flightOpt = (flightSel && flightSel.selectedIndex >= 0) ? flightSel.options[flightSel.selectedIndex] : null;
    const flightRouteLabel = (flightSel && flightSel.value && flightOpt)
        ? `${flightOpt.dataset.flightNumber || ''} · ${flightOpt.dataset.origin || 'CGK'} → ${flightOpt.dataset.destination || ''}`
        : '';
    const descVal = (form.description?.value || '').trim();
    const commodityVal = (form.commodity_type?.value || '').trim();
    const qtyRaw = (form.quantity?.value || '').trim();
    const wtRaw = (form.declared_weight_kg?.value || '').trim();
    const volRaw = (form.volume_cbm?.value || '').trim();

    const wtNum = parseFloat(wtRaw);
    const volNum = parseFloat(volRaw);
    const hasWt = wtRaw !== '' && Number.isFinite(wtNum) && wtNum > 0;
    const hasVol = volRaw !== '' && Number.isFinite(volNum) && volNum > 0;

    // Update preview elements: Route card vs Shipper/Consignee/Cargo card
    const prevShipAddrEl = document.getElementById('prev-shipper-address');
    const prevConsAddrEl = document.getElementById('prev-consignee-address');
    const prevFlightRouteEl = document.getElementById('prev-flight-route');
    if (prevShipAddrEl) prevShipAddrEl.textContent = shipperAddrVal || '-';
    if (prevConsAddrEl) prevConsAddrEl.textContent = consigneeAddrVal || '-';
    if (prevFlightRouteEl) prevFlightRouteEl.textContent = flightRouteLabel || '-';

    document.getElementById('prev-shipper').textContent = shipperVal || '-';
    document.getElementById('prev-consignee').textContent = consigneeVal || '-';
    document.getElementById('prev-desc').textContent = descVal || '-';
    document.getElementById('prev-commodity').textContent = commodityVal || '-';

    const wtVal = hasWt ? wtNum : 0;
    const volVal = hasVol ? volNum : 0;
    const volWt = hasVol ? +(volVal * 166.67).toFixed(1) : 0;
    const isHeaByVol = hasVol && volVal >= 0.90;
    const isHeaByWt = hasWt && wtVal >= 150.0;
    const isHeaPreview = isHeaByVol || isHeaByWt;
    const chgWt = Math.max(wtVal, volWt);
    const surchargeEst = isHeaPreview ? (250000 + Math.round(Math.max(0, chgWt - 150) * 500)) : 0;

    document.getElementById('prev-weight').textContent = hasWt ? (wtVal + ' kg') : '-';
    const prevVolEl = document.getElementById('prev-volume');
    if (prevVolEl) prevVolEl.textContent = hasVol ? (volVal.toFixed(2) + ' m³') : '-';
    document.getElementById('prev-qty').textContent = qtyRaw ? (qtyRaw + ' koli') : '-';

    const heaInputBadge = document.getElementById('input-volume-hea-badge');
    if (heaInputBadge) {
        if (isHeaPreview) {
            heaInputBadge.textContent = `HEAVY CARGO (HEA) · +Rp ${surchargeEst.toLocaleString('id-ID')}`;
            heaInputBadge.className = 'text-[10px] font-extrabold px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-300';
        } else {
            heaInputBadge.textContent = 'Ambang Heavy Cargo: >= 0.90 m³ atau >= 150 kg';
            heaInputBadge.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200';
        }
    }
    const prevHeaBox = document.getElementById('prev-hea-notice');
    const prevHeaTxt = document.getElementById('prev-hea-notice-text');
    if (prevHeaBox && prevHeaTxt) {
        if (isHeaPreview) {
            prevHeaBox.classList.remove('hidden');
            const sebab = [];
            if (isHeaByVol) sebab.push(`Volume ${volVal.toFixed(2)} m³ >= 0.90 m³ (${volWt} kg vol)`);
            if (isHeaByWt) sebab.push(`Berat ${wtVal} kg >= 150 kg`);
            prevHeaTxt.innerHTML = `<strong>HEAVY CARGO (HEA):</strong> ${sebab.join(' &amp; ')} &rarr; Est. tambahan pembayaran <strong>Rp ${surchargeEst.toLocaleString('id-ID')}</strong>`;
        } else {
            prevHeaBox.classList.add('hidden');
        }
    }

    const driverVal = (form.driver_name?.value || '').trim();
    const transVal = (form.transporter_company?.value || '').trim();
    const plateVal = (form.truck_plate?.value || '').trim().toUpperCase();
    const rawDockVal = form.dock_slot ? form.dock_slot.value : '';
    const dockText = (rawDockVal === 'AUTO')
        ? 'Dock: Auto TMS di Gate'
        : rawDockVal;

    document.getElementById('prev-driver').textContent = driverVal || '-';
    const transEl = document.getElementById('prev-transporter');
    if (transEl && form.transporter_company) {
        transEl.textContent = transVal || '-';
    }
    const prevPlateEl = document.getElementById('prev-plate');
    if (prevPlateEl) {
        if (plateVal && dockText) {
            prevPlateEl.textContent = plateVal + ' • ' + dockText;
        } else if (plateVal) {
            prevPlateEl.textContent = plateVal;
        } else if (dockText) {
            prevPlateEl.textContent = dockText;
        } else {
            prevPlateEl.textContent = '-';
        }
    }
    
    // Analisis pra-cek lokal real-time (deteksi data buruk, DG terselubung, dan anomali kepadatan)
    const hasAnyCargoData = Boolean(descVal || commodityVal || hasWt || hasVol || qtyRaw);
    const preCheck = evaluateLocalManifestSignals(form, wtVal, volVal);
    const xrayBadge = document.getElementById('prev-xray');
    const preBox = document.getElementById('live-ai-prescreen-box');
    const preBadge = document.getElementById('live-ai-prescreen-badge');
    const preText = document.getElementById('live-ai-prescreen-text');
    const remoteBox = document.getElementById('live-ai-remote-result');
    if (remoteBox && remoteBox.dataset.dirtyForm !== 'keep') {
        remoteBox.classList.add('hidden');
    }

    if (!hasAnyCargoData) {
        if (xrayBadge) {
            xrayBadge.textContent = '🤖 Evaluasi AI Agent';
            xrayBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200';
        }
        if (preBox) preBox.className = 'p-3 rounded-xl bg-white border border-violet-200 space-y-2';
        if (preBadge) {
            preBadge.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-600 border border-slate-200';
            preBadge.innerHTML = `<i class="fa-solid fa-hourglass-half"></i> Pra-Cek Lokal: Menunggu Input Data`;
        }
        if (preText) {
            preText.textContent = 'Kepadatan fisik dan deskripsi barang akan otomatis dianalisis untuk mendeteksi data tidak sesuai atau barang berbahaya.';
        }
    } else if (preCheck.issues.length > 0) {
        if (xrayBadge) {
            xrayBadge.textContent = '⚠ Potensi SUSPECT (AI)';
            xrayBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-300';
        }
        if (preBox) preBox.className = 'p-3 rounded-xl bg-rose-50/70 border border-rose-300 space-y-2';
        if (preBadge) {
            preBadge.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300';
            preBadge.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> Terindikasi SUSPECT (${preCheck.issues.length} temuan)`;
        }
        if (preText) preText.textContent = preCheck.issues.join(' · ');
    } else {
        if (xrayBadge) {
            xrayBadge.textContent = '🤖 Evaluasi AI Hybrid';
            xrayBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200';
        }
        if (preBox) preBox.className = 'p-3 rounded-xl bg-white border border-violet-200 space-y-2';
        if (preBadge) {
            preBadge.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200';
            preBadge.innerHTML = `<i class="fa-solid fa-shield-check"></i> Pra-Cek Lokal: Manifes Konsisten`;
        }
        if (preText) {
            const densInfo = preCheck.density ? ` Kepadatan ${preCheck.density} kg/m³ wajar.` : '';
            preText.textContent = `Data manifes terlihat konsisten.${densInfo} AI Hybrid tetap menganalisis ulang saat disimpan & di Tahap 4 X-Ray.`;
        }
    }

    // Update flow diagram
    updateFlowDiagram(preCheck.issues.length > 0);
}

function evaluateLocalManifestSignals(form, wtVal, volVal) {
    const desc = (form.description?.value || '').trim();
    const descLower = desc.toLowerCase();
    const normDesc = descLower.replace(/[^a-z0-9]/g, '');
    const commType = (form.commodity_type?.value || '').toUpperCase();
    const qty = parseFloat(form.quantity?.value || '0') || 0;
    const density = (volVal > 0 && wtVal > 0) ? Math.round((wtVal / volVal) * 10) / 10 : null;
    const avgPiece = (qty > 0 && wtVal > 0) ? Math.round((wtVal / qty) * 100) / 100 : null;
    const issues = [];

    const placeholders = ['barang', 'paket', 'dos', 'dus', 'kargo', 'cargo', 'item', 'lain', 'lain-lain', 'lainnya', 'misc', 'sample', 'tes', 'test', 'testing', 'coba', 'dummy', 'asdf', 'qwer', 'xxx', 'zzz', 'abc', '123', 'general', 'none', 'n/a', 'na', 'unknown', '-'];
    if (desc && (desc.length < 5 || normDesc.length < 4 || /(.)\1{3,}/i.test(normDesc) || !/[a-z]/i.test(desc) || placeholders.includes(descLower) || placeholders.includes(normDesc))) {
        issues.push('Deskripsi manifes terlalu samar / tidak spesifik');
    }

    const dgTerms = ['lithium', 'li-ion', 'baterai', 'battery', 'power bank', 'powerbank', 'vape', 'rokok elektrik', 'aerosol', 'spray', 'semprotan', 'pilox', 'tabung', 'gas', 'lpg', 'oksigen', 'butana', 'korek api', 'bensin', 'thinner', 'tiner', 'spiritus', 'alkohol', 'parfum', 'petasan', 'mercon', 'kembang api', 'asam', 'korosif', 'accu', 'aki basah', 'peroksida', 'kaporit', 'pestisida', 'racun', 'radioaktif', 'dry ice', 'es kering', 'magnet'];
    const dgHits = dgTerms.filter(k => new RegExp(`(?<![a-z0-9])${k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?![a-z0-9])`, 'i').test(descLower));
    if (dgHits.length > 0) {
        issues.push(`Terindikasi kata Dangerous Goods (${dgHits.slice(0, 3).join(', ')})`);
    } else if (commType === 'DANGEROUS_GOODS') {
        issues.push('Komoditas dideklarasikan DANGEROUS_GOODS (wajib inspeksi khusus DGD)');
    }

    const isLight = ['garmen', 'tekstil', 'pakaian', 'baju', 'kaos', 'kain', 'katun', 'kapas', 'busa', 'kertas', 'karton', 'buah', 'sayur', 'kerupuk', 'roti', 'sepatu', 'tas', 'insulasi']
        .some(lh => new RegExp(`(?<![a-z0-9])${lh}(?![a-z0-9])`, 'i').test(descLower));
    const hasHeavyTerm = /(besi|baja|logam|mesin|turbin|kompresor|valve|aki|baterai|timbal|steel|metal)/i.test(descLower);
    if (density !== null) {
        if (isLight && !hasHeavyTerm && density >= 950) {
            issues.push(`Anomali kepadatan ekstrem ${density} kg/m³ untuk "${desc}" (indikasi penyembunyian)`);
        } else if (!hasHeavyTerm && density >= 2200) {
            issues.push(`Kepadatan sangat tinggi (${density} kg/m³ > 2.200 kg/m³) tanpa keterangan material logam`);
        } else if (volVal >= 1.5 && density <= 12) {
            issues.push(`Kepadatan terlalu rendah (${density} kg/m³) — data berat/volume janggal`);
        }
    }
    if (avgPiece !== null && avgPiece < 0.15 && qty >= 10) {
        issues.push(`Rasio berat ${avgPiece} kg/koli tidak wajar untuk ${qty} koli`);
    }
    if ((commType === 'PHARMA' || commType === 'PERISHABLE') && /(besi|baja|oli|bensin|thinner|elektronik|baterai|kimia|cat)/i.test(descLower)) {
        issues.push(`Deskripsi tidak sesuai kategori ${commType}`);
    }

    return { issues, density, avgPiece };
}

function analyzeCargoWithHybridAi() {
    const form = document.getElementById('cargoForm');
    const outBox = document.getElementById('live-ai-remote-result');
    const btn = document.getElementById('btn-test-hybrid-ai');
    if (!form || !outBox) return;

    if (!(form.description?.value || '').trim() && !(form.declared_weight_kg?.value || '').trim()) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'warning',
            title: 'Isi deskripsi barang & berat kargo terlebih dahulu sebelum analisis AI.',
            showConfirmButton: false,
            timer: 2400
        });
        return;
    }

    outBox.classList.remove('hidden');
    outBox.dataset.dirtyForm = 'keep';
    outBox.innerHTML = '<div class="text-violet-700 font-semibold"><i class="fa-solid fa-spinner fa-spin mr-1.5"></i>Memanggil Hybrid AI (LangGraph + Google AI Studio Gemini)...</div>';
    if (btn) btn.disabled = true;

    const payload = {
        cargo: {
            cargo_id: 'CRG-DEMO',
            awb: 'PREVIEW-' + Date.now().toString().slice(-4),
            description: form.description?.value || '',
            commodity_type: form.commodity_type?.value || 'GENERAL_CARGO',
            quantity: parseInt(form.quantity?.value || '1', 10) || 1,
            declared_weight_kg: parseFloat(form.declared_weight_kg?.value || '0') || 0,
            volume_cbm: parseFloat(form.volume_cbm?.value || '0') || null,
            shipper: form.shipper?.value || '',
            shipper_address: form.shipper_address?.value || '',
            consignee: form.consignee?.value || '',
            consignee_address: form.consignee_address?.value || '',
            flight_id: form.flight_id?.value || ''
        }
    };

    fetch('api/avsec_agent.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success || !res.agent) throw new Error(res.message || 'Gagal menganalisis');
        const ag = res.agent;
        const isSus = ag.decision === 'SUSPECT';
        const engineDesc = ag.llm?.used ? `${ag.engine} · ${ag.llm.model}` : (ag.engine || 'hybrid');
        const reasons = (ag.reasoning || []).slice(0, 4).map(x => `<li>${escHtmlInput(x)}</li>`).join('');
        outBox.innerHTML = `
            <div class="p-2.5 rounded-lg border ${isSus ? 'bg-rose-50 border-rose-300 text-rose-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900'} space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-extrabold">${isSus ? '🛑 HASIL AI: SUSPECT (Karantina 3B)' : '✅ HASIL AI: CLEARED (Aman)'}</span>
                    <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-white/80 border border-slate-200">${escHtmlInput(engineDesc)} · Risiko ${Math.round((ag.risk_score || 0) * 100)}%</span>
                </div>
                <p class="font-semibold">${escHtmlInput(ag.headline || '')}</p>
                ${reasons ? `<ul class="list-disc pl-4 space-y-0.5 text-[10.5px]">${reasons}</ul>` : ''}
            </div>
        `;
    })
    .catch(err => {
        outBox.innerHTML = `<div class="text-rose-700 font-semibold">Gagal menjalankan analisis AI: ${escHtmlInput(err.message || err)}</div>`;
    })
    .finally(() => {
        if (btn) btn.disabled = false;
        setTimeout(() => { if (outBox) delete outBox.dataset.dirtyForm; }, 300);
    });
}

function updateFlowDiagram(isSuspectPreview) {
    const flowContainer = document.getElementById('flow-diagram');
    flowContainer.innerHTML = `
        <div class="flex items-center flex-wrap gap-1.5 justify-center">
            <span class="px-2 py-1 rounded-lg bg-blue-100 text-blue-700 text-xs font-bold">🚚 Truk</span>
            <i class="fa-solid fa-arrow-right text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-sky-100 text-sky-700 text-xs font-bold">📡 RFID</span>
            <i class="fa-solid fa-arrow-right text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-violet-100 text-violet-700 text-xs font-bold">🤖 Hybrid AI AVSEC</span>
            <i class="fa-solid fa-code-branch text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-emerald-100 text-emerald-700 text-xs font-bold">✈️ Pesawat</span>
            <span class="text-slate-400 text-[10px] font-bold">/</span>
            <span class="px-2 py-1 rounded-lg bg-rose-100 text-rose-700 text-xs font-bold">🛑 Karantina 3B</span>
        </div>
        <p class="text-[11px] ${isSuspectPreview ? 'text-rose-700' : 'text-violet-700'} font-semibold mt-2 text-center">
            ${isSuspectPreview
                ? '⚠ AI mendeteksi data tidak sesuai / barang berbahaya → otomatis diarahkan ke Karantina Zone 3B.'
                : '🤖 Hybrid AI (LangGraph + Google AI Studio Gemini) menentukan jalur aman vs karantina secara otomatis.'}
        </p>
    `;
}

let singlePreGateOverride = null;

function escHtmlInput(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function fillRandomPreGateForm(silent = false) {
    const samples = [
        {
            label: 'Valid Cold Chain Pharma (SUB · Surabaya)',
            shipper: 'PT BioFarma Medika Jaya',
            shipper_address: 'Kawasan Industri Pulogadung Blok K-12, Jakarta Timur',
            consignee: 'RSUD Dr. Soetomo Cold Hub SUB',
            consignee_address: 'Jl. Mayjen Prof. Dr. Moestopo No. 6-8, Surabaya',
            flight_id: 'FL-GA712-2026',
            description: 'Vaksin & Reagen Klinis Cold-Chain (2-8C)',
            commodity_type: 'PHARMA',
            quantity: 18,
            declared_weight_kg: 195,
            volume_cbm: 0.75,
            driver_name: 'Agus Santoso',
            truck_plate: 'B 4421 TGA',
            transporter_company: 'PT Intermodal Logistik Sejahtera',
            dock_slot: 'DOCK-02',
            profile: 'NORMAL_PREGATE',
            scale_weight: 198.4
        },
        {
            label: 'Anomali Data Buruk: Kain Katun Kepadatan 1.950 kg/m³',
            shipper: 'CV Aneka Niaga Ekspres',
            shipper_address: 'Jl. Mangga Dua Raya No. 19, Jakarta Barat',
            consignee: 'Toko Jaya Abadi Denpasar',
            consignee_address: 'Jl. Teuku Umar No. 154, Denpasar, Bali',
            flight_id: 'FL-GA707-2026',
            description: 'Kaos Katun & Kain Tekstil Ringan',
            commodity_type: 'GENERAL_CARGO',
            quantity: 15,
            declared_weight_kg: 780,
            volume_cbm: 0.40,
            driver_name: 'Budi Hartono',
            truck_plate: 'B 7781 KXZ',
            transporter_company: 'PT Nusantara Express Cargo',
            dock_slot: 'DOCK-01',
            profile: 'ANOMALY_BAD_DATA_DENSITY',
            anomaly_label: 'Anomali Kepadatan Ekstrem (1.950 kg/m³) pada Deklarasi Tekstil Ringan',
            scale_weight: 785.0
        },
        {
            label: 'Anomali Data: Dangerous Goods Terselubung',
            shipper: 'PT Kimia Teknik Pratama',
            shipper_address: 'Jl. Raya Bekasi Km 21, Cakung, Jakarta',
            consignee: 'Gudang Distribusi Medan Kualanamu',
            consignee_address: 'Jl. Medan–Binjai Km 12, Deli Serdang, Sumut',
            flight_id: 'FL-ID751-2026',
            description: 'Cairan Pelarut Thinner & Powerbank Lithium 18650',
            commodity_type: 'GENERAL_CARGO',
            quantity: 25,
            declared_weight_kg: 240,
            volume_cbm: 0.65,
            driver_name: 'Slamet Riyadi',
            truck_plate: 'B 5519 DGX',
            transporter_company: 'PT Nusantara Express Cargo',
            dock_slot: 'DOCK-02',
            profile: 'ANOMALY_UNDECLARED_DG',
            anomaly_label: 'Dangerous Goods Tak Terdeklarasi (Thinner & Powerbank di General Cargo)',
            scale_weight: 244.0
        },
        {
            label: 'Anomali: Selisih Berat +18% (e-CCA · NRT Tokyo)',
            shipper: 'PT Logistik Elektronik Barat',
            shipper_address: 'Jl. Daan Mogot Km 14, Tangerang',
            consignee: 'Nippon Audio & Parts Co., Ltd',
            consignee_address: '2-14-1 Narita Cargo Terminal, Chiba, Japan',
            flight_id: 'FL-NH836-2026',
            description: 'Perangkat Audio & Amplifier Komersial',
            commodity_type: 'GENERAL_CARGO',
            quantity: 20,
            declared_weight_kg: 300,
            volume_cbm: 0.85,
            driver_name: 'Dedi Kurniawan',
            truck_plate: 'B 8120 LMN',
            transporter_company: 'PT Armada Darat Terpadu',
            dock_slot: 'DOCK-03',
            profile: 'ANOMALY_WEIGHT_DISCREPANCY',
            anomaly_label: 'Deviasi Berat Timbangan +18.3% > IATA ±5% (Tahap 5 e-CCA)',
            scale_weight: 355.0
        },
        {
            label: 'Heavy Cargo Volume (>= 0.90 m³) + Rute Ekspor HKG',
            shipper: 'PT Logistik Nusantara',
            shipper_address: 'Jl. Yos Sudarso Kav. 29, Sunter, Jakarta Utara',
            consignee: 'Cathay Cargo Terminal HKG',
            consignee_address: '3 Chun Wan Road, Chek Lap Kok, Hong Kong',
            flight_id: 'FL-CX209-2026',
            description: 'Panel Insulasi & Modul Ringan Bervolume Besar',
            commodity_type: 'GENERAL_CARGO',
            quantity: 12,
            declared_weight_kg: 115,
            volume_cbm: 1.35,
            driver_name: 'Suryadi Pratama',
            truck_plate: 'B 9482 XX',
            transporter_company: 'PT Intermodal Logistik Sejahtera',
            dock_slot: 'DOCK-03',
            profile: 'NORMAL_PREGATE',
            scale_weight: 117.5
        },
        {
            label: 'Anomali: Overload ULD AKE > 1.588 kg',
            shipper: 'PT Baja Industri Surabaya',
            shipper_address: 'Kawasan Industri Cikupa Mas, Tangerang',
            consignee: 'Proyek Infrastruktur Nusa Dua',
            consignee_address: 'Kawasan ITDC Lot N-4, Nusa Dua, Bali',
            flight_id: 'FL-GA707-2026',
            description: 'Komponen Turbin Heavy-Duty & Valve Tekanan',
            commodity_type: 'GENERAL_CARGO',
            quantity: 8,
            declared_weight_kg: 1640,
            volume_cbm: 2.80,
            driver_name: 'Hendra Wijaya',
            truck_plate: 'B 9302 HVY',
            transporter_company: 'PT Jasa Angkut Primatama',
            dock_slot: 'DOCK-01',
            profile: 'ANOMALY_ULD_OVERLOAD',
            anomaly_label: 'Overload Kontainer ULD AKE > 1.588 kg (Tahap 6 Loadmaster)',
            scale_weight: 1655.0
        }
    ];

    const pick = samples[Math.floor(Math.random() * samples.length)];
    const form = document.getElementById('cargoForm');
    form.shipper.value = pick.shipper;
    form.consignee.value = pick.consignee;
    if (form.shipper_address) form.shipper_address.value = pick.shipper_address || '';
    if (form.consignee_address) form.consignee_address.value = pick.consignee_address || '';
    if (form.flight_id) {
        const hasMatch = Array.from(form.flight_id.options).some(opt => opt.value === pick.flight_id);
        if (hasMatch) {
            form.flight_id.value = pick.flight_id;
        } else {
            const firstValid = Array.from(form.flight_id.options).find(opt => opt.value !== '');
            form.flight_id.value = firstValid ? firstValid.value : '';
        }
    }
    form.description.value = pick.description;
    form.commodity_type.value = pick.commodity_type;
    form.quantity.value = pick.quantity;
    form.declared_weight_kg.value = pick.declared_weight_kg;
    if (form.volume_cbm) form.volume_cbm.value = pick.volume_cbm ?? 0.80;
    form.driver_name.value = pick.driver_name;
    form.truck_plate.value = pick.truck_plate;
    form.transporter_company.value = pick.transporter_company;
    form.dock_slot.value = pick.dock_slot;

    singlePreGateOverride = {
        pre_gate_profile: pick.profile,
        pre_gate_anomaly_label: pick.anomaly_label || null,
        simulated_scale_weight_kg: pick.scale_weight || null
    };
    lastSubmittedFingerprint = '';
    lastSubmittedIdempKey = '';
    currentFormIdempKey = createNewIdempKey();
    updatePreview();

    if (!silent) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: pick.profile === 'NORMAL_PREGATE' ? 'success' : 'warning',
            title: `Form terisi: ${pick.label}`,
            showConfirmButton: false,
            timer: 2200
        });
    }
}

function generateAutoPreGateBatch() {
    const countEl = document.getElementById('autoBatchCount');
    const batchCount = parseInt(countEl ? countEl.value : '5', 10) || 5;

    Swal.fire({
        title: `Membuat ${batchCount} Data Pre-Gate Otomatis...`,
        text: 'Menyuntikkan campuran kargo Valid & Anomali ke status PRE-GATE (TAS SCHEDULED + REGISTERED)...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    fetch('api/cargo_input.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'generate_batch',
            count: batchCount
        })
    })
    .then(async r => {
        const text = await r.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error('Respon server tidak valid: ' + text.slice(0, 120));
        }
    })
    .then(res => {
        if (!res.success) {
            throw new Error(res.message || 'Gagal generate batch Pre-Gate');
        }
        try {
            const firstId = res.items && res.items[0] ? res.items[0].cargo_id : '';
            const ch = new BroadcastChannel('aircargo_live_sim');
            ch.postMessage({ type: 'NEW_CARGO', cargo_id: firstId, batch: true });
            ch.close();
            localStorage.setItem('aircargo_live_signal', String(Date.now()));
        } catch (e) {}

        const itemsHtml = (res.items || []).map(it => {
            const isAnom = !!it.is_anomaly;
            const badge = isAnom
                ? `<span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-300 font-bold text-[10px]">ANOMALI: ${escHtmlInput(it.pre_gate_anomaly_label || it.pre_gate_profile)}</span>`
                : `<span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[10px]">VALID PRE-GATE</span>`;
            return `
                <div class="p-2.5 rounded-xl border ${isAnom ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200 bg-slate-50'} flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-mono font-bold text-[#0F2942] text-[11px]">${escHtmlInput(it.awb_number)} &middot; ${escHtmlInput(it.truck_plate)} (${escHtmlInput(it.dock_slot)})</div>
                        <div class="text-[11px] text-slate-600 truncate">${escHtmlInput(it.description)} (${it.declared_weight_kg} kg)</div>
                        <div class="mt-1">${badge}</div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="simulation_live?cargo_id=${encodeURIComponent(it.cargo_id)}&mode=autopilot&autostart=1" class="px-2.5 py-1.5 rounded-lg bg-[#A1D0F7] hover:bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] font-bold text-[10px] text-center">
                            Live 3D
                        </a>
                        <a href="simulation?cargo_id=${encodeURIComponent(it.cargo_id)}" class="px-2.5 py-1.5 rounded-lg bg-[#0F2942] hover:bg-slate-800 text-white font-bold text-[10px] text-center">
                            7-Tahap &rarr;
                        </a>
                    </div>
                </div>
            `;
        }).join('');

        Swal.fire({
            title: 'Batch Pre-Gate Otomatis Siap!',
            width: '720px',
            icon: 'success',
            html: `
                <div class="text-left space-y-3 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-800 border border-sky-200 font-bold">Total: ${res.total_created} Pre-Gate (REGISTERED)</span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">${res.normal_count} Data Valid</span>
                        <span class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-300 font-bold">${res.anomaly_count} Data Anomali Siap Terdeteksi</span>
                    </div>
                    <div class="space-y-2 max-h-72 overflow-y-auto pr-1">${itemsHtml}</div>
                </div>
            `,
            confirmButtonText: '🎮 Jalankan Semua di Live 3D',
            confirmButtonColor: '#1E4E79',
            showCancelButton: true,
            cancelButtonText: 'Muat Ulang Daftar Kargo',
            cancelButtonColor: '#64748b',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(result => {
            if (result.isConfirmed && res.items && res.items[0]) {
                window.location.href = `simulation_live?cargo_id=${encodeURIComponent(res.items[0].cargo_id)}&mode=autopilot&autostart=1`;
            } else {
                window.location.reload();
            }
        });
    })
    .catch(err => {
        Swal.fire({ title: 'Gagal Generate Batch', text: err.message || String(err), icon: 'error', confirmButtonColor: '#e11d48' });
    });
}

const BCP_QUEUE_STORAGE_KEY = 'aircargo_bcp_offline_queue';
const BCP_WEB_ERR_KEY = 'aircargo_bcp_web_error';
let currentFormIdempKey = createNewIdempKey();
let cargoSubmitInFlight = false;
let pendingPageRedirect = false;
let doubleClickBlockedCount = 0;
let lastSubmittedFingerprint = '';
let lastSubmittedIdempKey = '';

function notifyFastDoubleClickBlocked() {
    if (!cargoSubmitInFlight) return;
    doubleClickBlockedCount += 1;
    const el = document.getElementById('swal-doubleclick-guard');
    if (el) {
        el.classList.remove('hidden');
        el.innerHTML = `<i class="fa-solid fa-hand text-amber-600 mr-1"></i><strong>Klik ganda (${doubleClickBlockedCount}x) terdeteksi &amp; ditahan!</strong> Sistem tetap hanya mengirim 1 transaksi ke database.`;
    }
    renderIdempProofBanner(
        true,
        `Klik Ganda Ditahan (${doubleClickBlockedCount}x) · DB Tetap 1 Data`,
        `Klik berturut-turut pada tombol Simpan langsung ditahan oleh kunci antrean browser + <code>Idempotency-Key</code>.`
    );
}

function createNewIdempKey() {
    return 'IDEMP-CG-' + Date.now().toString(36).toUpperCase() + '-' + Math.random().toString(36).slice(2, 8).toUpperCase();
}

function computeCargoPayloadFingerprint(data) {
    const clean = {};
    Object.keys(data || {}).sort().forEach((k) => {
        if (k === 'idempotency_key') return;
        clean[k] = String(data[k] ?? '').trim();
    });
    return JSON.stringify(clean);
}

function setCargoSubmitButtonsDisabled(disabled) {
    document.querySelectorAll('.cargo-submit-btn').forEach((btn) => {
        btn.disabled = !!disabled;
        btn.classList.toggle('opacity-60', !!disabled);
        btn.classList.toggle('cursor-not-allowed', !!disabled);
    });
}

function renderIdempProofBanner(ok, title, detailHtml) {
    const banner = document.getElementById('bcp-idemp-proof-banner');
    if (!banner) return;
    banner.className = ok
        ? 'rounded-lg border border-emerald-300 bg-emerald-50/90 text-emerald-950 px-3 py-2 text-[11px] leading-relaxed'
        : 'rounded-lg border border-amber-300 bg-amber-50/90 text-amber-950 px-3 py-2 text-[11px] leading-relaxed';
    banner.innerHTML = `<div class="font-extrabold flex items-center gap-1.5"><i class="fa-solid ${ok ? 'fa-shield-check text-emerald-600' : 'fa-circle-info text-amber-600'}"></i><span>${escHtmlInput(title)}</span></div><div class="mt-0.5 text-[10.5px]">${detailHtml}</div>`;
}

function getOfflineBcpQueue() {
    try {
        const raw = localStorage.getItem(BCP_QUEUE_STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
        return [];
    }
}

function saveOfflineBcpQueue(items) {
    try {
        localStorage.setItem(BCP_QUEUE_STORAGE_KEY, JSON.stringify(items.slice(-20)));
    } catch (e) {}
    renderOfflineBcpQueue();
}

function isWebErrorSimulated() {
    return !!document.getElementById('toggle-web-error-mode')?.checked;
}

function toggleWebErrorSimulationMode(isError) {
    try { localStorage.setItem(BCP_WEB_ERR_KEY, isError ? '1' : '0'); } catch (e) {}
    const panel = document.getElementById('bcp-resilience-panel');
    const badge = document.getElementById('bcp-connection-badge');
    if (isError) {
        if (panel) panel.className = 'bg-rose-50/40 p-4 sm:p-5 rounded-2xl border-2 border-rose-300 shadow-sm space-y-3 transition-all';
        if (badge) {
            badge.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300 animate-pulse';
            badge.textContent = 'SIMULASI WEB ERROR (HTTP 503 · OFFLINE BUFFER AKTIF)';
        }
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'warning',
            title: 'Simulasi Web Error aktif! Input tetap jalan ke Antrean Offline.',
            showConfirmButton: false,
            timer: 2400
        });
    } else {
        if (panel) panel.className = 'bg-white p-4 sm:p-5 rounded-2xl border border-sky-200/90 shadow-sm space-y-3 transition-all';
        if (badge) {
            badge.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200';
            badge.textContent = 'WEB NORMAL (ONLINE) · RPO=0';
        }
        const pendingCount = getOfflineBcpQueue().filter(it => it.status === 'PENDING_SYNC').length;
        if (pendingCount > 0) {
            flushOfflineBcpQueue();
        } else {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Web kembali Normal (Online).',
                showConfirmButton: false,
                timer: 1600
            });
        }
    }
    renderOfflineBcpQueue();
}

function renderOfflineBcpQueue() {
    const queue = getOfflineBcpQueue();
    const pending = queue.filter(it => it.status === 'PENDING_SYNC');
    const countEl = document.getElementById('bcp-queue-count');
    const sumEl = document.getElementById('bcp-queue-summary');
    const listEl = document.getElementById('bcp-offline-queue-list');
    const syncBtn = document.getElementById('btn-bcp-sync-now');

    if (countEl) {
        countEl.textContent = `${pending.length} Antrean Pending` + (queue.length > pending.length ? ` (${queue.length - pending.length} Tersinkron)` : '');
        countEl.className = pending.length > 0
            ? 'px-2.5 py-0.5 rounded-full font-mono font-extrabold text-[11px] bg-amber-100 text-amber-900 border border-amber-300'
            : 'px-2.5 py-0.5 rounded-full font-mono font-extrabold text-[11px] bg-white text-[#0F2942] border border-slate-300';
    }
    if (syncBtn) {
        syncBtn.disabled = pending.length === 0 || isWebErrorSimulated();
        syncBtn.title = isWebErrorSimulated()
            ? 'Matikan saklar "Simulasi Web Error" terlebih dahulu untuk menyinkronkan ke DB'
            : 'Kirim semua antrean offline ke database MySQL dengan Idempotency-Key';
    }
    if (sumEl) {
        if (pending.length > 0) {
            sumEl.textContent = isWebErrorSimulated()
                ? `${pending.length} data aman di Edge Buffer. Matikan saklar Web Error untuk auto-sync tanpa double.`
                : `${pending.length} data menunggu sinkronisasi ke database MySQL.`;
        } else if (queue.length > 0) {
            sumEl.textContent = 'Semua data offline sudah masuk database 1x (Anti-Double Idempotent terverifikasi).';
        } else {
            sumEl.textContent = 'Belum ada data tertunda. Aktifkan "Simulasi Web Error" lalu simpan kargo untuk menguji mode offline.';
        }
    }
    if (!listEl) return;
    if (queue.length === 0) {
        listEl.classList.add('hidden');
        listEl.innerHTML = '';
        return;
    }
    listEl.classList.remove('hidden');
    const clearRow = pending.length === 0
        ? `<div class="flex justify-end pt-1"><button type="button" onclick="clearSyncedBcpQueue()" class="text-[10px] font-bold text-slate-500 hover:text-rose-600 underline cursor-pointer">Bersihkan Riwayat Tersinkron</button></div>`
        : '';

    listEl.innerHTML = queue.slice().reverse().map(it => {
        const isPending = it.status === 'PENDING_SYNC';
        const plate = it.data?.truck_plate || 'Auto-assign';
        const desc = it.data?.description || '-';
        const blocked = it.duplicate_clicks_blocked || 0;
        return `
            <div class="p-2.5 rounded-lg border ${isPending ? 'bg-amber-50 border-amber-300' : 'bg-white border-emerald-200'} flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-mono font-extrabold text-[#0F2942]">${escHtmlInput(plate)}</span>
                        <span class="px-1.5 py-0.2 rounded font-mono text-[9.5px] bg-slate-100 text-slate-600 border border-slate-200">${escHtmlInput(it.idempotency_key)}</span>
                        <span class="px-2 py-0.5 rounded-full text-[9.5px] font-extrabold ${isPending ? 'bg-amber-200 text-amber-900' : 'bg-emerald-100 text-emerald-800'}">
                            ${isPending ? 'OFFLINE PENDING' : `SYNCED 1x (${escHtmlInput(it.synced_cargo_id || 'DB OK')})`}
                        </span>
                        ${blocked > 0 ? `<span class="px-1.5 py-0.5 rounded bg-sky-50 text-[#1E4E79] border border-sky-200 text-[9.5px] font-bold">${blocked}x duplikat dicegah</span>` : ''}
                    </div>
                    <div class="text-slate-600 truncate mt-0.5">${escHtmlInput(desc)} &middot; <span class="text-[10px] text-slate-400">Dicatat ${escHtmlInput(it.queued_at_label || '')}</span></div>
                </div>
                ${!isPending ? `
                    <button type="button" onclick="resyncQueueItemWithProof('${escHtmlInput(it.idempotency_key)}')" class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-[#1E4E79] border border-sky-200 font-bold text-[10px] shrink-0 cursor-pointer">
                        Uji Sync Ulang (Anti-Double)
                    </button>
                ` : ''}
            </div>
        `;
    }).join('') + clearRow;
}

function clearSyncedBcpQueue() {
    saveOfflineBcpQueue(getOfflineBcpQueue().filter(it => it.status === 'PENDING_SYNC'));
}

function enqueueOfflineBcpRecord(data, idempKey, reasonMsg) {
    const queue = getOfflineBcpQueue();
    const existing = queue.find(it => it.idempotency_key === idempKey);
    if (existing) {
        existing.duplicate_clicks_blocked = (existing.duplicate_clicks_blocked || 0) + 1;
        saveOfflineBcpQueue(queue);
        return { duplicated_locally: true, item: existing, total_pending: queue.filter(i => i.status === 'PENDING_SYNC').length };
    }
    const nowIso = new Date().toISOString();
    const record = {
        idempotency_key: idempKey,
        status: 'PENDING_SYNC',
        queued_at: nowIso,
        queued_at_label: new Date().toLocaleTimeString('id-ID'),
        reason: reasonMsg,
        duplicate_clicks_blocked: 0,
        data: { ...data, offline_buffered: true, offline_queued_at: nowIso }
    };
    queue.push(record);
    saveOfflineBcpQueue(queue);
    return { duplicated_locally: false, item: record, total_pending: queue.filter(i => i.status === 'PENDING_SYNC').length };
}

async function postCargoInputIdempotent(data, idempKey, forceSimulateError = false, extraOpts = {}) {
    const payload = { ...data, idempotency_key: idempKey };
    if (forceSimulateError) payload.simulate_server_error = true;
    if (extraOpts && extraOpts.allow_duplicate) payload.allow_duplicate = true;

    const resp = await fetch('api/cargo_input.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        body: JSON.stringify(payload)
    });
    const text = await resp.text();
    let json = null;
    try {
        json = JSON.parse(text);
    } catch (e) {
        const err = new Error('Respon server tidak valid: ' + text.slice(0, 80));
        err.httpStatus = resp.status;
        throw err;
    }
    if (!resp.ok || !json.success) {
        const err = new Error(json.message || `HTTP ${resp.status}`);
        err.httpStatus = resp.status;
        err.payload = json;
        throw err;
    }
    return json;
}

async function flushOfflineBcpQueue() {
    if (isWebErrorSimulated()) {
        Swal.fire({ title: 'Web Masih Dalam Simulasi Error', text: 'Matikan saklar "Simulasi Web Error (HTTP 503)" terlebih dahulu agar sinkronisasi ke database bisa berjalan.', icon: 'warning', confirmButtonColor: '#1E4E79' });
        return;
    }
    const queue = getOfflineBcpQueue();
    const pending = queue.filter(it => it.status === 'PENDING_SYNC');
    if (pending.length === 0) return;

    Swal.fire({
        title: `Menyinkronkan ${pending.length} Antrean Offline...`,
        text: 'Mengirim ke Database MySQL memakai Idempotency-Key (dijamin masuk 1x tanpa double)...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942'
    });

    const syncedSummary = [];
    for (const item of queue) {
        if (item.status !== 'PENDING_SYNC') continue;
        try {
            // Kirim sinkronisasi utama
            const res = await postCargoInputIdempotent(item.data, item.idempotency_key, false);
            item.status = 'SYNCED';
            item.synced_cargo_id = res.cargo_id;
            item.synced_awb = res.awb_number;
            item.synced_at = new Date().toISOString();
            syncedSummary.push({
                key: item.idempotency_key,
                plate: res.truck_plate,
                awb: res.awb_number,
                cargo_id: res.cargo_id,
                xray: res.xray_result,
                replayed: !!res.idempotent_replay
            });
            try {
                const ch = new BroadcastChannel('aircargo_live_sim');
                ch.postMessage({ type: 'NEW_CARGO', cargo_id: res.cargo_id, awb: res.awb_number, truck_plate: res.truck_plate, dock_slot: res.dock_slot });
                ch.close();
                localStorage.setItem('aircargo_live_signal', String(Date.now()));
            } catch (e) {}
        } catch (err) {
            if (err?.httpStatus === 409 && err?.payload?.duplicate_content) {
                const dup = err.payload;
                item.status = 'SYNCED';
                item.synced_cargo_id = dup.cargo_id;
                item.synced_awb = dup.awb_number;
                item.synced_at = new Date().toISOString();
                item.duplicate_clicks_blocked = (item.duplicate_clicks_blocked || 0) + 1;
                syncedSummary.push({
                    key: item.idempotency_key,
                    plate: dup.truck_plate || item.data?.truck_plate || '-',
                    awb: dup.awb_number || '-',
                    cargo_id: dup.cargo_id || '-',
                    replayed: true,
                    dupContent: true
                });
            } else {
                syncedSummary.push({ key: item.idempotency_key, plate: item.data?.truck_plate || '-', error: err.message });
            }
        }
    }
    saveOfflineBcpQueue(queue);

    const rowsHtml = syncedSummary.map(s => s.error
        ? `<div class="p-2 rounded-lg bg-rose-50 border border-rose-200 text-rose-800">${escHtmlInput(s.plate)}: Gagal (${escHtmlInput(s.error)})</div>`
        : `<div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <span class="break-words"><strong>${escHtmlInput(s.plate)}</strong> &middot; ${escHtmlInput(s.awb)} (${escHtmlInput(s.cargo_id)})</span>
                <span class="font-mono text-[10px] font-extrabold px-2 py-0.5 rounded bg-white border border-emerald-300 self-start sm:self-auto flex-shrink-0">${s.dupContent ? 'DATA SAMA SUDAH DI DB (DIBLOKIR)' : (s.replayed ? 'REPLAY BLOCKED (1x DB)' : 'CREATED 1x IN DB')}</span>
           </div>`
    ).join('');

    Swal.fire({
        title: 'Sinkronisasi BCP Selesai (Database Tetap 1 Data)!',
        width: '620px',
        icon: 'success',
        html: `<div class="text-left text-xs space-y-2">
            <p class="text-slate-600">Seluruh data dari antrean offline berhasil disinkronkan menggunakan <strong>Idempotency-Key</strong>. Anda dapat menekan <em>"Uji Sync Ulang (Anti-Double)"</em> pada item di atas untuk membuktikan retry kedua ditolak tanpa duplikat.</p>
            <div class="space-y-1.5 max-h-56 overflow-y-auto">${rowsHtml}</div>
        </div>`,
        confirmButtonText: 'Muat Ulang Daftar Kargo',
        showCancelButton: true,
        cancelButtonText: 'Tetap di Halaman Ini',
        confirmButtonColor: '#1E4E79',
        cancelButtonColor: '#64748b',
        background: '#ffffff',
        color: '#0F2942'
    }).then(r => {
        if (r.isConfirmed) window.location.reload();
    });
}

async function resyncQueueItemWithProof(idempKey) {
    if (isWebErrorSimulated()) {
        Swal.fire({ title: 'Web Masih Mode Error', text: 'Matikan saklar Web Error untuk menguji kirim ulang ke database.', icon: 'warning', confirmButtonColor: '#1E4E79' });
        return;
    }
    const item = getOfflineBcpQueue().find(it => it.idempotency_key === idempKey);
    if (!item) return;
    Swal.fire({ title: 'Mengirim Ulang Payload Identik...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
        const res = await postCargoInputIdempotent(item.data, idempKey, false);
        const queue = getOfflineBcpQueue();
        const target = queue.find(it => it.idempotency_key === idempKey);
        if (target && res.idempotent_replay) {
            target.duplicate_clicks_blocked = (target.duplicate_clicks_blocked || 0) + 1;
            saveOfflineBcpQueue(queue);
        }
        Swal.fire({
            title: res.idempotent_replay ? 'Anti-Double Terbukti! DB Tetap 1 Data' : 'Hasil Sync Ulang',
            icon: res.idempotent_replay ? 'success' : 'info',
            html: `<div class="text-left text-xs space-y-2">
                <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 font-mono text-[11px]">
                    <strong>Idempotency-Key:</strong> ${escHtmlInput(idempKey)}<br>
                    <strong>idempotent_replay:</strong> ${res.idempotent_replay ? 'true (DUPLIKAT DIBLOKIR)' : 'false'}<br>
                    <strong>Cargo ID Tetap:</strong> ${escHtmlInput(res.cargo_id)} (${escHtmlInput(res.awb_number)} · ${escHtmlInput(res.truck_plate)})
                </div>
                <p class="text-slate-600">${escHtmlInput(res.message || '')}</p>
            </div>`,
            confirmButtonColor: '#1E4E79'
        });
    } catch (err) {
        Swal.fire({ title: 'Gagal Uji Sync Ulang', text: err.message, icon: 'error', confirmButtonColor: '#e11d48' });
    }
}

async function runCargoInputIdempotencyProof() {
    if (isWebErrorSimulated()) {
        Swal.fire({ title: 'Web Sedang Mode Error (503)', text: 'Matikan saklar "Simulasi Web Error" untuk menguji kirim ganda langsung ke endpoint database, atau klik Simpan untuk melihat anti-double di Antrean Offline.', icon: 'info', confirmButtonColor: '#1E4E79' });
        return;
    }
    const form = document.getElementById('cargoForm');
    if (!form.checkValidity()) {
        fillRandomPreGateForm(true);
    }
    const data = Object.fromEntries(new FormData(form).entries());
    if (singlePreGateOverride) {
        data.pre_gate_profile = singlePreGateOverride.pre_gate_profile;
        data.pre_gate_anomaly_label = singlePreGateOverride.pre_gate_anomaly_label;
        if (singlePreGateOverride.simulated_scale_weight_kg) {
            data.simulated_scale_weight_kg = singlePreGateOverride.simulated_scale_weight_kg;
        }
    }
    const fp = computeCargoPayloadFingerprint(data);
    const proofKey = (lastSubmittedFingerprint === fp && lastSubmittedIdempKey)
        ? lastSubmittedIdempKey
        : (currentFormIdempKey || createNewIdempKey());
    lastSubmittedFingerprint = fp;
    lastSubmittedIdempKey = proofKey;
    currentFormIdempKey = proofKey;

    Swal.fire({
        title: 'Menguji Kirim Ganda 2x Bersamaan (Anti-Double)...',
        html: `<p class="text-xs text-slate-600">Mengirim Request #1 &amp; Request #2 secara paralel dengan Idempotency-Key identik: <code class="font-mono">${escHtmlInput(proofKey)}</code></p>`,
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
        background: '#ffffff',
        color: '#0F2942'
    });

    try {
        const sendOne = async () => {
            try {
                return await postCargoInputIdempotent(data, proofKey, false);
            } catch (err) {
                if (err?.httpStatus === 409 && err?.payload?.duplicate_content) {
                    return err.payload;
                }
                throw err;
            }
        };
        const [res1, res2] = await Promise.all([sendOne(), sendOne()]);
        const replayCount = (res1?.idempotent_replay ? 1 : 0) + (res2?.idempotent_replay ? 1 : 0);
        const dupContentCount = (res1?.duplicate_content ? 1 : 0) + (res2?.duplicate_content ? 1 : 0);
        const blockedCount = ((res1?.duplicate_blocked || res1?.idempotent_replay || res1?.duplicate_content) ? 1 : 0)
                           + ((res2?.duplicate_blocked || res2?.idempotent_replay || res2?.duplicate_content) ? 1 : 0);
        const sameCargo = Boolean(res1?.cargo_id && res2?.cargo_id && res1.cargo_id === res2.cargo_id);
        const isProofOk = sameCargo && (replayCount >= 1 || dupContentCount === 2 || blockedCount >= 1);
        const firstWriteRes = (!res1?.idempotent_replay && !res1?.duplicate_content)
            ? res1
            : ((!res2?.idempotent_replay && !res2?.duplicate_content) ? res2 : res1);
        const replayRes = (res2?.idempotent_replay || res2?.duplicate_content) ? res2 : ((res1?.idempotent_replay || res1?.duplicate_content) ? res1 : res2);

        try {
            const ch = new BroadcastChannel('aircargo_live_sim');
            ch.postMessage({ type: 'NEW_CARGO', cargo_id: firstWriteRes.cargo_id, awb: firstWriteRes.awb_number, truck_plate: firstWriteRes.truck_plate, dock_slot: firstWriteRes.dock_slot });
            ch.close();
            localStorage.setItem('aircargo_live_signal', String(Date.now()));
        } catch (e) {}
        await refreshRegisteredCargosTable();

        const proofDesc = dupContentCount === 2
            ? 'Data identik sudah ada di DB — kedua pengiriman paralel diblokir (HTTP 409 · 0 baris baru)'
            : (replayCount === 2
                ? 'Kedua request diblokir sebagai replay (data sudah pernah tersimpan)'
                : '1x insert DB + 1x diblokir (idempotent_replay=true)');

        renderIdempProofBanner(
            isProofOk,
            isProofOk ? 'Uji Anti-Double Lulus (DB Tetap 1 Baris)' : 'Hasil Uji Anti-Double',
            `Key: <code class="font-mono">${escHtmlInput(proofKey)}</code> &middot; Cargo ID: <strong>${escHtmlInput(firstWriteRes.cargo_id || '-')}</strong> (${escHtmlInput(firstWriteRes.awb_number || '-')}) &middot; ${proofDesc}`
        );

        const r1Label = res1?.duplicate_content
            ? 'HTTP 409 (DATA SAMA DIBLOKIR)'
            : (res1?.idempotent_replay ? 'true (REPLAY)' : 'false (TULIS DB 1x)');
        const r2Label = res2?.duplicate_content
            ? 'HTTP 409 (DATA SAMA DIBLOKIR)'
            : (res2?.idempotent_replay ? 'true (DIBLOKIR AMAN)' : 'false');

        Swal.fire({
            title: isProofOk ? 'Anti-Double Terbukti! DB Hanya Masuk 1 Data' : 'Hasil Uji Idempotency',
            width: '660px',
            icon: isProofOk ? 'success' : 'warning',
            html: `<div class="text-left text-xs space-y-2.5">
                <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 font-mono text-[11px]">
                    <strong>Idempotency-Key:</strong> ${escHtmlInput(proofKey)}
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="font-extrabold text-[#0F2942]">Request #1</div>
                        <div>Status Guard: <strong>${r1Label}</strong></div>
                        <div class="font-mono text-[10.5px]">Cargo ID: <strong>${escHtmlInput(res1.cargo_id)}</strong></div>
                        <div>AWB / Truk: ${escHtmlInput(res1.awb_number)} · ${escHtmlInput(res1.truck_plate)}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 space-y-1">
                        <div class="font-extrabold text-emerald-900">Request #2 (Klik Ganda Paralel)</div>
                        <div>Status Guard: <strong class="text-emerald-700">${r2Label}</strong></div>
                        <div class="font-mono text-[10.5px]">Cargo ID: <strong>${escHtmlInput(res2.cargo_id)}</strong></div>
                        <div>Baris Duplikat Baru: <strong>0 (Tetap 1 Data)</strong></div>
                    </div>
                </div>
                <p class="text-slate-600">${escHtmlInput(replayRes.message || '')}</p>
            </div>`,
            confirmButtonText: 'Selesai (Tabel Sudah Diperbarui)',
            showCancelButton: true,
            cancelButtonText: 'Buka Simulasi 7-Tahap',
            confirmButtonColor: '#1E4E79',
            cancelButtonColor: '#64748b',
            background: '#ffffff',
            color: '#0F2942'
        }).then(r => {
            if (r.dismiss === Swal.DismissReason.cancel && firstWriteRes?.cargo_id) {
                window.location.href = `simulation?cargo_id=${encodeURIComponent(firstWriteRes.cargo_id)}`;
            }
        });
    } catch (err) {
        Swal.fire({ title: 'Uji Anti-Double Gagal', text: err.message, icon: 'error', confirmButtonColor: '#e11d48' });
    }
}

function submitCargoForm(redirectTo = 'sim', allowDuplicate = false) {
    if (cargoSubmitInFlight) {
        notifyFastDoubleClickBlocked();
        return;
    }
    const form = document.getElementById('cargoForm');
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());
    if (singlePreGateOverride) {
        data.pre_gate_profile = singlePreGateOverride.pre_gate_profile;
        data.pre_gate_anomaly_label = singlePreGateOverride.pre_gate_anomaly_label;
        if (singlePreGateOverride.simulated_scale_weight_kg) {
            data.simulated_scale_weight_kg = singlePreGateOverride.simulated_scale_weight_kg;
        }
    }
    const fp = computeCargoPayloadFingerprint(data);
    const idempKey = allowDuplicate
        ? createNewIdempKey()
        : ((lastSubmittedFingerprint === fp && lastSubmittedIdempKey)
            ? lastSubmittedIdempKey
            : (currentFormIdempKey || createNewIdempKey()));
    lastSubmittedFingerprint = fp;
    lastSubmittedIdempKey = idempKey;
    currentFormIdempKey = idempKey;

    const forceError = isWebErrorSimulated();
    cargoSubmitInFlight = true;
    pendingPageRedirect = false;
    doubleClickBlockedCount = 0;
    setCargoSubmitButtonsDisabled(true);

    Swal.fire({
        title: forceError ? 'Mencoba Mengirim ke Server...' : 'Menganalisis & Menyimpan Data Kargo...',
        html: `<p class="text-xs text-slate-600">${forceError
            ? 'Mode Simulasi Web Error (503) aktif — menguji pengalihan otomatis ke Edge Offline Buffer...'
            : 'Hybrid AI (LangGraph + Gemini) memeriksa kepadatan, duplikasi data, &amp; sinkronisasi TMS...'}</p>
            <div id="swal-doubleclick-guard" class="hidden mt-3 p-2 rounded-lg bg-amber-50 border border-amber-300 text-amber-900 text-[11px] font-medium"></div>`,
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
            const container = Swal.getContainer();
            if (container) {
                container.addEventListener('click', () => {
                    if (cargoSubmitInFlight) notifyFastDoubleClickBlocked();
                });
            }
        },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    postCargoInputIdempotent(data, idempKey, forceError, { allow_duplicate: !!allowDuplicate })
    .then(async res => {
        if (res.success) {
            await refreshRegisteredCargosTable();
            if (res.idempotent_replay) {
                renderIdempProofBanner(
                    true,
                    'Klik Ganda Dicegah! Database Tetap 1 Baris',
                    `Payload identik dengan key <code class="font-mono">${escHtmlInput(res.idempotency_key || idempKey)}</code> dikembalikan dari replay aman (<strong>${escHtmlInput(res.awb_number)}</strong>).`
                );
                Swal.fire({
                    title: 'Klik Ganda Dicegah (DB Tetap 1 Data)',
                    text: `Kargo ${res.awb_number} (${res.cargo_id}) sudah tersimpan sebelumnya. Request ulang diblokir aman oleh Idempotency-Key.`,
                    icon: 'info',
                    confirmButtonColor: '#1E4E79',
                    background: '#ffffff',
                    color: '#0F2942'
                });
                return;
            }
            if ((redirectTo === 'live' && !((res.xray_result === 'SUSPECT') || (res.agent && res.agent.decision === 'SUSPECT'))) || redirectTo === 'stay') {
                pendingPageRedirect = true;
            }
            try {
                const ch = new BroadcastChannel('aircargo_live_sim');
                ch.postMessage({
                    type: 'NEW_CARGO',
                    cargo_id: res.cargo_id,
                    awb: res.awb_number,
                    truck_plate: res.truck_plate,
                    dock_slot: res.dock_slot
                });
                ch.close();
                localStorage.setItem('aircargo_live_signal', String(Date.now()));
            } catch (e) {}

            const isSuspectDetected = (res.xray_result === 'SUSPECT') || (res.agent && res.agent.decision === 'SUSPECT');

            if (redirectTo === 'live' && !isSuspectDetected) {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: `Tersimpan & CLEARED (${res.awb_number})! Membuka Simulasi Live...`,
                    showConfirmButton: false,
                    timer: 900,
                    background: '#ffffff',
                    color: '#0F2942'
                });
                setTimeout(() => {
                    window.location.href = `simulation_live?cargo_id=${encodeURIComponent(res.cargo_id)}&xray=${encodeURIComponent(res.xray_result)}&mode=autopilot&autostart=1`;
                }, 450);
                return;
            }

            if (redirectTo === 'stay') {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: isSuspectDetected ? 'warning' : 'success',
                    title: isSuspectDetected
                        ? `⚠ SUSPECT (${res.truck_plate}): ${res.agent?.headline || 'Terindikasi data tidak sesuai / DG — Karantina 3B'}`
                        : `${res.truck_plate} (${res.dock_slot}) masuk Live DB (CLEARED)! Memuat form truk berikutnya...`,
                    showConfirmButton: false,
                    timer: isSuspectDetected ? 2400 : 1400,
                    background: '#ffffff',
                    color: '#0F2942'
                });
                setTimeout(() => {
                    window.location.reload();
                }, isSuspectDetected ? 1700 : 850);
                return;
            }

            const btnLabel = isSuspectDetected
                ? '🛑 Uji di Simulasi Live (Jalur Karantina 3B)'
                : (redirectTo === 'tms' ? '🚛 Buka Dashboard TMS (Tahap 1)' : '📊 Buka Simulasi 7-Tahap');
            const engineUsed = res.agent
                ? (res.agent.llm?.used ? `${res.agent.engine} · ${res.agent.llm.model}` : (res.agent.engine || 'hybrid'))
                : 'hybrid';
            const reasonListHtml = (res.agent && Array.isArray(res.agent.reasoning) && res.agent.reasoning.length)
                ? `<ul class="list-disc pl-4 space-y-0.5 text-[11px] text-slate-700 mt-1">${res.agent.reasoning.slice(0, 4).map(r => `<li>${escHtmlInput(r)}</li>`).join('')}</ul>`
                : '';

            Swal.fire({
                title: isSuspectDetected
                    ? 'AI Mendeteksi Data Tidak Sesuai / Berbahaya!'
                    : 'Kargo Terdaftar (Zero Re-entry)!',
                html: `<div class="text-left text-xs space-y-2">
                    <div class="p-2.5 rounded-xl border ${isSuspectDetected ? 'bg-rose-50 border-rose-300' : 'bg-slate-50 border-slate-200'} space-y-1">
                        <p class="text-[10px] font-bold uppercase ${isSuspectDetected ? 'text-rose-600' : 'text-slate-400'}">Master Kargo &amp; Hasil Analisis Awal Hybrid AI</p>
                        <p><strong>Cargo ID / AWB:</strong> <span class="font-mono">${escHtmlInput(res.cargo_id)} &middot; ${escHtmlInput(res.awb_number)}</span></p>
                        <p><strong>Rute &amp; Penerbangan:</strong> ${escHtmlInput(res.flight_number || '-')} (${escHtmlInput(res.flight_origin || 'CGK')} &rarr; ${escHtmlInput(res.flight_destination || '-')})</p>
                        ${(res.shipper_address || res.consignee_address) ? `<p><strong>Alamat Rute:</strong> ${escHtmlInput(res.shipper_address || '-')} &rarr; ${escHtmlInput(res.consignee_address || '-')}</p>` : ''}
                        <p><strong>Status AI AVSEC:</strong> <span class="${isSuspectDetected ? 'text-rose-700 font-extrabold' : 'text-emerald-600 font-bold'}">${escHtmlInput(res.xray_result)}</span> <span class="font-mono text-[10px] text-slate-500">(${escHtmlInput(engineUsed)})</span></p>
                        <p><strong>Idempotency-Key:</strong> <span class="font-mono text-[10px] text-slate-500">${escHtmlInput(res.idempotency_key || idempKey)}</span></p>
                        ${res.agent ? `<p class="text-xs font-semibold text-slate-800 pt-1">${escHtmlInput(res.agent.headline)}</p>${reasonListHtml}` : ''}
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50/70 border border-sky-200 space-y-1">
                        <p class="text-[10px] font-bold uppercase text-[#1E4E79]">Otomatis Masuk ke Dashboard TMS &amp; Antrean Live</p>
                        <p><strong>Armada &amp; Dock:</strong> <span class="font-mono">${escHtmlInput(res.truck_plate)} (${escHtmlInput(res.dock_slot)})</span></p>
                        <p><strong>Supir &amp; Vendor:</strong> ${escHtmlInput(res.driver_name)} &bull; ${escHtmlInput(res.transporter_company)}</p>
                        <p><strong>Kode Booking TAS:</strong> <span class="font-mono text-[#1E4E79] font-bold">${escHtmlInput(res.booking_code)}</span></p>
                    </div>
                </div>`,
                icon: isSuspectDetected ? 'warning' : 'success',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: isSuspectDetected ? '#e11d48' : '#1E4E79',
                confirmButtonText: btnLabel,
                showDenyButton: true,
                denyButtonText: isSuspectDetected ? '📊 Buka Simulasi 7-Tahap' : '🎮 Buka Simulasi Live',
                denyButtonColor: '#A1D0F7',
                showCancelButton: true,
                cancelButtonText: 'Input Kargo Berikutnya',
                cancelButtonColor: '#64748b',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(result => {
                if (result.isConfirmed) {
                    if (isSuspectDetected) {
                        window.location.href = `simulation_live?cargo_id=${encodeURIComponent(res.cargo_id)}&xray=${encodeURIComponent(res.xray_result)}&mode=autopilot&autostart=1`;
                    } else if (redirectTo === 'tms') {
                        window.location.href = `simulation?system=tms&cargo_id=${res.cargo_id}`;
                    } else {
                        window.location.href = `simulation?cargo_id=${res.cargo_id}`;
                    }
                } else if (result.isDenied) {
                    if (isSuspectDetected) {
                        window.location.href = `simulation?cargo_id=${encodeURIComponent(res.cargo_id)}`;
                    } else {
                        window.location.href = `simulation_live?cargo_id=${res.cargo_id}&xray=${res.xray_result}&mode=autopilot&autostart=1`;
                    }
                } else {
                    window.location.reload();
                }
            });
        } else {
            Swal.fire({
                title: 'Error!',
                text: res.message,
                icon: 'error',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
        }
    })
    .catch(async err => {
        const dupInfo = err?.payload;
        if (err?.httpStatus === 409 && dupInfo?.duplicate_content) {
            renderIdempProofBanner(
                true,
                'Data Duplikat Terdeteksi & Diblokir (Database Tetap 1 Baris)',
                `Data untuk armada <strong>${escHtmlInput(dupInfo.truck_plate || '-')}</strong> (${escHtmlInput(dupInfo.description || '-')}) sudah terdaftar sebagai <strong>${escHtmlInput(dupInfo.awb_number || '-')}</strong> &middot; <code class="font-mono">${escHtmlInput(dupInfo.cargo_id || '-')}</code>.`
            );
            await refreshRegisteredCargosTable();
            Swal.fire({
                title: 'Data Ini Sudah Pernah Diinput!',
                width: '600px',
                icon: 'warning',
                html: `<div class="text-left text-xs space-y-2.5">
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 space-y-1">
                        <div class="font-extrabold flex items-center gap-1.5">
                            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                            <span>Penyimpanan Ganda Diblokir Otomatis (Database Tetap 1 Data)</span>
                        </div>
                        <p>Data kargo dengan armada, pengirim, penerima, barang, &amp; berat yang sama persis sudah ada di database.</p>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1 text-[11.5px]">
                        <div><strong>Cargo ID / AWB:</strong> <span class="font-mono font-bold text-[#0F2942]">${escHtmlInput(dupInfo.cargo_id)} &middot; ${escHtmlInput(dupInfo.awb_number)}</span></div>
                        <div><strong>Armada &amp; Dock:</strong> <span class="font-mono">${escHtmlInput(dupInfo.truck_plate)} (${escHtmlInput(dupInfo.dock_slot || '-')})</span></div>
                        <div><strong>Pengirim &rarr; Penerima:</strong> ${escHtmlInput(dupInfo.shipper)} &rarr; ${escHtmlInput(dupInfo.consignee)}</div>
                        <div><strong>Muatan &amp; Berat:</strong> ${escHtmlInput(dupInfo.description)} (${escHtmlInput(String(dupInfo.declared_weight_kg || 0))} kg)</div>
                        <div><strong>Waktu Input Awal:</strong> <span class="font-mono">${escHtmlInput(dupInfo.created_at || '-')}</span> &middot; Status: <strong>${escHtmlInput(dupInfo.status || 'REGISTERED')}</strong></div>
                    </div>
                    <p class="text-[11px] text-slate-500">Anda dapat melihat data yang sudah ada di Simulasi 7-Tahap, atau memaksa simpan baru hanya jika ini memang pengiriman terpisah.</p>
                </div>`,
                confirmButtonText: 'Mengerti (Tetap 1 Data di DB)',
                showDenyButton: true,
                denyButtonText: 'Lihat Data di 7-Tahap',
                showCancelButton: true,
                cancelButtonText: 'Tetap Simpan Sebagai Kargo Baru',
                confirmButtonColor: '#1E4E79',
                denyButtonColor: '#0284c7',
                cancelButtonColor: '#64748b',
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(r => {
                if (r.isDenied && dupInfo.cargo_id) {
                    window.location.href = `simulation?cargo_id=${encodeURIComponent(dupInfo.cargo_id)}`;
                } else if (r.dismiss === Swal.DismissReason.cancel) {
                    submitCargoForm(redirectTo, true);
                }
            });
            return;
        }
        const isRecoverableOutage = forceError || !err.httpStatus || err.httpStatus >= 500;
        if (isRecoverableOutage) {
            const qRes = enqueueOfflineBcpRecord(data, idempKey, err.message || 'Server Offline');
            Swal.fire({
                title: qRes.duplicated_locally
                    ? 'Klik Ganda Dicegah! Antrean Tetap 1 Data'
                    : 'Web Sedang Error (HTTP 503) — Operasional Tetap Jalan!',
                width: '560px',
                icon: qRes.duplicated_locally ? 'info' : 'warning',
                html: `<div class="text-left text-xs space-y-2">
                    <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 space-y-1">
                        <div class="font-extrabold">Mitigasi Risiko BCP: Edge Offline Buffer Aktif (RPO = 0)</div>
                        <p>${qRes.duplicated_locally
                            ? 'Data truk ini sudah ada di antrean offline dengan <strong>Idempotency-Key yang sama</strong>, sehingga tidak ditambahkan ganda ke antrean.'
                            : 'Koneksi ke web pusat gagal/error. Data kargo &amp; truk berhasil diamankan di <strong>Antrean Offline Browser</strong> agar operasional gerbang tetap berjalan.'}</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 font-mono text-[11px]">
                        <div><strong>Idempotency-Key:</strong> ${escHtmlInput(idempKey)}</div>
                        <div><strong>Total Antrean Pending:</strong> ${qRes.total_pending} Truk</div>
                    </div>
                    <p class="text-slate-600">Matikan saklar <strong>"Simulasi Web Error (HTTP 503)"</strong> atau klik <strong>"Sinkronkan Antrean ke DB"</strong> saat web pulih — sistem menjamin data masuk ke MySQL tepat 1 kali.</p>
                </div>`,
                confirmButtonText: 'Mengerti (Lanjut Operasional)',
                confirmButtonColor: '#1E4E79',
                background: '#ffffff',
                color: '#0F2942'
            });
            return;
        }
        Swal.fire({ title: 'Error', text: err.message || err.toString(), icon: 'error', confirmButtonColor: '#1E4E79' });
    })
    .finally(() => {
        if (!pendingPageRedirect) {
            cargoSubmitInFlight = false;
            setCargoSubmitButtonsDisabled(false);
        }
    });
}

function refreshHybridAiHealthBadge() {
    return fetch('api/avsec_agent.php?action=health')
        .then(r => r.json())
        .then(h => {
            const badge = document.getElementById('avsec-hybrid-status-badge');
            if (badge && h) {
                badge.textContent = h.mode_label || (h.llm_enabled ? `Hybrid Gemini (${h.llm_model || 'gemini'})` : 'Aturan Hybrid Lokal');
                badge.className = 'text-[10px] font-extrabold rounded-full px-2.5 py-0.5 border ' +
                    (h.llm_enabled
                        ? 'text-emerald-700 bg-emerald-50 border-emerald-300'
                        : 'text-violet-700 bg-white border-violet-200');
            }
            return h;
        })
        .catch(() => null);
}

function openGeminiConfigModal() {
    refreshHybridAiHealthBadge().then(h => {
        const curModel = h?.llm_model || 'gemini-3.5-flash-lite';
        const hasKey = !!(h?.llm_configured);
        const masked = h?.masked_key || '';
        Swal.fire({
            title: 'Konfigurasi Google AI Studio (Gemini)',
            width: '520px',
            html: `<div class="text-left text-xs space-y-3">
                <div class="p-2.5 rounded-xl border ${hasKey ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900'}">
                    <strong>Status Saat Ini:</strong> ${escHtmlInput(h?.mode_label || 'Mode Aturan Lokal')}<br>
                    ${hasKey ? `<span class="font-mono text-[11px]">Key tersimpan: ${escHtmlInput(masked)}</span>` : '<span>Belum ada GEMINI_API_KEY di <code class="font-mono">avsec_agent/.env</code>.</span>'}
                </div>
                <div>
                    <label class="block font-bold text-[#0F2942] mb-1">Google AI Studio API Key</label>
                    <input type="password" id="swal-gemini-key" class="w-full px-3 py-2 rounded-xl border border-gray-300 font-mono text-xs focus:outline-none focus:border-[#1E4E79]" placeholder="${hasKey ? 'Kosongkan jika tetap pakai key yang tersimpan' : 'Tempel API Key'}">
                    <p class="text-[10.5px] text-slate-500 mt-1">Dapatkan key gratis dari <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="text-[#1E4E79] underline font-semibold">aistudio.google.com/apikey</a>. Disimpan lokal ke <code class="font-mono">avsec_agent/.env</code>.</p>
                </div>
                <div>
                    <label class="block font-bold text-[#0F2942] mb-1">Model Gemini</label>
                    <select id="swal-gemini-model" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs font-semibold">
                        <option value="gemini-3.5-flash-lite" ${curModel === 'gemini-3.5-flash-lite' ? 'selected' : ''}>gemini-3.5-flash-lite (Direkomendasikan · Cepat &amp; Aktif)</option>
                        <option value="gemini-3.5-flash" ${curModel === 'gemini-3.5-flash' ? 'selected' : ''}>gemini-3.5-flash (Kapasitas Tinggi)</option>
                        <option value="gemini-3.1-pro-preview" ${curModel === 'gemini-3.1-pro-preview' ? 'selected' : ''}>gemini-3.1-pro-preview (Penalaran Mendalam)</option>
                        <option value="gemini-flash-latest" ${curModel === 'gemini-flash-latest' ? 'selected' : ''}>gemini-flash-latest (Alias Otomatis Terbaru)</option>
                    </select>
                </div>
            </div>`,
            showCancelButton: true,
            confirmButtonText: 'Simpan & Uji Koneksi',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#1E4E79',
            showLoaderOnConfirm: true,
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
            preConfirm: () => {
                const keyVal = document.getElementById('swal-gemini-key')?.value || '';
                const modelVal = document.getElementById('swal-gemini-model')?.value || 'gemini-3.5-flash-lite';
                return fetch('api/avsec_agent.php?action=save_config', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ api_key: keyVal, model: modelVal })
                })
                .then(r => r.json())
                .then(res => {
                    if (!res.success) throw new Error(res.message || 'Gagal menyimpan');
                    return res;
                })
                .catch(err => {
                    Swal.showValidationMessage(err.message || String(err));
                });
            }
        }).then(result => {
            if (result.isConfirmed && result.value) {
                const res = result.value;
                refreshHybridAiHealthBadge();
                Swal.fire({
                    title: res.connected ? 'Terhubung ke Google AI Studio!' : 'Tersimpan',
                    text: res.message,
                    icon: res.connected ? 'success' : 'info',
                    confirmButtonColor: '#1E4E79',
                    background: '#ffffff',
                    color: '#0F2942'
                });
            }
        });
    });
}

// Attach live preview listeners, status Hybrid AI, & pulihkan Antrean Offline BCP
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('cargoForm');
    form.querySelectorAll('input, select, textarea').forEach(el => {
        el.addEventListener('input', () => {
            if (el.id === 'declared_weight_kg') singlePreGateOverride = null;
            lastSubmittedFingerprint = '';
            lastSubmittedIdempKey = '';
            currentFormIdempKey = createNewIdempKey();
            updatePreview();
        });
        el.addEventListener('change', () => {
            if (el.id === 'declared_weight_kg') singlePreGateOverride = null;
            lastSubmittedFingerprint = '';
            lastSubmittedIdempKey = '';
            currentFormIdempKey = createNewIdempKey();
            updatePreview();
        });
    });
    form.addEventListener('reset', () => {
        lastSubmittedFingerprint = '';
        lastSubmittedIdempKey = '';
        currentFormIdempKey = createNewIdempKey();
    });
    form.reset();
    if (form.flight_id) form.flight_id.value = '';
    if (form.commodity_type) form.commodity_type.value = '';
    if (form.dock_slot) form.dock_slot.value = '';
    updatePreview();
    window.addEventListener('pageshow', (evt) => {
        if (evt.persisted) {
            form.reset();
            if (form.flight_id) form.flight_id.value = '';
            if (form.commodity_type) form.commodity_type.value = '';
            if (form.dock_slot) form.dock_slot.value = '';
            updatePreview();
        }
    });
    refreshHybridAiHealthBadge();

    try {
        const savedErr = localStorage.getItem(BCP_WEB_ERR_KEY) === '1';
        const chkErr = document.getElementById('toggle-web-error-mode');
        if (chkErr) chkErr.checked = savedErr;
        if (savedErr) {
            const panel = document.getElementById('bcp-resilience-panel');
            const badge = document.getElementById('bcp-connection-badge');
            if (panel) panel.className = 'bg-rose-50/40 p-4 sm:p-5 rounded-2xl border-2 border-rose-300 shadow-sm space-y-3 transition-all';
            if (badge) {
                badge.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300 animate-pulse';
                badge.textContent = 'SIMULASI WEB ERROR (HTTP 503 · OFFLINE BUFFER AKTIF)';
            }
        }
    } catch (e) {}
    renderOfflineBcpQueue();

    startRegisteredCargoLiveSync();

    try {
        const focusTarget = new URLSearchParams(window.location.search).get('focus');
        if (focusTarget === 'anti-double') {
            const btn = document.getElementById('btn-bcp-duplicate-test');
            document.getElementById('bcp-resilience-panel')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (btn) btn.classList.add('ring-4', 'ring-amber-300');
        } else if (focusTarget === 'web-error') {
            const chk = document.getElementById('toggle-web-error-mode');
            document.getElementById('bcp-resilience-panel')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (chk?.parentElement) chk.parentElement.classList.add('ring-4', 'ring-rose-300');
        } else if (focusTarget === 'ai-test') {
            const box = document.getElementById('live-ai-prescreen-box');
            box?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (box) box.classList.add('ring-4', 'ring-sky-300');
        }
    } catch (e) {}
});

function getInputStatusBadgeClassJs(status) {
    switch (String(status || '').toUpperCase()) {
        case 'REGISTERED': return 'bg-blue-50 text-blue-700 border-blue-200';
        case 'SCANNED': return 'bg-sky-50 text-sky-700 border-sky-200';
        case 'SECURITY_CHECK': return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'CLEARED': return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'SUSPECT': return 'bg-rose-50 text-rose-700 border-rose-300';
        case 'RETURNED_TO_TRUCK': return 'bg-orange-50 text-orange-800 border-orange-300';
        case 'WEIGHED': return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'ALLOCATED': return 'bg-cyan-50 text-cyan-700 border-cyan-200';
        case 'LOADED': return 'bg-purple-50 text-purple-700 border-purple-200';
        default: return 'bg-slate-50 text-slate-700 border-slate-200';
    }
}

async function refreshRegisteredCargosTable() {
    if (document.hidden) return;
    try {
        const resp = await fetch('api/cargo.php?action=list&_t=' + Date.now(), { cache: 'no-store' });
        const res = await resp.json();
        if (!res || !res.success || !Array.isArray(res.data)) return;
        const rows = res.data.slice(0, 30);
        const cntEl = document.getElementById('registered-cargo-count');
        const tbody = document.getElementById('registered-cargo-tbody');
        if (cntEl) cntEl.textContent = `${rows.length} Kargo Tersedia`;
        if (!tbody) return;
        if (rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="py-8 text-center text-slate-400"><i class="fa-solid fa-box-open text-2xl mb-2 text-slate-300 block"></i>Belum ada kargo terdaftar. Silakan isi formulir di atas untuk memulai simulasi.</td></tr>`;
            return;
        }
        tbody.innerHTML = rows.map(c => {
            const stUpper = String(c.status || 'REGISTERED').toUpperCase();
            const isReg = stUpper === 'REGISTERED';
            const wt = Number(c.declared_weight_kg || 0).toFixed(1);
            let xrayHint = stUpper;
            let rowShipperAddr = '';
            let rowConsigneeAddr = '';
            let rowFlightRoute = '';
            try {
                const dec = c.cargo_payload ? JSON.parse(c.cargo_payload) : null;
                if (dec?.system_metadata?.pre_alert_xray_scenario) xrayHint = dec.system_metadata.pre_alert_xray_scenario;
                rowShipperAddr = dec?.system_metadata?.shipper_address || dec?.cargo_identity?.shipper_address || '';
                rowConsigneeAddr = dec?.system_metadata?.consignee_address || dec?.cargo_identity?.consignee_address || '';
                const flNum = dec?.system_metadata?.selected_flight_number || dec?.lifecycle?.assigned_flight || '';
                const flDest = dec?.system_metadata?.selected_flight_destination || dec?.cargo_identity?.destination || '';
                if (flNum && flDest) rowFlightRoute = `${flNum} → ${flDest}`;
            } catch (e) {}
            const addrRoute = (rowShipperAddr && rowConsigneeAddr) ? `${rowShipperAddr} → ${rowConsigneeAddr}` : '';
            const subRouteHtml = (rowFlightRoute || addrRoute)
                ? `<div class="text-[9.5px] text-slate-400 truncate max-w-[220px]">${rowFlightRoute ? `<span class="font-semibold text-[#1E4E79]">${escHtmlInput(rowFlightRoute)}</span>` : ''}${(rowFlightRoute && addrRoute) ? ' &middot; ' : ''}${addrRoute ? escHtmlInput(addrRoute) : ''}</div>`
                : '';
            const statusLabelRow = isReg
                ? 'PRE-GATE · REGISTERED'
                : (stUpper === 'RETURNED_TO_TRUCK' ? 'DITOLAK · Kembali ke Truk' : stUpper);
            return `
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-3 px-4">
                        <div class="font-bold text-[#0F2942] font-mono text-xs">${escHtmlInput(c.awb_number)}</div>
                        <div class="text-[10px] text-slate-400 font-mono">${escHtmlInput(c.sscc)}</div>
                    </td>
                    <td class="py-3 px-4">
                        <div class="font-medium text-slate-800 max-w-[220px] truncate">${escHtmlInput(c.description)}</div>
                        <div class="text-[10px] text-slate-500 truncate max-w-[220px]">${escHtmlInput(c.shipper)} &rarr; ${escHtmlInput(c.consignee)}</div>
                        ${subRouteHtml}
                    </td>
                    <td class="py-3 px-4"><span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700">${escHtmlInput(c.commodity_type)}</span></td>
                    <td class="py-3 px-4"><div class="font-bold text-slate-700">${wt} kg</div><div class="text-[10px] text-slate-400">${Number(c.quantity || 1)} koli</div></td>
                    <td class="py-3 px-4">
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border ${getInputStatusBadgeClassJs(stUpper)}">${escHtmlInput(statusLabelRow)}</span>
                    </td>
                    <td class="py-3 px-4">
                        <div class="font-mono font-bold text-slate-700">${escHtmlInput(c.truck_plate || '-')}</div>
                        <div class="text-[10px] text-slate-400">${escHtmlInput(c.dock_slot || '-')} &bull; ${escHtmlInput(c.booking_code || '-')}</div>
                    </td>
                    <td class="py-3 px-4 text-center">
                        <div class="flex items-center justify-center gap-1.5 flex-wrap">
                            <a href="simulation?system=tms&cargo_id=${encodeURIComponent(c.id)}" class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-600 hover:text-white transition-all shadow-xs"><i class="fa-solid fa-truck"></i><span>TMS</span></a>
                            <a href="simulation_live?cargo_id=${encodeURIComponent(c.id)}${(Number(c.current_stage || 1) <= 1 && stUpper === 'REGISTERED') ? '&mode=autopilot' : ''}&autostart=1" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-sky-600 text-white hover:bg-sky-700 transition-all shadow-xs"><i class="fa-solid fa-gamepad text-amber-300"></i><span>Live 3D</span></a>
                            <a href="simulation?cargo_id=${encodeURIComponent(c.id)}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-all shadow-xs"><i class="fa-solid fa-chart-column text-[#1E4E79]"></i><span>7-Tahap</span></a>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    } catch (e) {}
}

function startRegisteredCargoLiveSync() {
    setInterval(refreshRegisteredCargosTable, 3000);
    try {
        const ch = new BroadcastChannel('aircargo_live_sim');
        ch.onmessage = (evt) => {
            if (evt?.data?.type === 'NEW_CARGO' || evt?.data?.type === 'DB_STAGE_UPDATED') refreshRegisteredCargosTable();
        };
    } catch (e) {}
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshRegisteredCargosTable();
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
