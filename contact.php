<?php
/**
 * Contact Us Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

$user = current_user();
$errors = [];
$name = trim($_POST['name'] ?? ($user['name'] ?? ''));
$email = trim($_POST['email'] ?? ($user['email'] ?? ''));
$phone = trim($_POST['phone'] ?? ($user['phone'] ?? ''));
$subject = trim($_POST['subject'] ?? '');
$message = trim($_POST['message'] ?? '');

if (is_post()) {
    require_csrf();
    if (strlen($name) < 2) $errors[] = 'Please enter your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($subject) < 3) $errors[] = 'Please enter a subject.';
    if (strlen($message) < 10) $errors[] = 'Please enter a message of at least 10 characters.';

    if (!$errors) {
        db()->prepare(
            "INSERT INTO contact_messages (user_id, complaint_source, name, email, phone, subject, message, status, is_read_admin, is_read_manager)
             VALUES (?, 'customer', ?, ?, ?, ?, ?, 'Pending', 0, 0)"
        )->execute([$user['id'] ?? null, $name, $email, $phone ?: null, $subject, $message]);

        notify_admins('New Customer Complaint', "{$name} submitted: {$subject}", 'info', 'admin/messages.php');
        notify_managers('New Customer Complaint', "{$name} submitted: {$subject}", 'info', 'manager/customer-complaints.php');
        set_flash('success', 'Thank you! Your complaint/inquiry has been logged with status Pending.');
        redirect('contact.php');
    }
}

$pageTitle = 'Contact Us';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-4">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="rr-card p-4 h-100">
                <h1 class="h3 mb-3">Get in Touch</h1>
                <p class="text-muted small mb-4">Questions about roast profiles, wholesale orders, or your shipment? Reach out to our roastery team.</p>
                <div class="d-flex flex-column gap-3 small">
                    <div class="d-flex gap-3">
                        <i class="bi bi-geo-alt-fill fs-5 text-warning"></i>
                        <div>
                            <div class="fw-bold">Roastery &amp; Tasting Room</div>
                            <div class="text-muted"><?= e(get_setting('site_address')) ?></div>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <i class="bi bi-telephone-fill fs-5 text-warning"></i>
                        <div>
                            <div class="fw-bold">Phone</div>
                            <div class="text-muted"><?= e(get_setting('site_phone')) ?></div>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <i class="bi bi-envelope-fill fs-5 text-warning"></i>
                        <div>
                            <div class="fw-bold">Email</div>
                            <div class="text-muted"><?= e(get_setting('site_email')) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="rr-card p-4">
                <h2 class="h4 mb-3">Send a Message</h2>
                <?php if ($errors): ?>
                    <div class="alert alert-danger small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Your Name</label>
                            <input type="text" name="name" class="form-control" value="<?= e($name) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Phone (optional)</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($phone) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Subject</label>
                            <input type="text" name="subject" class="form-control" value="<?= e($subject) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Message</label>
                            <textarea name="message" class="form-control" rows="4" required minlength="10"><?= e($message) ?></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-coffee px-4">Send Message</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
