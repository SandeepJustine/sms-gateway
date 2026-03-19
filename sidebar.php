<?php
// Modern sidebar with sections, icons, active states, and mobile slide-in
// Assumes `isLoggedIn()` and optional `isAdmin()` available via includes/auth.php.

$current = basename($_SERVER['PHP_SELF'] ?? '');
$username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Guest';
$isAdmin = function_exists('isAdmin') && isAdmin();

function icon($name, $classes = 'h-4 w-4') {
    $map = [
        'dashboard' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M3 13h8V3H3v10Zm0 8h8v-6H3v6Zm10 0h8V11h-8v10Zm0-18v6h8V3h-8Z"/></svg>',
        'analytics' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M21 3H3a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1ZM5 17v-4h3v4H5Zm5 0V7h3v10h-3Zm5 0v-7h3v7h-3Z"/></svg>',
        'reports'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M19 2H8a2 2 0 0 0-2 2v16l6-3 6 3V4a2 2 0 0 0-2-2Z"/></svg>',
        'admin'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 2 2 7l10 5 10-5-10-5Zm0 7L2 4v13l10 5 10-5V4l-10 5Z"/></svg>',
        'profile'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm0 2c-4.337 0-8 2.21-8 4.933V21h16v-2.067C20 16.21 16.337 14 12 14Z"/></svg>',
        'settings'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M19.14 12.936a7.965 7.965 0 0 0 .06-1.036 7.965 7.965 0 0 0-.06-1.036l2.03-1.578a.5.5 0 0 0 .12-.648l-1.922-3.326a.5.5 0 0 0-.606-.22l-2.39.96a8.093 8.093 0 0 0-1.79-1.04l-.36-2.54A.5.5 0 0 0 11.7 1h-3.4a.5.5 0 0 0-.494.428l-.36 2.54a8.093 8.093 0 0 0-1.79 1.04l-2.39-.96a.5.5 0 0 0-.606.22L.738 7.588a.5.5 0 0 0 .12.648l2.03 1.578c-.04.34-.06.686-.06 1.036s.02.696.06 1.036l-2.03 1.578a.5.5 0 0 0-.12.648l1.922 3.326a.5.5 0 0 0 .606.22l2.39-.96c.55.42 1.15.78 1.79 1.04l.36 2.54a.5.5 0 0 0 .494.428h3.4a.5.5 0 0 0 .494-.428l.36-2.54c.64-.26 1.24-.62 1.79-1.04l2.39.96a.5.5 0 0 0 .606-.22l1.922-3.326a.5.5 0 0 0-.12-.648l-2.03-1.578ZM10 12a2 2 0 1 1 2 2 2 2 0 0 1-2-2Z"/></svg>',
        'login'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M10 17v-3H3v-4h7V7l5 5-5 5Zm9-13H12v2h7v12h-7v2h7a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Z"/></svg>',
        'logout'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M16 17v-3H9v-4h7V7l5 5-5 5ZM5 3h7v2H5v12h7v2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/></svg>',
        'register'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm-7 8v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2Z"/></svg>',
    ];
    return $map[$name] ?? '';
}

function navItem($href, $label, $current, $iconName, $danger = false) {
    $active = ($current === basename($href));

    if ($danger) {
        $itemClass = 'group flex items-center gap-3 px-3 py-2.5 rounded-xl transition-all duration-200 text-red-500 hover:bg-red-50';
        $iconWrap  = 'flex items-center justify-center h-8 w-8 rounded-lg bg-red-100 text-red-500 group-hover:bg-red-200 transition-colors duration-200 shrink-0';
        $labelClass = 'text-sm font-medium';
        $arrow = '<svg xmlns="http://www.w3.org/2000/svg" class="ml-auto h-3.5 w-3.5 opacity-0 group-hover:opacity-100 transition-opacity duration-200 -translate-x-1 group-hover:translate-x-0 transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 16l4-4m0 0l-4-4m4 4H7"/></svg>';
        return '<a href="'.$href.'" class="'.$itemClass.'">'.
            '<span class="'.$iconWrap.'">'.icon($iconName).'</span>'.
            '<span class="'.$labelClass.'">'.htmlspecialchars($label).'</span>'.
            $arrow.
        '</a>';
    }

    if ($active) {
        $itemClass  = 'group flex items-center gap-3 px-3 py-2.5 rounded-xl transition-all duration-200 text-white shadow-md';
        $itemStyle  = ' style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); box-shadow: 0 4px 14px -2px color-mix(in srgb, var(--primary-color) 50%, transparent);"';
        $iconWrap   = 'flex items-center justify-center h-8 w-8 rounded-lg bg-white/20 text-white shrink-0';
        $labelClass = 'text-sm font-semibold';
        $dot = '<span class="ml-auto h-1.5 w-1.5 rounded-full bg-white/70"></span>';
        return '<a href="'.$href.'" class="'.$itemClass.'"'.$itemStyle.'>'.
            '<span class="'.$iconWrap.'">'.icon($iconName).'</span>'.
            '<span class="'.$labelClass.'">'.htmlspecialchars($label).'</span>'.
            $dot.
        '</a>';
    }

    $itemClass  = 'group flex items-center gap-3 px-3 py-2.5 rounded-xl transition-all duration-200 text-slate-600 hover:bg-slate-100 hover:text-slate-900';
    $iconWrap   = 'flex items-center justify-center h-8 w-8 rounded-lg bg-slate-100 text-custom-primary group-hover:bg-white group-hover:shadow-sm transition-all duration-200 shrink-0';
    $labelClass = 'text-sm font-medium';
    $arrow = '<svg xmlns="http://www.w3.org/2000/svg" class="ml-auto h-3.5 w-3.5 opacity-0 group-hover:opacity-60 transition-all duration-200 -translate-x-1 group-hover:translate-x-0 transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>';
    return '<a href="'.$href.'" class="'.$itemClass.'">'.
        '<span class="'.$iconWrap.'">'.icon($iconName).'</span>'.
        '<span class="'.$labelClass.'">'.htmlspecialchars($label).'</span>'.
        $arrow.
    '</a>';
}
?>

<div id="sidebarBackdrop" class="fixed left-0 right-0 top-16 bottom-0 bg-black/40 backdrop-blur-sm hidden md:hidden z-30 transition-opacity duration-300"></div>
<aside id="appSidebar" class="fixed top-16 left-0 z-40 h-[calc(100vh-4rem)] w-64 -translate-x-full md:translate-x-0 bg-white border-r border-slate-200 shadow-xl transition-transform duration-300 ease-out flex flex-col">

    <!-- User card -->
    <div class="px-4 pt-5 pb-4 border-b border-slate-100">
        <div class="flex items-center gap-3">
            <div class="relative shrink-0">
                <div class="h-10 w-10 rounded-xl flex items-center justify-center text-white text-sm font-bold shadow-md"
                     style="background: linear-gradient(135deg, var(--secondary-color), var(--primary-color));">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full bg-emerald-400 border-2 border-white"></span>
            </div>
            <div class="min-w-0">
                <div class="text-sm font-semibold text-slate-800 truncate"><?php echo htmlspecialchars($username); ?></div>
                <div class="flex items-center gap-1 mt-0.5">
                    <?php if ($isAdmin): ?>
                        <span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[10px] font-semibold tracking-wide uppercase" style="background-color: color-mix(in srgb, var(--primary-color) 12%, transparent); color: var(--primary-color);">Admin</span>
                    <?php else: ?>
                        <span class="text-xs text-slate-400 font-medium">Client</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Nav -->
    <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 sidebar-scroll">
        <div>
            <p class="px-1 mb-2 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Overview</p>
            <div class="space-y-1">
                <?php echo navItem('dashboard.php', 'Dashboard', $current, 'dashboard'); ?>
            </div>
        </div>

        <div>
            <p class="px-1 mb-2 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Insights</p>
            <div class="space-y-1">
                <?php echo navItem('analytics.php', 'Analytics',       $current, 'analytics'); ?>
                <?php echo navItem('report.php',    'Reports',          $current, 'reports'); ?>
                <?php if ($isAdmin) { echo navItem('admin/analytics.php', 'Admin Analytics', $current, 'admin'); } ?>
            </div>
        </div>

        <div>
            <p class="px-1 mb-2 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Account</p>
            <div class="space-y-1">
                <?php echo navItem('profile.php',  'Profile',      $current, 'profile'); ?>
                <?php echo navItem('payments.php', 'Billing & API', $current, 'settings'); ?>
            </div>
        </div>

        <?php if (function_exists('isLoggedIn') && isLoggedIn()): ?>
        <div class="pt-1 border-t border-slate-100">
            <div class="space-y-1">
                <?php echo navItem('logout.php', 'Logout', $current, 'logout', true); ?>
            </div>
        </div>
        <?php else: ?>
        <div>
            <p class="px-1 mb-2 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Access</p>
            <div class="space-y-1">
                <?php echo navItem('login.php',    'Login',    $current, 'login'); ?>
                <?php echo navItem('register.php', 'Register', $current, 'register'); ?>
            </div>
        </div>
        <?php endif; ?>
    </nav>

    <!-- Footer -->
    <div class="px-4 py-3 border-t border-slate-100 flex items-center justify-between">
        <span class="text-[11px] text-slate-400">&copy; <?php echo date('Y'); ?> Tech265 SMS</span>
        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold text-emerald-600 bg-emerald-50">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>Online
        </span>
    </div>
</aside>

<style>
    .sidebar-scroll {
        scroll-behavior: smooth;
    }
    .sidebar-scroll::-webkit-scrollbar {
        width: 0;
        background: transparent;
    }
    .sidebar-scroll {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
</style>

<script>
    (function(){
        const sidebar   = document.getElementById('appSidebar');
        const backdrop  = document.getElementById('sidebarBackdrop');
        const toggleBtn = document.getElementById('sidebarToggle');

        function openSidebar() {
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        }
        function closeSidebar() {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
        function toggleSidebar() {
            sidebar.classList.contains('-translate-x-full') ? openSidebar() : closeSidebar();
        }

        toggleBtn && toggleBtn.addEventListener('click', toggleSidebar);
        backdrop  && backdrop.addEventListener('click',  closeSidebar);
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeSidebar(); });
    })();
</script>
