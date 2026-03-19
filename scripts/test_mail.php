<?php
require __DIR__ . '/../vendor/autoload.php';

$cfg  = require __DIR__ . '/../config/mail.php';
$mail = new PHPMailer\PHPMailer\PHPMailer(true);

try {
    $mail->SMTPDebug  = 2; // verbose SMTP conversation
    $mail->Debugoutput = function($str, $level) { echo trim($str) . PHP_EOL; };

    $mail->isSMTP();
    $mail->Host       = $cfg['smtp_host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['smtp_username'];
    $mail->Password   = $cfg['smtp_password'];
    $mail->SMTPSecure = $cfg['smtp_secure'];
    $mail->Port       = (int)$cfg['smtp_port'];
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ];

    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->addAddress($cfg['admin_email'], 'Admin Test');
    $mail->isHTML(false);
    $mail->CharSet = 'UTF-8';
    $mail->Subject = 'SMTP Test from SMS Gateway - ' . date('Y-m-d H:i:s');
    $mail->Body    = 'This is a test email. If you received this, SMTP is configured correctly.';

    $mail->send();
    echo PHP_EOL . 'SUCCESS: Email sent to ' . $cfg['admin_email'] . PHP_EOL;
} catch (PHPMailer\PHPMailer\Exception $e) {
    echo PHP_EOL . 'FAILED: ' . $e->getMessage() . PHP_EOL;
}
