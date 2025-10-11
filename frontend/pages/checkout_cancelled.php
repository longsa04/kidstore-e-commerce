<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$sessionId = isset($_GET['session_id']) ? trim((string) $_GET['session_id']) : '';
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

unset($_SESSION['pending_stripe_session']);

$prefix = KIDSTORE_FRONT_URL_PREFIX;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Payment Cancelled - Little Stars</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="<?php echo $prefix; ?>assets/styles.css" rel="stylesheet" />
    <style>
        .status-page {
            padding: 80px 0;
        }

        .status-card {
            max-width: 620px;
            margin: 0 auto;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            padding: 40px;
            text-align: center;
        }

        .status-card h1 {
            font-size: 2.1rem;
            margin-bottom: 12px;
        }

        .status-card p {
            color: #475569;
            margin-bottom: 18px;
        }

        .status-card .actions {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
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
            background: linear-gradient(135deg, #6366f1, #4338ca);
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
                    <i class="fas fa-ban" style="font-size:3rem;color:#ef4444;margin-bottom:18px;"></i>
                    <h1>Payment cancelled</h1>
                    <p>Your Stripe checkout session was cancelled before completion.</p>
                    <p>No charges were made. You can return to your cart to try again whenever you&rsquo;re ready.</p>
                    <div class="actions">
                        <a href="<?php echo $prefix; ?>pages/cart.php" class="secondary">
                            <i class="fas fa-shopping-cart"></i>
                            View Cart
                        </a>
                        <a href="<?php echo $prefix; ?>pages/checkout.php" class="primary">
                            <i class="fas fa-credit-card"></i>
                            Try Checkout Again
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
</body>

</html>
