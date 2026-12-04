<?php
/**
 * Order Tracking & Details Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/order_helper.php';

$orderNum = trim($_GET['order'] ?? '');
$emailFilter = trim($_GET['email'] ?? '');
$user = current_user();
$order = null;
$error = '';

if ($orderNum !== '') {
    $stmt = db()->prepare(
        'SELECT o.*, s.carrier, s.tracking_number, s.tracking_url, s.estimated_delivery, s.shipped_at, s.delivered_at AS ship_delivered_at
         FROM orders o
         LEFT JOIN shipments s ON s.order_id = o.id
         WHERE o.order_number = ? LIMIT 1'
    );
    $stmt->execute([$orderNum]);
    $found = $stmt->fetch();

    if (!$found) {
        $error = 'No order found with number "' . $orderNum . '".';
    } else {
        $isOwner = $user && ((int)$found['user_id'] === (int)$user['id'] || is_admin());
        $emailMatches = $emailFilter !== '' && strcasecmp($emailFilter, $found['customer_email']) === 0;
        $isGuestJustPlaced = ($found['user_id'] === null);

        if ($isOwner || $emailMatches || $isGuestJustPlaced) {
            $order = $found;
        } else {
            $error = 'Please enter the billing email associated with this order or sign in to view tracking details.';
        }
    }
}

$orderItems = [];
if ($order) {
    $itStmt = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $itStmt->execute([$order['id']]);
    $orderItems = $itStmt->fetchAll();
}

$flowSteps = ['Pending', 'Confirmed', 'Processing', 'Packed', 'Shipped', 'Out for Delivery', 'Delivered'];
$currentIdx = $order ? array_search($order['status'], $flowSteps, true) : false;

$pageTitle = 'Track Order';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="rr-card p-4 mb-4">
                <h1 class="h3 mb-2">Track Your Order</h1>
                <p class="text-muted small mb-3">Enter your order number to inspect live fulfillment status and shipment tracking.</p>
                <form method="get" class="row g-2">
                    <div class="col-md-5">
                        <input type="text" name="order" class="form-control" value="<?= e($orderNum) ?>" placeholder="Order Number (e.g. RR-20261203-...)" required>
                    </div>
                    <div class="col-md-5">
                        <input type="email" name="email" class="form-control" value="<?= e($emailFilter) ?>" placeholder="Order Email (required for registered orders if logged out)">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-coffee">Track</button>
                    </div>
                </form>
                <?php if ($error): ?>
                    <div class="alert alert-warning small mt-3 mb-0"><?= e($error) ?></div>
                <?php endif; ?>
            </div>

            <?php if ($order): ?>
                <div class="rr-card p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                        <div>
                            <h2 class="h4 mb-0">Order <?= e($order['order_number']) ?></h2>
                            <div class="text-muted small">Placed on <?= date('M j, Y g:i A', strtotime($order['created_at'])) ?></div>
                        </div>
                        <div class="d-flex gap-2">
                            <span class="badge fs-6 <?= e(status_badge_class($order['status'])) ?>"><?= e($order['status']) ?></span>
                            <a href="<?= e(url('invoice.php?order=' . urlencode($order['order_number']) . ($emailFilter ? '&email=' . urlencode($emailFilter) : ''))) ?>" target="_blank" class="btn btn-outline-coffee btn-sm">
                                <i class="bi bi-printer me-1"></i>Invoice
                            </a>
                        </div>
                    </div>

                    <?php if (in_array($order['status'], ['Cancelled', 'Returned', 'Refunded'], true)): ?>
                        <div class="alert alert-secondary mb-4">
                            <strong>Status Notice:</strong> This order is marked as <strong><?= e($order['status']) ?></strong>.
                        </div>
                    <?php else: ?>
                        <div class="order-steps my-4">
                            <?php foreach ($flowSteps as $idx => $stepName): ?>
                                <?php
                                $cls = '';
                                if ($currentIdx !== false) {
                                    if ($idx < $currentIdx || $order['status'] === 'Delivered') {
                                        $cls = 'completed';
                                    } elseif ($idx === $currentIdx) {
                                        $cls = 'current';
                                    }
                                }
                                ?>
                                <div class="order-step-item <?= $cls ?>">
                                    <div class="order-step-dot">
                                        <?= $cls === 'completed' ? '<i class="bi bi-check-lg"></i>' : ($idx + 1) ?>
                                    </div>
                                    <div class="small fw-semibold"><?= e($stepName) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 mb-4 small">
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded border h-100">
                                <div class="fw-bold mb-1">Shipment &amp; Carrier</div>
                                <div>Carrier: <strong><?= e($order['carrier'] ?: 'Pending assignment') ?></strong></div>
                                <div>Tracking #: <code><?= e($order['tracking_number'] ?: 'Not assigned yet') ?></code></div>
                                <?php if ($order['estimated_delivery']): ?>
                                    <div>Estimated Delivery: <?= date('M j, Y', strtotime($order['estimated_delivery'])) ?></div>
                                <?php endif; ?>
                                <?php if ($order['tracking_url']): ?>
                                    <a href="<?= e($order['tracking_url']) ?>" target="_blank" rel="noopener" class="btn btn-link btn-sm p-0 mt-1">Open Carrier Tracking &rarr;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded border h-100">
                                <div class="fw-bold mb-1">Payment Summary</div>
                                <div>Method: <span class="text-uppercase fw-semibold"><?= e($order['payment_method']) ?></span></div>
                                <div>Status: <span class="badge <?= e(status_badge_class($order['payment_status'])) ?>"><?= e(ucfirst($order['payment_status'])) ?></span></div>
                                <div class="mt-1 fw-bold fs-6">Total: <?= e(format_price($order['total_amount'])) ?></div>
                            </div>
                        </div>
                    </div>

                    <h3 class="h6 fw-bold mb-2">Ordered Items</h3>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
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
                                        <td><?= e($it['product_name']) ?></td>
                                        <td class="text-center"><?= (int)$it['quantity'] ?></td>
                                        <td class="text-end"><?= e(format_price($it['unit_price'])) ?></td>
                                        <td class="text-end fw-semibold"><?= e(format_price($it['total_price'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
