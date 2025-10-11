<?php
/**
 * Helpers for persisting and finalising Stripe Checkout sessions.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/stripe.php';
require_once __DIR__ . '/orders.php';

if (!function_exists('kidstore_checkout_session_store')) {
    /**
     * @param array<string, mixed> $payload
     */
    function kidstore_checkout_session_store(string $sessionId, array $payload): void
    {
        $pdo = kidstore_get_pdo();
        $email = strtolower(trim((string) ($payload['fields']['email'] ?? '')));
        if (isset($payload['user_id'])) {
            $value = $payload['user_id'];
            $payload['user_id'] = (is_numeric($value) && (int) $value > 0) ? (int) $value : null;
        }
        if (isset($payload['currency'])) {
            $payload['currency'] = strtolower((string) $payload['currency']);
        }
        $data = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($data === false) {
            throw new RuntimeException('Unable to encode checkout session payload.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO tbl_checkout_sessions (session_id, customer_email, data, status, order_id, created_at, updated_at)
             VALUES (:session_id, :customer_email, :data, :status, NULL, NOW(), NOW())
             ON DUPLICATE KEY UPDATE customer_email = VALUES(customer_email), data = VALUES(data), status = VALUES(status), updated_at = VALUES(updated_at), order_id = VALUES(order_id)'
        );
        $stmt->execute([
            'session_id' => $sessionId,
            'customer_email' => $email,
            'data' => $data,
            'status' => 'pending',
        ]);
    }
}

if (!function_exists('kidstore_checkout_session_update_payload')) {
    /**
     * Overwrite the stored payload for a checkout session record.
     *
     * @param array<string, mixed> $payload
     */
    function kidstore_checkout_session_update_payload(string $sessionId, array $payload): void
    {
        $pdo = kidstore_get_pdo();
        $data = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($data === false) {
            throw new RuntimeException('Unable to encode checkout session payload.');
        }

        $stmt = $pdo->prepare(
            'UPDATE tbl_checkout_sessions SET data = :data, updated_at = NOW() WHERE session_id = :session_id'
        );
        $stmt->execute([
            'data' => $data,
            'session_id' => $sessionId,
        ]);
    }
}

if (!function_exists('kidstore_checkout_session_find')) {
    /**
     * @return array<string, mixed>|null
     */
    function kidstore_checkout_session_find(string $sessionId): ?array
    {
        $pdo = kidstore_get_pdo();
        $stmt = $pdo->prepare('SELECT * FROM tbl_checkout_sessions WHERE session_id = :session_id LIMIT 1');
        $stmt->execute(['session_id' => $sessionId]);
        $record = $stmt->fetch();
        if (!$record) {
            return null;
        }

        $payload = json_decode((string) $record['data'], true);
        if (!is_array($payload)) {
            $payload = [];
        }

        if (isset($record['order_id'])) {
            $record['order_id'] = $record['order_id'] !== null ? (int) $record['order_id'] : null;
        }

        $record['data'] = $payload;

        return $record;
    }
}

if (!function_exists('kidstore_checkout_session_mark_status')) {
    function kidstore_checkout_session_mark_status(string $sessionId, string $status, ?int $orderId = null): void
    {
        $status = strtolower($status);
        if (!in_array($status, ['pending', 'completed', 'failed'], true)) {
            throw new InvalidArgumentException('Unsupported checkout session status provided.');
        }

        $pdo = kidstore_get_pdo();
        $stmt = $pdo->prepare(
            'UPDATE tbl_checkout_sessions SET status = :status, order_id = :order_id, updated_at = NOW() WHERE session_id = :session_id'
        );
        $stmt->execute([
            'status' => $status,
            'order_id' => $orderId,
            'session_id' => $sessionId,
        ]);
    }
}

if (!function_exists('kidstore_checkout_session_mark_failed')) {
    function kidstore_checkout_session_mark_failed(string $sessionId): void
    {
        kidstore_checkout_session_mark_status($sessionId, 'failed', null);
    }
}

if (!function_exists('kidstore_checkout_fields_from_stripe_session')) {
    /**
     * Extract customer and shipping fields from a Stripe checkout session.
     *
     * @return array<string, string>
     */
    function kidstore_checkout_fields_from_stripe_session(array $stripeSession): array
    {
        $customerDetails = [];
        if (isset($stripeSession['customer_details']) && is_array($stripeSession['customer_details'])) {
            $customerDetails = $stripeSession['customer_details'];
        }

        $shippingDetails = [];
        if (isset($stripeSession['shipping_details']) && is_array($stripeSession['shipping_details'])) {
            $shippingDetails = $stripeSession['shipping_details'];
        }

        $addressSource = [];
        if (isset($shippingDetails['address']) && is_array($shippingDetails['address'])) {
            $addressSource = $shippingDetails['address'];
        } elseif (isset($customerDetails['address']) && is_array($customerDetails['address'])) {
            $addressSource = $customerDetails['address'];
        }

        $addressParts = [];
        $line1 = isset($addressSource['line1']) ? trim((string) $addressSource['line1']) : '';
        $line2 = isset($addressSource['line2']) ? trim((string) $addressSource['line2']) : '';
        $state = isset($addressSource['state']) ? trim((string) $addressSource['state']) : '';

        if ($line1 !== '') {
            $addressParts[] = $line1;
        }
        if ($line2 !== '') {
            $addressParts[] = $line2;
        }
        if ($state !== '') {
            $addressParts[] = $state;
        }

        $city = isset($addressSource['city']) ? trim((string) $addressSource['city']) : '';
        $postal = isset($addressSource['postal_code']) ? trim((string) $addressSource['postal_code']) : '';
        $country = isset($addressSource['country']) ? strtoupper(trim((string) $addressSource['country'])) : '';
        if ($city === '' && $state !== '') {
            $city = $state;
        }

        $name = '';
        if (!empty($shippingDetails['name'])) {
            $name = trim((string) $shippingDetails['name']);
        } elseif (!empty($customerDetails['name'])) {
            $name = trim((string) $customerDetails['name']);
        }

        $email = '';
        if (!empty($customerDetails['email'])) {
            $email = strtolower(trim((string) $customerDetails['email']));
        }

        $phone = '';
        if (!empty($shippingDetails['phone'])) {
            $phone = trim((string) $shippingDetails['phone']);
        } elseif (!empty($customerDetails['phone'])) {
            $phone = trim((string) $customerDetails['phone']);
        }

        $address = implode(', ', $addressParts);

        return [
            'name' => $name !== '' ? $name : 'Guest Customer',
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
            'city' => $city,
            'postal_code' => $postal,
            'country' => $country,
            'payment_method' => 'Credit Card',
        ];
    }
}

if (!function_exists('kidstore_finalize_stripe_checkout_session')) {
    /**
     * Finalise a checkout session by creating an order when payment succeeds.
     *
     * @param array<string, mixed>|null $stripeSession
     * @return array<string, mixed>
     */
    function kidstore_finalize_stripe_checkout_session(string $sessionId, ?array $stripeSession = null): array
    {
        $record = kidstore_checkout_session_find($sessionId);
        if (!$record) {
            throw new RuntimeException('Checkout session could not be found.');
        }

        if (!empty($record['order_id'])) {
            return $record;
        }

        if ($stripeSession === null) {
            $stripeSession = kidstore_stripe_retrieve_checkout_session($sessionId);
        }

        $paymentStatus = strtolower((string) ($stripeSession['payment_status'] ?? $stripeSession['status'] ?? ''));
        if (!in_array($paymentStatus, ['paid', 'complete', 'completed'], true)) {
            throw new RuntimeException('Stripe checkout session is not marked as paid.');
        }

        $data = $record['data'];
        if (!is_array($data)) {
            throw new RuntimeException('Checkout session metadata is missing.');
        }

        $fields = $data['fields'] ?? [];
        $items = $data['items'] ?? [];
        if (empty($items)) {
            throw new RuntimeException('Checkout session data is incomplete.');
        }

        $providedFields = [];
        if (is_array($fields)) {
            foreach ($fields as $key => $value) {
                if (!is_string($value)) {
                    continue;
                }
                $trimmed = trim($value);
                if ($trimmed === '') {
                    continue;
                }
                $providedFields[$key] = $trimmed;
            }
        }

        $fields = kidstore_checkout_fields_from_stripe_session($stripeSession);
        if (!empty($providedFields)) {
            $fields = array_merge($fields, $providedFields);
        }

        if (empty($fields['email'])) {
            throw new RuntimeException('Stripe did not return an email address for this checkout.');
        }

        $shippingSnapshot = is_array($data['shipping'] ?? null) ? $data['shipping'] : [];
        $shippingOption = kidstore_checkout_shipping_option($shippingSnapshot['method'] ?? null);
        $shippingAmount = isset($shippingSnapshot['amount'])
            ? (float) $shippingSnapshot['amount']
            : (float) $shippingOption['amount'];
        if ($shippingAmount < 0) {
            $shippingAmount = 0.0;
        }
        $shippingAmount = round($shippingAmount, 2);
        $shippingSnapshot = [
            'method' => $shippingOption['key'],
            'label' => isset($shippingSnapshot['label']) && $shippingSnapshot['label'] !== ''
                ? (string) $shippingSnapshot['label']
                : (string) $shippingOption['label'],
            'amount' => $shippingAmount,
        ];

        $customer = kidstore_upsert_customer($fields);
        $shippingAddressId = kidstore_create_shipping_address((int) $customer['user_id'], [
            'recipient_name' => $fields['name'],
            'phone' => $fields['phone'],
            'address_line' => $fields['address'],
            'city' => $fields['city'],
            'postal_code' => $fields['postal_code'],
            'country' => $fields['country'],
        ]);

        $order = kidstore_create_order_with_items([
            'user_id' => (int) $customer['user_id'],
            'items' => $items,
            'payment_method' => 'Credit Card',
            'payment_status' => 'completed',
            'shipping_address_id' => $shippingAddressId,
            'payment_reference' => $sessionId,
            'shipping_amount' => $shippingSnapshot['amount'],
            'shipping_method' => $shippingSnapshot['method'],
        ]);

        $data['fields'] = $fields;
        $data['shipping_address_id'] = $shippingAddressId;
        $data['shipping'] = $shippingSnapshot;
        $data['finalised_at'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        try {
            kidstore_checkout_session_update_payload($sessionId, $data);
        } catch (Throwable $e) {
            error_log('Failed to persist checkout session payload: ' . $e->getMessage());
        }

        kidstore_checkout_session_mark_status($sessionId, 'completed', (int) $order['order_id']);

        $updatedRecord = kidstore_checkout_session_find($sessionId) ?: $record;

        return [
            'order' => $order,
            'customer' => $customer,
            'shipping_address_id' => $shippingAddressId,
            'shipping' => $shippingSnapshot,
            'stored' => $updatedRecord,
            'checkout_fields' => $fields,
            'stripe_session' => $stripeSession,
        ];
    }
}

if (!function_exists('kidstore_finalize_stripe_payment_intent')) {
    /**
     * Finalise a Stripe Payment Intent by creating an order when payment succeeds.
     *
     * @param array<string, mixed>|null $stripePaymentIntent
     * @return array<string, mixed>
     */
    function kidstore_finalize_stripe_payment_intent(string $paymentIntentId, ?array $stripePaymentIntent = null): array
    {
        $record = kidstore_checkout_session_find($paymentIntentId);
        if (!$record) {
            throw new RuntimeException('Payment intent details could not be found.');
        }

        if (!empty($record['order_id'])) {
            return [
                'order' => ['order_id' => (int) $record['order_id']],
                'stored' => $record,
            ];
        }

        if ($stripePaymentIntent === null) {
            $stripePaymentIntent = kidstore_stripe_api_request('GET', '/v1/payment_intents/' . urlencode($paymentIntentId));
        }

        if (!is_array($stripePaymentIntent)) {
            throw new RuntimeException('Stripe returned an invalid payment intent response.');
        }

        $status = strtolower((string) ($stripePaymentIntent['status'] ?? ''));
        if ($status !== 'succeeded') {
            throw new RuntimeException('Stripe payment intent is not marked as succeeded.');
        }

        $data = $record['data'] ?? null;
        if (!is_array($data)) {
            throw new RuntimeException('Payment intent metadata is missing.');
        }

        $fields = $data['fields'] ?? [];
        $items = $data['items'] ?? [];
        if (empty($fields) || empty($items)) {
            throw new RuntimeException('Payment intent data is incomplete.');
        }

        $shippingSnapshot = is_array($data['shipping'] ?? null) ? $data['shipping'] : [];
        $shippingOption = kidstore_checkout_shipping_option($shippingSnapshot['method'] ?? null);
        $shippingAmount = isset($shippingSnapshot['amount'])
            ? (float) $shippingSnapshot['amount']
            : (float) $shippingOption['amount'];
        if ($shippingAmount < 0) {
            $shippingAmount = 0.0;
        }
        $shippingAmount = round($shippingAmount, 2);
        $shippingSnapshot = [
            'method' => $shippingOption['key'],
            'label' => isset($shippingSnapshot['label']) && $shippingSnapshot['label'] !== ''
                ? (string) $shippingSnapshot['label']
                : (string) $shippingOption['label'],
            'amount' => $shippingAmount,
        ];

        $customer = kidstore_upsert_customer($fields);
        $shippingAddressId = kidstore_create_shipping_address((int) $customer['user_id'], [
            'recipient_name' => $fields['name'],
            'phone' => $fields['phone'],
            'address_line' => $fields['address'],
            'city' => $fields['city'],
            'postal_code' => $fields['postal_code'],
            'country' => $fields['country'],
        ]);

        $order = kidstore_create_order_with_items([
            'user_id' => (int) $customer['user_id'],
            'items' => $items,
            'payment_method' => 'Credit Card',
            'payment_status' => 'completed',
            'shipping_address_id' => $shippingAddressId,
            'payment_reference' => $paymentIntentId,
            'shipping_amount' => $shippingSnapshot['amount'],
            'shipping_method' => $shippingSnapshot['method'],
        ]);

        kidstore_checkout_session_mark_status($paymentIntentId, 'completed', (int) $order['order_id']);

        return [
            'order' => $order,
            'customer' => $customer,
            'shipping_address_id' => $shippingAddressId,
            'shipping' => $shippingSnapshot,
            'stored' => kidstore_checkout_session_find($paymentIntentId),
        ];
    }
}
