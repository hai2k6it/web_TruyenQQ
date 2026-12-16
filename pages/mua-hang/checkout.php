<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/sepay.php';
require_once dirname(__DIR__, 2) . '/includes/payos.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$cart = $_SESSION['cart'] ?? [];
$userId = active_session_user_id($pdo);
$errors = [];
$success = (string) ($_SESSION['checkout_success'] ?? '');
unset($_SESSION['checkout_success']);
$recipientName = '';
$recipientPhone = '';
$shippingAddress = '';
$paymentMethod = (string) ($_POST['payment_method'] ?? 'cod');
$payosAvailable = getenv('SMARTBOOK_PAYOS_ENABLED') === '1'
    && payos_credentials() !== null
    && str_starts_with((string) getenv('SMARTBOOK_PUBLIC_URL'), 'https://')
    && payos_schema_ready($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
    }
    if (!$userId) {
        $errors[] = 'Bạn cần đăng nhập trước khi đặt hàng.';
    } elseif (!is_array($cart) || $cart === []) {
        $errors[] = 'Giỏ hàng đang trống.';
    } else {
        $recipientName = trim((string) ($_POST['recipient_name'] ?? ''));
        $recipientPhone = trim((string) ($_POST['recipient_phone'] ?? ''));
        $shippingAddress = trim((string) ($_POST['shipping_address'] ?? ''));
        $paymentMethod = (string) ($_POST['payment_method'] ?? '');
        if ($recipientName === '' || mb_strlen($recipientName) > 120) $errors[] = 'Họ tên người nhận là bắt buộc (tối đa 120 ký tự).';
        if (!preg_match('/^[0-9+(). -]{7,30}$/', $recipientPhone)) $errors[] = 'Số điện thoại người nhận không hợp lệ.';
        if ($shippingAddress === '' || mb_strlen($shippingAddress) > 500) $errors[] = 'Địa chỉ giao hàng là bắt buộc (tối đa 500 ký tự).';
        if (!in_array($paymentMethod, ['cod', 'bank_transfer', 'payos'], true)) $errors[] = 'Phương thức thanh toán không hợp lệ.';
        if ($paymentMethod === 'payos' && !$payosAvailable) $errors[] = 'Thanh toán PayOS hiện chưa khả dụng.';
        if ($errors !== []) {
            // Keep validated form data visible and let the customer correct it.
        } else {
        try {
            $pdo->beginTransaction();
            $items = [];
            $total = 0;
            foreach ($cart as $productId => $quantity) {
                $productId = filter_var($productId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $quantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
                if (!$productId || !$quantity) {
                    throw new RuntimeException('Giỏ hàng có sản phẩm hoặc số lượng không hợp lệ.');
                }
                $statement = $pdo->prepare("SELECT product_id, title, price, stock FROM products WHERE product_id = :id AND status = 'active' FOR UPDATE");
                $statement->execute([':id' => $productId]);
                $product = $statement->fetch();
                if (!$product || (int) $product['stock'] < $quantity) {
                    throw new RuntimeException('Tồn kho của một sản phẩm vừa thay đổi. Hãy kiểm tra lại giỏ hàng.');
                }
                $items[] = ['product_id' => (int) $product['product_id'], 'quantity' => $quantity, 'price' => (int) $product['price']];
                $total += (int) $product['price'] * $quantity;
            }

            $sepayAccount = $paymentMethod === 'bank_transfer' && $total > 0 ? sepay_checkout_account() : null;
            $orderStatement = $pdo->prepare('INSERT INTO orders (user_id, total_amount, status, recipient_name, recipient_phone, shipping_address, payment_method, sepay_virtual_account) VALUES (:user_id, :total_amount, :status, :recipient_name, :recipient_phone, :shipping_address, :payment_method, :sepay_account) RETURNING order_id');
            $orderStatement->execute([':user_id' => $userId, ':total_amount' => $total, ':status' => 'pending', ':recipient_name' => $recipientName, ':recipient_phone' => $recipientPhone, ':shipping_address' => $shippingAddress, ':payment_method' => $paymentMethod, ':sepay_account' => $sepayAccount]);
            $orderId = (int) $orderStatement->fetchColumn();
            if ($orderId < 1) {
                throw new RuntimeException('Không tạo được đơn hàng.');
            }

            $itemStatement = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (:order_id, :product_id, :quantity, :price)');
            $stockStatement = $pdo->prepare('UPDATE products SET stock = stock - :quantity WHERE product_id = :product_id AND stock >= :required_quantity');
            foreach ($items as $item) {
                $itemStatement->execute([':order_id' => $orderId, ':product_id' => $item['product_id'], ':quantity' => $item['quantity'], ':price' => $item['price']]);
                $stockStatement->execute([':quantity' => $item['quantity'], ':product_id' => $item['product_id'], ':required_quantity' => $item['quantity']]);
                if ($stockStatement->rowCount() !== 1) {
                    throw new RuntimeException('Tồn kho đã thay đổi. Đơn hàng chưa được ghi nhận.');
                }
            }

            $payosData = null;
            if ($paymentMethod === 'payos') {
                $payosData = payos_create_payment_link($orderId, $total, $recipientName, $recipientPhone, $items);
                $payosUpdate = $pdo->prepare('UPDATE orders SET payos_payment_link_id=:link_id, payos_checkout_url=:checkout_url, payos_qr_code=:qr_code WHERE order_id=:order_id');
                $payosUpdate->execute([
                    ':link_id' => (string) $payosData['paymentLinkId'],
                    ':checkout_url' => (string) $payosData['checkoutUrl'],
                    ':qr_code' => (string) ($payosData['qrCode'] ?? ''),
                    ':order_id' => $orderId,
                ]);
            }

            $pdo->commit();
            $_SESSION['cart'] = [];
            if ($paymentMethod === 'payos' && is_array($payosData)) {
                header('Location: ' . $payosData['checkoutUrl'], true, 303);
                exit;
            }
            $_SESSION['checkout_success'] = 'Đặt hàng thành công. Mã đơn hàng: ' . $orderId;
            $_SESSION['checkout_order'] = ['id' => $orderId, 'total' => $total, 'payment' => $paymentMethod, 'sepay_account' => $sepayAccount];
            header('Location: checkout.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Không thể hoàn tất đơn hàng lúc này. Vui lòng thử lại.';
        }
        }
    }
}

$savedRecipient = ['fullname' => (string) ($_SESSION['user']['fullname'] ?? ''), 'phone' => '', 'shipping_address' => ''];
if ($userId) {
    $savedStatement = $pdo->prepare('SELECT fullname,phone,shipping_address FROM users WHERE user_id=:id');
    $savedStatement->execute([':id'=>$userId]);
    $savedRecipient = $savedStatement->fetch() ?: $savedRecipient;
}
$recipientName = $recipientName !== '' ? $recipientName : (string) $savedRecipient['fullname'];
$recipientPhone = $recipientPhone !== '' ? $recipientPhone : (string) ($savedRecipient['phone'] ?? '');
$shippingAddress = $shippingAddress !== '' ? $shippingAddress : (string) ($savedRecipient['shipping_address'] ?? '');

$pageTitle = 'Thanh toán';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<h1 class="h3 mb-4">Xác nhận đơn hàng</h1>
<?php if ($success !== ''): ?>
    <div class="alert alert-success">
        <?= $escape($success) ?>
        <?php $placedOrder = $_SESSION['checkout_order'] ?? null; ?>
        <?php if (is_array($placedOrder) && ($placedOrder['payment'] ?? '') === 'bank_transfer'): ?>
            <p class="mb-2 mt-2">Phương thức: Chuyển khoản ngân hàng.</p>
            <?php if (!empty($placedOrder['sepay_account'])): ?>
                <?php
                $sepayAccount = (string) $placedOrder['sepay_account'];
                $orderId = (int) $placedOrder['id'];
                $amount = (int) $placedOrder['total'];
                require dirname(__DIR__, 2) . '/includes/sepay_payment_details.php';
                ?>
            <?php else: ?>
                <?php
                $bankId = trim((string) getenv('SMARTBOOK_BANK_ID'));
                $bankAccount = trim((string) getenv('SMARTBOOK_BANK_ACCOUNT'));
                $bankName = trim((string) getenv('SMARTBOOK_BANK_NAME'));
                $qrUrl = '';
                ?>
                <?php if ($bankId !== '' && $bankAccount !== ''): ?>
                    <?php
                    $orderId = (int) $placedOrder['id'];
                    $amount = (int) $placedOrder['total'];
                    $transferNote = 'SmartBook ' . $orderId;
                    if ($qrUrl === '') {
                        $qrParams = http_build_query([
                            'amount' => $amount,
                            'addInfo' => $transferNote,
                            'accountName' => $bankName,
                        ], '', '&', PHP_QUERY_RFC3986);
                        $qrUrl = 'https://img.vietqr.io/image/' . rawurlencode($bankId) . '-'
                            . rawurlencode($bankAccount) . '-compact2.svg?' . $qrParams;
                    }
                    ?>
                    <img class="img-fluid rounded bg-white" src="<?= $escape($qrUrl) ?>" width="240" alt="Mã QR chuyển khoản đơn <?= $orderId ?>">
                    <p class="small mt-2 mb-1">Quét mã QR bằng ứng dụng ngân hàng. Kiểm tra số tiền và nội dung chuyển khoản theo thông tin bên dưới.</p>
                    <dl class="small mb-2">
                        <dt>Ngân hàng</dt><dd><?= $escape($bankId) ?></dd>
                        <dt>Số tài khoản</dt><dd><?= $escape($bankAccount) ?></dd>
                        <?php if ($bankName !== ''): ?><dt>Chủ tài khoản</dt><dd><?= $escape($bankName) ?></dd><?php endif; ?>
                        <dt>Số tiền</dt><dd><?= number_format($amount, 0, ',', '.') ?> đ</dd>
                        <dt>Nội dung chuyển khoản</dt><dd><?= $escape($transferNote) ?></dd>
                    </dl>
                    <p class="small mb-0">Đơn sẽ được cửa hàng xác nhận sau khi kiểm tra giao dịch.</p>
                <?php else: ?>
                    <p class="mb-0">Chủ cửa hàng chưa cấu hình thông tin nhận chuyển khoản. Vui lòng liên hệ cửa hàng trước khi chuyển tiền.</p>
                <?php endif; ?>
            <?php endif; ?>
            <a class="small" href="my_orders.php#order-<?= (int) $placedOrder['id'] ?>">Báo đã chuyển khoản hoặc xem trạng thái thanh toán</a>
        <?php endif; ?>
        <div class="mt-3"><a class="btn btn-success btn-sm" href="index.php">Tiếp tục mua sắm</a></div>
    </div>
    <?php unset($_SESSION['checkout_order']); ?>
<?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<?php if (!$userId && $success === ''): ?>
    <div class="alert alert-warning">Bạn cần đăng nhập để đặt hàng.</div>
    <a class="btn btn-primary" href="login.php?next=checkout">Đăng nhập</a> <a class="btn btn-outline-primary" href="cart.php">Quay lại giỏ hàng</a>
<?php elseif ($userId && $cart !== [] && $success === ''): ?>
    <?php
    $ids = array_values(array_filter(array_map('intval', array_keys($cart)), static fn ($id) => $id > 0));
    $summary = [];
    $total = 0;
    if ($ids !== []) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $summaryStatement = $pdo->prepare("SELECT product_id, title, price, stock, status FROM products WHERE product_id IN ($placeholders)");
        $summaryStatement->execute($ids);
        foreach ($summaryStatement->fetchAll() as $item) {
            $quantity = (int) ($cart[(int) $item['product_id']] ?? 0);
            $item['quantity'] = $quantity;
            $item['line_total'] = (int) $item['price'] * $quantity;
            $summary[] = $item;
            $total += $item['line_total'];
        }
    }
    ?>
    <div class="row g-4">
        <div class="col-lg-7"><div class="bg-white rounded-3 p-4 shadow-sm"><h2 class="h5 mb-3">Sản phẩm trong đơn</h2>
            <?php foreach ($summary as $item): ?><div class="d-flex justify-content-between gap-3 border-bottom py-2"><span><?= $escape($item['title']) ?> × <?= (int) $item['quantity'] ?></span><strong><?= number_format((int) $item['line_total'], 0, ',', '.') ?> đ</strong></div><?php endforeach; ?>
            <div class="d-flex justify-content-between fs-5 mt-3"><span>Tổng thanh toán</span><strong class="text-danger"><?= number_format($total, 0, ',', '.') ?> đ</strong></div>
        </div></div>
        <div class="col-lg-5"><div class="bg-white rounded-3 p-4 shadow-sm"><h2 class="h5">Thông tin giao hàng</h2>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><label class="form-label" for="recipientName">Người nhận</label><input class="form-control mb-3" id="recipientName" name="recipient_name" maxlength="120" required value="<?= $escape($recipientName) ?>"><label class="form-label" for="recipientPhone">Số điện thoại</label><input class="form-control mb-3" id="recipientPhone" name="recipient_phone" maxlength="30" required value="<?= $escape($recipientPhone) ?>"><label class="form-label" for="shippingAddress">Địa chỉ giao hàng</label><textarea class="form-control mb-3" id="shippingAddress" name="shipping_address" maxlength="500" rows="3" required><?= $escape($shippingAddress) ?></textarea><label class="form-label" for="paymentMethod">Thanh toán</label><select class="form-select mb-3" id="paymentMethod" name="payment_method"><option value="cod" <?= $paymentMethod === 'cod' ? 'selected' : '' ?>>Thanh toán khi nhận hàng (COD)</option><option value="bank_transfer" <?= $paymentMethod === 'bank_transfer' ? 'selected' : '' ?>>Chuyển khoản ngân hàng</option><?php if ($payosAvailable): ?><option value="payos" <?= $paymentMethod === 'payos' ? 'selected' : '' ?>>Thanh toán online qua PayOS (QR/ngân hàng)</option><?php endif; ?></select><button class="btn btn-primary w-100" type="submit" <?= $summary === [] ? 'disabled' : '' ?>>Đặt hàng</button></form>
        </div></div>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
