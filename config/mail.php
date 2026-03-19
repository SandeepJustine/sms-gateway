<?php
/**
 * Mail / SMTP configuration
 * Edit these values to match your mail provider credentials.
 */
return [
    // SMTP server hostname
    'smtp_host'     => 'tech265.net',    // e.g. smtp.gmail.com | mail.tech265.net | smtp.sendgrid.net

    // SMTP port: 587 (STARTTLS) or 465 (SSL)
    'smtp_port'     => 465,

    // Encryption: 'tls' (port 587) | 'ssl' (port 465) | '' (none)
    'smtp_secure'   => 'ssl',

    // SMTP credentials
    'smtp_username' => 'noreply@tech265.net',   // your sending address / SMTP login
    'smtp_password' => 'Admin@2020',                       // SMTP password or app-specific password

    // From address shown in the email
    'from_email'    => 'noreply@tech265.net',
    'from_name'     => 'Tech265 SMS Gateway',

    // Admin address that receives copies of all transaction notifications
    'admin_email'   => 'support@tech265.net',
    'admin_name'    => 'Tech265 Support',

    // Site URL (used to build links in email body — no trailing slash)
    'site_url'      => 'https://sms.tech265.net',
];
