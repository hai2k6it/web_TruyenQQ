<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/password_reset.php';

header('Cache-Control: no-store');
$mail = resetMailSettings();
$error = '';
$notice = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(400);
        exit('Hãy tải lại trang rồi thử lại.');
    }
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    if ($mail === null) {
        $error = 'SmartBook chưa thể gửi email đặt lại mật khẩu lúc này.';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Vui lòng nhập email hợp lệ.';
    } else {
        try {
            requestPasswordReset($pdo, $mail, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
            $notice = 'Nếu email đã được đăng ký, SmartBook sẽ gửi liên kết đặt lại. Hãy kiểm tra hộp thư và thư rác.';
        } catch (Throwable $exception) {
            error_log('SmartBook could not process a password reset request.');
            $error = 'Hiện chưa thể xử lý yêu cầu. Bạn thử lại sau nhé.';
        }
    }
}

$pageTitle = 'Quên mật khẩu';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
require dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row justify-content-center"><div class="col-md-7 col-lg-5">
    <div class="bg-white rounded-3 shadow-sm p-4 p-md-5">
        <h1 class="h3 mb-3">Quên mật khẩu</h1>
        <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= $escape($error) ?></div><?php endif; ?>
        <?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= $escape($notice) ?></div><?php endif; ?>
        <?php if ($mail !== null && $notice === ''): ?>
            <p>Nhập email bạn đã dùng để đăng ký SmartBook.</p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
                <label class="form-label" for="email">Email</label>
                <input class="form-control mb-3" id="email" name="email" type="email" maxlength="100" autocomplete="email" required>
                <button class="btn btn-primary w-100" type="submit">Gửi liên kết đặt lại</button>
            </form>
        <?php elseif ($mail === null && $error === ''): ?>
            <p>SmartBook chưa thể gửi email đặt lại mật khẩu lúc này.</p>
        <?php endif; ?>
        <p class="text-center mt-3 mb-0"><a href="login.php">Quay lại đăng nhập</a></p>
    </div>
</div></div>
<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
