<?php

declare(strict_types=1);

use Stripe\StripeClient;

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../../vendor/autoload.php'; // ensure Stripe SDK is loaded

header('Content-Type: application/json');

// --- Validate request ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Unsupported request method.']);
    exit;
}

if (!kidstore_stripe_is_configured()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Stripe Checkout is not configured.']);
    exit;
}

// --- CSRF token check ---
$csrfToken = kidstore_frontend_extract_request_csrf_token();
if (!kidstore_frontend_csrf_validate($csrfToken)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh and try again.']);
    exit;
}

// --- Parse request body ---
try {
    $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
    exit;
}

if (!is_array($payload)) {
    $payload = [];
}

$currentUser = kidstore_current_user();
$rememberShipping = true;
if (array_key_exists('remember_details', $payload)) {
    $rememberShipping = in_array($payload['remember_details'], [true, 1, '1', 'true', 'on', 'yes'], true);
}
$shippingOptionInput = isset($payload['shipping_method']) ? (string) $payload['shipping_method'] : null;
$shippingOption = kidstore_checkout_shipping_option($shippingOptionInput);
$shippingMethodKey = (string) $shippingOption['key'];
$shippingLabel = (string) $shippingOption['label'];
$shippingAmount = max(0.0, (float) $shippingOption['amount']);
$uiMode = 'embedded';
if (isset($payload['ui_mode']) && is_string($payload['ui_mode'])) {
    $candidateUiMode = strtolower(trim($payload['ui_mode']));
    if (in_array($candidateUiMode, ['embedded', 'hosted'], true)) {
        $uiMode = $candidateUiMode;
    }
}

// --- Determine checkout fields ---
$requestedFields = [
    'name' => isset($payload['name']) ? (string) $payload['name'] : '',
    'email' => isset($payload['email']) ? (string) $payload['email'] : '',
    'phone' => isset($payload['phone']) ? (string) $payload['phone'] : '',
    'address' => isset($payload['address']) ? (string) $payload['address'] : '',
    'city' => isset($payload['city']) ? (string) $payload['city'] : '',
    'postal_code' => isset($payload['postal_code']) ? (string) $payload['postal_code'] : '',
    'country' => isset($payload['country']) ? (string) $payload['country'] : '',
    'payment_method' => isset($payload['payment_method']) ? (string) $payload['payment_method'] : 'Credit Card',
];

$hasExplicitFields = false;
foreach (['name', 'email', 'phone', 'address', 'city', 'postal_code', 'country'] as $fieldKey) {
    if (trim($requestedFields[$fieldKey]) !== '') {
        $hasExplicitFields = true;
        break;
    }
}

$fields = [];
$fieldsValidated = false;
if ($hasExplicitFields) {
    try {
        $fields = kidstore_validate_checkout_fields($requestedFields);
        kidstore_checkout_assert_email_access($fields);
        $fieldsValidated = true;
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
} else {
    $fields = [
        'name' => '',
        'email' => '',
        'phone' => '',
        'address' => '',
        'city' => '',
        'postal_code' => '',
        'country' => '',
        'payment_method' => 'Credit Card',
    ];

    $lastShipping = $_SESSION['customer_last_shipping'] ?? null;
    if (is_array($lastShipping) && !empty($lastShipping)) {
        $fields['name'] = trim((string) ($lastShipping['recipient_name'] ?? $fields['name']));
        $fields['phone'] = trim((string) ($lastShipping['phone'] ?? $fields['phone']));
        $fields['address'] = trim((string) ($lastShipping['address_line'] ?? $fields['address']));
        $fields['city'] = trim((string) ($lastShipping['city'] ?? $fields['city']));
        $fields['postal_code'] = trim((string) ($lastShipping['postal_code'] ?? $fields['postal_code']));
        $fields['country'] = trim((string) ($lastShipping['country'] ?? $fields['country']));
    }

    if (is_array($currentUser)) {
        if ($fields['name'] === '' && !empty($currentUser['name'])) {
            $fields['name'] = (string) $currentUser['name'];
        }
        if ($fields['email'] === '' && !empty($currentUser['email'])) {
            $fields['email'] = strtolower((string) $currentUser['email']);
        }
    }
}

$currentUserId = (int) ($currentUser['user_id'] ?? 0);
$currentUserId = $currentUserId > 0 ? $currentUserId : null;
$fields['shipping_method'] = $shippingMethodKey;

// --- Load cart items ---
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
$orderTotal = $cartTotal + $shippingAmount;

// --- Build Stripe line items ---
$lineItems = [];
foreach ($cartItems as $productId => $item) {
    $quantity = max(1, (int) ($item['quantity'] ?? 1));
    $price = (float) ($item['price'] ?? 0);
    if ($price <= 0.0) {
        continue;
    }

    $lineItem = [
        'quantity' => $quantity,
        'price_data' => [
            'currency' => $currency,
            'product_data' => [
                'name' => (string) ($item['name'] ?? 'Item #' . $productId),
            ],
            'unit_amount' => (int) round($price * 100),
        ],
    ];

    if (!empty($item['image'])) {
        $imageUrl = (string) $item['image'];
        if (preg_match('#^https?://#i', $imageUrl) !== 1) {
            if (strpos($imageUrl, '//') === 0) {
                $imageUrl = 'https:' . $imageUrl;
            } else {
                $imageUrl = rtrim(kidstore_app_origin(), '/') . '/' . ltrim($imageUrl, '/');
            }
        }

        if (filter_var($imageUrl, FILTER_VALIDATE_URL)) {
            $lineItem['price_data']['product_data']['images'] = [$imageUrl];
        }
    }

    $lineItems[] = $lineItem;
}

if ($shippingAmount > 0) {
    $lineItems[] = [
        'quantity' => 1,
        'price_data' => [
            'currency' => $currency,
            'product_data' => [
                'name' => 'Shipping - ' . $shippingLabel,
            ],
            'unit_amount' => (int) round($shippingAmount * 100),
        ],
    ];
}

if (empty($lineItems)) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Unable to build Stripe line items for your cart.']);
    exit;
}

// --- Prepare Stripe client ---
$secretKey = kidstore_stripe_secret_key();
$stripe = new StripeClient($secretKey);

// --- Determine customer parameters ---
$stripeCustomerId = null;
if (!empty($payload['stripe_customer_id']) && is_string($payload['stripe_customer_id'])) {
    $candidate = trim($payload['stripe_customer_id']);
    if ($candidate !== '' && preg_match('/^cus_[A-Za-z0-9]+$/', $candidate) === 1) {
        $stripeCustomerId = $candidate;
    }
}

$allowedCountries = ['KH', 'SG', 'PH', 'MY', 'ID', 'TH', 'VN', 'IN', 'JP', 'KR', 'CN', 'HK', 'TW', 'AE', 'SA', 'QA'];
$returnUrl = kidstore_frontend_absolute_url('pages/checkout_success.php?session_id={CHECKOUT_SESSION_ID}');
$returnUrlValid = filter_var($returnUrl, FILTER_VALIDATE_URL) ? $returnUrl : kidstore_app_origin() . '/';
$cancelUrl = kidstore_frontend_absolute_url('pages/checkout_cancelled.php');
$cancelUrlValid = filter_var($cancelUrl, FILTER_VALIDATE_URL) ? $cancelUrl : kidstore_app_origin() . '/';
$sessionParams = [
    'mode' => 'payment',
    'line_items' => $lineItems,
    'billing_address_collection' => 'auto',
    'payment_method_types' => ['card'],
    'customer_creation' => 'if_required',
    'metadata' => array_filter([
        'kidstore_customer_email' => $fields['email'] ?? '',
        'kidstore_cart_total' => number_format($cartTotal, 2, '.', ''),
        'kidstore_cart_currency' => strtoupper($currency),
        'kidstore_shipping_method' => $shippingMethodKey,
        'kidstore_shipping_amount' => number_format($shippingAmount, 2, '.', ''),
        'kidstore_shipping_label' => $shippingLabel,
        'kidstore_order_total' => number_format($orderTotal, 2, '.', ''),
        'kidstore_user_id' => $currentUserId !== null ? (string) $currentUserId : null,
        'kidstore_fields_source' => $fieldsValidated ? 'form' : 'inferred',
    ], static fn($value) => $value !== null && $value !== ''),
    'phone_number_collection' => ['enabled' => true],
    'shipping_address_collection' => [
        'allowed_countries' => $allowedCountries,
    ],
];

$responsePayload = [
    'success' => true,
];

if ($uiMode === 'embedded') {
    $sessionParams['ui_mode'] = 'embedded';
    $sessionParams['return_url'] = $returnUrlValid;
} else {
    $sessionParams['success_url'] = $returnUrlValid;
    $sessionParams['cancel_url'] = $cancelUrlValid;
}

if ($stripeCustomerId !== null) {
    $sessionParams['customer'] = $stripeCustomerId;
} elseif (!empty($fields['email'])) {
    $sessionParams['customer_email'] = $fields['email'];
}

// --- Create Checkout Session ---
try {
    $checkoutSession = $stripe->checkout->sessions->create($sessionParams);

    $sessionSnapshot = [
        'fields' => $fields,
        'items' => $cartItems,
        'cart_total' => $cartTotal,
        'order_total' => $orderTotal,
        'currency' => $currency,
        'user_id' => $currentUserId,
        'mode' => 'payment',
        'ui_mode' => $uiMode,
        'stripe_customer_id' => $stripeCustomerId,
        'created_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        'fields_validated' => $fieldsValidated,
        'shipping' => [
            'method' => $shippingMethodKey,
            'label' => $shippingLabel,
            'amount' => $shippingAmount,
        ],
    ];

    kidstore_checkout_session_store($checkoutSession->id, $sessionSnapshot);
    $_SESSION['pending_stripe_session'] = $checkoutSession->id;
    if ($rememberShipping) {
        $_SESSION['customer_last_shipping'] = [
            'recipient_name' => $fields['name'] ?? '',
            'phone' => $fields['phone'] ?? '',
            'address_line' => $fields['address'] ?? '',
            'city' => $fields['city'] ?? '',
            'postal_code' => $fields['postal_code'] ?? '',
            'country' => $fields['country'] ?? '',
        ];
        $_SESSION['last_shipping_choice'] = $shippingMethodKey;
    }

    $responsePayload['sessionId'] = $checkoutSession->id;
    if ($uiMode === 'embedded') {
        $responsePayload['clientSecret'] = $checkoutSession->client_secret;
    } else {
        $responsePayload['url'] = $checkoutSession->url;
    }

    echo json_encode($responsePayload);
} catch (Throwable $e) {
    error_log('Stripe Checkout session creation failed: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Stripe session failed: ' . $e->getMessage()]);
}
