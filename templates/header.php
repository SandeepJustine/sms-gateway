<?php
$theme_color = '#3B82F6';
$secondary_color = '#1E40AF';
$custom_css = '';
$logo_path = '';
if (function_exists('isLoggedIn') && isLoggedIn()) {
    $stmt = $pdo->prepare("SELECT theme_color, secondary_color, custom_css, logo_path FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $theme_color = $user['theme_color'] ?: $theme_color;
        if (!empty($user['secondary_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $user['secondary_color'])) {
            $secondary_color = $user['secondary_color'];
        }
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
            --nav-height: 4rem;
        }
        *, *::before, *::after { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; -webkit-font-smoothing: antialiased; }
        /* Custom scrollbar */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        /* Focus ring */
        :focus-visible { outline: 2px solid var(--primary-color); outline-offset: 2px; border-radius: 4px; }
        /* Color utilities */
        .bg-custom-primary { background-color: var(--primary-color); }
        .bg-custom-secondary { background-color: var(--secondary-color); }
        .text-custom-primary { color: var(--primary-color); }
        .text-custom-secondary { color: var(--secondary-color); }
        .border-custom-primary { border-color: var(--primary-color); }
        /* Gradient buttons */
        .btn-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            padding: 9px 20px; border-radius: 10px; position: relative; overflow: hidden;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: #fff; font-weight: 600; font-size: 0.875rem; border: none; cursor: pointer;
            box-shadow: 0 1px 3px rgba(0,0,0,.12), 0 4px 14px color-mix(in srgb, var(--primary-color) 30%, transparent);
            transition: transform .15s ease, box-shadow .15s ease, filter .15s ease;
        }
        .btn-primary::after {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(255,255,255,.15) 0%, transparent 60%);
            pointer-events: none;
        }
        .btn-primary:hover { transform: translateY(-1px); filter: brightness(1.07); box-shadow: 0 6px 20px color-mix(in srgb, var(--primary-color) 40%, transparent); }
        .btn-primary:active { transform: translateY(0); filter: brightness(.96); }
        .btn-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            padding: 9px 20px; border-radius: 10px; background: transparent;
            color: var(--primary-color); font-weight: 600; font-size: 0.875rem;
            border: 1.5px solid var(--primary-color); cursor: pointer;
            transition: all .15s ease;
        }
        .btn-secondary:hover { background: color-mix(in srgb, var(--primary-color) 8%, transparent); transform: translateY(-1px); }
        .btn-secondary:active { transform: translateY(0); }
        /* Card base */
        .card { background: #fff; border-radius: 1rem; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
        /* Pulse animation */
        @keyframes pulse-dot { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: .55; transform: scale(.85); } }
        .pulse-dot { animation: pulse-dot 2s ease-in-out infinite; }
        /* Spinner ring */
        .spinner-ring { border: 3px solid #e2e8f0; border-top-color: var(--primary-color); border-radius: 9999px; }
        <?php echo $custom_css; ?>
    </style>
</head>
<body class="min-h-screen flex flex-col bg-slate-50 antialiased">
    <nav class="sticky top-0 z-50 shadow-md" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
        <div class="absolute inset-x-0 top-0 h-px" style="background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,.5) 50%, transparent 100%);"></div>
        <div class="container mx-auto px-4 sm:px-6">
            <div class="flex items-center justify-between h-16">
                <!-- Brand -->
                <div class="flex items-center gap-3 min-w-0">
                    <button id="sidebarToggle" class="md:hidden inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/15 transition-all duration-200 flex-shrink-0" aria-label="Toggle Menu">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5"/>
                        </svg>
                    </button>
                    <?php if (!empty($logo_path)): ?>
                        <a href="dashboard.php" class="flex items-center gap-2.5 min-w-0 group">
                            <div class="flex-shrink-0 w-100 h-9 rounded-xl bg-white/20 border border-white/25 flex items-center justify-center overflow-hidden transition-all duration-200 group-hover:bg-white/30">
                                <img src="<?php echo htmlspecialchars($logo_path, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" class="h-7 w-auto object-contain"/>
                            </div>
                            <span class="text-base font-bold text-white truncate hidden sm:block">SMS Account</span>
                        </a>
                    <?php else: ?>
                        <a href="dashboard.php" class="flex items-center gap-2.5 min-w-0 group">
                            <div class="flex-shrink-0 w-9 h-9 rounded-xl bg-white/20 border border-white/25 flex items-center justify-center transition-all duration-200 group-hover:bg-white/30">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-3 3-3-3z"/>
                                </svg>
                            </div>
                            <div class="hidden sm:block min-w-0">
                                <div class="text-sm font-bold text-white leading-tight">Tech265 Bulk SMS</div>
                                <div class="text-[10px] text-white/60 font-medium leading-tight tracking-wide uppercase">Messaging Platform</div>
                            </div>
                        </a>
                    <?php endif; ?>
                </div>
                <!-- Actions -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <?php if (isLoggedIn()): ?>
                        <?php $initial = strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)); ?>
                        <div class="hidden sm:flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-xs text-white/80 font-medium select-none">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 pulse-dot flex-shrink-0"></span>
                            Online
                        </div>
                        <span class="hidden md:block text-sm text-white/80 font-medium max-w-[100px] truncate"><?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                        <a href="profile.php" aria-label="Profile settings" class="relative flex-shrink-0 inline-flex items-center justify-center w-9 h-9 rounded-full bg-white/20 hover:bg-white/30 border-2 border-white/30 hover:border-white/50 text-white text-sm font-bold transition-all duration-200">
                            <?php echo htmlspecialchars($initial, ENT_QUOTES, 'UTF-8'); ?>
                            <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 bg-emerald-400 rounded-full border-2 border-white/80"></span>
                        </a>
                        <a href="logout.php" class="group inline-flex items-center gap-1.5 rounded-full bg-white/10 hover:bg-red-500 border border-white/20 hover:border-red-400/60 px-3 py-1.5 sm:px-4 sm:py-2 text-sm font-semibold text-white transition-all duration-200 hover:shadow-lg hover:shadow-red-500/25 hover:-translate-y-px">
                            <span class="hidden sm:inline">Logout</span>
                            <svg class="w-4 h-4 flex-shrink-0 transition-transform duration-200 group-hover:translate-x-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 hover:bg-white/20 border border-white/25 px-4 py-1.5 sm:px-5 sm:py-2 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-px">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                            </svg>
                            Login
                        </a>
                        <a href="register.php" class="inline-flex items-center rounded-full bg-white px-4 py-1.5 sm:px-5 sm:py-2 text-sm font-semibold transition-all duration-200 hover:bg-white/90 hover:-translate-y-px shadow-md" style="color: var(--primary-color);">
                            Register
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="absolute inset-x-0 bottom-0 h-px" style="background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,.2) 30%, rgba(255,255,255,.2) 70%, transparent 100%);"></div>
    </nav>
    <?php include __DIR__ . '/../sidebar.php'; ?>
    <!-- Toast notification container -->
    <div id="toastContainer" style="position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:10px;pointer-events:none;"></div>
    <style>
    .toast-notification{pointer-events:auto;display:flex;align-items:flex-start;gap:12px;min-width:320px;max-width:420px;padding:16px;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.15);font-family:'Inter',sans-serif;font-size:14px;line-height:1.4;animation:toastSlideIn .35s cubic-bezier(.21,1.02,.73,1);transition:opacity .3s,transform .3s}
    .toast-notification.removing{opacity:0;transform:translateX(60px)}
    .toast-success{background:#f0fdf4;border:1px solid #86efac;color:#166534}
    .toast-error{background:#fef2f2;border:1px solid #fca5a5;color:#991b1b}
    .toast-info{background:#eff6ff;border:1px solid #93c5fd;color:#1e40af}
    .toast-warning{background:#fffbeb;border:1px solid #fcd34d;color:#92400e}
    .toast-icon{flex-shrink:0;width:24px;height:24px;margin-top:1px}
    .toast-body{flex:1;min-width:0}
    .toast-title{font-weight:600;font-size:14px;margin:0 0 2px}
    .toast-msg{font-size:13px;margin:0;opacity:.85}
    .toast-close{flex-shrink:0;background:none;border:none;cursor:pointer;padding:2px;opacity:.5;transition:opacity .2s;color:inherit}
    .toast-close:hover{opacity:1}
    .toast-progress{position:absolute;bottom:0;left:0;height:3px;border-radius:0 0 12px 12px;animation:toastProgress linear forwards}
    .toast-success .toast-progress{background:#22c55e}
    .toast-error .toast-progress{background:#ef4444}
    .toast-info .toast-progress{background:#3b82f6}
    .toast-warning .toast-progress{background:#f59e0b}
    @keyframes toastSlideIn{from{opacity:0;transform:translateX(60px)}to{opacity:1;transform:translateX(0)}}
    @keyframes toastProgress{from{width:100%}to{width:0%}}
    </style>
    <script>
    window.showToast=function(type,title,message,duration){
      duration=duration||5000;
      var icons={success:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',error:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',info:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>',warning:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>'};
      var container=document.getElementById('toastContainer');
      if(!container)return;
      var toast=document.createElement('div');
      toast.className='toast-notification toast-'+type;
      toast.style.position='relative';toast.style.overflow='hidden';
      toast.innerHTML='<div class="toast-icon">'+(icons[type]||icons.info)+'</div><div class="toast-body"><p class="toast-title">'+title+'</p>'+(message?'<p class="toast-msg">'+message+'</p>':'')+'</div><button class="toast-close" aria-label="Close"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button><div class="toast-progress" style="animation-duration:'+duration+'ms"></div>';
      container.appendChild(toast);
      var close=toast.querySelector('.toast-close');
      function remove(){toast.classList.add('removing');setTimeout(function(){toast.remove()},300);}
      close.addEventListener('click',remove);
      setTimeout(remove,duration);
    };
    </script>

    <!-- Global full-screen spinner (hidden by default) -->
    <div id="globalSpinner" class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/50 backdrop-blur-sm" aria-hidden="true" role="status" aria-live="polite">
        <div class="bg-white/95 backdrop-blur-sm px-8 py-6 rounded-2xl flex items-center gap-4 shadow-2xl border border-slate-200/60">
            <div class="w-8 h-8 animate-spin spinner-ring flex-shrink-0"></div>
            <div>
                <p class="text-sm font-semibold text-slate-800">Processing…</p>
                <p class="text-xs text-slate-500 mt-0.5">Please wait a moment</p>
            </div>
        </div>
    </div>

    <main class="container mx-auto mt-8 flex-grow md:pl-64">