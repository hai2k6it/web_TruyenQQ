<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/catalog_search.php';

$headerCategories = [];
try {
    $headerCategories = $pdo->query('SELECT category_id, name, slug FROM categories ORDER BY name')->fetchAll();
} catch (PDOException $exception) {
    $headerCategories = [];
}

$headerEscape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
if (isset($_SESSION['user'])) {
    active_session_user_id($pdo);
}
$currentUser = $_SESSION['user'] ?? null;
$headerAvatarPath = '';
if (is_array($currentUser) && !empty($currentUser['user_id'])) {
    try {
        $avatarQuery = $pdo->prepare('SELECT avatar_path FROM users WHERE user_id=:id');
        $avatarQuery->execute([':id' => (int) $currentUser['user_id']]);
        $headerAvatarPath = (string) ($avatarQuery->fetchColumn() ?: '');
    } catch (PDOException $exception) { $headerAvatarPath = ''; }
}
$headerCartCount = is_array($_SESSION['cart'] ?? null) ? array_sum(array_map('intval', $_SESSION['cart'])) : 0;
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$projectRoot = realpath(dirname(__DIR__));
$appBasePath = '';
if ($documentRoot !== false && $projectRoot !== false && str_starts_with($projectRoot, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
    $appBasePath = '/' . trim(str_replace(DIRECTORY_SEPARATOR, '/', substr($projectRoot, strlen($documentRoot))), '/');
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9d174f">
    <title><?= isset($pageTitle) ? $headerEscape($pageTitle) . ' | SmartBook' : 'SmartBook | Sách và truyện tranh' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= $headerEscape($appBasePath) ?>/assets/css/site.css?v=storefront-20261202-conversation" rel="stylesheet">
    <script>try{const savedTheme=localStorage.getItem('smartbook-theme');document.documentElement.dataset.theme=savedTheme==='light'||savedTheme==='dark'?savedTheme:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}catch(e){}</script>
</head>
<body class="site-body">
<div class="page-transition" aria-hidden="true"><span class="transition-mark">SMARTBOOK</span></div>
<div class="electric-frame" aria-hidden="true"><span class="electric-bolt bolt-top-left"></span><span class="electric-bolt bolt-left-low"></span><span class="electric-bolt bolt-top-right"></span><span class="electric-bolt bolt-right-low"></span></div>
<header class="slime-site-header">
    <span class="header-led-track" aria-hidden="true">
        <span class="header-led header-led-top"></span>
        <span class="header-led header-led-right"></span>
        <span class="header-led header-led-bottom"></span>
        <span class="header-led header-led-left"></span>
    </span>
    <div class="slime-promo-strip">
        <div class="promo-video-frame" aria-hidden="true">
            <iframe src="https://www.youtube-nocookie.com/embed/9QyiEgv33z4?autoplay=1&amp;mute=1&amp;controls=0&amp;loop=1&amp;playlist=9QyiEgv33z4&amp;playsinline=1&amp;rel=0&amp;modestbranding=1&amp;iv_load_policy=3&amp;disablekb=1&amp;fs=0" title="Black Clover Official Trailer 3 – video banner không tiếng" allow="autoplay; encrypted-media" referrerpolicy="strict-origin-when-cross-origin" loading="eager" tabindex="-1"></iframe>
        </div>
        <div class="container slime-promo-content">
            <span class="slime-promo-orb" aria-hidden="true"><i class="fa-solid fa-wand-sparkles"></i></span>
            <div><strong>MA THUẬT HẮC ÁM THỨC TỈNH</strong><small>MANGA · DARK FANTASY · ACTION</small></div>
            <a href="<?= $headerEscape($appBasePath) ?>/index.php?category=fantasy-phieu-luu"><span>KHÁM PHÁ NGAY</span><i class="fa-solid fa-arrow-right"></i></a>
        </div>
    </div>
    <div class="slime-header-main">
        <div class="container slime-header-grid">
            <a class="slime-brand" href="<?= $headerEscape($appBasePath) ?>/index.php" aria-label="SmartBook trang chủ">
                <span class="slime-brand-core" aria-hidden="true"><i class="fa-solid fa-book-open"></i></span>
                <span class="slime-brand-copy"><strong>SMARTBOOK</strong><small>BOOKS · MANGA · LIGHT NOVEL</small></span>
            </a>
            <div class="dropdown slime-category-picker">
                <button class="slime-icon-action" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mở danh mục"><i class="fa-solid fa-border-all"></i><span>Thể loại</span></button>
                <ul class="dropdown-menu slime-category-menu">
                    <?php foreach ($headerCategories as $category): ?>
                        <li><a class="dropdown-item" href="<?= $headerEscape($appBasePath) ?>/index.php?category=<?= rawurlencode((string) $category['slug']) ?>"><?= $headerEscape($category['name']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <form class="slime-search" action="<?= $headerEscape($appBasePath) ?>/index.php" method="get" role="search" autocomplete="off">
                <label class="visually-hidden" for="siteBookSearch">Tìm sách và truyện</label>
                <input id="siteBookSearch" type="search" name="q" maxlength="160" placeholder="Tìm tên truyện, thể loại, tác giả..." value="<?= $headerEscape(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>" data-keywords="<?= $headerEscape(json_encode(array_values(discoveryKeywordProfiles()), JSON_UNESCAPED_UNICODE)) ?>" aria-controls="bookSearchSuggestions" aria-expanded="false">
                <button type="submit" aria-label="Tìm kiếm"><i class="fa-solid fa-magnifying-glass"></i></button>
                <div id="bookSearchSuggestions" class="book-search-suggestions" role="listbox" hidden></div>
            </form>
            <div class="slime-header-actions">
                <button class="slime-icon-action theme-toggle" type="button" aria-label="Chuyển giao diện sáng tối" title="Chuyển giao diện sáng tối"><i class="fa-solid fa-moon" data-theme-icon></i><span class="visually-hidden">Giao diện</span></button>
                <a class="slime-icon-action slime-cart-action" href="<?= $headerEscape($appBasePath) ?>/cart.php" aria-label="Giỏ hàng, <?= $headerCartCount ?> sản phẩm"><span class="slime-action-icon"><i class="fa-solid fa-cart-shopping"></i><?php if ($headerCartCount > 0): ?><b><?= $headerCartCount ?></b><?php endif; ?></span><span>Giỏ hàng</span></a>
                <?php if ($currentUser): ?>
                    <?php $accountUrl = in_array($currentUser['role'] ?? '', ['owner', 'manager', 'staff'], true) ? '/admin/index.php' : '/profile.php'; ?>
                    <a class="slime-icon-action account-action" aria-label="Tài khoản" href="<?= $headerEscape($appBasePath . $accountUrl) ?>"><?php if ($headerAvatarPath !== ''): ?><img class="header-avatar" src="<?= $headerEscape($appBasePath . '/' . $headerAvatarPath) ?>" alt=""><?php else: ?><i class="fa-regular fa-user"></i><?php endif; ?><span><?= $headerEscape($currentUser['fullname'] ?? 'Tài khoản') ?></span></a>
                    <form class="m-0" method="post" action="<?= $headerEscape($appBasePath) ?>/logout.php"><input type="hidden" name="csrf_token" value="<?= $headerEscape($_SESSION['csrf_token']) ?>"><button class="slime-login-link" type="submit">Đăng xuất</button></form>
                <?php else: ?>
                    <a class="slime-icon-action" aria-label="Đăng nhập" href="<?= $headerEscape($appBasePath) ?>/login.php"><i class="fa-regular fa-user"></i><span>Tài khoản</span></a>
                    <a class="slime-login-link" href="<?= $headerEscape($appBasePath) ?>/register.php">Đăng ký</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <nav class="navbar navbar-expand-lg navbar-dark site-navbar slime-site-navbar">
        <div class="container">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Mở menu"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="mainNavigation">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php"><i class="fa-solid fa-house me-1"></i>Trang chủ</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php?category=truyen-tuoi-moi-lon">Tuổi học trò</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php?category=truyen-lang-man">Tình cảm</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php?category=truyen-tranh">Manga</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php?category=fantasy-phieu-luu">Fantasy & Phiêu lưu</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= $headerEscape($appBasePath) ?>/index.php?category=truyen-kinh-di">Kinh dị</a></li>
                </ul>
                <a class="slime-nav-sparkle text-decoration-none" href="<?= $headerEscape($appBasePath) ?>/index.php#mood-finder"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Tìm cuốn truyện hợp gu</a>
            </div>
        </div>
    </nav>
</header>
<script defer src="<?= $headerEscape($appBasePath) ?>/assets/js/search-suggestions.js?v=discovery-keywords"></script>
<main class="container py-4">
<?php if (!empty($_SESSION['logout_retry'])): ?>
    <?php unset($_SESSION['logout_retry']); ?>
    <p class="alert alert-warning" role="status">Yêu cầu đăng xuất đã hết hiệu lực. Bạn có thể bấm Đăng xuất lại trên thanh đầu trang.</p>
<?php endif; ?>
