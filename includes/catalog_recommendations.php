<?php
declare(strict_types=1);

require_once __DIR__ . '/chat_catalog.php';
require_once __DIR__ . '/recommendations.php';

function catalogRelatedSearch(PDO $pdo, string $search, ?array $series, string $category, int|false $minPrice, int|false $maxPrice, array $directResults): array
{
    $key = catalogSearchKey($search);
    [$wanted, $excluded, $positiveQuery] = chatExtractGenres($key);
    $label = $series['label'] ?? implode(' và ', array_column($wanted, 'label'));

    if ($series === null && $key !== '' && !$wanted && !$excluded) {
        foreach ($directResults as $product) {
            if (chatHasPhrase(catalogSearchKey($product['title']), $key)) {
                $matches = recommendBySharedTags($pdo, (int) $product['product_id'], $minPrice, $maxPrice);
                if ($matches) {
                    return [$matches, ''];
                }
                break;
            }
        }
    }

    $stopWords = explode(' ', 'sach book books truyen tieu thuyet novel tap vol tim kiem muon can cho toi minh ban goi y doc mot nhung cuon ve co va the loai noi dung tuong tu hoac cua voi hay nhat');
    $terms = array_filter(array_diff(array_unique(explode(' ', $positiveQuery)), $stopWords),
        static fn (string $term): bool => strlen($term) >= 3 && !ctype_digit($term));
    if (($series === null && !$wanted && !$terms) || ($series !== null && $category !== '' && $category !== $series['category'])) {
        return [[], ''];
    }

    $sql = "SELECT p.product_id, p.title, p.author, p.price, p.stock, p.image_url, p.tags, c.name AS category_name, c.slug
        FROM products p JOIN categories c ON c.category_id = p.category_id WHERE p.status = 'active' AND p.stock > 0";
    $parameters = [];
    $category = $series['category'] ?? $category;
    if ($category !== '') {
        $sql .= ' AND c.slug = :category';
        $parameters['category'] = $category;
    }
    if ($minPrice !== false) {
        $sql .= ' AND p.price >= :price_min';
        $parameters['price_min'] = $minPrice;
    }
    if ($maxPrice !== false) {
        $sql .= ' AND p.price <= :price_max';
        $parameters['price_max'] = $maxPrice;
    }

    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $matches = [];
    while ($product = $statement->fetch(PDO::FETCH_ASSOC)) {
        $title = catalogSearchKey($product['title']);
        $tags = catalogSearchKey((string) $product['tags']);
        // Imported tags begin with the catalog's topic labels, followed by broader provider metadata.
        $primaryTags = implode(' ', array_slice(explode(' ', $tags), 0, 8));
        $genreScore = static fn (array $genre, string $tagText): int => chatGenreScore($genre, $product['slug'], $tagText, $title);
        foreach ($excluded as $genre) {
            if ($genreScore($genre, $tags) > 0) {
                continue 2;
            }
        }

        if ($series !== null) {
            $keywords = $title . ' ' . $tags;
            $seriesMatches = static fn (array $phrases): int => count(array_filter($phrases, static fn (string $phrase): bool => chatHasPhrase($keywords, $phrase)));
            $traits = $seriesMatches($series['traits']);
            if ($traits === 0) {
                continue;
            }
            $product['_relevance'] = 3 * $traits + $seriesMatches($series['bonus']);
        } else {
            $score = 0;
            foreach ($wanted as $genre) {
                $genreRelevance = $genreScore($genre, $primaryTags);
                if ($genreRelevance === 0) {
                    continue 2;
                }
                $score += $genreRelevance;
            }

            $titleMatches = 0;
            $keywordMatches = 0;
            $metadata = $primaryTags . ' ' . catalogSearchKey($product['author'] . ' ' . $product['category_name']);
            foreach ($terms as $term) {
                if (chatHasPhrase($title, $term)) {
                    $titleMatches++;
                } elseif (chatHasPhrase($metadata, $term)) {
                    $keywordMatches++;
                }
            }
            if (!$wanted && $titleMatches + $keywordMatches < count($terms)) {
                continue;
            }
            $product['_relevance'] = $score + 3 * $titleMatches + $keywordMatches;
        }
        $matches[] = $product;
    }
    usort($matches, static fn (array $left, array $right): int =>
        [$right['_relevance'], $right['stock'], $right['product_id']] <=> [$left['_relevance'], $left['stock'], $left['product_id']]);

    return [array_slice($matches, 0, 6), $label];
}
