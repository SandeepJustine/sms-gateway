<?php
// Handle top-up request: records intent in balance_history without altering sms_balance
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../config/constants.php';
require_once '../config/config.php';
require_once '../includes/mailer.php';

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
    $stmt = $pdo->prepare('SELECT sms_balance, username, email FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $current = isset($row['sms_balance']) ? (int)$row['sms_balance'] : 0;

    // Calculate SMS units from the topup amount
    $units = ($qty !== null && $qty > 0) ? $qty : (int)floor($amount / (int)DEFAULT_SMS_RATE);
    $newBalance = $current + $units;

    // Update user's sms_balance
    $upd = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
    $upd->execute([$newBalance, $_SESSION['user_id']]);

    // Record credit in balance_history
    $details = [];
    if ($qty !== null) $details[] = 'qty=' . $qty;
    if ($method) $details[] = 'method=' . $method;
    if (!empty($meta['mobile_number'])) $details[] = 'mobile=' . preg_replace('/\s+/', '', (string)$meta['mobile_number']);
    if (!empty($meta['bank_reference'])) $details[] = 'ref=' . (string)$meta['bank_reference'];
    $desc = sprintf('Top-up: +%d unit(s)', $units) . (count($details) ? ' (' . implode(', ', $details) . ')' : '');
    $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
    $ins->execute([$_SESSION['user_id'], $amount, $current, $newBalance, $desc]);

    // Send email notification
    try {
        send_transaction_email([
            'type'        => 'topup',
            'username'    => $row['username'] ?? 'User',
            'user_email'  => $row['email']    ?? '',
            'amount'      => $amount,
            'units'       => $units,
            'new_balance' => $newBalance,
            'reference'   => $meta['bank_reference'] ?? ('TU' . $_SESSION['user_id'] . time()),
            'method'      => $method ?? 'Manual',
        ]);
    } catch (Exception $ex) {
        error_log('[mailer] request_topup email failed: ' . $ex->getMessage());
    }

    echo json_encode(['success' => true, 'new_balance' => $newBalance, 'units_added' => $units]);
} catch (Exception $e) {
    error_log('Top-up error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
