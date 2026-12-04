<?php
/**
 * Shopping Cart Page — Live AJAX Updates, Coupons, Totals
 */

declare(strict_types=1);

$pageTitle = 'Shopping Cart';
require_once __DIR__ . '/includes/header.php';

$cart = get_cart_summary();
$currencySymbol = get_setting('currency_symbol', '$');
?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h2 mb-0">Shopping Cart</h1>
        <a href="<?= e(url('shop.php')) ?>" class="btn btn-outline-coffee btn-sm"><i class="bi bi-arrow-left me-1"></i>Continue Shopping</a>
    </div>

    <div id="cartContentWrapper">
        <?php if (empty($cart['items'])): ?>
            <div class="rr-card p-5 text-center">
                <i class="bi bi-bag-x fs-1 text-muted"></i>
                <h2 class="h4 mt-3">Your cart is empty</h2>
                <p class="text-muted small mb-4">Explore our freshly roasted single-origin beans and brewing tools.</p>
                <a href="<?= e(url('shop.php')) ?>" class="btn btn-coffee px-4">Browse Catalog</a>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <?php if ($cart['has_stock_issues']): ?>
                        <div class="alert alert-danger small mb-3">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            One or more items in your cart exceed current available stock. Please adjust quantities before checkout.
                        </div>
                    <?php endif; ?>

                    <div class="rr-card overflow-hidden">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Product</th>
                                        <th class="text-center">Price</th>
                                        <th class="text-center" style="width:150px;">Quantity</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cart['items'] as $item): ?>
                                        <tr data-product-id="<?= (int)$item['product_id'] ?>">
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    <img src="<?= e(img_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>" class="rounded" style="width:64px;height:64px;object-fit:cover;">
                                                    <div>
                                                        <a href="<?= e(url('product.php?slug=' . urlencode($item['slug']))) ?>" class="fw-semibold text-dark text-decoration-none">
                                                            <?= e($item['name']) ?>
                                                        </a>
                                                        <div class="small text-muted">SKU: <?= e($item['sku']) ?></div>
                                                        <?php if (!$item['in_stock']): ?>
                                                            <div class="badge bg-danger">Only <?= (int)$item['stock_qty'] ?> in stock</div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <div class="fw-semibold"><?= e(format_price($item['unit_price'])) ?></div>
                                                <?php if ($item['original_price'] > $item['unit_price']): ?>
                                                    <div class="small text-muted text-decoration-line-through"><?= e(format_price($item['original_price'])) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="input-group input-group-sm mx-auto" style="width:120px;">
                                                    <button class="btn btn-outline-secondary js-qty-step" type="button" data-delta="-1">-</button>
                                                    <input type="number" class="form-control text-center js-qty-input" value="<?= (int)$item['quantity'] ?>" min="1" max="<?= max(1, (int)$item['stock_qty']) ?>">
                                                    <button class="btn btn-outline-secondary js-qty-step" type="button" data-delta="1">+</button>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold js-line-total"><?= e(format_price($item['line_total'])) ?></td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-link text-danger p-1 js-remove-item" title="Remove">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Summary -->
                <div class="col-lg-4">
                    <div class="rr-card p-4">
                        <h2 class="h5 mb-3">Order Summary</h2>

                        <!-- Coupon Form -->
                        <div class="mb-3">
                            <?php if ($cart['coupon']): ?>
                                <div class="d-flex justify-content-between align-items-center bg-success-subtle text-success-emphasis px-3 py-2 rounded border border-success-subtle small">
                                    <span><i class="bi bi-tag-fill me-1"></i><strong><?= e($cart['coupon']['code']) ?></strong> applied</span>
                                    <button type="button" id="removeCouponBtn" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Remove</button>
                                </div>
                            <?php else: ?>
                                <form id="cartCouponForm" class="input-group input-group-sm">
                                    <input type="text" id="couponCodeInput" class="form-control text-uppercase" placeholder="Coupon code (e.g. WELCOME15)" required>
                                    <button type="submit" class="btn btn-outline-coffee">Apply</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <?php
                        $freeThresh = $cart['free_shipping_threshold'];
                        $remainingForFree = max(0, $freeThresh - ($cart['subtotal'] - $cart['coupon_discount']));
                        ?>
                        <?php if ($freeThresh > 0): ?>
                            <div class="alert <?= $remainingForFree <= 0 ? 'alert-success' : 'alert-warning' ?> py-2 px-3 small mb-3">
                                <?php if ($remainingForFree <= 0): ?>
                                    <i class="bi bi-check-circle-fill me-1"></i>You unlocked <strong>FREE shipping</strong>!
                                <?php else: ?>
                                    <i class="bi bi-truck me-1"></i>Add <strong><?= e(format_price($remainingForFree)) ?></strong> more for free shipping!
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex flex-column gap-2 small mb-3">
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Subtotal (<span id="sumItemCount"><?= (int)$cart['item_count'] ?></span> items)</span>
                                <span class="fw-semibold" id="sumSubtotal"><?= e(format_price($cart['subtotal'])) ?></span>
                            </div>
                            <?php if ($cart['product_discount_total'] > 0): ?>
                                <div class="d-flex justify-content-between text-success">
                                    <span>Product Savings</span>
                                    <span>-<?= e(format_price($cart['product_discount_total'])) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between text-success <?= $cart['coupon_discount'] > 0 ? '' : 'd-none' ?>" id="sumCouponRow">
                                <span>Coupon Discount</span>
                                <span id="sumCoupon">-<?= e(format_price($cart['coupon_discount'])) ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Shipping</span>
                                <span id="sumShipping"><?= $cart['shipping_amount'] > 0 ? e(format_price($cart['shipping_amount'])) : '<span class="text-success fw-semibold">FREE</span>' ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted"><?= e($cart['tax_label']) ?> (<?= e((string)$cart['tax_rate']) ?>%)</span>
                                <span id="sumTax"><?= e(format_price($cart['tax_amount'])) ?></span>
                            </div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between fs-5 fw-bold">
                                <span>Estimated Total</span>
                                <span id="sumTotal"><?= e(format_price($cart['total'])) ?></span>
                            </div>
                        </div>

                        <div class="d-grid">
                            <a href="<?= e(url('checkout.php')) ?>" class="btn btn-coffee btn-lg <?= $cart['has_stock_issues'] ? 'disabled' : '' ?>">
                                Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const wrapper = document.getElementById('cartContentWrapper');
    if (!wrapper) return;

    async function updateQty(productId, qty) {
        const res = await RR.api('api/cart.php', {
            body: { action: 'update', product_id: Number(productId), quantity: Number(qty) }
        });
        if (res.success) {
            RR.toast(res.message, 'success');
            window.location.reload();
        } else {
            RR.toast(res.message || 'Could not update quantity.', 'error');
        }
    }

    wrapper.addEventListener('click', async (e) => {
        const stepBtn = e.target.closest('.js-qty-step');
        if (stepBtn) {
            const row = stepBtn.closest('tr');
            const input = row.querySelector('.js-qty-input');
            const nextVal = Math.max(1, parseInt(input.value || '1', 10) + parseInt(stepBtn.dataset.delta, 10));
            input.value = nextVal;
            await updateQty(row.dataset.productId, nextVal);
        }

        const rmBtn = e.target.closest('.js-remove-item');
        if (rmBtn) {
            const ok = await RR.confirmDialog('Remove Item', 'Remove this product from your shopping cart?');
            if (!ok) return;
            const row = rmBtn.closest('tr');
            const res = await RR.api('api/cart.php', {
                body: { action: 'remove', product_id: Number(row.dataset.productId) }
            });
            if (res.success) {
                window.location.reload();
            } else {
                RR.toast(res.message || 'Could not remove item.', 'error');
            }
        }
    });

    wrapper.querySelectorAll('.js-qty-input').forEach((input) => {
        input.addEventListener('change', () => {
            const row = input.closest('tr');
            const qty = Math.max(1, parseInt(input.value || '1', 10));
            updateQty(row.dataset.productId, qty);
        });
    });

    const couponForm = document.getElementById('cartCouponForm');
    if (couponForm) {
        couponForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const code = document.getElementById('couponCodeInput').value.trim();
            const res = await RR.api('api/cart.php', { body: { action: 'apply_coupon', code } });
            if (res.success) {
                RR.toast(res.message, 'success');
                setTimeout(() => window.location.reload(), 400);
            } else {
                RR.toast(res.message || 'Invalid coupon.', 'error');
            }
        });
    }

    const rmCouponBtn = document.getElementById('removeCouponBtn');
    if (rmCouponBtn) {
        rmCouponBtn.addEventListener('click', async () => {
            const res = await RR.api('api/cart.php', { body: { action: 'remove_coupon' } });
            if (res.success) {
                window.location.reload();
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
