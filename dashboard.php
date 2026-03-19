<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'config/constants.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Get the current user's balance and info
$stmt = $pdo->prepare("SELECT sms_balance, `api-key`, sender_id FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$balance = $user['sms_balance'];
$api_key = $user['api-key'];
$sender_id = $user['sender_id'];

// If the user doesn't have an API key and sender ID, they might be prompted to set them in the profile.

// Get the SMS logs for the user
$stmt = $pdo->prepare("SELECT * FROM sms_logs WHERE user_id = ? ORDER BY sent_at DESC LIMIT 10");
$stmt->execute([$_SESSION['user_id']]);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary stats (last 30 days)
$stmt = $pdo->prepare(
        "SELECT 
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_count,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                COUNT(*) AS total_count,
                SUM(cost) AS total_cost
         FROM sms_logs
         WHERE user_id = ?
             AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
);
$stmt->execute([$_SESSION['user_id']]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$stmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT recipient) AS unique_recipients
         FROM sms_logs
         WHERE user_id = ?
             AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
);
$stmt->execute([$_SESSION['user_id']]);
$unique = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
?>

<?php include 'templates/header.php'; ?>

<div class="space-y-8 pb-10">
    <!-- Page header -->
    <div class="relative overflow-hidden rounded-2xl p-6 md:p-8" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 50%, white 1px, transparent 1px), radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 40px 40px;"></div>
        <div class="relative flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-white/70 text-sm font-medium uppercase tracking-widest mb-1"><?php echo date('l, F j Y'); ?></p>
                <h2 class="text-2xl md:text-3xl font-extrabold text-white">Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?></h2>
                <p class="text-white/70 mt-1">Here's a quick look at your SMS activity</p>
            </div>
            <div class="flex gap-2 shrink-0">
                <a href="report.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white/10 border border-white/20 text-white text-sm font-semibold hover:bg-white/20 transition backdrop-blur-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Reports
                </a>
                <a href="analytics.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white text-sm font-bold hover:bg-white/90 transition shadow-lg" style="color: var(--primary-color);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                    Analytics
                </a>
            </div>
        </div>
    </div>

    <div class="space-y-8">
        <div>
                <h2 class="text-xs font-bold text-slate-400 tracking-widest uppercase mb-4">30-Day Quick Stats</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Sent -->
                        <div class="group relative overflow-hidden p-5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                            <div class="absolute top-0 left-0 right-0 h-0.5 rounded-t-2xl" style="background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));"></div>
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Sent</p>
                                    <p class="text-3xl font-extrabold mt-1 text-custom-primary"><?php echo number_format((int)($stats['sent_count'] ?? 0)); ?></p>
                                    <p class="text-xs text-slate-400 mt-1">messages delivered</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-blue-50 text-blue-600 shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M2.003 5.884 11.3 10.6c.46.23 1.003.23 1.463 0l9.296-4.716A2 2 0 0 0 20.58 3H3.42a2 2 0 0 0-1.417 2.884Z"/><path d="M22 8.118l-9.3 4.716a3 3 0 0 1-2.7 0L.7 8.118A2.002 2.002 0 0 0 0 9.882V17a2 2 0 0 0 2 2h20a2 2 0 0 0 2-2V9.882a2.002 2.002 0 0 0-.7-1.764Z"/></svg>
                                </div>
                            </div>
                        </div>
                        <!-- Failed -->
                        <div class="group relative overflow-hidden p-5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                            <div class="absolute top-0 left-0 right-0 h-0.5 rounded-t-2xl bg-gradient-to-r from-red-400 to-rose-500"></div>
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Failed</p>
                                    <p class="text-3xl font-extrabold mt-1 text-red-600"><?php echo number_format((int)($stats['failed_count'] ?? 0)); ?></p>
                                    <p class="text-xs text-slate-400 mt-1">delivery errors</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-red-50 text-red-500 shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 1 0 10 10A10.011 10.011 0 0 0 12 2Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>
                                </div>
                            </div>
                        </div>
                        <!-- Unique Recipients -->
                        <div class="group relative overflow-hidden p-5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                            <div class="absolute top-0 left-0 right-0 h-0.5 rounded-t-2xl bg-gradient-to-r from-emerald-400 to-teal-500"></div>
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Recipients</p>
                                    <p class="text-3xl font-extrabold mt-1 text-emerald-600"><?php echo number_format((int)($unique['unique_recipients'] ?? 0)); ?></p>
                                    <p class="text-xs text-slate-400 mt-1">unique contacts</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600 shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm0 2c-4.337 0-8 2.21-8 4.933V21h16v-2.067C20 16.21 16.337 14 12 14Z"/></svg>
                                </div>
                            </div>
                        </div>
                        <!-- Total Cost -->
                        <div class="group relative overflow-hidden p-5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                            <div class="absolute top-0 left-0 right-0 h-0.5 rounded-t-2xl bg-gradient-to-r from-violet-400 to-indigo-500"></div>
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Total Cost</p>
                                    <p class="text-3xl font-extrabold mt-1 text-custom-primary"><?php echo number_format((float)($stats['total_cost'] ?? 0), 2); ?></p>
                                    <p class="text-xs text-slate-400 mt-1">MWK spend</p>
                                </div>
                                <div class="p-2.5 rounded-xl bg-violet-50 text-violet-600 shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 1a11 11 0 1 0 11 11A11.013 11.013 0 0 0 12 1Zm1 17h-2v-2H8v-2h3v-2H9a3 3 0 0 1 0-6h1V4h2v2h3v2h-3v2h2a3 3 0 0 1 0 6h-1Z"/></svg>
                                </div>
                            </div>
                        </div>
                </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-12 md:items-start gap-6">
            <!-- Send SMS Card -->
            <div class="md:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-6 pt-6 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                            <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        </div>
                        <h3 class="text-base font-bold text-slate-800">Send SMS</h3>
                    </div>
                    <!-- Mode tabs -->
                    <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl">
                        <button type="button" id="tabSingle" onclick="switchSmsTab('single')" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition tab-active" style="">Single</button>
                        <button type="button" id="tabCampaign" onclick="switchSmsTab('campaign')" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition text-slate-500">Bulk SMS Campaign</button>
                    </div>
                </div>
                <!-- Single SMS Panel -->
                <div id="singleSmsPanel">
                <form id="sendSmsForm" class="p-6 space-y-5">
                    <div>
                        <label for="recipient" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Recipient Phone Number(s)</label>
                        <textarea id="recipient" name="recipient" rows="2" required
                            class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition"
                            style="--tw-ring-color: var(--primary-color);"
                            placeholder="e.g. 265997011620, 0992026866"></textarea>
                        <p class="text-xs text-slate-400 mt-1.5">Separate multiple numbers with commas</p>
                    </div>
                    <div>
                        <label for="senderId" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Sender ID</label>
                        <input list="senderOptions" id="senderId" name="sender_id"
                            class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="Enter or select sender ID"
                            value="<?php echo htmlspecialchars($sender_id); ?>">
                        <datalist id="senderOptions">
                            <?php if (!empty($sender_id)): ?>
                                <option value="<?php echo htmlspecialchars($sender_id); ?>"></option>
                            <?php endif; ?>
                        </datalist>
                        <p class="text-xs text-slate-400 mt-1.5">Choose or type the Sender ID to use for this message.</p>
                    </div>
                    <div>
                        <label for="message" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Message</label>
                        <textarea id="message" name="message" rows="4" required
                            class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="Type your message here..."></textarea>
                        <div class="mt-2.5 flex flex-wrap items-center gap-2">
                            <span id="charCount" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">0 / <?php echo MAX_SMS_LENGTH; ?> chars</span>
                            <span id="unitCount" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">Units: 0</span>
                            <span id="costEstimate" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">Est. Cost: 0</span>
                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500">
                                <input type="checkbox" id="unicode" name="unicode" class="form-checkbox rounded">
                                <span>Unicode</span>
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="group inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all duration-200 hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); box-shadow: 0 4px 14px -2px color-mix(in srgb, var(--primary-color) 40%, transparent);">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        Send SMS
                    </button>
                </form>
                </div><!-- /singleSmsPanel -->

                <!-- CSV Campaign Panel -->
                <div id="campaignPanel" class="hidden p-6 space-y-5">
                    <!-- Step 1: Upload CSV -->
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Upload Contacts CSV</label>
                        <label id="csvDropZone" for="csvFileInput" class="flex flex-col items-center justify-center gap-2 w-full border-2 border-dashed border-slate-300 rounded-xl p-6 cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition">
                            <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span id="csvDropLabel" class="text-sm text-slate-500">Click to select a CSV file, or drag &amp; drop here</span>
                            <span class="text-xs text-slate-400">One phone number per row in the first column. Max <?php echo number_format((int)MAX_RECIPIENTS); ?> numbers.</span>
                            <input type="file" id="csvFileInput" accept=".csv,text/csv,text/plain" class="hidden">
                        </label>
                        <!-- Preview -->
                        <div id="csvPreviewBox" class="hidden mt-3 p-3 rounded-xl border border-emerald-200 bg-emerald-50">
                            <p class="text-xs font-bold text-emerald-700 mb-1" id="csvCountText">0 numbers loaded</p>
                            <p class="text-xs text-emerald-600" id="csvPreviewNumbers"></p>
                        </div>
                        <div id="csvErrorBox" class="hidden mt-3 p-3 rounded-xl border border-red-200 bg-red-50">
                            <p class="text-xs text-red-700" id="csvErrorText"></p>
                        </div>
                    </div>

                    <!-- Sender ID -->
                    <div>
                        <label for="campaignSenderId" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Sender ID</label>
                        <input type="text" id="campaignSenderId" name="sender_id"
                            class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="Enter sender ID"
                            value="<?php echo htmlspecialchars($sender_id); ?>">
                    </div>

                    <!-- Message -->
                    <div>
                        <label for="campaignMessage" class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1.5">Campaign Message</label>
                        <textarea id="campaignMessage" rows="4" required
                            class="w-full px-4 py-3 border border-slate-200 rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="Type your campaign message here..."></textarea>
                        <div class="mt-2.5 flex flex-wrap items-center gap-2">
                            <span id="campaignCharCount" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">0 / <?php echo MAX_SMS_LENGTH; ?> chars</span>
                            <span id="campaignUnitCount" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">Units/msg: 0</span>
                            <span id="campaignTotalUnits" class="text-xs text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full">Total units: 0</span>
                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500">
                                <input type="checkbox" id="campaignUnicode" class="form-checkbox rounded">
                                <span>Unicode</span>
                            </label>
                        </div>
                    </div>

                    <!-- Cost summary -->
                    <div id="campaignCostSummary" class="hidden p-4 rounded-xl border border-blue-100 bg-blue-50">
                        <p class="text-xs font-bold text-blue-700 mb-1">Campaign Cost Estimate</p>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-2">
                            <div><p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">Recipients</p><p id="costRecipients" class="text-sm font-bold text-blue-800">—</p></div>
                            <div><p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">Units/msg</p><p id="costUnitsPerMsg" class="text-sm font-bold text-blue-800">—</p></div>
                            <div><p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">Total Units</p><p id="costTotalUnits" class="text-sm font-bold text-blue-800">—</p></div>
                            <div><p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">Est. Cost (MWK)</p><p id="costMwk" class="text-sm font-bold text-blue-800">—</p></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 flex-wrap">
                        <button type="button" id="sendCampaignBtn"
                            class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white text-sm font-bold shadow-lg transition-all hover:-translate-y-0.5 disabled:opacity-60 disabled:cursor-not-allowed"
                            style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            Send Campaign
                        </button>
                        <span id="campaignStatusText" class="text-sm text-slate-500"></span>
                    </div>

                    <!-- Result banner -->
                    <div id="campaignResultBanner" class="hidden p-4 rounded-xl border">
                        <p id="campaignResultText" class="text-sm font-semibold"></p>
                    </div>
                </div><!-- /campaignPanel -->
            </div>

            <!-- Balance Card -->
            <div class="md:col-span-4 self-start rounded-2xl overflow-hidden shadow-lg" style="background: linear-gradient(145deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                <div class="p-6">
                    <div class="flex items-center justify-between mb-4">
                        <p class="text-white/70 text-xs font-bold uppercase tracking-widest">Account Balance</p>
                        <div class="h-8 w-8 rounded-full bg-white/10 flex items-center justify-center">
                            <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                        </div>
                    </div>
                    <div class="mb-1">
                        <p id="smsBalanceValue" class="text-5xl font-extrabold text-white tracking-tight"><?php echo number_format((float)$balance, 0); ?></p>
                    </div>
                    <p class="text-white/60 text-sm mb-6">SMS credits remaining</p>
                    <div class="h-px bg-white/20 mb-5"></div>
                    <a href="payments.php" id="topUpBtn" class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-white text-sm font-bold hover:bg-white/90 transition shadow-lg" style="color: var(--primary-color);">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Request Top-Up
                    </a>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                        <svg class="h-4 w-4 text-white" fill="currentColor" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">Recent SMS Logs</h3>
                </div>
                <a href="report.php" class="text-xs font-semibold text-custom-primary hover:underline">View all →</a>
            </div>
            <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100">
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Recipient</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Message</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Status</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($logs as $log): ?>
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-5 py-3.5 font-mono text-xs text-slate-600 break-all"><?php echo htmlspecialchars($log['recipient']); ?></td>
                        <td class="px-5 py-3.5 max-w-xs truncate text-slate-700" title="<?php echo htmlspecialchars($log['message']); ?>"><?php echo htmlspecialchars($log['message']); ?></td>
                        <td class="px-5 py-3.5">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold <?php echo $log['status']==='sent' ? 'bg-emerald-50 text-emerald-700' : ($log['status']==='failed' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700'); ?>">
                                <span class="h-1.5 w-1.5 rounded-full <?php echo $log['status']==='sent' ? 'bg-emerald-500' : ($log['status']==='failed' ? 'bg-red-500' : 'bg-amber-500'); ?>"></span>
                                <?php echo htmlspecialchars(ucfirst($log['status'])); ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-slate-500 text-xs whitespace-nowrap"><?php echo htmlspecialchars(date('M j Y, H:i', strtotime($log['sent_at']))); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
                <h3 class="text-base font-bold text-slate-800">System Metrics</h3>
            </div>
            <div class="p-6 space-y-5">
                <div id="gatewayBalanceSection" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex items-center gap-4 p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <div class="p-2.5 rounded-lg bg-blue-50 text-blue-600 shrink-0"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg></div>
                        <div><p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide">Gateway Balance</p><p id="gatewayBalanceValue" class="text-xl font-extrabold text-custom-primary">Loading…</p><p class="text-xs text-slate-400">From provider</p></div>
                    </div>
                    <div class="flex items-center gap-4 p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <div class="p-2.5 rounded-lg bg-indigo-50 text-indigo-600 shrink-0"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2"/></svg></div>
                        <div><p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide">Local Balance</p><p id="localBalanceValue" class="text-xl font-extrabold text-custom-primary">Loading…</p><p class="text-xs text-slate-400">Internal counter</p></div>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Total Messages</p>
                        <p id="metricsTotal" class="text-2xl font-extrabold text-slate-800">—</p>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Sent</p>
                        <p id="metricsSent" class="text-2xl font-extrabold text-emerald-600">—</p>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Failed</p>
                        <p id="metricsFailed" class="text-2xl font-extrabold text-red-600">—</p>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Today Sent</p>
                        <p id="metricsTodaySent" class="text-xl font-bold text-slate-700">—</p>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Today Failed</p>
                        <p id="metricsTodayFailed" class="text-xl font-bold text-slate-700">—</p>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-100 bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Delivery Rate (30d)</p>
                        <p id="metricsDelivery30" class="text-xl font-bold text-custom-primary">—%</p>
                    </div>
                </div>
            </div>
        </div>
        <!-- Voucher Management -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                        <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800">My Vouchers</h3>
                </div>
                <!-- Voucher generation is currently disabled for users. Admins can generate vouchers from the dashboard. -->
                <!--<button id="generateVoucherBtn" type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-white text-sm font-bold shadow-lg transition hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">Generate Voucher</button>-->
            </div>
            <div id="voucherList" class="overflow-x-auto p-2">
                <p class="text-slate-400 text-sm p-4">Loading vouchers…</p>
            </div>
        </div>
        <script>
        (function(){
            function loadVouchers(){
                fetch('api/list_vouchers.php')
                .then(r => r.json())
                .then(data => {
                    const container = document.getElementById('voucherList');
                    if (!container) return;
                    if (!data.success || !data.vouchers || data.vouchers.length === 0) {
                        container.innerHTML = '<p class="text-slate-400 text-sm p-4">No vouchers yet.</p>';
                        return;
                    }
                    let html = '<table class="min-w-full text-sm"><thead><tr class="bg-slate-50 border-b border-slate-100">';
                    html += '<th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Voucher Code</th>';
                    html += '<th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Amount (MWK)</th>';
                    html += '<th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Status</th>';
                    html += '<th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Created</th>';
                    html += '<th class="px-5 py-3 text-left text-[11px] font-bold text-slate-400 uppercase tracking-wider">Action</th>';
                    html += '</tr></thead><tbody class="divide-y divide-slate-100">';
                    data.vouchers.forEach(v => {
                        const statusClass = v.status === 'redeemed'
                            ? 'bg-emerald-50 text-emerald-700'
                            : v.status === 'expired'
                            ? 'bg-red-50 text-red-700'
                            : 'bg-amber-50 text-amber-700';
                        const dot = v.status === 'redeemed' ? 'bg-emerald-500' : v.status === 'expired' ? 'bg-red-500' : 'bg-amber-500';
                        html += '<tr class="hover:bg-slate-50 transition-colors">';
                        html += '<td class="px-5 py-3.5 font-mono text-xs text-slate-700">' + escHtml(v.voucher_code) + '</td>';
                        html += '<td class="px-5 py-3.5 font-semibold text-slate-700">' + Number(v.amount).toLocaleString() + '</td>';
                        html += '<td class="px-5 py-3.5"><span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold ' + statusClass + '"><span class="h-1.5 w-1.5 rounded-full ' + dot + '"></span>' + capitalize(v.status) + '</span></td>';
                        html += '<td class="px-5 py-3.5 text-slate-500 text-xs whitespace-nowrap">' + formatDate(v.created_at) + '</td>';
                        html += '<td class="px-5 py-3.5">';
                        if (v.status === 'pending') {
                            html += '<button type="button" class="redeem-btn px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow transition" data-code="' + escAttr(v.voucher_code) + '" data-amount="' + escAttr(v.amount) + '">Redeem</button>';
                        } else if (v.status === 'redeemed') {
                            html += '<span class="text-xs text-slate-400">Redeemed</span>';
                        } else {
                            html += '<span class="text-xs text-slate-400">—</span>';
                        }
                        html += '</td></tr>';
                    });
                    html += '</tbody></table>';
                    container.innerHTML = html;

                    // Attach redeem buttons
                    container.querySelectorAll('.redeem-btn').forEach(btn => {
                        btn.addEventListener('click', function(){
                            openRedeemModal(this.dataset.code, this.dataset.amount);
                        });
                    });
                })
                .catch(() => {
                    const c = document.getElementById('voucherList');
                    if (c) c.innerHTML = '<p class="text-red-500 text-sm">Failed to load vouchers.</p>';
                });
            }

            function escHtml(s){ const d=document.createElement('div'); d.textContent=s; return d.innerHTML; }
            function escAttr(s){ return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;'); }
            function capitalize(s){ return s.charAt(0).toUpperCase()+s.slice(1); }
            function formatDate(s){ if(!s) return '—'; try{ return new Date(s).toLocaleString(); }catch(e){ return s; } }

            // ── Generate Voucher Modal ──
            const genBtn = document.getElementById('generateVoucherBtn');
            const genModal = document.getElementById('genVoucherModal');
            const genBackdrop = document.getElementById('genVoucherBackdrop');
            const genClose = document.getElementById('genVoucherClose');
            const genForm = document.getElementById('genVoucherForm');
            const genResult = document.getElementById('genVoucherResult');
            const genError = document.getElementById('genVoucherError');
            const genCode = document.getElementById('genVoucherCode');
            const genErrorMsg = document.getElementById('genVoucherErrorMsg');
            const genSubmitBtn = document.getElementById('genVoucherSubmitBtn');

            function openGenModal(){ genModal && genModal.classList.remove('hidden'); genBackdrop && genBackdrop.classList.remove('hidden'); genResult && genResult.classList.add('hidden'); genError && genError.classList.add('hidden'); }
            function closeGenModal(){ genModal && genModal.classList.add('hidden'); genBackdrop && genBackdrop.classList.add('hidden'); }
            genBtn && genBtn.addEventListener('click', openGenModal);
            genClose && genClose.addEventListener('click', closeGenModal);
            genBackdrop && genBackdrop.addEventListener('click', closeGenModal);

            genForm && genForm.addEventListener('submit', function(e){
                e.preventDefault();
                const amount = parseFloat(document.getElementById('genVoucherAmount').value) || 0;
                if (amount <= 0) { alert('Enter a valid amount'); return; }
                genSubmitBtn && (genSubmitBtn.disabled = true);
                genSubmitBtn && (genSubmitBtn.textContent = 'Generating...');
                genResult && genResult.classList.add('hidden');
                genError && genError.classList.add('hidden');

                fetch('api/generate_and_redeem_voucher.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'generate', amount: amount })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.voucher) {
                        genCode && (genCode.textContent = data.voucher);
                        genResult && genResult.classList.remove('hidden');
                        loadVouchers();
                    } else {
                        genErrorMsg && (genErrorMsg.textContent = data.message || 'Failed to generate voucher');
                        genError && genError.classList.remove('hidden');
                    }
                })
                .catch(() => {
                    genErrorMsg && (genErrorMsg.textContent = 'Network error');
                    genError && genError.classList.remove('hidden');
                })
                .finally(() => {
                    genSubmitBtn && (genSubmitBtn.disabled = false);
                    genSubmitBtn && (genSubmitBtn.textContent = 'Generate');
                });
            });

            // ── Redeem Modal ──
            const redeemModal = document.getElementById('redeemModal');
            const redeemBackdrop = document.getElementById('redeemBackdrop');
            const redeemClose = document.getElementById('redeemClose');
            const redeemCodeEl = document.getElementById('redeemVoucherCode');
            const redeemAmountEl = document.getElementById('redeemVoucherAmount');
            const redeemConfirmBtn = document.getElementById('redeemConfirmBtn');
            const redeemResult = document.getElementById('redeemResult');
            let redeemCurrentCode = '';

            function openRedeemModal(code, amount){
                redeemCurrentCode = code;
                redeemCodeEl && (redeemCodeEl.textContent = code);
                redeemAmountEl && (redeemAmountEl.textContent = 'MWK ' + Number(amount).toLocaleString());
                redeemResult && (redeemResult.innerHTML = '');
                redeemResult && redeemResult.classList.add('hidden');
                redeemConfirmBtn && (redeemConfirmBtn.disabled = false);
                redeemModal && redeemModal.classList.remove('hidden');
                redeemBackdrop && redeemBackdrop.classList.remove('hidden');
            }
            function closeRedeemModal(){ redeemModal && redeemModal.classList.add('hidden'); redeemBackdrop && redeemBackdrop.classList.add('hidden'); }
            redeemClose && redeemClose.addEventListener('click', closeRedeemModal);
            redeemBackdrop && redeemBackdrop.addEventListener('click', closeRedeemModal);

            redeemConfirmBtn && redeemConfirmBtn.addEventListener('click', function(){
                if (!redeemCurrentCode) return;
                redeemConfirmBtn.disabled = true;
                redeemConfirmBtn.textContent = 'Redeeming...';
                redeemResult && (redeemResult.innerHTML = '');
                redeemResult && redeemResult.classList.add('hidden');

                fetch('api/generate_and_redeem_voucher.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'redeem', voucher_code: redeemCurrentCode })
                })
                .then(r => r.json())
                .then(data => {
                    redeemResult && redeemResult.classList.remove('hidden');
                    if (data.success) {
                        redeemResult.innerHTML = '<p class="text-sm text-green-700 p-2 bg-green-50 rounded-lg">Voucher redeemed successfully! +' + (data.units||0) + ' SMS units added.</p>';
                        redeemConfirmBtn.classList.add('hidden');
                        loadVouchers();
                        // Refresh balance display
                        const balEl = document.getElementById('smsBalanceValue');
                        if (balEl) {
                            fetch('api/get_balance.php').then(r=>r.json()).then(b=>{
                                if(b.success) balEl.textContent = Number(b.local_balance).toLocaleString();
                            }).catch(()=>{});
                        }
                    } else {
                        redeemResult.innerHTML = '<p class="text-sm text-red-700 p-2 bg-red-50 rounded-lg">' + escHtml(data.message || 'Redeem failed') + '</p>';
                    }
                })
                .catch(() => {
                    redeemResult && redeemResult.classList.remove('hidden');
                    redeemResult.innerHTML = '<p class="text-sm text-red-700 p-2 bg-red-50 rounded-lg">Network error</p>';
                })
                .finally(() => {
                    redeemConfirmBtn.disabled = false;
                    redeemConfirmBtn.textContent = 'Redeem';
                });
            });

            // Initial load
            document.addEventListener('DOMContentLoaded', loadVouchers);
        })();
        </script>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
                <h3 class="text-base font-bold text-slate-800">API Settings</h3>
            </div>
            <div class="p-6 space-y-5">
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5">API Key</label>
                    <div class="flex items-center gap-2">
                        <input id="apiKeyMasked" type="password" value="<?php echo $api_key ? '••••••••••' : 'Not set'; ?>" class="flex-1 px-4 py-3 border border-slate-200 rounded-xl bg-slate-50 text-sm text-slate-600 font-mono" disabled>
                        <?php if ($api_key): ?>
                        <button id="revealApiKeyBtn" class="px-4 py-3 rounded-xl text-white text-sm font-semibold transition hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">View</button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="flex items-center gap-3 p-4 rounded-xl border border-slate-100 bg-slate-50">
                    <div class="p-2 rounded-lg bg-emerald-50 text-emerald-600 shrink-0"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg></div>
                    <div>
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide">Sender ID</p>
                        <p class="text-sm font-semibold text-slate-700"><?php echo $sender_id ? htmlspecialchars($sender_id) : '<span class="text-slate-400 font-normal">Not set</span>'; ?></p>
                    </div>
                </div>
                <a href="profile.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-bold shadow-lg transition hover:-translate-y-0.5" style="background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px -2px rgba(16,185,129,0.35);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    Update Profile
                </a>
            </div>
        </div>
    </div>
</div>

<script>

// Live message helpers
document.addEventListener('DOMContentLoaded', function(){
    const msg = document.getElementById('message');
    const unicodeEl = document.getElementById('unicode');
    const charEl = document.getElementById('charCount');
    const unitEl = document.getElementById('unitCount');
    const costEl = document.getElementById('costEstimate');
    const MAX = <?php echo (int)MAX_SMS_LENGTH; ?>;
    const RATE = <?php echo (float)DEFAULT_SMS_RATE; ?>;
    function updateStats(){
        const text = msg.value || '';
        const len = text.length;
        const isUnicode = !!(unicodeEl && unicodeEl.checked) || containsNonAscii(text);
        const segmentLen = isUnicode ? 70 : MAX;
        const units = len === 0 ? 0 : Math.ceil(len / segmentLen);
        charEl.textContent = `${len} / ${segmentLen} chars${isUnicode ? ' (Unicode)' : ''}`;
        unitEl.textContent = `Units: ${units}`;
        costEl.textContent = `Est. Cost: ${(units * RATE).toFixed(2)}`;
    }
    function containsNonAscii(s){
        for (let i = 0; i < s.length; i++) {
            if (s.charCodeAt(i) > 127) return true;
        }
        return false;
    }
    msg && msg.addEventListener('input', updateStats);
    unicodeEl && unicodeEl.addEventListener('change', updateStats);
    updateStats();
});

// Top-up modal logic (initialize after DOM is ready)
document.addEventListener('DOMContentLoaded', function() {
  const topUpBtn = document.getElementById('topUpBtn');
  const modal = document.getElementById('topUpModal');
  const modalBackdrop = document.getElementById('topUpBackdrop');
  const modalClose = document.getElementById('topUpClose');
  const modalForm = document.getElementById('topUpForm');
  const qtyInput = document.getElementById('topUpQuantity');
    const phoneInput = document.getElementById('topUpPhone');
  const unitPriceEl = document.getElementById('topUpUnitPrice');
  const totalCostEl = document.getElementById('topUpTotalCost');
  const receiveUnitsEl = document.getElementById('topUpReceiveUnits');
    const connectorSelect = document.getElementById('connectorSelect');
    const qtySection = document.getElementById('topUpQuantitySection');
    const summaryGrid = document.getElementById('topUpSummaryGrid');
    const connectorSection = document.getElementById('topUpConnectorSection');
    const instructionPanel = document.getElementById('topUpInstructionPanel');
    const instructionText = document.getElementById('topUpInstructionText');
    const tanValueEl = document.getElementById('topUpTanValue');
    const amountValueEl = document.getElementById('topUpAmountValue');
    const expiryCountdownEl = document.getElementById('topUpExpiryCountdown');
    const expiryCountdownTopEl = document.getElementById('topUpExpiryCountdownTop');
    const statusTextEl = document.getElementById('topUpStatusText');
    const copyTanBtn = document.getElementById('topUpCopyTan');
    const checkStatusBtn = document.getElementById('topUpCheckStatus');
    const backToEditBtn = document.getElementById('topUpBackToEdit');
  const RATE = <?php echo (float)DEFAULT_SMS_RATE; ?>;
    console.log('TopUp init:', { topUpBtn, modal, modalBackdrop });
  // Global handler: Check Status Now reading from instruction panel dataset
  function checkStatusNow(){
      if (!instructionPanel) return;
    const ref = instructionPanel?.dataset?.reference || '';
    const env = instructionPanel?.dataset?.environment || 'live';
      const qty = parseInt(instructionPanel?.dataset?.qty || '0', 10) || 0;
      const amount = parseFloat(instructionPanel?.dataset?.amount || '0') || 0;
      if (!ref) {
          statusTextEl && (statusTextEl.textContent = 'No reference available yet.');
          return;
      }
      checkStatusBtn && (checkStatusBtn.disabled = true);
      statusTextEl && (statusTextEl.textContent = 'Checking payment status…');
      fetch('api/paychangu_check_transaction.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ reference: ref, environment: env, sms_quantity: qty, amount: amount })
      })
      .then(r => r.json())
      .then(resp => {
          if (resp.success) {
              statusTextEl && (statusTextEl.textContent = 'Payment confirmed. Updating balance…');
              location.reload();
          } else {
              statusTextEl && (statusTextEl.textContent = 'Still awaiting payment confirmation…');
          }
      })
      .catch(() => {
          statusTextEl && (statusTextEl.textContent = 'Status check failed');
      })
      .finally(() => {
          checkStatusBtn && (checkStatusBtn.disabled = false);
      });
  }
  // Attach global click handler
  checkStatusBtn && (checkStatusBtn.onclick = checkStatusNow);

  function openTopUp(){
      try {
          if (!modal || !modalBackdrop) { console.log('openTopUp: missing modal/backdrop', { modal, modalBackdrop }); return; }
          modal.classList.remove('hidden');
          modalBackdrop.classList.remove('hidden');
          // Fallback: ensure inline styles make the modal visible if CSS utility classes fail
          try { modal.style.display = 'flex'; modal.style.visibility = 'visible'; } catch(e){}
          try { modalBackdrop.style.display = 'block'; modalBackdrop.style.visibility = 'visible'; } catch(e){}
      } catch (err) { console.error('openTopUp error', err); }
      // Initialize display values
      unitPriceEl && (unitPriceEl.textContent = RATE.toFixed(2));
      // Reset visibility for setup sections
      instructionPanel && instructionPanel.classList.add('hidden');
      qtySection && qtySection.classList.remove('hidden');
      summaryGrid && summaryGrid.classList.remove('hidden');
      connectorSection && connectorSection.classList.remove('hidden');
      updateTopUpEstimates();
  }
  function closeTopUp(){
      if (!modal || !modalBackdrop) return;
      modal.classList.add('hidden');
      modalBackdrop.classList.add('hidden');
      // Fallback: hide inline styles
      try { modal.style.display = 'none'; modal.style.visibility = 'hidden'; } catch(e){}
      try { modalBackdrop.style.display = 'none'; modalBackdrop.style.visibility = 'hidden'; } catch(e){}
  }

  function updateTopUpEstimates(){
      const qty = parseInt(qtyInput?.value || '0', 10) || 0;
      const amount = qty * RATE;
      totalCostEl && (totalCostEl.textContent = amount > 0 ? `MWK ${amount.toFixed(2)}` : '—');
      receiveUnitsEl && (receiveUnitsEl.textContent = `${qty > 0 ? qty : '—'} SMS`);
      // Connectors are shown as icons; no dynamic select population needed.
  }

    if (topUpBtn) {
        topUpBtn.addEventListener('click', function(e){ console.log('topUpBtn clicked', e); openTopUp(); });
    } else { console.log('topUpBtn not found at init'); }
  modalClose && modalClose.addEventListener('click', closeTopUp);
  modalBackdrop && modalBackdrop.addEventListener('click', closeTopUp);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeTopUp(); });

  qtyInput && qtyInput.addEventListener('input', updateTopUpEstimates);

  // Initialize payment method toggles (expand/collapse instructions)
  function initMethodToggles(){
      document.querySelectorAll('#topUpMethods .method-toggle').forEach(btn => {
          btn.addEventListener('click', function(){
              const pm = btn.closest('.payment-method');
              const instr = pm && pm.querySelector('.method-instr');
              if (!instr) return;
              instr.classList.toggle('hidden');
              btn.textContent = instr.classList.contains('hidden') ? 'How to pay' : 'Hide';
          });
      });
  }
  initMethodToggles();

  // Fetch PayChangu operators and map to top-up connector icons
  function fetchAndMapPaychanguOperators(){
      fetch('api/paychangu_get_mobile_money.php')
      .then(r => r.json())
      .then(data => {
          if (!data.success || !Array.isArray(data.operators)) return;
          const ops = data.operators;
          // Build lookup by common keys
          const lookup = {};
          ops.forEach(o => {
              const short = (o.short_code || '').toString().toLowerCase();
              const ref = (o.ref_id || o.id || o.short_code || '').toString();
              const name = (o.name || '').toString().toLowerCase();
              if (short) lookup[short] = ref;
              if (name) lookup[name] = ref;
              // also map common tokens
              if (name.includes('airtel')) lookup['airtel'] = ref;
              if (name.includes('tnm') || name.includes('mpamba') || name.includes('m-pamba')) lookup['tnm'] = ref;
          });

          // Map to icons in modal
          document.querySelectorAll('#topUpConnectorIcons .connector-icon').forEach(btn => {
              const key = (btn.dataset.connector || '').toString().toLowerCase();
              if (lookup[key]) {
                  btn.dataset.operatorRef = lookup[key];
              } else if (lookup[key.replace(/[^a-z0-9]/g,'')]) {
                  btn.dataset.operatorRef = lookup[key.replace(/[^a-z0-9]/g,'')];
              }
          });
      })
      .catch(() => {});
  }
  // Run mapping once on load so modal icons are ready
  fetchAndMapPaychanguOperators();

  // Show receipt download button for the current instruction panel
  function showReceiptAvailable(ref){
      const btn = document.getElementById('topUpDownloadReceipt');
      if (!btn) return;
      btn.classList.remove('hidden');
      btn.onclick = function(){
          const url = 'api/payment_receipt_pdf.php?reference=' + encodeURIComponent(ref);
          window.open(url, '_blank');
      };
      // Disable manual check to avoid duplicate actions
      if (checkStatusBtn) checkStatusBtn.disabled = true;
  }

  // Open EventSource to receive real-time payment events (webhook-driven)
  if (window.EventSource) {
      try {
          // PayChangu webhook events are not currently proxied via EventSource; try PayChangu events proxy if present
          const es = new EventSource('api/paychangu_events.php');
          es.addEventListener('payment', function(evt){
              try {
                  const d = JSON.parse(evt.data);
                  const ref = d.reference || '';
                  const status = (d.payload && (d.payload.status || d.payload.transactionStatus)) || d.event || '';
                  if (instructionPanel && instructionPanel.dataset && instructionPanel.dataset.reference === ref) {
                      // update UI when the current instruction's reference matches
                      statusTextEl && (statusTextEl.textContent = `Payment status: ${status || 'updated'}`);
                      if (String(status).toLowerCase().includes('success') || String(status).toLowerCase().includes('complete') || String(status).toLowerCase().includes('paid')) {
                          // show receipt download button instead of reloading
                          showReceiptAvailable(ref);
                      }
                  }
              } catch(e) { console.error('ES parse', e); }
          });
      } catch (e) { console.warn('EventSource failed', e); }
  }

  modalForm && modalForm.addEventListener('submit', function(e){
            e.preventDefault();
            console && console.log && console.log('topUpForm submit handler fired');
                const qty = parseInt(qtyInput?.value || '0', 10) || 0;
                const phone = (phoneInput?.value || '').toString().trim();
      if (!qty || qty <= 0) {
          alert('Please enter a valid SMS quantity.');
          return;
      }
      // validate operator selection
      const selectedOperatorRef = connectorSelect?.value || '';
      if (!selectedOperatorRef) {
          alert('Please select a payment operator.');
          return;
      }
      // basic phone validation: digits only and at least 7 chars
      const phoneDigits = (phone || '').replace(/\D+/g,'');
      if (!phoneDigits || phoneDigits.length < 7) {
          alert('Please enter a valid phone number');
          return;
      }
      // Show loader and hide connector/env while initiating
      const topUpLoader = document.getElementById('topUpLoader');
      const topUpSubmitBtn = document.getElementById('topUpSubmitBtn');
      const topUpCancelBtn = document.getElementById('topUpCancelBtn');
    if (topUpLoader) topUpLoader.classList.remove('hidden');
    // show global spinner overlay for clearer feedback
    const globalSpinner = document.getElementById('globalSpinner');
    if (globalSpinner) { globalSpinner.classList.remove('hidden'); globalSpinner.setAttribute('aria-hidden','false'); }
    if (topUpSubmitBtn) { topUpSubmitBtn.disabled = true; topUpSubmitBtn.setAttribute('aria-busy','true'); }
    if (topUpCancelBtn) { topUpCancelBtn.disabled = true; topUpCancelBtn.setAttribute('aria-busy','true'); }
      // hide environment/connectors during the initiation
      connectorSection && connectorSection.classList.add('hidden');
                const amount = qty * RATE;
        const env = 'live';
            const connector = connectorSelect?.value || '';
            const phoneVal = phone;
    // Initiate PayChangu payment directly (no token fetch required here)
        (function(){
        const operatorRef = connectorSelect?.value || '';
        const operatorLabel = (document.querySelector('#topUpConnectorIcons .connector-icon.ring') || {}).title || (document.querySelector('#topUpSelectedOperator')?.textContent || '');
        fetch('api/paychangu_initiate_payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mobile_money_operator_ref_id: operatorRef, amount: amount, sms_quantity: qty, currency: 'MWK', phone: phoneVal || '', reference_id: '', metadata: { connector: connector } })
        })
        .then(r => r.json())
        .then(data => ({ data }))
        .then(result => {
            if (!result) return;
            const { data } = result;
            if (data.success) {
                // Use provider reference (charge_id/ref_id) returned by our endpoint
                const ref = data.reference || (data.data && (data.data.charge_id || data.data.ref_id || data.data.ref)) || '';
                const providerData = data.data || {};
                const tan = ref || '';
                const exp = providerData.expired_at || providerData.completed_at || '';
                const expMins = providerData.expiryInMinutes || 15;
                // Populate instruction panel and keep modal open
                instructionPanel && instructionPanel.classList.remove('hidden');
                // Store details for global handler
                if (instructionPanel) {
                    instructionPanel.dataset.reference = ref || '';
                    instructionPanel.dataset.environment = 'paychangu';
                    instructionPanel.dataset.qty = String(qty);
                    instructionPanel.dataset.amount = String(amount);
                }
              // Hide setup sections for responsiveness
              qtySection && qtySection.classList.add('hidden');
              summaryGrid && summaryGrid.classList.add('hidden');
              connectorSection && connectorSection.classList.add('hidden');
              tanValueEl && (tanValueEl.textContent = tan || '—');
              amountValueEl && (amountValueEl.textContent = `MWK ${amount.toFixed(2)}`);
              // Populate dynamic amount placeholders inside each payment method instruction
              document.querySelectorAll('#topUpMethods .method-amount').forEach(el => {
                  try { el.textContent = `MWK ${amount.toFixed(2)}`; } catch(e) { /* ignore */ }
              });
              // operator value
              const opValEl = document.getElementById('topUpOperatorValue');
              if (opValEl) opValEl.textContent = operatorLabel || (connectorSelect?.value || '');
              const guidance = `Pay MWK ${amount.toFixed(2)} using your preferred bank or mobile money platform and enter TAN: ${tan || '—'} within ${expMins} minutes.`;
              instructionText && (instructionText.textContent = guidance);
                                // Start countdown
              let remainingMs = 0;
              if (exp) {
                  const target = new Date(exp).getTime();
                  const now = Date.now();
                  remainingMs = Math.max(0, target - now);
              } else {
                  remainingMs = expMins * 60 * 1000;
              }
                                const updateCountdown = () => {
                  const mins = Math.floor(remainingMs / 60000);
                  const secs = Math.floor((remainingMs % 60000) / 1000);
                  const fmt = `${String(mins).padStart(2,'0')}:${String(secs).padStart(2,'0')}`;
                  if (expiryCountdownEl) expiryCountdownEl.textContent = fmt;
                  if (expiryCountdownTopEl) expiryCountdownTopEl.textContent = 'Expires in: ' + fmt;
                  remainingMs = Math.max(0, remainingMs - 1000);
              };
              updateCountdown();
              const countdownTimer = setInterval(() => {
                  updateCountdown();
                  if (remainingMs <= 0) clearInterval(countdownTimer);
              }, 1000);
              // Copy TAN
              copyTanBtn && (copyTanBtn.onclick = async () => {
                  try { await navigator.clipboard.writeText(tan || ''); alert('TAN copied'); } catch (e) { alert('Copy failed'); }
              });
              // Polling
              let attempts = 0;
              const maxAttempts = 20;
                      const intervalMs = 6000;
              const poll = setInterval(() => {
                  attempts++;
                  fetch('api/paychangu_check_transaction.php', {
                      method: 'POST',
                      headers: { 'Content-Type': 'application/json' },
                              body: JSON.stringify({ reference: ref, sms_quantity: qty, amount: amount })
                  })
                  .then(r => r.json())
                  .then(resp => {
                              if (resp.success) {
                                  clearInterval(poll);
                                  statusTextEl && (statusTextEl.textContent = 'Payment confirmed. You can download your receipt.');
                                  showReceiptAvailable(ref, resp);
                      } else if (attempts >= maxAttempts) {
                          clearInterval(poll);
                          statusTextEl && (statusTextEl.textContent = 'Payment not confirmed yet. You can retry later.');
                      }
                  })
                  .catch(() => {
                      if (attempts >= maxAttempts) clearInterval(poll);
                  });
              }, intervalMs);
              // Manual check now
              checkStatusBtn && (checkStatusBtn.onclick = () => {
                  fetch('api/paychangu_check_transaction.php', {
                      method: 'POST',
                      headers: { 'Content-Type': 'application/json' },
                      body: JSON.stringify({ reference: ref, sms_quantity: qty, amount: amount })
                  })
                  .then(r => r.json())
                  .then(resp => {
                      if (resp.success) {
                          statusTextEl && (statusTextEl.textContent = 'Payment confirmed. You can download your receipt.');
                          showReceiptAvailable(ref);
                      } else {
                          statusTextEl && (statusTextEl.textContent = 'Still awaiting payment confirmation…');
                      }
                  })
                  .catch(() => {
                      statusTextEl && (statusTextEl.textContent = 'Status check failed');
                  });
              });
              // Back to edit view (does not cancel polling)
              backToEditBtn && (backToEditBtn.onclick = () => {
                  instructionPanel && instructionPanel.classList.add('hidden');
                  qtySection && qtySection.classList.remove('hidden');
                  summaryGrid && summaryGrid.classList.remove('hidden');
                  connectorSection && connectorSection.classList.remove('hidden');
              });
              // hide loader and enable buttons (we've moved to instruction panel)
              if (topUpLoader) topUpLoader.classList.add('hidden');
              if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
              if (topUpSubmitBtn) { topUpSubmitBtn.disabled = false; topUpSubmitBtn.removeAttribute('aria-busy'); }
              if (topUpCancelBtn) { topUpCancelBtn.disabled = false; topUpCancelBtn.removeAttribute('aria-busy'); }
          } else {
              // Hide loader and re-enable UI so user can retry
              if (topUpLoader) topUpLoader.classList.add('hidden');
              if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
              if (topUpSubmitBtn) { topUpSubmitBtn.disabled = false; topUpSubmitBtn.removeAttribute('aria-busy'); }
              if (topUpCancelBtn) { topUpCancelBtn.disabled = false; topUpCancelBtn.removeAttribute('aria-busy'); }
              connectorSection && connectorSection.classList.remove('hidden');
              alert('Payment initiation failed: ' + (data.message || 'Unknown error'));
          }
      })
      .catch(err => {
          console.error(err);
          // Hide loader and re-enable
          const topUpLoader = document.getElementById('topUpLoader');
          const topUpSubmitBtn = document.getElementById('topUpSubmitBtn');
          const topUpCancelBtn = document.getElementById('topUpCancelBtn');
          if (topUpLoader) topUpLoader.classList.add('hidden');
          if (globalSpinner) { globalSpinner.classList.add('hidden'); globalSpinner.setAttribute('aria-hidden','true'); }
          if (topUpSubmitBtn) { topUpSubmitBtn.disabled = false; topUpSubmitBtn.removeAttribute('aria-busy'); }
          if (topUpCancelBtn) { topUpCancelBtn.disabled = false; topUpCancelBtn.removeAttribute('aria-busy'); }
          connectorSection && connectorSection.classList.remove('hidden');
          alert('Network error initiating payment.');
      });
  });
  // Backup: ensure the Initiate button triggers the same submit flow
  const topUpSubmitBtn = document.getElementById('topUpSubmitBtn');
  if (topUpSubmitBtn && modalForm) {
      topUpSubmitBtn.addEventListener('click', function(evt){
          try {
              evt && evt.preventDefault && evt.preventDefault();
              // prefer requestSubmit when available so the form's submit event fires
              if (typeof modalForm.requestSubmit === 'function') {
                  modalForm.requestSubmit();
              } else {
                  modalForm.dispatchEvent(new Event('submit', { cancelable: true }));
              }
          } catch (err) { console && console.error && console.error('Submit button backup handler error', err); }
      });
  }
});
</script>

<script>
// Balance & metrics fetcher (gateway + local)
document.addEventListener('DOMContentLoaded', function(){
    function fmt(n){
        if (n === null || n === undefined) return '—';
        const num = Number(n);
        if (Number.isNaN(num)) return String(n);
        return new Intl.NumberFormat().format(num);
    }

    fetch('api/get_balance.php', { method: 'GET' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Failed to load balance');
            const gb = document.getElementById('gatewayBalanceValue');
            const lb = document.getElementById('localBalanceValue');
            gb && (gb.textContent = fmt(data.gateway_balance));
            lb && (lb.textContent = fmt(data.local_balance));

            const total = document.getElementById('metricsTotal');
            const sent = document.getElementById('metricsSent');
            const failed = document.getElementById('metricsFailed');
            const tSent = document.getElementById('metricsTodaySent');
            const tFail = document.getElementById('metricsTodayFailed');
            const d30 = document.getElementById('metricsDelivery30');

            total && (total.textContent = fmt(data.messages?.total));
            sent && (sent.textContent = fmt(data.messages?.sent));
            failed && (failed.textContent = fmt(data.messages?.failed));
            tSent && (tSent.textContent = fmt(data.messages?.today?.sent));
            tFail && (tFail.textContent = fmt(data.messages?.today?.failed));
            d30 && (d30.textContent = `${fmt(data.messages?.last_30_days?.delivery_rate_percent)}%`);
        })
        .catch(err => {
            console.error('Balance load error:', err);
            const gb = document.getElementById('gatewayBalanceValue');
            const lb = document.getElementById('localBalanceValue');
            gb && (gb.textContent = 'Error');
            lb && (lb.textContent = 'Error');
        });
});

// Reveal API key modal logic (initialize after DOM is ready)
document.addEventListener('DOMContentLoaded', function(){
    const revealBtn = document.getElementById('revealApiKeyBtn');
    const revealModal = document.getElementById('revealModal');
    const revealBackdrop = document.getElementById('revealBackdrop');
    const revealClose = document.getElementById('revealClose');
    const revealForm = document.getElementById('revealForm');
    const revealResult = document.getElementById('revealResult');
    const apiKeyValue = document.getElementById('apiKeyValue');
    const toggleApiVisibility = document.getElementById('toggleApiVisibility');
    const copyApiKey = document.getElementById('copyApiKey');

    function openReveal(){
        if (!revealModal || !revealBackdrop) return;
        revealModal.classList.remove('hidden');
        revealBackdrop.classList.remove('hidden');
    }
    function closeReveal(){
        if (!revealModal || !revealBackdrop || !revealResult || !apiKeyValue || !toggleApiVisibility) return;
        revealModal.classList.add('hidden');
        revealBackdrop.classList.add('hidden');
        revealResult.classList.add('hidden');
        apiKeyValue.value='';
        apiKeyValue.type='password';
        toggleApiVisibility.textContent='Show';
    }

    revealBtn && revealBtn.addEventListener('click', openReveal);
    revealClose && revealClose.addEventListener('click', closeReveal);
    revealBackdrop && revealBackdrop.addEventListener('click', closeReveal);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeReveal(); });

    revealForm && revealForm.addEventListener('submit', function(e){
        e.preventDefault();
        const pwd = document.getElementById('confirmPassword').value;
        fetch('api/get_api_key.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ password: pwd })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                apiKeyValue.value = data.api_key;
                revealResult.classList.remove('hidden');
            } else {
                alert(data.message || 'Verification failed');
            }
        })
        .catch(err => { console.error(err); alert('Network error'); });
    });

    toggleApiVisibility && toggleApiVisibility.addEventListener('click', function(){
        if (apiKeyValue.type === 'password') { apiKeyValue.type = 'text'; this.textContent = 'Hide'; }
        else { apiKeyValue.type = 'password'; this.textContent = 'Show'; }
    });

    copyApiKey && copyApiKey.addEventListener('click', async function(){
        try { await navigator.clipboard.writeText(apiKeyValue.value); alert('API key copied'); }
        catch (e) { console.error(e); alert('Copy failed'); }
    });
});
</script>

<!-- Top-Up Modal -->
<div id="topUpBackdrop" class="fixed inset-0 bg-black/30 backdrop-blur-sm hidden z-40"></div>
<div id="topUpModal" class="fixed inset-0 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white/80 backdrop-blur-lg rounded-2xl border border-white/20 shadow-2xl w-full max-w-md max-h-[80vh] overflow-y-auto">
        <div class="flex items-center justify-between p-4 border-b">
            <h3 class="text-lg font-semibold">SMS Top-Up</h3>
            <button id="topUpClose" type="button" class="text-gray-500 hover:text-gray-700" aria-label="Close">✕</button>
        </div>
        <form id="topUpForm" class="p-4 space-y-4">
            <div id="topUpQuantitySection" class="space-y-3">
                <div>
                    <label for="topUpQuantity" class="block text-sm text-gray-700 mb-1">Number of SMS</label>
                    <input type="number" step="1" min="1" id="topUpQuantity" class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:border-transparent" placeholder="e.g. 500" required>
                    <p class="text-xs text-gray-500 mt-1">Unit price: <span id="topUpUnitPrice" class="font-semibold text-custom-primary"></span></p>
                </div>
                <div>
                    <label for="topUpPhone" class="block text-sm text-gray-700 mb-1">Payer phone number</label>
                    <input type="tel" id="topUpPhone" class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:border-transparent" placeholder="e.g. 265881234567" pattern="[0-9+\- ]*" required>
                    <p class="text-xs text-gray-500 mt-1">Used by the mobile money operator to request payment.</p>
                </div>
            </div>
            <div id="topUpSummaryGrid" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                    <p class="text-xs text-gray-500">Estimated Total Cost</p>
                    <p id="topUpTotalCost" class="text-lg font-semibold text-custom-primary">—</p>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                    <p class="text-xs text-gray-500">You will receive</p>
                    <p id="topUpReceiveUnits" class="text-lg font-semibold">— SMS</p>
                </div>
            </div>
            <div id="topUpConnectorSection" class="border-t pt-4">
                <p class="text-sm font-semibold mb-2">Choose Payment Operator</p>
                <p class="text-xs text-gray-500 mb-2">Select one operator to proceed.</p>
                <div id="topUpConnectorIcons" class="flex flex-wrap items-center gap-3">
                    <button type="button" class="connector-icon p-2 rounded-full hover:bg-gray-100 border border-transparent" data-connector="airtel" title="Airtel Money">
                        <img src="assets/uploads/airtel.jpeg" alt="Airtel" class="h-10 w-10 rounded-full object-contain">
                    </button>
                    <button type="button" class="connector-icon p-2 rounded-full hover:bg-gray-100 border border-transparent" data-connector="tnm" title="TNM Mpamba">
                        <img src="assets/uploads/tnm.webp" alt="TNM" class="h-10 w-10 rounded-full object-contain">
                    </button>
                    <button type="button" class="connector-icon p-2 rounded-full hover:bg-gray-100 border border-transparent" data-connector="nb" title="National Bank">
                        <img src="assets/uploads/nb.jpeg" alt="NB" class="h-10 w-10 rounded-full object-contain">
                    </button>
                    <button type="button" class="connector-icon p-2 rounded-full hover:bg-gray-100 border border-transparent" data-connector="nbs" title="NBS">
                        <img src="assets/uploads/nbs.jpeg" alt="NBS" class="h-10 w-10 rounded-full object-contain">
                    </button>
                    <button type="button" class="connector-icon p-2 rounded-full hover:bg-gray-100 border border-transparent" data-connector="fdh" title="FDH">
                        <img src="assets/uploads/fdh.svg" alt="FDH" class="h-10 w-10 object-contain">
                    </button>
                </div>
                <input type="hidden" id="connectorSelect" value="">
                <p class="text-xs text-gray-500 mt-2">Amount will match the estimated total cost.</p>
                <p id="topUpSelectedOperator" class="text-xs text-indigo-700 mt-1 hidden"></p>
            </div>
            <script>
                (function(){
                    const icons = document.querySelectorAll('#topUpConnectorIcons .connector-icon');
                    const hidden = document.getElementById('connectorSelect');
                    function clear(){ icons.forEach(b=>b.classList.remove('ring','ring-2','ring-indigo-400','bg-indigo-50')); }
                    icons.forEach(b=>{
                        b.addEventListener('click', ()=>{
                            clear();
                            b.classList.add('ring','ring-2','ring-indigo-400','bg-indigo-50');
                            // prefer operatorRef (mapped from PayChangu) but fall back to connector short key
                            if (hidden) hidden.value = b.dataset.operatorRef || b.dataset.connector || '';
                            // show selected operator label
                            const sel = document.getElementById('topUpSelectedOperator');
                            if (sel) { sel.textContent = b.title || b.dataset.connector || ''; sel.classList.remove('hidden'); }
                        });
                    });
                })();
            </script>

            
            <!-- Instruction Panel (shown after initiation) -->
            <div id="topUpInstructionPanel" class="mt-4 hidden">
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-600">Reference</p>
                            <p id="topUpTanValue" class="text-xl font-bold text-custom-primary">—</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-600">Amount</p>
                            <p id="topUpAmountValue" class="text-lg font-semibold">—</p>
                        </div>
                    </div>
                    <div>
                        <p class="text-sm text-gray-600">Operator</p>
                        <p id="topUpOperatorValue" class="text-sm font-semibold">—</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-indigo-600" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 1 0 10 10A10.011 10.011 0 0 0 12 2Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>
                        <span id="topUpStatusText" class="text-sm text-gray-800">Awaiting payment…</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button id="topUpCheckStatus" type="button" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm">Check Status</button>
                        <button id="topUpDownloadReceipt" type="button" class="px-3 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm hidden">Download Receipt</button>
                        <button id="topUpBackToEdit" type="button" class="px-3 py-2 rounded-lg bg-gray-200 hover:bg-gray-300 text-gray-900 text-sm">Back</button>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-between">
                <button type="button" id="topUpCancelBtn" class="px-4 py-2 rounded-lg bg-gray-200 hover:bg-gray-300" onclick="document.getElementById('topUpClose').click()">Cancel</button>
                <span id="topUpLoader" class="hidden text-sm text-gray-600">Processing… <svg class="inline-block animate-spin ml-2" width="16" height="16" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round" stroke-dasharray="60" stroke-dashoffset="0"></circle></svg></span>
                <button type="submit" id="topUpSubmitBtn" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white shadow-lg shadow-green-200">Initiate Payment</button>
            </div>
        </form>
    </div>
    </div>

<!-- Fallback: ensure top-up modal opens even if earlier JS failed -->
<script>
console && console.log && console.log('Fallback topUp handler loaded');
document.addEventListener('click', function(e){
    try {
        const target = e.target || e.srcElement;
        if (!target) return;
        if (target.id === 'topUpBtn' || (target.closest && target.closest('#topUpBtn'))) {
            console && console.log && console.log('Fallback detected click on topUpBtn', target);
            const modal = document.getElementById('topUpModal');
            const backdrop = document.getElementById('topUpBackdrop');
            if (!modal || !backdrop) return;
            console && console.log && console.log('Fallback opening modal elements', { modalExists: !!modal, backdropExists: !!backdrop });
            modal.classList.remove('hidden');
            backdrop.classList.remove('hidden');
            try { modal.style.display = 'flex'; modal.style.visibility = 'visible'; } catch(e){}
            try { backdrop.style.display = 'block'; backdrop.style.visibility = 'visible'; } catch(e){}
            // Basic UI init: reset sections and unit price
            const RATE = <?php echo (float)DEFAULT_SMS_RATE; ?>;
            const unitPriceEl = document.getElementById('topUpUnitPrice');
            const qtySection = document.getElementById('topUpQuantitySection');
            const summaryGrid = document.getElementById('topUpSummaryGrid');
            const connectorSection = document.getElementById('topUpConnectorSection');
            const instructionPanel = document.getElementById('topUpInstructionPanel');
            if (unitPriceEl) unitPriceEl.textContent = RATE.toFixed(2);
            instructionPanel && instructionPanel.classList.add('hidden');
            qtySection && qtySection.classList.remove('hidden');
            summaryGrid && summaryGrid.classList.remove('hidden');
            connectorSection && connectorSection.classList.remove('hidden');
            // Compute and populate estimates immediately so UI shows values
            try {
                const qtyEl = document.getElementById('topUpQuantity');
                const totalCostEl = document.getElementById('topUpTotalCost');
                const receiveUnitsEl = document.getElementById('topUpReceiveUnits');
                const qty = parseInt(qtyEl?.value || '0', 10) || 0;
                const amount = qty * RATE;
                if (totalCostEl) totalCostEl.textContent = amount > 0 ? `MWK ${amount.toFixed(2)}` : '—';
                if (receiveUnitsEl) receiveUnitsEl.textContent = `${qty > 0 ? qty : '—'} SMS`;
            } catch (e) { /* ignore */ }
        }
    } catch (err) { console && console.error && console.error('Fallback topUp handler error', err); }
});
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    // ── Char / unit counter ──────────────────────────────────────────────
    const messageEl   = document.getElementById('message');
    const charCount   = document.getElementById('charCount');
    const unitCount   = document.getElementById('unitCount');
    const costEl      = document.getElementById('costEstimate');
    const unicodeEl   = document.getElementById('unicode');
    const MAX_LEN     = <?php echo (int)MAX_SMS_LENGTH; ?>;
    const SMS_RATE    = <?php echo (int)DEFAULT_SMS_RATE; ?>;

    function updateCounter() {
        const isUnicode = unicodeEl && unicodeEl.checked;
        const segLen    = isUnicode ? 70 : MAX_LEN;
        const len       = messageEl.value.length;
        const units     = len === 0 ? 0 : Math.ceil(len / segLen);
        const cost      = units * SMS_RATE;

        if (charCount) charCount.textContent = len + ' / ' + MAX_LEN + ' chars';
        if (unitCount) unitCount.textContent = 'Units: ' + units;
        if (costEl)    costEl.textContent    = 'Est. Cost: ' + cost;
    }

    if (messageEl) messageEl.addEventListener('input', updateCounter);
    if (unicodeEl) unicodeEl.addEventListener('change', updateCounter);

    // ── Send SMS form ────────────────────────────────────────────────────
    const form = document.getElementById('sendSmsForm');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const recipient = (document.getElementById('recipient').value || '').trim();
        const message   = (messageEl.value || '').trim();
        const senderEl  = document.getElementById('senderId');
        const isUnicode = unicodeEl ? unicodeEl.checked : false;
        const sender_id = senderEl && senderEl.value.trim() !== '' ? senderEl.value.trim() : undefined;

        if (!recipient || !message) {
            window.showToast('error', 'Validation Error', 'Please enter recipient(s) and a message.', 5000);
            return;
        }

        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled    = true;
            submitBtn.textContent = 'Sending...';
        }

        const payload = { recipient, message };
        if (isUnicode)               payload.unicode   = true;
        if (sender_id !== undefined) payload.sender_id = sender_id;

        fetch('/sms-gateway/api/send_sms.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            if (submitBtn) {
                submitBtn.disabled    = false;
                submitBtn.textContent = 'Send SMS';
            }

            if (data.success) {
                const unitInfo = data.units
                    ? data.units + ' unit' + (data.units > 1 ? 's' : '') + ' used'
                    : '';
                window.showToast('success', 'SMS Sent Successfully!', unitInfo, 5000);

                // Update balance display
                const balEl = document.getElementById('smsBalanceValue');
                if (balEl && data.units) {
                    const current = parseInt(balEl.textContent.replace(/,/g, ''), 10) || 0;
                    balEl.textContent = Math.max(0, current - data.units).toLocaleString();
                }

                // Clear form
                document.getElementById('recipient').value = '';
                messageEl.value = '';
                if (unicodeEl) unicodeEl.checked = false;
                updateCounter(); // reset counter display

            } else {
                window.showToast('error', 'SMS Failed', data.message || 'Unknown error', 8000);
            }
        })
        .catch(error => {
            if (submitBtn) {
                submitBtn.disabled    = false;
                submitBtn.textContent = 'Send SMS';
            }
            console.error('SMS send error:', error);
            window.showToast('error', 'Network Error', 'Could not reach the server.', 8000);
        });
    });

    // ── CSV Campaign ─────────────────────────────────────────────────────
    let csvParsedNumbers = [];

    function updateCampaignCost() {
        const isUni   = document.getElementById('campaignUnicode').checked;
        const segLen  = isUni ? 70 : <?php echo (int)MAX_SMS_LENGTH; ?>;
        const msg     = (document.getElementById('campaignMessage').value || '');
        const len     = msg.length;
        const upm     = len === 0 ? 0 : Math.ceil(len / segLen);
        const total   = csvParsedNumbers.length * upm;
        const cost    = total * <?php echo (int)DEFAULT_SMS_RATE; ?>;

        document.getElementById('campaignCharCount').textContent  = len + ' / <?php echo (int)MAX_SMS_LENGTH; ?> chars';
        document.getElementById('campaignUnitCount').textContent  = 'Units/msg: ' + upm;
        document.getElementById('campaignTotalUnits').textContent = 'Total units: ' + total;

        const box = document.getElementById('campaignCostSummary');
        if (csvParsedNumbers.length > 0 && len > 0) {
            box.classList.remove('hidden');
            document.getElementById('costRecipients').textContent = csvParsedNumbers.length.toLocaleString();
            document.getElementById('costUnitsPerMsg').textContent = upm;
            document.getElementById('costTotalUnits').textContent  = total.toLocaleString();
            document.getElementById('costMwk').textContent         = 'MK ' + cost.toLocaleString();
        } else {
            box.classList.add('hidden');
        }
    }

    const csvFileInput = document.getElementById('csvFileInput');
    if (csvFileInput) {
        csvFileInput.addEventListener('change', function () {
            const file = this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                const lines   = e.target.result.split(/\r?\n/);
                const parsed  = [];
                const seen    = new Set();
                const MAX_REC = <?php echo (int)MAX_RECIPIENTS; ?>;
                for (const line of lines) {
                    if (parsed.length >= MAX_REC) break;
                    const col = line.split(',')[0].trim().replace(/[^0-9+]/g, '');
                    if (col.length < 7) continue;
                    if (!/^\+?\d{7,}$/.test(col)) continue;
                    if (seen.has(col)) continue;
                    seen.add(col);
                    parsed.push(col);
                }

                const previewBox  = document.getElementById('csvPreviewBox');
                const errorBox    = document.getElementById('csvErrorBox');
                const dropLabel   = document.getElementById('csvDropLabel');
                const dropZone    = document.getElementById('csvDropZone');

                if (parsed.length === 0) {
                    errorBox.querySelector('#csvErrorText').textContent = 'No valid phone numbers found. Ensure numbers are in the first column.';
                    errorBox.classList.remove('hidden');
                    previewBox.classList.add('hidden');
                    csvParsedNumbers = [];
                    dropZone.classList.remove('border-emerald-400', 'bg-emerald-50');
                } else {
                    errorBox.classList.add('hidden');
                    previewBox.classList.remove('hidden');
                    const countText = parsed.length === MAX_REC
                        ? parsed.length.toLocaleString() + ' numbers loaded (limit reached)'
                        : parsed.length.toLocaleString() + ' number' + (parsed.length > 1 ? 's' : '') + ' loaded';
                    document.getElementById('csvCountText').textContent   = countText;
                    const preview = parsed.slice(0, 5).join(', ') + (parsed.length > 5 ? ', ...' : '');
                    document.getElementById('csvPreviewNumbers').textContent = preview;
                    csvParsedNumbers = parsed;
                    dropLabel.textContent = file.name;
                    dropZone.classList.add('border-emerald-400', 'bg-emerald-50');
                }
                updateCampaignCost();
            };
            reader.readAsText(file);
        });
    }

    // Drag-and-drop on drop zone
    const csvDropZone = document.getElementById('csvDropZone');
    if (csvDropZone) {
        ['dragenter','dragover'].forEach(evt => {
            csvDropZone.addEventListener(evt, function (e) {
                e.preventDefault();
                csvDropZone.classList.add('border-blue-400', 'bg-blue-50');
            });
        });
        ['dragleave','drop'].forEach(evt => {
            csvDropZone.addEventListener(evt, function (e) {
                e.preventDefault();
                csvDropZone.classList.remove('border-blue-400', 'bg-blue-50');
            });
        });
        csvDropZone.addEventListener('drop', function (e) {
            e.preventDefault();
            const file = e.dataTransfer && e.dataTransfer.files[0];
            if (file && csvFileInput) {
                const dt = new DataTransfer();
                dt.items.add(file);
                csvFileInput.files = dt.files;
                csvFileInput.dispatchEvent(new Event('change'));
            }
        });
    }

    const campaignMsgEl = document.getElementById('campaignMessage');
    const campaignUniEl = document.getElementById('campaignUnicode');
    if (campaignMsgEl) campaignMsgEl.addEventListener('input', updateCampaignCost);
    if (campaignUniEl) campaignUniEl.addEventListener('change', updateCampaignCost);

    const sendCampaignBtn = document.getElementById('sendCampaignBtn');
    if (sendCampaignBtn) {
        sendCampaignBtn.addEventListener('click', function () {
            const msg      = (campaignMsgEl.value || '').trim();
            const senderId = (document.getElementById('campaignSenderId').value || '').trim();
            const unicode  = campaignUniEl && campaignUniEl.checked;
            const file     = csvFileInput && csvFileInput.files[0];

            if (!file) {
                window.showToast('error', 'No CSV', 'Please upload a CSV file first.', 5000);
                return;
            }
            if (csvParsedNumbers.length === 0) {
                window.showToast('error', 'No Numbers', 'No valid numbers found in the uploaded CSV.', 5000);
                return;
            }
            if (!msg) {
                window.showToast('error', 'Empty Message', 'Please enter a campaign message.', 5000);
                return;
            }

            const statusText    = document.getElementById('campaignStatusText');
            const resultBanner  = document.getElementById('campaignResultBanner');
            const resultText    = document.getElementById('campaignResultText');

            sendCampaignBtn.disabled = true;
            if (statusText) statusText.textContent = 'Sending campaign...';
            resultBanner.classList.add('hidden');

            const fd = new FormData();
            fd.append('csv_file', file);
            fd.append('message', msg);
            if (senderId) fd.append('sender_id', senderId);
            if (unicode)  fd.append('unicode', '1');

            fetch('/sms-gateway/api/send_sms_campaign.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                sendCampaignBtn.disabled = false;
                if (statusText) statusText.textContent = '';
                resultBanner.classList.remove('hidden');

                if (data.success) {
                    resultBanner.className = 'p-4 rounded-xl border border-emerald-200 bg-emerald-50';
                    resultText.className   = 'text-sm font-semibold text-emerald-700';
                    resultText.textContent = data.message +
                        ' (' + data.units + ' unit' + (data.units > 1 ? 's' : '') + ' used, MK ' + (data.cost || 0).toLocaleString() + ')';

                    // Update balance
                    const balEl = document.getElementById('smsBalanceValue');
                    if (balEl && data.new_balance !== undefined) {
                        balEl.textContent = parseInt(data.new_balance, 10).toLocaleString();
                    }
                    window.showToast('success', 'Campaign Sent!', data.message, 6000);
                } else {
                    resultBanner.className = 'p-4 rounded-xl border border-red-200 bg-red-50';
                    resultText.className   = 'text-sm font-semibold text-red-700';
                    resultText.textContent = data.message || 'Campaign failed.';
                    window.showToast('error', 'Campaign Failed', data.message || 'Unknown error', 8000);
                }
            })
            .catch(err => {
                sendCampaignBtn.disabled = false;
                if (statusText) statusText.textContent = '';
                console.error('Campaign error:', err);
                window.showToast('error', 'Network Error', 'Could not reach the server.', 8000);
            });
        });
    }

});

// ── Tab switcher (global) ─────────────────────────────────────────────────
function switchSmsTab(mode) {
    const single   = document.getElementById('singleSmsPanel');
    const campaign = document.getElementById('campaignPanel');
    const tSingle  = document.getElementById('tabSingle');
    const tCampaign = document.getElementById('tabCampaign');

    const activeClass   = ['bg-white', 'shadow', 'text-slate-800'];
    const inactiveClass = ['text-slate-500'];

    if (mode === 'single') {
        single.classList.remove('hidden');
        campaign.classList.add('hidden');
        tSingle.classList.add(...activeClass);
        tSingle.classList.remove(...inactiveClass);
        tCampaign.classList.remove(...activeClass);
        tCampaign.classList.add(...inactiveClass);
    } else {
        campaign.classList.remove('hidden');
        single.classList.add('hidden');
        tCampaign.classList.add(...activeClass);
        tCampaign.classList.remove(...inactiveClass);
        tSingle.classList.remove(...activeClass);
        tSingle.classList.add(...inactiveClass);
    }
}
// initialise active tab styling
document.addEventListener('DOMContentLoaded', function () {
    const tSingle = document.getElementById('tabSingle');
    if (tSingle) {
        tSingle.classList.add('bg-white', 'shadow', 'text-slate-800');
        tSingle.classList.remove('text-slate-500');
    }
});
</script>

<!-- Reveal API Key Modal -->
<div id="revealBackdrop" class="fixed inset-0 bg-black/30 backdrop-blur-sm hidden z-40"></div>
<div id="revealModal" class="fixed inset-0 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white/80 backdrop-blur-lg rounded-2xl border border-white/20 shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between p-4 border-b">
            <h3 class="text-lg font-semibold">View API Key</h3>
            <button id="revealClose" class="text-gray-500 hover:text-gray-700" aria-label="Close">✕</button>
        </div>
        <form id="revealForm" class="p-4">
            <label for="confirmPassword" class="block text-sm text-gray-700 mb-2">Enter your password to proceed</label>
            <input type="password" id="confirmPassword" class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:border-transparent mb-4" placeholder="Your password" required>
            <div class="flex gap-2 justify-end">
                <button type="button" class="px-4 py-2 rounded-lg bg-gray-200 hover:bg-gray-300" onclick="document.getElementById('revealClose').click()">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-lg btn-primary shadow-lg shadow-indigo-200">Verify</button>
            </div>
        </form>
        <div id="revealResult" class="hidden p-4 border-t">
            <label class="block text-sm text-gray-700 mb-2">API Key</label>
            <div class="flex items-center gap-2">
                <input id="apiKeyValue" type="password" class="flex-1 px-3 py-2 border border-slate-300 rounded-lg" readonly>
                <button id="toggleApiVisibility" class="px-3 py-2 rounded-lg bg-gray-200 hover:bg-gray-300">Show</button>
                <button id="copyApiKey" class="px-3 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white shadow-lg shadow-green-200">Copy</button>
            </div>
            <p class="text-xs text-gray-500 mt-2">For security, the value will be hidden again when you close this dialog.</p>
        </div>
    </div>
    </div>



<?php include 'templates/footer.php'; ?>