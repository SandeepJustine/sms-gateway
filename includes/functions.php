<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';

// Simple gateway logger (JSON lines) stored in logs/gateway.log
function gateway_log($event, $data = []) {
    $logPath = __DIR__ . '/../logs/gateway.log';
    $entry = [
        'ts' => date('c'),
        'event' => $event,
        'data' => $data,
    ];
    try {
        file_put_contents($logPath, json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND);
    } catch (Throwable $e) {
        // Fallback to PHP error_log if file logging fails
        error_log('gateway_log error: ' . $e->getMessage());
    }
}

function mask_api_key($key) {
    if (!is_string($key) || $key === '') return '';
    $len = strlen($key);
    if ($len <= 8) return str_repeat('*', $len);
    return substr($key, 0, 4) . str_repeat('*', $len - 8) . substr($key, -4);
}

function configureCurlSSL($ch) {
    $usedInsecure = false;
    // Prefer CA bundle path if available
    if (defined('CURL_CA_BUNDLE_PATH') && is_file(CURL_CA_BUNDLE_PATH)) {
        @ini_set('curl.cainfo', CURL_CA_BUNDLE_PATH);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CAINFO, CURL_CA_BUNDLE_PATH);
        gateway_log('ssl.config', [
            'ca_bundle' => CURL_CA_BUNDLE_PATH,
            'mode' => 'secure',
        ]);
    } else {
        // Controlled insecure fallback
        if (defined('ALLOW_INSECURE_SSL_FALLBACK') && ALLOW_INSECURE_SSL_FALLBACK) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            $usedInsecure = true;
            gateway_log('ssl.insecure_fallback', [
                'reason' => 'CA bundle missing',
            ]);
        } else {
            // Keep verification on; likely to error but more secure
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            gateway_log('ssl.no_bundle_no_fallback', []);
        }
    }
    return $usedInsecure;
}

function sendSMS($user_id, $recipient, $message, $options = []) {
    global $pdo;

    // ─── 1. Fetch user credentials & balance ───────────────────────────────
    $stmt = $pdo->prepare("SELECT `api-key` AS api_key, sender_id, sms_balance FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $api_key      = trim($user['api_key']);
    $sender_id    = trim($user['sender_id']);
    $sms_balance  = (int)$user['sms_balance'];

    if (empty($api_key) || empty($sender_id)) {
        return ['success' => false, 'message' => 'API key or Sender ID not configured.'];
    }

    // ─── 2. Resolve sender ID (allow override via $options) ────────────────
    $from = !empty($options['sender_id'])
        ? (string)$options['sender_id']
        : (!empty($options['from']) ? (string)$options['from'] : $sender_id);

    // ─── 3. Calculate message units (segments) ─────────────────────────────
    $unicode    = isset($options['unicode']) && $options['unicode'];
    $segmentLen = $unicode ? 70 : 160;
    $msgLen     = mb_strlen((string)$message, 'UTF-8');
    $units      = max(1, (int)ceil($msgLen / $segmentLen));

    // ─── 4. Check balance ──────────────────────────────────────────────────
    if ($sms_balance <= 0) {
        return ['success' => false, 'message' => 'Insufficient SMS balance.'];
    }

    if ($sms_balance < $units) {
        return [
            'success'         => false,
            'message'         => 'Insufficient balance for multi-part message.',
            'required_units'  => $units,
            'available_units' => $sms_balance,
        ];
    }

    // ─── 5. Build request ──────────────────────────────────────────────────
    $url = 'https://sms.hostingmw.store/api/messaging/bulk';

    $payload = json_encode([
        [
            'recipients' => (string)$recipient,
            'message'    => (string)$message,
        ]
    ]);

    $headers = [
        'Content-Type: application/json',
        'api-key: '  . $api_key,
        'senderID: ' . $from,
    ];

    // ─── 6. Send via cURL ──────────────────────────────────────────────────
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => $headers,
        // SSL — set to false in production if you have a valid cert
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);

    $response  = curl_exec($ch);
    $curlErr   = curl_error($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // ─── 7. Handle cURL failure ────────────────────────────────────────────
    if ($response === false) {
        logSMS($pdo, $user_id, $recipient, $message, $units, 0, 'failed');
        return ['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error')];
    }

    // ─── 8. Parse response ─────────────────────────────────────────────────
    $responseData = json_decode($response, true);

    $isSuccess = false;
    if ($httpCode === 200) {
        if (is_array($responseData)) {
            if (
                (isset($responseData['success']) && $responseData['success'] === true) ||
                (isset($responseData['status'])  && in_array(strtolower((string)$responseData['status']), ['success', 'ok']))
            ) {
                $isSuccess = true;
            }
        } else {
            // Non-JSON 200 response — treat as success
            $isSuccess = true;
        }
    }

    // ─── 9. On success — deduct balance & log ─────────────────────────────
    if ($isSuccess) {
        $cost        = $units * (int)DEFAULT_SMS_RATE;
        $new_balance = max(0, $sms_balance - $units);

        // Deduct from user balance
        $stmt = $pdo->prepare("UPDATE users SET sms_balance = ? WHERE id = ?");
        $stmt->execute([$new_balance, $user_id]);

        // Log SMS
        logSMS($pdo, $user_id, $recipient, $message, $units, $cost, 'sent');

        // Record in balance history
        try {
            $prev_currency = (float)($sms_balance  * (int)DEFAULT_SMS_RATE);
            $new_currency  = (float)($new_balance   * (int)DEFAULT_SMS_RATE);
            $desc          = sprintf('SMS charge: %d unit(s) to %s', $units, (string)$recipient);

            $stmt = $pdo->prepare("
                INSERT INTO balance_history 
                    (user_id, transaction_type, amount, previous_balance, new_balance, description) 
                VALUES 
                    (?, 'sms_charge', ?, ?, ?, ?)
            ");
            $stmt->execute([$user_id, (float)$cost, $prev_currency, $new_currency, $desc]);
        } catch (Exception $e) {
            error_log('balance_history insert failed: ' . $e->getMessage());
        }

        return [
            'success' => true,
            'message' => 'SMS sent successfully.',
            'units'   => $units,
            'cost'    => $cost,
        ];
    }

    // ─── 10. On failure — log & return error ──────────────────────────────
    logSMS($pdo, $user_id, $recipient, $message, $units, 0, 'failed');

    $error = 'Unknown error';
    if (is_array($responseData)) {
        $error = $responseData['message'] ?? $responseData['error'] ?? $error;
    } elseif (!empty($response)) {
        $error = $response;
    }

    return [
        'success'   => false,
        'message'   => 'SMS gateway error: ' . $error,
        'http_code' => $httpCode,
    ];
}


// ─── Helper: insert SMS log row ───────────────────────────────────────────────
function logSMS($pdo, $user_id, $recipient, $message, $units, $cost, $status) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO sms_logs 
                (user_id, recipient, message, message_count, cost, status) 
            VALUES 
                (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $recipient, $message, $units, $cost, $status]);
    } catch (Exception $e) {
        error_log('sms_logs insert failed: ' . $e->getMessage());
    }
}

/**
 * Fetch current balance from Tech265 gateway for a given API key.
 * Returns an associative array: [success => bool, balance => float|int, raw => mixed, http_code => int, message => string]
 */
function fetchGatewayBalance($api_key) {
    $url = TECH265_BASE_URL . '/credit_balance';

    $headers = [
        'api-key: ' . $api_key,
        'Accept: application/json',
    ];

    gateway_log('balance.request', [
        'url' => $url,
        'header' => 'api-key',
        'api_key' => mask_api_key($api_key),
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        gateway_log('balance.error', [
            'curl_error' => $curlErr,
            'ssl_insecure' => $insecure,
        ]);
        return [
            'success' => false,
            'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'),
            'http_code' => $httpCode ?: 0,
        ];
    }

    $data = json_decode($response, true);
    $balance = null;
    $message = '';
    $success = false;
    $status = '';

    if (is_array($data)) {
        $status = isset($data['status']) ? (string)$data['status'] : '';
        $message = isset($data['message']) ? (string)$data['message'] : '';

        if (isset($data['balance'])) {
            $balance = $data['balance'];
        } elseif (isset($data['credits'])) {
            $balance = $data['credits'];
        } elseif (isset($data['data']['balance'])) {
            $balance = $data['data']['balance'];
        }

        if ($httpCode === 200 && (
            (isset($data['success']) && $data['success'] === true) ||
            (isset($data['status']) && in_array(strtolower((string)$data['status']), ['ok','success'])) ||
            ($balance !== null)
        )) {
            $success = true;
        }
    } else {
        if (is_numeric(trim($response))) {
            $balance = (float)trim($response);
            $success = true;
        } else {
            $message = (string)$response;
        }
    }

    $result = [
        'success' => $success,
        'balance' => $balance,
        'raw' => $data ?? $response,
        'http_code' => $httpCode,
        'message' => $message,
        'status' => $status,
    ];

    if ($success) {
        gateway_log('balance.success', [
            'http_code' => $httpCode,
            'balance' => $balance,
            'status' => $status,
        ]);
    } else {
        gateway_log('balance.fail', [
            'http_code' => $httpCode,
            'message' => $message,
            'status' => $status,
        ]);
    }

    return $result;
}

// OneKhusa: Fetch access token using stored credentials for the given environment
function onekhusaGetAccessToken(PDO $pdo, $env = 'live') {
    if ($env !== 'sandbox' && $env !== 'live') $env = 'live';
    // Load credentials from config/config.php
    $conf = require __DIR__ . '/../config/config.php';
    $apiKey = trim((string)($conf['api_key'] ?? ''));
    $apiSecret = trim((string)($conf['api_secret'] ?? ''));
    $orgId = trim((string)($conf['organisation_id'] ?? ''));
    // Preserve original type from config for payload; use string for validation
    $merchantRaw = $conf['merchant_account_number'] ?? '';
    $merchantStr = trim((string)$merchantRaw);

    $missing = [];
    if ($apiKey === '') $missing[] = 'api_key';
    if ($apiSecret === '') $missing[] = 'api_secret';
    if ($orgId === '') $missing[] = 'organisation_id';
    if ($merchantStr === '' || $merchantStr === '0' || !preg_match('/^\d+$/', $merchantStr)) $missing[] = 'merchant_account_number';
    if (!empty($missing)) {
        gateway_log('onekhusa.token.missing_fields', [ 'env' => $env, 'missing' => $missing ]);
        return ['success' => false, 'message' => 'Missing or invalid fields in config/config.php: ' . implode(', ', $missing), 'missing_fields' => $missing];
    }

    // Derive base URL by environment
    $baseConf = isset($conf['base_url']) ? trim((string)$conf['base_url']) : '';
    // Prefer explicit base_url from config when provided; otherwise use env default
    $base = $baseConf !== ''
    ? rtrim($baseConf, '/')
    : ($env === 'live'
        ? 'https://api.onekhusa.com/live/v1'
        : 'https://api.onekhusa.com/sandbox/v1');

    $url = $base . '/account/getAccessToken';
    $payload = [
        'apiKey' => $apiKey,
        'apiSecret' => $apiSecret,
        'organisationId' => $orgId,
        // Send merchant using original type from config (commonly integer)
        'merchantAccountNumber' => $merchantRaw,
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: application/json',
        'Accept-Language: en',
        'Content-Type: application/json',
    ]);

    gateway_log('onekhusa.token.request', [ 'url' => $url, 'env' => $env ]);
    // Log masked payload for troubleshooting
    gateway_log('onekhusa.token.payload', [
        'organisationId_present' => ($orgId !== ''),
        'apiKey_masked' => mask_api_key($apiKey),
        'apiSecret_masked' => mask_api_key($apiSecret),
        'merchantAccountNumber_masked' => substr($merchantStr, 0, 2) . str_repeat('*', max(0, strlen($merchantStr) - 4)) . substr($merchantStr, -2),
        'base_url' => $base,
    ]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        gateway_log('onekhusa.token.error', [ 'curl_error' => $curlErr, 'http_code' => $httpCode ?: 0, 'env' => $env, 'ssl_insecure' => $insecure ]);
        return ['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0, 'ssl_insecure' => $insecure];
    }

    $data = json_decode($response, true);
    gateway_log('onekhusa.token.response.raw', [ 'http_code' => $httpCode, 'env' => $env, 'raw' => is_array($data) ? $data : $response ]);
    $token = is_array($data) ? ($data['accessToken'] ?? $data['access_token'] ?? '') : '';
    $expires = '';
    if (isset($data['expiresIn'])) {
        $expires = time() + ((int)$data['expiresIn'] - 60);
    } elseif (isset($data['expiresAt'])) {
        $expires = $data['expiresAt'];
    }
    if ($httpCode === 200 && $token) {
        gateway_log('onekhusa.token.success', [ 'http_code' => $httpCode, 'env' => $env ]);
        return ['success' => true, 'token' => $token, 'expires' => $expires, 'raw' => $data, 'http_code' => $httpCode];
    }
    $errMsg = 'Failed to get token';
    if (is_array($data)) {
        $errMsg = $data['message'] ?? ($data['error'] ?? ($data['detail'] ?? $errMsg));
        if (isset($data['errors']) && is_array($data['errors']) && count($data['errors']) > 0) {
            $firstErr = $data['errors'][0];
            if (is_array($firstErr)) {
                $errMsg = $firstErr['message'] ?? ($firstErr['detail'] ?? $errMsg);
            } else {
                $errMsg = (string)$firstErr;
            }
        }
    }
    gateway_log('onekhusa.token.fail', [ 'http_code' => $httpCode, 'env' => $env, 'message' => $errMsg ]);
    return ['success' => false, 'message' => $errMsg, 'raw' => $data ?? $response, 'http_code' => $httpCode];
}

function generate_uuid_v4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}
?>