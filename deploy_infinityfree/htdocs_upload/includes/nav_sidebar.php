<?php
// includes/nav_sidebar.php
// Panel Sidebar Navigasi Sisi Kiri bersama (muncul saat tombol Strip 3 / Menu di kiri atas diklik)
$showOperationalActions = $showOperationalActions ?? true;
$navItems = [
    ['href' => 'index.php',           'page' => 'index.php',           'icon' => 'fa-compass',        'label' => 'Beranda',             'badge' => null],
    ['href' => 'dashboard.php',       'page' => 'dashboard.php',       'icon' => 'fa-chart-pie',      'label' => 'Dashboard Eksekutif', 'badge' => null],
    ['href' => 'cargo_input.php',     'page' => 'cargo_input.php',     'icon' => 'fa-truck-ramp-box', 'label' => 'Input Kargo',         'badge' => 'Single Entry'],
    ['href' => 'simulation_live.php', 'page' => 'simulation_live.php', 'icon' => 'fa-gamepad',        'label' => 'Simulasi Live',       'badge' => 'Live 3D'],
    ['href' => 'database_viewer.php', 'page' => 'database_viewer.php', 'icon' => 'fa-database',       'label' => 'Database Live',       'badge' => '11 Tabel'],
    ['href' => 'risk_matrix.php',     'page' => 'risk_matrix.php',     'icon' => 'fa-shield-halved',  'label' => 'Matriks Risiko',      'badge' => 'BCP'],
];
$simSubSystems = [
    ['href' => 'simulation.php?system=all',             'icon' => 'fa-arrows-split-up-and-left', 'label' => 'Alur Terpadu 7-Tahap'],
    ['href' => 'simulation.php?system=tms',             'icon' => 'fa-truck',                    'label' => 'Transport Management System & TAS Gate'],
    ['href' => 'simulation.php?system=cms',             'icon' => 'fa-laptop-code',              'label' => 'Cargo Management System & Inbound AIDC'],
    ['href' => 'simulation.php?system=avsec',           'icon' => 'fa-shield-halved',            'label' => 'Aviation Security & Screening'],
    ['href' => 'simulation.php?system=load_balance',    'icon' => 'fa-scale-balanced',           'label' => 'Load & Balance — Smart Scale & ULD Build-Up'],
    ['href' => 'simulation.php?system=flight_dispatch', 'icon' => 'fa-plane-departure',          'label' => 'Flight Dispatch, CEISA 4.0 & ERP Settlement'],
];
?>
<!-- Backdrop Sidebar Navigasi Kiri -->
<div id="leftNavBackdrop" onclick="closeNavSidebar()" class="fixed inset-0 z-[65] bg-slate-950/55 backdrop-blur-sm opacity-0 pointer-events-none transition-opacity duration-300" aria-hidden="true"></div>

<!-- Drawer Sidebar Navigasi Kiri (Muncul dari Kiri saat Strip 3 diklik) -->
<aside id="leftNavSidebar" class="fixed inset-y-0 left-0 z-[70] w-72 sm:w-80 max-w-[88vw] text-white shadow-2xl border-r border-white/15 transform -translate-x-full transition-transform duration-300 flex flex-col justify-between select-none" style="background: linear-gradient(180deg, #0CA1AF 0%, #087F8A 48%, #014D54 100%) !important;" aria-label="Menu Navigasi Utama">

    <!-- Header Sidebar + Logo -->
    <div class="p-4 border-b border-white/15 flex items-center justify-between gap-2">
        <a href="index.php" class="flex items-center gap-2.5 group min-w-0">
            <div class="w-9 h-9 rounded-xl bg-white text-[#087F8A] flex items-center justify-center font-black shadow-md flex-shrink-0">
                <span class="text-xs font-black tracking-tight">AC</span>
            </div>
            <div class="leading-tight min-w-0">
                <span class="font-extrabold text-sm text-white block truncate"><?= $companyName ?></span>
                <span class="text-[9px] text-teal-100 uppercase tracking-wider font-semibold block truncate"><?= $companyTagline ?></span>
            </div>
        </a>
        <button type="button" onclick="closeNavSidebar()" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition-colors cursor-pointer flex-shrink-0" title="Tutup Menu (Esc)" aria-label="Tutup Menu">
            <i class="fa-solid fa-xmark text-sm"></i>
        </button>
    </div>

    <!-- Daftar Menu Vertikal -->
    <div class="flex-1 overflow-y-auto px-3 py-4 space-y-1.5" style="scrollbar-width: thin;">
        <div class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-widest text-teal-100/75">
            Navigasi Terminal
        </div>

        <?php foreach ($navItems as $idx => $item): ?>
            <?php $isAct = ($currentPage === $item['page']); ?>
            <a href="<?= htmlspecialchars($item['href']) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-bold transition-all <?= $isAct ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/90 hover:text-white hover:bg-white/15' ?>">
                <span class="flex items-center gap-2.5 min-w-0">
                    <i class="fa-solid <?= $item['icon'] ?> w-4 text-center text-xs <?= $isAct ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                    <span class="truncate"><?= htmlspecialchars($item['label']) ?></span>
                </span>
                <?php if (!empty($item['badge'])): ?>
                    <span class="text-[9px] px-1.5 py-0.5 rounded-full font-extrabold <?= $isAct ? 'bg-teal-50 text-[#087F8A] border border-teal-200' : 'bg-white/15 text-teal-100 border border-white/20' ?>">
                        <?= htmlspecialchars($item['badge']) ?>
                    </span>
                <?php endif; ?>
            </a>

            <?php if ($idx === 1): ?>
                <!-- Accordion Simulasi 7-Tahap + Sub-Sistem -->
                <?php $isSimAct = ($currentPage === 'simulation.php'); ?>
                <div class="rounded-xl <?= $isSimAct ? 'bg-white/15 border border-white/25' : '' ?>">
                    <div class="flex items-center justify-between">
                        <a href="simulation.php" class="flex-1 flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs font-bold transition-all <?= $isSimAct ? 'bg-white text-[#087F8A] shadow-md font-extrabold' : 'text-white/90 hover:text-white hover:bg-white/15' ?>">
                            <i class="fa-solid fa-microchip w-4 text-center text-xs <?= $isSimAct ? 'text-[#087F8A]' : 'text-teal-200' ?>"></i>
                            <span class="truncate">Simulasi 7-Tahap</span>
                            <span class="ml-auto text-[9px] px-1.5 py-0.5 rounded-full font-extrabold <?= $isSimAct ? 'bg-teal-50 text-[#087F8A] border border-teal-200' : 'bg-white/15 text-teal-100 border border-white/20' ?>">PoC</span>
                        </a>
                        <button type="button" onclick="toggleNavSubmenu()" class="w-8 h-9 ml-1 rounded-lg hover:bg-white/15 text-white/90 flex items-center justify-center transition-colors cursor-pointer" title="Sub-menu Modul Sistem" aria-label="Toggle Sub-menu Simulasi">
                            <i id="leftNavSimChevron" class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200 <?= $isSimAct ? 'rotate-180' : '' ?>"></i>
                        </button>
                    </div>
                    <div id="leftNavSimSubmenu" class="<?= $isSimAct ? '' : 'hidden' ?> pl-4 pr-2 py-1.5 space-y-1">
                        <?php foreach ($simSubSystems as $sub): ?>
                            <a href="<?= htmlspecialchars($sub['href']) ?>" class="flex items-start gap-2.5 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-white/85 hover:text-white hover:bg-white/15 transition-colors leading-snug">
                                <i class="fa-solid <?= $sub['icon'] ?> w-3.5 text-center text-[10px] text-teal-200 mt-0.5 flex-shrink-0"></i>
                                <span><?= htmlspecialchars($sub['label']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($showOperationalActions): ?>
            <div class="pt-3 mt-3 border-t border-white/15 space-y-1.5">
                <div class="px-2.5 pb-0.5 text-[10px] font-extrabold uppercase tracking-widest text-teal-100/75">
                    Kontrol Sistem
                </div>
                <button type="button" onclick="closeNavSidebar(); confirmResetData();" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold text-rose-100 hover:text-white hover:bg-rose-900/40 transition-all cursor-pointer text-left">
                    <i class="fa-solid fa-rotate-left w-4 text-center text-xs text-amber-300"></i>
                    <span>Reset Data ke 0</span>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Footer Sidebar -->
    <div class="p-3.5 border-t border-white/15 text-[10.5px] text-teal-100/80 leading-relaxed">
        <p class="font-bold text-white"><?= $companyName ?></p>
        <p>InJourney Airports Design System</p>
    </div>
</aside>

<script>
    function openNavSidebar() {
        const sb = document.getElementById('leftNavSidebar');
        const bd = document.getElementById('leftNavBackdrop');
        const btn = document.getElementById('leftNavToggleBtn');
        if (sb) sb.classList.remove('-translate-x-full');
        if (bd) {
            bd.classList.remove('opacity-0', 'pointer-events-none');
            bd.classList.add('opacity-100');
        }
        if (btn) btn.setAttribute('aria-expanded', 'true');
    }

    function closeNavSidebar() {
        const sb = document.getElementById('leftNavSidebar');
        const bd = document.getElementById('leftNavBackdrop');
        const btn = document.getElementById('leftNavToggleBtn');
        if (sb) sb.classList.add('-translate-x-full');
        if (bd) {
            bd.classList.add('opacity-0', 'pointer-events-none');
            bd.classList.remove('opacity-100');
        }
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    function toggleNavSidebar() {
        const sb = document.getElementById('leftNavSidebar');
        if (!sb) return;
        if (sb.classList.contains('-translate-x-full')) {
            openNavSidebar();
        } else {
            closeNavSidebar();
        }
    }

    function toggleNavSubmenu() {
        const sub = document.getElementById('leftNavSimSubmenu');
        const chv = document.getElementById('leftNavSimChevron');
        if (sub) sub.classList.toggle('hidden');
        if (chv) chv.classList.toggle('rotate-180');
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeNavSidebar();
    });
</script>
