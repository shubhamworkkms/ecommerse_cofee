<?php
/**
 * Checkout & Payment Verification API (COD, Stripe, Razorpay)
 * Enforces real gateway verification before marking online payments as paid.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';

// Stripe Checkout Return Callback (GET)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'stripe_return') {
    $sessionId = trim($_GET['session_id'] ?? '');
    $orderNumber = trim($_GET['order'] ?? '');

    if ($sessionId === '' || $orderNumber === '') {
        set_flash('error', 'Missing Stripe session details.');
        redirect('checkout.php');
    }

    $stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
    $stmt->execute([$orderNumber]);
    $order = $stmt->fetch();
    if (!$order) {
        set_flash('error', 'Order not found.');
        redirect('shop.php');
    }

    try {
        $session = stripe_api_request('GET', 'checkout/sessions/' . rawurlencode($sessionId));
        $metaOrder = $session['metadata']['order_number'] ?? '';
        $amountTotal = (int)($session['amount_total'] ?? 0);
        $expectedCents = (int)round((float)$order['total_amount'] * 100);

        if (
            ($session['payment_status'] ?? '') === 'paid' &&
            $metaOrder === $order['order_number'] &&
            abs($amountTotal - $expectedCents) <= 2
        ) {
            mark_order_payment_verified(
                (int)$order['id'],
                'stripe',
                (string)($session['payment_intent'] ?? $sessionId),
                $sessionId,
                null,
                json_encode($session)
            );
            set_flash('success', 'Stripe payment verified! Order ' . $order['order_number'] . ' confirmed.');
        } else {
            set_flash('warning', 'Payment has not been confirmed by Stripe yet.');
        }
    } catch (Throwable $e) {
        set_flash('error', 'Stripe verification error: ' . $e->getMessage());
    }

    redirect('order-confirmation.php?order=' . urlencode($orderNumber));
}

require_csrf();
$input = array_merge($_POST, get_json_input());
$action = $input['action'] ?? '';

function validate_checkout_payload(array $input): array
{
    $name = trim((string)($input['customer_name'] ?? ''));
    $email = trim((string)($input['customer_email'] ?? ''));
    $phone = trim((string)($input['customer_phone'] ?? ''));
    $shipLine1 = trim((string)($input['ship_line1'] ?? ''));
    $shipLine2 = trim((string)($input['ship_line2'] ?? ''));
    $shipCity = trim((string)($input['ship_city'] ?? ''));
    $shipState = trim((string)($input['ship_state'] ?? ''));
    $shipPostal = trim((string)($input['ship_postal'] ?? ''));
    $shipCountry = trim((string)($input['ship_country'] ?? ''));

    if (strlen($name) < 2) throw new InvalidArgumentException('Please enter your full name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Please enter a valid email address.');
    if (strlen($phone) < 6) throw new InvalidArgumentException('Please enter a valid contact number.');
    if ($shipLine1 === '' || $shipCity === '' || $shipState === '' || $shipPostal === '' || $shipCountry === '') {
        throw new InvalidArgumentException('Please complete all required shipping address fields.');
    }

    $shippingAddr = [
        'full_name' => $name,
        'phone' => $phone,
        'line1' => $shipLine1,
        'line2' => $shipLine2,
        'city' => $shipCity,
        'state' => $shipState,
        'postal_code' => $shipPostal,
        'country' => $shipCountry,
    ];

    $sameAsShipping = (int)($input['same_as_shipping'] ?? 1) === 1;
    if ($sameAsShipping) {
        $billingAddr = $shippingAddr;
    } else {
        $billLine1 = trim((string)($input['bill_line1'] ?? ''));
        $billCity = trim((string)($input['bill_city'] ?? ''));
        $billState = trim((string)($input['bill_state'] ?? ''));
        $billPostal = trim((string)($input['bill_postal'] ?? ''));
        $billCountry = trim((string)($input['bill_country'] ?? ''));
        if ($billLine1 === '' || $billCity === '' || $billState === '' || $billPostal === '' || $billCountry === '') {
            throw new InvalidArgumentException('Please complete all required billing address fields.');
        }
        $billingAddr = [
            'full_name' => $name,
            'phone' => $phone,
            'line1' => $billLine1,
            'line2' => '',
            'city' => $billCity,
            'state' => $billState,
            'postal_code' => $billPostal,
            'country' => $billCountry,
        ];
    }

    return [
        'customer_name' => $name,
        'customer_email' => strtolower($email),
        'customer_phone' => $phone,
        'shipping_address' => $shippingAddr,
        'billing_address' => $billingAddr,
        'notes' => trim((string)($input['notes'] ?? '')),
    ];
}

try {
    $user = current_user();
    if ($user && (int)($user['is_held'] ?? 0) === 1 && in_array($action, ['place_cod', 'place_upi', 'init_stripe', 'init_razorpay'], true)) {
        json_response([
            'success' => false,
            'message' => 'Your account is currently On Hold (' . ($user['hold_reason'] ?: 'contact support') . '). New orders are temporarily paused.',
        ], 403);
    }

    if ($action === 'place_cod') {
        if (get_setting('enable_cod', '1') !== '1') {
            json_response(['success' => false, 'message' => 'Cash on Delivery is currently disabled.'], 400);
        }
        $payload = validate_checkout_payload($input);
        $payload['payment_method'] = 'cod';
        $order = create_order_from_cart($payload, $user);
        json_response([
            'success' => true,
            'order_number' => $order['order_number'],
            'message' => 'Order placed successfully!',
        ]);
    }

    if ($action === 'place_upi') {
        if (get_setting('enable_upi', '1') !== '1') {
            json_response(['success' => false, 'message' => 'UPI / Bank Transfer is currently disabled.'], 400);
        }
        $ref = trim((string)($input['payment_reference'] ?? ''));
        if (strlen($ref) < 6) {
            json_response(['success' => false, 'message' => 'Please enter your valid UPI UTR / Transaction Reference ID (at least 6 characters).'], 400);
        }
        $payload = validate_checkout_payload($input);
        $payload['payment_method'] = 'upi';
        $payload['payment_reference'] = $ref;
        $order = create_order_from_cart($payload, $user);
        json_response([
            'success' => true,
            'order_number' => $order['order_number'],
            'message' => 'Order placed! Our team will verify your UPI transaction reference shortly.',
        ]);
    }

    if ($action === 'init_stripe') {
        if (get_setting('enable_stripe', '0') !== '1' || trim(get_setting('stripe_secret_key', '')) === '') {
            json_response(['success' => false, 'message' => 'Stripe gateway is not configured in Admin Settings.'], 400);
        }
        $payload = validate_checkout_payload($input);
        $payload['payment_method'] = 'stripe';
        $order = create_order_from_cart($payload, $user);

        $amountCents = (int)round((float)$order['total_amount'] * 100);
        $currency = strtolower($order['currency'] ?: 'usd');
        $successUrl = url('api/payment.php?action=stripe_return&order=' . urlencode($order['order_number']) . '&session_id={CHECKOUT_SESSION_ID}');
        $cancelUrl = url('order-confirmation.php?order=' . urlencode($order['order_number']) . '&cancelled=1');

        $session = stripe_api_request('POST', 'checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'customer_email' => $order['customer_email'],
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][product_data][name]' => get_setting('site_name', 'Roast & Reserve') . ' Order ' . $order['order_number'],
            'line_items[0][price_data][unit_amount]' => $amountCents,
            'line_items[0][quantity]' => 1,
            'metadata[order_number]' => $order['order_number'],
            'metadata[order_id]' => $order['id'],
        ]);

        db()->prepare('UPDATE payments SET gateway_order_id = ? WHERE order_id = ?')
            ->execute([$session['id'], $order['id']]);

        json_response([
            'success' => true,
            'order_number' => $order['order_number'],
            'checkout_url' => $session['url'],
        ]);
    }

    if ($action === 'init_razorpay') {
        $keyId = trim(get_setting('razorpay_key_id', ''));
        $keySecret = trim(get_setting('razorpay_key_secret', ''));
        if (get_setting('enable_razorpay', '0') !== '1' || $keyId === '' || $keySecret === '') {
            json_response(['success' => false, 'message' => 'Razorpay gateway is not configured in Admin Settings.'], 400);
        }
        $payload = validate_checkout_payload($input);
        $payload['payment_method'] = 'razorpay';
        $order = create_order_from_cart($payload, $user);

        $amountSubunits = (int)round((float)$order['total_amount'] * 100);
        $currency = strtoupper($order['currency'] ?: 'INR');

        $rzpOrder = razorpay_api_request('POST', 'orders', [
            'amount' => $amountSubunits,
            'currency' => $currency,
            'receipt' => $order['order_number'],
            'notes' => ['order_number' => $order['order_number']],
        ]);

        db()->prepare('UPDATE payments SET gateway_order_id = ? WHERE order_id = ?')
            ->execute([$rzpOrder['id'], $order['id']]);

        json_response([
            'success' => true,
            'order_number' => $order['order_number'],
            'key_id' => $keyId,
            'razorpay_order_id' => $rzpOrder['id'],
            'amount_paise' => $amountSubunits,
            'currency' => $currency,
        ]);
    }

    if ($action === 'verify_razorpay') {
        $orderNumber = trim((string)($input['order_number'] ?? ''));
        $rzpOrderId = trim((string)($input['razorpay_order_id'] ?? ''));
        $rzpPaymentId = trim((string)($input['razorpay_payment_id'] ?? ''));
        $rzpSignature = trim((string)($input['razorpay_signature'] ?? ''));

        $stmt = db()->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
        $stmt->execute([$orderNumber]);
        $order = $stmt->fetch();
        if (!$order) {
            json_response(['success' => false, 'message' => 'Order not found.'], 404);
        }

        $pStmt = db()->prepare('SELECT gateway_order_id FROM payments WHERE order_id = ? LIMIT 1');
        $pStmt->execute([$order['id']]);
        $expectedRzpOrderId = (string)$pStmt->fetchColumn();

        $keySecret = trim(get_setting('razorpay_key_secret', ''));
        if ($keySecret === '' || $expectedRzpOrderId === '' || $expectedRzpOrderId !== $rzpOrderId) {
            json_response(['success' => false, 'message' => 'Payment order mismatch.'], 400);
        }

        $expectedSignature = hash_hmac('sha256', $rzpOrderId . '|' . $rzpPaymentId, $keySecret);
        if (!hash_equals($expectedSignature, $rzpSignature)) {
            db()->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?")->execute([$order['id']]);
            db()->prepare("UPDATE payments SET status = 'failed' WHERE order_id = ?")->execute([$order['id']]);
            json_response(['success' => false, 'message' => 'Razorpay cryptographic signature verification failed.'], 400);
        }

        // Verify payment directly with Razorpay Payments API
        $rzpPayment = razorpay_api_request('GET', 'payments/' . rawurlencode($rzpPaymentId));
        if (!in_array($rzpPayment['status'] ?? '', ['captured', 'authorized'], true)) {
            json_response(['success' => false, 'message' => 'Payment is not captured/authorized on Razorpay.'], 400);
        }

        mark_order_payment_verified(
            (int)$order['id'],
            'razorpay',
            $rzpPaymentId,
            $rzpOrderId,
            $rzpSignature,
            json_encode($rzpPayment)
        );

        json_response(['success' => true, 'message' => 'Razorpay payment verified and confirmed!']);
    }

    json_response(['success' => false, 'message' => 'Unknown payment action.'], 400);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
}
