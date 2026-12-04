<?php
declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

try {
    require __DIR__ . '/includes/db.php';
    $statement = $pdo->query('SELECT TOP (0) p.product_id FROM dbo.products p INNER JOIN dbo.categories c ON c.category_id = p.category_id');
    $statement->closeCursor();
    echo "OK\n";
} catch (Throwable $exception) {
    error_log('SmartBook health check: ' . ($exception->getPrevious() ?? $exception)->getMessage());
    http_response_code(503);
    echo "Service unavailable\n";
}
