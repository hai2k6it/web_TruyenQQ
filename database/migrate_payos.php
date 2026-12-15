<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

try {
    require dirname(__DIR__) . '/includes/db.php';
    $sql = file_get_contents(__DIR__ . '/migrate_payos.sql');
    if ($sql === false) {
        throw new RuntimeException('Cannot read migrate_payos.sql.');
    }
    $pdo->exec($sql);
    fwrite(STDOUT, "PayOS migration completed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "PayOS migration failed: " . $exception->getMessage() . "\n");
    exit(1);
}
