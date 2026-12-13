<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

$statements = [
    "IF COL_LENGTH('dbo.orders','payos_payment_link_id') IS NULL ALTER TABLE dbo.orders ADD payos_payment_link_id VARCHAR(64) NULL",
    "IF COL_LENGTH('dbo.orders','payos_checkout_url') IS NULL ALTER TABLE dbo.orders ADD payos_checkout_url NVARCHAR(1000) NULL",
    "IF COL_LENGTH('dbo.orders','payos_qr_code') IS NULL ALTER TABLE dbo.orders ADD payos_qr_code NVARCHAR(2000) NULL",
    "IF COL_LENGTH('dbo.orders','payos_paid_at') IS NULL ALTER TABLE dbo.orders ADD payos_paid_at DATETIME2 NULL",
    "IF COL_LENGTH('dbo.orders','payos_transaction_ref') IS NULL ALTER TABLE dbo.orders ADD payos_transaction_ref VARCHAR(100) NULL",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.orders') AND name='UX_orders_payos_transaction') CREATE UNIQUE INDEX UX_orders_payos_transaction ON dbo.orders(payos_transaction_ref) WHERE payos_transaction_ref IS NOT NULL",
];

try {
    $pdo->beginTransaction();
    foreach ($statements as $sql) $pdo->exec($sql);
    $pdo->commit();
    fwrite(STDOUT, "PayOS migration completed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "PayOS migration failed: " . $exception->getMessage() . "\n");
    exit(1);
}
