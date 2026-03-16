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
    // Accept payment id via GET param 'id', 'charge_id' or 'payment_id'
    $paymentId = '';
    if (isset($_GET['id'])) $paymentId = trim((string)$_GET['id']);
    if ($paymentId === '' && isset($_GET['charge_id'])) $paymentId = trim((string)$_GET['charge_id']);
    if ($paymentId === '' && isset($_GET['payment_id'])) $paymentId = trim((string)$_GET['payment_id']);

    if ($paymentId === '') {
        echo json_encode(['success' => false, 'message' => 'id (or charge_id/payment_id) query parameter is required']);
        exit;
    }

    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['paychangu_base_url']) ? rtrim((string)$conf['paychangu_base_url'], '/') : 'https://api.paychangu.com';
    $url = $base . '/mobile-money/payments/' . urlencode($paymentId) . '/details';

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

    gateway_log('paychangu.payment.details.request', ['url' => $url, 'payment_id' => $paymentId]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $data = json_decode($response, true);
    gateway_log('paychangu.payment.details.response', ['http_code' => $httpCode, 'raw' => is_array($data) ? $data : $response]);

    if ($httpCode === 200) {
        echo json_encode(['success' => true, 'data' => $data, 'http_code' => $httpCode]);
    } else {
        echo json_encode(['success' => false, 'message' => $data['message'] ?? 'Failed to fetch payment details', 'raw' => $data ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('paychangu_get_payment_details error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
