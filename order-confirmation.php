<?php
/**
 * Order Confirmation Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/order_helper.php';

$orderNumber = trim($_GET['order'] ?? '');
$stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('warning', 'Order not found.');
    redirect('shop.php');
}

$items = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$order['id']]);
$orderItems = $items->fetchAll();

$shippingAddr = json_decode($order['shipping_address_json'], true) ?: [];
$pageTitle = 'Order Confirmation ' . $order['order_number'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <div class="text-center mb-4">
                    <?php if ($order['payment_method'] !== 'cod' && $order['payment_status'] !== 'paid'): ?>
                        <div class="display-4 text-warning mb-2"><i class="bi bi-hourglass-split"></i></div>
                        <h1 class="h2 mb-1">Order Created — Awaiting Payment Confirmation</h1>
                        <p class="text-muted small">Your order <strong><?= e($order['order_number']) ?></strong> is currently pending verified payment confirmation.</p>
                    <?php else: ?>
                        <div class="display-4 text-success mb-2"><i class="bi bi-check-circle-fill"></i></div>
                        <h1 class="h2 mb-1">Thank You for Your Order!</h1>
                        <p class="text-muted small">Order <strong><?= e($order['order_number']) ?></strong> has been received and saved to our system.</p>
                    <?php endif; ?>
                </div>

                <div class="row g-3 bg-light p-3 rounded-3 mb-4 small">
                    <div class="col-sm-3">
                        <div class="text-muted">Order Number</div>
                        <div class="fw-bold"><?= e($order['order_number']) ?></div>
                    </div>
                    <div class="col-sm-3">
                        <div class="text-muted">Status</div>
                        <div><span class="badge <?= e(status_badge_class($order['status'])) ?>"><?= e($order['status']) ?></span></div>
                    </div>
                    <div class="col-sm-3">
                        <div class="text-muted">Payment</div>
                        <div>
                            <span class="text-uppercase fw-semibold"><?= e($order['payment_method']) ?></span>
                            <span class="badge <?= e(status_badge_class($order['payment_status'])) ?> ms-1"><?= e(ucfirst($order['payment_status'])) ?></span>
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <div class="text-muted">Total</div>
                        <div class="fw-bold"><?= e(format_price($order['total_amount'])) ?></div>
                    </div>
                </div>

                <h2 class="h6 fw-bold mb-2">Items Ordered</h2>
                <div class="table-responsive mb-4">
                    <table class="table table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Product</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orderItems as $it): ?>
                                <tr>
                                    <td><?= e($it['product_name']) ?> <span class="text-muted small">(<?= e($it['product_sku']) ?>)</span></td>
                                    <td class="text-center"><?= (int)$it['quantity'] ?></td>
                                    <td class="text-end"><?= e(format_price($it['unit_price'])) ?></td>
                                    <td class="text-end fw-semibold"><?= e(format_price($it['total_price'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row g-3 mb-4 small">
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="fw-bold mb-1">Shipping To</div>
                            <div><?= e($shippingAddr['full_name'] ?? $order['customer_name']) ?></div>
                            <div><?= e($shippingAddr['line1'] ?? '') ?> <?= e($shippingAddr['line2'] ?? '') ?></div>
                            <div><?= e($shippingAddr['city'] ?? '') ?>, <?= e($shippingAddr['state'] ?? '') ?> <?= e($shippingAddr['postal_code'] ?? '') ?></div>
                            <div><?= e($shippingAddr['country'] ?? '') ?></div>
                            <div class="text-muted mt-1"><?= e($order['customer_phone']) ?></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100 d-flex flex-column gap-1">
                            <div class="fw-bold mb-1">Price Breakdown</div>
                            <div class="d-flex justify-content-between"><span>Subtotal</span><span><?= e(format_price($order['subtotal'])) ?></span></div>
                            <?php if ((float)$order['coupon_discount'] > 0): ?>
                                <div class="d-flex justify-content-between text-success"><span>Coupon (<?= e($order['coupon_code']) ?>)</span><span>-<?= e(format_price($order['coupon_discount'])) ?></span></div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between"><span>Shipping</span><span><?= e(format_price($order['shipping_amount'])) ?></span></div>
                            <div class="d-flex justify-content-between"><span>Tax</span><span><?= e(format_price($order['tax_amount'])) ?></span></div>
                            <hr class="my-1">
                            <div class="d-flex justify-content-between fw-bold fs-6"><span>Total</span><span><?= e(format_price($order['total_amount'])) ?></span></div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <a href="<?= e(url('track-order.php?order=' . urlencode($order['order_number']))) ?>" class="btn btn-coffee">
                        <i class="bi bi-geo-alt me-1"></i>Track Order
                    </a>
                    <a href="<?= e(url('invoice.php?order=' . urlencode($order['order_number']))) ?>" target="_blank" class="btn btn-outline-coffee">
                        <i class="bi bi-printer me-1"></i>Print / Download Invoice
                    </a>
                    <a href="<?= e(url('shop.php')) ?>" class="btn btn-light border">Continue Shopping</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
