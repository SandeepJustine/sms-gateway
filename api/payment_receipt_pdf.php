<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

if (!isLoggedIn()) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$ref = isset($_GET['reference']) ? trim((string)$_GET['reference']) : '';
if ($ref === '') { http_response_code(400); echo 'Missing reference'; exit; }

// Fetch transaction + user details
$stmt = $pdo->prepare(
    'SELECT pr.*, u.username, u.email, u.sender_id, u.logo_path
     FROM payment_requests pr
     JOIN users u ON u.id = pr.user_id
     WHERE pr.reference_number = ?
     LIMIT 1'
);
$stmt->execute([$ref]);
$tx = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$tx) { http_response_code(404); echo 'Transaction not found'; exit; }
if ((int)$tx['user_id'] !== (int)$_SESSION['user_id']) { http_response_code(403); echo 'Forbidden'; exit; }

// --- Prepare display values ---
$unitRate   = defined('DEFAULT_SMS_RATE') ? (float)DEFAULT_SMS_RATE : 21;
$siteName   = defined('SITE_NAME')        ? SITE_NAME               : 'Bulk SMS Pro';
$amountRaw  = (float)($tx['amount'] ?? 0);
$units      = (int)($tx['sms_quantity'] ?? 0);
// Derive units from amount if not stored
if ($units <= 0 && $amountRaw > 0 && $unitRate > 0) {
    $units = (int)round($amountRaw / $unitRate);
}
$amountFmt  = 'MWK ' . number_format($amountRaw, 2);
$unitsFmt   = number_format($units);
$statusRaw  = strtoupper($tx['status'] ?? 'UNKNOWN');
$reference  = $tx['reference_number'] ?? '';
$method     = ucfirst(strtolower($tx['method'] ?? 'paychangu'));
$env        = ucfirst(strtolower($tx['environment'] ?? ''));
$username   = $tx['username'] ?? '';
$email      = $tx['email'] ?? '';
$company    = $tx['sender_id'] ?: $username;
$createdRaw = $tx['created_at'] ?? '';
$createdFmt = $createdRaw ? date('d M Y, H:i', strtotime($createdRaw)) : '—';
$receiptNo  = 'RCP-' . strtoupper(substr(md5($reference), 0, 8));

// Status colour
$statusColor = '#64748b';
$statusBg    = '#f1f5f9';
if (stripos($statusRaw, 'success') !== false || stripos($statusRaw, 'paid') !== false || stripos($statusRaw, 'complet') !== false) {
    $statusColor = '#166534'; $statusBg = '#dcfce7';
} elseif (stripos($statusRaw, 'fail') !== false || stripos($statusRaw, 'cancel') !== false) {
    $statusColor = '#991b1b'; $statusBg = '#fee2e2';
} elseif (stripos($statusRaw, 'pend') !== false || stripos($statusRaw, 'initiat') !== false) {
    $statusColor = '#92400e'; $statusBg = '#fef3c7';
}

// Provider response extras
$prov        = [];
if (!empty($tx['provider_response'])) {
    $prov = json_decode($tx['provider_response'], true) ?: [];
}
$payAcct     = $prov['data']['payment_account_details'] ?? $prov['payment_account_details'] ?? null;
$txnDetail   = $prov['data']['transaction'] ?? $prov['transaction'] ?? null;
$chargeId    = $txnDetail['charge_id'] ?? $txnDetail['ref_id'] ?? ($prov['data']['ref_id'] ?? '');
$traceId     = $txnDetail['trace_id'] ?? '';

// Logo embed (base64 for reliable PDF rendering)
$logoDataUri = '';
$logoPathDb  = $tx['logo_path'] ?? '';
if (!empty($logoPathDb)) {
    $candidate = realpath(__DIR__ . '/../' . $logoPathDb);
    $basePath  = realpath(__DIR__ . '/../');
    // Security: ensure path stays within project root
    if ($candidate && $basePath && strpos($candidate, $basePath) === 0 && is_file($candidate)) {
        $mime = mime_content_type($candidate);
        if (in_array($mime, ['image/png','image/jpeg','image/gif','image/webp'], true)) {
            $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($candidate));
        }
    }
}

// Escape helpers
$esc = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

$html = <<<HTML
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Receipt {$esc($receiptNo)}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
    font-size: 12px;
    color: #1e293b;
    background: #ffffff;
  }
  .page { padding: 36px 40px; max-width: 760px; margin: 0 auto; }

  /* ---- Header band ---- */
  .header-band {
    background: #1e40af;
    border-radius: 10px 10px 0 0;
    padding: 22px 28px;
    color: #fff;
  }
  .header-table { width: 100%; border-collapse: collapse; }
  .header-table td { vertical-align: middle; padding: 0; }
  .logo-cell { width: 64px; }
  .logo-img { width: 56px; height: 56px; border-radius: 8px; object-fit: contain; background: #fff; }
  .logo-initials {
    width: 56px; height: 56px; border-radius: 8px;
    background: rgba(255,255,255,0.2);
    font-size: 22px; font-weight: 700; color: #fff;
    text-align: center; line-height: 56px;
    display: inline-block;
  }
  .brand-col { padding-left: 14px; }
  .brand-name { font-size: 18px; font-weight: 700; color: #fff; }
  .brand-sub  { font-size: 11px; color: rgba(255,255,255,0.75); margin-top: 2px; }
  .receipt-label-col { text-align: right; }
  .receipt-label { font-size: 22px; font-weight: 700; color: #fff; letter-spacing: 1px; }
  .receipt-no    { font-size: 11px; color: rgba(255,255,255,0.75); margin-top: 3px; }

  /* ---- Meta row ---- */
  .meta-band {
    background: #1e3a8a;
    border-radius: 0;
    padding: 10px 28px;
  }
  .meta-table { width: 100%; border-collapse: collapse; font-size: 11px; color: rgba(255,255,255,0.85); }
  .meta-table td { padding: 0 8px 0 0; vertical-align: middle; }
  .meta-table td:last-child { text-align: right; padding-right: 0; }

  /* ---- Body ---- */
  .body { padding: 26px 28px; border: 1px solid #e2e8f0; border-top: none; border-radius: 0 0 10px 10px; }

  /* Status badge */
  .badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
  }

  /* Section title */
  .section-title {
    font-size: 10px;
    font-weight: 700;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-bottom: 10px;
    padding-bottom: 5px;
    border-bottom: 1px solid #f1f5f9;
  }

  /* Info grid (2-col) */
  .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 22px; }
  .info-grid td { padding: 5px 10px 5px 0; vertical-align: top; width: 50%; }
  .info-label { font-size: 10px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
  .info-value { font-size: 12px; color: #1e293b; font-weight: 600; }

  /* Line items table */
  .items-table { width: 100%; border-collapse: collapse; margin-bottom: 0; }
  .items-table th {
    background: #f8fafc;
    font-size: 10px; font-weight: 700; color: #64748b;
    text-transform: uppercase; letter-spacing: 0.6px;
    padding: 8px 12px; text-align: left;
    border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;
  }
  .items-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; font-size: 12px; }
  .items-table tr:last-child td { border-bottom: none; }
  .items-table .label-col { color: #475569; }
  .items-table .value-col { text-align: right; font-weight: 600; color: #1e293b; }

  /* Total row */
  .total-band {
    background: #1e40af;
    border-radius: 6px;
    margin-top: 12px;
    padding: 0;
  }
  .total-table { width: 100%; border-collapse: collapse; }
  .total-table td { padding: 12px 16px; color: #fff; vertical-align: middle; }
  .total-label { font-size: 12px; font-weight: 700; }
  .total-amount { text-align: right; font-size: 20px; font-weight: 700; }

  /* Extra details box */
  .extra-box {
    margin-top: 18px;
    padding: 14px 16px;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    background: #f8fafc;
  }
  .extra-box .section-title { margin-bottom: 8px; }
  .extra-table { width: 100%; border-collapse: collapse; }
  .extra-table td { padding: 3px 0; font-size: 11px; color: #475569; vertical-align: top; }
  .extra-table td:first-child { color: #94a3b8; font-weight: 700; width: 38%; text-transform: uppercase; font-size: 10px; }

  /* Footer */
  .receipt-footer {
    margin-top: 24px;
    padding-top: 14px;
    border-top: 1px solid #f1f5f9;
    text-align: center;
    font-size: 10px;
    color: #94a3b8;
    line-height: 1.6;
  }
  .divider { border: none; border-top: 1px solid #f1f5f9; margin: 18px 0; }
</style>
</head>
<body>
<div class="page">

  <!-- Header -->
  <div class="header-band">
    <table class="header-table">
      <tr>
        <td class="logo-cell">
HTML;

if ($logoDataUri) {
    $html .= '<img class="logo-img" src="' . $logoDataUri . '" alt="' . $esc($company) . '">';
} else {
    $initial = strtoupper(mb_substr($company, 0, 1) ?: 'B');
    $html .= '<span class="logo-initials">' . $esc($initial) . '</span>';
}

$html .= <<<HTML
        </td>
        <td class="brand-col">
          <div class="brand-name">{$esc($company)}</div>
          <div class="brand-sub">{$esc($siteName)}</div>
        </td>
        <td class="receipt-label-col">
          <div class="receipt-label">RECEIPT</div>
          <div class="receipt-no">{$esc($receiptNo)}</div>
        </td>
      </tr>
    </table>
  </div>

  <!-- Meta sub-band -->
  <div class="meta-band">
    <table class="meta-table">
      <tr>
        <td><strong>Date:</strong> {$esc($createdFmt)}</td>
        <td><strong>Reference:</strong> {$esc($reference)}</td>
        <td><strong>Method:</strong> {$esc($method)}</td>
        <td><strong>Payment Gateway:</strong> {$esc($env)}</td>
        <td>
          <span class="badge" style="background:{$statusBg};color:{$statusColor};">{$esc($statusRaw)}</span>
        </td>
      </tr>
    </table>
  </div>

  <!-- Body -->
  <div class="body">

    <!-- Billed To + Payment Info -->
    <div class="section-title">Billed To</div>
    <table class="info-grid">
      <tr>
        <td>
          <div class="info-label">Account</div>
          <div class="info-value">{$esc($username)}</div>
        </td>
        <td>
          <div class="info-label">Email</div>
          <div class="info-value">{$esc($email)}</div>
        </td>
      </tr>
    </table>

    <!-- Order Summary -->
    <div class="section-title">Order Summary</div>
    <table class="items-table">
      <thead>
        <tr>
          <th>Description</th>
          <th style="text-align:right">Qty</th>
          <th style="text-align:right">Unit Price</th>
          <th style="text-align:right">Amount</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td class="label-col">Bulk SMS Credits</td>
          <td class="value-col">{$esc($unitsFmt)}</td>
          <td class="value-col">MWK {$esc(number_format($unitRate, 2))}</td>
          <td class="value-col">{$esc($amountFmt)}</td>
        </tr>
      </tbody>
    </table>

    <!-- Total -->
    <div class="total-band">
      <table class="total-table">
        <tr>
          <td class="total-label">Total Amount Paid</td>
          <td class="total-amount">{$esc($amountFmt)}</td>
        </tr>
      </table>
    </div>
HTML;

// Extra payment details
if ($payAcct) {
    $bankName  = $esc($payAcct['bank_name'] ?? '');
    $acctNo    = $esc($payAcct['account_number'] ?? '');
    $acctName  = $esc($payAcct['account_name'] ?? '');
    $expiry    = '';
    if (!empty($payAcct['account_expiration_timestamp'])) {
        $expiry = date('d M Y H:i', (int)$payAcct['account_expiration_timestamp']);
    }
    $expiryRow = $expiry ? '<tr><td>Expires</td><td>' . $esc($expiry) . '</td></tr>' : '';
    $html .= <<<HTML

    <div class="extra-box">
      <div class="section-title">Bank Transfer Details</div>
      <table class="extra-table">
        <tr><td>Bank</td><td>{$bankName}</td></tr>
        <tr><td>Account Number</td><td>{$acctNo}</td></tr>
        <tr><td>Account Name</td><td>{$acctName}</td></tr>
        {$expiryRow}
        <tr><td>Reference</td><td>{$esc($reference)}</td></tr>
      </table>
    </div>
HTML;
} elseif ($chargeId || $traceId) {
    $chargeRow = $chargeId ? '<tr><td>Charge ID</td><td>' . $esc($chargeId) . '</td></tr>' : '';
    $traceRow  = $traceId  ? '<tr><td>Trace ID</td><td>'  . $esc($traceId)  . '</td></tr>' : '';
    $html .= <<<HTML

    <div class="extra-box">
      <div class="section-title">Transaction Details</div>
      <table class="extra-table">
        {$chargeRow}
        {$traceRow}
        <tr><td>Reference</td><td>{$esc($reference)}</td></tr>
      </table>
    </div>
HTML;
}

$html .= <<<HTML

    <hr class="divider">

    <!-- Footer -->
    <div class="receipt-footer">
      <strong>{$esc($siteName)}</strong> &mdash; Powered by Tech265 Ltd<br>
      This is an official payment receipt. Please retain it for your records.<br>
      Generated on {$esc($createdFmt)} &nbsp;|&nbsp; Ref: {$esc($reference)}
    </div>

  </div><!-- /.body -->
</div><!-- /.page -->
</body>
</html>
HTML;

// Render PDF with Dompdf
$options = new Options();
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$pdfOutput = $dompdf->output();
$filename = 'receipt-' . preg_replace('/[^A-Za-z0-9_-]/', '', $reference) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo $pdfOutput;
exit;
