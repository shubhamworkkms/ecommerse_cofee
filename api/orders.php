<?php
/**
 * Customer Orders API — Cancel Eligible Order (with Reason) & Request Return/Replacement (with Image Verification)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';

$user = require_login();
require_csrf();
$input = array_merge($_POST, get_json_input());
$action = $input['action'] ?? '';
$orderId = (int)($input['order_id'] ?? 0);

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    json_response(['success' => false, 'message' => 'Order not found.'], 404);
}

try {
    if ($action === 'cancel_order') {
        if (!in_array($order['status'], ['Pending', 'Confirmed'], true)) {
            json_response(['success' => false, 'message' => 'Only Pending or Confirmed orders can be cancelled.'], 400);
        }
        $cancelReason = trim((string)($input['cancel_reason'] ?? ''));
        if (strlen($cancelReason) < 3) {
            $cancelReason = 'Cancelled by customer';
        }
        update_order_status($orderId, 'Cancelled', (int)$user['id'], 'Customer reason: ' . $cancelReason, $cancelReason, true);
        notify_admins('Order Cancelled by Customer', "Order {$order['order_number']} cancelled by {$user['name']}. Reason: {$cancelReason}", 'warning', 'admin/order-detail.php?id=' . $orderId);
        json_response(['success' => true, 'message' => 'Order cancelled and inventory restored.']);
    }

    if ($action === 'request_return') {
        if ($order['status'] !== 'Delivered') {
            json_response(['success' => false, 'message' => 'Returns or replacements can only be requested for delivered orders.'], 400);
        }

        $reason = trim((string)($input['reason'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $returnType = in_array($input['return_type'] ?? '', ['return', 'replace', 'refund'], true) ? $input['return_type'] : 'return';
        $condition = in_array($input['product_condition'] ?? '', ['same', 'damaged', 'wrong_item', 'defective'], true) ? $input['product_condition'] : 'same';

        if (strlen($reason) < 3) {
            json_response(['success' => false, 'message' => 'Please enter a reason for your return/replacement request.'], 400);
        }

        $existing = $pdo->prepare("SELECT id FROM returns WHERE order_id = ? AND status != 'Rejected' LIMIT 1");
        $existing->execute([$orderId]);
        if ($existing->fetch()) {
            json_response(['success' => false, 'message' => 'A return or replacement request already exists for this order.'], 400);
        }

        // Upload & verify mandatory product proof image(s)
        $uploadedImages = [];
        if (!empty($_FILES['proof_images']['name'][0])) {
            $files = $_FILES['proof_images'];
            $count = min(5, count($files['name']));
            for ($i = 0; $i < $count; $i++) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $singleFile = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i],
                    ];
                    $path = upload_image($singleFile, 'returns');
                    if ($path) {
                        $uploadedImages[] = $path;
                    }
                }
            }
        } elseif (!empty($_FILES['proof_image']['name'])) {
            $path = upload_image($_FILES['proof_image'], 'returns');
            if ($path) {
                $uploadedImages[] = $path;
            }
        }

        if (empty($uploadedImages)) {
            json_response([
                'success' => false,
                'message' => 'Please upload at least one clear photo of the product to verify whether it is the same item or damaged.',
            ], 400);
        }

        $pdo->prepare(
            'INSERT INTO returns (order_id, user_id, reason, description, return_type, product_condition, verification_status, proof_images_json, refund_amount, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $orderId,
            $user['id'],
            $reason,
            $description ?: null,
            $returnType,
            $condition,
            'Pending',
            json_encode($uploadedImages, JSON_UNESCAPED_UNICODE),
            $order['total_amount'],
            'Requested',
        ]);

        notify_admins(
            'New Return/Replacement Verification Needed',
            "Order {$order['order_number']}: Customer requested {$returnType} ({$condition}) with " . count($uploadedImages) . ' proof photo(s).',
            'warning',
            'admin/returns.php'
        );
        json_response(['success' => true, 'message' => 'Request & verification photo(s) uploaded! Admin will inspect and verify eligibility shortly.']);
    }

    json_response(['success' => false, 'message' => 'Invalid action.'], 400);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
}
