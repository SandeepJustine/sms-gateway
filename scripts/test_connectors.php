<?php
// CLI helper to test OneKhusa connectors using site config and onekhusaGetAccessToken()
// Usage: php scripts/test_connectors.php [env]

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/config.php';

$env = isset($argv[1]) ? trim((string)$argv[1]) : 'live';
if ($env !== 'sandbox' && $env !== 'live') $env = 'live';

echo "Testing OneKhusa connectors (env={$env})\n";
try {
    $res = onekhusaGetAccessToken($pdo, $env);
    if (!$res['success']) {
        echo "Failed to get access token: " . ($res['message'] ?? 'Unknown') . "\n";
        if (isset($res['raw'])) echo json_encode($res['raw'], JSON_PRETTY_PRINT) . "\n";
        exit(1);
    }

    $token = $res['token'];
    echo "Access token obtained (masked): " . substr($token, 0, 8) . "..." . substr($token, -8) . "\n";

    $conf = require __DIR__ . '/../config/config.php';
    $base = isset($conf['base_url']) && trim($conf['base_url']) !== '' ? trim($conf['base_url']) : ($env === 'live' ? 'https://api.onekhusa.com/live/v1' : 'https://api.onekhusa.com/sandbox/v1');
    $url = rtrim($base, '/') . '/core/connectors/GetAll';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
        'Accept-Language: en',
    ]);

    echo "Calling: $url\n";
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        echo "cURL error: " . ($err ?: 'Unknown') . "\n";
        exit(2);
    }

    echo "HTTP: $http\n";
    $d = json_decode($resp, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        echo json_encode($d, JSON_PRETTY_PRINT) . "\n";
    } else {
        echo $resp . "\n";
    }
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
    exit(3);
}

?>
