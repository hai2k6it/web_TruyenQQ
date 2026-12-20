<?php
declare(strict_types=1);

function catalogSearchKey(string $value): string
{
    $value = strtr(mb_strtolower($value, 'UTF-8'), ['đ' => 'd']);
    $letters = [
        'a' => 'àáâãäåāăąǎǟǡǻȁȃȧḁạảấầẩẫậắằẳẵặ',
        'e' => 'èéêëēĕėęěȅȇȩḕḗḙḛḝẹẻẽếềểễệ',
        'i' => 'ìíîïĩīĭįǐȉȋḭḯỉị',
        'o' => 'òóôõöōŏőơǒǫǭȍȏȫȭȯȱṍṏṑṓọỏốồổỗộớờởỡợ',
        'u' => 'ùúûüũūŭůűųưǔǖǘǚǜȕȗṳṵṷṹṻụủứừửữự',
        'y' => 'ýÿŷȳẏẙỳỵỷỹ',
    ];
    foreach ($letters as $base => $accents) {
        $value = preg_replace('/[' . $accents . ']/u', $base, $value) ?? $value;
    }
    $value = preg_replace('/\p{Mn}+/u', '', $value) ?? $value;
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '');
}

function catalogSearchPattern(string $value): string
{
    $value = strtr(mb_strtolower($value, 'UTF-8'), ['đ' => 'd']);
    $letters = [
        'a' => 'àáâãäåāăąǎǟǡǻȁȃȧḁạảấầẩẫậắằẳẵặ',
        'e' => 'èéêëēĕėęěȅȇȩḕḗḙḛḝẹẻẽếềểễệ',
        'i' => 'ìíîïĩīĭįǐȉȋḭḯỉị',
        'o' => 'òóôõöōŏőơǒǫǭȍȏȫȭȯȱṍṏṑṓọỏốồổỗộớờởỡợ',
        'u' => 'ùúûüũūŭůűųưǔǖǘǚǜȕȗṳṵṷṹṻụủứừửữự',
        'y' => 'ýÿŷȳẏẙỳỵỷỹ',
    ];
    foreach ($letters as $base => $accents) {
        $value = preg_replace('/[' . $accents . ']/u', $base, $value) ?? $value;
    }
    $value = preg_replace('/\p{Mn}+/u', '', $value) ?? $value;
    return '%' . strtr($value, ['~' => '~~', '%' => '~%', '_' => '~_']) . '%';
}

function catalogSearchField(string $column): string
{
    return "LOWER(extensions.unaccent(TRANSLATE($column, 'Đđ', 'Dd')))";
}

function discoveryKeywordProfiles(): array
{
    static $profiles = null;
    return $profiles ??= json_decode(file_get_contents(__DIR__ . '/discovery_keywords.json'), true, 512, JSON_THROW_ON_ERROR);
}

function discoveryKeywordExamples(): array
{
    return array_column(discoveryKeywordProfiles(), 'example', 'label');
}

function catalogHasDiscoveryKeyword(string $query): bool
{
    $text = ' ' . catalogSearchKey($query) . ' ';
    foreach (discoveryKeywordProfiles() as $profile) {
        foreach (explode('|', $profile['query']) as $phrase) {
            if (str_contains($text, ' ' . $phrase . ' ')) {
                return true;
            }
        }
    }
    return false;
}

function catalogSeriesProfile(string $query): ?array
{
    $key = catalogSearchKey($query);
    if (preg_match('/\b(?:(?:7|bay) vien ngoc rong|ngoc rong|dragon ?ball|son ?goku|goku)\b/', $key) === 1) {
        return [
            'titles' => ['dragon ball', 'dragonball', 'ngoc rong'],
            'category' => 'truyen-tranh',
            'traits' => ['action', 'hanh dong', 'martial arts', 'vo thuat', 'fighting', 'battle', 'sieu anh hung'],
            'bonus' => ['fantasy', 'gia tuong', 'adventure', 'phieu luu', 'shonen'],
            'label' => 'manga hành động và võ thuật',
        ];
    }
    if (preg_match('/^(?:(?:truyen |manga )?(?:tham tu lung danh |detective )?conan|case closed)(?: (?:manga|(?:tap|vol|volume) [0-9]+))*$/', $key) === 1) {
        return [
            'titles' => ['detective conan', 'thám tử lừng danh conan', 'case closed'],
            'category' => 'truyen-tranh',
            'traits' => explode('|', discoveryKeywordProfiles()['mystery']['evidence']),
            'bonus' => ['manga', 'truyen tranh'],
            'label' => 'truyện tranh trinh thám và phá án',
        ];
    }
    return null;
}

function catalogSearchSuggestions(PDO $pdo, string $search): array
{
    $query = catalogSearchKey($search);
    if (strlen($query) < 4 || strlen($query) > 80) {
        return [];
    }

    $rows = $pdo->query("SELECT title FROM products WHERE status = 'active' ORDER BY stock DESC, product_id DESC OFFSET 0 ROWS FETCH NEXT 1500 ROWS ONLY");
    $words = substr_count($query, ' ') + 1;
    $maxDistance = min(3, max(1, intdiv(strlen($query), 5)));
    $matches = [];
    foreach ($rows->fetchAll(PDO::FETCH_COLUMN) as $title) {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $title));
        $key = catalogSearchKey($title);
        $prefix = implode(' ', array_slice(explode(' ', $key), 0, $words));
        $distance = min(levenshtein($query, $key), levenshtein($query, $prefix));
        if ($key !== '' && $distance <= $maxDistance) {
            $matches[$title] = $distance;
        }
    }
    asort($matches, SORT_NUMERIC);
    return array_slice(array_keys($matches), 0, 3);
}

