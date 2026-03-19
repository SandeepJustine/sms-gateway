<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'config/constants.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Fetch current user settings
$stmt = $pdo->prepare("SELECT username, sms_balance, `api-key` as api_key, sender_id FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$username = $user['username'] ?? '';
$balance = (int)($user['sms_balance'] ?? 0);
$api_key = $user['api_key'] ?? '';
$sender_id = $user['sender_id'] ?? '';
$masked_api = mask_api_key($api_key);
?>

<?php include 'templates/header.php'; ?>

<style>
    .logo-circle { width:52px; height:52px; border-radius:50%; overflow:hidden; display:inline-flex; align-items:center; justify-content:center; background:#f8fafc; border:2px solid #e2e8f0; }
    .logo-circle img{ width:100%; height:100%; object-fit:cover; display:block; }
    .wallet-option { transition: all 0.2s ease; }
    .wallet-option.active { border-color: var(--primary-color); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 15%, transparent); background: color-mix(in srgb, var(--primary-color) 4%, white); }
    .wallet-option.mapped, .bank-card.mapped { border-color: #10b981; }
    .bank-card { transition: all 0.2s ease; }
    .bank-card.active { border-color: var(--primary-color); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 15%, transparent); }
    .instr-panel, .bank-instr { transition: max-height .18s ease, opacity .12s ease; }
    .method-tab { transition: all 0.2s ease; }
    .method-tab.tab-active { background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); color: var(--primary-color); font-weight: 600; }
</style>

<div class="space-y-8 pb-10">
    <!-- Page Header -->
    <div class="relative overflow-hidden rounded-2xl p-6 md:p-8" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 50%, white 1px, transparent 1px), radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 40px 40px;"></div>
        <div class="relative flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-white/70 text-xs font-bold uppercase tracking-widest mb-1">Finance</p>
                <h2 class="text-2xl md:text-3xl font-extrabold text-white">Billing &amp; API Settings</h2>
                <p class="text-white/70 mt-1">Manage your API credentials and purchase SMS credits</p>
            </div>
            <div class="flex items-center gap-4 shrink-0">
                <div class="text-center">
                    <p class="text-white/60 text-xs font-bold uppercase tracking-widest">SMS Balance</p>
                    <p class="text-4xl font-extrabold text-white"><?php echo number_format($balance); ?></p>
                    <p class="text-white/50 text-xs">credits remaining</p>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
        <!-- Payments / Top-Up -->
        <div class="md:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                </div>
                <h3 class="text-base font-bold text-slate-800">Purchase SMS Credits</h3>
            </div>
            <div class="p-6 space-y-6">
                <!-- Qty + cost -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Number of SMS</label>
                        <input type="number" min="1" step="1" id="purchaseQty" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="e.g. 500">
                        <p class="text-xs text-slate-400 mt-1.5">Unit price: <span id="purchaseUnitPrice" class="font-bold text-custom-primary"></span></p>
                    </div>
                    <div class="flex flex-col justify-center p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Estimated Total Cost</p>
                        <p id="purchaseTotalCost" class="text-2xl font-extrabold text-custom-primary">—</p>
                        <p class="text-xs text-slate-400">MWK</p>
                    </div>
                </div>

                <!-- Payment Method Tab Toggle -->
                <div>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-3">Payment Method</p>
                    <div class="flex rounded-xl bg-slate-100 p-1 gap-1 w-fit">
                        <label class="method-tab tab-active cursor-pointer px-4 py-2 rounded-lg text-sm">
                            <input type="radio" name="purchase_method" value="mobile" class="hidden" checked>
                            <span class="flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                Mobile Money
                            </span>
                        </label>
                        <label class="method-tab cursor-pointer px-4 py-2 rounded-lg text-sm text-slate-500">
                            <input type="radio" name="purchase_method" value="bank" class="hidden">
                            <span class="flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                                Bank Transfer
                            </span>
                        </label>
                    </div>
                </div>

                    <div id="mobileFields" class="space-y-4">
                        <p class="text-xs text-slate-500">Select your mobile wallet, then enter your mobile number to receive a payment prompt.</p>
                        <div class="flex flex-wrap gap-3">
                            <label class="flex items-center gap-3 cursor-pointer wallet-option p-3 rounded-xl border border-slate-200" data-wallet="airtel" data-connector="112400">
                                <span class="logo-circle"><img src="assets/uploads/airtel.jpeg" alt="Airtel Money"></span>
                                <input type="radio" name="mobile_wallet" value="airtel" class="form-radio hidden">
                                <div>
                                    <p class="text-sm font-semibold text-slate-700">Airtel Money</p>
                                    <button type="button" class="show-instr-btn text-xs text-custom-primary mt-0.5">Show instructions</button>
                                </div>
                            </label>
                            <label class="flex items-center gap-3 cursor-pointer wallet-option p-3 rounded-xl border border-slate-200" data-wallet="tnm" data-connector="112500">
                                <span class="logo-circle"><img src="assets/uploads/tnm.webp" alt="TNM M-Pamba"></span>
                                <input type="radio" name="mobile_wallet" value="tnm" class="form-radio hidden">
                                <div>
                                    <p class="text-sm font-semibold text-slate-700">TNM M-Pamba</p>
                                    <button type="button" class="show-instr-btn text-xs text-custom-primary mt-0.5">Show instructions</button>
                                </div>
                            </label>
                        </div>

                        <div id="mobileNumberContainer">
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Mobile Number (for prompts)</label>
                            <input id="mobileNumber" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="e.g. +265XXXXXXXXX">
                        </div>

                        <div id="walletInstructions" class="space-y-2">
                            <div data-wallet="airtel" class="instr-panel hidden p-4 rounded-xl border border-blue-100 bg-blue-50">
                                <p class="text-sm font-semibold text-blue-800 mb-1">Airtel Money Instructions</p>
                                <p class="text-sm text-blue-700">Open Airtel Money → Choose "Send Money" → Enter the account number displayed above → Confirm and enter reference.</p>
                            </div>
                            <div data-wallet="tnm" class="instr-panel hidden p-4 rounded-xl border border-indigo-100 bg-indigo-50">
                                <p class="text-sm font-semibold text-indigo-800 mb-1">TNM M-Pamba Instructions</p>
                                <p class="text-sm text-indigo-700">Open M-Pamba → Select "Pay" → Use the provided timed account number → Complete the transfer and use the reference shown.</p>
                            </div>
                        </div>
                    </div>

                    <div id="bankFields" class="space-y-4 hidden">
                        <p class="text-xs text-slate-500">Choose your bank below and click "Show Instructions" for transfer details.</p>
                        <div class="grid grid-cols-3 gap-3" id="bankLogos">
                            <div class="bank-card p-3 text-center rounded-xl border border-slate-200 cursor-pointer" data-bank="nb" data-connector="221300">
                                <span class="logo-circle mx-auto"><img src="assets/uploads/nb.jpeg" alt="National Bank"></span>
                                <p class="text-xs font-semibold text-slate-600 mt-2">NB</p>
                                <button type="button" class="mt-1.5 show-bank-instr text-xs text-custom-primary">How to pay</button>
                            </div>
                            <div class="bank-card p-3 text-center rounded-xl border border-slate-200 cursor-pointer" data-bank="nbs" data-connector="221400">
                                <span class="logo-circle mx-auto"><img src="assets/uploads/nbs.jpeg" alt="NBS Bank"></span>
                                <p class="text-xs font-semibold text-slate-600 mt-2">NBS</p>
                                <button type="button" class="mt-1.5 show-bank-instr text-xs text-custom-primary">How to pay</button>
                            </div>
                            <div class="bank-card p-3 text-center rounded-xl border border-slate-200 cursor-pointer" data-bank="fdh" data-connector="221500">
                                <span class="logo-circle mx-auto"><img src="assets/uploads/fdh.svg" alt="FDH Bank"></span>
                                <p class="text-xs font-semibold text-slate-600 mt-2">FDH</p>
                                <button type="button" class="mt-1.5 show-bank-instr text-xs text-custom-primary">How to pay</button>
                            </div>
                        </div>
                        <div id="bankInstructionPanels" class="space-y-2">
                            <div data-bank="nb" class="bank-instr hidden p-4 rounded-xl border border-slate-100 bg-slate-50">
                                <p class="text-sm font-semibold text-slate-700 mb-1">National Bank (NB)</p>
                                <p class="text-sm text-slate-500">Account: 123456789 &nbsp;|&nbsp; Name: Example Company &nbsp;|&nbsp; Ref: YOUR-REF</p>
                            </div>
                            <div data-bank="nbs" class="bank-instr hidden p-4 rounded-xl border border-slate-100 bg-slate-50">
                                <p class="text-sm font-semibold text-slate-700 mb-1">NBS Bank</p>
                                <p class="text-sm text-slate-500">Account: 987654321 &nbsp;|&nbsp; Name: Example Company &nbsp;|&nbsp; Ref: YOUR-REF</p>
                            </div>
                            <div data-bank="fdh" class="bank-instr hidden p-4 rounded-xl border border-slate-100 bg-slate-50">
                                <p class="text-sm font-semibold text-slate-700 mb-1">FDH Bank</p>
                                <p class="text-sm text-slate-500">Account: 1122334455 &nbsp;|&nbsp; Name: Example Company &nbsp;|&nbsp; Ref: YOUR-REF</p>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Reference / Notes</label>
                            <input id="bankReference" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="Your transfer reference">
                        </div>
                    </div>

                <p class="text-xs text-slate-400">The estimated total cost will be used as the payment amount.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Reference Number <span class="font-normal normal-case">(optional)</span></label>
                        <input id="purchaseRef" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="e.g. 1020XDFS76GS777">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Description <span class="font-normal normal-case">(optional)</span></label>
                        <input id="purchaseDesc" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="e.g. Top-up for April">
                    </div>
                </div>
            </div><!-- /p-6 -->
            <div class="px-6 pb-6 flex items-center justify-between">
                <input type="hidden" id="selectedConnector" value="">
                <span id="purchaseLoader" class="hidden text-sm text-slate-500">Processing… <svg class="inline-block animate-spin ml-2" width="16" height="16" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-dasharray="60" stroke-dashoffset="0"></circle></svg></span>
                <button id="initiatePurchaseBtn" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px -2px rgba(16,185,129,0.35);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    Make Payment
                </button>
            </div>
        </div>
        <!-- API Settings -->
        <div class="md:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
                <h3 class="text-base font-bold text-slate-800">API Settings</h3>
            </div>
            <div class="p-6 space-y-5">
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Current API Key</label>
                    <div class="flex items-center gap-2">
                        <input id="apiKeyMasked" type="text" class="flex-1 px-4 py-3 border border-slate-200 rounded-xl bg-slate-50 text-sm font-mono text-slate-500" value="<?php echo htmlspecialchars($masked_api ?: 'Not set'); ?>" readonly>
                        <button id="revealApiKeyBtnPage" class="px-4 py-3 rounded-xl text-white text-sm font-semibold transition hover:-translate-y-0.5 shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">Reveal</button>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Sender ID</label>
                    <input id="senderIdInput" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" value="<?php echo htmlspecialchars($sender_id); ?>" placeholder="e.g. TECH265">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Update API Key</label>
                    <input id="apiKeyInput" type="text" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition font-mono" value="<?php echo htmlspecialchars($api_key); ?>" placeholder="Paste provider-issued API key">
                    <p class="text-xs text-slate-400 mt-1.5">Use the key provided by your SMS provider.</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">Confirm Password</label>
                    <input id="confirmPasswordSettings" type="password" class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition" placeholder="Your account password">
                </div>
                <div class="flex justify-end pt-1">
                    <button id="saveApiSettingsBtn" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px -2px rgba(16,185,129,0.35);">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Save Settings
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- RTP Payment Details -->
    <div id="rtpDetailsCard" class="hidden bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
            <div class="p-2 rounded-lg shrink-0 bg-amber-50 text-amber-600">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-800">Payment Instructions</h3>
                <p class="text-xs text-slate-400">Use the details below to complete your payment</p>
            </div>
        </div>
        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Account Number</p>
                    <div class="flex items-center gap-2">
                        <p id="rtpTAN" class="text-lg font-bold text-custom-primary font-mono">—</p>
                        <button id="copyTANBtn" class="px-2 py-1 rounded-lg bg-white border border-slate-200 text-xs text-slate-600 hover:bg-slate-100 transition">Copy</button>
                    </div>
                </div>
                <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Expires At</p>
                    <p id="rtpExpiry" class="text-sm font-semibold text-slate-700">—</p>
                </div>
                <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Reference</p>
                    <p id="rtpReference" class="text-sm font-semibold text-slate-700 font-mono">—</p>
                </div>
                <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Bank / Account</p>
                    <p id="rtpBank" class="text-sm font-semibold text-slate-700">—</p>
                    <p id="rtpAccountName" class="text-xs text-slate-500 mt-0.5">—</p>
                </div>
            </div>
            <div class="flex items-start gap-3 p-4 rounded-xl border border-amber-100 bg-amber-50">
                <svg class="h-4 w-4 text-amber-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p id="rtpInstructionText" class="text-sm text-amber-800"></p>
            </div>
            <div>
                <button id="toggleHostingRawBtn" type="button" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-xs text-slate-500 hover:bg-slate-100 transition">Show hosting responses</button>
                <div id="hostingRawContainer" class="mt-3 hidden space-y-2">
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide">HostingMW raw response</p>
                    <pre id="hostingmwRaw" class="text-xs p-3 bg-slate-800 text-slate-100 rounded-xl overflow-x-auto" style="max-height:200px;">—</pre>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mt-2">User API-key flow raw response</p>
                    <pre id="userHostingRaw" class="text-xs p-3 bg-slate-800 text-slate-100 rounded-xl overflow-x-auto" style="max-height:200px;">—</pre>
                </div>
            </div>
            <div class="flex items-center gap-3 pt-1">
                <button id="rtpCheckStatusBtn" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-white text-sm font-semibold transition hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    Check Status Now
                </button>
                <span id="rtpStatusText" class="text-sm text-slate-500">Awaiting payment confirmation…</span>
            </div>
        </div>
    </div>

    <!-- PayChangu Connectors -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="flex-shrink-0 rounded-xl overflow-hidden border border-slate-200 bg-white flex items-center justify-center px-2 py-1">
                    <img src="assets/uploads/paychangulogo.jpg" alt="PayChangu" class="h-8 w-auto object-contain" style="max-width:120px;"/>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-800">Powered by PayChangu</h3>
                    <p class="text-xs text-slate-400">Available Mobile Money Operators</p>
                </div>
            </div>
            <button id="getConnectorsBtn" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-white text-sm font-semibold transition hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Fetch Operators
            </button>
        </div>
        <div class="p-6">
            <div id="connectorsContainer">
                <div id="connectorsStatus" class="text-sm text-slate-400">No data yet.</div>
                <ul id="connectorsList" class="mt-3 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2"></ul>
            </div>
        </div>
    </div>

    <!-- History -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
            <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            </div>
            <h3 class="text-base font-bold text-slate-800">Transaction History</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100">
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Type</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Amount</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Prev Balance</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">New Balance</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Description</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                        <?php
                            try {
                                $perPage = 5;
                                $page = isset($_GET['history_page']) ? max(1, (int)$_GET['history_page']) : 1;
                                $offset = ($page - 1) * $perPage;
                                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM balance_history WHERE user_id = ?");
                                $countStmt->execute([$_SESSION['user_id']]);
                                $totalRows = (int)$countStmt->fetchColumn();
                                $totalPages = (int)ceil($totalRows / $perPage);
                                $hist = $pdo->prepare("SELECT transaction_type, amount, previous_balance, new_balance, description, created_at FROM balance_history WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?");
                                $hist->bindValue(1, $_SESSION['user_id'], PDO::PARAM_INT);
                                $hist->bindValue(2, $perPage, PDO::PARAM_INT);
                                $hist->bindValue(3, $offset, PDO::PARAM_INT);
                                $hist->execute();
                                $rows = $hist->fetchAll(PDO::FETCH_ASSOC);
                                if (count($rows) === 0) {
                                    echo '<tr><td class="px-5 py-8 text-center text-slate-400 text-sm" colspan="6">No transaction history found.</td></tr>';
                                } else {
                                    foreach ($rows as $row) {
                                        $type = strtolower($row['transaction_type']);
                                        $isCredit = str_contains($type, 'top') || str_contains($type, 'credit') || str_contains($type, 'redeem');
                                        $typeClass = $isCredit ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600';
                                        echo '<tr class="hover:bg-slate-50 transition-colors">';
                                        echo '<td class="px-5 py-3.5"><span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ' . $typeClass . '">' . htmlspecialchars($row['transaction_type']) . '</span></td>';
                                        echo '<td class="px-5 py-3.5 font-semibold text-slate-700">' . number_format((float)$row['amount'], 2) . '</td>';
                                        echo '<td class="px-5 py-3.5 text-slate-500">' . number_format((float)$row['previous_balance'], 2) . '</td>';
                                        echo '<td class="px-5 py-3.5 font-semibold text-custom-primary">' . number_format((float)$row['new_balance'], 2) . '</td>';
                                        echo '<td class="px-5 py-3.5 text-slate-500 max-w-xs truncate">' . htmlspecialchars($row['description'] ?? '') . '</td>';
                                        echo '<td class="px-5 py-3.5 text-slate-400 text-xs whitespace-nowrap">' . date('M j Y, H:i', strtotime($row['created_at'])) . '</td>';
                                        echo '</tr>';
                                    }
                                }
                                // Pagination
                                $baseUrl = htmlspecialchars(basename($_SERVER['PHP_SELF']));
                                $prev = $page > 1 ? $page - 1 : 1;
                                $next = $page < $totalPages ? $page + 1 : $totalPages;
                                echo '<tr><td colspan="6" class="px-5 py-4 border-t border-slate-100">';
                                echo '<div class="flex items-center justify-between">';
                                echo '<span class="text-xs text-slate-400">Page ' . $page . ' of ' . max(1, $totalPages) . '</span>';
                                echo '<div class="flex items-center gap-1">';
                                echo '<a class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-600 hover:bg-slate-50 transition" href="' . $baseUrl . '?history_page=' . $prev . '">← Prev</a>';
                                for ($p = 1; $p <= $totalPages; $p++) {
                                    $cls = $p === $page ? 'font-bold text-white' : 'text-slate-600 hover:bg-slate-50';
                                    $style = $p === $page ? ' style="background:var(--primary-color);"' : '';
                                    echo '<a class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs transition ' . $cls . '"' . $style . ' href="' . $baseUrl . '?history_page=' . $p . '">' . $p . '</a>';
                                }
                                echo '<a class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-600 hover:bg-slate-50 transition" href="' . $baseUrl . '?history_page=' . $next . '">Next →</a>';
                                echo '</div></div></td></tr>';
                            } catch (Exception $e) {
                                echo '<tr><td class="px-5 py-4 text-slate-400 text-sm" colspan="6">Unable to load history.</td></tr>';
                            }
                        ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// Pricing
const RATE = <?php echo (float)DEFAULT_SMS_RATE; ?>;
function updatePurchaseEstimates(){
    const qty = parseInt(document.getElementById('purchaseQty').value || '0', 10) || 0;
    const amount = qty * RATE;
    const unitEl = document.getElementById('purchaseUnitPrice');
    const totalEl = document.getElementById('purchaseTotalCost');
    unitEl.textContent = RATE.toFixed(2);
    totalEl.textContent = amount > 0 ? amount.toFixed(2) : '—';
}
document.addEventListener('DOMContentLoaded', function(){
    updatePurchaseEstimates();
    const qtyEl = document.getElementById('purchaseQty');
    qtyEl && qtyEl.addEventListener('input', updatePurchaseEstimates);

    // Toggle payment fields + tab active state
    function toggleFields(){
        const method = document.querySelector('input[name="purchase_method"]:checked')?.value || 'mobile';
        document.getElementById('mobileFields').classList.toggle('hidden', method !== 'mobile');
        document.getElementById('bankFields').classList.toggle('hidden', method !== 'bank');
        document.querySelectorAll('.method-tab').forEach(tab => {
            const val = tab.querySelector('input[name="purchase_method"]')?.value;
            tab.classList.toggle('tab-active', val === method);
            tab.classList.toggle('text-slate-500', val !== method);
        });
    }
    document.querySelectorAll('input[name="purchase_method"]').forEach(el => el.addEventListener('change', toggleFields));
    toggleFields();

    // Reveal API key via password
    const revealBtn = document.getElementById('revealApiKeyBtnPage');
    revealBtn && revealBtn.addEventListener('click', async function(){
        const pwd = prompt('Enter your password to reveal API key');
        if (!pwd) return;
        try {
            const r = await fetch('api/get_api_key.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ password: pwd }) });
            const data = await r.json();
            if (data.success) {
                alert('API Key: ' + data.api_key);
            } else {
                alert(data.message || 'Verification failed');
            }
        } catch (e) { alert('Network error'); }
    });

    // Save API settings
    const saveBtn = document.getElementById('saveApiSettingsBtn');
    saveBtn && saveBtn.addEventListener('click', async function(){
        const senderId = document.getElementById('senderIdInput').value.trim();
        const apiKey = document.getElementById('apiKeyInput').value.trim();
        const pwd = document.getElementById('confirmPasswordSettings').value;
        if (!pwd) { alert('Please enter your password to confirm changes.'); return; }
        try {
            const r = await fetch('api/update_api_settings.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sender_id: senderId, api_key: apiKey, password: pwd })
            });
            const data = await r.json();
            if (data.success) {
                alert('Settings updated successfully');
                location.reload();
            } else {
                alert(data.message || 'Update failed');
            }
        } catch (e) { alert('Network error'); }
    });

    // Initiate purchase (PayChangu RTP for mobile)
    const purchaseBtn = document.getElementById('initiatePurchaseBtn');
    purchaseBtn && purchaseBtn.addEventListener('click', async function(){
        const qty = parseInt(document.getElementById('purchaseQty').value || '0', 10) || 0;
        if (!qty || qty <= 0) { alert('Please enter a valid SMS quantity.'); return; }
        const amount = qty * RATE;
        // show loader and hide connectors while initiating
        const purchaseLoader = document.getElementById('purchaseLoader');
        if (purchaseLoader) purchaseLoader.classList.remove('hidden');
        purchaseBtn.disabled = true;
        // show global spinner overlay
        const globalSpinner = document.getElementById('globalSpinner');
        if (globalSpinner) { globalSpinner.classList.remove('hidden'); globalSpinner.setAttribute('aria-hidden','false'); }
        purchaseBtn.setAttribute('aria-busy','true');
        // hide environment select container (closest div) and connectors container
        // no environment selector for PayChangu; keep connectors hidden
        const connectorsContainer = document.getElementById('connectorsContainer');
        connectorsContainer && connectorsContainer.classList.add('hidden');
        const method = document.querySelector('input[name="purchase_method"]:checked')?.value || 'mobile';
        const mobile = document.getElementById('mobileNumber').value.trim();
        const bankRef = document.getElementById('bankReference').value.trim();
        const referenceNumber = (document.getElementById('purchaseRef').value || '').trim();
        const transactionDescription = (document.getElementById('purchaseDesc').value || '').trim();
        const meta = { mobile_number: mobile || null, bank_reference: bankRef || null };
            const env = 'live';
        const connectorEl = document.getElementById('selectedConnector');
        const operatorRef = connectorEl && connectorEl.value ? connectorEl.value : '';
        try {
            // Build request body depending on selected method
            let requestBody;
            if (method === 'bank') {
                requestBody = {
                    payment_method: 'mobile_bank_transfer',
                    currency: 'MWK',
                    amount: amount,
                    reference_id: referenceNumber || null,
                    metadata: { bank_reference: bankRef || null }
                };
            } else {
                requestBody = { mobile_money_operator_ref_id: operatorRef, amount: amount, sms_quantity: qty, currency: 'MWK', phone: mobile || null, reference_id: referenceNumber || null, metadata: meta };
            }

            const r = await fetch('api/paychangu_initiate_payment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(requestBody)
            });
            const data = await r.json();
            if (data.success) {
                // Show RTP/details with customer instruction
                const card = document.getElementById('rtpDetailsCard');
                card.classList.remove('hidden');
                // Extract provider reference/charge id and handle bank-specific response
                const providerRef = (data.reference) || (data.data && (data.data.charge_id || data.data.ref_id || data.data.ref)) || '';
                if (method === 'bank' && data.data && data.data.payment_account_details) {
                    const acct = data.data.payment_account_details;
                    const txn = data.data.transaction || {};
                    const chargeId = txn.charge_id || txn.ref_id || txn.ref || providerRef;
                    document.getElementById('rtpTAN').textContent = acct.account_number || chargeId || '—';
                    document.getElementById('rtpExpiry').textContent = acct.account_expiration_timestamp ? new Date(acct.account_expiration_timestamp * 1000).toLocaleString() : '';
                    document.getElementById('rtpReference').textContent = chargeId || '—';
                    let instruction = 'Bank transfer details: ';
                    instruction += (acct.bank_name ? acct.bank_name + ' — ' : '');
                    instruction += (acct.account_number ? 'Account: ' + acct.account_number + ' — ' : '');
                    instruction += (acct.account_name ? 'Name: ' + acct.account_name + '. ' : '');
                    instruction += 'Use reference: ' + (chargeId || referenceNumber || '') + '.';
                    document.getElementById('rtpInstructionText').textContent = instruction;
                    card.dataset.reference = chargeId || providerRef || '';
                    card.dataset.trace_id = (data.data.transaction && data.data.transaction.trace_id) ? data.data.transaction.trace_id : '';
                    document.getElementById('rtpBank').textContent = acct.bank_name || '—';
                    document.getElementById('rtpAccountName').textContent = acct.account_name || '—';
                } else {
                    document.getElementById('rtpTAN').textContent = providerRef || '—';
                    document.getElementById('rtpExpiry').textContent = '';
                    document.getElementById('rtpReference').textContent = providerRef || '—';
                    const instruction = providerRef ? `Please complete the mobile money flow` : `Follow the instructions from your mobile money provider to complete payment.`;
                    document.getElementById('rtpInstructionText').textContent = instruction;
                    card.dataset.reference = providerRef || '';
                    card.dataset.trace_id = '';
                    document.getElementById('rtpBank').textContent = '—';
                    document.getElementById('rtpAccountName').textContent = '—';
                }
                // Persist details for manual status check
                card.dataset.environment = env;
                card.dataset.qty = String(qty);
                card.dataset.amount = String(amount);
                // hide loader and keep UI in instruction state
                const purchaseLoader = document.getElementById('purchaseLoader'); if (purchaseLoader) purchaseLoader.classList.add('hidden');
                if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
                purchaseBtn.disabled = false;
                purchaseBtn.removeAttribute('aria-busy');
            } else {
                // show loader hidden and re-enable UI so user can retry
                const purchaseLoader = document.getElementById('purchaseLoader'); if (purchaseLoader) purchaseLoader.classList.add('hidden');
                purchaseBtn.disabled = false;
                if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
                const connectorsContainer = document.getElementById('connectorsContainer'); connectorsContainer && connectorsContainer.classList.remove('hidden');
                alert(data.message || 'Payment initiation failed');
            }
        } catch (e) {
            // hide loader and global spinner and re-enable
            const purchaseLoader = document.getElementById('purchaseLoader'); if (purchaseLoader) purchaseLoader.classList.add('hidden');
            if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
            purchaseBtn.disabled = false; purchaseBtn.removeAttribute('aria-busy');
            const connectorsContainer = document.getElementById('connectorsContainer'); connectorsContainer && connectorsContainer.classList.remove('hidden');
            alert('Network error');
        }
    });

    // Copy TAN
    const copyBtn = document.getElementById('copyTANBtn');
    copyBtn && copyBtn.addEventListener('click', async function(){
        const tan = document.getElementById('rtpTAN').textContent;
        try { await navigator.clipboard.writeText(tan); alert('Reference Number copied'); }
        catch (e) { alert('Copy failed'); }
    });

    // No token button for PayChangu

    // No manual credential fields; env changes affect which base URL is used server-side.
    // Manual Check Status for RTP (reads dataset from card)
    const rtpCheckBtn = document.getElementById('rtpCheckStatusBtn');
    rtpCheckBtn && rtpCheckBtn.addEventListener('click', async function(){
        const card = document.getElementById('rtpDetailsCard');
        const ref = card.dataset.reference || '';
        const env = card.dataset.environment || 'live';
        const qty = parseInt(card.dataset.qty || '0', 10) || 0;
        const amount = parseFloat(card.dataset.amount || '0') || 0;
        const accessToken = card.dataset.access_token || '';
        const statusText = document.getElementById('rtpStatusText');
        if (!ref) { statusText.textContent = 'No reference found yet.'; return; }
        statusText.textContent = 'Checking payment status…';
        try {
            const payload = { reference: ref, sms_quantity: qty, amount: amount };
            const trace = card.dataset.trace_id || '';
            if (trace) payload.trace_id = trace;
            const r = await fetch('api/paychangu_check_transaction.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
            const data = await r.json();
            if (data.success) {
                statusText.textContent = 'Payment confirmed. Updating balance…';
                if (data.receipt) window.open(data.receipt, '_blank');

                // Inspect hosting results (server may include hostingmw and/or user_hosting)
                function hostingCredited(hostRes){
                    if (!hostRes) return false;
                    const c = hostRes.credit;
                    if (!c) return false;
                    // If server provided a normalized success flag
                    if (typeof c === 'object' && c.success === true) return true;
                    // If server returned raw provider response, look for common success markers
                    const raw = (typeof c === 'object') ? (c.raw || c) : null;
                    if (raw && typeof raw === 'object') {
                        const st = (raw.status || raw.state || raw.success || raw.message) || '';
                        const s = String(st).toLowerCase();
                        if (s === 'success' || s === 'ok' || s === 'completed' || s === 'paid' || s === 'true') return true;
                    }
                    return false;
                }

                const credited = hostingCredited(data.user_hosting) || hostingCredited(data.hostingmw);
                if (credited) {
                    statusText.textContent = 'Top-up credited by hosting provider. Reloading…';
                    // populate raw hosting UI (if present) before reload
                    const hostingEl = document.getElementById('hostingmwRaw');
                    const userHostingEl = document.getElementById('userHostingRaw');
                    if (hostingEl) hostingEl.textContent = JSON.stringify(data.hostingmw || data.hosting || null, null, 2);
                    if (userHostingEl) userHostingEl.textContent = JSON.stringify(data.user_hosting || null, null, 2);
                    const container = document.getElementById('hostingRawContainer'); if (container) container.classList.remove('hidden');
                    setTimeout(() => location.reload(), 1200);
                } else {
                    // Still reload to reflect local balance update performed server-side
                    const hostingEl = document.getElementById('hostingmwRaw');
                    const userHostingEl = document.getElementById('userHostingRaw');
                    if (hostingEl) hostingEl.textContent = JSON.stringify(data.hostingmw || data.hosting || null, null, 2);
                    if (userHostingEl) userHostingEl.textContent = JSON.stringify(data.user_hosting || null, null, 2);
                    const container = document.getElementById('hostingRawContainer'); if (container) container.classList.remove('hidden');
                    setTimeout(() => location.reload(), 1200);
                }
            }
            else { statusText.textContent = 'Still awaiting payment confirmation…'; }
        } catch (e) { statusText.textContent = 'Status check failed'; }
    });

    // Fetch connectors
    const getConnectorsBtn = document.getElementById('getConnectorsBtn');
    getConnectorsBtn && getConnectorsBtn.addEventListener('click', async function(){
        const statusEl = document.getElementById('connectorsStatus');
        const listEl = document.getElementById('connectorsList');
        statusEl.textContent = 'Loading...';
        listEl.innerHTML = '';
        try {
            const r = await fetch('api/paychangu_get_mobile_money.php');
            const data = await r.json();
            if (data.success && Array.isArray(data.operators)) {
                statusEl.classList.add('hidden');
                data.operators.forEach(c => {
                    const li = document.createElement('li');
                    const name = c.name || c.displayName || 'Unnamed';
                    li.className = 'flex items-center gap-2.5 px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 hover:bg-blue-50 hover:border-blue-200 transition-colors';
                    li.innerHTML = '<span class="inline-block w-2 h-2 rounded-full bg-emerald-400 flex-shrink-0"></span><span class="text-sm font-medium text-slate-700">' + name.replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</span>';
                    listEl.appendChild(li);
                });
                // Map operators to UI wallet/bank options
                try { applyConnectorsToUI(data.operators); } catch (e) { /* ignore mapping errors */ }
            } else {
                statusEl.textContent = 'Failed: ' + (data.message || 'Unknown error');
            }
        } catch (e) {
            statusEl.textContent = 'Network error';
        }
    });

    // Wallet & Bank UI handlers: show/hide instructions and toggle active states
    function hideAllWalletInstr(){
        document.querySelectorAll('#walletInstructions .instr-panel').forEach(el => el.classList.add('hidden'));
    }
    function hideAllBankInstr(){
        document.querySelectorAll('#bankInstructionPanels .bank-instr').forEach(el => el.classList.add('hidden'));
    }

    // Helper to activate a wallet element with visual and accessibility state
    function activateWalletElement(el){
        if (!el) return;
        document.querySelectorAll('.wallet-option').forEach(w=>{
            w.classList.toggle('active', w === el);
            w.setAttribute('aria-pressed', w === el ? 'true' : 'false');
            const prevBadge = w.querySelector('.selected-badge'); if (prevBadge) prevBadge.remove();
        });
        el.classList.add('active');
        el.setAttribute('aria-pressed','true');
        // add check badge
        const badge = document.createElement('span'); badge.className = 'selected-badge absolute -top-2 -right-2 bg-green-600 text-white rounded-full w-6 h-6 flex items-center justify-center'; badge.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M16.704 5.04a.75.75 0 010 1.06l-7.25 7.5a.75.75 0 01-1.06 0l-3.25-3.25a.75.75 0 011.06-1.06L9 11.439l6.974-7.212a.75.75 0 011.06 0z" clip-rule="evenodd"/></svg>';
        el.appendChild(badge);
        const r = el.querySelector('input[name="mobile_wallet"]'); if (r) r.checked = true;
        const selectedEl = document.getElementById('selectedConnector'); if (selectedEl) selectedEl.value = el.dataset.connector || '';
    }

    // Wire up show-instr buttons to show instructions and activate the wallet
    document.querySelectorAll('.show-instr-btn').forEach(btn => {
        btn.addEventListener('click', function(e){
            const label = e.target.closest('.wallet-option');
            const wallet = label ? label.dataset.wallet : null;
            if (!wallet) return;
            hideAllWalletInstr();
            const panel = document.querySelector('#walletInstructions .instr-panel[data-wallet="'+wallet+'"]');
            if (panel) panel.classList.toggle('hidden');
            // activate the corresponding wallet element
            const targetLabel = document.querySelector('.wallet-option[data-wallet="'+wallet+'"]');
            if (targetLabel) activateWalletElement(targetLabel);
        });
    });

    // Enhance wallet options for keyboard and accessibility and wire activation
    document.querySelectorAll('.wallet-option').forEach(lbl => {
        lbl.classList.add('relative');
        lbl.setAttribute('role','button');
        lbl.setAttribute('tabindex','0');
        lbl.setAttribute('aria-pressed', lbl.classList.contains('active') ? 'true' : 'false');
        lbl.addEventListener('click', function(){ activateWalletElement(lbl); });
        lbl.addEventListener('keydown', function(ev){ if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); activateWalletElement(lbl); } });
    });

    document.querySelectorAll('.show-bank-instr').forEach(btn => {
        btn.addEventListener('click', function(e){
            const card = e.target.closest('.bank-card');
            const bank = card ? card.dataset.bank : null;
            if (!bank) return;
            hideAllBankInstr();
            const panel = document.querySelector('#bankInstructionPanels .bank-instr[data-bank="'+bank+'"]');
            if (panel) panel.classList.toggle('hidden');
            // set selected connector id
            const selectedEl = document.getElementById('selectedConnector');
            if (selectedEl && card) selectedEl.value = card.dataset.connector || '';
            // mark card active
            document.querySelectorAll('.bank-card').forEach(c => c.classList.toggle('active', c === card));
        });
    });

    // Apply connector IDs from fetched connectors to UI elements
    function applyConnectorsToUI(connectors){
        if (!Array.isArray(connectors)) return;
        const normalized = connectors.map(c => ({
            raw: c,
            id: (c.ref_id || c.id || c.connectorId || c.connector_id || c.code || c.connectorCode || '').toString(),
            name: (c.name || c.displayName || c.connectorName || '').toString().toLowerCase(),
            code: (c.short_code || c.code || c.connectorCode || '').toString().toLowerCase()
        }));

        const matchers = {
            airtel: ['airtel','airtel money','airtelmoney','airtel_money','airtel-money','airtel_money'],
            tnm: ['tnm','m-pamba','mpamba','tnm mpamba','m pamba'],
            nb: ['nb','national bank','221300'],
            nbs: ['nbs','nbs bank','221400'],
            fdh: ['fdh','fdh bank','221500']
        };

        let mapped = [];
        Object.keys(matchers).forEach(key => {
            const terms = matchers[key];
            for (const c of normalized){
                const hay = (c.name + ' ' + c.code + ' ' + c.id).toLowerCase();
                if (terms.some(t => hay.includes(t))) {
                    const walletEl = document.querySelector('[data-wallet="'+key+'"]');
                    const bankEl = document.querySelector('[data-bank="'+key+'"]');
                    if (walletEl) walletEl.dataset.connector = c.id;
                    if (bankEl) bankEl.dataset.connector = c.id;
                    if (walletEl) walletEl.classList.add('mapped');
                    if (bankEl) bankEl.classList.add('mapped');
                    mapped.push({ key: key, id: c.id });
                    break;
                }
            }
        });

        // If a UI option is already active, ensure hidden selectedConnector is set
        const activeWallet = document.querySelector('.wallet-option.active');
        const activeBank = document.querySelector('.bank-card.active');
        const selectedEl = document.getElementById('selectedConnector');
        if (selectedEl) {
            if (activeWallet && activeWallet.dataset.connector) selectedEl.value = activeWallet.dataset.connector;
            else if (activeBank && activeBank.dataset.connector) selectedEl.value = activeBank.dataset.connector;
        }

        // Update connectorsStatus with mapping result if element exists
        const statusEl = document.getElementById('connectorsStatus');
        if (statusEl) {
            statusEl.classList.add('hidden');
        }
    }

    // Auto-fetch connectors once on load so UI maps connectors automatically
    const autoFetchBtn = document.getElementById('getConnectorsBtn');
    if (autoFetchBtn) autoFetchBtn.click();

    // Toggle hosting raw response visibility
    const toggleHostingBtn = document.getElementById('toggleHostingRawBtn');
    if (toggleHostingBtn) {
        toggleHostingBtn.addEventListener('click', function(){
            const container = document.getElementById('hostingRawContainer');
            if (!container) return;
            const hidden = container.classList.contains('hidden');
            container.classList.toggle('hidden', !hidden);
            toggleHostingBtn.textContent = hidden ? 'Hide hosting responses' : 'Show hosting responses';
        });
    }

    // bank-card click selection with active state + accessibility
    function activateBankElement(card){
        if (!card) return;
        document.querySelectorAll('.bank-card').forEach(c=>{
            c.classList.toggle('active', c === card);
            c.setAttribute('aria-pressed', c === card ? 'true' : 'false');
            const prev = c.querySelector('.selected-badge'); if (prev) prev.remove();
        });
        card.classList.add('active'); card.setAttribute('aria-pressed','true');
        const badge = document.createElement('span'); badge.className = 'selected-badge absolute -top-2 -right-2 bg-green-600 text-white rounded-full w-6 h-6 flex items-center justify-center'; badge.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M16.704 5.04a.75.75 0 010 1.06l-7.25 7.5a.75.75 0 01-1.06 0l-3.25-3.25a.75.75 0 011.06-1.06L9 11.439l6.974-7.212a.75.75 0 011.06 0z" clip-rule="evenodd"/></svg>';
        card.appendChild(badge);
        const selectedEl = document.getElementById('selectedConnector'); if (selectedEl) selectedEl.value = card.dataset.connector || '';
    }
    document.querySelectorAll('.bank-card').forEach(card => {
        card.classList.add('relative'); card.setAttribute('role','button'); card.setAttribute('tabindex','0'); card.setAttribute('aria-pressed', card.classList.contains('active') ? 'true' : 'false');
        card.addEventListener('click', function(){ activateBankElement(card); });
        card.addEventListener('keydown', function(ev){ if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); activateBankElement(card); } });
    });
});
</script>

<?php include 'templates/footer.php'; ?>
