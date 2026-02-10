<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

if (!$auth->isLoggedIn() || !$auth->isAdmin()) {
    header("Location: ../login.php");
    exit();
}

// Get system-wide analytics
$system_stats = [
    'total_users' => 0,
    'active_users' => 0,
    'total_sms' => 0,
    'total_revenue' => 0,
    'avg_delivery_rate' => 0
];

// Fetch system statistics
$stats_query = "
    SELECT 
        COUNT(DISTINCT u.id) as total_users,
        COUNT(DISTINCT CASE WHEN u.status = 'active' THEN u.id END) as active_users,
        SUM(CASE WHEN l.status = 'sent' THEN 1 ELSE 0 END) as total_sms,
        SUM(l.cost) as total_revenue,
        AVG(CASE WHEN l.status = 'sent' THEN 1 ELSE 0 END) * 100 as avg_delivery_rate
    FROM users u
    LEFT JOIN sms_logs l ON u.id = l.user_id
    WHERE u.role = 'client'
";

$stats_stmt = $db->query($stats_query);
$system_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Get top users by SMS volume
$top_users_query = "
    SELECT 
        u.username,
        u.email,
        u.sms_balance,
        COUNT(l.id) as total_sms,
        SUM(l.cost) as total_spent
    FROM users u
    LEFT JOIN sms_logs l ON u.id = l.user_id
    WHERE u.role = 'client'
    GROUP BY u.id
    ORDER BY total_sms DESC
    LIMIT 10
";

$top_users_stmt = $db->query($top_users_query);
$top_users = $top_users_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>System Analytics - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-100">
    <div class="p-6">
        <h1 class="text-3xl font-bold mb-8">System Analytics Dashboard</h1>
        
        <!-- System Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="bg-white p-6 rounded-xl shadow">
                <p class="text-gray-500">Total Users</p>
                <p class="text-3xl font-bold"><?php echo $system_stats['total_users']; ?></p>
                <p class="text-sm text-green-600"><?php echo $system_stats['active_users']; ?> active</p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow">
                <p class="text-gray-500">Total SMS Sent</p>
                <p class="text-3xl font-bold"><?php echo number_format($system_stats['total_sms']); ?></p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow">
                <p class="text-gray-500">Total Revenue</p>
                <p class="text-3xl font-bold">$<?php echo number_format($system_stats['total_revenue'], 2); ?></p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow">
                <p class="text-gray-500">Avg Delivery Rate</p>
                <p class="text-3xl font-bold"><?php echo round($system_stats['avg_delivery_rate'], 1); ?>%</p>
            </div>
        </div>
        
        <!-- Charts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
            <div class="bg-white p-6 rounded-xl shadow">
                <h2 class="text-xl font-bold mb-4">User Growth</h2>
                <canvas id="userGrowthChart"></canvas>
            </div>
            <div class="bg-white p-6 rounded-xl shadow">
                <h2 class="text-xl font-bold mb-4">SMS Volume Trend</h2>
                <canvas id="smsVolumeChart"></canvas>
            </div>
        </div>
        
        <!-- Top Users -->
        <div class="bg-white rounded-xl shadow">
            <div class="p-6 border-b">
                <h2 class="text-xl font-bold">Top Users by SMS Volume</h2>
            </div>
            <div class="p-6">
                <table class="w-full">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left p-3">User</th>
                            <th class="text-left p-3">SMS Sent</th>
                            <th class="text-left p-3">Total Spent</th>
                            <th class="text-left p-3">Current Balance</th>
                            <th class="text-left p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_users as $user): ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="p-3">
                                <p class="font-medium"><?php echo htmlspecialchars($user['username']); ?></p>
                                <p class="text-sm text-gray-500"><?php echo htmlspecialchars($user['email']); ?></p>
                            </td>
                            <td class="p-3"><?php echo number_format($user['total_sms']); ?></td>
                            <td class="p-3">$<?php echo number_format($user['total_spent'], 2); ?></td>
                            <td class="p-3"><?php echo number_format($user['sms_balance'], 2); ?></td>
                            <td class="p-3">
                                <button onclick="viewUserAnalytics(<?php echo $user['id']; ?>)" 
                                        class="px-3 py-1 bg-blue-100 text-blue-700 rounded text-sm">
                                    View Analytics
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
    function viewUserAnalytics(userId) {
        window.location.href = 'user-analytics.php?id=' + userId;
    }
    
    // Initialize charts
    document.addEventListener('DOMContentLoaded', function() {
        // User Growth Chart
        const userGrowthCtx = document.getElementById('userGrowthChart').getContext('2d');
        new Chart(userGrowthCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'New Users',
                    data: [12, 19, 15, 25, 22, 30],
                    borderColor: 'rgb(59, 130, 246)',
                    tension: 0.4
                }]
            }
        });
        
        // SMS Volume Chart
        const smsVolumeCtx = document.getElementById('smsVolumeChart').getContext('2d');
        new Chart(smsVolumeCtx, {
            type: 'bar',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'SMS Sent',
                    data: [1200, 1900, 1500, 2500, 2200, 3000],
                    backgroundColor: 'rgb(34, 197, 94)'
                }]
            }
        });
    });
    </script>
</body>
</html>