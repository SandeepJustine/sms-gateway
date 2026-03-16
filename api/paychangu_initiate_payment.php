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

try {
    // Read raw JSON input
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);

    if (!is_array($input)) {
        echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
        exit;
    }

    // Determine requested payment method. Support legacy mobile-money flow and new direct bank transfer flow.
    $paymentMethod = isset($input['payment_method']) ? trim((string)$input['payment_method']) : '';

    // Treat these as direct bank transfer flows
    $isDirect = ($paymentMethod === 'mobile_bank_transfer' || $paymentMethod === 'bank_transfer' || $paymentMethod === 'direct_bank_transfer');

    $payload = [];
    if ($isDirect) {
        // Direct Charge / Bank Transfer initialization expects at least currency (and usually amount)
        if (empty($input['currency'])) {
            echo json_encode(['success' => false, 'message' => 'currency is required for direct bank transfer']);
            exit;
        }
        $payload['currency'] = (string)$input['currency'];
        $payload['payment_method'] = $paymentMethod ?: 'mobile_bank_transfer';
        $optionalFields = ['amount','reference_id','metadata','callback_url','description'];
        foreach ($optionalFields as $f) {
            if (isset($input[$f])) $payload[$f] = $input[$f];
        }
    } else {
        // Legacy mobile-money flow
        $operatorRef = isset($input['mobile_money_operator_ref_id']) ? trim((string)$input['mobile_money_operator_ref_id']) : '';
        if ($operatorRef === '') {
            echo json_encode(['success' => false, 'message' => 'mobile_money_operator_ref_id is required']);
            exit;
        }
        $payload = ['mobile_money_operator_ref_id' => $operatorRef];
        $optionalFields = ['amount','currency','phone','callback_url','reference_id','metadata'];
        foreach ($optionalFields as $f) {
            if (isset($input[$f])) $payload[$f] = $input[$f];
        }
    }

    // Ensure we provide a charge_id (provider requires it)
    if (empty($payload['reference_id']) && empty($payload['charge_id'])) {
        $payload['charge_id'] = generate_uuid_v4();
    } elseif (empty($payload['charge_id']) && !empty($payload['reference_id'])) {
        $payload['charge_id'] = (string)$payload['reference_id'];
    }

    // Normalize mobile number: provider expects digits-only (9 digits for local numbers)
    $mobileCandidate = '';
    if (!empty($payload['phone'])) $mobileCandidate = (string)$payload['phone'];
    if (empty($mobileCandidate) && !empty($payload['metadata']['mobile_number'])) $mobileCandidate = (string)$payload['metadata']['mobile_number'];
    if ($mobileCandidate !== '') {
        // remove non-digit characters and leading country code if present (+265 or 265)
        $digits = preg_replace('/\D+/', '', $mobileCandidate);
        if (strpos($digits, '265') === 0 && strlen($digits) > 9) {
            $digits = substr($digits, -9);
        }
        $payload['mobile'] = $digits;
    }

    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['paychangu_base_url']) ? rtrim((string)$conf['paychangu_base_url'], '/') : 'https://api.paychangu.com';
    // Choose endpoint based on flow
    if (!empty($isDirect)) {
        $url = $base . '/direct-charge/payments/initialize';
    } else {
        $url = $base . '/mobile-money/payments/initialize';
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    configureCurlSSL($ch);

    $headers = [
        'accept: application/json',
        'content-type: application/json',
    ];

    // If a PayChangu API key is configured, include it as Bearer token
    if (!empty($conf['paychangu_api_key'])) {
        $headers[] = 'Authorization: Bearer ' . $conf['paychangu_api_key'];
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    gateway_log('paychangu.payment.init.request', ['url' => $url, 'payload' => $payload, 'headers' => $headers]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $data = json_decode($response, true);
    gateway_log('paychangu.payment.init.response', ['http_code' => $httpCode, 'raw' => is_array($data) ? $data : $response]);

    // Normalize response data
    $providerData = is_array($data) ? ($data['data'] ?? $data) : $data;

    if ($httpCode === 200 || $httpCode === 201) {
        // Persist payment request similar to OneKhusa flow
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

            // Resolve amounts and reference for local persistence
            $amountVal = isset($payload['amount']) ? (float)$payload['amount'] : 0.0;
            $smsQtyVal = isset($payload['sms_quantity']) ? (int)$payload['sms_quantity'] : null;
            // Build a reference id for local tracking. Prefer request reference_id, then provider fields
            $localRef = isset($payload['reference_id']) && $payload['reference_id'] !== '' ? (string)$payload['reference_id'] : (string)($providerData['charge_id'] ?? $providerData['ref_id'] ?? ($providerData['ref'] ?? ''));
            if (empty($localRef)) $localRef = 'PC' . $_SESSION['user_id'] . time();

            $pr = $pdo->prepare('INSERT INTO payment_requests (user_id, environment, reference_number, idempotency_key, amount, sms_quantity, method, timed_account_number, expiry_date, provider_response, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $pr->execute([
                $_SESSION['user_id'], 'paychangu', $localRef, '', $amountVal, $smsQtyVal, ($isDirect ? 'bank' : 'mobile'), '', '', json_encode($data), 'initiated'
            ]);

            // Record pending credit in balance_history (amount stored is currency equivalent)
            try {
                $userStmt = $pdo->prepare('SELECT sms_balance FROM users WHERE id = ?');
                $userStmt->execute([$_SESSION['user_id']]);
                $userRow = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $current = isset($userRow['sms_balance']) ? (float)$userRow['sms_balance'] : 0.0;
                $details = [];
                if (!empty($payload['sms_quantity'])) $details[] = 'qty=' . $payload['sms_quantity'];
                $details[] = 'method=paychangu';
                $details[] = 'ref=' . $localRef;
                $desc = 'PayChangu initiated (' . implode(', ', $details) . ')';
                $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
                $ins->execute([$_SESSION['user_id'], (float)($payload['amount'] ?? $amount), $current, $current, $desc]);
            } catch (Exception $e) {
                error_log('balance_history insert failed: ' . $e->getMessage());
            }
        } catch (Exception $e) {
            error_log('paychangu_initiate persist failed: ' . $e->getMessage());
        }

        echo json_encode(['success' => true, 'data' => $data, 'reference' => $localRef, 'http_code' => $httpCode]);
    } else {
        echo json_encode(['success' => false, 'message' => $data['message'] ?? 'Failed to initialize payment', 'raw' => $data ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('paychangu_initiate_payment error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
