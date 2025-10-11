<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$prefix = KIDSTORE_FRONT_URL_PREFIX;
$items = getCartItems();
$cartTotal = getCartTotal();
$stripeEnabled = kidstore_stripe_is_configured();
$stripePublishableKey = $stripeEnabled ? kidstore_stripe_publishable_key() : '';
$currency = strtoupper(kidstore_stripe_currency());
$currentUser = kidstore_current_user();

if (empty($items)) {
    header('Location: cart.php');
    exit;
}

$shippingOptions = kidstore_checkout_shipping_options();
$shippingDefaults = kidstore_checkout_default_shipping_profile($shippingOptions);
$defaultShippingKey = (string) ($shippingDefaults['shipping_method'] ?? 'standard');

$sessionShipping = $_SESSION['checkout_form_data'] ?? [];
$lastShipping = $_SESSION['customer_last_shipping'] ?? [];

$formData = array_merge(
    $shippingDefaults,
    is_array($lastShipping) ? [
        'name' => $lastShipping['recipient_name'] ?? '',
        'phone' => $lastShipping['phone'] ?? '',
        'address' => $lastShipping['address_line'] ?? '',
        'city' => $lastShipping['city'] ?? '',
        'postal_code' => $lastShipping['postal_code'] ?? '',
        'country' => $lastShipping['country'] ?? 'Cambodia',
    ] : [],
    is_array($sessionShipping) ? $sessionShipping : []
);

if ($formData['email'] === '' && is_array($currentUser) && !empty($currentUser['email'])) {
    $formData['email'] = (string) $currentUser['email'];
}

$preferredShipping = $formData['shipping_method'] ?? ($_SESSION['last_shipping_choice'] ?? $defaultShippingKey);
if (!isset($shippingOptions[$preferredShipping])) {
    $preferredShipping = $defaultShippingKey;
}
$formData['shipping_method'] = $preferredShipping;
$formData['remember_details'] = array_key_exists('remember_details', $formData)
    ? in_array($formData['remember_details'], [true, 1, '1', 'true', 'on', 'yes'], true)
    : true;

$asiaCountries = [
    ['code' => 'KH', 'name' => 'Cambodia'],
    ['code' => 'SG', 'name' => 'Singapore'],
    ['code' => 'PH', 'name' => 'Philippines'],
    ['code' => 'MY', 'name' => 'Malaysia'],
    ['code' => 'ID', 'name' => 'Indonesia'],
    ['code' => 'TH', 'name' => 'Thailand'],
    ['code' => 'VN', 'name' => 'Vietnam'],
    ['code' => 'IN', 'name' => 'India'],
    ['code' => 'JP', 'name' => 'Japan'],
    ['code' => 'KR', 'name' => 'South Korea'],
    ['code' => 'CN', 'name' => 'China'],
    ['code' => 'HK', 'name' => 'Hong Kong'],
    ['code' => 'TW', 'name' => 'Taiwan'],
    ['code' => 'AE', 'name' => 'United Arab Emirates'],
    ['code' => 'SA', 'name' => 'Saudi Arabia'],
    ['code' => 'QA', 'name' => 'Qatar'],
];
/**
 * Find a country configuration by name.
 *
 * @param array<int, array<string, string>> $countries
 */
function kidstore_checkout_find_country(array $countries, string $name): ?array
{
    foreach ($countries as $country) {
        if (strcasecmp($country['name'], $name) === 0) {
            return $country;
        }
    }

    return null;
}

$selectedCountry = $formData['country'];
$countryMeta = kidstore_checkout_find_country($asiaCountries, $selectedCountry) ?? kidstore_checkout_find_country($asiaCountries, 'Cambodia');
if ($countryMeta === null) {
    $countryMeta = $asiaCountries[0];
}
$formData['country'] = $countryMeta['name'];
$selectedShippingOption = kidstore_checkout_shipping_option($formData['shipping_method']);
$shippingAmount = max(0.0, (float) $selectedShippingOption['amount']);
$orderTotal = $cartTotal + $shippingAmount;

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST[KIDSTORE_FRONTEND_CSRF_FIELD] ?? null;
    if (!kidstore_frontend_csrf_validate(is_string($token) ? $token : null)) {
        $error = 'We could not validate your request. Please refresh the page and try again.';
    } elseif (!$stripeEnabled) {
        $error = 'Online payments are temporarily unavailable. Please contact support.';
    } else {
        $submitted = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'address' => trim((string) ($_POST['address'] ?? '')),
            'city' => trim((string) ($_POST['city'] ?? '')),
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
            'country' => trim((string) ($_POST['country'] ?? '')),
            'shipping_method' => trim((string) ($_POST['shipping_method'] ?? $formData['shipping_method'])),
            'remember_details' => isset($_POST['remember_details']) ? '1' : '0',
        ];

        $formData = array_merge($formData, $submitted);
        $formData['remember_details'] = in_array($formData['remember_details'], [true, 1, '1', 'true', 'on', 'yes'], true);
        if (!isset($shippingOptions[$formData['shipping_method']])) {
            $formData['shipping_method'] = $defaultShippingKey;
        }
        $countryMeta = kidstore_checkout_find_country($asiaCountries, $formData['country']) ?? $countryMeta;
        $formData['country'] = $countryMeta['name'];
        $selectedShippingOption = kidstore_checkout_shipping_option($formData['shipping_method']);
        $shippingAmount = max(0.0, (float) $selectedShippingOption['amount']);
        $orderTotal = $cartTotal + $shippingAmount;
        $_SESSION['checkout_form_data'] = $formData;

        $requiredFields = [
            'name' => 'full name',
            'email' => 'email address',
            'phone' => 'phone number',
            'address' => 'street address',
            'city' => 'city',
            'postal_code' => 'postal code',
        ];

        try {
            foreach ($requiredFields as $key => $label) {
                if ($formData[$key] === '') {
                    throw new InvalidArgumentException(sprintf('Please provide your %s.', $label));
                }
            }

            if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Please provide a valid email address.');
            }

            $checkoutFields = array_merge($formData, [
                'phone' => $formData['phone'],
                'payment_method' => 'Credit Card',
            ]);
            kidstore_checkout_assert_email_access($checkoutFields);

            $lineItems = [];
            foreach ($items as $productId => $item) {
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $price = (float) ($item['price'] ?? 0);
                if ($price <= 0.0) {
                    continue;
                }

                $lineItem = [
                    'quantity' => $quantity,
                    'price_data' => [
                        'currency' => strtolower($currency),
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

                    $lineItem['price_data']['product_data']['images'] = [$imageUrl];
            }

            $lineItems[] = $lineItem;
        }

        if ($shippingAmount > 0) {
            $lineItems[] = [
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($currency),
                    'product_data' => [
                        'name' => 'Shipping - ' . $selectedShippingOption['label'],
                    ],
                    'unit_amount' => (int) round($shippingAmount * 100),
                ],
            ];
        }

        if (empty($lineItems)) {
            throw new RuntimeException('We could not build the order details for Stripe Checkout.');
        }

            $allowedCountryCodes = array_column($asiaCountries, 'code');
            $successUrl = kidstore_frontend_absolute_url('pages/checkout_success.php?session_id={CHECKOUT_SESSION_ID}');
            $cancelUrl = kidstore_frontend_absolute_url('pages/checkout_cancelled.php');

            $sessionParams = [
                'mode' => 'payment',
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'line_items' => $lineItems,
                'billing_address_collection' => 'auto',
                'payment_method_types' => ['card'],
                'customer_creation' => 'if_required',
                'customer_email' => $checkoutFields['email'],
                'shipping_address_collection' => [
                    'allowed_countries' => $allowedCountryCodes,
                ],
                'metadata' => [
                    'kidstore_customer_email' => $checkoutFields['email'],
                    'kidstore_cart_total' => number_format($cartTotal, 2, '.', ''),
                    'kidstore_cart_currency' => $currency,
                    'kidstore_shipping_method' => $formData['shipping_method'],
                    'kidstore_shipping_amount' => number_format($shippingAmount, 2, '.', ''),
                    'kidstore_shipping_label' => $selectedShippingOption['label'],
                    'kidstore_order_total' => number_format($orderTotal, 2, '.', ''),
                ],
            ];

            $checkoutSession = kidstore_stripe_create_checkout_session($sessionParams);
            if (empty($checkoutSession['id']) || empty($checkoutSession['url'])) {
                throw new RuntimeException('Stripe returned an unexpected response. Please try again.');
            }

            $snapshot = [
                'fields' => $checkoutFields,
                'items' => $items,
                'cart_total' => $cartTotal,
                'order_total' => $orderTotal,
                'currency' => strtolower($currency),
                'user_id' => isset($currentUser['user_id']) ? (int) $currentUser['user_id'] : null,
                'mode' => 'payment',
                'ui_mode' => 'hosted',
                'stripe_customer_id' => null,
                'created_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'fields_validated' => true,
                'shipping' => [
                    'method' => $formData['shipping_method'],
                    'label' => $selectedShippingOption['label'],
                    'amount' => $shippingAmount,
                ],
            ];

            kidstore_checkout_session_store($checkoutSession['id'], $snapshot);
            $_SESSION['pending_stripe_session'] = $checkoutSession['id'];
            if ($formData['remember_details']) {
                $_SESSION['customer_last_shipping'] = [
                    'recipient_name' => $checkoutFields['name'],
                    'phone' => $checkoutFields['phone'],
                    'address_line' => $checkoutFields['address'],
                    'city' => $checkoutFields['city'],
                    'postal_code' => $checkoutFields['postal_code'],
                    'country' => $checkoutFields['country'],
                ];
                $_SESSION['last_shipping_choice'] = $formData['shipping_method'];
            }

            unset($_SESSION['checkout_error']);
            header('Location: ' . $checkoutSession['url']);
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            error_log('Checkout initialisation failed: ' . $e->getMessage());
            $_SESSION['checkout_form_data'] = $formData;
        }
    }
}

$csrfToken = kidstore_frontend_csrf_token();

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="kidstore-csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
    <title>Checkout - Little Stars</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="<?= $prefix; ?>assets/styles.css" rel="stylesheet" />
    <style>
        body {
            background: #f7f8fc;
            font-family: 'Poppins', 'Segoe UI', sans-serif;
            color: #1f2937;
        }

        .checkout-page {
            padding: 60px 20px;
        }

        .checkout-container {
            max-width: 1080px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
            gap: 32px;
            align-items: start;
        }

        .checkout-card {
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            padding: 32px;
        }

        .checkout-card h2 {
            font-size: 1.5rem;
            margin-bottom: 6px;
        }

        .checkout-card p.description {
            margin-top: 0;
            margin-bottom: 24px;
            color: #64748b;
        }

        form.checkout-form {
            display: grid;
            gap: 18px;
        }

        form.checkout-form label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            color: #1e293b;
        }

        form.checkout-form input,
        form.checkout-form select,
        form.checkout-form textarea {
            width: 100%;
            padding: 14px 16px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            background: #f9fbff;
            transition: border-color .2s ease, box-shadow .2s ease;
            font-size: 0.95rem;
        }

        form.checkout-form input:focus,
        form.checkout-form select:focus,
        form.checkout-form textarea:focus {
            border-color: #6366f1;
            outline: none;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
            background: #fff;
        }

        .remember-shipping {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9rem;
            color: #475569;
        }
        .remember-shipping input {
            width: auto;
            accent-color: #6366f1;
        }

        .checkout-actions {
            margin-top: 12px;
            display: grid;
            gap: 12px;
        }

        .checkout-actions button {
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: #fff;
            border: none;
            padding: 16px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 1rem;
            width: 100%;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .checkout-actions button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 30px rgba(99, 102, 241, 0.24);
        }

        .checkout-actions button:disabled {
            opacity: .65;
            cursor: not-allowed;
            box-shadow: none;
        }

        .checkout-actions .button-secondary {
            background: #f1f5f9;
            color: #475569;
            box-shadow: none;
        }
        .checkout-actions .button-secondary:hover {
            background: #e2e8f0;
        }

        .checkout-summary h3 {
            font-size: 1.25rem;
            margin-bottom: 18px;
        }

        .summary-items {
            list-style: none;
            padding: 0;
            margin: 0 0 20px;
            display: grid;
            gap: 14px;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            color: #475569;
        }

        .summary-item strong {
            color: #0f172a;
        }

        .summary-meta {
            margin-bottom: 16px;
            display: grid;
            gap: 6px;
        }
        .summary-line {
            display: flex;
            justify-content: space-between;
            color: #475569;
            font-size: 0.95rem;
        }
        .summary-line span:last-child {
            font-weight: 600;
            color: #0f172a;
        }

        .checkout-total {
            border-top: 1px solid #e2e8f0;
            padding-top: 16px;
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            font-size: 1.15rem;
            font-weight: 600;
        }

        .checkout-alert {
            margin-bottom: 20px;
            padding: 16px 18px;
            border-radius: 14px;
            display: flex;
            gap: 12px;
            align-items: flex-start;
            border: 1px solid rgba(248, 113, 113, 0.32);
            background: #fef2f2;
            color: #b91c1c;
        }

        .checkout-alert i {
            font-size: 1.25rem;
            margin-top: 3px;
        }

        @media (max-width: 900px) {
            .checkout-container {
                grid-template-columns: 1fr;
            }

            .checkout-card {
                padding: 24px;
            }

            .checkout-actions button {
                font-size: 0.95rem;
            }
        }
    </style>
</head>

<body>
    <section class="checkout-page">
        <div class="checkout-container">
            <div class="checkout-card">
                <h2>Shipping Details</h2>
                <p class="description">We'll use these details to email your receipt and deliver your order.</p>

                <?php
                $hasError = $error !== null;
                $errorMessage = $hasError ? htmlspecialchars($error, ENT_QUOTES, 'UTF-8') : '';
                ?>
                <div class="checkout-alert" id="checkout-error" <?= $hasError ? '' : 'style="display:none;"'; ?>>
                    <i class="fas fa-circle-exclamation"></i>
                    <div>
                        <strong>We couldn't start the checkout.</strong>
                        <div id="checkout-error-message"><?= $errorMessage; ?></div>
                    </div>
                </div>

                <form method="post" class="checkout-form" novalidate data-stripe-key="<?= htmlspecialchars($stripePublishableKey, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="<?= KIDSTORE_FRONTEND_CSRF_FIELD; ?>" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />

                    <div>
                        <label for="name">Full name</label>
                        <input type="text" id="name" name="name" required maxlength="120" value="<?= htmlspecialchars($formData['name'], ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>

                    <div>
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" required maxlength="160" value="<?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>

                    <div>
                        <label for="phone">Phone number</label>
                        <input type="tel" id="phone" name="phone" required maxlength="40" value="<?= htmlspecialchars($formData['phone'], ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>

                    <div>
                        <label for="address">Street address</label>
                        <textarea id="address" name="address" rows="2" required><?= htmlspecialchars($formData['address'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <div>
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" required maxlength="120" value="<?= htmlspecialchars($formData['city'], ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>

                    <div>
                        <label for="postal_code">Postal code</label>
                        <input type="text" id="postal_code" name="postal_code" required maxlength="30" value="<?= htmlspecialchars($formData['postal_code'], ENT_QUOTES, 'UTF-8'); ?>" />
                    </div>

                    <div>
                        <label for="country">Country/Region</label>
                        <select id="country" name="country" required>
                            <?php foreach ($asiaCountries as $country): ?>
                                <option value="<?= htmlspecialchars($country['name'], ENT_QUOTES, 'UTF-8'); ?>" <?= $country['name'] === $formData['country'] ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($country['name'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    </div>

                    <div>
                        <label for="shipping_method">Delivery method</label>
                        <select id="shipping_method" name="shipping_method" required>
                            <?php foreach ($shippingOptions as $key => $option): ?>
                                <?php $optionAmount = (float) ($option['amount'] ?? 0); ?>
                                <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" data-amount="<?= number_format($optionAmount, 2, '.', ''); ?>" <?= $formData['shipping_method'] === $key ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($option['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($optionAmount > 0): ?>
                                        (+$<?= kidstore_format_price($optionAmount); ?>)
                                    <?php else: ?>
                                        (Free)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <label class="remember-shipping">
                        <input type="checkbox" name="remember_details" value="1" <?= $formData['remember_details'] ? 'checked' : ''; ?> />
                        Save these shipping details for next time
                    </label>

                    <div class="checkout-actions">
                        <button type="submit" <?= $stripeEnabled ? '' : 'disabled'; ?>>
                            <?= $stripeEnabled ? 'Proceed to secure checkout' : 'Stripe is unavailable right now'; ?>
                        </button>
                        <button type="button" class="button-secondary" id="cancel-checkout-button">
                            Cancel and return to cart
                        </button>
                    </div>
                </form>
            </div>

            <aside class="checkout-card checkout-summary">
                <h3>Order summary</h3>
                
                <ul class="summary-items">
                    <?php foreach ($items as $item): ?>
                        <li class="summary-item">
                            <span><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?> &times; <?= (int) ($item['quantity'] ?? 1); ?></span>
                            <strong>$<?= kidstore_format_price((float) ($item['price'] ?? 0) * (int) ($item['quantity'] ?? 1)); ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="summary-meta">
                    <div class="summary-line">
                        <span>Subtotal</span>
                        <span id="summary-subtotal" data-amount="<?= number_format($cartTotal, 2, '.', ''); ?>">
                            $<?= kidstore_format_price($cartTotal); ?> <?= htmlspecialchars($currency, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="summary-line">
                        <span>Shipping</span>
                        <span id="summary-shipping" data-amount="<?= number_format($shippingAmount, 2, '.', ''); ?>">
                            <?php if ($shippingAmount <= 0.0): ?>
                                Free
                            <?php else: ?>
                                $<?= kidstore_format_price($shippingAmount); ?> <?= htmlspecialchars($currency, ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                <div class="checkout-total">
                    <span>Total due</span>
                    <span id="summary-total" data-currency="<?= htmlspecialchars($currency, ENT_QUOTES, 'UTF-8'); ?>">
                        $<?= kidstore_format_price($orderTotal); ?> <?= htmlspecialchars($currency, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <p class="description">Stripe Checkout securely handles your payment. You can review your order before it's finalised.</p>
            </aside>
        </div>
    </section>
    <script src="https://js.stripe.com/v3/"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var form = document.querySelector('.checkout-form');
            if (!form) {
                return;
            }

            var stripeKey = form.getAttribute('data-stripe-key');
            if (!stripeKey || !window.Stripe) {
                return;
            }

            var stripe = Stripe(stripeKey);
            var submitButton = form.querySelector('button[type="submit"]');
            var errorBox = document.getElementById('checkout-error');
            var errorMessage = document.getElementById('checkout-error-message');

            var headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            };
            var csrfMeta = document.querySelector('meta[name="kidstore-csrf-token"]');
            if (csrfMeta) {
                var token = csrfMeta.getAttribute('content') || '';
                if (token) {
                    headers['X-Kidstore-CSRF'] = token;
                }
            }

            var endpoint = '<?= $prefix; ?>actions/create_checkout_session.php';
            var shippingSelect = form.querySelector('#shipping_method');
            var rememberCheckbox = form.querySelector('input[name="remember_details"]');
            var summarySubtotal = document.getElementById('summary-subtotal');
            var summaryShipping = document.getElementById('summary-shipping');
            var summaryTotal = document.getElementById('summary-total');
            var subtotalValue = summarySubtotal ? parseFloat(summarySubtotal.dataset.amount || '0') : 0;
            var currencyCode = summaryTotal ? (summaryTotal.getAttribute('data-currency') || 'USD') : 'USD';

            function updateTotalsFromShipping() {
                if (!summaryTotal || !summaryShipping) {
                    return;
                }
                var shippingAmount = 0;
                if (shippingSelect) {
                    var option = shippingSelect.options[shippingSelect.selectedIndex];
                    shippingAmount = option ? parseFloat(option.getAttribute('data-amount') || '0') : 0;
                }
                if (summaryShipping) {
                    if (shippingAmount <= 0) {
                        summaryShipping.textContent = 'Free';
                    } else {
                        summaryShipping.textContent = '$' + shippingAmount.toFixed(2) + ' ' + currencyCode;
                    }
                }
                if (summaryTotal) {
                    var totalAmount = subtotalValue + shippingAmount;
                    summaryTotal.textContent = '$' + totalAmount.toFixed(2) + ' ' + currencyCode;
                }
            }

            updateTotalsFromShipping();
            if (shippingSelect) {
                shippingSelect.addEventListener('change', updateTotalsFromShipping);
            }

            var cancelButton = document.getElementById('cancel-checkout-button');
            if (cancelButton) {
                cancelButton.addEventListener('click', function() {
                    if (cancelButton.disabled) {
                        return;
                    }
                    cancelButton.disabled = true;
                    cancelButton.textContent = 'Cancelling...';
                    fetch('<?= $prefix; ?>actions/cancel_checkout.php', {
                        method: 'POST',
                        headers: headers,
                        body: JSON.stringify({})
                    }).then(function(response) {
                        if (!response.ok) {
                            throw new Error('Unable to cancel checkout.');
                        }
                        return response.json();
                    }).then(function(data) {
                        var redirectUrl = (data && data.redirect) ? data.redirect : '<?= $prefix; ?>pages/cart.php';
                        window.location.href = redirectUrl;
                    }).catch(function() {
                        window.location.href = '<?= $prefix; ?>pages/cart.php';
                    });
                });
            }


            form.addEventListener('submit', function(event) {
                event.preventDefault();

                if (errorBox && errorMessage) {
                    errorMessage.textContent = '';
                    errorBox.style.display = 'none';
                }

                if (submitButton) {
                    if (!submitButton.dataset.originalText) {
                        submitButton.dataset.originalText = submitButton.textContent || '';
                    }
                    submitButton.disabled = true;
                    submitButton.textContent = 'Redirecting...';
                }

                var payload = {
                    name: '',
                    email: '',
                    phone: '',
                    address: '',
                    city: '',
                    postal_code: '',
                    country: '',
                    payment_method: 'Credit Card',
                    shipping_method: '',
                    remember_details: true
                };

                var nameField = form.querySelector('#name');
                var emailField = form.querySelector('#email');
                var phoneField = form.querySelector('#phone');
                var addressField = form.querySelector('#address');
                var cityField = form.querySelector('#city');
                var postalCodeField = form.querySelector('#postal_code');
                var countryField = form.querySelector('#country');
                var shippingMethodField = form.querySelector('#shipping_method');

                if (nameField) {
                    payload.name = nameField.value.trim();
                }
                if (emailField) {
                    payload.email = emailField.value.trim();
                }
                if (phoneField) {
                    payload.phone = phoneField.value.trim();
                }
                if (addressField) {
                    payload.address = addressField.value.trim();
                }
                if (cityField) {
                    payload.city = cityField.value.trim();
                }
                if (postalCodeField) {
                    payload.postal_code = postalCodeField.value.trim();
                }
                if (countryField) {
                    payload.country = countryField.value;
                }
                if (shippingMethodField) {
                    payload.shipping_method = shippingMethodField.value;
                }
                payload.remember_details = rememberCheckbox ? Boolean(rememberCheckbox.checked) : true;
                payload.ui_mode = 'hosted';

                fetch(endpoint, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify(payload)
                }).then(function(response) {
                    return response.json().then(function(data) {
                        if (!response.ok || !data || !data.success || !data.sessionId) {
                            var message = data && data.message ? data.message : 'Unable to start Stripe Checkout.';
                            throw new Error(message);
                        }
                        return data.sessionId;
                    });
                }).then(function(sessionId) {
                    return stripe.redirectToCheckout({
                        sessionId: sessionId
                    });
                }).then(function(result) {
                    if (result && result.error) {
                        throw new Error(result.error.message || 'Stripe could not start the checkout.');
                    }
                }).catch(function(err) {
                    var message = (err && err.message) ? err.message : 'We could not start Stripe Checkout. Please try again.';
                    if (errorBox && errorMessage) {
                        errorMessage.textContent = message;
                        errorBox.style.display = '';
                    } else {
                        alert(message);
                    }
                    if (submitButton) {
                        submitButton.disabled = false;
                        submitButton.textContent = submitButton.dataset.originalText || 'Proceed to secure checkout';
                    }
                });
            });
        });
    </script>
</body>

</html>
