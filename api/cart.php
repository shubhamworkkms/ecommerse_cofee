<?php
/**
 * Shopping Cart JSON API
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/cart_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_response(['success' => true, 'cart' => get_cart_summary()]);
}

require_csrf();
$input = array_merge($_POST, get_json_input());
$action = $input['action'] ?? '';

switch ($action) {
    case 'add':
        $productId = (int)($input['product_id'] ?? 0);
        $qty = (int)($input['quantity'] ?? 1);
        $res = add_to_cart($productId, $qty);
        json_response($res, $res['success'] ? 200 : 400);
        break;

    case 'update':
        $productId = (int)($input['product_id'] ?? 0);
        $qty = (int)($input['quantity'] ?? 1);
        $res = update_cart_item_quantity($productId, $qty);
        json_response($res, $res['success'] ? 200 : 400);
        break;

    case 'remove':
        $productId = (int)($input['product_id'] ?? 0);
        $res = remove_from_cart($productId);
        json_response($res, $res['success'] ? 200 : 400);
        break;

    case 'apply_coupon':
        $code = trim((string)($input['code'] ?? ''));
        $cart = get_cart_summary();
        if (empty($cart['items'])) {
            json_response(['success' => false, 'message' => 'Add items to your cart before applying a coupon.'], 400);
        }
        $check = validate_coupon_for_subtotal($code, (float)$cart['subtotal']);
        if (!$check['valid']) {
            json_response(['success' => false, 'message' => $check['message']], 400);
        }
        $cartId = get_or_create_cart_id();
        db()->prepare('UPDATE carts SET coupon_id = ? WHERE id = ?')->execute([$check['coupon']['id'], $cartId]);
        json_response(['success' => true, 'message' => $check['message'], 'cart' => get_cart_summary()]);
        break;

    case 'remove_coupon':
        $cartId = get_active_cart_id();
        if ($cartId) {
            db()->prepare('UPDATE carts SET coupon_id = NULL WHERE id = ?')->execute([$cartId]);
        }
        json_response(['success' => true, 'message' => 'Coupon removed.', 'cart' => get_cart_summary()]);
        break;

    default:
        json_response(['success' => false, 'message' => 'Invalid cart action.'], 400);
}
