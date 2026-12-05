<?php
// includes/footer.php — 100% Sesuai Layout Footer InJourney & Profil Perusahaan PT Aerospace Consultant
?>
    </main>

    <!-- Footer InJourney Airports Design System -->
    <footer style="background: linear-gradient(to right, #0CA1AF, #087F8A, #014D54) !important;" class="bg-footer-gradient text-white mt-20 pt-14 pb-8 text-xs select-none shadow-2xl border-t border-teal-400/20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            
            <!-- 4-Column Footer Grid (Sesuai Referensi Gambar) -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8 pb-10 border-b border-white/20">
                
                <!-- Col 1: Profil Perusahaan PT Aerospace Consultant -->
                <div class="space-y-3.5">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded-xl bg-white text-[#087F8A] font-extrabold flex items-center justify-center text-sm shadow-md">
                            AC
                        </div>
                        <div>
                            <span class="font-extrabold text-sm text-white tracking-tight block">PT Aerospace Consultant</span>
                            <span class="text-[10px] text-teal-200 block uppercase tracking-wider font-semibold">AIR CARGO &amp; INTERMODAL ADVISORY</span>
                        </div>
                    </div>
                    <p class="text-white/85 text-[11px] leading-relaxed text-justify">
                        Firma konsultan independen spesialis rancang bangun arsitektur teknologi kargo udara, integrasi alur logistik multimoda, dan implementasi otomasi alur fisik-digital bandara berstandar global.
                    </p>
                    <div class="pt-1 space-y-1.5 text-[11px] text-teal-100">
                        <p class="flex items-start">
                            <i class="fa-solid fa-location-dot mr-2 mt-0.5 text-teal-300 text-xs"></i>
                            <span>Treasury Tower Lt. 28, District 8 SCBD, Jakarta Selatan</span>
                        </p>
                        <p class="flex items-center">
                            <i class="fa-solid fa-envelope mr-2 text-teal-300 text-xs"></i>
                            <span>corporate@aerospace-consultant.co.id</span>
                        </p>
                        <p class="flex items-center">
                            <i class="fa-solid fa-phone mr-2 text-teal-300 text-xs"></i>
                            <span>+62 (21) 5088-2890 | Hotline Konsultansi</span>
                        </p>
                    </div>
                </div>

                <!-- Col 2: NAVIGASI UTAMA -->
                <div class="space-y-3">
                    <h4 class="font-bold text-xs uppercase tracking-wider text-teal-200">
                        NAVIGASI UTAMA
                    </h4>
                    <ul class="space-y-2 text-[11px] text-white/85">
                        <li><a href="index.php" class="hover:text-white transition-colors">Beranda Konsultansi</a></li>
                        <li><a href="dashboard.php" class="hover:text-white transition-colors">Dashboard Eksekutif</a></li>
                        <li><a href="simulation.php" class="hover:text-white transition-colors">Simulasi 7-Tahap PoC</a></li>
                        <li><a href="database_viewer.php" class="hover:text-white transition-colors">Database Viewer Live</a></li>
                        <li><a href="simulation_live.php" class="hover:text-white transition-colors">Simulasi Live (3D Studio)</a></li>
                    </ul>
                </div>

                <!-- Col 3: STANDAR & EKOSISTEM -->
                <div class="space-y-3">
                    <h4 class="font-bold text-xs uppercase tracking-wider text-teal-200">
                        STANDAR &amp; EKOSISTEM
                    </h4>
                    <ul class="space-y-2 text-[11px] text-white/85">
                        <li><span class="text-white/70">GS1 SSCC 18-Digit (AI 00)</span></li>
                        <li><span class="text-white/70">IATA Cargo Services (e-AWB)</span></li>
                        <li><span class="text-white/70">ICAO Security CSD Protocol</span></li>
                        <li><span class="text-white/70">OIML R76 Weighing Standard</span></li>
                        <li><span class="text-white/70">Truck Appointment System (TAS)</span></li>
                        <li><span class="text-white/70">REST API Integration Spec</span></li>
                    </ul>
                </div>

                <!-- Col 4: KONTAK & ALAMAT PERUSAHAAN (BUKAN BANDARA SOEKARNO) -->
                <div class="space-y-3">
                    <h4 class="font-bold text-xs uppercase tracking-wider text-teal-200">
                        KONTAK &amp; ALAMAT
                    </h4>
                    <div class="space-y-1.5 text-[11px] text-white/85">
                        <p class="font-extrabold text-white text-xs">Kantor Pusat PT Aerospace Consultant</p>
                        <p class="text-white/90">Treasury Tower Lt. 28, District 8 SCBD</p>
                        <p class="text-white/70 leading-relaxed">Jl. Jend. Sudirman Kav. 52-53, Senayan, Kebayoran Baru, Kota Jakarta Selatan, DKI Jakarta 12190</p>
                        <div class="pt-2">
                            <span class="block text-white/60 text-[10px] uppercase font-bold tracking-wider">LAYANAN CONTACT CENTER</span>
                            <span class="text-base font-extrabold text-amber-300 block my-0.5">(021) 5088-2890</span>
                            <span class="block text-[10px] text-white/70">(021) 5088-2890 / WA: 0811-9840-2890</span>
                        </div>
                    </div>
                    <div class="flex items-center space-x-2 pt-2">
                        <button onclick="confirmResetData()" class="px-3 py-1.5 rounded-lg bg-rose-900/40 hover:bg-rose-900/60 text-rose-200 font-semibold text-[10.5px] border border-rose-400/30 transition-all text-center flex items-center justify-center">
                            <i class="fa-solid fa-rotate-left mr-1.5 text-rose-300"></i> Reset Demo
                        </button>
                    </div>
                </div>

            </div>

            <!-- Bottom Row: Copyright & Navigasi -->
            <div class="flex flex-col sm:flex-row items-center justify-between text-[11px] text-white/70 gap-2">
                <p>&copy; <?= date('Y') ?> <strong class="text-white">PT Aerospace Consultant</strong>. Seluruh Hak Cipta Dilindungi &bull; Air Cargo &amp; Intermodal Terminal Advisory.</p>
                <div class="flex items-center gap-3 text-[11px]">
                    <span>Desain Terinspirasi dari InJourney Airports</span>
                </div>
            </div>

        </div>
    </footer>

    <!-- Global JS Script -->
    <script>
        function confirmResetData() {
            Swal.fire({
                title: 'Reset Data Simulasi?',
                text: 'Semua tabel operasional kargo akan dikembalikan ke kondisi awal demonstrasi.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#087F8A',
                cancelButtonColor: '#94a3b8',
                confirmButtonText: 'Ya, Reset Data Demo',
                cancelButtonText: 'Batal',
                background: '#ffffff',
                color: '#0D1C42',
                customClass: {
                    popup: 'rounded-2xl shadow-2xl border border-gray-200'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Mereset Database...',
                        text: 'Mengembalikan skema dan data benih awal.',
                        allowOutsideClick: false,
                        didOpen: () => { Swal.showLoading(); },
                        background: '#ffffff',
                        color: '#0D1C42',
                        customClass: {
                            popup: 'rounded-2xl shadow-2xl border border-gray-200'
                        }
                    });

                    fetch('api/reset.php', { method: 'POST' })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success) {
                                try {
                                    const ch = new BroadcastChannel('aircargo_live_sim');
                                    ch.postMessage({ type: 'DB_STAGE_UPDATED', reset: true });
                                    ch.close();
                                    localStorage.setItem('aircargo_live_signal', String(Date.now()));
                                } catch (e) {}
                                Swal.fire({
                                    title: 'Berhasil!',
                                    text: data.message,
                                    icon: 'success',
                                    background: '#ffffff',
                                    color: '#0D1C42',
                                    confirmButtonColor: '#087F8A',
                                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire({
                                    title: 'Gagal',
                                    text: data.message,
                                    icon: 'error',
                                    background: '#ffffff',
                                    color: '#0D1C42',
                                    confirmButtonColor: '#087F8A',
                                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                                });
                            }
                        })
                        .catch(err => {
                            Swal.fire({
                                title: 'Error',
                                text: 'Gagal memproses reset: ' + err,
                                icon: 'error',
                                background: '#ffffff',
                                color: '#0D1C42',
                                customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' }
                            });
                        });
                }
            });
        }

        function copySyncUrl(text, btnEl) {
            if (!text) return;
            navigator.clipboard?.writeText(text).then(() => {
                if (btnEl) {
                    const old = btnEl.innerHTML;
                    btnEl.innerHTML = '<i class="fa-solid fa-check text-emerald-600"></i> Disalin';
                    setTimeout(() => { btnEl.innerHTML = old; }, 1400);
                }
            }).catch(() => {});
        }

        function escSyncHtml(s) {
            return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        async function openMultiDeviceSyncModal() {
            Swal.fire({
                title: 'Memeriksa Status Multi-Laptop Hub...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading(),
                background: '#ffffff',
                color: '#0D1C42'
            });
            try {
                const resp = await fetch('api/sync_config.php?action=status&_t=' + Date.now(), { cache: 'no-store' });
                const st = await resp.json();
                if (!st.success) throw new Error(st.message || 'Gagal membaca status sinkronisasi');

                const isOnline = (st.mode === 'online') || !!st.online_host;
                const isRemote = (!isOnline && st.mode === 'remote');
                const urls = st.urls || {};
                const cargosCount = st.counts?.cargos ?? 0;

                Swal.fire({
                    title: isOnline ? 'Cloud Live Sync Aktif (Multi-Laptop)' : 'Integrasi Database Live Multi-Laptop',
                    width: '700px',
                    background: '#ffffff',
                    color: '#0D1C42',
                    showConfirmButton: true,
                    confirmButtonText: 'Tutup',
                    confirmButtonColor: '#087F8A',
                    customClass: { popup: 'rounded-2xl shadow-2xl border border-gray-200' },
                    html: `
                        <div class="text-left text-xs space-y-3.5">
                            <div class="p-3 rounded-xl border ${isOnline ? 'bg-emerald-50 border-emerald-300' : (isRemote ? 'bg-amber-50 border-amber-300' : 'bg-teal-50/70 border-teal-200')} flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="font-extrabold text-[#0D1C42]">
                                        ${isOnline ? '☁️ Mode Online Hosting — Terintegrasi di Semua Device' : (isRemote ? '🔗 Mode Client Terhubung ke Server Master' : '🖥️ Mode Server Master Hub Lokal')}
                                    </div>
                                    <div class="text-[11px] text-slate-600 mt-0.5">
                                        Database Aktif: <strong class="font-mono text-[#087F8A]">${escSyncHtml(st.active_db_host)}:${st.active_db_port} / ${escSyncHtml(st.active_db_name)}</strong>
                                        &bull; Kargo DB: <strong>${cargosCount}</strong>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full font-mono text-[10px] font-bold ${isOnline ? 'bg-emerald-200/80 text-emerald-900' : (isRemote ? 'bg-amber-200/70 text-amber-900' : 'bg-emerald-100 text-emerald-800')}">
                                    ${isOnline ? escSyncHtml(st.http_host || 'ONLINE') : ('LAN IP: ' + escSyncHtml(st.lan_ip))}
                                </span>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                                <div class="font-extrabold text-[#0D1C42] flex items-center gap-1.5">
                                    <span class="w-5 h-5 rounded-full bg-[#087F8A] text-white text-[10px] inline-flex items-center justify-center font-black">1</span>
                                    <span>${isOnline ? 'Bagikan Link Ini ke Laptop 1 &amp; Laptop 2' : 'Cara Termudah (Laptop 1 &amp; Laptop 2 Pakai 1 URL Server)'}</span>
                                </div>
                                <p class="text-[11px] text-slate-600">${isOnline ? 'Semua perangkat yang membuka alamat website ini langsung memakai database MySQL online yang sama secara real-time:' : 'Buka alamat IP server di browser Laptop 1 (<strong>jangan pakai localhost</strong>) agar semua input &amp; stage langsung masuk ke database yang sama:'}</p>
                                <div class="space-y-1.5 font-mono text-[11px]">
                                    <div class="flex items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200">
                                        <span class="truncate text-[#0D1C42]"><strong>Laptop 1 (Input):</strong> ${escSyncHtml(urls.cargo_input || '')}</span>
                                        <button type="button" onclick="copySyncUrl('${escSyncHtml(urls.cargo_input || '')}', this)" class="px-2 py-0.5 rounded bg-teal-50 text-[#087F8A] font-sans font-bold text-[10px] border border-teal-200 cursor-pointer flex-shrink-0">Salin</button>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200">
                                        <span class="truncate text-[#0D1C42]"><strong>Laptop 1 (Tahap 1-7):</strong> ${escSyncHtml(urls.simulation || '')}</span>
                                        <button type="button" onclick="copySyncUrl('${escSyncHtml(urls.simulation || '')}', this)" class="px-2 py-0.5 rounded bg-teal-50 text-[#087F8A] font-sans font-bold text-[10px] border border-teal-200 cursor-pointer flex-shrink-0">Salin</button>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200">
                                        <span class="truncate text-[#0D1C42]"><strong>Laptop 2 (Live 3D):</strong> ${escSyncHtml(urls.simulation_live || '')}</span>
                                        <button type="button" onclick="copySyncUrl('${escSyncHtml(urls.simulation_live || '')}', this)" class="px-2 py-0.5 rounded bg-teal-50 text-[#087F8A] font-sans font-bold text-[10px] border border-teal-200 cursor-pointer flex-shrink-0">Salin</button>
                                    </div>
                                </div>
                            </div>

                            ${isOnline ? '' : `
                            <div class="p-3.5 rounded-xl bg-white border border-slate-200 space-y-2.5">
                                <div class="font-extrabold text-[#0D1C42] flex items-center gap-1.5">
                                    <span class="w-5 h-5 rounded-full bg-[#0D1C42] text-white text-[10px] inline-flex items-center justify-center font-black">2</span>
                                    <span>Atau Hubungkan XAMPP Lokal Laptop Ini ke MySQL Laptop Server</span>
                                </div>
                                <p class="text-[11px] text-slate-600">Jika Anda tetap ingin membuka <code class="font-mono bg-slate-100 px-1 rounded">localhost</code> di Laptop 1, masukkan IP Laptop 2 (Server Hub) di bawah ini agar database MySQL-nya tersambung langsung:</p>
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <input type="text" id="sync-remote-host-input" value="${escSyncHtml(isRemote ? st.active_db_host : st.lan_ip)}" placeholder="IP Laptop Server (cth: 172.73.1.94)" class="flex-1 px-3 py-2 rounded-xl border border-gray-300 font-mono text-xs focus:outline-none focus:border-[#087F8A]">
                                    <button type="button" onclick="connectToRemoteDbHub()" class="px-3.5 py-2 rounded-xl bg-[#087F8A] hover:bg-[#0CA1AF] text-white font-bold text-xs cursor-pointer transition-all">
                                        Hubungkan ke Server
                                    </button>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                    <button type="button" onclick="enableLocalMasterHub()" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[11px] cursor-pointer">
                                        <i class="fa-solid fa-server mr-1"></i> Aktifkan Mode Master Hub di Laptop Ini
                                    </button>
                                    ${isRemote ? `<button type="button" onclick="resetToLocalDbHub()" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] cursor-pointer">Kembali ke localhost</button>` : ''}
                                </div>
                                <div id="sync-config-feedback" class="hidden p-2.5 rounded-lg text-[11px] font-medium"></div>
                            </div>

                            <p class="text-[10.5px] text-amber-800 bg-amber-50/80 border border-amber-200 rounded-lg px-2.5 py-1.5">
                                <i class="fa-solid fa-wifi mr-1"></i> <strong>Tips Wi-Fi Kampus / Publik:</strong> Jika Wi-Fi memblokir koneksi antar laptop (Client Isolation), hubungkan Laptop 1 &amp; Laptop 2 ke <strong>Hotspot HP yang sama</strong>.
                            </p>
                            `}
                        </div>
                    `
                });
            } catch (err) {
                Swal.fire({ title: 'Error', text: err.message || String(err), icon: 'error', confirmButtonColor: '#087F8A' });
            }
        }

        async function connectToRemoteDbHub() {
            const hostVal = document.getElementById('sync-remote-host-input')?.value?.trim() || '';
            const fb = document.getElementById('sync-config-feedback');
            if (!hostVal) return;
            if (fb) {
                fb.className = 'p-2.5 rounded-lg text-[11px] font-medium bg-sky-50 border border-sky-200 text-sky-800';
                fb.textContent = `Menguji koneksi MySQL ke ${hostVal}:3306...`;
                fb.classList.remove('hidden');
            }
            try {
                const r = await fetch('api/sync_config.php?action=connect_remote', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ host: hostVal, port: 3306 })
                });
                const res = await r.json();
                if (fb) {
                    fb.className = 'p-2.5 rounded-lg text-[11px] font-semibold ' + (res.success ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-rose-50 border border-rose-200 text-rose-800');
                    fb.textContent = res.message || (res.success ? 'Berhasil terhubung!' : 'Gagal terhubung.');
                }
                if (res.success) {
                    setTimeout(() => window.location.reload(), 1200);
                }
            } catch (err) {
                if (fb) {
                    fb.className = 'p-2.5 rounded-lg text-[11px] font-semibold bg-rose-50 border border-rose-200 text-rose-800';
                    fb.textContent = 'Gagal menguji koneksi: ' + (err.message || err);
                }
            }
        }

        async function enableLocalMasterHub() {
            const fb = document.getElementById('sync-config-feedback');
            try {
                const r = await fetch('api/sync_config.php?action=enable_hub', { method: 'POST' });
                const res = await r.json();
                if (fb) {
                    fb.classList.remove('hidden');
                    fb.className = 'p-2.5 rounded-lg text-[11px] font-semibold ' + (res.success ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-rose-50 border border-rose-200 text-rose-800');
                    fb.textContent = res.message || '';
                }
            } catch (err) {}
        }

        async function resetToLocalDbHub() {
            await fetch('api/sync_config.php?action=reset_local', { method: 'POST' });
            window.location.reload();
        }
    </script>
</body>
</html>
