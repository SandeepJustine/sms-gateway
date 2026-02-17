<?php
// Handle top-up request: records intent in balance_history without altering sms_balance
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../config/constants.php';
require_once '../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$amount = isset($data['amount']) ? (float)$data['amount'] : 0;
$qty = isset($data['sms_quantity']) ? (int)$data['sms_quantity'] : null;
$method = isset($data['payment_method']) ? trim((string)$data['payment_method']) : null;
$meta = isset($data['meta']) && is_array($data['meta']) ? $data['meta'] : [];
if (!is_numeric($amount) || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amount']);
    exit;
}

try {
    // Get current balance
    $stmt = $pdo->prepare('SELECT sms_balance FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $current = isset($row['sms_balance']) ? (float)$row['sms_balance'] : 0.0;

    // Record request in balance_history as a pending credit (does not update users table)
    $details = [];
    if ($qty !== null) $details[] = 'qty=' . $qty;
    if ($method) $details[] = 'method=' . $method;
    if (!empty($meta['mobile_number'])) $details[] = 'mobile=' . preg_replace('/\s+/', '', (string)$meta['mobile_number']);
    if (!empty($meta['bank_reference'])) $details[] = 'ref=' . (string)$meta['bank_reference'];
    $desc = 'Top-up request pending approval' . (count($details) ? ' (' . implode(', ', $details) . ')' : '');
    $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
    $ins->execute([$_SESSION['user_id'], $amount, $current, $current, $desc]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log('Top-up error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
