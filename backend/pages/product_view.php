<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/admin_auth.php';

kidstore_admin_require_login();

$productId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($productId <= 0) {
    header('Location: products.php');
    exit;
}

$product = kidstore_fetch_product($productId);
if (!$product) {
    $_SESSION['admin_flash'] = 'Product not found.';
    header('Location: products.php');
    exit;
}

$productName = trim((string) ($product['product_name'] ?? ''));
$pageTitle = $productName !== '' ? 'Product: ' . $productName : 'Product Details';
$currentSection = 'products';
$pageIdentifier = 'product-view';
$prefix = KIDSTORE_ADMIN_URL_PREFIX;
$frontendPrefix = kidstore_frontend_base_uri();

$imageUrl = kidstore_product_image($product['image_url'] ?? null, $frontendPrefix);
$status = (string) ($product['status'] ?? 'inactive');
$statusLabel = ucfirst($status);
$isActive = (int) ($product['is_active'] ?? 0) === 1;
$categoryLabel = trim((string) ($product['category_name'] ?? ''));
$createdAt = $product['created_at'] ?? null;
$updatedAt = $product['updated_at'] ?? null;
$createdAtFormatted = $createdAt ? date('F j, Y g:i A', strtotime((string) $createdAt)) : 'Not available';
$updatedAtFormatted = $updatedAt ? date('F j, Y g:i A', strtotime((string) $updatedAt)) : 'Not available';

include __DIR__ . '/../includes/header.php';
?>

<div class="page-toolbar">
    <a class="button secondary" href="<?php echo $prefix; ?>pages/products.php" onclick="if (window.history.length > 1) { window.history.back(); return false; } return true;">
        <i class="fas fa-arrow-left"></i> Back to Products
    </a>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <span class="tag status-<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($statusLabel) ?></span>
        <span class="tag" style="background: <?= $isActive ? 'rgba(34, 197, 94, 0.18)' : 'rgba(148, 163, 184, 0.3)' ?>; color: <?= $isActive ? '#15803d' : '#475569' ?>;">
            <?= $isActive ? 'Visible in storefront' : 'Hidden from storefront' ?>
        </span>
        <a class="button secondary button-compact" href="<?php echo $prefix; ?>pages/product_form.php?id=<?= (int) $productId; ?>">
            <i class="fas fa-pen"></i> Edit
        </a>
    </div>
</div>

<div class="admin-card">
    <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;">
        <div style="flex:0 0 260px;max-width:100%;">
            <div style="background:#f3f4f6;border-radius:16px;overflow:hidden;box-shadow:0 8px 20px rgba(15, 23, 42, 0.12);">
                <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($productName !== '' ? $productName : 'Product image') ?>" style="width:100%;display:block;object-fit:cover;">
            </div>
        </div>
        <div style="flex:1 1 280px;min-width:260px;">
            <h3 style="margin-top:0;margin-bottom:12px;"><?= htmlspecialchars($productName !== '' ? $productName : 'Product') ?></h3>
            <p style="margin:0 0 18px;color:#6b7280;">
                Category: <?= $categoryLabel !== '' ? htmlspecialchars($categoryLabel) : '<span style="color:#9ca3af;">Unassigned</span>' ?>
            </p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:18px;">
                <div>
                    <span style="display:block;font-size:0.85rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.05em;">Price</span>
                    <strong style="font-size:1.35rem;">$<?= htmlspecialchars(number_format((float) ($product['price'] ?? 0), 2)) ?></strong>
                </div>
                <div>
                    <span style="display:block;font-size:0.85rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.05em;">Stock</span>
                    <strong style="font-size:1.35rem;"><?= (int) ($product['stock_quantity'] ?? 0) ?></strong>
                </div>
                <div>
                    <span style="display:block;font-size:0.85rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.05em;">Last Updated</span>
                    <strong style="font-size:1rem;color:#1f2937;"><?= htmlspecialchars($updatedAtFormatted) ?></strong>
                </div>
                <div>
                    <span style="display:block;font-size:0.85rem;color:#6b7280;text-transform:uppercase;letter-spacing:0.05em;">Created</span>
                    <strong style="font-size:1rem;color:#1f2937;"><?= htmlspecialchars($createdAtFormatted) ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="admin-card">
    <h3 style="margin-top:0;">Description</h3>
    <?php if (!empty($product['description'])): ?>
        <p style="margin-top:12px;line-height:1.6;white-space:pre-line;"><?= htmlspecialchars((string) $product['description']) ?></p>
    <?php else: ?>
        <p style="margin-top:12px;color:#9ca3af;">No description provided.</p>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
