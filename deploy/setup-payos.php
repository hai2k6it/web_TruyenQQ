<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('SMARTBOOK_SETUP_PAYOS') !== '1') {
    exit(1);
}

require '/var/www/html/includes/payos.php';

$credentials = payos_credentials();
$publicUrl = rtrim((string) getenv('SMARTBOOK_PUBLIC_URL'), '/');
if ($credentials === null || !filter_var($publicUrl, FILTER_VALIDATE_URL) || parse_url($publicUrl, PHP_URL_SCHEME) !== 'https') {
    fwrite(STDERR, "SmartBook PayOS setup: missing credentials or HTTPS public URL.\n");
    exit(1);
}

$stage = 'database';
try {
    require '/var/www/html/includes/db.php';
    if (!payos_schema_ready($pdo)) {
        $migration = file_get_contents(__DIR__ . '/migrate_payos.sql');
        if ($migration === false) {
            throw new RuntimeException('Migration file unavailable.');
        }
        $pdo->exec("SET lock_timeout = '4s'");
        $pdo->exec("SET statement_timeout = '12s'");
        $pdo->exec($migration);
    }
    if (!payos_schema_ready($pdo)) {
        throw new RuntimeException('PayOS schema is unavailable after migration.');
    }
    fwrite(STDOUT, "SmartBook PayOS setup: database schema ready.\n");

    $stage = 'webhook';
    $webhook = $publicUrl . '/payos_webhook.php';
    $curl = curl_init('https://api-merchant.payos.vn/confirm-webhook');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['webhookUrl' => $webhook], JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-client-id: ' . $credentials['client_id'],
            'x-api-key: ' . $credentials['api_key'],
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $result = is_string($response) ? json_decode($response, true) : null;
    if ($status !== 200 || ($result['code'] ?? null) !== '00' || ($result['data']['webhookUrl'] ?? null) !== $webhook) {
        $providerCode = $result['code'] ?? null;
        $safeCode = is_string($providerCode) && preg_match('/^[0-9a-zA-Z_-]{1,12}$/D', $providerCode) ? $providerCode : 'unknown';
        fwrite(STDERR, "SmartBook PayOS setup: webhook confirmation failed (HTTP $status, code $safeCode).\n");
        exit(1);
    }
    fwrite(STDOUT, "SmartBook PayOS setup: webhook confirmed by PayOS.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "SmartBook PayOS setup: $stage failed.\n");
    exit(1);
}
