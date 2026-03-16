<?php
// Deprecated: This gateway API proxy previously forwarded requests to OneKhusa.
// The project now uses PayChangu endpoints directly under `api/`.
// Keep this file to avoid breaking callers but return a deprecation response.
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../config/helpers.php';

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

jsonResponse([
    'success' => false,
    'message' => 'The OneKhusa proxy is deprecated. Use api/paychangu_* endpoints instead (e.g. api/paychangu_initiate_payment.php, api/paychangu_check_transaction.php).'
], 410);
