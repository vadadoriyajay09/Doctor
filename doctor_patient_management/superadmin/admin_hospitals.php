<?php
require_once '../db.php';
require_super_admin_login();
ensure_subscription_columns($pdo);

$pageTitle = 'Manage Hospitals';
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_hospital') {
        $hospitalName = trim($_POST['hospital_name'] ?? '');
        $hospitalCode = strtoupper(trim($_POST['hospital_code'] ?? ''));
        $plan = trim($_POST['subscription_plan'] ?? 'starter');
        $status = trim($_POST['subscription_status'] ?? 'active');
        $expiresAt = $_POST['subscription_expires_at'] ?? null;

        if ($hospitalName === '' || $hospitalCode === '') {
            $errors[] = 'Hospital name and code are required.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO hospitals (name, code, subscription_plan, subscription_status, subscription_expires_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), subscription_plan = VALUES(subscription_plan), subscription_status = VALUES(subscription_status), subscription_expires_at = VALUES(subscription_expires_at)');
            $stmt->execute([$hospitalName, $hospitalCode, $plan, $status, $expiresAt ?: null]);
            $success = 'Hospital created successfully.';
        }
    }

    if ($action === 'update_hospital') {
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $plan = trim($_POST['subscription_plan'] ?? 'starter');
        $status = trim($_POST['subscription_status'] ?? 'active');
        $expiresAt = $_POST['subscription_expires_at'] ?? null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($hospitalId > 0) {
            $stmt = $pdo->prepare('UPDATE hospitals SET subscription_plan = ?, subscription_status = ?, subscription_expires_at = ?, is_active = ? WHERE id = ?');
            $stmt->execute([$plan, $status, $expiresAt ?: null, $isActive, $hospitalId]);
            $success = 'Hospital updated successfully.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM hospitals ORDER BY created_at DESC');
$stmt->execute();
$hospitals = $stmt->fetchAll();

include 'header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="panel">
            <div class="panel-heading"><h2>Create Hospital</h2></div>
            <form method="post"><?= csrf_field() ?>
                <input type="hidden" name="action" value="create_hospital">
                <div class="mb-3"><label class="form-label">Hospital Name</label><input class="form-control" name="hospital_name" required></div>
                <div class="mb-3"><label class="form-label">Hospital Code</label><input class="form-control" name="hospital_code" required></div>
                <div class="mb-3"><label class="form-label">Plan</label><select class="form-select" name="subscription_plan"><option value="starter">Starter</option><option value="growth">Growth</option><option value="enterprise">Enterprise</option></select></div>
                <div class="mb-3"><label class="form-label">Status</label><select class="form-select" name="subscription_status"><option value="active">Active</option><option value="trial">Trial</option><option value="paused">Paused</option><option value="expired">Expired</option></select></div>
                <div class="mb-3"><label class="form-label">Expiry Date</label><input class="form-control" type="date" name="subscription_expires_at"></div>
                <button class="btn btn-primary w-100" type="submit">Create Hospital</button>
            </form>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="panel">
            <div class="panel-heading"><h2>Hospital List</h2></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Hospital</th><th>Code</th><th>Plan</th><th>Status</th><th>Expiry</th><th>Active</th><th>Update</th></tr></thead>
                    <tbody>
                    <?php foreach ($hospitals as $hospital): ?>
                        <tr>
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_hospital">
                                <input type="hidden" name="hospital_id" value="<?= (int) $hospital['id'] ?>">
                                <td><?= e($hospital['name']) ?><br><a class="small" href="../<?= e(hospital_login_path($hospital)) ?>" target="_blank" rel="noopener">Staff login link</a><br><?php $admin = hospital_admin((int) $hospital['id']); ?><?php if ($admin): ?><small class="text-muted">Admin: <?= e($admin['full_name'] ?: $admin['username']) ?><?= $admin['is_active'] ? '' : ' (inactive)' ?></small><?php else: ?><a class="badge text-bg-warning" href="admin_users.php">No admin: choose one</a><?php endif; ?></td>
                                <td><?= e($hospital['code']) ?></td>
                                <td><select class="form-select form-select-sm" name="subscription_plan"><option value="starter" <?= $hospital['subscription_plan'] === 'starter' ? 'selected' : '' ?>>Starter</option><option value="growth" <?= $hospital['subscription_plan'] === 'growth' ? 'selected' : '' ?>>Growth</option><option value="enterprise" <?= $hospital['subscription_plan'] === 'enterprise' ? 'selected' : '' ?>>Enterprise</option></select></td>
                                <td><select class="form-select form-select-sm" name="subscription_status"><option value="active" <?= $hospital['subscription_status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="trial" <?= $hospital['subscription_status'] === 'trial' ? 'selected' : '' ?>>Trial</option><option value="paused" <?= $hospital['subscription_status'] === 'paused' ? 'selected' : '' ?>>Paused</option><option value="expired" <?= $hospital['subscription_status'] === 'expired' ? 'selected' : '' ?>>Expired</option></select></td>
                                <td><input class="form-control form-control-sm" type="date" name="subscription_expires_at" value="<?= e($hospital['subscription_expires_at'] ?: '') ?>"></td>
                                <td><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $hospital['is_active'] ? 'checked' : '' ?>></td>
                                <td><button class="btn btn-sm btn-primary" type="submit">Apply</button></td>
                            </form>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="mt-3"><a class="btn btn-outline-secondary" href="admin_dashboard.php">Back to Admin</a></div>
<?php include 'footer.php'; ?>
