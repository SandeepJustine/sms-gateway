<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../config/config.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$env = isset($_GET['env']) ? trim((string)$_GET['env']) : 'sandbox';
if ($env !== 'sandbox' && $env !== 'live') $env = 'sandbox';

try {
    $res = onekhusaGetAccessToken($pdo, $env);
    if ($res['success']) {
        echo json_encode(['success' => true, 'access_token' => $res['token'], 'expires_at' => $res['expires'] ?? '', 'raw' => $res['raw'] ?? null]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => $res['message'] ?? 'Failed to get token',
            'http_code' => $res['http_code'] ?? 0,
            'missing_fields' => $res['missing_fields'] ?? [],
        ]);
    }
} catch (Exception $e) {
    error_log('onekhusa_get_access_token error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
