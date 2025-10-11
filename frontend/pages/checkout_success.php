<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$statusParam = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : '';
if (in_array($statusParam, ['cancel', 'canceled', 'open'], true)) {
    header('Location: checkout_payment.php?status=cancel');
    exit;
}

$sessionId = isset($_GET['session_id']) ? trim((string) $_GET['session_id']) : '';
$paymentIntentId = isset($_GET['payment_intent']) ? trim((string) $_GET['payment_intent']) : '';

if ($sessionId === '' && isset($_SESSION['pending_stripe_session'])) {
    $sessionId = (string) $_SESSION['pending_stripe_session'];
}

if ($paymentIntentId === '' && isset($_SESSION['pending_stripe_payment_intent'])) {
    $paymentIntentId = (string) $_SESSION['pending_stripe_payment_intent'];
}
$error = '';
$orderId = 0;
$storedData = [];

if ($sessionId === '' && $paymentIntentId === '') {
    $error = 'We could not find a payment reference for this checkout session.';
} elseif (!kidstore_stripe_is_configured()) {
    $error = 'Stripe payments are not configured. Please contact support to confirm your order.';
} else {
    try {
        if ($paymentIntentId !== '') {
            $result = kidstore_finalize_stripe_payment_intent($paymentIntentId);
            $record = $result['stored'] ?? kidstore_checkout_session_find($paymentIntentId);
            if (is_array($record)) {
                $orderId = (int) ($record['order_id'] ?? 0);
                $storedData = is_array($record['data'] ?? null) ? $record['data'] : [];
            } else {
                $orderId = (int) ($result['order']['order_id'] ?? 0);
                $storedData = $result['stored']['data'] ?? [];
            }
        } else {
            $result = kidstore_finalize_stripe_checkout_session($sessionId);
            $record = $result['stored'] ?? kidstore_checkout_session_find($sessionId);
            if (is_array($record)) {
                $orderId = (int) ($record['order_id'] ?? 0);
                $storedData = is_array($record['data'] ?? null) ? $record['data'] : [];
            } else {
                $orderId = (int) ($result['order']['order_id'] ?? 0);
                $storedData = $result['stored']['data'] ?? [];
            }
        }

        if ($orderId > 0) {
            $checkoutFields = is_array($result['checkout_fields'] ?? null) ? $result['checkout_fields'] : [];
            if (empty($checkoutFields)) {
                $checkoutFields = is_array($storedData['fields'] ?? null) ? $storedData['fields'] : [];
            }

            $fields = $checkoutFields;
            $shippingSnapshot = [
                'address_id' => $result['shipping_address_id'] ?? ($storedData['shipping_address_id'] ?? null),
                'recipient_name' => $fields['name'] ?? '',
                'phone' => $fields['phone'] ?? '',
                'address_line' => $fields['address'] ?? '',
                'city' => $fields['city'] ?? '',
                'postal_code' => $fields['postal_code'] ?? '',
                'country' => $fields['country'] ?? '',
            ];
            $shippingMeta = $result['shipping'] ?? ($storedData['shipping'] ?? []);
            if (is_array($shippingMeta)) {
                if (!isset($shippingSnapshot['method']) && isset($shippingMeta['method'])) {
                    $shippingSnapshot['method'] = $shippingMeta['method'];
                }
                if (!isset($shippingSnapshot['amount']) && isset($shippingMeta['amount'])) {
                    $shippingSnapshot['amount'] = (float) $shippingMeta['amount'];
                }
            }
            $_SESSION['customer_last_shipping'] = $shippingSnapshot;
            if (is_array($shippingMeta) && !empty($shippingMeta)) {
                $_SESSION['last_order_shipping'] = $shippingMeta;
                if (!empty($shippingMeta['method'])) {
                    $_SESSION['last_shipping_choice'] = $shippingMeta['method'];
                }
            }
            $_SESSION['last_order_total'] = $storedData['order_total'] ?? ($result['order']['total'] ?? ($storedData['cart_total'] ?? 0));
            unset($_SESSION['checkout_form_data'], $_SESSION['pending_stripe_session'], $_SESSION['pending_stripe_payment_intent']);
            clearCart();
            header('Location: order_confirmation.php?order_id=' . $orderId);
            exit;
        }

        $error = 'We completed your payment but could not locate the order record.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Checkout success handling failed: ' . $e->getMessage());
        $error = 'We could not verify your payment yet. Please reach out to our support team.';
    }
}

$prefix = KIDSTORE_FRONT_URL_PREFIX;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Checkout Status - Little Stars</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="<?php echo $prefix; ?>assets/styles.css" rel="stylesheet" />
    <style>
        .status-page {
            padding: 80px 0;
        }

        .status-card {
            max-width: 640px;
            margin: 0 auto;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(15, 23, 42, 0.08);
            padding: 40px;
            text-align: center;
        }

        .status-card h1 {
            font-size: 2rem;
            margin-bottom: 15px;
        }

        .status-card p {
            color: #475569;
            margin-bottom: 20px;
        }

        .status-card .actions {
            margin-top: 25px;
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .status-card .actions a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: 600;
        }

        .status-card .actions a.primary {
            background: linear-gradient(135deg, #22c55e, #16a34a);
            color: #fff;
        }

        .status-card .actions a.secondary {
            background: #f1f5f9;
            color: #475569;
        }
    </style>
</head>

<body>
    <?php include __DIR__ . '/../partials/header.php'; ?>
    <main>
        <section class="status-page">
            <div class="container">
                <div class="status-card">
                    <i class="fas fa-circle-exclamation" style="font-size:3rem;color:#f97316;margin-bottom:18px;"></i>
                    <h1>We&rsquo;re reviewing your payment</h1>
                    <p><?= htmlspecialchars($error); ?></p>
                    <p>If you were charged successfully, our team will confirm your order shortly.</p>
                    <div class="actions">
                        <a href="<?php echo $prefix; ?>pages/cart.php" class="secondary">
                            <i class="fas fa-shopping-cart"></i>
                            Back to Cart
                        </a>
                        <a href="<?php echo $prefix; ?>pages/contact.php" class="primary">
                            <i class="fas fa-headset"></i>
                            Contact Support
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
</body>

</html>