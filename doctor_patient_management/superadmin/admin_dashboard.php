<?php
require_once '../db.php';
require_super_admin_login();
ensure_subscription_columns($pdo);

$pageTitle = 'Super Admin Dashboard';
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
            $success = 'Hospital created or updated successfully.';
        }
    }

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

    if ($action === 'update_hospital') {
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $plan = trim($_POST['subscription_plan'] ?? 'starter');
        $status = trim($_POST['subscription_status'] ?? 'active');
        $expiresAt = $_POST['subscription_expires_at'] ?? null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($hospitalId > 0) {
            $stmt = $pdo->prepare('UPDATE hospitals SET subscription_plan = ?, subscription_status = ?, subscription_expires_at = ?, is_active = ? WHERE id = ?');
            $stmt->execute([$plan, $status, $expiresAt ?: null, $isActive, $hospitalId]);
            $success = 'Hospital subscription settings updated.';
        }
    }

    if ($action === 'edit_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $role = in_array($_POST['role'] ?? 'doctor', ['doctor', 'staff'], true) ? $_POST['role'] : 'doctor';

        if ($userId > 0 && $fullName !== '' && $username !== '') {
            $stmt = $pdo->prepare('UPDATE users SET full_name = ?, mobile = ?, email = ?, username = ?, role = IF(role = \'admin\', role, ?) WHERE id = ?');
            $stmt->execute([$fullName, $mobile, $email, $username, $role, $userId]);
            $success = 'User details updated.';
        } else {
            $errors[] = 'User name and username are required.';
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

$stmt = $pdo->prepare('SELECT h.id, h.name, h.code, h.subscription_plan, h.subscription_status, h.subscription_expires_at, h.is_active, (SELECT COUNT(*) FROM users u WHERE u.hospital_id = h.id) AS user_count FROM hospitals h ORDER BY h.created_at DESC');
$stmt->execute();
$hospitals = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT u.id, u.full_name, u.username, u.role, u.is_active, u.created_at, h.name AS hospital_name FROM users u INNER JOIN hospitals h ON h.id = u.hospital_id ORDER BY u.created_at DESC');
$stmt->execute();
$users = $stmt->fetchAll();

$activeUsers = 0;
$inactiveUsers = 0;
foreach ($users as $user) {
    if ((int) $user['is_active'] === 1) {
        $activeUsers++;
    } else {
        $inactiveUsers++;
    }
}

$subscriptionStatusCounts = [
    'active' => 0,
    'expired' => 0,
    'trial' => 0,
    'paused' => 0,
];
$dueHospitals = [];
$today = new DateTime('today');

foreach ($hospitals as $hospital) {
    $status = strtolower((string) ($hospital['subscription_status'] ?? 'active'));
    if (isset($subscriptionStatusCounts[$status])) {
        $subscriptionStatusCounts[$status]++;
    } else {
        $subscriptionStatusCounts['active']++;
    }

    $expiresAt = $hospital['subscription_expires_at'] ? new DateTime($hospital['subscription_expires_at']) : null;
    $daysLeft = $expiresAt ? (int) $today->diff($expiresAt)->format('%r%a') : null;
    $isDue = $status !== 'active' || ($expiresAt && $daysLeft <= 30);

    if ($isDue) {
        $dueHospitals[] = [
            'id' => (int) $hospital['id'],
            'name' => $hospital['name'],
            'code' => $hospital['code'],
            'plan' => $hospital['subscription_plan'],
            'status' => ucfirst($status),
            'expires_at' => $hospital['subscription_expires_at'],
            'days_left' => $daysLeft,
            'is_active' => (int) $hospital['is_active'],
            'user_count' => (int) $hospital['user_count'],
        ];
    }
}

include 'header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="panel text-center">
            <h3>Total Hospitals</h3>
            <h2 class="display-6 fw-bold mb-0"><?= count($hospitals) ?></h2>
            <p class="text-muted mb-0">Managed subscriptions</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="panel text-center">
            <h3>Active Users</h3>
            <h2 class="display-6 fw-bold mb-0 text-success"><?= $activeUsers ?></h2>
            <p class="text-muted mb-0">Ready for access</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="panel text-center">
            <h3>Inactive Users</h3>
            <h2 class="display-6 fw-bold mb-0 text-secondary"><?= $inactiveUsers ?></h2>
            <p class="text-muted mb-0">Needs review</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="panel text-center">
            <h3>Due Subscriptions</h3>
            <h2 class="display-6 fw-bold mb-0 text-warning"><?= count($dueHospitals) ?></h2>
            <p class="text-muted mb-0">Expiring soon or inactive</p>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <div class="panel">
            <div class="panel-heading"><h2>User Activity</h2></div>
            <canvas id="userChart" height="180"></canvas>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="panel">
            <div class="panel-heading"><h2>Hospital Subscription Status</h2></div>
            <canvas id="subscriptionChart" height="180"></canvas>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="panel">
            <div class="panel-heading"><h2>Hospitals Due for Subscription Attention</h2></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Hospital</th>
                            <th>Plan</th>
                            <th>Status</th>
                            <th>Expires</th>
                            <th>Days Left</th>
                            <th>Users</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($dueHospitals): ?>
                            <?php foreach ($dueHospitals as $hospital): ?>
                                <tr>
                                    <td><strong><?= e($hospital['name']) ?></strong><br><small class="text-muted">Code: <?= e($hospital['code']) ?></small></td>
                                    <td><?= e(ucfirst($hospital['plan'])) ?></td>
                                    <td><span class="badge text-bg-<?= $hospital['status'] === 'Expired' ? 'danger' : ($hospital['status'] === 'Suspended' ? 'warning' : 'secondary') ?>"><?= e($hospital['status']) ?></span></td>
                                    <td><?= e($hospital['expires_at'] ?: 'Not set') ?></td>
                                    <td><?= $hospital['days_left'] === null ? '—' : ($hospital['days_left'] < 0 ? 'Expired' : $hospital['days_left'] . ' days') ?></td>
                                    <td><?= (int) $hospital['user_count'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-muted text-center py-3">No hospitals are currently due for subscription action.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel">
            <div class="panel-heading"><h2>Quick Links</h2></div>
            <div class="d-grid gap-2">
                <a class="btn btn-primary" href="admin_hospitals.php">Manage Hospitals</a>
                <a class="btn btn-outline-primary" href="admin_doctors.php">Manage Doctors</a>
                <a class="btn btn-outline-secondary" href="admin_users.php">Manage Users</a>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = "
<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (window.Chart) {
      new Chart(document.getElementById('userChart'), {
        type: 'doughnut',
        data: {
          labels: ['Active Users', 'Inactive Users'],
          datasets: [{
            data: [$activeUsers, $inactiveUsers],
            backgroundColor: ['#22c55e', '#94a3b8'],
            borderWidth: 0
          }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
      });

      new Chart(document.getElementById('subscriptionChart'), {
        type: 'doughnut',
        data: {
          labels: ['Active', 'Expired', 'Trial', 'Paused'],
          datasets: [{
            data: [" . implode(', ', array_values($subscriptionStatusCounts)) . "],
            backgroundColor: ['#22c55e', '#ef4444', '#3b82f6', '#f59e0b'],
            borderWidth: 0
          }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
      });
    }
  });
</script>";
?>

<?php include 'footer.php'; ?>
