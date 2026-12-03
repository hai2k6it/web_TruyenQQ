<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy migration từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

$statements = [
    "IF COL_LENGTH('dbo.users', 'phone') IS NULL ALTER TABLE dbo.users ADD phone NVARCHAR(30) NULL",
    "IF COL_LENGTH('dbo.users', 'shipping_address') IS NULL ALTER TABLE dbo.users ADD shipping_address NVARCHAR(500) NULL",
    "IF COL_LENGTH('dbo.users', 'avatar_path') IS NULL ALTER TABLE dbo.users ADD avatar_path NVARCHAR(255) NULL",
    "IF COL_LENGTH('dbo.users', 'is_active') IS NULL ALTER TABLE dbo.users ADD is_active BIT NOT NULL CONSTRAINT DF_users_is_active DEFAULT (1) WITH VALUES",
    "IF COL_LENGTH('dbo.orders', 'recipient_name') IS NULL ALTER TABLE dbo.orders ADD recipient_name NVARCHAR(120) NULL",
    "IF COL_LENGTH('dbo.orders', 'recipient_phone') IS NULL ALTER TABLE dbo.orders ADD recipient_phone NVARCHAR(30) NULL",
    "IF COL_LENGTH('dbo.orders', 'shipping_address') IS NULL ALTER TABLE dbo.orders ADD shipping_address NVARCHAR(500) NULL",
    "IF COL_LENGTH('dbo.orders', 'payment_method') IS NULL ALTER TABLE dbo.orders ADD payment_method VARCHAR(20) NOT NULL CONSTRAINT DF_orders_payment_method DEFAULT ('cod') WITH VALUES",
    "IF OBJECT_ID('dbo.product_reviews', 'U') IS NULL BEGIN CREATE TABLE dbo.product_reviews (review_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY, product_id INT NOT NULL, user_id INT NOT NULL, order_id INT NOT NULL, rating TINYINT NOT NULL, comment NVARCHAR(1000) NOT NULL, status VARCHAR(16) NOT NULL CONSTRAINT DF_product_reviews_status DEFAULT ('pending'), created_at DATETIME2 NOT NULL CONSTRAINT DF_product_reviews_created DEFAULT SYSDATETIME(), moderated_at DATETIME2 NULL, moderated_by INT NULL, CONSTRAINT CK_product_reviews_rating CHECK (rating BETWEEN 1 AND 5), CONSTRAINT CK_product_reviews_status CHECK (status IN ('pending','visible','hidden')), CONSTRAINT UQ_product_reviews_purchase UNIQUE (product_id,user_id,order_id), CONSTRAINT FK_product_reviews_product FOREIGN KEY (product_id) REFERENCES dbo.products(product_id), CONSTRAINT FK_product_reviews_user FOREIGN KEY (user_id) REFERENCES dbo.users(user_id), CONSTRAINT FK_product_reviews_order FOREIGN KEY (order_id) REFERENCES dbo.orders(order_id), CONSTRAINT FK_product_reviews_moderator FOREIGN KEY (moderated_by) REFERENCES dbo.users(user_id)) END",
    "IF OBJECT_ID('dbo.audit_logs', 'U') IS NULL BEGIN CREATE TABLE dbo.audit_logs (audit_id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY, actor_user_id INT NULL, action VARCHAR(80) NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INT NULL, details NVARCHAR(MAX) NULL, ip_address VARCHAR(45) NULL, created_at DATETIME2 NOT NULL CONSTRAINT DF_audit_logs_created DEFAULT SYSDATETIME(), CONSTRAINT FK_audit_logs_user FOREIGN KEY (actor_user_id) REFERENCES dbo.users(user_id) ON DELETE SET NULL) END",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.products') AND name='IX_products_status_category_created') CREATE INDEX IX_products_status_category_created ON dbo.products(status,category_id,created_at DESC) INCLUDE (price,stock)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.products') AND name='IX_products_price_status') CREATE INDEX IX_products_price_status ON dbo.products(status,price)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.products') AND name='IX_products_stock_status') CREATE INDEX IX_products_stock_status ON dbo.products(status,stock)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.orders') AND name='IX_orders_status_created') CREATE INDEX IX_orders_status_created ON dbo.orders(status,created_at DESC) INCLUDE (total_amount,user_id)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.orders') AND name='IX_orders_user_created') CREATE INDEX IX_orders_user_created ON dbo.orders(user_id,created_at DESC)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.order_items') AND name='IX_order_items_product') CREATE INDEX IX_order_items_product ON dbo.order_items(product_id)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.product_reviews') AND name='IX_reviews_product_status_created') CREATE INDEX IX_reviews_product_status_created ON dbo.product_reviews(product_id,status,created_at DESC)",
    "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.audit_logs') AND name='IX_audit_logs_created') CREATE INDEX IX_audit_logs_created ON dbo.audit_logs(created_at DESC)",
];

try {
    $pdo->beginTransaction();
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
    $pdo->commit();
    fwrite(STDOUT, "SmartBook security/storefront migration completed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
