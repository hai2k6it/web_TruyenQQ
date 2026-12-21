<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog_search.php';

function chatFollowUpIntent(string $text): ?string
{
    $text = preg_replace('/([a-z])\1+/D', '$1', $text) ?? $text;
    $text = trim(preg_replace('/^(?:ua|o|ay|the|vay)\s+|\s+(?:a|ha|nhe|nha|vay|oi)$/', '', $text) ?? $text);
    $text = preg_replace('/\b(?:k|ko|khg|hok|hong)\b/', 'khong', $text) ?? $text;
    if (preg_match('/^(?:con )?(?:the )?loai khac(?: (?:dau|khong|nua|nao|gi))?$|^(?:doi|goi y|cho (?:minh|toi)|xem) (?:sang )?(?:mot )?(?:the )?loai khac$/', $text)) {
        return 'other_categories';
    }
    if (preg_match('/^(?:con |co |shop co |cu a hang co )?(?:nhung |cac )?the loai(?: (?:nao|gi|khac|nua|khong|dau))*$|^co nhung loai (?:sach|truyen)(?: nao)?$/', $text)) {
        return 'categories';
    }
    if (preg_match('/^(?:sao )?(?:sach|truyen|ket qua|goi y) (?:it|co it)(?: (?:the|qua|thoi|sao))?$|^it (?:sach|truyen)(?: (?:the|qua|thoi|sao))?$|^(?:(?:con|co|con co) (?:sach|truyen|cuon|quyen) (?:gi|nao|khac|nua)|(?:con|co) (?:gi|nao|khac) nua|(?:goi y|cho (?:minh|toi)|xem|gui) them(?: (?:sach|truyen|cuon|quyen|vai cuon|cuon khac))?|them (?:nua|sach|truyen|cuon khac))(?: (?:nua|khac|khong))*$/', $text)) {
        return 'more';
    }
    return null;
}

function chatAvailableCategories(PDO $pdo): array
{
    return $pdo->query("SELECT c.name, c.slug, COUNT(*) AS available
        FROM categories c JOIN products p ON p.category_id = c.category_id
        WHERE p.status = 'active' AND p.stock > 0
        GROUP BY c.category_id, c.name, c.slug ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
}

function chatHasPhrase(string $text, string $term): bool
{
    if ($term === '') {
        return false;
    }
    $pattern = '/(?<![a-z0-9])' . preg_quote($term, '/') . '(?:s|es)?(?![a-z0-9])/';
    return preg_match($pattern, $text) === 1;
}

function chatGenreProfiles(): array
{
    return [
        [
            'label' => 'tình cảm / lãng mạn',
            'phrases' => ['tinh cam', 'tinh yeu', 'lang man', 'ngon tinh', 'romance', 'romantic', 'tinh dau'],
            'slugs' => ['truyen-lang-man'],
            'tags' => ['romance', 'romantic', 'love stories', 'love in adolescence', 'tinh cam', 'tinh yeu', 'ngon tinh', 'lang man'],
            'titles' => ['romance', 'romantic', 'ngon tinh', 'lang man'],
        ],
        [
            'label' => 'phương pháp học tập',
            'phrases' => ['hoc tap', 'viec hoc', 'ky nang hoc', 'ky nang tu hoc', 'phuong phap hoc', 'phuong phap tu hoc', 'cach hoc', 'hoc hieu qua', 'study skills', 'study techniques', 'learning strategies'],
            'slugs' => [],
            'tags' => ['hoc tap', 'ky nang hoc', 'phuong phap hoc', 'hoc hieu qua', 'tu hoc', 'study skills', 'study techniques', 'learning strategies'],
            'titles' => ['ky nang hoc', 'phuong phap hoc', 'hoc tap hieu qua', 'hoc hieu qua', 'tu hoc', 'study skills', 'study techniques', 'learning strategies', 'how to study', 'learning how to learn'],
            'no_match_reply' => 'Mình chưa tìm thấy sách còn hàng chuyên về phương pháp học tập. Bạn muốn tìm sách theo môn nào hoặc muốn học kỹ năng gì, chẳng hạn ghi nhớ, tự học hay ôn thi?',
        ],
        [
            'label' => 'học đường',
            'phrases' => ['hoc duong', 'tuoi hoc tro', 'hoc tro', 'thanh xuan', 'cap ba', 'hoc sinh', 'ban cung lop'],
            'slugs' => ['truyen-tuoi-moi-lon'],
            'tags' => ['school', 'high school', 'hoc duong', 'tuoi hoc tro', 'thanh xuan'],
            'titles' => ['hoc duong', 'high school'],
        ],
        [
            'label' => 'kinh dị',
            'phrases' => ['kinh di', 'ma quy', 'truyen ma', 'horror', 'dang so'],
            'slugs' => ['truyen-kinh-di'],
            'tags' => ['horror', 'ghost', 'kinh di', 'ma quy'],
            'titles' => ['horror', 'kinh di'],
        ],
        [
            'label' => 'trinh thám',
            'phrases' => ['trinh tham', 'tham tu', 'pha an', 'dieu tra', 'suy luan', 'detective', 'mystery'],
            'slugs' => [],
            'tags' => ['detective', 'mystery', 'crime', 'trinh tham', 'tham tu', 'pha an', 'suy luan'],
            'titles' => ['detective', 'mystery', 'trinh tham', 'tham tu'],
        ],
        [
            'label' => 'hành động',
            'phrases' => ['hanh dong', 'danh nhau', 'vo thuat', 'martial arts', 'action'],
            'slugs' => [],
            'tags' => ['action', 'fighting', 'martial arts', 'hanh dong', 'danh nhau', 'vo thuat'],
            'titles' => ['action', 'hanh dong'],
        ],
        [
            'label' => 'giả tưởng',
            'phrases' => ['fantasy', 'gia tuong', 'phep thuat', 'phap thuat', 'ma thuat', 'phu thuy', 'phieu luu'],
            'slugs' => ['fantasy-phieu-luu'],
            'tags' => ['fantasy', 'magic', 'wizard', 'adventure', 'gia tuong', 'phep thuat', 'phieu luu'],
            'titles' => ['fantasy', 'magic', 'gia tuong'],
        ],
        [
            'label' => 'khoa học viễn tưởng',
            'phrases' => ['vien tuong', 'science fiction', 'sci fi'],
            'slugs' => ['khoa-hoc-vien-tuong'],
            'tags' => ['science fiction', 'sci fi', 'dystopian', 'vien tuong'],
            'titles' => ['science fiction', 'sci fi'],
        ],
        [
            'label' => 'hài hước',
            'phrases' => ['hai huoc', 'comedy', 'de cuoi'],
            'slugs' => ['truyen-hai-huoc'],
            'tags' => ['comedy', 'humor', 'funny', 'hai huoc'],
            'titles' => ['comedy', 'hai huoc'],
        ],
        [
            'label' => 'lập trình / công nghệ',
            'phrases' => ['lap trinh', 'cong nghe thong tin', 'may tinh', 'tri tue nhan tao', 'programming', 'computer science'],
            'slugs' => ['sach-cntt'],
            'tags' => ['cntt', 'lap trinh', 'programming', 'computer science', 'machine learning', 'tri tue nhan tao'],
            'titles' => ['lap trinh', 'programming', 'computer science', 'tri tue nhan tao'],
        ],
        [
            'label' => 'manga / truyện tranh',
            'phrases' => ['manga', 'manhwa', 'truyen tranh', 'graphic novel', 'comics'],
            'slugs' => ['truyen-tranh'],
            'tags' => ['manga', 'manhwa', 'truyen tranh', 'graphic novel', 'comics'],
            'titles' => ['manga', 'manhwa', 'graphic novel'],
        ],
    ];
}

function chatGenreScore(array $genre, string $slug, string $tags, string $title): int
{
    $score = in_array($slug, $genre['slugs'], true) ? 24 : 0;
    foreach ($genre['tags'] as $term) {
        if (chatHasPhrase($tags, $term)) {
            $score += 12;
            break;
        }
    }
    foreach ($genre['titles'] as $term) {
        if (chatHasPhrase($title, $term)) {
            $score += 6;
            break;
        }
    }
    return $score;
}

function chatExtractGenres(string $text): array
{
    $wanted = [];
    $excluded = [];
    $query = $text;
    foreach (chatGenreProfiles() as $genre) {
        $alternatives = implode('|', array_map(static fn (string $word): string => preg_quote($word, '/'), $genre['phrases']));
        $pattern = '/\b(?:khong(?: (?:muon doc|muon|thich|doc|can))?|tranh) (?:' . $alternatives . ')(?:s|es)?\b/';
        $query = (string) preg_replace($pattern, ' ', $query, -1, $removed);
        if ($removed > 0) {
            $excluded[] = $genre;
        }
        foreach ($genre['phrases'] as $phrase) {
            if (chatHasPhrase($query, $phrase)) {
                $wanted[] = $genre;
                break;
            }
        }
    }
    return [$wanted, $excluded, trim((string) preg_replace('/\s+/', ' ', $query))];
}

