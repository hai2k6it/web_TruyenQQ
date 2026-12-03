<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy migration từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

$pdo->exec("
IF OBJECT_ID('dbo.newsletter_subscribers', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.newsletter_subscribers (
        subscriber_id INT IDENTITY(1,1) PRIMARY KEY,
        fullname NVARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL UNIQUE,
        interest VARCHAR(20) NOT NULL DEFAULT 'all' CHECK (interest IN ('all', 'books', 'manga')),
        created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME()
    )
END
");
fwrite(STDOUT, "Newsletter table is ready.\n");
