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
    return '%' . strtr($value, ['đ' => 'd', 'Đ' => 'D', '~' => '~~', '%' => '~%', '_' => '~_', '[' => '~[']) . '%';
}

function catalogSearchField(string $column): string
{
    return "TRANSLATE($column COLLATE Latin1_General_100_BIN2, N'Đđ', N'Dd') COLLATE Latin1_General_100_CI_AI";
}

function catalogSearchSuggestions(PDO $pdo, string $search): array
{
    $query = catalogSearchKey($search);
    if (strlen($query) < 4 || strlen($query) > 80) {
        return [];
    }

    $rows = $pdo->query("SELECT TOP (1500) title FROM products WHERE status = 'active' ORDER BY stock DESC, product_id DESC");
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

