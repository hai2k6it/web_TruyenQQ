<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/recommendations.php';

$adminRole = (string) ($_SESSION['user']['role'] ?? '');
$adminRoleLabels = [
    'owner' => 'Chủ cửa hàng',
    'manager' => 'Quản lý',
    'staff' => 'Nhân viên',
    'customer' => 'Khách hàng',
];

function require_admin_roles(array $allowedRoles): void
{
    global $adminRole, $pdo;
    $userId = active_session_user_id($pdo);
    if (!$userId) {
        header('Location: ../login.php');
        exit;
    }
    if ($userId) {
        $statement = $pdo->prepare('SELECT role, is_active FROM users WHERE user_id = :id');
        $statement->execute([':id' => $userId]);
        $current = $statement->fetch();
        if (!$current || !(bool) $current['is_active']) {
            unset($_SESSION['user']);
            header('Location: ../login.php');
            exit;
        }
        $adminRole = (string) $current['role'];
        $_SESSION['user']['role'] = $adminRole;
    }
    if (!in_array($adminRole, $allowedRoles, true)) {
        http_response_code(403);
        exit('Tài khoản của bạn không có quyền truy cập chức năng này.');
    }
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/db.php';

function write_audit_log(string $action, string $entityType, ?int $entityId = null, array $details = []): void
{
    global $pdo;
    $statement = $pdo->prepare('INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, details, ip_address) VALUES (:actor, :action, :entity_type, :entity_id, :details, :ip)');
    $statement->execute([
        ':actor' => $_SESSION['user']['user_id'] ?? null,
        ':action' => $action,
        ':entity_type' => $entityType,
        ':entity_id' => $entityId,
        ':details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ':ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
    ]);
}

function invalidate_recommendation_cache(): void
{
    $cacheRoot = recommendationCacheDirectory();
    foreach (glob($cacheRoot . DIRECTORY_SEPARATOR . '*.json') ?: [] as $cacheFile) {
        if (is_file($cacheFile)) @unlink($cacheFile);
    }
}
