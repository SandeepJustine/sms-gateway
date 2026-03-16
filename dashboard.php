<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'config/constants.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Get the current user's balance and info
$stmt = $pdo->prepare("SELECT sms_balance, api_key, sender_id FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$balance = $user['sms_balance'];
$api_key = $user['api_key'];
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

<div class="space-y-6">
    <!-- Page header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h2 class="text-2xl md:text-3xl font-bold">Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?> 👋</h2>
            <p class="text-gray-600">Here's a quick look at your SMS activity</p>
        </div>
        <div class="flex gap-2">
            <a href="report.php" class="px-3 py-2 rounded border text-gray-700 hover:bg-gray-50">View Reports</a>
            <a href="analytics.php" class="px-3 py-2 rounded btn-primary">Analytics</a>
        </div>
    </div>

    <div class="space-y-8">
        <div>
                <h2 class="text-sm font-semibold text-slate-500 tracking-wide uppercase mb-3">Quick Stats</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Sent -->
                        <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5 hover:shadow-md hover:-translate-y-0.5 transition">
                                <div class="flex items-center gap-2">
                                    <div class="p-2 rounded-lg bg-blue-100 text-blue-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M2.003 5.884 11.3 10.6c.46.23 1.003.23 1.463 0l9.296-4.716A2 2 0 0 0 20.58 3H3.42a2 2 0 0 0-1.417 2.884Z"/><path d="M22 8.118l-9.3 4.716a3 3 0 0 1-2.7 0L.7 8.118A2.002 2.002 0 0 0 0 9.882V17a2 2 0 0 0 2 2h20a2 2 0 0 0 2-2V9.882a2.002 2.002 0 0 0-.7-1.764Z"/></svg>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Sent (30 days)</p>
                                        <p class="text-2xl font-bold text-custom-primary"><?php echo number_format((int)($stats['sent_count'] ?? 0)); ?></p>
                                    </div>
                                </div>
                        </div>
                        <!-- Failed -->
                        <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5 hover:shadow-md hover:-translate-y-0.5 transition">
                                <div class="flex items-center gap-2">
                                    <div class="p-2 rounded-lg bg-red-100 text-red-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 1 0 10 10A10.011 10.011 0 0 0 12 2Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Failed (30 days)</p>
                                        <p class="text-2xl font-bold text-red-700"><?php echo number_format((int)($stats['failed_count'] ?? 0)); ?></p>
                                    </div>
                                </div>
                        </div>
                        <!-- Unique Recipients -->
                        <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5 hover:shadow-md hover:-translate-y-0.5 transition">
                                <div class="flex items-center gap-2">
                                    <div class="p-2 rounded-lg bg-green-100 text-green-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a5 5 0 1 0-5-5 5.006 5.006 0 0 0 5 5Zm0 2c-4.337 0-8 2.21-8 4.933V21h16v-2.067C20 16.21 16.337 14 12 14Z"/></svg>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Unique Recipients (30 days)</p>
                                        <p class="text-2xl font-bold text-green-700"><?php echo number_format((int)($unique['unique_recipients'] ?? 0)); ?></p>
                                    </div>
                                </div>
                        </div>
                        <!-- Total Cost -->
                        <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5 hover:shadow-md hover:-translate-y-0.5 transition">
                                <div class="flex items-center gap-2">
                                    <div class="p-2 rounded-lg bg-indigo-100 text-indigo-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 1a11 11 0 1 0 11 11A11.013 11.013 0 0 0 12 1Zm1 17h-2v-2H8v-2h3v-2H9a3 3 0 0 1 0-6h1V4h2v2h3v2h-3v2h2a3 3 0 0 1 0 6h-1Z"/></svg>
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500">Total Cost (30 days)</p>
                                        <p class="text-2xl font-bold text-custom-primary"><?php echo number_format((float)($stats['total_cost'] ?? 0), 2); ?></p>
                                    </div>
                                </div>
                        </div>
                </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-12 md:items-start gap-8">
            <div class="md:col-span-8 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">Send SMS</h3>
                        <form id="sendSmsForm" class="space-y-4">
                <div class="mb-4">
                    <label for="recipient" class="block text-gray-700">Recipient Phone Number</label>
                          <input type="text" id="recipient" name="recipient" required
                              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:border-transparent"
                           placeholder="e.g. +1234567890">
                </div>
                <div class="mb-4">
                    <label for="message" class="block text-gray-700">Message</label>
                    <textarea id="message" name="message" rows="4" required
                              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:border-transparent"
                              placeholder="Type your message here..."></textarea>
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-sm text-gray-600">
                                            <span id="charCount">0 / <?php echo MAX_SMS_LENGTH; ?> chars</span>
                                            <span id="unitCount" class="px-2 py-1 rounded bg-gray-100">Units: 0</span>
                                            <span id="costEstimate" class="px-2 py-1 rounded bg-gray-100">Est. Cost: 0</span>
                                            <label class="inline-flex items-center gap-2">
                                                <input type="checkbox" id="unicode" name="unicode" class="form-checkbox">
                                                <span>Unicode</span>
                                            </label>
                    </div>
                </div>
                <button type="submit" class="btn-primary py-3 px-6 rounded-lg shadow-lg shadow-indigo-200 hover:-translate-y-0.5 transition">
                    Send SMS
                </button>
            </form>
            </div>
                        <div class="md:col-span-3 self-start bg-white rounded-2xl border border-slate-200 p-0 shadow-sm shadow-slate-900/5 overflow-hidden">
                            <div class="h-1.5 bg-gradient-to-r from-[var(--primary-color)] to-[var(--secondary-color)]"></div>
                            <div class="p-6">
                                <h3 class="text-xl font-bold mb-3">Account Balance</h3>
                                <div class="grid grid-cols-1 gap-4">
                                    <div>
                                        <p id="smsBalanceValue" class="text-3xl font-bold text-custom-primary"><?php echo number_format((float)$balance, 0); ?></p>
                                        <p class="text-gray-600">SMS remaining</p>
                                    </div>
                                    <div class="flex justify-end">
                                        <button id="topUpBtn" type="button" class="btn-primary text-white px-5 py-2 rounded-lg shadow-lg shadow-indigo-200 hover:-translate-y-0.5 transition w-full sm:w-auto">Request Top-Up</button>
                                    </div>
                                </div>
                            </div>
                        </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">Recent SMS Logs</h3>
            <div class="overflow-x-auto">
            <table class="min-w-full table-auto text-sm md:text-base mb-4">
                <thead>
                    <tr class="bg-gray-100">
                        <th class="px-4 py-2">Recipient</th>
                        <th class="px-4 py-2">Message</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="border px-4 py-2 break-all"><?php echo htmlspecialchars($log['recipient']); ?></td>
                        <td class="border px-4 py-2 max-w-xs truncate" title="<?php echo htmlspecialchars($log['message']); ?>"><?php echo htmlspecialchars($log['message']); ?></td>
                                                <td class="border px-4 py-2">
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold ring-1 <?php echo $log['status']==='sent' ? 'bg-green-50 text-green-700 ring-green-600/20' : ($log['status']==='failed' ? 'bg-red-50 text-red-700 ring-red-600/20' : 'bg-yellow-50 text-yellow-700 ring-yellow-600/20'); ?>">
                            <?php echo htmlspecialchars(ucfirst($log['status'])); ?>
                          </span>
                        </td>
                        <td class="border px-4 py-2"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($log['sent_at']))); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">System Metrics</h3>
            <div id="gatewayBalanceSection" class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Gateway Balance</p>
                    <p id="gatewayBalanceValue" class="text-2xl font-bold text-custom-primary">Loading...</p>
                    <p class="text-gray-600 text-sm">Fetched from provider</p>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Local Balance</p>
                    <p id="localBalanceValue" class="text-2xl font-bold text-custom-primary">Loading...</p>
                    <p class="text-gray-600 text-sm">Internal counter</p>
                </div>
            </div>
            <div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Total Messages</p>
                    <p id="metricsTotal" class="text-xl font-semibold">—</p>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Sent</p>
                    <p id="metricsSent" class="text-xl font-semibold text-green-700">—</p>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Failed</p>
                    <p id="metricsFailed" class="text-xl font-semibold text-red-700">—</p>
                </div>
            </div>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Today Sent</p>
                    <p id="metricsTodaySent" class="text-lg font-medium">—</p>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Today Failed</p>
                    <p id="metricsTodayFailed" class="text-lg font-medium">—</p>
                </div>
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-sm shadow-slate-900/5">
                    <p class="text-xs text-gray-500">Delivery Rate (30d)</p>
                    <p id="metricsDelivery30" class="text-lg font-medium">—%</p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm shadow-slate-900/5">
            <h3 class="text-xl font-bold mb-4">API Settings</h3>
            <div class="space-y-4 text-sm md:text-base">
                <div>
                    <label class="block text-gray-700 mb-1"><strong>API Key</strong></label>
                    <div class="flex items-center gap-2">
                        <input id="apiKeyMasked" type="password" value="<?php echo $api_key ? '••••••••••' : 'Not set'; ?>" class="flex-1 px-3 py-2 border border-slate-300 rounded-lg bg-gray-50" disabled>
                        <?php if ($api_key): ?>
                        <button id="revealApiKeyBtn" class="px-3 py-2 rounded-lg btn-primary">View</button>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="mb-2"><strong>Sender ID:</strong> <?php echo $sender_id ? htmlspecialchars($sender_id) : 'Not set'; ?></p>
            </div>
            <br>
            <a href="profile.php" class="bg-green-600 hover:bg-green-700 text-white py-2 px-4 rounded-lg shadow-lg shadow-green-200 hover:-translate-y-0.5 transition">Update Profile</a>
        </div>
    </div>
</div>

<script>
document.getElementById('sendSmsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    formData.append('user_id', <?php echo $_SESSION['user_id']; ?>);
    
    fetch('api/send_sms.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('SMS sent successfully!');
            // Optionally, refresh the page or update the balance and logs
            location.reload();
        } else {
            alert('Failed to send SMS: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('An error occurred.');
    });
});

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