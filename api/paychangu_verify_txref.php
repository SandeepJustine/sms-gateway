<?php
/**
 * Backup payment verification using PayChangu's /verify-payment/{tx_ref} endpoint.
 * Use this when the primary /mobile-money/payments/{charge_id}/verify check fails.
 * On success, credits the user's SMS balance, records in balance_history, sends
 * an email notification, and returns a receipt URL — identical to the primary flow.
 */
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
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

$raw   = file_get_contents('php://input');
$input = json_decode($raw, true);

// tx_ref is the transaction reference (charge_id / reference_id) from PayChangu
$txRef  = isset($input['tx_ref'])      ? trim((string)$input['tx_ref'])      : '';
$smsQty = isset($input['sms_quantity']) ? (int)$input['sms_quantity']         : 0;
$amount = isset($input['amount'])       ? (float)$input['amount']             : 0.0;

if ($txRef === '') {
    echo json_encode(['success' => false, 'message' => 'tx_ref is required']);
    exit;
}

try {
    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['paychangu_base_url']) ? rtrim((string)$conf['paychangu_base_url'], '/') : 'https://api.paychangu.com';

    // ── 1. Call PayChangu backup verify endpoint ─────────────────────────────
    $url = $base . '/verify-payment/' . urlencode($txRef);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET,        true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT,        30);
    configureCurlSSL($ch);

    $headers = ['accept: application/json'];
    if (!empty($conf['paychangu_api_key'])) {
        $headers[] = 'Authorization: Bearer ' . $conf['paychangu_api_key'];
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    gateway_log('paychangu.verify_txref.request', ['url' => $url, 'tx_ref' => $txRef]);
    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $dataResp = json_decode($response, true);
    gateway_log('paychangu.verify_txref.response', ['http_code' => $httpCode, 'raw' => is_array($dataResp) ? $dataResp : $response]);

    // ── 2. Determine success ──────────────────────────────────────────────────
    $status = '';
    if (is_array($dataResp)) {
        $status = strtolower((string)($dataResp['status'] ?? ($dataResp['data']['status'] ?? '')));
    }
    $isSuccess = in_array($status, ['success', 'successful', 'ok', 'completed', 'paid']);

    if (!$isSuccess) {
        echo json_encode([
            'success'   => false,
            'status'    => $status,
            'message'   => is_array($dataResp) ? ($dataResp['message'] ?? 'Payment not confirmed') : 'Payment not confirmed',
            'raw'       => $dataResp,
            'http_code' => $httpCode,
        ]);
        exit;
    }

    // ── 3. Deduplication guard — skip if already credited ───────────────────
    try {
        $dupStmt = $pdo->prepare('SELECT status FROM payment_requests WHERE reference_number = ? AND user_id = ? LIMIT 1');
        $dupStmt->execute([$txRef, $_SESSION['user_id']]);
        $dupRow = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($dupRow && $dupRow['status'] === 'completed') {
            // Already credited — return the existing receipt URL so the UI can present it
            $receiptUrl = 'api/payment_receipt_pdf.php?reference=' . urlencode($txRef);
            echo json_encode([
                'success'     => true,
                'status'      => 'completed',
                'message'     => 'Payment already credited.',
                'units_added' => 0,
                'receipt'     => $receiptUrl,
                'already_credited' => true,
            ]);
            exit;
        }
    } catch (Exception $e) {
        error_log('verify_txref dedup check failed: ' . $e->getMessage());
    }

    // ── 4. Update payment_requests status ────────────────────────────────────
    try {
        $upd = $pdo->prepare('UPDATE payment_requests SET provider_response = ?, status = ? WHERE reference_number = ? AND user_id = ?');
        $upd->execute([json_encode($dataResp), 'completed', $txRef, $_SESSION['user_id']]);
    } catch (Exception $e) {
        error_log('verify_txref update payment_requests failed: ' . $e->getMessage());
    }

    // ── 5. Resolve qty & amount from DB if not provided ──────────────────────
    if ($smsQty <= 0 || $amount <= 0.0) {
        try {
            $qStmt = $pdo->prepare('SELECT sms_quantity, amount FROM payment_requests WHERE reference_number = ? AND user_id = ? LIMIT 1');
            $qStmt->execute([$txRef, $_SESSION['user_id']]);
            $qRow = $qStmt->fetch(PDO::FETCH_ASSOC);
            if ($qRow) {
                if ($smsQty <= 0 && !empty($qRow['sms_quantity'])) $smsQty = (int)$qRow['sms_quantity'];
                if ($amount <= 0.0 && !empty($qRow['amount']))      $amount = (float)$qRow['amount'];
            }
        } catch (Exception $e) {
            error_log('verify_txref qty/amount DB lookup failed: ' . $e->getMessage());
        }
    }

    // Fallback: derive qty from amount if still not known
    if ($smsQty <= 0 && $amount > 0 && defined('DEFAULT_SMS_RATE') && DEFAULT_SMS_RATE > 0) {
        $smsQty = (int)floor($amount / DEFAULT_SMS_RATE);
    }

    // ── 6. Credit SMS balance ─────────────────────────────────────────────────
    $userStmt = $pdo->prepare('SELECT sms_balance, username, email FROM users WHERE id = ? LIMIT 1');
    $userStmt->execute([$_SESSION['user_id']]);
    $userRow  = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $prevUnits = (int)($userRow['sms_balance'] ?? 0);
    $addUnits  = max(0, $smsQty);
    $newUnits  = $prevUnits + $addUnits;

    $updBal = $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?');
    $updBal->execute([$newUnits, $_SESSION['user_id']]);

    // ── 7. Record in balance_history ──────────────────────────────────────────
    try {
        $prevCurrency = (float)($prevUnits * (defined('DEFAULT_SMS_RATE') ? (int)DEFAULT_SMS_RATE : 21));
        $newCurrency  = (float)($newUnits  * (defined('DEFAULT_SMS_RATE') ? (int)DEFAULT_SMS_RATE : 21));
        $desc = sprintf('Top-up confirmed (backup verify): +%d unit(s), ref=%s', $addUnits, $txRef);
        $ins  = $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)');
        $ins->execute([$_SESSION['user_id'], (float)$amount, $prevCurrency, $newCurrency, $desc]);
    } catch (Exception $e) {
        error_log('verify_txref balance_history insert failed: ' . $e->getMessage());
    }

    // ── 8. Receipt URL ────────────────────────────────────────────────────────
    $receiptUrl = 'api/payment_receipt_pdf.php?reference=' . urlencode($txRef);

    // ── 9. Email notification ─────────────────────────────────────────────────
    try {
        send_transaction_email([
            'type'        => 'topup',
            'username'    => $userRow['username'] ?? 'User',
            'user_email'  => $userRow['email']    ?? '',
            'amount'      => $amount,
            'units'       => $addUnits,
            'new_balance' => $newUnits,
            'reference'   => $txRef,
            'method'      => 'PayChangu (backup verify)',
            'receipt_url' => $receiptUrl,
        ]);
    } catch (Exception $ex) {
        error_log('[mailer] verify_txref email failed: ' . $ex->getMessage());
    }

    echo json_encode([
        'success'     => true,
        'status'      => $status,
        'message'     => 'Payment verified and balance credited.',
        'units_added' => $addUnits,
        'new_balance' => $newUnits,
        'receipt'     => $receiptUrl,
        'raw'         => $dataResp,
    ]);

} catch (Exception $e) {
    error_log('paychangu_verify_txref error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
