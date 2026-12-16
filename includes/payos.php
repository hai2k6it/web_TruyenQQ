<?php
declare(strict_types=1);

function payos_credentials(): ?array
{
    $clientId = trim((string) getenv('PAYOS_CLIENT_ID'));
    $apiKey = trim((string) getenv('PAYOS_API_KEY'));
    $checksumKey = trim((string) getenv('PAYOS_CHECKSUM_KEY'));
    if ($clientId === '' || $apiKey === '' || strlen($checksumKey) < 32 || !function_exists('curl_init')) {
        return null;
    }
    return ['client_id' => $clientId, 'api_key' => $apiKey, 'checksum_key' => $checksumKey];
}

function payos_schema_ready(PDO $pdo): bool
{
    return (bool) $pdo->query("SELECT to_regclass('public.ux_orders_payos_transaction') IS NOT NULL")->fetchColumn();
}

function payos_signature_data(array $data): string
{
    ksort($data, SORT_STRING);
    $parts = [];
    foreach ($data as $key => $value) {
        if ($value === null || $value === 'null' || $value === 'undefined') $value = '';
        if (is_bool($value)) $value = $value ? '1' : '';
        if (is_array($value)) $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $parts[] = $key . '=' . (string) $value;
    }
    return implode('&', $parts);
}

function payos_verify_signature(array $data, string $signature, string $checksumKey): bool
{
    if ($signature === '') return false;
    return hash_equals(hash_hmac('sha256', payos_signature_data($data), $checksumKey), strtolower($signature));
}

function payos_create_payment_link(int $orderId, int $amount, string $buyerName, string $buyerPhone, array $items): array
{
    $credentials = payos_credentials();
    if ($credentials === null) throw new RuntimeException('Thanh toán PayOS chưa được cấu hình trên máy chủ.');
    if ($orderId < 1 || $orderId > 2147483647 || $amount < 2000 || $amount > 1000000000) {
        throw new RuntimeException('Số tiền đơn hàng nằm ngoài giới hạn thanh toán PayOS.');
    }

    $baseUrl = rtrim((string) getenv('SMARTBOOK_PUBLIC_URL'), '/');
    if (!str_starts_with($baseUrl, 'https://')) throw new RuntimeException('SMARTBOOK_PUBLIC_URL phải là địa chỉ HTTPS công khai.');
    $returnUrl = $baseUrl . '/my_orders.php?payos_return=1&orderCode=' . $orderId;
    $cancelUrl = $baseUrl . '/my_orders.php?payos_cancel=1&orderCode=' . $orderId;
    $description = 'SBORDER' . $orderId;
    $signedFields = ['amount' => $amount, 'cancelUrl' => $cancelUrl, 'description' => $description, 'orderCode' => $orderId, 'returnUrl' => $returnUrl];
    $payload = $signedFields + [
        'buyerName' => mb_substr($buyerName, 0, 120),
        'buyerPhone' => preg_replace('/[^0-9+]/', '', $buyerPhone),
        'items' => array_map(static fn (array $item): array => [
            'name' => mb_substr((string) $item['title'], 0, 80),
            'quantity' => (int) $item['quantity'],
            'price' => (int) $item['price'],
        ], $items),
        'signature' => hash_hmac('sha256', payos_signature_data($signedFields), $credentials['checksum_key']),
    ];

    $curl = curl_init('https://api-merchant.payos.vn/v2/payment-requests');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-client-id: ' . $credentials['client_id'], 'x-api-key: ' . $credentials['api_key']],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($response === false) {
        $error = curl_error($curl);
        curl_close($curl);
        error_log('PayOS create payment request failed: ' . $error);
        throw new RuntimeException('Chưa kết nối được PayOS. Đơn chưa hoàn tất thanh toán, vui lòng thử lại sau.');
    }
    curl_close($curl);
    $result = json_decode((string) $response, true);
    if ($status < 200 || $status >= 300 || !is_array($result) || ($result['code'] ?? '') !== '00'
        || !is_array($result['data'] ?? null) || !filter_var($result['data']['checkoutUrl'] ?? null, FILTER_VALIDATE_URL)) {
        error_log('PayOS create payment request rejected with HTTP ' . $status . '.');
        throw new RuntimeException('PayOS chưa tạo được liên kết thanh toán. Vui lòng kiểm tra cấu hình kênh PayOS.');
    }
    return $result['data'];
}

function payos_mark_paid(PDO $pdo, array $data): string
{
    $orderCode = filter_var($data['orderCode'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $transactionRef = trim((string) ($data['reference'] ?? ''));
    $paymentLinkId = $data['paymentLinkId'] ?? null;
    if (!$orderCode || !$amount || ($data['code'] ?? '') !== '00' || $transactionRef === ''
        || !is_string($paymentLinkId) || $paymentLinkId === '') {
        return 'ignored';
    }

    $statement = $pdo->prepare("UPDATE orders SET payos_paid_at = CURRENT_TIMESTAMP, payos_transaction_ref = :reference, status = 'processing'
        WHERE order_id = :order_id AND payment_method = 'payos' AND total_amount = :amount
            AND payos_payment_link_id = :link_id
            AND status IN ('pending','processing') AND payos_paid_at IS NULL");
    try {
        $statement->execute([':reference' => $transactionRef, ':order_id' => $orderCode, ':amount' => $amount, ':link_id' => $paymentLinkId]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23505') {
            return 'unmatched_or_duplicate';
        }
        throw $exception;
    }
    return $statement->rowCount() === 1 ? 'paid' : 'unmatched_or_duplicate';
}
