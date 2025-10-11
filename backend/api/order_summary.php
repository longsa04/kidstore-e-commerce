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

$orderId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($orderId <= 0) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid order id.']);
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $order = kidstore_fetch_order_summary($orderId);
    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Order not found.']);
        exit;
    }

    $itemsPayload = array_map(static function (array $item): array {
        $price = (float) ($item['price'] ?? 0);
        $quantity = (int) ($item['quantity'] ?? 0);

        return [
            'product_id' => (int) ($item['product_id'] ?? 0),
            'product_name' => (string) ($item['product_name'] ?? ''),
            'price' => $price,
            'quantity' => $quantity,
            'line_total' => $price * $quantity,
        ];
    }, $order['items'] ?? []);

    $shipping = $order['shipping'] ?? null;
    $shippingPayload = null;
    if (is_array($shipping)) {
        $shippingPayload = [
            'recipient_name' => (string) ($shipping['recipient_name'] ?? ''),
            'phone' => (string) ($shipping['phone'] ?? ''),
            'address_line' => (string) ($shipping['address_line'] ?? ''),
            'city' => (string) ($shipping['city'] ?? ''),
            'postal_code' => (string) ($shipping['postal_code'] ?? ''),
            'country' => (string) ($shipping['country'] ?? ''),
        ];
    }

    $payment = $order['payment'] ?? null;
    $paymentPayload = null;
    if (is_array($payment)) {
        $paymentPayload = [
            'payment_method' => (string) ($payment['payment_method'] ?? ''),
            'payment_status' => (string) ($payment['payment_status'] ?? ''),
            'amount' => (float) ($payment['amount'] ?? 0),
            'paid_at' => (string) ($payment['paid_at'] ?? ''),
        ];
    }

    $createdAtRaw = (string) ($order['created_at'] ?? '');
    $createdAtFormatted = '';
    if ($createdAtRaw !== '') {
        try {
            $createdAtFormatted = date('F j, Y g:i A', strtotime($createdAtRaw));
        } catch (Throwable $ignored) {
            $createdAtFormatted = $createdAtRaw;
        }
    }

    $status = (string) ($order['status'] ?? '');
    $statusLabel = $status !== '' ? ucfirst($status) : '';

    echo json_encode([
        'success' => true,
        'order' => [
            'order_id' => (int) ($order['order_id'] ?? 0),
            'status' => $status,
            'status_label' => $statusLabel,
            'created_at' => $createdAtRaw,
            'created_at_formatted' => $createdAtFormatted,
            'total_price' => (float) ($order['total_price'] ?? 0),
            'customer' => [
                'name' => (string) ($order['customer_name'] ?? ''),
                'email' => (string) ($order['customer_email'] ?? ''),
                'phone' => (string) ($order['customer_phone'] ?? ''),
            ],
            'shipping' => $shippingPayload,
            'payment' => $paymentPayload,
            'items' => $itemsPayload,
        ],
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to refresh order details.',
    ]);
}
