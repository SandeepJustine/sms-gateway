<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';
use Dompdf\Dompdf;

header_remove();
if (!isLoggedIn()) {
    header('HTTP/1.1 403 Forbidden');
    echo 'Unauthorized';
    exit;
}

$reference = isset($_GET['reference']) ? trim((string)$_GET['reference']) : '';
$trace_id = isset($_GET['trace_id']) ? trim((string)$_GET['trace_id']) : '';

if ($reference === '' && $trace_id === '') {
    header('HTTP/1.1 400 Bad Request');
    echo 'reference or trace_id required';
    exit;
}

try {
    // Try to find payment by reference
    $row = null;
    if ($reference !== '') {
        $stmt = $pdo->prepare('SELECT reference_number, amount, provider_response FROM payment_requests WHERE reference_number = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$reference, $_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // If not found and trace_id provided, search provider_response for matching trace
    if (!$row && $trace_id !== '') {
        $stmt = $pdo->prepare('SELECT reference_number, amount, provider_response FROM payment_requests WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $prov = json_decode($r['provider_response'], true);
            if (!$prov) continue;
            $found = false;
            if (isset($prov['data']['transaction']['trace_id']) && $prov['data']['transaction']['trace_id'] === $trace_id) $found = true;
            if (isset($prov['transaction']['trace_id']) && $prov['transaction']['trace_id'] === $trace_id) $found = true;
            if ($found) { $row = $r; break; }
        }
    }

    if (!$row) {
        header('HTTP/1.1 404 Not Found');
        echo 'Payment not found';
        exit;
    }

    $prov = json_decode($row['provider_response'], true) ?: [];
    $acct = $prov['data']['payment_account_details'] ?? $prov['payment_account_details'] ?? null;
    $txn = $prov['data']['transaction'] ?? $prov['transaction'] ?? null;

    if (!$acct && !$txn) {
        header('HTTP/1.1 422 Unprocessable Entity');
        echo 'No transfer details available';
        exit;
    }

    $bank_name = $acct['bank_name'] ?? ($txn['authorization']['payer_bank'] ?? '');
    $account_number = $acct['account_number'] ?? ($txn['authorization']['payer_account_number'] ?? '');
    $account_name = $acct['account_name'] ?? ($txn['authorization']['payer_account_name'] ?? '');
    $expiry_ts = $acct['account_expiration_timestamp'] ?? null;
    $expiry = $expiry_ts ? date('Y-m-d H:i:s', (int)$expiry_ts) : '';
    $amount = $row['amount'] ?: ($txn['amount'] ?? '');
    $currency = $txn['currency'] ?? '';
    $reference_number = $row['reference_number'] ?: ($txn['ref_id'] ?? $txn['charge_id'] ?? $trace_id);

    $html = '<!doctype html><html><head><meta charset="utf-8"><title>Transfer Details</title><style>body{font-family:Arial,Helvetica,sans-serif;padding:20px}h1{font-size:18px}table{width:100%;border-collapse:collapse;margin-top:10px}td,th{padding:8px;border:1px solid #ddd;text-align:left}</style></head><body>';
    $html .= '<h1>Bank Transfer Details</h1>';
    $html .= '<table>';
    $html .= '<tr><th>Reference</th><td>' . htmlspecialchars($reference_number) . '</td></tr>';
    $html .= '<tr><th>Bank</th><td>' . htmlspecialchars($bank_name) . '</td></tr>';
    $html .= '<tr><th>Account Number</th><td>' . htmlspecialchars($account_number) . '</td></tr>';
    $html .= '<tr><th>Account Name</th><td>' . htmlspecialchars($account_name) . '</td></tr>';
    $html .= '<tr><th>Amount</th><td>' . htmlspecialchars($amount) . ' ' . htmlspecialchars($currency) . '</td></tr>';
    if ($expiry) $html .= '<tr><th>Expires At</th><td>' . htmlspecialchars($expiry) . '</td></tr>';
    $html .= '</table>';
    $html .= '<p style="margin-top:20px;font-size:12px;color:#666;">Generated: ' . date('Y-m-d H:i:s') . '</p>';
    $html .= '</body></html>';

    $dompdf = new Dompdf();
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $filename = 'transfer_' . ($reference_number ?: $trace_id) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $dompdf->output();
    exit;
} catch (Exception $e) {
    error_log('payment_transfer_pdf error: ' . $e->getMessage());
    header('HTTP/1.1 500 Internal Server Error');
    echo 'Server error';
    exit;
}
