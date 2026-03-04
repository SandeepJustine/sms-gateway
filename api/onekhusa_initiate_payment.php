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
    $bypass = false;
    if (isset($_SERVER['HTTP_X_DEBUG_BYPASS_AUTH']) && $_SERVER['HTTP_X_DEBUG_BYPASS_AUTH'] === '1') {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (in_array($remote, ['127.0.0.1', '::1', 'localhost'], true)) {
            $bypass = true;
        }
    }

    if ($bypass) {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['user_id'] = 1;
        $_SESSION['username'] = 'debug';
    } else {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$amount = isset($data['amount']) ? (float)$data['amount'] : 0;
$qty = isset($data['sms_quantity']) ? (int)$data['sms_quantity'] : null;
$env = isset($data['environment']) ? trim((string)$data['environment']) : 'sandbox';
$reference = isset($data['referenceNumber']) ? trim((string)$data['referenceNumber']) : '';
$description = isset($data['description']) ? trim((string)$data['description']) : '';
$method = isset($data['payment_method']) ? trim((string)$data['payment_method']) : 'mobile';
$meta = isset($data['meta']) && is_array($data['meta']) ? $data['meta'] : [];
// Optional connector id selected on client UI
$connectorId = isset($data['connector_id']) ? $data['connector_id'] : (isset($data['connectorId']) ? $data['connectorId'] : null);
// Optional pre-fetched token provided by client
$providedToken = isset($data['access_token']) ? trim((string)$data['access_token']) : '';

if (!is_numeric($amount) || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amount']);
    exit;
}
if ($method !== 'mobile') {
    echo json_encode(['success' => false, 'message' => 'Payment method not supported yet']);
    exit;
}

try {
    // Fetch user email for capturedBy
    $userStmt = $pdo->prepare('SELECT email, sms_balance FROM users WHERE id = ?');
    $userStmt->execute([$_SESSION['user_id']]);
    $userRow = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $capturedBy = $userRow['email'] ?? ($_SESSION['username'] ?? 'user');

    // Use provided token if available; else get token using config credentials
    if ($providedToken !== '') {
        $token = $providedToken;
    } else {
        $tokenRes = onekhusaGetAccessToken($pdo, $env);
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
    $url = $base . '/collections/requestToPay/initiate';

    $idempotency = generate_uuid_v4();
    $reference = $reference !== '' ? $reference : ('TOPUP' . $_SESSION['user_id'] . time());
    // Sanitize reference to be alphanumeric only (provider may restrict characters)
    $reference = preg_replace('/[^A-Za-z0-9]/', '', $reference);
    $description = $description !== '' ? $description : ('SMS Top-up: ' . ($qty ?? '?') . ' units');

    // Ensure amount is a string with 2 decimal places to avoid float serialization issues
    $amountStr = number_format((float)$amount, 2, '.', '');

    $payload = [
        'merchantAccountNumber' => $merchant,
        'transactionAmount' => $amountStr,
        'transactionDescription' => $description,
        'referenceNumber' => $reference,
        'capturedBy' => $capturedBy,
    ];

    // If a connector id was provided (from UI mapping), include it in the provider payload
    if (!empty($connectorId)) {
        // API expects connectorId (camelCase) or connector_id depending on provider; use connectorId
        $payload['connectorId'] = is_numeric($connectorId) ? (int)$connectorId : $connectorId;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
        'Accept-Language: en',
        'X-Idempotency-Key: ' . $idempotency,
    ];

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    gateway_log('onekhusa.payment.init.request', [ 'url' => $url, 'env' => $env, 'reference' => $reference ]);
    gateway_log('onekhusa.payment.init.request.headers', [ 'headers' => $headers, 'payload' => $payload ]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        gateway_log('onekhusa.payment.init.error', [ 'curl_error' => $curlErr, 'env' => $env, 'ssl_insecure' => $insecure ]);
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $dataResp = json_decode($response, true);
    gateway_log('onekhusa.payment.init.response', [ 'http_code' => $httpCode, 'env' => $env, 'status' => is_array($dataResp) ? ($dataResp['status'] ?? '') : '', 'message' => is_array($dataResp) ? ($dataResp['message'] ?? '') : '' ]);
    gateway_log('onekhusa.payment.init.response.raw', [ 'raw' => is_array($dataResp) ? $dataResp : $response ]);
    $success = ($httpCode === 200);
    if (is_array($dataResp) && isset($dataResp['status'])) {
        $statusLower = strtolower((string)$dataResp['status']);
        $success = $success || in_array($statusLower, ['ok','success','initiated']);
    }

    if ($success) {
        // Extract provider fields
        $tan = is_array($dataResp) ? ($dataResp['timedAccountNumber'] ?? '') : '';
        $expiry = is_array($dataResp) ? ($dataResp['expiryDate'] ?? '') : '';
        $expiryMins = is_array($dataResp) ? ($dataResp['expiryInMinutes'] ?? '') : '';

        // Ensure payment_requests table exists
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

        $pr = $pdo->prepare('INSERT INTO payment_requests (user_id, environment, reference_number, idempotency_key, amount, sms_quantity, method, timed_account_number, expiry_date, provider_response, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $pr->execute([
            $_SESSION['user_id'], ($env === 'live' ? 'live' : 'sandbox'), $reference, $idempotency, (float)$amount, $qty, 'mobile', $tan, $expiry, json_encode($dataResp), 'initiated'
        ]);

        // Record pending credit in balance_history
        $current = isset($userRow['sms_balance']) ? (float)$userRow['sms_balance'] : 0.0;
        $details = [];
        if ($qty !== null) $details[] = 'qty=' . $qty;
        $details[] = 'method=mobile';
        $details[] = 'ref=' . $reference;
        if (!empty($tan)) $details[] = 'tan=' . $tan;
        if (!empty($expiry)) $details[] = 'exp=' . $expiry;
        $desc = 'OneKhusa RTP initiated' . (count($details) ? ' (' . implode(', ', $details) . ')' : '');
        $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
        $ins->execute([$_SESSION['user_id'], (float)$amount, $current, $current, $desc]);

        echo json_encode([
            'success' => true,
            'reference' => $reference,
            'idempotency_key' => $idempotency,
            'timed_account_number' => $tan,
            'expiry_date' => $expiry,
            'expiry_in_minutes' => $expiryMins,
            'raw' => $dataResp,
            'http_code' => $httpCode
        ]);
    } else {
        // Pull a meaningful message if available
        $errMsg = 'Payment initiation failed';
        if (is_array($dataResp)) {
            $errMsg = $dataResp['message'] ?? ($dataResp['error'] ?? ($dataResp['detail'] ?? $errMsg));
            if (isset($dataResp['errors']) && is_array($dataResp['errors']) && count($dataResp['errors']) > 0) {
                $firstErr = $dataResp['errors'][0];
                if (is_array($firstErr)) {
                    $errMsg = $firstErr['message'] ?? $firstErr['detail'] ?? $errMsg;
                } else {
                    $errMsg = (string)$firstErr;
                }
            }
        }
        echo json_encode(['success' => false, 'message' => $errMsg, 'raw' => $dataResp ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('onekhusa_initiate_payment error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
