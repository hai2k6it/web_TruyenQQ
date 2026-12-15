<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner', 'manager', 'staff']);
$canConfirmPayment = in_array($adminRole, ['owner', 'manager'], true);

$notice = (string) ($_SESSION['admin_notice'] ?? '');
unset($_SESSION['admin_notice']);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ.');
    }
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $newStatus = (string) ($_POST['status'] ?? '');
    $confirmPayment = $newStatus === 'confirm_payment';
    if ($confirmPayment && !$canConfirmPayment) {
        http_response_code(403);
        exit('Bạn không có quyền xác nhận thanh toán.');
    }
    if (!$orderId || (!$confirmPayment && !in_array($newStatus, ['processing', 'completed', 'cancelled'], true))) {
        $errors[] = 'Thông tin cập nhật đơn hàng không hợp lệ.';
    } else {
        try {
            $pdo->beginTransaction();
            if ($confirmPayment) {
                $payment = $pdo->prepare("UPDATE orders SET bank_paid_at = CURRENT_TIMESTAMP, status = 'processing'
                    WHERE order_id = :id AND payment_method = 'bank_transfer' AND status IN ('pending', 'processing')
                        AND bank_paid_at IS NULL");
                $payment->execute([':id' => $orderId]);
                if ($payment->rowCount() !== 1) {
                    throw new RuntimeException('Đơn này không còn chờ xác nhận chuyển khoản.');
                }
                write_audit_log('bank_transfer_confirmed_manually', 'order', $orderId);
                $pdo->commit();
                $_SESSION['admin_notice'] = 'Đã xác nhận nhận tiền cho đơn #' . $orderId . '.';
                header('Location: orders.php');
                exit;
            }
            $currentStatement = $pdo->prepare('SELECT status FROM orders WHERE order_id = :id FOR UPDATE');
            $currentStatement->execute([':id' => $orderId]);
            $currentStatus = $currentStatement->fetchColumn();
            $transitions = ['pending' => ['processing', 'cancelled'], 'processing' => ['completed', 'cancelled']];
            if ($currentStatus === false || !in_array($newStatus, $transitions[$currentStatus] ?? [], true)) {
                throw new RuntimeException('Trạng thái đơn không thể chuyển theo luồng hiện tại.');
            }
            if ($newStatus === 'cancelled') {
                $restore = $pdo->prepare('UPDATE products AS p SET stock = p.stock + oi.quantity FROM order_items AS oi WHERE oi.product_id = p.product_id AND oi.order_id = :id');
                $restore->execute([':id' => $orderId]);
            }
            $update = $pdo->prepare('UPDATE orders SET status = :status WHERE order_id = :id');
            $update->execute([':status' => $newStatus, ':id' => $orderId]);
            write_audit_log('order_status_changed', 'order', (int) $orderId, ['from' => $currentStatus, 'to' => $newStatus]);
            $pdo->commit();
            $_SESSION['admin_notice'] = 'Đã cập nhật đơn hàng #' . $orderId . '.';
            header('Location: orders.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception instanceof RuntimeException && !($exception instanceof PDOException)
                ? $exception->getMessage()
                : 'Không thể cập nhật đơn hàng lúc này.';
        }
    }
}

$orders = $pdo->query('SELECT o.order_id, o.user_id, o.total_amount, o.status, o.created_at, o.recipient_name, o.recipient_phone, o.shipping_address, o.payment_method, o.transfer_reported_at, o.bank_paid_at, o.sepay_transaction_id, u.fullname, u.email FROM orders o INNER JOIN users u ON u.user_id = o.user_id ORDER BY o.created_at DESC, o.order_id DESC OFFSET 0 ROWS FETCH NEXT 100 ROWS ONLY')->fetchAll();
$itemStatement = $pdo->prepare('SELECT oi.quantity, oi.price, p.title FROM order_items oi INNER JOIN products p ON p.product_id = oi.product_id WHERE oi.order_id = :id');
foreach ($orders as &$order) {
    $itemStatement->execute([':id' => $order['order_id']]);
    $order['items'] = $itemStatement->fetchAll();
}
unset($order);
$pageTitle = 'Quản lý đơn hàng';
require __DIR__ . '/../includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<h1 class="h3 mb-3">Quản lý đơn hàng</h1>
<nav class="nav nav-pills flex-wrap gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link" href="products.php">Sản phẩm</a><?php if (in_array($adminRole, ['owner', 'manager'], true)): ?><a class="nav-link" href="categories.php">Danh mục</a><?php endif; ?><a class="nav-link active" href="orders.php">Đơn hàng</a><?php if ($adminRole === 'owner'): ?><a class="nav-link" href="users.php">Tài khoản & phân quyền</a><?php endif; ?></nav>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $escape($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<?php if ($orders === []): ?><div class="bg-white rounded-3 p-5 text-center">Chưa có đơn hàng.</div><?php else: ?>
<div class="d-grid gap-3"><?php foreach ($orders as $order): ?>
    <article id="order-<?= (int) $order['order_id'] ?>" class="bg-white rounded-3 shadow-sm p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between gap-3 border-bottom pb-3 mb-3"><div><h2 class="h5 mb-1">Đơn hàng #<?= (int) $order['order_id'] ?></h2><div><?= $escape($order['fullname']) ?> · <?= $escape($order['email']) ?></div><div><?= $escape($order['recipient_name']) ?> · <?= $escape($order['recipient_phone']) ?><br><?= $escape($order['shipping_address']) ?></div><small class="text-secondary"><?= $escape($order['created_at']) ?> · <?= $escape($order['payment_method']) ?></small></div><div class="text-md-end"><div class="fw-bold text-danger mb-2"><?= number_format((int) $order['total_amount'], 0, ',', '.') ?> đ</div>
            <?php if ($order['status'] === 'pending' || $order['status'] === 'processing'): ?><form method="post" class="d-flex gap-2"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>"><select class="form-select form-select-sm" name="status" aria-label="Trạng thái đơn"><option value="processing" <?= $order['status'] === 'processing' ? 'selected' : '' ?>>Đang xử lý</option><?php if ($order['status'] === 'processing'): ?><option value="completed">Hoàn tất</option><?php endif; ?><option value="cancelled">Hủy đơn</option></select><button class="btn btn-sm btn-primary" type="submit">Cập nhật</button></form><?php else: ?><span class="badge text-bg-secondary"><?= $escape($order['status'] === 'completed' ? 'Hoàn tất' : 'Đã hủy') ?></span><?php endif; ?>
        </div></div>
        <?php if ($order['bank_paid_at'] !== null): ?>
            <p class="small mb-2">
                <span class="badge text-bg-success">Đã thanh toán</span>
                <?php if ($order['sepay_transaction_id'] !== null): ?>
                    Giao dịch SePay #<?= $escape($order['sepay_transaction_id']) ?>
                <?php else: ?>
                    Xác nhận thủ công
                <?php endif; ?>
            </p>
        <?php elseif ($order['payment_method'] === 'bank_transfer' && in_array($order['status'], ['pending', 'processing'], true)): ?>
            <p class="small mb-2"><span class="badge text-bg-warning"><?= $order['transfer_reported_at'] === null ? 'Chờ xác nhận chuyển khoản' : 'Khách báo đã chuyển khoản' ?></span> Nội dung <strong>SmartBook <?= (int) $order['order_id'] ?></strong></p>
            <?php if ($canConfirmPayment): ?>
                <form method="post" class="mb-2" onsubmit="return confirm('Bạn đã đối chiếu đúng số tiền và nội dung giao dịch trong ứng dụng ngân hàng?');">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                    <button class="btn btn-sm btn-outline-success" type="submit" name="status" value="confirm_payment">Xác nhận đã nhận tiền</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <div class="small"><?php foreach ($order['items'] as $item): ?><div class="d-flex justify-content-between gap-3 py-1"><span><?= $escape($item['title']) ?> × <?= (int) $item['quantity'] ?></span><span><?= number_format((int) $item['price'], 0, ',', '.') ?> đ</span></div><?php endforeach; ?></div>
    </article>
<?php endforeach; ?></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
