<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
    $_SESSION['newsletter_notice'] = ['type' => 'danger', 'message' => 'Phiên đăng ký đã hết hạn. Vui lòng tải lại trang.'];
    header('Location: index.php');
    exit;
}

$fullname = trim((string) ($_POST['fullname'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$interest = (string) ($_POST['interest'] ?? 'all');
$allowedInterests = ['all', 'books', 'manga'];

if ($fullname === '' || mb_strlen($fullname) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100 || !in_array($interest, $allowedInterests, true)) {
    $_SESSION['newsletter_notice'] = ['type' => 'danger', 'message' => 'Vui lòng nhập họ tên, email hợp lệ và chọn nội dung nhận tin.'];
    header('Location: index.php#newsletter');
    exit;
}

try {
    $statement = $pdo->prepare('INSERT INTO newsletter_subscribers (fullname, email, interest) VALUES (:fullname, :email, :interest)');
    $statement->execute([':fullname' => $fullname, ':email' => $email, ':interest' => $interest]);
    $_SESSION['newsletter_notice'] = ['type' => 'success', 'message' => 'Bạn đã đăng ký nhận bản tin thành công.'];
} catch (PDOException $exception) {
    $_SESSION['newsletter_notice'] = ['type' => 'warning', 'message' => 'Email này đã đăng ký nhận bản tin hoặc hiện chưa thể lưu đăng ký.'];
}

header('Location: index.php#newsletter');
exit;
