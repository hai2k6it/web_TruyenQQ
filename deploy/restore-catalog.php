<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('SMARTBOOK_RESTORE_CATALOG') !== '1') {
    exit(1);
}

$pdo = null;
try {
    require '/var/www/html/includes/db.php';
    $contents = file_get_contents(__DIR__ . '/public_catalog.json');
    if ($contents === false) {
        throw new RuntimeException('Catalog snapshot not found.');
    }
    $catalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (empty($catalog['categories']) || empty($catalog['products'])) {
        throw new RuntimeException('Catalog snapshot is empty.');
    }

    $pdo->beginTransaction();
    $pdo->exec("SET LOCAL lock_timeout = '4s'");
    $pdo->exec("SET LOCAL statement_timeout = '15s'");
    $pdo->exec('LOCK TABLE public.categories, public.products IN SHARE ROW EXCLUSIVE MODE');
    if ((bool) $pdo->query('SELECT EXISTS (SELECT 1 FROM public.products)')->fetchColumn()) {
        $pdo->rollBack();
        fwrite(STDOUT, "SmartBook catalog restore: skipped because products already exist.\n");
        exit;
    }

    $categoryInsert = $pdo->prepare('INSERT INTO public.categories (category_id, name, slug, created_at)
        SELECT category_id, name, slug, created_at
        FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS c(category_id int, name text, slug text, created_at timestamptz)
        ON CONFLICT (slug) DO NOTHING');
    $categoriesJson = json_encode($catalog['categories'], JSON_THROW_ON_ERROR);
    $categoryInsert->execute([':rows' => $categoriesJson]);

    $productInsert = $pdo->prepare("INSERT INTO public.products
        (product_id, category_id, title, author, description, tags, price, stock, image_url, status, created_at)
        SELECT p.product_id, c.category_id, p.title, p.author, p.description, p.tags, p.price, p.stock, p.image_url, 'active', p.created_at
        FROM jsonb_to_recordset(CAST(:products AS jsonb)) AS p(
            product_id int, category_id int, title text, author text, description text, tags text,
            price int, stock int, image_url text, created_at timestamptz
        )
        JOIN jsonb_to_recordset(CAST(:categories AS jsonb)) AS source(category_id int, slug text)
            ON source.category_id = p.category_id
        JOIN public.categories c ON c.slug = source.slug");
    $productInsert->execute([
        ':products' => json_encode($catalog['products'], JSON_THROW_ON_ERROR),
        ':categories' => $categoriesJson,
    ]);
    $inserted = $productInsert->rowCount();
    if ($inserted !== count($catalog['products'])) {
        throw new RuntimeException('Catalog row count mismatch.');
    }

    foreach (['categories' => 'category_id', 'products' => 'product_id'] as $table => $column) {
        $sequence = "pg_get_serial_sequence('public.$table', '$column')";
        $pdo->exec("SELECT setval($sequence, GREATEST(MAX($column), pg_sequence_last_value(CAST($sequence AS regclass))), true) FROM public.$table");
    }
    $pdo->commit();
    fwrite(STDOUT, "SmartBook catalog restore: imported $inserted public products.\n");
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $code = $exception instanceof PDOException ? (string) $exception->getCode() : 'input';
    fwrite(STDERR, "SmartBook catalog restore: failed ($code).\n");
    exit(1);
}
