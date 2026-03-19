<?php
/**
 * Mailer helper — sends transaction notification emails to the user and admin.
 *
 * Usage:
 *   require_once __DIR__ . '/mailer.php';
 *   send_transaction_email([
 *       'type'        => 'topup',          // 'topup' | 'voucher'
 *       'username'    => 'john',
 *       'user_email'  => 'john@example.com',
 *       'amount'      => 1050.00,          // MWK
 *       'units'       => 50,               // SMS credits added
 *       'new_balance' => 350,              // balance after top-up
 *       'reference'   => 'PC-xxx',
 *       'method'      => 'Mobile Money',   // optional
 *       'receipt_url' => 'api/payment_receipt_pdf.php?reference=PC-xxx',  // optional
 *   ]);
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailerException;

/**
 * Send a transaction success notification to the user + admin.
 *
 * @param  array $params  See usage above.
 * @return bool           True on success, false on failure (errors are logged).
 */
function send_transaction_email(array $params): bool
{
    // Load mail config
    $cfg = [];
    $cfgPath = __DIR__ . '/../config/mail.php';
    if (is_file($cfgPath)) {
        $cfg = require $cfgPath;
    }

    // Skip silently if no SMTP password is configured (avoids spam on dev)
    if (empty($cfg['smtp_password'])) {
        error_log('[mailer] Skipping email — smtp_password not configured in config/mail.php');
        if (function_exists('gateway_log')) gateway_log('mailer.skip', ['reason' => 'smtp_password not configured', 'type' => $params['type'] ?? '', 'user_email' => $params['user_email'] ?? '']);
        return false;
    }

    $siteName   = defined('SITE_NAME') ? SITE_NAME : 'SMS Gateway';
    $siteUrl    = rtrim($cfg['site_url'] ?? '', '/');
    $adminEmail = $cfg['admin_email'] ?? 'support@tech265.net';
    $adminName  = $cfg['admin_name']  ?? 'Support';
    $fromEmail  = $cfg['from_email']  ?? 'noreply@tech265.net';
    $fromName   = $cfg['from_name']   ?? $siteName;

    $type       = $params['type']        ?? 'topup';
    $username   = $params['username']    ?? 'User';
    $userEmail  = $params['user_email']  ?? '';
    $amount     = (float)($params['amount']      ?? 0);
    $units      = (int)  ($params['units']       ?? 0);
    $newBalance = (int)  ($params['new_balance'] ?? 0);
    $reference  = $params['reference']   ?? '—';
    $method     = $params['method']      ?? 'PayChangu';
    $receiptPath = $params['receipt_url'] ?? '';
    $date       = date('d M Y, H:i');

    $typeLabel  = ($type === 'voucher') ? 'Voucher Redemption' : 'SMS Credit Top-Up';
    $receiptLink = ($receiptPath && $siteUrl) ? $siteUrl . '/' . ltrim($receiptPath, '/') : '';

    // Build HTML body
    $htmlBody = build_transaction_email_html([
        'site_name'    => $siteName,
        'type_label'   => $typeLabel,
        'username'     => $username,
        'user_email'   => $userEmail,
        'amount'       => $amount,
        'units'        => $units,
        'new_balance'  => $newBalance,
        'reference'    => $reference,
        'method'       => $method,
        'receipt_link' => $receiptLink,
        'date'         => $date,
    ]);

    $subject = "✅ {$typeLabel} Confirmed — {$siteName}";

    $recipients = [];
    if ($userEmail && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = ['email' => $userEmail, 'name' => $username];
    }
    $recipients[] = ['email' => $adminEmail, 'name' => $adminName];

    $allOk = true;
    foreach ($recipients as $recipient) {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $cfg['smtp_host']     ?? 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['smtp_username'] ?? $fromEmail;
            $mail->Password   = $cfg['smtp_password'];
            $mail->SMTPSecure = $cfg['smtp_secure']   ?? PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = (int)($cfg['smtp_port'] ?? 587);
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];

            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($recipient['email'], $recipient['name']);
            $mail->addReplyTo($adminEmail, $adminName);

            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = build_transaction_email_text($params, $typeLabel, $date);

            $mail->send();
            if (function_exists('gateway_log')) gateway_log('mailer.sent', ['to' => $recipient['email'], 'subject' => $subject, 'type' => $type, 'reference' => $reference]);
        } catch (MailerException $e) {
            error_log('[mailer] Failed to send to ' . $recipient['email'] . ': ' . $e->getMessage());
            if (function_exists('gateway_log')) gateway_log('mailer.error', ['to' => $recipient['email'], 'error' => $e->getMessage(), 'type' => $type, 'reference' => $reference]);
            $allOk = false;
        }
    }

    return $allOk;
}

/**
 * Build the styled HTML email body.
 */
function build_transaction_email_html(array $d): string
{
    $amount     = 'MWK ' . number_format($d['amount'], 2);
    $units      = number_format($d['units']);
    $newBalance = number_format($d['new_balance']);
    $receiptBtn = '';
    if (!empty($d['receipt_link'])) {
        $url = htmlspecialchars($d['receipt_link'], ENT_QUOTES, 'UTF-8');
        $receiptBtn = <<<HTML
        <tr>
          <td align="center" style="padding: 22px 0 0;">
            <a href="{$url}"
               style="display:inline-block;background:#1d4ed8;color:#ffffff;font-size:14px;font-weight:700;
                      text-decoration:none;padding:12px 28px;border-radius:8px;letter-spacing:0.3px;">
              ⬇ Download PDF Receipt
            </a>
          </td>
        </tr>
HTML;
    }

    $esc = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!doctype html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$esc($d['type_label'])}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1e293b;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:32px 0;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);">

          <!-- Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#1e40af 0%,#1d4ed8 100%);padding:28px 32px;">
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td>
                    <p style="margin:0;font-size:20px;font-weight:700;color:#ffffff;">{$esc($d['site_name'])}</p>
                    <p style="margin:4px 0 0;font-size:12px;color:rgba(255,255,255,0.75);">Transaction Notification</p>
                  </td>
                  <td align="right">
                    <span style="display:inline-block;background:rgba(255,255,255,0.2);color:#ffffff;font-size:11px;font-weight:700;padding:5px 12px;border-radius:20px;letter-spacing:0.5px;">
                      ✅ SUCCESS
                    </span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Greeting -->
          <tr>
            <td style="padding:28px 32px 0;">
              <p style="margin:0;font-size:16px;font-weight:600;">Hello, {$esc($d['username'])}!</p>
              <p style="margin:8px 0 0;color:#475569;line-height:1.6;">
                Your <strong>{$esc($d['type_label'])}</strong> was processed successfully on <strong>{$esc($d['date'])}</strong>.
                Your SMS credits have been updated.
              </p>
            </td>
          </tr>

          <!-- Summary card -->
          <tr>
            <td style="padding:20px 32px;">
              <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                <tr>
                  <td style="padding:14px 18px;border-bottom:1px solid #e2e8f0;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td style="color:#64748b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;">Amount Paid</td>
                      <td align="right" style="font-size:20px;font-weight:800;color:#1e40af;">{$amount}</td>
                    </tr></table>
                  </td>
                </tr>
                <tr>
                  <td style="padding:11px 18px;border-bottom:1px solid #e2e8f0;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td style="color:#64748b;font-size:12px;">SMS Credits Added</td>
                      <td align="right" style="font-weight:700;color:#059669;">+{$units} units</td>
                    </tr></table>
                  </td>
                </tr>
                <tr>
                  <td style="padding:11px 18px;border-bottom:1px solid #e2e8f0;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td style="color:#64748b;font-size:12px;">New Balance</td>
                      <td align="right" style="font-weight:700;color:#1e293b;">{$newBalance} credits</td>
                    </tr></table>
                  </td>
                </tr>
                <tr>
                  <td style="padding:11px 18px;border-bottom:1px solid #e2e8f0;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td style="color:#64748b;font-size:12px;">Reference</td>
                      <td align="right" style="font-weight:600;font-family:monospace;font-size:12px;color:#475569;">{$esc($d['reference'])}</td>
                    </tr></table>
                  </td>
                </tr>
                <tr>
                  <td style="padding:11px 18px;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td style="color:#64748b;font-size:12px;">Payment Method</td>
                      <td align="right" style="font-weight:600;color:#475569;">{$esc($d['method'])}</td>
                    </tr></table>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Receipt button -->
          {$receiptBtn}

          <!-- Footer -->
          <tr>
            <td style="padding:28px 32px;border-top:1px solid #f1f5f9;margin-top:12px;">
              <p style="margin:0;font-size:12px;color:#94a3b8;line-height:1.6;text-align:center;">
                This is an automated notification from <strong>{$esc($d['site_name'])}</strong>.<br>
                Please do not reply to this email. For support contact <a href="mailto:support@tech265.net" style="color:#1d4ed8;">support@tech265.net</a>.
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Plain-text fallback.
 */
function build_transaction_email_text(array $p, string $typeLabel, string $date): string
{
    $amount = 'MWK ' . number_format((float)($p['amount'] ?? 0), 2);
    $units  = number_format((int)($p['units'] ?? 0));
    $bal    = number_format((int)($p['new_balance'] ?? 0));
    $ref    = $p['reference'] ?? '—';
    $method = $p['method']    ?? 'PayChangu';

    return "Hello {$p['username']},\n\n"
         . "Your {$typeLabel} was successful on {$date}.\n\n"
         . "Amount Paid:       {$amount}\n"
         . "SMS Credits Added: +{$units} units\n"
         . "New Balance:       {$bal} credits\n"
         . "Reference:         {$ref}\n"
         . "Payment Method:    {$method}\n\n"
         . "Thank you for using our service.\n"
         . "Tech265 SMS Gateway — support@tech265.net\n";
}
