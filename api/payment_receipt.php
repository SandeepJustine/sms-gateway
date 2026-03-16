<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isLoggedIn()) {
    header('HTTP/1.1 401 Unauthorized');
    echo 'Unauthorized';
    exit;
}

$ref = isset($_GET['reference']) ? trim((string)$_GET['reference']) : '';
if ($ref === '') {
    echo 'Missing reference';
    exit;
}

$stmt = $pdo->prepare('SELECT pr.*, u.username, u.email, u.sender_id, u.logo_path FROM payment_requests pr JOIN users u ON u.id = pr.user_id WHERE pr.reference_number = ? LIMIT 1');
$stmt->execute([$ref]);
$tx = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$tx) {
    echo 'Transaction not found';
    exit;
}

// allow only owner or admin (user id match)
if ($tx['user_id'] != $_SESSION['user_id']) {
    echo 'Forbidden';
    exit;
}

// Build simple HTML receipt
// Prepare display values
$amount = number_format((float)$tx['amount'], 2);
$units = (int)$tx['sms_quantity'];
// If sms_quantity is not set or zero, try to derive from amount and unit rate
if ($units <= 0) {
  $derivedAmount = 0;
  if (!empty($transaction) && isset($transaction['amount'])) {
    $derivedAmount = (float)$transaction['amount'];
  } elseif (!empty($tx['amount'])) {
    $derivedAmount = (float)$tx['amount'];
  }
  if (!empty($derivedAmount) && !empty($unitRate)) {
    $units = (int) max(0, round($derivedAmount / $unitRate));
  }
}
$status = htmlspecialchars($tx['status']);
$reference = htmlspecialchars($tx['reference_number']);
$created = htmlspecialchars($tx['created_at']);
$provider = htmlspecialchars($tx['environment']);
$username = htmlspecialchars($tx['username'] ?? '');
$company = htmlspecialchars($tx['sender_id'] ?? $tx['username'] ?? '');
$logoPathDb = $tx['logo_path'] ?? '';
// Resolve logo path on disk/web
$logoWeb = '';
if (!empty($logoPathDb)) {
  $candidate = __DIR__ . '/../' . $logoPathDb;
  if (is_file($candidate)) {
    $logoWeb = '../' . $logoPathDb;
  }
}

// Try decode provider response for extra details (bank/account or transaction)
$prov = [];
if (!empty($tx['provider_response'])) {
  $prov = json_decode($tx['provider_response'], true) ?: [];
}
$paymentAcct = $prov['data']['payment_account_details'] ?? $prov['payment_account_details'] ?? null;
$transaction = $prov['data']['transaction'] ?? $prov['transaction'] ?? null;
$unitRate = defined('DEFAULT_SMS_RATE') ? (float)DEFAULT_SMS_RATE : 0;
$totalFromUnits = $units * $unitRate;

?><!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Receipt - <?php echo $reference; ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
body{font-family:Inter,Arial,Helvetica,sans-serif;padding:24px;color:#111;background:#f8fafc}
.receipt{max-width:760px;margin:0 auto;background:#fff;padding:20px;border-radius:10px;box-shadow:0 6px 24px rgba(15,23,42,0.06)}
.r-header{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #eef2ff;padding-bottom:12px}
.brand{display:flex;align-items:center;gap:12px}
.brand img{height:48px;width:auto;border-radius:6px}
.h1{font-size:18px;margin:0}
.muted{color:#6b7280;font-size:13px}
.meta{display:flex;gap:12px;align-items:center}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:16px}
.box{background:#fbfdff;border:1px solid #eef2ff;padding:12px;border-radius:8px}
.table{width:100%;border-collapse:collapse;margin-top:14px}
.table th,.table td{padding:10px;border-bottom:1px solid #f1f5f9;text-align:left}
.total{font-weight:700}
.small{font-size:13px;color:#374151}
.actions{margin-top:16px;display:flex;gap:8px}
.btn{display:inline-block;padding:8px 12px;background:#2563eb;color:#fff;border-radius:8px;text-decoration:none}
.btn-ghost{background:#fff;border:1px solid #e6eef6;color:#0f172a}
.bank-block{margin-top:12px;padding:12px;border:1px dashed #e6eef6;border-radius:8px;background:#ffffff}
@media print{body{background:#fff} .receipt{box-shadow:none} .actions{display:none}}
</style>
</head>
<body>
<div class="receipt">
  <div class="r-header">
    <div class="brand">
      <?php if (!empty($logoWeb)): ?>
        <img src="<?php echo htmlspecialchars($logoWeb); ?>" alt="<?php echo $company; ?>">
      <?php else: ?>
        <div style="width:48px;height:48px;border-radius:8px;background:#eef2ff;display:flex;align-items:center;justify-content:center;color:#2563eb;font-weight:700"><?php echo strtoupper(substr($company,0,1) ?: 'T'); ?></div>
      <?php endif; ?>
      <div>
        <div class="h1"><?php echo $company; ?></div>
        <div class="muted">Payment Receipt</div>
      </div>
    </div>
    <div class="meta">
      <div class="small"><strong>Status:</strong> <?php echo $status; ?></div>
      <div class="small"><strong>Date:</strong> <?php echo $created; ?></div>
    </div>
  </div>

  <div class="grid">
    <div class="box">
      <div class="small"><strong>Reference</strong></div>
      <div class="small" style="margin-top:6px"><?php echo $reference; ?></div>
    </div>
    <div class="box">
      <div class="small"><strong>Provider</strong></div>
      <div class="small" style="margin-top:6px"><?php echo $provider; ?></div>
    </div>
  </div>

  <table class="table" role="table" aria-label="Order details">
    <thead>
      <tr><th>Item</th><th>Details</th></tr>
    </thead>
    <tbody>
      <tr><td>SMS Units</td><td><?php echo $units; ?> unit(s)</td></tr>
      <tr><td>Unit Price</td><td>MWK <?php echo number_format($unitRate,2); ?></td></tr>
      <tr><td class="total">Total</td><td class="total">MWK <?php echo number_format((float)$tx['amount'],2); ?></td></tr>
    </tbody>
  </table>

  <?php if ($paymentAcct): ?>
    <div class="bank-block">
      <div style="font-weight:700;margin-bottom:6px">Bank Transfer Details</div>
      <div class="small"><strong>Bank:</strong> <?php echo htmlspecialchars($paymentAcct['bank_name'] ?? ''); ?></div>
      <div class="small"><strong>Account:</strong> <?php echo htmlspecialchars($paymentAcct['account_number'] ?? ''); ?></div>
      <div class="small"><strong>Account Name:</strong> <?php echo htmlspecialchars($paymentAcct['account_name'] ?? ''); ?></div>
      <?php if (!empty($paymentAcct['account_expiration_timestamp'])): ?>
        <div class="small"><strong>Expires:</strong> <?php echo date('Y-m-d H:i:s', (int)$paymentAcct['account_expiration_timestamp']); ?></div>
      <?php endif; ?>
      <div style="margin-top:8px" class="small">Please complete the bank transfer using the details above and include the reference <strong><?php echo $reference; ?></strong> in your payment description.</div>
    </div>
  <?php elseif ($transaction): ?>
    <div class="bank-block">
      <div style="font-weight:700;margin-bottom:6px">Payment Details</div>
      <div class="small"><strong>Charge ID:</strong> <?php echo htmlspecialchars($transaction['charge_id'] ?? $transaction['ref_id'] ?? ''); ?></div>
      <div class="small"><strong>Trace ID:</strong> <?php echo htmlspecialchars($transaction['trace_id'] ?? ''); ?></div>
      <div class="small"><strong>Status:</strong> <?php echo htmlspecialchars($transaction['status'] ?? ''); ?></div>
    </div>
  <?php endif; ?>

  <div class="actions">
    <a class="btn" href="javascript:window.print()">Print / Save as PDF</a>
    <a class="btn-ghost" href="payment_transfer_pdf.php?reference=<?php echo urlencode($reference); ?>" target="_blank">Download Transfer PDF</a>
  </div>
  <div style="margin-top:18px;font-size:12px;color:#6b7280">Generated for <?php echo htmlspecialchars($username); ?> — <?php echo htmlspecialchars($tx['user_id']); ?></div>
</div>
</body>
</html>
<?php
