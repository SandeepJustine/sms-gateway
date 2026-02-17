<?php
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
$reference = isset($data['reference']) ? trim((string)$data['reference']) : '';
$env = isset($data['environment']) ? trim((string)$data['environment']) : 'sandbox';
$smsQty = isset($data['sms_quantity']) ? (int)$data['sms_quantity'] : 0;
$amount = isset($data['amount']) ? (float)$data['amount'] : 0.0;
// Optional pre-fetched token provided by client
$providedToken = isset($data['access_token']) ? trim((string)$data['access_token']) : '';

if ($reference === '') {
    echo json_encode(['success' => false, 'message' => 'Missing reference']);
    exit;
}

try {
    // Use provided token if available; else get access token
    if ($providedToken !== '') {
        $token = $providedToken;
    } else {
        $tokenRes = onekhusaGetAccessToken($pdo, ($env === 'live' ? 'live' : 'sandbox'));
        if (!$tokenRes['success']) {
            echo json_encode(['success' => false, 'message' => 'Access token error: ' . ($tokenRes['message'] ?? 'Unknown')]);
            exit;
        }
        $token = $tokenRes['token'];
    }

    // Load merchant account number from config
    $conf = require '../config/config.php';
    $merchant = (int)($conf['merchant_account_number'] ?? 0);
    if ($merchant <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid merchant account number in config']);
        exit;
    }

    $base = ($env === 'live') ? 'https://api.onekhusa.com/v1' : 'https://api.onekhusa.com/sandbox/v1';
    $url = $base . '/collections/getTransaction';

    $payload = [
        'merchantAccountNumber' => $merchant,
        'transactionReferenceNumber' => $reference,
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
        'Accept-Language: en',
    ]);

    gateway_log('onekhusa.payment.check.request', [ 'url' => $url, 'env' => $env, 'reference' => $reference ]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        gateway_log('onekhusa.payment.check.error', [ 'curl_error' => $curlErr, 'env' => $env, 'ssl_insecure' => $insecure ]);
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $dataResp = json_decode($response, true);
    $statusLower = is_array($dataResp) && isset($dataResp['status']) ? strtolower((string)$dataResp['status']) : '';
    $providerMessage = is_array($dataResp) ? ($dataResp['message'] ?? '') : '';

    // Determine success: adjust according to OneKhusa spec if needed
    $isSuccess = ($httpCode === 200) && in_array($statusLower, ['success','ok','completed','paid']);

    // Update payment_requests row with latest provider response
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS payment_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            environment VARCHAR(32) NOT NULL,
            reference_number VARCHAR(128) NOT NULL,
            idempotency_key VARCHAR(64) NOT NULL,
            amount DECIMAL(18,2) NOT NULL,
            sms_quantity INT NULL,
            method VARCHAR(32) NOT NULL,
            timed_account_number VARCHAR(64) NULL,
            expiry_date VARCHAR(64) NULL,
            provider_response JSON NULL,
            status VARCHAR(32) NOT NULL DEFAULT "initiated",
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_ref (reference_number),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )');
        $upd = $pdo->prepare('UPDATE payment_requests SET provider_response = ?, status = ? WHERE reference_number = ? AND user_id = ?');
        $upd->execute([json_encode($dataResp), $isSuccess ? 'completed' : 'pending', $reference, $_SESSION['user_id']]);
    } catch (Exception $e) {
        error_log('payment_requests update failed: ' . $e->getMessage());
    }

    if ($isSuccess) {
        // Credit local balance with purchased SMS units
        $userStmt = $pdo->prepare('SELECT sms_balance FROM users WHERE id = ?');
        $userStmt->execute([$_SESSION['user_id']]);
        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $prevUnits = (int)($userRow['sms_balance'] ?? 0);
        $addUnits = max(0, (int)$smsQty);
        $newUnits = $prevUnits + $addUnits;

        $updBal = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
        $updBal->execute([$newUnits, $_SESSION['user_id']]);

        // Record credit in balance_history (amount corresponds to currency)
        try {
            $prevCurrency = (float)($prevUnits * (int)DEFAULT_SMS_RATE);
            $newCurrency = (float)($newUnits * (int)DEFAULT_SMS_RATE);
            $desc = sprintf('Top-up confirmed: +%d unit(s), ref=%s', $addUnits, $reference);
            $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
            $ins->execute([$_SESSION['user_id'], (float)$amount, $prevCurrency, $newCurrency, $desc]);
        } catch (Exception $e) {
            error_log('balance_history credit insert failed: ' . $e->getMessage());
        }

        echo json_encode(['success' => true, 'status' => $statusLower, 'message' => $providerMessage, 'units_added' => $addUnits, 'new_balance' => $newUnits, 'raw' => $dataResp]);
    } else {
        echo json_encode(['success' => false, 'status' => $statusLower, 'message' => $providerMessage, 'raw' => $dataResp, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('onekhusa_check_transaction error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
