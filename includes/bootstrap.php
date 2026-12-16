<?php
declare(strict_types=1);

// Shared secure session setup. Load before any session_start() in page handlers.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => getenv('RENDER') === 'true'
            || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
}

function active_session_user_id(PDO $pdo): int
{
    $userId = filter_var($_SESSION['user']['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$userId) return 0;
    $statement = $pdo->prepare('SELECT is_active, "password" FROM users WHERE user_id=:id');
    $statement->execute([':id'=>$userId]);
    $user = $statement->fetch();
    $proof = $_SESSION['user']['password_proof'] ?? null;
    if (!$user || !(bool) $user['is_active'] || !is_string($proof) || !hash_equals(hash('sha256', $user['password']), $proof)) {
        unset($_SESSION['user']);
        return 0;
    }
    return (int) $userId;
}
