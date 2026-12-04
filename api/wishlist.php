<?php
/**
 * Wishlist JSON API
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/cart_helper.php';

$user = current_user();
if (!$user) {
    json_response([
        'success' => false,
        'message' => 'Please sign in to save items to your wishlist.',
        'redirect' => 'login.php',
    ], 401);
}

require_csrf();
$input = array_merge($_POST, get_json_input());
$action = $input['action'] ?? 'toggle';
$productId = (int)($input['product_id'] ?? 0);

if ($productId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid product.'], 400);
}

$pdo = db();
$exists = $pdo->prepare('SELECT id FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1');
$exists->execute([$user['id'], $productId]);
$wid = $exists->fetchColumn();

if ($action === 'remove' || ($action === 'toggle' && $wid)) {
    if ($wid) {
        $pdo->prepare('DELETE FROM wishlists WHERE id = ?')->execute([$wid]);
    }
    $inWishlist = false;
    $msg = 'Removed from your wishlist.';
} else {
    $pCheck = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $pCheck->execute([$productId]);
    if (!$pCheck->fetch()) {
        json_response(['success' => false, 'message' => 'Product not found.'], 404);
    }
    if (!$wid) {
        $pdo->prepare('INSERT INTO wishlists (user_id, product_id) VALUES (?, ?)')->execute([$user['id'], $productId]);
    }
    $inWishlist = true;
    $msg = 'Added to your wishlist!';
}

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM wishlists WHERE user_id = ?');
$countStmt->execute([$user['id']]);
$count = (int)$countStmt->fetchColumn();

json_response([
    'success' => true,
    'in_wishlist' => $inWishlist,
    'count' => $count,
    'message' => $msg,
]);
