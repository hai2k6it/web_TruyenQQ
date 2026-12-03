<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../includes/db.php';

try {
    $pdo->beginTransaction();
    $pdo->exec("IF COL_LENGTH('dbo.orders', 'sepay_virtual_account') IS NULL ALTER TABLE dbo.orders ADD sepay_virtual_account VARCHAR(19) NULL");
    $pdo->exec("IF COL_LENGTH('dbo.orders', 'sepay_transaction_id') IS NULL ALTER TABLE dbo.orders ADD sepay_transaction_id BIGINT NULL");
    $pdo->exec("IF COL_LENGTH('dbo.orders', 'bank_paid_at') IS NULL ALTER TABLE dbo.orders ADD bank_paid_at DATETIME2 NULL");
    $pdo->exec("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('dbo.orders') AND name = 'UX_orders_sepay_transaction')
        CREATE UNIQUE INDEX UX_orders_sepay_transaction ON dbo.orders (sepay_transaction_id) WHERE sepay_transaction_id IS NOT NULL");
    $pdo->commit();
    fwrite(STDOUT, "SePay payment migration completed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
