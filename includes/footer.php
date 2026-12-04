<?php
/**
 * Storefront Footer, Toast Container & Confirmation Modal
 */

declare(strict_types=1);

$siteName = get_setting('site_name', 'Roast & Reserve');
$siteTagline = get_setting('site_tagline', 'Small-Batch Artisan Coffee & Brewing Gear');
$siteEmail = get_setting('site_email', 'hello@roastandreserve.local');
$sitePhone = get_setting('site_phone', '+1 (555) 234-8910');
$siteAddress = get_setting('site_address', '742 Roastery Lane, Seattle, WA');
?>
</main>

<footer class="rr-footer pt-5 pb-4 d-none d-lg-block">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <h5 class="brand-font text-white d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-cup-hot-fill text-warning"></i> <?= e($siteName) ?>
                </h5>
                <p class="small opacity-75 mb-3"><?= e($siteTagline) ?></p>
                <p class="small mb-1"><i class="bi bi-geo-alt me-2 text-warning"></i><?= e($siteAddress) ?></p>
                <p class="small mb-1"><i class="bi bi-telephone me-2 text-warning"></i><?= e($sitePhone) ?></p>
                <p class="small mb-0"><i class="bi bi-envelope me-2 text-warning"></i><?= e($siteEmail) ?></p>
            </div>
            <div class="col-6 col-lg-2">
                <h6 class="text-white fw-semibold mb-3">Shop</h6>
                <ul class="list-unstyled small d-flex flex-column gap-2">
                    <li><a href="<?= e(url('shop.php')) ?>">All Products</a></li>
                    <li><a href="<?= e(url('shop.php?sort=bestselling')) ?>">Best Sellers</a></li>
                    <li><a href="<?= e(url('shop.php?featured=1')) ?>">Featured Roasts</a></li>
                    <li><a href="<?= e(url('cart.php')) ?>">Shopping Cart</a></li>
                    <li><a href="<?= e(url('wishlist.php')) ?>">Wishlist</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h6 class="text-white fw-semibold mb-3">Customer Care</h6>
                <ul class="list-unstyled small d-flex flex-column gap-2">
                    <li><a href="<?= e(url('account.php')) ?>">My Account</a></li>
                    <li><a href="<?= e(url('account.php?tab=orders')) ?>">Order History</a></li>
                    <li><a href="<?= e(url('track-order.php')) ?>">Track Order</a></li>
                    <li><a href="<?= e(url('contact.php')) ?>">Contact Us</a></li>
                    <li><a href="<?= e(url('login.php?admin=1')) ?>">Admin Portal</a></li>
                    <li><a href="<?= e(url('login.php?manager=1')) ?>">Manager Portal</a></li>
                </ul>
            </div>
            <div class="col-lg-4">
                <h6 class="text-white fw-semibold mb-2">Fresh Roast Dispatch</h6>
                <p class="small opacity-75 mb-3">Subscribe for roast drops, seasonal micro-lots, and subscriber-only coupons.</p>
                <form id="footerNewsletterForm" class="d-flex gap-2">
                    <input type="email" name="email" class="form-control form-control-sm" placeholder="Enter your email" required>
                    <button type="submit" class="btn btn-caramel btn-sm px-3 text-nowrap">Subscribe</button>
                </form>
            </div>
        </div>
        <hr class="border-secondary my-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center small opacity-75 gap-2">
            <span>&copy; <?= date('Y') ?> <?= e($siteName) ?>. All rights reserved.</span>
            <span>Secure Checkout &bull; Verified Inventory &bull; Real-Time Order Tracking</span>
        </div>
    </div>
</footer>

<!-- Mobile & Tablet Fixed Bottom Navigation -->
<?php
$curPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$botUser = function_exists('current_user') ? current_user() : null;
$botWishCount = function_exists('get_wishlist_product_ids') ? count(get_wishlist_product_ids()) : 0;
$profileUrl = $botUser
    ? (is_manager() ? url('manager/index.php') : (is_admin() ? url('admin/index.php') : url('account.php')))
    : url('login.php');
?>
<nav class="rr-bottom-nav d-lg-none fixed-bottom" aria-label="Mobile Bottom Navigation">
    <a href="<?= e(url('index.php')) ?>" class="rr-bottom-link <?= $curPage === 'index.php' ? 'active' : '' ?>" aria-label="Home" title="Home">
        <i class="bi <?= $curPage === 'index.php' ? 'bi-house-door-fill' : 'bi-house-door' ?>"></i>
    </a>
    <a href="<?= e(url('shop.php')) ?>" class="rr-bottom-link <?= in_array($curPage, ['shop.php', 'product.php'], true) ? 'active' : '' ?>" aria-label="Shop" title="Shop">
        <i class="bi <?= in_array($curPage, ['shop.php', 'product.php'], true) ? 'bi-grid-fill' : 'bi-grid' ?>"></i>
    </a>
    <a href="<?= e(url('wishlist.php')) ?>" class="rr-bottom-link position-relative <?= $curPage === 'wishlist.php' ? 'active' : '' ?>" aria-label="Wishlist" title="Wishlist">
        <span class="position-relative d-inline-block">
            <i class="bi <?= $curPage === 'wishlist.php' ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger js-wishlist-count <?= $botWishCount > 0 ? '' : 'd-none' ?>" style="font-size:0.62rem;"><?= $botWishCount ?></span>
        </span>
    </a>
    <a href="<?= e($profileUrl) ?>" class="rr-bottom-link <?= in_array($curPage, ['account.php', 'login.php', 'register.php', 'admin-register.php'], true) ? 'active' : '' ?>" aria-label="Profile" title="Profile">
        <i class="bi <?= in_array($curPage, ['account.php', 'login.php', 'register.php', 'admin-register.php'], true) ? 'bi-person-fill' : 'bi-person' ?>"></i>
    </a>
</nav>

<!-- Global Toast Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3 rr-toast-wrap" id="rrToastContainer" style="z-index: 1090;"></div>

<!-- Global Confirmation Modal -->
<div class="modal fade" id="rrConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-muted">Are you sure?</div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger js-confirm-ok">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
