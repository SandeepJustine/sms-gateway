<?php
$theme_color = '#3B82F6';
$secondary_color = '#1E40AF';
$custom_css = '';
$logo_path = '';
if (function_exists('isLoggedIn') && isLoggedIn()) {
    $stmt = $pdo->prepare("SELECT theme_color, custom_css, logo_path FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $theme_color = $user['theme_color'] ?: $theme_color;
        $custom_css = $user['custom_css'] ?: '';
        $logo_path = $user['logo_path'] ?: '';
    }
}
// Build favicon: prefer user logo if available, else inline SVG using theme color
$favicon_href = '';
if (!empty($logo_path)) {
    $favicon_href = htmlspecialchars($logo_path, ENT_QUOTES, 'UTF-8');
} else {
    $color = htmlspecialchars($theme_color, ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="' . $color . '"/></svg>';
    $favicon_href = 'data:image/svg+xml,' . rawurlencode($svg);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk SMS Application</title>
    <link rel="icon" href="<?php echo $favicon_href; ?>" sizes="any">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --primary-color: <?php echo htmlspecialchars($theme_color); ?>;
            --secondary-color: <?php echo htmlspecialchars($secondary_color); ?>;
        }
        .bg-custom-primary {
            background-color: <?php echo htmlspecialchars($theme_color); ?>;
        }
        .bg-custom-secondary {
            background-color: <?php echo htmlspecialchars($secondary_color); ?>;
        }
        .text-custom-primary {
            color: <?php echo htmlspecialchars($theme_color); ?>;
        }
        .text-custom-secondary {
            color: <?php echo htmlspecialchars($secondary_color); ?>;
        }
        .border-custom-primary {
            border-color: <?php echo htmlspecialchars($theme_color); ?>;
        }
        .btn-primary { background-color: var(--primary-color); color: #fff; }
        .btn-primary:hover { filter: brightness(0.9); }
        .btn-secondary { background-color: var(--secondary-color); color: #fff; }
        .btn-secondary:hover { filter: brightness(0.9); }
        <?php echo $custom_css; ?>
    </style>
</head>
<body class="min-h-screen flex flex-col bg-grey-50">
    <nav class="bg-custom-primary p-3 sm:p-4 text-white sticky top-0 z-50">
        <div class="container mx-auto flex flex-wrap justify-between items-center gap-2">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                <button id="sidebarToggle" class="md:hidden inline-flex items-center justify-center rounded bg-white/20 hover:bg-white/30 px-2 py-2 sm:px-3" aria-label="Toggle Menu">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                    </svg>
                </button>
                    <?php if (!empty($logo_path)): ?>
                        <a href="dashboard.php" class="flex items-center gap-2 truncate">
                            <img src="<?php echo htmlspecialchars($logo_path, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" class="h-8 sm:h-10 w-auto object-contain"/>
                            <span class="text-lg sm:text-xl font-bold hidden sm:inline">Bulk SMS Account</span>
                        </a>
                    <?php else: ?>
                        <a href="dashboard.php" class="text-lg sm:text-xl font-bold truncate">Tech265 Bulk SMS</a>
                    <?php endif; ?>
            </div>
            <div class="flex items-center gap-2">
                <?php if (isLoggedIn()): ?>
                    <?php $initial = strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)); ?>
                    <a href="profile.php" aria-label="Profile" class="inline-flex items-center justify-center h-8 w-8 rounded-full bg-white/20 hover:bg-white/30 font-semibold">
                        <span class="text-white">
                            <?php echo $initial; ?>
                        </span>
                    </a>
                    <a href="logout.php" class="bg-red-500 hover:bg-red-700 px-2 py-1 text-sm sm:px-3 sm:py-2 sm:text-base rounded">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="bg-green-500 hover:bg-green-700 px-2 py-1 text-sm sm:px-3 sm:py-2 sm:text-base rounded">Login</a>
                    <a href="register.php" class="bg-blue-500 hover:bg-blue-700 px-2 py-1 text-sm sm:px-3 sm:py-2 sm:text-base rounded">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    <?php include __DIR__ . '/../sidebar.php'; ?>
    <!-- Global full-screen spinner (hidden by default) -->
    <div id="globalSpinner" class="fixed inset-0 z-60 hidden items-center justify-center bg-black/40" aria-hidden="true" role="status" aria-live="polite">
        <div class="bg-white/95 p-6 rounded-lg flex items-center gap-3 shadow-lg">
            <svg class="animate-spin w-6 h-6 text-gray-700" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="10" stroke-width="3" stroke-linecap="round" stroke-dasharray="60"/></svg>
            <span class="text-gray-800">Processing, please wait…</span>
        </div>
    </div>

    <main class="container mx-auto mt-8 flex-grow md:pl-64">