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

$env = isset($_GET['env']) ? trim((string)$_GET['env']) : 'live';
if ($env !== 'sandbox' && $env !== 'live') $env = 'live';

try {
    // Get token
    $tokenRes = onekhusaGetAccessToken($pdo, $env);
    if (!$tokenRes['success']) {
        echo json_encode(['success' => false, 'message' => 'Access token error: ' . ($tokenRes['message'] ?? 'Unknown')]);
        exit;
    }
    $token = $tokenRes['token'];

    $base = $env === 'live' ? 'https://api.onekhusa.com/live/v1' : 'https://api.onekhusa.com/sandbox/v1';
    $url = $base . '/core/connectors/GetAll';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'accept: application/json',
        'Accept-Language: en',
    ]);

    gateway_log('onekhusa.connectors.request', [ 'url' => $url, 'env' => $env ]);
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
        echo json_encode(['success' => true, 'connectors' => $data, 'http_code' => $httpCode]);
    } else {
        echo json_encode(['success' => false, 'message' => $data['message'] ?? 'Failed to fetch connectors', 'raw' => $data ?? $response, 'http_code' => $httpCode]);
    }
} catch (Exception $e) {
    error_log('onekhusa_get_connectors error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
