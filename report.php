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

<div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <div class="px-4 py-6 sm:px-0">
            <!-- Header with Filters -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900">Advanced Analytics & Reports</h1>
                        <p class="text-gray-600 mt-2">Gain insights into your SMS performance and trends</p>
                    </div>
                    
                    <div class="mt-4 md:mt-0">
                        <div class="flex flex-wrap gap-3">
                            <!-- Date Range Picker -->
                            <div>
                                <input type="text" id="dateRangePicker" class="px-4 py-2 border rounded-lg text-sm">
                            </div>
                            
                            <!-- Period Selector -->
                            <select id="periodSelect" class="px-4 py-2 border rounded-lg text-sm">
                                <option value="7days" <?php echo $period == '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                                <option value="30days" <?php echo $period == '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                                <option value="90days" <?php echo $period == '90days' ? 'selected' : ''; ?>>Last 90 Days</option>
                                <option value="month" <?php echo $period == 'month' ? 'selected' : ''; ?>>This Month</option>
                                <option value="quarter" <?php echo $period == 'quarter' ? 'selected' : ''; ?>>This Quarter</option>
                                <option value="year" <?php echo $period == 'year' ? 'selected' : ''; ?>>This Year</option>
                            </select>
                            
                            <!-- Export Buttons -->
                            <div class="flex gap-2">
                                <button onclick="exportReport('csv')" class="px-4 py-2 bg-green-100 text-green-700 rounded-lg text-sm hover:bg-green-200">
                                    <i class="fas fa-file-csv mr-2"></i>CSV
                                </button>
                                <button onclick="exportReport('json')" class="px-4 py-2 bg-blue-100 text-blue-700 rounded-lg text-sm hover:bg-blue-200">
                                    <i class="fas fa-file-code mr-2"></i>JSON
                                </button>
                                <button onclick="exportReport('pdf')" class="px-4 py-2 bg-red-100 text-red-700 rounded-lg text-sm hover:bg-red-200">
                                    <i class="fas fa-file-pdf mr-2"></i>PDF
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
                    <div class="stat-card rounded-xl shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 bg-blue-100 rounded-lg mr-4">
                                <i class="fas fa-paper-plane text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Total SMS Sent</p>
                                <p class="text-2xl font-bold"><?php echo $dashboard_stats['sms']['total_sent'] ?? 0; ?></p>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="flex justify-between text-sm">
                                <span class="text-green-600">
                                    <i class="fas fa-arrow-up mr-1"></i>
                                    <?php echo $dashboard_stats['sms']['delivered'] ?? 0; ?> delivered
                                </span>
                                <span class="text-gray-500">
                                    <?php echo $dashboard_stats['sms']['delivery_rate'] ?? 0; ?>% rate
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card rounded-xl shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 bg-green-100 rounded-lg mr-4">
                                <i class="fas fa-coins text-green-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Total Cost</p>
                                <p class="text-2xl font-bold"><?php echo number_format($dashboard_stats['financial']['total_sms_cost'] ?? 0, 2); ?></p>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="text-sm">
                                <span class="text-gray-500">Avg cost/SMS: </span>
                                <span class="font-medium"><?php echo $dashboard_stats['financial']['cost_per_sms'] ?? 0; ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card rounded-xl shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 bg-purple-100 rounded-lg mr-4">
                                <i class="fas fa-users text-purple-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Unique Recipients</p>
                                <p class="text-2xl font-bold"><?php echo $dashboard_stats['sms']['unique_recipients'] ?? 0; ?></p>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="text-sm">
                                <span class="text-gray-500">Active days: </span>
                                <span class="font-medium"><?php echo $dashboard_stats['sms']['active_days'] ?? 0; ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card rounded-xl shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 bg-yellow-100 rounded-lg mr-4">
                                <i class="fas fa-chart-line text-yellow-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Consistency Score</p>
                                <p class="text-2xl font-bold"><?php echo $dashboard_stats['performance']['consistency_score'] ?? 0; ?>%</p>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="text-sm">
                                <span class="text-gray-500">Peak day: </span>
                                <span class="font-medium"><?php echo $dashboard_stats['performance']['peak_day']['sent'] ?? 0; ?> SMS</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content Tabs -->
            <div class="mb-8">
                <div class="border-b border-gray-200">
                    <nav class="-mb-px flex space-x-8">
                        <button onclick="showTab('dashboard')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'dashboard' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-chart-bar mr-2"></i>Dashboard
                        </button>
                        <button onclick="showTab('performance')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'performance' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-tachometer-alt mr-2"></i>Performance
                        </button>
                        <button onclick="showTab('financial')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'financial' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-chart-pie mr-2"></i>Financial
                        </button>
                        <button onclick="showTab('predictive')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'predictive' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-brain mr-2"></i>Predictive Insights
                        </button>
                        <button onclick="showTab('detailed')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'detailed' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-file-alt mr-2"></i>Detailed Reports
                        </button>
                        <button onclick="showTab('logs')" 
                                class="tab-button py-4 px-1 border-b-2 font-medium text-sm <?php echo $report_type == 'logs' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?>">
                            <i class="fas fa-table mr-2"></i>Logs
                        </button>
                    </nav>
                </div>
            </div>
            
            <!-- Tab Content -->
            <div id="tabContent">
                
                <!-- Dashboard Tab -->
                <div id="dashboardTab" class="tab-pane <?php echo $report_type == 'dashboard' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <!-- SMS Volume Chart -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">SMS Volume Trends</h3>
                            <div class="h-80">
                                <canvas id="smsVolumeChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Delivery Rate Chart -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Delivery Performance</h3>
                            <div class="h-80">
                                <canvas id="deliveryChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Heatmap -->
                        <div class="bg-white rounded-xl shadow p-6 lg:col-span-2">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Sending Heatmap</h3>
                            <p class="text-gray-600 mb-6">Distribution of SMS sends by day and hour</p>
                            <div class="overflow-x-auto">
                                <div id="heatmapContainer" class="min-w-max">
                                    <!-- Heatmap will be generated by JavaScript -->
                                </div>
                            </div>
                        </div>
                        
                        <!-- Top Contacts -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Top Recipients</h3>
                            <div class="space-y-4">
                                <?php if (!empty($dashboard_stats['top_contacts'])): ?>
                                    <?php foreach ($dashboard_stats['top_contacts'] as $index => $contact): ?>
                                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                                                <span class="text-blue-600 font-bold">#<?php echo $index + 1; ?></span>
                                            </div>
                                            <div>
                                                <p class="font-medium"><?php echo htmlspecialchars($contact['recipient']); ?></p>
                                                <p class="text-sm text-gray-500">
                                                    <?php echo $contact['message_count']; ?> messages
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="font-medium"><?php echo $contact['delivered_count']; ?> delivered</p>
                                            <p class="text-sm text-gray-500">
                                                Cost: <?php echo number_format($contact['total_cost'], 2); ?>
                                            </p>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-gray-500 text-center py-8">No contact data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Carrier Performance -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Carrier Performance</h3>
                            <div class="space-y-4">
                                <?php if (!empty($dashboard_stats['carrier_performance'])): ?>
                                    <?php foreach ($dashboard_stats['carrier_performance'] as $carrier): ?>
                                    <div class="p-4 border border-gray-200 rounded-lg">
                                        <div class="flex justify-between items-center mb-2">
                                            <span class="font-medium"><?php echo $carrier['country_prefix']; ?></span>
                                            <span class="text-sm text-gray-500"><?php echo $carrier['total_sent']; ?> sent</span>
                                        </div>
                                        <div class="flex items-center">
                                            <div class="flex-1 bg-gray-200 rounded-full h-2 mr-3">
                                                <div class="bg-green-500 h-2 rounded-full" 
                                                     style="width: <?php echo min(100, ($carrier['delivered'] / max(1, $carrier['total_sent'])) * 100); ?>%">
                                                </div>
                                            </div>
                                            <span class="text-sm font-medium">
                                                <?php echo round(($carrier['delivered'] / max(1, $carrier['total_sent'])) * 100, 1); ?>%
                                            </span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-gray-500 text-center py-8">No carrier data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Performance Tab -->
                <div id="performanceTab" class="tab-pane <?php echo $report_type == 'performance' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                        <!-- Key Metrics -->
                        <div class="bg-white rounded-xl shadow p-6 lg:col-span-2">
                            <h3 class="text-lg font-bold text-gray-900 mb-6">Performance Metrics</h3>
                            <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                                <div class="text-center p-4 bg-blue-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Avg Daily SMS</p>
                                    <p class="text-2xl font-bold"><?php echo $dashboard_stats['performance']['avg_daily_sent'] ?? 0; ?></p>
                                </div>
                                <div class="text-center p-4 bg-green-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Peak Day</p>
                                    <p class="text-2xl font-bold"><?php echo $dashboard_stats['performance']['peak_day']['sent'] ?? 0; ?></p>
                                    <p class="text-xs text-gray-500"><?php echo $dashboard_stats['performance']['peak_day']['date'] ?? ''; ?></p>
                                </div>
                                <div class="text-center p-4 bg-purple-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Consistency</p>
                                    <p class="text-2xl font-bold"><?php echo $dashboard_stats['performance']['consistency_score'] ?? 0; ?>%</p>
                                </div>
                                <div class="text-center p-4 bg-yellow-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Unique Rate</p>
                                    <p class="text-2xl font-bold">
                                        <?php 
                                        $unique_rate = $dashboard_stats['sms']['total_sent'] > 0 
                                            ? ($dashboard_stats['sms']['unique_recipients'] / $dashboard_stats['sms']['total_sent']) * 100 
                                            : 0;
                                        echo round($unique_rate, 1); 
                                        ?>%
                                    </p>
                                </div>
                                <div class="text-center p-4 bg-red-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Failure Rate</p>
                                    <p class="text-2xl font-bold">
                                        <?php 
                                        $failure_rate = $dashboard_stats['sms']['total_sent'] > 0 
                                            ? ($dashboard_stats['sms']['failed'] / $dashboard_stats['sms']['total_sent']) * 100 
                                            : 0;
                                        echo round($failure_rate, 1); 
                                        ?>%
                                    </p>
                                </div>
                                <div class="text-center p-4 bg-indigo-50 rounded-lg">
                                    <p class="text-sm text-gray-600 mb-1">Avg Length</p>
                                    <p class="text-2xl font-bold"><?php echo $dashboard_stats['sms']['avg_length'] ?? 0; ?> chars</p>
                                </div>
                            </div>
                            
                            <!-- Time Series Chart -->
                            <div class="mt-8">
                                <h4 class="font-medium text-gray-900 mb-4">Daily SMS Volume</h4>
                                <div class="h-64">
                                    <canvas id="performanceChart"></canvas>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recommendations -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Performance Insights</h3>
                            <div class="space-y-4">
                                <!-- Burn Rate Warning -->
                                <?php if (isset($predictive_insights['insights']['burn_rate_analysis']) && $predictive_insights['insights']['burn_rate_analysis']['status'] == 'critical'): ?>
                                <div class="p-4 bg-red-50 border border-red-200 rounded-lg">
                                    <div class="flex items-start">
                                        <i class="fas fa-exclamation-triangle text-red-500 mt-1 mr-3"></i>
                                        <div>
                                            <p class="font-medium text-red-800">Critical Balance Alert</p>
                                            <p class="text-sm text-red-600 mt-1">
                                                Only <?php echo $predictive_insights['insights']['burn_rate_analysis']['days_remaining']; ?> days of balance remaining
                                            </p>
                                            <button class="mt-2 px-4 py-2 bg-red-100 text-red-700 rounded text-sm hover:bg-red-200">
                                                Top Up Now
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Efficiency Tips -->
                                <div class="p-4 bg-blue-50 border border-blue-200 rounded-lg">
                                    <div class="flex items-start">
                                        <i class="fas fa-lightbulb text-blue-500 mt-1 mr-3"></i>
                                        <div>
                                            <p class="font-medium text-blue-800">Efficiency Tip</p>
                                            <p class="text-sm text-blue-600 mt-1">
                                                Your delivery rate is <?php echo $dashboard_stats['sms']['delivery_rate'] ?? 0; ?>%. 
                                                Consider optimizing message timing for better results.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Peak Hours -->
                                <div class="p-4 bg-green-50 border border-green-200 rounded-lg">
                                    <h4 class="font-medium text-green-800 mb-2">Optimal Sending Times</h4>
                                    <?php if (!empty($predictive_insights['insights']['peak_hours'])): ?>
                                        <div class="space-y-2">
                                            <?php foreach ($predictive_insights['insights']['peak_hours'] as $hour): ?>
                                            <div class="flex justify-between items-center">
                                                <span class="text-sm"><?php echo $hour['hour']; ?>:00</span>
                                                <div class="flex items-center">
                                                    <div class="w-24 bg-gray-200 rounded-full h-2 mr-2">
                                                        <div class="bg-green-500 h-2 rounded-full" 
                                                             style="width: <?php echo min(100, ($hour['message_count'] / 100) * 100); ?>%">
                                                        </div>
                                                    </div>
                                                    <span class="text-xs text-gray-600"><?php echo $hour['message_count']; ?></span>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-sm text-green-600">Insufficient data for timing recommendations</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Financial Tab -->
                <div id="financialTab" class="tab-pane <?php echo $report_type == 'financial' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                        <!-- Cost Analysis -->
                        <div class="bg-white rounded-xl shadow p-6 lg:col-span-2">
                            <h3 class="text-lg font-bold text-gray-900 mb-6">Cost Analysis</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                                <div class="p-6 bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl">
                                    <p class="text-sm text-blue-800 mb-2">Total Spent This Period</p>
                                    <p class="text-3xl font-bold text-blue-900">
                                        <?php echo number_format($dashboard_stats['financial']['total_sms_cost'] ?? 0, 2); ?>
                                    </p>
                                    <p class="text-sm text-blue-700 mt-2">
                                        Avg <?php echo $dashboard_stats['financial']['cost_per_sms'] ?? 0; ?> per SMS
                                    </p>
                                </div>
                                <div class="p-6 bg-gradient-to-br from-green-50 to-green-100 rounded-xl">
                                    <p class="text-sm text-green-800 mb-2">Current Balance</p>
                                    <p class="text-3xl font-bold text-green-900">
                                        <?php echo number_format($dashboard_stats['financial']['current_balance'] ?? 0, 2); ?>
                                    </p>
                                    <p class="text-sm text-green-700 mt-2">
                                        <?php echo $dashboard_stats['financial']['transaction_days'] ?? 0; ?> transaction days
                                    </p>
                                </div>
                            </div>
                            
                            <!-- Cost Trend Chart -->
                            <div class="h-80">
                                <canvas id="costTrendChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Budget Planning -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Budget Planning</h3>
                            
                            <!-- Burn Rate -->
                            <div class="mb-6 p-4 bg-gray-50 rounded-lg">
                                <div class="flex justify-between items-center mb-2">
                                    <span class="font-medium text-gray-700">Burn Rate Analysis</span>
                                    <?php if (isset($predictive_insights['insights']['burn_rate_analysis'])): ?>
                                        <span class="px-2 py-1 rounded text-xs font-medium 
                                            <?php echo $predictive_insights['insights']['burn_rate_analysis']['status'] == 'critical' ? 'bg-red-100 text-red-800' : 
                                                   ($predictive_insights['insights']['burn_rate_analysis']['status'] == 'warning' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800'); ?>">
                                            <?php echo ucfirst($predictive_insights['insights']['burn_rate_analysis']['status']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (isset($predictive_insights['insights']['burn_rate_analysis'])): ?>
                                    <div class="space-y-2 mt-3">
                                        <div class="flex justify-between text-sm">
                                            <span class="text-gray-600">Daily Usage</span>
                                            <span class="font-medium"><?php echo $predictive_insights['insights']['burn_rate_analysis']['avg_daily_usage']; ?></span>
                                        </div>
                                        <div class="flex justify-between text-sm">
                                            <span class="text-gray-600">Days Remaining</span>
                                            <span class="font-medium"><?php echo $predictive_insights['insights']['burn_rate_analysis']['days_remaining']; ?> days</span>
                                        </div>
                                        <?php if ($predictive_insights['insights']['burn_rate_analysis']['recommended_topup'] > 0): ?>
                                        <div class="flex justify-between text-sm">
                                            <span class="text-gray-600">Recommended Top-up</span>
                                            <span class="font-medium text-green-600">+<?php echo $predictive_insights['insights']['burn_rate_analysis']['recommended_topup']; ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-gray-500 text-sm mt-2">Insufficient data for burn rate analysis</p>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Cost Projection -->
                            <div class="p-4 bg-indigo-50 rounded-lg">
                                <h4 class="font-medium text-indigo-800 mb-3">30-Day Projection</h4>
                                <div class="space-y-3">
                                    <div>
                                        <div class="flex justify-between text-sm mb-1">
                                            <span class="text-gray-600">Estimated Cost</span>
                                            <span class="font-medium">
                                                <?php 
                                                $estimated_cost = ($dashboard_stats['financial']['avg_daily_cost'] ?? 0) * 30;
                                                echo number_format($estimated_cost, 2);
                                                ?>
                                            </span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="bg-indigo-500 h-2 rounded-full" style="width: 70%"></div>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex justify-between text-sm mb-1">
                                            <span class="text-gray-600">Recommended Budget</span>
                                            <span class="font-medium">
                                                <?php echo number_format($estimated_cost * 1.2, 2); ?>
                                            </span>
                                        </div>
                                        <p class="text-xs text-gray-500">Includes 20% buffer for unexpected usage</p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Cost Saving Tips -->
                            <div class="mt-6">
                                <h4 class="font-medium text-gray-900 mb-3">Cost Saving Tips</h4>
                                <ul class="space-y-2">
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mt-1 mr-2 text-sm"></i>
                                        <span class="text-sm text-gray-600">Schedule SMS during off-peak hours</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mt-1 mr-2 text-sm"></i>
                                        <span class="text-sm text-gray-600">Use message templates for consistency</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mt-1 mr-2 text-sm"></i>
                                        <span class="text-sm text-gray-600">Consolidate messages to reduce count</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Predictive Insights Tab -->
                <div id="predictiveTab" class="tab-pane <?php echo $report_type == 'predictive' ? 'block' : 'hidden'; ?>">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <!-- Predictions -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Usage Predictions</h3>
                            <?php if (!empty($predictive_insights['insights']['predictions'])): ?>
                                <div class="prediction-chart">
                                    <div class="h-64 mb-4">
                                        <canvas id="predictionChart"></canvas>
                                    </div>
                                    <div class="flex items-center justify-between mt-4">
                                        <div>
                                            <span class="text-sm text-gray-600">Confidence Level:</span>
                                            <div class="mt-1 confidence-bar <?php echo 'confidence-' . ($predictive_insights['insights']['predictions']['confidence'] ?? 'low'); ?>"></div>
                                        </div>
                                        <span class="text-sm font-medium capitalize">
                                            <?php echo $predictive_insights['insights']['predictions']['confidence'] ?? 'low'; ?> confidence
                                        </span>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-12">
                                    <i class="fas fa-chart-line text-4xl text-gray-300 mb-4"></i>
                                    <p class="text-gray-500">Insufficient data for predictions</p>
                                    <p class="text-sm text-gray-400 mt-2">Continue using the system to generate predictive insights</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Trends & Patterns -->
                        <div class="bg-white rounded-xl shadow p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Trend Analysis</h3>
                            <?php if (!empty($predictive_insights['insights'])): ?>
                                <div class="space-y-6">
                                    <!-- Trend -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="font-medium text-gray-700">Usage Trend</span>
                                            <?php 
                                            $trend = $predictive_insights['insights']['trend'] ?? 'stable';
                                            $trend_colors = [
                                                'growing_rapidly' => 'text-green-600 bg-green-100',
                                                'growing' => 'text-green-600 bg-green-50',
                                                'stable' => 'text-blue-600 bg-blue-50',
                                                'declining' => 'text-yellow-600 bg-yellow-50',
                                                'declining_rapidly' => 'text-red-600 bg-red-100'
                                            ];
                                            ?>
                                            <span class="px-3 py-1 rounded-full text-xs font-medium <?php echo $trend_colors[$trend] ?? 'bg-gray-100 text-gray-600'; ?>">
                                                <?php echo str_replace('_', ' ', ucfirst($trend)); ?>
                                            </span>
                                        </div>
                                        <p class="text-sm text-gray-600">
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
                                    
                                    <!-- Seasonality -->
                                    <div>
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="font-medium text-gray-700">Seasonality Pattern</span>
                                            <?php 
                                            $seasonality = $predictive_insights['insights']['seasonality'] ?? 'low_seasonality';
                                            $seasonality_colors = [
                                                'high_seasonality' => 'text-purple-600 bg-purple-100',
                                                'moderate_seasonality' => 'text-purple-600 bg-purple-50',
                                                'low_seasonality' => 'text-gray-600 bg-gray-50'
                                            ];
                                            ?>
                                            <span class="px-3 py-1 rounded-full text-xs font-medium <?php echo $seasonality_colors[$seasonality] ?? 'bg-gray-100 text-gray-600'; ?>">
                                                <?php echo str_replace('_', ' ', ucfirst($seasonality)); ?>
                                            </span>
                                        </div>
                                        <p class="text-sm text-gray-600">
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
                                    <p class="text-gray-500">No trend data available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Recommendations -->
                        <div class="bg-white rounded-xl shadow p-6 lg:col-span-2">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">AI Recommendations</h3>
                            <?php if (!empty($predictive_insights['insights']['recommendations'])): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($predictive_insights['insights']['recommendations'] as $rec): ?>
                                    <div class="p-4 border rounded-lg <?php echo $rec['priority'] == 'high' ? 'border-red-200 bg-red-50' : 
                                                                         ($rec['priority'] == 'medium' ? 'border-yellow-200 bg-yellow-50' : 'border-blue-200 bg-blue-50'); ?>">
                                        <div class="flex items-start">
                                            <div class="mr-3">
                                                <?php if ($rec['priority'] == 'high'): ?>
                                                    <i class="fas fa-exclamation-circle text-red-500"></i>
                                                <?php elseif ($rec['priority'] == 'medium'): ?>
                                                    <i class="fas fa-info-circle text-yellow-500"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-check-circle text-blue-500"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <p class="font-medium text-gray-900"><?php echo $rec['message']; ?></p>
                                                <div class="mt-2">
                                                    <?php if (isset($rec['action'])): ?>
                                                        <?php if ($rec['action'] == 'topup'): ?>
                                                            <button onclick="topupBalance(<?php echo $rec['amount'] ?? 0; ?>)" 
                                                                    class="px-3 py-1 bg-green-100 text-green-700 rounded text-sm hover:bg-green-200">
                                                                Top Up <?php echo $rec['amount']; ?> units
                                                            </button>
                                                        <?php elseif ($rec['action'] == 'review_strategy'): ?>
                                                            <button onclick="showStrategyGuide()" 
                                                                    class="px-3 py-1 bg-blue-100 text-blue-700 rounded text-sm hover:bg-blue-200">
                                                                View Guide
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-8">
                                    <i class="fas fa-robot text-4xl text-gray-300 mb-4"></i>
                                    <p class="text-gray-500">No recommendations available yet</p>
                                    <p class="text-sm text-gray-400 mt-2">Continue using the system to generate personalized recommendations</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Detailed Reports Tab -->
                <div id="detailedTab" class="tab-pane <?php echo $report_type == 'detailed' ? 'block' : 'hidden'; ?>">
                    <div class="bg-white rounded-xl shadow">
                        <div class="p-6 border-b">
                            <h3 class="text-lg font-bold text-gray-900">Generate Custom Reports</h3>
                            <p class="text-gray-600 mt-1">Create detailed reports for analysis and sharing</p>
                        </div>
                        
                        <div class="p-6">
                            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                                <!-- Report Types -->
                                <div class="lg:col-span-2">
                                    <h4 class="font-medium text-gray-900 mb-4">Select Report Type</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <!-- Monthly Performance -->
                                        <button onclick="selectReport('monthly_performance')" 
                                                class="report-type p-6 text-left border-2 rounded-xl hover:border-blue-500 hover:bg-blue-50 transition-colors">
                                            <div class="flex items-center mb-3">
                                                <div class="p-3 bg-blue-100 rounded-lg mr-4">
                                                    <i class="fas fa-chart-line text-blue-600"></i>
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-900">Monthly Performance</p>
                                                    <p class="text-sm text-gray-500">Trends and growth analysis</p>
                                                </div>
                                            </div>
                                            <p class="text-sm text-gray-600">
                                                Detailed monthly breakdown of SMS volume, costs, and performance metrics with trend analysis.
                                            </p>
                                        </button>
                                        
                                        <!-- Financial Summary -->
                                        <button onclick="selectReport('financial_summary')" 
                                                class="report-type p-6 text-left border-2 rounded-xl hover:border-green-500 hover:bg-green-50 transition-colors">
                                            <div class="flex items-center mb-3">
                                                <div class="p-3 bg-green-100 rounded-lg mr-4">
                                                    <i class="fas fa-coins text-green-600"></i>
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-900">Financial Summary</p>
                                                    <p class="text-sm text-gray-500">Cost analysis and budgeting</p>
                                                </div>
                                            </div>
                                            <p class="text-sm text-gray-600">
                                                Comprehensive financial report including costs, balance history, and budget recommendations.
                                            </p>
                                        </button>
                                        
                                        <!-- Campaign Analysis -->
                                        <button onclick="selectReport('campaign_analysis')" 
                                                class="report-type p-6 text-left border-2 rounded-xl hover:border-purple-500 hover:bg-purple-50 transition-colors">
                                            <div class="flex items-center mb-3">
                                                <div class="p-3 bg-purple-100 rounded-lg mr-4">
                                                    <i class="fas fa-bullhorn text-purple-600"></i>
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-900">Campaign Analysis</p>
                                                    <p class="text-sm text-gray-500">Campaign performance insights</p>
                                                </div>
                                            </div>
                                            <p class="text-sm text-gray-600">
                                                Deep dive into campaign performance, ROI analysis, and engagement metrics.
                                            </p>
                                        </button>
                                        
                                        <!-- Comprehensive -->
                                        <button onclick="selectReport('comprehensive')" 
                                                class="report-type p-6 text-left border-2 rounded-xl hover:border-yellow-500 hover:bg-yellow-50 transition-colors">
                                            <div class="flex items-center mb-3">
                                                <div class="p-3 bg-yellow-100 rounded-lg mr-4">
                                                    <i class="fas fa-file-alt text-yellow-600"></i>
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-900">Comprehensive Report</p>
                                                    <p class="text-sm text-gray-500">All-in-one detailed analysis</p>
                                                </div>
                                            </div>
                                            <p class="text-sm text-gray-600">
                                                Complete analysis including all metrics, trends, predictions, and recommendations.
                                            </p>
                                        </button>
                                    </div>
                                    
                                    <!-- Report Parameters -->
                                    <div id="reportParams" class="mt-8 p-6 bg-gray-50 rounded-xl hidden">
                                        <h4 class="font-medium text-gray-900 mb-4">Report Parameters</h4>
                                        <form id="reportForm" method="GET" class="space-y-4">
                                            <input type="hidden" name="generate" value="1">
                                            <input type="hidden" name="report" id="selectedReport">
                                            
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                                        Time Period (Months)
                                                    </label>
                                                    <select name="months" class="w-full px-4 py-2 border rounded-lg">
                                                        <option value="1">1 Month</option>
                                                        <option value="3" selected>3 Months</option>
                                                        <option value="6">6 Months</option>
                                                        <option value="12">12 Months</option>
                                                        <option value="24">24 Months</option>
                                                    </select>
                                                </div>
                                                
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                                        Report Format
                                                    </label>
                                                    <select name="format" class="w-full px-4 py-2 border rounded-lg">
                                                        <option value="csv">CSV</option>
                                                        <option value="json">JSON</option>
                                                        <option value="pdf">PDF</option>
                                                        <option value="excel">Excel</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                                    Custom Date Range (Optional)
                                                </label>
                                                <div class="flex space-x-2">
                                                    <input type="date" name="start_date" class="flex-1 px-4 py-2 border rounded-lg">
                                                    <span class="self-center">to</span>
                                                    <input type="date" name="end_date" class="flex-1 px-4 py-2 border rounded-lg">
                                                </div>
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                                    Include Sections
                                                </label>
                                                <div class="space-y-2">
                                                    <label class="flex items-center">
                                                        <input type="checkbox" name="sections[]" value="executive_summary" checked class="mr-2">
                                                        <span class="text-sm">Executive Summary</span>
                                                    </label>
                                                    <label class="flex items-center">
                                                        <input type="checkbox" name="sections[]" value="detailed_metrics" checked class="mr-2">
                                                        <span class="text-sm">Detailed Metrics</span>
                                                    </label>
                                                    <label class="flex items-center">
                                                        <input type="checkbox" name="sections[]" value="trend_analysis" checked class="mr-2">
                                                        <span class="text-sm">Trend Analysis</span>
                                                    </label>
                                                    <label class="flex items-center">
                                                        <input type="checkbox" name="sections[]" value="recommendations" checked class="mr-2">
                                                        <span class="text-sm">Recommendations</span>
                                                    </label>
                                                </div>
                                            </div>
                                            
                                            <div class="pt-4">
                                                <button type="submit" 
                                                        class="px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700">
                                                    <i class="fas fa-download mr-2"></i>Generate & Download Report
                                                </button>
                                                <button type="button" onclick="previewReport()" 
                                                        class="ml-3 px-6 py-3 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200">
                                                    <i class="fas fa-eye mr-2"></i>Preview Report
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                
                                <!-- Report Preview -->
                                <div class="bg-gray-50 rounded-xl p-6">
                                    <h4 class="font-medium text-gray-900 mb-4">Report Preview</h4>
                                    <div class="space-y-4">
                                        <!-- Sample Report Card -->
                                        <div class="bg-white p-4 rounded-lg shadow-sm">
                                            <div class="flex items-center justify-between mb-2">
                                                <span class="text-sm font-medium">Monthly Performance</span>
                                                <span class="text-xs text-gray-500">Sample</span>
                                            </div>
                                            <div class="space-y-2">
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-gray-600">Period</span>
                                                    <span>Last 3 months</span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-gray-600">Pages</span>
                                                    <span>12 pages</span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-gray-600">Generated</span>
                                                    <span>Just now</span>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Recent Reports -->
                                        <div>
                                            <h5 class="text-sm font-medium text-gray-900 mb-3">Recent Reports</h5>
                                            <div class="space-y-3">
                                                <div class="flex items-center justify-between p-3 bg-white rounded-lg">
                                                    <div>
                                                        <p class="text-sm font-medium">Financial Summary</p>
                                                        <p class="text-xs text-gray-500">Jan 2024</p>
                                                    </div>
                                                    <button class="text-blue-600 hover:text-blue-800">
                                                        <i class="fas fa-download"></i>
                                                    </button>
                                                </div>
                                                <div class="flex items-center justify-between p-3 bg-white rounded-lg">
                                                    <div>
                                                        <p class="text-sm font-medium">Campaign Analysis</p>
                                                        <p class="text-xs text-gray-500">Dec 2023</p>
                                                    </div>
                                                    <button class="text-blue-600 hover:text-blue-800">
                                                        <i class="fas fa-download"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Report Tips -->
                                        <div class="p-4 bg-blue-50 rounded-lg">
                                            <h5 class="text-sm font-medium text-blue-800 mb-2">Report Tips</h5>
                                            <ul class="text-xs text-blue-700 space-y-1">
                                                <li class="flex items-start">
                                                    <i class="fas fa-check mt-1 mr-2 text-xs"></i>
                                                    <span>Use CSV for data analysis in Excel</span>
                                                </li>
                                                <li class="flex items-start">
                                                    <i class="fas fa-check mt-1 mr-2 text-xs"></i>
                                                    <span>Use PDF for sharing with stakeholders</span>
                                                </li>
                                                <li class="flex items-start">
                                                    <i class="fas fa-check mt-1 mr-2 text-xs"></i>
                                                    <span>JSON is best for API integration</span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Logs Tab -->
                <div id="logsTab" class="tab-pane <?php echo $report_type == 'logs' ? 'block' : 'hidden'; ?>">
                    <div class="bg-white rounded-xl shadow">
                        <div class="p-6 border-b">
                            <h3 class="text-lg font-bold text-gray-900">SMS Logs</h3>
                            <p class="text-gray-600 mt-1">Filter, review, and export your SMS logs</p>
                        </div>
                        <div class="p-6">
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
                                <input type="hidden" name="report" value="logs" />
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                                    <input type="date" name="log_start" value="<?php echo htmlspecialchars($log_start); ?>" class="w-full px-3 py-2 border rounded-lg" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                                    <input type="date" name="log_end" value="<?php echo htmlspecialchars($log_end); ?>" class="w-full px-3 py-2 border rounded-lg" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                                    <select name="log_status" class="w-full px-3 py-2 border rounded-lg">
                                        <option value="" <?php echo $log_status === '' ? 'selected' : ''; ?>>All</option>
                                        <option value="sent" <?php echo $log_status === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                        <option value="failed" <?php echo $log_status === 'failed' ? 'selected' : ''; ?>>Failed</option>
                                        <option value="pending" <?php echo $log_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Recipient</label>
                                    <input type="text" name="log_recipient" value="<?php echo htmlspecialchars($log_recipient); ?>" placeholder="e.g. +123..." class="w-full px-3 py-2 border rounded-lg" />
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Apply</button>
                                    <a href="report.php?report=logs&export=csv&log_start=<?php echo urlencode($log_start); ?>&log_end=<?php echo urlencode($log_end); ?>&log_status=<?php echo urlencode($log_status); ?>&log_recipient=<?php echo urlencode($log_recipient); ?>" class="px-4 py-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200">
                                        <i class="fas fa-file-csv mr-2"></i>Export CSV
                                    </a>
                                </div>
                            </form>

                            <div class="overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead>
                                        <tr class="bg-gray-50">
                                            <th class="px-4 py-2 text-left">Date</th>
                                            <th class="px-4 py-2 text-left">Recipient</th>
                                            <th class="px-4 py-2 text-left">Message</th>
                                            <th class="px-4 py-2 text-left">Status</th>
                                            <th class="px-4 py-2 text-left">Cost</th>
                                            <th class="px-4 py-2 text-left">Gateway Response</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($logs_data)): ?>
                                            <?php foreach ($logs_data as $log): ?>
                                            <tr class="border-t">
                                                <td class="px-4 py-2 whitespace-nowrap"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($log['sent_at']))); ?></td>
                                                <td class="px-4 py-2 break-all"><?php echo htmlspecialchars($log['recipient']); ?></td>
                                                <td class="px-4 py-2 max-w-xs truncate" title="<?php echo htmlspecialchars($log['message']); ?>"><?php echo htmlspecialchars($log['message']); ?></td>
                                                <td class="px-4 py-2">
                                                    <span class="px-2 py-1 rounded text-xs <?php 
                                                        echo $log['status'] === 'sent' ? 'bg-green-100 text-green-800' : ($log['status'] === 'failed' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'); ?>">
                                                        <?php echo htmlspecialchars(ucfirst($log['status'])); ?>
                                                    </span>
                                                </td>
                                                <td class="px-4 py-2"><?php echo number_format((float)$log['cost'], 2); ?></td>
                                                <td class="px-4 py-2 max-w-xs truncate" title="<?php echo htmlspecialchars($log['gateway_response'] ?? ''); ?>"><?php echo htmlspecialchars($log['gateway_response'] ?? ''); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="px-4 py-6 text-center text-gray-500">No logs found for the selected filters.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-gray-600">Showing page <?php echo $page; ?> of <?php echo $total_pages; ?> (<?php echo $total_rows; ?> records)</div>
                                <div class="flex gap-2">
                                    <?php 
                                    $base = 'report.php?report=logs&log_start=' . urlencode($log_start) . '&log_end=' . urlencode($log_end) . '&log_status=' . urlencode($log_status) . '&log_recipient=' . urlencode($log_recipient);
                                    if ($page > 1): ?>
                                        <a class="px-3 py-2 border rounded" href="<?php echo $base . '&page=' . ($page - 1); ?>">Prev</a>
                                    <?php endif; ?>
                                    <?php if ($page < $total_pages): ?>
                                        <a class="px-3 py-2 border rounded" href="<?php echo $base . '&page=' . ($page + 1); ?>">Next</a>
                                    <?php endif; ?>
                                </div>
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
        
        // Remove active class from all buttons
        document.querySelectorAll('.tab-button').forEach(button => {
            button.classList.remove('border-blue-500', 'text-blue-600');
            button.classList.add('border-transparent', 'text-gray-500');
        });
        
        // Show selected tab
        document.getElementById(tabName + 'Tab').classList.remove('hidden');
        
        // Add active class to selected button
        const activeButton = Array.from(document.querySelectorAll('.tab-button')).find(button => 
            button.textContent.includes(tabName.charAt(0).toUpperCase() + tabName.slice(1))
        );
        if (activeButton) {
            activeButton.classList.remove('border-transparent', 'text-gray-500');
            activeButton.classList.add('border-blue-500', 'text-blue-600');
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