<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $error = 'Username or email already exists.';
        } else {
            if (register($username, $email, $password)) {
                $success = 'Registration successful. You can now login.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Register — Tech265 Bulk SMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #4F46E5; }
        body { font-family: 'Inter', sans-serif; }
        .bg-primary { background-color: var(--primary-color); }
        .text-primary { color: var(--primary-color); }
        
        .input-field { transition: all 0.2s ease-in-out; }
        .input-field:focus { box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); }

        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(2deg); }
        }
        .animate-float { animation: float 10s ease-in-out infinite; }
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
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                        </div>
                        <h1 class="text-3xl font-bold tracking-tight">Tech265</h1>
                    </div>

                    <h2 class="text-4xl font-extrabold leading-tight mb-6">
                        Scale your reach <br/> with every message.
                    </h2>

                    <div class="space-y-6">
                        <div class="flex items-start gap-4">
                            <div class="mt-1 rounded-full bg-indigo-400/20 p-1"><svg class="h-5 w-5 text-indigo-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" /></svg></div>
                            <div>
                                <h4 class="font-semibold">Developer Friendly</h4>
                                <p class="text-indigo-100/70 text-sm">Get your API credentials instantly upon registration.</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-4">
                            <div class="mt-1 rounded-full bg-indigo-400/20 p-1"><svg class="h-5 w-5 text-indigo-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" /></svg></div>
                            <div>
                                <h4 class="font-semibold">Global Gateway</h4>
                                <p class="text-indigo-100/70 text-sm">Direct connections to major Malawi and regional networks.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-1 flex-col justify-center px-6 py-12 lg:flex-none lg:px-20 xl:px-32 bg-white">
            <div class="mx-auto w-full max-w-sm lg:w-96">
                <div>
                    <h2 class="text-3xl font-extrabold tracking-tight text-slate-900">Create account</h2>
                    <p class="mt-2 text-sm text-slate-500">
                        Already have an account? 
                        <a href="login.php" class="font-medium text-indigo-600 hover:text-indigo-500">Log in here</a>
                    </p>
                </div>

                <div class="mt-10">
                    <?php if ($error): ?>
                        <div class="mb-6 flex items-center gap-3 rounded-lg border border-red-100 bg-red-50 p-4 text-sm text-red-600 animate-in fade-in slide-in-from-top-2">
                            <svg class="h-5 w-5 flex-none" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" /></svg>
                            <p><?php echo $error; ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="mb-6 flex flex-col items-center gap-2 rounded-lg border border-green-100 bg-green-50 p-6 text-center animate-in fade-in zoom-in-95">
                            <div class="h-10 w-10 bg-green-100 text-green-600 rounded-full flex items-center justify-center mb-2">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                            </div>
                            <h4 class="font-bold text-green-800">Success!</h4>
                            <p class="text-sm text-green-700"><?php echo $success; ?></p>
                            <a href="login.php" class="mt-4 inline-block bg-green-600 text-white px-6 py-2 rounded-lg text-sm font-bold hover:bg-green-700 transition">Go to Login</a>
                        </div>
                    <?php else: ?>

                    <form action="" method="POST" class="space-y-5" id="regForm">
                        <div class="grid grid-cols-1 gap-5">
                            <div>
                                <label for="username" class="block text-sm font-semibold text-slate-700">Username</label>
                                <input id="username" name="username" type="text" required 
                                    class="input-field mt-1 block w-full rounded-lg border border-slate-200 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                    placeholder="johndoe">
                            </div>

                            <div>
                                <label for="email" class="block text-sm font-semibold text-slate-700">Email address</label>
                                <input id="email" name="email" type="email" autocomplete="email" required 
                                    class="input-field mt-1 block w-full rounded-lg border border-slate-200 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                    placeholder="alex@company.com">
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="password" class="block text-sm font-semibold text-slate-700">Password</label>
                                    <div class="mt-1 relative">
                                        <input id="password" name="password" type="password" required 
                                            class="input-field block w-full rounded-lg border border-slate-200 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                            placeholder="••••••••">
                                    </div>
                                </div>
                                <div>
                                    <label for="confirm_password" class="block text-sm font-semibold text-slate-700">Confirm</label>
                                    <div class="mt-1 relative">
                                        <input id="confirm_password" name="confirm_password" type="password" required 
                                            class="input-field block w-full rounded-lg border border-slate-200 px-4 py-2.5 text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none sm:text-sm"
                                            placeholder="••••••••">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-start">
                            <div class="flex h-5 items-center">
                                <input id="terms" name="terms" type="checkbox" required class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            </div>
                            <div class="ml-3 text-xs">
                                <label for="terms" class="text-slate-500">I agree to the <a href="#" class="text-indigo-600 font-semibold hover:underline">Terms of Service</a> and <a href="#" class="text-indigo-600 font-semibold hover:underline">Privacy Policy</a>.</label>
                            </div>
                        </div>

                        <div>
                            <button type="submit" id="submitBtn" class="flex w-full justify-center rounded-lg bg-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-200 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-all active:scale-[0.98]">
                                <span id="btnText">Create Account</span>
                                <svg id="loader" class="hidden animate-spin ml-2 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>

                <p class="mt-10 text-center text-xs text-slate-400">
                    &copy; <?php echo date('Y'); ?> Tech265 Limited. All rights reserved.
                </p>
            </div>
        </div>
    </div>

    <script>
        // Form Submission State
        const regForm = document.getElementById('regForm');
        if (regForm) {
            regForm.onsubmit = function() {
                const btn = document.getElementById('submitBtn');
                const loader = document.getElementById('loader');
                const btnText = document.getElementById('btnText');
                
                btn.disabled = true;
                btn.classList.add('opacity-80', 'cursor-not-allowed');
                loader.classList.remove('hidden');
                btnText.innerText = 'Creating account...';
            };
        }

        // Theme Color Injection
        (function(){
            try {
                var theme = '<?php echo isset($theme_color) ? addslashes($theme_color) : "#4F46E5"; ?>';
                document.documentElement.style.setProperty('--primary-color', theme);
            } catch(e) {}
        })();
    </script>
</body>
</html>