<?php
declare(strict_types=1);

$dbServer = getenv('SMART_BOOKSTORE_DB_SERVER') ?: 'localhost';
$dbName = getenv('SMART_BOOKSTORE_DB_NAME') ?: 'smart_bookstore';
$dbUser = getenv('SMART_BOOKSTORE_DB_USER');
$dbPassword = getenv('SMART_BOOKSTORE_DB_PASSWORD');
$onRender = getenv('RENDER') === 'true';
$dbDsn = 'sqlsrv:Server=' . $dbServer . ';Database=' . $dbName
    . ($onRender ? ';Encrypt=1;TrustServerCertificate=0;LoginTimeout=5' : ';TrustServerCertificate=1');
$dbOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    if ($dbUser !== false && $dbUser !== '') {
        $pdo = new PDO($dbDsn, $dbUser, $dbPassword ?: '', $dbOptions);
    } else {
        $pdo = new PDO($dbDsn, null, null, $dbOptions);
    }
} catch (PDOException $exception) {
    throw new RuntimeException('Không thể kết nối cơ sở dữ liệu smart_bookstore. Hãy kiểm tra SQL Server và cấu hình kết nối.', 0, $exception);
}
