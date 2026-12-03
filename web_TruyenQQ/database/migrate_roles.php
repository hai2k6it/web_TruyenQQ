<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ migration từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

try {
    $pdo->beginTransaction();
    $constraints = $pdo->query("SELECT name FROM sys.check_constraints WHERE parent_object_id = OBJECT_ID('dbo.users') AND definition LIKE '%role%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($constraints as $constraint) {
        $quotedName = str_replace(']', ']]', (string) $constraint);
        $pdo->exec('ALTER TABLE dbo.users DROP CONSTRAINT [' . $quotedName . ']');
    }
    $pdo->exec("UPDATE dbo.users SET role = 'owner' WHERE role = 'admin'");
    $pdo->exec("ALTER TABLE dbo.users ADD CONSTRAINT CK_users_role CHECK (role IN ('customer', 'staff', 'manager', 'owner'))");
    $pdo->commit();
    fwrite(STDOUT, "Role migration completed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Role migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
