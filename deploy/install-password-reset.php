<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

try {
    require '/var/www/html/includes/db.php';
    $exists = $pdo->query("SELECT to_regclass('public.password_reset_tokens') IS NOT NULL
        AND to_regclass('public.password_reset_limits') IS NOT NULL")->fetchColumn();
    if (!(bool) $exists) {
        $migration = file_get_contents(__DIR__ . '/migrate_password_reset.sql');
        if ($migration === false) {
            throw new RuntimeException('Migration file is missing.');
        }
        $pdo->exec($migration);
        fwrite(STDOUT, "SmartBook password reset: schema ready.\n");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "SmartBook password reset: migration failed.\n");
    exit(1);
}
