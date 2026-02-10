<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/analytics.php';

header('Content-Type: application/json');

// Check authentication
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];
$user_id = $_SESSION['user_id'];
$analytics = new AnalyticsProcessor($db);

switch($method) {
    case 'GET':
        $action = $_GET['action'] ?? '';
        
        switch($action) {
            case 'dashboard_stats':
                $period = $_GET['period'] ?? '30days';
                $stats = $analytics->getDashboardStats($user_id, $period);
                echo json_encode(['success' => true, 'data' => $stats]);
                break;
                
            case 'predictive_insights':
                $insights = $analytics->getPredictiveInsights($user_id);
                echo json_encode(['success' => true, 'data' => $insights]);
                break;
                
            case 'generate_report':
                $report_type = $_GET['report_type'] ?? 'monthly_performance';
                $params = [
                    'months' => $_GET['months'] ?? 6,
                    'start_date' => $_GET['start_date'] ?? null,
                    'end_date' => $_GET['end_date'] ?? null
                ];
                $report = $analytics->generateReport($user_id, $report_type, $params);
                echo json_encode(['success' => true, 'report' => $report]);
                break;
                
            case 'export_report':
                $report_type = $_GET['report_type'] ?? 'monthly_performance';
                $format = $_GET['format'] ?? 'csv';
                $params = [
                    'months' => $_GET['months'] ?? 6
                ];
                $report = $analytics->generateReport($user_id, $report_type, $params);
                $export = $analytics->exportReport($report, $format);
                echo json_encode(['success' => true, 'export' => $export]);
                break;
                
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
        break;
        
    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $action = $data['action'] ?? '';
        
        switch($action) {
            case 'update_analytics':
                $date = $data['date'] ?? null;
                $result = $analytics->updateDailyAnalytics($user_id, $date);
                echo json_encode(['success' => $result]);
                break;
                
            case 'create_custom_report':
                $report_config = $data['config'] ?? [];
                $report = $analytics->generateReport($user_id, 'custom', $report_config);
                echo json_encode(['success' => true, 'report' => $report]);
                break;
                
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
?>