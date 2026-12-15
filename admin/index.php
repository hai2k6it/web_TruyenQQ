<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner', 'manager', 'staff']);

$stats = [
    'products' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn(),
    'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'pending' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'processing')")->fetchColumn(),
    'out_of_stock' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND stock = 0")->fetchColumn(),
    'low_stock' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND stock BETWEEN 1 AND 5")->fetchColumn(),
    'revenue' => in_array($adminRole, ['owner', 'manager'], true) ? (int) $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed'")->fetchColumn() : null,
    'revenue_today' => in_array($adminRole, ['owner', 'manager'], true) ? (int) $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed' AND created_at >= CURRENT_DATE AND created_at < CURRENT_DATE + INTERVAL '1 day'")->fetchColumn() : null,
    'revenue_month' => in_array($adminRole, ['owner', 'manager'], true) ? (int) $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed' AND created_at >= DATE_TRUNC('month', CURRENT_DATE)")->fetchColumn() : null,
];
$recentOrders = $pdo->query('SELECT o.order_id, o.total_amount, o.status, o.created_at, u.fullname FROM orders o INNER JOIN users u ON u.user_id = o.user_id ORDER BY o.created_at DESC, o.order_id DESC OFFSET 0 ROWS FETCH NEXT 8 ROWS ONLY')->fetchAll();
$lowStockProducts = $pdo->query("SELECT product_id,title,stock FROM products WHERE status='active' AND stock<=5 ORDER BY stock, title OFFSET 0 ROWS FETCH NEXT 12 ROWS ONLY")->fetchAll();
$dailyRevenue = [];
if (in_array($adminRole, ['owner', 'manager'], true)) {
    $dailyRevenue = $pdo->query("SELECT CAST(created_at AS date) AS sale_date, SUM(total_amount) AS revenue FROM orders WHERE status='completed' AND created_at >= CURRENT_DATE - INTERVAL '6 day' GROUP BY CAST(created_at AS date) ORDER BY CAST(created_at AS date) OFFSET 0 ROWS FETCH NEXT 7 ROWS ONLY")->fetchAll();
}
$pageTitle = 'Quản trị';
require __DIR__ . '/../includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3 mb-0">Bảng điều khiển</h1><a class="btn btn-outline-secondary btn-sm" href="../index.php">Xem cửa hàng</a></div>
<div class="alert alert-light border">Bạn đang đăng nhập với quyền <strong><?= $escape($adminRoleLabels[$adminRole] ?? $adminRole) ?></strong>.</div>
<nav class="nav nav-pills flex-wrap gap-2 mb-4"><a class="nav-link active" href="index.php">Tổng quan</a><?php if (in_array($adminRole, ['owner', 'manager', 'staff'], true)): ?><a class="nav-link" href="products.php">Sản phẩm</a><?php endif; ?><?php if (in_array($adminRole, ['owner', 'manager'], true)): ?><a class="nav-link" href="categories.php">Danh mục</a><?php endif; ?><a class="nav-link" href="orders.php">Đơn hàng</a><?php if (in_array($adminRole, ['owner','manager'], true)): ?><a class="nav-link" href="reviews.php">Đánh giá</a><a class="nav-link" href="audit.php">Nhật ký</a><?php endif; ?><?php if ($adminRole === 'owner'): ?><a class="nav-link" href="users.php">Tài khoản & phân quyền</a><?php endif; ?></nav>
<section class="bg-white rounded-3 shadow-sm p-3 p-md-4 mb-4"><h2 class="h5">Các cấp quyền trong hệ thống</h2><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Vai trò</th><th>Quyền chính</th><th>Doanh thu</th></tr></thead><tbody>
<tr><th>Chủ cửa hàng</th><td>Toàn quyền; quản lý tài khoản và phân vai trò</td><td>Có</td></tr><tr><th>Quản lý</th><td>Xem dashboard; quản lý danh mục, sản phẩm và đơn hàng</td><td>Có</td></tr><tr><th>Nhân viên</th><td>Xem dashboard cơ bản; cập nhật sản phẩm/tồn kho và xử lý đơn</td><td>Không</td></tr><tr><th>Khách hàng</th><td>Mua hàng và xem đơn hàng của tài khoản mình</td><td>Không</td></tr>
</tbody></table></div></section>
<div class="row row-cols-2 row-cols-lg-5 g-3 mb-4">
    <?php $dashboardCards = [['Sản phẩm đang bán', $stats['products']], ['Đơn hàng', $stats['orders']], ['Đơn cần xử lý', $stats['pending']], ['Sắp hết hàng (≤5)', $stats['low_stock']], ['Đã hết hàng', $stats['out_of_stock']]]; if ($stats['revenue'] !== null) { $dashboardCards[] = ['Doanh thu hôm nay', number_format($stats['revenue_today'], 0, ',', '.') . ' đ']; $dashboardCards[] = ['Doanh thu tháng này', number_format($stats['revenue_month'], 0, ',', '.') . ' đ']; $dashboardCards[] = ['Doanh thu hoàn tất', number_format($stats['revenue'], 0, ',', '.') . ' đ']; } ?>
    <?php foreach ($dashboardCards as [$label, $value]): ?>
        <div class="col"><div class="bg-white rounded-3 p-3 shadow-sm h-100"><div class="small text-secondary"><?= $escape($label) ?></div><div class="fs-4 fw-bold mt-2"><?= $escape($value) ?></div></div></div>
    <?php endforeach; ?>
</div>
<section class="bg-white rounded-3 shadow-sm p-3 p-md-4 mb-4"><h2 class="h5 mb-3">Cảnh báo tồn kho</h2><?php if ($lowStockProducts === []): ?><p class="text-secondary mb-0">Chưa có sản phẩm sắp hết hàng.</p><?php else: ?><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Sản phẩm</th><th>Tồn kho</th><th></th></tr></thead><tbody><?php foreach ($lowStockProducts as $product): ?><tr><td><?= $escape($product['title']) ?></td><td><span class="badge <?= (int) $product['stock'] === 0 ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= (int) $product['stock'] ?></span></td><td class="text-end"><a href="products.php?edit=<?= (int) $product['product_id'] ?>">Cập nhật</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php if ($dailyRevenue !== []): $maxRevenue = max(array_map(static fn ($row) => (int) $row['revenue'], $dailyRevenue)) ?: 1; ?><section class="bg-white rounded-3 shadow-sm p-3 p-md-4 mb-4"><h2 class="h5 mb-3">Doanh thu hoàn tất · 7 ngày</h2><div class="d-flex align-items-end gap-2" style="height:190px"><?php foreach ($dailyRevenue as $day): $height = max(4, (int) round((int) $day['revenue'] / $maxRevenue * 145)); ?><div class="text-center flex-fill" title="<?= $escape($day['sale_date']) ?>: <?= number_format((int) $day['revenue'],0,',','.') ?> đ"><div class="small text-secondary text-truncate"><?= number_format((int) $day['revenue']/1000,0,',','.') ?>k</div><div class="mx-auto rounded-top" style="height:<?= $height ?>px;max-width:52px;background:linear-gradient(180deg,#c126ff,#ff315b)" role="img" aria-label="Doanh thu ngày <?= $escape($day['sale_date']) ?>"></div><small class="text-secondary"><?= $escape(date('d/m', strtotime((string) $day['sale_date']))) ?></small></div><?php endforeach; ?></div></section><?php endif; ?>
<section class="bg-white rounded-3 shadow-sm p-3 p-md-4"><h2 class="h5 mb-3">Đơn hàng gần đây</h2>
    <?php if ($recentOrders === []): ?><p class="text-secondary mb-0">Chưa có đơn hàng.</p><?php else: ?>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Ngày đặt</th><th>Trạng thái</th><th class="text-end">Tổng tiền</th></tr></thead><tbody>
        <?php foreach ($recentOrders as $order): ?><tr><td>#<?= (int) $order['order_id'] ?></td><td><?= $escape($order['fullname']) ?></td><td><?= $escape($order['created_at']) ?></td><td><?= $escape($order['status']) ?></td><td class="text-end"><?= number_format((int) $order['total_amount'], 0, ',', '.') ?> đ</td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
