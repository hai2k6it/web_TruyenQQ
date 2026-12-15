<?php
declare(strict_types=1);

$dbDriver = strtolower(getenv('SMART_BOOKSTORE_DB_DRIVER') ?: 'pgsql');
$dbName = getenv('SMART_BOOKSTORE_DB_NAME') ?: 'smart_bookstore';
$dbUser = getenv('SMART_BOOKSTORE_DB_USER');
$dbPassword = getenv('SMART_BOOKSTORE_DB_PASSWORD');
if ($dbDriver !== 'pgsql') {
    throw new RuntimeException('SmartBook hiện chỉ hỗ trợ PostgreSQL. Đặt SMART_BOOKSTORE_DB_DRIVER=pgsql.');
}
$dbDsn = 'pgsql:host=' . (getenv('SMART_BOOKSTORE_DB_HOST') ?: 'localhost')
    . ';port=' . (getenv('SMART_BOOKSTORE_DB_PORT') ?: '5432')
    . ';dbname=' . $dbName . ';sslmode=' . (getenv('SMART_BOOKSTORE_DB_SSLMODE') ?: 'require');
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
    throw new RuntimeException('Không thể kết nối cơ sở dữ liệu SmartBook. Hãy kiểm tra driver và cấu hình máy chủ, database, tài khoản.', 0, $exception);
}
