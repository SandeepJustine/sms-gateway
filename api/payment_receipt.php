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

$stmt = $pdo->prepare('SELECT pr.*, u.username, u.email FROM payment_requests pr JOIN users u ON u.id = pr.user_id WHERE pr.reference_number = ? LIMIT 1');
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
$amount = number_format((float)$tx['amount'], 2);
$units = (int)$tx['sms_quantity'];
$status = htmlspecialchars($tx['status']);
$reference = htmlspecialchars($tx['reference_number']);
$created = htmlspecialchars($tx['created_at']);
$provider = htmlspecialchars($tx['environment']);

?><!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Receipt - <?php echo $reference; ?></title>
<style>
body{font-family:Arial,Helvetica,sans-serif;padding:20px;color:#111}
.header{display:flex;justify-content:space-between;align-items:center}
.card{border:1px solid #e6eef6;padding:20px;border-radius:8px;margin-top:12px}
.kv{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dashed #eee}
.kv:last-child{border-bottom:none}
.btn{display:inline-block;padding:8px 12px;background:#2563eb;color:#fff;border-radius:6px;text-decoration:none}
</style>
</head>
<body>
<div class="header">
  <h2>Payment Receipt</h2>
  <div><strong>Status:</strong> <?php echo $status; ?></div>
</div>
<div class="card">
  <div class="kv"><div><strong>Reference</strong></div><div><?php echo $reference; ?></div></div>
  <div class="kv"><div><strong>Amount</strong></div><div>MWK <?php echo $amount; ?></div></div>
  <div class="kv"><div><strong>SMS Units</strong></div><div><?php echo $units; ?></div></div>
  <div class="kv"><div><strong>Provider</strong></div><div><?php echo $provider; ?></div></div>
  <div class="kv"><div><strong>Created</strong></div><div><?php echo $created; ?></div></div>
  <div style="margin-top:12px">
    <a class="btn" href="javascript:window.print()">Print / Save as PDF</a>
  </div>
</div>
</body>
</html>
<?php
