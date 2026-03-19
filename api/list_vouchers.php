<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';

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

try {
    $stmt = $pdo->prepare('SELECT id, voucher_code, amount, status, created_at, redeemed_at FROM vouchers WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
    $stmt->execute([$_SESSION['user_id']]);
    $vouchers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'vouchers' => $vouchers]);
} catch (Exception $e) {
    error_log('List vouchers error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
