<?php
/**
 * Unified Role-Aware Login Page (Customer, Admin, Manager)
 * Supports Password login (Mobile / Email / Login ID) AND Mobile SMS OTP login.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

if (!Database::isDatabaseReady() || !has_admin_account()) {
    redirect('setup.php');
}

if (is_logged_in()) {
    if (is_manager()) redirect('manager/index.php');
    if (is_admin()) redirect('admin/index.php');
    redirect('account.php');
}

ensure_optional_email_schema();

$pdo = db();
$isAdminLogin = isset($_GET['admin']) && $_GET['admin'] === '1';
$isManagerLogin = isset($_GET['manager']) && $_GET['manager'] === '1';
$portalMode = $isManagerLogin ? 'manager' : ($isAdminLogin ? 'admin' : 'customer');
$portalSuffix = $portalMode === 'manager' ? '?manager=1' : ($portalMode === 'admin' ? '?admin=1' : '');

$defaultAuthMethod = ($portalMode === 'customer') ? 'otp' : 'password';
$authMethod = $_GET['mode'] ?? $defaultAuthMethod;
if (!in_array($authMethod, ['otp', 'password'], true)) {
    $authMethod = $defaultAuthMethod;
}

$errors = [];
$identifier = trim($_POST['identifier'] ?? ($_POST['email'] ?? ''));
$loginPhone = trim($_POST['phone'] ?? '');
$pendingLoginOtpId = (int)($_SESSION['pending_login_otp_id'] ?? 0);
$otpStep = 'phone';

function check_portal_user_eligibility(?array $user, string $portalMode): ?string
{
    if (!$user) {
        return 'Account not found for these credentials.';
    }
    if ((int)$user['is_active'] !== 1) {
        return 'Your account has been deactivated. Please contact your Manager or Support.';
    }
    if ($portalMode === 'admin' && $user['role_name'] !== 'admin') {
        return 'This login portal is restricted to Admin accounts (Admin and Manager are separate roles).';
    }
    if ($portalMode === 'manager' && $user['role_name'] !== 'manager') {
        return 'This login portal is restricted to Manager accounts.';
    }
    return null;
}

function finish_user_login_redirect(array $user): void
{
    login_user_by_id((int)$user['id']);
    set_flash('success', 'Welcome back, ' . $user['name'] . '!');
    $intended = $_SESSION['intended_url'] ?? '';
    unset($_SESSION['intended_url']);

    if ($user['role_name'] === 'manager') {
        redirect(strpos($intended, '/manager') !== false ? $intended : 'manager/index.php');
    }
    if ($user['role_name'] === 'admin') {
        redirect(strpos($intended, '/admin') !== false ? $intended : 'admin/index.php');
    }
    redirect($intended ?: 'account.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'password_login';

    if ($action === 'restart_otp') {
        unset($_SESSION['pending_login_otp_id']);
        redirect('login.php' . ($portalSuffix !== '' ? $portalSuffix . '&mode=otp' : '?mode=otp'));
    }

    if ($action === 'send_login_otp') {
        $authMethod = 'otp';
        $digits = normalize_phone_digits($loginPhone);
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            $errors[] = 'Please enter a valid mobile number (10–15 digits).';
        } else {
            $user = find_user_by_phone($loginPhone);
            $eligibilityError = $user ? check_portal_user_eligibility($user, $portalMode) : 'No account found with this mobile number.';
            if ($eligibilityError !== null) {
                $errors[] = $eligibilityError;
            } else {
                $issued = issue_mobile_otp($loginPhone, $user['email'] ?? null, [
                    'purpose' => 'login',
                    'user_id' => (int)$user['id'],
                    'portal' => $portalMode,
                    'phone' => $loginPhone,
                ]);
                if ($issued['success']) {
                    $_SESSION['pending_login_otp_id'] = $issued['otp_id'];
                    $pendingLoginOtpId = $issued['otp_id'];
                    $otpStep = 'verify';
                    set_flash('info', $issued['message']);
                } else {
                    $errors[] = $issued['message'];
                }
            }
        }
    } elseif ($action === 'resend_login_otp' && $pendingLoginOtpId > 0) {
        $authMethod = 'otp';
        $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL LIMIT 1');
        $stmt->execute([$pendingLoginOtpId]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['pending_login_otp_id']);
            set_flash('warning', 'OTP session expired. Please enter your mobile number again.');
            redirect('login.php' . ($portalSuffix !== '' ? $portalSuffix . '&mode=otp' : '?mode=otp'));
        }
        $data = json_decode($row['payload_json'], true);
        $loginPhone = $data['phone'] ?? $row['phone'];
        $issued = issue_mobile_otp($loginPhone, $row['email'] ?? null, $data);
        if ($issued['success']) {
            $_SESSION['pending_login_otp_id'] = $issued['otp_id'];
            $pendingLoginOtpId = $issued['otp_id'];
            set_flash('success', 'New SMS OTP sent to your mobile number.');
        } else {
            $errors[] = $issued['message'];
        }
        $otpStep = 'verify';
    } elseif ($action === 'verify_login_otp' && $pendingLoginOtpId > 0) {
        $authMethod = 'otp';
        $phoneOtpInput = trim($_POST['phone_otp'] ?? '');
        $res = verify_mobile_otp($pendingLoginOtpId, $phoneOtpInput);
        if (!$res['success']) {
            $errors = $res['errors'];
            if ($res['expired_session']) {
                unset($_SESSION['pending_login_otp_id']);
                $otpStep = 'phone';
            } else {
                $otpStep = 'verify';
                $pData = json_decode($res['row']['payload_json'] ?? '{}', true);
                $loginPhone = $pData['phone'] ?? '';
            }
        } else {
            $data = $res['payload'];
            $userId = (int)($data['user_id'] ?? 0);
            $uStmt = $pdo->prepare(
                "SELECT u.*, r.name AS role_name
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? LIMIT 1"
            );
            $uStmt->execute([$userId]);
            $user = $uStmt->fetch() ?: null;
            $eligibilityError = check_portal_user_eligibility($user, $portalMode);

            if ($eligibilityError !== null) {
                $errors[] = $eligibilityError;
                unset($_SESSION['pending_login_otp_id']);
                $otpStep = 'phone';
            } else {
                $pdo->prepare('UPDATE registration_otps SET verified_at = NOW() WHERE id = ?')->execute([$pendingLoginOtpId]);
                $pdo->prepare('UPDATE users SET phone_verified_at = COALESCE(phone_verified_at, NOW()) WHERE id = ?')->execute([$userId]);
                unset($_SESSION['pending_login_otp_id']);
                finish_user_login_redirect($user);
            }
        }
    } else {
        $authMethod = 'password';
        $password = $_POST['password'] ?? '';

        if ($identifier === '') {
            $errors[] = 'Please enter your Mobile Number, Email, or Login ID.';
        }
        if ($password === '') {
            $errors[] = 'Please enter your password.';
        }

        if (!$errors) {
            $user = find_user_by_login_identifier($identifier);
            if (!$user || !password_verify($password, $user['password_hash'])) {
                $errors[] = 'Invalid credentials or password.';
            } else {
                $eligibilityError = check_portal_user_eligibility($user, $portalMode);
                if ($eligibilityError !== null) {
                    $errors[] = $eligibilityError;
                } else {
                    finish_user_login_redirect($user);
                }
            }
        }
    }
} elseif ($authMethod === 'otp' && $pendingLoginOtpId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL AND expires_at > NOW() LIMIT 1');
    $stmt->execute([$pendingLoginOtpId]);
    $pendingRow = $stmt->fetch();
    if ($pendingRow) {
        $pData = json_decode($pendingRow['payload_json'], true);
        if (($pData['purpose'] ?? '') === 'login' && ($pData['portal'] ?? 'customer') === $portalMode) {
            $otpStep = 'verify';
            $loginPhone = $pData['phone'] ?? $pendingRow['phone'];
        } else {
            unset($_SESSION['pending_login_otp_id']);
        }
    } else {
        unset($_SESSION['pending_login_otp_id']);
    }
}

$pageTitle = match ($portalMode) {
    'manager' => 'Manager Login',
    'admin'   => 'Admin Login',
    default   => 'Sign In',
};
require_once __DIR__ . '/includes/header.php';

$otpModeUrl = 'login.php' . ($portalSuffix !== '' ? $portalSuffix . '&mode=otp' : '?mode=otp');
$pwModeUrl = 'login.php' . ($portalSuffix !== '' ? $portalSuffix . '&mode=password' : '?mode=password');
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <div class="text-center mb-4">
                    <span class="badge rounded-pill <?= $portalMode === 'manager' ? 'bg-warning text-dark' : ($portalMode === 'admin' ? 'bg-dark' : 'bg-warning-subtle text-dark') ?> mb-2 px-3 py-2">
                        <?= $portalMode === 'manager' ? 'Manager Control Portal' : ($portalMode === 'admin' ? 'Administrator Portal' : 'Customer Sign In') ?>
                    </span>
                    <h1 class="h3 mb-1">
                        <?= $portalMode === 'manager' ? 'Manager Sign In' : ($portalMode === 'admin' ? 'Admin Sign In' : 'Welcome Back') ?>
                    </h1>
                    <p class="text-muted small mb-0">
                        <?php if ($portalMode === 'manager'): ?>
                            Manage Admins, Customers, and separate Admin &amp; Customer Complaints.
                        <?php elseif ($portalMode === 'admin'): ?>
                            Access your store dashboard, orders, inventory, and customer complaints.
                        <?php else: ?>
                            Sign in with Mobile SMS OTP or your Password.
                        <?php endif; ?>
                    </p>
                </div>

                <!-- Portal Switcher -->
                <div class="btn-group w-100 mb-3" role="group" aria-label="Portal Switcher">
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-sm <?= $portalMode === 'customer' ? 'btn-coffee' : 'btn-outline-secondary' ?>">Customer</a>
                    <a href="<?= e(url('login.php?admin=1')) ?>" class="btn btn-sm <?= $portalMode === 'admin' ? 'btn-dark' : 'btn-outline-secondary' ?>">Admin</a>
                    <a href="<?= e(url('login.php?manager=1')) ?>" class="btn btn-sm <?= $portalMode === 'manager' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-secondary' ?>">Manager</a>
                </div>

                <!-- Auth Method Switcher (Mobile OTP vs Password) -->
                <ul class="nav nav-pills nav-fill bg-light rounded p-1 mb-3 small">
                    <li class="nav-item">
                        <a class="nav-link py-1 <?= $authMethod === 'otp' ? 'active bg-white text-dark shadow-sm fw-semibold' : 'text-muted' ?>" href="<?= e(url($otpModeUrl)) ?>">
                            <i class="bi bi-phone me-1"></i>Mobile OTP
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link py-1 <?= $authMethod === 'password' ? 'active bg-white text-dark shadow-sm fw-semibold' : 'text-muted' ?>" href="<?= e(url($pwModeUrl)) ?>">
                            <i class="bi bi-key me-1"></i>Password
                        </a>
                    </li>
                </ul>

                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($authMethod === 'otp'): ?>
                    <?php if ($otpStep === 'verify'): ?>
                        <form method="post" novalidate>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="verify_login_otp">
                            <div class="mb-4">
                                <label class="form-label fw-semibold small">Mobile Number OTP *</label>
                                <input type="text" name="phone_otp" class="form-control text-center fw-bold fs-5" maxlength="6" pattern="\d{4,6}" required placeholder="Enter SMS OTP" autocomplete="one-time-code" autofocus>
                                <div class="form-text">Sent via SMS to <?= e($loginPhone) ?></div>
                            </div>
                            <button type="submit" class="btn <?= $portalMode === 'manager' ? 'btn-warning text-dark fw-semibold' : 'btn-coffee' ?> w-100 py-2">
                                <i class="bi bi-check2-circle me-2"></i>Verify OTP &amp; Sign In
                            </button>
                        </form>
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="resend_login_otp">
                                <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Resend SMS OTP</button>
                            </form>
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="restart_otp">
                                <button type="submit" class="btn btn-link btn-sm p-0 text-muted text-decoration-none">Change Mobile Number</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <form method="post" novalidate>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="send_login_otp">
                            <div class="mb-3">
                                <label class="form-label fw-semibold small">Mobile Number *</label>
                                <input type="tel" name="phone" class="form-control" value="<?= e($loginPhone) ?>" required autocomplete="tel" placeholder="+919876543210">
                                <div class="form-text">We will send a text OTP via SMS to verify your login.</div>
                            </div>
                            <button type="submit" class="btn <?= $portalMode === 'manager' ? 'btn-warning text-dark fw-semibold' : 'btn-coffee' ?> w-100 py-2 mt-2">
                                <i class="bi bi-phone me-2"></i>Send Login OTP
                            </button>
                            <div class="text-end mt-2">
                                <a href="<?= e(url('forgot-password.php')) ?>" class="small text-decoration-none">Forgot password? (via Email or Mobile)</a>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="password_login">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Mobile Number, Email or Login ID</label>
                            <input type="text" name="identifier" class="form-control" value="<?= e($identifier) ?>" required autocomplete="username" placeholder="<?= $portalMode === 'manager' ? 'e.g. manager 1' : '+919876543210 or you@example.com' ?>">
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label fw-semibold small mb-1">Password</label>
                                <a href="<?= e(url('forgot-password.php')) ?>" class="small text-decoration-none">Forgot password? (Email / Mobile)</a>
                            </div>
                            <input type="password" name="password" class="form-control" required autocomplete="current-password">
                        </div>
                        <button type="submit" class="btn <?= $portalMode === 'manager' ? 'btn-warning text-dark fw-semibold' : 'btn-coffee' ?> w-100 py-2 mt-2">
                            <i class="bi bi-box-arrow-in-right me-2"></i>
                            <?= $portalMode === 'manager' ? 'Sign In to Manager Portal' : ($portalMode === 'admin' ? 'Sign In to Admin Dashboard' : 'Sign In') ?>
                        </button>
                    </form>
                <?php endif; ?>

                <hr class="my-4">
                <div class="text-center small">
                    <?php if ($portalMode === 'admin'): ?>
                        <span class="text-muted">Need an Admin account?</span>
                        <a href="<?= e(url('admin-register.php')) ?>" class="fw-semibold text-decoration-none ms-1">Register as Admin</a>
                    <?php elseif ($portalMode === 'manager'): ?>
                        <span class="text-muted">Manage Admins &amp; Customers from your Manager Control Portal.</span>
                    <?php else: ?>
                        <span class="text-muted">New to <?= e($siteName) ?>?</span>
                        <a href="<?= e(url('register.php')) ?>" class="fw-semibold text-decoration-none ms-1">Create an account</a>
                        <div class="mt-2">
                            <a href="<?= e(url('admin-register.php')) ?>" class="text-muted text-decoration-none">Admin Registration &rarr;</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
