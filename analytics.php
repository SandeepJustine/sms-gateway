<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Build datasets for last 30 days
function fetchRows($pdo, $sql, $params) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Dates helper: ensure we have labels for each day
$labels = [];
for ($i = 29; $i >= 0; $i--) {
    $labels[] = date('Y-m-d', strtotime("-{$i} days"));
}

// Daily sent
$rowsSent = fetchRows($pdo, "SELECT DATE(sent_at) AS d, COUNT(*) AS c FROM sms_logs WHERE user_id = ? AND status = 'sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(sent_at)", [$user_id]);
$mapSent = [];
foreach ($rowsSent as $r) { $mapSent[$r['d']] = (int)$r['c']; }
$dailySent = array_map(fn($d) => $mapSent[$d] ?? 0, $labels);

// Daily failed
$rowsFailed = fetchRows($pdo, "SELECT DATE(sent_at) AS d, COUNT(*) AS c FROM sms_logs WHERE user_id = ? AND status = 'failed' AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(sent_at)", [$user_id]);
$mapFailed = [];
foreach ($rowsFailed as $r) { $mapFailed[$r['d']] = (int)$r['c']; }
$dailyFailed = array_map(fn($d) => $mapFailed[$d] ?? 0, $labels);

// Status breakdown (last 30 days)
$rowsStatus = fetchRows($pdo, "SELECT status, COUNT(*) AS c FROM sms_logs WHERE user_id = ? AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY status", [$user_id]);
$statusLabels = [];
$statusCounts = [];
foreach ($rowsStatus as $r) { $statusLabels[] = $r['status']; $statusCounts[] = (int)$r['c']; }

// Cost per day (last 30 days)
$rowsCostDaily = fetchRows($pdo, "SELECT DATE(sent_at) AS d, SUM(cost) AS s FROM sms_logs WHERE user_id = ? AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(sent_at)", [$user_id]);
$mapCost = [];
foreach ($rowsCostDaily as $r) { $mapCost[$r['d']] = (float)$r['s']; }
$dailyCost = array_map(fn($d) => isset($mapCost[$d]) ? (float)$mapCost[$d] : 0.0, $labels);

// Cost by status (last 30 days)
$rowsCostStatus = fetchRows($pdo, "SELECT status, SUM(cost) AS s FROM sms_logs WHERE user_id = ? AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY status", [$user_id]);
$costStatusLabels = [];
$costStatusValues = [];
foreach ($rowsCostStatus as $r) { $costStatusLabels[] = $r['status']; $costStatusValues[] = (float)$r['s']; }

include 'templates/header.php';
?>

<div class="space-y-8 pb-10">

  <!-- Page Hero -->
  <div class="relative overflow-hidden rounded-2xl p-6 md:p-8" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
    <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 50%, white 1px, transparent 1px), radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 40px 40px;"></div>
    <div class="relative flex flex-col md:flex-row md:items-center md:justify-between gap-4">
      <div>
        <p class="text-white/70 text-xs font-bold uppercase tracking-widest mb-1">Insights</p>
        <h2 class="text-2xl md:text-3xl font-extrabold text-white">Analytics</h2>
        <p class="text-white/60 text-sm mt-0.5">30-day SMS performance &amp; cost overview</p>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/15 border border-white/25 text-white/80 text-xs font-semibold">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
          Live data
        </span>
      </div>
    </div>
  </div>

  <!-- Balance Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div class="relative overflow-hidden rounded-2xl p-6" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
      <div class="absolute -top-4 -right-4 w-24 h-24 rounded-full bg-white/10"></div>
      <p class="text-white/70 text-xs font-bold uppercase tracking-widest mb-1">Gateway Balance</p>
      <p id="ga_gatewayBalanceValue" class="text-4xl font-extrabold text-white">…</p>
      <p class="text-white/50 text-xs mt-1">Fetched from provider</p>
    </div>
    <div class="relative overflow-hidden rounded-2xl p-6 bg-white border border-slate-200 shadow-sm">
      <div class="absolute -top-4 -right-4 w-24 h-24 rounded-full" style="background: color-mix(in srgb, var(--primary-color) 8%, transparent);"></div>
      <p class="text-slate-400 text-xs font-bold uppercase tracking-widest mb-1">Local Balance</p>
      <p id="ga_localBalanceValue" class="text-4xl font-extrabold text-custom-primary">…</p>
      <p class="text-slate-400 text-xs mt-1">Internal counter</p>
    </div>
  </div>

  <!-- Metrics Grid -->
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit" style="background: color-mix(in srgb, var(--primary-color) 10%, transparent);">
        <svg class="w-4 h-4" style="color: var(--primary-color);" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total</p>
      <p id="ga_metricsTotal" class="text-2xl font-extrabold text-slate-800">—</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit bg-emerald-50">
        <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sent</p>
      <p id="ga_metricsSent" class="text-2xl font-extrabold text-emerald-600">—</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit bg-red-50">
        <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Failed</p>
      <p id="ga_metricsFailed" class="text-2xl font-extrabold text-red-600">—</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit bg-blue-50">
        <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m8.66-10h-1M4.34 12h-1m15.07-6.07l-.71.71M5.64 18.36l-.71.71M18.36 18.36l-.71-.71M5.64 5.64l-.71-.71"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Today Sent</p>
      <p id="ga_metricsTodaySent" class="text-2xl font-extrabold text-blue-600">—</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit bg-amber-50">
        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Today Failed</p>
      <p id="ga_metricsTodayFailed" class="text-2xl font-extrabold text-amber-600">—</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-2">
      <div class="p-2 rounded-lg w-fit bg-violet-50">
        <svg class="w-4 h-4 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
      </div>
      <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Delivery (30d)</p>
      <p id="ga_metricsDelivery30" class="text-2xl font-extrabold text-violet-600">—%</p>
    </div>
  </div>

  <!-- Charts Grid -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
        <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
          <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-800">Daily SMS Activity</h3>
          <p class="text-xs text-slate-400">Sent vs Failed &mdash; last 30 days</p>
        </div>
      </div>
      <div class="p-5">
        <div class="relative h-64 sm:h-72"><canvas id="chartDaily" class="absolute inset-0"></canvas></div>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
        <div class="p-2 rounded-lg shrink-0 bg-violet-50">
          <svg class="h-4 w-4 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-800">Status Breakdown</h3>
          <p class="text-xs text-slate-400">Distribution by status &mdash; last 30 days</p>
        </div>
      </div>
      <div class="p-5">
        <div class="relative h-64 sm:h-72"><canvas id="chartStatus" class="absolute inset-0"></canvas></div>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden md:col-span-2">
      <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
        <div class="p-2 rounded-lg shrink-0 bg-indigo-50">
          <svg class="h-4 w-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-800">Daily Cost Trend</h3>
          <p class="text-xs text-slate-400">Spend per day &mdash; last 30 days</p>
        </div>
      </div>
      <div class="p-5">
        <div class="relative h-64 sm:h-72"><canvas id="chartCostDaily" class="absolute inset-0"></canvas></div>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden md:col-span-2">
      <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
        <div class="p-2 rounded-lg shrink-0 bg-emerald-50">
          <svg class="h-4 w-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-800">Cost by Status</h3>
          <p class="text-xs text-slate-400">Total spend grouped by delivery status &mdash; last 30 days</p>
        </div>
      </div>
      <div class="p-5">
        <div class="relative h-64 sm:h-72"><canvas id="chartCostStatus" class="absolute inset-0"></canvas></div>
      </div>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const labels = <?php echo json_encode($labels); ?>;
const dailySent = <?php echo json_encode($dailySent); ?>;
const dailyFailed = <?php echo json_encode($dailyFailed); ?>;
const statusLabels = <?php echo json_encode($statusLabels); ?>;
const statusCounts = <?php echo json_encode($statusCounts); ?>;
const dailyCost = <?php echo json_encode($dailyCost); ?>;
const costStatusLabels = <?php echo json_encode($costStatusLabels); ?>;
const costStatusValues = <?php echo json_encode($costStatusValues); ?>;

// Line chart: daily sent vs failed
new Chart(document.getElementById('chartDaily'), {
  type: 'line',
  data: {
    labels,
    datasets: [
      { label: 'Sent', data: dailySent, borderColor: '#3B82F6', backgroundColor: 'rgba(59,130,246,0.2)', tension: 0.25 },
      { label: 'Failed', data: dailyFailed, borderColor: '#EF4444', backgroundColor: 'rgba(239,68,68,0.2)', tension: 0.25 }
    ]
  },
  options: { responsive: true, maintainAspectRatio: false, scales: { x: { ticks: { maxRotation: 0, autoSkip: true } } } }
});

// Pie chart: status breakdown
new Chart(document.getElementById('chartStatus'), {
  type: 'pie',
  data: {
    labels: statusLabels,
    datasets: [{ data: statusCounts, backgroundColor: ['#3B82F6','#F59E0B','#EF4444','#10B981','#6366F1','#14B8A6'] }]
  },
  options: { responsive: true, maintainAspectRatio: false }
});

// Line chart: daily cost
new Chart(document.getElementById('chartCostDaily'), {
  type: 'line',
  data: { labels, datasets: [{ label: 'Cost', data: dailyCost, borderColor: '#6366F1', backgroundColor: 'rgba(99,102,241,0.2)', tension: 0.25 }] },
  options: { responsive: true, maintainAspectRatio: false, scales: { y: { ticks: { callback: (v) => v.toFixed(2) } } } }
});

// Bar chart: cost by status
new Chart(document.getElementById('chartCostStatus'), {
  type: 'bar',
  data: { labels: costStatusLabels, datasets: [{ label: 'Cost', data: costStatusValues, backgroundColor: '#10B981' }] },
  options: { responsive: true, maintainAspectRatio: false }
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
      const gb = document.getElementById('ga_gatewayBalanceValue');
      const lb = document.getElementById('ga_localBalanceValue');
      gb && (gb.textContent = fmt(data.gateway_balance));
      lb && (lb.textContent = fmt(data.local_balance));

      const total = document.getElementById('ga_metricsTotal');
      const sent = document.getElementById('ga_metricsSent');
      const failed = document.getElementById('ga_metricsFailed');
      const tSent = document.getElementById('ga_metricsTodaySent');
      const tFail = document.getElementById('ga_metricsTodayFailed');
      const d30 = document.getElementById('ga_metricsDelivery30');

      total && (total.textContent = fmt(data.messages?.total));
      sent && (sent.textContent = fmt(data.messages?.sent));
      failed && (failed.textContent = fmt(data.messages?.failed));
      tSent && (tSent.textContent = fmt(data.messages?.today?.sent));
      tFail && (tFail.textContent = fmt(data.messages?.today?.failed));
      d30 && (d30.textContent = `${fmt(data.messages?.last_30_days?.delivery_rate_percent)}%`);
    })
    .catch(err => {
      console.error('Balance load error:', err);
      const gb = document.getElementById('ga_gatewayBalanceValue');
      const lb = document.getElementById('ga_localBalanceValue');
      gb && (gb.textContent = 'Error');
      lb && (lb.textContent = 'Error');
    });
});
</script>

<?php include 'templates/footer.php'; ?>
