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
            <form id="cargoForm" action="api/cargo_input.php" method="POST" onsubmit="event.preventDefault(); submitCargoForm('live');">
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
                                <div class="sm:col-span-2">
                                    <div class="flex items-center justify-between gap-2 mb-1.5">
                                        <label class="block text-xs font-bold text-[#0D1C42]" for="volume_cbm">
                                            Volume Kargo (m&sup3; / CBM) <span class="text-rose-500">*</span>
                                        </label>
                                        <span id="input-volume-hea-badge" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                            Ambang Heavy Cargo: &ge; 0.90 m&sup3; atau &ge; 150 kg
                                        </span>
                                    </div>
                                    <input type="number" id="volume_cbm" name="volume_cbm" required min="0.01" max="50" step="0.01" 
                                           value="0.80" 
                                           class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-slate-800 focus:border-[#0CA1AF] focus:ring-2 focus:ring-[#0CA1AF]/20 focus:outline-none transition-all">
                                    <p class="text-[11px] text-slate-500 mt-1" id="input-volume-hea-hint">
                                        Jika volume &ge; <strong>0.90 m&sup3;</strong> (berat volumetrik IATA &ge; 150 kg) atau berat &ge; 150 kg, kargo otomatis berstatus <strong>Heavy Cargo (HEA)</strong> dan memicu notifikasi tambahan pembayaran pada tahap penimbangan &amp; ULD.
                                    </p>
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

                        <!-- Group 4: Screening Otomatis Hybrid AI Agent (LangGraph + Google AI Studio) -->
                        <div class="p-5 rounded-2xl bg-violet-50/70 border border-violet-200/90 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-[#0D1C42] flex items-center gap-2">
                                    <i class="fa-solid fa-robot text-violet-600"></i>
                                    Screening Keamanan Otomatis (Hybrid AI Agent)
                                </h3>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span id="avsec-hybrid-status-badge" class="text-[10px] font-extrabold text-violet-700 bg-white border border-violet-200 rounded-full px-2.5 py-0.5">
                                        LangGraph + Gemini AI
                                    </span>
                                    <button type="button" onclick="openGeminiConfigModal()" class="text-[10px] font-bold text-[#087F8A] bg-white hover:bg-teal-50 border border-teal-300 rounded-full px-2.5 py-0.5 cursor-pointer transition-all flex items-center gap-1" title="Atur Google AI Studio GEMINI_API_KEY &amp; model Gemini">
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
                                    <span id="live-ai-prescreen-badge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <i class="fa-solid fa-shield-check"></i> Pra-Cek Lokal: Manifes Konsisten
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

                            <div class="grid grid-cols-3 gap-2 text-xs">
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Berat</span>
                                    <span id="prev-weight" class="font-bold text-[#0D1C42] text-xs">350 kg</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Volume (CBM)</span>
                                    <span id="prev-volume" class="font-bold text-[#0D1C42] text-xs">0.80 m&sup3;</span>
                                </div>
                                <div class="bg-white p-2.5 rounded-xl border border-slate-200">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Kuantitas</span>
                                    <span id="prev-qty" class="font-bold text-[#0D1C42] text-xs">50 koli</span>
                                </div>
                            </div>
                            <div id="prev-hea-notice" class="hidden p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-[11px] text-amber-900 font-semibold flex items-center gap-2">
                                <i class="fa-solid fa-weight-hanging text-amber-600"></i>
                                <span id="prev-hea-notice-text">Status: Heavy Cargo (HEA)</span>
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
                    <button type="reset" onclick="singlePreGateOverride = null; setTimeout(updatePreview, 50)" class="px-4 py-3 rounded-xl font-bold text-slate-600 border border-slate-300 bg-white hover:bg-slate-50 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-rotate-left"></i>
                        <span>Reset</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('tms')" class="px-4 py-3 rounded-xl font-bold text-[#0D1C42] border border-slate-300 bg-white hover:bg-slate-50 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm">
                        <i class="fa-solid fa-truck text-[#087F8A]"></i>
                        <span>Simpan &amp; TMS</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('stay')" class="px-4 py-3 rounded-xl font-bold text-[#087F8A] border-2 border-[#087F8A] bg-teal-50/70 hover:bg-teal-100/70 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer shadow-sm" title="Simpan ke Database &amp; Antrean Live lalu langsung input truk berikutnya">
                        <i class="fa-solid fa-plus text-[#087F8A]"></i>
                        <span>Simpan &amp; Input Truk Lagi</span>
                    </button>
                    <button type="button" onclick="submitCargoForm('live')" class="px-6 py-3 rounded-xl font-extrabold text-white shadow-xl shadow-teal-900/25 hover:opacity-95 transition-all text-xs lg:text-sm flex items-center justify-center gap-2 cursor-pointer ring-2 ring-teal-400/40" style="background: linear-gradient(135deg, #0CA1AF 0%, #087F8A 50%, #014D54 100%);">
                        <i class="fa-solid fa-play text-amber-300 text-sm"></i>
                        <span>Simpan &amp; Langsung Simulasi Live</span>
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
    const wtVal = parseFloat(form.declared_weight_kg.value || '350') || 350;
    const volVal = parseFloat(form.volume_cbm?.value || '0.80') || 0.80;
    const volWt = +(volVal * 166.67).toFixed(1);
    const isHeaByVol = volVal >= 0.90;
    const isHeaByWt = wtVal >= 150.0;
    const isHeaPreview = isHeaByVol || isHeaByWt;
    const chgWt = Math.max(wtVal, volWt);
    const surchargeEst = isHeaPreview ? (250000 + Math.round(Math.max(0, chgWt - 150) * 500)) : 0;

    document.getElementById('prev-commodity').textContent = form.commodity_type.value;
    document.getElementById('prev-weight').textContent = wtVal + ' kg';
    const prevVolEl = document.getElementById('prev-volume');
    if (prevVolEl) prevVolEl.textContent = volVal.toFixed(2) + ' m³';
    document.getElementById('prev-qty').textContent = (form.quantity.value || '50') + ' koli';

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
    document.getElementById('prev-driver').textContent = form.driver_name.value || 'Auto-assign';
    const transEl = document.getElementById('prev-transporter');
    if (transEl && form.transporter_company) {
        transEl.textContent = form.transporter_company.value || 'PT Intermodal Logistik Sejahtera';
    }
    const dockText = form.dock_slot ? form.dock_slot.options[form.dock_slot.selectedIndex]?.text : '';
    document.getElementById('prev-plate').textContent = (form.truck_plate.value || 'Auto-assign') + (dockText ? ' • ' + dockText : '');
    
    // Analisis pra-cek lokal real-time (deteksi data buruk, DG terselubung, dan anomali kepadatan)
    const preCheck = evaluateLocalManifestSignals(form, wtVal, volVal);
    const xrayBadge = document.getElementById('prev-xray');
    const preBox = document.getElementById('live-ai-prescreen-box');
    const preBadge = document.getElementById('live-ai-prescreen-badge');
    const preText = document.getElementById('live-ai-prescreen-text');
    const remoteBox = document.getElementById('live-ai-remote-result');
    if (remoteBox && remoteBox.dataset.dirtyForm !== 'keep') {
        remoteBox.classList.add('hidden');
    }

    if (preCheck.issues.length > 0) {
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
    const commType = (form.commodity_type?.value || 'GENERAL_CARGO').toUpperCase();
    const qty = parseFloat(form.quantity?.value || '1') || 1;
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
            consignee: form.consignee?.value || ''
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
            <span class="px-2 py-1 rounded-lg bg-teal-100 text-teal-700 text-xs font-bold">📡 RFID</span>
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
            consignee: 'Toko Jaya Abadi Denpasar',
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
            consignee: 'Gudang Distribusi Kuta Selatan',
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
            label: 'Anomali: Selisih Berat +18% (e-CCA)',
            shipper: 'PT Logistik Elektronik Barat',
            consignee: 'Distributor Elektronik Bali',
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
            label: 'Heavy Cargo Volume (>= 0.90 m³) + Biaya Tambahan',
            shipper: 'PT Logistik Nusantara',
            consignee: 'Bali Distribution Center',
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
            consignee: 'Proyek Infrastruktur Nusa Dua',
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
                        <div class="font-mono font-bold text-[#0D1C42] text-[11px]">${escHtmlInput(it.awb_number)} &middot; ${escHtmlInput(it.truck_plate)} (${escHtmlInput(it.dock_slot)})</div>
                        <div class="text-[11px] text-slate-600 truncate">${escHtmlInput(it.description)} (${it.declared_weight_kg} kg)</div>
                        <div class="mt-1">${badge}</div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="simulation_live.php?cargo_id=${encodeURIComponent(it.cargo_id)}&autostart=1" class="px-2.5 py-1.5 rounded-lg bg-[#0CA1AF] hover:bg-[#087F8A] text-white font-bold text-[10px] text-center">
                            Live 3D
                        </a>
                        <a href="simulation.php?cargo_id=${encodeURIComponent(it.cargo_id)}" class="px-2.5 py-1.5 rounded-lg bg-[#0D1C42] hover:bg-slate-800 text-white font-bold text-[10px] text-center">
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
            confirmButtonColor: '#087F8A',
            showCancelButton: true,
            cancelButtonText: 'Muat Ulang Daftar Kargo',
            cancelButtonColor: '#64748b',
            background: '#ffffff',
            color: '#0D1C42',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(result => {
            if (result.isConfirmed && res.items && res.items[0]) {
                window.location.href = `simulation_live.php?cargo_id=${encodeURIComponent(res.items[0].cargo_id)}&autostart=1`;
            } else {
                window.location.reload();
            }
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
    if (singlePreGateOverride) {
        data.pre_gate_profile = singlePreGateOverride.pre_gate_profile;
        data.pre_gate_anomaly_label = singlePreGateOverride.pre_gate_anomaly_label;
        if (singlePreGateOverride.simulated_scale_weight_kg) {
            data.simulated_scale_weight_kg = singlePreGateOverride.simulated_scale_weight_kg;
        }
    }
    
    Swal.fire({
        title: 'Menganalisis & Menyimpan Data Kargo...',
        text: 'Hybrid AI (LangGraph + Gemini) memeriksa kepadatan, kualitas manifes, & sinkronisasi TMS...',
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
                    color: '#0D1C42'
                });
                setTimeout(() => {
                    window.location.href = `simulation_live.php?cargo_id=${encodeURIComponent(res.cargo_id)}&xray=${encodeURIComponent(res.xray_result)}&autostart=1`;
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
                    color: '#0D1C42'
                });
                setTimeout(() => {
                    window.location.reload();
                }, isSuspectDetected ? 1700 : 850);
                return;
            }

            const btnLabel = isSuspectDetected
                ? '🛑 Uji di Simulasi Live (Jalur Karantina 3B)'
                : (redirectTo === '3d'
                    ? '🎮 Buka Denah 3D'
                    : (redirectTo === 'tms' ? '🚛 Buka Dashboard TMS (Tahap 1)' : '📊 Buka Simulasi 7-Tahap'));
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
                        <p><strong>Status AI AVSEC:</strong> <span class="${isSuspectDetected ? 'text-rose-700 font-extrabold' : 'text-emerald-600 font-bold'}">${escHtmlInput(res.xray_result)}</span> <span class="font-mono text-[10px] text-slate-500">(${escHtmlInput(engineUsed)})</span></p>
                        ${res.agent ? `<p class="text-xs font-semibold text-slate-800 pt-1">${escHtmlInput(res.agent.headline)}</p>${reasonListHtml}` : ''}
                    </div>
                    <div class="p-2.5 rounded-xl bg-teal-50/70 border border-teal-200 space-y-1">
                        <p class="text-[10px] font-bold uppercase text-[#087F8A]">Otomatis Masuk ke Dashboard TMS &amp; Antrean Live</p>
                        <p><strong>Armada &amp; Dock:</strong> <span class="font-mono">${escHtmlInput(res.truck_plate)} (${escHtmlInput(res.dock_slot)})</span></p>
                        <p><strong>Supir &amp; Vendor:</strong> ${escHtmlInput(res.driver_name)} &bull; ${escHtmlInput(res.transporter_company)}</p>
                        <p><strong>Kode Booking TAS:</strong> <span class="font-mono text-[#087F8A] font-bold">${escHtmlInput(res.booking_code)}</span></p>
                    </div>
                </div>`,
                icon: isSuspectDetected ? 'warning' : 'success',
                background: '#ffffff',
                color: '#0D1C42',
                confirmButtonColor: isSuspectDetected ? '#e11d48' : '#087F8A',
                confirmButtonText: btnLabel,
                showDenyButton: true,
                denyButtonText: isSuspectDetected ? '📊 Buka Simulasi 7-Tahap' : '🎮 Buka Simulasi Live',
                denyButtonColor: '#0CA1AF',
                showCancelButton: true,
                cancelButtonText: 'Input Kargo Berikutnya',
                cancelButtonColor: '#64748b',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(result => {
                if (result.isConfirmed) {
                    if (isSuspectDetected) {
                        window.location.href = `simulation_live.php?cargo_id=${encodeURIComponent(res.cargo_id)}&xray=${encodeURIComponent(res.xray_result)}&autostart=1`;
                    } else if (redirectTo === '3d') {
                        window.location.href = `layout_3d.php?cargo_id=${res.cargo_id}&xray=${res.xray_result}`;
                    } else if (redirectTo === 'tms') {
                        window.location.href = `simulation.php?system=tms&cargo_id=${res.cargo_id}`;
                    } else {
                        window.location.href = `simulation.php?cargo_id=${res.cargo_id}`;
                    }
                } else if (result.isDenied) {
                    if (isSuspectDetected) {
                        window.location.href = `simulation.php?cargo_id=${encodeURIComponent(res.cargo_id)}`;
                    } else {
                        window.location.href = `simulation_live.php?cargo_id=${res.cargo_id}&xray=${res.xray_result}&autostart=1`;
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
                    <label class="block font-bold text-[#0D1C42] mb-1">Google AI Studio API Key</label>
                    <input type="password" id="swal-gemini-key" class="w-full px-3 py-2 rounded-xl border border-gray-300 font-mono text-xs focus:outline-none focus:border-[#087F8A]" placeholder="${hasKey ? 'Kosongkan jika tetap pakai key yang tersimpan' : 'Tempel API Key'}">
                    <p class="text-[10.5px] text-slate-500 mt-1">Dapatkan key gratis dari <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="text-[#087F8A] underline font-semibold">aistudio.google.com/apikey</a>. Disimpan lokal ke <code class="font-mono">avsec_agent/.env</code>.</p>
                </div>
                <div>
                    <label class="block font-bold text-[#0D1C42] mb-1">Model Gemini</label>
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
            confirmButtonColor: '#087F8A',
            showLoaderOnConfirm: true,
            background: '#ffffff',
            color: '#0D1C42',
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
                    confirmButtonColor: '#087F8A',
                    background: '#ffffff',
                    color: '#0D1C42'
                });
            }
        });
    });
}

// Attach live preview listeners & cek status Hybrid AI Agent
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('cargoForm');
    form.querySelectorAll('input, select, textarea').forEach(el => {
        el.addEventListener('input', () => {
            if (el.id === 'declared_weight_kg') singlePreGateOverride = null;
            updatePreview();
        });
        el.addEventListener('change', () => {
            if (el.id === 'declared_weight_kg') singlePreGateOverride = null;
            updatePreview();
        });
    });
    updatePreview();
    refreshHybridAiHealthBadge();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
