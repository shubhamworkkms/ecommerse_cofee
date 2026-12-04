<?php
/**
 * Admin Order Detail — Status, Payment, Shipment Tracking, Edit Details, Returns & Permitted Delete
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

$orderId = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('admin/orders.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_status') {
            $newStatus = $_POST['status'] ?? '';
            $adminNotes = trim($_POST['admin_notes'] ?? '');
            update_order_status($orderId, $newStatus, (int)$adminUser['id'], $adminNotes ?: null);
            set_flash('success', "Order status updated to {$newStatus}.");
        } elseif ($action === 'update_payment') {
            $payStatus = $_POST['payment_status'] ?? 'pending';
            $txId = trim($_POST['transaction_id'] ?? '');
            if (!in_array($payStatus, PAYMENT_STATUSES, true)) {
                throw new InvalidArgumentException('Invalid payment status.');
            }
            $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?')->execute([$payStatus, $orderId]);
            $pdo->prepare(
                "UPDATE payments SET status = ?, transaction_id = COALESCE(NULLIF(?, ''), transaction_id), paid_at = CASE WHEN ? = 'paid' THEN COALESCE(paid_at, NOW()) ELSE paid_at END WHERE order_id = ?"
            )->execute([$payStatus, $txId, $payStatus, $orderId]);
            set_flash('success', 'Payment status updated.');
        } elseif ($action === 'update_shipment') {
            $carrier = trim($_POST['carrier'] ?? '');
            $trackingNum = trim($_POST['tracking_number'] ?? '');
            $trackingUrl = trim($_POST['tracking_url'] ?? '');
            $estDelivery = trim($_POST['estimated_delivery'] ?? '') ?: null;
            $shipNotes = trim($_POST['shipment_notes'] ?? '');

            $pdo->prepare(
                'INSERT INTO shipments (order_id, carrier, tracking_number, tracking_url, estimated_delivery, notes, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE carrier=VALUES(carrier), tracking_number=VALUES(tracking_number), tracking_url=VALUES(tracking_url), estimated_delivery=VALUES(estimated_delivery), notes=VALUES(notes)'
            )->execute([$orderId, $carrier ?: null, $trackingNum ?: null, $trackingUrl ?: null, $estDelivery, $shipNotes ?: null, $order['status']]);
            set_flash('success', 'Shipping & tracking information saved.');
        } elseif ($action === 'edit_details') {
            $custName = trim($_POST['customer_name'] ?? '');
            $custEmail = trim($_POST['customer_email'] ?? '');
            $custPhone = trim($_POST['customer_phone'] ?? '');
            $shipJson = json_encode([
                'full_name' => $custName,
                'phone' => $custPhone,
                'line1' => trim($_POST['ship_line1'] ?? ''),
                'line2' => trim($_POST['ship_line2'] ?? ''),
                'city' => trim($_POST['ship_city'] ?? ''),
                'state' => trim($_POST['ship_state'] ?? ''),
                'postal_code' => trim($_POST['ship_postal'] ?? ''),
                'country' => trim($_POST['ship_country'] ?? ''),
            ], JSON_UNESCAPED_UNICODE);
            $notes = trim($_POST['notes'] ?? '');

            if ($custName === '' || !filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Valid customer name and email are required.');
            }
            $pdo->prepare(
                'UPDATE orders SET customer_name=?, customer_email=?, customer_phone=?, shipping_address_json=?, notes=? WHERE id=?'
            )->execute([$custName, $custEmail, $custPhone, $shipJson, $notes ?: null, $orderId]);
            set_flash('success', 'Order customer & shipping details updated.');
        } elseif ($action === 'delete_order') {
            // Permitted only when Cancelled or Pending & unpaid
            if (!in_array($order['status'], ['Cancelled', 'Pending'], true) || $order['payment_status'] === 'paid') {
                throw new RuntimeException('Only unpaid Pending or Cancelled orders may be deleted.');
            }
            if ($order['status'] === 'Pending') {
                restore_order_stock_if_needed($orderId, 'cancel_restore', 'Order ' . $order['order_number'] . ' deleted before processing', (int)$adminUser['id']);
            }
            $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$orderId]);
            set_flash('success', 'Order deleted.');
            redirect('admin/orders.php');
        }
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
    }
    redirect('admin/order-detail.php?id=' . $orderId);
}

$items = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$orderId]);
$orderItems = $items->fetchAll();

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? LIMIT 1');
$payStmt->execute([$orderId]);
$payment = $payStmt->fetch();

$shipStmt = $pdo->prepare('SELECT * FROM shipments WHERE order_id = ? LIMIT 1');
$shipStmt->execute([$orderId]);
$shipment = $shipStmt->fetch();

$retStmt = $pdo->prepare('SELECT * FROM returns WHERE order_id = ? ORDER BY id DESC');
$retStmt->execute([$orderId]);
$returns = $retStmt->fetchAll();

$shipAddr = json_decode($order['shipping_address_json'], true) ?: [];
$canDelete = in_array($order['status'], ['Cancelled', 'Pending'], true) && $order['payment_status'] !== 'paid';

$adminTitle = 'Order ' . $order['order_number'];
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Orders</a>
    <div class="d-flex gap-2">
        <a href="<?= e(url('invoice.php?order=' . urlencode($order['order_number']))) ?>" target="_blank" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-printer me-1"></i>Print / Generate Invoice
        </a>
        <?php if ($canDelete): ?>
            <form method="post" onsubmit="return confirm('Permanently delete this unpaid Pending/Cancelled order?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_order">
                <input type="hidden" name="id" value="<?= $orderId ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete Order</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Items & Edit Details -->
    <div class="col-lg-8">
        <div class="admin-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0"><?= e($order['order_number']) ?></h2>
                    <span class="small text-muted">Placed <?= date('M j, Y g:i A', strtotime($order['created_at'])) ?></span>
                </div>
                <span class="badge fs-6 <?= e(status_badge_class($order['status'])) ?>"><?= e($order['status']) ?></span>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Unit Price</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orderItems as $it): ?>
                            <tr>
                                <td class="fw-semibold small"><?= e($it['product_name']) ?></td>
                                <td><code class="small"><?= e($it['product_sku']) ?></code></td>
                                <td class="text-center small"><?= (int)$it['quantity'] ?></td>
                                <td class="text-end small"><?= e(format_price($it['unit_price'])) ?></td>
                                <td class="text-end fw-bold small"><?= e(format_price($it['total_price'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row justify-content-end small">
                <div class="col-md-5">
                    <div class="d-flex justify-content-between py-1"><span>Subtotal</span><span><?= e(format_price($order['subtotal'])) ?></span></div>
                    <?php if ((float)$order['coupon_discount'] > 0): ?>
                        <div class="d-flex justify-content-between py-1 text-success"><span>Coupon (<?= e($order['coupon_code']) ?>)</span><span>-<?= e(format_price($order['coupon_discount'])) ?></span></div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between py-1"><span>Shipping</span><span><?= e(format_price($order['shipping_amount'])) ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span>Tax</span><span><?= e(format_price($order['tax_amount'])) ?></span></div>
                    <div class="d-flex justify-content-between py-2 border-top fw-bold fs-6"><span>Total</span><span><?= e(format_price($order['total_amount'])) ?></span></div>
                </div>
            </div>
        </div>

        <!-- Edit Customer & Shipping Address -->
        <div class="admin-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3">Edit Customer &amp; Shipping Details</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_details">
                <input type="hidden" name="id" value="<?= $orderId ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Customer Name</label>
                        <input type="text" name="customer_name" class="form-control form-control-sm" value="<?= e($order['customer_name']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="customer_email" class="form-control form-control-sm" value="<?= e($order['customer_email']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="customer_phone" class="form-control form-control-sm" value="<?= e($order['customer_phone']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Address Line 1</label>
                        <input type="text" name="ship_line1" class="form-control form-control-sm" value="<?= e($shipAddr['line1'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Address Line 2</label>
                        <input type="text" name="ship_line2" class="form-control form-control-sm" value="<?= e($shipAddr['line2'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">City</label>
                        <input type="text" name="ship_city" class="form-control form-control-sm" value="<?= e($shipAddr['city'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">State</label>
                        <input type="text" name="ship_state" class="form-control form-control-sm" value="<?= e($shipAddr['state'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Postal Code</label>
                        <input type="text" name="ship_postal" class="form-control form-control-sm" value="<?= e($shipAddr['postal_code'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Country</label>
                        <input type="text" name="ship_country" class="form-control form-control-sm" value="<?= e($shipAddr['country'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Customer Notes</label>
                        <textarea name="notes" class="form-control form-control-sm" rows="2"><?= e($order['notes'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-outline-primary btn-sm">Save Order Details</button>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($returns): ?>
            <div class="admin-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0">Return / Refund Requests</h2>
                    <a href="<?= e(url('admin/returns.php')) ?>" class="small">Manage in Returns Queue &rarr;</a>
                </div>
                <?php foreach ($returns as $ret): ?>
                    <?php $proofImgs = json_decode((string)($ret['proof_images_json'] ?? '[]'), true) ?: []; ?>
                    <div class="border rounded p-3 small mb-2">
                        <div class="d-flex justify-content-between">
                            <strong><?= e(ucfirst($ret['return_type'])) ?> (<?= e(str_replace('_', ' ', $ret['product_condition'] ?? 'same')) ?>): <?= e($ret['reason']) ?></strong>
                            <span class="badge bg-warning text-dark"><?= e($ret['status']) ?></span>
                        </div>
                        <div class="text-muted mt-1"><?= e($ret['description']) ?></div>
                        <div class="mt-1">Verification Verdict: <strong><?= e(str_replace('_', ' ', $ret['verification_status'] ?? 'Pending')) ?></strong></div>
                        <?php if ($proofImgs): ?>
                            <div class="d-flex gap-2 mt-2">
                                <?php foreach ($proofImgs as $pi): ?>
                                    <a href="<?= e(img_url($pi)) ?>" target="_blank"><img src="<?= e(img_url($pi)) ?>" alt="Proof" class="rounded border" style="width:52px;height:52px;object-fit:cover;"></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Status, Payment & Shipment Controls -->
    <div class="col-lg-4">
        <div class="admin-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3">Update Order Status</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" value="<?= $orderId ?>">
                <div class="mb-3">
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach (ORDER_STATUSES as $st): ?>
                            <option value="<?= e($st) ?>" <?= $order['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Internal Admin Notes</label>
                    <textarea name="admin_notes" class="form-control form-control-sm" rows="2"><?= e($order['admin_notes'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="btn btn-coffee btn-sm w-100">Update Status</button>
            </form>
        </div>

        <div class="admin-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3">Payment Information</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" name="id" value="<?= $orderId ?>">
                <div class="small mb-2">
                    Method: <strong class="text-uppercase"><?= e($order['payment_method']) ?></strong>
                    <?php if (!empty($order['payment_reference'])): ?>
                        <div class="text-muted">Submitted Ref / UTR: <code><?= e($order['payment_reference']) ?></code></div>
                    <?php endif; ?>
                    <?php if (!empty($order['cancel_reason'])): ?>
                        <div class="text-danger">Cancel Reason: <?= e($order['cancel_reason']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Payment Status</label>
                    <select name="payment_status" class="form-select form-select-sm">
                        <?php foreach (PAYMENT_STATUSES as $ps): ?>
                            <option value="<?= e($ps) ?>" <?= $order['payment_status'] === $ps ? 'selected' : '' ?>><?= e(ucfirst($ps)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Transaction / Reference ID</label>
                    <input type="text" name="transaction_id" class="form-control form-control-sm" value="<?= e($payment['transaction_id'] ?? '') ?>">
                </div>
                <button type="submit" class="btn btn-outline-dark btn-sm w-100">Save Payment Status</button>
            </form>
        </div>

        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Shipping &amp; Tracking</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_shipment">
                <input type="hidden" name="id" value="<?= $orderId ?>">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Carrier</label>
                    <input type="text" name="carrier" class="form-control form-control-sm" value="<?= e($shipment['carrier'] ?? '') ?>" placeholder="UPS, FedEx, DHL, BlueDart...">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Tracking Number</label>
                    <input type="text" name="tracking_number" class="form-control form-control-sm" value="<?= e($shipment['tracking_number'] ?? '') ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Tracking URL (optional)</label>
                    <input type="url" name="tracking_url" class="form-control form-control-sm" value="<?= e($shipment['tracking_url'] ?? '') ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Estimated Delivery</label>
                    <input type="date" name="estimated_delivery" class="form-control form-control-sm" value="<?= e($shipment['estimated_delivery'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Shipment Notes</label>
                    <input type="text" name="shipment_notes" class="form-control form-control-sm" value="<?= e($shipment['notes'] ?? '') ?>">
                </div>
                <button type="submit" class="btn btn-outline-primary btn-sm w-100">Save Tracking Info</button>
            </form>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

