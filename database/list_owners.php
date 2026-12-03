<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy từ dòng lệnh.\n");
}

require_once __DIR__ . '/../includes/db.php';
$owners = $pdo->query("SELECT user_id, fullname, email, role FROM users WHERE role = 'owner' ORDER BY user_id")->fetchAll();
if ($owners === []) {
    fwrite(STDOUT, "NO_OWNER_ACCOUNT\n");
} else {
    foreach ($owners as $owner) {
        fwrite(STDOUT, implode('|', [$owner['user_id'], $owner['fullname'], $owner['email'], $owner['role']]) . "\n");
    }
}
