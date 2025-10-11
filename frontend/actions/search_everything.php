<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');

try {
    $term = trim((string) ($_GET['q'] ?? $_GET['search'] ?? ''));

    $productLimit = isset($_GET['product_limit']) ? (int) $_GET['product_limit'] : 5;
    $categoryLimit = isset($_GET['category_limit']) ? (int) $_GET['category_limit'] : 4;
    $supportLimit = isset($_GET['support_limit']) ? (int) $_GET['support_limit'] : 4;

    $limits = [
        'product_limit' => max(1, min(12, $productLimit)),
        'category_limit' => max(1, min(8, $categoryLimit)),
        'support_limit' => max(1, min(8, $supportLimit)),
    ];

    if ($term === '') {
        echo json_encode([
            'success' => true,
            'term' => '',
            'results' => [
                'products' => [],
                'categories' => [],
                'support' => [],
            ],
            'meta' => [
                'productCount' => 0,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $results = kidstore_global_search($term, $limits);

    $productCount = kidstore_count_products([
        'search' => $term,
        'activeOnly' => true,
    ]);

    echo json_encode([
        'success' => true,
        'term' => $results['term'],
        'results' => [
            'products' => $results['products'],
            'categories' => $results['categories'],
            'support' => $results['support'],
        ],
        'meta' => [
            'productCount' => $productCount,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Search is unavailable at the moment.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
