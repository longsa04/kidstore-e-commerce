<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . kidstore_frontend_url('pages/cart.php'));
    exit;
}

$csrfToken = kidstore_frontend_extract_request_csrf_token();
if (!kidstore_frontend_csrf_validate($csrfToken)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token mismatch.']);
    exit;
}

$sessionId = isset($_POST['session_id']) ? trim((string) $_POST['session_id']) : '';
if ($sessionId === '' && isset($_SESSION['pending_stripe_session'])) {
    $sessionId = (string) $_SESSION['pending_stripe_session'];
}

if ($sessionId !== '') {
    try {
        kidstore_checkout_session_mark_failed($sessionId);
    } catch (Throwable $e) {
        error_log('Failed to mark checkout session as cancelled: ' . $e->getMessage());
    }
}

unset(
    $_SESSION['checkout_form_data'],
    $_SESSION['pending_stripe_session'],
    $_SESSION['pending_stripe_payment_intent']
);

$cartUrl = kidstore_frontend_url('pages/cart.php');

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'redirect' => $cartUrl,
]);
