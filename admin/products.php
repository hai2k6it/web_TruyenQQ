<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner', 'manager', 'staff']);

$errors = [];
$notice = (string) ($_SESSION['admin_notice'] ?? '');
unset($_SESSION['admin_notice']);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = null;
if ($editId) {
    $editStatement = $pdo->prepare('SELECT product_id, category_id, title, author, description, tags, price, stock, image_url, status FROM products WHERE product_id = :id');
    $editStatement->execute([':id' => $editId]);
    $editing = $editStatement->fetch() ?: null;
}
$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ.');
    }
    $action = (string) ($_POST['action'] ?? 'save');
    $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($action === 'hide' && $id) {
        $hide = $pdo->prepare("UPDATE products SET status = 'hidden' WHERE product_id = :id");
        $hide->execute([':id' => $id]);
        invalidate_recommendation_cache();
        write_audit_log('product_soft_deleted', 'product', (int) $id);
        $_SESSION['admin_notice'] = 'Đã ẩn sản phẩm khỏi cửa hàng.';
        header('Location: products.php');
        exit;
    }

    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $title = trim((string) ($_POST['title'] ?? ''));
    $author = trim((string) ($_POST['author'] ?? '')) ?: 'Đang cập nhật';
    $description = trim((string) ($_POST['description'] ?? ''));
    $tags = trim((string) ($_POST['tags'] ?? ''));
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $status = (string) ($_POST['status'] ?? 'active');
    if (!$categoryId) $errors[] = 'Hãy chọn danh mục hợp lệ.';
    if ($title === '' || mb_strlen($title) > 255) $errors[] = 'Tên sản phẩm không được trống và tối đa 255 ký tự.';
    if (mb_strlen($author) > 100) $errors[] = 'Tên tác giả tối đa 100 ký tự.';
    if ($price === false) $errors[] = 'Giá phải là số nguyên không âm.';
    if ($stock === false) $errors[] = 'Tồn kho phải là số nguyên không âm.';
    if (!in_array($status, ['active', 'hidden'], true)) $errors[] = 'Trạng thái sản phẩm không hợp lệ.';

    $imageName = (string) ($_POST['current_image'] ?? '');
    $upload = $_FILES['image'] ?? null;
    if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) || $upload['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Ảnh tải lên bị lỗi hoặc vượt quá 2 MB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']) ?: '';
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensions[$mime])) {
                $errors[] = 'Ảnh chỉ hỗ trợ định dạng JPG, PNG hoặc WebP.';
            } else {
                $imageName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                $imageDestination = dirname(__DIR__) . '/assets/images/' . $imageName;
                if (!move_uploaded_file($upload['tmp_name'], $imageDestination)) {
                    $errors[] = 'Không thể lưu ảnh vào thư mục assets/images.';
                }
            }
        }
    }

    if ($errors === []) {
        try {
            $values = [':category_id' => $categoryId, ':title' => $title, ':author' => $author, ':description' => $description, ':tags' => $tags, ':price' => $price, ':stock' => $stock, ':image_url' => $imageName !== '' ? $imageName : null, ':status' => $status];
            if ($id) {
                $values[':id'] = $id;
                $save = $pdo->prepare('UPDATE products SET category_id = :category_id, title = :title, author = :author, description = :description, tags = :tags, price = :price, stock = :stock, image_url = :image_url, status = :status WHERE product_id = :id');
            } else {
                $save = $pdo->prepare('INSERT INTO products (category_id, title, author, description, tags, price, stock, image_url, status) VALUES (:category_id, :title, :author, :description, :tags, :price, :stock, :image_url, :status) RETURNING product_id');
            }
            $save->execute($values);
            invalidate_recommendation_cache();
            $savedId = $id ? (int) $id : (int) $save->fetchColumn();
            write_audit_log($id ? 'product_updated' : 'product_created', 'product', $savedId ?: null, ['price' => (int) $price, 'stock' => (int) $stock, 'status' => $status]);
            $_SESSION['admin_notice'] = 'Đã lưu sản phẩm.';
            header('Location: products.php');
            exit;
        } catch (PDOException $exception) {
            $errors[] = 'Không thể lưu sản phẩm. Hãy kiểm tra lại thông tin và danh mục.';
        }
    }
}

$products = $pdo->query('SELECT p.product_id, p.title, p.author, p.price, p.stock, p.image_url, p.status, c.name AS category_name FROM products p INNER JOIN categories c ON c.category_id = p.category_id ORDER BY p.created_at DESC, p.product_id DESC OFFSET 0 ROWS FETCH NEXT 200 ROWS ONLY')->fetchAll();
$pageTitle = 'Quản lý sản phẩm';
require __DIR__ . '/../includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<h1 class="h3 mb-3">Quản lý sản phẩm</h1>
<nav class="nav nav-pills flex-wrap gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link active" href="products.php">Sản phẩm</a><?php if (in_array($adminRole, ['owner', 'manager'], true)): ?><a class="nav-link" href="categories.php">Danh mục</a><?php endif; ?><a class="nav-link" href="orders.php">Đơn hàng</a><?php if ($adminRole === 'owner'): ?><a class="nav-link" href="users.php">Tài khoản & phân quyền</a><?php endif; ?></nav>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $escape($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<section class="bg-white rounded-3 p-3 p-md-4 shadow-sm mb-4"><h2 class="h5 mb-3"><?= $editing ? 'Sửa sản phẩm' : 'Thêm sản phẩm' ?></h2>
    <?php if ($categories === []): ?><div class="alert alert-warning mb-0">Hãy tạo danh mục trước khi thêm sản phẩm.</div><?php else: ?>
    <form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="save">
        <?php if ($editing): ?><input type="hidden" name="product_id" value="<?= (int) $editing['product_id'] ?>"><input type="hidden" name="current_image" value="<?= $escape($_POST['current_image'] ?? $editing['image_url']) ?>"><?php endif; ?>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="title">Tên sản phẩm</label><input class="form-control" id="title" name="title" maxlength="255" required value="<?= $escape($_POST['title'] ?? $editing['title'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="category_id">Danh mục</label><select class="form-select" id="category_id" name="category_id" required><option value="">Chọn danh mục</option><?php foreach ($categories as $category): ?><?php $selectedCategory = $_POST['category_id'] ?? $editing['category_id'] ?? ''; ?><option value="<?= (int) $category['category_id'] ?>" <?= (string) $selectedCategory === (string) $category['category_id'] ? 'selected' : '' ?>><?= $escape($category['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label" for="author">Tác giả</label><input class="form-control" id="author" name="author" maxlength="100" value="<?= $escape($_POST['author'] ?? $editing['author'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="price">Giá (VNĐ)</label><input class="form-control" id="price" name="price" type="number" min="0" required value="<?= $escape($_POST['price'] ?? $editing['price'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="stock">Tồn kho</label><input class="form-control" id="stock" name="stock" type="number" min="0" required value="<?= $escape($_POST['stock'] ?? $editing['stock'] ?? '0') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="status">Trạng thái</label><?php $selectedStatus = $_POST['status'] ?? $editing['status'] ?? 'active'; ?><select class="form-select" id="status" name="status"><option value="active" <?= $selectedStatus === 'active' ? 'selected' : '' ?>>Đang bán</option><option value="hidden" <?= $selectedStatus === 'hidden' ? 'selected' : '' ?>>Đang ẩn</option></select></div>
            <div class="col-md-3"><label class="form-label" for="image">Ảnh bìa</label><input class="form-control" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG hoặc WebP, tối đa 2 MB.</div></div>
            <div class="col-md-6"><label class="form-label" for="tags">Tags cho AI</label><input class="form-control" id="tags" name="tags" maxlength="255" value="<?= $escape($_POST['tags'] ?? $editing['tags'] ?? '') ?>"></div>
            <div class="col-12"><label class="form-label" for="description">Mô tả</label><textarea class="form-control" id="description" name="description" rows="4"><?= $escape($_POST['description'] ?? $editing['description'] ?? '') ?></textarea></div>
        </div><div class="mt-3"><button class="btn btn-primary" type="submit">Lưu sản phẩm</button><?php if ($editing): ?> <a class="btn btn-outline-secondary" href="products.php">Hủy</a><?php endif; ?></div>
    </form><?php endif; ?>
</section>
<section class="bg-white rounded-3 p-3 shadow-sm"><h2 class="h5 mb-3">Danh sách sản phẩm</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Giá</th><th>Tồn kho</th><th>Trạng thái</th><th></th></tr></thead><tbody>
<?php foreach ($products as $product): ?><tr><td><?= $escape($product['title']) ?><div class="small text-secondary"><?= $escape($product['author']) ?></div></td><td><?= $escape($product['category_name']) ?></td><td><?= number_format((int) $product['price'], 0, ',', '.') ?> đ</td><td><?= (int) $product['stock'] ?></td><td><?= $product['status'] === 'active' ? 'Đang bán' : 'Đang ẩn' ?></td><td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="products.php?edit=<?= (int) $product['product_id'] ?>">Sửa</a><?php if ($product['status'] === 'active'): ?> <form method="post" class="d-inline" onsubmit="return confirm('Ẩn sản phẩm này khỏi cửa hàng?')"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="hide"><input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Ẩn</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
