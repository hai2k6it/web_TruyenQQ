<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/payos.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{"success":false}');
}

$body = file_get_contents('php://input', false, null, 0, 16385);
if ($body === false || strlen($body) > 16384) {
    http_response_code(413);
    exit('{"success":false}');
}
$credentials = payos_credentials();
if ($credentials === null) {
    http_response_code(503);
    exit('{"success":false}');
}
try {
    $event = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($event) || !is_array($event['data'] ?? null)
        || !payos_verify_signature($event['data'], (string) ($event['signature'] ?? ''), $credentials['checksum_key'])) {
        http_response_code(401);
        exit('{"success":false}');
    }
    require __DIR__ . '/includes/db.php';
    $result = 'accepted';
    if (($event['success'] ?? false) === true && ($event['code'] ?? '') === '00') {
        $result = payos_mark_paid($pdo, $event['data']);
    }
    echo json_encode(['success' => true, 'result' => $result], JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    http_response_code(400);
    echo '{"success":false}';
} catch (Throwable $exception) {
    error_log('SmartBook PayOS webhook failed: ' . $exception->getMessage());
    http_response_code(503);
    echo '{"success":false}';
}
