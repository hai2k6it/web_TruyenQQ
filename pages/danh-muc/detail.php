<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/recommendations.php';

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$productId) {
    http_response_code(404);
    $product = null;
} else {
    $statement = $pdo->prepare("SELECT p.product_id, p.category_id, p.title, p.author, p.description, p.tags, p.price, p.stock, p.image_url, c.name AS category_name, c.slug AS category_slug FROM products p INNER JOIN categories c ON c.category_id = p.category_id WHERE p.product_id = :id AND p.status = 'active'");
    $statement->execute([':id' => $productId]);
    $product = $statement->fetch() ?: null;
    if ($product === null) {
        http_response_code(404);
    }
}

$reviewErrors = [];
$reviewNotice = '';
if ($product !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(400); exit('Yêu cầu không hợp lệ.');
    }
    $reviewUserId = active_session_user_id($pdo);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$reviewUserId) $reviewErrors[] = 'Bạn cần đăng nhập để gửi đánh giá.';
    if ($rating === false) $reviewErrors[] = 'Điểm đánh giá phải từ 1 đến 5 sao.';
    if ($comment === '' || mb_strlen($comment) > 1000) $reviewErrors[] = 'Nhận xét cần có nội dung và tối đa 1000 ký tự.';
    if ($reviewErrors === []) {
        $purchase = $pdo->prepare("SELECT o.order_id FROM orders o INNER JOIN order_items oi ON oi.order_id=o.order_id WHERE o.user_id=:user_id AND oi.product_id=:product_id AND o.status='completed' ORDER BY o.created_at DESC OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY");
        $purchase->execute([':user_id'=>$reviewUserId, ':product_id'=>(int)$product['product_id']]);
        $completedOrderId = (int) $purchase->fetchColumn();
        if (!$completedOrderId) {
            $reviewErrors[] = 'Chỉ khách hàng đã mua và nhận sản phẩm mới được đánh giá.';
        } else {
            try {
                $insertReview = $pdo->prepare("INSERT INTO product_reviews(product_id,user_id,order_id,rating,comment,status) VALUES(:product_id,:user_id,:order_id,:rating,:comment,'pending')");
                $insertReview->execute([':product_id'=>(int)$product['product_id'],':user_id'=>$reviewUserId,':order_id'=>$completedOrderId,':rating'=>$rating,':comment'=>$comment]);
                $reviewNotice = 'Cảm ơn bạn. Đánh giá sẽ hiển thị sau khi được kiểm duyệt.';
            } catch (PDOException $exception) {
                $reviewErrors[] = 'Bạn đã gửi đánh giá cho sản phẩm này trong đơn đó.';
            }
        }
    }
}
$reviewsAvailable = $pdo->query("SELECT to_regclass('public.product_reviews') IS NOT NULL")->fetchColumn();
$reviewStatement = $product !== null && $reviewsAvailable ? $pdo->prepare("SELECT r.rating,r.comment,r.created_at,u.fullname FROM product_reviews r INNER JOIN users u ON u.user_id=r.user_id WHERE r.product_id=:id AND r.status='visible' ORDER BY r.created_at DESC") : null;
if ($reviewStatement) $reviewStatement->execute([':id'=>(int)$product['product_id']]);
$reviews = $reviewStatement ? $reviewStatement->fetchAll() : [];

$pageTitle = $product ? (string) $product['title'] : 'Không tìm thấy sản phẩm';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

if ($product === null): ?>
    <div class="bg-white rounded-3 p-5 text-center">
        <h1 class="h3">Không tìm thấy sản phẩm</h1>
        <p class="text-secondary">Sản phẩm không tồn tại hoặc hiện không được hiển thị.</p>
        <a class="btn btn-primary" href="index.php">Quay lại cửa hàng</a>
    </div>
<?php else:
    $image = trim((string) $product['image_url']);
    $imageSrc = $image === '' ? '' : (preg_match('~^https?://~i', $image) ? $image : 'assets/images/' . rawurlencode(basename($image)));
    $outOfStock = (int) $product['stock'] < 1;
    $relatedProducts = $outOfStock ? recommendAvailableProducts($pdo, (int) $product['product_id']) : [];
    $rankedByContent = $relatedProducts !== [];

    if ($relatedProducts === []) {
        $relatedStatement = $pdo->prepare("SELECT product_id, title, author, price, stock, image_url FROM products WHERE category_id = :category AND product_id <> :id AND status = 'active' AND stock > 0 ORDER BY created_at DESC, product_id DESC OFFSET 0 ROWS FETCH NEXT 6 ROWS ONLY");
        $relatedStatement->execute([':category' => $product['category_id'], ':id' => $product['product_id']]);
        $relatedProducts = $relatedStatement->fetchAll();
    }
?>
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb"><li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li><li class="breadcrumb-item"><a href="index.php?category=<?= rawurlencode((string) $product['category_slug']) ?>"><?= $escape($product['category_name']) ?></a></li><li class="breadcrumb-item active" aria-current="page"><?= $escape($product['title']) ?></li></ol>
    </nav>
    <section class="row g-4 bg-white rounded-3 p-3 p-md-4 shadow-sm">
        <div class="col-12 col-md-4 col-lg-3">
            <div class="position-relative">
                <?php if ($imageSrc !== ''): ?>
                    <img class="img-fluid rounded <?= (int) $product['stock'] < 1 ? 'opacity-50' : '' ?>" src="<?= $escape($imageSrc) ?>" alt="Bìa <?= $escape($product['title']) ?>" style="width:100%;aspect-ratio:3/4;object-fit:cover">
                <?php else: ?>
                    <div class="d-flex justify-content-center align-items-center bg-light text-secondary rounded" style="aspect-ratio:3/4"><i class="fa-solid fa-book-open fa-4x"></i></div>
                <?php endif; ?>
                <?php if ((int) $product['stock'] < 1): ?><span class="badge text-bg-danger position-absolute top-0 start-0 m-2">Hết hàng</span><?php endif; ?>
            </div>
        </div>
        <div class="col-12 col-md-8 col-lg-9">
            <span class="badge text-bg-light border mb-2"><?= $escape($product['category_name']) ?></span>
            <h1 class="h2"><?= $escape($product['title']) ?></h1>
            <p class="text-secondary mb-2">Tác giả: <?= $escape($product['author']) ?></p>
            <p class="fs-3 fw-bold text-danger mb-2"><?= number_format((int) $product['price'], 0, ',', '.') ?> đ</p>
            <p class="mb-3">Tình trạng: <?php if ((int) $product['stock'] > 0): ?><span class="text-success">Còn hàng (<?= (int) $product['stock'] ?>)</span><?php else: ?><span class="text-danger">Đã hết hàng</span><?php endif; ?></p>
            <?php if ((int) $product['stock'] > 0): ?>
                <form method="post" action="cart.php" class="d-inline-flex align-items-center gap-2 flex-wrap">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">
                    <label class="visually-hidden" for="purchaseQuantity">Số lượng</label>
                    <input class="form-control" id="purchaseQuantity" type="number" name="quantity" min="1" max="<?= (int) $product['stock'] ?>" value="1" style="width:90px">
                    <button class="btn btn-primary" type="submit" name="action" value="add"><i class="fa-solid fa-cart-plus me-2"></i>Thêm vào giỏ hàng</button>
                    <button class="btn btn-outline-primary" type="submit" name="action" value="buy_now">Mua ngay</button>
                </form>
            <?php else: ?>
                <button class="btn btn-secondary" type="button" disabled>Đã hết hàng</button>
            <?php endif; ?>
            <hr>
            <h2 class="h5">Mô tả</h2>
            <p class="text-break" style="white-space:pre-line"><?= $escape($product['description'] ?: 'Thông tin mô tả đang được cập nhật.') ?></p>
            <?php if (trim((string) $product['tags']) !== ''): ?><p class="small text-secondary mb-0">Từ khóa: <?= $escape($product['tags']) ?></p><?php endif; ?>
        </div>
    </section>

    <section class="mt-5">
        <h2 class="h4 mb-3">Đánh giá từ khách hàng</h2>
        <?php if ($reviewNotice !== ''): ?><div class="alert alert-success"><?= $escape($reviewNotice) ?></div><?php endif; ?>
        <?php foreach ($reviewErrors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
        <?php if (!$reviewsAvailable): ?><p class="text-secondary">Chức năng đánh giá chưa được thiết lập. Quản trị viên cần chạy migration storefront.</p><?php elseif ($reviews === []): ?><p class="text-secondary">Chưa có đánh giá được duyệt.</p><?php else: foreach ($reviews as $review): ?><article class="bg-white rounded-3 p-3 shadow-sm mb-2"><div class="d-flex justify-content-between gap-2"><strong><?= $escape($review['fullname']) ?></strong><span class="text-warning" aria-label="<?= (int)$review['rating'] ?> trên 5 sao"><?= str_repeat('★',(int)$review['rating']) ?><?= str_repeat('☆',5-(int)$review['rating']) ?></span></div><p class="mb-1 mt-2" style="white-space:pre-line"><?= $escape($review['comment']) ?></p><small class="text-secondary"><?= $escape($review['created_at']) ?> · Đã mua hàng</small></article><?php endforeach; endif; ?>
        <?php if (active_session_user_id($pdo)): ?><form class="bg-white rounded-3 p-3 shadow-sm mt-3" method="post"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="review"><label class="form-label" for="rating">Đánh giá</label><select class="form-select mb-2" id="rating" name="rating" required><option value="">Chọn số sao</option><?php for($star=5;$star>=1;$star--):?><option value="<?= $star ?>" <?= (string)($_POST['rating']??'')===(string)$star?'selected':''?>><?= $star ?> sao</option><?php endfor;?></select><label class="form-label" for="reviewComment">Nhận xét</label><textarea class="form-control mb-3" id="reviewComment" name="comment" maxlength="1000" rows="3" required><?= $escape($_POST['comment']??'') ?></textarea><button class="btn btn-primary" type="submit">Gửi đánh giá</button></form><?php else: ?><p><a href="login.php">Đăng nhập</a> để gửi đánh giá sau khi mua hàng.</p><?php endif; ?>
    </section>

    <?php if ($rankedByContent): ?>
        <section class="mt-5">
            <h2 class="h4 mb-3"><i class="fa-solid fa-robot me-2 text-primary" aria-hidden="true"></i>Gợi ý sản phẩm thay thế</h2>
            <p class="text-secondary">Sản phẩm còn hàng được xếp theo mức độ tương đồng về nội dung, thể loại và giá.</p>
        </section>
    <?php elseif ($relatedProducts !== []): ?>
        <section class="mt-5">
            <h2 class="h4 mb-3">Sản phẩm cùng danh mục</h2>
            <?php if ($outOfStock): ?><p class="text-secondary">Bạn có thể xem các sản phẩm còn hàng trong danh mục này.</p><?php endif; ?>
        </section>
    <?php elseif ($outOfStock): ?>
        <p class="mt-4">Chưa có sản phẩm thay thế còn hàng. <a href="index.php">Xem danh mục sách và truyện</a>.</p>
    <?php endif; ?>
    <?php if ($relatedProducts !== []): ?>
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-6 g-3">
            <?php foreach ($relatedProducts as $related): ?>
                <?php $relatedImage = trim((string) $related['image_url']); $relatedSrc = $relatedImage === '' ? '' : (preg_match('~^https?://~i', $relatedImage) ? $relatedImage : 'assets/images/' . rawurlencode(basename($relatedImage))); ?>
                <div class="col"><article class="card h-100 border-0 shadow-sm overflow-hidden">
                    <a href="detail.php?id=<?= (int) $related['product_id'] ?>" class="text-decoration-none">
                        <?php if ($relatedSrc !== ''): ?><img src="<?= $escape($relatedSrc) ?>" class="card-img-top" alt="Bìa <?= $escape($related['title']) ?>" style="aspect-ratio:3/4;object-fit:cover" loading="lazy"><?php else: ?><div class="d-flex align-items-center justify-content-center bg-light text-secondary" style="aspect-ratio:3/4"><i class="fa-solid fa-book-open fa-3x"></i></div><?php endif; ?>
                        <div class="card-body p-2"><div class="small fw-semibold text-dark" style="min-height:2.8em"><?= $escape($related['title']) ?></div><div class="fw-bold text-danger mt-2"><?= number_format((int) $related['price'], 0, ',', '.') ?> đ</div></div>
                    </a>
                </article></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
