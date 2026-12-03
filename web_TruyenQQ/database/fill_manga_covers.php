<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ cập nhật ảnh bìa từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

$manualCovers = [
    'solo leveling' => 'solo_leveling_vol1.jpg',
    'toàn trí độc giả' => 'omniscient_reader_vol1.jpg',
    'omniscient reader' => 'omniscient_reader_vol1.jpg',
    'one punch man' => 'one_punch_man_vol1.jpg',
    'thám tử lừng danh conan' => 'conan_vol100.jpg',
    'conan' => 'conan_vol100.jpg',
    'thám tử kindaichi' => 'kindaichi_vol1.jpg',
    'kindaichi' => 'kindaichi_vol1.jpg',
];

$products = $pdo->query("SELECT p.product_id, p.title, p.author, p.image_url FROM products p INNER JOIN categories c ON c.category_id = p.category_id WHERE c.slug = 'truyen-tranh' ORDER BY p.product_id")->fetchAll();
$update = $pdo->prepare('UPDATE products SET image_url = :image_url WHERE product_id = :id');
$updated = 0;
$unmatched = [];

foreach ($products as $product) {
    $existingImage = trim((string) ($product['image_url'] ?? ''));
    $title = trim((string) $product['title']);
    $normalizedTitle = mb_strtolower($title, 'UTF-8');
    $cover = null;
    foreach ($manualCovers as $match => $url) {
        if (str_contains($normalizedTitle, mb_strtolower($match, 'UTF-8'))) {
            $cover = $url;
            break;
        }
    }

    if ($cover !== null) {
        if ($existingImage !== $cover) {
            $update->execute([':image_url' => $cover, ':id' => $product['product_id']]);
            $updated++;
            fwrite(STDOUT, 'Set local cover: ' . $title . "\n");
        }
        continue;
    }
    if ($existingImage !== '' && preg_match('~^https?://~i', $existingImage)) {
        continue;
    }
    if ($existingImage !== '' && is_file(__DIR__ . '/../assets/images/' . basename($existingImage))) {
        continue;
    }

    if ($cover === null) {
        $query = http_build_query([
            'q' => $title . ' ' . (string) $product['author'],
            'limit' => 10,
            'fields' => 'title,author_name,cover_i',
        ]);
        $curl = curl_init('https://openlibrary.org/search.json?' . $query);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => 'SmartBookstoreAcademicProject/1.0 (local student demo)',
        ]);
        $response = curl_exec($curl);
        $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($response !== false && $httpStatus === 200) {
            $payload = json_decode($response, true);
            $bestCover = null;
            $bestScore = 0;
            foreach (($payload['docs'] ?? []) as $result) {
                $coverId = filter_var($result['cover_i'] ?? null, FILTER_VALIDATE_INT);
                if (!$coverId) {
                    continue;
                }
                $candidateTitle = mb_strtolower((string) ($result['title'] ?? ''), 'UTF-8');
                similar_text($normalizedTitle, $candidateTitle, $score);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestCover = $coverId;
                }
            }
            if ($bestCover && $bestScore >= 30) {
                $cover = 'https://covers.openlibrary.org/b/id/' . $bestCover . '-M.jpg';
            }
        }
        usleep(1100000);
    }

    if ($cover === null) {
        $unmatched[] = $title;
        continue;
    }
    $update->execute([':image_url' => $cover, ':id' => $product['product_id']]);
    $updated++;
    fwrite(STDOUT, 'Added cover: ' . $title . "\n");
}

fwrite(STDOUT, "Updated manga covers: {$updated}\n");
if ($unmatched !== []) {
    fwrite(STDOUT, "No cover found for:\n" . implode("\n", $unmatched) . "\n");
}
