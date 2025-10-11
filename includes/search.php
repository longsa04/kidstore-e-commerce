<?php
declare(strict_types=1);

/**
 * Search helpers for Kid Store.
 *
 * These helpers consolidate product lookups with category and knowledge base
 * results so the frontend can surface a single set of matches.
 */

/**
 * Build a reusable LIKE condition for a set of columns.
 *
 * @param array<int, string> $columns
 * @param array<string, mixed> $params
 */
function kidstore_build_like_clause(array $columns, string $term, array &$params, string $paramPrefix): string
{
    $term = trim($term);
    if ($term === '') {
        return '1 = 0';
    }

    $fullKey = $paramPrefix . '_full';
    $params[$fullKey] = '%' . $term . '%';
    $fullComparisons = array_map(static function (string $column) use ($fullKey): string {
        return sprintf('%s LIKE :%s', $column, $fullKey);
    }, $columns);

    $phraseCondition = '(' . implode(' OR ', $fullComparisons) . ')';

    $tokens = preg_split('/[\s,]+/u', $term, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens) || count($tokens) < 2) {
        return $phraseCondition;
    }

    $tokenConditions = [];
    foreach ($tokens as $index => $token) {
        $paramKey = sprintf('%s_token_%d', $paramPrefix, $index);
        $params[$paramKey] = '%' . $token . '%';
        $tokenComparisons = array_map(static function (string $column) use ($paramKey): string {
            return sprintf('%s LIKE :%s', $column, $paramKey);
        }, $columns);
        $tokenConditions[] = '(' . implode(' OR ', $tokenComparisons) . ')';
    }

    return '(' . $phraseCondition . ' OR (' . implode(' AND ', $tokenConditions) . '))';
}

/**
 * Locate matching categories by name or description.
 *
 * @return array<int, array<string, mixed>>
 */
function kidstore_search_categories(string $term, int $limit = 5): array
{
    $term = trim($term);
    if ($term === '') {
        return [];
    }

    $pdo = kidstore_get_pdo();

    $params = [];
    $where = kidstore_build_like_clause(
        ['c.category_name', 'c.description'],
        $term,
        $params,
        'category_search'
    );

    $sql = 'SELECT c.category_id, c.category_name, c.description '
         . 'FROM tbl_categories c '
         . 'WHERE c.is_active = 1 AND ' . $where
         . ' ORDER BY c.category_name ASC '
         . 'LIMIT :limit';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Shared catalog of helpful knowledge base pages.
 *
 * @return array<int, array<string, mixed>>
 */
function kidstore_support_articles_catalog(): array
{
    return [
        [
            'slug' => 'faq',
            'title' => 'Frequently Asked Questions',
            'description' => 'Quick answers about orders, sizing, restocks, and more.',
            'url' => 'pages/faq.php',
            'keywords' => ['faq', 'questions', 'order help', 'support'],
        ],
        [
            'slug' => 'shipping',
            'title' => 'Shipping & Delivery',
            'description' => 'Shipping timelines, tracking updates, and delivery expectations.',
            'url' => 'pages/shipping.php',
            'keywords' => ['shipping', 'delivery', 'tracking', 'arrival'],
        ],
        [
            'slug' => 'returns',
            'title' => 'Returns & Exchanges',
            'description' => 'How to start a return, exchange sizes, or request store credit.',
            'url' => 'pages/returns.php',
            'keywords' => ['returns', 'exchanges', 'refund', 'store credit'],
        ],
        [
            'slug' => 'size-guide',
            'title' => 'Size Guide',
            'description' => 'Detailed measurements to find the perfect kiddo fit every time.',
            'url' => 'pages/size-guide.php',
            'keywords' => ['size', 'measurements', 'fit', 'guide'],
        ],
        [
            'slug' => 'contact',
            'title' => 'Contact Our Stylists',
            'description' => 'Reach our Little Stars team for personalized recommendations.',
            'url' => 'pages/contact.php',
            'keywords' => ['contact', 'support', 'email', 'phone'],
        ],
    ];
}

/**
 * Simple text matching utility for support articles.
 *
 * @param array<int, array<string, mixed>> $articles
 * @return array<int, array<string, mixed>>
 */
function kidstore_filter_support_articles(array $articles, string $term, int $limit = 4): array
{
    $term = trim($term);
    if ($term === '') {
        return [];
    }

    $normalizedTerm = function_exists('mb_strtolower')
        ? mb_strtolower($term)
        : strtolower($term);

    $tokens = preg_split('/[\s,]+/u', $normalizedTerm, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens)) {
        $tokens = [$normalizedTerm];
    }

    $scored = [];
    foreach ($articles as $article) {
        $haystackParts = [
            $article['title'] ?? '',
            $article['description'] ?? '',
            is_array($article['keywords'] ?? null) ? implode(' ', $article['keywords']) : '',
        ];
        $haystack = implode(' ', $haystackParts);
        $haystackLower = function_exists('mb_strtolower')
            ? mb_strtolower($haystack)
            : strtolower($haystack);

        $score = 0;
        if ($haystackLower === '') {
            continue;
        }

        if (strpos($haystackLower, $normalizedTerm) !== false) {
            $score += 10;
        }

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            if (strpos($haystackLower, $token) !== false) {
                $score += 3;
            }
        }

        if ($score === 0) {
            continue;
        }

        $article['score'] = $score;
        $scored[] = $article;
    }

    if (empty($scored)) {
        return [];
    }

    usort($scored, static function (array $a, array $b): int {
        return $b['score'] <=> $a['score'];
    });

    return array_slice($scored, 0, max(1, $limit));
}

/**
 * Search knowledge base pages for a term.
 *
 * @return array<int, array<string, mixed>>
 */
function kidstore_search_support_articles(string $term, int $limit = 4): array
{
    $matches = kidstore_filter_support_articles(kidstore_support_articles_catalog(), $term, $limit);

    return array_map(static function (array $article): array {
        if (isset($article['score'])) {
            unset($article['score']);
        }
        return $article;
    }, $matches);
}

/**
 * Run a combined search across products, categories, and support content.
 *
 * @return array<string, mixed>
 */
function kidstore_global_search(string $term, array $options = []): array
{
    $term = trim($term);
    if ($term === '') {
        return [
            'term' => '',
            'products' => [],
            'categories' => [],
            'support' => [],
        ];
    }

    $productLimit = isset($options['product_limit']) ? (int) $options['product_limit'] : 5;
    $categoryLimit = isset($options['category_limit']) ? (int) $options['category_limit'] : 4;
    $supportLimit = isset($options['support_limit']) ? (int) $options['support_limit'] : 4;

    $productsRaw = kidstore_fetch_products([
        'activeOnly' => true,
        'search' => $term,
        'limit' => max(1, $productLimit),
        'sort' => 'newest',
    ]);

    $products = array_map(static function (array $product): array {
        $price = (float) ($product['price'] ?? 0);
        $description = trim((string) ($product['description'] ?? ''));
        $excerpt = $description !== '' ? kidstore_truncate_text($description, 110) : 'Soft, durable, and ready for every adventure.';

        return [
            'id' => (int) $product['product_id'],
            'name' => (string) $product['product_name'],
            'price' => $price,
            'price_formatted' => '$' . kidstore_format_price($price),
            'category_id' => isset($product['category_id']) ? (int) $product['category_id'] : null,
            'category_name' => $product['category_name'] ?? null,
            'image' => kidstore_product_image($product['image_url'] ?? null),
            'excerpt' => $excerpt,
            'url' => kidstore_frontend_base_uri() . 'pages/product.php?id=' . (int) $product['product_id'],
        ];
    }, $productsRaw);

    $categoriesRaw = kidstore_search_categories($term, $categoryLimit);
    $categories = array_map(static function (array $category): array {
        return [
            'id' => (int) $category['category_id'],
            'name' => (string) $category['category_name'],
            'description' => kidstore_truncate_text((string) ($category['description'] ?? ''), 120),
            'url' => kidstore_frontend_base_uri() . 'pages/shop.php?category=' . (int) $category['category_id'],
        ];
    }, $categoriesRaw);

    $supportRaw = kidstore_search_support_articles($term, $supportLimit);
    $support = array_map(static function (array $article): array {
        return [
            'slug' => $article['slug'],
            'title' => $article['title'],
            'description' => $article['description'],
            'url' => kidstore_frontend_base_uri() . $article['url'],
        ];
    }, $supportRaw);

    return [
        'term' => $term,
        'products' => $products,
        'categories' => $categories,
        'support' => $support,
    ];
}
