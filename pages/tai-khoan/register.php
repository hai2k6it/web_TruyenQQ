<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$resumeCheckout = ($_GET['next'] ?? null) === 'checkout';
$errors = [];
$fullname = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
    }
    $fullname = trim((string) ($_POST['fullname'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if ($fullname === '' || mb_strlen($fullname) > 100) {
        $errors[] = 'Họ tên không được để trống và tối đa 100 ký tự.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = 'Email không hợp lệ hoặc dài quá 100 ký tự.';
    }
    if (mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        $errors[] = 'Mật khẩu cần ít nhất 8 ký tự và tối đa 72 byte.';
    }
    if ($password !== $passwordConfirmation) {
        $errors[] = 'Mật khẩu xác nhận không khớp.';
    }

    if ($errors === []) {
        try {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $statement = $pdo->prepare("INSERT INTO users (fullname, email, \"password\", role) VALUES (:fullname, :email, :password, 'customer') RETURNING user_id");
            $statement->execute([':fullname' => $fullname, ':email' => $email, ':password' => $passwordHash]);
            $userId = (int) $statement->fetchColumn();
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['user'] = ['user_id' => $userId, 'fullname' => $fullname, 'email' => $email, 'role' => 'customer', 'password_proof' => hash('sha256', $passwordHash)];
            header('Location: ' . ($resumeCheckout ? 'checkout.php' : 'my_orders.php'));
            exit;
        } catch (PDOException $exception) {
            $errors[] = 'Email này đã được đăng ký hoặc không thể tạo tài khoản lúc này.';
        }
    }
}

$pageTitle = 'Đăng ký';
require dirname(__DIR__, 2) . '/includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="row justify-content-center"><div class="col-md-7 col-lg-5">
    <div class="bg-white rounded-3 shadow-sm p-4 p-md-5">
        <h1 class="h3 mb-4">Tạo tài khoản</h1>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
        <form method="post" novalidate>
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
            <div class="mb-3"><label class="form-label" for="fullname">Họ và tên</label><input class="form-control" id="fullname" name="fullname" maxlength="100" required value="<?= $escape($fullname) ?>"></div>
            <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="100" autocomplete="email" required value="<?= $escape($email) ?>"></div>
            <div class="mb-3"><label class="form-label" for="password">Mật khẩu</label><input class="form-control" id="password" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
            <div class="mb-4"><label class="form-label" for="password_confirmation">Nhập lại mật khẩu</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required></div>
            <button class="btn btn-primary w-100" type="submit">Đăng ký</button>
        </form>
        <p class="text-center mb-0 mt-3">Đã có tài khoản? <a href="login.php<?= $resumeCheckout ? '?next=checkout' : '' ?>">Đăng nhập</a></p>
    </div>
</div></div>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
