<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/sepay.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{"success":false}');
}

$secret = (string) getenv('SEPAY_WEBHOOK_SECRET');
if (strlen($secret) < 32) {
    http_response_code(503);
    exit('{"success":false}');
}

$body = file_get_contents('php://input', false, null, 0, 16385);
if ($body === false || strlen($body) > 16384) {
    http_response_code(413);
    exit('{"success":false}');
}

if (!sepay_valid_signature($body, $_SERVER['HTTP_X_SEPAY_TIMESTAMP'] ?? '', $_SERVER['HTTP_X_SEPAY_SIGNATURE'] ?? '', $secret, time())) {
    http_response_code(401);
    exit('{"success":false}');
}

try {
    $event = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($event) || array_is_list($event)) {
        throw new JsonException('Expected a JSON object');
    }
} catch (JsonException $exception) {
    http_response_code(400);
    exit('{"success":false}');
}

try {
    require __DIR__ . '/includes/db.php';
    $result = sepay_reconcile($pdo, $event);
    echo json_encode(['success' => true, 'result' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log('SmartBook SePay reconciliation failed (' . $exception->getCode() . ').');
    http_response_code(503);
    echo '{"success":false}';
}
