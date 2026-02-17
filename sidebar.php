<?php
// Enhanced sidebar with sections, icons, active states, and mobile slide-in
// Assumes `isLoggedIn()` and optional `isAdmin()` available via includes/auth.php.

$current = basename($_SERVER['PHP_SELF'] ?? '');
$username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Guest';
$isAdmin = function_exists('isAdmin') && isAdmin();

function icon($name, $classes = 'h-4 w-4') {
    // Minimal inline SVG icon set (no external deps)
    $map = [
        'dashboard' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M3 13h8V3H3v10Zm0 8h8v-6H3v6Zm10 0h8V11h-8v10Zm0-18v6h8V3h-8Z"/></svg>',
        'analytics' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M21 3H3a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1ZM5 17v-4h3v4H5Zm5 0V7h3v10h-3Zm5 0v-7h3v7h-3Z"/></svg>',
        'reports' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M19 2H8a2 2 0 0 0-2 2v16l6-3 6 3V4a2 2 0 0 0-2-2Z"/></svg>',
        'admin' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 2 2 7l10 5 10-5-10-5Zm0 7L2 4v13l10 5 10-5V4l-10 5Z"/></svg>',
        'profile' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm0 2c-4.337 0-8 2.21-8 4.933V21h16v-2.067C20 16.21 16.337 14 12 14Z"/></svg>',
        'settings' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M19.14 12.936a7.965 7.965 0 0 0 .06-1.036 7.965 7.965 0 0 0-.06-1.036l2.03-1.578a.5.5 0 0 0 .12-.648l-1.922-3.326a.5.5 0 0 0-.606-.22l-2.39.96a8.093 8.093 0 0 0-1.79-1.04l-.36-2.54A.5.5 0 0 0 11.7 1h-3.4a.5.5 0 0 0-.494.428l-.36 2.54a8.093 8.093 0 0 0-1.79 1.04l-2.39-.96a.5.5 0 0 0-.606.22L.738 7.588a.5.5 0 0 0 .12.648l2.03 1.578c-.04.34-.06.686-.06 1.036s.02.696.06 1.036l-2.03 1.578a.5.5 0 0 0-.12.648l1.922 3.326a.5.5 0 0 0 .606.22l2.39-.96c.55.42 1.15.78 1.79 1.04l.36 2.54a.5.5 0 0 0 .494.428h3.4a.5.5 0 0 0 .494-.428l.36-2.54c.64-.26 1.24-.62 1.79-1.04l2.39.96a.5.5 0 0 0 .606-.22l1.922-3.326a.5.5 0 0 0-.12-.648l-2.03-1.578ZM10 12a2 2 0 1 1 2 2 2 2 0 0 1-2-2Z"/></svg>',
        'login' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M10 17v-3H3v-4h7V7l5 5-5 5Zm9-13H12v2h7v12h-7v2h7a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Z"/></svg>',
        'logout' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M16 17v-3H9v-4h7V7l5 5-5 5ZM5 3h7v2H5v12h7v2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/></svg>',
        'register' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="'.$classes.'"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm-7 8v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2Z"/></svg>',
    ];
    return $map[$name] ?? '';
}

function navItem($href, $label, $current, $iconName) {
    $active = ($current === basename($href));
    $base = 'group flex items-center gap-3 px-4 py-2 rounded-md transition-colors duration-200';
    $colors = $active ? ' bg-gray-50 text-custom-primary' : ' text-gray-700 hover:bg-gray-100';
    $indicator = $active ? '<span class="absolute left-0 top-0 bottom-0 w-1 bg-custom-primary rounded-r"></span>' : '';
    return '<a href="'.$href.'" class="relative '.$base.$colors.'">'.$indicator.
        '<span class="text-custom-primary">'.icon($iconName).'</span>'.
        '<span class="text-sm">'.htmlspecialchars($label).'</span>'.
    '</a>';
}
?>

<div id="sidebarBackdrop" class="fixed left-0 right-0 top-16 bottom-0 bg-black/40 hidden md:hidden z-30"></div>
<aside id="appSidebar" class="fixed top-16 left-0 z-40 h-[calc(100vh-4rem)] w-64 -translate-x-full md:translate-x-0 bg-white/95 backdrop-blur border-r shadow-lg transition-transform duration-300 ease-out flex flex-col">
    <!-- Header / User -->
    <div class="p-4 border-b">
        <div class="flex items-center gap-3">
            <div class="h-8 w-8 rounded-full text-white flex items-center justify-center text-sm" style="background-image: linear-gradient(to bottom right, var(--secondary-color), var(--primary-color));">
                <?php echo strtoupper(substr($username, 0, 1)); ?>
            </div>
            <div class="min-w-0">
                <div class="text-sm font-semibold truncate"><?php echo htmlspecialchars($username); ?></div>
                <div class="text-xs text-gray-500"><?php echo $isAdmin ? 'Admin' : 'User'; ?></div>
            </div>
        </div>
    </div>

    <!-- Nav -->
    <nav class="py-3 space-y-4 flex-1 overflow-y-auto">
        <div>
            <div class="px-4 pb-1 text-xs font-semibold text-gray-500 uppercase tracking-wide">Overview</div>
            <div class="space-y-1">
                <?php echo navItem('dashboard.php', 'Dashboard', $current, 'dashboard'); ?>
            </div>
        </div>
        <div>
            <div class="px-4 pb-1 text-xs font-semibold text-gray-500 uppercase tracking-wide">Insights</div>
            <div class="space-y-1">
                <?php echo navItem('analytics.php', 'Analytics', $current, 'analytics'); ?>
                <?php echo navItem('report.php', 'Reports', $current, 'reports'); ?>
                <?php if ($isAdmin) { echo navItem('admin/analytics.php', 'Admin Analytics', $current, 'admin'); } ?>
            </div>
        </div>
        <div>
            <div class="px-4 pb-1 text-xs font-semibold text-gray-500 uppercase tracking-wide">Account</div>
            <div class="space-y-1">
                <?php echo navItem('profile.php', 'Profile', $current, 'profile'); ?>
                <?php echo navItem('payments.php', 'Billing & API', $current, 'settings'); ?>
                <?php if (function_exists('isLoggedIn') && isLoggedIn()) {
                    echo navItem('logout.php', 'Logout', $current, 'logout');
                } else {
                    echo navItem('login.php', 'Login', $current, 'login');
                    echo navItem('register.php', 'Register', $current, 'register');
                } ?>
            </div>
        </div>
    </nav>
    <!-- Sidebar Footer fixed at bottom -->
    <div class="mt-auto px-4 py-3 border-t">
        <div class="text-xs text-gray-500">© <?php echo date('Y'); ?> Tech265 SMS</div>
    </div>
</aside>

<script>
    (function(){
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        const toggleBtn = document.getElementById('sidebarToggle');

        function openSidebar(){
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        }
        function closeSidebar(){
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
        function toggleSidebar(){
            if (sidebar.classList.contains('-translate-x-full')) openSidebar();
            else closeSidebar();
        }

        toggleBtn && toggleBtn.addEventListener('click', toggleSidebar);
        backdrop && backdrop.addEventListener('click', closeSidebar);

        // Close on ESC
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeSidebar();
        });
    })();
</script>
