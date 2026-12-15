<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_auth.php';
require_admin_roles(['owner', 'manager']);

$errors = [];
$notice = (string) ($_SESSION['admin_notice'] ?? '');
unset($_SESSION['admin_notice']);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = null;
if ($editId) {
    $editStatement = $pdo->prepare('SELECT category_id, name, slug FROM categories WHERE category_id = :id');
    $editStatement->execute([':id' => $editId]);
    $editing = $editStatement->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Yêu cầu không hợp lệ.');
    }
    $action = (string) ($_POST['action'] ?? 'save');
    $id = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($action === 'delete' && $id) {
        try {
            $delete = $pdo->prepare('DELETE FROM categories WHERE category_id = :id');
            $delete->execute([':id' => $id]);
            invalidate_recommendation_cache();
            write_audit_log('category_deleted', 'category', (int) $id);
            $_SESSION['admin_notice'] = 'Đã xóa danh mục.';
            header('Location: categories.php');
            exit;
        } catch (PDOException $exception) {
            $errors[] = 'Danh mục đang được sản phẩm sử dụng nên không thể xóa.';
        }
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Tên danh mục không được để trống và tối đa 100 ký tự.';
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 100) {
            $errors[] = 'Slug chỉ gồm chữ thường không dấu, số và dấu gạch ngang.';
        }
        if ($errors === []) {
            try {
                if ($id) {
                    $save = $pdo->prepare('UPDATE categories SET name = :name, slug = :slug WHERE category_id = :id');
                    $save->execute([':name' => $name, ':slug' => $slug, ':id' => $id]);
                    invalidate_recommendation_cache();
                    write_audit_log('category_updated', 'category', (int) $id);
                } else {
                    $save = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (:name, :slug) RETURNING category_id');
                    $save->execute([':name' => $name, ':slug' => $slug]);
                    $newCategoryId = (int) $save->fetchColumn();
                    invalidate_recommendation_cache();
                    write_audit_log('category_created', 'category', $newCategoryId);
                }
                $_SESSION['admin_notice'] = 'Đã lưu danh mục.';
                header('Location: categories.php');
                exit;
            } catch (PDOException $exception) {
                $errors[] = 'Không thể lưu danh mục. Hãy kiểm tra slug có bị trùng không.';
            }
        }
    }
}

$categories = $pdo->query('SELECT c.category_id, c.name, c.slug, COUNT(p.product_id) AS product_count FROM categories c LEFT JOIN products p ON p.category_id = c.category_id GROUP BY c.category_id, c.name, c.slug ORDER BY c.name')->fetchAll();
$pageTitle = 'Quản lý danh mục';
require __DIR__ . '/../includes/header.php';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<h1 class="h3 mb-3">Quản lý danh mục</h1>
<nav class="nav nav-pills flex-wrap gap-2 mb-4"><a class="nav-link" href="index.php">Tổng quan</a><a class="nav-link" href="products.php">Sản phẩm</a><a class="nav-link active" href="categories.php">Danh mục</a><a class="nav-link" href="orders.php">Đơn hàng</a><?php if ($adminRole === 'owner'): ?><a class="nav-link" href="users.php">Tài khoản & phân quyền</a><?php endif; ?></nav>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $escape($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endforeach; ?>
<div class="row g-4"><div class="col-lg-4"><form method="post" class="bg-white rounded-3 p-4 shadow-sm"><h2 class="h5 mb-3"><?= $editing ? 'Sửa danh mục' : 'Thêm danh mục' ?></h2>
    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><?php if ($editing): ?><input type="hidden" name="category_id" value="<?= (int) $editing['category_id'] ?>"><?php endif; ?>
    <div class="mb-3"><label class="form-label" for="name">Tên danh mục</label><input class="form-control" id="name" name="name" maxlength="100" required value="<?= $escape($_POST['name'] ?? $editing['name'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="slug">Slug</label><input class="form-control" id="slug" name="slug" maxlength="100" required value="<?= $escape($_POST['slug'] ?? $editing['slug'] ?? '') ?>"><div class="form-text">Ví dụ: sach-cntt</div></div>
    <button class="btn btn-primary" type="submit">Lưu danh mục</button><?php if ($editing): ?> <a class="btn btn-outline-secondary" href="categories.php">Hủy</a><?php endif; ?>
</form></div><div class="col-lg-8"><div class="bg-white rounded-3 p-3 shadow-sm table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Tên</th><th>Slug</th><th>Sản phẩm</th><th></th></tr></thead><tbody>
<?php foreach ($categories as $category): ?><tr><td><?= $escape($category['name']) ?></td><td><?= $escape($category['slug']) ?></td><td><?= (int) $category['product_count'] ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="categories.php?edit=<?= (int) $category['category_id'] ?>">Sửa</a> <form method="post" class="d-inline" onsubmit="return confirm('Xóa danh mục này?')"><input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="category_id" value="<?= (int) $category['category_id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Xóa</button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
