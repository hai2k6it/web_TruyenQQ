<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ khởi tạo tài khoản chủ từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';

if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner'")->fetchColumn() > 0) {
    fwrite(STDOUT, "An owner account already exists. No account was created.\n");
    exit;
}

$email = 'owner@smartbook.local';
$emailCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
$emailCheck->execute([':email' => $email]);
if ((int) $emailCheck->fetchColumn() > 0) {
    $email = 'owner-' . bin2hex(random_bytes(4)) . '@smartbook.local';
}

$password = 'Sb!' . bin2hex(random_bytes(8));
$insert = $pdo->prepare("INSERT INTO users (fullname, email, [password], role) OUTPUT INSERTED.user_id VALUES (:fullname, :email, :password, 'owner')");
$insert->execute([
    ':fullname' => 'Chủ cửa hàng',
    ':email' => $email,
    ':password' => password_hash($password, PASSWORD_DEFAULT),
]);
$userId = (int) $insert->fetchColumn();
fwrite(STDOUT, "Owner account created.\nID: {$userId}\nEmail: {$email}\nPassword: {$password}\n");
