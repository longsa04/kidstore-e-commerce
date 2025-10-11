<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/admin_auth.php';

kidstore_admin_require_login();

$pageTitle = 'Dashboard';
$currentSection = 'dashboard';
$pageIdentifier = 'dashboard';
$metrics = kidstore_admin_dashboard_metrics();
$orderBreakdown = kidstore_admin_order_status_breakdown();
$productOverview = kidstore_admin_product_overview();
$recentOrders = kidstore_admin_fetch_orders([
    'limit' => 5,
]);
$recentProducts = kidstore_admin_fetch_products([
    'limit' => 5,
    'sort' => 'newest',
]);
$customerGlance = kidstore_admin_customer_glance();

include __DIR__ . '/../includes/header.php';
?>

<div class="metric-grid" data-dashboard-metrics>
    <div class="metric-card">
        <span class="metric-label">Total Sales</span>
        <span class="metric-value">$<span data-dashboard-bind="metrics.total_sales" data-format="currency"><?= number_format($metrics['total_sales'], 2) ?></span></span>
        <span class="metric-sub">Today: $<span data-dashboard-bind="metrics.today_sales" data-format="currency"><?= number_format($metrics['today_sales'], 2) ?></span></span>
    </div>
    <div class="metric-card">
        <span class="metric-label">Orders</span>
        <span class="metric-value"><span data-dashboard-bind="metrics.order_count" data-format="integer"><?= number_format($metrics['order_count']) ?></span></span>
        <span class="metric-sub">Pending: <span data-dashboard-bind="metrics.pending_orders" data-format="integer"><?= number_format($metrics['pending_orders']) ?></span></span>
    </div>
    <div class="metric-card">
        <span class="metric-label">Customers</span>
        <span class="metric-value"><span data-dashboard-bind="metrics.customer_count" data-format="integer"><?= number_format($metrics['customer_count']) ?></span></span>
        <span class="metric-sub">New this month: <span data-dashboard-bind="metrics.recent_customers" data-format="integer"><?= number_format($metrics['recent_customers']) ?></span></span>
    </div>
    <div class="metric-card">
        <span class="metric-label">Inventory</span>
        <span class="metric-value"><span data-dashboard-bind="metrics.items_in_stock" data-format="integer"><?= number_format($metrics['items_in_stock']) ?></span></span>
        <span class="metric-sub">Low stock: <span data-dashboard-bind="metrics.low_stock" data-format="integer"><?= number_format($metrics['low_stock']) ?></span></span>
    </div>
</div>

<div class="dashboard-grid">
    <section class="dashboard-column">
        <div class="admin-card">
            <div class="card-header">
                <div>
                    <h3>Store activity</h3>
                    <p class="card-subtitle">Key numbers to monitor right now</p>
                </div>
            </div>
            <ul class="insight-list" data-dashboard-activity>
                <li>
                    <span>Orders today</span>
                    <strong data-dashboard-bind="metrics.today_orders" data-format="integer"><?= number_format($metrics['today_orders']) ?></strong>
                </li>
                <li>
                    <span>Revenue today</span>
                    <strong>$<span data-dashboard-bind="metrics.today_sales" data-format="currency"><?= number_format($metrics['today_sales'], 2) ?></span></strong>
                </li>
                <li>
                    <span>Pending orders</span>
                    <strong data-dashboard-bind="metrics.pending_orders" data-format="integer"><?= number_format($metrics['pending_orders']) ?></strong>
                </li>
                <li>
                    <span>Low-stock items</span>
                    <strong data-dashboard-bind="metrics.low_stock" data-format="integer"><?= number_format($metrics['low_stock']) ?></strong>
                </li>
                <li>
                    <span>Active categories</span>
                    <strong data-dashboard-bind="metrics.active_categories" data-format="integer"><?= number_format($metrics['active_categories']) ?></strong>
                </li>
                <li>
                    <span>New customers (30d)</span>
                    <strong data-dashboard-bind="metrics.recent_customers" data-format="integer"><?= number_format($metrics['recent_customers']) ?></strong>
                </li>
                <li>
                    <span>Total customers</span>
                    <strong data-dashboard-bind="metrics.customer_count" data-format="integer"><?= number_format($metrics['customer_count']) ?></strong>
                </li>
                <li>
                    <span>Gross revenue</span>
                    <strong>$<span data-dashboard-bind="customerGlance.gross_revenue" data-format="currency"><?= number_format($customerGlance['gross_revenue'], 2) ?></span></strong>
                </li>
            </ul>
        </div>

        <div class="admin-card">
            <div class="card-header">
                <div>
                    <h3>Order pipeline</h3>
                    <p class="card-subtitle">Monitor fulfillment progress</p>
                </div>
                <a href="<?php echo $prefix; ?>pages/orders.php" class="button secondary">View orders</a>
            </div>
            <div class="status-grid" data-dashboard-order-pipeline>
                <?php foreach ($orderBreakdown as $status => $total): ?>
                    <div class="status-card">
                        <span class="status-dot status-<?= htmlspecialchars($status) ?>"></span>
                        <div>
                            <strong><?= htmlspecialchars(ucfirst($status)) ?></strong>
                            <span><?= number_format($total) ?> orders</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="dashboard-column">
        <div class="admin-card">
            <div class="card-header">
                <div>
                    <h3>Quick actions</h3>
                    <p class="card-subtitle">Jump back into store management</p>
                </div>
            </div>
            <div class="quick-actions">
                <a href="<?php echo $prefix; ?>pages/product_form.php" class="button primary"><i class="fas fa-plus"></i> Add product</a>
                <a href="<?php echo $prefix; ?>pages/categories.php" class="button secondary"><i class="fas fa-tags"></i> Manage categories</a>
                <a href="<?php echo $prefix; ?>pages/orders.php" class="button secondary"><i class="fas fa-receipt"></i> Review orders</a>
                <a href="<?php echo $prefix; ?>pages/customers.php" class="button secondary"><i class="fas fa-users"></i> View customers</a>
            </div>
        </div>

        <div class="admin-card">
            <div class="card-header">
                <div>
                    <h3>Inventory snapshot</h3>
                    <p class="card-subtitle">Keep an eye on product availability</p>
                </div>
            </div>
            <ul class="insight-list" data-dashboard-inventory>
                <li><span>Total products</span><strong data-dashboard-bind="productOverview.total" data-format="integer"><?= number_format($productOverview['total']) ?></strong></li>
                <li><span>Active listings</span><strong data-dashboard-bind="productOverview.active" data-format="integer"><?= number_format($productOverview['active']) ?></strong></li>
                <li><span>Inactive listings</span><strong data-dashboard-bind="productOverview.inactive" data-format="integer"><?= number_format($productOverview['inactive']) ?></strong></li>
                <li><span>Low stock alerts</span><strong data-dashboard-bind="productOverview.low_stock" data-format="integer"><?= number_format($productOverview['low_stock']) ?></strong></li>
                <li><span>Out of stock</span><strong data-dashboard-bind="productOverview.out_of_stock" data-format="integer"><?= number_format($productOverview['out_of_stock']) ?></strong></li>
            </ul>
        </div>
    </section>
</div>

<div class="dashboard-columns">
    <div class="admin-card">
        <div class="card-header">
            <h3>Recent orders</h3>
            <a href="<?php echo $prefix; ?>pages/orders.php" class="button secondary">View all</a>
        </div>
        <table class="table" data-dashboard-recent-orders-table<?= $recentOrders ? '' : ' hidden'; ?>>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Total</th>
                    <th>Placed</th>
                </tr>
            </thead>
            <tbody data-dashboard-recent-orders>
                <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td><a href="<?php echo $prefix; ?>pages/order_view.php?id=<?= (int) $order['order_id'] ?>">#<?= str_pad((string) $order['order_id'], 5, '0', STR_PAD_LEFT) ?></a></td>
                        <td><?= htmlspecialchars($order['customer_name']) ?></td>
                        <td><span class="tag status-<?= htmlspecialchars($order['status']) ?>"><?= htmlspecialchars(ucfirst($order['status'])) ?></span></td>
                        <td>$<?= number_format((float) $order['total_price'], 2) ?></td>
                        <td><?= date('M j, Y', strtotime((string) $order['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="empty-state" data-dashboard-recent-orders-empty<?= $recentOrders ? ' hidden' : ''; ?>>
            <i class="fas fa-receipt"></i>
            <p>No orders yet. Share your store to start selling!</p>
        </div>
    </div>

    <div class="admin-card">
        <div class="card-header">
            <h3>Recently added products</h3>
            <a href="<?php echo $prefix; ?>pages/products.php" class="button secondary">Manage</a>
        </div>
        <table class="table" data-dashboard-recent-products-table<?= $recentProducts ? '' : ' hidden'; ?>>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody data-dashboard-recent-products>
                <?php foreach ($recentProducts as $product): ?>
                    <tr>
                        <td><?= htmlspecialchars($product['product_name']) ?></td>
                        <td>$<?= number_format((float) $product['price'], 2) ?></td>
                        <td><?= (int) $product['stock_quantity'] ?></td>
                        <td><span class="tag status-<?= htmlspecialchars($product['status']) ?>"><?= htmlspecialchars(ucfirst($product['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="empty-state" data-dashboard-recent-products-empty<?= $recentProducts ? ' hidden' : ''; ?>>
            <i class="fas fa-box"></i>
            <p>No products available. Create your first listing.</p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
