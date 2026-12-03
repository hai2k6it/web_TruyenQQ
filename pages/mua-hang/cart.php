<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_once dirname(__DIR__, 2) . '/includes/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$redirect = static function (string $location): never {
    header('Location: ' . $location);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals((string) $_SESSION['csrf_token'], $token)) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);

    if (in_array($action, ['add', 'buy_now'], true) && $productId && $quantity) {
        $statement = $pdo->prepare("SELECT stock FROM products WHERE product_id = :id AND status = 'active'");
        $statement->execute([':id' => $productId]);
        $stock = $statement->fetchColumn();
        if ($stock !== false && (int) $stock > 0) {
            $newQuantity = (int) ($_SESSION['cart'][$productId] ?? 0) + $quantity;
            if ($newQuantity <= (int) $stock) {
                $_SESSION['cart'][$productId] = $newQuantity;
                $_SESSION['cart_notice'] = 'Đã thêm sản phẩm vào giỏ hàng.';
            } else {
                $_SESSION['cart_notice'] = 'Số lượng yêu cầu vượt quá tồn kho hiện tại.';
            }
        } else {
            $_SESSION['cart_notice'] = 'Sản phẩm hiện đã hết hàng.';
        }
        $redirect($action === 'buy_now' ? 'checkout.php' : 'cart.php');
    }

    if ($action === 'update' && $productId && $quantity) {
        $statement = $pdo->prepare("SELECT stock FROM products WHERE product_id = :id AND status = 'active'");
        $statement->execute([':id' => $productId]);
        $stock = $statement->fetchColumn();
        if ($stock !== false && (int) $stock >= $quantity) {
            $_SESSION['cart'][$productId] = $quantity;
        } else {
            $_SESSION['cart_notice'] = 'Số lượng vượt tồn kho hoặc sản phẩm không còn khả dụng.';
        }
        $redirect('cart.php');
    }

    if ($action === 'remove' && $productId) {
        unset($_SESSION['cart'][$productId]);
        $redirect('cart.php');
    }
}

$cartItems = [];
$cartTotal = 0;
if ($_SESSION['cart'] !== []) {
    $cartIds = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), static fn ($id) => $id > 0));
    if ($cartIds !== []) {
        $placeholders = implode(',', array_fill(0, count($cartIds), '?'));
        $statement = $pdo->prepare("SELECT product_id, title, author, price, stock, image_url, status FROM products WHERE product_id IN ($placeholders)");
        $statement->execute($cartIds);
        $products = $statement->fetchAll();
        $productsById = [];
        foreach ($products as $product) {
            $productsById[(int) $product['product_id']] = $product;
        }
        foreach ($_SESSION['cart'] as $id => $quantity) {
            $id = (int) $id;
            if (isset($productsById[$id])) {
                $item = $productsById[$id];
                $item['quantity'] = (int) $quantity;
                $item['line_total'] = (int) $item['price'] * $item['quantity'];
                $cartItems[] = $item;
                $cartTotal += $item['line_total'];
            } else {
                unset($_SESSION['cart'][$id]);
            }
        }
    }
}

$pageTitle = 'Giỏ hàng';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$notice = (string) ($_SESSION['cart_notice'] ?? '');
unset($_SESSION['cart_notice']);
?>
<h1 class="h3 mb-4">Giỏ hàng</h1>
<?php if ($notice !== ''): ?><div class="alert alert-info"><?= $escape($notice) ?></div><?php endif; ?>
<?php if ($cartItems === []): ?>
    <div class="bg-white rounded-3 p-5 text-center cart-empty-frame">
        <i class="fa-solid fa-cart-shopping fa-2x text-secondary mb-3"></i>
        <p>Giỏ hàng của bạn đang trống.</p>
        <a class="btn btn-primary" href="index.php">Tiếp tục mua sắm</a>
    </div>
<?php else: ?>
    <div class="table-responsive bg-white rounded-3 shadow-sm">
        <table class="table align-middle mb-0">
            <thead><tr><th>Sản phẩm</th><th>Đơn giá</th><th style="width:180px">Số lượng</th><th>Tạm tính</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($cartItems as $item): ?>
                <?php $image = trim((string) $item['image_url']); $imageSrc = $image === '' ? '' : (preg_match('~^https?://~i', $image) ? $image : 'assets/images/' . rawurlencode(basename($image))); ?>
                <tr>
                    <td><div class="d-flex align-items-center gap-3">
                        <?php if ($imageSrc !== ''): ?><img src="<?= $escape($imageSrc) ?>" alt="" width="56" height="72" class="rounded" style="object-fit:cover"><?php else: ?><div class="bg-light rounded d-flex align-items-center justify-content-center" style="width:56px;height:72px"><i class="fa-solid fa-book text-secondary"></i></div><?php endif; ?>
                        <div><a class="text-dark fw-semibold text-decoration-none" href="detail.php?id=<?= (int) $item['product_id'] ?>"><?= $escape($item['title']) ?></a><div class="small text-secondary"><?= $escape($item['author']) ?></div><?php if ($item['status'] !== 'active' || (int) $item['stock'] < 1): ?><div class="small text-danger">Hiện không còn hàng</div><?php endif; ?></div>
                    </div></td>
                    <td><?= number_format((int) $item['price'], 0, ',', '.') ?> đ</td>
                    <td><form method="post" class="d-flex gap-1">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                        <input class="form-control form-control-sm" type="number" name="quantity" min="1" max="<?= max(1, (int) $item['stock']) ?>" value="<?= (int) $item['quantity'] ?>" aria-label="Số lượng">
                        <button class="btn btn-outline-secondary btn-sm" type="submit" aria-label="Cập nhật"><i class="fa-solid fa-rotate"></i></button>
                    </form></td>
                    <td class="fw-semibold"><?= number_format((int) $item['line_total'], 0, ',', '.') ?> đ</td>
                    <td><form method="post"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>"><button class="btn btn-link text-danger" type="submit" aria-label="Xóa"><i class="fa-solid fa-trash"></i></button></form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mt-4">
        <a href="index.php" class="btn btn-outline-secondary">Tiếp tục mua sắm</a>
        <div class="text-md-end"><div class="fs-5 mb-2">Tổng cộng: <strong class="text-danger"><?= number_format($cartTotal, 0, ',', '.') ?> đ</strong></div><a class="btn btn-primary" href="checkout.php">Tiến hành thanh toán</a></div>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
