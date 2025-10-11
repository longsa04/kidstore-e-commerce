<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Unsupported request method.']);
    exit;
}

if (!kidstore_stripe_is_configured()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Stripe is not configured.']);
    exit;
}

$sessionId = isset($_GET['session_id']) ? trim((string) $_GET['session_id']) : '';
if ($sessionId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing Stripe session identifier.']);
    exit;
}

try {
    $session = kidstore_stripe_retrieve_checkout_session($sessionId);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Unable to retrieve Checkout session details.']);
    exit;
}

$stored = kidstore_checkout_session_find($sessionId);

$response = [
    'success' => true,
    'session' => [
        'id' => $session['id'] ?? $sessionId,
        'status' => $session['status'] ?? null,
        'payment_status' => $session['payment_status'] ?? null,
        'customer_email' => $session['customer_details']['email'] ?? null,
        'amount_total' => isset($session['amount_total']) ? ((int) $session['amount_total']) : null,
        'currency' => $session['currency'] ?? null,
    ],
];

if ($stored) {
    $response['stored'] = [
        'status' => $stored['status'] ?? null,
        'order_id' => $stored['order_id'] ?? null,
    ];
}

echo json_encode($response);
