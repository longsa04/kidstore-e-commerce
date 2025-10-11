<?php

declare(strict_types=1);

use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeObject;
use Stripe\Webhook;

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../../vendor/autoload.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Unsupported request method.']);
    exit;
}

$webhookSecret = kidstore_stripe_webhook_secret();
if ($webhookSecret === '') {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Stripe webhook secret is not configured.']);
    exit;
}

$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

try {
    $event = Webhook::constructEvent($payload, $signature, $webhookSecret);
} catch (UnexpectedValueException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid webhook payload.']);
    exit;
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid webhook signature.']);
    exit;
}

$eventType = (string) ($event->type ?? '');
$object = $event->data->object ?? null;
$sessionId = $object instanceof StripeObject && isset($object->id) ? (string) $object->id : '';

try {
    if ($sessionId !== '') {
        if (in_array($eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $sessionData = $object instanceof StripeObject ? $object->toArray() : [];
            $paymentStatus = strtolower((string) ($sessionData['payment_status'] ?? $sessionData['status'] ?? ''));

            if (in_array($paymentStatus, ['paid', 'complete', 'completed'], true)) {
                kidstore_finalize_stripe_checkout_session($sessionId, $sessionData);
            }
        }

        if (in_array($eventType, ['checkout.session.expired', 'checkout.session.async_payment_failed'], true)) {
            kidstore_checkout_session_mark_failed($sessionId);
        }
    }
} catch (Throwable $e) {
    error_log('Stripe webhook processing failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Webhook processing failed.']);
    exit;
}

http_response_code(200);
echo json_encode(['success' => true]);
