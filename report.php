<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/analytics.php';

if (!isLoggedIn()) {
    header("Location: login.php");
    exit();
}

// Fetch current user theme settings (no auth object in this project)
$stmt = $pdo->prepare("SELECT theme_color, custom_css FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    $user = ['theme_color' => '#4F46E5', 'custom_css' => ''];
}

// Set default period
$period = isset($_GET['period']) ? $_GET['period'] : '30days';
$report_type = isset($_GET['report']) ? $_GET['report'] : 'dashboard';

// Get analytics data
$dashboard_stats = $analytics->getDashboardStats($_SESSION['user_id'], $period);
$predictive_insights = $analytics->getPredictiveInsights($_SESSION['user_id']);

// Logs filters and data
$log_status = isset($_GET['log_status']) ? $_GET['log_status'] : ''; // '', 'sent', 'failed', 'pending'
$log_recipient = isset($_GET['log_recipient']) ? trim($_GET['log_recipient']) : '';
$log_start = isset($_GET['log_start']) ? $_GET['log_start'] : date('Y-m-d', strtotime('-30 days'));
$log_end = isset($_GET['log_end']) ? $_GET['log_end'] : date('Y-m-d');
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Build logs query with filters
$log_conditions = ["user_id = :user_id", "DATE(sent_at) BETWEEN :start_date AND :end_date"]; 
$log_params = [
    ':user_id' => $_SESSION['user_id'],
    ':start_date' => $log_start,
    ':end_date' => $log_end
];
if ($log_status !== '') {
    $log_conditions[] = "status = :status";
    $log_params[':status'] = $log_status;
}
if ($log_recipient !== '') {
    $log_conditions[] = "recipient LIKE :recipient";
    $log_params[':recipient'] = "%" . $log_recipient . "%";
}

$where_clause = implode(' AND ', $log_conditions);

// Count for pagination
$count_sql = "SELECT COUNT(*) AS total FROM sms_logs WHERE $where_clause";
$count_stmt = $pdo->prepare($count_sql);
foreach ($log_params as $k => $v) {
    $count_stmt->bindValue($k, $v);
}
$count_stmt->execute();
$total_rows = (int)$count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = max(1, (int)ceil($total_rows / $per_page));

// Fetch paginated logs
$logs_sql = "SELECT id, recipient, message, status, cost, gateway_response, sent_at
             FROM sms_logs WHERE $where_clause
             ORDER BY sent_at DESC
             LIMIT :limit OFFSET :offset";
$logs_stmt = $pdo->prepare($logs_sql);
foreach ($log_params as $k => $v) {
    $logs_stmt->bindValue($k, $v);
}
$logs_stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$logs_stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$logs_stmt->execute();
$logs_data = $logs_stmt->fetchAll(PDO::FETCH_ASSOC);

// Export filtered logs to CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv' && (isset($_GET['report']) ? $_GET['report'] === 'logs' : true)) {
    $export_sql = "SELECT id, DATE(sent_at) AS date, recipient, status, cost, gateway_response
                   FROM sms_logs WHERE $where_clause ORDER BY sent_at DESC";
    $export_stmt = $pdo->prepare($export_sql);
    foreach ($log_params as $k => $v) { $export_stmt->bindValue($k, $v); }
    $export_stmt->execute();
    $export_rows = $export_stmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = "logs_" . date('Y-m-d_H-i-s') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    if (!empty($export_rows)) {
        fputcsv($out, array_keys($export_rows[0]));
        foreach ($export_rows as $row) { fputcsv($out, $row); }
    } else {
        fputcsv($out, ['No data']);
    }
    fclose($out);
    exit();
}

// Handle report generation
if (isset($_GET['generate'])) {
    $report_params = [
        'months' => isset($_GET['months']) ? (int)$_GET['months'] : 6,
        'start_date' => $_GET['start_date'] ?? null,
        'end_date' => $_GET['end_date'] ?? null
    ];
    
    $report_data = $analytics->generateReport($_SESSION['user_id'], $report_type, $report_params);
    
    if (isset($_GET['export'])) {
        $export_data = $analytics->exportReport($report_data, $_GET['export']);
        
        // Send file to browser
        header('Content-Type: ' . $export_data['mime_type']);
        header('Content-Disposition: attachment; filename="' . $export_data['filename'] . '"');
        echo $export_data['content'];
        exit();
    }
}
?>
<?php include 'templates/header.php'; ?>
<!-- Report page specific assets -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<style>
    :root {
        --primary-color: <?php echo $user['theme_color']; ?>;
    }
    <?php echo $user['custom_css']; ?>
    .heatmap-cell { transition: all 0.3s ease; cursor: pointer; }
    .heatmap-cell:hover { transform: scale(1.1); z-index: 10; }
    .stat-card { backdrop-filter: blur(10px); background: rgba(255, 255, 255, 0.9); }
    .prediction-chart { position: relative; }
    .confidence-bar { height: 4px; border-radius: 2px; margin-top: 4px; }
    .confidence-high { background: linear-gradient(90deg, #10b981, #34d399); }
    .confidence-medium { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
    .confidence-low { background: linear-gradient(90deg, #ef4444, #f87171); }
</style>

<div class="space-y-8 pb-10">

    <!-- Page Hero -->
    <div class="relative overflow-hidden rounded-2xl p-6 md:p-8" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 50%, white 1px, transparent 1px), radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 40px 40px;"></div>
        <div class="relative flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-white/70 text-xs font-bold uppercase tracking-widest mb-1">Reporting</p>
                <h1 class="text-2xl md:text-3xl font-extrabold text-white">Advanced Analytics &amp; Reports</h1>
                <p class="text-white/60 text-sm mt-0.5">Gain insights into your SMS performance and trends</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <!-- Date Range Picker -->
                <input type="text" id="dateRangePicker" class="px-3 py-2 rounded-xl border border-white/25 bg-white/10 text-white placeholder-white/60 text-sm backdrop-blur-sm focus:outline-none focus:ring-2 focus:ring-white/40" placeholder="Date range">
                <!-- Period Selector -->
                <select id="periodSelect" class="px-3 py-2 rounded-xl border border-white/25 bg-white/10 text-white text-sm backdrop-blur-sm focus:outline-none">
                    <option class="text-slate-800" value="7days" <?php echo $period == '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                    <option class="text-slate-800" value="30days" <?php echo $period == '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                    <option class="text-slate-800" value="90days" <?php echo $period == '90days' ? 'selected' : ''; ?>>Last 90 Days</option>
                    <option class="text-slate-800" value="month" <?php echo $period == 'month' ? 'selected' : ''; ?>>This Month</option>
                    <option class="text-slate-800" value="quarter" <?php echo $period == 'quarter' ? 'selected' : ''; ?>>This Quarter</option>
                    <option class="text-slate-800" value="year" <?php echo $period == 'year' ? 'selected' : ''; ?>>This Year</option>
                </select>
                <!-- Export Buttons -->
                <button onclick="exportReport('csv')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-500/90 hover:bg-emerald-500 text-white text-xs font-bold transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    CSV
                </button>
                <button onclick="exportReport('json')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white/15 hover:bg-white/25 border border-white/25 text-white text-xs font-bold transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>
                    JSON
                </button>
                <button onclick="exportReport('pdf')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-red-500/80 hover:bg-red-500 text-white text-xs font-bold transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    PDF
                </button>
            </div>
        </div>
    </div>
                
    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Total SMS Sent</p>
                    <p class="text-3xl font-extrabold text-slate-800"><?php echo number_format($dashboard_stats['sms']['total_sent'] ?? 0); ?></p>
                </div>
                <div class="p-2 rounded-lg shrink-0" style="background: color-mix(in srgb, var(--primary-color) 12%, transparent);">
                    <svg class="w-5 h-5" style="color: var(--primary-color);" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                </div>
            </div>
            <div class="mt-4 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-semibold"><?php echo number_format($dashboard_stats['sms']['delivered'] ?? 0); ?> delivered</span>
                <span class="text-slate-400"><?php echo $dashboard_stats['sms']['delivery_rate'] ?? 0; ?>% rate</span>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Total Cost</p>
                    <p class="text-3xl font-extrabold text-slate-800"><?php echo number_format($dashboard_stats['financial']['total_sms_cost'] ?? 0, 2); ?></p>
                </div>
                <div class="p-2 rounded-lg bg-emerald-50 shrink-0">
                    <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
            <div class="mt-4 text-xs text-slate-400">Avg cost/SMS: <span class="font-semibold text-slate-600"><?php echo $dashboard_stats['financial']['cost_per_sms'] ?? 0; ?></span></div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Unique Recipients</p>
                    <p class="text-3xl font-extrabold text-slate-800"><?php echo number_format($dashboard_stats['sms']['unique_recipients'] ?? 0); ?></p>
                </div>
                <div class="p-2 rounded-lg bg-violet-50 shrink-0">
                    <svg class="w-5 h-5 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
            </div>
            <div class="mt-4 text-xs text-slate-400">Active days: <span class="font-semibold text-slate-600"><?php echo $dashboard_stats['sms']['active_days'] ?? 0; ?></span></div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wide mb-1">Consistency Score</p>
                    <p class="text-3xl font-extrabold text-slate-800"><?php echo $dashboard_stats['performance']['consistency_score'] ?? 0; ?>%</p>
                </div>
                <div class="p-2 rounded-lg bg-amber-50 shrink-0">
                    <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
            </div>
            <div class="mt-4 text-xs text-slate-400">Peak day: <span class="font-semibold text-slate-600"><?php echo number_format($dashboard_stats['performance']['peak_day']['sent'] ?? 0); ?> SMS</span></div>
        </div>
    </div>
            
    <!-- Tab Navigation -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-1.5 flex flex-wrap gap-1">
        <?php
        $tabs = [
            'dashboard'  => ['label' => 'Dashboard',         'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>'],
            'performance'=> ['label' => 'Performance',       'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>'],
            'financial'  => ['label' => 'Financial',         'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>'],
            'predictive' => ['label' => 'Predictive',        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>'],
            'detailed'   => ['label' => 'Detailed Reports',  'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>'],
            'logs'       => ['label' => 'Logs',              'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>'],
        ];
        foreach ($tabs as $key => $tab): ?>
            <button onclick="showTab('<?php echo $key; ?>')" data-tab="<?php echo $key; ?>"
                    class="tab-button flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold transition-all duration-150 <?php echo $report_type == $key ? 'text-white' : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'; ?>"
                    <?php if ($report_type == $key): ?>style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));"<?php endif; ?>>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><?php echo $tab['icon']; ?></svg>
                <?php echo $tab['label']; ?>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Tab Content -->
    <div id="tabContent">
                
                <!-- Dashboard Tab -->
                <div id="dashboardTab" class="tab-pane <?php echo $report_type == 'dashboard' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        <!-- SMS Volume Chart -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">SMS Volume Trends</h3>
                            </div>
                            <div class="p-5 h-80"><canvas id="smsVolumeChart"></canvas></div>
                        </div>
                        <!-- Delivery Rate Chart -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-emerald-50 shrink-0">
                                    <svg class="h-4 w-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Delivery Performance</h3>
                            </div>
                            <div class="p-5 h-80"><canvas id="deliveryChart"></canvas></div>
                        </div>
                        <!-- Heatmap -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-violet-50 shrink-0">
                                    <svg class="h-4 w-4 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"/></svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-slate-800">Sending Heatmap</h3>
                                    <p class="text-xs text-slate-400">Distribution of SMS sends by day and hour</p>
                                </div>
                            </div>
                            <div class="p-5 overflow-x-auto">
                                <div id="heatmapContainer" class="min-w-max"></div>
                            </div>
                        </div>
                        <!-- Top Contacts -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-blue-50 shrink-0">
                                    <svg class="h-4 w-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Top Recipients</h3>
                            </div>
                            <div class="divide-y divide-slate-100">
                                <?php if (!empty($dashboard_stats['top_contacts'])): ?>
                                    <?php foreach ($dashboard_stats['top_contacts'] as $index => $contact): ?>
                                    <div class="flex items-center justify-between px-6 py-3 hover:bg-slate-50 transition-colors">
                                        <div class="flex items-center gap-3">
                                            <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold text-white shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">#<?php echo $index + 1; ?></span>
                                            <div>
                                                <p class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars($contact['recipient']); ?></p>
                                                <p class="text-xs text-slate-400"><?php echo number_format($contact['message_count']); ?> messages</p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-sm font-semibold text-emerald-600"><?php echo number_format($contact['delivered_count']); ?> delivered</p>
                                            <p class="text-xs text-slate-400">Cost: <?php echo number_format($contact['total_cost'], 2); ?></p>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-slate-400 text-sm text-center py-10">No contact data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <!-- Carrier Performance -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-amber-50 shrink-0">
                                    <svg class="h-4 w-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Carrier Performance</h3>
                            </div>
                            <div class="p-6 space-y-4">
                                <?php if (!empty($dashboard_stats['carrier_performance'])): ?>
                                    <?php foreach ($dashboard_stats['carrier_performance'] as $carrier): ?>
                                    <?php $pct = round(($carrier['delivered'] / max(1, $carrier['total_sent'])) * 100, 1); ?>
                                    <div>
                                        <div class="flex justify-between items-center mb-1.5">
                                            <span class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars($carrier['country_prefix']); ?></span>
                                            <div class="flex items-center gap-3">
                                                <span class="text-xs text-slate-400"><?php echo number_format($carrier['total_sent']); ?> sent</span>
                                                <span class="text-sm font-bold text-emerald-600"><?php echo $pct; ?>%</span>
                                            </div>
                                        </div>
                                        <div class="w-full bg-slate-100 rounded-full h-1.5">
                                            <div class="h-1.5 rounded-full" style="width: <?php echo min(100, $pct); ?>%; background: linear-gradient(90deg, #10b981, #059669);"></div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-slate-400 text-sm text-center py-8">No carrier data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Performance Tab -->
                <div id="performanceTab" class="tab-pane <?php echo $report_type == 'performance' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        <!-- Key Metrics -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Performance Metrics</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-8">
                                    <div class="text-center p-4 rounded-xl" style="background: color-mix(in srgb, var(--primary-color) 8%, transparent);">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Avg Daily SMS</p>
                                        <p class="text-2xl font-bold text-slate-800"><?php echo number_format($dashboard_stats['performance']['avg_daily_sent'] ?? 0); ?></p>
                                    </div>
                                    <div class="text-center p-4 bg-emerald-50 rounded-xl">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Peak Day</p>
                                        <p class="text-2xl font-bold text-slate-800"><?php echo number_format($dashboard_stats['performance']['peak_day']['sent'] ?? 0); ?></p>
                                        <p class="text-xs text-slate-400 mt-0.5"><?php echo $dashboard_stats['performance']['peak_day']['date'] ?? '—'; ?></p>
                                    </div>
                                    <div class="text-center p-4 bg-violet-50 rounded-xl">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Consistency</p>
                                        <p class="text-2xl font-bold text-slate-800"><?php echo $dashboard_stats['performance']['consistency_score'] ?? 0; ?>%</p>
                                    </div>
                                    <div class="text-center p-4 bg-amber-50 rounded-xl">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Unique Rate</p>
                                        <p class="text-2xl font-bold text-slate-800">
                                            <?php 
                                            $unique_rate = $dashboard_stats['sms']['total_sent'] > 0 
                                                ? ($dashboard_stats['sms']['unique_recipients'] / $dashboard_stats['sms']['total_sent']) * 100 
                                                : 0;
                                            echo round($unique_rate, 1); 
                                            ?>%
                                        </p>
                                    </div>
                                    <div class="text-center p-4 bg-rose-50 rounded-xl">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Failure Rate</p>
                                        <p class="text-2xl font-bold text-slate-800">
                                            <?php 
                                            $failure_rate = $dashboard_stats['sms']['total_sent'] > 0 
                                                ? ($dashboard_stats['sms']['failed'] / $dashboard_stats['sms']['total_sent']) * 100 
                                                : 0;
                                            echo round($failure_rate, 1); 
                                            ?>%
                                        </p>
                                    </div>
                                    <div class="text-center p-4 bg-indigo-50 rounded-xl">
                                        <p class="text-xs font-medium text-slate-500 mb-1.5">Avg Length</p>
                                        <p class="text-2xl font-bold text-slate-800"><?php echo $dashboard_stats['sms']['avg_length'] ?? 0; ?></p>
                                        <p class="text-xs text-slate-400 mt-0.5">chars</p>
                                    </div>
                                </div>
                                <div class="border-t border-slate-100 pt-5">
                                    <p class="text-sm font-semibold text-slate-600 mb-4">Daily SMS Volume</p>
                                    <div class="h-64"><canvas id="performanceChart"></canvas></div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Insights Sidebar -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-amber-50 shrink-0">
                                    <svg class="h-4 w-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Performance Insights</h3>
                            </div>
                            <div class="p-5 space-y-4">
                                <?php if (isset($predictive_insights['insights']['burn_rate_analysis']) && $predictive_insights['insights']['burn_rate_analysis']['status'] == 'critical'): ?>
                                <div class="p-4 bg-rose-50 border border-rose-200 rounded-xl">
                                    <div class="flex items-start gap-3">
                                        <div class="p-1.5 bg-rose-100 rounded-lg shrink-0 mt-0.5">
                                            <svg class="h-3.5 w-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-rose-800">Critical Balance Alert</p>
                                            <p class="text-xs text-rose-600 mt-1">Only <?php echo $predictive_insights['insights']['burn_rate_analysis']['days_remaining']; ?> days of balance remaining</p>
                                            <button class="mt-2.5 px-3 py-1.5 bg-rose-600 text-white rounded-lg text-xs font-medium hover:bg-rose-700 transition-colors">Top Up Now</button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="p-4 rounded-xl" style="background: color-mix(in srgb, var(--primary-color) 8%, transparent);">
                                    <div class="flex items-start gap-3">
                                        <div class="p-1.5 rounded-lg shrink-0 mt-0.5" style="background: color-mix(in srgb, var(--primary-color) 18%, transparent);">
                                            <svg class="h-3.5 w-3.5" style="color: var(--primary-color);" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-slate-700">Efficiency Tip</p>
                                            <p class="text-xs text-slate-500 mt-1">Your delivery rate is <span class="font-bold text-emerald-600"><?php echo $dashboard_stats['sms']['delivery_rate'] ?? 0; ?>%</span>. Consider optimizing message timing for better results.</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="p-4 bg-emerald-50 rounded-xl">
                                    <p class="text-sm font-semibold text-emerald-800 mb-3">Optimal Sending Times</p>
                                    <?php if (!empty($predictive_insights['insights']['peak_hours'])): ?>
                                        <div class="space-y-2.5">
                                            <?php foreach ($predictive_insights['insights']['peak_hours'] as $hour): ?>
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-mono text-slate-600 w-12 shrink-0"><?php echo $hour['hour']; ?>:00</span>
                                                <div class="flex-1 bg-emerald-100 rounded-full h-1.5">
                                                    <div class="bg-emerald-500 h-1.5 rounded-full" style="width: <?php echo min(100, ($hour['message_count'] / 100) * 100); ?>%"></div>
                                                </div>
                                                <span class="text-xs text-slate-500 w-8 text-right shrink-0"><?php echo $hour['message_count']; ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-xs text-emerald-700">Insufficient data for timing recommendations</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Financial Tab -->
                <div id="financialTab" class="tab-pane <?php echo $report_type == 'financial' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        <!-- Cost Analysis -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-emerald-50 shrink-0">
                                    <svg class="h-4 w-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Cost Analysis</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                                    <div class="rounded-xl p-5 text-white relative overflow-hidden" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                        <div class="relative z-10">
                                            <p class="text-xs font-medium opacity-80 mb-1">Total Spent This Period</p>
                                            <p class="text-3xl font-bold"><?php echo number_format($dashboard_stats['financial']['total_sms_cost'] ?? 0, 2); ?></p>
                                            <p class="text-xs opacity-70 mt-2">Avg <?php echo $dashboard_stats['financial']['cost_per_sms'] ?? 0; ?> per SMS</p>
                                        </div>
                                        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 80% 20%, white 1px, transparent 1px); background-size: 16px 16px;"></div>
                                    </div>
                                    <div class="rounded-xl p-5 bg-emerald-50 border border-emerald-100">
                                        <p class="text-xs font-medium text-emerald-700 mb-1">Current Balance</p>
                                        <p class="text-3xl font-bold text-emerald-800"><?php echo number_format($dashboard_stats['financial']['current_balance'] ?? 0, 2); ?></p>
                                        <p class="text-xs text-emerald-600 mt-2"><?php echo $dashboard_stats['financial']['transaction_days'] ?? 0; ?> transaction days</p>
                                    </div>
                                </div>
                                <div class="h-80"><canvas id="costTrendChart"></canvas></div>
                            </div>
                        </div>
                        
                        <!-- Budget Planning -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-blue-50 shrink-0">
                                    <svg class="h-4 w-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Budget Planning</h3>
                            </div>
                            <div class="p-5 space-y-4">
                                <!-- Burn Rate -->
                                <div class="p-4 bg-slate-50 rounded-xl">
                                    <div class="flex justify-between items-center mb-3">
                                        <span class="text-sm font-semibold text-slate-700">Burn Rate Analysis</span>
                                        <?php if (isset($predictive_insights['insights']['burn_rate_analysis'])): ?>
                                            <?php $bstatus = $predictive_insights['insights']['burn_rate_analysis']['status']; ?>
                                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?php echo $bstatus == 'critical' ? 'bg-rose-100 text-rose-700' : ($bstatus == 'warning' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'); ?>">
                                                <?php echo ucfirst($bstatus); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (isset($predictive_insights['insights']['burn_rate_analysis'])): ?>
                                        <div class="space-y-2">
                                            <div class="flex justify-between text-sm">
                                                <span class="text-slate-500">Daily Usage</span>
                                                <span class="font-semibold text-slate-700"><?php echo $predictive_insights['insights']['burn_rate_analysis']['avg_daily_usage']; ?></span>
                                            </div>
                                            <div class="flex justify-between text-sm">
                                                <span class="text-slate-500">Days Remaining</span>
                                                <span class="font-semibold text-slate-700"><?php echo $predictive_insights['insights']['burn_rate_analysis']['days_remaining']; ?> days</span>
                                            </div>
                                            <?php if ($predictive_insights['insights']['burn_rate_analysis']['recommended_topup'] > 0): ?>
                                            <div class="flex justify-between text-sm">
                                                <span class="text-slate-500">Recommended Top-up</span>
                                                <span class="font-semibold text-emerald-600">+<?php echo $predictive_insights['insights']['burn_rate_analysis']['recommended_topup']; ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-slate-400 text-xs">Insufficient data for burn rate analysis</p>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- 30-Day Projection -->
                                <div class="p-4 rounded-xl" style="background: color-mix(in srgb, var(--primary-color) 8%, transparent);">
                                    <p class="text-sm font-semibold text-slate-700 mb-3">30-Day Projection</p>
                                    <?php 
                                    $estimated_cost = ($dashboard_stats['financial']['avg_daily_cost'] ?? 0) * 30;
                                    ?>
                                    <div class="space-y-3">
                                        <div>
                                            <div class="flex justify-between text-xs mb-1.5">
                                                <span class="text-slate-500">Estimated Cost</span>
                                                <span class="font-semibold text-slate-700"><?php echo number_format($estimated_cost, 2); ?></span>
                                            </div>
                                            <div class="w-full bg-white bg-opacity-60 rounded-full h-1.5">
                                                <div class="h-1.5 rounded-full" style="width: 70%; background: var(--primary-color);"></div>
                                            </div>
                                        </div>
                                        <div class="flex justify-between text-xs">
                                            <span class="text-slate-500">Recommended Budget</span>
                                            <span class="font-semibold text-slate-700"><?php echo number_format($estimated_cost * 1.2, 2); ?></span>
                                        </div>
                                        <p class="text-xs text-slate-400">Includes 20% buffer for unexpected usage</p>
                                    </div>
                                </div>
                                
                                <!-- Cost Saving Tips -->
                                <div>
                                    <p class="text-sm font-semibold text-slate-700 mb-3">Cost Saving Tips</p>
                                    <ul class="space-y-2.5">
                                        <li class="flex items-start gap-2.5">
                                            <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center shrink-0 mt-0.5">
                                                <svg class="h-3 w-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                            <span class="text-xs text-slate-600">Schedule SMS during off-peak hours</span>
                                        </li>
                                        <li class="flex items-start gap-2.5">
                                            <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center shrink-0 mt-0.5">
                                                <svg class="h-3 w-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                            <span class="text-xs text-slate-600">Use message templates for consistency</span>
                                        </li>
                                        <li class="flex items-start gap-2.5">
                                            <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center shrink-0 mt-0.5">
                                                <svg class="h-3 w-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                            <span class="text-xs text-slate-600">Consolidate messages to reduce count</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Predictive Insights Tab -->
                <div id="predictiveTab" class="tab-pane <?php echo $report_type == 'predictive' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        <!-- Predictions Chart -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Usage Predictions</h3>
                            </div>
                            <div class="p-6">
                                <?php if (!empty($predictive_insights['insights']['predictions'])): ?>
                                    <div class="h-64 mb-5">
                                        <canvas id="predictionChart"></canvas>
                                    </div>
                                    <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                                        <div>
                                            <p class="text-xs font-medium text-slate-500 mb-1.5">Confidence Level</p>
                                            <div class="confidence-bar <?php echo 'confidence-' . ($predictive_insights['insights']['predictions']['confidence'] ?? 'low'); ?>"></div>
                                        </div>
                                        <span class="text-sm font-semibold text-slate-700 capitalize px-3 py-1 rounded-full" style="background: color-mix(in srgb, var(--primary-color) 12%, transparent); color: var(--primary-color);">
                                            <?php echo $predictive_insights['insights']['predictions']['confidence'] ?? 'low'; ?> confidence
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-14">
                                        <div class="w-14 h-14 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
                                            <svg class="h-7 w-7 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-600">Insufficient data for predictions</p>
                                        <p class="text-xs text-slate-400 mt-1">Continue using the system to generate predictive insights</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Trend Analysis -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-violet-50 shrink-0">
                                    <svg class="h-4 w-4 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">Trend Analysis</h3>
                            </div>
                            <div class="p-6">
                                <?php if (!empty($predictive_insights['insights'])): ?>
                                    <div class="space-y-5">
                                        <div>
                                            <div class="flex items-center justify-between mb-2">
                                                <span class="text-sm font-semibold text-slate-700">Usage Trend</span>
                                                <?php 
                                                $trend = $predictive_insights['insights']['trend'] ?? 'stable';
                                                $trend_colors = [
                                                    'growing_rapidly' => 'bg-emerald-100 text-emerald-700',
                                                    'growing' => 'bg-emerald-50 text-emerald-600',
                                                    'stable' => 'bg-blue-50 text-blue-600',
                                                    'declining' => 'bg-amber-50 text-amber-600',
                                                    'declining_rapidly' => 'bg-rose-100 text-rose-700'
                                                ];
                                                ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $trend_colors[$trend] ?? 'bg-slate-100 text-slate-600'; ?>">
                                                    <?php echo str_replace('_', ' ', ucfirst($trend)); ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-500">
                                                <?php 
                                                $trend_messages = [
                                                    'growing_rapidly' => 'Your SMS usage is growing rapidly. Consider increasing your balance allocation.',
                                                    'growing' => 'Usage is showing steady growth. Monitor your balance closely.',
                                                    'stable' => 'Usage patterns are stable. Good predictability for planning.',
                                                    'declining' => 'Usage is declining. Review your messaging strategy.',
                                                    'declining_rapidly' => 'Significant decline in usage detected. Investigate potential issues.'
                                                ];
                                                echo $trend_messages[$trend] ?? 'Trend analysis unavailable.';
                                                ?>
                                            </p>
                                        </div>
                                        
                                        <div class="border-t border-slate-100 pt-4">
                                            <div class="flex items-center justify-between mb-2">
                                                <span class="text-sm font-semibold text-slate-700">Seasonality Pattern</span>
                                                <?php 
                                                $seasonality = $predictive_insights['insights']['seasonality'] ?? 'low_seasonality';
                                                $seasonality_colors = [
                                                    'high_seasonality' => 'bg-violet-100 text-violet-700',
                                                    'moderate_seasonality' => 'bg-violet-50 text-violet-600',
                                                    'low_seasonality' => 'bg-slate-100 text-slate-600'
                                                ];
                                                ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $seasonality_colors[$seasonality] ?? 'bg-slate-100 text-slate-600'; ?>">
                                                    <?php echo str_replace('_', ' ', ucfirst($seasonality)); ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-500">
                                                <?php 
                                                $seasonality_messages = [
                                                    'high_seasonality' => 'Strong weekly patterns detected. Consider scheduling around peak days.',
                                                    'moderate_seasonality' => 'Moderate weekly variations observed.',
                                                    'low_seasonality' => 'Consistent usage throughout the week.'
                                                ];
                                                echo $seasonality_messages[$seasonality] ?? 'Seasonality analysis unavailable.';
                                                ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-12">
                                        <p class="text-sm text-slate-400">No trend data available</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- AI Recommendations -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-indigo-50 shrink-0">
                                    <svg class="h-4 w-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17H3a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2h-2"/></svg>
                                </div>
                                <h3 class="text-base font-bold text-slate-800">AI Recommendations</h3>
                            </div>
                            <div class="p-6">
                                <?php if (!empty($predictive_insights['insights']['recommendations'])): ?>
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                        <?php foreach ($predictive_insights['insights']['recommendations'] as $rec): ?>
                                        <?php
                                        $p = $rec['priority'];
                                        $cardBg = $p == 'high' ? 'bg-rose-50 border-rose-200' : ($p == 'medium' ? 'bg-amber-50 border-amber-200' : 'bg-blue-50 border-blue-200');
                                        $iconBg = $p == 'high' ? 'bg-rose-100' : ($p == 'medium' ? 'bg-amber-100' : 'bg-blue-100');
                                        $iconColor = $p == 'high' ? 'text-rose-600' : ($p == 'medium' ? 'text-amber-600' : 'text-blue-600');
                                        ?>
                                        <div class="p-4 border rounded-xl <?php echo $cardBg; ?>">
                                            <div class="flex items-start gap-3">
                                                <div class="p-1.5 rounded-lg <?php echo $iconBg; ?> shrink-0 mt-0.5">
                                                    <?php if ($p == 'high'): ?>
                                                        <svg class="h-3.5 w-3.5 <?php echo $iconColor; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                                    <?php elseif ($p == 'medium'): ?>
                                                        <svg class="h-3.5 w-3.5 <?php echo $iconColor; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <?php else: ?>
                                                        <svg class="h-3.5 w-3.5 <?php echo $iconColor; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-semibold text-slate-800"><?php echo htmlspecialchars($rec['message']); ?></p>
                                                    <?php if (isset($rec['action'])): ?>
                                                    <div class="mt-2.5">
                                                        <?php if ($rec['action'] == 'topup'): ?>
                                                            <button onclick="topupBalance(<?php echo $rec['amount'] ?? 0; ?>)" class="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-xs font-medium hover:bg-emerald-700 transition-colors">
                                                                Top Up <?php echo $rec['amount']; ?> units
                                                            </button>
                                                        <?php elseif ($rec['action'] == 'review_strategy'): ?>
                                                            <button onclick="showStrategyGuide()" class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-medium hover:bg-blue-700 transition-colors">
                                                                View Guide
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-10">
                                        <div class="w-14 h-14 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
                                            <svg class="h-7 w-7 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17H3a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2h-2"/></svg>
                                        </div>
                                        <p class="text-sm font-semibold text-slate-600">No recommendations available yet</p>
                                        <p class="text-xs text-slate-400 mt-1">Continue using the system to generate personalized recommendations</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Detailed Reports Tab -->
                <div id="detailedTab" class="tab-pane <?php echo $report_type == 'detailed' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        <!-- Report Types + Params -->
                        <div class="lg:col-span-2 space-y-5">
                            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                    <div class="p-2 rounded-lg shrink-0" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                        <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <div>
                                        <h3 class="text-base font-bold text-slate-800">Generate Custom Reports</h3>
                                        <p class="text-xs text-slate-400">Select a report type to get started</p>
                                    </div>
                                </div>
                                <div class="p-6">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <!-- Monthly Performance -->
                                        <button onclick="selectReport('monthly_performance')"
                                                class="report-type p-5 text-left border-2 border-slate-200 rounded-2xl hover:border-transparent hover:shadow-md transition-all duration-200 group">
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="p-2.5 rounded-xl bg-blue-50 group-hover:bg-blue-100 transition-colors shrink-0">
                                                    <svg class="h-5 w-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-bold text-slate-800">Monthly Performance</p>
                                                    <p class="text-xs text-slate-400">Trends and growth analysis</p>
                                                </div>
                                            </div>
                                            <p class="text-xs text-slate-500">Detailed monthly breakdown of SMS volume, costs, and performance metrics with trend analysis.</p>
                                        </button>
                                        
                                        <!-- Financial Summary -->
                                        <button onclick="selectReport('financial_summary')"
                                                class="report-type p-5 text-left border-2 border-slate-200 rounded-2xl hover:border-transparent hover:shadow-md transition-all duration-200 group">
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="p-2.5 rounded-xl bg-emerald-50 group-hover:bg-emerald-100 transition-colors shrink-0">
                                                    <svg class="h-5 w-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-bold text-slate-800">Financial Summary</p>
                                                    <p class="text-xs text-slate-400">Cost analysis and budgeting</p>
                                                </div>
                                            </div>
                                            <p class="text-xs text-slate-500">Comprehensive financial report including costs, balance history, and budget recommendations.</p>
                                        </button>
                                        
                                        <!-- Campaign Analysis -->
                                        <button onclick="selectReport('campaign_analysis')"
                                                class="report-type p-5 text-left border-2 border-slate-200 rounded-2xl hover:border-transparent hover:shadow-md transition-all duration-200 group">
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="p-2.5 rounded-xl bg-violet-50 group-hover:bg-violet-100 transition-colors shrink-0">
                                                    <svg class="h-5 w-5 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-bold text-slate-800">Campaign Analysis</p>
                                                    <p class="text-xs text-slate-400">Campaign performance insights</p>
                                                </div>
                                            </div>
                                            <p class="text-xs text-slate-500">Deep dive into campaign performance, ROI analysis, and engagement metrics.</p>
                                        </button>
                                        
                                        <!-- Comprehensive -->
                                        <button onclick="selectReport('comprehensive')"
                                                class="report-type p-5 text-left border-2 border-slate-200 rounded-2xl hover:border-transparent hover:shadow-md transition-all duration-200 group">
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="p-2.5 rounded-xl bg-amber-50 group-hover:bg-amber-100 transition-colors shrink-0">
                                                    <svg class="h-5 w-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-bold text-slate-800">Comprehensive Report</p>
                                                    <p class="text-xs text-slate-400">All-in-one detailed analysis</p>
                                                </div>
                                            </div>
                                            <p class="text-xs text-slate-500">Complete analysis including all metrics, trends, predictions, and recommendations.</p>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Report Parameters -->
                            <div id="reportParams" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden hidden">
                                <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                    <div class="p-2 rounded-lg bg-slate-100 shrink-0">
                                        <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                                    </div>
                                    <h4 class="text-sm font-bold text-slate-800">Report Parameters</h4>
                                </div>
                                <div class="p-6">
                                    <form id="reportForm" method="GET" class="space-y-5">
                                        <input type="hidden" name="generate" value="1">
                                        <input type="hidden" name="report" id="selectedReport">
                                        
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Time Period (Months)</label>
                                                <select name="months" class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent" style="--tw-ring-color: var(--primary-color);">
                                                    <option value="1">1 Month</option>
                                                    <option value="3" selected>3 Months</option>
                                                    <option value="6">6 Months</option>
                                                    <option value="12">12 Months</option>
                                                    <option value="24">24 Months</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Report Format</label>
                                                <select name="format" class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none">
                                                    <option value="csv">CSV</option>
                                                    <option value="json">JSON</option>
                                                    <option value="pdf">PDF</option>
                                                    <option value="excel">Excel</option>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Custom Date Range <span class="font-normal text-slate-400">(Optional)</span></label>
                                            <div class="flex items-center gap-2">
                                                <input type="date" name="start_date" class="flex-1 px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none">
                                                <span class="text-slate-400 text-xs">to</span>
                                                <input type="date" name="end_date" class="flex-1 px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none">
                                            </div>
                                        </div>
                                        
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-600 mb-2">Include Sections</label>
                                            <div class="grid grid-cols-2 gap-y-2 gap-x-4">
                                                <label class="flex items-center gap-2 cursor-pointer">
                                                    <input type="checkbox" name="sections[]" value="executive_summary" checked class="rounded">
                                                    <span class="text-sm text-slate-600">Executive Summary</span>
                                                </label>
                                                <label class="flex items-center gap-2 cursor-pointer">
                                                    <input type="checkbox" name="sections[]" value="detailed_metrics" checked class="rounded">
                                                    <span class="text-sm text-slate-600">Detailed Metrics</span>
                                                </label>
                                                <label class="flex items-center gap-2 cursor-pointer">
                                                    <input type="checkbox" name="sections[]" value="trend_analysis" checked class="rounded">
                                                    <span class="text-sm text-slate-600">Trend Analysis</span>
                                                </label>
                                                <label class="flex items-center gap-2 cursor-pointer">
                                                    <input type="checkbox" name="sections[]" value="recommendations" checked class="rounded">
                                                    <span class="text-sm text-slate-600">Recommendations</span>
                                                </label>
                                            </div>
                                        </div>
                                        
                                        <div class="flex gap-3 pt-2">
                                            <button type="submit" class="flex items-center gap-2 px-5 py-2.5 text-white text-sm font-semibold rounded-xl shadow-sm hover:-translate-y-0.5 transition-all duration-150" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                                Generate &amp; Download
                                            </button>
                                            <button type="button" onclick="previewReport()" class="flex items-center gap-2 px-5 py-2.5 text-slate-600 text-sm font-semibold rounded-xl border border-slate-200 bg-white hover:bg-slate-50 transition-colors">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                Preview
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Report Preview Sidebar -->
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden self-start">
                            <div class="flex items-center gap-3 px-6 pt-5 pb-4 border-b border-slate-100">
                                <div class="p-2 rounded-lg bg-slate-100 shrink-0">
                                    <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">Report Preview</h4>
                            </div>
                            <div class="p-5 space-y-4">
                                <div class="rounded-xl border border-slate-100 p-4">
                                    <div class="flex items-center justify-between mb-3">
                                        <span class="text-sm font-semibold text-slate-700">Monthly Performance</span>
                                        <span class="text-xs text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full">Sample</span>
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex justify-between text-xs">
                                            <span class="text-slate-500">Period</span>
                                            <span class="font-medium text-slate-700">Last 3 months</span>
                                        </div>
                                        <div class="flex justify-between text-xs">
                                            <span class="text-slate-500">Pages</span>
                                            <span class="font-medium text-slate-700">12 pages</span>
                                        </div>
                                        <div class="flex justify-between text-xs">
                                            <span class="text-slate-500">Generated</span>
                                            <span class="font-medium text-slate-700">Just now</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <p class="text-xs font-semibold text-slate-600 mb-3">Recent Reports</p>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-700">Financial Summary</p>
                                                <p class="text-xs text-slate-400">Jan 2024</p>
                                            </div>
                                            <button class="p-1.5 rounded-lg hover:bg-slate-200 transition-colors" style="color: var(--primary-color);">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            </button>
                                        </div>
                                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-700">Campaign Analysis</p>
                                                <p class="text-xs text-slate-400">Dec 2023</p>
                                            </div>
                                            <button class="p-1.5 rounded-lg hover:bg-slate-200 transition-colors" style="color: var(--primary-color);">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="rounded-xl p-4" style="background: color-mix(in srgb, var(--primary-color) 8%, transparent);">
                                    <p class="text-xs font-semibold mb-2" style="color: var(--primary-color);">Report Tips</p>
                                    <ul class="space-y-1.5">
                                        <li class="flex items-start gap-1.5 text-xs text-slate-600">
                                            <svg class="h-3 w-3 mt-0.5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            Use CSV for data analysis in Excel
                                        </li>
                                        <li class="flex items-start gap-1.5 text-xs text-slate-600">
                                            <svg class="h-3 w-3 mt-0.5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            Use PDF for sharing with stakeholders
                                        </li>
                                        <li class="flex items-start gap-1.5 text-xs text-slate-600">
                                            <svg class="h-3 w-3 mt-0.5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            JSON is best for API integration
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Logs Tab -->
                <div id="logsTab" class="tab-pane <?php echo $report_type == 'logs' ? 'block' : 'hidden'; ?>">
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                        <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-slate-100 flex-wrap gap-3">
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-slate-100 shrink-0">
                                    <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-slate-800">SMS Logs</h3>
                                    <p class="text-xs text-slate-400">Filter, review, and export your SMS logs</p>
                                </div>
                            </div>
                            <a href="report.php?report=logs&export=csv&log_start=<?php echo urlencode($log_start); ?>&log_end=<?php echo urlencode($log_end); ?>&log_status=<?php echo urlencode($log_status); ?>&log_recipient=<?php echo urlencode($log_recipient); ?>" class="flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white text-sm font-semibold rounded-xl hover:bg-emerald-700 transition-colors">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                Export CSV
                            </a>
                        </div>
                        
                        <!-- Filters -->
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                <input type="hidden" name="report" value="logs" />
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Start Date</label>
                                    <input type="date" name="log_start" value="<?php echo htmlspecialchars($log_start); ?>" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">End Date</label>
                                    <input type="date" name="log_end" value="<?php echo htmlspecialchars($log_end); ?>" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Status</label>
                                    <select name="log_status" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none">
                                        <option value="" <?php echo $log_status === '' ? 'selected' : ''; ?>>All Statuses</option>
                                        <option value="sent" <?php echo $log_status === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                        <option value="failed" <?php echo $log_status === 'failed' ? 'selected' : ''; ?>>Failed</option>
                                        <option value="pending" <?php echo $log_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Recipient</label>
                                    <input type="text" name="log_recipient" value="<?php echo htmlspecialchars($log_recipient); ?>" placeholder="+265..." class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none" />
                                </div>
                                <div class="flex items-end">
                                    <button type="submit" class="w-full flex items-center justify-center gap-2 px-4 py-2 text-white text-sm font-semibold rounded-xl transition-all hover:-translate-y-0.5" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                                        Apply Filters
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Table -->
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-100">
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Date</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Recipient</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Message</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Status</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Cost</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Gateway Response</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (!empty($logs_data)): ?>
                                        <?php foreach ($logs_data as $log): ?>
                                        <tr class="hover:bg-slate-50 transition-colors">
                                            <td class="px-5 py-3 whitespace-nowrap text-slate-600 text-xs"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($log['sent_at']))); ?></td>
                                            <td class="px-5 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars($log['recipient']); ?></td>
                                            <td class="px-5 py-3 max-w-xs truncate text-slate-500" title="<?php echo htmlspecialchars($log['message']); ?>"><?php echo htmlspecialchars($log['message']); ?></td>
                                            <td class="px-5 py-3">
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold <?php 
                                                    echo $log['status'] === 'sent' ? 'bg-emerald-100 text-emerald-700' : 
                                                        ($log['status'] === 'failed' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700'); ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full <?php echo $log['status'] === 'sent' ? 'bg-emerald-500' : ($log['status'] === 'failed' ? 'bg-rose-500' : 'bg-amber-500'); ?>"></span>
                                                    <?php echo htmlspecialchars(ucfirst($log['status'])); ?>
                                                </span>
                                            </td>
                                            <td class="px-5 py-3 text-slate-600 font-mono text-xs"><?php echo number_format((float)$log['cost'], 2); ?></td>
                                            <td class="px-5 py-3 max-w-xs truncate text-slate-400 text-xs" title="<?php echo htmlspecialchars($log['gateway_response'] ?? ''); ?>"><?php echo htmlspecialchars($log['gateway_response'] ?? ''); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="px-5 py-12 text-center">
                                                <div class="flex flex-col items-center gap-2">
                                                    <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center">
                                                        <svg class="h-6 w-6 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                                    </div>
                                                    <p class="text-sm font-semibold text-slate-500">No logs found</p>
                                                    <p class="text-xs text-slate-400">Try adjusting your filters</p>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <div class="flex justify-between items-center px-6 py-4 border-t border-slate-100">
                            <p class="text-xs text-slate-500">Page <span class="font-semibold text-slate-700"><?php echo $page; ?></span> of <span class="font-semibold text-slate-700"><?php echo $total_pages; ?></span> &mdash; <?php echo number_format($total_rows); ?> records total</p>
                            <div class="flex gap-2">
                                <?php 
                                $base = 'report.php?report=logs&log_start=' . urlencode($log_start) . '&log_end=' . urlencode($log_end) . '&log_status=' . urlencode($log_status) . '&log_recipient=' . urlencode($log_recipient);
                                if ($page > 1): ?>
                                    <a class="px-3 py-1.5 text-xs font-semibold text-slate-600 border border-slate-200 rounded-lg bg-white hover:bg-slate-50 transition-colors" href="<?php echo $base . '&page=' . ($page - 1); ?>">&larr; Prev</a>
                                <?php endif; ?>
                                <?php if ($page < $total_pages): ?>
                                    <a class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg hover:-translate-y-0.5 transition-all" style="background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));" href="<?php echo $base . '&page=' . ($page + 1); ?>">Next &rarr;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- JavaScript for Charts and Interactions -->
    <script>
    // Initialize date range picker
    $(function() {
        $('#dateRangePicker').daterangepicker({
            opens: 'left',
            ranges: {
                'Today': [moment(), moment()],
                'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                'This Month': [moment().startOf('month'), moment().endOf('month')],
                'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
            },
            startDate: moment().subtract(29, 'days'),
            endDate: moment()
        }, function(start, end, label) {
            console.log('New date range selected: ' + start.format('YYYY-MM-DD') + ' to ' + end.format('YYYY-MM-DD'));
            // Update URL with new date range
            window.location.href = window.location.pathname + '?period=custom&start=' + start.format('YYYY-MM-DD') + '&end=' + end.format('YYYY-MM-DD');
        });
    });
    
    // Tab switching
    function showTab(tabName) {
        // Hide all tabs
        document.querySelectorAll('.tab-pane').forEach(tab => {
            tab.classList.add('hidden');
        });
        
        // Reset all tab buttons to inactive pill style
        document.querySelectorAll('.tab-button').forEach(btn => {
            btn.style.background = '';
            btn.classList.remove('text-white', 'shadow-sm');
            btn.classList.add('text-slate-500');
        });
        
        // Show selected tab
        const pane = document.getElementById(tabName + 'Tab');
        if (pane) pane.classList.remove('hidden');
        
        // Activate the matching tab button
        const activeBtn = document.querySelector(`.tab-button[data-tab="${tabName}"]`);
        if (activeBtn) {
            activeBtn.style.background = 'linear-gradient(135deg, var(--primary-color), var(--secondary-color))';
            activeBtn.classList.add('text-white', 'shadow-sm');
            activeBtn.classList.remove('text-slate-500');
        }
        
        // Update URL
        const url = new URL(window.location);
        url.searchParams.set('report', tabName);
        window.history.replaceState({}, '', url);
        
        // Update charts for the new tab
        setTimeout(updateCharts, 100);
    }
    
    // Export report
    function exportReport(format) {
        const url = new URL(window.location);
        url.searchParams.set('export', format);
        url.searchParams.set('generate', '1');
        window.location.href = url.toString();
    }
    
    // Select report type
    function selectReport(reportType) {
        // Remove selected class from all report types
        document.querySelectorAll('.report-type').forEach(el => {
            el.classList.remove('border-blue-500', 'bg-blue-50');
            el.classList.add('border-gray-200');
        });
        
        // Add selected class to clicked report type
        event.target.closest('.report-type').classList.add('border-blue-500', 'bg-blue-50');
        event.target.closest('.report-type').classList.remove('border-gray-200');
        
        // Show report parameters
        document.getElementById('reportParams').classList.remove('hidden');
        document.getElementById('selectedReport').value = reportType;
    }
    
    // Preview report
    function previewReport() {
        alert('Report preview would open in a new window. In production, this would generate a live preview.');
    }
    
    // Top up balance
    function topupBalance(amount) {
        if (confirm(`Top up balance by ${amount} units?`)) {
            window.location.href = `topup.php?amount=${amount}`;
        }
    }
    
    // Show strategy guide
    function showStrategyGuide() {
        window.open('strategy-guide.php', '_blank');
    }
    
    // Initialize charts
    function updateCharts() {
        // SMS Volume Chart
        const smsVolumeCtx = document.getElementById('smsVolumeChart')?.getContext('2d');
        if (smsVolumeCtx && typeof Chart !== 'undefined') {
            new Chart(smsVolumeCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_column($dashboard_stats['performance']['daily_trends'] ?? [], 'date')); ?>,
                    datasets: [{
                        label: 'SMS Sent',
                        data: <?php echo json_encode(array_column($dashboard_stats['performance']['daily_trends'] ?? [], 'sent')); ?>,
                        borderColor: 'rgb(59, 130, 246)',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                display: true
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        }
        
        // Delivery Chart
        const deliveryCtx = document.getElementById('deliveryChart')?.getContext('2d');
        if (deliveryCtx) {
            const delivered = <?php echo $dashboard_stats['sms']['delivered'] ?? 0; ?>;
            const failed = <?php echo $dashboard_stats['sms']['failed'] ?? 0; ?>;
            
            new Chart(deliveryCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Delivered', 'Failed'],
                    datasets: [{
                        data: [delivered, failed],
                        backgroundColor: [
                            'rgb(34, 197, 94)',
                            'rgb(239, 68, 68)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }
        
        // Performance Chart
        const performanceCtx = document.getElementById('performanceChart')?.getContext('2d');
        if (performanceCtx) {
            const dailyData = <?php echo json_encode($dashboard_stats['performance']['daily_trends'] ?? []); ?>;
            if (dailyData && dailyData.length) {
            new Chart(performanceCtx, {
                type: 'bar',
                data: {
                    labels: dailyData.map(d => d.date),
                    datasets: [{
                        label: 'SMS Sent',
                        data: dailyData.map(d => d.sent),
                        backgroundColor: 'rgb(99, 102, 241)'
                    }, {
                        label: 'Delivered',
                        data: dailyData.map(d => d.delivered),
                        backgroundColor: 'rgb(34, 197, 94)'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            stacked: false
                        },
                        x: {
                            stacked: false
                        }
                    }
                }
            });
            }
        }
        
        // Cost Trend Chart
        const costTrendCtx = document.getElementById('costTrendChart')?.getContext('2d');
        if (costTrendCtx) {
            const dailyData = <?php echo json_encode($dashboard_stats['performance']['daily_trends'] ?? []); ?>;
            if (dailyData && dailyData.length) {
            new Chart(costTrendCtx, {
                type: 'line',
                data: {
                    labels: dailyData.map(d => d.date),
                    datasets: [{
                        label: 'Daily Cost',
                        data: dailyData.map(d => d.daily_cost || 0),
                        borderColor: 'rgb(239, 68, 68)',
                        backgroundColor: 'rgba(239, 68, 68, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '$' + value;
                                }
                            }
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Cost: $' + context.raw.toFixed(2);
                                }
                            }
                        }
                    }
                }
            });
            }
        }
        
        // Prediction Chart
        const predictionCtx = document.getElementById('predictionChart')?.getContext('2d');
        if (predictionCtx && <?php echo !empty($predictive_insights['insights']['predictions']) ? 'true' : 'false'; ?>) {
            const predictions = <?php echo json_encode($predictive_insights['insights']['predictions']['next_7_days'] ?? []); ?>;
            
            new Chart(predictionCtx, {
                type: 'line',
                data: {
                    labels: Array.from({length: predictions.length}, (_, i) => `Day ${i + 1}`),
                    datasets: [{
                        label: 'Predicted SMS',
                        data: predictions,
                        borderColor: 'rgb(168, 85, 247)',
                        backgroundColor: 'rgba(168, 85, 247, 0.1)',
                        fill: true,
                        tension: 0.4,
                        borderDash: [5, 5]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
        
        // Generate heatmap
        generateHeatmap();
    }
    
    // Generate heatmap visualization
    function generateHeatmap() {
        const heatmapData = <?php echo json_encode($dashboard_stats['hourly_distribution'] ?? []); ?>;
        const container = document.getElementById('heatmapContainer');
        
        if (!container || !heatmapData) return;
        
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const hours = Array.from({length: 24}, (_, i) => i);
        
        // Find max value for scaling
        let maxValue = 0;
        days.forEach(day => {
            hours.forEach(hour => {
                maxValue = Math.max(maxValue, heatmapData[day]?.[hour] || 0);
            });
        });
        
        let html = '<table class="heatmap-table">';
        html += '<thead><tr><th></th>';
        
        // Add hour headers
        hours.forEach(hour => {
            html += `<th class="text-xs text-gray-500 p-2">${hour}:00</th>`;
        });
        html += '</tr></thead><tbody>';
        
        // Add rows for each day
        days.forEach(day => {
            html += `<tr><td class="text-xs font-medium text-gray-700 p-2 pr-4">${day}</td>`;
            
            hours.forEach(hour => {
                const value = heatmapData[day]?.[hour] || 0;
                const intensity = maxValue > 0 ? (value / maxValue) : 0;
                
                // Calculate color intensity
                const red = Math.floor(239 - (intensity * 150));
                const green = Math.floor(68 + (intensity * 150));
                const blue = 68;
                const color = `rgb(${red}, ${green}, ${blue})`;
                
                html += `<td class="heatmap-cell p-2 text-center" 
                            style="background-color: ${color}; color: ${intensity > 0.5 ? 'white' : 'black'}"
                            title="${day} ${hour}:00 - ${value} SMS">
                            ${value > 0 ? value : ''}
                         </td>`;
            });
            
            html += '</tr>';
        });
        
        html += '</tbody></table>';
        container.innerHTML = html;
    }
    
    // Period select change
    document.getElementById('periodSelect').addEventListener('change', function() {
        window.location.href = window.location.pathname + '?period=' + this.value;
    });
    
    // Initialize charts on page load
    document.addEventListener('DOMContentLoaded', function() {
        updateCharts();
    });
    </script>
<?php include 'templates/footer.php'; ?>