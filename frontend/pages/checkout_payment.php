<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$prefix = KIDSTORE_FRONT_URL_PREFIX;
$items = getCartItems();
$cartTotal = getCartTotal();
$stripeEnabled = kidstore_stripe_is_configured();
$stripePublishableKey = kidstore_stripe_publishable_key();

if (empty($items)) {
    header('Location: cart.php');
    exit;
}

$currency = strtoupper(kidstore_stripe_currency());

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

$shippingOptions = kidstore_checkout_shipping_options();
$defaultShippingKey = array_key_first($shippingOptions) ?? 'standard';

$sessionFormData = $_SESSION['checkout_form_data'] ?? null;
if (!is_array($sessionFormData)) {
    $sessionFormData = [];
}

$lastShipping = $_SESSION['customer_last_shipping'] ?? null;
$currentUser = kidstore_current_user();

$checkoutDefaults = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'address' => '',
    'city' => '',
    'postal_code' => '',
    'country' => 'Cambodia',
    'payment_method' => 'Credit Card',
    'shipping_method' => $defaultShippingKey,
    'remember_details' => true,
];

if (is_array($lastShipping) && !empty($lastShipping)) {
    $checkoutDefaults['name'] = trim((string) ($lastShipping['recipient_name'] ?? $checkoutDefaults['name']));
    $checkoutDefaults['phone'] = trim((string) ($lastShipping['phone'] ?? $checkoutDefaults['phone']));
    $checkoutDefaults['address'] = trim((string) ($lastShipping['address_line'] ?? $checkoutDefaults['address']));
    $checkoutDefaults['city'] = trim((string) ($lastShipping['city'] ?? $checkoutDefaults['city']));
    $checkoutDefaults['postal_code'] = trim((string) ($lastShipping['postal_code'] ?? $checkoutDefaults['postal_code']));
    $checkoutDefaults['country'] = trim((string) ($lastShipping['country'] ?? $checkoutDefaults['country']));
    if (isset($_SESSION['last_shipping_choice'])) {
        $checkoutDefaults['shipping_method'] = (string) $_SESSION['last_shipping_choice'];
    }
}

if (is_array($currentUser)) {
    if ($checkoutDefaults['name'] === '' && !empty($currentUser['name'])) {
        $checkoutDefaults['name'] = (string) $currentUser['name'];
    }
    if (!empty($currentUser['email'])) {
        $checkoutDefaults['email'] = strtolower((string) $currentUser['email']);
    }
}

$checkoutPayload = array_merge($checkoutDefaults, $sessionFormData);
$selectedShippingMethod = (string) ($checkoutPayload['shipping_method'] ?? $defaultShippingKey);
if (!isset($shippingOptions[$selectedShippingMethod])) {
    $selectedShippingMethod = $defaultShippingKey;
}
$checkoutPayload['shipping_method'] = $selectedShippingMethod;
$checkoutPayload['remember_details'] = in_array($checkoutPayload['remember_details'], [true, 1, '1', 'true', 'on', 'yes'], true);

/**
 * Locate a country entry by name or code.
 *
 * @param array<int, array<string, string>> $countries
 */
function kidstore_checkout_payment_find_country(array $countries, string $value): ?array
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    foreach ($countries as $country) {
        if (
            strcasecmp($country['name'], $value) === 0
            || strcasecmp($country['code'], $value) === 0
        ) {
            return $country;
        }
    }

    return null;
}

$countryMeta = kidstore_checkout_payment_find_country($asiaCountries, (string) $checkoutPayload['country'])
    ?? kidstore_checkout_payment_find_country($asiaCountries, 'Cambodia')
    ?? $asiaCountries[0];
$checkoutPayload['country'] = $countryMeta['name'];
$selectedShippingOption = kidstore_checkout_shipping_option($selectedShippingMethod);
$shippingAmount = max(0.0, (float) $selectedShippingOption['amount']);
$orderTotal = $cartTotal + $shippingAmount;

$statusVariant = '';
$statusMessage = '';
$statusQuery = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : '';
if ($statusQuery === 'cancel') {
    $statusVariant = 'error';
    $statusMessage = 'You cancelled the payment attempt. Update your details or try again when you are ready.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <title>Stripe Checkout – Kid Store</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="kidstore-csrf-token" content="<?= htmlspecialchars(kidstore_frontend_csrf_token(), ENT_QUOTES, 'UTF-8') ?>" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        body {
            background: #f7f8fc;
            font-family: 'Poppins', 'Segoe UI', sans-serif;
            color: #111827;
            margin: 0;
        }

        .checkout-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            max-width: 1140px;
            margin: 3rem auto;
            padding: 0 1rem;
        }

        .summary,
        .payment {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            padding: 2.2rem;
        }

        .summary h2,
        .payment h2 {
            font-size: 1.4rem;
            margin-bottom: 1.2rem;
        }

        .summary-items {
            display: grid;
            gap: 0.9rem;
            margin-bottom: 1.5rem;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .summary-item-details {
            display: grid;
            gap: 0.35rem;
        }

        .summary-item-details span {
            font-size: 0.9rem;
            color: #64748b;
        }

        .summary-item-price {
            font-weight: 600;
            color: #1f2937;
        }

        .shipping-method h3 {
            font-size: 1.05rem;
            margin-bottom: 0.75rem;
        }

        .shipping-options {
            display: grid;
            gap: 0.9rem;
        }

        .shipping-option {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.85rem;
            padding: 1rem 1.1rem;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            cursor: pointer;
        }

        .shipping-option:hover {
            border-color: #6366f1;
            box-shadow: 0 12px 22px rgba(99, 102, 241, 0.12);
        }

        .shipping-option input[type="radio"] {
            margin-top: 0.2rem;
            accent-color: #6366f1;
        }

        .shipping-option-content {
            flex: 1;
        }

        .shipping-option-content strong {
            display: block;
            font-size: 0.98rem;
            color: #1f2937;
        }

        .shipping-option-content small {
            display: block;
            margin-top: 0.25rem;
            color: #64748b;
        }

        .shipping-price {
            white-space: nowrap;
            font-weight: 600;
            color: #1f2937;
        }

        .summary-totals {
            border-top: 1px solid #e5e7eb;
            margin-top: 1.5rem;
            padding-top: 1.25rem;
            display: grid;
            gap: 0.8rem;
        }

        .summary-line,
        .summary-total {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
        }

        .summary-line {
            color: #475569;
            font-size: 0.95rem;
        }

        .summary-total {
            font-size: 1.2rem;
            font-weight: 700;
            color: #111827;
        }

        .payment-copy {
            color: #475569;
            margin-top: -0.35rem;
            margin-bottom: 1.5rem;
            font-size: 0.97rem;
        }

        .form-grid {
            display: grid;
            gap: 1rem;
            margin-bottom: 1.2rem;
        }

        .form-row {
            display: grid;
            gap: 1rem;
        }

        @media (min-width: 700px) {
            .form-row {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .form-field label {
            display: block;
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 0.35rem;
            color: #1e293b;
        }

        .form-field input,
        .form-field select {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 12px;
            padding: 0.85rem 1rem;
            font-size: 0.95rem;
            background: #f9fafb;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-field input:focus,
        .form-field select:focus {
            border-color: #6366f1;
            outline: none;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
            background: #fff;
        }

        .remember-choice {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-size: 0.9rem;
            color: #475569;
            margin-bottom: 1.25rem;
        }

        .remember-choice input {
            width: auto;
            accent-color: #6366f1;
        }

        .primary-button {
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            border: none;
            color: #fff;
            border-radius: 999px;
            padding: 0.95rem 1.5rem;
            font-weight: 600;
            font-size: 1rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            cursor: pointer;
            box-shadow: 0 12px 24px rgba(99, 102, 241, 0.25);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            width: 100%;
        }

        .primary-button:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 16px 28px rgba(99, 102, 241, 0.28);
        }

        .primary-button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }

        .button-ghost {
            background: #f1f5f9;
            color: #1f2937;
            border: none;
            border-radius: 999px;
            padding: 0.85rem 1.3rem;
            font-weight: 600;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: background 0.2s ease;
            width: 100%;
            margin-top: 0.85rem;
        }

        .button-ghost:hover {
            background: #e2e8f0;
        }

        .checkout-status {
            margin-top: 1rem;
            padding: 0.85rem 1rem;
            border-radius: 12px;
            font-size: 0.95rem;
            display: none;
        }

        .checkout-status.loading {
            display: block;
            background: #eef2ff;
            color: #3730a3;
        }

        .checkout-status.error {
            display: block;
            background: #fee2e2;
            color: #b91c1c;
        }

        .checkout-status.success {
            display: block;
            background: #dcfce7;
            color: #166534;
        }

        #embedded-checkout {
            margin-top: 1.25rem;
            min-height: 520px;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            overflow: hidden;
            background: #f9fafb;
        }

        .payment-warning {
            color: #b91c1c;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        a.back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin-top: 1rem;
            color: #374151;
            text-decoration: none;
            font-weight: 600;
        }

        a.back-btn:hover {
            color: #111827;
        }

        @media (max-width: 960px) {
            .checkout-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <div class="checkout-container">
        <section class="summary">
            <h2>Order Summary</h2>
            <div class="summary-items">
                <?php foreach ($items as $item): ?>
                    <div class="summary-item">
                        <div class="summary-item-details">
                            <strong><?= htmlspecialchars($item['name']) ?></strong>
                            <span>Quantity: <?= (int) $item['quantity'] ?> &bull; $<?= number_format($item['price'], 2) ?></span>
                        </div>
                        <span class="summary-item-price">$<?= kidstore_format_price((float) $item['price'] * (int) $item['quantity']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="shipping-method">
                <h3>Delivery Method</h3>
                <div class="shipping-options">
                    <?php foreach ($shippingOptions as $key => $option): ?>
                        <?php
                        $amount = isset($option['amount']) ? (float) $option['amount'] : 0.0;
                        $isSelected = $selectedShippingMethod === $key;
                        ?>
                        <label class="shipping-option">
                            <input
                                type="radio"
                                name="shipping_method"
                                value="<?= htmlspecialchars($key) ?>"
                                data-amount="<?= number_format($amount, 2, '.', '') ?>"
                                form="checkout-details-form"
                                <?= $isSelected ? 'checked' : '' ?> />
                            <div class="shipping-option-content">
                                <strong><?= htmlspecialchars($option['label']) ?></strong>
                                <?php if (!empty($option['description'])): ?>
                                    <small><?= htmlspecialchars($option['description']) ?></small>
                                <?php endif; ?>
                            </div>
                            <span class="shipping-price"><?= $amount > 0 ? '$' . kidstore_format_price($amount) : 'Free' ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="summary-totals">
                <div class="summary-line">
                    <span>Subtotal</span>
                    <span id="summary-subtotal" data-amount="<?= number_format($cartTotal, 2, '.', '') ?>">$<?= kidstore_format_price($cartTotal) ?> <?= $currency ?></span>
                </div>
                <div class="summary-line">
                    <span>Shipping</span>
                    <span id="summary-shipping" data-amount="<?= number_format($shippingAmount, 2, '.', '') ?>"><?= $shippingAmount > 0 ? '$' . kidstore_format_price($shippingAmount) . ' ' . $currency : 'Free' ?></span>
                </div>
                <div class="summary-total" id="summary-total" data-currency="<?= $currency ?>">
                    <span>Total</span>
                    <span>$<?= kidstore_format_price($orderTotal) ?> <?= $currency ?></span>
                </div>
            </div>
        </section>

        <section class="payment App-Container js-global-layout-multi-item App">
            <?php if ($statusMessage !== ''): ?>
                <div class="checkout-status <?= htmlspecialchars($statusVariant) ?>" id="checkout-alert">
                    <?= htmlspecialchars($statusMessage) ?>
                </div>
            <?php endif; ?>

            <?php if (!$stripeEnabled): ?>
                <p class="payment-warning">Stripe is not configured. Please contact the store administrator.</p>
                <a class="back-btn" href="<?= $prefix; ?>pages/cart.php"><i class="fas fa-arrow-left"></i> Back to Cart</a>
            <?php else: ?>
                <p class="payment-copy">Review your delivery details below. Stripe&rsquo;s test-mode checkout will load automatically.</p>
                <form id="checkout-details-form" data-stripe-key="<?= htmlspecialchars($stripePublishableKey) ?>">
                    <input type="hidden" name="ui_mode" value="embedded" />
                    <div id="embedded-checkout-status" class="checkout-status" aria-live="polite"></div>
                    <div id="embedded-checkout" role="region" aria-live="polite"></div>
                    <button type="button" id="cancel-embedded-checkout" class="button-ghost">
                        <i class="fas fa-arrow-left"></i>
                        Cancel and return to cart
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <script src="https://js.stripe.com/v3/"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('checkout-details-form');
            const cancelButton = document.getElementById('cancel-embedded-checkout');
            const embeddedContainer = document.getElementById('embedded-checkout');
            const statusEl = document.getElementById('embedded-checkout-status');
            const shippingInputs = Array.from(document.querySelectorAll('input[name="shipping_method"]'));
            const summarySubtotal = document.getElementById('summary-subtotal');
            const summaryShipping = document.getElementById('summary-shipping');
            const summaryTotal = document.getElementById('summary-total');
            const currencyCode = summaryTotal ? (summaryTotal.getAttribute('data-currency') || 'USD') : 'USD';
            const subtotalValue = summarySubtotal ? Number.parseFloat(summarySubtotal.dataset.amount || '0') : 0;

            if (!form || !embeddedContainer) {
                return;
            }

            const stripeKey = form.getAttribute('data-stripe-key') || '';
            const headers = {
                'Content-Type': 'application/json'
            };
            const csrfMeta = document.querySelector('meta[name="kidstore-csrf-token"]');
            if (csrfMeta) {
                headers['X-Kidstore-CSRF'] = csrfMeta.getAttribute('content');
            }

            const setStatus = (state, message) => {
                if (!statusEl) {
                    return;
                }
                statusEl.className = 'checkout-status';
                if (state) {
                    statusEl.classList.add(state);
                }
                statusEl.textContent = message || '';
                statusEl.style.display = message ? 'block' : 'none';
            };

            let shippingValue = summaryShipping ? Number.parseFloat(summaryShipping.dataset.amount || '0') : 0;
            let stripe = null;
            let embeddedController = null;
            let isLaunching = false;
            let pendingLaunch = null;
            const quickPayloadKey = 'kidstoreCheckoutQuickPayload';

            const updateTotals = () => {
                const selected = shippingInputs.find(input => input.checked);
                shippingValue = selected ? Number.parseFloat(selected.getAttribute('data-amount') || '0') : 0;
                if (!Number.isFinite(shippingValue)) {
                    shippingValue = 0;
                }
                if (summaryShipping) {
                    summaryShipping.dataset.amount = shippingValue.toFixed(2);
                    summaryShipping.textContent = shippingValue > 0 ?
                        `$${shippingValue.toFixed(2)} ${currencyCode}` :
                        'Free';
                }
                if (summaryTotal) {
                    const totalAmount = subtotalValue + shippingValue;
                    summaryTotal.textContent = `$${totalAmount.toFixed(2)} ${currencyCode}`;
                }
            };

            updateTotals();
            shippingInputs.forEach(input => {
                input.addEventListener('change', () => {
                    updateTotals();
                    scheduleLaunch('shipping');
                });
            });

            try {
                const stored = sessionStorage.getItem(quickPayloadKey);
                if (stored) {
                    const parsed = JSON.parse(stored);
                    if (parsed && typeof parsed === 'object') {
                        ['name', 'email', 'phone', 'address', 'city', 'postal_code', 'country'].forEach(field => {
                            const input = form.querySelector(`[name="${field}"]`);
                            if (input && typeof parsed[field] === 'string' && !input.value) {
                                input.value = parsed[field];
                            }
                        });
                        if (parsed.shipping_method) {
                            const target = shippingInputs.find(input => input.value === parsed.shipping_method);
                            if (target) {
                                target.checked = true;
                                updateTotals();
                            }
                        }
                        if ('remember_details' in parsed) {
                            const remember = form.querySelector('input[name="remember_details"]');
                            if (remember) {
                                remember.checked = Boolean(parsed.remember_details);
                            }
                        }
                    }
                    sessionStorage.removeItem(quickPayloadKey);
                }
            } catch (err) {
                // ignore storage issues
            }

            const buildPayload = () => {
                const formData = new FormData(form);
                return {
                    name: '',
                    email: '',
                    phone: '',
                    address: '',
                    city: '',
                    postal_code: '',
                    country: '',
                    payment_method: 'Credit Card',
                    shipping_method: (formData.get('shipping_method') || '').toString().trim(),
                    remember_details: false,
                    ui_mode: 'embedded',
                };
            };

            const focusField = (fieldName) => {
                if (fieldName === 'shipping_method') {
                    const target = shippingInputs.find(input => input.checked) || shippingInputs[0];
                    if (target && typeof target.focus === 'function') {
                        target.focus();
                    }
                }
            };

            const validatePayload = (payload) => {
                if (!payload.shipping_method) {
                    return {
                        valid: false,
                        field: 'shipping_method',
                        message: 'Please select a delivery method.'
                    };
                }
                return {
                    valid: true
                };
            };

            const launchCheckout = async (origin = 'initial') => {
                if (isLaunching) {
                    pendingLaunch = origin;
                    return;
                }

                if (!stripeKey) {
                    setStatus('error', 'Stripe publishable key is missing. Please contact support.');
                    return;
                }

                const payload = buildPayload();
                const validation = validatePayload(payload);
                if (!validation.valid) {
                    setStatus('error', validation.message);
                    if (validation.field) {
                        focusField(validation.field);
                    }
                    return;
                }

                const loadingMessage = origin === 'shipping' ?
                    'Updating Stripe Checkout…' :
                    'Preparing Stripe Checkout…';
                setStatus('loading', loadingMessage);
                isLaunching = true;

                try {
                    if (!stripe) {
                        stripe = Stripe(stripeKey);
                    }

                    const response = await fetch("<?= $prefix ?>actions/create_checkout_session.php", {
                        method: 'POST',
                        headers,
                        body: JSON.stringify(payload),
                    });

                    if (!response.ok) {
                        throw new Error(`Request failed with status ${response.status}`);
                    }

                    const data = await response.json();
                    if (!data || !data.success || !data.clientSecret) {
                        const message = data && data.message ? data.message : 'Unable to prepare Stripe Checkout.';
                        throw new Error(message);
                    }

                    if (embeddedController) {
                        embeddedController.destroy();
                    }

                    embeddedController = await stripe.initEmbeddedCheckout({
                        clientSecret: data.clientSecret,
                    });
                    embeddedController.mount('#embedded-checkout');
                    setStatus('success', 'Test mode checkout is ready. Complete the payment when you are ready.');

                    try {
                        sessionStorage.setItem(quickPayloadKey, JSON.stringify(payload));
                    } catch (err) {
                        // ignore storage errors
                    }
                } catch (error) {
                    console.error(error);
                    const message = error && error.message ?
                        error.message :
                        'We could not connect to Stripe. Please try again.';
                    setStatus('error', message);
                } finally {
                    isLaunching = false;
                    if (pendingLaunch) {
                        const nextOrigin = pendingLaunch;
                        pendingLaunch = null;
                        launchCheckout(nextOrigin);
                    }
                }
            };

            const scheduleLaunch = (origin = 'initial') => {
                launchCheckout(origin);
            };

            form.addEventListener('change', (event) => {
                if (event.target && event.target.name === 'shipping_method') {
                    return;
                }
                scheduleLaunch('update');
            });

            scheduleLaunch('initial');

            if (cancelButton) {
                cancelButton.addEventListener('click', async () => {
                    if (cancelButton.disabled) {
                        return;
                    }
                    cancelButton.disabled = true;
                    cancelButton.textContent = 'Cancelling…';
                    try {
                        const response = await fetch("<?= $prefix ?>actions/cancel_checkout.php", {
                            method: 'POST',
                            headers,
                            body: JSON.stringify({}),
                        });
                        if (response.ok) {
                            const data = await response.json();
                            const redirectUrl = data && data.redirect ? data.redirect : "<?= $prefix ?>pages/cart.php";
                            window.location.href = redirectUrl;
                            return;
                        }
                    } catch (err) {
                        // ignore failure and redirect anyway
                    }
                    window.location.href = "<?= $prefix ?>pages/cart.php";
                });
            }
        });
    </script>
</body>

</html>
