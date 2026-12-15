<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner']);

$errors = [];
$notice = (string) ($_SESSION['admin_notice'] ?? '');
unset($_SESSION['admin_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ.');
    }
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $role = $_POST['role'] ?? '';
    $activeStatus = $_POST['is_active'] ?? '';
    $isActive = $activeStatus === '1';
    if (!$userId || !in_array($role, ['owner', 'manager', 'staff', 'customer'], true) || !in_array($activeStatus, ['0', '1'], true)) {
        $errors[] = 'Tài khoản, vai trò hoặc trạng thái không hợp lệ.';
    } elseif ($userId === (int) ($_SESSION['user']['user_id'] ?? 0) && ($role !== 'owner' || !$isActive)) {
        $errors[] = 'Bạn không thể tự hạ quyền hoặc khóa tài khoản chủ đang sử dụng.';
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->exec('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
            $ownerCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner' AND is_active = 1")->fetchColumn();
            $targetStatement = $pdo->prepare('SELECT role,is_active FROM users WHERE user_id = :id FOR UPDATE');
            $targetStatement->execute([':id' => $userId]);
            $currentUser = $targetStatement->fetch();
            if ($currentUser === false) {
                throw new RuntimeException('Không tìm thấy tài khoản cần cập nhật.');
            }
            if ($currentUser['role'] === 'owner' && (bool) $currentUser['is_active'] && ($role !== 'owner' || !$isActive) && $ownerCount <= 1) {
                throw new RuntimeException('Hệ thống cần giữ lại ít nhất một tài khoản chủ cửa hàng đang hoạt động.');
            }
            $update = $pdo->prepare('UPDATE users SET role = :role, is_active = :active WHERE user_id = :id');
            $update->execute([':role' => $role, ':active' => $isActive ? 1 : 0, ':id' => $userId]);
            write_audit_log('user_access_updated', 'user', (int) $userId, ['role' => $role, 'is_active' => $isActive]);
            $pdo->commit();
            $_SESSION['admin_notice'] = 'Đã cập nhật vai trò tài khoản.';
            header('Location: users.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Không thể cập nhật vai trò lúc này.';
        }
    }
}

$users = $pdo->query('SELECT user_id, fullname, email, role, is_active, created_at FROM users ORDER BY created_at DESC, user_id DESC')->fetchAll();
$pageTitle = 'Tài khoản và phân quyền';
require __DIR__ . '/../includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<h1 class="h3 mb-3">Tài khoản và phân quyền</h1>
<nav class="nav nav-pills flex-wrap gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link" href="products.php">Sản phẩm</a><a class="nav-link" href="categories.php">Danh mục</a><a class="nav-link" href="orders.php">Đơn hàng</a><a class="nav-link active" href="users.php">Tài khoản & phân quyền</a></nav>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $escape($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<div class="alert alert-info">Tài khoản mới đăng ký mặc định là khách hàng. Chủ cửa hàng có thể đổi vai trò tại đây.</div>
<div class="bg-white rounded-3 p-3 shadow-sm table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Tài khoản</th><th>Email</th><th>Ngày tạo</th><th>Vai trò và trạng thái</th><th></th></tr></thead><tbody>
<?php foreach ($users as $user): ?><tr><td><?= $escape($user['fullname']) ?></td><td><?= $escape($user['email']) ?></td><td><?= $escape($user['created_at']) ?></td><td><form method="post" class="d-flex gap-2"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="user_id" value="<?= (int) $user['user_id'] ?>"><select class="form-select form-select-sm" name="role" aria-label="Vai trò tài khoản"><?php foreach ($adminRoleLabels as $value => $label): ?><option value="<?= $escape($value) ?>" <?= $value === $user['role'] ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select><select class="form-select form-select-sm" name="is_active" aria-label="Trạng thái tài khoản"><option value="1" <?= (bool) $user['is_active'] ? 'selected' : '' ?>>Đang hoạt động</option><option value="0" <?= !(bool) $user['is_active'] ? 'selected' : '' ?>>Đã khóa</option></select><button class="btn btn-sm btn-primary" type="submit">Lưu</button></form></td><td><?= (int) $user['user_id'] === (int) ($_SESSION['user']['user_id'] ?? 0) ? '<span class="badge text-bg-dark">Bạn</span>' : '' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
