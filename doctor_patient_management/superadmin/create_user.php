<?php
require_once '../db.php';
require_super_admin_login();

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hospitalName = trim($_POST['hospital_name'] ?? '');
    $hospitalCode = strtoupper(trim($_POST['hospital_code'] ?? ''));
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($hospitalName === '' || $hospitalCode === '' || $username === '' || strlen($password) < 8) {
        $message = 'Use hospital name, hospital code, username and a password of at least 8 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO hospitals (name, code) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)');
            $stmt->execute([$hospitalName, $hospitalCode]);

            $stmt = $pdo->prepare('SELECT id FROM hospitals WHERE code = ? LIMIT 1');
            $stmt->execute([$hospitalCode]);
            $hospitalId = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE hospital_id = ? AND username = ?');
            $stmt->execute([$hospitalId, $username]);

            if ((int) $stmt->fetchColumn() > 0) {
                $message = 'This username already exists for the selected hospital.';
                $pdo->rollBack();
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (hospital_id, full_name, username, password, role) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$hospitalId, $username, $username, $hash, 'doctor']);
                $pdo->commit();

                $message = 'Hospital account and doctor user created.';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = 'Unable to create account. Make sure the multi-hospital migration has been imported.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Doctor User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">
    <form class="login-card" method="post"><?= csrf_field() ?>
        <h2 class="mb-3">Create Doctor User</h2>
        <?php if ($message): ?><div class="alert alert-info"><?= e($message) ?></div><?php endif; ?>
        <label class="form-label">Hospital Name</label>
        <input class="form-control mb-3" name="hospital_name" required>
        <label class="form-label">Hospital Code</label>
        <input class="form-control mb-3" name="hospital_code" placeholder="Example: CITYCARE" required>
        <label class="form-label">Username</label>
        <input class="form-control mb-3" name="username" required>
        <label class="form-label">Password</label>
        <input class="form-control mb-4" name="password" type="password" minlength="8" required>
        <button class="btn btn-primary w-100">Create User</button>
    </form>
</body>
</html>
