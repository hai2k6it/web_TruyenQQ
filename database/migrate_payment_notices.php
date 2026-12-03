<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../includes/db.php';

try {
    $pdo->beginTransaction();
    foreach (['transfer_reported_at', 'transfer_email_attempt_at', 'transfer_email_sent_at'] as $column) {
        $pdo->exec("IF COL_LENGTH('dbo.orders', '$column') IS NULL ALTER TABLE dbo.orders ADD $column DATETIME2 NULL");
    }
    $pdo->commit();
    fwrite(STDOUT, "Payment notice migration completed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
