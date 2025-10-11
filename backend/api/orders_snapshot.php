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

$status = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$search = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$filters = [];
if ($status !== '' && in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
    $filters['status'] = $status;
}
if ($search !== '') {
    $filters['search'] = $search;
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $orders = kidstore_admin_fetch_orders($filters);
    $ordersPayload = array_map(static function (array $order): array {
        return [
            'order_id' => (int) ($order['order_id'] ?? 0),
            'customer_name' => (string) ($order['customer_name'] ?? ''),
            'customer_email' => (string) ($order['customer_email'] ?? ''),
            'total_price' => (float) ($order['total_price'] ?? 0),
            'status' => (string) ($order['status'] ?? ''),
            'created_at' => (string) ($order['created_at'] ?? ''),
        ];
    }, $orders);

    $orderBreakdown = kidstore_admin_order_status_breakdown();

    echo json_encode([
        'success' => true,
        'orders' => $ordersPayload,
        'orderBreakdown' => $orderBreakdown,
        'totalOrders' => array_sum($orderBreakdown),
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to refresh orders.',
    ]);
}
