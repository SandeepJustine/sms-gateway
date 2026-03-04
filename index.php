<?php /* Landing page — Tech265 Bulk SMS */ ?>
<!doctype html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <title>Tech265 Bulk SMS — Reliable SMS at Scale</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3B82F6', // Primary
                            600: '#2563EB',
                            900: '#1E40AF', // Secondary
                        }
                    },
                    animation: {
                        'fade-in': 'fadeIn 0.5s ease-out',
                    },
                    keyframes: {
                        fadeIn: {
                            '0%': { opacity: '0', transform: 'translateY(10px)' },
                            '100%': { opacity: '1', transform: 'translateY(0)' },
                        }
                    }
                }
            }
        }
    </script>
    <style>
        /* Custom Utilities */
        .glass-nav {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        .hero-pattern {
            background-color: #3B82F6;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.1'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        /* Custom Range Slider Styling */
        input[type=range]::-webkit-slider-thumb {
            -webkit-appearance: none;
            height: 24px;
            width: 24px;
            border-radius: 50%;
            background: #ffffff;
            border: 4px solid #3B82F6;
            cursor: pointer;
            margin-top: -10px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        input[type=range]::-webkit-slider-runnable-track {
            width: 100%;
            height: 6px;
            cursor: pointer;
            background: #E2E8F0;
            border-radius: 999px;
        }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-brand-500 selection:text-white">

    <header class="fixed w-full top-0 z-50 glass-nav border-b border-slate-200/60 transition-all duration-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="#" class="flex items-center gap-2.5 group">
                <div class="relative flex items-center justify-center">
                    <div class="absolute inset-0 bg-brand-100 blur-sm opacity-50 group-hover:opacity-40 transition rounded-full"></div>
                    <img src="assets/uploads/logo_user_1_1770377070.png" alt="Tech265" class="h-8 w-auto relative z-10" />
                </div>
                <span class="font-bold text-lg tracking-tight text-slate-900">Bulk SMS</span>
            </a>

            <nav class="hidden md:flex items-center gap-8 text-sm font-medium">
                <a href="#features" class="text-slate-600 hover:text-brand-600 transition">Features</a>
                <a href="#use-cases" class="text-slate-600 hover:text-brand-600 transition">Solutions</a>
                <a href="#pricing" class="text-slate-600 hover:text-brand-600 transition">Pricing</a>
                <a href="#api" class="text-slate-600 hover:text-brand-600 transition">Developers</a>
                <div class="h-4 w-px bg-slate-200"></div>
                <a href="login.php" class="text-slate-600 hover:text-brand-600 transition">Log in</a>
                <a href="register.php" class="bg-brand-500 hover:bg-brand-600 text-white px-5 py-2.5 rounded-full shadow-lg shadow-brand-500/30 transition transform hover:-translate-y-0.5">Get Started</a>
            </nav>
        </div>
    </header>

    <section class="relative pt-32 pb-20 lg:pt-40 lg:pb-28 overflow-hidden bg-brand-900">
        <div class="absolute inset-0 hero-pattern opacity-20"></div>
        <div class="absolute inset-0 bg-gradient-to-br from-brand-500 to-brand-900 mix-blend-multiply"></div>
        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-8 items-center">
                <div class="max-w-2xl">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-medium text-cyan-300 mb-6">
                        <span class="relative flex h-2 w-2">
                          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-cyan-400 opacity-75"></span>
                          <span class="relative inline-flex rounded-full h-2 w-2 bg-cyan-500"></span>
                        </span>
                        System Operational
                    </div>
                    <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold text-white leading-tight tracking-tight">
                        Reliable SMS infrastructure for <span class="text-transparent bg-clip-text bg-gradient-to-r from-cyan-300 to-white">modern teams.</span>
                    </h1>
                    <p class="mt-6 text-lg text-brand-100 leading-relaxed max-w-lg">
                        Connect with customers instantly. From banking OTPs to school alerts, Tech265 ensures your message is delivered.
                    </p>
                    <div class="mt-8 flex flex-col sm:flex-row gap-4">
                        <a href="register.php" class="inline-flex justify-center items-center px-6 py-3.5 rounded-lg bg-white text-brand-600 font-semibold shadow-xl hover:bg-brand-50 transition transform hover:-translate-y-0.5">Start Free Trial</a>
                        <a href="#pricing" class="inline-flex justify-center items-center px-6 py-3.5 rounded-lg border border-white/30 text-white font-medium hover:bg-white/10 transition">See Pricing</a>
                    </div>
                </div>
                <div class="relative hidden lg:block">
                    <div class="absolute inset-0 bg-gradient-to-r from-brand-600 to-brand-900 rounded-2xl transform rotate-3 opacity-50 blur-lg"></div>
                    <div class="relative bg-white/10 backdrop-blur-xl border border-white/20 rounded-2xl p-6 shadow-2xl">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex space-x-2">
                                <div class="w-3 h-3 rounded-full bg-red-400"></div>
                                <div class="w-3 h-3 rounded-full bg-yellow-400"></div>
                                <div class="w-3 h-3 rounded-full bg-green-400"></div>
                            </div>
                            <div class="text-xs text-white/50 font-mono">Live Monitor</div>
                        </div>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between p-3 rounded bg-white/5 border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="h-8 w-8 rounded bg-green-500/20 text-green-300 flex items-center justify-center text-xs">✓</div>
                                    <div class="text-sm text-white">OTP Verification <span class="text-white/40 mx-1">→</span> +265 99...</div>
                                </div>
                                <div class="text-xs text-green-300">Delivered (0.8s)</div>
                            </div>
                            <div class="flex items-center justify-between p-3 rounded bg-white/5 border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="h-8 w-8 rounded bg-green-500/20 text-green-300 flex items-center justify-center text-xs">✓</div>
                                    <div class="text-sm text-white">Payment Confirmed <span class="text-white/40 mx-1">→</span> +265 88...</div>
                                </div>
                                <div class="text-xs text-green-300">Delivered (1.2s)</div>
                            </div>
                             <div class="flex items-center justify-between p-3 rounded bg-white/5 border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="h-8 w-8 rounded bg-green-500/20 text-green-300 flex items-center justify-center text-xs">✓</div>
                                    <div class="text-sm text-white">School Reminder <span class="text-white/40 mx-1">→</span> +265 99...</div>
                                </div>
                                <div class="text-xs text-green-300">Delivered (0.9s)</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="border-b border-slate-100 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
            <p class="text-center text-sm font-semibold text-slate-500 uppercase tracking-widest mb-6">Trusted by 500+ Malawian Companies</p>
            <div class="flex flex-wrap justify-center gap-8 md:gap-16 opacity-60 grayscale hover:grayscale-0 transition-all duration-500">
                 <div class="font-bold text-xl text-slate-400">Fast<span class="text-slate-600">Kwacha</span></div>
                 <div class="font-bold text-xl text-slate-400">Influencer<span class="text-slate-600">Malawi</span></div>
                 <div class="font-bold text-xl text-slate-400">1X<span class="text-slate-600">BET</span></div>
                 <div class="font-bold text-xl text-slate-400">EDU<span class="text-slate-600">Connect</span></div>
                 <div class="font-bold text-xl text-slate-400">Logi<span class="text-slate-600">Track</span></div>
            </div>
        </div>
    </section>

    <section id="features" class="py-20 bg-slate-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <h2 class="text-base font-semibold text-brand-600 tracking-wide uppercase">Why Tech265</h2>
                <p class="mt-2 text-3xl font-bold leading-8 tracking-tight text-slate-900 sm:text-4xl">Built for scale, designed for simplicity</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="bg-white rounded-2xl p-8 shadow-sm border border-slate-100 hover:shadow-xl hover:-translate-y-1 transition duration-300">
                    <div class="h-12 w-12 rounded-xl bg-blue-50 text-brand-600 flex items-center justify-center mb-6">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    </div>
                    <h3 class="text-xl font-bold text-slate-900 mb-3">Instant Delivery</h3>
                    <p class="text-slate-600">Direct connections ensure your OTPs land in seconds.</p>
                </div>
                <div class="bg-white rounded-2xl p-8 shadow-sm border border-slate-100 hover:shadow-xl hover:-translate-y-1 transition duration-300">
                    <div class="h-12 w-12 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center mb-6">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    </div>
                    <h3 class="text-xl font-bold text-slate-900 mb-3">Real-time Analytics</h3>
                    <p class="text-slate-600">Track delivery rates, failures, and costs instantly.</p>
                </div>
                <div class="bg-white rounded-2xl p-8 shadow-sm border border-slate-100 hover:shadow-xl hover:-translate-y-1 transition duration-300">
                    <div class="h-12 w-12 rounded-xl bg-green-50 text-green-600 flex items-center justify-center mb-6">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <h3 class="text-xl font-bold text-slate-900 mb-3">Smart Routing</h3>
                    <p class="text-slate-600">Automatic failover ensures messages always find a path.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="use-cases" class="py-20 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-3xl font-bold text-center text-slate-900 mb-10">Solutions for every industry</h2>
            
            <div class="flex flex-wrap justify-center gap-2 mb-12">
                <button onclick="switchTab('finance')" class="tab-btn active px-6 py-2 rounded-full text-sm font-semibold transition-all duration-300 bg-brand-600 text-white shadow-lg shadow-brand-500/30" data-target="finance">Fintech & Banking</button>
                <button onclick="switchTab('retail')" class="tab-btn px-6 py-2 rounded-full text-sm font-semibold transition-all duration-300 bg-slate-100 text-slate-600 hover:bg-slate-200" data-target="retail">Retail & E-commerce</button>
                <button onclick="switchTab('education')" class="tab-btn px-6 py-2 rounded-full text-sm font-semibold transition-all duration-300 bg-slate-100 text-slate-600 hover:bg-slate-200" data-target="education">Education</button>
                <button onclick="switchTab('health')" class="tab-btn px-6 py-2 rounded-full text-sm font-semibold transition-all duration-300 bg-slate-100 text-slate-600 hover:bg-slate-200" data-target="health">Healthcare</button>
            </div>

            <div class="relative min-h-[300px] bg-slate-50 rounded-2xl p-8 lg:p-12 border border-slate-200">
                
                <div id="finance" class="tab-content grid md:grid-cols-2 gap-8 items-center animate-fade-in">
                    <div>
                        <h3 class="text-2xl font-bold text-slate-900 mb-4">Secure Transaction Alerts</h3>
                        <p class="text-slate-600 mb-6">Protect your customers with 2FA OTPs and instant transaction notifications. Tech265 prioritizes security traffic for sub-second delivery.</p>
                        <ul class="space-y-3 text-sm text-slate-600">
                            <li class="flex items-center"><svg class="w-5 h-5 text-green-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Encrypted transmission</li>
                            <li class="flex items-center"><svg class="w-5 h-5 text-green-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Priority routing</li>
                        </ul>
                    </div>
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-10 h-10 bg-brand-100 rounded-full flex items-center justify-center text-brand-600 font-bold">B</div>
                            <div>
                                <div class="font-bold text-slate-900">Bank Alert</div>
                                <div class="text-xs text-slate-500">now</div>
                            </div>
                        </div>
                        <div class="bg-slate-100 p-4 rounded-lg text-slate-700 text-sm">
                            Your OTP for transaction #9928 is 4829. Do not share this code.
                        </div>
                    </div>
                </div>

                <div id="retail" class="tab-content hidden grid md:grid-cols-2 gap-8 items-center animate-fade-in">
                    <div>
                        <h3 class="text-2xl font-bold text-slate-900 mb-4">Boost Sales with SMS Marketing</h3>
                        <p class="text-slate-600 mb-6">98% of SMS are opened within 3 minutes. Send flash sales, order updates, and loyalty rewards directly to pockets.</p>
                        <ul class="space-y-3 text-sm text-slate-600">
                            <li class="flex items-center"><svg class="w-5 h-5 text-green-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Bulk campaign scheduler</li>
                            <li class="flex items-center"><svg class="w-5 h-5 text-green-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Sender ID branding</li>
                        </ul>
                    </div>
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center text-purple-600 font-bold">S</div>
                            <div>
                                <div class="font-bold text-slate-900">Store Promo</div>
                                <div class="text-xs text-slate-500">now</div>
                            </div>
                        </div>
                        <div class="bg-slate-100 p-4 rounded-lg text-slate-700 text-sm">
                            Flash Sale! Get 50% off all shoes this weekend at RetailCo. Show this SMS at checkout.
                        </div>
                    </div>
                </div>

                <div id="education" class="tab-content hidden grid md:grid-cols-2 gap-8 items-center animate-fade-in">
                    <div>
                        <h3 class="text-2xl font-bold text-slate-900 mb-4">Keep Parents Informed</h3>
                        <p class="text-slate-600 mb-6">Send fee balances, exam results, and emergency school closure notices instantly to thousands of parents.</p>
                    </div>
                     <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <div class="bg-slate-100 p-4 rounded-lg text-slate-700 text-sm">
                            Dear Parent, the end of term report cards for John are now available. Please clear the balance of MWK 15,000.
                        </div>
                    </div>
                </div>

                <div id="health" class="tab-content hidden grid md:grid-cols-2 gap-8 items-center animate-fade-in">
                    <div>
                        <h3 class="text-2xl font-bold text-slate-900 mb-4">Patient Appointment Reminders</h3>
                        <p class="text-slate-600 mb-6">Reduce no-shows by automatically sending appointment reminders and medication alerts.</p>
                    </div>
                     <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <div class="bg-slate-100 p-4 rounded-lg text-slate-700 text-sm">
                            Reminder: Your appointment with Dr. Banda is tomorrow at 10:00 AM. Reply C to confirm.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="pricing" class="py-20 bg-slate-50 border-t border-slate-200">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-3xl font-bold text-slate-900">Transparent Pricing</h2>
                <p class="mt-4 text-slate-600">Drag the slider to see how much you save with volume.</p>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-8 sm:p-12 shadow-xl shadow-brand-900/5">
                <div class="flex flex-col sm:flex-row justify-between items-end sm:items-center mb-10">
                    <div>
                        <label class="text-sm font-semibold text-slate-500 uppercase tracking-wide">Monthly Volume</label>
                        <div class="text-4xl font-bold text-slate-900 mt-1 flex items-baseline">
                            <span id="volumeDisplay">10,000</span>
                            <span class="text-lg text-slate-400 font-normal ml-2">SMS</span>
                        </div>
                    </div>
                    <div class="mt-6 sm:mt-0 text-right">
                        <label class="text-sm font-semibold text-slate-500 uppercase tracking-wide">Estimated Cost</label>
                        <div class="text-4xl font-bold text-brand-600 mt-1">MWK<span id="costDisplay">150.00</span></div>
                        <div class="text-sm text-slate-500 mt-1"><span id="rateDisplay">21.00</span> per SMS</div>
                    </div>
                </div>

                <div class="relative w-full h-12 flex items-center mb-10">
                    <input type="range" min="1000" max="500000" step="1000" value="10000" class="w-full h-2 bg-slate-200 rounded-lg appearance-none cursor-pointer" id="pricingSlider" oninput="updatePricing(this.value)">
                </div>

                <div class="grid grid-cols-3 gap-4 text-center border-t border-slate-100 pt-8">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Starter</div>
                        <div class="text-xs text-slate-500">< 50k SMS</div>
                        <div class="text-xs font-bold text-brand-600 mt-1">MWK21.00</div>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Growth</div>
                        <div class="text-xs text-slate-500">50k - 200k</div>
                        <div class="text-xs font-bold text-brand-600 mt-1">MWK20.00</div>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Scale</div>
                        <div class="text-xs text-slate-500">200k+</div>
                        <div class="text-xs font-bold text-brand-600 mt-1">MWK18.00</div>
                    </div>
                </div>

                <div class="mt-8 text-center">
                    <a href="register.php" class="inline-block bg-brand-600 hover:bg-brand-700 text-white font-bold py-3 px-8 rounded-lg shadow-lg shadow-brand-500/30 transition transform hover:-translate-y-1">
                        Start for MWK<span id="btnCost">150</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section id="api" class="py-20 bg-white overflow-hidden">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="lg:grid lg:grid-cols-2 lg:gap-16 items-center">
                <div class="mb-12 lg:mb-0">
                    <h2 class="text-3xl font-bold text-slate-900 sm:text-4xl">Developers love us</h2>
                    <p class="mt-4 text-lg text-slate-600">Integrate SMS capabilities in minutes. Our API is standard, documented, and secure.</p>
                    <div class="mt-8 space-y-4">
                        <div class="flex items-start">
                            <svg class="h-6 w-6 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <p class="ml-3 text-base text-slate-600">REST API & Webhooks</p>
                        </div>
                        <div class="flex items-start">
                            <svg class="h-6 w-6 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <p class="ml-3 text-base text-slate-600">Sandbox Testing Environment</p>
                        </div>
                    </div>
                    <div class="mt-8">
                        <a href="register.php" class="text-brand-600 font-semibold hover:text-brand-800 inline-flex items-center">
                            Get API Key <span class="ml-2">→</span>
                        </a>
                    </div>
                </div>

                <div class="relative rounded-xl bg-slate-900 shadow-2xl overflow-hidden ring-1 ring-white/10">
                    <div class="flex items-center px-4 py-2 border-b border-slate-800 bg-slate-800/50 gap-4">
                        <div class="flex space-x-2 mr-4">
                            <div class="w-3 h-3 rounded-full bg-red-500"></div>
                            <div class="w-3 h-3 rounded-full bg-yellow-500"></div>
                            <div class="w-3 h-3 rounded-full bg-green-500"></div>
                        </div>
                        <button onclick="switchCode('php')" class="code-btn active text-xs font-mono text-white px-2 py-1 rounded hover:bg-slate-700">PHP</button>
                        <button onclick="switchCode('python')" class="code-btn text-xs font-mono text-slate-400 px-2 py-1 rounded hover:bg-slate-700">Python</button>
                        <button onclick="switchCode('node')" class="code-btn text-xs font-mono text-slate-400 px-2 py-1 rounded hover:bg-slate-700">Node.js</button>
                    </div>
                    
                    <div class="p-6 overflow-x-auto min-h-[250px] flex items-center">
                        <pre id="codeBlock" class="font-mono text-sm leading-6 text-slate-300 w-full"></pre>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <footer class="bg-slate-900 text-slate-300 py-12 border-t border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8 mb-8">
                <div class="col-span-1 md:col-span-2">
                    <div class="flex items-center gap-3">
                        <img src="assets/uploads/logo_user_1_1770377103.png" alt="Tech265 Bulk SMS" class="h-8 w-auto object-contain" />
                    </div>
                    <p class="text-sm text-slate-400 mt-4 max-w-xs">Connecting businesses to customers across Africa with reliable, scalable SMS infrastructure.</p>
                </div>
                <div>
                    <h4 class="text-white font-semibold mb-4">Product</h4>
                    <ul class="space-y-2 text-sm">
                        <li><a href="#" class="hover:text-brand-400">Features</a></li>
                        <li><a href="#" class="hover:text-brand-400">Pricing</a></li>
                        <li><a href="#" class="hover:text-brand-400">API Docs</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="text-white font-semibold mb-4">Legal</h4>
                    <ul class="space-y-2 text-sm">
                        <li><a href="#" class="hover:text-brand-400">Privacy Policy</a></li>
                        <li><a href="#" class="hover:text-brand-400">Terms of Service</a></li>
                    </ul>
                </div>
            </div>
            
            <div class="border-t border-slate-800 pt-8 flex flex-col md:flex-row justify-between items-center gap-4">
                <div class="text-xs text-slate-500">&copy; <?php echo date("Y"); ?> Tech265 Limited. All rights reserved.</div>
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-1 text-xs text-slate-500 border border-slate-700 px-2 py-1 rounded">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path d="M10 2a6 6 0 00-6 6v3.586l-.707.707A1 1 0 004 14h12a1 1 0 00.707-1.707L16 11.586V8a6 6 0 00-6-6zM10 18a3 3 0 01-3-3h6a3 3 0 01-3 3z"/></svg>
                        GDPR Compliant
                    </div>
                    <div class="flex items-center gap-1 text-xs text-slate-500 border border-slate-700 px-2 py-1 rounded">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M2.166 4.999A11.954 11.954 0 0010 1.944 11.954 11.954 0 0017.834 5c.11.65.166 1.32.166 2.001 0 5.225-3.34 9.67-8 11.317C5.34 16.67 2 12.225 2 7c0-.682.057-1.35.166-2.001zm11.541 3.708a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                        SSL Secured
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <script>
        // --- 1. Pricing Logic ---
        function updatePricing(val) {
            let rate = 21.00; // Base rate
            if (val >= 50000) rate = 20.00;
            if (val >= 200000) rate = 18.001;
            if (val >= 500000) rate = 16.00;

            let total = (val * rate).toFixed(2);
            
            document.getElementById('volumeDisplay').innerText = Number(val).toLocaleString();
            document.getElementById('costDisplay').innerText = total;
            document.getElementById('btnCost').innerText = Math.round(total);
            document.getElementById('rateDisplay').innerText = rate.toFixed(3);
        }
        // Initialize
        updatePricing(10000);

        // --- 2. Tab Logic (Use Cases) ---
        function switchTab(targetId) {
            // Remove active class from all buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('bg-brand-600', 'text-white', 'shadow-lg', 'active');
                btn.classList.add('bg-slate-100', 'text-slate-600');
            });
            
            // Add active class to clicked button
            const activeBtn = document.querySelector(`button[data-target="${targetId}"]`);
            activeBtn.classList.remove('bg-slate-100', 'text-slate-600');
            activeBtn.classList.add('bg-brand-600', 'text-white', 'shadow-lg', 'active');

            // Hide all content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });

            // Show target content
            document.getElementById(targetId).classList.remove('hidden');
        }

        // --- 3. Developer Code Switcher ---
        const codeSnippets = {
            php: `$ch = curl_init('https://api.tech265.com/v1/sms');\ncurl_setopt_array($ch, [\n  CURLOPT_POST => true,\n  CURLOPT_POSTFIELDS => [\n    'to' => '+265999123456',\n    'body' => 'Your OTP is 4829'\n  ],\n  CURLOPT_HTTPHEADER => [\n    'Authorization: Bearer YOUR_KEY'\n  ]\n]);\n$res = curl_exec($ch);`,
            python: `import requests\n\nresp = requests.post(\n  "https://api.tech265.com/v1/sms",\n  headers={"Authorization": "Bearer YOUR_KEY"},\n  json={\n    "to": "+265999123456",\n    "body": "Your OTP is 4829"\n  }\n)\nprint(resp.json())`,
            node: `const axios = require('axios');\n\nawait axios.post('https://api.tech265.com/v1/sms', {\n  to: '+265999123456',\n  body: 'Your OTP is 4829'\n}, {\n  headers: { 'Authorization': 'Bearer YOUR_KEY' }\n});`
        };

        function switchCode(lang) {
            document.getElementById('codeBlock').innerText = codeSnippets[lang];
            
            // Update button styles
            document.querySelectorAll('.code-btn').forEach(btn => {
                btn.classList.remove('text-white', 'active');
                btn.classList.add('text-slate-400');
            });
            event.target.classList.remove('text-slate-400');
            event.target.classList.add('text-white', 'active');
        }
        // Initialize
        switchCode('php');
    </script>
</body>
</html>