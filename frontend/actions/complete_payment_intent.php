<?php

declare(strict_types=1);

use Stripe\StripeClient;

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../../vendor/autoload.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Unsupported request method.']);
    exit;
}

if (!kidstore_stripe_is_configured()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Stripe payments are not configured.']);
    exit;
}

$csrfToken = kidstore_frontend_extract_request_csrf_token();
if (!kidstore_frontend_csrf_validate($csrfToken)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh and try again.']);
    exit;
}

try {
    $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
    exit;
}

$paymentIntentId = '';
if (is_array($payload) && isset($payload['payment_intent_id'])) {
    $paymentIntentId = trim((string) $payload['payment_intent_id']);
}

if ($paymentIntentId === '' || preg_match('/^pi_[A-Za-z0-9]+$/', $paymentIntentId) !== 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Payment reference is missing or invalid.']);
    exit;
}

$record = kidstore_checkout_session_find($paymentIntentId);
if (!$record) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'We could not locate your payment attempt.']);
    exit;
}

$stripe = new StripeClient(kidstore_stripe_secret_key());

try {
    $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId, []);
} catch (Throwable $e) {
    error_log('Stripe Payment Intent retrieval failed: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'We could not verify your payment with Stripe.']);
    exit;
}

$status = strtolower((string) ($paymentIntent->status ?? ''));
if ($status !== 'succeeded') {
    if (in_array($status, ['processing', 'requires_action', 'requires_payment_method'], true)) {
        echo json_encode(['success' => false, 'retry' => true, 'status' => $status]);
        exit;
    }

    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Stripe has not confirmed your payment yet.']);
    exit;
}

if (!empty($record['order_id'])) {
    $orderId = (int) $record['order_id'];
    $redirectUrl = kidstore_frontend_absolute_url('pages/order_confirmation.php?order_id=' . $orderId);
    echo json_encode([
        'success' => true,
        'orderId' => $orderId,
        'redirectUrl' => $redirectUrl,
        'alreadyCompleted' => true,
    ]);
    exit;
}
$result = null;
try {
    $result = kidstore_finalize_stripe_payment_intent($paymentIntentId, $paymentIntent->toArray());
} catch (Throwable $e) {
    error_log('Stripe Payment Intent completion failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'We could not finalise your order.']);
    exit;
}

$order = is_array($result['order'] ?? null) ? $result['order'] : [];
$orderId = (int) ($order['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'We completed payment but could not create the order record.']);
    exit;
}

$stored = is_array($result['stored'] ?? null) ? $result['stored'] : kidstore_checkout_session_find($paymentIntentId);
$data = is_array($stored['data'] ?? null) ? $stored['data'] : [];
$fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
$cartTotal = (float) ($data['cart_total'] ?? 0.0);

if (!empty($fields)) {
    $_SESSION['customer_last_shipping'] = [
        'address_id' => $result['shipping_address_id'] ?? null,
        'recipient_name' => $fields['name'] ?? '',
        'phone' => $fields['phone'] ?? '',
        'address_line' => $fields['address'] ?? '',
        'city' => $fields['city'] ?? '',
        'postal_code' => $fields['postal_code'] ?? '',
        'country' => $fields['country'] ?? '',
    ];
}

$_SESSION['last_order_total'] = $cartTotal;
unset($_SESSION['pending_stripe_payment_intent'], $_SESSION['checkout_form_data']);
clearCart();

$redirectUrl = kidstore_frontend_absolute_url('pages/order_confirmation.php?order_id=' . $orderId);

echo json_encode([
    'success' => true,
    'orderId' => $orderId,
    'redirectUrl' => $redirectUrl,
]);
