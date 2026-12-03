<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !is_string($_POST['csrf_token'] ?? null)
    || !hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(405);
    exit('Yêu cầu đăng xuất không hợp lệ.');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $parameters = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $parameters['path'], $parameters['domain'], $parameters['secure'], $parameters['httponly']);
}
session_destroy();
header('Location: index.php');
exit;
