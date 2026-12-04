<?php
/**
 * Customer Account Dashboard — Orders, Profile Picture & Password, Addresses, Notifications
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/order_helper.php';

$user = require_login();
$pdo = db();
$tab = $_GET['tab'] ?? 'orders';

// Handle POST Actions
if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        ensure_optional_email_schema();
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $dob = trim($_POST['date_of_birth'] ?? '') ?: null;
        $removeAvatar = isset($_POST['remove_avatar']) && $_POST['remove_avatar'] === '1';

        if (strlen($name) < 2) {
            set_flash('error', 'Name must be at least 2 characters.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid email address or leave it blank.');
        } else {
            try {
                if ($email !== '') {
                    $dup = $pdo->prepare('SELECT id FROM users WHERE email IS NOT NULL AND LOWER(email) = ? AND id != ? LIMIT 1');
                    $dup->execute([$email, $user['id']]);
                    if ($dup->fetch()) {
                        throw new RuntimeException('That email address is already registered to another account.');
                    }
                }
                $optEmail = $email !== '' ? $email : null;
                $avatarPath = $user['avatar'] ?? null;
                if ($removeAvatar) {
                    $avatarPath = null;
                }
                if (!empty($_FILES['avatar']['name'])) {
                    $uploaded = upload_image($_FILES['avatar'], 'avatars');
                    if ($uploaded) {
                        $avatarPath = $uploaded;
                    }
                }
                $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, avatar = ? WHERE id = ?')
                    ->execute([$name, $optEmail, $phone ?: null, $avatarPath, $user['id']]);
                $pdo->prepare('UPDATE customers SET full_name = ?, email = ?, phone = ?, date_of_birth = ? WHERE user_id = ?')
                    ->execute([$name, $optEmail, $phone ?: null, $dob, $user['id']]);
                set_flash('success', 'Profile & picture updated successfully.');
            } catch (Throwable $e) {
                set_flash('error', 'Profile update error: ' . $e->getMessage());
            }
        }
        redirect('account.php?tab=profile');
    }

    if ($action === 'change_password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPw, $user['password_hash'])) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPw) < 8) {
            set_flash('error', 'New password must be at least 8 characters.');
        } elseif ($newPw !== $confirmPw) {
            set_flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($newPw, PASSWORD_DEFAULT), $user['id']]);
            set_flash('success', 'Password changed successfully.');
        }
        redirect('account.php?tab=profile');
    }

    if ($action === 'save_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $label = trim($_POST['label'] ?? 'Home') ?: 'Home';
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $line1 = trim($_POST['address_line1'] ?? '');
        $line2 = trim($_POST['address_line2'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $postal = trim($_POST['postal_code'] ?? '');
        $country = trim($_POST['country'] ?? 'United States');
        $isDefShip = isset($_POST['is_default_shipping']) ? 1 : 0;

        if ($fullName === '' || $phone === '' || $line1 === '' || $city === '' || $state === '' || $postal === '') {
            set_flash('error', 'Please complete all required address fields.');
        } else {
            if ($isDefShip) {
                $pdo->prepare('UPDATE addresses SET is_default_shipping = 0 WHERE user_id = ?')->execute([$user['id']]);
            }
            if ($addrId > 0) {
                $pdo->prepare(
                    'UPDATE addresses SET label=?, full_name=?, phone=?, address_line1=?, address_line2=?, city=?, state=?, postal_code=?, country=?, is_default_shipping=? WHERE id=? AND user_id=?'
                )->execute([$label, $fullName, $phone, $line1, $line2 ?: null, $city, $state, $postal, $country, $isDefShip, $addrId, $user['id']]);
                set_flash('success', 'Address updated.');
            } else {
                $pdo->prepare(
                    'INSERT INTO addresses (user_id, label, full_name, phone, address_line1, address_line2, city, state, postal_code, country, is_default_shipping) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$user['id'], $label, $fullName, $phone, $line1, $line2 ?: null, $city, $state, $postal, $country, $isDefShip]);
                set_flash('success', 'Address saved.');
            }
        }
        redirect('account.php?tab=addresses');
    }

    if ($action === 'delete_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $pdo->prepare('DELETE FROM addresses WHERE id = ? AND user_id = ?')->execute([$addrId, $user['id']]);
        set_flash('success', 'Address deleted.');
        redirect('account.php?tab=addresses');
    }

    if ($action === 'submit_complaint') {
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');
        if (strlen($subject) < 3 || strlen($message) < 10) {
            set_flash('error', 'Please enter a subject and complaint details (at least 10 characters).');
        } else {
            $pdo->prepare(
                "INSERT INTO contact_messages (user_id, complaint_source, name, email, phone, subject, message, status, is_read_admin, is_read_manager)
                 VALUES (?, 'customer', ?, ?, ?, ?, ?, 'Pending', 0, 0)"
            )->execute([$user['id'], $user['name'], $user['email'], $user['phone'] ?: null, $subject, $message]);

            notify_admins('New Customer Complaint', "{$user['name']}: {$subject}", 'info', 'admin/messages.php');
            notify_managers('New Customer Complaint', "{$user['name']}: {$subject}", 'info', 'manager/customer-complaints.php');
            set_flash('success', 'Your complaint has been submitted and is currently Pending review.');
        }
        redirect('account.php?tab=complaints');
    }
}

$ordersStmt = $pdo->prepare(
    'SELECT o.*, s.carrier, s.tracking_number,
            (SELECT r.status FROM returns r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS return_status,
            (SELECT r.return_type FROM returns r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS return_type,
            (SELECT r.verification_status FROM returns r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS return_verdict,
            (SELECT r.replacement_tracking FROM returns r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS replacement_tracking
     FROM orders o
     LEFT JOIN shipments s ON s.order_id = o.id
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC'
);
$ordersStmt->execute([$user['id']]);
$orders = $ordersStmt->fetchAll();

$custStmt = $pdo->prepare('SELECT * FROM customers WHERE user_id = ? LIMIT 1');
$custStmt->execute([$user['id']]);
$customerProfile = $custStmt->fetch();

$addrStmt = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default_shipping DESC, id DESC');
$addrStmt->execute([$user['id']]);
$addresses = $addrStmt->fetchAll();

$notifStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 30');
$notifStmt->execute([$user['id']]);
$notifications = $notifStmt->fetchAll();

$compStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE user_id = ? AND complaint_source = 'customer' ORDER BY created_at DESC");
$compStmt->execute([$user['id']]);
$myComplaints = $compStmt->fetchAll();

$pageTitle = 'My Account';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-4">
    <div class="row g-4">
        <!-- Account Sidebar -->
        <div class="col-lg-3">
            <div class="rr-card p-3">
                <div class="p-3 bg-light rounded-3 mb-3 text-center">
                    <?php if (!empty($user['avatar'])): ?>
                        <img src="<?= e(img_url($user['avatar'])) ?>" alt="<?= e($user['name']) ?>" class="rounded-circle object-fit-cover border shadow-sm mb-2" style="width:76px;height:76px;">
                    <?php else: ?>
                        <div class="fs-1 text-warning mb-1"><i class="bi bi-person-circle"></i></div>
                    <?php endif; ?>
                    <div class="fw-bold"><?= e($user['name']) ?></div>
                    <div class="text-muted small"><?= e($user['email']) ?></div>
                    <div class="d-flex justify-content-center gap-1 mt-2 flex-wrap">
                        <?php if (!empty($user['email_verified_at'])): ?>
                            <span class="badge bg-success-subtle text-success" style="font-size:0.7rem;"><i class="bi bi-patch-check-fill me-1"></i>Email Verified</span>
                        <?php endif; ?>
                        <?php if (!empty($user['phone_verified_at'])): ?>
                            <span class="badge bg-success-subtle text-success" style="font-size:0.7rem;"><i class="bi bi-phone-fill me-1"></i>Mobile Verified</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="list-group list-group-flush rr-account-nav">
                    <a href="<?= e(url('account.php?tab=orders')) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $tab === 'orders' ? 'active bg-dark text-white' : '' ?>">
                        <i class="bi bi-box-seam me-2"></i>My Orders (<?= count($orders) ?>)
                    </a>
                    <a href="<?= e(url('account.php?tab=profile')) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $tab === 'profile' ? 'active bg-dark text-white' : '' ?>">
                        <i class="bi bi-person me-2"></i>Profile &amp; Picture
                    </a>
                    <a href="<?= e(url('account.php?tab=addresses')) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $tab === 'addresses' ? 'active bg-dark text-white' : '' ?>">
                        <i class="bi bi-geo-alt me-2"></i>Saved Addresses (<?= count($addresses) ?>)
                    </a>
                    <a href="<?= e(url('account.php?tab=notifications')) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $tab === 'notifications' ? 'active bg-dark text-white' : '' ?>">
                        <i class="bi bi-bell me-2"></i>Notifications
                    </a>
                    <a href="<?= e(url('account.php?tab=complaints')) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $tab === 'complaints' ? 'active bg-dark text-white' : '' ?>">
                        <i class="bi bi-chat-square-text me-2"></i>My Complaints (<?= count($myComplaints) ?>)
                    </a>
                    <a href="<?= e(url('wishlist.php')) ?>" class="list-group-item list-group-item-action border-0 rounded">
                        <i class="bi bi-heart me-2"></i>Wishlist
                    </a>
                    <a href="<?= e(url('logout.php')) ?>" class="list-group-item list-group-item-action border-0 rounded text-danger">
                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                    </a>
                </div>
            </div>
        </div>

        <!-- Account Content -->
        <div class="col-lg-9">
            <?php if ((int)($user['is_held'] ?? 0) === 1): ?>
                <div class="alert alert-warning border-warning shadow-sm mb-3">
                    <i class="bi bi-pause-circle-fill me-2"></i>
                    <strong>Account On Hold:</strong> Your account has been temporarily placed on hold.
                    <?php if (!empty($user['hold_reason'])): ?>
                        Reason: <em><?= e($user['hold_reason']) ?></em>.
                    <?php endif; ?>
                    Placing new orders is paused until resolved. You can submit a complaint below to clarify.
                </div>
            <?php endif; ?>
            <?php if ($tab === 'orders'): ?>
                <div class="rr-card p-4">
                    <h1 class="h4 mb-3">Order History</h1>
                    <?php if ($orders): ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Order #</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $ord): ?>
                                        <tr>
                                            <td>
                                                <a href="<?= e(url('track-order.php?order=' . urlencode($ord['order_number']))) ?>" class="fw-bold text-decoration-none">
                                                    <?= e($ord['order_number']) ?>
                                                </a>
                                                <?php if ($ord['tracking_number']): ?>
                                                    <div class="small text-muted">Track: <?= e($ord['tracking_number']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small"><?= date('M j, Y', strtotime($ord['created_at'])) ?></td>
                                            <td>
                                                <span class="badge <?= e(status_badge_class($ord['status'])) ?>"><?= e($ord['status']) ?></span>
                                                <?php if ($ord['return_status']): ?>
                                                    <div class="small mt-1">
                                                        <span class="badge bg-info-subtle text-info-emphasis"><?= e(ucfirst((string)$ord['return_type'])) ?>: <?= e($ord['return_status']) ?></span>
                                                        <?php if ($ord['return_verdict'] && $ord['return_verdict'] !== 'Pending'): ?>
                                                            <div class="text-muted" style="font-size:0.74rem;">Admin Verdict: <strong><?= e(str_replace('_', ' ', $ord['return_verdict'])) ?></strong></div>
                                                        <?php endif; ?>
                                                        <?php if ($ord['replacement_tracking']): ?>
                                                            <div class="text-success" style="font-size:0.74rem;">Replacement Track: <?= e($ord['replacement_tracking']) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small">
                                                <span class="text-uppercase"><?= e($ord['payment_method']) ?></span>
                                                <span class="badge <?= e(status_badge_class($ord['payment_status'])) ?>"><?= e(ucfirst($ord['payment_status'])) ?></span>
                                            </td>
                                            <td class="text-end fw-bold"><?= e(format_price($ord['total_amount'])) ?></td>
                                            <td class="text-end text-nowrap">
                                                <a href="<?= e(url('track-order.php?order=' . urlencode($ord['order_number']))) ?>" class="btn btn-outline-secondary btn-sm" title="Track / Details">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <a href="<?= e(url('invoice.php?order=' . urlencode($ord['order_number']))) ?>" target="_blank" class="btn btn-outline-coffee btn-sm" title="Invoice">
                                                    <i class="bi bi-receipt"></i>
                                                </a>
                                                <?php if (in_array($ord['status'], ['Pending', 'Confirmed'], true)): ?>
                                                    <button type="button" class="btn btn-outline-danger btn-sm js-open-cancel-order" data-order-id="<?= (int)$ord['id'] ?>" data-order-num="<?= e($ord['order_number']) ?>">
                                                        Cancel
                                                    </button>
                                                <?php elseif ($ord['status'] === 'Delivered' && !$ord['return_status']): ?>
                                                    <button type="button" class="btn btn-outline-warning btn-sm js-return-order" data-order-id="<?= (int)$ord['id'] ?>" data-order-num="<?= e($ord['order_number']) ?>">
                                                        Return / Replace
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-box fs-1 text-muted"></i>
                            <p class="text-muted mt-2">You haven't placed any orders yet.</p>
                            <a href="<?= e(url('shop.php')) ?>" class="btn btn-coffee btn-sm">Start Shopping</a>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($tab === 'profile'): ?>
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="rr-card p-4 h-100">
                            <h2 class="h5 mb-3">Profile &amp; Picture</h2>
                            <form method="post" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_profile">
                                <div class="d-flex align-items-center gap-3 mb-3 p-3 bg-light rounded-3">
                                    <img id="avatarPreview"
                                         src="<?= !empty($user['avatar']) ? e(img_url($user['avatar'])) : e(url('assets/img/placeholder-coffee.svg')) ?>"
                                         alt="Avatar"
                                         class="rounded-circle object-fit-cover border"
                                         style="width:72px;height:72px;">
                                    <div class="flex-grow-1">
                                        <label class="form-label small fw-semibold mb-1">Update Profile Picture</label>
                                        <input type="file" name="avatar" id="avatarInput" class="form-control form-control-sm" accept="image/*">
                                        <?php if (!empty($user['avatar'])): ?>
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox" name="remove_avatar" value="1" id="removeAvatarChk">
                                                <label class="form-check-label small text-danger" for="removeAvatarChk">Remove current photo</label>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Full Name</label>
                                    <input type="text" name="name" class="form-control" value="<?= e($user['name']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Email Address <span class="text-muted fw-normal">(optional)</span></label>
                                    <input type="email" name="email" class="form-control" value="<?= e($user['email'] ?? '') ?>" placeholder="Optional">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Mobile Number</label>
                                    <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Date of Birth</label>
                                    <input type="date" name="date_of_birth" class="form-control" value="<?= e($customerProfile['date_of_birth'] ?? '') ?>">
                                </div>
                                <button type="submit" class="btn btn-coffee">Save Profile &amp; Picture</button>
                            </form>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="rr-card p-4 h-100">
                            <h2 class="h5 mb-3">Change Password</h2>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="change_password">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Current Password</label>
                                    <input type="password" name="current_password" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
                                    <input type="password" name="new_password" class="form-control" minlength="8" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Confirm New Password</label>
                                    <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                                </div>
                                <button type="submit" class="btn btn-outline-coffee">Update Password</button>
                            </form>
                        </div>
                    </div>
                </div>

            <?php elseif ($tab === 'addresses'): ?>
                <div class="rr-card p-4 mb-4">
                    <h2 class="h5 mb-3">Saved Addresses</h2>
                    <div class="row g-3 mb-4">
                        <?php foreach ($addresses as $addr): ?>
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge bg-dark"><?= e($addr['label']) ?></span>
                                        <?php if ((int)$addr['is_default_shipping'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success">Default Shipping</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="fw-bold small"><?= e($addr['full_name']) ?></div>
                                    <div class="small text-muted">
                                        <?= e($addr['address_line1']) ?><br>
                                        <?php if ($addr['address_line2']): ?><?= e($addr['address_line2']) ?><br><?php endif; ?>
                                        <?= e($addr['city']) ?>, <?= e($addr['state']) ?> <?= e($addr['postal_code']) ?><br>
                                        <?= e($addr['country']) ?> &bull; <?= e($addr['phone']) ?>
                                    </div>
                                    <form method="post" class="mt-2" onsubmit="return confirm('Delete this address?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_address">
                                        <input type="hidden" name="address_id" value="<?= (int)$addr['id'] ?>">
                                        <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$addresses): ?>
                            <p class="text-muted small mb-0">No saved addresses yet. Add one below for faster checkout.</p>
                        <?php endif; ?>
                    </div>

                    <h3 class="h6 fw-bold mb-3">Add New Address</h3>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_address">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Label</label>
                                <input type="text" name="label" class="form-control form-control-sm" value="Home" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Full Name *</label>
                                <input type="text" name="full_name" class="form-control form-control-sm" value="<?= e($user['name']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Phone *</label>
                                <input type="text" name="phone" class="form-control form-control-sm" value="<?= e($user['phone']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Street Address *</label>
                                <input type="text" name="address_line1" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Address Line 2</label>
                                <input type="text" name="address_line2" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">City *</label>
                                <input type="text" name="city" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">State *</label>
                                <input type="text" name="state" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Postal Code *</label>
                                <input type="text" name="postal_code" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Country *</label>
                                <input type="text" name="country" class="form-control form-control-sm" value="United States" required>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_default_shipping" id="defShip" checked>
                                    <label class="form-check-label small" for="defShip">Set as default shipping address</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-coffee btn-sm">Save Address</button>
                            </div>
                        </div>
                    </form>
                </div>

            <?php elseif ($tab === 'complaints'): ?>
                <div class="rr-card p-4 mb-4">
                    <h2 class="h5 mb-3">Submit a Complaint / Support Request</h2>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="submit_complaint">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Subject *</label>
                            <input type="text" name="subject" class="form-control form-control-sm" required placeholder="e.g. Delivery delay or order issue">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Complaint Message *</label>
                            <textarea name="message" class="form-control form-control-sm" rows="3" required minlength="10" placeholder="Describe your issue..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-coffee btn-sm">Submit Complaint</button>
                    </form>
                </div>

                <div class="rr-card p-4">
                    <h2 class="h5 mb-3">My Complaints History</h2>
                    <?php if ($myComplaints): ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($myComplaints as $mc): ?>
                                <div class="border rounded p-3 small">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <strong><?= e($mc['subject']) ?></strong>
                                        <span class="badge <?= e(status_badge_class($mc['status'])) ?>"><?= e($mc['status']) ?></span>
                                    </div>
                                    <p class="text-muted mb-2"><?= nl2br(e($mc['message'])) ?></p>
                                    <?php if (!empty($mc['admin_reply'])): ?>
                                        <div class="bg-light p-2 rounded border-start border-3 border-dark mb-1">
                                            <strong>Admin Reply:</strong> <?= e($mc['admin_reply']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($mc['manager_reply'])): ?>
                                        <div class="bg-warning-subtle p-2 rounded border-start border-3 border-warning">
                                            <strong>Manager Reply:</strong> <?= e($mc['manager_reply']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="text-muted mt-1" style="font-size:0.74rem;"><?= date('M j, Y H:i', strtotime($mc['created_at'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-0">No complaints submitted yet.</p>
                    <?php endif; ?>
                </div>

            <?php elseif ($tab === 'notifications'): ?>
                <div class="rr-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Notifications</h2>
                        <button type="button" id="acctMarkReadBtn" class="btn btn-outline-secondary btn-sm">Mark All Read</button>
                    </div>
                    <?php if ($notifications): ?>
                        <div class="list-group list-group-flush rr-account-nav">
                            <?php foreach ($notifications as $n): ?>
                                <div class="list-group-item px-0 <?= (int)$n['is_read'] === 0 ? 'fw-semibold' : '' ?>">
                                    <div class="d-flex justify-content-between">
                                        <span><?= e($n['title']) ?></span>
                                        <span class="text-muted small"><?= date('M j, g:i A', strtotime($n['created_at'])) ?></span>
                                    </div>
                                    <div class="small text-muted"><?= e($n['message']) ?></div>
                                    <?php if ($n['link']): ?>
                                        <a href="<?= e(url($n['link'])) ?>" class="small text-decoration-none">View details &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-0">You have no notifications.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Cancel Order Modal -->
<div class="modal fade" id="cancelOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="cancelOrderForm">
            <div class="modal-header">
                <h5 class="modal-title">Cancel Order <span id="cancelOrderNum"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="order_id" id="cancelOrderId">
                <p class="small text-muted">Inventory will be restored automatically once cancelled.</p>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Reason for Cancellation *</label>
                    <select name="cancel_reason" class="form-select form-select-sm" required>
                        <option value="Ordered by mistake">Ordered by mistake</option>
                        <option value="Found a better price / coupon">Found a better price / coupon</option>
                        <option value="Want to change shipping address or items">Want to change shipping address or items</option>
                        <option value="Delivery timeline too long">Delivery timeline too long</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep Order</button>
                <button type="submit" class="btn btn-danger">Confirm Cancel Order</button>
            </div>
        </form>
    </div>
</div>

<!-- Return / Replacement Request Modal with Product Photo Verification -->
<div class="modal fade" id="returnRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="returnRequestForm" enctype="multipart/form-data">
            <div class="modal-header">
                <h5 class="modal-title">Return / Replacement Verification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="order_id" id="returnOrderId">
                <p class="small text-muted mb-2">Order: <strong id="returnOrderNum"></strong></p>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Requested Resolution *</label>
                    <select name="return_type" class="form-select form-select-sm" required>
                        <option value="return">Return &amp; Full Refund</option>
                        <option value="replace">Replace Product (Send Replacement)</option>
                        <option value="refund">Refund Only (Damaged / Unusable)</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Product Condition *</label>
                    <select name="product_condition" class="form-select form-select-sm" required>
                        <option value="damaged">Damaged / Broken Package</option>
                        <option value="same">Same Original Item (Sealed / Unused)</option>
                        <option value="wrong_item">Wrong / Different Item Received</option>
                        <option value="defective">Defective Equipment</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Reason *</label>
                    <input type="text" name="reason" class="form-control form-control-sm" required placeholder="e.g. Bag torn in transit, wrong roast delivered">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Upload Product Photo(s) for Admin Verification *</label>
                    <input type="file" name="proof_images[]" id="returnProofInput" class="form-control form-control-sm" accept="image/*" multiple required>
                    <div class="form-text">Upload clear photo(s) showing the product and any damage so our admin can verify whether it is returnable or replaceable.</div>
                </div>

                <div class="mb-2">
                    <label class="form-label small fw-semibold">Additional Details</label>
                    <textarea name="description" class="form-control form-control-sm" rows="2" placeholder="Describe the issue..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="submit" id="submitReturnBtn" class="btn btn-coffee">Upload &amp; Submit Request</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const avatarInput = document.getElementById('avatarInput');
    const avatarPreview = document.getElementById('avatarPreview');
    if (avatarInput && avatarPreview) {
        avatarInput.addEventListener('change', () => {
            if (avatarInput.files && avatarInput.files[0]) {
                avatarPreview.src = URL.createObjectURL(avatarInput.files[0]);
            }
        });
    }

    const cancelModalEl = document.getElementById('cancelOrderModal');
    const cancelModal = cancelModalEl ? new bootstrap.Modal(cancelModalEl) : null;
    document.querySelectorAll('.js-open-cancel-order').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('cancelOrderId').value = btn.dataset.orderId;
            document.getElementById('cancelOrderNum').textContent = btn.dataset.orderNum;
            cancelModal.show();
        });
    });

    const cancelForm = document.getElementById('cancelOrderForm');
    if (cancelForm) {
        cancelForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(cancelForm);
            const payload = Object.fromEntries(fd.entries());
            payload.action = 'cancel_order';
            const res = await RR.api('api/orders.php', { body: payload });
            if (res.success) {
                cancelModal.hide();
                RR.toast(res.message, 'success');
                setTimeout(() => window.location.reload(), 600);
            } else {
                RR.toast(res.message || 'Unable to cancel order.', 'error');
            }
        });
    }

    const retModalEl = document.getElementById('returnRequestModal');
    const retModal = retModalEl ? new bootstrap.Modal(retModalEl) : null;
    document.querySelectorAll('.js-return-order').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('returnOrderId').value = btn.dataset.orderId;
            document.getElementById('returnOrderNum').textContent = btn.dataset.orderNum;
            retModal.show();
        });
    });

    const retForm = document.getElementById('returnRequestForm');
    if (retForm) {
        retForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('submitReturnBtn');
            const fd = new FormData(retForm);
            fd.append('action', 'request_return');
            RR.setButtonLoading(submitBtn, true, 'Uploading...');
            try {
                const res = await RR.api('api/orders.php', { body: fd });
                if (res.success) {
                    retModal.hide();
                    RR.toast(res.message, 'success');
                    setTimeout(() => window.location.reload(), 700);
                } else {
                    RR.toast(res.message || 'Failed to submit request.', 'error');
                }
            } finally {
                RR.setButtonLoading(submitBtn, false);
            }
        });
    }

    const acctMarkBtn = document.getElementById('acctMarkReadBtn');
    if (acctMarkBtn) {
        acctMarkBtn.addEventListener('click', async () => {
            const res = await RR.api('api/notifications.php', { body: { action: 'mark_all_read' } });
            if (res.success) window.location.reload();
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
