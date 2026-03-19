<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (login($username, $password)) {
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login — Tech265 Bulk SMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #4F46E5; }
        body { font-family: 'Inter', sans-serif; }
        .bg-primary { background-color: var(--primary-color); }
        .text-primary { color: var(--primary-color); }
        
        /* Smooth transition for input focus */
        .input-field {
            transition: all 0.2s ease-in-out;
        }
        .input-field:focus {
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1);
        }

        /* Floating Animation */
        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(2deg); }
        }
        .animate-float { animation: float 10s ease-in-out infinite; }

        /* Login button shimmer */
        @keyframes shimmer {
            0%   { transform: translateX(-100%) skewX(-15deg); }
            100% { transform: translateX(220%) skewX(-15deg); }
        }
        .btn-login::after {
            content: '';
            position: absolute;
            top: 0; left: 0;
            width: 45%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.22), transparent);
            animation: shimmer 2.8s ease-in-out infinite;
        }
    </style>
</head>
<body class="h-full bg-slate-50 antialiased">

    <div class="flex min-h-full">
        <div class="relative hidden w-0 flex-1 lg:block">
            <div class="absolute inset-0 bg-gradient-to-br from-indigo-600 via-blue-700 to-slate-900">
                <div class="absolute top-20 left-20 w-64 h-64 bg-white/10 rounded-full blur-3xl animate-float"></div>
                <div class="absolute bottom-20 right-20 w-96 h-96 bg-indigo-500/20 rounded-full blur-3xl animate-float" style="animation-delay: 2s;"></div>
                
                <div class="relative flex h-full flex-col justify-center px-20 text-white">
                    <div class="flex items-center gap-3 mb-10">
                         <div class="h-12 w-12 rounded-xl bg-white/10 backdrop-blur-md border border-white/20 flex items-center justify-center shadow-2xl">
                            <svg class="h-7 w-7 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                            </svg>
                        </div>
                        <h1 class="text-3xl font-bold tracking-tight">Tech265</h1>
                    </div>

                    <h2 class="text-4xl font-extrabold leading-tight mb-6">
                        The heartbeat of your <br/> customer communications.
                    </h2>

                    <div class="space-y-6">
                        <div class="flex items-start gap-4">
                            <div class="mt-1 rounded-full bg-indigo-400/20 p-1"><svg class="h-5 w-5 text-indigo-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" /></svg></div>
                            <div>
                                <h4 class="font-semibold">99.9% Uptime SLA</h4>
                                <p class="text-indigo-100/70 text-sm">Reliable gateway routes for critical OTPs and alerts.</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-4">
                            <div class="mt-1 rounded-full bg-indigo-400/20 p-1"><svg class="h-5 w-5 text-indigo-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" /></svg></div>
                            <div>
                                <h4 class="font-semibold">Enterprise Security</h4>
                                <p class="text-indigo-100/70 text-sm">256-bit encryption and IP-restricted API access.</p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-20 pt-10 border-t border-white/10 flex gap-10">
                        <div>
                            <div class="text-2xl font-bold">2M+</div>
                            <div class="text-xs text-indigo-200/50 uppercase tracking-widest">Messages/mo</div>
                        </div>
                        <div>
                            <div class="text-2xl font-bold">500+</div>
                            <div class="text-xs text-indigo-200/50 uppercase tracking-widest">Active Clients</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-1 flex-col justify-center px-6 py-12 lg:flex-none lg:px-20 xl:px-32 bg-white">
            <div class="mx-auto w-full max-w-sm lg:w-96">
                <div>
                    <a href="index.php" class="inline-flex items-center gap-2 text-indigo-600 font-semibold text-sm mb-10 hover:text-indigo-500 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Back to Home
                    </a>
                    <h2 class="text-3xl font-extrabold tracking-tight text-slate-900">Welcome back</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        Don't have an account? 
                        <a href="register.php" class="font-medium text-indigo-600 hover:text-indigo-500">Sign up for free</a>
                    </p>
                </div>

                <div class="mt-10">
                    <?php if ($error): ?>
                        <div class="mb-6 flex items-center gap-3 rounded-lg border border-red-100 bg-red-50 p-4 text-sm text-red-600 animate-in fade-in slide-in-from-top-2">
                            <svg class="h-5 w-5 flex-none" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" /></svg>
                            <p><?php echo $error; ?></p>
                        </div>
                    <?php endif; ?>

                    <form action="" method="POST" class="space-y-6" id="loginForm">
                        <div>
                            <label for="username" class="block text-sm font-semibold text-slate-700">Username or Email</label>
                            <div class="mt-1">
                                <input id="username" name="username" type="text" autocomplete="username" required 
                                    class="input-field block w-full rounded-lg border border-slate-200 px-4 py-3 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                    placeholder="e.g. alex@company.com">
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <label for="password" class="block text-sm font-semibold text-slate-700">Password</label>
                                <a href="forgot-password.php" class="text-xs font-semibold text-indigo-600 hover:text-indigo-500">Forgot password?</a>
                            </div>
                            <div class="mt-1 relative">
                                <input id="password" name="password" type="password" autocomplete="current-password" required 
                                    class="input-field block w-full rounded-lg border border-slate-200 px-4 py-3 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                    placeholder="••••••••">
                                <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600">
                                    <svg id="eyeIcon" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center">
                            <input id="remember-me" name="remember-me" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <label for="remember-me" class="ml-2 block text-sm text-slate-600">Remember this device</label>
                        </div>

                        <div>
                            <button type="submit" id="submitBtn" class="btn-login group relative flex w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-gradient-to-r from-indigo-600 via-violet-600 to-blue-600 px-6 py-3.5 text-sm font-bold text-white shadow-lg shadow-indigo-300/50 transition-all duration-300 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-indigo-400/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 active:scale-[0.98] active:translate-y-0">
                                <span id="btnText" class="relative z-10">Sign in to Dashboard</span>
                                <svg id="arrowIcon" class="relative z-10 h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                <svg id="loader" class="hidden animate-spin ml-2 h-5 w-5 text-white relative z-10" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </button>
                        </div>
                    </form>
                </div>

                <p class="mt-10 text-center text-xs text-slate-400">
                    Secure 256-bit encrypted connection. <br/>
                    &copy; <?php echo date('Y'); ?> Tech265 Limited.
                </p>
            </div>
        </div>
    </div>

    <script>
        // Password Visibility Toggle
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />';
            } else {
                passwordInput.type = 'password';
                eyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />';
            }
        }

        // Loading State Simulation
        const loginForm = document.getElementById('loginForm');
        loginForm.onsubmit = function() {
            const btn = document.getElementById('submitBtn');
            const loader = document.getElementById('loader');
            const btnText = document.getElementById('btnText');
            
            btn.disabled = true;
            btn.classList.add('opacity-80', 'cursor-not-allowed');
            loader.classList.remove('hidden');
            btnText.innerText = 'Authenticating...';
        };

        // Custom Theme Color Injection (from original script)
        (function(){
            try {
                var theme = '<?php echo isset($theme_color) ? addslashes($theme_color) : "#4F46E5"; ?>';
                document.documentElement.style.setProperty('--primary-color', theme);
            } catch(e) {}
        })();
    </script>
</body>
</html>