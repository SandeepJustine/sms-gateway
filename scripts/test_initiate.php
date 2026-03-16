<?php
// CLI helper to test OneKhusa requestToPay/initiate using site config and onekhusaGetAccessToken()
// Usage: php scripts/test_initiate.php [env] [amount]

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/config.php';

$env = isset($argv[1]) ? trim((string)$argv[1]) : 'live';
if ($env !== 'sandbox' && $env !== 'live') $env = 'live';
$amount = isset($argv[2]) ? number_format((float)$argv[2], 2, '.', '') : '1.00';

echo "Testing OneKhusa initiate (env={$env}, amount={$amount})\n";
try {
    $res = onekhusaGetAccessToken($pdo, $env);
    if (!$res['success']) {
        echo "Failed to get access token: " . ($res['message'] ?? 'Unknown') . "\n";
        if (isset($res['raw'])) echo json_encode($res['raw'], JSON_PRETTY_PRINT) . "\n";
        exit(1);
    }
    $token = $res['token'];

    $conf = require __DIR__ . '/../config/config.php';
    $merchant = $conf['merchant_account_number'] ?? 0;
    if (empty($merchant)) { echo "Invalid merchant in config\n"; exit(2); }

    $base = isset($conf['base_url']) && trim($conf['base_url']) !== '' ? trim($conf['base_url']) : ($env === 'live' ? 'https://api.onekhusa.com/live/v1' : 'https://api.onekhusa.com/sandbox/v1');
    $url = rtrim($base, '/') . '/collections/requestToPay/initiate';

    $payload = [
        'merchantAccountNumber' => $merchant,
        'transactionAmount' => $amount,
        'transactionDescription' => 'CLI test initiate',
        'referenceNumber' => 'TEST' . time(),
        'capturedBy' => 'cli-test@example.com',
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
        'Accept-Language: en',
        'X-Idempotency-Key: ' . bin2hex(random_bytes(12)),
    ]);

    echo "Calling: $url\n";
    echo "Payload: " . json_encode($payload) . "\n";
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        echo "cURL error: " . ($err ?: 'Unknown') . "\n";
        exit(3);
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
    exit(4);
}

?>
