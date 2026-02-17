<?php

class OneKhusaClient
{
    private array $config;
    private ?string $accessToken = null;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->accessToken = $this->loadCachedToken();
    }

    /* =========================
       AUTHENTICATION
    ========================= */

    public function getAccessToken(): string
    {
        if ($this->accessToken) {
            return $this->accessToken;
        }

        $url = $this->config['base_url'] . '/account/getAccessToken';

        $payload = [
            'apiKey' => $this->config['api_key'],
            'apiSecret' => $this->config['api_secret'],
            'organisationId' => $this->config['organisation_id'],
            'merchantAccountNumber' => $this->config['merchant_account_number']
        ];

        $response = $this->request('POST', $url, $payload, false);

        if (!isset($response['accessToken'])) {
            throw new Exception('Failed to obtain access token');
        }

        $this->cacheToken($response['accessToken']);
        return $response['accessToken'];
    }

    /* =========================
       REQUEST TO PAY
    ========================= */

    public function requestToPay(
        float $amount,
        string $description,
        string $reference,
        string $capturedBy
    ): array {
        $url = $this->config['base_url'] . '/collections/requestToPay/initiate';

        return $this->request(
            'POST',
            $url,
            [
                'merchantAccountNumber' => $this->config['merchant_account_number'],
                'transactionAmount' => $amount,
                'transactionDescription' => $description,
                'referenceNumber' => $reference,
                'capturedBy' => $capturedBy
            ],
            true,
            [
                'X-Idempotency-Key: ' . generateIdempotencyKey()
            ]
        );
    }

    /* =========================
       GET SINGLE TRANSACTION
    ========================= */

    public function getTransaction(string $referenceNumber): array
    {
        $url = $this->config['base_url'] . '/collections/getTransaction';

        return $this->request(
            'POST',
            $url,
            [
                'merchantAccountNumber' => $this->config['merchant_account_number'],
                'transactionReferenceNumber' => $referenceNumber
            ],
            true
        );
    }

    /* =========================
       GET TRANSACTIONS (LIST)
    ========================= */

    public function getTransactions(array $filters): array
    {
        $url = $this->config['base_url'] . '/collections/getTransactions';

        return $this->request(
            'POST',
            $url,
            array_merge([
                'merchantAccountNumber' => $this->config['merchant_account_number'],
            ], $filters),
            true
        );
    }

    /* =========================
       CORE HTTP CLIENT
    ========================= */

    private function request(
        string $method,
        string $url,
        array $payload = [],
        bool $authenticated = true,
        array $extraHeaders = []
    ): array {
        $ch = curl_init($url);

        $headers = [
            'Content-Type: application/json',
            'Accept-Language: en'
        ];

        if ($authenticated) {
            $headers[] = 'Authorization: Bearer ' . $this->getAccessToken();
        }

        $headers = array_merge($headers, $extraHeaders);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload)
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            throw new Exception(curl_error($ch));
        }

        curl_close($ch);

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            throw new Exception($decoded['message'] ?? 'OneKhusa API error');
        }

        return $decoded;
    }

    /* =========================
      GET ALL CONNECTORS
      ========================= */

    public function getAllConnectors(): array
    {
        $url = $this->config['base_url'] . '/core/connectors/GetAll';

        return $this->request(
            'GET',
            $url,
            [],
            true
        );
    }


    /* =========================
       TOKEN CACHE
    ========================= */

    private function cacheToken(string $token): void
    {
        file_put_contents(
            $this->config['token_cache_file'],
            json_encode([
                'token' => $token,
                'time' => time()
            ])
        );
        $this->accessToken = $token;
    }

    private function loadCachedToken(): ?string
    {
        if (!file_exists($this->config['token_cache_file'])) {
            return null;
        }

        $data = json_decode(file_get_contents($this->config['token_cache_file']), true);

        // Token validity safety window (4 minutes)
        if (time() - $data['time'] < 240) {
            return $data['token'];
        }

        return null;
    }
}
