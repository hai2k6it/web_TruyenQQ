<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner','manager']);
$rows=$pdo->query('SELECT a.audit_id,a.action,a.entity_type,a.entity_id,a.details,a.ip_address,a.created_at,u.fullname FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id ORDER BY a.created_at DESC,a.audit_id DESC OFFSET 0 ROWS FETCH NEXT 200 ROWS ONLY')->fetchAll();
$pageTitle='Nhật ký quản trị';require __DIR__.'/../includes/header.php';$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
?>
<h1 class="h3 mb-3">Nhật ký thao tác quản trị</h1><nav class="nav nav-pills gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link" href="reviews.php">Kiểm duyệt đánh giá</a><a class="nav-link active" href="audit.php">Nhật ký</a></nav>
<div class="table-responsive bg-white rounded-3 shadow-sm p-3"><table class="table align-middle"><thead><tr><th>Thời gian</th><th>Người thao tác</th><th>Thao tác</th><th>Đối tượng</th><th>Chi tiết</th><th>IP</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=$e($row['created_at'])?></td><td><?=$e($row['fullname']??'Tài khoản đã xóa')?></td><td><?=$e($row['action'])?></td><td><?=$e($row['entity_type'])?> <?= $row['entity_id']!==null?'#'.(int)$row['entity_id']:'' ?></td><td class="small text-break"><?=$e($row['details'])?></td><td><?=$e($row['ip_address'])?></td></tr><?php endforeach;?></tbody></table></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
