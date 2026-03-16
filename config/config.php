<?php
return [
    'base_url' => 'https://api.onekhusa.com/live/v1',

    'api_key' => 'PUB-nBJzAVzXkSCxZUUT5vtNy9F7CTzYlLL1',
    'api_secret' => 'SEC-Su6x4gJ01Scjblzx7LzzPi0LcDhZq4SN',

    'organisation_id' => 'TC799VXFGQQF',
    'merchant_account_number' => 84440102,
    // PayChangu configuration (empty key by default — set your live/test key here)
    'paychangu_api_key' => 'SEC-Su6x4gJ01Scjblzx7LzzPi0LcDhZq4SN',
    // Optional: override PayChangu base URL (defaults to https://api.paychangu.com)
    'paychangu_base_url' => 'https://api.paychangu.com',
    // webhook shared secret for verifying provider callbacks (set this to the value provided by OneKhusa)
    //'webhook_secret' => 's3XB0r22An3Dkgh4MU0TjeFa9xM-WgZ3L6-wquriXC78PB3soTk0ex1B30EcHwxUKAg',

    // token cache (file-based)
    'token_cache_file' => __DIR__ . '/token.json',
    // HostingMW SMS service for voucher generation / crediting
    'hostingmw_api_base' => 'https://sms.hostingmw.store/api/messaging',
    // Set your HostingMW API key here (example: api-... ). Keep secret.
    'hostingmw_api_key' => '',
];