<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog_search.php';

function recommendBySharedTags(PDO $pdo, int $productId, int|false $minPrice = false, int|false $maxPrice = false): array
{
    $sourceQuery = $pdo->prepare('SELECT category_id, tags FROM products WHERE product_id = :id');
    $sourceQuery->execute([':id' => $productId]);
    $source = $sourceQuery->fetch();
    if (!$source) {
        return [];
    }

    $generic = ['book', 'books', 'fiction', 'manga', 'manhwa', 'manhua', 'novel', 'sach', 'tieu thuyet', 'truyen', 'truyen tranh', 'van hoc'];
    $tags = array_unique(array_map('catalogSearchKey', preg_split('/[,;|]+/u', (string) $source['tags']) ?: []));
    $tags = array_filter($tags, static fn (string $tag): bool => strlen($tag) >= 3 && !in_array($tag, $generic, true));
    if ($tags === []) {
        return [];
    }

    $sql = "SELECT p.product_id, p.title, p.author, p.price, p.stock, p.image_url, p.tags, c.name AS category_name
        FROM products p JOIN categories c ON c.category_id = p.category_id
        WHERE p.category_id = :category AND p.product_id <> :id AND p.status = 'active' AND p.stock > 0";
    $parameters = [':category' => $source['category_id'], ':id' => $productId];
    if ($minPrice !== false) {
        $sql .= ' AND p.price >= :price_min';
        $parameters[':price_min'] = $minPrice;
    }
    if ($maxPrice !== false) {
        $sql .= ' AND p.price <= :price_max';
        $parameters[':price_max'] = $maxPrice;
    }
    $query = $pdo->prepare($sql);
    $query->execute($parameters);
    $matches = [];
    foreach ($query->fetchAll() as $candidate) {
        $keywords = ' ' . catalogSearchKey((string) $candidate['tags'] . ' ' . $candidate['title']) . ' ';
        $shared = count(array_filter($tags, static fn (string $tag): bool => str_contains($keywords, ' ' . $tag . ' ')));
        if ($shared > 0) {
            $candidate['_shared'] = $shared;
            $matches[] = $candidate;
        }
    }
    usort($matches, static fn (array $left, array $right): int =>
        [$right['_shared'], $right['stock'], $right['product_id']] <=> [$left['_shared'], $left['stock'], $left['product_id']]);
    return array_slice($matches, 0, 6);
}

function recommendationCacheDirectory(): string
{
    $scope = dirname(__DIR__) . '|' . (getenv('SMART_BOOKSTORE_DB_SERVER') ?: '') . '|' . (getenv('SMART_BOOKSTORE_DB_NAME') ?: '');
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'smartbook-recommendations-v2-' . substr(hash('sha256', $scope), 0, 12);
}

function rankMoodProducts(PDO $pdo, string $query, string $category = '', int|false $minPrice = false, int|false $maxPrice = false): array
{
    $sql = "SELECT p.product_id, p.title, p.author, p.description, p.tags, p.price, p.stock, p.image_url, c.slug, c.name AS category_name
        FROM products p JOIN categories c ON c.category_id = p.category_id WHERE p.status = 'active'";
    $parameters = [];
    if ($category !== '') {
        $sql .= ' AND c.slug = :category';
        $parameters['category'] = $category;
    }
    if ($minPrice !== false) {
        $sql .= ' AND p.price >= :price_min';
        $parameters['price_min'] = $minPrice;
    }
    if ($maxPrice !== false) {
        $sql .= ' AND p.price <= :price_max';
        $parameters['price_max'] = $maxPrice;
    }
    $statement = $pdo->prepare($sql . ' ORDER BY p.product_id');
    $statement->execute($parameters);
    $books = array_column($statement->fetchAll(PDO::FETCH_ASSOC), null, 'product_id');
    $statement->closeCursor();

    $catalogFields = array_flip(['product_id', 'title', 'description', 'tags', 'stock', 'slug']);
    $catalog = array_map(static fn (array $book): array => array_intersect_key($book, $catalogFields), array_values($books));
    $cacheDir = recommendationCacheDirectory();
    $arguments = is_dir($cacheDir) || @mkdir($cacheDir, 0700, true) || is_dir($cacheDir)
        ? [$cacheDir . DIRECTORY_SEPARATOR . 'mood.json'] : [];
    $payload = json_encode(['query' => $query, 'catalog' => $catalog], JSON_INVALID_UTF8_SUBSTITUTE);
    return [$books, runRecommendationProgram('mood.py', $arguments, $payload, 8)];
}

function runRecommendationRanking(PDO $pdo, int $productId): ?array
{
    if (!function_exists('proc_open')) {
        return null;
    }
    $rows = $pdo->query("SELECT product_id, category_id, title, author, description, tags, price, stock FROM products WHERE status = 'active'");
    $payload = json_encode($rows->fetchAll(), JSON_INVALID_UTF8_SUBSTITUTE);
    $rows->closeCursor();
    $ranking = runRecommendationProgram('recommend.py', [(string) $productId, '--stdin'], $payload, 8);
    return $ranking !== null && array_is_list($ranking) ? $ranking : null;
}

function runRecommendationProgram(string $script, array $arguments, string|false $payload, int $timeout): ?array
{
    if ($payload === false || !function_exists('proc_open')) {
        return null;
    }

    $input = tmpfile();
    $output = tmpfile();
    if ($input === false || $output === false) {
        if (is_resource($input)) fclose($input);
        if (is_resource($output)) fclose($output);
        return null;
    }
    try {
        if (fwrite($input, $payload) !== strlen($payload)) {
            return null;
        }
        rewind($input);
        $windows = PHP_OS_FAMILY === 'Windows';
        $local = dirname(__DIR__) . '/ai_module/.venv/' . ($windows ? 'Scripts/python.exe' : 'bin/python');
        $python = getenv('SMART_BOOKSTORE_PYTHON') ?: (is_file($local) ? $local : 'python');
        $process = @proc_open(
            [$python, dirname(__DIR__) . '/ai_module/' . $script, ...$arguments],
            [$input, $output, ['file', $windows ? 'NUL' : '/dev/null', 'w']],
            $pipes,
            dirname(__DIR__)
        );
        if (!is_resource($process)) {
            error_log('SmartBook: Could not start the recommendation process.');
            return null;
        }
        $deadline = microtime(true) + $timeout;
        while (proc_get_status($process)['running']) {
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                proc_close($process);
                error_log('SmartBook: Recommendation process timed out.');
                return null;
            }
            usleep(20000);
        }
        proc_close($process);
        rewind($output);
        $decoded = json_decode((string) stream_get_contents($output, 65536), true);
        if (!is_array($decoded)) {
            error_log('SmartBook: Recommendation process returned no valid JSON. Check the configured Python environment.');
            return null;
        }
        return $decoded;
    } finally {
        fclose($input);
        fclose($output);
    }
}

function recommendAvailableProducts(PDO $pdo, int $productId): array
{
    $tagMatches = recommendBySharedTags($pdo, $productId);
    if ($tagMatches !== []) {
        return $tagMatches;
    }

    $cacheRoot = recommendationCacheDirectory();
    $cacheFile = $cacheRoot . DIRECTORY_SEPARATOR . $productId . '.json';
    $ranking = null;
    if (is_file($cacheFile) && (int) filemtime($cacheFile) >= time() - 21600) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && array_is_list($cached)) {
            $ranking = $cached;
        }
    }
    if ($ranking === null) {
        $ranking = runRecommendationRanking($pdo, $productId);
        if ($ranking !== null && (is_dir($cacheRoot) || @mkdir($cacheRoot, 0700, true))) {
            $temporary = @tempnam($cacheRoot, 'rank-');
            if ($temporary !== false) {
                if (@file_put_contents($temporary, json_encode($ranking), LOCK_EX) === false || !@rename($temporary, $cacheFile)) {
                    @unlink($temporary);
                }
            }
        }
    }
    $ids = [];
    foreach ($ranking ?? [] as $item) {
        $id = is_array($item) ? filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT) : false;
        if ($id && $id > 0 && $id !== $productId) {
            $ids[$id] = $id;
        }
    }
    $ids = array_slice(array_values($ids), 0, 6);
    if (!$ids) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare("SELECT product_id, title, author, price, stock, image_url FROM products WHERE product_id IN ($placeholders) AND status = 'active' AND stock > 0");
    $statement->execute($ids);
    $rows = $statement->fetchAll();
    $positions = array_flip($ids);
    usort($rows, static fn (array $a, array $b): int => $positions[(int) $a['product_id']] <=> $positions[(int) $b['product_id']]);
    return $rows;
}

