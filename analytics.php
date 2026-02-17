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

<div class="space-y-8">
  <!-- Gateway Balance & Metrics -->
  <div class="bg-white p-6 rounded-lg shadow-lg">
    <h3 class="text-xl font-bold mb-4">Gateway Balance & Metrics</h3>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-6">
      <div class="p-4 rounded-xl border bg-gray-50">
        <p class="text-xs text-gray-500">Gateway Balance</p>
        <p id="ga_gatewayBalanceValue" class="text-2xl font-bold text-indigo-700">Loading...</p>
        <p class="text-gray-600 text-sm">Fetched from provider</p>
      </div>
      <div class="p-4 rounded-xl border bg-gray-50">
        <p class="text-xs text-gray-500">Local Balance</p>
        <p id="ga_localBalanceValue" class="text-2xl font-bold text-blue-700">Loading...</p>
        <p class="text-gray-600 text-sm">Internal counter</p>
      </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="p-4 rounded-xl border">
        <p class="text-xs text-gray-500">Total Messages</p>
        <p id="ga_metricsTotal" class="text-xl font-semibold">—</p>
      </div>
      <div class="p-4 rounded-xl border">
        <p class="text-xs text-gray-500">Sent</p>
        <p id="ga_metricsSent" class="text-xl font-semibold text-green-700">—</p>
      </div>
      <div class="p-4 rounded-xl border">
        <p class="text-xs text-gray-500">Failed</p>
        <p id="ga_metricsFailed" class="text-xl font-semibold text-red-700">—</p>
      </div>
    </div>
    <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="p-4 rounded-xl border bg-white">
        <p class="text-xs text-gray-500">Today Sent</p>
        <p id="ga_metricsTodaySent" class="text-lg font-medium">—</p>
      </div>
      <div class="p-4 rounded-xl border bg-white">
        <p class="text-xs text-gray-500">Today Failed</p>
        <p id="ga_metricsTodayFailed" class="text-lg font-medium">—</p>
      </div>
      <div class="p-4 rounded-xl border bg-white">
        <p class="text-xs text-gray-500">Delivery Rate (30d)</p>
        <p id="ga_metricsDelivery30" class="text-lg font-medium">—%</p>
      </div>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
  <div class="bg-white p-6 rounded-lg shadow-lg">
    <h3 class="text-xl font-bold mb-4">Daily SMS Sent vs Failed (30 days)</h3>
    <div class="relative h-64 sm:h-80">
      <canvas id="chartDaily" class="absolute inset-0"></canvas>
    </div>
  </div>
  <div class="bg-white p-6 rounded-lg shadow-lg">
    <h3 class="text-xl font-bold mb-4">Status Breakdown (30 days)</h3>
    <div class="relative h-64 sm:h-80">
      <canvas id="chartStatus" class="absolute inset-0"></canvas>
    </div>
  </div>
  <div class="bg-white p-6 rounded-lg shadow-lg md:col-span-2">
    <h3 class="text-xl font-bold mb-4">Daily Cost (30 days)</h3>
    <div class="relative h-64 sm:h-80">
      <canvas id="chartCostDaily" class="absolute inset-0"></canvas>
    </div>
  </div>
  <div class="bg-white p-6 rounded-lg shadow-lg md:col-span-2">
    <h3 class="text-xl font-bold mb-4">Cost by Status (30 days)</h3>
    <div class="relative h-64 sm:h-80">
      <canvas id="chartCostStatus" class="absolute inset-0"></canvas>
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
