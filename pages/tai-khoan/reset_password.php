<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/password_reset.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Robots-Tag: noindex, nofollow');
$error = '';
$token = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(400);
        exit('Hãy mở lại liên kết từ email rồi thử lại.');
    }
    $candidate = $_POST['token'] ?? null;
    $token = is_string($candidate) && preg_match('/^[a-f0-9]{64}$/D', $candidate) === 1 ? $candidate : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    if ($token === '') {
        $error = 'Liên kết không hợp lệ. Hãy yêu cầu một liên kết mới.';
    } elseif (mb_strlen($password, 'UTF-8') < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
        $error = 'Mật khẩu cần ít nhất 10 ký tự và tối đa 72 byte.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Hai mật khẩu chưa khớp.';
    } else {
        try {
            if (completePasswordReset($pdo, $token, $password)) {
                unset($_SESSION['user']);
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['password_reset_notice'] = true;
                header('Location: login.php', true, 303);
                exit;
            }
            $token = '';
            $error = 'Liên kết đã hết hạn hoặc đã được dùng. Hãy yêu cầu một liên kết mới.';
        } catch (Throwable $exception) {
            error_log('SmartBook could not complete password reset.');
            $error = 'Hiện chưa thể đổi mật khẩu. Bạn thử lại sau nhé.';
        }
    }
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đặt lại mật khẩu | SmartBook</title>
    <link rel="stylesheet" href="assets/css/password-reset.css">
    <script src="assets/js/password-reset.js" defer></script>
</head>
<body>
<main>
    <h1>Đặt lại mật khẩu SmartBook</h1>
    <?php if ($error !== ''): ?><p role="alert" class="error"><?= $escape($error) ?></p><?php endif; ?>
    <p id="missing-token" hidden>Hãy mở liên kết trong email của bạn hoặc yêu cầu liên kết mới.</p>
    <form id="reset-form" method="post" action="reset-password.php"<?= $token === '' ? ' hidden' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="token" id="token" value="<?= $escape($token) ?>">
        <label for="new-password">Mật khẩu mới</label>
        <input id="new-password" type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <label for="confirm-password">Nhập lại mật khẩu mới</label>
        <input id="confirm-password" type="password" name="confirm_password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <button type="submit">Lưu mật khẩu mới</button>
    </form>
    <noscript>Bật JavaScript để mở liên kết đặt lại mật khẩu.</noscript>
    <p><a href="forgot-password.php">Yêu cầu liên kết mới</a> · <a href="login.php">Đăng nhập</a></p>
</main>
</body>
</html>
