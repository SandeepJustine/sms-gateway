<?php
require_once __DIR__ . '/../config/database.php';
$r = $pdo->query("SHOW TABLES LIKE 'vouchers'");
echo $r->rowCount() > 0 ? "EXISTS\n" : "NOT FOUND\n";
