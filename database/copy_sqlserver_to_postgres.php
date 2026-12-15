<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ sao chép database từ dòng lệnh.\n");
}

if (getenv('SMARTBOOK_ALLOW_DATABASE_COPY') !== 'YES') {
    fwrite(STDERR, "Để xác nhận sao chép dữ liệu sang PostgreSQL, đặt SMARTBOOK_ALLOW_DATABASE_COPY=YES rồi chạy lại.\n");
    exit(2);
}

require_once __DIR__ . '/../includes/db.php'; // PostgreSQL destination

$sourceServer = getenv('SMARTBOOK_SOURCE_DB_SERVER') ?: 'localhost';
$sourceName = getenv('SMARTBOOK_SOURCE_DB_NAME') ?: 'smart_bookstore';
$sourceUser = getenv('SMARTBOOK_SOURCE_DB_USER');
$sourcePassword = getenv('SMARTBOOK_SOURCE_DB_PASSWORD');
$sourceDsn = 'sqlsrv:Server=' . $sourceServer . ';Database=' . $sourceName . ';TrustServerCertificate=1;LoginTimeout=10';

$tables = [
    'categories' => ['category_id','name','slug','created_at'],
    'users' => ['user_id','fullname','email','password','role','created_at','phone','shipping_address','avatar_path','is_active'],
    'products' => ['product_id','category_id','title','author','description','tags','price','stock','image_url','status','created_at'],
    'orders' => ['order_id','user_id','total_amount','status','created_at','recipient_name','recipient_phone','shipping_address','payment_method','sepay_virtual_account','sepay_transaction_id','bank_paid_at','transfer_reported_at','transfer_email_attempt_at','transfer_email_sent_at'],
    'order_items' => ['item_id','order_id','product_id','quantity','price'],
    'product_reviews' => ['review_id','product_id','user_id','order_id','rating','comment','status','created_at','moderated_at','moderated_by'],
    'audit_logs' => ['audit_id','actor_user_id','action','entity_type','entity_id','details','ip_address','created_at'],
    'newsletter_subscribers' => ['subscriber_id','fullname','email','interest','created_at'],
];
$requiredTables = ['categories','users','products','orders','order_items'];

try {
    $source = $sourceUser !== false && $sourceUser !== ''
        ? new PDO($sourceDsn, $sourceUser, $sourcePassword ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC])
        : new PDO($sourceDsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    foreach (array_keys($tables) as $table) {
        if ((int) $pdo->query('SELECT COUNT(*) FROM public.' . $table)->fetchColumn() !== 0) {
            throw new RuntimeException('Database PostgreSQL đích chưa trống; dừng sao chép để tránh ghi đè dữ liệu. Bảng có dữ liệu: ' . $table);
        }
    }

    $pdo->beginTransaction();
    $counts = [];
    foreach ($tables as $table => $columns) {
        $sourceExists = (bool) $source->query("SELECT OBJECT_ID('dbo." . $table . "', 'U')")->fetchColumn();
        if (!$sourceExists) {
            if (in_array($table, $requiredTables, true)) {
                throw new RuntimeException('Thiếu bảng bắt buộc trong SQL Server nguồn: dbo.' . $table);
            }
            $counts[$table] = 0;
            continue;
        }
        $select = $source->query('SELECT * FROM dbo.' . $table);
        $sourceColumns = [];
        for ($index = 0; $index < $select->columnCount(); $index++) {
            $metadata = $select->getColumnMeta($index);
            if (is_array($metadata) && isset($metadata['name'])) $sourceColumns[] = (string) $metadata['name'];
        }
        $copyColumns = array_values(array_intersect($columns, $sourceColumns));
        if ($copyColumns === []) throw new RuntimeException('Không đọc được cấu trúc bảng dbo.' . $table);
        $quotedColumns = implode(',', array_map(static fn (string $column): string => '"' . $column . '"', $copyColumns));
        $marks = implode(',', array_fill(0, count($copyColumns), '?'));
        $insert = $pdo->prepare('INSERT INTO public.' . $table . ' (' . $quotedColumns . ') VALUES (' . $marks . ')');
        $count = 0;
        while ($row = $select->fetch()) {
            if ($table === 'users' && ($row['role'] ?? null) === 'admin') $row['role'] = 'owner';
            $insert->execute(array_map(static fn (string $column) => $row[$column] ?? null, $copyColumns));
            $count++;
        }
        $counts[$table] = $count;
    }

    foreach ([
        'categories' => 'category_id', 'users' => 'user_id', 'products' => 'product_id',
        'orders' => 'order_id', 'order_items' => 'item_id', 'product_reviews' => 'review_id',
        'audit_logs' => 'audit_id', 'newsletter_subscribers' => 'subscriber_id',
    ] as $table => $column) {
        $sequence = $pdo->quote('public.' . $table);
        $sequenceColumn = $pdo->quote($column);
        $pdo->query("SELECT setval(pg_get_serial_sequence($sequence, $sequenceColumn), COALESCE((SELECT MAX(\"$column\") FROM public.$table), 1), EXISTS (SELECT 1 FROM public.$table))");
    }
    $pdo->commit();
    foreach ($counts as $table => $count) {
        fwrite(STDOUT, $table . ': ' . $count . " bản ghi đã sao chép\n");
    }
    fwrite(STDOUT, "Sao chép hoàn tất. Ảnh đại diện và ảnh bìa dạng tệp cần chuyển riêng; các URL ảnh ngoài vẫn giữ nguyên.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Sao chép thất bại; transaction PostgreSQL đã rollback. Lý do: ' . $exception->getMessage() . "\n");
    exit(1);
}
