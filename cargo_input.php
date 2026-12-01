<?php
// cargo_input.php
// Form Input Data Kargo untuk Simulasi 3D Interaktif
require_once __DIR__ . '/config/database.php';
requireAuth();

$user = getCurrentUser();
$db = getDb();

// Ambil daftar penerbangan aktif untuk dropdown
$flightsStmt = $db->query("SELECT id, flight_number, airline, aircraft_type, destination, departure_time, max_cargo_weight_kg, current_total_weight_kg, status FROM flight_manifests WHERE status IN ('OPEN','LOADING') ORDER BY departure_time ASC");
$flights = $flightsStmt->fetchAll();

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
$bodyClass = 'bg-[#F8FAFC] text-slate-800';
include __DIR__ . '/includes/header.php';

if (!function_exists('getStatusBadgeClass')) {
    function getStatusBadgeClass($status) {
        switch (strtoupper((string)$status)) {
            case 'REGISTERED':
                return 'bg-blue-50 text-blue-700 border-blue-200';
            case 'SCANNED':
                return 'bg-teal-50 text-teal-700 border-teal-200';
            case 'SECURITY_CHECK':
                return 'bg-amber-50 text-amber-700 border-amber-200';
            case 'CLEARED':
                return 'bg-emerald-50 text-emerald-700 border-emerald-200';
            case 'SUSPECT':
                return 'bg-rose-50 text-rose-700 border-rose-300';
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

<div class="relative w-full overflow-x-hidden min-h-screen bg-[#F8FAFC]">

    <!-- ═══════════════════════════════════════════════════════════════════════════
         MOTIF BATIK INJOURNEY RESMI (SISI KIRI & KANAN MENGALIR KE BAWAH)
         Continuous Full-Height InJourney Kawung Flanks — Mengalir Rapi dari Atas ke Bawah
         ═══════════════════════════════════════════════════════════════════════════ -->

    <!-- Kolom Motif Sisi Kiri (Full Height Mengalir ke Bawah, Mirrored Symmetrical) -->
    <div class="absolute inset-y-0 left-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90 transform -scale-x-100 origin-center"
             style="background-image: url('assets/img/injourney/pattern-green-BTZ3yksm.png'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>

    <!-- Kolom Motif Sisi Kanan (Full Height Mengalir ke Bawah, Natural Orientation) -->
    <div class="absolute inset-y-0 right-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90"
             style="background-image: url('assets/img/injourney/pattern-green-BTZ3yksm.png'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>

    <!-- KONTEN UTAMA (Tengah) -->
    <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        <!-- Section 1: Page Header Card -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200/90 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="flex items-center space-x-2.5 flex-wrap gap-y-1">
                    <span class="w-2.5 h-6 rounded-full bg-gradient-to-b from-[#0CA1AF] to-[#087F8A]"></span>
                    <h1 class="text-2xl lg:text-3xl font-extrabold text-[#0D1C42] tracking-tight">Input Data Kargo (Single Entry Point)</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#087F8A]/10 text-[#087F8A] border border-[#087F8A]/30 uppercase tracking-wider">
                        ZERO RE-ENTRY
                    </span>
                </div>
                <p class="text-xs lg:text-sm text-slate-500 mt-1 pl-5">
                    Input data cukup dilakukan <strong class="text-[#0D1C42]">satu kali di sini</strong>. Data armada truk otomatis masuk ke <strong class="text-[#087F8A]">Dashboard TMS</strong> (hanya data transportasi &amp; dock yang dibutuhkan TMS), dan data kargo mengalir otomatis ke <strong class="text-[#0D1C42]">CMS, AVSEC, Weight &amp; Balance, hingga Denah 3D</strong> tanpa input ulang.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <a href="simulation.php?system=tms" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#0CA1AF] to-[#087F8A] text-white font-bold text-xs shadow-md shadow-teal-900/10 hover:opacity-95 transition-all">
                    <i class="fa-solid fa-truck"></i>
                    <span>Buka Dashboard TMS</span>
                </a>
                <a href="simulation_live.php" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-teal-300 bg-teal-50 text-[#087F8A] hover:bg-teal-100 font-bold text-xs transition-all">
                    <i class="fa-solid fa-gamepad"></i>
                    <span>Simulasi Live</span>
                </a>
                <a href="simulation.php" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#087F8A]/30 bg-white text-[#087F8A] hover:bg-[#087F8A]/5 font-bold text-xs transition-all">
                    <i class="fa-solid fa-microchip"></i>
                    <span>Simulasi 7-Tahap</span>
                </a>
                <a href="layout_3d.php" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 font-bold text-xs transition-all">
                    <i class="fa-solid fa-cubes text-[#087F8A]"></i>
                    <span>Denah 3D</span>
                </a>
            </div>
        </div>

        <!-- Section 2: Input Form Card (2-column grid on large screens) -->
        <div class="bg-white p-6 lg:p-8 rounded-2xl border border-gray-200/90 shadow-sm">
            <form id="cargoForm" action="api/cargo_input.php" method="POST" onsubmit="event.preventDefault(); submitCargoForm('sim');">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                    
                    <!-- Left column (lg:col-span-7) -->
                    <div class="lg:col-span-7 space-y-6">
                        
                        <!-- Group 1: Informasi Pengiriman -->
                        <div class="p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4">
                            <h3 class="text-sm font-bold text-[#0D1C42] mb-3 flex items-center gap-2">
                                <i class="fa-solid fa-truck-ramp-box text-[#087F8A]"></i>
                                Informasi Pengiriman
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="shipper">
                                        Nama Pengirim (Shipper) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="shipper" name="shipper" required 
                                           value="PT Logistik Nusantara" 
                                           placeholder="PT Logistik Nusantara"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="consignee">
                                        Nama Penerima (Consignee) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="consignee" name="consignee" required 
                                           value="Bali Distribution Center" 
                                           placeholder="Bali Distribution Center"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="description">
                                        Deskripsi Barang <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="description" name="description" required 
                                           value="Pakaian &amp; Tekstil Premium Ekspor" 
                                           placeholder="Pakaian & Tekstil Premium Ekspor"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                            </div>
                        </div>

                        <!-- Group 2: Detail Kargo -->
                        <div class="p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4">
                            <h3 class="text-sm font-bold text-[#0D1C42] mb-3 flex items-center gap-2">
                                <i class="fa-solid fa-boxes-stacked text-[#087F8A]"></i>
                                Detail Kargo
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="commodity_type">
                                        Tipe Komoditas <span class="text-rose-500">*</span>
                                    </label>
                                    <select id="commodity_type" name="commodity_type" required 
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                        <option value="GENERAL_CARGO" selected>GENERAL_CARGO</option>
                                        <option value="PERISHABLE">PERISHABLE</option>
                                        <option value="DANGEROUS_GOODS">DANGEROUS_GOODS</option>
                                        <option value="VALUABLE">VALUABLE</option>
                                        <option value="PHARMA">PHARMA</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="quantity">
                                        Jumlah Koli <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="number" id="quantity" name="quantity" required min="1" max="500" 
                                           value="50" 
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="declared_weight_kg">
                                        Berat Deklarasi (kg) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="number" id="declared_weight_kg" name="declared_weight_kg" required min="1" max="15000" step="0.1" 
                                           value="350" 
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                            </div>
                        </div>

                        <!-- Group 3: Data Truk Pengangkut (Otomatis Masuk ke Dashboard TMS) -->
                        <div class="p-5 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <h3 class="text-sm font-bold text-[#0D1C42] flex items-center gap-2">
                                    <i class="fa-solid fa-truck text-[#087F8A]"></i>
                                    Data Truk Pengangkut (Auto-Sync ke TMS)
                                </h3>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-[#087F8A] border border-teal-200">
                                    Otomatis Masuk ke TMS
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="driver_name">
                                        Nama Sopir
                                    </label>
                                    <input type="text" id="driver_name" name="driver_name" 
                                           value="Suryadi Pratama" 
                                           placeholder="Suryadi Pratama"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="truck_plate">
                                        Plat Nomor Truk
                                    </label>
                                    <input type="text" id="truck_plate" name="truck_plate" 
                                           value="B 9482 XX" 
                                           placeholder="B 9482 XX"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all uppercase font-mono">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="transporter_company">
                                        Vendor / Perusahaan Transporter
                                    </label>
                                    <input type="text" id="transporter_company" name="transporter_company" 
                                           value="PT Intermodal Logistik Sejahtera" 
                                           placeholder="PT Intermodal Logistik Sejahtera"
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#0D1C42] mb-1.5" for="dock_slot">
                                        Alokasi Dermaga (Dock Slot TMS)
                                    </label>
                                    <select id="dock_slot" name="dock_slot" 
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all font-semibold">
                                        <option value="DOCK-01">Dermaga 01 (DOCK-01)</option>
                                        <option value="DOCK-02">Dermaga 02 (DOCK-02)</option>
                                        <option value="DOCK-03" selected>Dermaga 03 (DOCK-03)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Group 4: Screening Otomatis AI Agent AVSEC -->
                        <div class="p-5 rounded-2xl bg-violet-50/70 border border-violet-200/90 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-[#0D1C42] flex items-center gap-2">
                                    <i class="fa-solid fa-robot text-violet-600"></i>
                                    Screening Keamanan AVSEC (Otonom)
                                </h3>
                                <span class="text-[10px] font-extrabold text-violet-700 bg-white border border-violet-200 rounded-full px-2.5 py-0.5">LangGraph AI Agent</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Status <strong>CLEARED</strong> atau <strong>SUSPECT</strong> tidak dipilih manual. <strong>AI Agent AVSEC</strong> akan menganalisis deskripsi barang, tipe komoditas, dan hasil pindaian X-Ray secara otonom di Tahap 4.
                            </p>
                            <label class="flex items-start gap-2.5 p-3 rounded-xl bg-white border border-violet-200 cursor-pointer hover:border-violet-400 transition-all">
                                <input type="checkbox" id="inject_xray_anomaly" name="inject_xray_anomaly" value="1" class="mt-0.5 w-4 h-4 text-rose-600 focus:ring-rose-500 border-gray-300 rounded">
                                <div class="text-xs">
                                    <span class="font-bold text-[#0D1C42] block">Uji Penyelundupan Tersembunyi (Simulasi Sensor X-Ray)</span>
                                    <span class="text-[11px] text-slate-500">Opsional: centang untuk menyisipkan benda berbahaya tak terdeklarasi di dalam paket guna menguji ketelitian AI Agent.</span>
                                </div>
                            </label>
                        </div>

                        <!-- Group 5: Generator Input Otomatis Pre-Gate (Campuran Normal & Anomali) -->
                        <div id="autoPreGateGeneratorBox" class="p-5 rounded-2xl bg-gradient-to-br from-teal-50/80 via-white to-amber-50/60 border border-[#087F8A]/30 space-y-3 shadow-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-[#0D1C42] flex items-center gap-2">
                                    <i class="fa-solid fa-bolt text-amber-500"></i>
                                    Input Otomatis Data Pre-Gate (Normal + Anomali)
                                </h3>
                                <span class="text-[10px] font-extrabold text-[#087F8A] bg-teal-50 border border-teal-200 rounded-full px-2.5 py-0.5 uppercase tracking-wider">
                                    PRE-GATE · TAS SCHEDULED
                                </span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Generate batch kargo &amp; armada truk otomatis dalam status <strong>PRE-GATE (REGISTERED)</strong>. Sebagian data valid dan sebagian sengaja memuat anomali (X-Ray Tersembunyi, DG Tak Terdeklarasi, Deviasi Berat &gt; &plusmn;5% e-CCA, atau Overload ULD AKE &gt; 1.588 kg) agar terdeteksi oleh sistem simulasi.
                            </p>
                            <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5 pt-1">
                                <select id="autoBatchCount" aria-label="Jumlah Data Batch Pre-Gate" class="px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-xs font-bold text-[#0D1C42] focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none">
                                    <option value="3">3 Data Pre-Gate (2 Normal + 1 Anomali)</option>
                                    <option value="5" selected>5 Data Pre-Gate (3 Normal + 2 Anomali)</option>
                                    <option value="8">8 Data Pre-Gate (4 Normal + 4 Anomali Lengkap)</option>
                                </select>
                                <button type="button" id="btn-auto-pregate-batch" onclick="generateAutoPreGateBatch()" class="px-4 py-2.5 rounded-xl font-extrabold text-white bg-gradient-to-r from-[#087F8A] to-[#0D1C42] hover:opacity-95 shadow-md shadow-teal-900/15 transition-all text-xs flex items-center justify-center gap-2 cursor-pointer">
                                    <i class="fa-solid fa-wand-magic-sparkles text-amber-300"></i>
                                    <span>Generate Batch Pre-Gate Otomatis</span>
                                </button>
                                <button type="button" id="btn-autofill-form" onclick="fillRandomPreGateForm()" class="px-3.5 py-2.5 rounded-xl font-bold text-[#087F8A] bg-white hover:bg-teal-50 border border-teal-300 transition-all text-xs flex items-center justify-center gap-1.5 cursor-pointer">
                                    <i class="fa-solid fa-shuffle"></i>
                                    <span>Isi Form Acak</span>
                                </button>
                            </div>
                        </div>

                    </div>

                    <!-- Right column (lg:col-span-5): Preview Card & Flow Diagram -->
                    <div class="lg:col-span-5">
                        <div class="sticky top-24 bg-slate-50 border border-slate-200/90 rounded-2xl p-5 space-y-4 shadow-sm">
                            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-4 rounded-full bg-[#087F8A]"></span>
                                    <h3 class="text-sm font-bold text-[#0D1C42]">Preview Data Kargo</h3>
                                </div>
                                <span id="prev-xray" class="px-3 py-1 rounded-full text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200">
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
                                    <span class="font-mono font-bold text-[#087F8A] text-xs">Auto-generated</span>
                                </div>
                            </div>

                            <div class="bg-white p-3 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-[10px] uppercase font-bold text-slate-400">Rute Pengiriman</span>
                                    <span id="prev-commodity" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                        GENERAL_CARGO
                                    </span>
                                </div>
                                <div class="text-xs font-semibold text-[#0D1C42] flex items-center gap-1.5 flex-wrap">
                                    <span id="prev-shipper">PT Logistik Nusantara</span>
                                    <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                                    <span id="prev-consignee">Bali Distribution Center</span>
                                </div>
                                <div class="text-xs text-slate-600 pt-1.5 border-t border-slate-100 flex items-start gap-1.5">
                                    <i class="fa-solid fa-box text-slate-400 text-xs mt-0.5"></i>
                                    <span id="prev-desc" class="line-clamp-2">Pakaian &amp; Tekstil Premium Ekspor</span>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Berat Deklarasi</span>
                                    <span id="prev-weight" class="font-bold text-[#0D1C42] text-xs">350 kg</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Kuantitas</span>
                                    <span id="prev-qty" class="font-bold text-[#0D1C42] text-xs">50 koli</span>
                                </div>
                            </div>

                            <div class="bg-white p-2.5 rounded-xl border border-slate-200 text-xs space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] uppercase font-bold text-slate-400">Data Masuk ke TMS (Filter Khusus TMS)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-teal-50 text-[#087F8A] font-bold border border-teal-200">Zero Re-entry</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span id="prev-plate" class="font-mono font-bold text-slate-800">B 9482 XX</span>
                                    <span class="text-slate-500 text-[11px] flex items-center gap-1">
                                        <i class="fa-solid fa-id-card text-slate-400 text-[10px]"></i>
                                        <span id="prev-driver">Suryadi Pratama</span>
                                    </span>
                                </div>
                                <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                                    <span id="prev-transporter" class="truncate max-w-[180px]">PT Intermodal Logistik Sejahtera</span>
                                    <span class="font-mono text-[#087F8A] font-semibold">TAS: Auto-generated</span>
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
                    <button type="reset" onclick="singlePreGateOverride = null; setTimeout(updatePreview, 50)" class="px-5 py-3 rounded-xl font-bold text-slate-600 border border-slate-300 bg-white hover:bg-slate-50 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-rotate-left"></i>
                        <span>Reset Form</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('tms')" class="px-4 py-3 rounded-xl font-bold text-[#0D1C42] border-2 border-[#087F8A] bg-teal-50/70 hover:bg-teal-100/70 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-truck text-[#087F8A]"></i>
                        <span>Simpan &amp; Buka Dashboard TMS</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('sim')" class="px-6 py-3 rounded-xl font-extrabold text-white shadow-xl shadow-teal-900/25 hover:opacity-95 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer ring-2 ring-teal-400/40" style="background: linear-gradient(135deg, #0CA1AF 0%, #087F8A 50%, #014D54 100%);">
                        <i class="fa-solid fa-paper-plane text-amber-300 text-sm"></i>
                        <span>Kirim &amp; Buka Simulasi 7-Tahap</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Section 4: Existing Cargo Table -->
        <div class="bg-white p-6 lg:p-8 rounded-2xl border border-gray-200/90 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-6 rounded-full bg-gradient-to-b from-[#0CA1AF] to-[#087F8A]"></span>
                    <div>
                        <h2 class="text-lg lg:text-xl font-extrabold text-[#0D1C42]">Kargo yang Sudah Terdaftar</h2>
                        <p class="text-xs text-slate-500">Daftar kargo hasil Single Entry Point yang otomatis terintegrasi ke Dashboard TMS, Simulasi 7-Tahap, dan Denah 3D.</p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-[#087F8A]/10 text-[#087F8A] border border-[#087F8A]/20 self-start sm:self-auto">
                    <?= count($existingCargos) ?> Kargo Tersedia
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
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
                    <tbody class="divide-y divide-gray-100">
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
                                if (!empty($cargo['cargo_payload'])) {
                                    $decodedPayload = json_decode($cargo['cargo_payload'], true);
                                    if (is_array($decodedPayload) && !empty($decodedPayload['system_metadata'])) {
                                        $sysMeta = $decodedPayload['system_metadata'];
                                        if (!empty($sysMeta['pre_alert_xray_scenario'])) {
                                            $xrayHint = $sysMeta['pre_alert_xray_scenario'];
                                        }
                                        $preGateProfile = $sysMeta['pre_gate_profile'] ?? null;
                                        $preGateAnomalyLabel = $sysMeta['pre_gate_anomaly_label'] ?? null;
                                    }
                                }
                                $isRegistered = (strtoupper((string)$cargo['status']) === 'REGISTERED');
                            ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-[#0D1C42] font-mono text-xs"><?= htmlspecialchars($cargo['awb_number']) ?></div>
                                        <div class="text-[10px] text-slate-400 font-mono"><?= htmlspecialchars($cargo['sscc']) ?></div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-slate-800 max-w-[220px] truncate" title="<?= htmlspecialchars($cargo['description']) ?>">
                                            <?= htmlspecialchars($cargo['description']) ?>
                                        </div>
                                        <div class="text-[10px] text-slate-400 truncate max-w-[220px]">
                                            <?= htmlspecialchars($cargo['shipper']) ?> &rarr; <?= htmlspecialchars($cargo['consignee']) ?>
                                        </div>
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
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border <?= getStatusBadgeClass($cargo['status']) ?>">
                                            <?= $isRegistered ? 'PRE-GATE · REGISTERED' : htmlspecialchars($cargo['status']) ?>
                                        </span>
                                        <?php if ($isRegistered): ?>
                                            <div class="text-[10px] text-slate-500 mt-1 flex items-center gap-1 flex-wrap">
                                                <span class="font-mono text-[#087F8A] font-semibold">TAS: <?= htmlspecialchars($cargo['truck_status'] ?? 'SCHEDULED') ?></span>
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
                                            <a href="simulation.php?system=tms&cargo_id=<?= urlencode($cargo['id']) ?>" 
                                               class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-600 hover:text-white transition-all shadow-xs" 
                                               title="Lihat Data Truk di Dashboard TMS">
                                                <i class="fa-solid fa-truck"></i>
                                                <span>TMS</span>
                                            </a>
                                            <a href="simulation_live.php?cargo_id=<?= urlencode($cargo['id']) ?>&autostart=1" 
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-teal-600 text-white hover:bg-teal-700 transition-all shadow-xs" 
                                               title="Simulasi Live (Input &amp; Visual)">
                                                <i class="fa-solid fa-gamepad text-amber-300"></i>
                                                <span>Live 3D</span>
                                            </a>
                                            <a href="simulation.php?cargo_id=<?= urlencode($cargo['id']) ?>" 
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-all shadow-xs" 
                                               title="Simulasi 7-Tahap">
                                                <i class="fa-solid fa-chart-column text-[#087F8A]"></i>
                                                <span>7-Tahap</span>
                                            </a>
                                            <a href="layout_3d.php?cargo_id=<?= urlencode($cargo['id']) ?>&xray=<?= urlencode($xrayHint) ?>" 
                                               class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-[#087F8A]/10 text-[#087F8A] hover:bg-[#087F8A] hover:text-white transition-all shadow-xs" 
                                               title="Denah 3D Terminal">
                                                <i class="fa-solid fa-cubes"></i>
                                                <span>Denah 3D</span>
                                            </a>
                                            <a href="simulation_live.php?cargo_id=<?= urlencode($cargo['id']) ?>&xray=<?= urlencode($xrayHint) ?>&autostart=1" 
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-teal-600 text-white hover:bg-teal-700 transition-all shadow-xs" 
                                               title="Simulasi Live (Visual 3D)">
                                                <i class="fa-solid fa-gamepad text-amber-300"></i>
                                                <span>Live</span>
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
// Live preview update
function updatePreview() {
    const form = document.getElementById('cargoForm');
    // Update preview elements with form values
    document.getElementById('prev-shipper').textContent = form.shipper.value || 'PT Logistik Nusantara';
    document.getElementById('prev-consignee').textContent = form.consignee.value || 'Bali Distribution Center';
    document.getElementById('prev-desc').textContent = form.description.value || 'Paket Kargo Umum';
    document.getElementById('prev-commodity').textContent = form.commodity_type.value;
    document.getElementById('prev-weight').textContent = (form.declared_weight_kg.value || '350') + ' kg';
    document.getElementById('prev-qty').textContent = (form.quantity.value || '50') + ' koli';
    document.getElementById('prev-driver').textContent = form.driver_name.value || 'Auto-assign';
    const transEl = document.getElementById('prev-transporter');
    if (transEl && form.transporter_company) {
        transEl.textContent = form.transporter_company.value || 'PT Intermodal Logistik Sejahtera';
    }
    const dockText = form.dock_slot ? form.dock_slot.options[form.dock_slot.selectedIndex]?.text : '';
    document.getElementById('prev-plate').textContent = (form.truck_plate.value || 'Auto-assign') + (dockText ? ' • ' + dockText : '');
    
    // Update badge status AVSEC (dievaluasi otonom oleh AI Agent saat Tahap 4)
    const injectAnomaly = !!form.querySelector('#inject_xray_anomaly')?.checked;
    const xrayBadge = document.getElementById('prev-xray');
    if (injectAnomaly) {
        xrayBadge.textContent = '🤖 Uji Anomali X-Ray';
        xrayBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-300';
    } else {
        xrayBadge.textContent = '🤖 Evaluasi AI Agent';
        xrayBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200';
    }
    
    // Update flow diagram
    updateFlowDiagram(injectAnomaly);
}

function updateFlowDiagram(injectAnomaly) {
    const flowContainer = document.getElementById('flow-diagram');
    flowContainer.innerHTML = `
        <div class="flex items-center flex-wrap gap-1.5 justify-center">
            <span class="px-2 py-1 rounded-lg bg-blue-100 text-blue-700 text-xs font-bold">🚚 Truk</span>
            <i class="fa-solid fa-arrow-right text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-teal-100 text-teal-700 text-xs font-bold">📡 RFID</span>
            <i class="fa-solid fa-arrow-right text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-violet-100 text-violet-700 text-xs font-bold">🤖 X-Ray + AI Agent</span>
            <i class="fa-solid fa-code-branch text-slate-400"></i>
            <span class="px-2 py-1 rounded-lg bg-emerald-100 text-emerald-700 text-xs font-bold">✈️ Pesawat</span>
            <span class="text-slate-400 text-[10px] font-bold">/</span>
            <span class="px-2 py-1 rounded-lg bg-rose-100 text-rose-700 text-xs font-bold">🛑 Karantina 3B</span>
        </div>
        <p class="text-[11px] ${injectAnomaly ? 'text-amber-700' : 'text-violet-700'} font-semibold mt-2 text-center">
            ${injectAnomaly
                ? '🧪 Mode uji penyelundupan aktif: sensor X-Ray menyisipkan objek mencurigakan untuk dideteksi AI Agent.'
                : '🤖 AI Agent AVSEC akan menentukan jalur (Lolos ke Pesawat vs Karantina Zone 3B) secara otomatis.'}
        </p>
    `;
}

let singlePreGateOverride = null;

function escHtmlInput(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function fillRandomPreGateForm() {
    const samples = [
        {
            label: 'Valid Cold Chain Pharma',
            shipper: 'PT BioFarma Medika Jaya',
            consignee: 'RSUP Sanglah Cold Hub DPS',
            description: 'Vaksin & Reagen Klinis Cold-Chain (2-8C)',
            commodity_type: 'PHARMA',
            quantity: 18,
            declared_weight_kg: 195,
            driver_name: 'Agus Santoso',
            truck_plate: 'B 4421 TGA',
            transporter_company: 'PT Intermodal Logistik Sejahtera',
            dock_slot: 'DOCK-02',
            anomaly: false,
            profile: 'NORMAL_PREGATE',
            scale_weight: 198.4
        },
        {
            label: 'Anomali: X-Ray Tersembunyi',
            shipper: 'CV Aneka Niaga Ekspres',
            consignee: 'Toko Jaya Abadi Denpasar',
            description: 'Suku Cadang Mesin Jahit & Aksesori Kantor',
            commodity_type: 'GENERAL_CARGO',
            quantity: 30,
            declared_weight_kg: 290,
            driver_name: 'Budi Hartono',
            truck_plate: 'B 7781 KXZ',
            transporter_company: 'PT Nusantara Express Cargo',
            dock_slot: 'DOCK-01',
            anomaly: true,
            profile: 'ANOMALY_XRAY_SMUGGLING',
            anomaly_label: 'Penyelundupan X-Ray Tersembunyi (Tahap 4 AVSEC)',
            scale_weight: 294.0
        },
        {
            label: 'Anomali: Selisih Berat +18% (e-CCA)',
            shipper: 'PT Logistik Elektronik Barat',
            consignee: 'Distributor Elektronik Bali',
            description: 'Perangkat Audio & Amplifier Komersial',
            commodity_type: 'GENERAL_CARGO',
            quantity: 20,
            declared_weight_kg: 300,
            driver_name: 'Dedi Kurniawan',
            truck_plate: 'B 8120 LMN',
            transporter_company: 'PT Armada Darat Terpadu',
            dock_slot: 'DOCK-03',
            anomaly: false,
            profile: 'ANOMALY_WEIGHT_DISCREPANCY',
            anomaly_label: 'Deviasi Berat Timbangan +18.3% > IATA ±5% (Tahap 5 e-CCA)',
            scale_weight: 355.0
        },
        {
            label: 'Anomali: Overload ULD AKE > 1.588 kg',
            shipper: 'PT Baja Industri Surabaya',
            consignee: 'Proyek Infrastruktur Nusa Dua',
            description: 'Komponen Turbin Heavy-Duty & Valve Tekanan',
            commodity_type: 'GENERAL_CARGO',
            quantity: 8,
            declared_weight_kg: 1640,
            driver_name: 'Hendra Wijaya',
            truck_plate: 'B 9302 HVY',
            transporter_company: 'PT Jasa Angkut Primatama',
            dock_slot: 'DOCK-01',
            anomaly: false,
            profile: 'ANOMALY_ULD_OVERLOAD',
            anomaly_label: 'Overload Kontainer ULD AKE > 1.588 kg (Tahap 6 Loadmaster)',
            scale_weight: 1655.0
        }
    ];

    const pick = samples[Math.floor(Math.random() * samples.length)];
    const form = document.getElementById('cargoForm');
    form.shipper.value = pick.shipper;
    form.consignee.value = pick.consignee;
    form.description.value = pick.description;
    form.commodity_type.value = pick.commodity_type;
    form.quantity.value = pick.quantity;
    form.declared_weight_kg.value = pick.declared_weight_kg;
    form.driver_name.value = pick.driver_name;
    form.truck_plate.value = pick.truck_plate;
    form.transporter_company.value = pick.transporter_company;
    form.dock_slot.value = pick.dock_slot;
    const chk = form.querySelector('#inject_xray_anomaly');
    if (chk) chk.checked = !!pick.anomaly;

    singlePreGateOverride = {
        pre_gate_profile: pick.profile,
        pre_gate_anomaly_label: pick.anomaly_label || null,
        simulated_scale_weight_kg: pick.scale_weight || null
    };
    updatePreview();

    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: pick.profile === 'NORMAL_PREGATE' ? 'success' : 'warning',
        title: `Form terisi: ${pick.label}`,
        showConfirmButton: false,
        timer: 2200
    });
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
        color: '#0D1C42',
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
        const itemsHtml = (res.items || []).map(it => {
            const isAnom = !!it.is_anomaly;
            const badge = isAnom
                ? `<span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-300 font-bold text-[10px]">ANOMALI: ${escHtmlInput(it.pre_gate_anomaly_label || it.pre_gate_profile)}</span>`
                : `<span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[10px]">VALID PRE-GATE</span>`;
            return `
                <div class="p-2.5 rounded-xl border ${isAnom ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200 bg-slate-50'} flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-mono font-bold text-[#0D1C42] text-[11px]">${escHtmlInput(it.awb_number)} &middot; ${escHtmlInput(it.truck_plate)} (${escHtmlInput(it.dock_slot)})</div>
                        <div class="text-[11px] text-slate-600 truncate">${escHtmlInput(it.description)} (${it.declared_weight_kg} kg)</div>
                        <div class="mt-1">${badge}</div>
                    </div>
                    <a href="simulation.php?cargo_id=${encodeURIComponent(it.cargo_id)}" class="px-2.5 py-1.5 rounded-lg bg-[#087F8A] hover:bg-[#0CA1AF] text-white font-bold text-[10px] shrink-0 text-center">
                        Uji 7-Tahap &rarr;
                    </a>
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
            confirmButtonText: 'Muat Ulang Daftar Kargo',
            confirmButtonColor: '#087F8A',
            background: '#ffffff',
            color: '#0D1C42',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(() => {
            window.location.reload();
        });
    })
    .catch(err => {
        Swal.fire({ title: 'Gagal Generate Batch', text: err.message || String(err), icon: 'error', confirmButtonColor: '#e11d48' });
    });
}

function submitCargoForm(redirectTo = 'sim') {
    const form = document.getElementById('cargoForm');
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }
    
    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());
    data.xray_result = form.querySelector('#inject_xray_anomaly')?.checked ? 'SUSPECT' : 'CLEARED';
    if (singlePreGateOverride) {
        data.pre_gate_profile = singlePreGateOverride.pre_gate_profile;
        data.pre_gate_anomaly_label = singlePreGateOverride.pre_gate_anomaly_label;
        if (singlePreGateOverride.simulated_scale_weight_kg) {
            data.simulated_scale_weight_kg = singlePreGateOverride.simulated_scale_weight_kg;
        }
    }
    
    Swal.fire({
        title: 'Memproses Single-Entry Kargo...',
        text: 'Menyimpan data & menyinkronkan data armada ke Dashboard TMS (Zero Re-entry)...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0D1C42',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });
    
    fetch('api/cargo_input.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(async r => {
        const text = await r.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            console.error('Server non-JSON response:', text);
            throw new Error('Respon server tidak valid JSON: ' + (text.length > 80 ? text.substring(0, 80) + '...' : text));
        }
    })
    .then(res => {
        if (res.success) {
            const btnLabel = redirectTo === 'live'
                ? '🎮 Buka Simulasi Live (All-in-One)'
                : (redirectTo === '3d'
                    ? '🎮 Buka Denah 3D'
                    : (redirectTo === 'tms' ? '🚛 Buka Dashboard TMS (Tahap 1)' : '📊 Buka Simulasi 7-Tahap'));

            Swal.fire({
                title: 'Kargo Terdaftar (Zero Re-entry)!',
                html: `<div class="text-left text-xs space-y-2">
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <p class="text-[10px] font-bold uppercase text-slate-400">Master Kargo (CMS / AVSEC / W&amp;B)</p>
                        <p><strong>Cargo ID:</strong> <span class="font-mono">${res.cargo_id}</span></p>
                        <p><strong>AWB:</strong> <span class="font-mono">${res.awb_number}</span></p>
                        <p><strong>SSCC:</strong> <span class="font-mono">${res.sscc}</span></p>
                        <p><strong>X-Ray:</strong> <span class="${res.xray_result === 'SUSPECT' ? 'text-rose-600 font-bold' : 'text-emerald-600 font-bold'}">${res.xray_result}</span></p>
                        ${res.agent ? `<p class="text-xs text-slate-600 pt-1"><strong>🤖 AI Agent AVSEC</strong> (${res.agent.engine}, keyakinan ${Math.round((res.agent.confidence||0)*100)}%):<br>${res.agent.headline}</p>` : ''}
                    </div>
                    <div class="p-2.5 rounded-xl bg-teal-50/70 border border-teal-200 space-y-1">
                        <p class="text-[10px] font-bold uppercase text-[#087F8A]">Otomatis Masuk ke Dashboard TMS</p>
                        <p><strong>Armada &amp; Dock:</strong> <span class="font-mono">${res.truck_plate} (${res.dock_slot})</span></p>
                        <p><strong>Supir &amp; Vendor:</strong> ${res.driver_name} &bull; ${res.transporter_company}</p>
                        <p><strong>Kode Booking TAS:</strong> <span class="font-mono text-[#087F8A] font-bold">${res.booking_code}</span></p>
                    </div>
                </div>`,
                icon: 'success',
                background: '#ffffff',
                color: '#0D1C42',
                confirmButtonColor: '#087F8A',
                confirmButtonText: btnLabel,
                showCancelButton: true,
                cancelButtonText: 'Tutup',
                cancelButtonColor: '#94a3b8',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(result => {
                if (result.isConfirmed) {
                    if (redirectTo === 'live') {
                        window.location.href = `simulation_live.php?cargo_id=${res.cargo_id}&xray=${res.xray_result}&autostart=1`;
                    } else if (redirectTo === '3d') {
                        window.location.href = `layout_3d.php?cargo_id=${res.cargo_id}&xray=${res.xray_result}`;
                    } else if (redirectTo === 'tms') {
                        window.location.href = `simulation.php?system=tms&cargo_id=${res.cargo_id}`;
                    } else {
                        window.location.href = `simulation.php?cargo_id=${res.cargo_id}`;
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
                color: '#0D1C42',
                confirmButtonColor: '#087F8A',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
        }
    })
    .catch(err => {
        Swal.fire({ title: 'Error', text: err.toString(), icon: 'error', confirmButtonColor: '#087F8A' });
    });
}

// Attach live preview listeners
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('cargoForm');
    form.querySelectorAll('input, select, textarea').forEach(el => {
        el.addEventListener('input', () => {
            if (el.id === 'declared_weight_kg' || el.id === 'inject_xray_anomaly') singlePreGateOverride = null;
            updatePreview();
        });
        el.addEventListener('change', () => {
            if (el.id === 'declared_weight_kg' || el.id === 'inject_xray_anomaly') singlePreGateOverride = null;
            updatePreview();
        });
    });
    updatePreview();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
