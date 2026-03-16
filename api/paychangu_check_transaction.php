<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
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
$chargeId = isset($data['reference']) ? trim((string)$data['reference']) : (isset($data['charge_id']) ? trim((string)$data['charge_id']) : '');
$traceId = isset($data['trace_id']) ? trim((string)$data['trace_id']) : '';
$smsQty = isset($data['sms_quantity']) ? (int)$data['sms_quantity'] : 0;
$amount = isset($data['amount']) ? (float)$data['amount'] : 0.0;

if ($chargeId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing reference/charge id']);
    exit;
}

try {
    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['paychangu_base_url']) ? rtrim((string)$conf['paychangu_base_url'], '/') : 'https://api.paychangu.com';

    // If a trace_id is provided (or can be resolved from local DB for this reference) prefer using direct-charge verify for bank transfers
    $useDirectVerify = false;
    if (!empty($traceId)) {
        $useDirectVerify = true;
    } else {
        // try to resolve trace_id from local payment_requests where reference_number matches
        if (!empty($chargeId)) {
            try {
                $stmt = $pdo->prepare('SELECT provider_response, method FROM payment_requests WHERE reference_number = ? AND user_id = ? LIMIT 1');
                $stmt->execute([$chargeId, $_SESSION['user_id']]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $method = $row['method'] ?? '';
                    if (strtolower($method) === 'bank') {
                        $prov = json_decode($row['provider_response'], true);
                        $traceId = $prov['data']['transaction']['trace_id'] ?? $prov['data']['trace_id'] ?? '';
                        if (!empty($traceId)) $useDirectVerify = true;
                    }
                }
            } catch (Exception $e) {
                // ignore DB lookup errors and fall back to chargeId verify
            }
        }
    }

    if ($useDirectVerify && !empty($traceId)) {
        $url = $base . '/direct-charge/payments/' . urlencode($traceId) . '/verify';
    } else {
        $url = $base . '/mobile-money/payments/' . urlencode($chargeId) . '/verify';
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    configureCurlSSL($ch);

    $headers = [ 'accept: application/json' ];
    if (!empty($conf['paychangu_api_key'])) {
        $headers[] = 'Authorization: Bearer ' . $conf['paychangu_api_key'];
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    gateway_log('paychangu.payment.verify.request', ['url' => $url, 'charge_id' => $chargeId, 'trace_id' => $traceId, 'direct_verify' => $useDirectVerify]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $dataResp = json_decode($response, true);
    gateway_log('paychangu.payment.verify.response', ['http_code' => $httpCode, 'raw' => is_array($dataResp) ? $dataResp : $response]);

    // Determine success based on provider response
    $status = '';
    if (is_array($dataResp)) {
        $status = strtolower((string)($dataResp['status'] ?? ($dataResp['data']['status'] ?? '')));
    }
    $isSuccess = in_array($status, ['success','successful','ok','completed','paid']);

    // Update payment_requests with provider response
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

        // Determine which local reference to update: prefer provided chargeId, otherwise try provider fields, otherwise traceId
        $updateRef = $chargeId ?: ($dataResp['data']['transaction']['ref_id'] ?? $dataResp['data']['transaction']['charge_id'] ?? $traceId);
        $upd = $pdo->prepare('UPDATE payment_requests SET provider_response = ?, status = ? WHERE reference_number = ? AND user_id = ?');
        $upd->execute([json_encode($dataResp), $isSuccess ? 'completed' : 'pending', $updateRef, $_SESSION['user_id']]);
    } catch (Exception $e) {
        error_log('payment_requests update failed: ' . $e->getMessage());
    }

    if ($isSuccess) {
        // If configured, request a voucher from HostingMW and then redeem it to credit the client's balance
        $hostingResult = null;
        try {
            $hostingBase = isset($conf['hostingmw_api_base']) ? rtrim($conf['hostingmw_api_base'], '/') : '';
            $hostingKey = isset($conf['hostingmw_api_key']) ? trim((string)$conf['hostingmw_api_key']) : '';
            if (!empty($hostingBase) && !empty($hostingKey) && $amount > 0) {
                // 1) Generate voucher (GET with api_key & amount as query params)
                $genUrl = $hostingBase . '/generate_voucher?api_key=' . urlencode($hostingKey) . '&amount=' . urlencode((string)$amount);
                $chv = curl_init($genUrl);
                curl_setopt($chv, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($chv, CURLOPT_TIMEOUT, 30);
                configureCurlSSL($chv);
                $genRespRaw = curl_exec($chv);
                $genErr = curl_error($chv);
                $genCode = curl_getinfo($chv, CURLINFO_HTTP_CODE);
                curl_close($chv);

                $genResp = json_decode($genRespRaw, true);
                gateway_log('hostingmw.generate_voucher.response', ['http_code' => $genCode, 'raw' => is_array($genResp) ? $genResp : $genRespRaw]);

                // Try to extract voucher code from common keys
                $voucherCode = '';
                if (is_array($genResp)) {
                    $voucherCode = $genResp['voucher'] ?? $genResp['code'] ?? $genResp['data']['voucher'] ?? $genResp['data']['code'] ?? '';
                }

                // 2) If voucher obtained, call credit_topup to credit the client
                $creditResp = null;
                if (!empty($voucherCode)) {
                    $creditUrl = $hostingBase . '/credit_topup';
                    $chc = curl_init($creditUrl);
                    $payload = json_encode(['api_key' => $hostingKey, 'voucher' => $voucherCode]);
                    curl_setopt($chc, CURLOPT_POST, true);
                    curl_setopt($chc, CURLOPT_POSTFIELDS, $payload);
                    curl_setopt($chc, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($chc, CURLOPT_TIMEOUT, 30);
                    configureCurlSSL($chc);
                    curl_setopt($chc, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    $creditRespRaw = curl_exec($chc);
                    $creditErr = curl_error($chc);
                    $creditCode = curl_getinfo($chc, CURLINFO_HTTP_CODE);
                    curl_close($chc);

                    $creditResp = json_decode($creditRespRaw, true);
                    gateway_log('hostingmw.credit_topup.response', ['http_code' => $creditCode, 'raw' => is_array($creditResp) ? $creditResp : $creditRespRaw]);
                }

                $hostingResult = ['generate' => $genResp ?? $genRespRaw ?? null, 'voucher' => $voucherCode, 'credit' => $creditResp ?? null];
            }
        } catch (Exception $e) {
            error_log('hostingmw integration error: ' . $e->getMessage());
        }

        // Credit local balance with purchased SMS units
        $userStmt = $pdo->prepare('SELECT sms_balance FROM users WHERE id = ?');
        $userStmt->execute([$_SESSION['user_id']]);
        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $prevUnits = (int)($userRow['sms_balance'] ?? 0);
        $addUnits = max(0, (int)$smsQty);
        $newUnits = $prevUnits + $addUnits;

        $updBal = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
        $updBal->execute([$newUnits, $_SESSION['user_id']]);

        // Record credit in balance_history
        try {
            $prevCurrency = (float)($prevUnits * (int)DEFAULT_SMS_RATE);
            $newCurrency = (float)($newUnits * (int)DEFAULT_SMS_RATE);
            $desc = sprintf('Top-up confirmed: +%d unit(s), ref=%s', $addUnits, $chargeId);
            $ins = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
            $ins->execute([$_SESSION['user_id'], (float)$amount, $prevCurrency, $newCurrency, $desc]);
        } catch (Exception $e) {
            error_log('balance_history credit insert failed: ' . $e->getMessage());
        }

        // Return success plus receipt URL and any hostingmw results
        $receiptRef = $chargeId ?: $updateRef ?: $traceId;
        $receiptUrl = 'api/payment_receipt.php?reference=' . urlencode($receiptRef);
        $out = ['success' => true, 'status' => $status, 'message' => $dataResp['message'] ?? '', 'units_added' => $addUnits, 'new_balance' => $newUnits, 'receipt' => $receiptUrl, 'raw' => $dataResp];
        if ($hostingResult !== null) {
            $out['hostingmw'] = $hostingResult;
        }
        echo json_encode($out);
    } else {
        echo json_encode(['success' => false, 'status' => $status, 'message' => $dataResp['message'] ?? 'Not completed', 'raw' => $dataResp, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('paychangu_check_transaction error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
