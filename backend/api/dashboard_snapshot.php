<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/admin_auth.php';

if (!kidstore_admin_logged_in()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $metrics = kidstore_admin_dashboard_metrics();
    $orderBreakdown = kidstore_admin_order_status_breakdown();
    $productOverview = kidstore_admin_product_overview();
    $salesSeries = kidstore_admin_monthly_sales(6);
    $customerGlance = kidstore_admin_customer_glance();

    $recentOrders = kidstore_admin_fetch_orders([
        'limit' => 5,
    ]);
    $recentOrdersPayload = array_map(static function (array $order): array {
        return [
            'order_id' => (int) ($order['order_id'] ?? 0),
            'customer_name' => (string) ($order['customer_name'] ?? ''),
            'status' => (string) ($order['status'] ?? ''),
            'total_price' => (float) ($order['total_price'] ?? 0),
            'created_at' => (string) ($order['created_at'] ?? ''),
        ];
    }, $recentOrders);

    $recentProducts = kidstore_admin_fetch_products([
        'limit' => 5,
        'sort' => 'newest',
    ]);
    $recentProductsPayload = array_map(static function (array $product): array {
        return [
            'product_id' => (int) ($product['product_id'] ?? 0),
            'product_name' => (string) ($product['product_name'] ?? ''),
            'price' => (float) ($product['price'] ?? 0),
            'stock_quantity' => (int) ($product['stock_quantity'] ?? 0),
            'status' => (string) ($product['status'] ?? ''),
        ];
    }, $recentProducts);

    $salesChart = [
        'labels' => array_map(
            static fn (array $row): string => (string) ($row['label'] ?? ''),
            $salesSeries
        ),
        'totals' => array_map(
            static fn (array $row): float => (float) ($row['total'] ?? 0),
            $salesSeries
        ),
    ];
    $customerGlancePayload = [
        'total' => (int) ($customerGlance['total'] ?? 0),
        'new_customers' => (int) ($customerGlance['new_customers'] ?? 0),
        'gross_revenue' => (float) ($customerGlance['gross_revenue'] ?? 0),
    ];

    echo json_encode([
        'success' => true,
        'metrics' => $metrics,
        'orderBreakdown' => $orderBreakdown,
        'productOverview' => $productOverview,
        'recentOrders' => $recentOrdersPayload,
        'recentProducts' => $recentProductsPayload,
        'salesChart' => $salesChart,
        'customerGlance' => $customerGlancePayload,
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to refresh dashboard data.',
    ]);
}
