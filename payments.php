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
$stmt = $pdo->prepare("SELECT username, sms_balance, api_key, sender_id FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$username = $user['username'] ?? '';
$balance = (int)($user['sms_balance'] ?? 0);
$api_key = $user['api_key'] ?? '';
$sender_id = $user['sender_id'] ?? '';
$masked_api = mask_api_key($api_key);
?>

<?php include 'templates/header.php'; ?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold">Billing & API Settings</h2>
            <p class="text-gray-600">Manage your API credentials and payments</p>
        </div>
        <div class="text-right">
            <p class="text-sm text-gray-500">SMS Balance</p>
            <p class="text-2xl font-bold text-custom-primary"><?php echo number_format($balance); ?></p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
        <!-- API Settings -->
        <div class="md:col-span-5 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">API Settings</h3>
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 mb-1">API Key</label>
                    <div class="flex items-center gap-2">
                        <input id="apiKeyMasked" type="text" class="flex-1 px-3 py-2 border border-slate-300 rounded-lg bg-gray-50" value="<?php echo htmlspecialchars($masked_api ?: 'Not set'); ?>" readonly>
                        <button id="revealApiKeyBtnPage" class="px-3 py-2 rounded-lg btn-primary">Reveal</button>
                    </div>
                </div>
                <div>
                    <label class="block text-gray-700 mb-1">Sender ID</label>
                    <input id="senderIdInput" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" value="<?php echo htmlspecialchars($sender_id); ?>" placeholder="e.g., TECH265">
                </div>
                <div>
                    <label class="block text-gray-700 mb-1">Update API Key</label>
                    <input id="apiKeyInput" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" value="<?php echo htmlspecialchars($api_key); ?>" placeholder="Paste provider-issued API key">
                    <p class="text-xs text-gray-500 mt-1">Use the key provided by your SMS provider.</p>
                </div>
                <div>
                    <label class="block text-gray-700 mb-1">Confirm Password</label>
                    <input id="confirmPasswordSettings" type="password" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="Your account password"/>
                </div>
                <div class="flex justify-end">
                    <button id="saveApiSettingsBtn" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white shadow-lg shadow-green-200">Save Settings</button>
                </div>
            </div>
        </div>

        <!-- Payments / Top-Up -->
        <div class="md:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">Purchase SMS</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm text-gray-700 mb-1">Number of SMS</label>
                    <input type="number" min="1" step="1" id="purchaseQty" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="e.g., 500">
                    <p class="text-xs text-gray-500 mt-2">Unit price: <span id="purchaseUnitPrice" class="font-semibold text-custom-primary"></span></p>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                    <p class="text-xs text-gray-500">Estimated Total Cost</p>
                    <p id="purchaseTotalCost" class="text-lg font-semibold text-custom-primary">—</p>
                </div>
            </div>
            <div class="mt-4">
                <p class="text-sm font-semibold mb-2">Payment Method</p>
                <div class="space-y-2">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="purchase_method" value="mobile" class="form-radio" checked>
                        <span>Mobile Money</span>
                    </label>
                    <div id="mobileFields" class="pl-6 space-y-2">
                        <label class="block text-sm text-gray-700">Mobile Number</label>
                        <input id="mobileNumber" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="e.g., +265XXXXXXXXX">
                    </div>
                    <label class="flex items-center gap-2 mt-3">
                        <input type="radio" name="purchase_method" value="bank" class="form-radio">
                        <span>Bank Transfer</span>
                    </label>
                    <div id="bankFields" class="pl-6 space-y-2 hidden">
                        <label class="block text-sm text-gray-700">Reference / Notes</label>
                        <input id="bankReference" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="Your transfer reference">
                    </div>
                </div>
                <p class="text-xs text-gray-500 mt-2">The estimated total cost will be used as the payment amount.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                    <div>
                        <label class="block text-sm text-gray-700 mb-1">Reference Number (optional)</label>
                        <input id="purchaseRef" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="e.g., 1020XDFS76GS777">
                    </div>
                    <div>
                        <label class="block text-sm text-gray-700 mb-1">Transaction Description (optional)</label>
                        <input id="purchaseDesc" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="e.g., Samsung 85inch TV purchase">
                    </div>
                </div>
            </div>
            <div class="mt-4 flex justify-end">
                <button id="initiatePurchaseBtn" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white shadow-lg shadow-green-200">Make Payment</button>
            </div>
        </div>
    </div>

    <!-- RTP Payment Details -->
    <div id="rtpDetailsCard" class="mt-6 hidden bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
        <h3 class="text-xl font-bold mb-3">Payment Instructions</h3>
        <p class="text-sm text-gray-600">Use the timed account number below to complete your mobile money payment before it expires.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-3">
            <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                <p class="text-xs text-gray-500">Timed Account Number</p>
                <div class="flex items-center gap-2">
                    <p id="rtpTAN" class="text-lg font-semibold">—</p>
                    <button id="copyTANBtn" class="px-2 py-1 rounded bg-gray-200 hover:bg-gray-300 text-sm">Copy</button>
                </div>
            </div>
            <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                <p class="text-xs text-gray-500">Expires At</p>
                <p id="rtpExpiry" class="text-lg font-semibold">—</p>
            </div>
            <div class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                <p class="text-xs text-gray-500">Reference</p>
                <p id="rtpReference" class="text-lg font-semibold">—</p>
            </div>
        </div>
        <p id="rtpInstructionText" class="text-sm text-gray-800"></p>
        <div class="mt-3 flex gap-2">
            <button id="rtpCheckStatusBtn" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm">Check Status Now</button>
            <span id="rtpStatusText" class="text-sm text-gray-600">Awaiting payment confirmation…</span>
        </div>
    </div>

    <!-- OneKhusa Environment, Token & Connectors (uses config/config.php) -->
    <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
        <div class="md:col-span-12 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">Payment Provider (OneKhusa)</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 mb-1">Environment</label>
                    <select id="khusaEnv" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        <option value="sandbox" selected>Sandbox</option>
                        <option value="live">Live</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <p class="text-xs text-gray-500">Credentials are loaded from config/config.php. No manual entry required.</p>
                </div>
            </div>
            <div class="mt-4 flex gap-2 justify-end">
                <button id="getKhusaTokenBtn" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white">Get Access Token</button>
            </div>
            <div class="mt-4 p-3 rounded-xl bg-gray-50 border border-slate-200">
                <p class="text-xs text-gray-500">Access Token</p>
                <p id="khusaTokenOut" class="text-sm break-all">—</p>
                <p id="khusaTokenMeta" class="text-xs text-gray-500 mt-1">Expires: —</p>
            </div>
            <div class="mt-6">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-lg font-semibold">Available Connectors</h4>
                    <button id="getConnectorsBtn" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white">Fetch Connectors</button>
                </div>
                <div id="connectorsContainer" class="p-3 rounded-xl bg-gray-50 border border-slate-200">
                    <div id="connectorsStatus" class="text-sm text-gray-500">No data yet.</div>
                    <ul id="connectorsList" class="mt-2 space-y-1"></ul>
                </div>
            </div>
        </div>
    </div>

    <!-- History -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
        <h3 class="text-xl font-bold mb-4">Transaction History</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full table-auto text-sm md:text-base">
                <thead>
                    <tr class="bg-gray-100">
                        <th class="px-4 py-2">Type</th>
                        <th class="px-4 py-2">Amount</th>
                        <th class="px-4 py-2">Prev Balance</th>
                        <th class="px-4 py-2">New Balance</th>
                        <th class="px-4 py-2">Description</th>
                        <th class="px-4 py-2">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    try {
                        $hist = $pdo->prepare("SELECT transaction_type, amount, previous_balance, new_balance, description, created_at FROM balance_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
                        $hist->execute([$_SESSION['user_id']]);
                        $rows = $hist->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($rows as $row) {
                            echo '<tr>';
                            echo '<td class="border px-4 py-2">' . htmlspecialchars($row['transaction_type']) . '</td>';
                            echo '<td class="border px-4 py-2">' . number_format((float)$row['amount'], 2) . '</td>';
                            echo '<td class="border px-4 py-2">' . number_format((float)$row['previous_balance'], 2) . '</td>';
                            echo '<td class="border px-4 py-2">' . number_format((float)$row['new_balance'], 2) . '</td>';
                            echo '<td class="border px-4 py-2">' . htmlspecialchars($row['description'] ?? '') . '</td>';
                            echo '<td class="border px-4 py-2">' . htmlspecialchars($row['created_at']) . '</td>';
                            echo '</tr>';
                        }
                    } catch (Exception $e) {
                        echo '<tr><td class="px-4 py-2" colspan="6">Unable to load history.</td></tr>';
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

    // Toggle payment fields
    function toggleFields(){
        const method = document.querySelector('input[name="purchase_method"]:checked')?.value || 'mobile';
        document.getElementById('mobileFields').classList.toggle('hidden', method !== 'mobile');
        document.getElementById('bankFields').classList.toggle('hidden', method !== 'bank');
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

    // Initiate purchase (OneKhusa RTP for mobile)
    const purchaseBtn = document.getElementById('initiatePurchaseBtn');
    purchaseBtn && purchaseBtn.addEventListener('click', async function(){
        const qty = parseInt(document.getElementById('purchaseQty').value || '0', 10) || 0;
        if (!qty || qty <= 0) { alert('Please enter a valid SMS quantity.'); return; }
        const amount = qty * RATE;
        const method = document.querySelector('input[name="purchase_method"]:checked')?.value || 'mobile';
        const mobile = document.getElementById('mobileNumber').value.trim();
        const bankRef = document.getElementById('bankReference').value.trim();
        const referenceNumber = (document.getElementById('purchaseRef').value || '').trim();
        const transactionDescription = (document.getElementById('purchaseDesc').value || '').trim();
        const meta = { mobile_number: mobile || null, bank_reference: bankRef || null };
        const env = document.getElementById('khusaEnv').value || 'sandbox';
        if (method !== 'mobile') { alert('Bank transfer not supported yet. Please use Mobile Money.'); return; }
        try {
            const r = await fetch('api/onekhusa_initiate_payment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ amount: amount, sms_quantity: qty, payment_method: method, meta: meta, environment: env, referenceNumber: referenceNumber, description: transactionDescription })
            });
            const data = await r.json();
            if (data.success) {
                // Show RTP details with customer instruction
                const card = document.getElementById('rtpDetailsCard');
                card.classList.remove('hidden');
                const tan = data.timed_account_number || '—';
                const exp = data.expiry_date || '';
                const expMins = data.expiry_in_minutes || 15;
                document.getElementById('rtpTAN').textContent = tan;
                document.getElementById('rtpExpiry').textContent = exp || (expMins + ' minutes');
                document.getElementById('rtpReference').textContent = data.reference || '—';
                const instruction = `Pay MWK ${amount.toFixed(2)} using your preferred bank or mobile money platform and enter TAN: ${tan} within ${expMins} minutes.`;
                document.getElementById('rtpInstructionText').textContent = instruction;
                // Persist details for manual status check
                card.dataset.reference = data.reference || '';
                card.dataset.environment = env;
                card.dataset.qty = String(qty);
                card.dataset.amount = String(amount);
            } else {
                alert(data.message || 'Payment initiation failed');
            }
        } catch (e) { alert('Network error'); }
    });

    // Copy TAN
    const copyBtn = document.getElementById('copyTANBtn');
    copyBtn && copyBtn.addEventListener('click', async function(){
        const tan = document.getElementById('rtpTAN').textContent;
        try { await navigator.clipboard.writeText(tan); alert('Timed Account Number copied'); }
        catch (e) { alert('Copy failed'); }
    });

    // Get OneKhusa access token (from config)
    const getTokenBtn = document.getElementById('getKhusaTokenBtn');
    getTokenBtn && getTokenBtn.addEventListener('click', async function(){
        const env = document.getElementById('khusaEnv').value;
        try {
            const r = await fetch('api/onekhusa_get_access_token.php?env=' + encodeURIComponent(env));
            const data = await r.json();
            if (data.success) {
                document.getElementById('khusaTokenOut').textContent = data.access_token || '—';
                const exp = data.expires_at || data.expires_in || '—';
                document.getElementById('khusaTokenMeta').textContent = 'Expires: ' + exp;
                // Persist token for manual checks
                const card = document.getElementById('rtpDetailsCard');
                if (card) { card.dataset.access_token = data.access_token || ''; }
            } else {
                alert(data.message || 'Failed to get token');
            }
        } catch (e) { alert('Network error'); }
    });

    // No manual credential fields; env changes affect which base URL is used server-side.
    // Manual Check Status for RTP (reads dataset from card)
    const rtpCheckBtn = document.getElementById('rtpCheckStatusBtn');
    rtpCheckBtn && rtpCheckBtn.addEventListener('click', async function(){
        const card = document.getElementById('rtpDetailsCard');
        const ref = card.dataset.reference || '';
        const env = card.dataset.environment || (document.getElementById('khusaEnv').value || 'sandbox');
        const qty = parseInt(card.dataset.qty || '0', 10) || 0;
        const amount = parseFloat(card.dataset.amount || '0') || 0;
        const accessToken = card.dataset.access_token || '';
        const statusText = document.getElementById('rtpStatusText');
        if (!ref) { statusText.textContent = 'No reference found yet.'; return; }
        statusText.textContent = 'Checking payment status…';
        try {
            const r = await fetch('api/onekhusa_check_transaction.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ reference: ref, environment: env, sms_quantity: qty, amount: amount, access_token: accessToken })
            });
            const data = await r.json();
            if (data.success) { statusText.textContent = 'Payment confirmed. Updating balance…'; location.reload(); }
            else { statusText.textContent = 'Still awaiting payment confirmation…'; }
        } catch (e) { statusText.textContent = 'Status check failed'; }
    });

    // Fetch connectors
    const getConnectorsBtn = document.getElementById('getConnectorsBtn');
    getConnectorsBtn && getConnectorsBtn.addEventListener('click', async function(){
        const env = document.getElementById('khusaEnv').value;
        const statusEl = document.getElementById('connectorsStatus');
        const listEl = document.getElementById('connectorsList');
        statusEl.textContent = 'Loading...';
        listEl.innerHTML = '';
        try {
            const r = await fetch('api/onekhusa_get_connectors.php?env=' + encodeURIComponent(env));
            const data = await r.json();
            if (data.success && Array.isArray(data.connectors)) {
                statusEl.textContent = 'Fetched ' + data.connectors.length + ' connectors';
                data.connectors.forEach(c => {
                    const li = document.createElement('li');
                    const name = c.name || c.connectorName || c.displayName || 'Unnamed';
                    const code = c.code || c.connectorCode || '';
                    li.textContent = code ? (name + ' (' + code + ')') : name;
                    listEl.appendChild(li);
                });
            } else {
                statusEl.textContent = 'Failed: ' + (data.message || 'Unknown error');
            }
        } catch (e) {
            statusEl.textContent = 'Network error';
        }
    });
});
</script>

<?php include 'templates/footer.php'; ?>
