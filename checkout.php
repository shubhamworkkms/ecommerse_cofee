<?php
/**
 * Checkout Page — Shipping/Billing Addresses, Coupon, Payment Gateway Selection
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

if (!Database::isDatabaseReady() || !has_admin_account()) {
    redirect('setup.php');
}

$cart = get_cart_summary();
if (empty($cart['items'])) {
    set_flash('warning', 'Your shopping cart is empty. Add items before checking out.');
    redirect('shop.php');
}
if ($cart['has_stock_issues']) {
    set_flash('error', 'Please adjust cart quantities to match available stock.');
    redirect('cart.php');
}

$user = current_user();
$savedAddresses = [];
$defaultAddr = null;
if ($user) {
    $aStmt = db()->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default_shipping DESC, id DESC');
    $aStmt->execute([$user['id']]);
    $savedAddresses = $aStmt->fetchAll();
    $defaultAddr = $savedAddresses[0] ?? null;
}

$codEnabled = get_setting('enable_cod', '1') === '1';
$upiEnabled = get_setting('enable_upi', '1') === '1' && trim(get_setting('upi_id', '')) !== '';
$upiId = get_setting('upi_id', 'roastandreserve@upi');
$upiInstructions = get_setting('upi_instructions', 'Pay via any UPI app and enter your 12-digit UTR / Reference ID.');
$stripeEnabled = get_setting('enable_stripe', '0') === '1' && trim(get_setting('stripe_secret_key', '')) !== '';
$razorpayEnabled = get_setting('enable_razorpay', '0') === '1' && trim(get_setting('razorpay_key_id', '')) !== '' && trim(get_setting('razorpay_key_secret', '')) !== '';

$pageTitle = 'Checkout';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <h1 class="h2 mb-4">Secure Checkout</h1>

    <?php if ($user && (int)($user['is_held'] ?? 0) === 1): ?>
        <div class="alert alert-danger shadow-sm mb-4">
            <i class="bi bi-exclamation-octagon-fill me-2"></i>
            <strong>Checkout Paused — Account On Hold:</strong> <?= e($user['hold_reason'] ?: 'Please contact Support or your Store Manager to release your account hold.') ?>
        </div>
    <?php endif; ?>

    <form id="checkoutForm" novalidate>
        <div class="row g-4">
            <!-- Customer & Address Details -->
            <div class="col-lg-7">
                <div class="rr-card p-4 mb-4">
                    <h2 class="h5 mb-3">1. Contact Information</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name *</label>
                            <input type="text" name="customer_name" class="form-control" required
                                   value="<?= e($defaultAddr['full_name'] ?? ($user['name'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address *</label>
                            <input type="email" name="customer_email" class="form-control" required
                                   value="<?= e($user['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Number *</label>
                            <input type="text" name="customer_phone" class="form-control" required
                                   value="<?= e($defaultAddr['phone'] ?? ($user['phone'] ?? '')) ?>">
                        </div>
                    </div>
                </div>

                <div class="rr-card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">2. Shipping Address</h2>
                        <?php if ($savedAddresses): ?>
                            <select id="savedAddressPicker" class="form-select form-select-sm w-auto">
                                <option value="">Fill from saved address...</option>
                                <?php foreach ($savedAddresses as $addr): ?>
                                    <option value="<?= e(json_encode($addr)) ?>">
                                        <?= e($addr['label']) ?> — <?= e($addr['address_line1']) ?>, <?= e($addr['city']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Street Address *</label>
                            <input type="text" name="ship_line1" class="form-control" required
                                   value="<?= e($defaultAddr['address_line1'] ?? '') ?>" placeholder="House / Street / Apartment">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Address Line 2 (optional)</label>
                            <input type="text" name="ship_line2" class="form-control"
                                   value="<?= e($defaultAddr['address_line2'] ?? '') ?>" placeholder="Suite, landmark, etc.">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">City *</label>
                            <input type="text" name="ship_city" class="form-control" required value="<?= e($defaultAddr['city'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">State / Province *</label>
                            <input type="text" name="ship_state" class="form-control" required value="<?= e($defaultAddr['state'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Postal Code *</label>
                            <input type="text" name="ship_postal" class="form-control" required value="<?= e($defaultAddr['postal_code'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Country *</label>
                            <input type="text" name="ship_country" class="form-control" required value="<?= e($defaultAddr['country'] ?? 'United States') ?>">
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="sameAsShipping" name="same_as_shipping" checked>
                        <label class="form-check-label small fw-semibold" for="sameAsShipping">
                            Billing address is the same as shipping address
                        </label>
                    </div>

                    <div id="billingAddressFields" class="row g-3 mt-2 d-none">
                        <div class="col-12"><h3 class="h6 mb-0">Billing Address</h3></div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Billing Street Address *</label>
                            <input type="text" name="bill_line1" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">City *</label>
                            <input type="text" name="bill_city" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">State *</label>
                            <input type="text" name="bill_state" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Postal Code *</label>
                            <input type="text" name="bill_postal" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Country *</label>
                            <input type="text" name="bill_country" class="form-control" value="United States">
                        </div>
                    </div>
                </div>

                <div class="rr-card p-4 mb-4">
                    <h2 class="h5 mb-3">3. Payment Method</h2>
                    <div class="d-flex flex-column gap-2">
                        <?php if ($codEnabled): ?>
                            <label class="border rounded-3 p-3 d-flex align-items-center gap-3 cursor-pointer">
                                <input class="form-check-input mt-0" type="radio" name="payment_method" value="cod" checked>
                                <div>
                                    <div class="fw-semibold">Cash on Delivery (COD)</div>
                                    <div class="small text-muted">Pay in cash or QR upon delivery at your doorstep.</div>
                                </div>
                            </label>
                        <?php endif; ?>

                        <?php if ($upiEnabled): ?>
                            <div class="border rounded-3 p-3">
                                <label class="d-flex align-items-center gap-3 cursor-pointer mb-0">
                                    <input class="form-check-input mt-0" type="radio" name="payment_method" value="upi" <?= !$codEnabled ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-semibold">UPI / Direct Bank Transfer (GPay, PhonePe, Paytm)</div>
                                        <div class="small text-muted">Pay to UPI ID <code><?= e($upiId) ?></code> and enter your UTR/Transaction ID for verification.</div>
                                    </div>
                                </label>
                                <div id="upiDetailsBox" class="mt-3 pt-2 border-top <?= !$codEnabled ? '' : 'd-none' ?>">
                                    <div class="alert alert-light border small mb-2">
                                        <div><strong>Payee UPI ID:</strong> <code><?= e($upiId) ?></code> &bull; <strong>Amount:</strong> <?= e(format_price($cart['total'])) ?></div>
                                        <div class="text-muted mt-1"><?= e($upiInstructions) ?></div>
                                    </div>
                                    <label class="form-label small fw-semibold">UPI UTR / Transaction Reference Number *</label>
                                    <input type="text" name="payment_reference" id="upiRefInput" class="form-control form-control-sm" placeholder="e.g. 432819472615">
                                </div>
                            </div>
                        <?php endif; ?>

                        <label class="border rounded-3 p-3 d-flex align-items-center justify-content-between gap-3 <?= $stripeEnabled ? '' : 'opacity-50 bg-light' ?>">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="payment_method" value="stripe" <?= $stripeEnabled ? ($codEnabled ? '' : 'checked') : 'disabled' ?>>
                                <div>
                                    <div class="fw-semibold">Credit / Debit Card via Stripe</div>
                                    <div class="small text-muted">Encrypted Stripe Checkout with verified payment confirmation.</div>
                                </div>
                            </div>
                            <?php if (!$stripeEnabled): ?>
                                <span class="badge bg-secondary">Configure keys in Admin</span>
                            <?php endif; ?>
                        </label>

                        <label class="border rounded-3 p-3 d-flex align-items-center justify-content-between gap-3 <?= $razorpayEnabled ? '' : 'opacity-50 bg-light' ?>">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="payment_method" value="razorpay" <?= $razorpayEnabled ? ((!$codEnabled && !$stripeEnabled) ? 'checked' : '') : 'disabled' ?>>
                                <div>
                                    <div class="fw-semibold">Razorpay (Cards, UPI, NetBanking)</div>
                                    <div class="small text-muted">Verified HMAC-SHA256 &amp; server API confirmation.</div>
                                </div>
                            </div>
                            <?php if (!$razorpayEnabled): ?>
                                <span class="badge bg-secondary">Configure keys in Admin</span>
                            <?php endif; ?>
                        </label>
                    </div>

                    <div class="mt-3">
                        <label class="form-label small fw-semibold">Order / Delivery Notes (optional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Grind preference, gate code, delivery instructions..."></textarea>
                    </div>
                </div>
            </div>

            <!-- Order Summary -->
            <div class="col-lg-5">
                <div class="rr-card p-3 p-md-4 checkout-summary-sticky">
                    <h2 class="h5 mb-3">Order Summary</h2>
                    <div class="d-flex flex-column gap-3 mb-3" style="max-height: 290px; overflow-y: auto;">
                        <?php foreach ($cart['items'] as $item): ?>
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e(img_url($item['image_path'])) ?>" alt="" class="rounded" style="width:48px;height:48px;object-fit:cover;">
                                    <div>
                                        <div class="small fw-semibold"><?= e($item['name']) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;">Qty: <?= (int)$item['quantity'] ?> &times; <?= e(format_price($item['unit_price'])) ?></div>
                                    </div>
                                </div>
                                <span class="small fw-bold"><?= e(format_price($item['line_total'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Inline Coupon on Checkout -->
                    <div class="mb-3">
                        <?php if ($cart['coupon']): ?>
                            <div class="d-flex justify-content-between align-items-center bg-success-subtle text-success-emphasis px-3 py-2 rounded small">
                                <span>Coupon <strong><?= e($cart['coupon']['code']) ?></strong> active</span>
                                <button type="button" id="checkoutRemoveCoupon" class="btn btn-link btn-sm text-danger p-0">Remove</button>
                            </div>
                        <?php else: ?>
                            <div class="input-group input-group-sm">
                                <input type="text" id="checkoutCouponInput" class="form-control text-uppercase" placeholder="Promo code">
                                <button type="button" id="checkoutApplyCoupon" class="btn btn-outline-coffee">Apply</button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-column gap-2 small border-top pt-3 mb-4">
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Subtotal</span>
                            <span class="fw-semibold"><?= e(format_price($cart['subtotal'])) ?></span>
                        </div>
                        <?php if ($cart['coupon_discount'] > 0): ?>
                            <div class="d-flex justify-content-between text-success">
                                <span>Coupon Discount</span>
                                <span>-<?= e(format_price($cart['coupon_discount'])) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Shipping</span>
                            <span><?= $cart['shipping_amount'] > 0 ? e(format_price($cart['shipping_amount'])) : '<span class="text-success fw-semibold">FREE</span>' ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted"><?= e($cart['tax_label']) ?> (<?= e((string)$cart['tax_rate']) ?>%)</span>
                            <span><?= e(format_price($cart['tax_amount'])) ?></span>
                        </div>
                        <hr class="my-1">
                        <div class="d-flex justify-content-between fs-5 fw-bold">
                            <span>Total</span>
                            <span><?= e(format_price($cart['total'])) ?></span>
                        </div>
                    </div>

                    <button type="submit" id="placeOrderBtn" class="btn btn-coffee btn-lg w-100">
                        <i class="bi bi-lock-fill me-2"></i>Complete Order
                    </button>
                    <div class="text-center text-muted mt-2" style="font-size:0.75rem;">
                        Online payments require verified gateway confirmation before marking paid.
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<?php if ($razorpayEnabled): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const sameCheck = document.getElementById('sameAsShipping');
    const billFields = document.getElementById('billingAddressFields');
    if (sameCheck) {
        sameCheck.addEventListener('change', () => {
            billFields.classList.toggle('d-none', sameCheck.checked);
        });
    }

    const picker = document.getElementById('savedAddressPicker');
    if (picker) {
        picker.addEventListener('change', () => {
            if (!picker.value) return;
            const addr = JSON.parse(picker.value);
            const setVal = (name, val) => {
                const el = document.querySelector(`[name="${name}"]`);
                if (el && val !== undefined) el.value = val || '';
            };
            setVal('customer_name', addr.full_name);
            setVal('customer_phone', addr.phone);
            setVal('ship_line1', addr.address_line1);
            setVal('ship_line2', addr.address_line2);
            setVal('ship_city', addr.city);
            setVal('ship_state', addr.state);
            setVal('ship_postal', addr.postal_code);
            setVal('ship_country', addr.country);
        });
    }

    const applyCouponBtn = document.getElementById('checkoutApplyCoupon');
    if (applyCouponBtn) {
        applyCouponBtn.addEventListener('click', async () => {
            const code = document.getElementById('checkoutCouponInput').value.trim();
            const res = await RR.api('api/cart.php', { body: { action: 'apply_coupon', code } });
            if (res.success) {
                RR.toast(res.message, 'success');
                setTimeout(() => window.location.reload(), 400);
            } else {
                RR.toast(res.message || 'Invalid coupon.', 'error');
            }
        });
    }
    const rmCouponBtn = document.getElementById('checkoutRemoveCoupon');
    if (rmCouponBtn) {
        rmCouponBtn.addEventListener('click', async () => {
            await RR.api('api/cart.php', { body: { action: 'remove_coupon' } });
            window.location.reload();
        });
    }

    const form = document.getElementById('checkoutForm');
    const submitBtn = document.getElementById('placeOrderBtn');
    const upiBox = document.getElementById('upiDetailsBox');
    if (upiBox) {
        document.querySelectorAll('input[name="payment_method"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                upiBox.classList.toggle('d-none', radio.value !== 'upi' || !radio.checked);
            });
        });
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        const payload = Object.fromEntries(fd.entries());
        payload.same_as_shipping = sameCheck.checked ? 1 : 0;

        const method = payload.payment_method;
        if (!method) {
            RR.toast('Please select an available payment method.', 'error');
            return;
        }

        const actionMap = {
            cod: 'place_cod',
            upi: 'place_upi',
            stripe: 'init_stripe',
            razorpay: 'init_razorpay',
        };
        payload.action = actionMap[method] || 'place_cod';

        RR.setButtonLoading(submitBtn, true, 'Processing...');
        try {
            const res = await RR.api('api/payment.php', { body: payload });
            if (!res.success) {
                RR.toast(res.message || 'Checkout validation failed.', 'error');
                RR.setButtonLoading(submitBtn, false);
                return;
            }

            if (method === 'cod' || method === 'upi') {
                window.location.href = RR.url('order-confirmation.php?order=' + encodeURIComponent(res.order_number));
                return;
            }

            if (method === 'stripe' && res.checkout_url) {
                window.location.href = res.checkout_url;
                return;
            }

            if (method === 'razorpay' && res.razorpay_order_id) {
                const options = {
                    key: res.key_id,
                    amount: res.amount_paise,
                    currency: res.currency,
                    name: <?= json_encode(get_setting('site_name', 'Roast & Reserve')) ?>,
                    description: 'Order ' + res.order_number,
                    order_id: res.razorpay_order_id,
                    prefill: {
                        name: payload.customer_name,
                        email: payload.customer_email,
                        contact: payload.customer_phone
                    },
                    handler: async function (response) {
                        const verifyRes = await RR.api('api/payment.php', {
                            body: {
                                action: 'verify_razorpay',
                                order_number: res.order_number,
                                razorpay_order_id: response.razorpay_order_id,
                                razorpay_payment_id: response.razorpay_payment_id,
                                razorpay_signature: response.razorpay_signature
                            }
                        });
                        if (verifyRes.success) {
                            window.location.href = RR.url('order-confirmation.php?order=' + encodeURIComponent(res.order_number));
                        } else {
                            RR.toast(verifyRes.message || 'Payment verification failed.', 'error');
                            RR.setButtonLoading(submitBtn, false);
                        }
                    },
                    modal: {
                        ondismiss: function () {
                            RR.toast('Payment window closed. Your order remains pending payment.', 'warning');
                            window.location.href = RR.url('order-confirmation.php?order=' + encodeURIComponent(res.order_number));
                        }
                    }
                };
                const rzp = new Razorpay(options);
                rzp.open();
            }
        } catch (err) {
            RR.toast('Network error during checkout.', 'error');
            RR.setButtonLoading(submitBtn, false);
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
