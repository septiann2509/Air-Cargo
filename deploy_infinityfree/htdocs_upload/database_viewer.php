<?php
// database_viewer.php
// Penjelajah Database Relasional Kargo Udara (11 Tabel) — InJourney Airports Design System
require_once __DIR__ . '/config/database.php';

$activeTable = $_GET['table'] ?? 'cargo_shipments';
$allowedTables = [
    'cargo_shipments' => ['name' => 'Data Kargo (Shipments)', 'icon' => 'fa-boxes-stacked'],
    'truck_arrivals' => ['name' => 'Kedatangan Truk (TMS)', 'icon' => 'fa-truck'],
    'security_checks' => ['name' => 'Pemeriksaan AVSEC', 'icon' => 'fa-shield-halved'],
    'weight_records' => ['name' => 'Penimbangan Kargo', 'icon' => 'fa-scale-balanced'],
    'uld_containers' => ['name' => 'Kontainer ULD', 'icon' => 'fa-box-open'],
    'flight_manifests' => ['name' => 'Manifes Penerbangan', 'icon' => 'fa-plane'],
    'aircraft_hold_slots' => ['name' => 'Slot Palka Pesawat', 'icon' => 'fa-plane-arrival'],
    'avsec_agent_decisions' => ['name' => 'Audit AI AVSEC', 'icon' => 'fa-robot'],
    'loadmaster_agent_decisions' => ['name' => 'Audit AI Loadmaster', 'icon' => 'fa-microchip'],
    'scan_logs' => ['name' => 'Log Pertukaran Data & JSON', 'icon' => 'fa-code'],
    'users' => ['name' => 'Pengguna & Role', 'icon' => 'fa-users-gear']
];

if (!array_key_exists($activeTable, $allowedTables)) {
    $activeTable = 'cargo_shipments';
}

$pageTitle = 'Database Viewer — 11 Tabel Relasional';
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

    <!-- KONTEN UTAMA DATABASE VIEWER (Tengah) -->
    <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
    
    <!-- Top Header (InJourney White Card) -->
    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2.5">
                <span class="w-2.5 h-6 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <h1 class="text-2xl lg:text-3xl font-extrabold text-[#0F2942] tracking-tight">Database Viewer &amp; Schema Explorer</h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/30 uppercase tracking-wider">
                    MySQL Relational
                </span>
            </div>
            <p class="text-xs lg:text-sm text-slate-500 mt-1 pl-5">
                Transparansi 11 tabel relasional, audit keputusan AI Agent, slot palka pesawat, &amp; pengguna pada terminal kargo terintegrasi.
            </p>
        </div>

        <div class="flex items-center space-x-2.5">
            <a href="simulation_live.php" class="px-3.5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 text-xs font-extrabold shadow-md shadow-sky-500/20 transition-all flex items-center border border-sky-300/40">
                <i class="fa-solid fa-gamepad mr-1.5 text-[#0F2942]"></i>
                <span>Simulasi Live</span>
            </a>
            <a href="cargo_input.php" class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-all flex items-center">
                <i class="fa-solid fa-plus mr-1.5 text-[#1E4E79]"></i>
                <span>Input Kargo</span>
            </a>
            <button onclick="confirmResetData()" class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-rose-600 text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center">
                <i class="fa-solid fa-rotate-left mr-1.5 text-rose-500"></i>
                <span>Reset Demo State</span>
            </button>
            <button onclick="loadTableData()" class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] border border-gray-300 text-xs shadow-sm transition-colors" title="Muat Ulang Tabel">
                <i class="fa-solid fa-arrows-rotate"></i>
            </button>
        </div>
    </div>

    <!-- 11-Table Navigation Tabs (InJourney Clean Pills) -->
    <div class="flex flex-wrap gap-2 pb-1">
        <?php foreach ($allowedTables as $tblKey => $tblMeta): ?>
            <?php $isActive = ($activeTable === $tblKey); ?>
            <a href="database_viewer.php?table=<?= urlencode($tblKey) ?>" class="px-3.5 py-2 rounded-xl text-xs font-bold border transition-all flex items-center space-x-2 <?= $isActive ? 'bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 border-transparent shadow-md shadow-sky-500/20 transform -translate-y-0.5' : 'bg-white text-slate-600 border-gray-200/90 hover:bg-slate-50 hover:text-[#1E4E79] shadow-sm' ?>">
                <i class="fa-solid <?= $tblMeta['icon'] ?> text-xs <?= $isActive ? 'text-white' : 'text-slate-400' ?>"></i>
                <span><?= $tblMeta['name'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Search & Action Bar (InJourney White Card) -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200/90 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-4">
        <div class="relative w-full sm:w-80">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400 text-xs">
                <i class="fa-solid fa-magnifying-glass"></i>
            </span>
            <input type="text" id="tableSearchInput" onkeyup="handleSearch(event)" placeholder="Cari dalam tabel `<?= htmlspecialchars($activeTable) ?>`..." class="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-gray-200 rounded-xl text-xs text-[#0F2942] placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#A1D0F7] focus:border-[#A1D0F7] font-medium shadow-inner">
        </div>
        <div class="flex items-center space-x-2.5 text-xs w-full sm:w-auto justify-between sm:justify-end flex-wrap gap-y-2">
            <button type="button" id="liveSyncToggleBtn" onclick="toggleDbLiveSync()" class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[11px] flex items-center gap-1.5 cursor-pointer hover:bg-emerald-100 transition-colors" title="Klik untuk aktif/nonaktifkan auto-refresh database setiap 3 detik">
                <span id="liveSyncDot" class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                <span id="liveSyncLabel">LIVE SYNC: ON (3s)</span>
            </button>
            <span id="rowCountLabel" class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1.5 rounded-lg border border-gray-200">
                Memuat baris...
            </span>
            <button onclick="exportTableToCSV()" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-emerald-700 border border-gray-300 shadow-sm transition-colors flex items-center text-xs font-bold">
                <i class="fa-solid fa-file-csv mr-1.5 text-emerald-600 text-sm"></i>
                <span>Ekspor CSV</span>
            </button>
        </div>
    </div>

    <!-- Table Container (InJourney Clean White Card) -->
    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden">
        <div class="overflow-x-auto min-h-[340px]" id="tableDataWrapper">
            <div class="p-16 text-center text-slate-400 text-xs">
                <i class="fa-solid fa-spinner fa-spin text-2xl mb-3 text-[#1E4E79]"></i>
                <p class="font-medium text-slate-500">Memuat data tabel dari server MySQL...</p>
            </div>
        </div>
    </div>

</div>
</div>

<!-- Modal Inspect Payload / Cell Detail (InJourney White Popup) -->
<div id="cellModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-2xl rounded-2xl border border-gray-200 p-6 shadow-2xl relative flex flex-col max-h-[85vh]">
        <button onclick="closeCellModal()" class="absolute top-4 right-4 text-slate-400 hover:text-[#0F2942] text-lg w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center transition-colors">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <h3 id="cellModalTitle" class="text-sm font-bold text-[#0F2942] mb-1 flex items-center">
            <i class="fa-solid fa-code text-[#1E4E79] mr-2"></i>
            Detail Konten Kolom
        </h3>
        <p class="text-[11px] text-slate-500 mb-2">Representasi terformat dari data JSON yang tersimpan di kolom database.</p>
        
        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl text-xs font-mono p-4 my-2 text-emerald-300 shadow-inner">
            <pre id="cellModalContent" class="leading-relaxed text-[11px]"></pre>
        </div>
        
        <div class="flex items-center justify-between pt-3 border-t border-gray-100 mt-2">
            <button onclick="copyModalJson()" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold border border-gray-200 transition-colors flex items-center">
                <i class="fa-solid fa-copy mr-1.5 text-[#1E4E79]"></i> Salin JSON
            </button>
            <button onclick="closeCellModal()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] text-xs font-bold shadow-md shadow-sky-500/20 transition-all">
                Tutup
            </button>
        </div>
    </div>
</div>

<script>
    let currentTable = <?= json_encode((string)$activeTable, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    let loadedRows = [];
    let dbLiveSyncEnabled = true;
    let dbLiveSyncTimer = null;

    document.addEventListener('DOMContentLoaded', () => {
        loadTableData();
        dbLiveSyncTimer = setInterval(() => {
            if (dbLiveSyncEnabled) {
                const q = document.getElementById('tableSearchInput')?.value || '';
                loadTableData(q, true);
            }
        }, 3000);

        try {
            const dbCh = new BroadcastChannel('aircargo_live_sim');
            dbCh.onmessage = (evt) => {
                if (dbLiveSyncEnabled && (evt?.data?.type === 'DB_STAGE_UPDATED' || evt?.data?.type === 'NEW_CARGO')) {
                    const q = document.getElementById('tableSearchInput')?.value || '';
                    loadTableData(q, true);
                }
            };
        } catch (e) {}

        window.addEventListener('storage', (evt) => {
            if (dbLiveSyncEnabled && (evt.key === 'aircargo_db_updated' || evt.key === 'aircargo_live_signal')) {
                const q = document.getElementById('tableSearchInput')?.value || '';
                loadTableData(q, true);
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (dbLiveSyncEnabled && !document.hidden) {
                const q = document.getElementById('tableSearchInput')?.value || '';
                loadTableData(q, true);
            }
        });
    });

    function toggleDbLiveSync() {
        dbLiveSyncEnabled = !dbLiveSyncEnabled;
        const btn = document.getElementById('liveSyncToggleBtn');
        const dot = document.getElementById('liveSyncDot');
        const lbl = document.getElementById('liveSyncLabel');
        if (dbLiveSyncEnabled) {
            if (btn) btn.className = 'px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[11px] flex items-center gap-1.5 cursor-pointer hover:bg-emerald-100 transition-colors';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-ping';
            if (lbl) lbl.textContent = 'LIVE SYNC: ON (3s)';
            loadTableData(document.getElementById('tableSearchInput')?.value || '', true);
        } else {
            if (btn) btn.className = 'px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 border border-gray-200 font-bold text-[11px] flex items-center gap-1.5 cursor-pointer hover:bg-slate-200 transition-colors';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-slate-400';
            if (lbl) lbl.textContent = 'LIVE SYNC: PAUSED';
        }
    }

    function handleSearch(e) {
        if (e.key === 'Enter' || e.type === 'keyup') {
            const query = document.getElementById('tableSearchInput').value;
            loadTableData(query);
        }
    }

    function loadTableData(search = '', silent = false) {
        const wrapper = document.getElementById('tableDataWrapper');
        if (!silent) {
            wrapper.innerHTML = `
                <div class="p-16 text-center text-slate-400 text-xs">
                    <i class="fa-solid fa-spinner fa-spin text-2xl mb-3 text-[#1E4E79]"></i>
                    <p class="font-medium text-slate-500">Memuat data tabel dari server MySQL...</p>
                </div>
            `;
        }

        fetch(`api/tables.php?table=${encodeURIComponent(currentTable)}&search=${encodeURIComponent(search)}&_t=${Date.now()}`, { cache: 'no-store' })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    loadedRows = res.rows;
                    renderTableHTML(res.columns, res.rows);
                    const nowStr = new Date().toTimeString().split(' ')[0];
                    document.getElementById('rowCountLabel').textContent = `Total: ${res.total_rows} baris · Sync ${nowStr}`;
                } else {
                    wrapper.innerHTML = `<div class="p-8 text-center text-rose-500 text-xs font-bold">${res.message}</div>`;
                }
            })
            .catch(err => {
                if (!silent) {
                    wrapper.innerHTML = `<div class="p-8 text-center text-rose-500 text-xs font-bold">Gagal mengambil data: ${err}</div>`;
                }
            });
    }

    function renderTableHTML(columns, rows) {
        const wrapper = document.getElementById('tableDataWrapper');
        if (rows.length === 0) {
            wrapper.innerHTML = `
                <div class="p-16 text-center text-slate-400 text-xs">
                    <i class="fa-solid fa-inbox text-3xl mb-3 text-slate-300 block"></i>
                    <p class="font-medium text-slate-500">Tidak ada baris data ditemukan untuk tabel ini.</p>
                </div>
            `;
            return;
        }

        const colNames = columns.map(c => c.Field);
        let thead = '<tr class="bg-slate-50/90 text-slate-500 border-b border-gray-200 text-[10.5px] uppercase font-bold tracking-wider">';
        colNames.forEach(col => {
            thead += `<th class="py-3.5 px-4 font-bold text-[#0F2942]">${col}</th>`;
        });
        thead += '</tr>';

        let tbody = '';
        rows.forEach(row => {
            tbody += '<tr class="hover:bg-sky-50/30 border-b border-gray-100 transition-colors font-mono text-[11.5px]">';
            colNames.forEach(col => {
                let val = row[col];
                if (val === null || val === undefined) {
                    tbody += '<td class="py-3 px-4 text-slate-400 font-sans italic text-[11px]">NULL</td>';
                } else if (typeof val === 'string' && (val.startsWith('{') || val.startsWith('['))) {
                    // JSON value: truncated with modal opener
                    const preview = val.length > 35 ? (val.substring(0, 35) + '...') : val;
                    tbody += `
                        <td class="py-3 px-4">
                            <button onclick="openJsonModal('${col}', ${JSON.stringify(val).replace(/"/g, '&quot;')})" class="text-[#1E4E79] hover:text-[#A1D0F7] underline font-mono text-[10.5px] font-semibold flex items-center gap-1.5 group">
                                <i class="fa-solid fa-code text-[9px] group-hover:scale-110 transition-transform"></i>
                                <span>${preview}</span>
                            </button>
                        </td>
                    `;
                } else {
                    let displayVal = val;
                    if (val === 'CLEARED' || val === 'LOADED' || val === 'COMPLETED') {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">${val}</span>`;
                    } else if (val === 'SUSPECT' || val === 'RETURNED_TO_TRUCK') {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-300 animate-pulse">${val}</span>`;
                    } else if (['REGISTERED', 'SCHEDULED'].includes(val)) {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200">${val}</span>`;
                    } else if (['ARRIVED', 'SCANNED', 'SECURITY_CHECK', 'WEIGHED', 'ALLOCATED', 'UNLOADING'].includes(val)) {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 text-sky-700 border border-sky-200">${val}</span>`;
                    }
                    tbody += `<td class="py-3 px-4 text-slate-700 max-w-xs truncate">${displayVal}</td>`;
                }
            });
            tbody += '</tr>';
        });

        wrapper.innerHTML = `
            <table class="w-full text-left text-xs divide-y divide-gray-100">
                <thead class="bg-slate-50">${thead}</thead>
                <tbody class="divide-y divide-gray-100 bg-white">${tbody}</tbody>
            </table>
        `;
    }

    function openJsonModal(colName, rawJson) {
        document.getElementById('cellModalTitle').innerHTML = `<i class="fa-solid fa-code text-[#1E4E79] mr-2"></i> JSON Payload: ${colName}`;
        try {
            const parsed = JSON.parse(rawJson);
            document.getElementById('cellModalContent').textContent = JSON.stringify(parsed, null, 2);
        } catch (e) {
            document.getElementById('cellModalContent').textContent = rawJson;
        }
        document.getElementById('cellModal').classList.remove('hidden');
    }

    function closeCellModal() {
        document.getElementById('cellModal').classList.add('hidden');
    }

    function copyModalJson() {
        const text = document.getElementById('cellModalContent').textContent;
        navigator.clipboard.writeText(text).then(() => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                title: 'JSON berhasil disalin!',
                icon: 'success',
                showConfirmButton: false,
                timer: 2000,
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
            });
        });
    }

    function exportTableToCSV() {
        if (!loadedRows || loadedRows.length === 0) {
            Swal.fire({
                title: 'Info',
                text: 'Tidak ada data untuk diekspor',
                icon: 'info',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
            return;
        }

        const keys = Object.keys(loadedRows[0]);
        let csvContent = 'data:text/csv;charset=utf-8,';
        csvContent += keys.join(',') + '\r\n';

        loadedRows.forEach(row => {
            let rowArr = keys.map(k => {
                let cell = row[k] === null ? '' : ('' + row[k]).replace(/"/g, '""');
                return `"${cell}"`;
            });
            csvContent += rowArr.join(',') + '\r\n';
        });

        const encodedUri = encodeURI(csvContent);
        const link = document.createElement('a');
        link.setAttribute('href', encodedUri);
        link.setAttribute('download', `${currentTable}_${Date.now()}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
