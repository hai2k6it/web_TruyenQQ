<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner','manager']);
$errors=[]; $notice=(string)($_SESSION['admin_notice']??''); unset($_SESSION['admin_notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!is_string($_POST['csrf_token']??null)||!hash_equals((string)$_SESSION['csrf_token'],$_POST['csrf_token'])){http_response_code(400);exit('Yêu cầu không hợp lệ.');}
    $id=filter_var($_POST['review_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $status=(string)($_POST['status']??'');
    if(!$id||!in_array($status,['visible','hidden'],true)) $errors[]='Thông tin kiểm duyệt không hợp lệ.';
    else try{$save=$pdo->prepare('UPDATE product_reviews SET status=:status,moderated_at=SYSDATETIME(),moderated_by=:actor WHERE review_id=:id');$save->execute([':status'=>$status,':actor'=>(int)$_SESSION['user']['user_id'],':id'=>$id]);write_audit_log('review_moderated','review',(int)$id,['status'=>$status]);$_SESSION['admin_notice']='Đã cập nhật trạng thái đánh giá.';header('Location: reviews.php');exit;}catch(Throwable $e){$errors[]='Không thể cập nhật đánh giá. Hãy chạy migration trước.';}
}
$reviews=$pdo->query('SELECT r.review_id,r.rating,r.comment,r.status,r.created_at,u.fullname,p.title FROM product_reviews r INNER JOIN users u ON u.user_id=r.user_id INNER JOIN products p ON p.product_id=r.product_id ORDER BY CASE WHEN r.status=\'pending\' THEN 0 ELSE 1 END,r.created_at DESC OFFSET 0 ROWS FETCH NEXT 200 ROWS ONLY')->fetchAll();
$pageTitle='Kiểm duyệt đánh giá';require __DIR__.'/../includes/header.php';$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
?>
<h1 class="h3 mb-3">Kiểm duyệt đánh giá</h1><nav class="nav nav-pills gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link" href="orders.php">Đơn hàng</a><a class="nav-link active" href="reviews.php">Đánh giá</a><a class="nav-link" href="audit.php">Nhật ký</a></nav>
<?php if($notice!==''):?><div class="alert alert-success"><?=$e($notice)?></div><?php endif;?><?php foreach($errors as $error):?><div class="alert alert-danger"><?=$e($error)?></div><?php endforeach;?>
<?php if(!$reviews):?><div class="bg-white rounded p-4">Chưa có đánh giá.</div><?php else:?><div class="d-grid gap-3"><?php foreach($reviews as $review):?><article class="bg-white rounded p-3 shadow-sm"><div class="d-flex justify-content-between"><strong><?=$e($review['title'])?></strong><span><?=$e($review['fullname'])?> · <?=$e($review['created_at'])?></span></div><div class="text-warning"><?=str_repeat('★',(int)$review['rating'])?><?=str_repeat('☆',5-(int)$review['rating'])?></div><p class="my-2" style="white-space:pre-line"><?=$e($review['comment'])?></p><span class="badge text-bg-secondary"><?=$e($review['status'])?></span><form method="post" class="d-inline-flex gap-2 ms-2"><input type="hidden" name="csrf_token" value="<?=$e($_SESSION['csrf_token'])?>"><input type="hidden" name="review_id" value="<?=(int)$review['review_id']?>"><button class="btn btn-sm btn-success" name="status" value="visible">Duyệt / hiển thị</button><button class="btn btn-sm btn-outline-danger" name="status" value="hidden">Ẩn</button></form></article><?php endforeach;?></div><?php endif;?>
<?php require __DIR__.'/../includes/footer.php'; ?>
