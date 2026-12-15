<?php
require_once '../db.php';
require_super_admin_login();

$pageTitle = 'Manage Doctors';
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_doctor') {
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($hospitalId <= 0 || $fullName === '' || $username === '' || strlen($password) < 8) {
            $errors[] = 'Select a hospital, enter doctor details, and use at least 8 characters for the password.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE hospital_id = ? AND username = ?');
            $stmt->execute([$hospitalId, $username]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'That doctor username already exists for the selected hospital.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (hospital_id, full_name, username, password, role) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$hospitalId, $fullName, $username, password_hash($password, PASSWORD_DEFAULT), 'doctor']);
                $success = 'Doctor account created successfully.';
            }
        }
    }

    if ($action === 'edit_doctor') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $username = trim($_POST['username'] ?? '');

        if ($userId > 0 && $fullName !== '' && $username !== '') {
            $stmt = $pdo->prepare('UPDATE users SET full_name = ?, mobile = ?, email = ?, username = ? WHERE id = ? AND role = "doctor"');
            $stmt->execute([$fullName, $mobile, $email, $username, $userId]);
            $success = 'Doctor details updated successfully.';
        } else {
            $errors[] = 'Doctor name and username are required.';
        }
    }

    if ($action === 'toggle_doctor') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $isActive = (int) ($_POST['is_active'] ?? 0);
        if ($userId > 0) {
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ? AND role = "doctor"');
            $stmt->execute([$isActive, $userId]);
            $success = 'Doctor status updated.';
        }
    }
}

$stmt = $pdo->prepare('SELECT h.id, h.name FROM hospitals h ORDER BY h.name');
$stmt->execute();
$hospitals = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT u.id, u.full_name, u.username, u.mobile, u.email, u.is_active, u.created_at, h.name AS hospital_name FROM users u INNER JOIN hospitals h ON h.id = u.hospital_id WHERE u.role = "doctor" ORDER BY u.created_at DESC');
$stmt->execute();
$doctors = $stmt->fetchAll();

$editDoctor = null;
if (isset($_GET['edit_doctor_id'])) {
    $editDoctorId = (int) $_GET['edit_doctor_id'];
    if ($editDoctorId > 0) {
        $stmt = $pdo->prepare('SELECT id, full_name, username, mobile, email, hospital_id FROM users WHERE id = ? AND role = "doctor"');
        $stmt->execute([$editDoctorId]);
        $editDoctor = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

include 'header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="panel mb-4">
            <div class="panel-heading"><h2><?= $editDoctor ? 'Edit Doctor' : 'Create Doctor' ?></h2></div>
            <?php if ($editDoctor): ?>
                <form method="post" class="row g-3"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="edit_doctor">
                    <input type="hidden" name="user_id" value="<?= (int) $editDoctor['id'] ?>">
                    <div class="col-12"><label class="form-label">Doctor Name</label><input class="form-control" name="full_name" value="<?= e($editDoctor['full_name'] ?: $editDoctor['username']) ?>" required></div>
                    <div class="col-12"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= e($editDoctor['username']) ?>" required></div>
                    <div class="col-12"><label class="form-label">Mobile</label><input class="form-control" name="mobile" value="<?= e($editDoctor['mobile'] ?? '') ?>"></div>
                    <div class="col-12"><label class="form-label">Email</label><input class="form-control" name="email" value="<?= e($editDoctor['email'] ?? '') ?>"></div>
                    <div class="col-12"><button class="btn btn-primary w-100" type="submit">Update Doctor</button></div>
                    <div class="col-12"><a class="btn btn-outline-secondary w-100" href="admin_doctors.php">Cancel</a></div>
                </form>
            <?php else: ?>
                <form method="post"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_doctor">
                    <div class="mb-3"><label class="form-label">Hospital</label><select class="form-select" name="hospital_id" required>
                        <option value="">Select hospital</option>
                        <?php foreach ($hospitals as $hospital): ?><option value="<?= (int) $hospital['id'] ?>"><?= e($hospital['name']) ?></option><?php endforeach; ?>
                    </select></div>
                    <div class="mb-3"><label class="form-label">Doctor Name</label><input class="form-control" name="full_name" required></div>
                    <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
                    <div class="mb-3"><label class="form-label">Password</label><input class="form-control" type="password" name="password" minlength="8" required></div>
                    <button class="btn btn-primary w-100" type="submit">Create Doctor</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="panel">
            <div class="panel-heading"><h2>Doctor List</h2></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Doctor</th><th>Hospital</th><th>Mobile</th><th>Email</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($doctors as $doctor): ?>
                        <tr>
                            <td>
                                <strong><?= e($doctor['full_name'] ?: $doctor['username']) ?></strong><br>
                                <small class="text-muted"><?= e($doctor['username']) ?></small>
                            </td>
                            <td><?= e($doctor['hospital_name']) ?></td>
                            <td><?= e($doctor['mobile'] ?: 'N/A') ?></td>
                            <td><?= e($doctor['email'] ?: 'N/A') ?></td>
                            <td><span class="badge text-bg-<?= $doctor['is_active'] ? 'success' : 'secondary' ?>"><?= $doctor['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td>
                                <a class="btn btn-sm btn-outline-primary me-2" href="admin_doctors.php?edit_doctor_id=<?= (int) $doctor['id'] ?>">Edit</a>
                                <form method="post" class="d-inline"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_doctor">
                                    <input type="hidden" name="user_id" value="<?= (int) $doctor['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $doctor['is_active'] ? 0 : 1 ?>">
                                    <button class="btn btn-sm <?= $doctor['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= $doctor['is_active'] ? 'Deactivate' : 'Activate' ?></button>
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

<div class="mt-3"><a class="btn btn-outline-secondary" href="admin_dashboard.php">Back to Admin</a></div>
<?php include 'footer.php'; ?>
