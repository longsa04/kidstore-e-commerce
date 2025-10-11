<?php

/**
 * Cart helper functions backed by session storage and database validation.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/functions.php';

function kidstore_ensure_cart_init(): void
{
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
}

function kidstore_cart_current_user_id(): ?int
{
    $user = function_exists('kidstore_current_user') ? kidstore_current_user() : null;
    $userId = (int) ($user['user_id'] ?? 0);

    return $userId > 0 ? $userId : null;
}

/**
 * @return array<int, bool>
 */
function &kidstore_cart_persist_sync_map(): array
{
    if (!isset($_SESSION['cart_persist_synced']) || !is_array($_SESSION['cart_persist_synced'])) {
        $_SESSION['cart_persist_synced'] = [];
    }

    return $_SESSION['cart_persist_synced'];
}

function kidstore_cart_mark_persist_synced(int $userId): void
{
    $map = &kidstore_cart_persist_sync_map();
    $map[$userId] = true;
}

function kidstore_cart_clear_persist_synced(?int $userId = null): void
{
    if ($userId === null) {
        $_SESSION['cart_persist_synced'] = [];
        return;
    }

    $map = &kidstore_cart_persist_sync_map();
    unset($map[$userId]);
}

function kidstore_cart_is_persist_synced(int $userId): bool
{
    $map = &kidstore_cart_persist_sync_map();
    return !empty($map[$userId]);
}

/**
 * @return array<int, int>
 */
function kidstore_cart_fetch_persistent_quantities(int $userId): array
{
    $pdo = kidstore_get_pdo();
    $stmt = $pdo->prepare('SELECT product_id, quantity FROM tbl_cart_items WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);

    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $productId = (int) ($row['product_id'] ?? 0);
        if ($productId <= 0) {
            continue;
        }
        $quantity = max(1, (int) ($row['quantity'] ?? 0));
        $items[$productId] = $quantity;
    }

    return $items;
}

/**
 * @param array<int, array<string, mixed>> $items
 */
function kidstore_cart_store_persistent_items(int $userId, array $items): void
{
    $pdo = kidstore_get_pdo();
    $pdo->beginTransaction();

    try {
        $deleteStmt = $pdo->prepare('DELETE FROM tbl_cart_items WHERE user_id = :user_id');
        $deleteStmt->execute(['user_id' => $userId]);

        if (!empty($items)) {
            $insertStmt = $pdo->prepare(
                'INSERT INTO tbl_cart_items (user_id, product_id, quantity) VALUES (:user_id, :product_id, :quantity)'
            );

            foreach ($items as $productId => $item) {
                $quantity = (int) ($item['quantity'] ?? 0);
                if ($quantity <= 0) {
                    continue;
                }

                $insertStmt->execute([
                    'user_id' => $userId,
                    'product_id' => (int) $productId,
                    'quantity' => $quantity,
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * @param array<int, int> $quantities
 * @return array<int, array<string, mixed>>
 */
function kidstore_cart_normalize_items(array $quantities): array
{
    $normalized = [];

    foreach ($quantities as $productId => $quantity) {
        $product = kidstore_fetch_product((int) $productId);
        if (
            !$product
            || ($product['status'] ?? 'inactive') !== 'active'
            || (int) ($product['is_active'] ?? 0) !== 1
        ) {
            continue;
        }

        $available = (int) $product['stock_quantity'];
        if ($available <= 0) {
            continue;
        }

        $sanitisedQty = max(1, (int) $quantity);
        if ($sanitisedQty > $available) {
            $sanitisedQty = $available;
        }

        $normalized[(int) $productId] = [
            'name' => (string) $product['product_name'],
            'price' => (float) $product['price'],
            'image' => $product['image_url'] ?? '',
            'quantity' => $sanitisedQty,
            'stock' => $available,
            'category_id' => $product['category_id'],
            'category_name' => $product['category_name'] ?? '',
        ];
    }

    return $normalized;
}

function kidstore_cart_sync_after_mutation(bool $mergePersistent = false): void
{
    kidstore_ensure_cart_init();

    $rawQuantities = [];
    foreach ($_SESSION['cart'] as $productId => $item) {
        $rawQuantities[(int) $productId] = max(0, (int) ($item['quantity'] ?? 0));
    }

    $userId = kidstore_cart_current_user_id();
    if ($mergePersistent && $userId !== null) {
        $persistent = kidstore_cart_fetch_persistent_quantities($userId);
        foreach ($persistent as $productId => $quantity) {
            if (isset($rawQuantities[$productId])) {
                $rawQuantities[$productId] += $quantity;
            } else {
                $rawQuantities[$productId] = $quantity;
            }
        }
    }

    $normalized = kidstore_cart_normalize_items($rawQuantities);
    $_SESSION['cart'] = $normalized;

    if ($userId !== null) {
        kidstore_cart_store_persistent_items($userId, $normalized);
        kidstore_cart_mark_persist_synced($userId);
    }
}

function kidstore_cart_refresh_from_database(): void
{
    kidstore_ensure_cart_init();

    $userId = kidstore_cart_current_user_id();
    if ($userId === null) {
        $guestQuantities = [];
        foreach ($_SESSION['cart'] as $productId => $item) {
            $guestQuantities[(int) $productId] = max(0, (int) ($item['quantity'] ?? 0));
        }
        $_SESSION['cart'] = kidstore_cart_normalize_items($guestQuantities);
        return;
    }

    $persistentQuantities = kidstore_cart_fetch_persistent_quantities($userId);
    $rawQuantities = $persistentQuantities;

    if (!kidstore_cart_is_persist_synced($userId)) {
        foreach ($_SESSION['cart'] as $productId => $item) {
            $quantity = max(0, (int) ($item['quantity'] ?? 0));
            if ($quantity <= 0) {
                continue;
            }
            if (isset($rawQuantities[$productId])) {
                $rawQuantities[$productId] += $quantity;
            } else {
                $rawQuantities[$productId] = $quantity;
            }
        }
    }

    $normalized = kidstore_cart_normalize_items($rawQuantities);
    $_SESSION['cart'] = $normalized;
    kidstore_cart_store_persistent_items($userId, $normalized);
    kidstore_cart_mark_persist_synced($userId);
}

function getCartItems(): array
{
    kidstore_cart_refresh_from_database();
    $items = [];
    foreach ($_SESSION['cart'] as $productId => $item) {
        $item['image'] = kidstore_product_image($item['image'] ?? null);
        $items[(int) $productId] = $item;
    }

    return $items;
}

function getCartItemCount(): int
{
    kidstore_cart_refresh_from_database();

    $count = 0;
    foreach ($_SESSION['cart'] as $item) {
        $count += max(0, (int) ($item['quantity'] ?? 0));
    }
    return $count;
}

function getCartTotal(): float
{
    kidstore_cart_refresh_from_database();

    $total = 0.0;
    foreach ($_SESSION['cart'] as $item) {
        $quantity = max(0, (int) ($item['quantity'] ?? 0));
        $price = (float) ($item['price'] ?? 0);
        $total += $price * $quantity;
    }
    return $total;
}

function addToCart($productId, $name = null, $price = null, $image = null, $quantity = 1): bool
{
    kidstore_cart_refresh_from_database();

    $product = kidstore_fetch_product((int) $productId);
    if (
        !$product
        || ($product['status'] ?? 'inactive') !== 'active'
        || (int) ($product['is_active'] ?? 0) !== 1
    ) {
        return false;
    }

    $available = (int) $product['stock_quantity'];
    if ($available <= 0) {
        return false;
    }

    $currentQuantity = isset($_SESSION['cart'][$productId]) ? (int) $_SESSION['cart'][$productId]['quantity'] : 0;
    $quantity = max(1, (int) $quantity);
    $newQuantity = min($currentQuantity + $quantity, $available);

    if ($newQuantity <= $currentQuantity) {
        return false;
    }

    $_SESSION['cart'][$productId] = [
        'name' => $product['product_name'],
        'price' => (float) $product['price'],
        'image' => $product['image_url'] ?? '',
        'quantity' => $newQuantity,
        'stock' => $available,
        'category_id' => $product['category_id'],
        'category_name' => $product['category_name'] ?? '',
    ];

    kidstore_cart_sync_after_mutation();

    return true;
}

function removeFromCart($productId): bool
{
    kidstore_cart_refresh_from_database();

    if (isset($_SESSION['cart'][$productId])) {
        unset($_SESSION['cart'][$productId]);
        kidstore_cart_sync_after_mutation();
        return true;
    }
    return false;
}

function updateCartQuantity($productId, $quantity): bool
{
    kidstore_cart_refresh_from_database();

    $quantity = (int) $quantity;
    if ($quantity <= 0) {
        return removeFromCart($productId);
    }

    $product = kidstore_fetch_product((int) $productId);
    if (
        !$product
        || ($product['status'] ?? 'inactive') !== 'active'
        || (int) ($product['is_active'] ?? 0) !== 1
    ) {
        return false;
    }

    $available = (int) $product['stock_quantity'];
    if ($available <= 0) {
        return removeFromCart($productId);
    }

    $quantity = min($quantity, $available);

    $_SESSION['cart'][$productId] = [
        'name' => $product['product_name'],
        'price' => (float) $product['price'],
        'image' => $product['image_url'] ?? '',
        'quantity' => $quantity,
        'stock' => $available,
        'category_id' => $product['category_id'],
        'category_name' => $product['category_name'] ?? '',
    ];

    kidstore_cart_sync_after_mutation();

    return true;
}

function clearCart(): bool
{
    kidstore_cart_refresh_from_database();
    $_SESSION['cart'] = [];
    kidstore_cart_sync_after_mutation();
    return true;
}
