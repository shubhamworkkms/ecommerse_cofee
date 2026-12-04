<?php
/**
 * Admin Dashboard — Real-Time DB Statistics, Charts & Overview
 */

declare(strict_types=1);

$adminTitle = 'Dashboard Overview';
require_once __DIR__ . '/includes/layout_top.php';

$pdo = db();

// All 8 Required Real Database KPIs
$totalRevenue = (float)$pdo->query(
    "SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status NOT IN ('Cancelled', 'Refunded')"
)->fetchColumn();

$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$totalCustomers = (int)$pdo->query(
    "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'customer'"
)->fetchColumn();

$pendingOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'")->fetchColumn();
$completedOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Delivered'")->fetchColumn();
$cancelledOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Cancelled'")->fetchColumn();
$lowStockCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM inventory i INNER JOIN products p ON p.id = i.product_id WHERE p.is_active = 1 AND i.quantity <= i.low_stock_threshold"
)->fetchColumn();

// Monthly Revenue & Orders (last 12 months)
$monthlyRows = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
            DATE_FORMAT(created_at, '%b %Y') AS label,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN total_amount ELSE 0 END), 0) AS revenue,
            COUNT(*) AS orders_cnt
     FROM orders
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
     GROUP BY ym, label
     ORDER BY ym ASC"
)->fetchAll();

// Yearly Revenue & Orders
$yearlyRows = $pdo->query(
    "SELECT YEAR(created_at) AS yr,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN total_amount ELSE 0 END), 0) AS revenue,
            COUNT(*) AS orders_cnt
     FROM orders
     GROUP BY yr
     ORDER BY yr ASC"
)->fetchAll();

// Status Distribution
$statusRows = $pdo->query(
    "SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status ORDER BY cnt DESC"
)->fetchAll();

// Recent Orders
$recentOrders = $pdo->query(
    "SELECT id, order_number, customer_name, total_amount, status, payment_status, created_at
     FROM orders ORDER BY created_at DESC LIMIT 6"
)->fetchAll();

// Recent Customers
$recentCustomers = $pdo->query(
    "SELECT u.id, u.name, u.email, u.created_at, COALESCE(c.orders_count, 0) AS orders_count, COALESCE(c.total_spent, 0) AS total_spent
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN customers c ON c.user_id = u.id
     WHERE r.name = 'customer'
     ORDER BY u.created_at DESC LIMIT 6"
)->fetchAll();

// Best-Selling Products
$bestSellers = $pdo->query(
    "SELECT p.id, p.name, p.sku, p.price, p.sales_count, COALESCE(i.quantity, 0) AS stock_qty
     FROM products p
     LEFT JOIN inventory i ON i.product_id = p.id
     ORDER BY p.sales_count DESC, p.id ASC LIMIT 5"
)->fetchAll();

// Low Stock Products
$lowStockList = $pdo->query(
    "SELECT p.id, p.name, p.sku, i.quantity, i.low_stock_threshold
     FROM inventory i
     INNER JOIN products p ON p.id = i.product_id
     WHERE p.is_active = 1 AND i.quantity <= i.low_stock_threshold
     ORDER BY i.quantity ASC LIMIT 6"
)->fetchAll();
?>

<!-- 8 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Total Revenue</div>
                    <div class="fs-4 fw-bold mt-1"><?= e(format_price($totalRevenue)) ?></div>
                </div>
                <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-currency-dollar"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Total Orders</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($totalOrders) ?></div>
                </div>
                <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-receipt"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Total Products</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($totalProducts) ?></div>
                </div>
                <span class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-cup-hot"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Total Customers</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($totalCustomers) ?></div>
                </div>
                <span class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-people"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Pending Orders</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($pendingOrders) ?></div>
                </div>
                <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Completed Orders</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($completedOrders) ?></div>
                </div>
                <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Cancelled Orders</div>
                    <div class="fs-4 fw-bold mt-1"><?= number_format($cancelledOrders) ?></div>
                </div>
                <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-x-circle"></i></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted small fw-semibold">Low Stock Products</div>
                    <div class="fs-4 fw-bold mt-1 <?= $lowStockCount > 0 ? 'text-danger' : '' ?>"><?= number_format($lowStockCount) ?></div>
                </div>
                <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></span>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Revenue &amp; Sales Analytics</h2>
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" class="btn btn-coffee active" id="btnMonthlyChart">Monthly</button>
                    <button type="button" class="btn btn-outline-secondary" id="btnYearlyChart">Yearly</button>
                </div>
            </div>
            <div style="height: 280px;">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="admin-card p-4 h-100">
            <h2 class="h6 fw-bold mb-3">Orders by Status</h2>
            <?php if ($statusRows): ?>
                <div style="height: 250px;">
                    <canvas id="statusChart"></canvas>
                </div>
            <?php else: ?>
                <div class="text-center text-muted py-5 small">No orders placed yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Tables Row 1: Recent Orders & Low Stock -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Orders</h2>
                <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <?php if ($recentOrders): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Status</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $ro): ?>
                                <tr>
                                    <td><a href="<?= e(url('admin/order-detail.php?id=' . (int)$ro['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($ro['order_number']) ?></a></td>
                                    <td class="small"><?= e($ro['customer_name']) ?></td>
                                    <td><span class="badge <?= e(status_badge_class($ro['status'])) ?>"><?= e($ro['status']) ?></span></td>
                                    <td class="text-end fw-semibold"><?= e(format_price($ro['total_amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No orders yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Inventory Overview &amp; Alerts</h2>
                <a href="<?= e(url('admin/inventory.php')) ?>" class="btn btn-outline-secondary btn-sm">Manage Stock</a>
            </div>
            <?php if ($lowStockList): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($lowStockList as $ls): ?>
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold small"><?= e($ls['name']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">SKU: <?= e($ls['sku']) ?> (Threshold: <?= (int)$ls['low_stock_threshold'] ?>)</div>
                            </div>
                            <span class="badge <?= (int)$ls['quantity'] === 0 ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                <?= (int)$ls['quantity'] ?> left
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-success small mb-0"><i class="bi bi-check-circle me-1"></i>All active products are well-stocked.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Tables Row 2: Best Sellers & Recent Customers -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Best-Selling Products</h2>
                <a href="<?= e(url('admin/products.php')) ?>" class="btn btn-outline-secondary btn-sm">All Products</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th class="text-center">Sold</th>
                            <th class="text-center">Stock</th>
                            <th class="text-end">Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bestSellers as $bs): ?>
                            <tr>
                                <td class="small fw-semibold"><?= e($bs['name']) ?></td>
                                <td class="text-center"><span class="badge bg-dark"><?= (int)$bs['sales_count'] ?></span></td>
                                <td class="text-center small"><?= (int)$bs['stock_qty'] ?></td>
                                <td class="text-end small fw-semibold"><?= e(format_price($bs['price'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Customers</h2>
                <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-outline-secondary btn-sm">All Customers</a>
            </div>
            <?php if ($recentCustomers): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Customer</th>
                                <th class="text-center">Orders</th>
                                <th class="text-end">Total Spent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentCustomers as $rc): ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(url('admin/customer-detail.php?id=' . (int)$rc['id'])) ?>" class="fw-semibold small text-decoration-none"><?= e($rc['name']) ?></a>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e($rc['email']) ?></div>
                                    </td>
                                    <td class="text-center small"><?= (int)$rc['orders_count'] ?></td>
                                    <td class="text-end small fw-semibold"><?= e(format_price($rc['total_spent'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No registered customers yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const monthlyLabels = <?= json_encode(array_column($monthlyRows, 'label')) ?>;
    const monthlyRev = <?= json_encode(array_map('floatval', array_column($monthlyRows, 'revenue'))) ?>;
    const monthlyOrders = <?= json_encode(array_map('intval', array_column($monthlyRows, 'orders_cnt'))) ?>;

    const yearlyLabels = <?= json_encode(array_map('strval', array_column($yearlyRows, 'yr'))) ?>;
    const yearlyRev = <?= json_encode(array_map('floatval', array_column($yearlyRows, 'revenue'))) ?>;
    const yearlyOrders = <?= json_encode(array_map('intval', array_column($yearlyRows, 'orders_cnt'))) ?>;

    const revCtx = document.getElementById('revenueChart');
    if (revCtx && typeof Chart !== 'undefined') {
        const revChart = new Chart(revCtx, {
            type: 'bar',
            data: {
                labels: monthlyLabels.length ? monthlyLabels : ['No Data'],
                datasets: [
                    {
                        label: 'Revenue',
                        data: monthlyRev.length ? monthlyRev : [0],
                        backgroundColor: 'rgba(111, 78, 55, 0.85)',
                        borderRadius: 6,
                        yAxisID: 'y',
                    },
                    {
                        label: 'Orders',
                        data: monthlyOrders.length ? monthlyOrders : [0],
                        type: 'line',
                        borderColor: '#c88a4b',
                        backgroundColor: '#c88a4b',
                        tension: 0.3,
                        yAxisID: 'y1',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Revenue' } },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Orders' } }
                }
            }
        });

        const btnM = document.getElementById('btnMonthlyChart');
        const btnY = document.getElementById('btnYearlyChart');
        btnM.addEventListener('click', () => {
            btnM.className = 'btn btn-coffee active';
            btnY.className = 'btn btn-outline-secondary';
            revChart.data.labels = monthlyLabels.length ? monthlyLabels : ['No Data'];
            revChart.data.datasets[0].data = monthlyRev.length ? monthlyRev : [0];
            revChart.data.datasets[1].data = monthlyOrders.length ? monthlyOrders : [0];
            revChart.update();
        });
        btnY.addEventListener('click', () => {
            btnY.className = 'btn btn-coffee active';
            btnM.className = 'btn btn-outline-secondary';
            revChart.data.labels = yearlyLabels.length ? yearlyLabels : ['No Data'];
            revChart.data.datasets[0].data = yearlyRev.length ? yearlyRev : [0];
            revChart.data.datasets[1].data = yearlyOrders.length ? yearlyOrders : [0];
            revChart.update();
        });
    }

    const statusCtx = document.getElementById('statusChart');
    if (statusCtx && typeof Chart !== 'undefined') {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_column($statusRows, 'status')) ?>,
                datasets: [{
                    data: <?= json_encode(array_map('intval', array_column($statusRows, 'cnt'))) ?>,
                    backgroundColor: ['#f59e0b', '#0dcaf0', '#3b82f6', '#6366f1', '#8b5cf6', '#14b8a6', '#198754', '#dc3545', '#6c757d', '#212529']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

