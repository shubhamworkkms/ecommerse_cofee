<?php
/**
 * Admin Sales Reports & CSV Data Exports
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

// Handle CSV Exports BEFORE HTML Output
$export = $_GET['export'] ?? '';
if ($export !== '') {
    $filename = $export . '-export-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');

    if ($export === 'orders') {
        fputcsv($out, ['Order Number', 'Customer', 'Email', 'Phone', 'Status', 'Payment Method', 'Payment Status', 'Subtotal', 'Discount', 'Shipping', 'Tax', 'Total', 'Date']);
        $rows = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['order_number'], $r['customer_name'], $r['customer_email'], $r['customer_phone'], $r['status'], $r['payment_method'], $r['payment_status'], $r['subtotal'], $r['coupon_discount'], $r['shipping_amount'], $r['tax_amount'], $r['total_amount'], $r['created_at']]);
        }
    } elseif ($export === 'products') {
        fputcsv($out, ['ID', 'SKU', 'Name', 'Category', 'Price', 'Discount Price', 'Stock', 'Sales Count', 'Active']);
        $rows = $pdo->query('SELECT p.*, c.name AS cat_name, COALESCE(i.quantity,0) AS stock FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN inventory i ON i.product_id=p.id ORDER BY p.id DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['sku'], $r['name'], $r['cat_name'], $r['price'], $r['discount_price'], $r['stock'], $r['sales_count'], $r['is_active']]);
        }
    } elseif ($export === 'customers') {
        fputcsv($out, ['ID', 'Name', 'Email', 'Phone', 'Orders Count', 'Total Spent', 'Active', 'Joined']);
        $rows = $pdo->query("SELECT u.id, u.name, u.email, u.phone, COALESCE(c.orders_count,0) AS orders_count, COALESCE(c.total_spent,0) AS total_spent, u.is_active, u.created_at FROM users u INNER JOIN roles r ON r.id=u.role_id LEFT JOIN customers c ON c.user_id=u.id WHERE r.name='customer' ORDER BY u.id DESC")->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, array_values($r));
        }
    } elseif ($export === 'inventory') {
        fputcsv($out, ['SKU', 'Product', 'Quantity', 'Low Stock Threshold', 'Updated At']);
        $rows = $pdo->query('SELECT p.sku, p.name, i.quantity, i.low_stock_threshold, i.updated_at FROM inventory i INNER JOIN products p ON p.id=i.product_id ORDER BY i.quantity ASC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, array_values($r));
        }
    } elseif ($export === 'newsletter') {
        fputcsv($out, ['Email', 'Active', 'Subscribed At']);
        $rows = $pdo->query('SELECT email, is_active, subscribed_at FROM newsletter_subscribers ORDER BY subscribed_at DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, array_values($r));
        }
    }
    fclose($out);
    exit;
}

$monthlyReport = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
            DATE_FORMAT(created_at, '%M %Y') AS month_label,
            COUNT(*) AS orders_count,
            SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN subtotal ELSE 0 END), 0) AS gross_sales,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN tax_amount ELSE 0 END), 0) AS tax_collected,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN total_amount ELSE 0 END), 0) AS net_revenue
     FROM orders
     GROUP BY ym, month_label
     ORDER BY ym DESC
     LIMIT 24"
)->fetchAll();

$yearlyReport = $pdo->query(
    "SELECT YEAR(created_at) AS yr,
            COUNT(*) AS orders_count,
            COALESCE(SUM(CASE WHEN status NOT IN ('Cancelled','Refunded') THEN total_amount ELSE 0 END), 0) AS net_revenue
     FROM orders
     GROUP BY yr
     ORDER BY yr DESC"
)->fetchAll();

$adminTitle = 'Sales Reports & Exports';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4 mb-4">
    <h2 class="h6 fw-bold mb-3">Quick CSV Data Exports</h2>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/reports.php?export=orders')) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Orders CSV</a>
        <a href="<?= e(url('admin/reports.php?export=products')) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Products CSV</a>
        <a href="<?= e(url('admin/reports.php?export=customers')) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Customers CSV</a>
        <a href="<?= e(url('admin/reports.php?export=inventory')) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Inventory CSV</a>
        <a href="<?= e(url('admin/reports.php?export=newsletter')) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export Newsletter CSV</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Monthly Sales Report</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Month</th>
                            <th class="text-center">Orders</th>
                            <th class="text-center">Cancelled</th>
                            <th class="text-end">Gross Sales</th>
                            <th class="text-end">Tax</th>
                            <th class="text-end">Net Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthlyReport as $mr): ?>
                            <tr>
                                <td class="fw-semibold small"><?= e($mr['month_label']) ?></td>
                                <td class="text-center small"><?= (int)$mr['orders_count'] ?></td>
                                <td class="text-center small text-danger"><?= (int)$mr['cancelled_count'] ?></td>
                                <td class="text-end small"><?= e(format_price($mr['gross_sales'])) ?></td>
                                <td class="text-end small"><?= e(format_price($mr['tax_collected'])) ?></td>
                                <td class="text-end fw-bold small"><?= e(format_price($mr['net_revenue'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$monthlyReport): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No sales data yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Yearly Summary</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Year</th><th class="text-center">Orders</th><th class="text-end">Revenue</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($yearlyReport as $yr): ?>
                            <tr>
                                <td class="fw-bold small"><?= (int)$yr['yr'] ?></td>
                                <td class="text-center small"><?= (int)$yr['orders_count'] ?></td>
                                <td class="text-end fw-bold small"><?= e(format_price($yr['net_revenue'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$yearlyReport): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">No yearly data yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>
