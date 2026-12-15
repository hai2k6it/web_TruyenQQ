<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/catalog_search.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (mb_strlen($query, 'UTF-8') < 2 || mb_strlen($query, 'UTF-8') > 80) {
    echo json_encode([]);
    exit;
}
require_once __DIR__ . '/includes/db.php';

$fields = ['p.title', 'p.author', 'p.tags', 'c.name'];
$where = implode(' OR ', array_map(static fn (string $field, int $i): string => catalogSearchField($field) . " LIKE :q$i ESCAPE '~'", $fields, array_keys($fields)));
$params = [];
foreach (array_keys($fields) as $i) $params[":q$i"] = catalogSearchPattern($query);
$sql = "SELECT p.product_id, p.title, p.author, p.stock, c.name AS category_name
        FROM products p INNER JOIN categories c ON c.category_id=p.category_id
        WHERE p.status='active' AND ($where)
        ORDER BY CASE WHEN p.stock>0 THEN 0 ELSE 1 END, p.title OFFSET 0 ROWS FETCH NEXT 8 ROWS ONLY";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
