<?php
/**
 * Order Creation, Inventory Transactions, Status Workflow & Payment Verification
 */

declare(strict_types=1);

require_once __DIR__ . '/cart_helper.php';

function generate_order_number(): string
{
    return 'RR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function adjust_product_stock(int $productId, int $delta, string $type, string $reason, ?int $userId = null, ?int $orderId = null): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT quantity FROM inventory WHERE product_id = ? FOR UPDATE');
    $stmt->execute([$productId]);
    $before = $stmt->fetchColumn();

    if ($before === false) {
        $before = 0;
        $pdo->prepare('INSERT INTO inventory (product_id, quantity) VALUES (?, 0)')->execute([$productId]);
    } else {
        $before = (int)$before;
    }

    $after = $before + $delta;
    if ($after < 0) {
        throw new RuntimeException('Insufficient stock for product ID ' . $productId);
    }

    $pdo->prepare('UPDATE inventory SET quantity = ? WHERE product_id = ?')->execute([$after, $productId]);

    $log = $pdo->prepare(
        'INSERT INTO inventory_transactions (product_id, user_id, order_id, change_amount, quantity_before, quantity_after, transaction_type, reason)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $log->execute([$productId, $userId, $orderId, $delta, $before, $after, $type, $reason]);
}

function create_order_from_cart(array $payload, ?array $user = null): array
{
    $cart = get_cart_summary();
    if (empty($cart['items'])) {
        throw new RuntimeException('Your shopping cart is empty.');
    }
    if ($cart['has_stock_issues']) {
        throw new RuntimeException('One or more items in your cart exceed available stock. Please review your cart.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $orderNumber = generate_order_number();
        $userId = $user ? (int)$user['id'] : null;
        $customerId = $user && !empty($user['customer_id']) ? (int)$user['customer_id'] : null;

        // If user exists without a customer profile row, create one
        if ($userId && !$customerId) {
            $cIns = $pdo->prepare('INSERT INTO customers (user_id, full_name, email, phone) VALUES (?, ?, ?, ?)');
            $cIns->execute([$userId, $payload['customer_name'], $payload['customer_email'], $payload['customer_phone']]);
            $customerId = (int)$pdo->lastInsertId();
        }

        $couponId = $cart['coupon']['id'] ?? null;
        $couponCode = $cart['coupon']['code'] ?? null;
        $currency = get_setting('currency_code', 'USD');

        $paymentMethod = $payload['payment_method'];
        // Online gateways start Pending until verified callback/API check
        $orderStatus = 'Pending';
        $paymentStatus = 'pending';

        $stmt = $pdo->prepare(
            'INSERT INTO orders (
                order_number, user_id, customer_id, coupon_id, coupon_code,
                status, payment_status, payment_method, payment_reference,
                subtotal, discount_amount, coupon_discount, shipping_amount, tax_amount, total_amount, currency,
                customer_name, customer_email, customer_phone,
                shipping_address_json, billing_address_json, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $orderNumber,
            $userId,
            $customerId,
            $couponId,
            $couponCode,
            $orderStatus,
            $paymentStatus,
            $paymentMethod,
            $payload['payment_reference'] ?? null,
            $cart['subtotal'],
            $cart['product_discount_total'],
            $cart['coupon_discount'],
            $cart['shipping_amount'],
            $cart['tax_amount'],
            $cart['total'],
            $currency,
            $payload['customer_name'],
            $payload['customer_email'],
            $payload['customer_phone'],
            json_encode($payload['shipping_address'], JSON_UNESCAPED_UNICODE),
            json_encode($payload['billing_address'], JSON_UNESCAPED_UNICODE),
            $payload['notes'] ?? null,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        // Insert order items & deduct stock atomically
        $itemIns = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, product_sku, product_image, unit_price, quantity, total_price)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $lowStockThreshold = (int)get_setting('low_stock_threshold', '10');
        foreach ($cart['items'] as $item) {
            // Lock and verify stock inside transaction
            adjust_product_stock(
                $item['product_id'],
                -$item['quantity'],
                'sale',
                'Order ' . $orderNumber,
                $userId,
                $orderId
            );

            $itemIns->execute([
                $orderId,
                $item['product_id'],
                $item['name'],
                $item['sku'],
                $item['image_path'],
                $item['unit_price'],
                $item['quantity'],
                $item['line_total'],
            ]);

            $pdo->prepare('UPDATE products SET sales_count = sales_count + ? WHERE id = ?')
                ->execute([$item['quantity'], $item['product_id']]);

            // Check low stock alert for admins
            $invCheck = $pdo->prepare('SELECT quantity, low_stock_threshold FROM inventory WHERE product_id = ?');
            $invCheck->execute([$item['product_id']]);
            $invRow = $invCheck->fetch();
            $threshold = $invRow ? (int)$invRow['low_stock_threshold'] : $lowStockThreshold;
            if ($invRow && (int)$invRow['quantity'] <= $threshold) {
                notify_admins(
                    'Low Stock Alert',
                    "{$item['name']} (SKU: {$item['sku']}) is low on stock ({$invRow['quantity']} left).",
                    'warning',
                    'admin/inventory.php'
                );
            }
        }

        // Increment coupon usage
        if ($couponId) {
            $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?')->execute([$couponId]);
        }

        // Create initial payment record
        $pdo->prepare(
            'INSERT INTO payments (order_id, user_id, payment_method, transaction_id, amount, currency, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$orderId, $userId, $paymentMethod, $payload['payment_reference'] ?? null, $cart['total'], $currency, 'pending']);

        // Create initial shipment record
        $pdo->prepare('INSERT INTO shipments (order_id, status) VALUES (?, ?)')->execute([$orderId, 'Pending']);

        // Update customer stats
        if ($customerId) {
            $pdo->prepare('UPDATE customers SET orders_count = orders_count + 1, total_spent = total_spent + ? WHERE id = ?')
                ->execute([$cart['total'], $customerId]);
        }

        // Clear cart only immediately for COD; for online gateways we also clear cart once order is created so they pay for that order
        clear_active_cart();

        $pdo->commit();

        if ($userId) {
            create_notification(
                $userId,
                'Order Placed: ' . $orderNumber,
                'Your order has been placed for ' . format_price($cart['total']) . '.',
                'success',
                'track-order.php?order=' . urlencode($orderNumber)
            );
        }

        notify_admins(
            'New Order Received: ' . $orderNumber,
            "{$payload['customer_name']} placed an order of " . format_price($cart['total']) . " via {$paymentMethod}.",
            'info',
            'admin/order-detail.php?id=' . $orderId
        );

        send_order_confirmation_email($orderId);

        $orderStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $orderStmt->execute([$orderId]);
        return $orderStmt->fetch();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function restore_order_stock_if_needed(int $orderId, string $txType, string $reason, ?int $actorUserId = null): void
{
    $pdo = db();
    // Ensure we haven't already restored stock for this order
    $check = $pdo->prepare(
        "SELECT COUNT(*) FROM inventory_transactions WHERE order_id = ? AND transaction_type IN ('cancel_restore', 'return_restore')"
    );
    $check->execute([$orderId]);
    if ((int)$check->fetchColumn() > 0) {
        return;
    }

    $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
    $items->execute([$orderId]);
    foreach ($items->fetchAll() as $item) {
        adjust_product_stock(
            (int)$item['product_id'],
            (int)$item['quantity'],
            $txType,
            $reason,
            $actorUserId,
            $orderId
        );
        $pdo->prepare('UPDATE products SET sales_count = GREATEST(0, sales_count - ?) WHERE id = ?')
            ->execute([(int)$item['quantity'], (int)$item['product_id']]);
    }
}

function update_order_status(int $orderId, string $newStatus, ?int $actorUserId = null, ?string $adminNote = null, ?string $cancelReason = null, bool $restoreStock = true): array
{
    if (!in_array($newStatus, ORDER_STATUSES, true)) {
        throw new InvalidArgumentException('Invalid order status.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $oldStatus = $order['status'];
        $extraSql = '';
        $params = [$newStatus];

        if ($newStatus === 'Cancelled' && $oldStatus !== 'Cancelled') {
            $extraSql .= ', cancelled_at = NOW()';
            if ($cancelReason !== null) {
                $extraSql .= ', cancel_reason = ?';
                $params[] = $cancelReason;
            }
            if ($restoreStock) {
                restore_order_stock_if_needed($orderId, 'cancel_restore', 'Order ' . $order['order_number'] . ' cancelled', $actorUserId);
            }
        } elseif (($newStatus === 'Returned' || $newStatus === 'Refunded') && !in_array($oldStatus, ['Cancelled', 'Returned', 'Refunded'], true)) {
            if ($restoreStock) {
                restore_order_stock_if_needed($orderId, 'return_restore', 'Order ' . $order['order_number'] . ' ' . strtolower($newStatus), $actorUserId);
            }
        }

        if ($newStatus === 'Delivered' && !$order['delivered_at']) {
            $extraSql .= ', delivered_at = NOW()';
        }
        if ($adminNote !== null) {
            $extraSql .= ', admin_notes = ?';
            $params[] = $adminNote;
        }
        $params[] = $orderId;

        $pdo->prepare("UPDATE orders SET status = ?{$extraSql} WHERE id = ?")->execute($params);

        // Sync shipment status for shipping states
        if (in_array($newStatus, ['Packed', 'Shipped', 'Out for Delivery', 'Delivered'], true)) {
            $shipExtra = $newStatus === 'Shipped' ? ', shipped_at = COALESCE(shipped_at, NOW())' : '';
            if ($newStatus === 'Delivered') {
                $shipExtra .= ', delivered_at = COALESCE(delivered_at, NOW())';
            }
            $pdo->prepare("UPDATE shipments SET status = ?{$shipExtra} WHERE order_id = ?")->execute([$newStatus, $orderId]);
        }

        $pdo->commit();

        if ($order['user_id']) {
            create_notification(
                (int)$order['user_id'],
                'Order ' . $order['order_number'] . ' Updated',
                "Your order status changed from {$oldStatus} to {$newStatus}.",
                $newStatus === 'Cancelled' ? 'warning' : 'info',
                'track-order.php?order=' . urlencode($order['order_number'])
            );
        }

        return ['success' => true, 'old_status' => $oldStatus, 'new_status' => $newStatus];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function send_order_confirmation_email(int $orderId): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return;
    }
    $items = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $items->execute([$orderId]);
    $rows = $items->fetchAll();

    $siteName = get_setting('site_name', 'Roast & Reserve');
    $itemsHtml = '';
    foreach ($rows as $r) {
        $itemsHtml .= '<tr>'
            . '<td style="padding:8px;border-bottom:1px solid #eee;">' . e($r['product_name']) . ' (x' . (int)$r['quantity'] . ')</td>'
            . '<td style="padding:8px;border-bottom:1px solid #eee;text-align:right;">' . e(format_price($r['total_price'])) . '</td>'
            . '</tr>';
    }

    $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#2c1e16;">'
        . '<h2 style="color:#6f4e37;">' . e($siteName) . ' — Order Confirmation</h2>'
        . '<p>Hi ' . e($order['customer_name']) . ',</p>'
        . '<p>Thank you for your order <strong>' . e($order['order_number']) . '</strong>.</p>'
        . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">' . $itemsHtml . '</table>'
        . '<p><strong>Subtotal:</strong> ' . e(format_price($order['subtotal'])) . '<br>'
        . '<strong>Shipping:</strong> ' . e(format_price($order['shipping_amount'])) . '<br>'
        . '<strong>Tax:</strong> ' . e(format_price($order['tax_amount'])) . '<br>'
        . '<strong>Total:</strong> ' . e(format_price($order['total_amount'])) . '</p>'
        . '<p>Payment Method: ' . e(strtoupper($order['payment_method'])) . ' (' . e($order['payment_status']) . ')</p>'
        . '<p>Track your order anytime at: <a href="' . e(url('track-order.php?order=' . urlencode($order['order_number']))) . '">Track Order</a></p>'
        . '</div>';

    send_app_email($order['customer_email'], $siteName . ' - Order Confirmation ' . $order['order_number'], $html);
}

/**
 * Payment Gateway Integrations (Stripe & Razorpay) with Mandatory Server Verification
 */
function stripe_api_request(string $method, string $endpoint, array $params = []): array
{
    $secret = trim(get_setting('stripe_secret_key', ''));
    if ($secret === '') {
        throw new RuntimeException('Stripe secret key is not configured in Admin Settings.');
    }
    $ch = curl_init('https://api.stripe.com/v1/' . ltrim($endpoint, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $secret . ':',
        CURLOPT_TIMEOUT => 20,
    ]);
    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        throw new RuntimeException('Stripe connection error: ' . $err);
    }
    $data = json_decode($resp, true);
    if ($code >= 400 || !is_array($data)) {
        $msg = $data['error']['message'] ?? 'Stripe API request failed.';
        throw new RuntimeException($msg);
    }
    return $data;
}

function razorpay_api_request(string $method, string $endpoint, ?array $payload = null): array
{
    $keyId = trim(get_setting('razorpay_key_id', ''));
    $keySecret = trim(get_setting('razorpay_key_secret', ''));
    if ($keyId === '' || $keySecret === '') {
        throw new RuntimeException('Razorpay API keys are not configured in Admin Settings.');
    }
    $ch = curl_init('https://api.razorpay.com/v1/' . ltrim($endpoint, '/'));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $keyId . ':' . $keySecret,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    ];
    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? []);
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        throw new RuntimeException('Razorpay connection error: ' . $err);
    }
    $data = json_decode($resp, true);
    if ($code >= 400 || !is_array($data)) {
        $msg = $data['error']['description'] ?? 'Razorpay API request failed.';
        throw new RuntimeException($msg);
    }
    return $data;
}

function mark_order_payment_verified(int $orderId, string $method, string $transactionId, ?string $gatewayOrderId, ?string $signature, string $rawResponse): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $pdo->prepare("UPDATE orders SET payment_status = 'paid', status = CASE WHEN status = 'Pending' THEN 'Confirmed' ELSE status END WHERE id = ?")
            ->execute([$orderId]);

        $pdo->prepare(
            "UPDATE payments SET status = 'paid', transaction_id = ?, gateway_order_id = COALESCE(?, gateway_order_id), gateway_signature = ?, gateway_response = ?, paid_at = NOW()
             WHERE order_id = ?"
        )->execute([$transactionId, $gatewayOrderId, $signature, $rawResponse, $orderId]);

        $pdo->commit();

        if ($order['user_id']) {
            create_notification(
                (int)$order['user_id'],
                'Payment Confirmed: ' . $order['order_number'],
                'Your ' . strtoupper($method) . ' payment of ' . format_price($order['total_amount']) . ' has been verified.',
                'success',
                'order-confirmation.php?order=' . urlencode($order['order_number'])
            );
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
