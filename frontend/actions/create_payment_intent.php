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

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request payload supplied.']);
    exit;
}

try {
    $fields = kidstore_validate_checkout_fields($payload);
    kidstore_checkout_assert_email_access($fields);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
} catch (RuntimeException $e) {
    $status = $e->getCode() === KIDSTORE_CUSTOMER_EMAIL_CONFLICT ? 409 : 400;
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

$cartItems = getCartItems();
if (empty($cartItems)) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

$cartTotal = getCartTotal();
if ($cartTotal <= 0) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Invalid cart total.']);
    exit;
}

$currency = strtolower(kidstore_stripe_currency() ?: 'usd');
$amount = (int) round($cartTotal * 100);
if ($amount < 50) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Order total is too low to create a Stripe payment.']);
    exit;
}

$currentUser = kidstore_current_user();
$currentUserId = (int) ($currentUser['user_id'] ?? 0);
$currentUserId = $currentUserId > 0 ? $currentUserId : null;

$stripeCustomerId = null;
if (!empty($payload['stripe_customer_id']) && is_string($payload['stripe_customer_id'])) {
    $candidate = trim($payload['stripe_customer_id']);
    if ($candidate !== '' && preg_match('/^cus_[A-Za-z0-9]+$/', $candidate) === 1) {
        $stripeCustomerId = $candidate;
    }
}

$secretKey = kidstore_stripe_secret_key();
$stripe = new StripeClient($secretKey);

$shippingCountry = strtoupper(substr((string) ($fields['country'] ?? ''), 0, 2));
if ($shippingCountry === '') {
    $shippingCountry = strtoupper(substr(kidstore_stripe_currency(), 0, 2));
}

$paymentIntentParams = [
    'amount' => $amount,
    'currency' => $currency,
    'automatic_payment_methods' => ['enabled' => true],
    'metadata' => array_filter([
        'kidstore_cart_total' => number_format($cartTotal, 2, '.', ''),
        'kidstore_cart_currency' => strtoupper($currency),
        'kidstore_user_id' => $currentUserId !== null ? (string) $currentUserId : null,
        'kidstore_checkout_method' => 'embedded_payment_element',
    ]),
    'receipt_email' => $fields['email'],
    'shipping' => [
        'name' => $fields['name'],
        'phone' => $fields['phone'],
        'address' => [
            'line1' => $fields['address'],
            'city' => $fields['city'],
            'postal_code' => $fields['postal_code'],
            'country' => $shippingCountry,
        ],
    ],
];

if ($stripeCustomerId !== null) {
    $paymentIntentParams['customer'] = $stripeCustomerId;
}

try {
    $paymentIntent = $stripe->paymentIntents->create($paymentIntentParams);

    $snapshot = [
        'fields' => $fields,
        'items' => $cartItems,
        'cart_total' => $cartTotal,
        'currency' => $currency,
        'user_id' => $currentUserId,
        'mode' => 'payment',
        'ui_mode' => 'embedded_element',
        'stripe_customer_id' => $stripeCustomerId,
        'payment_intent_id' => $paymentIntent->id,
        'created_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
    ];

    kidstore_checkout_session_store($paymentIntent->id, $snapshot);
    $_SESSION['pending_stripe_payment_intent'] = $paymentIntent->id;
    $_SESSION['checkout_form_data'] = $fields;

    echo json_encode([
        'success' => true,
        'clientSecret' => $paymentIntent->client_secret,
        'paymentIntentId' => $paymentIntent->id,
    ]);
} catch (Throwable $e) {
    error_log('Stripe Payment Intent creation failed: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Stripe payment could not be initialised.']);
    exit;
}
