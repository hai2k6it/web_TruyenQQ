<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/db.php';
$userId = active_session_user_id($pdo);
if (!$userId) { header('Location: login.php'); exit; }
$errors = [];
$notice = '';
$statement = $pdo->prepare('SELECT fullname,email,phone,shipping_address,avatar_path FROM users WHERE user_id=:id');
$statement->execute([':id' => $userId]);
$user = $statement->fetch();
if (!$user) { $_SESSION = []; header('Location: login.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token'])) { http_response_code(400); exit('Yêu cầu không hợp lệ.'); }
    $action = (string) ($_POST['action'] ?? 'profile');
    if ($action === 'avatar') {
        $upload = $_FILES['avatar'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Hãy chọn một ảnh JPG, PNG hoặc WebP nhỏ hơn 3 MB.';
        } elseif ((int) $upload['size'] > 3 * 1024 * 1024 || !is_uploaded_file((string) $upload['tmp_name'])) {
            $errors[] = 'Ảnh đại diện phải nhỏ hơn 3 MB.';
        } else {
            $imageInfo = @getimagesize((string) $upload['tmp_name']);
            $mime = is_array($imageInfo) ? (string) ($imageInfo['mime'] ?? '') : '';
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensions[$mime])) {
                $errors[] = 'Định dạng ảnh không được hỗ trợ. Hãy dùng JPG, PNG hoặc WebP.';
            } else {
                $directory = dirname(__DIR__, 2) . '/assets/user-avatars';
                if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                    $errors[] = 'Không thể lưu ảnh lúc này.';
                } else {
                    $filename = bin2hex(random_bytes(20)) . '.' . $extensions[$mime];
                    if (!move_uploaded_file((string) $upload['tmp_name'], $directory . '/' . $filename)) {
                        $errors[] = 'Không thể lưu ảnh lúc này.';
                    } else {
                        $avatarPath = 'assets/user-avatars/' . $filename;
                        $save = $pdo->prepare('UPDATE users SET avatar_path=:avatar WHERE user_id=:id');
                        $save->execute([':avatar' => $avatarPath, ':id' => $userId]);
                        if (!empty($user['avatar_path'])) {
                            $oldPath = dirname(__DIR__, 2) . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $user['avatar_path']);
                            if (str_starts_with(realpath(dirname($oldPath)) ?: '', realpath($directory) ?: '')) @unlink($oldPath);
                        }
                        $notice = 'Đã cập nhật ảnh đại diện.';
                        $statement->execute([':id' => $userId]); $user = $statement->fetch();
                    }
                }
            }
        }
    } elseif ($action === 'profile') {
        $fullname = trim((string) ($_POST['fullname'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $address = trim((string) ($_POST['shipping_address'] ?? ''));
        if ($fullname === '' || mb_strlen($fullname) > 120) $errors[] = 'Họ tên phải có từ 1 đến 120 ký tự.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) $errors[] = 'Email không hợp lệ.';
        if (mb_strlen($phone) > 30 || ($phone !== '' && !preg_match('/^[0-9+(). -]{7,30}$/', $phone))) $errors[] = 'Số điện thoại không hợp lệ.';
        if (mb_strlen($address) > 500) $errors[] = 'Địa chỉ tối đa 500 ký tự.';
        if ($errors === []) {
            try {
                $save = $pdo->prepare('UPDATE users SET fullname=:fullname,email=:email,phone=:phone,shipping_address=:address WHERE user_id=:id');
                $save->execute([':fullname'=>$fullname,':email'=>$email,':phone'=>$phone !== '' ? $phone : null,':address'=>$address !== '' ? $address : null,':id'=>$userId]);
                $_SESSION['user']['fullname'] = $fullname;
                $_SESSION['user']['email'] = $email;
                $notice = 'Đã cập nhật thông tin tài khoản.';
                $statement->execute([':id'=>$userId]); $user = $statement->fetch();
            } catch (PDOException $exception) { $errors[] = 'Email này có thể đã được tài khoản khác sử dụng.'; }
        }
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $check = $pdo->prepare('SELECT "password" FROM users WHERE user_id=:id'); $check->execute([':id'=>$userId]);
        $hash = (string) $check->fetchColumn();
        if (!password_verify($current, $hash)) $errors[] = 'Mật khẩu hiện tại chưa chính xác.';
        if (mb_strlen($new, 'UTF-8') < 10 || strlen($new) > 72 || str_contains($new, "\0")) $errors[] = 'Mật khẩu mới cần ít nhất 10 ký tự và tối đa 72 byte.';
        if (!hash_equals($new, $confirm)) $errors[] = 'Mật khẩu xác nhận không khớp.';
        if ($errors === []) {
            $update = $pdo->prepare('UPDATE users SET "password"=:password WHERE user_id=:id AND "password"=:previous');
            $updatedHash = password_hash($new, PASSWORD_DEFAULT);
            $update->execute([':password'=>$updatedHash, ':id'=>$userId, ':previous'=>$hash]);
            if ($update->rowCount() === 1) {
                $_SESSION['user']['password_proof'] = hash('sha256', $updatedHash);
                session_regenerate_id(true); $_SESSION['csrf_token']=bin2hex(random_bytes(32));
                $notice = 'Đã đổi mật khẩu thành công.';
            } else {
                $errors[] = 'Mật khẩu vừa được thay đổi. Hãy đăng nhập lại.';
            }
        }
    }
}
$pageTitle='Tài khoản của tôi'; require dirname(__DIR__, 2).'/includes/header.php';
$escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
?>
<h1 class="h3 mb-4">Tài khoản của tôi</h1>
<?php if($notice!==''):?><div class="alert alert-success"><?=$escape($notice)?></div><?php endif;?>
<?php foreach($errors as $error):?><div class="alert alert-danger"><?=$escape($error)?></div><?php endforeach;?>
<section class="profile-avatar-card mb-4"><div class="profile-avatar-preview"><?php if(!empty($user['avatar_path'])):?><img src="<?=$escape('../'.$user['avatar_path'])?>" alt="Ảnh đại diện của <?=$escape($user['fullname'])?>"><?php else:?><i class="fa-regular fa-user" aria-hidden="true"></i><?php endif;?></div><div class="flex-grow-1"><h2 class="h5 mb-1">Ảnh đại diện</h2><p class="text-muted mb-3">JPG, PNG hoặc WebP · tối đa 3 MB</p><form method="post" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center"><input type="hidden" name="csrf_token" value="<?=$escape($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="avatar"><input class="form-control" style="max-width:320px" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required><button class="btn btn-outline-primary">Tải ảnh lên</button></form></div></section>
<div class="row g-4"><div class="col-lg-7"><section class="bg-white rounded-3 shadow-sm p-4"><h2 class="h5">Thông tin giao hàng</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=$escape($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="profile"><label class="form-label" for="fullname">Họ tên</label><input class="form-control mb-3" id="fullname" name="fullname" maxlength="120" required value="<?=$escape($_POST['fullname']??$user['fullname'])?>"><label class="form-label" for="email">Email</label><input class="form-control mb-3" id="email" name="email" type="email" maxlength="255" required value="<?=$escape($_POST['email']??$user['email'])?>"><label class="form-label" for="phone">Số điện thoại</label><input class="form-control mb-3" id="phone" name="phone" maxlength="30" value="<?=$escape($_POST['phone']??$user['phone'])?>"><label class="form-label" for="shipping_address">Địa chỉ mặc định</label><textarea class="form-control mb-3" id="shipping_address" name="shipping_address" maxlength="500" rows="3"><?=$escape($_POST['shipping_address']??$user['shipping_address'])?></textarea><button class="btn btn-primary">Lưu thông tin</button></form></section></div>
<div class="col-lg-5"><section class="bg-white rounded-3 shadow-sm p-4"><h2 class="h5">Đổi mật khẩu</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=$escape($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="password"><label class="form-label" for="current_password">Mật khẩu hiện tại</label><input class="form-control mb-3" id="current_password" name="current_password" type="password" autocomplete="current-password" required><label class="form-label" for="new_password">Mật khẩu mới (ít nhất 10 ký tự)</label><input class="form-control mb-3" id="new_password" name="new_password" type="password" minlength="10" autocomplete="new-password" required><label class="form-label" for="confirm_password">Nhập lại mật khẩu mới</label><input class="form-control mb-3" id="confirm_password" name="confirm_password" type="password" minlength="10" autocomplete="new-password" required><button class="btn btn-outline-primary">Đổi mật khẩu</button></form></section><a class="btn btn-link mt-2" href="my_orders.php">Xem đơn hàng</a></div></div>
<?php require dirname(__DIR__, 2).'/includes/footer.php'; ?>
