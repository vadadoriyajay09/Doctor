<?php
require_once 'db.php';
require_staff_manager();

$pageTitle = 'Manage Staff';
$errors = [];
$success = '';
$hospitalId = current_hospital_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_staff') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = in_array($_POST['role'] ?? 'staff', ['doctor', 'staff'], true) ? $_POST['role'] : 'staff';
        $mobile = post('mobile');

        if ($fullName === '' || $username === '' || strlen($password) < 8) {
            $errors[] = 'Enter the user details and use at least 8 characters for the password.';
        } elseif ($mobile !== '' && !normalize_mobile($mobile)) {
            $errors[] = 'Enter a valid 10-digit mobile number.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE hospital_id = ? AND username = ?');
            $stmt->execute([$hospitalId, $username]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'That username already exists for this hospital.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (hospital_id, full_name, username, password, role, mobile) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$hospitalId, $fullName, $username, password_hash($password, PASSWORD_DEFAULT), $role, $mobile]);
                $success = 'Staff account created successfully.';
            }
        }
    }

    if ($action === 'update_mobile') {
        $mobile = post('mobile');
        if ($mobile !== '' && !normalize_mobile($mobile)) {
            $errors[] = 'Enter a valid 10-digit mobile number.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET mobile = ? WHERE id = ? AND hospital_id = ? AND role IN ("doctor", "staff")');
            $stmt->execute([clip($mobile, 25), (int) post('user_id'), $hospitalId]);
            $success = 'Mobile number saved.';
        }
    }

    if ($action === 'change_role') {
        $userId = (int) post('user_id');
        if (!in_array(post('role'), ['doctor', 'staff'], true)) {
            $errors[] = 'Choose a valid role.';
        } elseif (post('role') === 'staff' && has_open_tokens($userId)) {
            $errors[] = 'Patients are still waiting for this doctor today. Finish or cancel their tokens first.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ? AND hospital_id = ? AND role IN ("doctor", "staff")');
            $stmt->execute([post('role'), $userId, $hospitalId]);
            $success = 'Role changed.';
        }
    }

    if ($action === 'toggle_staff') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $isActive = (int) ($_POST['is_active'] ?? 0);
        if ($userId === (int) $_SESSION['user_id']) {
            $errors[] = 'You cannot deactivate your own account.';
        } elseif ($userId > 0) {
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ? AND hospital_id = ? AND role IN ("doctor", "staff")');
            $stmt->execute([$isActive, $userId, $hospitalId]);
            $success = 'Staff status updated.';
        }
    }
}

$stmt = $pdo->prepare('SELECT id, full_name, username, mobile, role, is_active, created_at FROM users WHERE hospital_id = ? AND role IN ("doctor", "staff") ORDER BY created_at DESC');
$stmt->execute([$hospitalId]);
$staffUsers = $stmt->fetchAll();

include 'includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="unified-card mb-4">
            <div class="unified-header"><h2><i class="fa-solid fa-user-plus" style="color: #0ea5e9;"></i> Add Staff</h2></div>
            <form method="post" class="row g-3" style="padding: 24px;"><?= csrf_field() ?>
                <input type="hidden" name="action" value="create_staff">
                <div class="col-12"><label class="unified-label">Full Name</label><input class="unified-input w-100" name="full_name" required placeholder="Enter full name"></div>
                <div class="col-12"><label class="unified-label">Username</label><input type="email" class="unified-input w-100" name="username" required placeholder="Enter user email"></div>
                <div class="col-12"><label class="unified-label">Mobile (for password reset)</label><input class="unified-input w-100" type="tel" name="mobile" maxlength="25" placeholder="10-digit number"></div>
                <div class="col-12"><label class="unified-label">Password</label><input class="unified-input w-100" type="password" name="password" minlength="8" required></div>
                <div class="col-12"><label class="unified-label">Role</label>
                    <select class="unified-select w-100" name="role">
                        <option value="staff">Staff / Receptionist</option>
                        <option value="doctor">Doctor</option>
                    </select>
                </div>
                <div class="col-12"><button class="unified-btn unified-btn-primary w-100 mt-2" type="submit">Create Staff</button></div>
            </form>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="unified-card">
            <div class="unified-header"><h2><i class="fa-solid fa-users" style="color: #8b5cf6;"></i> Current Staff</h2></div>
            <div class="table-responsive">
                <table class="unified-table w-100">
                    <thead><tr><th>User</th><th>Mobile</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($staffUsers as $user): ?>
                        <tr class="patient-row">
                            <td>
                                <div class="name-cell">
                                    <div class="table-avatar" style="background: <?= $user['role'] === 'doctor' ? '#f0fdf4' : '#e0f2fe' ?>; color: <?= $user['role'] === 'doctor' ? '#166534' : '#0369a1' ?>;"><?= e(strtoupper(substr($user['full_name'] ?: $user['username'], 0, 1))) ?></div>
                                    <div>
                                        <strong><?= e($user['full_name'] ?: $user['username']) ?></strong><br>
                                        <small style="color: #64748b; font-weight: normal;"><?= e($user['username']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <form method="post" class="d-flex gap-1"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_mobile">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <input class="unified-input" style="width: 140px; height: 32px;" type="tel" name="mobile" maxlength="25" value="<?= e($user['mobile']) ?>" aria-label="Mobile of <?= e($user['full_name'] ?: $user['username']) ?>">
                                    <button class="unified-btn unified-btn-secondary" type="submit" style="height: 32px; padding: 0 12px; font-size: 12px;">Save</button>
                                </form>
                            </td>
                            <td>
                                <form method="post"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="change_role">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <select class="unified-select" style="height: 32px; padding: 0 8px;" name="role" onchange="this.form.submit()" aria-label="Role of <?= e($user['full_name'] ?: $user['username']) ?>">
                                        <option value="doctor" <?= $user['role'] === 'doctor' ? 'selected' : '' ?>>Doctor</option>
                                        <option value="staff" <?= $user['role'] === 'staff' ? 'selected' : '' ?>>Staff / Receptionist</option>
                                    </select>
                                </form>
                            </td>
                            <td><span class="status-badge <?= $user['is_active'] ? 'bg-info' : 'bg-light' ?>"><?= $user['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td>
                                <form method="post" class="d-inline"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_staff">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $user['is_active'] ? 0 : 1 ?>">
                                    <button class="unified-btn <?= $user['is_active'] ? 'unified-btn-secondary' : 'unified-btn-primary' ?>" type="submit" style="height: 32px; padding: 0 12px; font-size: 12px;"><?= $user['is_active'] ? 'Deactivate' : 'Activate' ?></button>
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

<?php include 'includes/footer.php'; ?>
