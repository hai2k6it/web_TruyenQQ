<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ nhập dữ liệu từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

$searches = [
    ['q' => 'python programming computer science', 'category' => 'sach-cntt', 'tags' => 'cntt lap_trinh python cong_nghe'],
    ['q' => 'artificial intelligence machine learning', 'category' => 'sach-cntt', 'tags' => 'cntt ai machine_learning du_lieu'],
    ['q' => 'manga graphic novel', 'category' => 'truyen-tranh', 'tags' => 'manga truyen_tranh graphic_novel'],
    ['q' => 'graphic novel romance manga', 'category' => 'truyen-tranh', 'tags' => 'manga graphic_novel romance tình_cảm'],
    ['q' => 'fantasy fiction novels', 'category' => 'van-hoc', 'tags' => 'van_hoc tieu_thuyet fantasy'],
    ['q' => 'detective mystery fiction', 'category' => 'van-hoc', 'tags' => 'van_hoc trinh_tham mystery'],
    ['q' => 'young adult romance novels', 'category' => 'truyen-tuoi-moi-lon', 'tags' => 'young_adult romance tuổi_học_trò tình_cảm'],
    ['q' => 'teen school romance fiction', 'category' => 'truyen-tuoi-moi-lon', 'tags' => 'teen school romance thanh_xuan học_đường'],
    ['q' => 'romance love stories contemporary fiction', 'category' => 'truyen-lang-man', 'tags' => 'romance love tình_cảm lãng_mạn'],
    ['q' => 'horror supernatural ghost fiction', 'category' => 'truyen-kinh-di', 'tags' => 'horror supernatural ghost kinh_dị ma_quỷ'],
    ['q' => 'fantasy adventure magic novels', 'category' => 'fantasy-phieu-luu', 'tags' => 'fantasy adventure magic phép_thuật phiêu_lưu'],
    ['q' => 'science fiction dystopian novels', 'category' => 'khoa-hoc-vien-tuong', 'tags' => 'science_fiction sci_fi dystopian viễn_tưởng'],
    ['q' => 'historical fiction novels history', 'category' => 'tieu-thuyet-lich-su', 'tags' => 'historical fiction history lịch_sử'],
    ['q' => 'comedy humorous fiction books', 'category' => 'truyen-hai-huoc', 'tags' => 'comedy humor funny hài_hước'],
    ['q' => 'sports fiction soccer football', 'category' => 'truyen-the-thao', 'tags' => 'sports soccer football thể_thao bóng_đá'],
    ['q' => 'self help psychology personal development', 'category' => 'sach-phat-trien-ban-than', 'tags' => 'self_help psychology personal_development phát_triển_bản_thân'],
    ['q' => 'business entrepreneurship management', 'category' => 'sach-kinh-doanh', 'tags' => 'business entrepreneurship management kinh_doanh'],
];

$categoryIds = [];
foreach ($pdo->query('SELECT category_id, slug FROM categories') as $category) {
    $categoryIds[(string) $category['slug']] = (int) $category['category_id'];
}

$categoryDefaults = [
    'sach-cntt' => 'Sách Công Nghệ Thông Tin',
    'truyen-tranh' => 'Truyện Tranh & Light Novel',
    'van-hoc' => 'Văn Học & Tiểu Thuyết',
    'truyen-tuoi-moi-lon' => 'Tuổi Mới Lớn & Học Đường',
    'truyen-lang-man' => 'Tình Cảm & Lãng Mạn',
    'truyen-kinh-di' => 'Kinh Dị & Huyền Bí',
    'fantasy-phieu-luu' => 'Fantasy & Phiêu Lưu',
    'khoa-hoc-vien-tuong' => 'Khoa Học Viễn Tưởng',
    'tieu-thuyet-lich-su' => 'Tiểu Thuyết Lịch Sử',
    'truyen-hai-huoc' => 'Hài Hước',
    'truyen-the-thao' => 'Thể Thao',
    'sach-phat-trien-ban-than' => 'Phát Triển Bản Thân',
    'sach-kinh-doanh' => 'Kinh Doanh',
];
foreach ($categoryDefaults as $slug => $name) {
    if (!isset($categoryIds[$slug])) {
        $insertCategory = $pdo->prepare('INSERT INTO categories (name, slug) OUTPUT INSERTED.category_id VALUES (:name, :slug)');
        $insertCategory->execute([':name' => $name, ':slug' => $slug]);
        $categoryIds[$slug] = (int) $insertCategory->fetchColumn();
    }
}

$findExisting = $pdo->prepare('SELECT TOP (1) product_id FROM products WHERE title = :title AND author = :author');
$insertProduct = $pdo->prepare("INSERT INTO products (category_id, title, author, description, tags, price, stock, image_url, status) VALUES (:category_id, :title, :author, :description, :tags, :price, :stock, :image_url, 'active')");
$inserted = 0;
$skipped = 0;
$failedSearches = [];

foreach ($searches as $searchIndex => $search) {
    if ($searchIndex > 0) {
        sleep(1);
    }
    $query = http_build_query([
        'q' => $search['q'],
        'limit' => 30,
        'fields' => 'key,title,author_name,first_sentence,subject,cover_i,first_publish_year',
    ]);
    $curl = curl_init('https://openlibrary.org/search.json?' . $query);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'SmartBookstoreAcademicProject/1.0 (local student demo)',
    ]);
    $response = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);
    if ($response === false || $httpStatus !== 200) {
        $failedSearches[] = $search['q'] . ': ' . ($curlError !== '' ? $curlError : 'HTTP ' . $httpStatus);
        continue;
    }

    $payload = json_decode($response, true);
    foreach (($payload['docs'] ?? []) as $book) {
        $title = trim(strip_tags((string) ($book['title'] ?? '')));
        $authors = $book['author_name'] ?? [];
        $author = trim(strip_tags(is_array($authors) ? implode(', ', array_slice($authors, 0, 3)) : ''));
        if ($title === '' || $author === '') {
            $skipped++;
            continue;
        }

        $title = mb_substr($title, 0, 255);
        $author = mb_substr($author, 0, 100);
        $findExisting->execute([':title' => $title, ':author' => $author]);
        if ($findExisting->fetchColumn() !== false) {
            $skipped++;
            continue;
        }

        $firstSentence = $book['first_sentence'] ?? '';
        $description = is_array($firstSentence) ? implode(' ', array_slice($firstSentence, 0, 3)) : (string) $firstSentence;
        $description = trim(preg_replace('/\s+/u', ' ', strip_tags($description)) ?? '');
        if ($description === '') {
            $year = (string) ($book['first_publish_year'] ?? '');
            $description = 'Thông tin sách "' . $title . '" của ' . $author . ($year !== '' ? ', xuất bản lần đầu năm ' . $year : '') . '. Thể loại và chủ đề: ' . implode(', ', array_slice($book['subject'] ?? [], 0, 5)) . '.';
        }
        $description = mb_substr($description, 0, 4000);
        $subjects = is_array($book['subject'] ?? null) ? implode(' ', array_slice($book['subject'], 0, 20)) : '';
        $tags = mb_substr(trim($search['tags'] . ' ' . $subjects), 0, 255);
        $coverId = filter_var($book['cover_i'] ?? null, FILTER_VALIDATE_INT);
        $image = $coverId ? 'https://covers.openlibrary.org/b/id/' . $coverId . '-M.jpg' : null;
        $seed = hexdec(substr(hash('sha256', (string) ($book['key'] ?? $title)), 0, 7));
        $price = 45000 + ($seed % 26) * 10000;
        $stock = $seed % 9 === 0 ? 0 : 1 + ($seed % 60);

        $insertProduct->execute([
            ':category_id' => $categoryIds[$search['category']],
            ':title' => $title,
            ':author' => $author,
            ':description' => $description,
            ':tags' => $tags,
            ':price' => $price,
            ':stock' => $stock,
            ':image_url' => $image,
        ]);
        $inserted++;
    }
    fwrite(STDOUT, 'Imported search "' . $search['q'] . '" — added so far: ' . $inserted . "\n");
}

$total = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
fwrite(STDOUT, "Added: {$inserted}\nSkipped: {$skipped}\nProducts in database: {$total}\n");
if ($failedSearches !== []) {
    fwrite(STDERR, "Search errors:\n" . implode("\n", $failedSearches) . "\n");
}
