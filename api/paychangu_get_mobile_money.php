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
    $url = 'https://api.paychangu.com/mobile-money';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'accept: application/json'
    ]);

    gateway_log('paychangu.mobile-money.request', ['url' => $url]);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error: ' . ($curlErr ?: 'Unknown error'), 'http_code' => $httpCode ?: 0]);
        exit;
    }

    $data = json_decode($response, true);

    if ($httpCode === 200 && is_array($data)) {
        // normalize response to expected format
        $operators = $data['data'] ?? $data;
        echo json_encode(['success' => true, 'operators' => $operators, 'http_code' => $httpCode]);
    } else {
        echo json_encode(['success' => false, 'message' => $data['message'] ?? 'Failed to fetch operators', 'raw' => $data ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('paychangu_get_mobile_money error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
