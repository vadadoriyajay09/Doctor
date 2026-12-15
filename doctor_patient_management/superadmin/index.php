<?php
require_once '../db.php';

if (is_super_admin_logged_in()) {
    redirect('admin_dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Enter both username and password.';
    } elseif (authenticate_super_admin($username, $password)) {
        session_regenerate_id(true);
        $_SESSION['super_admin'] = true;
        redirect('admin_dashboard.php');
    } else {
        $error = 'Invalid super admin credentials.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Super Admin Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">
    <form class="login-card login-table-card" method="post"><?= csrf_field() ?>
        <h2 class="mb-2">Super Admin Login</h2>
        <p class="text-muted mb-4">Static developer access for subscription and hospital management.</p>
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

        <table class="table table-borderless align-middle mb-0 login-table">
            <tbody>
                <tr>
                    <th scope="row" class="text-start pe-3">Username</th>
                    <td><input class="form-control" name="username" required></td>
                </tr>
                <tr>
                    <th scope="row" class="text-start pe-3">Password</th>
                    <td><input class="form-control" name="password" type="password" value="" required></td>
                </tr>
                <tr>
                    <td colspan="2"><button class="btn btn-primary w-100 mt-2" type="submit">Sign in</button></td>
                </tr>
            </tbody>
        </table>
    </form>
</body>
</html>
