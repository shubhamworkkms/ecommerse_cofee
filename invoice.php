<?php
/**
 * Printable & Downloadable Invoice
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/order_helper.php';

$orderNumber = trim($_GET['order'] ?? '');
$emailParam = trim($_GET['email'] ?? '');
$download = isset($_GET['download']) && $_GET['download'] === '1';

$stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    exit('Invoice not found.');
}

$user = current_user();
$isAuthorized = false;
if ($user && (is_admin() || (int)$order['user_id'] === (int)$user['id'])) {
    $isAuthorized = true;
} elseif ($order['user_id'] === null) {
    $isAuthorized = true;
} elseif ($emailParam !== '' && strcasecmp($emailParam, $order['customer_email']) === 0) {
    $isAuthorized = true;
}

if (!$isAuthorized) {
    require_login();
    http_response_code(403);
    exit('Access denied for this invoice.');
}

$items = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$order['id']]);
$orderItems = $items->fetchAll();

$ship = json_decode($order['shipping_address_json'], true) ?: [];
$bill = json_decode($order['billing_address_json'], true) ?: [];
$siteName = get_setting('site_name', 'Roast & Reserve');

if ($download) {
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="Invoice-' . preg_replace('/[^A-Za-z0-9_-]/', '', $order['order_number']) . '.html"');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice <?= e($order['order_number']) ?> — <?= e($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; font-family: 'Segoe UI', Arial, sans-serif; color: #222; }
        .invoice-sheet { max-width: 820px; margin: 2rem auto; background: #fff; padding: 2.5rem; border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,0.06); }
        @media print {
            body { background: #fff; }
            .invoice-sheet { margin: 0; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="container">
    <?php if (!$download): ?>
        <div class="d-flex justify-content-between align-items-center my-3 mx-auto no-print" style="max-width:820px;">
            <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm">&larr; Back</a>
            <div class="d-flex gap-2">
                <a href="<?= e(url('invoice.php?order=' . urlencode($order['order_number']) . '&download=1')) ?>" class="btn btn-outline-dark btn-sm">Download HTML Invoice</a>
                <button onclick="window.print()" class="btn btn-dark btn-sm">Print / Save as PDF</button>
            </div>
        </div>
    <?php endif; ?>

    <div class="invoice-sheet">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-4 mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1"><?= e($siteName) ?></h1>
                <div class="small text-muted"><?= e(get_setting('site_address')) ?></div>
                <div class="small text-muted"><?= e(get_setting('site_email')) ?> &bull; <?= e(get_setting('site_phone')) ?></div>
            </div>
            <div class="text-end">
                <h2 class="h4 text-uppercase text-muted mb-1">Invoice</h2>
                <div class="fw-bold">#<?= e($order['order_number']) ?></div>
                <div class="small text-muted">Date: <?= date('M j, Y', strtotime($order['created_at'])) ?></div>
                <div class="small">Status: <strong><?= e($order['status']) ?></strong></div>
            </div>
        </div>

        <div class="row g-4 mb-4 small">
            <div class="col-6">
                <div class="fw-bold text-uppercase text-muted mb-1">Billed To</div>
                <div class="fw-semibold"><?= e($bill['full_name'] ?? $order['customer_name']) ?></div>
                <div><?= e($order['customer_email']) ?></div>
                <div><?= e($order['customer_phone']) ?></div>
                <div><?= e($bill['line1'] ?? '') ?></div>
                <div><?= e($bill['city'] ?? '') ?>, <?= e($bill['state'] ?? '') ?> <?= e($bill['postal_code'] ?? '') ?></div>
                <div><?= e($bill['country'] ?? '') ?></div>
            </div>
            <div class="col-6 text-end">
                <div class="fw-bold text-uppercase text-muted mb-1">Shipped To</div>
                <div class="fw-semibold"><?= e($ship['full_name'] ?? $order['customer_name']) ?></div>
                <div><?= e($ship['line1'] ?? '') ?> <?= e($ship['line2'] ?? '') ?></div>
                <div><?= e($ship['city'] ?? '') ?>, <?= e($ship['state'] ?? '') ?> <?= e($ship['postal_code'] ?? '') ?></div>
                <div><?= e($ship['country'] ?? '') ?></div>
                <div class="mt-2">Payment: <strong><?= e(strtoupper($order['payment_method'])) ?></strong> (<?= e(ucfirst($order['payment_status'])) ?>)</div>
            </div>
        </div>

        <table class="table table-bordered align-middle small mb-4">
            <thead class="table-light">
                <tr>
                    <th>Item Description</th>
                    <th>SKU</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Line Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orderItems as $it): ?>
                    <tr>
                        <td><?= e($it['product_name']) ?></td>
                        <td><code><?= e($it['product_sku']) ?></code></td>
                        <td class="text-center"><?= (int)$it['quantity'] ?></td>
                        <td class="text-end"><?= e(format_price($it['unit_price'])) ?></td>
                        <td class="text-end fw-semibold"><?= e(format_price($it['total_price'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="row justify-content-end">
            <div class="col-md-5 small">
                <div class="d-flex justify-content-between py-1"><span>Subtotal</span><span><?= e(format_price($order['subtotal'])) ?></span></div>
                <?php if ((float)$order['coupon_discount'] > 0): ?>
                    <div class="d-flex justify-content-between py-1 text-success"><span>Coupon (<?= e($order['coupon_code']) ?>)</span><span>-<?= e(format_price($order['coupon_discount'])) ?></span></div>
                <?php endif; ?>
                <div class="d-flex justify-content-between py-1"><span>Shipping</span><span><?= e(format_price($order['shipping_amount'])) ?></span></div>
                <div class="d-flex justify-content-between py-1"><span>Tax</span><span><?= e(format_price($order['tax_amount'])) ?></span></div>
                <div class="d-flex justify-content-between py-2 border-top fw-bold fs-6 mt-1"><span>Grand Total</span><span><?= e(format_price($order['total_amount'])) ?></span></div>
            </div>
        </div>

        <div class="border-top mt-5 pt-3 text-center small text-muted">
            Thank you for choosing <?= e($siteName) ?>!
        </div>
    </div>
</div>
</body>
</html>
