<?php
declare(strict_types=1);

// This endpoint must always return JSON; keep PHP diagnostics out of the response body.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$chatResponseSent = false;

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    error_log("SmartBook chat PHP warning: {$message} in {$file}:{$line}");
    return true;
});

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function send_chat_response(array $payload, int $status = 200): never
{
    $GLOBALS['chatResponseSent'] = true;
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function chatProductCards(array $products): array
{
    return array_map(static function (array $product): array {
        return [
            'product_id' => (int) $product['product_id'],
            'title' => html_entity_decode((string) $product['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'author' => html_entity_decode((string) $product['author'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'price' => (int) $product['price'],
            'image_url' => (string) ($product['image_url'] ?? ''),
            'category_name' => (string) ($product['category_name'] ?? ''),
        ];
    }, $products);
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('SmartBook chat failed: ' . $exception);
    send_chat_response(['error' => 'Chat chưa kết nối được với dữ liệu. Hãy kiểm tra cấu hình cơ sở dữ liệu rồi thử lại.'], 500);
});

register_shutdown_function(static function (): void {
    $lastError = error_get_last();
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!$GLOBALS['chatResponseSent'] && $lastError !== null && in_array($lastError['type'], $fatalTypes, true)) {
        error_log('SmartBook chat fatal error: ' . $lastError['message'] . ' in ' . $lastError['file'] . ':' . $lastError['line']);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        echo json_encode(['error' => 'Chat gặp lỗi trên máy chủ. Kiểm tra nhật ký PHP/XAMPP để biết chi tiết.'], JSON_UNESCAPED_UNICODE);
    }
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_chat_response(['error' => 'Phương thức không được hỗ trợ.'], 405);
}

if (!function_exists('mb_strlen') || !function_exists('mb_strtolower') || !function_exists('mb_substr')) {
    send_chat_response(['error' => 'PHP trên XAMPP chưa bật extension mbstring. Bật extension=mbstring trong php.ini rồi khởi động lại Apache.'], 500);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($input['csrf_token'] ?? ''))) {
    send_chat_response(['error' => 'Phiên chat hết hạn. Hãy tải lại trang.'], 400);
}

$message = is_string($input['message'] ?? null) ? trim($input['message']) : '';
if ($message === '' || mb_strlen($message) > 1200) {
    send_chat_response(['error' => 'Tin nhắn cần có từ 1 đến 1.200 ký tự.'], 422);
}

require_once dirname(__DIR__, 2) . '/includes/chat_catalog.php';
require_once dirname(__DIR__, 2) . '/includes/chat_assistant.php';

$normalizedMessage = catalogSearchKey($message);
$greetingPattern = '/^(?:(?:xin )?chao(?: buoi (?:sang|trua|chieu|toi))?|hello|hi|hey|alo|good (?:morning|afternoon|evening))(?: (?:ban|cau|shop|okarun|smartbook|ca nha))?(?: (?:oi|a|nhe|nha|ne))?$/D';
$healthPattern = '/^(?:(?:chao|hello) )?(?:hom nay )?(?:(?:ban|okarun|cau) )?(?:co )?(?:khoe|on) ([a-z]{1,7})(?: (?:ban|okarun|cau|a|nhe|nha))?$/D';
$socialReply = '';
if (preg_match($greetingPattern, $normalizedMessage) === 1) {
    $socialReply = 'Chào bạn! Mình là Okarun. Bạn muốn trò chuyện hay tìm sách hôm nay?';
} elseif (preg_match($healthPattern, $normalizedMessage, $health) === 1
    && (in_array($health[1], ['k', 'ko', 'khg'], true) || levenshtein($health[1], 'khong') <= 1)) {
    $socialReply = 'Mình ổn, cảm ơn bạn đã hỏi thăm! Còn bạn, hôm nay thế nào?';
} elseif (preg_match('/^(?:cam on|thank you|thanks)(?: (?:ban|okarun|nhe|nha|a))?$/D', $normalizedMessage) === 1) {
    $socialReply = 'Không có gì đâu. Rất vui được trò chuyện với bạn!';
} elseif (preg_match('/^(?:(?:ban|cau) (?:ten gi|la ai)|ten ban la gi)$/D', $normalizedMessage) === 1) {
    $socialReply = 'Mình tên là Okarun, trợ lý của cửa hàng SmartBook.';
}
if ($socialReply !== '') {
    send_chat_response(['reply' => $socialReply, 'products' => [], 'mode' => 'catalog']);
}

$history = [];
foreach (array_slice(is_array($input['history'] ?? null) ? $input['history'] : [], -8) as $entry) {
    if (!is_array($entry) || !is_string($entry['content'] ?? null)) {
        continue;
    }
    $role = $entry['role'] ?? null;
    $content = trim($entry['content']);
    if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
        $history[] = ['role' => $role, 'content' => mb_substr($content, 0, 1200)];
    }
}
if (($history[array_key_last($history)] ?? null) === ['role' => 'user', 'content' => $message]) {
    array_pop($history);
}

$followUp = chatFollowUpIntent($normalizedMessage);
$context = is_array($input['catalog_context'] ?? null) ? $input['catalog_context'] : [];
$seen = [];
foreach (array_slice(is_array($context['seen'] ?? null) ? $context['seen'] : [], 0, 100) as $id) {
    if (is_int($id) && $id > 0) {
        $seen[$id] = true;
    }
}
$previousQuery = is_string($context['query'] ?? null) ? mb_substr($context['query'], 0, 1200) : '';
$categorySlug = is_string($context['category'] ?? null) ? substr($context['category'], 0, 100) : '';
$recentCategories = array_values(array_filter(array_slice(is_array($context['categories'] ?? null) ? $context['categories'] : [], 0, 20), 'is_string'));
$more = $followUp === 'more';
$browse = $more && $previousQuery === '';
$fiction = $more && (($context['fiction'] ?? false) === true || ($seen === [] && chatHasPhrase($normalizedMessage, 'truyen')));
$queryForCatalog = $more ? $previousQuery : $message;
if (!$more) {
    $seen = [];
    $categorySlug = '';
}

$respondWithCatalog = static function (string $reply, array $products, string $mode = 'catalog') use (&$queryForCatalog, &$seen, &$categorySlug, &$fiction, $recentCategories, $more): never {
    $categories = $more ? $recentCategories : [];
    foreach ($products as $product) {
        $seen[(int) $product['product_id']] = true;
        if (!empty($product['category_slug'])) {
            $categories[] = $product['category_slug'];
        }
    }
    send_chat_response([
        'reply' => $reply,
        'products' => chatProductCards($products),
        'mode' => $mode,
        'catalog_context' => [
            'query' => $queryForCatalog,
            'category' => $categorySlug,
            'fiction' => $fiction,
            'seen' => array_slice(array_keys($seen), 0, 100),
            'categories' => array_slice(array_values(array_unique($categories)), 0, 20),
        ],
    ]);
};

if ($followUp === 'categories' || $followUp === 'other_categories' || ($more && count($seen) >= 100)) {
    session_write_close();
    require_once dirname(__DIR__, 2) . '/includes/db.php';
    $categories = chatAvailableCategories($pdo);
    if ($followUp === 'other_categories' || ($followUp === 'categories' && chatHasPhrase($normalizedMessage, 'nua'))) {
        $categories = array_values(array_filter($categories, static fn (array $category): bool =>
            !in_array($category['slug'], $recentCategories, true)));
    }
    $names = array_column($categories, 'name');
    $reply = $names === []
        ? 'Mình chưa thấy thể loại khác đang còn hàng. Bạn có thể thử tìm theo tên sách hoặc tác giả nhé.'
        : 'Kho SmartBook đang còn sách và truyện ở các danh mục sau: ' . implode(', ', $names) . '. Bạn thử nhắn tên một danh mục để mình gợi ý nhé.';
    send_chat_response(['reply' => $reply, 'products' => [], 'mode' => 'catalog', 'category_picker' => true]);
}

if (!$more && ($context['category_picker'] ?? false) === true && mb_strlen($message) <= 100) {
    require_once dirname(__DIR__, 2) . '/includes/db.php';
    $categoryQuery = preg_replace('/^(?:(?:cho (?:minh|toi)|goi y|xem|tim) )?(?:the loai )?/', '', $normalizedMessage) ?? $normalizedMessage;
    foreach (chatAvailableCategories($pdo) as $category) {
        if (catalogSearchKey($category['name']) === $categoryQuery) {
            $categorySlug = $category['slug'];
            $queryForCatalog = '';
            $browse = true;
            break;
        }
    }
}

if ($browse) {
    session_write_close();
    require_once dirname(__DIR__, 2) . '/includes/db.php';
    $filters = ["p.status = 'active'", 'p.stock > 0'];
    $parameters = [];
    if ($categorySlug !== '') {
        $filters[] = 'c.slug = :category';
        $parameters['category'] = $categorySlug;
    } elseif ($fiction) {
        $filters[] = "c.slug NOT LIKE 'sach-%'";
    }
    if ($seen !== []) {
        // IDs came from the browser and have already been restricted to positive integers.
        $filters[] = 'p.product_id NOT IN (' . implode(',', array_keys($seen)) . ')';
    }
    $statement = $pdo->prepare("SELECT p.product_id, p.title, p.author, p.price, p.image_url, c.name AS category_name, c.slug AS category_slug
        FROM products p JOIN categories c ON c.category_id = p.category_id WHERE " . implode(' AND ', $filters)
        . ' ORDER BY p.created_at DESC, p.product_id DESC LIMIT 5');
    $statement->execute($parameters);
    $books = $statement->fetchAll(PDO::FETCH_ASSOC);
    $reply = $books === []
        ? 'Mình đã hiện hết các cuốn còn hàng trong lượt tìm này. Bạn có thể hỏi “còn thể loại nào nữa” để đổi gu nhé.'
        : ($seen === [] ? 'Đây là một vài cuốn đang còn hàng để bạn tham khảo.' : 'Đây là những cuốn còn hàng tiếp theo, chưa xuất hiện trong các gợi ý vừa rồi.');
    $respondWithCatalog($reply, $books);
}

if ($more) {
    $normalizedMessage = catalogSearchKey($queryForCatalog);
}
[$requestedGenres, $excludedGenres, $messageFolded] = chatExtractGenres($normalizedMessage);
$wantsCatalog = $more || chatWantsCatalog($messageFolded, $requestedGenres);
$assistantSettings = chatAssistantSettings();
$assistantAvailable = $assistantSettings['key'] !== '' && function_exists('curl_init');
if (!$more && $assistantAvailable && (!$wantsCatalog || $assistantSettings['provider'] === 'openai')) {
    $now = time();
    $recent = array_values(array_filter($_SESSION['chat_ai_recent'] ?? [], static fn (int $sent): bool => $sent > $now - 60));
    if (count($recent) >= 12) {
        send_chat_response(['error' => 'Bạn gửi tin nhắn hơi nhanh. Đợi một lát rồi thử lại nhé.'], 429);
    }
    $recent[] = $now;
    $_SESSION['chat_ai_recent'] = $recent;
}
session_write_close();

$titleQuery = preg_replace('/^(?:(?:tim|cho (?:minh|toi)) (?:giup )?)?(?:truyen|sach|manga)\s+|^(?:tim|cho (?:minh|toi))\s+/', '', $messageFolded) ?? $messageFolded;
$looksLikeTitle = !chatIsOpenQuestion($messageFolded) && $requestedGenres === []
    && strlen($titleQuery) >= 3 && strlen($titleQuery) <= 80 && str_word_count($titleQuery) <= 8;
if ($looksLikeTitle) {
    require_once dirname(__DIR__, 2) . '/includes/db.php';
    $titleLimit = $more ? 105 : 5;
    $match = $pdo->prepare("SELECT p.product_id, p.title, p.author, p.price, p.stock, p.image_url, c.name AS category_name, c.slug AS category_slug
        FROM products p JOIN categories c ON c.category_id = p.category_id
        WHERE p.status = 'active' AND " . catalogSearchField('p.title') . " LIKE :title ESCAPE '~'
        ORDER BY p.stock > 0 DESC, p.product_id DESC LIMIT $titleLimit");
    $match->execute([':title' => catalogSearchPattern($titleQuery)]);
    $titleMatches = array_values(array_filter($match->fetchAll(), static fn (array $product): bool =>
        chatHasPhrase(catalogSearchKey((string) $product['title']), $titleQuery)));
    if ($titleMatches !== []) {
        $available = array_values(array_filter($titleMatches, static fn (array $product): bool =>
            (int) $product['stock'] > 0 && !isset($seen[(int) $product['product_id']])));
        if ($available !== []) {
            $respondWithCatalog($more ? 'Đây là các cuốn còn hàng khác khớp với tên bạn nhập.' : 'Mình tìm được truyện còn hàng khớp với tên bạn nhập.', array_slice($available, 0, 5));
        }
        require_once dirname(__DIR__, 2) . '/includes/recommendations.php';
        $alternatives = recommendAvailableProducts($pdo, (int) $titleMatches[0]['product_id']);
        if ($more) {
            $alternatives = array_values(array_filter($alternatives, static fn (array $product): bool => !isset($seen[(int) $product['product_id']])));
            $reply = $alternatives === []
                ? 'Mình chưa tìm thêm được cuốn tương tự còn hàng. Bạn có thể hỏi “còn thể loại nào nữa” để xem các danh mục khác.'
                : 'Mình tìm được vài cuốn tương tự đang còn hàng để bạn tham khảo.';
            $respondWithCatalog($reply, array_slice($alternatives, 0, 5));
        }
        $reply = 'Mình tìm thấy cuốn bạn hỏi, nhưng hiện đã hết hàng.';
        if ($alternatives !== []) {
            $reply .= ' Sau thẻ của cuốn đó là các gợi ý tương tự đang còn hàng.';
        }
        $respondWithCatalog($reply, [$titleMatches[0], ...array_slice($alternatives, 0, 4)]);
    }
    if (!$assistantAvailable && !$wantsCatalog && substr_count($titleQuery, ' ') <= 2) {
        $respondWithCatalog('Mình chưa tìm thấy tên này trong kho. Bạn gửi thêm tên đầy đủ, tác giả hoặc thể loại nhé.', []);
    }
}

if (!$wantsCatalog) {
    $reply = $assistantAvailable ? chatAskAssistant($assistantSettings, $message, $history, null) : '';
    if ($reply !== '') {
        send_chat_response(['reply' => $reply, 'products' => [], 'mode' => $assistantSettings['provider']]);
    }

    $reply = match ($assistantSettings['provider']) {
        'local' => 'Mình chưa kết nối được với AI trên máy này. Trong lúc đó, bạn vẫn có thể tìm sách hoặc truyện ở SmartBook.',
        'openai' => 'Mình chưa kết nối được trợ lý AI lúc này. Bạn thử lại sau nhé.',
        default => 'Tính năng trả lời câu hỏi ngoài chủ đề sách chưa được bật. Mình vẫn có thể giúp bạn tìm sách hoặc truyện trong SmartBook.',
    };
    send_chat_response(['reply' => $reply, 'products' => [], 'mode' => 'catalog']);
}

require_once dirname(__DIR__, 2) . '/includes/db.php';

$intentNames = [
    'trinh tham' => 'trinh thám', 'pha an' => 'phá án', 'bi an' => 'bí ẩn', 'bi mat' => 'bí mật',
    'kinh di' => 'kinh dị', 'ma quy' => 'ma quỷ', 'dang so' => 'hồi hộp, đáng sợ',
    'hai huoc' => 'hài hước', 'vui ve' => 'vui vẻ', 'de cuoi' => 'hài hước',
    'nhe nhang' => 'nhẹ nhàng', 'it cang thang' => 'ít căng thẳng', 'chua lanh' => 'chữa lành',
    'doi thuong' => 'đời thường', 'hoc duong' => 'học đường', 'tinh ban' => 'tình bạn',
    'phap thuat' => 'phép thuật', 'phep thuat' => 'phép thuật', 'ma thuat' => 'ma thuật',
    'phu thuy' => 'phù thủy', 'the gioi ao' => 'thế giới giả tưởng', 'tu tien' => 'tu tiên',
    'xuyen khong' => 'xuyên không', 'trong sinh' => 'trọng sinh', 'hanh dong' => 'hành động',
    'danh nhau' => 'đánh nhau', 'tinh yeu' => 'tình yêu', 'lang man' => 'lãng mạn',
    'cam dong' => 'cảm động', 'muon khoc' => 'cảm động', 'tuong lai' => 'tương lai',
    'robot' => 'robot', 'lap trinh' => 'lập trình', 'may tinh' => 'máy tính',
    'tri tue nhan tao' => 'trí tuệ nhân tạo', 'truyen tranh' => 'truyện tranh',
    'lich su' => 'lịch sử', 'cang ngay cang manh' => 'nhân vật chính mạnh dần',
    'nhan vat chinh manh' => 'nhân vật chính mạnh mẽ', 'thang cap' => 'thăng cấp',
    'nang cap' => 'nâng cấp', 'he thong' => 'hệ thống', 'tho san' => 'thợ săn',
    'bong toi' => 'bóng tối', 'solo leveling' => 'Solo Leveling', 'sung jin woo' => 'Sung Jin-Woo',
    'sinh ton' => 'sinh tồn', 'danh quai' => 'đánh quái', 'bong da' => 'bóng đá',
    'tinh cam' => 'tình cảm', 'tuoi hoc tro' => 'tuổi học trò', 'hoc tro' => 'học trò',
    'thanh xuan' => 'thanh xuân', 'tinh dau' => 'tình đầu', 'cap ba' => 'tuổi học trò',
    'hoc sinh' => 'học sinh', 'ban cung lop' => 'bạn cùng lớp',
    'khoa hoc vien tuong' => 'khoa học viễn tưởng', 'vien tuong' => 'viễn tưởng',
    'phat trien ban than' => 'phát triển bản thân', 'kinh doanh' => 'kinh doanh',
    'the thao' => 'thể thao', 'nau an' => 'nấu ăn',
];
$concepts = [
    'trinh tham' => ['detective', 'mystery', 'crime', 'trinh_tham'],
    'pha an' => ['detective', 'mystery', 'crime', 'trinh_tham'],
    'bi an' => ['mystery', 'detective', 'mystery'],
    'bi mat' => ['mystery', 'detective', 'secret'],
    'kinh di' => ['horror', 'ghost', 'supernatural'],
    'ma quy' => ['horror', 'ghost', 'supernatural'],
    'dang so' => ['horror', 'thriller', 'suspense'],
    'hai huoc' => ['comedy', 'humor', 'funny'],
    'vui ve' => ['comedy', 'humor', 'funny', 'feel-good'],
    'de cuoi' => ['comedy', 'humor', 'funny'],
    'nhe nhang' => ['cozy', 'feel-good', 'slice of life', 'friendship'],
    'it cang thang' => ['cozy', 'feel-good', 'slice of life'],
    'chua lanh' => ['cozy', 'feel-good', 'family', 'friendship'],
    'doi thuong' => ['slice of life', 'family', 'friendship'],
    'hoc duong' => ['school', 'young adult', 'friendship'],
    'tinh ban' => ['friendship', 'adventure', 'young adult'],
    'phap thuat' => ['fantasy', 'magic', 'wizard'],
    'phep thuat' => ['fantasy', 'magic', 'wizard'],
    'ma thuat' => ['fantasy', 'magic', 'wizard'],
    'phu thuy' => ['fantasy', 'magic', 'wizard'],
    'the gioi ao' => ['fantasy', 'magic', 'adventure'],
    'tu tien' => ['fantasy', 'cultivation', 'martial arts'],
    'xuyen khong' => ['fantasy', 'time travel', 'adventure'],
    'trong sinh' => ['fantasy', 'time travel', 'drama'],
    'manh len' => ['action', 'adventure', 'martial arts', 'power progression'],
    'cang ngay cang manh' => ['action', 'adventure', 'power progression', 'he thong'],
    'nhan vat chinh manh' => ['action', 'adventure', 'power progression'],
    'thang cap' => ['action', 'fantasy', 'power progression', 'he thong'],
    'nang cap' => ['action', 'fantasy', 'power progression', 'he thong'],
    'he thong' => ['action', 'fantasy', 'he thong', 'power progression'],
    'tho san' => ['action', 'fantasy', 'hunter', 'he thong'],
    'bong toi' => ['dark fantasy', 'action', 'fantasy'],
    'solo leveling' => ['action', 'fantasy', 'he thong', 'hunter'],
    'sung jin woo' => ['action', 'fantasy', 'he thong', 'hunter'],
    'sinh ton' => ['survival', 'action', 'adventure'],
    'danh quai' => ['fantasy', 'action', 'adventure', 'monsters'],
    'ky nang dac biet' => ['fantasy', 'superpowers', 'action'],
    'tinh cam' => ['romance', 'love', 'relationship', 'romantic'],
    'tuoi hoc tro' => ['school', 'schools', 'high schools', 'teenagers', 'young adult', 'love in adolescence', 'friendship', 'romance'],
    'hoc tro' => ['school', 'schools', 'high schools', 'teenagers', 'young adult', 'love in adolescence'],
    'thanh xuan' => ['young adult', 'coming of age', 'teenagers', 'friendship', 'romance'],
    'tinh dau' => ['romance', 'love', 'love in adolescence', 'young adult'],
    'cap ba' => ['school', 'schools', 'high schools', 'teenagers', 'young adult'],
    'hoc sinh' => ['school', 'schools', 'high schools', 'teenagers', 'young adult'],
    'ban cung lop' => ['school', 'schools', 'high schools', 'friendship', 'young adult'],
    'khoa hoc vien tuong' => ['science fiction', 'sci fi', 'dystopian', 'space'],
    'vien tuong' => ['science fiction', 'sci fi', 'dystopian'],
    'phat trien ban than' => ['self help', 'psychology', 'personal development'],
    'kinh doanh' => ['business', 'entrepreneurship', 'management', 'finance'],
    'the thao' => ['sports', 'soccer', 'football'],
    'bong da' => ['sports', 'soccer', 'football'],
    'nau an' => ['cooking', 'recipes', 'food'],
    'phieu luu' => ['adventure', 'fantasy', 'journey'],
    'hanh dong' => ['action', 'adventure', 'fighting'],
    'danh nhau' => ['action', 'fighting', 'martial arts'],
    'tinh yeu' => ['romance', 'love', 'relationship'],
    'lang man' => ['romance', 'love', 'relationship'],
    'cam dong' => ['drama', 'family', 'friendship', 'emotional'],
    'muon khoc' => ['drama', 'family', 'friendship', 'emotional'],
    'tuong lai' => ['science fiction', 'sci-fi', 'technology'],
    'robot' => ['science fiction', 'sci-fi', 'technology'],
    'lap trinh' => ['programming', 'computer', 'software', 'technology'],
    'may tinh' => ['computer', 'programming', 'technology'],
    'tri tue nhan tao' => ['artificial intelligence', 'machine learning', 'technology'],
    'truyen tranh' => ['manga', 'graphic novel', 'comics'],
    'lich su' => ['history', 'historical'],
];
$intentTerms = [];
$intentLabels = [];
foreach ($concepts as $phrase => $terms) {
    if (chatHasPhrase($messageFolded, $phrase)) {
        array_push($intentTerms, ...$terms);
        $intentLabels[] = $intentNames[$phrase] ?? $phrase;
    }
}

$stopWords = ['minh', 'muon', 'tim', 'truyen', 'sach', 'nao', 'co', 'cho', 'voi', 'va', 'la', 'theo', 'thich', 'doc', 'giup', 'ban', 'de', 'xuat', 'recommend', 'manga', 'mot', 'cuon', 'quyen', 'noi', 've', 'kieu', 'gi', 'that', 'hay', 'nhung', 'cac', 'toi', 'dang', 'can', 'loai', 'the', 'the nao', 'nao do', 'tuoi', 'hoc', 'tro', 'tinh', 'cam', 'goi', 'hop', 'them', 'tiep', 'duoc', 'khong', 'nen', 'than', 'biet', 'hoac', 'tranh', 'nhat'];
$words = preg_split('/[^a-z0-9]+/', $messageFolded, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$queryTerms = array_values(array_unique(array_filter($words, static fn ($word) => strlen($word) >= 3 && !in_array($word, $stopWords, true))));
$searchTerms = array_values(array_unique(array_filter(array_map('catalogSearchKey', [...$intentTerms, ...$queryTerms]))));

$catalog = $pdo->query("SELECT p.product_id, p.title, p.author, p.description, p.tags, p.price, p.stock, p.image_url, c.name AS category_name, c.slug AS category_slug FROM products p INNER JOIN categories c ON c.category_id = p.category_id WHERE p.status = 'active' AND p.stock > 0 ORDER BY p.created_at DESC, p.product_id DESC OFFSET 0 ROWS FETCH NEXT 1000 ROWS ONLY")->fetchAll();
$rankedProducts = [];
$allowEitherGenre = count($requestedGenres) > 1 && chatHasPhrase($messageFolded, 'hoac');
foreach ($catalog as $product) {
    if (isset($seen[(int) $product['product_id']])) {
        continue;
    }
    if ($searchTerms === [] && $requestedGenres === []) {
        break;
    }
    $title = catalogSearchKey((string) $product['title']);
    $author = catalogSearchKey((string) $product['author']);
    $tags = catalogSearchKey((string) ($product['tags'] ?? ''));
    $description = catalogSearchKey((string) ($product['description'] ?? ''));
    $category = catalogSearchKey((string) $product['category_name']);
    $slug = (string) $product['category_slug'];

    foreach ($excludedGenres as $genre) {
        if (chatGenreScore($genre, $slug, $tags, $title) > 0) {
            continue 2;
        }
    }

    $genreHits = 0;
    $genreScore = 0;
    foreach ($requestedGenres as $genre) {
        $points = chatGenreScore($genre, $slug, $tags, $title);
        if ($points > 0) {
            $genreHits++;
            $genreScore += $points;
        }
    }
    if ($requestedGenres !== [] && ($genreHits === 0 || (!$allowEitherGenre && $genreHits < count($requestedGenres)))) {
        continue;
    }

    $score = 0;
    foreach ($searchTerms as $term) {
        if (chatHasPhrase($title, $term)) $score += 8;
        if (chatHasPhrase($author, $term)) $score += 6;
        if (chatHasPhrase($tags, $term)) $score += 5;
        if (chatHasPhrase($description, $term)) $score += 2;
        if (chatHasPhrase($category, $term)) $score += 3;
    }
    if ($score > 0 || $genreScore > 0) {
        $product['_genre_relevance'] = $genreScore;
        $product['_relevance'] = $score;
        $rankedProducts[] = $product;
    }
}
usort($rankedProducts, static fn (array $a, array $b): int => [$b['_genre_relevance'], $b['_relevance']] <=> [$a['_genre_relevance'], $a['_relevance']]);
$matchedProducts = array_slice($rankedProducts, 0, 5);

if ($more) {
    $reply = $matchedProducts === []
        ? 'Mình chưa tìm thêm được cuốn còn hàng phù hợp với yêu cầu trước. Bạn có thể hỏi “còn thể loại nào nữa” để đổi gu nhé.'
        : 'Đây là các cuốn còn hàng khác phù hợp với yêu cầu trước, chưa xuất hiện trong những gợi ý vừa rồi.';
    $respondWithCatalog($reply, $matchedProducts);
}

$assistantReply = '';
$aiMode = 'catalog';
if ($assistantAvailable && $assistantSettings['provider'] === 'openai') {
    $catalogContext = array_map(static function ($product): array {
        return [
            'id' => (int) $product['product_id'],
            'title' => (string) $product['title'],
            'author' => (string) $product['author'],
            'category' => (string) $product['category_name'],
            'price_vnd' => (int) $product['price'],
            'tags' => mb_substr((string) ($product['tags'] ?? ''), 0, 180),
            'description' => mb_substr(trim((string) ($product['description'] ?? '')), 0, 240),
        ];
    }, $matchedProducts);

    $assistantReply = chatAskAssistant($assistantSettings, $message, $history, $catalogContext);
    $aiMode = $assistantReply === '' ? 'catalog' : 'openai';
}

if ($assistantReply === '') {
    $genreLabels = array_column($requestedGenres, 'label');
    if ($genreLabels !== []) {
        $intentLabels = $genreLabels;
    }
    if ($matchedProducts !== []) {
        $reason = $intentLabels !== []
            ? 'Mình tìm được sách và truyện còn hàng hợp với yêu cầu ' . implode(', ', array_unique($intentLabels)) . '. '
            : 'Mình so mô tả của bạn với tên sách, tác giả, thể loại và nội dung trong kho. ';
        $assistantReply = $reason . 'Bạn bấm vào từng cuốn để xem mô tả nhé!';
    } else {
        $assistantReply = array_column($requestedGenres, 'no_match_reply')[0]
            ?? 'Mình chưa thấy sách đủ gần với mô tả trong kho hiện tại. Bạn cho mình thêm một manh mối nhé: thể loại, nhân vật/cốt truyện, cảm giác muốn đọc, tác giả hoặc mức giá.';
    }
}

$respondWithCatalog($assistantReply, $matchedProducts, $aiMode);
