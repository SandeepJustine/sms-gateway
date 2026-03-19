<?php
header('Content-Type: application/json');
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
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
$data = json_decode($raw, true) ?: [];
$action = isset($data['action']) ? trim((string)$data['action']) : 'generate';

// ── REDEEM action ──
if ($action === 'redeem') {
    $voucher_code = isset($data['voucher_code']) ? trim((string)$data['voucher_code']) : '';
    if ($voucher_code === '') {
        echo json_encode(['success' => false, 'message' => 'Voucher code is required']);
        exit;
    }

    try {
        // Fetch voucher from DB (any user may redeem a pending voucher)
        $stmt = $pdo->prepare('SELECT * FROM vouchers WHERE voucher_code = ? LIMIT 1');
        $stmt->execute([$voucher_code]);
        $voucher = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$voucher) {
            echo json_encode(['success' => false, 'message' => 'Voucher not found']);
            exit;
        }
        if ($voucher['status'] === 'redeemed') {
            echo json_encode(['success' => false, 'message' => 'Voucher already redeemed']);
            exit;
        }
        if ($voucher['status'] === 'expired') {
            echo json_encode(['success' => false, 'message' => 'Voucher has expired']);
            exit;
        }

        // Fetch user API key
        $stmt = $pdo->prepare('SELECT `api-key` as `api-key` FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $userKey = trim((string)($row['api-key'] ?? ''));
        if ($userKey === '') {
            echo json_encode(['success' => false, 'message' => 'User API key not configured']);
            exit;
        }

        // Call HostingMW credit_topup endpoint
        $base = rtrim(TECH265_BASE_URL, '/');
        $creditUrl = $base . '/credit_topup';
        $payload = json_encode(['voucher_number' => $voucher_code]);
        $ch = curl_init($creditUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        configureCurlSSL($ch);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['api-key: ' . $userKey, 'Content-Type: application/json', 'Accept: application/json']);
        gateway_log('hostingmw.credit_topup.request', ['url' => $creditUrl, 'api-key' => mask_api_key($userKey), 'voucher' => $voucher_code]);

        $creditRespRaw = curl_exec($ch);
        $creditErr = curl_error($ch);
        $creditCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($creditRespRaw === false) {
            gateway_log('hostingmw.credit_topup.error', ['curl_error' => $creditErr]);
            echo json_encode(['success' => false, 'message' => 'Redeem request failed: ' . $creditErr]);
            exit;
        }

        $creditResp = json_decode($creditRespRaw, true);
        gateway_log('hostingmw.credit_topup.response', ['http_code' => $creditCode, 'raw' => is_array($creditResp) ? $creditResp : $creditRespRaw]);

        // Trust any 2xx HTTP code as success unless the response body explicitly signals failure
        $explicitFailure = false;
        if (is_array($creditResp)) {
            $respStatus  = strtolower((string)($creditResp['status'] ?? ''));
            $respSuccess = $creditResp['success'] ?? null;
            if ($respSuccess === false || in_array($respStatus, ['error', 'failed', 'fail'], true)) {
                $explicitFailure = true;
            }
        }
        $redeemSuccess = ($creditCode >= 200 && $creditCode < 300) && !$explicitFailure;

        if ($redeemSuccess) {
            // Mark voucher as redeemed and assign it to the redeeming user
            $upd = $pdo->prepare('UPDATE vouchers SET status = ?, redeemed_at = NOW(), user_id = ? WHERE id = ?');
            $upd->execute(['redeemed', $_SESSION['user_id'], $voucher['id']]);

            // Credit user balance
            $amount = (float)$voucher['amount'];
            $units = (int)floor($amount / (int)DEFAULT_SMS_RATE);
            if ($units > 0) {
                $balStmt = $pdo->prepare('SELECT sms_balance, username, email FROM users WHERE id = ?');
                $balStmt->execute([$_SESSION['user_id']]);
                $balRow = $balStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $prevBalance = (int)($balRow['sms_balance'] ?? 0);
                $newBalance = $prevBalance + $units;
                $pdo->prepare('UPDATE users SET sms_balance = ? WHERE id = ?')->execute([$newBalance, $_SESSION['user_id']]);

                // Record in balance_history
                $desc = sprintf('Voucher redeemed: +%d unit(s), voucher=%s', $units, $voucher_code);
                $pdo->prepare('INSERT INTO balance_history (user_id, transaction_type, amount, previous_balance, new_balance, description) VALUES (?, "credit", ?, ?, ?, ?)')->execute([
                    $_SESSION['user_id'], $amount, $prevBalance, $newBalance, $desc
                ]);

                // Send email notification
                try {
                    send_transaction_email([
                        'type'        => 'voucher',
                        'username'    => $balRow['username'] ?? 'User',
                        'user_email'  => $balRow['email']    ?? '',
                        'amount'      => $amount,
                        'units'       => $units,
                        'new_balance' => $newBalance,
                        'reference'   => $voucher_code,
                        'method'      => 'Voucher',
                    ]);
                } catch (Exception $ex) {
                    error_log('[mailer] voucher email failed: ' . $ex->getMessage());
                }
            }

            echo json_encode(['success' => true, 'message' => 'Voucher redeemed successfully', 'units' => $units, 'credit' => $creditResp]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Provider rejected the voucher', 'provider_response' => $creditResp ?? $creditRespRaw]);
        }
    } catch (Exception $e) {
        error_log('Redeem voucher error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Server error']);
    }
    exit;
}

// ── GENERATE action (default) ──
$amount = isset($data['amount']) ? (float)$data['amount'] : 0.0;

if ($amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing or invalid amount']);
    exit;
}

try {
    // Use admin API key from config for voucher generation (only admin can generate)
    $conf = require __DIR__ . '/../config/config.php';
    $adminKey = isset($conf['admin_api_key']) ? trim((string)$conf['admin_api_key']) : '';
    if ($adminKey === '') {
        echo json_encode(['success' => false, 'message' => 'Admin API key not configured']);
        exit;
    }

    // External HostingMW endpoints
    $base = rtrim(TECH265_BASE_URL, '/');
    $genUrl = $base . '/generate_voucher?amount=' . urlencode((string)$amount);

    // Generate voucher (GET) with admin api-key header
    $ch = curl_init($genUrl);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['api-key: ' . $adminKey, 'Accept: application/json']);
    gateway_log('hostingmw.generate_voucher.request', ['url' => $genUrl, 'api-key' => mask_api_key($adminKey), 'amount' => $amount]);
    $genRespRaw = curl_exec($ch);
    $genErr = curl_error($ch);
    $genCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($genRespRaw === false) {
        gateway_log('hostingmw.generate_voucher.error', ['curl_error' => $genErr]);
        echo json_encode(['success' => false, 'message' => 'Voucher generation failed', 'error' => $genErr]);
        exit;
    }

    $genResp = json_decode($genRespRaw, true);
    gateway_log('hostingmw.generate_voucher.response', ['http_code' => $genCode, 'raw' => is_array($genResp) ? $genResp : $genRespRaw]);

    // Extract voucher number from common keys
    $voucher = '';
    if (is_array($genResp)) {
        $voucher = $genResp['voucher'] ?? $genResp['voucher_number'] ?? $genResp['code'] ?? $genResp['data']['voucher'] ?? $genResp['data']['voucher_number'] ?? $genResp['data']['code'] ?? '';
    }

    if (!empty($voucher)) {
        // Log voucher to database
        $ins = $pdo->prepare('INSERT INTO vouchers (user_id, voucher_code, amount, status) VALUES (?, ?, ?, ?)');
        $ins->execute([$_SESSION['user_id'], $voucher, $amount, 'pending']);
    }

    $out = ['success' => !empty($voucher), 'voucher' => $voucher, 'amount' => $amount, 'generated' => $genResp ?? $genRespRaw ?? null];
    echo json_encode($out);

} catch (Exception $e) {
    error_log('generate_and_redeem_voucher error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
    exit;
}
