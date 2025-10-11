<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/admin_auth.php';

kidstore_admin_require_login();

$orderId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isAjaxRequest = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
if ($orderId <= 0) {
    header('Location: orders.php');
    exit;
}

$order = kidstore_fetch_order_summary($orderId);
if (!$order) {
    $_SESSION['admin_flash'] = 'Order not found.';
    header('Location: orders.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!kidstore_csrf_validate($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid request. Please try again.';
        if ($isAjaxRequest) {
            header('Content-Type: application/json');
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => $errorMessage]);
            exit;
        }
        $_SESSION['admin_flash'] = $errorMessage;
        header('Location: order_view.php?id=' . $orderId);
        exit;
    }

    $newStatus = $_POST['status'] ?? $order['status'];
    if (in_array($newStatus, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
        kidstore_admin_update_order_status($orderId, $newStatus);
        $order = kidstore_fetch_order_summary($orderId) ?: $order;
        $successMessage = 'Order status updated.';
        if ($isAjaxRequest) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'status' => $order['status'],
                'statusLabel' => ucfirst($order['status']),
                'message' => $successMessage,
            ]);
            exit;
        }
        $_SESSION['admin_flash'] = $successMessage;
        header('Location: order_view.php?id=' . $orderId);
        exit;
    }

    if ($isAjaxRequest) {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Unable to update order status.']);
        exit;
    }
}

if (isset($_SESSION['admin_flash'])) {
    $flashMessage = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
} else {
    $flashMessage = null;
}

$shipping = $order['shipping'] ?? null;

$pageTitle = 'Order #' . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
$currentSection = 'orders';
$pageIdentifier = 'order-view';
$csrfToken = kidstore_csrf_token();

include __DIR__ . '/../includes/header.php';
?>

<div id="order-page-data" data-order-id="<?= (int) $orderId ?>" hidden></div>

<div class="page-toolbar">
    <a class="button secondary" href="<?php echo $prefix; ?>pages/orders.php" onclick="if (window.history.length > 1) { window.history.back(); return false; } return true;">
        <i class="fas fa-arrow-left"></i> Back to Orders
    </a>
    <div class="order-meta">
        <span class="order-status status-<?= htmlspecialchars($order['status']) ?>" data-order-status>Status: <?= htmlspecialchars(ucfirst($order['status'])) ?></span>
        <span class="order-id">Order #<?= str_pad((string) $orderId, 5, '0', STR_PAD_LEFT) ?></span>
    </div>
</div>

<div id="flash-container">
    <?php if (!empty($flashMessage)): ?>
        <div class="admin-card flash-message" data-flash-message="success" style="background:#dcfce7;color:#166534;">
            <?= htmlspecialchars($flashMessage) ?>
        </div>
    <?php endif; ?>
</div>

<div class="admin-card">
    <div class="card-header">
        <div>
            <h3>Order Details</h3>
            <p>Placed on <time data-order-created-at datetime="<?= htmlspecialchars((string) $order['created_at']) ?>"><?= date('F j, Y g:i A', strtotime((string) $order['created_at'])) ?></time></p>
        </div>
        <div class="card-actions">
            <a class="button secondary" href="mailto:<?= htmlspecialchars($order['customer_email']) ?>">
                <i class="fas fa-envelope"></i> Email customer
            </a>
            <button class="button secondary" type="button" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="order-columns">
        <div class="order-panel" data-order-customer>
            <h4>Customer</h4>
            <p>
                <span data-order-customer-name><?= htmlspecialchars($order['customer_name']) ?></span><br />
                <span data-order-customer-email><?= htmlspecialchars($order['customer_email']) ?></span><br />
                <span data-order-customer-phone><?= htmlspecialchars($order['customer_phone'] ?? 'N/A') ?></span>
            </p>
        </div>
        <div class="order-panel" data-order-payment>
            <h4>Payment</h4>
            <p data-order-payment-details<?= !empty($order['payment']) ? '' : ' hidden'; ?>>
                Method: <span data-order-payment-method><?= htmlspecialchars($order['payment']['payment_method'] ?? '') ?></span><br />
                Status: <span data-order-payment-status><?= htmlspecialchars(isset($order['payment']['payment_status']) ? ucfirst((string) $order['payment']['payment_status']) : '') ?></span><br />
                Amount: $<span data-order-payment-amount><?= number_format((float) ($order['payment']['amount'] ?? 0), 2) ?></span>
            </p>
            <p data-order-payment-empty<?= empty($order['payment']) ? '' : ' hidden'; ?>>No payment record.</p>
        </div>
        <div class="order-panel" data-order-shipping>
            <h4>Shipping</h4>
            <p data-order-shipping-details<?= $shipping ? '' : ' hidden'; ?>>
                <span data-order-shipping-recipient><?= htmlspecialchars($shipping['recipient_name'] ?? '') ?></span><br />
                <span data-order-shipping-address><?= htmlspecialchars($shipping['address_line'] ?? '') ?></span><br />
                <span data-order-shipping-city><?= htmlspecialchars($shipping['city'] ?? '') ?></span> <span data-order-shipping-postal><?= htmlspecialchars($shipping['postal_code'] ?? '') ?></span><br />
                <span data-order-shipping-country><?= htmlspecialchars($shipping['country'] ?? '') ?></span><br />
                Phone: <span data-order-shipping-phone><?= htmlspecialchars($shipping['phone'] ?? '') ?></span>
            </p>
            <p data-order-shipping-empty<?= $shipping ? ' hidden' : ''; ?>>No shipping address on file.</p>
        </div>
    </div>

    <form method="post" class="form-inline" data-order-status-form>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>" />
        <label for="status">Update status:</label>
        <select id="status" name="status" class="input-control">
            <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $option): ?>
                <option value="<?= $option ?>" <?= $order['status'] === $option ? 'selected' : '' ?>><?= ucfirst($option) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="button primary" type="submit">Save</button>
    </form>

    <table class="table">
        <thead>
            <tr>
                <th>Product</th>
                <th>Price</th>
                <th>Quantity</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody data-order-items-body>
            <?php foreach ($order['items'] as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['product_name']) ?></td>
                    <td>$<?= number_format((float) $item['price'], 2) ?></td>
                    <td><?= (int) $item['quantity'] ?></td>
                    <td>$<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.querySelector('.form-inline');
        const statusSelect = document.querySelector('#status');
        const statusBadge = document.querySelector('.order-status');
        const flashContainer = document.getElementById('flash-container');
        let flashTimer = null;

        const applyFlashStyle = (element, type) => {
            if (!element) {
                return;
            }
            if (type === 'error') {
                element.style.background = '#fee2e2';
                element.style.color = '#991b1b';
            } else {
                element.style.background = '#dcfce7';
                element.style.color = '#166534';
            }
        };

        const hideFlash = (element) => {
            if (!element) {
                return;
            }
            element.style.opacity = '0';
            setTimeout(() => {
                if (element.parentNode) {
                    element.parentNode.removeChild(element);
                }
            }, 300);
        };

        const scheduleFlashHide = (element) => {
            if (flashTimer) {
                clearTimeout(flashTimer);
            }
            flashTimer = setTimeout(() => hideFlash(element), 4000);
        };

        const showFlash = (message, type = 'success') => {
            if (!flashContainer) {
                return;
            }
            let flashMessage = flashContainer.querySelector('.flash-message');

            if (!flashMessage) {
                flashMessage = document.createElement('div');
                flashMessage.className = 'admin-card flash-message';
                flashContainer.appendChild(flashMessage);
            }

            flashMessage.textContent = message;
            flashMessage.style.opacity = '1';
            flashMessage.style.transition = 'opacity 0.3s ease';
            applyFlashStyle(flashMessage, type);
            scheduleFlashHide(flashMessage);
        };

        const existingFlash = flashContainer ? flashContainer.querySelector('.flash-message') : null;
        if (existingFlash) {
            scheduleFlashHide(existingFlash);
        }

        if (!form) {
            return;
        }

        form.addEventListener('submit', async (event) => {
            if (!window.fetch) {
                return;
            }

            event.preventDefault();
            const submitButton = form.querySelector('button[type="submit"]');
            const originalText = submitButton ? submitButton.textContent : null;

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Saving...';
            }

            try {
                const formData = new FormData(form);
                const response = await fetch(form.getAttribute('action') || window.location.href, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData,
                    credentials: 'same-origin',
                });

                const payload = await response.json();
                if (!response.ok || !payload.success) {
                    showFlash(payload.message || 'Unable to update order status.', 'error');
                } else {
                    if (statusSelect && payload.status) {
                        statusSelect.value = payload.status;
                    }
                    if (statusBadge && payload.status && payload.statusLabel) {
                        statusBadge.textContent = 'Status: ' + payload.statusLabel;
                        statusBadge.className = 'order-status status-' + payload.status;
                    }
                    if (window.kidstoreAdmin && typeof window.kidstoreAdmin.refreshOrderDetails === 'function') {
                        window.kidstoreAdmin.refreshOrderDetails();
                    }
                    showFlash(payload.message || 'Order status updated.', 'success');
                }
            } catch (error) {
                showFlash('Network error. Please try again.', 'error');
            } finally {
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.textContent = originalText || 'Save';
                }
            }
        });
    });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>