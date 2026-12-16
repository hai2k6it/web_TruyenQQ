<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$resumeCheckout = ($_GET['next'] ?? null) === 'checkout';
$errors = [];
$email = '';
$passwordResetNotice = !empty($_SESSION['password_reset_notice']);
unset($_SESSION['password_reset_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
    }
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Vui lòng nhập email hợp lệ.';
    }
    if ($password === '') {
        $errors[] = 'Vui lòng nhập mật khẩu.';
    }

    if ($errors === []) {
        $statement = $pdo->prepare('SELECT user_id, fullname, email, "password", role, is_active FROM users WHERE LOWER(email) = :email');
        $statement->execute([':email' => $email]);
        $user = $statement->fetch();
        if (!$user || !(bool) $user['is_active'] || !password_verify($password, (string) $user['password'])) {
            $errors[] = 'Email hoặc mật khẩu không chính xác.';
        } else {
            if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
                $updatedHash = password_hash($password, PASSWORD_DEFAULT);
                $rehash = $pdo->prepare('UPDATE users SET "password" = :password WHERE user_id = :id AND "password" = :previous');
                $rehash->execute([':password' => $updatedHash, ':id' => $user['user_id'], ':previous' => $user['password']]);
                if ($rehash->rowCount() === 1) {
                    $user['password'] = $updatedHash;
                }
            }
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['user'] = [
                'user_id' => (int) $user['user_id'],
                'fullname' => (string) $user['fullname'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
                'password_proof' => hash('sha256', $user['password']),
            ];
            $staff = in_array($_SESSION['user']['role'], ['owner', 'manager', 'staff'], true);
            $destination = $staff ? 'admin/index.php' : ($resumeCheckout ? 'checkout.php' : 'my_orders.php');
            header('Location: ' . $destination);
            exit;
        }
    }
}

$pageTitle = 'Đăng nhập';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="row justify-content-center"><div class="col-md-7 col-lg-5">
    <div class="bg-white rounded-3 shadow-sm p-4 p-md-5">
        <h1 class="h3 mb-4">Đăng nhập</h1>
        <?php if ($passwordResetNotice): ?><div class="alert alert-success" role="status">Đã đổi mật khẩu. Bạn có thể đăng nhập bằng mật khẩu mới.</div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
            <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" autocomplete="email" required value="<?= $escape($email) ?>"></div>
            <div class="mb-4"><label class="form-label" for="password">Mật khẩu</label><input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required></div>
            <button class="btn btn-primary w-100" type="submit">Đăng nhập</button>
        </form>
        <p class="text-center mt-3 mb-0"><a href="forgot-password.php">Quên mật khẩu?</a></p>
        <p class="text-center mb-0 mt-3">Chưa có tài khoản? <a href="register.php<?= $resumeCheckout ? '?next=checkout' : '' ?>">Đăng ký</a></p>
    </div>
</div></div>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
