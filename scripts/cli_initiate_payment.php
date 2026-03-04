<?php
// CLI helper to initiate a OneKhusa RTP payment using site config.
// Usage: php scripts/cli_initiate_payment.php <amount> <qty> [env]

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/constants.php';

$amount = isset($argv[1]) ? (float)$argv[1] : 1.00;
$qty = isset($argv[2]) ? (int)$argv[2] : 1;
$env = isset($argv[3]) ? $argv[3] : 'sandbox';
$env = ($env === 'live') ? 'live' : 'sandbox';

try {
    $tokenRes = onekhusaGetAccessToken($pdo, $env);
    if (!$tokenRes['success']) {
        echo json_encode(['success' => false, 'message' => 'token error', 'detail' => $tokenRes]);
        exit(0);
    }
    $token = $tokenRes['token'];

    $conf = require __DIR__ . '/../config/config.php';
    $merchant = (int)($conf['merchant_account_number'] ?? 0);
    if ($merchant <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid merchant config']);
        exit(0);
    }

    $base = ($env === 'live') ? 'https://api.onekhusa.com/v1' : 'https://api.onekhusa.com/sandbox/v1';
    $url = $base . '/collections/requestToPay/initiate';

    $idempotency = bin2hex(random_bytes(12));
    $reference = 'CLI' . time();
    $description = 'CLI Test Top-up: ' . $qty . ' units';
    $amountStr = number_format((float)$amount, 2, '.', '');

    $payload = [
        'merchantAccountNumber' => $merchant,
        'transactionAmount' => $amountStr,
        'transactionDescription' => $description,
        'referenceNumber' => $reference,
        'capturedBy' => 'cli@example.com'
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $insecure = configureCurlSSL($ch);
    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
        'Accept-Language: en',
        'X-Idempotency-Key: ' . $idempotency,
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'cURL error', 'error' => $curlErr, 'http_code' => $httpCode]);
        exit(0);
    }

    $dataResp = json_decode($response, true);
    echo json_encode(['success' => ($httpCode === 200), 'http_code' => $httpCode, 'raw' => $dataResp ?? $response], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Exception', 'error' => $e->getMessage()]);
}


<script>
    $(document).ready(function () {
        // Show modal with pre-filled data
        $("body").find('.update-credit').on('click', function () {
            const apiKey = $(this).data('key');
            let numberOfCredit = $(this).closest("tr").find("td")[3];
            numberOfCredit = $(numberOfCredit).html();
            let nameOfUser = $(this).closest("tr").find("td")[1];
            nameOfUser = $(nameOfUser).html();
            $("#user_name").html(nameOfUser);
            $("#user_balance").html(numberOfCredit);
            $('#modal_user_api_key').val(apiKey);
            $('#modal_amount').val('');
            new bootstrap.Modal(document.getElementById('creditModal')).show();
        });

        // Submit credit update form
        $('#creditForm').on('submit', function (e) {
            e.preventDefault();

            const user_api_key = $('#modal_user_api_key').val();
            const amount = $('#modal_amount').val();

            $.ajax({
                url: `/app/update-credit/eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJ1c2VybmFtZSI6IlRlY2gyNjUiLCJpYXQiOjE3NzEzMjUxNzUsImV4cCI6MTc3MTMyODc3NX0.9Qa75KhEB3SCVgI9ZKjeJyZ-PSr9msKnWMlh_QgSbTU`,
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    user_api_key: user_api_key,
                    amount: amount
                }),
                success: function (res) {
                    alert(res.message);
                    location.reload();
                },
                error: function (xhr) {
                    const err = xhr.responseJSON || { message: 'Error occurred' };
                    alert('Error: ' + err.message);
                }
            });

        });
    </script>
    <script>
        $(document).ready(function ()     

        $('.update-key').on('click', function (e) {
            if (confirm("Are you sure you want to update this user's API key?")) {
                const user_api_key = $(this).data("key");
                $.ajax({
                    url: `/app/update-key/eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJ1c2VybmFtZSI6IlRlY2gyNjUiLCJpYXQiOjE3NzEzMjUxNzUsImV4cCI6MTc3MTMyODc3NX0.9Qa75KhEB3SCVgI9ZKjeJyZ-PSr9msKnWMlh_QgSbTU`,
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        user_api_key: user_api_key,
                        amount: 0
                    }),
                    success: function (res) {
                        $('#user_key').text("Copy this API key you'll not be able to see it again:\n\n\n\n\n\n"+res.key).css("display", "block");
                    },
                    error: function (xhr) {
                        const err = xhr.responseJSON || { message: 'Error occurred' };
                        alert('Error: ' + err.message);
                    }
                });

            } else {
                return false;
            }
        });

    });
</script>