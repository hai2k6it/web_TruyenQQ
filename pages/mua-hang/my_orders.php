<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (empty($_SESSION['user']['user_id'])) {
    header('Location: login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/sepay.php';
require_once dirname(__DIR__, 2) . '/includes/payos.php';
require_once dirname(__DIR__, 2) . '/includes/payment_notices.php';
$activeUserId = active_session_user_id($pdo);
if (!$activeUserId) { header('Location: login.php'); exit; }
$paymentMail = payment_notice_settings();

$notice = (string) ($_SESSION['order_notice'] ?? '');
unset($_SESSION['order_notice']);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(400); exit('Yêu cầu không hợp lệ.');
    }
    if (isset($_POST['report_transfer_id'])) {
        $orderId = filter_var($_POST['report_transfer_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            if (!$orderId) {
                throw new DomainException('Mã đơn hàng không hợp lệ.');
            }
            record_transfer_notice($pdo, $orderId, $activeUserId, $paymentMail);
            $_SESSION['order_notice'] = 'Đã báo cửa hàng kiểm tra chuyển khoản cho đơn #' . $orderId . '.';
            header('Location: my_orders.php#order-' . $orderId);
            exit;
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('SmartBook could not record a transfer notice (' . $exception->getCode() . ').');
            $errors[] = 'Chưa thể gửi báo cáo chuyển khoản. Vui lòng thử lại.';
        }
    } else {
        $cancelId = filter_var($_POST['cancel_order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$cancelId) {
            $errors[] = 'Mã đơn hàng không hợp lệ.';
        } else {
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT status FROM orders WHERE order_id=:id AND user_id=:user_id FOR UPDATE');
                $lock->execute([':id'=>$cancelId, ':user_id'=>(int) $_SESSION['user']['user_id']]);
                if ($lock->fetchColumn() !== 'pending') throw new RuntimeException('Chỉ có thể hủy đơn đang chờ xác nhận.');
                $itemsStatement = $pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=:id');
                $itemsStatement->execute([':id'=>$cancelId]);
                $restore = $pdo->prepare('UPDATE products SET stock=stock+:quantity WHERE product_id=:product_id');
                foreach ($itemsStatement->fetchAll() as $item) $restore->execute([':quantity'=>(int)$item['quantity'], ':product_id'=>(int)$item['product_id']]);
                $cancel = $pdo->prepare("UPDATE orders SET status='cancelled' WHERE order_id=:id AND user_id=:user_id AND status='pending'");
                $cancel->execute([':id'=>$cancelId, ':user_id'=>(int) $_SESSION['user']['user_id']]);
                if ($cancel->rowCount() !== 1) throw new RuntimeException('Đơn hàng vừa thay đổi trạng thái.');
                $pdo->commit(); $_SESSION['order_notice']='Đã hủy đơn hàng #' . $cancelId . ' và hoàn kho.';
                header('Location: my_orders.php'); exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Không thể hủy đơn hàng lúc này.';
            }
        }
    }
}

$payosFields = payos_schema_ready($pdo)
    ? 'o.payos_paid_at, o.payos_checkout_url'
    : 'NULL AS payos_paid_at, NULL AS payos_checkout_url';
$statement = $pdo->prepare("SELECT o.order_id, o.total_amount, o.status, o.created_at, o.recipient_name, o.recipient_phone, o.shipping_address, o.payment_method, o.sepay_virtual_account, o.bank_paid_at, $payosFields, o.transfer_reported_at, o.transfer_email_sent_at, oi.quantity, oi.price, p.title FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.order_id LEFT JOIN products p ON p.product_id = oi.product_id WHERE o.user_id = :user_id ORDER BY o.created_at DESC, o.order_id DESC");
$statement->execute([':user_id' => (int) $_SESSION['user']['user_id']]);
$rows = $statement->fetchAll();
$orders = [];
foreach ($rows as $row) {
    $id = (int) $row['order_id'];
    if (!isset($orders[$id])) {
        $orders[$id] = ['order_id' => $id, 'total_amount' => (int) $row['total_amount'], 'status' => $row['status'], 'created_at' => $row['created_at'], 'recipient_name'=>$row['recipient_name'], 'recipient_phone'=>$row['recipient_phone'], 'shipping_address'=>$row['shipping_address'], 'payment_method'=>$row['payment_method'], 'sepay_virtual_account' => $row['sepay_virtual_account'], 'bank_paid_at' => $row['bank_paid_at'], 'payos_paid_at' => $row['payos_paid_at'], 'payos_checkout_url' => $row['payos_checkout_url'], 'items' => []];
        $orders[$id]['transfer_reported_at'] = $row['transfer_reported_at'];
        $orders[$id]['transfer_email_sent_at'] = $row['transfer_email_sent_at'];
    }
    if ($row['title'] !== null) {
        $orders[$id]['items'][] = ['title' => $row['title'], 'quantity' => (int) $row['quantity'], 'price' => (int) $row['price']];
    }
}

$statusNames = ['pending' => 'Chờ xác nhận', 'processing' => 'Đang xử lý', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã hủy'];
$pageTitle = 'Đơn hàng của tôi';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h3 mb-1">Đơn hàng của tôi</h1>
        <p class="text-secondary mb-0">Xin chào, <?= $escape($_SESSION['user']['fullname'] ?? '') ?></p>
    </div>
    <form method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
        <button class="btn btn-outline-secondary btn-sm" type="submit">Đăng xuất</button>
    </form>
</div>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $escape($notice) ?></div><?php endif; ?><?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?><p><a href="profile.php">Thông tin tài khoản và địa chỉ giao hàng</a></p>
<?php if ($orders === []): ?>
    <div class="bg-white rounded-3 p-5 text-center"><p class="mb-3">Bạn chưa có đơn hàng nào.</p><a class="btn btn-primary" href="index.php">Khám phá sản phẩm</a></div>
<?php else: ?>
    <div class="d-grid gap-3">
        <?php foreach ($orders as $order): ?>
            <article id="order-<?= $order['order_id'] ?>" class="bg-white rounded-3 shadow-sm p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between gap-2 border-bottom pb-3 mb-3"><div><strong>Đơn hàng #<?= (int) $order['order_id'] ?></strong><div class="small text-secondary"><?= $escape($order['created_at']) ?></div><div class="small mt-2"><?= $escape($order['recipient_name']) ?> · <?= $escape($order['recipient_phone']) ?><br><?= $escape($order['shipping_address']) ?></div><div class="small text-secondary">Thanh toán: <?= $escape(($order['payment_method']??'cod')==='bank_transfer'?'Chuyển khoản':'COD') ?></div></div><span class="badge text-bg-primary align-self-start"><?= $escape($statusNames[$order['status']] ?? $order['status']) ?></span></div>
                <?php foreach ($order['items'] as $item): ?><div class="d-flex justify-content-between gap-3 py-1"><span><?= $escape($item['title']) ?> × <?= (int) $item['quantity'] ?></span><span><?= number_format($item['price'], 0, ',', '.') ?> đ</span></div><?php endforeach; ?>
                <div class="text-end border-top mt-3 pt-3">Tổng cộng: <strong class="text-danger"><?= number_format($order['total_amount'], 0, ',', '.') ?> đ</strong></div>
                <?php if ($order['bank_paid_at'] !== null): ?>
                    <span class="badge text-bg-success">Đã thanh toán</span>
                <?php elseif ($order['payos_paid_at'] !== null): ?>
                    <span class="badge text-bg-success">Đã thanh toán qua PayOS</span>
                <?php elseif ($order['payment_method'] === 'payos' && in_array($order['status'], ['pending', 'processing'], true) && !empty($order['payos_checkout_url'])): ?>
                    <span class="badge text-bg-warning">Chờ thanh toán PayOS</span>
                    <a class="btn btn-sm btn-primary ms-2" href="<?= $escape($order['payos_checkout_url']) ?>" rel="noopener">Tiếp tục thanh toán</a>
                <?php elseif ($order['payment_method'] === 'bank_transfer' && in_array($order['status'], ['pending', 'processing'], true)): ?>
                    <span class="badge text-bg-warning"><?= $order['transfer_reported_at'] === null ? 'Chờ chuyển khoản' : 'Đã báo chuyển khoản · Chờ xác nhận' ?></span>
                    <?php if ($order['sepay_virtual_account'] !== null): ?>
                        <?php
                        $orderId = $order['order_id'];
                        $sepayAccount = $order['sepay_virtual_account'];
                        $amount = $order['total_amount'];
                        require dirname(__DIR__, 2) . '/includes/sepay_payment_details.php';
                        ?>
                    <?php endif; ?>
                    <?php if ($order['transfer_reported_at'] === null || ($paymentMail !== null && $order['transfer_email_sent_at'] === null)): ?>
                        <form method="post" class="mt-2">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
                            <button class="btn btn-sm btn-outline-primary" type="submit" name="report_transfer_id" value="<?= $order['order_id'] ?>"><?= $order['transfer_reported_at'] === null ? 'Tôi đã chuyển khoản' : 'Gửi lại thông báo' ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($order['status'] === 'pending'): ?><form method="post" class="text-end mt-2" onsubmit="return confirm('Bạn muốn hủy đơn hàng này?')"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="cancel_order_id" value="<?= (int) $order['order_id'] ?>"><button class="btn btn-outline-danger btn-sm" type="submit">Hủy đơn</button></form><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
