<?php
// risk_matrix.php — Dashboard Khusus Matriks Risiko & Business Continuity Plan (BCP)
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/cargo_payload.php';
require_once __DIR__ . '/config/avsec_agent.php';

$user = getCurrentUser();
$db = getDb();
ensureAvsecDecisionTable($db);
ensureLoadmasterDecisionTable($db);

// Ambil metrik mitigasi risiko & exception langsung dari MySQL
$idempCount = (int)$db->query("
    SELECT COUNT(*) FROM scan_logs
    WHERE id LIKE 'LOG-INP-%'
       OR action LIKE '%Idempot%'
       OR action LIKE '%Reconcil%'
")->fetchColumn();

$suspectCount = (int)$db->query("
    SELECT COUNT(*) FROM cargo_shipments
    WHERE status IN ('SUSPECT', 'RETURNED_TO_TRUCK')
")->fetchColumn();

$weightDiscCount = (int)$db->query("
    SELECT COUNT(*) FROM weight_records
    WHERE tolerance_status = 'DISCREPANCY_WARNING'
")->fetchColumn();

$wcsNoReadCount = (int)$db->query("
    SELECT COUNT(*) FROM scan_logs
    WHERE action LIKE '%No-Read%'
       OR action LIKE '%Diverter%'
       OR action LIKE '%PDA%'
")->fetchColumn();

$dlqEventsCount = (int)$db->query("
    SELECT COUNT(*) FROM scan_logs
    WHERE action LIKE '%DLQ%'
       OR action LIKE '%Backoff%'
       OR http_status = 503
")->fetchColumn();

$aiAuditTotal = (int)$db->query("SELECT COUNT(*) FROM avsec_agent_decisions")->fetchColumn()
              + (int)$db->query("SELECT COUNT(*) FROM loadmaster_agent_decisions")->fetchColumn();

// Ambil 10 log mitigasi / exception / security terbaru
$auditLogs = $db->query("
    SELECT sl.id, sl.cargo_id, sl.stage, sl.stage_name, sl.action, sl.http_status, sl.timestamp, c.awb_number
    FROM scan_logs sl
    LEFT JOIN cargo_shipments c ON sl.cargo_id = c.id
    WHERE sl.id LIKE 'LOG-INP-%'
       OR sl.action LIKE '%Idempot%'
       OR sl.action LIKE '%No-Read%'
       OR sl.action LIKE '%DLQ%'
       OR sl.action LIKE '%Backoff%'
       OR sl.action LIKE '%SUSPECT%'
       OR sl.action LIKE '%Karantina%'
       OR sl.action LIKE '%Discrepancy%'
       OR sl.http_status >= 400
    ORDER BY sl.timestamp DESC
    LIMIT 10
")->fetchAll();

$agentHealth = avsecAgentHealth();
$isAiReady = !empty($agentHealth['php_hybrid_ready']);
$aiModeLabel = $agentHealth['mode_label'] ?? 'Hybrid PHP + Rules Engine';
$aiModelName = $agentHealth['llm_model'] ?? 'gemini-3.5-flash-lite';
$llmConfigured = !empty($agentHealth['llm_configured']);

$riskRows = [
    [
        'num'      => 1,
        'category' => 'system',
        'catLabel' => 'Sistem & Jaringan',
        'catBadge' => 'bg-sky-50 text-[#1E4E79] border-sky-200',
        'title'    => 'Web / Server Input Kargo Error (HTTP 503 / Offline)',
        'impact'   => 'Antrean truk menumpuk di gerbang masuk dan percobaan klik ulang berisiko menciptakan baris ganda di database.',
        'mitigation' => 'Edge Offline Buffer (<code>localStorage</code>) menyimpan antrean lokal secara otomatis; saat koneksi pulih, sinkronisasi memakai <code>Idempotency-Key</code> sehingga database tetap masuk tepat 1 baris.',
        'target'   => 'RPO = 0 · Anti-Duplikat',
        'liveText' => $idempCount > 0 ? ($idempCount . ' Event Idempoten') : 'Siap Siaga',
        'liveOk'   => true,
        'href'     => 'cargo_input.php#bcp-resilience-panel',
        'btnLabel' => 'Uji Web Error 503',
        'btnIcon'  => 'fa-wifi'
    ],
    [
        'num'      => 2,
        'category' => 'hardware',
        'catLabel' => 'Hardware & MHE',
        'catBadge' => 'bg-amber-50 text-amber-800 border-amber-200',
        'title'    => 'Hardware Scanner Gagal Baca (Barcode No-Read)',
        'impact'   => 'Motorized conveyor utama 2,5 m/s berisiko macet dan kargo tidak teridentifikasi oleh CMS.',
        'mitigation' => 'WCS Pneumatic Diverter membelokkan koli otomatis ke jalur <em>Reject Spur 01</em> tanpa menghentikan belt utama, dilanjutkan pemulihan scan via PDA Handheld.',
        'target'   => 'RTO < 90 Detik',
        'liveText' => $wcsNoReadCount > 0 ? ($wcsNoReadCount . ' Log Recovery') : 'WCS Guard Aktif',
        'liveOk'   => true,
        'href'     => 'simulation.php',
        'btnLabel' => 'Lab Exception WCS',
        'btnIcon'  => 'fa-barcode'
    ],
    [
        'num'      => 3,
        'category' => 'system',
        'catLabel' => 'Sistem & Jaringan',
        'catBadge' => 'bg-sky-50 text-[#1E4E79] border-sky-200',
        'title'    => 'Koneksi Sistem Eksternal (DCS Maskapai / CEISA 4.0) Putus',
        'impact'   => 'Payload manifes e-AWB dan persetujuan kepabeanan hilang saat terjadi timeout jaringan mitra.',
        'mitigation' => 'Mekanisme 4x <em>Exponential Backoff + Jitter</em> mengisolasi transaksi ke <em>Dead Letter Queue (DLQ)</em> lalu melakukan rekonsiliasi idempoten otomatis saat link kembali normal.',
        'target'   => 'RTO < 5 Detik (Edge)',
        'liveText' => $dlqEventsCount > 0 ? ($dlqEventsCount . ' Log DLQ / Backoff') : 'DLQ & Retry Siap',
        'liveOk'   => true,
        'href'     => 'simulation.php',
        'btnLabel' => 'Uji Backoff & DLQ',
        'btnIcon'  => 'fa-tower-broadcast'
    ],
    [
        'num'      => 4,
        'category' => 'system',
        'catLabel' => 'Sistem & Jaringan',
        'catBadge' => 'bg-sky-50 text-[#1E4E79] border-sky-200',
        'title'    => 'Retry / Klik Ganda Saat Eksekusi Tahap 1–7',
        'impact'   => 'Berat ULD terakumulasi dua kali lipat dan riwayat transaksi di log audit menjadi ganda.',
        'mitigation' => 'Penjaga <code>Idempotency-Key</code> pada <code>api/simulate.php</code> dan <code>api/cargo_input.php</code> mengembalikan cache respons (<code>idempotent_replay</code>) tanpa menulis ulang ke database.',
        'target'   => 'RPO = 0 · Strict Lock',
        'liveText' => $idempCount . ' Guard Tercatat',
        'liveOk'   => true,
        'href'     => 'simulation.php',
        'btnLabel' => 'Uji Anti-Duplikat',
        'btnIcon'  => 'fa-fingerprint'
    ],
    [
        'num'      => 5,
        'category' => 'ai',
        'catLabel' => 'AI & Keamanan Data',
        'catBadge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'title'    => 'Server AI Eksternal (LangGraph / Cloud Gemini) Tidak Terjangkau',
        'impact'   => 'Proses inspeksi keamanan AVSEC Tahap 4 dan validasi beban Loadmaster Tahap 5–6 berpotensi terhenti.',
        'mitigation' => '<strong>Hybrid Auto-Fallback:</strong> PHP secara otomatis mengambil alih dengan aturan deterministik IATA Dangerous Goods + pemeriksaan kepadatan fisik &amp; batas ULD tanpa menunggu server eksternal.',
        'target'   => 'Zero Downtime AI',
        'liveText' => $llmConfigured ? ('Gemini + PHP Aktif') : 'PHP Deterministik Aktif',
        'liveOk'   => $isAiReady,
        'href'     => 'cargo_input.php#live-ai-prescreen-box',
        'btnLabel' => 'Cek Hybrid AI',
        'btnIcon'  => 'fa-robot'
    ],
    [
        'num'      => 6,
        'category' => 'ai',
        'catLabel' => 'AI & Keamanan Data',
        'catBadge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'title'    => 'Anomali Data, Dangerous Goods Tersembunyi & Overload Pesawat',
        'impact'   => 'Ancaman keselamatan penerbangan, selisih biaya angkut, dan ketidakseimbangan Center of Gravity (CoG).',
        'mitigation' => 'Status <code>SUSPECT</code> otomatis mengunci alur dan mengisolasi kargo ke Karantina Zone 3B; Smart Scale 15T mengecek deviasi IATA &plusmn;5% (<em>e-CCA</em>), menolak AKE &gt; 1.588 kg, serta menandai Heavy Cargo &ge; 0,90 m&sup3;.',
        'target'   => 'Lock < 1 Detik · Pre-Load Guard',
        'liveText' => ($suspectCount . ' Karantina · ' . $weightDiscCount . ' e-CCA'),
        'liveOk'   => true,
        'href'     => 'simulation_live.php',
        'btnLabel' => 'Uji Simulasi Live 3D',
        'btnIcon'  => 'fa-shield-halved'
    ],
];

$pageTitle = 'Matriks Risiko — Business Continuity Plan';
$bodyClass = 'bg-batik-canvas text-slate-800';
include __DIR__ . '/includes/header.php';
?>

<style>
    .risk-thin-scroll {
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }
    .risk-thin-scroll::-webkit-scrollbar {
        width: 5px;
        height: 5px;
    }
    .risk-thin-scroll::-webkit-scrollbar-track {
        background: transparent;
    }
    .risk-thin-scroll::-webkit-scrollbar-thumb {
        background-color: #cbd5e1;
        border-radius: 9999px;
    }
    .risk-thin-scroll::-webkit-scrollbar-thumb:hover {
        background-color: #1E4E79;
    }
</style>

<div class="relative w-full overflow-x-hidden min-h-screen bg-batik-canvas">

    <!-- Motif Batik Kawung InJourney Sisi Kiri & Kanan -->
    <div class="absolute inset-y-0 left-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90 transform -scale-x-100 origin-center"
             style="background-image: url('assets/img/injourney/pattern-blue-gradient.svg'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>
    <div class="absolute inset-y-0 right-0 w-48 sm:w-64 lg:w-80 xl:w-96 pointer-events-none select-none z-0 overflow-hidden" aria-hidden="true">
        <div class="w-full h-full opacity-90"
             style="background-image: url('assets/img/injourney/pattern-blue-gradient.svg'); background-repeat: repeat-y; background-position: right top; background-size: 100% auto;">
        </div>
    </div>

    <!-- KONTEN UTAMA DASHBOARD MATRIKS RISIKO -->
    <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 space-y-6">

        <!-- Top Executive Card -->
        <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 backdrop-blur-sm p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="w-2 h-6 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                    <h1 class="text-xl sm:text-2xl lg:text-[26px] font-extrabold text-[#0F2942] tracking-tight">Matriks Risiko &amp; Business Continuity Plan</h1>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase tracking-wider">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        BCP &middot; RPO = 0
                    </span>
                </div>
                <p class="text-xs lg:text-sm text-slate-500 mt-1.5 pl-4">
                    Kontrol mitigasi gangguan sistem, jaringan, MHE, dan integritas data pada operasional <strong class="text-[#0F2942] font-semibold"><?= htmlspecialchars($user['organization']) ?></strong>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="cargo_input.php#bcp-resilience-panel" class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-extrabold text-xs shadow-md shadow-sky-500/20 transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                    <i class="fa-solid fa-wifi text-xs text-[#0F2942]"></i>
                    <span>Uji Mode Web Error</span>
                </a>
                <a href="simulation.php" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-xs border border-gray-200/90 shadow-xs transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                    <i class="fa-solid fa-microchip text-xs text-[#1E4E79]"></i>
                    <span>Lab Exception 7-Tahap</span>
                </a>
                <a href="simulation_live.php" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] font-bold text-xs border border-gray-200/90 shadow-xs transition-all flex items-center gap-1.5 transform hover:-translate-y-0.5">
                    <i class="fa-solid fa-gamepad text-xs text-[#1E4E79]"></i>
                    <span>Simulasi Live 3D</span>
                </a>
                <button type="button" onclick="window.location.reload()" class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-sky-50 text-slate-600 hover:text-[#1E4E79] border border-gray-200/90 text-xs shadow-xs transition-colors cursor-pointer" title="Muat Ulang Status Risiko">
                    <i class="fa-solid fa-arrows-rotate"></i>
                </button>
            </div>
        </div>

        <!-- KPI Resilience Summary Grid (4 Uniform Cards) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">

            <!-- KPI 1: Idempotency & Offline Buffer -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-[#A1D0F7]/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Penjaga Anti-Duplikat</span>
                        <h3 class="text-3xl font-black text-[#0F2942] mt-1.5 font-mono tabular-nums"><?= $idempCount ?></h3>
                        <p id="rm-offline-sub" class="text-[11px] text-slate-500 mt-1 font-medium">Antrean Offline Browser: 0</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-sky-50 text-[#1E4E79] border border-sky-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-fingerprint"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px]">
                    <span class="text-slate-500 font-mono">Idempotency-Key</span>
                    <span class="px-2 py-0.5 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold">RPO = 0</span>
                </div>
            </div>

            <!-- KPI 2: Isolasi Keamanan & Deviasi Berat -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-rose-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Isolasi Karantina &amp; e-CCA</span>
                        <div class="flex items-baseline gap-2 mt-1.5">
                            <h3 class="text-3xl font-black text-rose-600 font-mono tabular-nums"><?= $suspectCount ?></h3>
                            <span class="text-xs font-bold text-amber-700 font-mono">/ <?= $weightDiscCount ?> e-CCA</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1 font-medium">Suspect 3B &amp; Deviasi Berat</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-shield-virus"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px]">
                    <span class="text-slate-500 font-mono">Zona Karantina 3B</span>
                    <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-bold">IATA &plusmn;5%</span>
                </div>
            </div>

            <!-- KPI 3: Insiden WCS & DLQ Jaringan -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-amber-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">WCS Reject &amp; DLQ Recovery</span>
                        <h3 class="text-3xl font-black text-amber-600 mt-1.5 font-mono tabular-nums"><?= $wcsNoReadCount + $dlqEventsCount ?></h3>
                        <p class="text-[11px] text-slate-500 mt-1 font-medium"><?= $wcsNoReadCount ?> No-Read &bull; <?= $dlqEventsCount ?> Backoff DLQ</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-tower-broadcast"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px]">
                    <span class="text-slate-500 font-mono">Spur 01 &amp; DLQ</span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-bold">Auto-Retry</span>
                </div>
            </div>

            <!-- KPI 4: Hybrid AI Engine -->
            <div class="bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 rounded-2xl border border-[#A1D0F7]/65 shadow-sm hover:shadow-lg hover:border-indigo-400/60 transition-all flex flex-col justify-between h-full">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-500 font-bold uppercase tracking-wider block">Kesiapan Hybrid AI</span>
                        <h3 class="text-lg font-black text-indigo-700 mt-2 leading-tight truncate"><?= $llmConfigured ? 'Gemini + PHP Ready' : 'PHP Fallback Ready' ?></h3>
                        <p class="text-[11px] text-slate-500 mt-1 font-medium truncate"><?= $aiAuditTotal ?> Audit AI &bull; <?= htmlspecialchars($aiModelName) ?></p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fa-solid fa-robot"></i>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[10.5px]">
                    <span class="text-slate-500 font-mono truncate"><?= htmlspecialchars($agentHealth['mode'] ?? 'hybrid') ?></span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold flex-shrink-0">Zero Downtime</span>
                </div>
            </div>

        </div>

        <!-- Category Filter Strip -->
        <div class="bg-white p-2.5 rounded-2xl border border-gray-200/85 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5" id="riskCategoryTabs">
                <button type="button" onclick="filterRiskMatrix('all')" id="rtab-all" class="risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-extrabold transition-all flex items-center gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15 cursor-pointer">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Semua Kategori</span>
                </button>
                <button type="button" onclick="filterRiskMatrix('system')" id="rtab-system" class="risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200/90 cursor-pointer">
                    <i class="fa-solid fa-server"></i>
                    <span>Sistem &amp; Jaringan</span>
                </button>
                <button type="button" onclick="filterRiskMatrix('hardware')" id="rtab-hardware" class="risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-amber-50 hover:text-amber-800 border border-gray-200/90 cursor-pointer">
                    <i class="fa-solid fa-gears"></i>
                    <span>Hardware &amp; MHE</span>
                </button>
                <button type="button" onclick="filterRiskMatrix('ai')" id="rtab-ai" class="risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 border border-gray-200/90 cursor-pointer">
                    <i class="fa-solid fa-shield-halved"></i>
                    <span>AI &amp; Keamanan Data</span>
                </button>
            </div>
            <span id="riskFilterSummary" class="text-[11px] text-slate-500 font-semibold px-2.5 flex items-center gap-1.5 self-start lg:self-auto">
                <span class="w-1.5 h-1.5 rounded-full bg-[#A1D0F7]"></span>
                Menampilkan seluruh kontrol mitigasi BCP
            </span>
        </div>

        <!-- Full Matriks Risiko Table Card -->
        <div class="bg-white rounded-2xl border border-gray-200/85 shadow-sm overflow-hidden">
            <div class="p-5 lg:p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <h2 class="text-base font-extrabold text-[#0F2942] flex items-center gap-2">
                    <i class="fa-solid fa-table-cells-large text-[#1E4E79]"></i>
                    Matriks Mitigasi Risiko Operasional &amp; Kelangsungan Bisnis
                </h2>
                <span class="text-[11px] font-mono font-bold px-3 py-1 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 self-start sm:self-auto">
                    BCP &middot; Zero Data Loss
                </span>
            </div>

            <div class="overflow-x-auto risk-thin-scroll">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 text-slate-600 font-bold border-b border-gray-200 uppercase text-[10.5px] tracking-wider">
                        <tr>
                            <th class="py-3.5 px-4 text-center w-12">#</th>
                            <th class="py-3.5 px-5 min-w-[230px]">Risiko / Gangguan</th>
                            <th class="py-3.5 px-5 min-w-[210px]">Dampak Jika Tidak Dimigasi</th>
                            <th class="py-3.5 px-5 min-w-[290px]">Mekanisme Mitigasi di Sistem</th>
                            <th class="py-3.5 px-4 min-w-[155px]">Target &amp; Status</th>
                            <th class="py-3.5 px-4 text-center min-w-[150px]">Uji Simulasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-[12px] bg-white">
                        <?php foreach ($riskRows as $row): ?>
                            <tr class="risk-matrix-row hover:bg-sky-50/35 transition-colors" data-category="<?= htmlspecialchars($row['category']) ?>">
                                <td class="py-4 px-4 text-center font-mono font-black text-[#1E4E79] align-top">
                                    <?= (int)$row['num'] ?>
                                </td>
                                <td class="py-4 px-5 align-top space-y-1.5">
                                    <div class="font-extrabold text-[#0F2942] leading-snug">
                                        <?= htmlspecialchars($row['title']) ?>
                                    </div>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold border <?= $row['catBadge'] ?>">
                                        <?= htmlspecialchars($row['catLabel']) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-5 text-slate-600 leading-relaxed align-top">
                                    <?= htmlspecialchars($row['impact']) ?>
                                </td>
                                <td class="py-4 px-5 text-slate-700 leading-relaxed align-top">
                                    <?= $row['mitigation'] ?>
                                </td>
                                <td class="py-4 px-4 align-top space-y-1.5">
                                    <span class="inline-block px-2.5 py-0.5 rounded-full bg-slate-100 text-[#0F2942] border border-gray-200 font-mono text-[10.5px] font-bold whitespace-nowrap">
                                        <?= htmlspecialchars($row['target']) ?>
                                    </span>
                                    <div class="text-[10.5px] font-mono font-semibold text-emerald-700 flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <span><?= htmlspecialchars($row['liveText']) ?></span>
                                    </div>
                                </td>
                                <td class="py-4 px-4 text-center align-top">
                                    <a href="<?= htmlspecialchars($row['href']) ?>" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-sky-50 hover:bg-[#1E4E79] text-[#1E4E79] hover:text-white border border-sky-200 hover:border-[#1E4E79] text-[11px] font-bold transition-all shadow-xs whitespace-nowrap">
                                        <i class="fa-solid <?= htmlspecialchars($row['btnIcon']) ?> text-[10px]"></i>
                                        <span><?= htmlspecialchars($row['btnLabel']) ?></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bottom Live Telemetry: Log Exception DB + Browser Offline Buffer & Hybrid AI -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">

            <!-- Left (7 cols): Recent Exception / BCP / Quarantine Audit Logs -->
            <div class="lg:col-span-7 bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col gap-4 h-full">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100">
                    <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                        <i class="fa-solid fa-clipboard-check text-[#1E4E79]"></i>
                        Audit Log Mitigasi &amp; Exception Terkini
                    </h3>
                    <a href="database_viewer.php?table=scan_logs" class="text-xs font-bold text-[#1E4E79] hover:text-[#A1D0F7] inline-flex items-center gap-1">
                        <span>Buka Scan Logs</span>
                        <i class="fa-solid fa-chevron-right text-[10px]"></i>
                    </a>
                </div>

                <?php if (empty($auditLogs)): ?>
                    <div class="flex-1 flex flex-col items-center justify-center py-8 text-center text-slate-500">
                        <div class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-2.5 text-lg">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                        <p class="font-bold text-slate-600 text-xs">Belum ada log exception atau transaksi BCP terekam</p>
                        <p class="text-[11px] text-slate-400 mt-1 mb-3">Jalankan uji Web Error 503 di Input Kargo atau Lab Exception di Simulasi 7-Tahap.</p>
                        <div class="flex flex-wrap items-center justify-center gap-2">
                            <a href="cargo_input.php#bcp-resilience-panel" class="px-3 py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-[#1E4E79] border border-sky-200 text-[11px] font-bold transition-all">Uji Web Error 503</a>
                            <a href="simulation.php" class="px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-gray-200 text-[11px] font-bold transition-all">Buka Simulasi 7-Tahap</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto risk-thin-scroll rounded-xl border border-gray-100">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 text-slate-500 font-bold uppercase text-[10px] border-b border-gray-200">
                                <tr>
                                    <th class="py-2.5 px-3">Waktu</th>
                                    <th class="py-2.5 px-3">AWB / Kargo</th>
                                    <th class="py-2.5 px-3">Aksi Mitigasi</th>
                                    <th class="py-2.5 px-3 text-right">HTTP</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 font-mono text-[11px]">
                                <?php foreach ($auditLogs as $log): ?>
                                    <?php $http = (int)$log['http_status']; ?>
                                    <tr class="hover:bg-sky-50/30">
                                        <td class="py-2.5 px-3 text-slate-500 whitespace-nowrap"><?= htmlspecialchars($log['timestamp']) ?></td>
                                        <td class="py-2.5 px-3 font-bold text-[#0F2942] whitespace-nowrap"><?= htmlspecialchars($log['awb_number'] ?: $log['cargo_id']) ?></td>
                                        <td class="py-2.5 px-3 font-sans text-slate-700"><?= htmlspecialchars($log['action']) ?></td>
                                        <td class="py-2.5 px-3 text-right">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $http >= 400 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' ?>">
                                                <?= $http ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right (5 cols): Browser Edge Buffer Live Monitor & Hybrid AI Info -->
            <div class="lg:col-span-5 bg-gradient-to-br from-white via-[#F7F7ED]/75 to-[#BAE9F4]/25 p-5 lg:p-6 rounded-2xl border border-[#A1D0F7]/65 shadow-sm flex flex-col justify-between gap-4 h-full">
                <div class="space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-sm font-extrabold text-[#0F2942] flex items-center gap-2">
                            <i class="fa-solid fa-hard-drive text-[#1E4E79]"></i>
                            Monitor Edge Buffer &amp; Hybrid AI
                        </h3>
                        <span id="rm-web-mode-badge" class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                            Web Normal (Online)
                        </span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-gray-200/80 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-[#0F2942]">Antrean Offline Browser</span>
                            <span id="rm-offline-count-pill" class="px-2 py-0.5 rounded-full bg-white border border-gray-200 font-mono text-[10.5px] font-bold text-[#1E4E79]">0 Pending</span>
                        </div>
                        <p id="rm-offline-detail" class="text-[11px] text-slate-500">Tidak ada input kargo tertunda di penyimpanan lokal browser.</p>
                    </div>

                    <div class="p-3.5 rounded-xl bg-indigo-50/50 border border-indigo-200/80 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-[#0F2942]">Engine AI Operasional</span>
                            <span class="px-2 py-0.5 rounded-full bg-white border border-indigo-200 font-mono text-[10px] font-bold text-indigo-700"><?= $llmConfigured ? 'LLM + Fallback' : 'Fallback Lokal' ?></span>
                        </div>
                        <p class="text-[11px] text-slate-600"><?= htmlspecialchars($aiModeLabel) ?></p>
                    </div>
                </div>

                <a href="cargo_input.php#bcp-resilience-panel" class="block text-center py-2.5 px-3 rounded-xl bg-gradient-to-br from-white via-[#F7F7ED]/70 to-[#FFDCA9]/25 hover:bg-sky-50 text-[#1E4E79] hover:text-[#0F2942] text-xs font-bold border border-gray-200 hover:border-sky-300 transition-all shadow-xs">
                    <i class="fa-solid fa-sliders mr-1"></i> Kelola Antrean Offline &amp; Konfigurasi AI
                </a>
            </div>

        </div>

    </div>
</div>

<script>
    function filterRiskMatrix(cat) {
        const rows = document.querySelectorAll('.risk-matrix-row');
        let shown = 0;
        rows.forEach(r => {
            const match = (cat === 'all') || (r.dataset.category === cat);
            r.classList.toggle('hidden', !match);
            if (match) shown++;
        });

        ['all', 'system', 'hardware', 'ai'].forEach(key => {
            const btn = document.getElementById('rtab-' + key);
            if (!btn) return;
            if (key === cat) {
                btn.className = 'risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-extrabold transition-all flex items-center gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15 cursor-pointer';
            } else {
                btn.className = 'risk-tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200/90 cursor-pointer';
            }
        });

        const labels = {
            all: 'Menampilkan seluruh kontrol mitigasi BCP',
            system: 'Filter: Sistem & Jaringan (' + shown + ' skenario)',
            hardware: 'Filter: Hardware & MHE (' + shown + ' skenario)',
            ai: 'Filter: AI & Keamanan Data (' + shown + ' skenario)'
        };
        const sumEl = document.getElementById('riskFilterSummary');
        if (sumEl) {
            sumEl.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-[#A1D0F7]"></span>${labels[cat] || labels.all}`;
        }
    }

    function syncRiskBrowserState() {
        let queue = [];
        let webErr = false;
        try {
            const raw = localStorage.getItem('aircargo_bcp_offline_queue');
            const parsed = raw ? JSON.parse(raw) : [];
            if (Array.isArray(parsed)) queue = parsed;
            webErr = localStorage.getItem('aircargo_bcp_web_error') === '1';
        } catch (e) {}

        const cnt = queue.length;
        const subEl = document.getElementById('rm-offline-sub');
        const pillEl = document.getElementById('rm-offline-count-pill');
        const detEl = document.getElementById('rm-offline-detail');
        const modeEl = document.getElementById('rm-web-mode-badge');

        if (subEl) subEl.textContent = `Antrean Offline Browser: ${cnt}`;
        if (pillEl) pillEl.textContent = `${cnt} Pending`;
        if (detEl) {
            detEl.textContent = cnt > 0
                ? `${cnt} transaksi menunggu sinkronisasi ke database via Input Kargo.`
                : 'Tidak ada input kargo tertunda di penyimpanan lokal browser.';
        }
        if (modeEl) {
            if (webErr) {
                modeEl.className = 'px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold';
                modeEl.textContent = 'Simulasi Error (HTTP 503)';
            } else {
                modeEl.className = 'px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold';
                modeEl.textContent = 'Web Normal (Online)';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', syncRiskBrowserState);
    window.addEventListener('storage', syncRiskBrowserState);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
