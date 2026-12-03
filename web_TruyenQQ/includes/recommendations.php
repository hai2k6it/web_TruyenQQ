<?php
declare(strict_types=1);

function recommendationCacheDirectory(): string
{
    $scope = dirname(__DIR__) . '|' . (getenv('SMART_BOOKSTORE_DB_SERVER') ?: '') . '|' . (getenv('SMART_BOOKSTORE_DB_NAME') ?: '');
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'smartbook-recommendations-v2-' . substr(hash('sha256', $scope), 0, 12);
}

function runRecommendationRanking(PDO $pdo, int $productId): ?array
{
    if (!function_exists('proc_open')) {
        return null;
    }

    $rows = $pdo->query("SELECT product_id, category_id, title, author, description, tags, price, stock FROM products WHERE status = 'active'");
    $payload = json_encode($rows->fetchAll(), JSON_INVALID_UTF8_SUBSTITUTE);
    $rows->closeCursor();
    if ($payload === false) {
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
            [$python, dirname(__DIR__) . '/ai_module/recommend.py', (string) $productId, '--stdin'],
            [$input, $output, ['file', $windows ? 'NUL' : '/dev/null', 'w']],
            $pipes,
            dirname(__DIR__)
        );
        if (!is_resource($process)) {
            error_log('SmartBook: Could not start the recommendation process.');
            return null;
        }
        $deadline = microtime(true) + 8;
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
        if (!is_array($decoded) || !array_is_list($decoded)) {
            error_log('SmartBook: Recommendation process returned no valid JSON. Check the configured Python and scikit-learn.');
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

