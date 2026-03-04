<?php
return [
    'base_url' => 'https://api.onekhusa.com/sandbox/v1',

    'api_key' => 'sandbox_f7QLIwoDS-ZKw2CA1m6ApnXgP5Omdr6Xlg',
    'api_secret' => 'gLixLSNfKrlps5HhsVOhwYiVWQ7cjp9RLWyqhxt5PZVfeI0tnP6YnWyBfVed',

    'organisation_id' => 'Y6HUE242BL1W',
    'merchant_account_number' => 73442152,
    // webhook shared secret for verifying provider callbacks (set this to the value provided by OneKhusa)
    'webhook_secret' => 's3XB0r22An3Dkgh4MU0TjeFa9xM-WgZ3L6-wquriXC78PB3soTk0ex1B30EcHwxUKAg',

    // token cache (file-based)
    'token_cache_file' => __DIR__ . '/token.json',
];