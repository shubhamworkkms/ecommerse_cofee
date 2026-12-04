<?php
/**
 * Manager Controls All Admin Accounts (Create, Edit, Activate/Deactivate, Reset Password, Delete)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$managerUser = require_manager();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_admin') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');
            $password = $_POST['password'] ?? '';
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Valid name and email are required.');
            }

            if ($id > 0) {
                $sql = 'UPDATE users SET name=?, username=?, email=?, phone=?, is_active=?';
                $params = [$name, $username ?: null, $email, $phone ?: null, $isActive];
                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('New password must be at least 8 characters.');
                    }
                    $sql .= ', password_hash=?';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id=? AND role_id=1';
                $params[] = $id;
                $pdo->prepare($sql)->execute($params);
                set_flash('success', 'Admin account updated.');
            } else {
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Password must be at least 8 characters.');
                }
                $pdo->prepare(
                    'INSERT INTO users (role_id, name, username, email, password_hash, phone, is_active, email_verified_at)
                     VALUES (1, ?, ?, ?, ?, ?, ?, NOW())'
                )->execute([$name, $username ?: null, $email, password_hash($password, PASSWORD_DEFAULT), $phone ?: null, $isActive]);
                set_flash('success', 'New Admin account created.');
            }
        } elseif ($action === 'toggle_status') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role_id = 1')->execute([$id]);
            set_flash('success', 'Admin active status toggled.');
        } elseif ($action === 'save_invite_code') {
            $code = trim($_POST['admin_invite_code'] ?? '');
            set_setting('admin_invite_code', $code, 'general');
            set_flash('success', $code !== '' ? 'Admin Invite Code updated.' : 'Admin Invite Code cleared (all new admin registrations will require Manager approval).');
        } elseif ($action === 'delete_admin') {
            $id = (int)($_POST['id'] ?? 0);
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role_id = 1')->fetchColumn();
            if ($cnt <= 1) {
                throw new RuntimeException('Cannot delete the last remaining Admin account.');
            }
            $pdo->prepare('DELETE FROM users WHERE id = ? AND role_id = 1')->execute([$id]);
            set_flash('success', 'Admin account deleted.');
        }
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
    }
    redirect('manager/admins.php');
}

$admins = $pdo->query(
    "SELECT u.* FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' ORDER BY u.id DESC"
)->fetchAll();

$editAdmin = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND role_id = 1 LIMIT 1');
    $stmt->execute([(int)$_GET['edit']]);
    $editAdmin = $stmt->fetch();
}

$managerTitle = 'Manage All Admins';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3"><?= $editAdmin ? 'Edit Admin Account' : 'Create New Admin' ?></h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_admin">
                <input type="hidden" name="id" value="<?= (int)($editAdmin['id'] ?? 0) ?>">

                <div class="mb-2">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e($editAdmin['name'] ?? '') ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Login ID / Username (optional)</label>
                    <input type="text" name="username" class="form-control form-control-sm" value="<?= e($editAdmin['username'] ?? '') ?>" placeholder="e.g. admin 1">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Email *</label>
                    <input type="email" name="email" class="form-control form-control-sm" value="<?= e($editAdmin['email'] ?? '') ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control form-control-sm" value="<?= e($editAdmin['phone'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold"><?= $editAdmin ? 'New Password (leave blank to keep)' : 'Password (min 8 chars) *' ?></label>
                    <input type="password" name="password" class="form-control form-control-sm" <?= $editAdmin ? '' : 'required minlength="8"' ?>>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="admActive" <?= ($editAdmin['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="admActive">Account Active</label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-coffee btn-sm flex-grow-1"><?= $editAdmin ? 'Update Admin' : 'Create Admin' ?></button>
                    <?php if ($editAdmin): ?>
                        <a href="<?= e(url('manager/admins.php')) ?>" class="btn btn-light btn-sm border">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="admin-card p-4 mt-4">
            <h2 class="h6 fw-bold mb-2">Admin Self-Registration Invite Code</h2>
            <p class="small text-muted mb-3">Optional code for instant activation at <code>admin-register.php</code>. Leave blank to require Manager approval.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_invite_code">
                <div class="input-group input-group-sm">
                    <input type="text" name="admin_invite_code" class="form-control" value="<?= e(get_setting('admin_invite_code', '')) ?>" placeholder="e.g. ROAST-ADMIN-2026">
                    <button type="submit" class="btn btn-dark">Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Store Administrators (<?= count($admins) ?>)</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Admin</th>
                            <th>Login ID</th>
                            <th>Last Login</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins as $a): ?>
                            <tr>
                                <td class="small">
                                    <div class="fw-bold"><?= e($a['name']) ?></div>
                                    <div class="text-muted"><?= e($a['email']) ?></div>
                                </td>
                                <td class="small"><code><?= e($a['username'] ?: '—') ?></code></td>
                                <td class="small"><?= $a['last_login_at'] ? date('M j, Y H:i', strtotime($a['last_login_at'])) : 'Never' ?></td>
                                <td class="text-center">
                                    <span class="badge <?= (int)$a['is_active'] === 1 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                        <?= (int)$a['is_active'] === 1 ? 'Active' : 'Deactivated' ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(url('manager/admins.php?edit=' . (int)$a['id'])) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                        <button type="submit" class="btn btn-sm <?= (int)$a['is_active'] === 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>">
                                            <?= (int)$a['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this admin account?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_admin">
                                        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>
