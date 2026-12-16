<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/db.php';

require_once dirname(__DIR__, 2) . '/includes/catalog_search.php';

$queryValue = static fn (string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$search = mb_substr($queryValue('q'), 0, 160);
$series = catalogSeriesProfile($search);
$categorySlug = $queryValue('category');
$priceMin = filter_var($queryValue('price_min'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$priceMax = filter_var($queryValue('price_max'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$invalidPriceRange = $priceMin !== false && $priceMax !== false && $priceMin > $priceMax;
$sortOptions = [
    'newest' => 'p.created_at DESC, p.product_id DESC',
    'price_asc' => 'p.price ASC, p.product_id DESC',
    'price_desc' => 'p.price DESC, p.product_id DESC',
];
$sort = $queryValue('sort');
if (!isset($sortOptions[$sort])) {
    $sort = 'newest';
}

$conditions = ["p.status = 'active'"];
$parameters = [];
if ($search !== '') {
    $clauses = [];
    foreach (['p.title', 'p.author', 'p.tags', 'p.description', 'c.name'] as $index => $column) {
        $param = ':keyword' . $index;
        $clauses[] = catalogSearchField($column) . " LIKE $param ESCAPE '~'";
        $parameters[$param] = catalogSearchPattern($search);
    }
    foreach ($series['titles'] ?? [] as $index => $alias) {
        $param = ':series_title' . $index;
        $clauses[] = catalogSearchField('p.title') . " LIKE $param ESCAPE '~'";
        $parameters[$param] = catalogSearchPattern($alias);
    }
    $tagAliases = [
        'hanh dong' => 'action', 'gia tuong' => 'fantasy', 'phieu luu' => 'adventure',
        'trinh tham' => 'mystery', 'kinh di' => 'horror', 'lang man' => 'romance',
    ];
    $tagAlias = $tagAliases[catalogSearchKey($search)] ?? null;
    if ($tagAlias !== null) {
        $clauses[] = catalogSearchField('p.tags') . " LIKE :tag_alias ESCAPE '~'";
        $parameters[':tag_alias'] = catalogSearchPattern($tagAlias);
    }
    $conditions[] = '(' . implode(' OR ', $clauses) . ')';
}
if ($categorySlug !== '') {
    $conditions[] = 'c.slug = :category';
    $parameters[':category'] = $categorySlug;
}
if ($priceMin !== false) {
    $conditions[] = 'p.price >= :price_min';
    $parameters[':price_min'] = $priceMin;
}
if ($priceMax !== false) {
    $conditions[] = 'p.price <= :price_max';
    $parameters[':price_max'] = $priceMax;
}

$categoryName = '';
if ($categorySlug !== '') {
    $categoryStatement = $pdo->prepare('SELECT name FROM categories WHERE slug = :slug');
    $categoryStatement->execute([':slug' => $categorySlug]);
    $categoryName = (string) $categoryStatement->fetchColumn();
    $categoryStatement->closeCursor();
}

$products = [];
$totalProducts = 0;
$availableProducts = 0;
$pageSize = 24;
$currentPage = 1;
$pageCount = 1;
if (!$invalidPriceRange) {
    $from = ' FROM products p INNER JOIN categories c ON c.category_id = p.category_id WHERE ' . implode(' AND ', $conditions);
    $countStatement = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE p.stock > 0) AS available' . $from);
    $countStatement->execute($parameters);
    $counts = $countStatement->fetch();
    $totalProducts = (int) $counts['total'];
    $availableProducts = (int) $counts['available'];
    $countStatement->closeCursor();

    $pageCount = max(1, (int) ceil($totalProducts / $pageSize));
    $requestedPage = filter_var($queryValue('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $currentPage = min($requestedPage, $pageCount);
    if ($totalProducts > 0) {
        $sql = 'SELECT p.product_id, p.title, p.author, p.price, p.stock, p.image_url, c.name AS category_name'
            . $from . ' ORDER BY ' . $sortOptions[$sort] . ' OFFSET :row_offset ROWS FETCH NEXT :page_size ROWS ONLY';
        $statement = $pdo->prepare($sql);
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':row_offset', ($currentPage - 1) * $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
        $statement->execute();
        $products = $statement->fetchAll();
        $statement->closeCursor();
    }
}
$hasFilters = $categorySlug !== '' || $priceMin !== false || $priceMax !== false || $sort !== 'newest';
$searchSuggestions = !$invalidPriceRange && $totalProducts === 0 && $search !== '' ? catalogSearchSuggestions($pdo, $search) : [];
$replacementProducts = [];
$replacementLabel = '';
if (!$invalidPriceRange && $search !== '' && $availableProducts === 0) {
    $candidateIds = [];
    if ($series !== null && ($categorySlug === '' || $categorySlug === $series['category'])) {
        $seriesCategory = $pdo->prepare('SELECT category_id FROM categories WHERE slug = :slug');
        $seriesCategory->execute([':slug' => $series['category']]);
        $candidateIds = array_map('intval', $seriesCategory->fetchAll(PDO::FETCH_COLUMN));
        $replacementLabel = $series['label'];
    } elseif ($series === null && $categorySlug !== '') {
        $categoryLookup = $pdo->prepare('SELECT category_id FROM categories WHERE slug = :slug');
        $categoryLookup->execute([':slug' => $categorySlug]);
        $candidateIds = array_map('intval', array_column($categoryLookup->fetchAll(PDO::FETCH_ASSOC), 'category_id'));
    }
    if (!$candidateIds && $series === null && $categorySlug === '') {
        $term = catalogSearchPattern($search);
        $categoryLookup = $pdo->prepare("SELECT DISTINCT c.category_id FROM categories c LEFT JOIN products p ON p.category_id=c.category_id AND p.status='active' WHERE " . catalogSearchField('c.name') . " LIKE :category_term ESCAPE '~' OR " . catalogSearchField('p.tags') . " LIKE :tag_term ESCAPE '~' OR " . catalogSearchField('p.title') . " LIKE :title_term ESCAPE '~' ORDER BY c.category_id OFFSET 0 ROWS FETCH NEXT 3 ROWS ONLY");
        $categoryLookup->execute([':category_term' => $term, ':tag_term' => $term, ':title_term' => $term]);
        $candidateIds = array_map('intval', array_column($categoryLookup->fetchAll(PDO::FETCH_ASSOC), 'category_id'));
    }
    if ($candidateIds) {
        $slots = implode(',', array_fill(0, count($candidateIds), '?'));
        $alternativeSql = "SELECT p.product_id,p.title,p.author,p.price,p.stock,p.image_url,p.tags,c.name AS category_name FROM products p INNER JOIN categories c ON c.category_id=p.category_id WHERE p.status='active' AND p.stock>0 AND p.category_id IN ($slots)";
        foreach (['>=' => $priceMin, '<=' => $priceMax] as $comparison => $bound) {
            if ($bound !== false) {
                $alternativeSql .= " AND p.price $comparison ?";
                $candidateIds[] = $bound;
            }
        }
        $alternativeQuery = $pdo->prepare($alternativeSql . ' ORDER BY p.created_at DESC,p.product_id DESC' . ($series === null ? ' LIMIT 12' : ''));
        $alternativeQuery->execute($candidateIds);
        foreach ($alternativeQuery->fetchAll(PDO::FETCH_ASSOC) as $alternative) {
            if ($series !== null) {
                $keywords = ' ' . catalogSearchKey($alternative['title'] . ' ' . $alternative['tags']) . ' ';
                $matches = static fn (array $terms): int => count(array_filter($terms, static fn (string $term): bool => str_contains($keywords, ' ' . $term . ' ')));
                $score = $matches($series['traits']);
                if ($score === 0) {
                    continue;
                }
                $alternative['_relevance'] = 3 * $score + $matches($series['bonus']);
            }
            $replacementProducts[] = $alternative;
        }
        if ($series !== null) {
            usort($replacementProducts, static fn (array $a, array $b): int => $b['_relevance'] <=> $a['_relevance']);
        }
        $replacementProducts = array_slice($replacementProducts, 0, 6);
    }
}
$pageQuery = [];
if ($search !== '') $pageQuery['q'] = $search;
if ($categorySlug !== '') $pageQuery['category'] = $categorySlug;
if ($priceMin !== false) $pageQuery['price_min'] = $priceMin;
if ($priceMax !== false) $pageQuery['price_max'] = $priceMax;
if ($sort !== 'newest') $pageQuery['sort'] = $sort;
$pageUrl = static fn (int $number): string => 'index.php?' . http_build_query($pageQuery + ['page' => $number]);
$clearFiltersUrl = $search === '' ? 'index.php' : 'index.php?' . http_build_query(['q' => $search]);


$pageTitle = 'Sách và truyện tranh';
require dirname(__DIR__, 2) . '/includes/header.php';

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$imagePath = static function ($image): string {
    $image = trim((string) $image);
    if ($image === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }
    return 'assets/images/' . rawurlencode(basename($image));
};
?>
<section class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Khám phá sách và truyện</h1>
        <p class="text-secondary mb-0">Sách công nghệ, truyện tranh và tiểu thuyết dành cho bạn.</p>
    </div>
    <?php if (!$invalidPriceRange): ?>
        <span class="text-secondary"><?= number_format($totalProducts, 0, ',', '.') ?> sản phẩm</span>
    <?php endif; ?>
</section>

<form class="row g-2 align-items-end mb-4" method="get" action="index.php">
    <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?= $escape($search) ?>"><?php endif; ?>
    <?php if ($categorySlug !== ''): ?><input type="hidden" name="category" value="<?= $escape($categorySlug) ?>"><?php endif; ?>
    <div class="col-6 col-md-2"><label class="form-label small" for="priceMin">Giá từ</label><input class="form-control" id="priceMin" type="number" min="0" name="price_min" value="<?= $priceMin !== false && $priceMin !== null ? (int) $priceMin : '' ?>" placeholder="0"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="priceMax">Đến giá</label><input class="form-control" id="priceMax" type="number" min="0" name="price_max" value="<?= $priceMax !== false && $priceMax !== null ? (int) $priceMax : '' ?>" placeholder="Không giới hạn"></div>
    <div class="col-8 col-md-3"><label class="form-label small" for="productSort">Sắp xếp</label><select class="form-select" id="productSort" name="sort"><option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Mới nhất</option><option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Giá tăng dần</option><option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Giá giảm dần</option></select></div>
    <div class="col-4 col-md-auto"><button class="btn btn-outline-primary text-nowrap" type="submit">Lọc sách</button></div>
</form>

<?php if ($search !== '' || $hasFilters): ?>
    <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2">
        <?php if ($search !== ''): ?><span>Kết quả tìm kiếm cho <strong><?= $escape($search) ?></strong></span><?php endif; ?>
        <?php if ($categorySlug !== ''): ?><span><strong><?= $escape($categoryName ?: 'Không tìm thấy thể loại') ?></strong></span><?php endif; ?>
        <?php if ($hasFilters): ?><a href="<?= $escape($clearFiltersUrl) ?>">Bỏ bộ lọc</a><?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($invalidPriceRange): ?>
    <div class="alert alert-warning" role="alert">Giá từ phải nhỏ hơn hoặc bằng giá đến.</div>
<?php elseif ($products === []): ?>
    <div class="bg-white rounded-3 p-4 text-center">
        <i class="fa-solid fa-book-open fa-2x text-secondary mb-3" aria-hidden="true"></i>
        <p>Chưa tìm thấy sản phẩm phù hợp.</p>
        <?php if ($searchSuggestions !== []): ?>
            <p>Bạn có muốn tìm một trong các tên sau?</p>
            <ul class="list-unstyled">
                <?php foreach ($searchSuggestions as $suggestion): ?>
                    <li><a href="<?= $escape('index.php?' . http_build_query(['q' => $suggestion])) ?>"><?= $escape($suggestion) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-secondary">Bạn có thể thử một phần tên truyện, tên tác giả hoặc tên thể loại.</p>
        <?php endif; ?>
        <a class="btn btn-outline-primary" href="index.php">Xem tất cả sách và truyện</a>
    </div>
<?php else: ?>
    <div class="row row-cols-2 row-cols-md-3 row-cols-lg-6 g-3">
        <?php foreach ($products as $product): ?>
            <?php $src = $imagePath($product['image_url']); ?>
            <div class="col">
                <article class="card h-100 border-0 shadow-sm overflow-hidden">
                    <a class="position-relative d-block bg-white" href="detail.php?id=<?= (int) $product['product_id'] ?>" aria-label="Xem <?= $escape($product['title']) ?>">
                        <?php if ($src !== ''): ?>
                            <img src="<?= $escape($src) ?>" class="card-img-top <?= (int) $product['stock'] < 1 ? 'opacity-50' : '' ?>" alt="Bìa <?= $escape($product['title']) ?>" style="aspect-ratio:3/4;object-fit:cover" loading="lazy">
                        <?php else: ?>
                            <div class="d-flex align-items-center justify-content-center text-secondary <?= (int) $product['stock'] < 1 ? 'opacity-50' : '' ?>" style="aspect-ratio:3/4"><i class="fa-solid fa-book-open fa-3x"></i></div>
                        <?php endif; ?>
                        <?php if ((int) $product['stock'] < 1): ?><span class="badge text-bg-danger position-absolute top-0 start-0 m-2">Hết hàng</span><?php endif; ?>
                    </a>
                    <div class="card-body p-2 d-flex flex-column">
                        <small class="text-secondary text-truncate"><?= $escape($product['category_name']) ?></small>
                        <a class="text-dark text-decoration-none fw-semibold mt-1" href="detail.php?id=<?= (int) $product['product_id'] ?>" style="min-height:2.8em;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden"><?= $escape($product['title']) ?></a>
                        <small class="text-secondary text-truncate mt-1"><?= $escape($product['author']) ?></small>
                        <div class="mt-auto pt-2 fw-bold text-danger"><?= number_format((int) $product['price'], 0, ',', '.') ?> đ</div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($pageCount > 1): ?>
        <nav class="mt-4" aria-label="Phân trang sản phẩm">
            <ul class="pagination pagination-sm flex-wrap justify-content-center gap-1">
                <?php if ($currentPage > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?= $escape($pageUrl($currentPage - 1)) ?>">Trang trước</a></li>
                <?php endif; ?>
                <?php foreach (array_unique(array_merge([1], range(max(1, $currentPage - 1), min($pageCount, $currentPage + 1)), [$pageCount])) as $number): ?>
                    <?php if ($number === $currentPage): ?>
                        <li class="page-item active"><span class="page-link" aria-current="page"><?= $number ?></span></li>
                    <?php else: ?>
                        <li class="page-item"><a class="page-link" aria-label="Trang <?= $number ?>" href="<?= $escape($pageUrl($number)) ?>"><?= $number ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($currentPage < $pageCount): ?>
                    <li class="page-item"><a class="page-link" href="<?= $escape($pageUrl($currentPage + 1)) ?>">Trang sau</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php if ($replacementProducts !== []): ?>
    <section class="bg-white rounded-3 p-4 mt-4" aria-labelledby="related-search-title">
        <h2 id="related-search-title" class="h5">Truyện liên quan đang còn hàng</h2>
        <?php if ($replacementLabel !== ''): ?>
            <p class="text-secondary">Gợi ý <?= $escape($replacementLabel) ?> theo tên truyện bạn tìm.</p>
        <?php endif; ?>
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-6 g-3">
            <?php foreach ($replacementProducts as $alternative): $cover = $imagePath($alternative['image_url']); ?>
                <div class="col">
                    <article class="card h-100 border-0 shadow-sm overflow-hidden">
                        <a href="detail.php?id=<?= (int) $alternative['product_id'] ?>" aria-label="Xem <?= $escape($alternative['title']) ?>">
                            <?php if ($cover !== ''): ?>
                                <img src="<?= $escape($cover) ?>" class="card-img-top" alt="Bìa <?= $escape($alternative['title']) ?>" style="aspect-ratio:3/4;object-fit:cover" loading="lazy">
                            <?php else: ?>
                                <div class="d-flex justify-content-center align-items-center bg-light text-secondary" style="aspect-ratio:3/4"><i class="fa-solid fa-book-open fa-3x" aria-hidden="true"></i></div>
                            <?php endif; ?>
                        </a>
                        <div class="card-body p-2">
                            <small class="text-secondary"><?= $escape($alternative['category_name']) ?></small>
                            <a class="d-block fw-semibold text-dark text-decoration-none" href="detail.php?id=<?= (int) $alternative['product_id'] ?>"><?= $escape($alternative['title']) ?></a>
                            <small><?= number_format((int) $alternative['price'], 0, ',', '.') ?> đ · Còn hàng</small>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
