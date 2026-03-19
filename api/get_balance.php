<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user_id'];

try {
    // Fetch user details
    $stmt = $pdo->prepare('SELECT `api-key`, sms_balance FROM users WHERE id = ?');
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    if (empty($user['api-key'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'API key not set']);
        exit;
    }

    // Call gateway balance
    $gateway = fetchGatewayBalance($user['api-key']);
    if (!$gateway['success']) {
        http_response_code($gateway['http_code'] ?: 502);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to fetch gateway balance',
            'details' => $gateway['message'],
            'http_code' => $gateway['http_code'],
            'provider_status' => $gateway['status'] ?? '',
        ]);
        exit;
    }

    $gateway_balance = (float)($gateway['balance'] ?? 0);
    $local_balance = (float)$user['sms_balance'];

    // Persist provider balance to DB immediately (as integer SMS units)
    try {
        $persist_units = (int)floor($gateway_balance);
        $upd = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
        $upd->execute([$persist_units, $user_id]);
        $local_balance = (float)$persist_units; // reflect updated value in response
    } catch (Exception $e) {
        // Do not fail the API if persistence fails; include a hint
        error_log('Persist balance failed: ' . $e->getMessage());
    }

    // Compute metrics from sms_logs
    $today = date('Y-m-d');

    // Total counts
    $qTotal = $pdo->prepare("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) as failed
        FROM sms_logs WHERE user_id = ?");
    $qTotal->execute([$user_id]);
    $tot = $qTotal->fetch(PDO::FETCH_ASSOC);

    // Today counts
    $qToday = $pdo->prepare("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) as failed
        FROM sms_logs WHERE user_id = ? AND DATE(sent_at) = ?");
    $qToday->execute([$user_id, $today]);
    $tod = $qToday->fetch(PDO::FETCH_ASSOC);

    // Last 30 days for rate
    $start30 = date('Y-m-d', strtotime('-30 days'));
    $q30 = $pdo->prepare("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) as failed
        FROM sms_logs WHERE user_id = ? AND DATE(sent_at) BETWEEN ? AND ?");
    $q30->execute([$user_id, $start30, $today]);
    $r30 = $q30->fetch(PDO::FETCH_ASSOC);

    $delivery_rate_30 = ((int)$r30['total'] > 0) ? round(((int)$r30['sent'] / (int)$r30['total']) * 100, 2) : 0.0;

    // Remaining balance interpretations
    // - gateway_balance: authoritative from provider (if available)
    // - local_balance: internal counter of remaining SMS units
    $result = [
        'success' => true,
        'gateway_balance' => $gateway_balance,
        'local_balance' => $local_balance,
        'provider' => [
            'status' => $gateway['status'] ?? '',
            'message' => $gateway['message'] ?? '',
        ],
        'messages' => [
            'total' => (int)($tot['total'] ?? 0),
            'sent' => (int)($tot['sent'] ?? 0),
            'failed' => (int)($tot['failed'] ?? 0),
            'today' => [
                'total' => (int)($tod['total'] ?? 0),
                'sent' => (int)($tod['sent'] ?? 0),
                'failed' => (int)($tod['failed'] ?? 0),
            ],
            'last_30_days' => [
                'total' => (int)($r30['total'] ?? 0),
                'sent' => (int)($r30['sent'] ?? 0),
                'failed' => (int)($r30['failed'] ?? 0),
                'delivery_rate_percent' => $delivery_rate_30,
            ],
        ],
    ];

    http_response_code(200);
    echo json_encode($result);
} catch (Exception $e) {
    error_log('Get Balance error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
