// assets/js/simulation.js
// Logika Eksekusi Laboratorium Simulasi 7 Tahapan Kargo Udara (InJourney Airports Design System)

let currentCargoData = null;
let currentTmsData = null;
let recentTrucksList = [];
let activeDockTrucks = [];
let hasActiveDockSnapshot = false;
let totalTrucksCount = 0;
let tmsQueueState = {
    page: 1,
    limit: '15',
    status: 'ALL',
    search: '',
    totalAll: 0,
    totalFiltered: 0,
    totalPages: 1,
    statusCounts: {}
};
let tmsSearchTimer = null;
let currentMasterPayload = null;
let currentAgentDecision = null;
let currentLoadmasterDecision = null;
let currentUldsList = [];
let currentStageView = 1;
let currentSystemDashboard = 'all';
let activePayloadTab = 'request';
let currentRequestJson = {};
let currentResponseJson = {};
let simStageInFlight = false;
const activeStageIdempKeys = new Map();

function buildStageActionKeyScope(cargo, stage, decision = 'AUTO') {
    const id = cargo?.id || 'NONE';
    const curStg = cargo?.current_stage ?? '';
    const st = cargo?.status ?? '';
    const wt = cargo?.actual_weight_kg ?? '';
    return `${id}|S${stage}|${String(decision || 'AUTO').toUpperCase()}|cur:${curStg}|st:${st}|wt:${wt}`;
}

function getOrCreateStageIdempKey(cargo, stage, decision = 'AUTO') {
    const scope = buildStageActionKeyScope(cargo, stage, decision);
    if (activeStageIdempKeys.has(scope)) {
        return activeStageIdempKeys.get(scope);
    }
    const cleanDecision = String(decision || 'AUTO').toUpperCase().replace(/[^A-Z0-9_-]/g, '');
    const key = `IDEMP-${cargo?.id || 'NONE'}-S${stage}-${cleanDecision}-${Date.now().toString(36).toUpperCase()}-${Math.random().toString(36).slice(2, 6).toUpperCase()}`;
    activeStageIdempKeys.set(scope, key);
    if (activeStageIdempKeys.size > 40) {
        const firstKey = activeStageIdempKeys.keys().next().value;
        activeStageIdempKeys.delete(firstKey);
    }
    return key;
}

function isInternationalCargoRouteJs(dest = '', flightNum = '', consignee = '') {
    const hay = `${dest || ''} ${flightNum || ''} ${consignee || ''}`.toUpperCase();
    return /\b(SIN|HKG|NRT|HND|ICN|KUL|BKK|DXB|DOH|SYD|PVG|PEK|TPE|MNL|AMS|FRA|LHR|LAX|ORD|SQ-?\d+|CX-?\d+|NH-?\d+|KE-?\d+|MH-?\d+|EK-?\d+|QR-?\d+|TG-?\d+)\b|SINGAPORE|HONG\s*KONG|TOKYO|NARITA|SEOUL|INCHEON|KUALA\s*LUMPUR|DUBAI|DOHA|BANGKOK|SYDNEY|SHANGHAI/i.test(hay);
}

function getRejectionStageLabel(stage) {
    const st = parseInt(stage || 4, 10);
    if (st >= 6) return 'Tahap 6 (Build-Up ULD & Weight Balance)';
    if (st === 5) return 'Tahap 5 (Penimbangan Smart Scale)';
    return 'Tahap 4 (Pemeriksaan AVSEC X-Ray)';
}

function getCargoRejectionInfo(c) {
    const meta = (currentMasterPayload && currentMasterPayload.system_metadata) ? currentMasterPayload.system_metadata : {};
    const stage = parseInt((c && (c.rejected_at_stage || c.current_stage)) || meta.rejected_at_stage || 4, 10);
    const reason = (c && c.rejection_reason) || meta.rejection_reason || (stage >= 5
        ? 'Muatan melebihi kapasitas aman ULD / tidak layak muat pesawat'
        : (c && c.avsec_notes ? c.avsec_notes : 'Ditolak saat pemeriksaan keamanan AVSEC'));
    const receipt = (c && c.rejection_receipt_no) || meta.rejection_receipt_no || '';
    return { stage, stageLabel: getRejectionStageLabel(stage), reason, receipt };
}

function buildReturnedCompletionBannerHtml(c, viewStage) {
    const rej = getCargoRejectionInfo(c);
    const truckLabel = escapeHtml((c && c.truck_plate) ? c.truck_plate : 'Truk Pengangkut');
    const isExactStage = (parseInt(viewStage || rej.stage, 10) === rej.stage);
    const headerTxt = isExactStage
        ? `Kargo Ditolak di ${escapeHtml(rej.stageLabel)} &amp; Dikembalikan ke Truk (${truckLabel})`
        : `Alur Kargo Berhenti di ${escapeHtml(rej.stageLabel)} &mdash; Sudah Dikembalikan ke Truk (${truckLabel})`;
    return `
        <div class="w-full mb-2 p-3.5 rounded-xl bg-orange-50 border border-orange-300 text-orange-950 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 shadow-sm">
            <div class="space-y-1">
                <div class="font-extrabold flex items-center gap-1.5 text-orange-950">
                    <i class="fa-solid fa-truck-arrow-right text-orange-700"></i>
                    <span>${headerTxt}</span>
                </div>
                <p class="text-[11px] text-orange-900/90 leading-relaxed">
                    <strong>Alasan:</strong> ${escapeHtml(rej.reason)}
                    ${rej.receipt ? ` &bull; <span class="font-mono font-bold">BA Retur: ${escapeHtml(rej.receipt)}</span>` : ''}
                    &mdash; <em>Kargo berhenti sampai di tahap ini dan dinyatakan selesai (tidak dilanjutkan ke tahap berikutnya).</em>
                </p>
            </div>
            <span class="text-[10px] bg-orange-600 text-white px-2.5 py-1 rounded-lg font-mono font-bold flex-shrink-0 self-start sm:self-center">STOPPED &middot; RETUR SELESAI</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="openReturnedCargoLiveReplay(true)" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-orange-600 to-rose-600 hover:from-orange-500 hover:to-rose-500 text-white font-extrabold text-xs shadow-md shadow-rose-900/20 transition-all flex items-center gap-2 cursor-pointer" title="Khusus kargo yang gagal/ditolak: tonton simulasi 3D hingga titik penolakan Tahap ${rej.stage} dan mobilisasi kembali ke truk">
                <i class="fa-solid fa-film text-amber-200"></i>
                <span>Lihat Simulasi Live Retur (Tahap ${rej.stage})</span>
            </button>
            <button type="button" onclick="switchToNextPendingTruck()" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-extrabold text-xs shadow-md shadow-sky-500/20 transition-all flex items-center gap-2 cursor-pointer">
                <i class="fa-solid fa-forward"></i>
                <span>Lanjut Verifikasi Truk Berikutnya</span>
            </button>
            ${!isExactStage ? `
                <button type="button" onclick="selectStageView(${rej.stage})" class="px-4 py-2.5 rounded-xl bg-white hover:bg-orange-50 text-orange-900 font-bold text-xs border border-orange-300 shadow-sm transition-all flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-ban text-orange-600"></i>
                    <span>Lihat Titik Penolakan (Tahap ${rej.stage})</span>
                </button>
            ` : ''}
        </div>
    `;
}

async function switchToNextPendingTruck() {
    try {
        const resp = await fetch('api/cargo.php?action=list&_t=' + Date.now(), { cache: 'no-store' });
        const res = await resp.json();
        if (!res || !res.success || !Array.isArray(res.data)) {
            throw new Error('Gagal memuat daftar kargo');
        }
        const curId = currentCargoData ? currentCargoData.id : '';
        const pending = res.data.filter(r => r.id !== curId && r.status !== 'LOADED' && r.status !== 'RETURNED_TO_TRUCK');
        refreshCargoDropdownOptions(res.data, pending.length ? pending[0].id : curId);
        if (!pending.length) {
            Swal.fire({
                title: 'Semua Truk Saat Ini Sudah Selesai',
                text: 'Tidak ada truk lain yang masih dalam antrean verifikasi. Anda dapat menambahkan data kargo/truk baru di halaman Input Kargo.',
                icon: 'info',
                showCancelButton: true,
                confirmButtonText: 'Input Truk / Kargo Baru',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#1E4E79',
                cancelButtonColor: '#64748b',
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(sw => {
                if (sw.isConfirmed) window.location.href = 'cargo_input';
            });
            return;
        }
        // Prioritaskan truk yang belum selesai mulai tahap awal / terdaftar / aktif
        pending.sort((a, b) => {
            const aStage = parseInt(a.current_stage || 1, 10);
            const bStage = parseInt(b.current_stage || 1, 10);
            return aStage - bStage;
        });
        const nextCargo = pending[0];
        const nextStage = parseInt(nextCargo.current_stage || 1, 10);
        const targetDash = currentSystemDashboard === 'all'
            ? 'all'
            : (nextStage <= 1 ? 'tms' : (nextStage <= 3 ? 'cms' : (nextStage === 4 ? 'avsec' : (nextStage <= 6 ? 'load_balance' : 'flight_dispatch'))));
        try {
            const u = new URL(window.location.href);
            u.searchParams.set('cargo_id', nextCargo.id);
            window.history.replaceState({}, '', u.toString());
        } catch (e) {}
        await initSimulation(nextCargo.id, nextStage, targetDash);
    } catch (err) {
        Swal.fire({
            title: 'Gagal Memuat Truk Berikutnya',
            text: String(err && err.message ? err.message : err),
            icon: 'error',
            confirmButtonColor: '#1E4E79'
        });
    }
}

function triggerStage5Or6Return(explicitStage = null) {
    if (!currentCargoData) return;
    const curSt = parseInt(currentCargoData.current_stage || 6, 10);
    const targetSt = explicitStage || (curSt >= 6 ? 6 : 6);
    executeStageAction(targetSt, 'RETURN_TO_TRUCK');
}

// Deskripsi tiap tahapan
const STAGE_METADATA = {
    1: {
        title: "Kedatangan Truk & Booking Slot (TMS/TAS)",
        hardware: "TMS RFID Gate Reader & Barrier Gate (Virtual JSON Stream)",
        software: "Intermodal TMS / Truck Appointment System (TAS)",
        icon: "fa-truck",
        explanation: "Data armada truk (plat, supir, transporter, dock slot, booking code) otomatis diterima TMS dari Single Entry Input Kargo tanpa re-entry. Gerbang TAS memverifikasi armada dan membuka barrier secara otomatis.",
        standard: "EDIFACT / REST API Gate Ingest"
    },
    2: {
        title: "Scan RFID/Barcode di Gerbang Masuk (High-Speed Scanner)",
        hardware: "High-Speed Barcode/RFID UHF Tunnel Scanner (Virtual JSON Stream 2.5 m/s)",
        software: "Cargo Management Software (CMS) Inbound Edge",
        icon: "fa-qrcode",
        explanation: "Hardware tunnel scanner 2.5 m/s digantikan oleh transmisi JSON Payload standar GS1 yang memuat SSCC 18-digit, GTIN, nomor batch, dan tanggal kedaluwarsa secara otomatis.",
        standard: "GS1 AI (00) SSCC & (01) GTIN Standard"
    },
    3: {
        title: "Registrasi Data & Pencocokan e-AWB di CMS",
        hardware: "CMS Core Application Server & Gateway (Virtual JSON Stream)",
        software: "Cargo Management Software (CMS Master e-AWB)",
        icon: "fa-laptop-code",
        explanation: "CMS memproses paket data JSON hasil pindaian dan mencocokkannya dengan Air Waybill elektronik (e-AWB). Sistem menetapkan rute internal kargo menuju area screening keamanan.",
        standard: "IATA e-freight / e-AWB XML/JSON"
    },
    4: {
        title: "Pemeriksaan Keamanan X-Ray (AVSEC System)",
        hardware: "Dual-View High-Energy X-Ray 320kV (Virtual JSON Density Stream)",
        software: "Aviation Security Management System (AVSEC System)",
        icon: "fa-shield-halved",
        explanation: "Hardware scanner sinar-X disimulasikan menggunakan JSON Payload evaluasi densitas atom Z-effective. Jika lolos (CLEARED), diterbitkan sertifikat CSD digital; jika SUSPECT kargo langsung diblokir.",
        standard: "ICAO / AVSEC CSD (Consignment Security Declaration)"
    },
    5: {
        title: "Penimbangan Kargo (Smart ULD Weighing Station)",
        hardware: "Smart ULD Floor Scale 15T (Virtual JSON Load Cell Stream)",
        software: "CMS & Modul Integrasi Weight & Balance",
        icon: "fa-scale-balanced",
        explanation: "Sensor load cell timbangan lantai industri direpresentasikan melalui JSON Payload pembacaan berat aktual dan kalkulasi selisih toleransi bobot (discrepancy) untuk kepatuhan batas beban.",
        standard: "OIML R76 Weighing Standard / TCP Socket Payload"
    },
    6: {
        title: "Build-Up ULD & Kalkulasi Weight & Balance",
        hardware: "Automated ULD Workstation (Virtual JSON Envelope Stream)",
        software: "Weight & Balance System / Load Planning Software",
        icon: "fa-boxes-packing",
        explanation: "Proses workstation perakitan ULD kontainer disimulasikan dengan JSON Payload yang menghitung distribusi muatan, titik keseimbangan Center of Gravity (CoG 28.4%), dan integritas batas lantai kabin.",
        standard: "IATA ULD Regulations & Weight & Balance Envelope"
    },
    7: {
        title: "Update Manifes Penerbangan & Pemuatan ke Pesawat",
        hardware: "Airport Ramp Dolly & Cargo High-Loader (Virtual JSON Dispatch Stream)",
        software: "CMS & Airline Flight Operations System",
        icon: "fa-plane-departure",
        explanation: "Hardware transfer dolly dan ramp high-loader ke perut pesawat dituntaskan melalui JSON Payload penerbitan Electronic Loadsheet resmi ke kokpit pilot dan manifes penerbangan (status DEPARTED).",
        standard: "IATA Cargo-IMP / Flight Loadsheet Standard"
    }
};

function applyTmsPayloadFromResponse(resObj, fallbackLen = 0) {
    if (!resObj || typeof resObj !== 'object') return;
    if (Array.isArray(resObj.tms_trucks)) recentTrucksList = resObj.tms_trucks;
    if (Array.isArray(resObj.tms_active_docks)) {
        activeDockTrucks = resObj.tms_active_docks;
        hasActiveDockSnapshot = true;
    }
    if (typeof resObj.tms_total_trucks === 'number') totalTrucksCount = resObj.tms_total_trucks;
    else if (!totalTrucksCount && fallbackLen) totalTrucksCount = fallbackLen;

    if (typeof resObj.tms_total_trucks === 'number') tmsQueueState.totalAll = resObj.tms_total_trucks;
    else tmsQueueState.totalAll = totalTrucksCount;
    if (typeof resObj.tms_filtered_trucks === 'number') tmsQueueState.totalFiltered = resObj.tms_filtered_trucks;
    else tmsQueueState.totalFiltered = tmsQueueState.totalAll;
    if (typeof resObj.tms_page === 'number') tmsQueueState.page = resObj.tms_page;
    if (resObj.tms_limit !== undefined) tmsQueueState.limit = String(resObj.tms_limit);
    if (typeof resObj.tms_total_pages === 'number') tmsQueueState.totalPages = resObj.tms_total_pages;
    else {
        const limNum = tmsQueueState.limit === 'all' ? Math.max(1, tmsQueueState.totalFiltered) : Math.max(1, parseInt(tmsQueueState.limit, 10) || 15);
        tmsQueueState.totalPages = Math.max(1, Math.ceil(tmsQueueState.totalFiltered / limNum));
    }
    if (resObj.tms_status_counts && typeof resObj.tms_status_counts === 'object') {
        tmsQueueState.statusCounts = resObj.tms_status_counts;
    }
}

function broadcastLiveStageUpdate(cargo, resObj = null, triggerStage = null) {
    if (!cargo || !cargo.id) return;
    try {
        const ch = new BroadcastChannel('aircargo_live_sim');
        ch.postMessage({
            type: 'DB_STAGE_UPDATED',
            cargo_id: cargo.id,
            awb: cargo.awb_number || '',
            stage: parseInt(cargo.current_stage || 1, 10),
            status: cargo.status || 'REGISTERED',
            dock_slot: cargo.dock_slot || (resObj?.tms_data?.dock_slot) || '',
            actual_weight_kg: cargo.actual_weight_kg ?? null,
            xray_result: cargo.xray_result || (resObj?.agent?.decision) || '',
            trigger_stage: triggerStage,
            agent: resObj?.agent || null,
            loadmaster_agent: resObj?.loadmaster_agent || null,
            aircraft_hold: resObj?.aircraft_hold || null
        });
        ch.close();
        localStorage.setItem('aircargo_live_signal', String(Date.now()));
    } catch (e) {}
}

function renderEmptySimulationState(targetSystem = null) {
    currentCargoData = null;
    currentTmsData = null;
    recentTrucksList = [];
    activeDockTrucks = [];
    totalTrucksCount = 0;

    if (targetSystem) {
        currentSystemDashboard = targetSystem;
    } else {
        const urlSys = new URLSearchParams(window.location.search).get('system');
        if (urlSys) currentSystemDashboard = urlSys;
    }

    ['card-awb', 'card-sscc', 'card-shipper', 'card-commodity', 'card-weight', 'card-payload-id'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = '-';
    });
    const statusBadge = document.getElementById('card-status-badge');
    if (statusBadge) {
        statusBadge.textContent = 'KOSONG · 0 DATA';
        statusBadge.className = 'inline-block px-3 py-1 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-500 border border-slate-200';
    }
    const stageBadge = document.getElementById('currentStageBadge');
    if (stageBadge) {
        stageBadge.textContent = 'Belum ada data kargo (0 data)';
        stageBadge.className = 'text-[11px] font-mono px-3 py-1 rounded-full bg-slate-100 text-slate-500 border border-slate-200 font-bold';
    }
    const wrap = document.getElementById('stageVisualGraphic');
    if (wrap) {
        wrap.innerHTML = `<div class="text-center text-xs text-slate-500 py-4 space-y-2">
            <i class="fa-solid fa-box-open text-2xl text-slate-300 block"></i>
            <p class="font-semibold">Database kargo kosong (0 data). Tambahkan data baru untuk memulai simulasi.</p>
        </div>`;
    }
    const actionWrap = document.getElementById('stageActionButtons');
    if (actionWrap) {
        actionWrap.innerHTML = `<a href="cargo_input" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md flex items-center gap-2">
            <i class="fa-solid fa-plus"></i><span>Input Kargo Baru</span>
        </a>`;
    }

    renderAuditTimeline([]);
    loadTmsQueuePage(1);
    switchSystemDashboard(currentSystemDashboard, false);
}

function initSimulation(cargoId, targetStageView = null, targetSystem = null) {
    if (!cargoId) {
        renderEmptySimulationState(targetSystem);
        return;
    }

    if (targetSystem) {
        currentSystemDashboard = targetSystem;
    } else {
        const urlSys = new URLSearchParams(window.location.search).get('system');
        if (urlSys) currentSystemDashboard = urlSys;
    }

    const qParams = new URLSearchParams({
        action: 'detail',
        id: cargoId,
        page: String(tmsQueueState.page || 1),
        limit: String(tmsQueueState.limit || '15'),
        status: tmsQueueState.status || 'ALL',
        search: tmsQueueState.search || ''
    });

    fetch(`api/cargo.php?${qParams.toString()}`)
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                currentCargoData = res.data.cargo;
                currentTmsData = res.data.tms_data || null;
                applyTmsPayloadFromResponse(res.data, (res.data.tms_trucks || []).length);
                currentMasterPayload = res.data.payload || null;
                currentAgentDecision = res.data.agent || null;
                currentLoadmasterDecision = res.data.loadmaster_agent || null;
                if (Array.isArray(res.data.ulds)) currentUldsList = res.data.ulds;
                renderCargoHeader(currentCargoData);
                renderAuditTimeline(res.data.logs);
                updateStepperState(currentCargoData.current_stage, currentCargoData.status);
                selectStageView(targetStageView || currentCargoData.current_stage || 1);
                switchSystemDashboard(currentSystemDashboard, false);
            } else {
                Swal.fire({
                    title: 'Error',
                    text: res.message,
                    icon: 'error',
                    background: '#ffffff',
                    color: '#0F2942',
                    confirmButtonColor: '#1E4E79',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                });
            }
        })
        .catch(err => console.error('Fetch error:', err));
}

function renderCargoHeader(c) {
    document.getElementById('card-awb').textContent = c.awb_number;
    document.getElementById('card-sscc').textContent = c.sscc;
    document.getElementById('card-shipper').innerHTML = `<strong class="text-[#0F2942]">${c.shipper}</strong> &rarr; <span class="text-slate-600">${c.consignee}</span>`;
    document.getElementById('card-commodity').textContent = `${c.commodity_type} (${c.quantity} koli)`;
    
    const actWt = c.actual_weight_kg ? `${parseFloat(c.actual_weight_kg).toFixed(1)} kg` : 'Belum Ditimbang';
    document.getElementById('card-weight').textContent = `${parseFloat(c.declared_weight_kg).toFixed(1)} kg / ${actWt}`;

    const payloadBadge = document.getElementById('card-payload-id');
    if (payloadBadge) {
        payloadBadge.textContent = 'CMP-' + c.id;
    }

    // Badge status (InJourney Clean Theme)
    const badge = document.getElementById('card-status-badge');
    badge.className = 'inline-block px-3 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wide ';
    if (c.status === 'LOADED') {
        badge.textContent = '✓ LOADED · TERKIRIM & SELESAI';
        badge.className += 'bg-emerald-50 text-emerald-700 border border-emerald-300';
    } else if (c.status === 'RETURNED_TO_TRUCK') {
        const rejSt = parseInt(c.rejected_at_stage || c.current_stage || 4, 10);
        badge.textContent = `⛔ DITOLAK TAHAP ${rejSt} · RETUR KE TRUK (SELESAI)`;
        badge.className += 'bg-orange-50 text-orange-800 border border-orange-300';
    } else if (c.status === 'CLEARED') {
        badge.textContent = c.status;
        badge.className += 'bg-emerald-50 text-emerald-700 border border-emerald-200';
    } else if (c.status === 'SUSPECT') {
        badge.textContent = c.status;
        badge.className += 'bg-rose-50 text-rose-700 border border-rose-300 animate-pulse';
    } else {
        badge.textContent = c.status;
        badge.className += 'bg-sky-50 text-[#1E4E79] border border-sky-200';
    }

    // e-Label info
    const destEl = document.getElementById('label-dest');
    if (destEl) {
        destEl.textContent = c.flight_destination || c.flight_dest || (c.consignee && /singapore/i.test(c.consignee) ? 'SIN - SINGAPORE' : 'DPS - DENPASAR');
    }
    document.getElementById('label-consignee').textContent = c.consignee;
    document.getElementById('label-awb').textContent = c.awb_number;
    document.getElementById('label-qty').textContent = c.quantity + ' BOX';
    document.getElementById('label-weight').textContent = (c.actual_weight_kg || c.declared_weight_kg) + ' KG';
    document.getElementById('label-gtin').textContent = c.gtin;
    document.getElementById('label-batch').textContent = c.batch_no;
    document.getElementById('label-exp').textContent = c.expiry_date;
    document.getElementById('label-sscc').textContent = c.sscc;
}

function updateStepperState(completedStage, status) {
    const currentStage = parseInt(completedStage || 1);
    const isFullyLoaded = (status === 'LOADED' && currentStage === 7);
    const isReturned = (status === 'RETURNED_TO_TRUCK');
    const badge = document.getElementById('currentStageBadge');
    if (badge) {
        if (isFullyLoaded) {
            badge.textContent = `✓ Selesai & Terkirim ke Pesawat (LOADED · EFB Sent)`;
            badge.className = 'text-[11px] font-mono px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-300 font-bold';
        } else if (isReturned) {
            badge.textContent = `⛔ Berhenti di Tahap ${currentStage} (Ditolak & Diretur ke Truk · Selesai)`;
            badge.className = 'text-[11px] font-mono px-3 py-1 rounded-full bg-orange-50 text-orange-800 border border-orange-300 font-bold';
        } else if (status === 'SUSPECT') {
            badge.textContent = `Tahap Kargo Saat Ini: 4 (SUSPECT - Dikarantina)`;
            badge.className = 'text-[11px] font-mono px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-300 font-bold animate-pulse';
        } else {
            badge.textContent = `Tahap Kargo Saat Ini: ${currentStage} (${status})`;
            badge.className = 'text-[11px] font-mono px-3 py-1 rounded-full bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold';
        }
    }

    for (let s = 1; s <= 7; s++) {
        const btn = document.getElementById(`step-btn-${s}`);
        const circle = document.getElementById(`step-circle-${s}`);
        const icon = document.getElementById(`step-icon-${s}`);
        const title = document.getElementById(`step-title-${s}`);

        if (!btn || !circle) continue;

        btn.className = 'stage-step-card text-left p-2.5 sm:p-3.5 rounded-xl border transition-all flex flex-col justify-between ' + (s === 7 ? 'col-span-2 sm:col-span-1 ' : '');

        if (isFullyLoaded || s < currentStage) {
            // Sudah lewat (Selesai Dilalui) -> HIJAU DENGAN CHECKMARK
            circle.className = 'w-6 h-6 rounded-full bg-emerald-500 text-white text-xs font-bold flex items-center justify-center font-mono shadow-sm';
            circle.innerHTML = '<i class="fa-solid fa-check text-[10px]"></i>';
            if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-emerald-600 text-xs`;
            if (title) title.className = 'text-[11px] font-bold text-emerald-700 leading-snug';
            btn.className += 'border-emerald-200 bg-emerald-50/50 hover:bg-emerald-50';
        } else if (s === currentStage) {
            // Tahap saat ini (Aktif atau Titik Penolakan/Karantina)
            if (isReturned) {
                circle.className = 'w-6 h-6 rounded-full bg-orange-600 text-white text-xs font-bold flex items-center justify-center font-mono ring-4 ring-orange-100 shadow-sm';
                circle.innerHTML = '<i class="fa-solid fa-truck-arrow-right text-[10px]"></i>';
                if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-orange-700 text-xs`;
                if (title) title.className = 'text-[11px] font-extrabold text-orange-800 leading-snug';
                btn.className += 'border-orange-300 bg-orange-50/90 shadow-sm';
            } else if (status === 'SUSPECT' && s === 4) {
                circle.className = 'w-6 h-6 rounded-full bg-rose-600 text-white text-xs font-bold flex items-center justify-center font-mono animate-pulse ring-4 ring-rose-100 shadow-sm';
                circle.innerHTML = '<i class="fa-solid fa-triangle-exclamation text-[10px]"></i>';
                if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-rose-600 text-xs`;
                if (title) title.className = 'text-[11px] font-bold text-rose-700 leading-snug';
                btn.className += 'border-rose-300 bg-rose-50 shadow-sm';
            } else {
                circle.className = 'w-6 h-6 rounded-full bg-gradient-to-tr from-[#A1D0F7] to-[#1E4E79] text-white text-xs font-bold flex items-center justify-center font-mono ring-4 ring-sky-100 shadow-sm';
                circle.textContent = s;
                if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-[#1E4E79] text-xs`;
                if (title) title.className = 'text-[11px] font-extrabold text-[#0F2942] leading-snug';
                btn.className += 'border-[#A1D0F7] bg-sky-50/40 shadow-sm';
            }
        } else {
            // Belum dicapai atau Dibatalkan setelah penolakan
            if (isReturned) {
                circle.className = 'w-6 h-6 rounded-full bg-slate-200 text-slate-400 text-xs font-bold flex items-center justify-center font-mono';
                circle.innerHTML = '<i class="fa-solid fa-ban text-[10px]"></i>';
                if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-slate-400 text-xs`;
                if (title) title.className = 'text-[11px] font-semibold text-slate-400 line-through leading-snug';
                btn.className += 'border-gray-200 bg-slate-50/60 opacity-75';
            } else {
                circle.className = 'w-6 h-6 rounded-full bg-slate-200 text-slate-500 text-xs font-bold flex items-center justify-center font-mono';
                circle.textContent = s;
                if (icon) icon.className = `fa-solid ${STAGE_METADATA[s].icon} text-slate-400 text-xs`;
                if (title) title.className = 'text-[11px] font-bold text-slate-600 leading-snug';
                btn.className += 'border-gray-200 bg-slate-50/70 hover:border-gray-300 hover:bg-slate-100/50';
            }
        }
    }
}

function selectStageView(stage) {
    currentStageView = stage;
    const meta = STAGE_METADATA[stage];
    if (!meta) return;

    // Highlight card di visual stepper
    for (let s = 1; s <= 7; s++) {
        const btn = document.getElementById(`step-btn-${s}`);
        if (btn) {
            if (s === stage) {
                btn.classList.add('ring-2', 'ring-[#1E4E79]');
            } else {
                btn.classList.remove('ring-2', 'ring-[#1E4E79]');
            }
        }
    }

    // Set stage details
    const activeStageNumEl = document.getElementById('activeStageNumber');
    if (activeStageNumEl) activeStageNumEl.textContent = `Tahap ${stage} dari 7`;
    const activeStageTitleEl = document.getElementById('activeStageTitle');
    if (activeStageTitleEl) activeStageTitleEl.textContent = meta.title;
    const activeHardwareEl = document.getElementById('activeHardwareName');
    if (activeHardwareEl) activeHardwareEl.textContent = meta.hardware;
    const activeSoftwareEl = document.getElementById('activeSoftwareName');
    if (activeSoftwareEl) activeSoftwareEl.textContent = meta.software;
    const activeExplEl = document.getElementById('activeStageExplanation');
    if (activeExplEl) activeExplEl.textContent = meta.explanation;
    const payloadStdBadge = document.getElementById('payloadStandardBadge');
    if (payloadStdBadge) payloadStdBadge.textContent = meta.standard;
    const activeIconEl = document.getElementById('activeStageIcon');
    if (activeIconEl) activeIconEl.className = `fa-solid ${meta.icon}`;

    // Status badge (InJourney Clean Theme)
    const badge = document.getElementById('stageCompleteBadge');
    const currentCargoStage = currentCargoData ? parseInt(currentCargoData.current_stage || 1) : 1;
    const isLoaded = (currentCargoData && currentCargoData.status === 'LOADED' && currentCargoStage === 7);
    const isReturned = (currentCargoData && currentCargoData.status === 'RETURNED_TO_TRUCK');

    if (badge) {
        if (isLoaded && stage === 7) {
            badge.textContent = 'Status: Selesai & Terkirim (LOADED)';
            badge.className = 'text-xs px-3 py-1 rounded-full font-bold bg-emerald-100 text-emerald-800 border border-emerald-300';
        } else if (isReturned && stage === currentCargoStage) {
            badge.textContent = 'Status: Ditolak & Diretur ke Truk (Selesai)';
            badge.className = 'text-xs px-3 py-1 rounded-full font-bold bg-orange-50 text-orange-800 border border-orange-300';
        } else if (isReturned && stage > currentCargoStage) {
            badge.textContent = `Status: Dihentikan di Tahap ${currentCargoStage}`;
            badge.className = 'text-xs px-3 py-1 rounded-full font-bold bg-slate-100 text-slate-500 border border-slate-300';
        } else if (isLoaded || stage < currentCargoStage) {
            badge.textContent = 'Status: Selesai Dilalui';
            badge.className = 'text-xs px-3 py-1 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
        } else if (stage === currentCargoStage && !isLoaded) {
            badge.textContent = (currentCargoData && currentCargoData.status === 'SUSPECT') ? 'Status: Kargo Diblokir' : 'Status: Tahap Aktif';
            badge.className = (currentCargoData && currentCargoData.status === 'SUSPECT') 
                ? 'text-xs px-3 py-1 rounded-full font-bold bg-rose-50 text-rose-700 border border-rose-300 animate-pulse'
                : 'text-xs px-3 py-1 rounded-full font-bold bg-sky-50 text-[#1E4E79] border border-sky-200';
        } else {
            badge.textContent = 'Status: Menunggu Tahap Sebelumnya';
            badge.className = 'text-xs px-3 py-1 rounded-full font-bold bg-slate-100 text-slate-500 border border-slate-200';
        }
    }

    // Render Stage Visual Graphic & Action Buttons & Payload Inspector
    renderStageGraphic(stage);
    renderStageActionButtons(stage);
    updatePayloadInspector(stage);

    // Update quick navigation toolbar if present
    for (let s = 1; s <= 7; s++) {
        const qBtn = document.getElementById(`quick-stage-${s}`);
        if (qBtn) {
            if (s === stage) {
                qBtn.className = 'w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] font-black text-[11px] shadow-sm flex items-center justify-center';
            } else {
                qBtn.className = 'w-7 h-7 sm:w-8 sm:h-8 rounded-lg border border-gray-200 bg-white hover:bg-sky-50 hover:border-sky-300 hover:text-[#1E4E79] font-bold text-slate-700 transition-all flex items-center justify-center text-[11px]';
            }
        }
    }
    const prevBtn = document.getElementById('btnNavPrev');
    if (prevBtn) {
        prevBtn.disabled = (stage <= 1);
        prevBtn.style.opacity = (stage <= 1) ? '0.4' : '1';
        prevBtn.style.pointerEvents = (stage <= 1) ? 'none' : 'auto';
    }
    const nextBtn = document.getElementById('btnNavNext');
    if (nextBtn) {
        nextBtn.disabled = (stage >= 7);
        nextBtn.style.opacity = (stage >= 7) ? '0.4' : '1';
        nextBtn.style.pointerEvents = (stage >= 7) ? 'none' : 'auto';
    }
}

function navigateStep(dir) {
    let target = (currentStageView || 1) + dir;
    if (target < 1) target = 1;
    if (target > 7) target = 7;
    selectStageView(target);
}

function renderStageGraphic(stage) {
    const wrap = document.getElementById('stageVisualGraphic');
    const c = currentCargoData;
    if (!c) return;

    if (stage === 1) {
        wrap.innerHTML = `
            <div class="flex items-center justify-center gap-3 sm:gap-6 flex-wrap sm:flex-nowrap w-full">
                <div class="text-center min-w-0">
                    <div class="w-12 h-12 sm:w-16 sm:h-16 mx-auto rounded-2xl bg-white border border-sky-200 flex items-center justify-center text-2xl sm:text-3xl text-[#1E4E79] mb-1.5 sm:mb-2 shadow-md">
                        <i class="fa-solid fa-truck"></i>
                    </div>
                    <span class="text-xs font-mono font-bold text-[#0F2942] block">${c.truck_plate || 'B 9482 KXT'}</span>
                    <span class="text-[10px] text-slate-500 block font-medium">${c.driver_name || 'Supir Terdaftar'}</span>
                </div>
                <div class="flex flex-col items-center">
                    <span class="text-[9.5px] sm:text-[10px] text-emerald-600 font-mono font-bold mb-1">Time-Slot Booked</span>
                    <i class="fa-solid fa-arrow-right-long text-[#1E4E79] text-lg sm:text-xl animate-pulse"></i>
                    <span class="text-[9px] text-slate-500 font-medium">TAS Auto Gate</span>
                </div>
                <div class="text-center min-w-0">
                    <div class="w-12 h-12 sm:w-16 sm:h-16 mx-auto rounded-2xl bg-white border border-sky-200 flex items-center justify-center text-2xl sm:text-3xl text-[#1E4E79] mb-1.5 sm:mb-2 shadow-md">
                        <i class="fa-solid fa-warehouse"></i>
                    </div>
                    <span class="text-xs font-mono font-bold text-emerald-700 block">${c.dock_slot || 'DOCK-02'}</span>
                    <span class="text-[10px] text-slate-500 block font-medium">Dock Alokasi Truk</span>
                </div>
            </div>
        `;
    } else if (stage === 2) {
        wrap.innerHTML = `
            <div class="flex flex-col items-center justify-center w-full">
                <div class="relative w-full max-w-[320px] h-14 sm:h-16 rounded-xl bg-white border-2 border-[#A1D0F7] flex items-center justify-between gap-2 px-3 sm:px-4 overflow-hidden mb-3 shadow-md">
                    <div class="absolute inset-x-0 h-0.5 bg-[#A1D0F7] shadow-[0_0_10px_#A1D0F7] animate-pulse"></div>
                    <div class="flex items-center space-x-2 text-[#1E4E79] text-[11px] sm:text-xs font-bold min-w-0">
                        <i class="fa-solid fa-barcode text-base sm:text-lg flex-shrink-0"></i>
                        <span class="truncate">RFID UHF Antenna (865MHz)</span>
                    </div>
                    <span class="text-[9.5px] sm:text-[10px] font-mono text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 flex-shrink-0">2.5 m/s TUNNEL</span>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-1.5 sm:gap-3 text-xs font-mono text-center">
                    <span class="text-slate-500 font-medium">Captured SSCC:</span>
                    <span class="text-[#1E4E79] font-bold bg-white px-2.5 py-1 rounded-lg border border-sky-200 shadow-sm break-all">${c.sscc}</span>
                </div>
            </div>
        `;
    } else if (stage === 3) {
        wrap.innerHTML = `
            <div class="flex items-center justify-center gap-3 sm:gap-6 flex-wrap sm:flex-nowrap w-full">
                <div class="text-center min-w-0">
                    <div class="w-12 h-12 sm:w-14 sm:h-14 mx-auto rounded-2xl bg-white border border-gray-200 flex items-center justify-center text-xl sm:text-2xl text-slate-700 mb-1 shadow-sm">
                        <i class="fa-solid fa-file-invoice"></i>
                    </div>
                    <span class="text-[11px] font-mono text-[#1E4E79] font-bold break-all block">${c.awb_number}</span>
                    <span class="text-[10px] text-slate-500 block font-medium">Digital e-AWB</span>
                </div>
                <i class="fa-solid fa-arrows-rotate text-[#1E4E79] text-lg sm:text-xl animate-spin" style="animation-duration: 6s;"></i>
                <div class="text-center min-w-0">
                    <div class="w-12 h-12 sm:w-14 sm:h-14 mx-auto rounded-2xl bg-white border border-sky-200 flex items-center justify-center text-xl sm:text-2xl text-[#1E4E79] mb-1 shadow-sm">
                        <i class="fa-solid fa-server"></i>
                    </div>
                    <span class="text-[11px] font-bold text-[#0F2942] block">CMS Central</span>
                    <span class="text-[10px] text-emerald-700 font-semibold block">AWB MATCHED</span>
                </div>
            </div>
        `;
    } else if (stage === 4) {
        const cargoStage = parseInt(c.current_stage || 1, 10);
        const isSuspect = c.status === 'SUSPECT';
        const isReturned = c.status === 'RETURNED_TO_TRUCK';
        const isCleared = c.status === 'CLEARED' || (cargoStage >= 5 && !isSuspect && !isReturned);
        const boxClass = isSuspect
            ? 'border-rose-300 bg-rose-50 shadow-md'
            : (isReturned ? 'border-slate-300 bg-slate-100 shadow-md'
                : (isCleared ? 'border-emerald-200 bg-emerald-50/80 shadow-md' : 'border-violet-200 bg-violet-50/80 shadow-md'));
        const iconWrap = isSuspect
            ? 'bg-rose-100 text-rose-600'
            : (isReturned ? 'bg-slate-200 text-slate-700'
                : (isCleared ? 'bg-emerald-100 text-emerald-600' : 'bg-violet-100 text-violet-600'));
        const iconCls = isSuspect
            ? 'fa-triangle-exclamation animate-bounce'
            : (isReturned ? 'fa-truck-arrow-right'
                : (isCleared ? 'fa-check-double' : 'fa-robot animate-pulse'));
        const statusText = isSuspect
            ? 'SUSPECT OTONOM AI: INDIKASI ANOMALI / DG'
            : (isReturned ? 'DITOLAK & DIKEMBALIKAN KE TRUK'
                : (isCleared ? 'CLEARED OTONOM AI: AMAN & LOLOS (CSD TERBIT)'
                    : (cargoStage === 4 ? 'AI AGENT SEDANG MEMINDAI DATA & X-RAY...' : 'STANDBY: OTONOM AI SETELAH TAHAP 3')));
        const statusColor = isSuspect
            ? 'text-rose-700 font-extrabold'
            : (isReturned ? 'text-slate-700 font-bold'
                : (isCleared ? 'text-emerald-700 font-bold' : 'text-violet-700 font-bold'));
        const badgeClass = isSuspect
            ? 'bg-rose-200 text-rose-800'
            : (isReturned ? 'bg-slate-300 text-slate-800'
                : (isCleared ? 'bg-emerald-200 text-emerald-800' : 'bg-violet-200 text-violet-800'));
        const badgeText = isSuspect ? 'BLOCKED' : (isReturned ? 'EXPELLED' : (isCleared ? 'AVSEC PASS' : 'AI AUTO'));
        wrap.innerHTML = `
            <div class="flex flex-col items-center justify-center w-full">
                <div class="w-full max-w-sm sm:w-96 p-3.5 sm:p-4 rounded-xl border ${boxClass} flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-center space-x-3 min-w-0">
                        <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-lg ${iconWrap} flex items-center justify-center text-xl sm:text-2xl shrink-0">
                            <i class="fa-solid ${iconCls}"></i>
                        </div>
                        <div class="text-left min-w-0">
                            <div class="text-xs font-bold text-[#0F2942] leading-snug">Dual-View 320kV Sinar-X + Hybrid AI Agent</div>
                            <div class="text-[10px] ${statusColor} leading-snug mt-0.5">${statusText}</div>
                        </div>
                    </div>
                    <span class="self-start sm:self-auto text-[10px] font-mono px-2 py-1 rounded ${badgeClass} font-bold shrink-0">
                        ${badgeText}
                    </span>
                </div>
            </div>
        `;
    } else if (stage === 5) {
        const declared = parseFloat(c.declared_weight_kg || 150.0);
        const actual = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : declared;
        const diff = actual - declared;
        const diffPct = declared > 0 ? ((diff / declared) * 100).toFixed(2) : '0.00';
        const isWithinTol = declared > 0 ? (Math.abs(diff / declared) <= 0.05) : true;
        const isHea = (declared >= 150.0 || actual >= 150.0);
        const sign = diff >= 0 ? '+' : '';

        wrap.innerHTML = `
            <div class="flex flex-col items-center justify-center w-full">
                <div class="w-full max-w-md p-3.5 sm:p-4 rounded-2xl bg-[#0F2942] border border-slate-700 flex flex-col sm:flex-row sm:items-center gap-3.5 sm:gap-6 shadow-xl">
                    <div class="text-center flex-shrink-0">
                        <span class="text-[9px] text-sky-300 uppercase tracking-widest block font-bold">Smart Floor Scale 15T</span>
                        <div class="text-2xl sm:text-3xl font-black text-amber-400 font-mono tracking-wider mt-0.5">
                            ${actual.toFixed(1)} <span class="text-xs sm:text-sm text-slate-300">KG</span>
                        </div>
                        <span class="text-[9px] text-emerald-400 font-mono">OIML R76 Class III &bull; &plusmn;1kg</span>
                    </div>
                    <div class="border-t sm:border-t-0 sm:border-l border-slate-700 pt-3 sm:pt-0 sm:pl-4 text-center sm:text-left text-[10px] space-y-1 min-w-0">
                        <div class="text-slate-300">Deklarasi e-AWB: <strong class="text-white">${declared.toFixed(1)} kg</strong></div>
                        <div class="text-slate-300">Selisih: <span class="font-mono ${isWithinTol ? 'text-emerald-400' : 'text-amber-400'} font-bold">${sign}${diff.toFixed(1)} kg (${sign}${diffPct}%)</span></div>
                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-1.5 pt-0.5">
                            <span class="text-[9px] font-bold px-2 py-0.5 rounded ${isWithinTol ? 'bg-emerald-950/80 text-emerald-300 border border-emerald-700/80' : 'bg-amber-950/80 text-amber-300 border border-amber-700/80'}">
                                ${isWithinTol ? 'Toleransi IATA &plusmn;5% : VALID' : 'Melebihi Toleransi &plusmn;5% (CCA Req)'}
                            </span>
                            ${isHea ? '<span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-purple-950/80 text-purple-300 border border-purple-700/80"><i class="fa-solid fa-weight-hanging mr-1"></i>HEA</span>' : ''}
                        </div>
                    </div>
                </div>
            </div>
        `;
    } else if (stage === 6) {
        const netCargo = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : parseFloat(c.declared_weight_kg || 150.0);
        const tare = 75.0;
        const gross = +(netCargo + tare).toFixed(1);
        const maxGross = parseFloat(c.uld_max_weight || 1588.0);
        const isOverload = gross > maxGross;
        const utilPct = ((gross / maxGross) * 100).toFixed(1);

        wrap.innerHTML = `
            <div class="flex flex-col sm:flex-row items-center justify-center gap-3 sm:gap-6 w-full">
                <div class="w-14 h-14 sm:w-16 sm:h-16 flex-shrink-0 rounded-xl bg-white border border-sky-200 flex items-center justify-center text-2xl sm:text-3xl ${isOverload ? 'text-rose-600' : 'text-[#1E4E79]'} shadow-md">
                    <i class="fa-solid ${isOverload ? 'fa-triangle-exclamation' : 'fa-boxes-packing'}"></i>
                </div>
                <div class="text-center sm:text-left text-xs space-y-0.5 min-w-0">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                        <span class="font-black text-[#0F2942] font-mono text-sm">${c.uld_code || 'AKE-12345-GA'}</span>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded ${isOverload ? 'bg-rose-100 text-rose-700 border border-rose-300' : 'bg-sky-50 text-[#1E4E79] border border-sky-200'}">
                            ${isOverload ? 'OVERLOAD AKE' : 'AKE / LD3'}
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-700">
                        Net: <strong class="font-mono">${netCargo.toFixed(1)} kg</strong> + Tare: <span class="font-mono text-slate-500">75.0 kg</span> = Gross: <strong class="font-mono ${isOverload ? 'text-rose-600' : 'text-emerald-700'}">${gross} kg</strong>
                    </div>
                    <div class="text-[10px] text-slate-500 leading-relaxed">
                        Kapasitas: ${maxGross.toFixed(0)} kg (${utilPct}% Terisi) &bull; CoG: <span class="text-emerald-600 font-bold">28.4% MAC (Safe Envelope)</span>
                    </div>
                </div>
            </div>
        `;
    } else if (stage === 7) {
        const isFlightLoaded = (c.status === 'LOADED');
        const flightNum = c.flight_number || 'GA-707';
        const uldName = c.uld_code || 'AKE-12345-GA';
        wrap.innerHTML = `
            <div class="flex flex-col items-center justify-center text-center w-full">
                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl ${isFlightLoaded ? 'bg-gradient-to-tr from-emerald-500 to-sky-600 shadow-emerald-500/30' : 'bg-gradient-to-tr from-[#BAE9F4] to-[#1E4E79] shadow-sky-500/25'} flex items-center justify-center text-2xl sm:text-3xl text-white mb-2 shadow-lg">
                    <i class="fa-solid ${isFlightLoaded ? 'fa-plane-circle-check' : 'fa-plane-departure'}"></i>
                </div>
                <span class="text-xs sm:text-sm font-extrabold text-[#0F2942]">${escapeHtml(flightNum)} (Garuda Indonesia Cargo) &bull; ${escapeHtml(uldName)}</span>
                ${isFlightLoaded
                    ? `<span class="mt-1.5 inline-flex flex-wrap items-center justify-center gap-1.5 text-[10.5px] sm:text-[11px] text-emerald-800 bg-emerald-50 px-3 py-1.5 rounded-xl sm:rounded-full border border-emerald-300 font-bold max-w-full">
                           <i class="fa-solid fa-circle-check text-emerald-600"></i>
                           <span>SUDAH TERKIRIM KE KOKPIT (EFB) &amp; DIMUAT KE PESAWAT (SELESAI)</span>
                       </span>`
                    : `<span class="mt-1.5 inline-flex flex-wrap items-center justify-center gap-1.5 text-[10.5px] sm:text-[11px] text-amber-800 bg-amber-50 px-3 py-1.5 rounded-xl sm:rounded-full border border-amber-200 font-bold max-w-full">
                           <i class="fa-solid fa-clock text-amber-600"></i>
                           <span>MENUNGGU FINALISASI MANIFES &amp; PEMUATAN RAMP</span>
                       </span>`
                }
            </div>
        `;
    }
}

function renderStageActionButtons(stage) {
    const container = document.getElementById('stageActionButtons');
    const c = currentCargoData;
    if (!container || !c) return;

    const currentCargoStage = parseInt(c.current_stage || 1);
    const isLoaded = (c.status === 'LOADED' && currentCargoStage === 7);
    const isReturned = (c.status === 'RETURNED_TO_TRUCK');
    container.innerHTML = '';

    // ── SEMUA TAHAP: JIKA KARGO SUDAH DITOLAK & DIKEMBALIKAN KE TRUK, BERHENTI PERMANEN DI TITIK PENOLAKAN ──
    if (isReturned) {
        const rejInfo = getCargoRejectionInfo(c);
        const passedBeforeReject = stage < rejInfo.stage ? `
            <div class="w-full mb-1 p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold"><i class="fa-solid fa-circle-check text-emerald-600 mr-1.5"></i> Tahap ${stage} Sudah Dilalui Sebelum Penolakan di Tahap ${rejInfo.stage}</span>
                <span class="text-[10px] bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded font-mono font-bold flex-shrink-0">PASSED</span>
            </div>` : '';
        container.innerHTML = passedBeforeReject + buildReturnedCompletionBannerHtml(c, stage);
        return;
    }

    // ── JIKA KARGO SUSPECT DI TAHAP 4, BLOKIR TAHAP 5-7 DAN ARAHKAN KE KARANTINA ──
    if (c.status === 'SUSPECT' && stage > 4) {
        container.innerHTML = `
            <div class="w-full mb-1 p-3 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 text-xs flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold"><i class="fa-solid fa-lock text-rose-600 mr-1.5"></i> Diblokir: Kargo berstatus SUSPECT &amp; dikunci di Ruang Karantina AVSEC (Tahap 4).</span>
                <span class="text-[10px] bg-rose-200/70 text-rose-900 px-2 py-0.5 rounded font-mono font-bold">QUARANTINE LOCK</span>
            </div>
            <button onclick="selectStageView(4)" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs shadow-sm transition-all flex items-center gap-2 cursor-pointer">
                <i class="fa-solid fa-shield-halved"></i>
                <span>Buka Tahap 4 (Keputusan AVSEC)</span>
            </button>
        `;
        return;
    }

    // ── TAHAP 4: SCREENING X-RAY AVSEC (100% OTONOM AI AGENT DARI DATA INPUT) ──
    if (stage === 4) {
        if (c.status === 'CLEARED' || (currentCargoStage > 4 && c.status !== 'SUSPECT')) {
            const engLabel = (currentAgentDecision && currentAgentDecision.engine) ? currentAgentDecision.engine : 'AI Hybrid AVSEC';
            container.innerHTML = `
                <div class="w-full mb-1 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i>
                        <span>AI Agent AVSEC Menyatakan Lolos (CLEARED) Secara Otonom &mdash; Sertifikat CSD Diterbitkan</span>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10px] bg-white text-violet-700 px-2 py-0.5 rounded-full font-mono font-bold border border-violet-200">${escapeHtml(engLabel)}</span>
                        <span class="text-[10px] bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded font-mono font-bold">CLEARED</span>
                    </div>
                </div>
                <button onclick="selectStageView(5)" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
                    <i class="fa-solid fa-scale-balanced mr-2 text-sm"></i>
                    <span>Lanjut ke Tahap 5 (Penimbangan Smart Scale)</span>
                    <i class="fa-solid fa-arrow-right ml-2 text-xs"></i>
                </button>
                <button onclick="selectStageView(3)" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                    <span>Lihat Tahap 3</span>
                </button>
            `;
            return;
        } else if (c.status === 'SUSPECT') {
            container.innerHTML = `
                <div class="w-full mb-2 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold"><i class="fa-solid fa-triangle-exclamation mr-1.5 text-rose-600 animate-pulse"></i> AI Agent AVSEC Memblokir Kargo (SUSPECT Otonom) &mdash; Dikunci di Ruang Khusus Karantina Zone 3B</span>
                    <span class="text-[10px] bg-rose-200/80 px-2 py-0.5 rounded font-mono font-bold text-rose-800">VAULT LOCKOUT</span>
                </div>
                <button onclick="executeStageAction(4, 'RELEASE')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-sky-600 hover:from-emerald-500 hover:to-sky-500 text-white font-bold text-xs shadow-md shadow-emerald-500/20 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
                    <i class="fa-solid fa-user-shield mr-1.5"></i>
                    <span>Pemeriksaan Fisik Sekunder (ETD) &rarr; Rilis CLEARED</span>
                </button>
                <button onclick="executeStageAction(4, 'RETURN_TO_TRUCK')" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-black text-white font-bold text-xs shadow-md shadow-slate-900/20 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
                    <i class="fa-solid fa-truck-arrow-right mr-1.5 text-amber-400"></i>
                    <span>Tolak &amp; Kembalikan Kargo ke Truk Semula</span>
                </button>
                <button onclick="selectStageView(3)" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                    <span>Lihat Tahap 3</span>
                </button>
            `;
            return;
        } else if (currentCargoStage < 4) {
            container.innerHTML = `
                <div class="w-full mb-1 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold"><i class="fa-solid fa-hourglass-half text-amber-600 mr-1.5"></i> Menunggu Tahap 3 (Registrasi CMS). Setelah CMS terverifikasi, AI Agent AVSEC akan berjalan otomatis mendeteksi status kargo dari data input.</span>
                    <span class="text-[10px] bg-white text-amber-800 px-2 py-0.5 rounded font-mono font-bold border border-amber-200">AUTO ON ENTRY</span>
                </div>
                <button onclick="selectStageView(${currentCargoStage})" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-white hover:bg-sky-50 text-[#0F2942] hover:text-[#1E4E79] text-xs font-bold border border-sky-300 shadow-sm transition-all flex items-center cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-1.5 text-xs text-[#1E4E79]"></i>
                    <span>Buka Tahap Aktif (${currentCargoStage})</span>
                </button>
            `;
            return;
        } else {
            // Sedang di Tahap 4 (SECURITY_CHECK): AI Agent otomatis mengeksekusi screening tanpa klik manual
            container.innerHTML = `
                <div class="w-full p-3.5 rounded-xl bg-violet-50 border border-violet-200 text-violet-900 text-xs flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 font-bold">
                        <i class="fa-solid fa-spinner fa-spin text-violet-600 text-sm"></i>
                        <span>AI Agent AVSEC sedang menjalankan screening otonom dari data input manifes &amp; X-Ray...</span>
                    </div>
                    <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-violet-700 border border-violet-200">RUNNING AUTONOMOUSLY</span>
                </div>
            `;
            maybeAutoRunAvsecStage4(c);
            return;
        }
    }

    // Cek indikasi kelebihan muatan / ULD Overload dipusatkan pada Tahap 6 (Build-Up ULD & Loadmaster)
    const evalActualWt = parseFloat(c.actual_weight_kg || c.simulated_scale_weight_kg || c.declared_weight_kg || 0);
    const evalUldType = String(c.uld_type || 'AKE').toUpperCase();
    const evalTareWt = (evalUldType === 'PMC') ? 110 : 75;
    const evalMaxUldKg = parseFloat(c.uld_max_weight || (evalUldType === 'PMC' ? 6800 : 1588));
    const isStage6Overload = (stage === 6) && (
        ((evalActualWt + evalTareWt) > evalMaxUldKg) ||
        Boolean(currentLoadmasterDecision && currentLoadmasterDecision.uld_overload)
    );
    const rejectBtnHtml = (stage === 6) ? `
        <button onclick="executeStageAction(6, 'RETURN_TO_TRUCK')" class="w-full sm:w-auto justify-center ${isStage6Overload ? 'px-4 py-2.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-bold shadow-md shadow-rose-900/20' : 'px-3.5 py-2.5 rounded-xl bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 font-bold shadow-sm'} text-xs transition-all flex items-center cursor-pointer">
            <i class="fa-solid fa-truck-arrow-right mr-1.5 ${isStage6Overload ? 'text-amber-300' : 'text-rose-600'}"></i>
            <span>${isStage6Overload ? 'Tolak Overload (Thp 6) &amp; Kembalikan ke Truk' : 'Tolak &amp; Kembalikan ke Truk'}</span>
        </button>
    ` : '';
    const overloadAlertBanner = isStage6Overload && !isLoaded ? `
        <div class="w-full mb-1.5 p-3 rounded-xl bg-rose-50 border border-rose-300 text-rose-900 text-xs flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold"><i class="fa-solid fa-triangle-exclamation text-rose-600 mr-1.5"></i> Peringatan Kelebihan Muatan (Tahap 6): Gross ${(evalActualWt + evalTareWt).toFixed(1)} kg &gt; batas ${escapeHtml(evalUldType)} (${Math.round(evalMaxUldKg).toLocaleString('id-ID')} kg). Kargo ditolak di Build-Up ULD &amp; dikembalikan via Karantina 3B ke truk.</span>
            <span class="text-[10px] bg-rose-200/80 text-rose-900 px-2 py-0.5 rounded font-mono font-bold">OVERLOAD TAHAP 6</span>
        </div>
    ` : '';

    // ── TAHAP LAIN (1, 2, 3, 5, 6, 7) ──
    const isStageDone = (isLoaded || stage < currentCargoStage);

    if (isStageDone) {
        // TAHAP SUDAH SELESAI DILALUI
        const isStage7Final = (stage === 7 && isLoaded);
        container.innerHTML = `
            <div class="w-full mb-1 p-3 rounded-xl bg-emerald-50 border ${isStage7Final ? 'border-emerald-300 shadow-sm' : 'border-emerald-200'} text-emerald-900 text-xs flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <span class="font-bold block"><i class="fa-solid ${isStage7Final ? 'fa-paper-plane text-emerald-600' : 'fa-circle-check text-emerald-600'} mr-1.5"></i> ${isStage7Final ? 'SELURUH ALUR SELESAI — Kargo Sudah Terkirim &amp; Dimuat ke Pesawat!' : `Tahap ${stage} Telah Selesai Dilalui`}</span>
                    ${isStage7Final ? `<span class="text-[11px] text-emerald-700 block mt-0.5 pl-0 sm:pl-5">Electronic Loadsheet resmi terkirim ke Kokpit EFB (${escapeHtml(c.flight_number || 'GA-707')}) &bull; ULD ${escapeHtml(c.uld_code || 'AKE-12345-GA')} berada di kompartemen ${escapeHtml(c.compartment || 'AFT-LOWER-1')}.</span>` : ''}
                </div>
                <span class="text-[10px] ${isStage7Final ? 'bg-emerald-600 text-white' : 'bg-emerald-100 text-emerald-800'} px-2.5 py-0.5 rounded font-mono font-bold flex-shrink-0">${isStage7Final ? 'TERKIRIM &amp; SELESAI' : 'COMPLETED'}</span>
            </div>
            ${stage < 7 ? `
                <button onclick="selectStageView(${stage + 1})" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
                    <span>Lanjut ke Tahap ${stage + 1}</span>
                    <i class="fa-solid fa-arrow-right ml-2 text-xs"></i>
                </button>
            ` : ''}
            ${!isLoaded && stage === 6 ? rejectBtnHtml : ''}
            ${isStage7Final ? `
                <button type="button" onclick="openLiveSimulationForCargo()" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl font-extrabold text-white shadow-xl shadow-sky-900/25 hover:opacity-95 transition-all text-xs flex items-center gap-2 cursor-pointer ring-2 ring-sky-400/40 transform hover:-translate-y-0.5" style="background: linear-gradient(135deg, #A1D0F7 0%, #1E4E79 50%, #0F2942 100%);">
                    <i class="fa-solid fa-gamepad text-amber-300 text-sm"></i>
                    <span>Buka Simulasi Live (All-in-One)</span>
                </button>
            ` : ''}
            <button onclick="executeStageAction(${stage}, 'CLEARED')" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-all flex items-center cursor-pointer">
                <i class="fa-solid fa-rotate mr-1.5 text-xs text-slate-400"></i>
                <span>${isStage7Final ? 'Kirim Ulang Sync Loadsheet' : `Jalankan Ulang Tahap ${stage}`}</span>
            </button>
            ${stage > 1 ? `
                <button onclick="selectStageView(${stage - 1})" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                    <span>Lihat Tahap ${stage - 1}</span>
                </button>
            ` : ''}
        `;
        return;
    }

    if (stage > currentCargoStage) {
        // TAHAP MENDATANG / TERKUNCI
        container.innerHTML = `
            <div class="w-full mb-1 p-2.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-xs flex flex-wrap items-center justify-between gap-2">
                <span class="font-medium"><i class="fa-solid fa-lock text-slate-400 mr-1.5"></i> Tahap ${stage} Terkunci &mdash; Selesaikan Tahap ${currentCargoStage} Terlebih Dahulu</span>
                <span class="text-[10px] bg-slate-200 text-slate-600 px-2 py-0.5 rounded font-mono font-bold flex-shrink-0">LOCKED</span>
            </div>
            <button onclick="selectStageView(${currentCargoStage})" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
                <i class="fa-solid fa-arrow-left mr-2"></i>
                <span>Buka Tahap Aktif (${currentCargoStage})</span>
            </button>
            ${stage > 1 ? `
                <button onclick="selectStageView(${stage - 1})" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                    <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                    <span>Lihat Tahap ${stage - 1}</span>
                </button>
            ` : ''}
        `;
        return;
    }

    // TAHAP SAAT INI (AKTIF)
    let btnText = `Jalankan Tahap ${stage}`;
    let btnIcon = 'fa-play';
    if (stage === 1) { btnText = 'Daftarkan Truk di Dock (TMS)'; btnIcon = 'fa-truck'; }
    else if (stage === 2) { btnText = 'Pindai Tag RFID & Ingest JSON'; btnIcon = 'fa-code'; }
    else if (stage === 3) { btnText = 'Verifikasi e-AWB di CMS'; btnIcon = 'fa-laptop-code'; }
    else if (stage === 5) { btnText = 'Timbang di Smart Floor Scale'; btnIcon = 'fa-scale-balanced'; }
    else if (stage === 6) { btnText = 'Alokasikan ke ULD & Cek CoG'; btnIcon = 'fa-boxes-packing'; }
    else if (stage === 7) { btnText = 'Finalisasi Manifes & Load Pesawat'; btnIcon = 'fa-plane-departure'; }

    container.innerHTML = `
        ${overloadAlertBanner}
        <button onclick="executeStageAction(${stage}, 'CLEARED')" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer">
            <i class="fa-solid ${btnIcon} mr-2"></i>
            <span>${btnText}</span>
        </button>
        ${rejectBtnHtml}
        ${stage === 7 ? `
            <button type="button" onclick="sendAndOpenLiveSimulation()" class="w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl font-extrabold text-white shadow-xl shadow-sky-900/25 hover:opacity-95 transition-all text-xs flex items-center gap-2 cursor-pointer ring-2 ring-sky-400/40 transform hover:-translate-y-0.5" style="background: linear-gradient(135deg, #A1D0F7 0%, #1E4E79 50%, #0F2942 100%);">
                <i class="fa-solid fa-gamepad text-amber-300 text-sm"></i>
                <span>Kirim &amp; Buka Simulasi Live (All-in-One)</span>
            </button>
        ` : ''}
        ${stage < 7 ? `
            <button onclick="selectStageView(${stage + 1})" class="w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-[#0F2942] hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                <span>Lihat Tahap ${stage + 1}</span>
                <i class="fa-solid fa-arrow-right ml-1.5 text-xs"></i>
            </button>
        ` : ''}
        ${stage > 1 ? `
            <button onclick="selectStageView(${stage - 1})" class="w-full sm:w-auto justify-center px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-600 hover:text-[#1E4E79] text-xs font-bold border border-gray-300 shadow-sm transition-colors flex items-center cursor-pointer">
                <i class="fa-solid fa-arrow-left mr-1.5 text-xs"></i>
                <span>Lihat Tahap ${stage - 1}</span>
            </button>
        ` : ''}
    `;
}

function executeStageAction(stage, avsecDecision) {
    if (!currentCargoData) return;

    // Aksi Khusus Penolakan & Pengembalian Barang ke Truk Semula (Tahap 4 AVSEC, Tahap 5 Scale, Tahap 6 ULD)
    if ((stage === 4 || stage === 5 || stage === 6) && avsecDecision === 'RETURN_TO_TRUCK') {
        const stageTitle = getRejectionStageLabel(stage);
        const reasonOptionsHtml = stage === 4
            ? `
                <option value="Dangerous Goods Tak Terdeklarasi (Undeclared DGR)">Dangerous Goods Tak Terdeklarasi (Undeclared DGR)</option>
                <option value="Anomali X-Ray / Kepadatan Tinggi Mencurigakan (Z-eff Tinggi)">Anomali X-Ray / Kepadatan Tinggi Mencurigakan (Z-eff Tinggi)</option>
                <option value="Ketidaksesuaian Data Manifes e-AWB &amp; Fisik Kargo">Ketidaksesuaian Data Manifes e-AWB &amp; Fisik Kargo</option>
                <option value="Kemasan Rusak / Kebocoran Berbahaya">Kemasan Rusak / Kebocoran Berbahaya</option>
                <option value="Tidak Lolos Uji ETD / Inspeksi Sekunder AVSEC">Tidak Lolos Uji ETD / Inspeksi Sekunder AVSEC</option>
            `
            : `
                <option value="Kelebihan Muatan (Overload ULD / Melebihi Batas 1.588 kg)">Kelebihan Muatan (Overload ULD / Melebihi Batas Kontainer)</option>
                <option value="Selisih Berat Aktual &amp; Manifes Tidak Layak Muat Pesawat">Selisih Berat Aktual &amp; Manifes Tidak Layak Muat Pesawat</option>
                <option value="Dimensi / Volume Kargo Melebihi Kontur ULD Pesawat">Dimensi / Volume Kargo Melebihi Kontur ULD Pesawat</option>
                <option value="Kargo Dinyatakan Tidak Layak Muat oleh Loadmaster">Kargo Dinyatakan Tidak Layak Muat oleh Loadmaster</option>
            `;
        Swal.fire({
            title: 'Tolak & Kembalikan Kargo ke Truk?',
            width: '540px',
            html: `
                <div class="text-xs text-left space-y-3 mt-2">
                    <div class="p-3.5 rounded-xl bg-rose-50/70 border border-rose-200 space-y-1.5">
                        <p class="font-bold text-rose-700"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Penolakan di ${escapeHtml(stageTitle)} (Tidak Layak Muat):</p>
                        <p class="text-slate-700 leading-relaxed">
                            Kargo e-AWB <strong>${escapeHtml(currentCargoData.awb_number)}</strong> akan dihentikan permanen pada <strong>${escapeHtml(stageTitle)}</strong>, dibatalkan dari pemuatan pesawat, dan <strong>dikembalikan ke truk asal (${escapeHtml(currentCargoData.truck_plate || 'Truk Pengangkut')})</strong>.
                        </p>
                    </div>
                    <div>
                        <label for="swal-reject-reason" class="block font-bold text-[#0F2942] mb-1">Alasan Penolakan (Berita Acara Retur) <span class="text-rose-500">*</span></label>
                        <select id="swal-reject-reason" class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-rose-500">
                            ${reasonOptionsHtml}
                        </select>
                    </div>
                    <div>
                        <label for="swal-reject-note" class="block font-bold text-[#0F2942] mb-1">Catatan Tambahan Petugas (Opsional)</label>
                        <input type="text" id="swal-reject-note" autocomplete="off" class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-slate-800 focus:outline-none focus:border-rose-500" placeholder="${stage === 4 ? 'Misal: Ditemukan baterai lithium tanpa DGD pada koli #3' : 'Misal: Gross melebihi kapasitas aman ULD & dibatalkan dari flight'}">
                    </div>
                </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#be123c',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Ya, Tolak & Kembalikan ke Truk',
            cancelButtonText: 'Batal',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
            preConfirm: () => {
                return {
                    rejectReason: document.getElementById('swal-reject-reason')?.value || 'Tidak layak dimuat ke pesawat',
                    rejectNote: (document.getElementById('swal-reject-note')?.value || '').trim()
                };
            }
        }).then(result => {
            if (result.isConfirmed && result.value) {
                doExecuteStageAction(stage, 'RETURN_TO_TRUCK', false, result.value);
            }
        });
        return;
    }

    // Aksi Khusus AVSEC: Pemeriksaan Fisik Sekunder (Hand Search / ETD)
    if (stage === 4 && avsecDecision === 'RELEASE') {
        Swal.fire({
            title: 'Pemeriksaan Fisik Sekunder',
            html: `
                <div class="text-xs text-left p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 space-y-2 mt-2">
                    <p class="font-bold text-emerald-800"><i class="fa-solid fa-user-shield mr-1"></i> SOP Ruang Khusus Karantina AVSEC:</p>
                    <p class="text-[11.5px] text-emerald-800 leading-relaxed">
                        Petugas AVSEC bersertifikat melakukan pemeriksaan manual (Hand Search) dan deteksi jejak bahan peledak (Explosive Trace Detector / ETD) pada kargo <strong>${escapeHtml(currentCargoData.awb_number)}</strong> di dalam ruang karantina.
                    </p>
                    <p class="text-[11px] text-emerald-700">
                        Jika hasil bersih, kargo dirilis dari status SUSPECT menjadi <strong>CLEARED</strong> dan sertifikat CSD digital resmi diterbitkan.
                    </p>
                </div>
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#059669',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Verifikasi & Rilis (CLEARED)',
            cancelButtonText: 'Batal',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(result => {
            if (result.isConfirmed) {
                doExecuteStageAction(stage, 'RELEASE');
            }
        });
        return;
    }

    doExecuteStageAction(stage, avsecDecision);
}

const autoAvsecInFlightCargoIds = new Set();
const autoAvsecLastAttemptMap = {};

function maybeAutoRunAvsecStage4(c) {
    if (!c || !c.id) return;
    const stageNum = parseInt(c.current_stage || 1, 10);
    if (stageNum !== 4 || c.status !== 'SECURITY_CHECK') return;
    if (autoAvsecInFlightCargoIds.has(c.id)) return;

    const nowMs = Date.now();
    if (autoAvsecLastAttemptMap[c.id] && (nowMs - autoAvsecLastAttemptMap[c.id]) < 4000) return;

    autoAvsecInFlightCargoIds.add(c.id);
    autoAvsecLastAttemptMap[c.id] = nowMs;

    const idempKey = `IDEMP-AUTO-AVSEC-${c.id}-${nowMs}`;
    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        body: JSON.stringify({
            cargo_id: c.id,
            stage: 4,
            action: 'advance',
            avsec_decision: 'AUTO',
            idempotency_key: idempKey
        })
    })
    .then(r => r.json())
    .then(res => {
        autoAvsecInFlightCargoIds.delete(c.id);
        if (!res || !res.success || !res.cargo) {
            return;
        }
        if (currentCargoData && currentCargoData.id !== c.id) {
            return;
        }
        currentCargoData = res.cargo;
        if (res.tms_data) currentTmsData = res.tms_data;
        applyTmsPayloadFromResponse(res);
        if (res.payload) currentMasterPayload = res.payload;
        if (res.agent) currentAgentDecision = res.agent;
        if (res.loadmaster_agent) currentLoadmasterDecision = res.loadmaster_agent;
        if (Array.isArray(res.ulds)) currentUldsList = res.ulds;
        broadcastLiveStageUpdate(currentCargoData, res, 4);

        renderCargoHeader(currentCargoData);
        updateStepperState(currentCargoData.current_stage, currentCargoData.status);
        renderAVSECDashboard(currentCargoData);
        if (currentStageView === 4) {
            renderStageGraphic(4);
            renderStageActionButtons(4);
            updatePayloadInspector(4);
        } else {
            selectStageView(currentStageView);
        }

        // Refresh audit timeline logs dari backend tanpa reload halaman
        fetch(`api/cargo.php?action=detail&id=${encodeURIComponent(c.id)}`)
            .then(r => r.json())
            .then(detailRes => {
                if (detailRes && detailRes.success && detailRes.data && Array.isArray(detailRes.data.logs)) {
                    renderAuditTimeline(detailRes.data.logs);
                }
            })
            .catch(() => {});

        const isAutoSuspect = (currentCargoData.status === 'SUSPECT');
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: isAutoSuspect ? 'warning' : 'success',
            title: isAutoSuspect
                ? 'AI Agent AVSEC: SUSPECT (Dikarantina Zone 3B)'
                : 'AI Agent AVSEC: CLEARED (CSD Diterbitkan)',
            text: (currentAgentDecision && currentAgentDecision.headline) ? currentAgentDecision.headline : (res.message || ''),
            showConfirmButton: false,
            timer: 4500,
            timerProgressBar: true,
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
        });
    })
    .catch(() => {
        autoAvsecInFlightCargoIds.delete(c.id);
    });
}

function doExecuteStageAction(stage, avsecDecision, openLiveOnFinish = false, extraOpts = {}) {
    if (!currentCargoData || simStageInFlight) return;
    simStageInFlight = true;

    const actionParam = 'advance';
    const decisionParam = (stage === 4 && (avsecDecision === 'RELEASE' || avsecDecision === 'RETURN_TO_TRUCK'))
        ? avsecDecision
        : 'AUTO';

    let loadingTitle = `Memproses Tahap ${stage}...`;
    if (stage === 3) loadingTitle = 'Memproses Tahap 3 (CMS) & Screening Otonom AI AVSEC...';
    if (stage === 4 && decisionParam === 'AUTO') loadingTitle = 'Menjalankan AI Agent AVSEC Secara Otonom...';
    if (decisionParam === 'RELEASE') loadingTitle = 'Pemeriksaan Fisik Sekunder di Karantina...';
    if (decisionParam === 'RETURN_TO_TRUCK') loadingTitle = 'Mengembalikan Kargo ke Truk Semula...';

    Swal.fire({
        title: loadingTitle,
        text: 'Mengirimkan instruksi ke sistem...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    const idempKey = getOrCreateStageIdempKey(currentCargoData, stage, decisionParam);

    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        body: JSON.stringify({
            cargo_id: currentCargoData.id,
            stage: stage,
            action: actionParam,
            avsec_decision: decisionParam,
            reject_reason: extraOpts.rejectReason || undefined,
            reject_note: extraOpts.rejectNote || undefined,
            idempotency_key: idempKey
        })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            if (res.cargo) {
                currentCargoData = res.cargo;
                renderCargoHeader(currentCargoData);
            }
            if (res.tms_data) currentTmsData = res.tms_data;
            applyTmsPayloadFromResponse(res);
            if (res.payload) {
                currentMasterPayload = res.payload;
            }
            if (res.agent) {
                currentAgentDecision = res.agent;
            }
            if (res.loadmaster_agent) {
                currentLoadmasterDecision = res.loadmaster_agent;
            }
            if (Array.isArray(res.ulds)) {
                currentUldsList = res.ulds;
            }
            broadcastLiveStageUpdate(currentCargoData, res, stage);

            const resultIsSuspect = (res.cargo && res.cargo.status === 'SUSPECT');
            const resultIsCca = (stage === 5 && res.loadmaster_agent && res.loadmaster_agent.decision === 'CCA_AMENDMENT');
            const wasAlreadyLoaded = (currentCargoData && currentCargoData.status === 'LOADED');
            const resultIsStage7 = (stage === 7 && res.cargo && res.cargo.status === 'LOADED');
            let iconType = 'success';
            let btnColor = '#1E4E79';
            let alertTitle = 'Tahap Berhasil Diproses!';
            if (resultIsSuspect) {
                iconType = 'warning';
                btnColor = '#e11d48';
                alertTitle = res.auto_screened_stage4
                    ? 'Tahap 3 Selesai · AI Agent AVSEC: SUSPECT!'
                    : 'Peringatan AI Agent AVSEC: SUSPECT!';
            } else if (res.auto_screened_stage4) {
                iconType = 'success';
                btnColor = '#059669';
                alertTitle = 'Tahap 3 Selesai · AI Agent AVSEC: CLEARED!';
            } else if (resultIsCca) {
                iconType = 'warning';
                btnColor = '#d97706';
                alertTitle = 'AI Loadmaster: Terbitkan e-CCA!';
            } else if (resultIsStage7) {
                iconType = 'success';
                btnColor = '#059669';
                alertTitle = 'Selesai & Terkirim ke Pesawat!';
            } else if (decisionParam === 'RETURN_TO_TRUCK') {
                iconType = 'info';
                btnColor = '#0f172a';
            }

            if (resultIsStage7 && openLiveOnFinish) {
                Swal.fire({
                    title: 'Selesai & Terkirim ke Pesawat!',
                    text: 'Electronic Loadsheet terkirim. Membuka Simulasi Live 3D...',
                    icon: 'success',
                    timer: 1300,
                    timerProgressBar: true,
                    showConfirmButton: false,
                    background: '#ffffff',
                    color: '#0F2942',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                }).then(() => {
                    openLiveSimulationForCargo();
                });
                return;
            }

            const payNotif = res.payment_notification || res.loadmaster_agent?.payment_notification || null;
            const hasHeaPayment = ((stage === 5 || stage === 6) && payNotif && payNotif.required);
            const heaPaymentHtml = hasHeaPayment
                ? `<div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-300 text-left text-xs text-amber-950 space-y-1">
                        <div class="font-extrabold text-amber-900"><i class="fa-solid fa-file-invoice-dollar mr-1.5 text-amber-600"></i>NOTIFIKASI TAMBAHAN PEMBAYARAN: HEAVY CARGO (HEA)</div>
                        <p class="text-[11px]">${escapeHtml(payNotif.message || '')}</p>
                        <div class="flex items-center justify-between pt-1 border-t border-amber-200/80 font-mono text-[11px]">
                            <span>Kode Tagihan: <strong>${escapeHtml(payNotif.billing_code || '-')}</strong></span>
                            <span class="font-black text-rose-700">+${escapeHtml(payNotif.formatted_amount || 'Rp 250.000')}</span>
                        </div>
                   </div>`
                : '';

            const shouldAutoOpenLive = resultIsStage7 && !wasAlreadyLoaded;
            const resultIsReturned = (res.cargo && res.cargo.status === 'RETURNED_TO_TRUCK') || decisionParam === 'RETURN_TO_TRUCK';

            if (resultIsReturned) {
                const stoppedStage = res.cargo ? parseInt(res.cargo.current_stage || stage, 10) : stage;
                Swal.fire({
                    title: 'Ditolak & Dikembalikan ke Truk!',
                    html: `<div class="text-sm text-slate-700">${escapeHtml(res.message || 'Kargo dihentikan di titik penolakan dan dikembalikan ke armada truk semula.')}</div>`,
                    icon: 'info',
                    background: '#ffffff',
                    color: '#0F2942',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonColor: '#1E4E79',
                    denyButtonColor: '#c2410c',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Lanjut Verifikasi Truk Berikutnya',
                    denyButtonText: `🎥 Simulasi Live Retur (Thp ${stoppedStage})`,
                    cancelButtonText: 'Tetap di Ringkasan',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                }).then((swRes) => {
                    if (swRes.isConfirmed) {
                        switchToNextPendingTruck();
                    } else if (swRes.isDenied) {
                        initSimulation(currentCargoData.id, stoppedStage, currentSystemDashboard);
                        openReturnedCargoLiveReplay(true);
                    } else {
                        initSimulation(currentCargoData.id, stoppedStage, currentSystemDashboard);
                    }
                });
                return;
            }

            Swal.fire({
                title: hasHeaPayment && !resultIsCca ? 'Terverifikasi · Heavy Cargo (Biaya Tambahan)' : alertTitle,
                html: `<div class="text-sm text-slate-700">${escapeHtml(shouldAutoOpenLive ? (res.message + ' Membuka Simulasi Live 3D dalam 3 detik...') : res.message)}</div>${heaPaymentHtml}`,
                icon: iconType,
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: shouldAutoOpenLive ? '#1E4E79' : btnColor,
                confirmButtonText: shouldAutoOpenLive ? '🎮 Buka Simulasi Live (All-in-One)' : 'OK',
                showCancelButton: shouldAutoOpenLive,
                cancelButtonText: 'Tetap di Simulasi 7-Tahap',
                cancelButtonColor: '#64748b',
                timer: shouldAutoOpenLive ? 3000 : undefined,
                timerProgressBar: shouldAutoOpenLive,
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then((swRes) => {
                if (shouldAutoOpenLive && (swRes.isConfirmed || swRes.dismiss === Swal.DismissReason.timer)) {
                    openLiveSimulationForCargo();
                    return;
                }
                let nextView = stage;
                const cargoStageAfter = res.cargo ? parseInt(res.cargo.current_stage || stage, 10) : stage;
                if (res.auto_screened_stage4) {
                    nextView = 4;
                } else if (!resultIsSuspect && cargoStageAfter > stage && stage < 7) {
                    nextView = stage + 1;
                }
                initSimulation(currentCargoData.id, nextView, currentSystemDashboard);
            });
        } else {
            if (res.loadmaster_agent) {
                currentLoadmasterDecision = res.loadmaster_agent;
                renderLoadmasterAgentPanelBox(currentLoadmasterDecision);
            }
            const canReturnHere = Boolean(res.overload || res.allow_return_to_truck);
            if (canReturnHere) {
                const rejectStageTarget = stage >= 6 ? 6 : 5;
                Swal.fire({
                    title: 'AI Loadmaster: OVERLOAD PREVENTED!',
                    text: res.message,
                    icon: 'error',
                    background: '#ffffff',
                    color: '#0F2942',
                    showCancelButton: true,
                    confirmButtonColor: '#be123c',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Tolak & Kembalikan Barang ke Truk',
                    cancelButtonText: 'Tutup',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                }).then((swErr) => {
                    if (swErr.isConfirmed) {
                        executeStageAction(rejectStageTarget, 'RETURN_TO_TRUCK');
                    } else {
                        initSimulation(currentCargoData.id, rejectStageTarget, currentSystemDashboard);
                    }
                });
            } else {
                Swal.fire({
                    title: res.already_returned ? 'Alur Kargo Sudah Ditutup (Retur)' : 'Peringatan Operasional!',
                    text: res.message,
                    icon: res.already_returned ? 'info' : 'error',
                    background: '#ffffff',
                    color: '#0F2942',
                    confirmButtonColor: '#1E4E79',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                });
            }
        }
    })
    .catch(err => Swal.fire({
        title: 'Error',
        text: 'Gagal memproses tahap: ' + err,
        icon: 'error',
        background: '#ffffff',
        color: '#0F2942',
        confirmButtonColor: '#1E4E79',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    }))
    .finally(() => {
        simStageInFlight = false;
    });
}

function triggerAutoRun() {
    if (!currentCargoData || simStageInFlight) return;

    Swal.fire({
        title: 'Jalankan Auto-Run Demo?',
        text: 'Sistem akan mengeksekusi Tahap 1 hingga Tahap 7 secara berurutan secara otomatis untuk demonstrasi kepada klien.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#1E4E79',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'Ya, Jalankan Demo!',
        cancelButtonText: 'Batal',
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    }).then(result => {
        if (result.isConfirmed) {
            if (simStageInFlight) return;
            simStageInFlight = true;
            const autoIdempKey = getOrCreateStageIdempKey(currentCargoData, currentCargoData.current_stage || 1, 'AUTORUN');
            Swal.fire({
                title: 'Menjalankan Aliran Data End-to-End...',
                text: 'Memindahkan data melalui 7 tahapan...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); },
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });

            fetch('api/simulate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Idempotency-Key': autoIdempKey
                },
                body: JSON.stringify({
                    cargo_id: currentCargoData.id,
                    action: 'auto_run',
                    idempotency_key: autoIdempKey
                })
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (res.cargo) {
                        currentCargoData = res.cargo;
                    }
                    if (res.payload) {
                        currentMasterPayload = res.payload;
                    }
                    if (res.loadmaster_agent) {
                        currentLoadmasterDecision = res.loadmaster_agent;
                    }
                    if (Array.isArray(res.ulds)) {
                        currentUldsList = res.ulds;
                    }
                    broadcastLiveStageUpdate(currentCargoData, res, 7);
                    const autoLoaded = (res.cargo && res.cargo.status === 'LOADED');
                    Swal.fire({
                        title: autoLoaded ? 'Selesai & Terkirim ke Pesawat!' : 'Simulasi Terhenti di Pemeriksaan Keamanan',
                        text: autoLoaded
                            ? ((res.message || 'Semua 7 tahapan selesai hingga status LOADED.') + ' Membuka Simulasi Live 3D dalam 3 detik...')
                            : (res.message || 'Kargo ditahan di tahap keamanan/timbangan.'),
                        icon: autoLoaded ? 'success' : 'warning',
                        background: '#ffffff',
                        color: '#0F2942',
                        confirmButtonColor: autoLoaded ? '#1E4E79' : '#e11d48',
                        confirmButtonText: autoLoaded ? '🎮 Buka Simulasi Live (All-in-One)' : 'Lihat Detail Tahap',
                        showCancelButton: autoLoaded,
                        cancelButtonText: 'Tetap di Ringkasan 7-Tahap',
                        cancelButtonColor: '#64748b',
                        timer: autoLoaded ? 3000 : undefined,
                        timerProgressBar: autoLoaded,
                        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                    }).then((swRes) => {
                        if (autoLoaded && (swRes.isConfirmed || swRes.dismiss === Swal.DismissReason.timer)) {
                            openLiveSimulationForCargo();
                            return;
                        }
                        initSimulation(currentCargoData.id, res.cargo ? parseInt(res.cargo.current_stage || 7) : 7, currentSystemDashboard);
                    });
                } else {
                    if (res.cargo) currentCargoData = res.cargo;
                    if (res.payload) currentMasterPayload = res.payload;
                    if (res.loadmaster_agent) currentLoadmasterDecision = res.loadmaster_agent;
                    if (Array.isArray(res.ulds)) currentUldsList = res.ulds;
                    const stoppedStage = parseInt(res.failed_stage || (res.cargo && res.cargo.current_stage) || currentStageView || 6, 10);
                    if (res.overload || res.allow_return_to_truck) {
                        Swal.fire({
                            title: 'Auto-Run Terhenti: OVERLOAD ULD!',
                            text: res.message,
                            icon: 'error',
                            background: '#ffffff',
                            color: '#0F2942',
                            showCancelButton: true,
                            confirmButtonColor: '#be123c',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Tolak & Kembalikan Barang ke Truk',
                            cancelButtonText: 'Lihat Tahap ' + stoppedStage,
                            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                        }).then(sw => {
                            if (sw.isConfirmed) {
                                executeStageAction(stoppedStage >= 6 ? 6 : 5, 'RETURN_TO_TRUCK');
                            } else {
                                initSimulation(currentCargoData.id, stoppedStage, currentSystemDashboard);
                            }
                        });
                    } else if (res.already_returned) {
                        Swal.fire({
                            title: 'Kargo Sudah Diretur ke Truk',
                            text: res.message,
                            icon: 'info',
                            background: '#ffffff',
                            color: '#0F2942',
                            showCancelButton: true,
                            confirmButtonColor: '#1E4E79',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Lanjut Verifikasi Truk Berikutnya',
                            cancelButtonText: 'Tutup',
                            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                        }).then(sw => {
                            if (sw.isConfirmed) {
                                switchToNextPendingTruck();
                            } else {
                                initSimulation(currentCargoData.id, stoppedStage, currentSystemDashboard);
                            }
                        });
                    } else {
                        Swal.fire({
                            title: 'Peringatan',
                            text: res.message,
                            icon: 'warning',
                            background: '#ffffff',
                            color: '#0F2942',
                            confirmButtonColor: '#1E4E79',
                            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                        }).then(() => {
                            initSimulation(currentCargoData.id, stoppedStage, currentSystemDashboard);
                        });
                    }
                }
            })
            .catch(err => Swal.fire({
                title: 'Error',
                text: 'Auto-run error: ' + err,
                icon: 'error',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }))
            .finally(() => {
                simStageInFlight = false;
            });
        }
    });
}

function updatePayloadInspector(stage) {
    const c = currentCargoData;
    if (!c) return;

    // Prioritaskan payload terintegrasi dari Master Cargo Document jika tersedia
    if (currentMasterPayload && currentMasterPayload.stages && currentMasterPayload.stages[stage]) {
        currentRequestJson = currentMasterPayload.stages[stage].request_payload;
        currentResponseJson = currentMasterPayload.stages[stage].response_payload;
        displayActivePayload();
        return;
    }

    // Default payload matching stage
    if (stage === 1) {
        currentRequestJson = {
            "event": "TMS_TRUCK_GATE_CHECKIN",
            "data_source": "SINGLE_ENTRY_INPUT_KARGO (ZERO_REENTRY)",
            "filtered_domain": "TMS_TRANSPORT_AND_DOCK_ONLY",
            "booking_code": c.booking_code || "TAS-SLOT-9482",
            "truck": {
                "truck_id": c.truck_arrival_id || "TRK-INBOUND",
                "plate_number": c.truck_plate || "B 9482 KXT",
                "driver": c.driver_name || "Bambang Supriyanto",
                "transporter": c.transporter_company || "PT Indotruck Multimoda Logistik"
            },
            "allocated_dock": c.dock_slot || "DOCK-02",
            "truck_status": c.truck_status || "SCHEDULED",
            "eta_timestamp": c.arrival_time || new Date().toISOString()
        };
        currentResponseJson = {
            "status": "200_OK",
            "message": "Slot dock terkonfirmasi dari Input Kargo dan reservasi aktif di gerbang TMS",
            "gate_access_token": "GATE-CLR-88192"
        };
    } else if (stage === 2) {
        currentRequestJson = {
            "event_type": "RFID_AIDC_GATE_SCAN",
            "device_id": "SCANNER-GATE-CONVEYOR-01",
            "hardware_specs": {
                "type": "High-Speed Barcode/RFID Tunnel Scanner",
                "antenna": "UHF Impinj Indy R2000 865-868MHz",
                "conveyor_speed": "2.5 m/s",
                "ip_rating": "IP65"
            },
            "gs1_data": {
                "ai_00_sscc": c.sscc,
                "ai_01_gtin": c.gtin,
                "ai_10_batch_no": c.batch_no,
                "ai_17_expiry_date": c.expiry_date,
                "quantity_koli": parseInt(c.quantity)
            },
            "scanned_at": new Date().toISOString()
        };
        currentResponseJson = {
            "status": "200_OK",
            "message": "Tag SSCC berhasil diidentifikasi dan dikirim ke CMS",
            "cms_ingest_token": "CMS-TOKEN-84A1C9",
            "next_action": "CMS_REGISTRATION"
        };
    } else if (stage === 3) {
        currentRequestJson = {
            "event_type": "CMS_AWB_MATCHING",
            "action": "VALIDATE_ELECTRONIC_AIR_WAYBILL",
            "e_awb_number": c.awb_number,
            "matched_sscc": c.sscc,
            "shipment_details": {
                "shipper": c.shipper,
                "consignee": c.consignee,
                "commodity": c.description,
                "commodity_class": c.commodity_type,
                "declared_pieces": parseInt(c.quantity),
                "declared_weight_kg": parseFloat(c.declared_weight_kg),
                "origin": "CGK",
                "destination": "DPS"
            },
            "timestamp": new Date().toISOString()
        };
        currentResponseJson = {
            "status": "200_OK",
            "cms_status": "AWB_VERIFIED",
            "routing_instruction": "MOVE_TO_AVSEC_XRAY_LANE_02",
            "priority_level": c.commodity_type === 'PHARMA' ? "URGENT_COLD_CHAIN" : "STANDARD"
        };
    } else if (stage === 4) {
        const isSuspect = c.status === 'SUSPECT';
        currentRequestJson = {
            "event_type": "SECURITY_SCREENING_EVALUATION",
            "cargo_id": c.id,
            "awb_number": c.awb_number,
            "scanner_id": "XRAY-DUALVIEW-01",
            "tunnel_dimensions": "180 cm x 180 cm",
            "penetration_steel": "80 mm",
            "inspection_result": isSuspect ? "SUSPECT" : "CLEARED",
            "inspector_badge": "AVSEC-OPR-07",
            "csd_certificate": isSuspect ? null : "CSD-ID-20260926-4412",
            "timestamp": new Date().toISOString()
        };
        currentResponseJson = {
            "status": isSuspect ? "403_FORBIDDEN" : "200_OK",
            "security_clearance": isSuspect ? "SUSPECT" : "CLEARED",
            "action_required": isSuspect ? "HOLD_AND_ISOLATE_CARGO" : "PROCEED_TO_WEIGHING_STATION",
            "alert_triggered": isSuspect
        };
    } else if (stage === 5) {
        const declared = parseFloat(c.declared_weight_kg || 150.0);
        const actual = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : declared;
        const diff = +(actual - declared).toFixed(2);
        const diffPct = declared > 0 ? ((diff / declared) * 100).toFixed(2) : '0.00';
        const maxTol = +(declared * 0.05).toFixed(2);
        const isWithinTol = declared > 0 ? (Math.abs(diff / declared) <= 0.05) : true;
        const isHea = (declared >= 150.0 || actual >= 150.0);

        currentRequestJson = {
            "event_type": "CARGO_WEIGHT_ACQUISITION",
            "device_id": "SCALE-FLOOR-ULD-01",
            "device_specs": {
                "platform": "3.5m x 2.5m Steel Floor Scale",
                "max_capacity_ton": 15,
                "accuracy_kg": 1.0,
                "oiml_class": "OIML R76 Class III",
                "sensor_protection": "IP68 Hermetic Load Cells"
            },
            "weight_data": {
                "cargo_id": c.id,
                "awb_number": c.awb_number,
                "declared_gross_weight_kg": declared,
                "actual_scale_weight_kg": actual,
                "discrepancy_kg": diff,
                "discrepancy_percent": `${diffPct}%`,
                "iata_tolerance_limit": `±5.00% (Maks ±${maxTol} kg)`,
                "tolerance_status": isWithinTol ? "PASSED_WITHIN_TOLERANCE" : "EXCEEDED_TOLERANCE_WARNING",
                "iata_special_handling": isHea ? "HEA (Heavy Cargo >=150kg)" : "GEN (General Cargo)"
            },
            "flight_loading_criteria": {
                "uld_type": c.uld_type || "AKE",
                "max_net_payload_kg": (c.uld_type === 'PMC') ? 6690.0 : 1513.0,
                "max_uld_gross_weight_kg": parseFloat(c.uld_max_weight || (c.uld_type === 'PMC' ? 6800.0 : 1588.0)),
                "aircraft_type": `${c.aircraft_type || 'Boeing 737-800F'} (${c.flight_number || 'GA-707'})`,
                "criteria_status": actual <= ((c.uld_type === 'PMC') ? 6690.0 : 1513.0) ? `APPROVED_FOR_${c.uld_type || 'AKE'}_LOADING` : "REQUIRES_PMC_OR_BREAKBULK"
            },
            "weighed_at": new Date().toISOString()
        };
        currentResponseJson = {
            "status": "200_OK",
            "message": isWithinTol 
                ? "Data berat aktual terverifikasi dalam batas toleransi IATA (±5%). Siap untuk ULD build-up." 
                : "Peringatan: Selisih berat aktual melebihi batas toleransi IATA (±5%). Amandemen e-AWB (CCA) diterbitkan, berat fisik disinkronkan ke Weight & Balance.",
            "allow_uld_buildup": true,
            "document_amendment_required": !isWithinTol,
            "criteria_result": isWithinTol ? "PASSED_WITHIN_TOLERANCE" : "DISCREPANCY_FLAGGED_PASSED_PHYSICAL"
        };
    } else if (stage === 6) {
        const netCargo = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : parseFloat(c.declared_weight_kg || 150.0);
        const uldTypeCode = (c.uld_type || 'AKE').toUpperCase();
        const tareWeight = (uldTypeCode === 'PMC') ? 110.0 : 75.0;
        const grossWeight = +(netCargo + tareWeight).toFixed(2);
        const maxCapacity = parseFloat(c.uld_max_weight || (uldTypeCode === 'PMC' ? 6800.0 : 1588.0));
        const isOverload = grossWeight > maxCapacity;
        const utilPct = +((grossWeight / maxCapacity) * 100).toFixed(1);
        const commType = (c.commodity_type || 'GENERAL').toUpperCase();
        const thermalZone = commType === 'PHARMA' ? 'COLD_STORAGE_PHARMA_2_8C' : (commType === 'PERISHABLE' ? 'CHILLER_BAY_4_10C' : 'AMBIENT_HIGHBAY');

        currentRequestJson = {
            "event_type": "ULD_CONSOLIDATION_AND_LOAD_PLANNING",
            "cargo_id": c.id,
            "target_uld": {
                "uld_code": c.uld_code || "AKE-12345-GA",
                "uld_type": uldTypeCode,
                "tare_weight_kg": tareWeight,
                "net_cargo_weight_kg": netCargo,
                "gross_uld_weight_kg": grossWeight,
                "max_certified_capacity_kg": maxCapacity,
                "utilization_percent": utilPct,
                "structural_status": isOverload ? `OVERLOAD_EXCEEDS_${uldTypeCode}_LIMIT` : `COMPLIANT_WITHIN_${uldTypeCode}_LIMIT`
            },
            "weight_and_balance_engine": {
                "aircraft": c.aircraft_type || "Boeing 737-800F",
                "assigned_compartment": c.compartment || (uldTypeCode === 'PMC' ? "MAIN-DECK-01" : "AFT-LOWER-1"),
                "center_of_gravity_index": (currentLoadmasterDecision && currentLoadmasterDecision.cg_mac) ? currentLoadmasterDecision.cg_mac : 28.4,
                "cg_safety_envelope": "18.0% - 34.0% MAC",
                "within_safety_envelope": true,
                "floor_load_limit_status": "WITHIN_STRUCTURAL_LIMIT"
            },
            "wcs_mhe_execution": {
                "wcs_controller": "WCS-PLC-ASRS-01",
                "actuator": "ETV (Elevating Transfer Vehicle) & AS-RS ULD Rack",
                "thermal_zone": thermalZone,
                "rack_cell_assigned": `ASRS-${uldTypeCode.slice(0, 3)}-${String(c.id || '01').slice(-2)}`,
                "plc_command": "PUTAWAY_ULD_TO_AIRSIDE_STAGING",
                "conveyor_transfer_status": "STORED_IN_ASRS_AWAITING_DEPARTURE"
            },
            "timestamp": new Date().toISOString()
        };
        currentResponseJson = {
            "status": isOverload ? "422_OVERLOAD_WARNING" : "200_OK",
            "message": isOverload 
                ? `Beban gross ULD (${grossWeight} kg) melebihi batas struktural kontainer ${uldTypeCode} (${maxCapacity} kg). Diperlukan pengalihan ke palet PMC!` 
                : `Kargo berhasil dikonsolidasikan ke dalam kontainer ULD ${c.uld_code || 'AKE-12345-GA'} (Gross: ${grossWeight} kg) dan disimpan di rack AS/RS (${thermalZone}).`,
            "load_position_locked": !isOverload
        };
    } else if (stage === 7) {
        const isLoaded = (c.status === 'LOADED');
        const cargoWt = parseFloat(c.actual_weight_kg || c.declared_weight_kg || 150.0);
        const declaredWt7 = parseFloat(c.declared_weight_kg || cargoWt);
        const uldType7 = (c.uld_type || 'AKE').toUpperCase();
        const tareWt7 = (uldType7 === 'PMC') ? 110.0 : 75.0;
        const grossUld = +(cargoWt + tareWt7).toFixed(1);
        const flightNum = c.flight_number || "GA-707";
        const dest = c.flight_destination || "DPS";
        const comm7 = (c.commodity_type || 'GENERAL').toUpperCase();
        const isIntl = isInternationalCargoRouteJs(dest, flightNum, c.consignee || '');
        const devRatio = declaredWt7 > 0 ? Math.abs(cargoWt - declaredWt7) / declaredWt7 : 0;
        const needsCca = devRatio > 0.05;
        const mS7Req = (currentMasterPayload && currentMasterPayload.stages && currentMasterPayload.stages['7'] && currentMasterPayload.stages['7'].request_payload) ? currentMasterPayload.stages['7'].request_payload : null;
        const erpTotalIdr = (mS7Req && mS7Req.erp_finance_settlement && mS7Req.erp_finance_settlement.total_amount_idr)
            ? mS7Req.erp_finance_settlement.total_amount_idr
            : Math.round((cargoWt * 1850) + (comm7 === 'PHARMA' ? 350000 : 0));
        const ceisaRef = (mS7Req && mS7Req.customs_ceisa_40 && mS7Req.customs_ceisa_40.document_number)
            ? mS7Req.customs_ceisa_40.document_number
            : ((isIntl ? 'NPE-CEISA4-' : 'REL-DOM-') + new Date().toISOString().slice(0, 10).replace(/-/g, '') + '-' + (String(c.id || '').slice(-5) || '00001'));
        const erpInv = (mS7Req && mS7Req.erp_finance_settlement && mS7Req.erp_finance_settlement.invoice_number)
            ? mS7Req.erp_finance_settlement.invoice_number
            : `INV-ERP-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${String(c.id || '').slice(-5) || '00001'}`;

        currentRequestJson = {
            "event_type": "FLIGHT_MANIFEST_FINALIZATION",
            "flight_manifest_id": `FL-${flightNum.replace(/[^A-Z0-9]/g, '')}-2026`,
            "flight_number": flightNum,
            "loadsheet_number": `LS-${flightNum.replace(/[^A-Z0-9]/g, '')}-${(new Date()).toISOString().slice(0, 10).replace(/-/g, '')}`,
            "aircraft_type": c.aircraft_type || "Boeing 737-800F",
            "route": `CGK -> ${dest}`,
            "loaded_uld_list": [
                {
                    "uld_code": c.uld_code || "AKE-12345-GA",
                    "final_weight_kg": grossUld,
                    "contains_cargo_awb": c.awb_number,
                    "ramp_loading_status": isLoaded ? "TRANSFERRED_TO_AIRCRAFT_BELLY" : "PENDING_RAMP_LOADING"
                }
            ],
            "total_cargo_payload_kg": grossUld,
            "customs_ceisa_40": {
                "portal": isIntl ? "CEISA 4.0 Bea Cukai RI (Ekspor/Impor)" : "Domestik Non-Kepabeanan",
                "document_type": isIntl ? "NPE / PEB Export Clearance" : "DO / CSD Domestic Clearance",
                "customs_ref_number": ceisaRef,
                "customs_status": isIntl ? "SPPB_NPE_GRANTED" : "EXEMPT_DOMESTIC_VERIFIED"
            },
            "erp_finance_settlement": {
                "erp_system": "SAP S/4HANA & E-Billing Cargo",
                "invoice_number": erpInv,
                "chargeable_weight_kg": cargoWt,
                "e_cca_adjustment_required": needsCca,
                "total_charges_idr": erpTotalIdr,
                "settlement_status": isLoaded ? "POSTED_AUTO_INVOICE" : "READY_FOR_POSTING"
            },
            "departure_clearance": isLoaded ? "APPROVED" : "PENDING",
            "timestamp": new Date().toISOString()
        };
        currentResponseJson = {
            "status": isLoaded ? "200_OK_DISPATCHED" : "PENDING_EXECUTION",
            "ceisa_customs_ref": ceisaRef,
            "erp_invoice_id": erpInv,
            "erp_total_idr": erpTotalIdr,
            "e_cca_triggered": needsCca,
            "message": isLoaded
                ? `SELESAI & TERKIRIM: Manifes ${flightNum} terbit, CEISA 4.0 (${ceisaRef}) & Auto-Invoice ERP (${erpInv}) tercatat.`
                : "Menunggu eksekusi Tahap 7 untuk penerbitan manifes final & pemuatan ke pesawat.",
            "delivery_status": isLoaded ? "SENT_TO_COCKPIT_AND_LOADED" : "PENDING_DISPATCH",
            "electronic_loadsheet_status": isLoaded ? "SENT_TO_COCKPIT_EFB" : "DRAFT_AWAITING_DISPATCH",
            "aircraft_ramp_status": isLoaded ? "LOADED_AND_READY_FOR_PUSHBACK" : "AWAITING_FINAL_DISPATCH",
            "workflow_completed": isLoaded
        };
    }

    displayActivePayload();
}

function switchPayloadTab(tab) {
    activePayloadTab = tab;
    const reqBtn = document.getElementById('tabBtnRequest');
    const resBtn = document.getElementById('tabBtnResponse');
    const masBtn = document.getElementById('tabBtnMaster');

    const activeClass = 'flex-1 py-1.5 px-2 rounded-lg text-xs font-bold bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] shadow-sm transition-all flex items-center justify-center cursor-pointer';
    const inactiveClass = 'flex-1 py-1.5 px-2 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:text-slate-800 border border-gray-200 transition-all flex items-center justify-center cursor-pointer';

    if (reqBtn) reqBtn.className = (tab === 'request') ? activeClass : inactiveClass;
    if (resBtn) resBtn.className = (tab === 'response') ? activeClass : inactiveClass;
    if (masBtn) masBtn.className = (tab === 'master') ? activeClass : inactiveClass;

    displayActivePayload();
}

function displayActivePayload() {
    const display = document.getElementById('jsonPayloadDisplay');
    if (!display) return;
    let targetObj = currentRequestJson;
    if (activePayloadTab === 'response') {
        targetObj = currentResponseJson;
    } else if (activePayloadTab === 'master') {
        targetObj = currentMasterPayload || {
            "cargo_payload_id": currentCargoData ? ('CMP-' + currentCargoData.id) : "CMP-CGO",
            "message": "Memuat Master JSON Payload kargo..."
        };
    }
    display.textContent = JSON.stringify(targetObj, null, 2);
}

function copyPayloadToClipboard() {
    const text = document.getElementById('jsonPayloadDisplay').textContent;
    navigator.clipboard.writeText(text).then(() => {
        Swal.fire({
            toast: true,
            position: 'top-end',
            title: 'JSON berhasil disalin ke clipboard!',
            icon: 'success',
            showConfirmButton: false,
            timer: 2000,
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
        });
    });
}

function renderAuditTimeline(logs) {
    const container = document.getElementById('auditTimelineContainer');
    document.getElementById('logCountBadge').textContent = `${logs ? logs.length : 0} Record`;

    if (!logs || logs.length === 0) {
        container.innerHTML = '<p class="text-slate-400 text-xs text-center py-4">Belum ada log transaksi.</p>';
        return;
    }

    let html = '';
    logs.forEach(log => {
        const timeStr = new Date(log.timestamp).toLocaleTimeString();
        const code = parseInt(log.http_status || 200, 10);
        const isErr5xx = code >= 500;
        const isWarn4xx = code >= 400 && code < 500;
        const dotClass = isErr5xx ? 'bg-rose-600' : (isWarn4xx ? 'bg-amber-500' : 'bg-[#1E4E79]');
        const httpClass = isErr5xx
            ? 'font-mono text-rose-700 font-bold bg-rose-50 px-2 py-0.5 rounded border border-rose-200'
            : (isWarn4xx
                ? 'font-mono text-amber-800 font-bold bg-amber-50 px-2 py-0.5 rounded border border-amber-200'
                : 'font-mono text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200');
        const idempTag = (log.id && String(log.id).startsWith('LOG-IDEMP-'))
            ? '<span class="ml-1.5 text-[9px] font-mono px-1.5 py-0.5 rounded bg-sky-50 text-[#1E4E79] border border-sky-200 font-bold">IDEMPOTENT</span>'
            : '';

        html += `
            <div class="p-3 rounded-xl bg-slate-50 border border-gray-200 text-xs hover:border-[#A1D0F7] transition-colors">
                <div class="flex items-center justify-between mb-1">
                    <span class="font-bold text-[#0F2942] flex items-center">
                        <span class="w-2 h-2 rounded-full ${dotClass} mr-2"></span>
                        Tahap ${log.stage}: ${log.stage_name}${idempTag}
                    </span>
                    <span class="text-[10px] font-mono text-slate-400 font-semibold">${timeStr}</span>
                </div>
                <p class="text-[11.5px] text-slate-600 pl-4">${log.action}</p>
                <div class="mt-1.5 flex items-center justify-between text-[10px] text-slate-500 pl-4">
                    <span>HW: <strong class="text-slate-700 font-semibold">${log.hardware_device}</strong></span>
                    <span class="${httpClass}">HTTP ${log.http_status}</span>
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

// =========================================================================
// SYSTEM DASHBOARD SWITCHER & SPECIALIZED OPERATIONAL RENDERERS
// (TMS, CMS, AVSEC System, Load & Balance / Load Planning System)
// =========================================================================

function switchSystemDashboard(systemKey, updateUrl = true) {
    const validKeys = ['all', 'tms', 'cms', 'avsec', 'load_balance', 'flight_dispatch'];
    if (!validKeys.includes(systemKey)) systemKey = 'all';
    currentSystemDashboard = systemKey;

    // Toggle button active styles
    validKeys.forEach(k => {
        const btn = document.getElementById(`tabBtn-${k}`);
        if (btn) {
            const pill = btn.querySelector('span:last-child');
            if (k === systemKey) {
                btn.className = 'system-tab-btn flex-shrink-0 whitespace-nowrap px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] text-[#0F2942] border border-white/80 shadow-md shadow-[#1E4E79]/15 cursor-pointer';
                if (pill) pill.className = 'text-[9px] px-2 py-0.5 rounded-full bg-white/80 text-[#0F2942] border border-white font-extrabold tracking-wide uppercase';
            } else {
                btn.className = 'system-tab-btn flex-shrink-0 whitespace-nowrap px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200 cursor-pointer';
                if (pill) pill.className = 'text-[9px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-extrabold';
            }
        }

        // Toggle view visibility
        const viewEl = document.getElementById(`view-system-${k}`);
        if (viewEl) {
            if (k === systemKey) {
                viewEl.classList.remove('hidden');
            } else {
                viewEl.classList.add('hidden');
            }
        }
    });

    // Update breadcrumb label
    const indicatorText = document.getElementById('activeSystemIndicatorText');
    if (indicatorText) {
        const labelMap = {
            'all': 'Alur Terpadu End-to-End',
            'tms': 'Transport Management System & TAS Gate',
            'cms': 'Cargo Management System & Inbound AIDC',
            'avsec': 'Aviation Security & Screening',
            'load_balance': 'Load & Balance — Smart Scale & ULD Build-Up',
            'flight_dispatch': 'Flight Dispatch, CEISA 4.0 & ERP Settlement'
        };
        indicatorText.textContent = labelMap[systemKey] || 'Alur Terpadu End-to-End';
    }

    // Update URL query string without reloading page
    if (updateUrl && window.history && window.history.replaceState) {
        const url = new URL(window.location);
        url.searchParams.set('system', systemKey);
        window.history.replaceState({}, '', url);
    }

    // Sembunyikan banner komoditas/berat/SSCC saat berada di Dashboard TMS murni (khusus data transportasi)
    const cargoHeader = document.getElementById('cargoHeaderCard');
    if (cargoHeader) {
        if (systemKey === 'tms') {
            cargoHeader.classList.add('hidden');
        } else {
            cargoHeader.classList.remove('hidden');
        }
    }

    // Refresh data in specialized views
    if (currentCargoData) {
        renderTMSDashboard(currentCargoData, currentTmsData, recentTrucksList, totalTrucksCount);
        renderCMSDashboard(currentCargoData);
        renderAVSECDashboard(currentCargoData);
        renderLoadBalanceDashboard(currentCargoData);
        renderFlightDispatchDashboard(currentCargoData);
    }
}

function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

let dockLiveState = {
    'DOCK-01': { occupied: false, isActiveCargoDock: false, plate: null, driver: null, transporter: null, bookingCode: null, truckId: null, status: 'Standby Leveler', arrivalTime: null },
    'DOCK-02': { occupied: false, isActiveCargoDock: false, plate: null, driver: null, transporter: null, bookingCode: null, truckId: null, status: 'Standby Leveler', arrivalTime: null },
    'DOCK-03': { occupied: false, isActiveCargoDock: false, plate: null, driver: null, transporter: null, bookingCode: null, truckId: null, status: 'Standby Leveler', arrivalTime: null }
};

function getTmsStatusBadgeClass(status) {
    switch (String(status || 'SCHEDULED').toUpperCase()) {
        case 'ARRIVED':
            return 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 text-[#1E4E79] border border-sky-200';
        case 'UNLOADING':
            return 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200';
        case 'COMPLETED':
            return 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200';
        case 'SCHEDULED':
        default:
            return 'px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200';
    }
}

function getResolvedTmsData(c = currentCargoData, tmsData = currentTmsData) {
    if (tmsData && typeof tmsData === 'object') {
        return {
            truck_id: tmsData.truck_id || (c ? c.truck_arrival_id : null) || '-',
            truck_plate: tmsData.truck_plate || (c ? c.truck_plate : null) || '-',
            driver_name: tmsData.driver_name || (c ? c.driver_name : null) || '-',
            transporter_company: tmsData.transporter_company || (c ? c.transporter_company : null) || '-',
            dock_slot: tmsData.dock_slot || (c ? c.dock_slot : null) || 'DOCK-02',
            booking_code: tmsData.booking_code || (c ? c.booking_code : null) || '-',
            arrival_time: tmsData.arrival_time || (c ? c.arrival_time : null) || '-',
            status: tmsData.truck_status || tmsData.status || (c ? c.truck_status : null) || ((c && parseInt(c.current_stage || 1) >= 2) ? 'ARRIVED' : 'SCHEDULED')
        };
    }
    if (!c) {
        return {
            truck_id: '-',
            truck_plate: '-',
            driver_name: '-',
            transporter_company: '-',
            dock_slot: 'DOCK-02',
            booking_code: '-',
            arrival_time: '-',
            status: 'SCHEDULED'
        };
    }
    return {
        truck_id: c.truck_arrival_id || '-',
        truck_plate: c.truck_plate || '-',
        driver_name: c.driver_name || '-',
        transporter_company: c.transporter_company || '-',
        dock_slot: c.dock_slot || 'DOCK-02',
        booking_code: c.booking_code || '-',
        arrival_time: c.arrival_time || '-',
        status: c.truck_status || (parseInt(c.current_stage || 1) >= 2 ? 'ARRIVED' : 'SCHEDULED')
    };
}

function buildDockLiveState(trucksList = recentTrucksList, activeTms = null) {
    const docks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    const state = {};
    docks.forEach(d => {
        state[d] = {
            occupied: false,
            isActiveCargoDock: false,
            plate: null,
            driver: null,
            transporter: null,
            bookingCode: null,
            truckId: null,
            status: 'Standby Leveler',
            arrivalTime: null
        };
    });

    // Isi dock berdasarkan antrean armada aktif dari database (ARRIVED / UNLOADING)
    if (Array.isArray(trucksList)) {
        trucksList.forEach(trk => {
            const slot = trk.dock_slot;
            if (!slot || !state[slot]) return;
            const st = String(trk.status || '').toUpperCase();
            if ((st === 'ARRIVED' || st === 'UNLOADING') && !state[slot].occupied) {
                state[slot] = {
                    occupied: true,
                    isActiveCargoDock: Boolean(activeTms && (trk.id === activeTms.truck_id || slot === activeTms.dock_slot)),
                    plate: trk.truck_plate || '-',
                    driver: trk.driver_name || '-',
                    transporter: trk.transporter_company || '-',
                    bookingCode: trk.booking_code || '-',
                    truckId: trk.id || '-',
                    status: st,
                    arrivalTime: trk.arrival_time || null
                };
            }
        });
    }

    // Pastikan alokasi dock armada aktif selalu terefleksi
    if (activeTms && activeTms.dock_slot && state[activeTms.dock_slot]) {
        const slot = activeTms.dock_slot;
        const activeStatus = String(activeTms.status || 'SCHEDULED').toUpperCase();
        const isPhysicallyInDock = (activeStatus === 'ARRIVED' || activeStatus === 'UNLOADING');
        state[slot] = {
            occupied: isPhysicallyInDock,
            isActiveCargoDock: true,
            plate: activeTms.truck_plate || '-',
            driver: activeTms.driver_name || '-',
            transporter: activeTms.transporter_company || '-',
            bookingCode: activeTms.booking_code || '-',
            truckId: activeTms.truck_id || '-',
            status: activeStatus,
            arrivalTime: activeTms.arrival_time || null
        };
    }

    dockLiveState = state;
    return state;
}

function renderDockCards(activeTms = null) {
    const tms = activeTms || getResolvedTmsData();
    const dockSourceList = hasActiveDockSnapshot ? activeDockTrucks : recentTrucksList;
    const state = buildDockLiveState(dockSourceList, tms);
    const docks = ['DOCK-01', 'DOCK-02', 'DOCK-03'];
    const selectedSlot = tms.dock_slot || 'DOCK-02';

    let occupiedCount = 0;
    let availableCount = 0;

    docks.forEach(d => {
        const info = state[d];
        const card = document.getElementById(`dock-card-${d}`);
        const icon = document.getElementById(`dock-icon-${d}`);
        const plate = document.getElementById(`dock-plate-${d}`);
        const status = document.getElementById(`dock-status-${d}`);
        const badge = document.getElementById(`dock-badge-${d}`);
        const sub = document.getElementById(`dock-sub-${d}`);
        if (!card) return;

        const titleSpan = card.querySelector('div > span:first-child') || card.querySelector('span:first-child');

        if (d === selectedSlot) {
            const st = String(tms.status || 'SCHEDULED').toUpperCase();
            if (st === 'ARRIVED' || st === 'UNLOADING') {
                occupiedCount++;
            } else {
                availableCount++;
            }

            card.className = 'p-3.5 rounded-xl border-2 border-[#A1D0F7] bg-sky-50/70 text-center transition-all shadow-md ring-2 ring-sky-400/30 cursor-pointer relative overflow-hidden group select-none';
            card.title = `Alokasi armada aktif ${tms.truck_plate} (${st}). Klik untuk lihat detail TMS.`;
            if (titleSpan) titleSpan.className = 'text-[10px] font-bold text-[#1E4E79] uppercase font-mono';
            if (badge) {
                badge.className = 'text-[8.5px] px-1.5 py-0.5 rounded font-extrabold uppercase bg-sky-100 text-[#1E4E79] border border-sky-300';
                badge.textContent = st === 'SCHEDULED' ? 'BOOKED' : (st === 'COMPLETED' ? 'SELESAI' : 'AKTIF');
            }
            if (icon) {
                icon.className = st === 'COMPLETED'
                    ? 'my-2 text-2xl text-emerald-600 group-hover:scale-105 transition-transform'
                    : 'my-2 text-2xl text-[#1E4E79] group-hover:scale-105 transition-transform';
                icon.innerHTML = st === 'COMPLETED' ? '<i class="fa-solid fa-circle-check"></i>' : '<i class="fa-solid fa-truck"></i>';
            }
            if (plate) {
                plate.className = 'text-xs font-black text-[#0F2942] block font-mono truncate';
                plate.textContent = tms.truck_plate || '-';
            }
            if (status) {
                status.className = 'text-[9px] text-sky-800 font-bold block mt-0.5 truncate';
                status.textContent = st === 'SCHEDULED' ? 'Slot Terjadwal (TAS)' : (st === 'UNLOADING' ? 'Sedang Bongkar' : (st === 'COMPLETED' ? 'Bongkar Selesai' : 'Di Gate / Dock'));
            }
            if (sub) {
                sub.textContent = tms.booking_code || 'Klik Info';
            }
        } else if (info.occupied) {
            occupiedCount++;
            card.className = 'p-3.5 rounded-xl border border-rose-300 bg-rose-50/60 text-center transition-all cursor-pointer hover:border-rose-400 hover:shadow-md relative overflow-hidden group select-none';
            card.title = `TERISI - Digunakan oleh ${info.plate}. Klik untuk inspeksi.`;
            if (titleSpan) titleSpan.className = 'text-[10px] font-bold text-rose-800 uppercase font-mono';
            if (badge) {
                badge.className = 'text-[8.5px] px-1.5 py-0.5 rounded font-extrabold uppercase bg-rose-200 text-rose-800 border border-rose-300';
                badge.textContent = 'TERISI';
            }
            if (icon) {
                icon.className = 'my-2 text-2xl text-rose-500 group-hover:scale-105 transition-transform';
                icon.innerHTML = '<i class="fa-solid fa-truck-ramp-box"></i>';
            }
            if (plate) {
                plate.className = 'text-xs font-bold text-rose-950 block font-mono truncate';
                plate.textContent = info.plate || '-';
            }
            if (status) {
                status.className = 'text-[9px] text-rose-700 font-bold block mt-0.5 truncate';
                status.textContent = info.status === 'UNLOADING' ? 'Sedang Bongkar' : 'Tiba di Dock';
            }
            if (sub) {
                sub.textContent = info.bookingCode || 'Klik Info';
            }
        } else {
            availableCount++;
            card.className = 'p-3.5 rounded-xl border-2 border-dashed border-emerald-300 bg-emerald-50/20 text-center transition-all cursor-pointer hover:border-emerald-500 hover:bg-emerald-50 hover:shadow-md relative overflow-hidden group select-none';
            card.title = 'Dock KOSONG - Klik untuk melihat status dock';
            if (titleSpan) titleSpan.className = 'text-[10px] font-bold text-emerald-700 uppercase font-mono';
            if (badge) {
                badge.className = 'text-[8.5px] px-1.5 py-0.5 rounded font-extrabold uppercase bg-emerald-100 text-emerald-700 border border-emerald-200';
                badge.textContent = 'KOSONG';
            }
            if (icon) {
                icon.className = 'my-2 text-2xl text-emerald-500 group-hover:scale-110 transition-transform';
                icon.innerHTML = '<i class="fa-solid fa-circle-check"></i>';
            }
            if (plate) {
                plate.className = 'text-xs font-bold text-emerald-700 block font-mono';
                plate.textContent = 'TERSEDIA';
            }
            if (status) {
                status.className = 'text-[9px] text-emerald-700 font-semibold block mt-0.5';
                status.textContent = 'Standby Leveler';
            }
            if (sub) {
                sub.textContent = 'Siap Alokasi';
            }
        }
    });

    const occBadge = document.getElementById('tms-dock-occupied-badge');
    if (occBadge) occBadge.textContent = `${occupiedCount} Terisi`;
    const availBadge = document.getElementById('tms-dock-available-badge');
    if (availBadge) availBadge.textContent = `${availableCount} Kosong`;
    const sumStat = document.getElementById('tms-dock-summary-stat');
    if (sumStat) sumStat.innerHTML = `${occupiedCount}/3 Terisi <span class="text-xs text-slate-500 font-sans font-normal">${availableCount} Kosong</span>`;
}

function handleDockCardClick(dockSlot) {
    const dockInfo = dockLiveState[dockSlot];
    const tms = getResolvedTmsData();

    if (dockInfo && (dockInfo.occupied || dockInfo.isActiveCargoDock)) {
        Swal.fire({
            title: `Inspeksi ${dockSlot}`,
            html: `
                <div class="text-left text-xs p-3.5 rounded-xl bg-slate-50 border border-gray-200 text-slate-700 space-y-2 mt-2">
                    <div class="flex items-center justify-between pb-1.5 border-b border-gray-200">
                        <span class="text-[#1E4E79] font-extrabold uppercase text-[10px]">Telemetry Dock (Database TMS)</span>
                        <span class="${getTmsStatusBadgeClass(dockInfo.status)}">${escapeHtml(dockInfo.status)}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Nomor Plat Truk:</span>
                        <strong class="font-mono text-[#0F2942]">${escapeHtml(dockInfo.plate || tms.truck_plate)}</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Nama Supir:</span>
                        <span class="font-semibold text-slate-800">${escapeHtml(dockInfo.driver || tms.driver_name)}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Vendor Ekspedisi:</span>
                        <span class="text-slate-700">${escapeHtml(dockInfo.transporter || tms.transporter_company)}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Kode Booking TAS:</span>
                        <span class="font-mono font-bold text-[#1E4E79]">${escapeHtml(dockInfo.bookingCode || tms.booking_code)}</span>
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-slate-500 text-left">Alokasi dock diatur satu kali saat <strong>Input Kargo</strong> (Zero Re-entry Data).</p>
            `,
            icon: 'info',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79',
            confirmButtonText: 'Tutup',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        });
        return;
    }

    Swal.fire({
        toast: true,
        position: 'top-end',
        title: `${dockSlot} Kosong (Standby)`,
        text: 'Slot dock ini tersedia untuk kedatangan armada baru melalui Input Kargo.',
        icon: 'info',
        showConfirmButton: false,
        timer: 2000,
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
    });
}

function updateTMSJsonPayload(tmsInput = null) {
    if (!currentCargoData) return;
    const tms = tmsInput || getResolvedTmsData();
    const occupiedDocks = [];
    const vacantDocks = [];
    ['DOCK-01', 'DOCK-02', 'DOCK-03'].forEach(d => {
        if (dockLiveState[d] && dockLiveState[d].occupied) {
            occupiedDocks.push(d);
        } else {
            vacantDocks.push(d);
        }
    });

    const tmsJson = {
        "event_type": "TMS_TRUCK_GATE_SYNCHRONIZATION",
        "source": "SINGLE_ENTRY_INPUT_KARGO",
        "truck_id": tms.truck_id,
        "truck_plate": tms.truck_plate,
        "driver_name": tms.driver_name,
        "transporter_company": tms.transporter_company,
        "dock_slot": tms.dock_slot,
        "booking_code": tms.booking_code,
        "arrival_time": tms.arrival_time,
        "tas_booking_status": tms.status,
        "gate_barrier_status": (tms.status && tms.status !== 'SCHEDULED') ? "BARRIER_OPENED" : "STANDBY_AWAITING_GATE",
        "dock_allocation_check": {
            "selected_dock": tms.dock_slot,
            "occupied_docks": occupiedDocks,
            "vacant_docks": vacantDocks
        },
        "hardware_specs": {
            "rfid_gate_reader": "TMS UHF Long-Range RFID Reader (902-928 MHz)",
            "barrier_gate": "High-Speed Boom Barrier (1.2s opening speed)",
            "dock_leveler": "Hydraulic Pit Leveler 10-Ton Capacity"
        },
        "timestamp": new Date().toISOString()
    };
    const tmsDisp = document.getElementById('tmsPayloadDisplay');
    if (tmsDisp) tmsDisp.textContent = JSON.stringify(tmsJson, null, 2);
}

function updateTmsFilterCountsUI() {
    const counts = tmsQueueState.statusCounts || {};
    ['ALL', 'SCHEDULED', 'ARRIVED', 'UNLOADING', 'COMPLETED'].forEach(key => {
        const cntEl = document.getElementById(`tms-cnt-${key}`);
        if (cntEl && typeof counts[key] === 'number') {
            cntEl.textContent = `(${counts[key]})`;
        }
        const btnEl = document.querySelector(`[data-tms-filter="${key}"]`);
        if (btnEl) {
            const isAct = (tmsQueueState.status === key);
            btnEl.className = isAct
                ? 'tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] text-[#0F2942] border border-transparent transition-all cursor-pointer shadow-xs'
                : 'tms-filter-btn px-2.5 py-1 rounded-lg font-bold bg-slate-50 text-slate-600 hover:bg-sky-50 hover:text-[#1E4E79] border border-gray-200 transition-all cursor-pointer';
        }
    });
}

function loadTmsQueuePage(targetPage = 1) {
    const safePage = Math.max(1, targetPage);
    const params = new URLSearchParams({
        action: 'tms_queue',
        page: String(safePage),
        limit: String(tmsQueueState.limit || '15'),
        status: tmsQueueState.status || 'ALL',
        search: tmsQueueState.search || ''
    });

    fetch(`api/cargo.php?${params.toString()}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success) return;
            applyTmsPayloadFromResponse(res, (res.tms_trucks || []).length);
            renderTmsTruckQueueTable(recentTrucksList, totalTrucksCount);
            renderDockCards();
        })
        .catch(err => console.warn('TMS queue load error:', err));
}

function setTmsStatusFilter(statusKey) {
    tmsQueueState.status = statusKey || 'ALL';
    tmsQueueState.page = 1;
    updateTmsFilterCountsUI();
    loadTmsQueuePage(1);
}

function handleTmsSearchInput(val) {
    tmsQueueState.search = String(val || '').trim();
    tmsQueueState.page = 1;
    clearTimeout(tmsSearchTimer);
    tmsSearchTimer = setTimeout(() => loadTmsQueuePage(1), 220);
}

function changeTmsQueueLimit(val) {
    tmsQueueState.limit = String(val || '15');
    tmsQueueState.page = 1;
    loadTmsQueuePage(1);
}

function renderTmsTruckQueueTable(trucksList = [], totalCount = null) {
    const tbody = document.getElementById('tmsTruckArrivalsTbody');
    const countBadge = document.getElementById('tms-truck-count-badge');
    const totalKpi = document.getElementById('tms-total-trucks-kpi');
    const rangeInfo = document.getElementById('tms-queue-range-info');
    const pageInd = document.getElementById('tms-page-indicator');
    const prevBtn = document.getElementById('tms-page-prev');
    const nextBtn = document.getElementById('tms-page-next');

    const resolvedTotalAll = typeof totalCount === 'number' ? totalCount : (tmsQueueState.totalAll || trucksList.length);
    const resolvedFiltered = (typeof tmsQueueState.totalFiltered === 'number' && (tmsQueueState.status !== 'ALL' || tmsQueueState.search !== '' || tmsQueueState.totalFiltered > 0))
        ? tmsQueueState.totalFiltered
        : resolvedTotalAll;
    const shownCount = Array.isArray(trucksList) ? trucksList.length : 0;
    const page = Math.max(1, tmsQueueState.page || 1);
    const totalPages = Math.max(1, tmsQueueState.totalPages || 1);
    const limNum = tmsQueueState.limit === 'all' ? Math.max(1, resolvedFiltered) : (parseInt(tmsQueueState.limit, 10) || 15);
    const startIdx = shownCount > 0 ? ((page - 1) * limNum) + 1 : 0;
    const endIdx = shownCount > 0 ? (startIdx + shownCount - 1) : 0;

    if (countBadge) {
        countBadge.textContent = (resolvedFiltered !== resolvedTotalAll)
            ? `Menampilkan ${shownCount} dari ${resolvedFiltered} cocok (Total ${resolvedTotalAll} Armada)`
            : `Menampilkan ${shownCount} dari ${resolvedTotalAll} Armada`;
    }
    if (totalKpi) {
        totalKpi.innerHTML = `${resolvedTotalAll} <span class="text-xs text-slate-500 font-sans font-normal">Armada</span>`;
    }
    if (rangeInfo) {
        rangeInfo.textContent = shownCount > 0
            ? `Menampilkan ${startIdx}–${endIdx} dari ${resolvedFiltered} armada`
            : `Tidak ada armada yang sesuai filter`;
    }
    if (pageInd) {
        pageInd.textContent = `Hal ${page} / ${totalPages}`;
    }
    if (prevBtn) prevBtn.disabled = (page <= 1);
    if (nextBtn) nextBtn.disabled = (page >= totalPages);
    updateTmsFilterCountsUI();

    if (!tbody || !Array.isArray(trucksList)) return;
    if (trucksList.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="py-5 text-center text-slate-400 text-xs">Tidak ada armada truk untuk filter saat ini.</td></tr>';
        return;
    }

    tbody.innerHTML = trucksList.map(trk => {
        const isCurrentTruck = currentTmsData && trk.id === currentTmsData.truck_id;
        return `
            <tr class="hover:bg-slate-50/70 transition-colors ${isCurrentTruck ? 'bg-sky-50/50 font-semibold' : ''}">
                <td class="py-2 px-3 font-mono font-bold text-[#0F2942]">${escapeHtml(trk.truck_plate || '-')}</td>
                <td class="py-2 px-3">${escapeHtml(trk.driver_name || '-')}</td>
                <td class="py-2 px-3 text-slate-500">${escapeHtml(trk.transporter_company || '-')}</td>
                <td class="py-2 px-3 font-mono font-bold text-[#1E4E79]">${escapeHtml(trk.dock_slot || '-')}</td>
                <td class="py-2 px-3 font-mono text-[11px] text-slate-500">${escapeHtml(trk.booking_code || '-')}</td>
                <td class="py-2 px-3">
                    <span class="${getTmsStatusBadgeClass(trk.status)}">
                        ${escapeHtml(trk.status || 'SCHEDULED')}
                    </span>
                </td>
            </tr>
        `;
    }).join('');
}

function submitTMSCheckIn() {
    if (simStageInFlight) return;
    if (!currentCargoData) {
        Swal.fire({
            title: 'Data TMS Belum Dimuat',
            text: 'Silakan pilih kargo aktif atau muat ulang halaman.',
            icon: 'error',
            confirmButtonColor: '#1E4E79'
        });
        return;
    }

    const stage = parseInt(currentCargoData.current_stage || 1);
    if (stage >= 2 && currentCargoData.status !== 'REGISTERED') {
        Swal.fire({
            title: 'Gate TMS Sudah Diverifikasi!',
            text: `Armada ini sudah diverifikasi pada Tahap 1 (${currentCargoData.status}). Lanjutkan ke Dashboard CMS untuk proses Tahap 2 & 3.`,
            icon: 'info',
            confirmButtonColor: '#1E4E79',
            confirmButtonText: 'Buka Dashboard CMS',
            showCancelButton: true,
            cancelButtonText: 'Tutup'
        }).then((r) => {
            if (r.isConfirmed) switchSystemDashboard('cms');
        });
        return;
    }

    simStageInFlight = true;
    const tms = getResolvedTmsData();
    const isPendingAutoDock = (!tms.dock_slot || tms.dock_slot === 'PENDING_TMS' || tms.dock_slot === 'AUTO');
    const idempKey = getOrCreateStageIdempKey(currentCargoData, 1, 'TMS_CHECKIN');

    Swal.fire({
        title: 'Scan ANPR & TAS Gate Check-In...',
        text: isPendingAutoDock
            ? `Memvalidasi ${tms.truck_plate} (${tms.booking_code}) & mencari dock kosong di Terminal TMS...`
            : `Memvalidasi kedatangan armada ${tms.truck_plate} di ${tms.dock_slot} (${tms.booking_code})...`,
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        body: JSON.stringify({
            cargo_id: currentCargoData.id,
            stage: 1,
            action: 'advance',
            avsec_decision: 'CLEARED',
            idempotency_key: idempKey
        })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            if (res.cargo) {
                currentCargoData = res.cargo;
                renderCargoHeader(currentCargoData);
            } else {
                currentCargoData.current_stage = 2;
                currentCargoData.status = 'ARRIVED';
            }
            if (res.tms_data) currentTmsData = res.tms_data;
            applyTmsPayloadFromResponse(res);
            if (res.payload) currentMasterPayload = res.payload;
            broadcastLiveStageUpdate(currentCargoData, res, 1);

            const updatedTms = getResolvedTmsData();
            const vmsInfo = res.driver_dispatch_instruction || {};
            const vmsBoardText = vmsInfo.vms_gate_board || `${updatedTms.truck_plate} -> ${updatedTms.dock_slot}`;
            renderTMSDashboard(currentCargoData, updatedTms, recentTrucksList, totalTrucksCount);

            Swal.fire({
                title: 'Gerbang Terbuka · VMS LED Mengarahkan Supir!',
                html: `
                    <div class="text-xs text-left p-3.5 rounded-xl bg-slate-50 border border-gray-200 space-y-2 mt-2">
                        <div class="p-2.5 rounded-lg bg-[#0F2942] text-emerald-300 font-mono text-center font-extrabold tracking-wide border border-slate-700">
                            📺 LED VMS GATE: ${escapeHtml(vmsBoardText)}
                        </div>
                        <div class="flex justify-between items-center pb-1.5 border-b border-gray-200">
                            <span class="text-slate-500 font-bold uppercase text-[10px]">Armada &amp; Dock Alokasi</span>
                            <span class="text-[#0F2942] font-mono font-black text-sm">${escapeHtml(updatedTms.truck_plate)} &rarr; ${escapeHtml(updatedTms.dock_slot)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Nama Supir:</span>
                            <span class="font-bold text-slate-800">${escapeHtml(updatedTms.driver_name)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Vendor Transportasi:</span>
                            <span class="text-slate-700">${escapeHtml(updatedTms.transporter_company)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Kode Booking TAS:</span>
                            <span class="font-mono font-bold text-[#1E4E79]">${escapeHtml(updatedTms.booking_code)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px] pt-1 border-t border-dashed border-gray-200">
                            <span class="text-slate-500">Status Barrier &amp; TAS:</span>
                            <span class="font-bold text-emerald-700">${escapeHtml(updatedTms.status)} / BARRIER OPENED</span>
                        </div>
                    </div>
                    <p class="text-xs text-emerald-700 font-bold mt-3">
                        <i class="fa-solid fa-circle-check mr-1 text-emerald-600"></i>
                        Zero Re-entry aktif! Silakan lanjut ke CMS untuk proses AIDC &amp; e-AWB kargo.
                    </p>
                `,
                icon: 'success',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                confirmButtonText: 'Lanjut ke CMS (Tahap 2 &amp; 3)',
                showCancelButton: true,
                cancelButtonText: 'Tetap di TMS',
                cancelButtonColor: '#94a3b8',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then((result) => {
                initSimulation(currentCargoData.id, 2, result.isConfirmed ? 'cms' : 'tms');
            });
        } else {
            Swal.fire({
                title: 'Gagal Verifikasi!',
                text: res.message || 'Terjadi kesalahan sistem TMS.',
                icon: 'error',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79'
            });
        }
    })
    .catch(err => {
        Swal.fire({
            title: 'Error Sistem',
            text: 'Gagal memproses verifikasi gate TMS: ' + err,
            icon: 'error',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79'
        });
    })
    .finally(() => {
        simStageInFlight = false;
    });
}

function renderTMSDashboard(c, tmsData = currentTmsData, trucksList = recentTrucksList, totalCount = totalTrucksCount) {
    if (!c) return;
    const tms = getResolvedTmsData(c, tmsData);

    const setElText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val || '-';
    };

    setElText('tms-view-plate', tms.truck_plate);
    setElText('tms-view-driver', tms.driver_name);
    const transEl = document.getElementById('tms-view-transporter');
    if (transEl) {
        transEl.textContent = tms.transporter_company || '-';
        transEl.title = tms.transporter_company || '-';
    }
    const isDockPending = (!tms.dock_slot || tms.dock_slot === 'PENDING_TMS' || tms.dock_slot === 'AUTO');
    setElText('tms-view-dock', isDockPending ? 'AUTO TMS (Menunggu Gate)' : tms.dock_slot);
    setElText('tms-view-booking', tms.booking_code);
    setElText('tms-view-truck-id', tms.truck_id);
    setElText('tms-view-arrival', tms.arrival_time);

    const statusEl = document.getElementById('tms-view-status');
    if (statusEl) {
        statusEl.textContent = tms.status;
        statusEl.className = getTmsStatusBadgeClass(tms.status) + ' mt-0.5 inline-block';
    }

    const stage = parseInt(c.current_stage || 1);
    const gateVerified = (stage >= 2 || (tms.status && tms.status !== 'SCHEDULED'));

    const vmsTxtEl = document.getElementById('tms-driver-vms-text');
    const vmsBdgEl = document.getElementById('tms-driver-vms-badge');
    if (vmsTxtEl && vmsBdgEl) {
        if (gateVerified && !isDockPending) {
            vmsTxtEl.textContent = `✓ [ANPR + TAS] ${tms.truck_plate || 'TRUK'} -> SILAKAN MASUK KE ${tms.dock_slot} (Booking: ${tms.booking_code || '-'})`;
            vmsTxtEl.className = 'font-mono font-bold text-emerald-300 text-xs block mt-0.5';
            vmsBdgEl.textContent = 'VMS LED AKTIF';
            vmsBdgEl.className = 'text-[9.5px] font-mono px-2.5 py-1 rounded-lg bg-emerald-900/70 text-emerald-200 border border-emerald-500/40 font-bold shrink-0';
        } else {
            vmsTxtEl.textContent = `Booking ${tms.booking_code || '-'} (${tms.truck_plate || 'Truk'}) — Dock kosong dialokasikan & tampil di LED Gerbang saat truk tiba.`;
            vmsTxtEl.className = 'font-mono font-bold text-amber-300 text-xs block mt-0.5';
            vmsBdgEl.textContent = 'PRE-GATE (TAS)';
            vmsBdgEl.className = 'text-[9.5px] font-mono px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 border border-slate-600 font-bold shrink-0';
        }
    }

    const stageBadge = document.getElementById('tms-cargo-stage-badge');
    if (stageBadge) {
        stageBadge.textContent = gateVerified
            ? `Gate Terverifikasi (${tms.status})`
            : `Tahap 1: ${tms.status}`;
    }

    const barrierKpi = document.getElementById('tms-barrier-status-kpi');
    if (barrierKpi) {
        barrierKpi.innerHTML = gateVerified
            ? 'OPENED <span class="text-xs text-slate-500 font-sans font-normal">Truck Passed</span>'
            : 'READY <span class="text-xs text-slate-500 font-sans font-normal">1.2s Boom</span>';
    }

    const verifyBtn = document.getElementById('btn-tms-verify-gate');
    const verifyIcon = document.getElementById('btn-tms-verify-icon');
    const verifyText = document.getElementById('btn-tms-verify-text');
    if (verifyBtn) {
        if (gateVerified) {
            verifyBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-200 flex items-center text-center cursor-default';
            if (verifyIcon) verifyIcon.className = 'fa-solid fa-circle-check mr-2 text-emerald-600';
            if (verifyText) verifyText.textContent = 'Gate TMS Terverifikasi (Tahap 1 Selesai)';
        } else {
            verifyBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center text-center transform hover:-translate-y-0.5 cursor-pointer animate-pulse';
            if (verifyIcon) verifyIcon.className = 'fa-solid fa-torii-gate mr-2';
            if (verifyText) verifyText.textContent = 'Verifikasi Kedatangan Truk di Gate (Tahap 1)';
        }
    }

    if (Array.isArray(trucksList)) {
        renderTmsTruckQueueTable(trucksList, totalCount);
    }
    renderDockCards(tms);
    updateTMSJsonPayload(tms);
}

function executeStage2Scan() {
    if (!currentCargoData) return;

    // Proteksi alur linear: Tahap 1 (TMS Gate Verification) harus selesai sebelum Ingest JSON ke CMS
    if (parseInt(currentCargoData.current_stage || 1) < 2) {
        Swal.fire({
            title: 'Verifikasi Gerbang TMS Terlebih Dahulu!',
            html: `
                <div class="text-xs text-left p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1.5 mt-2">
                    <p class="font-bold"><i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1"></i> SOP Alur Linear (Tahap 1 &rarr; 2):</p>
                    <p class="text-[11.5px] text-amber-800 leading-relaxed">Armada truk masih berstatus <strong>SCHEDULED</strong> di Gate TMS. Lakukan verifikasi kedatangan armada di Dashboard TMS (Tahap 1) sebelum mengirim payload JSON ke CMS.</p>
                </div>
            `,
            icon: 'warning',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79',
            confirmButtonText: 'Buka Dashboard TMS (Tahap 1)',
            showCancelButton: true,
            cancelButtonText: 'Tutup',
            cancelButtonColor: '#94a3b8'
        }).then((res) => {
            if (res.isConfirmed) {
                switchSystemDashboard('tms');
            }
        });
        return;
    }

    Swal.fire({
        title: 'Mentransmisikan Payload JSON...',
        html: `
            <div class="p-3.5 bg-[#0B1528] rounded-xl border border-slate-700 text-xs text-left space-y-2 mt-2 font-mono">
                <div class="flex items-center justify-between text-sky-400 font-bold border-b border-slate-700/80 pb-1.5">
                    <span class="flex items-center"><i class="fa-solid fa-code text-sm mr-2 animate-pulse"></i> AIDC Edge JSON Ingest</span>
                    <span class="text-[10px] text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800">TRANSMITTING</span>
                </div>
                <div class="text-slate-400 text-[11px]">Mengirimkan payload data pemindaian kargo (GS1 SSCC, GTIN, Batch) dalam format JSON ke CMS Engine...</div>
                <div class="text-emerald-400 text-[10.5px] bg-[#060D1A] p-2 rounded border border-slate-800">POST /api/v1/aidc/ingest-scan HTTP/1.1<br>Host: cms.aircargo.local</div>
            </div>
        `,
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    const idempKey = getOrCreateStageIdempKey(currentCargoData, 2, 'AIDC_SCAN');
    if (simStageInFlight) return;
    simStageInFlight = true;

    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        body: JSON.stringify({
            cargo_id: currentCargoData.id,
            stage: 2,
            action: 'advance',
            avsec_decision: 'CLEARED',
            idempotency_key: idempKey
        })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            if (res.cargo) {
                currentCargoData = res.cargo;
                renderCargoHeader(currentCargoData);
            }
            if (res.tms_data) currentTmsData = res.tms_data;
            applyTmsPayloadFromResponse(res);
            if (res.payload) {
                currentMasterPayload = res.payload;
            } else {
                currentCargoData.current_stage = 3;
                currentCargoData.status = 'SCANNED';
            }
            broadcastLiveStageUpdate(currentCargoData, res, 2);

            const payloadResult = {
                event_type: "AIDC_INBOUND_INGEST",
                timestamp: new Date().toISOString(),
                device_id: "EDGE-AIDC-SCANNER-01",
                scan_protocol: "GS1_DIGITAL_LINK_JSON",
                payload: {
                    sscc: currentCargoData.sscc || "3899123450007509019",
                    gtin: currentCargoData.gtin || "08997193267836",
                    batch_no: currentCargoData.batch_no || "LOT-GEN-1538",
                    gross_weight_kg: parseFloat(currentCargoData.declared_weight_kg || 350.0),
                    pieces: parseInt(currentCargoData.quantity || 50),
                    commodity: currentCargoData.description || "Pakaian & Tekstil Premium Ekspor",
                    truck_plate: currentCargoData.truck_plate || "B 8888 KGO",
                    dock_slot: currentCargoData.dock_slot || "DOCK-02"
                },
                ingest_status: "SUCCESS_200_OK"
            };

            Swal.fire({
                title: 'Payload JSON Berhasil Diterima!',
                html: `
                    <div class="text-xs text-left p-3.5 rounded-xl bg-[#0B1528] border border-slate-700 space-y-2 mt-2 font-mono">
                        <div class="flex items-center justify-between pb-1.5 border-b border-slate-700/80">
                            <span class="text-slate-400 font-bold text-[10px] uppercase">Payload JSON Stream (HTTP 200 OK)</span>
                            <span class="text-emerald-400 font-bold text-[10px] bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-800">AIDC-INGEST-SUCCESS</span>
                        </div>
                        <pre class="font-mono text-[10.5px] text-emerald-400 bg-[#060D1A] p-2.5 rounded-lg border border-slate-800 overflow-x-auto max-h-44 leading-relaxed">${escapeHtml(JSON.stringify(payloadResult, null, 2))}</pre>
                    </div>
                    <div class="mt-3 p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-left">
                        <p class="text-emerald-800 font-bold">
                            <i class="fa-solid fa-circle-check text-emerald-600 mr-1"></i>
                            Payload JSON Terverifikasi! Tombol Validasi e-AWB (Tahap 3) kini telah terbuka.
                        </p>
                    </div>
                `,
                icon: 'success',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                confirmButtonText: 'Lanjut ke Validasi e-AWB',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then(() => {
                initSimulation(currentCargoData.id, 3, 'cms');
            });
        } else {
            Swal.fire({
                title: 'Gagal Ingest JSON!',
                text: res.message || 'Transmisi payload JSON pemindaian gagal diproses.',
                icon: 'error',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79'
            });
        }
    })
    .catch(err => {
        Swal.fire({
            title: 'Error Sistem',
            text: 'Gagal memproses ingest JSON: ' + err,
            icon: 'error',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79'
        });
    })
    .finally(() => {
        simStageInFlight = false;
    });
}

function executeStage3Validate() {
    if (!currentCargoData || simStageInFlight) return;

    // Proteksi: Kargo harus sudah melewati pindaian JSON di Tahap 2 (current_stage >= 3)
    if (parseInt(currentCargoData.current_stage || 1) < 3) {
        Swal.fire({
            title: 'Lakukan Ingest JSON Pemindaian Terlebih Dahulu!',
            html: `
                <div class="text-xs text-left p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1.5 mt-2">
                    <p class="font-bold"><i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1"></i> SOP Gerbang Inbound Bandara:</p>
                    <p class="text-[11.5px] text-amber-800 leading-relaxed">Kargo wajib melewati transmisi payload JSON pemindaian (Tahap 2) untuk menangkap GS1 SSCC 18-digit sebelum dokumen digital e-AWB dapat divalidasi dan diregistrasi di CMS.</p>
                </div>
            `,
            icon: 'warning',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79',
            confirmButtonText: parseInt(currentCargoData.current_stage || 1) < 2 ? 'Verifikasi Gate TMS Dulu' : 'Kirim Payload JSON Sekarang',
            showCancelButton: true,
            cancelButtonText: 'Tutup',
            cancelButtonColor: '#94a3b8'
        }).then((res) => {
            if (res.isConfirmed) {
                executeStage2Scan();
            }
        });
        return;
    }

    Swal.fire({
        title: 'Mencocokkan e-AWB di CMS...',
        html: `
            <div class="p-3 bg-slate-50 rounded-xl border border-gray-200 text-xs text-left space-y-1.5 mt-2">
                <div class="flex items-center text-[#1E4E79] font-bold">
                    <i class="fa-solid fa-arrows-rotate animate-spin mr-2"></i>
                    <span>IATA e-freight Matcher Engine</span>
                </div>
                <div class="text-slate-500 text-[11px]">Mencocokkan SSCC ${escapeHtml(currentCargoData.sscc)} dengan nomor e-AWB ${escapeHtml(currentCargoData.awb_number)}...</div>
            </div>
        `,
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    simStageInFlight = true;
    const idempKey = getOrCreateStageIdempKey(currentCargoData, 3, 'CMS_VALIDATE');
    const stage3Ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    const stage3Timer = stage3Ctrl ? setTimeout(() => stage3Ctrl.abort(), 15000) : null;

    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey
        },
        signal: stage3Ctrl ? stage3Ctrl.signal : undefined,
        body: JSON.stringify({
            cargo_id: currentCargoData.id,
            stage: 3,
            action: 'advance',
            avsec_decision: 'CLEARED',
            skip_auto_avsec: true,
            idempotency_key: idempKey
        })
    })
    .then(async r => {
        if (stage3Timer) clearTimeout(stage3Timer);
        const text = await r.text();
        try {
            return JSON.parse(text);
        } catch (parseErr) {
            throw new Error(`HTTP ${r.status} respons tidak valid`);
        }
    })
    .then(res => {
        if (res.success) {
            if (res.cargo) {
                currentCargoData = res.cargo;
                renderCargoHeader(currentCargoData);
            }
            if (res.tms_data) currentTmsData = res.tms_data;
            applyTmsPayloadFromResponse(res);
            if (res.payload) {
                currentMasterPayload = res.payload;
            } else {
                currentCargoData.current_stage = 4;
                currentCargoData.status = 'SECURITY_CHECK';
            }
            broadcastLiveStageUpdate(currentCargoData, res, 3);

            // Masukkan kargo ke antrean CMS di bawahnya secara real-time!
            const tbody = document.getElementById('cmsCargoQueueTbody');
            if (tbody) {
                const emptyRow = document.getElementById('cms-empty-queue-row');
                if (emptyRow) {
                    emptyRow.remove();
                }

                const existingRow = document.getElementById(`cms-cargo-row-${currentCargoData.id}`);
                if (!existingRow) {
                    const tr = document.createElement('tr');
                    tr.id = `cms-cargo-row-${currentCargoData.id}`;
                    tr.className = 'hover:bg-slate-50/70 transition-colors bg-emerald-50/60 font-medium animate-pulse';
                    tr.innerHTML = `
                        <td class="py-2.5 px-3 font-mono font-bold text-[#0F2942]">${escapeHtml(currentCargoData.awb_number)}</td>
                        <td class="py-2.5 px-3 font-mono text-[11px] text-[#1E4E79] font-bold">${escapeHtml(currentCargoData.sscc)}</td>
                        <td class="py-2.5 px-3 truncate max-w-[120px]">${escapeHtml(currentCargoData.description || 'Pakaian & Tekstil')}</td>
                        <td class="py-2.5 px-3 text-slate-500 truncate max-w-[120px]">${escapeHtml(currentCargoData.shipper || '-')}</td>
                        <td class="py-2.5 px-3 font-bold text-[#1E4E79]">Tahap ${escapeHtml(currentCargoData.current_stage || 4)}</td>
                        <td class="py-2.5 px-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200">
                                ${escapeHtml(currentCargoData.status || 'SECURITY_CHECK')}
                            </span>
                        </td>
                    `;
                    tbody.insertBefore(tr, tbody.firstChild);

                    setTimeout(() => {
                        tr.classList.remove('bg-emerald-50/60', 'animate-pulse');
                    }, 3000);
                }
            }

            // Update badge jumlah shipment di antrean CMS
            const badge = document.getElementById('cms-cargo-count-badge');
            if (badge && tbody) {
                const totalRows = tbody.querySelectorAll('tr:not(#cms-empty-queue-row)').length;
                badge.textContent = `${totalRows} Shipment`;
            }

            Swal.fire({
                title: 'e-AWB Berhasil Tervalidasi & Terdaftar!',
                html: `
                    <div class="text-xs text-left p-3.5 rounded-xl bg-slate-50 border border-gray-200 space-y-1.5 mt-2">
                        <div class="flex justify-between items-center pb-1 border-b border-gray-200">
                            <span class="text-slate-500 font-bold uppercase text-[10px]">Nomor e-AWB</span>
                            <span class="text-[#0F2942] font-mono font-black text-sm">${escapeHtml(currentCargoData.awb_number)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Kunci SSCC:</span>
                            <span class="font-mono text-[#1E4E79] font-bold">${escapeHtml(currentCargoData.sscc)}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Status Pencocokan:</span>
                            <span class="font-bold text-emerald-700">MATCHED &amp; REGISTERED</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-slate-500">Internal Lane Routing:</span>
                            <span class="font-mono text-slate-800 font-bold">LANE_02_AVSEC_SCREENING</span>
                        </div>
                    </div>
                    <p class="text-xs text-emerald-700 font-bold mt-3">
                        <i class="fa-solid fa-circle-check mr-1 text-emerald-600"></i>
                        Kargo resmi masuk ke antrean CMS dan siap diarahkan ke screening X-Ray AVSEC!
                    </p>
                `,
                icon: 'success',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79',
                confirmButtonText: 'Lanjut ke AVSEC (Tahap 4)',
                showCancelButton: true,
                cancelButtonText: 'Tetap di CMS',
                cancelButtonColor: '#94a3b8',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            }).then((result) => {
                initSimulation(currentCargoData.id, 4, result.isConfirmed ? 'avsec' : 'cms');
            });
        } else {
            Swal.fire({
                title: 'Gagal Validasi e-AWB!',
                text: res.message || 'Terjadi kesalahan saat mencocokkan dokumen di CMS.',
                icon: 'error',
                background: '#ffffff',
                color: '#0F2942',
                confirmButtonColor: '#1E4E79'
            });
        }
    })
    .catch(err => {
        if (stage3Timer) clearTimeout(stage3Timer);
        const errMsg = (err && err.name === 'AbortError')
            ? 'Permintaan timeout (>15 detik). Silakan coba klik validasi ulang.'
            : (err && err.message ? err.message : String(err));
        Swal.fire({
            title: 'Error Sistem',
            text: 'Gagal memproses validasi e-AWB: ' + errMsg,
            icon: 'error',
            background: '#ffffff',
            color: '#0F2942',
            confirmButtonColor: '#1E4E79'
        });
    })
    .finally(() => {
        simStageInFlight = false;
    });
}

function renderCMSDashboard(c) {
    if (!c) return;

    const ssccEl = document.getElementById('cms-captured-sscc');
    const badgeEl = document.getElementById('cms-scanner-status-badge');
    const pillStrip = document.getElementById('cms-gs1-pill-strip');
    const jsonDisplay = document.getElementById('cms-json-payload-display');
    const jsonStatusTag = document.getElementById('cms-json-status-tag');
    const jsonPing = document.getElementById('cms-json-indicator-ping');
    const jsonDot = document.getElementById('cms-json-indicator-dot');
    const scanBtn = document.getElementById('btn-cms-scan-rfid');
    const scanText = document.getElementById('btn-cms-scan-text');
    const valBtn = document.getElementById('btn-cms-validate-awb');
    const valText = document.getElementById('btn-cms-validate-text');
    const valIcon = document.getElementById('btn-cms-validate-icon');

    const stage = parseInt(c.current_stage || 1);

    // KASUS 0: MENUNGGU VERIFIKASI GERBANG TMS (Stage < 2 / REGISTERED)
    if (stage < 2) {
        const waitingPayload = {
            "cargo_payload_id": "CMP-" + c.id,
            "master_sscc": c.sscc,
            "event_type": "CMS_PRE_ALERT_STANDBY",
            "protocol": "GS1_DIGITAL_LINK_JSON / REST_MQTT",
            "device_id": "EDGE-AIDC-GATEWAY-01",
            "timestamp": new Date().toISOString(),
            "ingest_status": "AWAITING_TMS_GATE_VERIFICATION",
            "origin_truck_gate": {
                "truck_plate": c.truck_plate || "-",
                "dock_slot": c.dock_slot || "DOCK-02",
                "booking_code": c.booking_code || "-",
                "tas_status": "SCHEDULED"
            },
            "instruction": "Verifikasi kedatangan armada truk di Dashboard TMS (Tahap 1) agar payload AIDC dapat dikirim ke CMS."
        };

        if (jsonDisplay) jsonDisplay.textContent = JSON.stringify(waitingPayload, null, 2);
        if (jsonStatusTag) {
            jsonStatusTag.className = "text-[10px] font-mono text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/80";
            jsonStatusTag.textContent = "STANDBY - AWAITING TMS GATE";
        }
        if (jsonPing) jsonPing.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75";
        if (jsonDot) jsonDot.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500";
        if (ssccEl) {
            ssccEl.className = 'text-amber-300 font-bold bg-amber-950/70 px-2.5 py-0.5 rounded border border-amber-700 font-mono text-[11px]';
            ssccEl.textContent = c.sscc || '[ Terdaftar di Pre-Alert ]';
        }
        if (badgeEl) {
            badgeEl.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 uppercase tracking-wide';
            badgeEl.innerHTML = `<i class="fa-solid fa-clock mr-1"></i>Menunggu Verifikasi TMS Gate (${escapeHtml(c.truck_plate || '-')})`;
        }
        if (pillStrip) {
            pillStrip.classList.remove('hidden');
            const gGtin = document.getElementById('cms-gs1-gtin');
            if (gGtin) gGtin.textContent = c.gtin || '-';
            const gBatch = document.getElementById('cms-gs1-batch');
            if (gBatch) gBatch.textContent = c.batch_no || '-';
        }
        if (scanBtn) {
            scanBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 font-bold text-xs border border-amber-300 transition-all flex items-center text-center cursor-pointer';
        }
        if (scanText) scanText.textContent = 'Menunggu Gate TMS (Klik untuk Cek Tahap 1)';
        if (valBtn) {
            valBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold border border-gray-200 cursor-not-allowed shadow-none flex items-center text-center transition-all opacity-70';
        }
        if (valIcon) valIcon.className = 'fa-solid fa-lock mr-2 text-slate-400';
        if (valText) valText.textContent = 'Validasi & Registrasi e-AWB (Terkunci - Gate TMS Dulu)';
    }
    // KASUS 1: BARU TIBA DARI TMS (ARRIVED), SIAP INGEST PAYLOAD JSON (Stage === 2)
    else if (stage === 2) {
        const readyPayload = {
            "cargo_payload_id": "CMP-" + c.id,
            "master_sscc": c.sscc,
            "event_type": "AIDC_INBOUND_INGEST_STREAM",
            "protocol": "GS1_DIGITAL_LINK_JSON / REST_MQTT",
            "device_id": "EDGE-AIDC-GATEWAY-01",
            "timestamp": new Date().toISOString(),
            "origin_truck_gate": {
                "truck_plate": c.truck_plate || "B 8888 KGO",
                "driver_name": c.driver_name || "Bambang Pamungkas",
                "transporter": c.transporter_company || "PT Angkasa Pura Logistik",
                "dock_slot": c.dock_slot || "DOCK-02",
                "booking_code": c.booking_code || "TAS-SLOT-8821"
            },
            "cargo_identifiers": {
                "sscc_18": c.sscc || "3899123450007509019",
                "gtin_14": c.gtin || "08997193267836",
                "batch_no": c.batch_no || "LOT-GEN-1538",
                "expiry_date": c.expiry_date || "2027-12-31"
            },
            "cargo_specifications": {
                "awb_number": c.awb_number,
                "commodity": c.description,
                "commodity_type": c.commodity_type,
                "pieces": parseInt(c.quantity || 50),
                "declared_weight_kg": parseFloat(c.declared_weight_kg || 350.0)
            },
            "ingest_status": "READY_FOR_CMS_INGESTION",
            "instruction": `Klik tombol 'Kirim / Ingest Payload JSON' untuk memindai muatan armada ${c.truck_plate || 'Truk'} ke CMS.`
        };

        if (jsonDisplay) {
            jsonDisplay.textContent = JSON.stringify(readyPayload, null, 2);
        }
        if (jsonStatusTag) {
            jsonStatusTag.className = "text-[10px] font-mono text-sky-300 bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/80";
            jsonStatusTag.textContent = "PAYLOAD READY - TRUCK ARRIVED";
        }
        if (jsonPing) {
            jsonPing.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-sky-400 opacity-75";
        }
        if (jsonDot) {
            jsonDot.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-sky-500";
        }
        if (ssccEl) {
            ssccEl.className = 'text-sky-300 font-bold bg-teal-950/80 px-2.5 py-0.5 rounded border border-sky-700 font-mono text-[11px]';
            ssccEl.textContent = c.sscc || '[ Menunggu Ingest JSON ]';
        }
        if (badgeEl) {
            badgeEl.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 uppercase tracking-wide';
            badgeEl.innerHTML = `<i class="fa-solid fa-truck-ramp-box mr-1"></i>Muatan Truk ${escapeHtml(c.truck_plate || '')} Siap Dipindai`;
        }
        if (pillStrip) {
            pillStrip.classList.remove('hidden');
            const gGtin = document.getElementById('cms-gs1-gtin');
            if (gGtin) gGtin.textContent = c.gtin || '-';
            const gBatch = document.getElementById('cms-gs1-batch');
            if (gBatch) gBatch.textContent = c.batch_no || '-';
        }

        if (scanBtn) {
            scanBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md shadow-sky-500/25 transition-all flex items-center text-center transform hover:-translate-y-0.5 cursor-pointer animate-pulse';
        }
        if (scanText) scanText.textContent = `Kirim / Ingest Payload JSON ${c.truck_plate || 'Truk'} (Tahap 2)`;

        if (valBtn) {
            valBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold border border-gray-200 cursor-not-allowed shadow-none flex items-center text-center transition-all opacity-70';
        }
        if (valIcon) {
            valIcon.className = 'fa-solid fa-lock mr-2 text-slate-400';
        }
        if (valText) {
            valText.textContent = 'Validasi & Registrasi e-AWB (Terkunci - Ingest JSON Dulu)';
        }
    }
    // KASUS 2: SUDAH INGEST DATA JSON (SCANNED), SIAP VALIDASI E-AWB (Stage === 3)
    else if (stage === 3) {
        const scanPayload = {
            "cargo_payload_id": "CMP-" + c.id,
            "master_sscc": c.sscc,
            "event_type": "AIDC_INBOUND_INGEST_STREAM",
            "device_id": "EDGE-AIDC-SCANNER-01",
            "scan_protocol": "GS1_DIGITAL_LINK_JSON",
            "timestamp": new Date().toISOString(),
            "origin_truck": {
                "truck_plate": c.truck_plate || "B 8888 KGO",
                "dock_slot": c.dock_slot || "DOCK-02"
            },
            "cargo_data": {
                "sscc_18": c.sscc || "3899123450007509019",
                "gtin_14": c.gtin || "08997193267836",
                "batch_no": c.batch_no || "LOT-GEN-1538",
                "weight_kg": parseFloat(c.actual_weight_kg || c.declared_weight_kg || 354.0),
                "pieces": parseInt(c.quantity || 50),
                "commodity": c.description || "Pakaian & Tekstil Premium Ekspor",
                "awb_number": c.awb_number
            },
            "signal_metrics": {
                "carrier_freq_mhz": 865.7,
                "rssi_dbm": -41.5,
                "read_confidence": "99.98%"
            },
            "status": "HTTP_200_PAYLOAD_VERIFIED_SUCCESS"
        };

        if (jsonDisplay) {
            jsonDisplay.textContent = JSON.stringify(scanPayload, null, 2);
        }
        if (jsonStatusTag) {
            jsonStatusTag.className = "text-[10px] font-mono text-emerald-300 bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-800/80";
            jsonStatusTag.textContent = "HTTP 200 OK - JSON PAYLOAD INGESTED";
        }
        if (jsonPing) {
            jsonPing.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75";
        }
        if (jsonDot) {
            jsonDot.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500";
        }
        if (ssccEl) {
            ssccEl.className = 'text-emerald-400 font-black bg-emerald-950/70 px-2.5 py-0.5 rounded border border-emerald-700/80 shadow-sm text-xs font-mono tracking-wider animate-pulse';
            ssccEl.textContent = c.sscc || '-';
        }
        if (badgeEl) {
            badgeEl.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase tracking-wide';
            badgeEl.innerHTML = '<i class="fa-solid fa-circle-check mr-1 text-emerald-600"></i>Payload JSON Terverifikasi (HTTP 200)';
        }
        if (pillStrip) {
            pillStrip.classList.remove('hidden');
            const gGtin = document.getElementById('cms-gs1-gtin');
            if (gGtin) gGtin.textContent = c.gtin || '-';
            const gBatch = document.getElementById('cms-gs1-batch');
            if (gBatch) gBatch.textContent = c.batch_no || '-';
        }

        if (scanBtn) {
            scanBtn.className = 'w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-gray-300 shadow-sm transition-all flex items-center text-center cursor-pointer';
        }
        if (scanText) scanText.textContent = 'JSON Terpindai (Kirim Ulang)';

        // Tombol 2 terbuka dan berkedip hijau siap diklik!
        if (valBtn) {
            valBtn.className = 'w-full sm:w-auto justify-center px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-sky-600 hover:from-emerald-500 hover:to-sky-500 text-white font-bold text-xs shadow-md shadow-emerald-500/25 transition-all flex items-center text-center transform hover:-translate-y-0.5 animate-pulse cursor-pointer';
        }
        if (valIcon) {
            valIcon.className = 'fa-solid fa-laptop-code mr-2 text-sm';
        }
        if (valText) {
            valText.textContent = 'Validasi & Registrasi e-AWB di CMS (Tahap 3)';
        }
    }
    // KASUS 3: SUDAH TAHAP 4 ATAU LEBIH (Stage >= 4 / e-AWB Registered)
    else {
        const processedPayload = {
            "event_type": "CMS_EAWB_REGISTRATION",
            "timestamp": new Date().toISOString(),
            "registration_status": "EAWB_MATCHED_AND_REGISTERED",
            "e_awb_number": c.awb_number,
            "matched_sscc": c.sscc,
            "truck_origin": c.truck_plate || "B 8888 KGO",
            "cargo_details": {
                "commodity": c.description,
                "commodity_type": c.commodity_type,
                "pieces": parseInt(c.quantity),
                "declared_weight_kg": parseFloat(c.declared_weight_kg),
                "shipper": c.shipper,
                "consignee": c.consignee
            },
            "internal_routing": "LANE_02_AVSEC_XRAY_SCREENING"
        };

        if (jsonDisplay) {
            jsonDisplay.textContent = JSON.stringify(processedPayload, null, 2);
        }
        if (jsonStatusTag) {
            jsonStatusTag.className = "text-[10px] font-mono text-sky-300 bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/80";
            jsonStatusTag.textContent = "PROCESSED - e-AWB MATCHED";
        }
        if (jsonPing) jsonPing.className = "hidden";
        if (jsonDot) jsonDot.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-sky-500";

        if (ssccEl) {
            ssccEl.className = 'text-emerald-400 font-bold bg-emerald-950/60 px-2.5 py-0.5 rounded border border-emerald-800 font-mono text-xs';
            ssccEl.textContent = c.sscc || '-';
        }
        if (badgeEl) {
            badgeEl.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#1E4E79] border border-sky-200 uppercase tracking-wide';
            badgeEl.innerHTML = '<i class="fa-solid fa-file-circle-check mr-1 text-[#1E4E79]"></i>e-AWB Validated &amp; Registered';
        }
        if (pillStrip) {
            pillStrip.classList.remove('hidden');
            const gGtin = document.getElementById('cms-gs1-gtin');
            if (gGtin) gGtin.textContent = c.gtin || '-';
            const gBatch = document.getElementById('cms-gs1-batch');
            if (gBatch) gBatch.textContent = c.batch_no || '-';
        }

        if (scanBtn) {
            scanBtn.className = 'w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-slate-50 text-slate-500 text-xs font-medium border border-gray-200 transition-all flex items-center text-center cursor-pointer';
        }
        if (scanText) scanText.textContent = 'JSON Terverifikasi';

        if (valBtn) {
            valBtn.className = 'w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-sky-50 text-[#1E4E79] text-xs font-bold border border-sky-200 transition-all flex items-center text-center cursor-default';
        }
        if (valIcon) {
            valIcon.className = 'fa-solid fa-circle-check mr-2 text-sky-600';
        }
        if (valText) {
            valText.textContent = 'e-AWB Telah Teregistrasi';
        }
    }

    const cmsJson = {
        "event_type": "CMS_AIDC_AND_AWB_MATCHING",
        "ingest_source": "AIDC Inbound Edge JSON Gateway",
        "ingest_format": "JSON_GS1_EPC_GEN2",
        "json_ingest_status": (stage >= 3) ? "PAYLOAD_INGESTED_SUCCESS" : (stage === 2 ? "READY_FOR_INGESTION" : "AWAITING_TMS_GATE"),
        "gs1_sscc_18": (stage >= 3) ? c.sscc : null,
        "e_awb_number": c.awb_number,
        "shipment": {
            "truck_origin": c.truck_plate || "B 8888 KGO",
            "driver_name": c.driver_name || "Bambang Pamungkas",
            "shipper": c.shipper,
            "consignee": c.consignee,
            "commodity": c.description,
            "pieces": parseInt(c.quantity),
            "declared_weight_kg": parseFloat(c.declared_weight_kg)
        },
        "matching_result": {
            "awb_matched": (stage >= 4),
            "registration_status": (stage >= 4) ? "REGISTERED_IN_CMS" : "AWAITING_VALIDATION",
            "internal_sorting_lane": "LANE_02_AVSEC_SCREENING",
            "cold_chain_priority": c.commodity_type === 'PHARMA' ? "URGENT" : "STANDARD"
        },
        "timestamp": new Date().toISOString()
    };
    const cmsDisp = document.getElementById('cmsPayloadDisplay');
    if (cmsDisp) cmsDisp.textContent = JSON.stringify(cmsJson, null, 2);
}

function renderAVSECDashboard(c) {
    if (!c) return;
    const certWrap = document.getElementById('avsec-certificate-wrap');
    const warnWrap = document.getElementById('avsec-suspect-warning-wrap');
    const statusInd = document.getElementById('avsec-status-indicator');
    const csdNum = document.getElementById('avsec-csd-number');
    const inspId = document.getElementById('avsec-inspector-id');
    const clearTime = document.getElementById('avsec-clearance-time');
    const jsonDisplay = document.getElementById('avsec-json-stream-display');
    const statusTag = document.getElementById('avsec-json-status-tag');
    const pingEl = document.getElementById('avsec-json-indicator-ping');
    const dotEl = document.getElementById('avsec-json-indicator-dot');

    const stage = parseInt(c.current_stage || 1);
    const isSuspect = (c.status === 'SUSPECT');
    const isReturned = (c.status === 'RETURNED_TO_TRUCK' && stage <= 4);
    const isCleared = (c.status === 'CLEARED' || (stage >= 5 && !isSuspect && !isReturned));

    if (isSuspect) {
        if (certWrap) certWrap.classList.add('hidden');
        if (warnWrap) warnWrap.classList.remove('hidden');
        if (statusInd) {
            statusInd.textContent = 'STATUS: SUSPECT (DITAHAN DI RUANG KARANTINA)';
            statusInd.className = 'text-[10px] font-mono px-3 py-1 rounded-full font-bold bg-rose-50 text-rose-700 border border-rose-300 animate-pulse';
        }
        if (statusTag) {
            statusTag.className = "text-[10px] font-mono text-rose-300 bg-rose-950/60 px-2 py-0.5 rounded border border-rose-800/80";
            statusTag.textContent = "ANOMALY DETECTED - QUARANTINE LOCKOUT";
        }
        if (pingEl) pingEl.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75";
        if (dotEl) dotEl.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-500";
    } else if (isReturned) {
        if (certWrap) certWrap.classList.add('hidden');
        if (warnWrap) warnWrap.classList.add('hidden');
        if (statusInd) {
            statusInd.textContent = `STATUS: DITOLAK (DIKEMBALIKAN KE TRUK ${c.truck_plate || ''})`;
            statusInd.className = 'text-[10px] font-mono px-3 py-1 rounded-full font-bold bg-slate-100 text-slate-800 border border-slate-300';
        }
        if (statusTag) {
            statusTag.className = "text-[10px] font-mono text-slate-300 bg-slate-900 px-2 py-0.5 rounded border border-slate-700";
            statusTag.textContent = "CARGO REJECTED & EXPELLED";
        }
        if (pingEl) pingEl.className = "hidden";
        if (dotEl) dotEl.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-slate-500";
    } else if (isCleared) {
        if (certWrap) certWrap.classList.remove('hidden');
        if (warnWrap) warnWrap.classList.add('hidden');
        if (statusInd) {
            statusInd.textContent = 'STATUS: CLEARED (LOLOS - CSD TERBIT)';
            statusInd.className = 'text-[10px] font-mono px-3 py-1 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
        }
        if (statusTag) {
            statusTag.className = "text-[10px] font-mono text-emerald-300 bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-800/80";
            statusTag.textContent = "CLEARANCE VALIDATED - CSD ISSUED";
        }
        if (pingEl) pingEl.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75";
        if (dotEl) dotEl.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500";
        if (csdNum) csdNum.textContent = c.csd_number || (`CSD-ID-${(c.awb_number || '20261017').replace(/[^0-9]/g, '')}-77`);
        if (inspId) inspId.textContent = c.inspector_id || 'AVSEC-OPR-07';
        if (clearTime) clearTime.textContent = c.check_time || 'CLEARANCE VALIDATED';
    } else {
        if (certWrap) certWrap.classList.add('hidden');
        if (warnWrap) warnWrap.classList.add('hidden');
        if (statusInd) {
            statusInd.textContent = stage < 4 ? 'STATUS: MENUNGGU VALIDASI CMS (TAHAP 1-3)' : 'STATUS: MENUNGGU SCREENING X-RAY';
            statusInd.className = 'text-[10px] font-mono px-3 py-1 rounded-full font-bold bg-amber-50 text-amber-700 border border-amber-200';
        }
        if (statusTag) {
            statusTag.className = "text-[10px] font-mono text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/80";
            statusTag.textContent = stage < 4 ? "STANDBY - AWAITING CMS VALIDATION" : "STANDBY - AWAITING X-RAY CONVEYOR";
        }
        if (pingEl) pingEl.className = "animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75";
        if (dotEl) dotEl.className = "relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500";
    }

    const avsecJson = {
        "event_type": "AVSEC_XRAY_SECURITY_EVALUATION",
        "protocol": "ICAO_ANNEX_17_AVSEC_STREAM",
        "timestamp": new Date().toISOString(),
        "cargo_identity": {
            "awb_number": c.awb_number,
            "sscc": c.sscc,
            "commodity": c.description,
            "commodity_class": c.commodity_type,
            "pieces": parseInt(c.quantity),
            "declared_weight_kg": parseFloat(c.declared_weight_kg),
            "truck_origin": c.truck_plate || "B 8888 KGO",
            "driver_name": c.driver_name || "Bambang Pamungkas"
        },
        "virtual_scanner_sensor": {
            "device": "Dual-View High-Energy X-Ray (180x180cm, 320kV)",
            "penetration_steel_mm": 80,
            "density_spectrum_Z": isSuspect ? "HIGH_DENSITY_ANOMALY (Z > 20)" : "NORMAL_ORGANIC_MIXED (Z 7-14)",
            "effective_atomic_number": isSuspect ? 24.8 : 7.6
        },
        "evaluation_outcome": {
            "screening_decision": isSuspect ? "SUSPECT (BLOCKED)" : (isReturned ? "RETURNED_TO_TRUCK (EXPELLED)" : (isCleared ? "CLEARED (PASSED)" : "PENDING_EVALUATION")),
            "quarantine_vault_lockout": isSuspect,
            "csd_certificate": isCleared ? (c.csd_number || `CSD-ID-${(c.awb_number || '20261017').replace(/[^0-9]/g, '')}-77`) : null,
            "inspector_badge": c.inspector_id || "AVSEC-OPR-07",
            "special_treatment_action": isSuspect ? "SECONDARY_PHYSICAL_ETD_OR_REJECT" : (isReturned ? "EXPELLED_TO_ORIGINAL_TRUCK" : (isCleared ? "PROCEED_TO_SMART_SCALE" : "AWAITING_XRAY")),
            "rejection_notes": isReturned ? (c.avsec_notes || "Ditolak di AVSEC & dikembalikan ke armada truk pengirim") : null
        }
    };

    if (currentAgentDecision) {
        avsecJson.ai_agent_evaluation = {
            engine: currentAgentDecision.engine,
            decision: currentAgentDecision.decision,
            risk_score: currentAgentDecision.risk_score,
            confidence: currentAgentDecision.confidence,
            mismatch_detected: !!currentAgentDecision.mismatch,
            headline: currentAgentDecision.headline,
            actions: currentAgentDecision.actions
        };
    }
    renderAvsecAgentPanelBox(currentAgentDecision);

    const autoStatusPanel = document.getElementById('avsec-auto-status-panel');
    if (autoStatusPanel) {
        const engineTag = escapeHtml((currentAgentDecision && currentAgentDecision.engine) ? currentAgentDecision.engine : 'Hybrid AI AVSEC');
        if (isSuspect) {
            autoStatusPanel.innerHTML = `
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 text-rose-800 font-bold">
                        <i class="fa-solid fa-robot text-rose-600"></i>
                        <span>AI Agent AVSEC (${engineTag}) mendeteksi anomali dari data input &rarr; Status SUSPECT (Karantina Zone 3B).</span>
                    </div>
                    <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-rose-700 border border-rose-200">OTONOM · SUSPECT</span>
                </div>
            `;
        } else if (isReturned) {
            autoStatusPanel.innerHTML = `
                <div class="p-3.5 rounded-xl bg-orange-50 border border-orange-300 flex flex-wrap items-center justify-between gap-2.5 text-xs">
                    <div class="flex items-start gap-2 text-orange-950 font-bold">
                        <i class="fa-solid fa-truck-arrow-right text-orange-700 mt-0.5"></i>
                        <div>
                            <div>Kargo ditolak di AVSEC &amp; dikembalikan ke truk pengangkut asal (${escapeHtml(c.truck_plate || '-')}). Alur berhenti di Tahap 4.</div>
                            ${c.avsec_notes ? `<div class="text-[11px] font-medium text-orange-800 mt-0.5">${escapeHtml(c.avsec_notes)}</div>` : ''}
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-orange-800 border border-orange-300">EXPELLED</span>
                        <button type="button" onclick="openReturnedCargoLiveReplay(true)" class="px-3.5 py-1.5 rounded-lg bg-gradient-to-r from-orange-600 to-rose-600 hover:from-orange-500 hover:to-rose-500 text-white font-bold text-[11px] shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-film text-amber-200"></i>
                            <span>Lihat Live Retur</span>
                        </button>
                        <button type="button" onclick="switchToNextPendingTruck()" class="px-3.5 py-1.5 rounded-lg bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] font-bold text-[11px] shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-forward"></i>
                            <span>Lanjut Truk Berikutnya</span>
                        </button>
                    </div>
                </div>
            `;
        } else if (isCleared) {
            autoStatusPanel.innerHTML = `
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div class="flex items-center gap-2 text-emerald-900 font-bold">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i>
                        <span>Screening AI Agent AVSEC (${engineTag}) selesai otonom &rarr; Status CLEARED &amp; CSD resmi diterbitkan.</span>
                    </div>
                    <button type="button" onclick="switchSystemDashboard('load_balance'); selectStageView(5);" class="px-3.5 py-1.5 rounded-lg bg-gradient-to-r from-[#A1D0F7] to-[#BAE9F4] hover:to-[#FFDCA9] text-[#0F2942] font-bold text-[11px] shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-scale-balanced"></i>
                        <span>Lanjut ke Load &amp; Balance (Tahap 5)</span>
                    </button>
                </div>
            `;
        } else if (stage < 4) {
            autoStatusPanel.innerHTML = `
                <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 text-amber-900 font-semibold">
                        <i class="fa-solid fa-hourglass-half text-amber-600"></i>
                        <span>Menunggu validasi Tahap 1-3 (CMS). AI Agent AVSEC akan berjalan otomatis segera setelah kargo memasuki Tahap 4.</span>
                    </div>
                    <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-amber-800 border border-amber-200">AUTO ON STAGE 4</span>
                </div>
            `;
        } else {
            autoStatusPanel.innerHTML = `
                <div class="p-3.5 rounded-xl bg-violet-50 border border-violet-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 text-violet-900 font-bold">
                        <i class="fa-solid fa-spinner fa-spin text-violet-600"></i>
                        <span>AI Agent AVSEC sedang menganalisis data manifes &amp; X-Ray secara otonom (tanpa klik manual)...</span>
                    </div>
                    <span class="text-[10px] font-mono font-bold px-2.5 py-0.5 rounded-full bg-white text-violet-700 border border-violet-200">SCREENING...</span>
                </div>
            `;
            maybeAutoRunAvsecStage4(c);
        }
    }

    if (jsonDisplay) jsonDisplay.textContent = JSON.stringify(avsecJson, null, 2);
    const avsecDisp = document.getElementById('avsecPayloadDisplay');
    if (avsecDisp) avsecDisp.textContent = JSON.stringify(avsecJson, null, 2);
}

function renderLoadBalanceDashboard(c) {
    if (!c) return;
    const declaredWt = parseFloat(c.declared_weight_kg || 150.0);
    const actualWt = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : (parseInt(c.current_stage || 1) >= 6 ? declaredWt : 0.0);
    const displayWt = actualWt > 0 ? actualWt : declaredWt;
    const diff = displayWt - declaredWt;
    const diffPercent = declaredWt > 0 ? ((diff / declaredWt) * 100).toFixed(2) : '0.00';
    const maxTolKg = (declaredWt * 0.05).toFixed(1);
    const isWithinTolerance = declaredWt > 0 ? (Math.abs(diff / declaredWt) <= 0.05) : true;
    const volCbm = parseFloat(c.volume_cbm || currentLoadmasterDecision?.volume_cbm || currentMasterPayload?.cargo_identity?.volume_cbm || 0)
        || +(Math.max(0.15, ((parseInt(c.quantity || 1) * 0.012) + (displayWt / 450.0))).toFixed(2));
    const volumetricWt = +(volCbm * 166.67).toFixed(1);
    const chargeableWt = +Math.max(displayWt, volumetricWt).toFixed(1);
    const heavyByVolume = volCbm >= 0.90;
    const heavyByWeight = declaredWt >= 150.0 || displayWt >= 150.0;
    const isHea = heavyByVolume || heavyByWeight || !!(currentLoadmasterDecision && currentLoadmasterDecision.is_hea);
    const payNotif = (currentLoadmasterDecision && currentLoadmasterDecision.payment_notification)
        || currentMasterPayload?.virtual_hardware_layer1_feed?.smart_floor_scale?.payment_notification
        || null;
    const heavySurchargeIdr = isHea
        ? (payNotif && payNotif.amount_idr ? parseInt(payNotif.amount_idr, 10) : (250000 + Math.round(Math.max(0, chargeableWt - 150) * 500)))
        : 0;

    const scaleWt = document.getElementById('lb-scale-weight');
    if (scaleWt) scaleWt.textContent = `${displayWt.toFixed(1)} KG`;

    const scaleVol = document.getElementById('lb-scale-volume');
    if (scaleVol) {
        scaleVol.textContent = `${volCbm.toFixed(2)} m³ / 0.90 m³`;
        scaleVol.className = heavyByVolume ? 'text-rose-600 font-mono font-extrabold' : 'text-[#0F2942] font-mono';
    }
    
    const scaleDec = document.getElementById('lb-scale-declared');
    if (scaleDec) {
        const sign = diff >= 0 ? '+' : '';
        scaleDec.innerHTML = `${declaredWt.toFixed(1)} kg <span class="${isWithinTolerance ? 'text-emerald-600' : 'text-amber-600'} font-semibold">(${sign}${diff.toFixed(1)} kg / ${sign}${diffPercent}%)</span>`;
    }

    const tolBadge = document.getElementById('lb-tolerance-badge');
    if (tolBadge) {
        if (isWithinTolerance) {
            tolBadge.className = 'text-[9px] text-emerald-700 font-bold bg-emerald-50 px-2.5 py-0.5 rounded border border-emerald-200 inline-flex items-center gap-1';
            tolBadge.innerHTML = `<i class="fa-solid fa-circle-check text-emerald-500"></i> Toleransi IATA &plusmn;5% : TERPENUHI (Maks &plusmn;${maxTolKg} kg)`;
        } else {
            tolBadge.className = 'text-[9px] text-amber-700 font-bold bg-amber-50 px-2.5 py-0.5 rounded border border-amber-200 inline-flex items-center gap-1';
            tolBadge.innerHTML = `<i class="fa-solid fa-triangle-exclamation text-amber-500"></i> Melebihi Toleransi IATA &plusmn;5% (Maks &plusmn;${maxTolKg} kg) - CCA Req`;
        }
    }

    const heaBadge = document.getElementById('lb-hea-badge');
    if (heaBadge) {
        if (isHea) {
            heaBadge.classList.remove('hidden');
            heaBadge.innerHTML = `<i class="fa-solid fa-weight-hanging mr-1"></i> HEA (${volCbm.toFixed(2)}m³)`;
        } else {
            heaBadge.classList.add('hidden');
        }
    }

    const heaPayAlert = document.getElementById('lb-heavy-payment-alert');
    if (heaPayAlert) {
        if (isHea) {
            heaPayAlert.classList.remove('hidden');
            const billEl = document.getElementById('lb-heavy-billing-code');
            const descEl = document.getElementById('lb-heavy-payment-desc');
            const amtEl = document.getElementById('lb-heavy-payment-amount');
            const reasonTxt = (payNotif && payNotif.reason)
                ? payNotif.reason
                : `${heavyByVolume ? `Volume ${volCbm.toFixed(2)} m³ (>= 0.90 m³)` : ''}${heavyByVolume && heavyByWeight ? ' & ' : ''}${heavyByWeight ? `Berat ${displayWt.toFixed(1)} kg (>= 150 kg)` : ''}`;
            if (billEl) billEl.textContent = (payNotif && payNotif.billing_code) ? payNotif.billing_code : ('HEA-PAY-' + String(c.id || '001').slice(-5));
            if (descEl) descEl.textContent = `Terindikasi HEAVY CARGO (${reasonTxt}). Diperlukan tambahan pembayaran biaya handling forklift / slot ULD HEA ke ERP Finance.`;
            if (amtEl) amtEl.textContent = `Rp ${heavySurchargeIdr.toLocaleString('id-ID')}`;
        } else {
            heaPayAlert.classList.add('hidden');
        }
    }

    const uldCode = document.getElementById('lb-uld-code');
    if (uldCode) uldCode.textContent = c.uld_code || 'AKE-12345-GA';

    const uldType = (c.uld_type || 'AKE').toUpperCase();
    const tareWt = (uldType === 'PMC') ? 110.0 : 75.0;
    const grossUldWt = displayWt + tareWt;
    const maxUldKg = parseFloat(c.uld_max_weight || (uldType === 'PMC' ? 6800.0 : 1588.0));
    const flightNum = c.flight_number || "GA-707";
    const maxAircraftPayloadKg = parseFloat(c.flight_max_weight || (isInternationalCargoRouteJs(c.flight_destination || '', flightNum, c.consignee || '') ? 45000.0 : 18500.0));
    const aircraftType = c.aircraft_type || (isInternationalCargoRouteJs(c.flight_destination || '', flightNum, c.consignee || '') ? "Boeing 777F" : "Boeing 737-800F");
    const compartmentCode = c.compartment || (uldType === 'PMC' ? "MAIN-DECK-01" : "AFT-LOWER-1");
    const isUldFit = grossUldWt <= maxUldKg;
    const uldUtilization = ((grossUldWt / maxUldKg) * 100).toFixed(1);

    const uldTypeHdr = document.getElementById('lb-uld-type-hdr');
    if (uldTypeHdr) uldTypeHdr.textContent = uldType === 'PMC' ? 'Palet ULD (PMC / P6P)' : 'Kontainer ULD (AKE/LD3)';
    const uldTareLbl = document.getElementById('lb-uld-tare-lbl');
    if (uldTareLbl) uldTareLbl.textContent = `Tare ULD (${uldType}):`;

    const flightCodeEl = document.getElementById('lb-flight-code');
    if (flightCodeEl) flightCodeEl.textContent = flightNum;
    const flightMaxEl = document.getElementById('lb-flight-max');
    if (flightMaxEl) flightMaxEl.textContent = `${Math.round(maxAircraftPayloadKg).toLocaleString('id-ID')} KG`;
    const aircraftModelEl = document.getElementById('lb-aircraft-model');
    if (aircraftModelEl) aircraftModelEl.textContent = `${aircraftType} ${uldType === 'PMC' ? 'Main Deck Freighter' : 'Belly Cargo'}`;
    const compEl = document.getElementById('lb-compartment');
    if (compEl) compEl.textContent = compartmentCode;

    const netWtEl = document.getElementById('lb-cargo-net-wt');
    if (netWtEl) netWtEl.textContent = `${displayWt.toFixed(1)} kg`;

    const tareWtEl = document.getElementById('lb-uld-tare-wt');
    if (tareWtEl) tareWtEl.textContent = `${tareWt.toFixed(1)} kg`;

    const grossWtEl = document.getElementById('lb-uld-gross-wt');
    if (grossWtEl) {
        grossWtEl.textContent = `${grossUldWt.toFixed(1)} kg / ${Math.round(maxUldKg).toLocaleString('id-ID')} kg`;
        grossWtEl.className = isUldFit ? 'font-mono text-emerald-700 font-bold' : 'font-mono text-rose-600 font-bold';
    }

    const utilEl = document.getElementById('lb-uld-utilization');
    if (utilEl) utilEl.textContent = `${uldUtilization}% Terisi`;

    const progEl = document.getElementById('lb-uld-progress-bar');
    if (progEl) {
        progEl.style.width = `${Math.min(100, parseFloat(uldUtilization))}%`;
        progEl.className = isUldFit 
            ? 'h-1.5 rounded-full bg-sky-500 transition-all duration-500' 
            : 'h-1.5 rounded-full bg-rose-500 transition-all duration-500';
    }

    const uldStatusBadge = document.getElementById('lb-uld-status-badge');
    if (uldStatusBadge) {
        if (isUldFit) {
            uldStatusBadge.className = 'text-[9px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200';
            uldStatusBadge.textContent = 'Layak Dimuat (Compliant)';
        } else {
            uldStatusBadge.className = 'text-[9px] font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded border border-rose-200';
            uldStatusBadge.textContent = `Overload (Ditolak ${uldType})`;
        }
    }

    const lbDest = c.flight_destination || ((c.consignee && /singapore|sg/i.test(c.consignee)) ? 'SIN' : 'DPS');
    const commUpper = (c.commodity_type || 'GENERAL').toUpperCase();
    const isIntlFlight = isInternationalCargoRouteJs(lbDest, flightNum, c.consignee || '');
    const mLbS7Req = (currentMasterPayload && currentMasterPayload.stages && currentMasterPayload.stages['7'] && currentMasterPayload.stages['7'].request_payload) ? currentMasterPayload.stages['7'].request_payload : null;
    const ceisaRefLb = (mLbS7Req && mLbS7Req.customs_ceisa_40 && mLbS7Req.customs_ceisa_40.document_number)
        ? mLbS7Req.customs_ceisa_40.document_number
        : ((isIntlFlight ? 'NPE-CEISA4-' : 'REL-DOM-') + new Date().toISOString().slice(0, 10).replace(/-/g, '') + '-' + (String(c.id || '').slice(-5) || '00001'));
    const erpInvLb = (mLbS7Req && mLbS7Req.erp_finance_settlement && mLbS7Req.erp_finance_settlement.invoice_number)
        ? mLbS7Req.erp_finance_settlement.invoice_number
        : `INV-ERP-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${String(c.id || '').slice(-5) || '00001'}`;
    const heaPayFlag = isHea || (payNotif && payNotif.required);
    const erpTotalLb = (mLbS7Req && mLbS7Req.erp_finance_settlement && mLbS7Req.erp_finance_settlement.total_amount_idr)
        ? mLbS7Req.erp_finance_settlement.total_amount_idr
        : Math.round((chargeableWt * 1850) + (commUpper === 'PHARMA' ? 350000 : 0) + heavySurchargeIdr);
    const lbThermalZone = commUpper === 'PHARMA' ? 'COLD_STORAGE_PHARMA_2_8C' : (commUpper === 'PERISHABLE' ? 'CHILLER_BAY_4_10C' : 'AMBIENT_HIGHBAY');

    const lbJson = {
        "event_type": "SMART_SCALE_WEIGHT_ACQUISITION",
        "protocol": "OIML_R76_SMART_SCALE_TCP_JSON",
        "timestamp": new Date().toISOString(),
        "cargo_shipment": {
            "awb_number": c.awb_number,
            "sscc": c.sscc,
            "commodity": c.description,
            "pieces": parseInt(c.quantity),
            "origin_truck": c.truck_plate || "B 8888 KGO"
        },
        "smart_scale_measurement": {
            "platform": "Smart Floor Scale 15-Ton IP68 (OIML R76 Class III)",
            "declared_weight_kg": declaredWt,
            "actual_weight_kg": parseFloat(displayWt.toFixed(1)),
            "volume_cbm": parseFloat(volCbm.toFixed(2)),
            "volumetric_weight_kg": volumetricWt,
            "chargeable_weight_kg": chargeableWt,
            "discrepancy_kg": parseFloat(diff.toFixed(1)),
            "discrepancy_percent": `${diffPercent}%`,
            "tolerance_limit": "±5.00%",
            "max_tolerance_allowed_kg": parseFloat(maxTolKg),
            "tolerance_validation": isWithinTolerance ? "PASSED_WITHIN_TOLERANCE" : "EXCEEDED_TOLERANCE_WARNING",
            "heavy_cargo_rule": "Volume >= 0.90 m³ OR Weight >= 150 kg",
            "is_heavy_cargo": isHea,
            "iata_special_handling": isHea
                ? (heavyByVolume && !heavyByWeight
                    ? `HEA (Heavy Cargo via Volume >= 0.90 m³: ${volCbm.toFixed(2)} m³ - Forklift & Tambahan Biaya)`
                    : "HEA (Heavy Cargo >= 150 kg / >= 0.90 m³ - Forklift Only)")
                : "GEN (General Cargo)",
            "heavy_cargo_surcharge_idr": heavySurchargeIdr,
            "payment_notification": heaPayFlag ? {
                "required": true,
                "billing_code": (payNotif && payNotif.billing_code) ? payNotif.billing_code : `HEA-PAY-${String(c.id || '001').slice(-5)}`,
                "amount_idr": heavySurchargeIdr,
                "message": (payNotif && payNotif.message) ? payNotif.message : `Tambahan pembayaran Heavy Cargo (HEA) Rp ${heavySurchargeIdr.toLocaleString('id-ID')}`
            } : { "required": false, "amount_idr": 0 },
            "billing_action": (!isWithinTolerance || heaPayFlag) ? "ISSUE_ADDITIONAL_PAYMENT_NOTICE" : "STANDARD_INVOICE_CLEARED"
        },
        "uld_container_criteria": {
            "assigned_container": c.uld_code || "AKE-12345-GA",
            "container_type": uldType === 'PMC' ? "PMC (P6P Main Deck Pallet)" : "AKE (LD3 Contour)",
            "container_tare_kg": tareWt,
            "net_cargo_payload_kg": parseFloat(displayWt.toFixed(1)),
            "total_gross_weight_kg": parseFloat(grossUldWt.toFixed(1)),
            "max_gross_weight_capacity_kg": maxUldKg,
            "capacity_utilization_percent": parseFloat(uldUtilization),
            "container_payload_status": isUldFit ? "COMPLIANT_WITHIN_ULD_LIMIT" : "OVERLOAD_EXCEEDS_ULD_LIMIT",
            "assigned_compartment": compartmentCode
        },
        "wcs_mhe_execution": {
            "wcs_controller": "WCS-PLC-ASRS-01",
            "actuator": "ETV (Elevating Transfer Vehicle) & AS-RS ULD Rack",
            "thermal_zone": lbThermalZone,
            "rack_cell_assigned": `ASRS-${uldType.slice(0, 3)}-${String(c.id || '01').slice(-2)}`
        },
        "weight_and_balance_envelope": {
            "aircraft_model": aircraftType,
            "flight_number": flightNum,
            "max_aircraft_payload_capacity_kg": maxAircraftPayloadKg,
            "cumulative_flight_payload_kg": parseFloat((5420.0 + grossUldWt).toFixed(1)),
            "flight_payload_fit": "SAFE_WITHIN_AIRCRAFT_CAPACITY",
            "center_of_gravity_mac": (currentLoadmasterDecision && currentLoadmasterDecision.cg_mac) ? currentLoadmasterDecision.cg_mac : 28.4,
            "safe_cg_envelope": "18.0% - 34.0% MAC",
            "flight_trim_status": "OPTIMAL_SAFETY_TRIM",
            "ready_for_stage7_dispatch": (parseInt(c.current_stage || 1, 10) >= 7)
        }
    };

    if (currentLoadmasterDecision) {
        lbJson.ai_agent_loadmaster = {
            engine: currentLoadmasterDecision.engine,
            decision: currentLoadmasterDecision.decision,
            risk_score: currentLoadmasterDecision.risk_score,
            confidence: currentLoadmasterDecision.confidence,
            cca_required: !!currentLoadmasterDecision.cca_required,
            is_hea: !!currentLoadmasterDecision.is_hea,
            uld_overload: !!currentLoadmasterDecision.uld_overload,
            cg_mac: currentLoadmasterDecision.cg_mac,
            headline: currentLoadmasterDecision.headline,
            actions: currentLoadmasterDecision.actions
        };
    }

    const cgEl = document.getElementById('lb-cg-mac');
    if (cgEl) {
        const cgMac = (currentLoadmasterDecision && currentLoadmasterDecision.cg_mac) ? currentLoadmasterDecision.cg_mac : 28.4;
        cgEl.textContent = `${cgMac}% MAC (Safe)`;
    }

    const wcsThermalEl = document.getElementById('lb-wcs-thermal');
    if (wcsThermalEl) {
        wcsThermalEl.textContent = lbThermalZone;
    }

    const isLoaded = (c.status === 'LOADED');
    const isReturned = (c.status === 'RETURNED_TO_TRUCK');
    const isSuspect = (c.status === 'SUSPECT');
    const stageNum = parseInt(c.current_stage || 1);
    const rejInfo = getCargoRejectionInfo(c);

    const fOpsBadge = document.getElementById('lb-flight-ops-badge');
    const fOpsDot = document.getElementById('lb-flight-ops-dot');
    const fOpsText = document.getElementById('lb-flight-ops-text');
    if (fOpsBadge && fOpsDot && fOpsText) {
        if (isReturned) {
            fOpsBadge.className = 'text-xs font-mono text-orange-800 bg-orange-50 px-3 py-1.5 rounded-xl border border-orange-300 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-orange-600';
            fOpsText.textContent = `⛔ Ditolak Tahap ${rejInfo.stage} · Retur ke Truk (Selesai)`;
        } else if (isSuspect) {
            fOpsBadge.className = 'text-xs font-mono text-rose-700 bg-rose-50 px-3 py-1.5 rounded-xl border border-rose-300 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-rose-600 animate-pulse';
            fOpsText.textContent = '🔒 Dikarantina AVSEC (Tahap 4)';
        } else if (isLoaded) {
            fOpsBadge.className = 'text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-300 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
            fOpsText.textContent = '✓ Tahap 5-6 Selesai · Lanjut Tahap 7';
        } else if (stageNum >= 7) {
            fOpsBadge.className = 'text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-300 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
            fOpsText.textContent = '✓ ULD & CoG Siap · Masuk Flight Dispatch';
        } else if (stageNum >= 5) {
            fOpsBadge.className = 'text-xs font-mono text-[#1E4E79] bg-sky-50 px-3 py-1.5 rounded-xl border border-sky-200 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-sky-500 animate-ping';
            fOpsText.textContent = 'Proses Scale & ULD Build-Up Aktif';
        } else {
            fOpsBadge.className = 'text-xs font-mono text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl border border-gray-200 font-bold flex items-center gap-1.5';
            fOpsDot.className = 'w-2 h-2 rounded-full bg-slate-400';
            fOpsText.textContent = 'Menunggu Penimbangan (Tahap 5)';
        }
    }

    const lbStatusTag = document.getElementById('lb-json-status-tag');
    if (lbStatusTag) {
        if (isReturned) {
            lbStatusTag.className = 'text-[10px] font-mono text-orange-300 bg-orange-950/70 px-2 py-0.5 rounded border border-orange-700/80 font-bold';
            lbStatusTag.textContent = `STOPPED AT STAGE ${rejInfo.stage} · RETURNED TO TRUCK`;
        } else if (stageNum >= 7 && !isSuspect) {
            lbStatusTag.className = 'text-[10px] font-mono text-emerald-300 bg-emerald-950/70 px-2 py-0.5 rounded border border-emerald-700/80 font-bold';
            lbStatusTag.textContent = 'ULD BUILT & COG LOCKED (STAGE 5-6 OK)';
        } else {
            lbStatusTag.className = 'text-[10px] font-mono text-sky-300 bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/80';
            lbStatusTag.textContent = 'SCALE & ULD SYNC ACTIVE';
        }
    }

    const lbReturnedBanner = document.getElementById('lb-returned-completed-banner');
    const lbReturnedTitle = document.getElementById('lb-returned-title');
    const lbReturnedDetail = document.getElementById('lb-returned-detail');
    if (lbReturnedBanner) {
        if (isReturned) {
            lbReturnedBanner.classList.remove('hidden');
            if (lbReturnedTitle) {
                lbReturnedTitle.textContent = `DITOLAK DI ${rejInfo.stageLabel.toUpperCase()} & DIKEMBALIKAN KE TRUK (SELESAI)`;
            }
            if (lbReturnedDetail) {
                lbReturnedDetail.textContent = `Alasan: ${rejInfo.reason}${rejInfo.receipt ? ` · No. BA Retur: ${rejInfo.receipt}` : ''} · Kargo kembali ke ${c.truck_plate || 'truk pengangkut'} dan dihentikan sampai di sini.`;
            }
        } else {
            lbReturnedBanner.classList.add('hidden');
        }
    }

    const lbOverloadBanner = document.getElementById('lb-overload-return-banner');
    const lbOverloadDetail = document.getElementById('lb-overload-return-detail');
    const hasOverloadState = (!isReturned && !isSuspect && !isLoaded && stageNum >= 6 && (!isUldFit || Boolean(currentLoadmasterDecision && currentLoadmasterDecision.uld_overload)));
    if (lbOverloadBanner) {
        if (hasOverloadState) {
            lbOverloadBanner.classList.remove('hidden');
            if (lbOverloadDetail) {
                lbOverloadDetail.textContent = `Berat Gross ULD (${grossUldWt.toFixed(1)} kg = kargo ${displayWt.toFixed(1)} kg + tare ${tareWt.toFixed(0)} kg) melebihi kapasitas ${uldType} (${Math.round(maxUldKg).toLocaleString('id-ID')} kg). Klik "Tolak & Kembalikan ke Truk" untuk menghentikan proses & retur kargo.`;
            }
        } else {
            lbOverloadBanner.classList.add('hidden');
        }
    }

    const s6Banner = document.getElementById('lb-stage6-ready-banner');
    const s6Detail = document.getElementById('lb-stage6-ready-detail');
    if (s6Banner) {
        if (stageNum >= 7 && !isSuspect && !isReturned) {
            s6Banner.classList.remove('hidden');
            if (s6Detail) {
                s6Detail.textContent = `ULD ${c.uld_code || 'AKE-12345-GA'} (${grossUldWt.toFixed(1)} kg, Zona ${lbThermalZone}) sudah terkunci dengan CoG aman. Silakan lanjut ke Flight Dispatch (Tahap 7).`;
            }
        } else {
            s6Banner.classList.add('hidden');
        }
    }

    const lockLbActions = (isReturned || isSuspect);
    ['lb-btn-weigh-stage5', 'lb-btn-buildup-stage6', 'lb-btn-tolerance-test'].forEach(btnId => {
        const b = document.getElementById(btnId);
        if (!b) return;
        b.disabled = lockLbActions;
        b.classList.toggle('opacity-45', lockLbActions);
        b.classList.toggle('pointer-events-none', lockLbActions);
    });

    const btnGoDispatch = document.getElementById('lb-btn-go-dispatch');
    if (btnGoDispatch) {
        const canDispatch = !lockLbActions && (isLoaded || stageNum >= 7);
        btnGoDispatch.disabled = lockLbActions;
        btnGoDispatch.classList.toggle('opacity-45', lockLbActions);
        btnGoDispatch.classList.toggle('pointer-events-none', lockLbActions);
        btnGoDispatch.className = canDispatch
            ? 'w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#A1D0F7] via-[#BAE9F4] to-[#FFDCA9] hover:from-[#8EC5F5] hover:to-[#FFD08C] text-[#0F2942] border border-white/80 font-bold text-xs shadow-md transition-all flex items-center text-center gap-1.5 transform hover:-translate-y-0.5 cursor-pointer'
            : ('w-full sm:w-auto justify-center px-4 py-2.5 rounded-xl bg-[#0F2942] hover:bg-slate-800 text-white font-bold text-xs shadow-md transition-all flex items-center text-center gap-1.5 ' + (lockLbActions ? 'opacity-45 pointer-events-none' : 'transform hover:-translate-y-0.5 cursor-pointer'));
    }

    if (Array.isArray(currentUldsList) && currentUldsList.length) {
        renderUldContainersTable(currentUldsList);
    }

    renderLoadmasterAgentPanelBox(currentLoadmasterDecision);

    const streamDisp = document.getElementById('lb-json-stream-display');
    if (streamDisp) streamDisp.textContent = JSON.stringify(lbJson, null, 2);
    const lbDisp = document.getElementById('lbPayloadDisplay');
    if (lbDisp) lbDisp.textContent = JSON.stringify(lbJson, null, 2);
}

function renderFlightDispatchDashboard(c) {
    if (!c) return;
    const declaredWt = parseFloat(c.declared_weight_kg || 150.0);
    const actualWt = c.actual_weight_kg ? parseFloat(c.actual_weight_kg) : (parseInt(c.current_stage || 1, 10) >= 6 ? declaredWt : 0.0);
    const displayWt = actualWt > 0 ? actualWt : declaredWt;
    const diff = displayWt - declaredWt;
    const isWithinTolerance = declaredWt > 0 ? (Math.abs(diff / declaredWt) <= 0.05) : true;
    const volCbm = parseFloat(c.volume_cbm || currentLoadmasterDecision?.volume_cbm || currentMasterPayload?.cargo_identity?.volume_cbm || 0)
        || +(Math.max(0.15, ((parseInt(c.quantity || 1, 10) * 0.012) + (displayWt / 450.0))).toFixed(2));
    const volumetricWt = +(volCbm * 166.67).toFixed(1);
    const chargeableWt = +Math.max(displayWt, volumetricWt).toFixed(1);
    const heavyByVolume = volCbm >= 0.90;
    const heavyByWeight = declaredWt >= 150.0 || displayWt >= 150.0;
    const isHea = heavyByVolume || heavyByWeight || !!(currentLoadmasterDecision && currentLoadmasterDecision.is_hea);
    const payNotif = (currentLoadmasterDecision && currentLoadmasterDecision.payment_notification)
        || currentMasterPayload?.virtual_hardware_layer1_feed?.smart_floor_scale?.payment_notification
        || null;
    const heavySurchargeIdr = isHea
        ? (payNotif && payNotif.amount_idr ? parseInt(payNotif.amount_idr, 10) : (250000 + Math.round(Math.max(0, chargeableWt - 150) * 500)))
        : 0;

    const uldType = (c.uld_type || 'AKE').toUpperCase();
    const tareWt = (uldType === 'PMC') ? 110.0 : 75.0;
    const grossUldWt = displayWt + tareWt;
    const flightNum = c.flight_number || 'GA-707';
    const aircraftType = c.aircraft_type || (isInternationalCargoRouteJs(c.flight_destination || '', flightNum, c.consignee || '') ? 'Boeing 777F' : 'Boeing 737-800F');
    const lbDest = c.flight_destination || ((c.consignee && /singapore|sg/i.test(c.consignee)) ? 'SIN' : 'DPS');
    const commUpper = (c.commodity_type || 'GENERAL').toUpperCase();
    const coldChainFeeIdr = (commUpper === 'PHARMA') ? 350000 : 0;
    const isIntlFlight = isInternationalCargoRouteJs(lbDest, flightNum, c.consignee || '');

    const mS7Req = (currentMasterPayload && currentMasterPayload.stages && currentMasterPayload.stages['7'] && currentMasterPayload.stages['7'].request_payload)
        ? currentMasterPayload.stages['7'].request_payload
        : null;
    const mS7Resp = (currentMasterPayload && currentMasterPayload.stages && currentMasterPayload.stages['7'] && currentMasterPayload.stages['7'].response_payload)
        ? currentMasterPayload.stages['7'].response_payload
        : null;

    const isLoaded = (c.status === 'LOADED');
    const stageNum = parseInt(c.current_stage || 1, 10);
    const canDispatch = isLoaded || (stageNum >= 7 && c.status !== 'SUSPECT' && c.status !== 'RETURNED_TO_TRUCK');

    const loadsheetNo = (mS7Req && mS7Req.loadsheet_number)
        ? mS7Req.loadsheet_number
        : `LS-${flightNum.replace(/[^A-Z0-9]/gi, '')}-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}`;
    const ceisaRef = (mS7Req && mS7Req.customs_ceisa_40 && mS7Req.customs_ceisa_40.document_number)
        ? mS7Req.customs_ceisa_40.document_number
        : ((isIntlFlight ? 'NPE-CEISA4-' : 'REL-DOM-') + new Date().toISOString().slice(0, 10).replace(/-/g, '') + '-' + (String(c.id || '').slice(-5) || '00001'));
    const erpInv = (mS7Req && mS7Req.erp_finance_settlement && mS7Req.erp_finance_settlement.invoice_number)
        ? mS7Req.erp_finance_settlement.invoice_number
        : `INV-ERP-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${String(c.id || '').slice(-5) || '00001'}`;
    const erpTotal = (mS7Req && mS7Req.erp_finance_settlement && mS7Req.erp_finance_settlement.total_amount_idr)
        ? parseInt(mS7Req.erp_finance_settlement.total_amount_idr, 10)
        : Math.round((chargeableWt * 1850) + coldChainFeeIdr + heavySurchargeIdr);
    const heaPayFlag = isHea || (payNotif && payNotif.required);

    // Header status badge
    const fdBadge = document.getElementById('fd-dispatch-status-badge');
    const fdDot = document.getElementById('fd-dispatch-dot');
    const fdText = document.getElementById('fd-dispatch-text');
    const fdReturned = (c.status === 'RETURNED_TO_TRUCK');
    const fdSuspect = (c.status === 'SUSPECT');
    if (fdBadge && fdDot && fdText) {
        if (fdReturned) {
            fdBadge.className = 'text-xs font-mono text-orange-800 bg-orange-50 px-3 py-1.5 rounded-xl border border-orange-300 font-bold flex items-center gap-1.5';
            fdDot.className = 'w-2 h-2 rounded-full bg-orange-600';
            fdText.textContent = `⛔ Ditolak di Tahap ${stageNum} · Retur ke Truk`;
        } else if (fdSuspect) {
            fdBadge.className = 'text-xs font-mono text-rose-700 bg-rose-50 px-3 py-1.5 rounded-xl border border-rose-300 font-bold flex items-center gap-1.5';
            fdDot.className = 'w-2 h-2 rounded-full bg-rose-600 animate-pulse';
            fdText.textContent = '🔒 Dikunci di Karantina AVSEC';
        } else if (isLoaded) {
            fdBadge.className = 'text-xs font-mono text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-300 font-bold flex items-center gap-1.5';
            fdDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
            fdText.textContent = '✓ LOADED · EFB, CEISA & ERP Terkirim';
        } else if (canDispatch) {
            fdBadge.className = 'text-xs font-mono text-[#1E4E79] bg-sky-50 px-3 py-1.5 rounded-xl border border-sky-200 font-bold flex items-center gap-1.5';
            fdDot.className = 'w-2 h-2 rounded-full bg-sky-500 animate-ping';
            fdText.textContent = 'Siap Finalisasi Manifes (Tahap 7)';
        } else {
            fdBadge.className = 'text-xs font-mono text-slate-600 bg-slate-100 px-3 py-1.5 rounded-xl border border-gray-200 font-bold flex items-center gap-1.5';
            fdDot.className = 'w-2 h-2 rounded-full bg-slate-400';
            fdText.textContent = 'Menunggu Tahap 6 (Build-Up ULD)';
        }
    }

    // KPI Cards
    const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
    setTxt('fd-kpi-loadsheet', isLoaded ? loadsheetNo : (canDispatch ? `${loadsheetNo} (Draft)` : 'Menunggu Tahap 7'));
    setTxt('fd-kpi-ceisa', ceisaRef);
    setTxt('fd-kpi-ceisa-sub', isIntlFlight ? 'Ekspor CEISA 4.0 (NPE/PEB)' : 'Pelepasan Domestik');
    setTxt('fd-kpi-erp-total', `Rp ${erpTotal.toLocaleString('id-ID')}`);
    setTxt('fd-kpi-erp-inv', erpInv);
    setTxt('fd-kpi-flight', `${flightNum} (${lbDest})`);
    setTxt('fd-kpi-aircraft-status', `${aircraftType} · ${isLoaded ? 'LOADED' : (canDispatch ? 'READY RAMP' : 'PENDING ULD')}`);

    // 3 Dedicated Stage 7 Cards
    setTxt('fd-loadsheet-code', isLoaded ? loadsheetNo : (canDispatch ? `${loadsheetNo}` : 'LS-PENDING'));
    setTxt('fd-flight-route', `CGK -> ${lbDest}`);
    setTxt('fd-uld-loaded', `${c.uld_code || 'AKE-12345-GA'} (${grossUldWt.toFixed(1)} kg)`);
    const efbStatusEl = document.getElementById('fd-efb-status');
    const efbBadgeEl = document.getElementById('fd-efb-badge');
    if (efbStatusEl) {
        efbStatusEl.textContent = isLoaded ? 'TERKIRIM KE KOKPIT' : (canDispatch ? 'SIAP KIRIM' : 'MENUNGGU ULD');
        efbStatusEl.className = isLoaded ? 'text-emerald-700 font-mono font-bold' : 'text-amber-600 font-mono';
    }
    if (efbBadgeEl) {
        efbBadgeEl.textContent = isLoaded ? 'SENT TO EFB' : (canDispatch ? 'DRAFT READY' : 'LOCKED');
        efbBadgeEl.className = isLoaded
            ? 'text-[9px] font-bold px-2 py-0.5 rounded border bg-emerald-50 text-emerald-700 border-emerald-200'
            : 'text-[9px] font-bold px-2 py-0.5 rounded border bg-amber-50 text-amber-700 border-amber-200';
    }

    setTxt('fd-ceisa-doc', ceisaRef);
    setTxt('fd-ceisa-portal', isIntlFlight ? 'CEISA 4.0 (Bea Cukai)' : 'Domestik CGK-DPS');
    setTxt('fd-ceisa-status', isIntlFlight ? 'SPPB_NPE_GRANTED' : 'DOMESTIC_VERIFIED');
    const ceisaBadgeEl = document.getElementById('fd-ceisa-badge');
    if (ceisaBadgeEl) ceisaBadgeEl.textContent = isIntlFlight ? 'INTL NPE' : 'DOMESTIC';

    setTxt('fd-erp-total-detail', `Rp ${erpTotal.toLocaleString('id-ID')}`);
    setTxt('fd-erp-invoice', erpInv);
    setTxt('fd-erp-chargeable', `${chargeableWt.toFixed(1)} kg`);
    const surParts = [];
    if (coldChainFeeIdr > 0) surParts.push(`Cold Rp ${(coldChainFeeIdr / 1000).toFixed(0)}k`);
    if (heaPayFlag && heavySurchargeIdr > 0) surParts.push(`HEA Rp ${heavySurchargeIdr.toLocaleString('id-ID')}`);
    setTxt('fd-erp-surcharges', surParts.length ? surParts.join(' + ') : 'Reguler');
    const erpBadgeEl = document.getElementById('fd-erp-badge');
    if (erpBadgeEl) {
        erpBadgeEl.textContent = isLoaded ? 'POSTED' : (heaPayFlag ? 'HEA + e-CCA' : 'READY');
        erpBadgeEl.className = isLoaded
            ? 'text-[9px] font-bold px-2 py-0.5 rounded border bg-emerald-50 text-emerald-700 border-emerald-200'
            : (heaPayFlag
                ? 'text-[9px] font-bold px-2 py-0.5 rounded border bg-amber-50 text-amber-800 border-amber-200'
                : 'text-[9px] font-bold px-2 py-0.5 rounded border bg-slate-100 text-slate-700 border-gray-200');
    }

    // Stream tags & banners
    const fdStatusTag = document.getElementById('fd-json-status-tag');
    const fdPing = document.getElementById('fd-json-indicator-ping');
    const fdDotEl = document.getElementById('fd-json-indicator-dot');
    if (fdStatusTag) {
        if (isLoaded) {
            fdStatusTag.className = 'text-[10px] font-mono text-emerald-300 bg-emerald-950/70 px-2 py-0.5 rounded border border-emerald-700/80 font-bold';
            fdStatusTag.textContent = 'DISPATCHED · LOADED & SETTLED';
            if (fdPing) fdPing.className = 'animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75';
            if (fdDotEl) fdDotEl.className = 'relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500';
        } else if (canDispatch) {
            fdStatusTag.className = 'text-[10px] font-mono text-sky-300 bg-teal-950/60 px-2 py-0.5 rounded border border-sky-800/80';
            fdStatusTag.textContent = 'READY FOR FINAL DISPATCH';
        } else {
            fdStatusTag.className = 'text-[10px] font-mono text-amber-300 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/80';
            fdStatusTag.textContent = 'AWAITING STAGE 5-6 COMPLETION';
        }
    }

    const waitBanner = document.getElementById('fd-waiting-banner');
    if (waitBanner) {
        if (!isLoaded && !canDispatch) waitBanner.classList.remove('hidden');
        else waitBanner.classList.add('hidden');
    }

    const fdDoneBanner = document.getElementById('fd-stage7-completed-banner');
    const fdDoneDetail = document.getElementById('fd-stage7-completed-detail');
    const fdBadgesBox = document.getElementById('fd-ceisa-erp-badges');
    if (fdDoneBanner) {
        if (isLoaded) {
            fdDoneBanner.classList.remove('hidden');
            if (fdDoneDetail) {
                fdDoneDetail.textContent = `Electronic Loadsheet ${loadsheetNo} terkirim ke Kokpit (EFB) ${flightNum} & ULD ${c.uld_code || 'AKE-12345-GA'} (${grossUldWt.toFixed(1)} kg) telah dimuat ke pesawat.`;
            }
            if (fdBadgesBox) {
                const ccaBadge = !isWithinTolerance
                    ? '<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 text-[10px] font-mono font-bold">e-CCA Diterbitkan</span>'
                    : '';
                const heaBadgeS7 = heaPayFlag
                    ? `<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-mono font-bold">HEA +Rp ${heavySurchargeIdr.toLocaleString('id-ID')}</span>`
                    : '';
                fdBadgesBox.innerHTML = `
                    <span class="px-2 py-0.5 rounded bg-white text-emerald-800 border border-emerald-200 text-[10px] font-mono font-bold">CEISA 4.0: ${escapeHtml(ceisaRef)}</span>
                    <span class="px-2 py-0.5 rounded bg-white text-[#1E4E79] border border-sky-200 text-[10px] font-mono font-bold">${escapeHtml(erpInv)} &middot; Rp ${erpTotal.toLocaleString('id-ID')}</span>
                    ${ccaBadge}
                    ${heaBadgeS7}
                `;
            }
        } else {
            fdDoneBanner.classList.add('hidden');
            if (fdBadgesBox) fdBadgesBox.innerHTML = '';
        }
    }

    const fdBtnStage7 = document.getElementById('fd-btn-finalize-stage7');
    if (fdBtnStage7) {
        fdBtnStage7.disabled = !canDispatch;
        if (isLoaded) {
            fdBtnStage7.className = 'px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer';
            fdBtnStage7.innerHTML = '<i class="fa-solid fa-circle-check mr-1.5"></i><span>Sudah Terkirim &amp; Dimuat (Selesai)</span>';
        } else {
            fdBtnStage7.className = 'px-4 py-2.5 rounded-xl bg-[#0F2942] hover:bg-slate-800 text-white font-bold text-xs shadow-md transition-all flex items-center transform hover:-translate-y-0.5 cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed disabled:transform-none';
            fdBtnStage7.innerHTML = '<i class="fa-solid fa-plane-departure mr-1.5"></i><span>Finalisasi Manifes, CEISA &amp; ERP (Tahap 7)</span>';
        }
    }

    const fdBtnLive = document.getElementById('fd-btn-open-live');
    const fdLblLive = document.getElementById('fd-btn-open-live-label');
    if (fdBtnLive) {
        fdBtnLive.disabled = !canDispatch;
        if (fdLblLive) {
            if (isLoaded) {
                fdLblLive.textContent = 'Buka Simulasi Live 3D (Boeing 777F)';
            } else if (canDispatch) {
                fdLblLive.textContent = 'Kirim & Buka Simulasi Live 3D';
            } else {
                fdLblLive.textContent = 'Kirim & Buka Simulasi Live (Tersedia di Tahap 7)';
            }
        }
    }

    const fdJson = {
        "event_type": "FLIGHT_MANIFEST_FINALIZATION",
        "protocol": "IATA_ELECTRONIC_LOADSHEET_AND_CEISA_ERP",
        "timestamp": new Date().toISOString(),
        "cargo_identity": {
            "cargo_id": c.id,
            "awb_number": c.awb_number,
            "sscc": c.sscc,
            "commodity_type": c.commodity_type,
            "chargeable_weight_kg": chargeableWt
        },
        "flight_and_efb": {
            "flight_number": flightNum,
            "aircraft_type": aircraftType,
            "route": `CGK -> ${lbDest}`,
            "loadsheet_number": loadsheetNo,
            "uld_code": c.uld_code || 'AKE-12345-GA',
            "gross_uld_weight_kg": parseFloat(grossUldWt.toFixed(1)),
            "electronic_loadsheet_status": isLoaded ? "SENT_TO_COCKPIT_EFB" : (canDispatch ? "READY_FOR_EFB_DISPATCH" : "PENDING_ULD_ALLOCATION")
        },
        "customs_ceisa_40": mS7Req && mS7Req.customs_ceisa_40 ? mS7Req.customs_ceisa_40 : {
            "portal": isIntlFlight ? "CEISA 4.0 Bea Cukai RI (NPE/PEB)" : "Domestik Non-Kepabeanan",
            "document_number": ceisaRef,
            "customs_status": isIntlFlight ? "SPPB_NPE_GRANTED" : "EXEMPT_DOMESTIC_VERIFIED"
        },
        "erp_finance_settlement": mS7Req && mS7Req.erp_finance_settlement ? mS7Req.erp_finance_settlement : {
            "invoice_number": erpInv,
            "chargeable_weight_kg": chargeableWt,
            "cold_chain_surcharge_idr": coldChainFeeIdr,
            "heavy_cargo_surcharge_idr": heavySurchargeIdr,
            "total_amount_idr": erpTotal,
            "payment_status": isLoaded ? "AUTO_BILLED_TO_SHIPPER" : (heaPayFlag ? "INCLUDES_HEA_SURCHARGE" : "READY_FOR_POSTING")
        },
        "dispatch_response": mS7Resp || {
            "workflow_completed": isLoaded,
            "aircraft_ramp_status": isLoaded ? "LOADED_AND_READY_FOR_PUSHBACK" : "STAGED_AT_AIRSIDE"
        }
    };

    const fdStreamEl = document.getElementById('fd-json-stream-display');
    if (fdStreamEl) fdStreamEl.textContent = JSON.stringify(fdJson, null, 2);
    const fdDispEl = document.getElementById('fdPayloadDisplay');
    if (fdDispEl) fdDispEl.textContent = JSON.stringify(fdJson, null, 2);
}

function renderUldContainersTable(ulds) {
    const tbody = document.getElementById('lb-uld-table-body');
    if (!tbody || !Array.isArray(ulds)) return;
    tbody.innerHTML = ulds.map(u => {
        const isDone = (u.status === 'LOADED' || u.status === 'FULL');
        const badgeCls = isDone
            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
            : 'bg-sky-50 text-[#1E4E79] border border-sky-200';
        const statusText = u.status === 'LOADED' ? 'LOADED (Terkirim)' : u.status;
        return `
            <tr class="hover:bg-slate-50/70 transition-colors">
                <td class="py-2 px-3 font-mono font-bold text-[#0F2942]">${escapeHtml(u.uld_code)}</td>
                <td class="py-2 px-3 font-semibold">${escapeHtml(u.uld_type)}</td>
                <td class="py-2 px-3 font-mono text-emerald-700 font-bold">${parseFloat(u.current_weight_kg || 0).toFixed(1)} kg</td>
                <td class="py-2 px-3 font-mono text-slate-500">${parseFloat(u.max_weight_kg || 1588).toFixed(1)} kg</td>
                <td class="py-2 px-3">
                    <span class="font-bold text-[#1E4E79]">${escapeHtml(u.flight_number || 'GA-707')}</span> &bull;
                    <span class="text-slate-500 font-mono">${escapeHtml(u.compartment)}</span>
                </td>
                <td class="py-2 px-3">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeCls}">
                        ${escapeHtml(statusText)}
                    </span>
                </td>
            </tr>
        `;
    }).join('');
}

// ═══════════════════════════════════════════════════════════════════════════════
// PENGUJIAN INTERAKTIF TOLERANSI IATA ±5% & PROTEKSI OVERLOAD ULD AKE
// ═══════════════════════════════════════════════════════════════════════════════

function openToleranceTestModal() {
    if (!currentCargoData) return;
    const declared = parseFloat(currentCargoData.declared_weight_kg || 150.0);
    const maxTol = (declared * 0.05).toFixed(1);
    const exWithin = +(declared * 1.04).toFixed(1); // +4.0% (misal 150 -> 156 kg)
    const exExceeded = +(declared * 1.075).toFixed(1); // +7.5% (misal 150 -> 161.3 kg)

    Swal.fire({
        title: 'Uji Toleransi IATA & Batas ULD',
        html: `
            <div class="text-xs text-left p-3.5 rounded-xl bg-slate-50 border border-gray-200 space-y-3 mt-2">
                <div class="pb-2 border-b border-gray-200">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Kargo Terpilih</span>
                    <strong class="text-[#0F2942]">${escapeHtml(currentCargoData.awb_number)}</strong> &bull; 
                    Deklarasi Berat: <strong class="text-emerald-700 font-mono">${declared.toFixed(1)} kg</strong>
                    <div class="text-[11px] text-slate-500 mt-0.5">Batas Toleransi IATA &plusmn;5%: <strong>&plusmn;${maxTol} kg</strong> (${(declared - parseFloat(maxTol)).toFixed(1)} s/d ${(declared + parseFloat(maxTol)).toFixed(1)} kg)</div>
                </div>

                <p class="font-bold text-[#0F2942] text-[11px]">Pilih Skenario Pengujian Tahap 5 &amp; 6:</p>

                <div class="space-y-2">
                    <button type="button" onclick="executeScaleToleranceTest('within', ${declared})" class="w-full text-left p-2.5 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 transition-all cursor-pointer">
                        <div class="flex items-center justify-between">
                            <strong class="text-emerald-800 text-xs"><i class="fa-solid fa-circle-check mr-1.5"></i>1. Uji Lolos Toleransi (&plusmn;5% IATA)</strong>
                            <span class="text-[10px] font-mono font-bold text-emerald-700 bg-emerald-200/60 px-1.5 py-0.5 rounded">+4.0% (${exWithin} kg)</span>
                        </div>
                        <p class="text-[10.5px] text-emerald-700 mt-1">Aktual ${exWithin} kg vs Deklarasi ${declared} kg (selisih +${(exWithin - declared).toFixed(1)} kg). Sesuai IATA CSC Res. 600b, kargo lolos langsung ke ULD build-up.</p>
                    </button>

                    <button type="button" onclick="executeScaleToleranceTest('exceeded', ${declared})" class="w-full text-left p-2.5 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 transition-all cursor-pointer">
                        <div class="flex items-center justify-between">
                            <strong class="text-amber-800 text-xs"><i class="fa-solid fa-triangle-exclamation mr-1.5"></i>2. Uji Melebihi Toleransi (&gt;5% Discrepancy)</strong>
                            <span class="text-[10px] font-mono font-bold text-amber-700 bg-amber-200/60 px-1.5 py-0.5 rounded">+7.5% (${exExceeded} kg)</span>
                        </div>
                        <p class="text-[10.5px] text-amber-700 mt-1">Aktual ${exExceeded} kg (selisih +${(exExceeded - declared).toFixed(1)} kg). Men-trigger peringatan CCA (Cargo Charges Correction Advice) &amp; sinkronisasi berat fisik ke Load Planning.</p>
                    </button>

                    <button type="button" onclick="executeScaleToleranceTest('overload', ${declared})" class="w-full text-left p-2.5 rounded-xl border border-rose-300 bg-rose-50 hover:bg-rose-100 transition-all cursor-pointer">
                        <div class="flex items-center justify-between">
                            <strong class="text-rose-800 text-xs"><i class="fa-solid fa-ban mr-1.5"></i>3. Uji Proteksi Overload Kontainer ULD AKE</strong>
                            <span class="text-[10px] font-mono font-bold text-rose-700 bg-rose-200/60 px-1.5 py-0.5 rounded">&gt; 1.588 kg (Overload)</span>
                        </div>
                        <p class="text-[10.5px] text-rose-700 mt-1">Mensimulasikan kargo berat 1.550 kg (Gross ULD 1.625 kg &gt; 1.588 kg batas AKE). Sistem menolak muatan masuk kontainer AKE untuk mencegah kerusakan struktural pesawat.</p>
                    </button>
                </div>
            </div>
        `,
        showConfirmButton: false,
        showCancelButton: true,
        cancelButtonText: 'Tutup',
        cancelButtonColor: '#94a3b8',
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200 max-w-lg' }
    });
}

function executeScaleToleranceTest(scenario, declared) {
    if (!currentCargoData || simStageInFlight) return;
    simStageInFlight = true;
    Swal.close();
    const idempKey5 = getOrCreateStageIdempKey(currentCargoData, 5, 'SCALE_' + scenario);
    let payloadData = {
        cargo_id: currentCargoData.id,
        stage: 5,
        action: 'advance',
        idempotency_key: idempKey5
    };

    if (scenario === 'within') {
        payloadData.actual_weight = +(declared * 1.04).toFixed(1);
    } else if (scenario === 'exceeded') {
        payloadData.simulate_exceeded_tolerance = true;
    } else if (scenario === 'overload') {
        payloadData.actual_weight = 1550.0;
    }

    Swal.fire({
        title: 'AI Loadmaster Menimbang di Smart Scale...',
        text: 'Membaca telemetri sensor load cell & mengevaluasi standar IATA...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    fetch('api/simulate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Idempotency-Key': idempKey5
        },
        body: JSON.stringify(payloadData)
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success) {
            if (res.loadmaster_agent) {
                currentLoadmasterDecision = res.loadmaster_agent;
                renderLoadmasterAgentPanelBox(currentLoadmasterDecision);
            }
            Swal.fire({
                title: 'Peringatan Operasional!',
                text: res.message,
                icon: 'error',
                confirmButtonColor: '#1E4E79',
                background: '#ffffff',
                color: '#0F2942',
                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
            });
            return;
        }

        if (res.cargo) {
            currentCargoData = res.cargo;
            renderCargoHeader(currentCargoData);
        }
        if (res.payload) currentMasterPayload = res.payload;
        if (res.loadmaster_agent) currentLoadmasterDecision = res.loadmaster_agent;
        broadcastLiveStageUpdate(currentCargoData, res, 5);

        if (scenario === 'overload') {
            const idempKey6 = getOrCreateStageIdempKey(currentCargoData, 6, 'ULD_OVERLOAD');
            // Lanjutkan langsung ke Tahap 6 untuk menguji AI Agent Overload Blocker pada kontainer AKE (1.588 kg)
            return fetch('api/simulate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Idempotency-Key': idempKey6
                },
                body: JSON.stringify({
                    cargo_id: currentCargoData.id,
                    stage: 6,
                    action: 'advance',
                    target_uld_type: 'AKE',
                    idempotency_key: idempKey6
                })
            })
            .then(r2 => r2.json())
            .then(res6 => {
                if (res6.cargo) currentCargoData = res6.cargo;
                if (res6.loadmaster_agent) {
                    currentLoadmasterDecision = res6.loadmaster_agent;
                }
                broadcastLiveStageUpdate(currentCargoData, res6, 6);
                const heaHtml6 = buildScaleHeaNoticeHtml(res6);
                Swal.fire({
                    title: res6.overload ? 'AI Loadmaster: OVERLOAD PREVENTED!' : 'Hasil Konsolidasi ULD',
                    html: `<p class="text-sm text-slate-600">${escapeHtml(res6.message || '')}</p>${heaHtml6}`,
                    icon: res6.overload ? 'error' : (heaHtml6 ? 'warning' : 'success'),
                    showCancelButton: Boolean(res6.overload),
                    confirmButtonColor: res6.overload ? '#be123c' : (heaHtml6 ? '#d97706' : '#1E4E79'),
                    cancelButtonColor: '#64748b',
                    confirmButtonText: res6.overload ? 'Tolak & Kembalikan Barang ke Truk' : 'OK',
                    cancelButtonText: 'Tetap di Tahap 6',
                    background: '#ffffff',
                    color: '#0F2942',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                }).then(swOver => {
                    if (res6.overload && swOver.isConfirmed) {
                        executeStageAction(6, 'RETURN_TO_TRUCK');
                    } else {
                        initSimulation(currentCargoData.id, 6, currentSystemDashboard);
                    }
                });
            });
        }

        const isExceeded = scenario === 'exceeded';
        const heaHtml5 = buildScaleHeaNoticeHtml(res);
        Swal.fire({
            title: isExceeded ? 'AI Loadmaster: Terbitkan e-CCA!' : (heaHtml5 ? 'Terverifikasi · Heavy Cargo (HEA)' : 'AI Loadmaster: Terverifikasi!'),
            html: `<p class="text-sm text-slate-600">${escapeHtml(res.message || '')}</p>${heaHtml5}`,
            icon: (isExceeded || heaHtml5) ? 'warning' : 'success',
            confirmButtonColor: (isExceeded || heaHtml5) ? '#d97706' : '#1E4E79',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(() => {
            initSimulation(currentCargoData.id, 5, currentSystemDashboard);
        });
    })
    .catch(err => {
        Swal.fire({
            title: 'Error',
            text: 'Gagal melakukan uji penimbangan: ' + err,
            icon: 'error',
            confirmButtonColor: '#1E4E79',
            background: '#ffffff',
            color: '#0F2942'
        });
    })
    .finally(() => {
        simStageInFlight = false;
    });
}

function buildScaleHeaNoticeHtml(resp) {
    const payNotif = resp?.payment_notification || resp?.loadmaster_agent?.payment_notification || null;
    const isHeaResp = !!(payNotif?.required || resp?.heavy_cargo?.is_hea || resp?.loadmaster_agent?.is_hea || resp?.cargo?.is_heavy_cargo);
    if (!isHeaResp) return '';
    const surcharge = Number(payNotif?.amount_idr || resp?.heavy_cargo?.surcharge_idr || resp?.cargo?.heavy_cargo_surcharge_idr || 250000);
    const reason = payNotif?.reason || 'Melebihi ambang Heavy Cargo (>= 0.90 m³ atau >= 150 kg)';
    const billCode = payNotif?.billing_code || 'HEA-SURCHARGE';
    return `<div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-300 text-left text-xs text-amber-950">
        <div class="flex items-center justify-between gap-2 font-extrabold text-amber-800">
            <span><i class="fa-solid fa-credit-card mr-1.5"></i>Notifikasi Tambahan Pembayaran (HEA)</span>
            <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-200/80">${escapeHtml(billCode)}</span>
        </div>
        <p class="mt-1 text-[11px] text-amber-900">Pemicu: <strong>${escapeHtml(reason)}</strong></p>
        <p class="mt-1 font-mono font-black text-sm text-rose-700">+ Rp ${surcharge.toLocaleString('id-ID')}</p>
    </div>`;
}


// ═══════════════════════════════════════════════════════════════════════════════
// MASTER CARGO JSON PAYLOAD MODAL & EXPORT HANDLERS (HARDWARE REPLACEMENT PoC)
// ═══════════════════════════════════════════════════════════════════════════════

function openMasterCargoPayloadModal() {
    if (!currentCargoData) return;
    const modal = document.getElementById('masterCargoPayloadModal');
    const modalBadge = document.getElementById('modal-payload-badge');
    const modalAwb = document.getElementById('modal-cargo-awb');
    const modalDisplay = document.getElementById('modalJsonDisplay');

    const payloadId = 'CMP-' + currentCargoData.id;
    if (modalBadge) modalBadge.textContent = payloadId;
    if (modalAwb) modalAwb.textContent = `${currentCargoData.awb_number} (${currentCargoData.description})`;

    const targetPayload = currentMasterPayload || {
        "cargo_payload_id": payloadId,
        "identity": currentCargoData,
        "note": "Memuat master payload dari server..."
    };

    if (modalDisplay) {
        modalDisplay.textContent = JSON.stringify(targetPayload, null, 2);
    }
    if (modal) modal.classList.remove('hidden');
}

function closeMasterCargoPayloadModal() {
    const modal = document.getElementById('masterCargoPayloadModal');
    if (modal) modal.classList.add('hidden');
}

function copyMasterPayloadJson() {
    if (!currentCargoData) return;
    const targetPayload = currentMasterPayload || currentCargoData;
    const text = JSON.stringify(targetPayload, null, 2);
    navigator.clipboard.writeText(text).then(() => {
        Swal.fire({
            toast: true,
            position: 'top-end',
            title: `Master JSON Payload (CMP-${currentCargoData.id}) berhasil disalin!`,
            icon: 'success',
            showConfirmButton: false,
            timer: 2000,
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-xl shadow-lg border border-gray-200' }
        });
    });
}

function downloadMasterPayloadJson() {
    if (!currentCargoData) return;
    const payloadId = 'CMP-' + currentCargoData.id;
    const targetPayload = currentMasterPayload || currentCargoData;
    const text = JSON.stringify(targetPayload, null, 2);
    const blob = new Blob([text], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${payloadId}-Master-Payload.json`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

function renderAvsecAgentPanelBox(agent) {
    const box = document.getElementById('avsec-ai-agent-box');
    if (!box) return;
    if (!agent || !agent.decision) {
        box.classList.add('hidden');
        return;
    }
    box.classList.remove('hidden');
    const isSus = agent.decision === 'SUSPECT';
    box.className = 'p-4 rounded-2xl border shadow-sm mb-5 space-y-2.5 ' +
        (isSus ? 'border-rose-300 bg-rose-50/70' : 'border-violet-200 bg-violet-50/75');

    const badge = document.getElementById('avsec-agent-engine-badge');
    if (badge) {
        badge.textContent = agent.engine || 'langgraph-js';
    }
    const metrics = document.getElementById('avsec-agent-metrics');
    if (metrics) {
        metrics.textContent = 'Risiko ' + Math.round((agent.risk_score || 0) * 100) + '% · Keyakinan ' + Math.round((agent.confidence || 0) * 100) + '%';
    }
    const headline = document.getElementById('avsec-agent-headline');
    if (headline) {
        headline.textContent = agent.headline || agent.decision;
        headline.className = 'text-xs font-bold px-3 py-2 rounded-xl border ' +
            (isSus ? 'bg-white text-rose-800 border-rose-200' : 'bg-white text-emerald-800 border-emerald-200');
    }
    const traceEl = document.getElementById('avsec-agent-trace');
    if (traceEl && Array.isArray(agent.trace)) {
        traceEl.innerHTML = agent.trace.map(t => `
            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                <div class="font-extrabold text-[10px] uppercase tracking-wider ${t.node === 'act' && isSus ? 'text-rose-700' : 'text-[#1E4E79]'}">${escapeHtml(t.title || t.node)}</div>
                <div class="text-slate-600 mt-1 leading-snug">${escapeHtml(t.detail || '')}</div>
            </div>
        `).join('');
    }
}

function renderLoadmasterAgentPanelBox(agent) {
    const box = document.getElementById('loadmaster-ai-agent-box');
    if (!box) return;
    if (!agent || !agent.decision) {
        box.classList.add('hidden');
        return;
    }
    box.classList.remove('hidden');
    const isOverload = agent.decision === 'OVERLOAD_REJECTED' || !!agent.uld_overload;
    const isCca = agent.decision === 'CCA_AMENDMENT' || !!agent.cca_required;

    let boxBorder = 'border-sky-200 bg-sky-50/75';
    let headlineStyle = 'bg-white text-emerald-800 border-emerald-200';
    if (isOverload) {
        boxBorder = 'border-rose-300 bg-rose-50/70';
        headlineStyle = 'bg-white text-rose-800 border-rose-200';
    } else if (isCca) {
        boxBorder = 'border-amber-300 bg-amber-50/75';
        headlineStyle = 'bg-white text-amber-800 border-amber-200';
    }
    box.className = 'p-4 rounded-2xl border shadow-sm mb-5 space-y-2.5 ' + boxBorder;

    const badge = document.getElementById('lm-agent-engine-badge');
    if (badge) {
        badge.textContent = agent.engine || 'langgraph-js';
    }
    const metrics = document.getElementById('lm-agent-metrics');
    if (metrics) {
        metrics.textContent = 'Risiko ' + Math.round((agent.risk_score || 0) * 100) + '% · Keyakinan ' + Math.round((agent.confidence || 0) * 100) + '%';
    }
    const headline = document.getElementById('lm-agent-headline');
    if (headline) {
        headline.textContent = agent.headline || agent.decision;
        headline.className = 'text-xs font-bold px-3 py-2 rounded-xl border ' + headlineStyle;
    }

    const chipsEl = document.getElementById('lm-agent-chips');
    if (chipsEl) {
        const chips = [];
        chips.push(agent.is_within_tolerance !== false
            ? '<span class="px-2 py-0.5 rounded-full font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"><i class="fa-solid fa-circle-check mr-1"></i>IATA &plusmn;5% OK</span>'
            : '<span class="px-2 py-0.5 rounded-full font-bold bg-amber-100 text-amber-800 border border-amber-200"><i class="fa-solid fa-file-invoice-dollar mr-1"></i>e-CCA Diterbitkan</span>');
        if (agent.is_hea) {
            chips.push('<span class="px-2 py-0.5 rounded-full font-bold bg-purple-100 text-purple-800 border border-purple-200"><i class="fa-solid fa-weight-hanging mr-1"></i>HEA Forklift</span>');
        }
        chips.push(agent.uld_overload
            ? '<span class="px-2 py-0.5 rounded-full font-bold bg-rose-100 text-rose-800 border border-rose-200"><i class="fa-solid fa-ban mr-1"></i>Overload ULD (Alihkan PMC)</span>'
            : `<span class="px-2 py-0.5 rounded-full font-bold bg-white text-[#1E4E79] border border-sky-200"><i class="fa-solid fa-crosshairs mr-1"></i>CoG ${escapeHtml(String(agent.cg_mac ?? 28.4))}% MAC</span>`);
        chipsEl.innerHTML = chips.join('');
    }

    const traceEl = document.getElementById('lm-agent-trace');
    if (traceEl && Array.isArray(agent.trace)) {
        traceEl.innerHTML = agent.trace.map(t => `
            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                <div class="font-extrabold text-[10px] uppercase tracking-wider ${t.node === 'act' && isOverload ? 'text-rose-700' : 'text-[#1E4E79]'}">${escapeHtml(t.title || t.node)}</div>
                <div class="text-slate-600 mt-1 leading-snug">${escapeHtml(t.detail || '')}</div>
            </div>
        `).join('');
    }
}

function buildLiveSimulationUrl(c) {
    if (!c || !c.id) return 'simulation_live';
    const xray = c.xray_result
        || (currentMasterPayload && currentMasterPayload.system_metadata && currentMasterPayload.system_metadata.pre_alert_xray_scenario)
        || (c.status === 'SUSPECT' ? 'SUSPECT' : 'CLEARED');
    const dock = c.dock_slot || 'DOCK-02';
    return `simulation_live?cargo_id=${encodeURIComponent(c.id)}&xray=${encodeURIComponent(xray)}&dock=${encodeURIComponent(dock)}&autostart=1`;
}

function openLiveSimulationForCargo() {
    if (!currentCargoData) return;
    window.location.href = buildLiveSimulationUrl(currentCargoData);
}

function openReturnedCargoLiveReplay(openNewTab = true) {
    if (!currentCargoData || currentCargoData.status !== 'RETURNED_TO_TRUCK') {
        Swal.fire({
            title: 'Khusus Kargo Ditolak / Gagal',
            text: 'Fitur Simulasi Live Retur hanya tersedia untuk kargo yang ditolak dan dikembalikan ke truk pada Tahap 4, 5, atau 6.',
            icon: 'info',
            confirmButtonColor: '#1E4E79',
            background: '#ffffff',
            color: '#0F2942'
        });
        return;
    }
    const rej = getCargoRejectionInfo(currentCargoData);
    const xrayParam = rej.stage <= 4 ? 'SUSPECT' : 'CLEARED';
    const dock = currentCargoData.dock_slot || 'DOCK-02';
    const url = `simulation_live?cargo_id=${encodeURIComponent(currentCargoData.id)}&xray=${encodeURIComponent(xrayParam)}&dock=${encodeURIComponent(dock)}&autostart=1&return_replay=1`;
    if (openNewTab) {
        const win = window.open(url, '_blank');
        if (!win) {
            window.location.href = url;
        }
    } else {
        window.location.href = url;
    }
}

function sendAndOpenLiveSimulation() {
    if (!currentCargoData) return;
    if (currentCargoData.status === 'LOADED') {
        openLiveSimulationForCargo();
        return;
    }
    const stageNum = parseInt(currentCargoData.current_stage || 1);
    if (stageNum < 7 || currentCargoData.status === 'SUSPECT' || currentCargoData.status === 'RETURNED_TO_TRUCK') {
        Swal.fire({
            title: 'Tahap 1-6 Belum Selesai',
            text: 'Selesaikan terlebih dahulu tahapan sebelumnya (hingga Tahap 6 Build-Up ULD) sebelum mengirim & membuka Simulasi Live.',
            icon: 'info',
            confirmButtonColor: '#1E4E79',
            background: '#ffffff',
            color: '#0F2942'
        });
        return;
    }
    doExecuteStageAction(7, 'CLEARED', true);
}

// =========================================================================
// PENJAGA KLIK GANDA & ANTI-DUPLIKAT (IDEMPOTENCY-KEY STRICT LOCK)
// =========================================================================

function updateResilienceStripState(mode, statusLabel, hintHtml) {
    const badge = document.getElementById('resilienceStatusBadge');
    const summaryBox = document.getElementById('resilienceResultSummary');

    if (badge && statusLabel) {
        badge.textContent = statusLabel;
        if (mode === 'warning') {
            badge.className = 'text-[10px] font-mono px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-300 font-bold';
        } else if (mode === 'danger') {
            badge.className = 'text-[10px] font-mono px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-300 font-bold';
        } else {
            badge.className = 'text-[10px] font-mono px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold';
        }
    }

    if (!summaryBox) return;
    if (!hintHtml) {
        summaryBox.classList.add('hidden');
        return;
    }
    summaryBox.className = mode === 'warning'
        ? 'mt-2.5 pt-2.5 border-t border-amber-200 text-[11px] leading-relaxed text-amber-950'
        : 'mt-2.5 pt-2.5 border-t border-emerald-200 text-[11px] leading-relaxed text-emerald-950';
    summaryBox.innerHTML = hintHtml;
}

async function runIdempotencyDuplicateTest() {
    if (!currentCargoData || !currentCargoData.id) {
        Swal.fire({ title: 'Pilih Kargo Terlebih Dahulu', icon: 'info', confirmButtonColor: '#1E4E79' });
        return;
    }

    const cargoStatus = String(currentCargoData.status || 'REGISTERED');
    if (cargoStatus === 'RETURNED_TO_TRUCK') {
        Swal.fire({
            title: 'Kargo Sudah Diretur ke Truk',
            html: 'Kargo yang dipilih berstatus <strong>RETURNED_TO_TRUCK</strong> sehingga alurnya telah ditutup. Pilih kargo lain pada dropdown di atas atau jalankan uji pada <a href="cargo_input?focus=anti-double" class="text-[#1E4E79] underline font-bold">Input Kargo &amp; Pre-Gate AI</a>.',
            icon: 'info',
            confirmButtonColor: '#1E4E79'
        });
        return;
    }

    const safeStage = (cargoStatus === 'LOADED')
        ? 7
        : (cargoStatus === 'SUSPECT' ? 4 : Math.max(1, parseInt(currentCargoData.current_stage || 1, 10)));
    const decision = (safeStage === 4) ? 'AUTO' : 'CLEARED';
    const testKey = `IDEMP-LAB-${currentCargoData.id}-S${safeStage}-${Date.now().toString(36).toUpperCase()}`;

    Swal.fire({
        title: 'Menguji Idempotency-Key (2x Request Paralel)...',
        html: `<p class="text-xs text-slate-600">Mengirim Request #1 &amp; Request #2 secara bersamaan (<strong>concurrent</strong>) ke <code>api/simulate.php</code> memakai key: <code class="font-mono">${escapeHtml(testKey)}</code></p>`,
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); },
        background: '#ffffff',
        color: '#0F2942',
        customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
    });

    try {
        const bodyObj = {
            cargo_id: currentCargoData.id,
            stage: safeStage,
            action: 'advance',
            avsec_decision: decision,
            idempotency_key: testKey
        };
        if (safeStage === 3) bodyObj.skip_auto_avsec = true;

        const sendOnce = () => fetch('api/simulate.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Idempotency-Key': testKey
            },
            body: JSON.stringify(bodyObj)
        }).then(r => r.json());

        const [firstRes, secondRes] = await Promise.all([sendOnce(), sendOnce()]);

        const replayCount = (firstRes?.idempotent_replay ? 1 : 0) + (secondRes?.idempotent_replay ? 1 : 0);
        const isReplayOk = replayCount >= 1;
        const writeRes = !firstRes?.idempotent_replay ? firstRes : (!secondRes?.idempotent_replay ? secondRes : firstRes);
        const replayRes = secondRes?.idempotent_replay ? secondRes : (firstRes?.idempotent_replay ? firstRes : secondRes);

        if (isReplayOk) {
            updateResilienceStripState(
                'ok',
                'Anti-Duplikat Lulus · 1x DB · 1x Diblokir',
                `<i class="fa-solid fa-shield-check text-emerald-600 mr-1"></i><strong>Uji Berhasil (Tahap ${safeStage}):</strong> Key <code class="font-mono">${escapeHtml(testKey)}</code> &middot; Eksekusi 1x + Replay Diblokir (<code class="font-mono">${escapeHtml(replayRes?.log_id || '-')}</code>). Tidak ada log/berat ganda.`
            );
        } else {
            updateResilienceStripState(
                'warning',
                'Periksa Hasil Uji Idempotency',
                `<i class="fa-solid fa-circle-info text-amber-600 mr-1"></i>${escapeHtml(secondRes?.message || writeRes?.message || 'Status idempotent belum terdeteksi')}`
            );
        }

        Swal.fire({
            title: isReplayOk ? 'Anti-Duplikat Idempotency-Key Terbukti!' : 'Hasil Uji Idempotency-Key',
            icon: isReplayOk ? 'success' : 'warning',
            width: '680px',
            html: `
                <div class="text-left space-y-2.5 text-xs">
                    <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 font-mono text-[11px] text-[#0F2942]">
                        <strong>Idempotency-Key:</strong> ${escapeHtml(testKey)}
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="font-bold text-[#0F2942] mb-1">Request #1 (Eksekusi Awal)</div>
                            <div class="text-slate-600">idempotent_replay: <strong>${firstRes.idempotent_replay ? 'true (REPLAY)' : 'false (TULIS 1x)'}</strong></div>
                            <div class="text-slate-600">Stage: <strong>Tahap ${safeStage}</strong> (${escapeHtml(firstRes.cargo ? firstRes.cargo.status : '-')})</div>
                        </div>
                        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                            <div class="font-bold text-emerald-900 mb-1">Request #2 (Klik Ganda Paralel)</div>
                            <div class="text-emerald-800">idempotent_replay: <strong>${secondRes.idempotent_replay ? 'true (DIBLOKIR AMAN)' : 'false'}</strong></div>
                            <div class="text-emerald-800 font-mono text-[10px]">Log ID: ${escapeHtml(secondRes.log_id || '-')}</div>
                        </div>
                    </div>
                    <p class="text-slate-600">${escapeHtml(replayRes?.message || '')}</p>
                </div>
            `,
            confirmButtonColor: '#1E4E79',
            background: '#ffffff',
            color: '#0F2942',
            customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
        }).then(() => {
            initSimulation(currentCargoData.id, currentStageView, currentSystemDashboard);
        });
    } catch (err) {
        Swal.fire({ title: 'Uji Idempotency Gagal', text: err.message, icon: 'error', confirmButtonColor: '#e11d48' });
    }
}

let simDbWatcherTimer = null;
let simDbWatcherBusy = false;

function refreshCargoDropdownOptions(listRows, preferredId = '') {
    const sel = document.getElementById('cargoSelect');
    if (!sel || !Array.isArray(listRows) || document.activeElement === sel) return;
    const prevVal = preferredId || sel.value || '';
    sel.innerHTML = listRows.map(cg => {
        const isSel = (cg.id === prevVal) ? ' selected' : '';
        const stTag = cg.status === 'RETURNED_TO_TRUCK'
            ? ' · RETUR SELESAI'
            : (cg.status === 'SUSPECT' ? ' · SUSPECT' : (cg.status === 'LOADED' ? ' · LOADED' : ''));
        return `<option value="${escapeHtml(cg.id)}" class="bg-white text-slate-800"${isSel}>${escapeHtml(cg.awb_number)} &bull; ${escapeHtml(cg.description)} (Tahap ${cg.current_stage}${stTag})</option>`;
    }).join('');
}

async function pollSimulationDbSync() {
    if (simDbWatcherBusy || document.hidden) return;
    if (typeof Swal !== 'undefined' && Swal.isVisible()) return;
    if (currentCargoData && autoAvsecInFlightCargoIds.has(currentCargoData.id)) return;
    simDbWatcherBusy = true;
    try {
        const listResp = await fetch('api/cargo.php?action=list&_t=' + Date.now(), { cache: 'no-store' });
        const listRes = await listResp.json();
        if (!listRes || !listRes.success || !Array.isArray(listRes.data)) return;
        const rows = listRes.data;

        if (!currentCargoData) {
            refreshCargoDropdownOptions(rows);
            if (rows.length > 0) {
                initSimulation(rows[0].id, rows[0].current_stage || 1, currentSystemDashboard);
            }
            return;
        }

        const matched = rows.find(r => r.id === currentCargoData.id);
        refreshCargoDropdownOptions(rows, matched ? matched.id : '');
        if (!matched) {
            if (rows.length > 0) {
                initSimulation(rows[0].id, rows[0].current_stage || 1, currentSystemDashboard);
            } else {
                currentCargoData = null;
                const selEmpty = document.getElementById('cargoSelect');
                if (selEmpty) selEmpty.innerHTML = '<option value="">-- Database kargo kosong --</option>';
            }
            return;
        }

        const stageChanged = Number(matched.current_stage || 1) !== Number(currentCargoData.current_stage || 1);
        const statusChanged = String(matched.status || '') !== String(currentCargoData.status || '');
        const dockChanged = String(matched.dock_slot || '') !== String(currentCargoData.dock_slot || '');
        const wtChanged = Number(matched.actual_weight_kg || 0) !== Number(currentCargoData.actual_weight_kg || 0);
        if (stageChanged || statusChanged || dockChanged || wtChanged) {
            const nextView = stageChanged ? Number(matched.current_stage || currentStageView) : currentStageView;
            initSimulation(currentCargoData.id, nextView, currentSystemDashboard);
        }
    } catch (e) {
    } finally {
        simDbWatcherBusy = false;
    }
}

function startSimulationDbSyncWatcher() {
    if (simDbWatcherTimer) clearInterval(simDbWatcherTimer);
    simDbWatcherTimer = setInterval(pollSimulationDbSync, 3000);
    try {
        const simSyncCh = new BroadcastChannel('aircargo_live_sim');
        simSyncCh.onmessage = (evt) => {
            const p = evt?.data || {};
            if (p.type === 'NEW_CARGO' || p.type === 'DB_STAGE_UPDATED' || p.type === 'DB_ROWS_DELETED') {
                pollSimulationDbSync();
            }
        };
    } catch (e) {}
    window.addEventListener('storage', (evt) => {
        if (evt.key === 'aircargo_live_signal' || evt.key === 'aircargo_db_updated') {
            pollSimulationDbSync();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) pollSimulationDbSync();
    });
}
