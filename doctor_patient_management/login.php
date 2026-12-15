<?php
require_once 'db.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = '';
$token = trim($_GET['t'] ?? $_POST['t'] ?? '');
$hospital = null;

if ($token !== '') {
    $hStmt = $pdo->prepare('SELECT id, name, tagline, code, logo_path FROM hospitals WHERE login_token = ? AND is_active = 1 LIMIT 1');
    $hStmt->execute([$token]);
    $hospital = $hStmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hospital) {
    $hospitalCode = $hospital['code'];
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($hospitalCode === '' || $username === '' || $password === '') {
        $error = 'Hospital code, username and password are required.';
    } else {
        $stmt = $pdo->prepare("
            SELECT u.id, u.username, u.full_name, u.password, u.role, u.hospital_id, h.name AS hospital_name
            FROM users u
            INNER JOIN hospitals h ON h.id = u.hospital_id
            WHERE h.code = ? AND u.username = ? AND u.is_active = 1 AND h.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$hospitalCode, $username]);
        $user = $stmt->fetch();

        $storedPassword = (string) ($user['password'] ?? '');
        $hashedMatch = $user && password_verify($password, $storedPassword);
        $plainTextMatch = $user && hash_equals($storedPassword, $password);
        $passwordMatches = $hashedMatch || $plainTextMatch;

        if ($passwordMatches) {
            if ($plainTextMatch) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $update->execute([$newHash, (int) $user['id']]);
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['hospital_id'] = $user['hospital_id'];
            $_SESSION['hospital_name'] = $user['hospital_name'];
            redirect('index.php');
        }

        $error = 'Invalid username or password.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Doctor Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="icon" href="assets/images/favicon.ico" type="image/x-icon" >
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">
    <section class="login-panel" style="max-width:1390px;width:92%;min-height:90vh;">
        <div class="login-art" style="display:flex;flex-direction:column;justify-content:space-between;align-items:center;text-align:center;">
            <div style="flex:1;display:flex;align-items:center;justify-content:center;width:100%;padding:12px 0;">
                <?php if ($hospital && !empty($hospital['logo_path'])): ?>
                    <img src="<?= e($hospital['logo_path']) ?>" alt="<?= e($hospital['name']) ?>" style="max-width:100%;max-height:55vh;width:auto;height:auto;object-fit:contain;border-radius:12px;">
                <?php else: ?>
                    <i class="fa-solid fa-heart-pulse"></i>
                <?php endif; ?>
            </div>
            <div style="width:100%;text-align:center;margin-top:auto;">
                <h1><?= e($hospital ? $hospital['name'] : 'Medi Patient') ?></h1>
                <p class="mb-0" style="text-align:center;margin:0 auto;"><?= e(!empty($hospital['tagline']) ? $hospital['tagline'] : 'The modern workspace for seamless patient care.') ?></p>
            </div>
        </div>
        <?php if (!$hospital): ?>
            <div class="login-card">
                <div class="mb-3">
                    <p class="eyebrow mb-1">Access Restricted</p>
                    <h2>Clinic Link Required</h2>
                </div>
                <div class="alert alert-warning mb-3">Invalid or missing clinic login link. Please use the dedicated login URL provided by your administrator.</div>
                <p class="text-center mb-0"><a href="patient_login.php">I am a patient</a></p>
            </div>
        <?php else: ?>
        <form class="login-card needs-validation" method="post" novalidate><?= csrf_field() ?>
            <input type="hidden" name="t" value="<?= e($token) ?>">
            <div class="mb-4">
                <p class="eyebrow mb-1">Doctor Login</p>
                <h2>Welcome back</h2>
            </div>
            <?php if ($flash = consume_flash()): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label">Hospital Code</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-hospital"></i></span>
                    <input type="text" name="hospital_code" class="form-control" value="<?= e($hospital['code']) ?>" readonly required>
                    <div class="invalid-feedback">Enter your hospital code.</div>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Username</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-user-doctor"></i></span>
                    <input type="text" name="username" class="form-control" required autofocus>
                    <div class="invalid-feedback">Enter your username.</div>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" name="password" class="form-control" required>
                    <div class="invalid-feedback">Enter your password.</div>
                </div>
            </div>
            <button class="btn btn-primary w-100" type="submit">
                <i class="fa-solid fa-shield-heart me-2"></i>Sign in
            </button>
            <p class="text-center mt-3 mb-0"><a href="forgot_password.php">Forgot password?</a></p>
            <p class="text-center mt-2 mb-0"><a href="patient_login.php">I am a patient</a></p>
        </form>
        <?php endif; ?>
    </section>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
</body>
</html>
