<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/recommendations.php';

$books = [];
$ranking = null;
if ($vibe !== '') {
    $rows = $pdo->query("SELECT p.product_id, p.title, p.author, p.description, p.tags, p.price, p.stock, p.image_url, c.slug
        FROM products p JOIN categories c ON c.category_id = p.category_id WHERE p.status = 'active' ORDER BY p.product_id");
    $books = array_column($rows->fetchAll(), null, 'product_id');
    $rows->closeCursor();

    $catalog = [];
    foreach ($books as $book) {
        $catalog[] = array_intersect_key($book, array_flip(['product_id', 'title', 'description', 'tags', 'stock', 'slug']));
    }
    $cacheDir = recommendationCacheDirectory();
    $arguments = is_dir($cacheDir) || @mkdir($cacheDir, 0700, true) ? [$cacheDir . DIRECTORY_SEPARATOR . 'mood.json'] : [];
    $payload = json_encode(['query' => $vibe, 'catalog' => $catalog], JSON_INVALID_UTF8_SUBSTITUTE);
    $ranking = runRecommendationProgram('mood.py', $arguments, $payload, 8);
}

$reference = $books[$ranking['reference_id'] ?? 0] ?? null;
$matches = $ranking['matches'] ?? [];
$studySearch = $ranking['study_search'] ?? false;
$pageTitle = 'Tìm truyện theo cảm xúc';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$moodHeading = 'h1';
require dirname(__DIR__, 2) . '/includes/header.php';
require __DIR__ . '/mood_form.php';
?>
<?php if ($vibe !== ''): ?>
    <section class="bg-white rounded-3 p-3 p-md-4" aria-labelledby="mood-results-title">
        <h2 id="mood-results-title" class="h5 mb-3"><?= $studySearch ? 'Kết quả tìm sách học tập' : 'Truyện hợp gu đang còn hàng' ?></h2>
        <?php if ($ranking === null): ?>
            <p role="status">SmartBook chưa xử lý được mô tả lúc này. Bạn có thể thử lại hoặc tìm theo tên sách.</p>
        <?php else: ?>
            <?php if ($ranking['requested']): ?>
                <p class="text-secondary">Chủ đề bạn tìm là <?= $escape(mb_strtolower(implode(', ', $ranking['requested']))) ?>.</p>
            <?php endif; ?>
            <?php if ($ranking['excluded']): ?>
                <p class="text-secondary">Đã lọc các truyện có dấu hiệu <?= $escape(mb_strtolower(implode(', ', $ranking['excluded']))) ?> trong dữ liệu kho.</p>
            <?php endif; ?>
            <?php if ($reference !== null && (int) $reference['stock'] === 0): ?>
                <p><strong><?= $escape($reference['title']) ?></strong> đang hết hàng. SmartBook dùng nội dung của cuốn này để tìm truyện còn hàng có điểm chung.</p>
            <?php endif; ?>
            <?php if (!$matches): ?>
                <?php if ($studySearch): ?>
                    <p>SmartBook chưa tìm thấy sách còn hàng chuyên về phương pháp học tập. Bạn có thể dùng ô tìm kiếm đầu trang để tìm sách theo môn học hoặc tên sách.</p>
                <?php else: ?>
                    <p>Chưa tìm thấy truyện còn hàng đủ gần với mô tả. Bạn có thể thử nêu một thể loại, cảm xúc hoặc tên truyện từng thích.</p>
                <?php endif; ?>
            <?php elseif ($ranking['study_alternatives'] ?? false): ?>
                <p>Kho chưa có sách chuyên về phương pháp học tập. Bạn có thể tham khảo các giáo trình và sách nhập môn đang còn hàng dưới đây.</p>
            <?php elseif ($ranking['partial'] ?? false): ?>
                <p>Kho hiện có các truyện khớp một phần mô tả. Điểm tương đồng được ghi dưới từng truyện.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($matches): ?>
            <ul class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-5 g-3 list-unstyled mb-0">
                <?php foreach ($matches as $match): ?>
                    <?php
                    $book = $books[$match['product_id']] ?? null;
                    if ($book === null || (int) $book['stock'] <= 0) continue;
                    $reasons = $match['reasons'] ?: $match['shared_context'];
                    $image = trim((string) $book['image_url']);
                    if ($image !== '' && !preg_match('~^https?://~i', $image)) {
                        $image = 'assets/images/' . rawurlencode(basename($image));
                    }
                    ?>
                    <li class="col">
                        <article class="card h-100 overflow-hidden">
                            <a href="detail.php?id=<?= (int) $book['product_id'] ?>" class="d-block" aria-label="Xem <?= $escape($book['title']) ?>">
                                <?php if ($image !== ''): ?>
                                    <img src="<?= $escape($image) ?>" class="card-img-top" style="aspect-ratio:3/4;object-fit:cover" alt="Bìa <?= $escape($book['title']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="ratio" style="--bs-aspect-ratio:133.33%"><div class="d-grid align-items-center text-center bg-light"><i class="fa-solid fa-book-open fa-3x text-secondary" aria-hidden="true"></i></div></div>
                                <?php endif; ?>
                            </a>
                            <div class="card-body d-flex flex-column">
                                <a href="detail.php?id=<?= (int) $book['product_id'] ?>" class="fw-semibold text-decoration-none"><?= $escape($book['title']) ?></a>
                                <small class="text-secondary mb-2"><?= $escape($book['author']) ?></small>
                                <p class="small mb-2"><?= $escape($reasons ? implode(' · ', $reasons) : 'Nội dung và từ khóa tương đồng') ?></p>
                                <small class="mt-auto"><?= number_format((int) $book['price'], 0, ',', '.') ?> đ · Còn hàng</small>
                            </div>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
