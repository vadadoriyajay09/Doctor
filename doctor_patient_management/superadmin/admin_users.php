<?php
require_once '../db.php';
require_super_admin_login();

$pageTitle = 'Manage Users';
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = in_array($_POST['role'] ?? 'staff', ['doctor', 'staff', 'admin'], true) ? $_POST['role'] : 'staff';

        if ($hospitalId <= 0 || $fullName === '' || $username === '' || strlen($password) < 8) {
            $errors[] = 'Select a hospital, enter the user details, and use at least 8 characters for the password.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE hospital_id = ? AND username = ?');
            $stmt->execute([$hospitalId, $username]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'That username already exists for the selected hospital.';
            } elseif ($role === 'admin' && hospital_admin($hospitalId)) {
                $errors[] = 'This hospital already has an admin. Create the user with another role, then use Make admin.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (hospital_id, full_name, username, password, role) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$hospitalId, $fullName, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                $success = 'Staff account created successfully.';
            }
        }
    }

    if ($action === 'make_admin') {
        $error = set_hospital_admin((int) ($_POST['user_id'] ?? 0));
        if ($error) {
            $errors[] = $error;
        } else {
            $success = 'Hospital admin changed.';
        }
    }

    if ($action === 'toggle_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $isActive = (int) ($_POST['is_active'] ?? 0);
        if ($userId > 0) {
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
            $stmt->execute([$isActive, $userId]);
            $success = 'User status updated.';
        }
    }
}

$stmt = $pdo->prepare('SELECT id, name FROM hospitals ORDER BY name');
$stmt->execute();
$hospitals = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT u.id, u.full_name, u.username, u.role, u.is_also_doctor, u.is_active, h.name AS hospital_name FROM users u INNER JOIN hospitals h ON h.id = u.hospital_id ORDER BY u.created_at DESC');
$stmt->execute();
$users = $stmt->fetchAll();
include 'header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
<div class="row g-4">
    <div class="col-xl-4">
        <div class="panel mb-4">
            <div class="panel-heading"><h2>Add Staff / Doctor</h2></div>
            <form method="post" class="row g-3"><?= csrf_field() ?>
                <input type="hidden" name="action" value="create_user">
                <div class="col-12"><label class="form-label">Hospital</label><select class="form-select" name="hospital_id" required><option value="">Select hospital</option><?php foreach ($hospitals as $hospital): ?><option value="<?= (int) $hospital['id'] ?>"><?= e($hospital['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label">Full Name</label><input class="form-control" name="full_name" required></div>
                <div class="col-12"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
                <div class="col-12"><label class="form-label">Password</label><input class="form-control" type="password" name="password" minlength="8" required></div>
                <div class="col-12"><label class="form-label">Role</label><select class="form-select" name="role"><option value="staff">Staff / Receptionist</option><option value="doctor">Doctor</option><option value="admin">Hospital Admin</option></select></div>
                <div class="col-12"><button class="btn btn-primary w-100" type="submit">Create User</button></div>
            </form>
        </div>
    </div>
    <div class="col-xl-8">
        <div class="panel">
            <div class="panel-heading"><h2>User Management</h2></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Hospital</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($users as $user): ?>
                        <tr>
                            <td><strong><?= e($user['full_name'] ?: $user['username']) ?></strong><br><small class="text-muted"><?= e($user['username']) ?></small></td><td><?= e($user['hospital_name']) ?></td>
                            <td><span class="badge text-bg-light text-dark "><?= e(role_label($user)) ?></span></td>
                            <td><span class="badge text-bg-<?= $user['is_active'] ? 'success' : 'secondary' ?>"><?= $user['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td>
                                <form method="post" class="d-inline"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_user">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $user['is_active'] ? 0 : 1 ?>">
                                    <button class="btn btn-sm <?= $user['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= $user['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                                <?php if ($user['role'] !== 'admin' && $user['is_active']): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Make this user the hospital admin? Any current admin goes back to being a doctor or staff.')"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="make_admin">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <button class="btn btn-sm btn-outline-primary" type="submit">Make admin</button>
                                </form>
                                <?php endif; ?>
                            </td>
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
