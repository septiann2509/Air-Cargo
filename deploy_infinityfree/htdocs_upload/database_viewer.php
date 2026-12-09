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
    <div class="relative z-10 max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-5 sm:space-y-8">
    
    <!-- Top Header (InJourney White Card) -->
    <div class="bg-gradient-to-r from-white via-[#F7F7ED]/85 to-[#BAE9F4]/35 p-4 sm:p-6 rounded-2xl border border-[#A1D0F7]/75 shadow-md shadow-[#1E4E79]/5 flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4">
        <div class="min-w-0">
            <div class="flex items-start sm:items-center gap-2.5">
                <span class="w-2 sm:w-2.5 h-6 flex-shrink-0 mt-0.5 sm:mt-0 rounded-full bg-gradient-to-b from-[#A1D0F7] to-[#1E4E79]"></span>
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-[#0F2942] tracking-tight leading-snug">Database Viewer &amp; Schema Explorer</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] sm:text-[11px] font-bold bg-[#1E4E79]/10 text-[#1E4E79] border border-[#1E4E79]/30 uppercase tracking-wider flex-shrink-0">
                        MySQL Relational
                    </span>
                </div>
            </div>
            <p class="text-xs lg:text-sm text-slate-500 mt-1.5 pl-0 sm:pl-5 leading-relaxed">
                Transparansi 11 tabel relasional, audit keputusan AI Agent, slot palka pesawat, &amp; pengguna pada terminal kargo terintegrasi.
            </p>
        </div>

        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full md:w-auto flex-shrink-0">
            <a href="simulation_live" class="px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 text-[11px] sm:text-xs font-extrabold shadow-md shadow-sky-500/20 transition-all flex items-center justify-center">
                <i class="fa-solid fa-gamepad mr-1.5 text-[#0F2942]"></i>
                <span>Simulasi Live</span>
            </a>
            <a href="cargo_input" class="px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-[#1E4E79] text-[11px] sm:text-xs font-bold border border-gray-300 shadow-sm transition-all flex items-center justify-center">
                <i class="fa-solid fa-plus mr-1.5 text-[#1E4E79]"></i>
                <span>Input Kargo</span>
            </a>
            <button onclick="confirmResetData()" class="px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-rose-600 text-[11px] sm:text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center justify-center cursor-pointer">
                <i class="fa-solid fa-rotate-left mr-1.5 text-rose-500"></i>
                <span>Reset Demo</span>
            </button>
            <button onclick="loadTableData()" class="px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] border border-gray-300 text-[11px] sm:text-xs font-bold shadow-sm transition-colors flex items-center justify-center gap-1.5 cursor-pointer" title="Muat Ulang Tabel">
                <i class="fa-solid fa-arrows-rotate"></i>
                <span class="sm:hidden">Muat Ulang</span>
            </button>
        </div>
    </div>

    <!-- 11-Table Navigation Tabs (InJourney Clean Pills) -->
    <div class="flex flex-wrap gap-1.5 sm:gap-2 pb-1">
        <?php foreach ($allowedTables as $tblKey => $tblMeta): ?>
            <?php $isActive = ($activeTable === $tblKey); ?>
            <a href="database_viewer?table=<?= urlencode($tblKey) ?>" class="px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold border transition-all flex items-center space-x-1.5 sm:space-x-2 <?= $isActive ? 'bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border-white/80 shadow-md shadow-sky-500/20' : 'bg-white text-slate-600 border-gray-200/90 hover:bg-slate-50 hover:text-[#1E4E79] shadow-sm' ?>">
                <i class="fa-solid <?= $tblMeta['icon'] ?> text-xs <?= $isActive ? 'text-[#0F2942]' : 'text-slate-400' ?>"></i>
                <span><?= $tblMeta['name'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Search & Action Bar (InJourney White Card) -->
    <div class="bg-white p-3.5 sm:p-5 rounded-2xl border border-gray-200/90 shadow-sm flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 sm:gap-4">
        <div class="relative w-full sm:w-80">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400 text-xs">
                <i class="fa-solid fa-magnifying-glass"></i>
            </span>
            <input type="text" id="tableSearchInput" onkeyup="handleSearch(event)" placeholder="Cari dalam tabel `<?= htmlspecialchars($activeTable) ?>`..." class="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-gray-200 rounded-xl text-xs text-[#0F2942] placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#A1D0F7] focus:border-[#A1D0F7] font-medium shadow-inner">
        </div>
        <div class="flex items-center gap-2 text-xs w-full sm:w-auto justify-between sm:justify-end flex-wrap">
            <button type="button" id="bulkDeleteBtn" onclick="deleteSelectedRows()" class="hidden px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white border border-rose-700 shadow-sm transition-all flex items-center gap-1.5 text-xs font-bold cursor-pointer">
                <i class="fa-solid fa-trash-can"></i>
                <span id="bulkDeleteLabel">Hapus Terpilih (0)</span>
            </button>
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
        <div class="md:hidden flex flex-wrap items-center justify-between gap-2 px-3.5 py-2 bg-sky-50/80 border-b border-sky-100 text-[11px] font-semibold text-[#1E4E79]">
            <span class="flex items-center gap-1.5"><i class="fa-solid fa-arrows-left-right text-sky-600 shrink-0"></i> Geser tabel ke samping untuk semua kolom</span>
            <span class="text-[10px] text-slate-500 font-normal whitespace-nowrap">Ketuk sel JSON</span>
        </div>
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
<div id="cellModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-2.5 sm:p-4">
    <div class="bg-white w-full max-w-2xl rounded-2xl border border-gray-200 p-4 sm:p-6 shadow-2xl relative flex flex-col max-h-[88vh] sm:max-h-[85vh]">
        <button onclick="closeCellModal()" class="absolute top-3.5 right-3.5 sm:top-4 sm:right-4 text-slate-400 hover:text-[#0F2942] text-lg w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center transition-colors">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <h3 id="cellModalTitle" class="text-sm font-bold text-[#0F2942] mb-1 pr-8 flex items-center">
            <i class="fa-solid fa-code text-[#1E4E79] mr-2 flex-shrink-0"></i>
            <span class="truncate">Detail Konten Kolom</span>
        </h3>
        <p class="text-[11px] text-slate-500 mb-2">Representasi terformat dari data JSON yang tersimpan di kolom database.</p>
        
        <div class="flex-grow overflow-auto bg-[#0F2942] border border-slate-700/80 rounded-xl text-xs font-mono p-3 sm:p-4 my-2 text-emerald-300 shadow-inner">
            <pre id="cellModalContent" class="leading-relaxed text-[10.5px] sm:text-[11px] whitespace-pre-wrap break-words"></pre>
        </div>
        
        <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-gray-100 mt-2">
            <button onclick="copyModalJson()" class="flex-1 sm:flex-initial justify-center px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold border border-gray-200 transition-colors flex items-center">
                <i class="fa-solid fa-copy mr-1.5 text-[#1E4E79]"></i> Salin JSON
            </button>
            <button onclick="closeCellModal()" class="flex-1 sm:flex-initial px-4 py-2 rounded-xl bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] text-xs font-bold shadow-md shadow-sky-500/20 transition-all">
                Tutup
            </button>
        </div>
    </div>
</div>

<script>
    let currentTable = <?= json_encode((string)$activeTable, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    let loadedRows = [];
    let protectedRowIds = new Set();
    let selectedRowIds = new Set();
    let dbLiveSyncEnabled = true;
    let dbLiveSyncTimer = null;
    let dbBroadcastChannel = null;

    function escapeHtmlAttr(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadTableData();
        dbLiveSyncTimer = setInterval(() => {
            if (dbLiveSyncEnabled) {
                const q = document.getElementById('tableSearchInput')?.value || '';
                loadTableData(q, true);
            }
        }, 3000);

        try {
            dbBroadcastChannel = new BroadcastChannel('aircargo_live_sim');
            dbBroadcastChannel.onmessage = (evt) => {
                if (dbLiveSyncEnabled && ['DB_STAGE_UPDATED', 'NEW_CARGO', 'DB_ROWS_DELETED'].includes(evt?.data?.type)) {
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
        if (silent && typeof Swal !== 'undefined' && Swal.isVisible()) {
            return;
        }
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
                    loadedRows = Array.isArray(res.rows) ? res.rows : [];
                    protectedRowIds = new Set((res.protected_ids || []).map(v => String(v)));
                    const activeIdSet = new Set(loadedRows.map(r => String(r.id ?? '')));
                    selectedRowIds = new Set([...selectedRowIds].filter(id => activeIdSet.has(id) && !protectedRowIds.has(id)));
                    renderTableHTML(res.columns, loadedRows);
                    updateBulkDeleteButtonState();
                    const nowStr = new Date().toTimeString().split(' ')[0];
                    document.getElementById('rowCountLabel').textContent = `Total: ${res.total_rows} baris · Sync ${nowStr}`;
                } else {
                    wrapper.innerHTML = `<div class="p-8 text-center text-rose-500 text-xs font-bold">${escapeHtmlAttr(res.message)}</div>`;
                }
            })
            .catch(err => {
                if (!silent) {
                    wrapper.innerHTML = `<div class="p-8 text-center text-rose-500 text-xs font-bold">Gagal mengambil data: ${escapeHtmlAttr(err)}</div>`;
                }
            });
    }

    function updateBulkDeleteButtonState() {
        const bulkBtn = document.getElementById('bulkDeleteBtn');
        const bulkLbl = document.getElementById('bulkDeleteLabel');
        const cnt = selectedRowIds.size;
        if (bulkBtn) {
            bulkBtn.classList.toggle('hidden', cnt === 0);
        }
        if (bulkLbl) {
            bulkLbl.textContent = `Hapus Terpilih (${cnt})`;
        }
        const selAllCb = document.getElementById('selectAllRowsCb');
        if (selAllCb) {
            const selectableRows = loadedRows.filter(r => r.id != null && !protectedRowIds.has(String(r.id)));
            selAllCb.checked = selectableRows.length > 0 && selectableRows.every(r => selectedRowIds.has(String(r.id)));
        }
    }

    function toggleSelectAllRows(masterCb) {
        const checked = !!masterCb.checked;
        loadedRows.forEach(r => {
            if (r.id == null) return;
            const sid = String(r.id);
            if (protectedRowIds.has(sid)) return;
            if (checked) selectedRowIds.add(sid);
            else selectedRowIds.delete(sid);
        });
        document.querySelectorAll('.db-row-cb').forEach(cb => {
            if (!cb.disabled) cb.checked = checked;
        });
        updateBulkDeleteButtonState();
    }

    function toggleRowSelection(checkboxEl) {
        const sid = String(checkboxEl.getAttribute('data-row-id') || '');
        if (!sid || protectedRowIds.has(sid)) return;
        if (checkboxEl.checked) selectedRowIds.add(sid);
        else selectedRowIds.delete(sid);
        updateBulkDeleteButtonState();
    }

    function deleteSelectedRows() {
        const ids = Array.from(selectedRowIds);
        if (!ids.length) return;
        confirmDeleteRows(ids);
    }

    function confirmDeleteSingleRow(btnEl) {
        const sid = String(btnEl.getAttribute('data-row-id') || '');
        if (!sid) return;
        confirmDeleteRows([sid]);
    }

    function confirmDeleteRows(ids) {
        if (!Array.isArray(ids) || !ids.length) return;
        const count = ids.length;
        const sampleRows = loadedRows.filter(r => ids.includes(String(r.id ?? '')));
        const sampleText = sampleRows.slice(0, 3).map(r => {
            const label = r.awb_number || r.truck_plate || r.uld_code || r.flight_number || r.username || r.action || r.id;
            return `<span class="inline-block px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10.5px] font-bold text-[#0F2942]">${escapeHtmlAttr(label)}</span>`;
        }).join(' ');
        const extraMore = count > 3 ? ` <span class="text-slate-500 text-[10.5px]">+${count - 3} lainnya</span>` : '';

        let hintText = 'Baris terpilih pada tabel ini akan dihapus dari database live.';
        let extraCheckboxHtml = '';
        if (currentTable === 'cargo_shipments') {
            hintText = 'Penghapusan kargo bersifat berantai: log AVSEC, timbangan, audit AI, scan logs, dan slot palka pesawat (jika ada) ikut dibersihkan, serta kapasitas ULD dihitung ulang.';
            extraCheckboxHtml = `
                <label class="mt-2.5 flex items-start gap-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 cursor-pointer">
                    <input type="checkbox" id="swal-delete-truck-cb" checked class="mt-0.5 rounded border-amber-400 text-rose-600 focus:ring-rose-500">
                    <span><strong>Sekalian hapus data truk pengangkut (<code>truck_arrivals</code>)</strong> bila truk tersebut tidak membawa kargo lain.</span>
                </label>
            `;
        } else if (currentTable === 'aircraft_hold_slots') {
            hintText = 'Menghapus slot palka pesawat akan mengosongkan posisi ULD pada pesawat Boeing 777F di Simulasi Live dan mengembalikan status kargo terkait ke Tahap 6 (ALLOCATED).';
        } else if (currentTable === 'security_checks' || currentTable === 'weight_records') {
            hintText = 'Menghapus catatan pemeriksaan/penimbangan akan menyinkronkan ulang status kargo terkait bila masih berada pada tahap pemeriksaan tsb.';
        } else if (currentTable === 'uld_containers' || currentTable === 'flight_manifests') {
            hintText = 'Baris yang masih memiliki kargo atau slot pesawat aktif tidak dapat dihapus demi mencegah error pada Tahap 6 & Input Kargo.';
        } else if (currentTable === 'truck_arrivals') {
            hintText = 'Jika truk ini masih terhubung dengan kargo aktif, sistem akan meminta pilihan apakah kargo terkait ikut dihapus atau hanya dilepas relasinya.';
        }

        Swal.fire({
            title: count === 1 ? 'Hapus 1 Baris Data?' : `Hapus ${count} Baris Data?`,
            width: '520px',
            html: `
                <div class="text-left text-xs space-y-2.5 mt-1">
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-1.5">
                        <div class="font-bold"><i class="fa-solid fa-trash-can mr-1.5 text-rose-600"></i> Tabel: <code>${escapeHtmlAttr(currentTable)}</code></div>
                        <div class="flex flex-wrap gap-1">${sampleText}${extraMore}</div>
                    </div>
                    <p class="text-[11.5px] text-slate-600 leading-relaxed">${hintText}</p>
                    ${extraCheckboxHtml}
                </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#64748b',
            confirmButtonText: count === 1 ? 'Ya, Hapus Data' : `Ya, Hapus (${count}) Data`,
            cancelButtonText: 'Batal',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
            preConfirm: () => ({
                deleteTruck: !!document.getElementById('swal-delete-truck-cb')?.checked
            })
        }).then((swRes) => {
            if (!swRes.isConfirmed) return;
            executeDeleteRowsRequest(ids, { delete_truck: !!swRes.value?.deleteTruck, truck_mode: 'auto' });
        });
    }

    function executeDeleteRowsRequest(ids, opts = {}) {
        Swal.fire({
            title: 'Menghapus Data...',
            text: 'Menjaga konsistensi relasi database & simulasi live...',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); },
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        });

        fetch('api/tables.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete',
                table: currentTable,
                ids: ids,
                delete_truck: !!opts.delete_truck,
                truck_mode: opts.truck_mode || 'auto'
            })
        })
        .then(r => r.json())
        .then(res => {
            if (res.needs_confirmation && currentTable === 'truck_arrivals') {
                Swal.fire({
                    title: 'Truk Terhubung dengan Kargo',
                    html: `<p class="text-xs text-slate-600 leading-relaxed">${escapeHtmlAttr(res.message)}</p>`,
                    icon: 'question',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    denyButtonColor: '#1E4E79',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Hapus Truk & Kargonya',
                    denyButtonText: 'Hapus Truk Saja (Lepas Relasi)',
                    cancelButtonText: 'Batal',
                    background: '#ffffff',
                    color: '#0F2942',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                }).then(choice => {
                    if (choice.isConfirmed) {
                        executeDeleteRowsRequest(ids, { ...opts, truck_mode: 'cascade' });
                    } else if (choice.isDenied) {
                        executeDeleteRowsRequest(ids, { ...opts, truck_mode: 'unlink' });
                    }
                });
                return;
            }

            if (!res.success) {
                Swal.fire({
                    title: 'Tidak Dapat Dihapus',
                    text: res.message || 'Gagal menghapus baris terpilih.',
                    icon: 'warning',
                    confirmButtonColor: '#1E4E79',
                    background: '#ffffff',
                    color: '#0F2942',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                });
                return;
            }

            ids.forEach(id => selectedRowIds.delete(String(id)));
            try {
                if (dbBroadcastChannel) {
                    dbBroadcastChannel.postMessage({
                        type: 'DB_ROWS_DELETED',
                        table: currentTable,
                        ids: ids,
                        affected_cargo_ids: res.affected_cargo_ids || []
                    });
                }
                localStorage.setItem('aircargo_db_updated', String(Date.now()));
            } catch (e) {}

            loadTableData(document.getElementById('tableSearchInput')?.value || '');
            Swal.fire({
                title: 'Berhasil Dihapus',
                text: res.message || 'Data berhasil dihapus dan simulasi disinkronkan.',
                icon: 'success',
                confirmButtonColor: '#1E4E79',
                timer: 2200,
                timerProgressBar: true,
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
        })
        .catch(err => {
            Swal.fire({
                title: 'Error',
                text: 'Gagal memproses penghapusan: ' + err,
                icon: 'error',
                confirmButtonColor: '#e11d48',
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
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
        thead += '<th class="py-3.5 px-3 w-10 text-center"><input type="checkbox" id="selectAllRowsCb" onchange="toggleSelectAllRows(this)" title="Pilih Semua" class="rounded border-gray-300 text-rose-600 focus:ring-rose-500 cursor-pointer"></th>';
        colNames.forEach(col => {
            thead += `<th class="py-3.5 px-4 font-bold text-[#0F2942]">${escapeHtmlAttr(col)}</th>`;
        });
        thead += '<th class="py-3.5 px-4 font-bold text-[#0F2942] text-right">Aksi</th></tr>';

        let tbody = '';
        rows.forEach(row => {
            const rowId = row.id !== undefined && row.id !== null ? String(row.id) : '';
            const isProtected = rowId === '' || protectedRowIds.has(rowId);
            const isChecked = !isProtected && selectedRowIds.has(rowId);
            const safeRowIdAttr = escapeHtmlAttr(rowId);

            tbody += `<tr class="hover:bg-sky-50/30 border-b border-gray-100 transition-colors font-mono text-[11.5px] ${isChecked ? 'bg-rose-50/40' : ''}">`;
            tbody += `<td class="py-3 px-3 text-center">
                <input type="checkbox" class="db-row-cb rounded border-gray-300 text-rose-600 focus:ring-rose-500 ${isProtected ? 'opacity-35 cursor-not-allowed' : 'cursor-pointer'}" data-row-id="${safeRowIdAttr}" onchange="toggleRowSelection(this)" ${isChecked ? 'checked' : ''} ${isProtected ? 'disabled title="Baris ini dilindungi sistem"' : ''}>
            </td>`;

            colNames.forEach(col => {
                let val = row[col];
                if (val === null || val === undefined) {
                    tbody += '<td class="py-3 px-4 text-slate-400 font-sans italic text-[11px]">NULL</td>';
                } else if (typeof val === 'string' && (val.startsWith('{') || val.startsWith('['))) {
                    const preview = val.length > 35 ? (val.substring(0, 35) + '...') : val;
                    tbody += `
                        <td class="py-3 px-4">
                            <button onclick="openJsonModal('${escapeHtmlAttr(col)}', ${JSON.stringify(val).replace(/"/g, '&quot;')})" class="text-[#1E4E79] hover:text-[#A1D0F7] underline font-mono text-[10.5px] font-semibold flex items-center gap-1.5 group">
                                <i class="fa-solid fa-code text-[9px] group-hover:scale-110 transition-transform"></i>
                                <span>${escapeHtmlAttr(preview)}</span>
                            </button>
                        </td>
                    `;
                } else {
                    const rawStr = String(val);
                    let displayVal = escapeHtmlAttr(rawStr);
                    if (rawStr === 'CLEARED' || rawStr === 'LOADED' || rawStr === 'COMPLETED') {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">${escapeHtmlAttr(rawStr)}</span>`;
                    } else if (rawStr === 'SUSPECT' || rawStr === 'RETURNED_TO_TRUCK') {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-300 animate-pulse">${escapeHtmlAttr(rawStr)}</span>`;
                    } else if (['REGISTERED', 'SCHEDULED'].includes(rawStr)) {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200">${escapeHtmlAttr(rawStr)}</span>`;
                    } else if (['ARRIVED', 'SCANNED', 'SECURITY_CHECK', 'WEIGHED', 'ALLOCATED', 'UNLOADING'].includes(rawStr)) {
                        displayVal = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 text-sky-700 border border-sky-200">${escapeHtmlAttr(rawStr)}</span>`;
                    }
                    tbody += `<td class="py-3 px-4 text-slate-700 max-w-xs truncate">${displayVal}</td>`;
                }
            });

            tbody += `
                <td class="py-2.5 px-4 text-right whitespace-nowrap">
                    ${isProtected
                        ? '<span class="inline-flex items-center px-2 py-1 rounded-lg bg-slate-100 text-slate-400 text-[10px] font-sans font-semibold border border-gray-200" title="Akun aktif dilindungi"><i class="fa-solid fa-lock mr-1"></i> Aktif</span>'
                        : `<button type="button" data-row-id="${safeRowIdAttr}" onclick="confirmDeleteSingleRow(this)" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-rose-50 text-rose-600 hover:text-rose-700 border border-rose-200 hover:border-rose-300 text-[10.5px] font-sans font-bold shadow-xs transition-all cursor-pointer" title="Hapus baris ini">
                               <i class="fa-solid fa-trash-can text-[10px]"></i>
                               <span>Hapus</span>
                           </button>`}
                </td>
            `;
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
