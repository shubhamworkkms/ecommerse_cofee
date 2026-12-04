<?php
/**
 * Admin Settings — Website, Shipping, Tax, Payment Gateways & Email
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();

if (is_post()) {
    require_csrf();
    $fields = [
        'site_name' => ['general', trim($_POST['site_name'] ?? 'Roast & Reserve')],
        'site_tagline' => ['general', trim($_POST['site_tagline'] ?? '')],
        'site_email' => ['general', trim($_POST['site_email'] ?? '')],
        'site_phone' => ['general', trim($_POST['site_phone'] ?? '')],
        'site_address' => ['general', trim($_POST['site_address'] ?? '')],
        'currency_code' => ['general', strtoupper(trim($_POST['currency_code'] ?? 'USD'))],
        'currency_symbol' => ['general', trim($_POST['currency_symbol'] ?? '$')],
        'low_stock_threshold' => ['general', (string)max(1, (int)($_POST['low_stock_threshold'] ?? 10))],

        'shipping_flat_rate' => ['shipping', (string)max(0, (float)($_POST['shipping_flat_rate'] ?? 6.99))],
        'free_shipping_threshold' => ['shipping', (string)max(0, (float)($_POST['free_shipping_threshold'] ?? 60))],

        'tax_label' => ['tax', trim($_POST['tax_label'] ?? 'Sales Tax')],
        'tax_rate' => ['tax', (string)max(0, (float)($_POST['tax_rate'] ?? 8.5))],

        'enable_cod' => ['payment', isset($_POST['enable_cod']) ? '1' : '0'],
        'enable_upi' => ['payment', isset($_POST['enable_upi']) ? '1' : '0'],
        'upi_id' => ['payment', trim($_POST['upi_id'] ?? '')],
        'upi_instructions' => ['payment', trim($_POST['upi_instructions'] ?? '')],
        'enable_stripe' => ['payment', isset($_POST['enable_stripe']) ? '1' : '0'],
        'stripe_publishable_key' => ['payment', trim($_POST['stripe_publishable_key'] ?? '')],
        'stripe_secret_key' => ['payment', trim($_POST['stripe_secret_key'] ?? '')],
        'enable_razorpay' => ['payment', isset($_POST['enable_razorpay']) ? '1' : '0'],
        'razorpay_key_id' => ['payment', trim($_POST['razorpay_key_id'] ?? '')],
        'razorpay_key_secret' => ['payment', trim($_POST['razorpay_key_secret'] ?? '')],

        'mail_from_name' => ['email', trim($_POST['mail_from_name'] ?? 'Roast & Reserve')],
        'mail_from_email' => ['email', trim($_POST['mail_from_email'] ?? 'no-reply@roastandreserve.local')],
        'enable_php_mail' => ['email', isset($_POST['enable_php_mail']) ? '1' : '0'],
        'enable_twofactor' => ['email', isset($_POST['enable_twofactor']) ? '1' : '0'],
        'twofactor_api_key' => ['email', trim($_POST['twofactor_api_key'] ?? '')],
        'twofactor_template' => ['email', trim($_POST['twofactor_template'] ?? 'OTP1')],
        'enable_smtp' => ['email', isset($_POST['enable_smtp']) ? '1' : '0'],
        'smtp_host' => ['email', trim($_POST['smtp_host'] ?? 'smtp-relay.brevo.com')],
        'smtp_port' => ['email', (string)max(1, (int)($_POST['smtp_port'] ?? 587))],
        'smtp_encryption' => ['email', in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_encryption'] : 'tls'],
        'smtp_username' => ['email', trim($_POST['smtp_username'] ?? '')],
        'smtp_password' => ['email', trim($_POST['smtp_password'] ?? '')],
        'email_otp_api_key' => ['email', trim($_POST['email_otp_api_key'] ?? '')],
        'emailjs_service_id' => ['email', trim($_POST['emailjs_service_id'] ?? '')],
        'emailjs_template_id' => ['email', trim($_POST['emailjs_template_id'] ?? '')],
        'emailjs_private_key' => ['email', trim($_POST['emailjs_private_key'] ?? '')],
        'twilio_sid' => ['email', trim($_POST['twilio_sid'] ?? '')],
        'twilio_token' => ['email', trim($_POST['twilio_token'] ?? '')],
        'twilio_from' => ['email', trim($_POST['twilio_from'] ?? '')],
    ];

    foreach ($fields as $key => [$group, $val]) {
        set_setting($key, $val, $group);
    }

    set_flash('success', 'All store settings saved successfully.');
    redirect('admin/settings.php');
}

$s = get_all_settings();
$adminTitle = 'Store Settings';
require_once __DIR__ . '/includes/layout_top.php';
?>
<form method="post">
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="admin-card p-4 mb-4">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-shop me-2"></i>Website &amp; Storefront Settings</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Store Name</label>
                        <input type="text" name="site_name" class="form-control form-control-sm" value="<?= e($s['site_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tagline</label>
                        <input type="text" name="site_tagline" class="form-control form-control-sm" value="<?= e($s['site_tagline']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Support Email</label>
                        <input type="email" name="site_email" class="form-control form-control-sm" value="<?= e($s['site_email']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Support Phone</label>
                        <input type="text" name="site_phone" class="form-control form-control-sm" value="<?= e($s['site_phone']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Store Address</label>
                        <input type="text" name="site_address" class="form-control form-control-sm" value="<?= e($s['site_address']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Currency Code</label>
                        <input type="text" name="currency_code" class="form-control form-control-sm" value="<?= e($s['currency_code']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Currency Symbol</label>
                        <input type="text" name="currency_symbol" class="form-control form-control-sm" value="<?= e($s['currency_symbol']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Default Low-Stock Alert</label>
                        <input type="number" min="1" name="low_stock_threshold" class="form-control form-control-sm" value="<?= e($s['low_stock_threshold']) ?>">
                    </div>
                </div>
            </div>

            <div class="admin-card p-4">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-truck me-2"></i>Shipping &amp; Tax Settings</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Flat Shipping Rate</label>
                        <input type="number" step="0.01" min="0" name="shipping_flat_rate" class="form-control form-control-sm" value="<?= e($s['shipping_flat_rate']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Free Shipping Threshold (0 = disabled)</label>
                        <input type="number" step="0.01" min="0" name="free_shipping_threshold" class="form-control form-control-sm" value="<?= e($s['free_shipping_threshold']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tax Label</label>
                        <input type="text" name="tax_label" class="form-control form-control-sm" value="<?= e($s['tax_label']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tax Rate (%)</label>
                        <input type="number" step="0.01" min="0" name="tax_rate" class="form-control form-control-sm" value="<?= e($s['tax_rate']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="admin-card p-4 mb-4">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-credit-card me-2"></i>Payment Gateway Settings</h2>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="enable_cod" id="setCod" <?= $s['enable_cod'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="setCod">Enable Cash on Delivery (COD)</label>
                </div>

                <hr>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="enable_upi" id="setUpi" <?= $s['enable_upi'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="setUpi">Enable UPI / Direct Bank Transfer (UTR Verification)</label>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small">Merchant UPI ID</label>
                        <input type="text" name="upi_id" class="form-control form-control-sm" value="<?= e($s['upi_id']) ?>" placeholder="merchant@upi">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small">UPI Instructions</label>
                        <input type="text" name="upi_instructions" class="form-control form-control-sm" value="<?= e($s['upi_instructions']) ?>">
                    </div>
                </div>

                <hr>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="enable_stripe" id="setStripe" <?= $s['enable_stripe'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="setStripe">Enable Stripe Checkout</label>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Stripe Publishable Key</label>
                        <input type="text" name="stripe_publishable_key" class="form-control form-control-sm" value="<?= e($s['stripe_publishable_key']) ?>" placeholder="pk_test_...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Stripe Secret Key</label>
                        <input type="password" name="stripe_secret_key" class="form-control form-control-sm" value="<?= e($s['stripe_secret_key']) ?>" placeholder="sk_test_...">
                    </div>
                </div>

                <hr>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="enable_razorpay" id="setRzp" <?= $s['enable_razorpay'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="setRzp">Enable Razorpay Checkout</label>
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small">Razorpay Key ID</label>
                        <input type="text" name="razorpay_key_id" class="form-control form-control-sm" value="<?= e($s['razorpay_key_id']) ?>" placeholder="rzp_test_...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Razorpay Key Secret</label>
                        <input type="password" name="razorpay_key_secret" class="form-control form-control-sm" value="<?= e($s['razorpay_key_secret']) ?>">
                    </div>
                </div>
            </div>

            <div class="admin-card p-4 mb-4">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-envelope me-2"></i>Email Notification Settings</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">From Name</label>
                        <input type="text" name="mail_from_name" class="form-control form-control-sm" value="<?= e($s['mail_from_name']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">From Email</label>
                        <input type="email" name="mail_from_email" class="form-control form-control-sm" value="<?= e($s['mail_from_email']) ?>">
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="enable_php_mail" id="setMail" <?= $s['enable_php_mail'] === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="setMail">Send real emails via PHP <code>mail()</code> (emails are always recorded in Email Logs)</label>
                        </div>
                    </div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold">2Factor.in Mobile Text SMS OTP API (Send OTP &amp; Verify OTP)</div></div>
                    <div class="col-12">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="enable_twofactor" id="setTwoFactor" <?= ($s['enable_twofactor'] ?? '0') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setTwoFactor">Enable 2Factor.in Mobile SMS OTP (<code>AUTOGEN</code> + <code>VERIFY</code>)</label>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small">2Factor API Key</label>
                        <input type="text" name="twofactor_api_key" class="form-control form-control-sm" value="<?= e($s['twofactor_api_key'] ?? '') ?>">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">SMS Template Name (Forces Text SMS instead of Voice Call)</label>
                        <input type="text" name="twofactor_template" class="form-control form-control-sm" value="<?= e($s['twofactor_template'] ?? 'OTP1') ?>" placeholder="OTP1">
                        <div class="form-text">Approved DLT/OTP SMS template in 2Factor dashboard (e.g. <code>OTP1</code>).</div>
                    </div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold">SMTP Email Delivery (Brevo / Gmail)</div></div>
                    <div class="col-12">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="enable_smtp" id="setSmtp" <?= ($s['enable_smtp'] ?? '0') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setSmtp">Send Emails via SMTP (Brevo <code>smtp-relay.brevo.com:587</code> or Gmail <code>smtp.gmail.com:587</code>)</label>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">SMTP Host</label>
                        <input type="text" name="smtp_host" class="form-control form-control-sm" value="<?= e($s['smtp_host'] ?? 'smtp-relay.brevo.com') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Port</label>
                        <input type="number" name="smtp_port" class="form-control form-control-sm" value="<?= e($s['smtp_port'] ?? '587') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Encryption</label>
                        <select name="smtp_encryption" class="form-select form-select-sm">
                            <option value="tls" <?= ($s['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="ssl" <?= ($s['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                            <option value="none" <?= ($s['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">SMTP Username</label>
                        <input type="text" name="smtp_username" class="form-control form-control-sm" value="<?= e($s['smtp_username'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">SMTP Password / Key</label>
                        <input type="password" name="smtp_password" class="form-control form-control-sm" value="<?= e($s['smtp_password'] ?? '') ?>">
                    </div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold">Email OTP API (EmailJS / Email Key)</div></div>
                    <div class="col-md-6">
                        <label class="form-label small">Email OTP API / Public Key</label>
                        <input type="text" name="email_otp_api_key" class="form-control form-control-sm" value="<?= e($s['email_otp_api_key'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">EmailJS Service ID</label>
                        <input type="text" name="emailjs_service_id" class="form-control form-control-sm" value="<?= e($s['emailjs_service_id'] ?? '') ?>" placeholder="service_...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">EmailJS Template ID</label>
                        <input type="text" name="emailjs_template_id" class="form-control form-control-sm" value="<?= e($s['emailjs_template_id'] ?? '') ?>" placeholder="template_...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">EmailJS Private Key (Access Token, optional)</label>
                        <input type="password" name="emailjs_private_key" class="form-control form-control-sm" value="<?= e($s['emailjs_private_key'] ?? '') ?>">
                    </div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold">Twilio SMS Gateway (Optional Fallback)</div></div>
                    <div class="col-md-4">
                        <label class="form-label small">Twilio Account SID</label>
                        <input type="text" name="twilio_sid" class="form-control form-control-sm" value="<?= e($s['twilio_sid']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Twilio Auth Token</label>
                        <input type="password" name="twilio_token" class="form-control form-control-sm" value="<?= e($s['twilio_token']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Twilio From Number</label>
                        <input type="text" name="twilio_from" class="form-control form-control-sm" value="<?= e($s['twilio_from']) ?>" placeholder="+15551234567">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-coffee btn-lg w-100">Save All Settings</button>
        </div>
    </div>
</form>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

