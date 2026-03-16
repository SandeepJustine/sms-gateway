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
    // Accept charge id via GET param 'charge_id' or 'id'
    $chargeId = '';
    if (isset($_GET['charge_id'])) $chargeId = trim((string)$_GET['charge_id']);
    if ($chargeId === '' && isset($_GET['id'])) $chargeId = trim((string)$_GET['id']);

    if ($chargeId === '') {
        echo json_encode(['success' => false, 'message' => 'charge_id (or id) query parameter is required']);
        exit;
    }

    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['paychangu_base_url']) ? rtrim((string)$conf['paychangu_base_url'], '/') : 'https://api.paychangu.com';
    $url = $base . '/mobile-money/payments/' . urlencode($chargeId) . '/verify';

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

    gateway_log('paychangu.payment.verify.request', ['url' => $url, 'charge_id' => $chargeId]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $data = json_decode($response, true);
    gateway_log('paychangu.payment.verify.response', ['http_code' => $httpCode, 'raw' => is_array($data) ? $data : $response]);

    if ($httpCode === 200) {
        echo json_encode(['success' => true, 'data' => $data, 'http_code' => $httpCode]);
    } else {
        echo json_encode(['success' => false, 'message' => $data['message'] ?? 'Failed to verify payment', 'raw' => $data ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('paychangu_verify_payment error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
