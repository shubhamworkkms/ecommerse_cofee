<?php
/**
 * Shopping Cart & Coupon Helper
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function get_or_create_cart_id(): int
{
    $pdo = db();
    $user = current_user();

    if ($user) {
        $stmt = $pdo->prepare('SELECT id FROM carts WHERE user_id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $ins = $pdo->prepare('INSERT INTO carts (user_id) VALUES (?)');
        $ins->execute([$user['id']]);
        return (int)$pdo->lastInsertId();
    }

    $sid = session_id();
    $stmt = $pdo->prepare('SELECT id FROM carts WHERE session_id = ? AND user_id IS NULL LIMIT 1');
    $stmt->execute([$sid]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }
    $ins = $pdo->prepare('INSERT INTO carts (session_id) VALUES (?)');
    $ins->execute([$sid]);
    return (int)$pdo->lastInsertId();
}

function get_active_cart_id(): ?int
{
    $pdo = db();
    $user = current_user();
    if ($user) {
        $stmt = $pdo->prepare('SELECT id FROM carts WHERE user_id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }
    $sid = session_id();
    $stmt = $pdo->prepare('SELECT id FROM carts WHERE session_id = ? AND user_id IS NULL LIMIT 1');
    $stmt->execute([$sid]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function validate_coupon_for_subtotal(string $code, float $subtotal): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['valid' => false, 'message' => 'Please enter a coupon code.'];
    }
    $stmt = db()->prepare('SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon || (int)$coupon['is_active'] !== 1) {
        return ['valid' => false, 'message' => 'Invalid or inactive coupon code.'];
    }
    $now = time();
    if (!empty($coupon['starts_at']) && strtotime($coupon['starts_at']) > $now) {
        return ['valid' => false, 'message' => 'This coupon is not active yet.'];
    }
    if (!empty($coupon['expires_at']) && strtotime($coupon['expires_at']) < $now) {
        return ['valid' => false, 'message' => 'This coupon has expired.'];
    }
    if ($coupon['usage_limit'] !== null && (int)$coupon['used_count'] >= (int)$coupon['usage_limit']) {
        return ['valid' => false, 'message' => 'This coupon has reached its usage limit.'];
    }
    if ($subtotal < (float)$coupon['min_order_amount']) {
        return [
            'valid' => false,
            'message' => 'Minimum order of ' . format_price($coupon['min_order_amount']) . ' required for this coupon.',
        ];
    }

    $discount = 0.0;
    if ($coupon['discount_type'] === 'percentage') {
        $discount = round($subtotal * ((float)$coupon['discount_value'] / 100), 2);
        if ($coupon['max_discount_amount'] !== null && (float)$coupon['max_discount_amount'] > 0) {
            $discount = min($discount, (float)$coupon['max_discount_amount']);
        }
    } else {
        $discount = (float)$coupon['discount_value'];
    }
    $discount = min($discount, $subtotal);

    return [
        'valid' => true,
        'coupon' => $coupon,
        'discount' => round($discount, 2),
        'message' => 'Coupon "' . $coupon['code'] . '" applied!',
    ];
}

function get_cart_summary(): array
{
    $cartId = get_active_cart_id();
    $empty = [
        'cart_id' => $cartId,
        'items' => [],
        'item_count' => 0,
        'subtotal' => 0.00,
        'product_discount_total' => 0.00,
        'coupon' => null,
        'coupon_discount' => 0.00,
        'shipping_amount' => 0.00,
        'free_shipping_threshold' => (float)get_setting('free_shipping_threshold', '60.00'),
        'tax_rate' => (float)get_setting('tax_rate', '8.5'),
        'tax_label' => get_setting('tax_label', 'Sales Tax'),
        'tax_amount' => 0.00,
        'total' => 0.00,
        'has_stock_issues' => false,
    ];

    if (!$cartId) {
        return $empty;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT ci.id AS cart_item_id, ci.quantity, p.id AS product_id, p.name, p.slug, p.sku,
                p.price, p.discount_price, p.is_active, p.weight,
                COALESCE(i.quantity, 0) AS stock_qty,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE ci.cart_id = ?
         ORDER BY ci.id ASC"
    );
    $stmt->execute([$cartId]);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        return $empty;
    }

    $items = [];
    $subtotal = 0.0;
    $productDiscountTotal = 0.0;
    $itemCount = 0;
    $hasStockIssues = false;

    foreach ($rows as $r) {
        $origPrice = (float)$r['price'];
        $effectivePrice = ($r['discount_price'] !== null && (float)$r['discount_price'] > 0 && (float)$r['discount_price'] < $origPrice)
            ? (float)$r['discount_price']
            : $origPrice;
        $qty = (int)$r['quantity'];
        $stockQty = (int)$r['stock_qty'];
        $inStock = ((int)$r['is_active'] === 1) && $stockQty >= $qty && $stockQty > 0;
        if (!$inStock) {
            $hasStockIssues = true;
        }

        $lineTotal = round($effectivePrice * $qty, 2);
        $lineSavings = round(($origPrice - $effectivePrice) * $qty, 2);

        $subtotal += $lineTotal;
        $productDiscountTotal += $lineSavings;
        $itemCount += $qty;

        $items[] = [
            'cart_item_id' => (int)$r['cart_item_id'],
            'product_id' => (int)$r['product_id'],
            'name' => $r['name'],
            'slug' => $r['slug'],
            'sku' => $r['sku'],
            'weight' => $r['weight'],
            'original_price' => $origPrice,
            'unit_price' => $effectivePrice,
            'quantity' => $qty,
            'line_total' => $lineTotal,
            'stock_qty' => $stockQty,
            'is_active' => (int)$r['is_active'] === 1,
            'in_stock' => $inStock,
            'image_path' => $r['image_path'],
        ];
    }

    $subtotal = round($subtotal, 2);
    $productDiscountTotal = round($productDiscountTotal, 2);

    // Check cart coupon
    $cartRow = $pdo->prepare('SELECT coupon_id FROM carts WHERE id = ?');
    $cartRow->execute([$cartId]);
    $couponId = $cartRow->fetchColumn();
    $appliedCoupon = null;
    $couponDiscount = 0.0;

    if ($couponId) {
        $cStmt = $pdo->prepare('SELECT * FROM coupons WHERE id = ? LIMIT 1');
        $cStmt->execute([$couponId]);
        $cRow = $cStmt->fetch();
        if ($cRow) {
            $check = validate_coupon_for_subtotal($cRow['code'], $subtotal);
            if ($check['valid']) {
                $appliedCoupon = $check['coupon'];
                $couponDiscount = $check['discount'];
            } else {
                // Remove invalid coupon automatically
                $pdo->prepare('UPDATE carts SET coupon_id = NULL WHERE id = ?')->execute([$cartId]);
            }
        }
    }

    $afterDiscount = max(0.0, round($subtotal - $couponDiscount, 2));
    $flatShipping = (float)get_setting('shipping_flat_rate', '6.99');
    $freeThreshold = (float)get_setting('free_shipping_threshold', '60.00');
    $shipping = ($afterDiscount >= $freeThreshold && $freeThreshold > 0) ? 0.00 : $flatShipping;

    $taxRate = (float)get_setting('tax_rate', '8.5');
    $taxAmount = round($afterDiscount * ($taxRate / 100), 2);
    $total = round($afterDiscount + $shipping + $taxAmount, 2);

    return [
        'cart_id' => $cartId,
        'items' => $items,
        'item_count' => $itemCount,
        'subtotal' => $subtotal,
        'product_discount_total' => $productDiscountTotal,
        'coupon' => $appliedCoupon,
        'coupon_discount' => $couponDiscount,
        'shipping_amount' => $shipping,
        'free_shipping_threshold' => $freeThreshold,
        'tax_rate' => $taxRate,
        'tax_label' => get_setting('tax_label', 'Sales Tax'),
        'tax_amount' => $taxAmount,
        'total' => $total,
        'has_stock_issues' => $hasStockIssues,
    ];
}

function add_to_cart(int $productId, int $qty = 1): array
{
    $qty = max(1, $qty);
    $pdo = db();

    $stmt = $pdo->prepare(
        "SELECT p.id, p.name, p.is_active, COALESCE(i.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE p.id = ? LIMIT 1"
    );
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product || (int)$product['is_active'] !== 1) {
        return ['success' => false, 'message' => 'Product is not available.'];
    }
    $stockQty = (int)$product['stock_qty'];
    if ($stockQty <= 0) {
        return ['success' => false, 'message' => 'Sorry, this product is currently out of stock.'];
    }

    $cartId = get_or_create_cart_id();
    $existing = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ?');
    $existing->execute([$cartId, $productId]);
    $row = $existing->fetch();

    $newQty = $row ? ((int)$row['quantity'] + $qty) : $qty;
    if ($newQty > $stockQty) {
        return ['success' => false, 'message' => "Only {$stockQty} unit(s) available in stock."];
    }

    if ($row) {
        $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE id = ?')->execute([$newQty, $row['id']]);
    } else {
        $pdo->prepare('INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)')->execute([$cartId, $productId, $newQty]);
    }

    return [
        'success' => true,
        'message' => '"' . $product['name'] . '" added to your cart.',
        'cart' => get_cart_summary(),
    ];
}

function update_cart_item_quantity(int $productId, int $qty): array
{
    $cartId = get_active_cart_id();
    if (!$cartId) {
        return ['success' => false, 'message' => 'Cart not found.'];
    }
    $pdo = db();
    if ($qty <= 0) {
        $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ? AND product_id = ?')->execute([$cartId, $productId]);
        return ['success' => true, 'message' => 'Item removed from cart.', 'cart' => get_cart_summary()];
    }

    $stmt = $pdo->prepare(
        "SELECT p.is_active, COALESCE(i.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE p.id = ? LIMIT 1"
    );
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product || (int)$product['is_active'] !== 1) {
        return ['success' => false, 'message' => 'Product is no longer available.'];
    }
    $stockQty = (int)$product['stock_qty'];
    if ($qty > $stockQty) {
        return ['success' => false, 'message' => "Only {$stockQty} unit(s) available in stock."];
    }

    $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?')->execute([$qty, $cartId, $productId]);
    return ['success' => true, 'message' => 'Cart updated.', 'cart' => get_cart_summary()];
}

function remove_from_cart(int $productId): array
{
    $cartId = get_active_cart_id();
    if (!$cartId) {
        return ['success' => false, 'message' => 'Cart not found.'];
    }
    db()->prepare('DELETE FROM cart_items WHERE cart_id = ? AND product_id = ?')->execute([$cartId, $productId]);
    return ['success' => true, 'message' => 'Item removed from cart.', 'cart' => get_cart_summary()];
}

function clear_active_cart(): void
{
    $cartId = get_active_cart_id();
    if ($cartId) {
        $pdo = db();
        $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([$cartId]);
        $pdo->prepare('UPDATE carts SET coupon_id = NULL WHERE id = ?')->execute([$cartId]);
    }
}

function get_cart_item_count(): int
{
    try {
        $cartId = get_active_cart_id();
        if (!$cartId) {
            return 0;
        }
        $stmt = db()->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE cart_id = ?');
        $stmt->execute([$cartId]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function get_wishlist_product_ids(): array
{
    $user = current_user();
    if (!$user) {
        return [];
    }
    try {
        $stmt = db()->prepare('SELECT product_id FROM wishlists WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return [];
    }
}
