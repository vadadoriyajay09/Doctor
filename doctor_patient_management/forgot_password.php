<?php
require_once 'db.php';

if (is_logged_in()) {
    redirect('change_password.php');
}

$error = '';
$reset = $_SESSION['password_reset'] ?? null;

function reset_user(string $code, string $username): ?array
{
    $stmt = db()->prepare('SELECT u.id, u.mobile, u.hospital_id FROM users u INNER JOIN hospitals h ON h.id = u.hospital_id
        WHERE h.code = ? AND u.username = ? AND u.is_active = 1 AND h.is_active = 1 LIMIT 1');
    $stmt->execute([$code, $username]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch (post('action')) {
        case 'restart':
            unset($_SESSION['password_reset']);
            redirect('forgot_password.php');

        case 'send_otp':
            $code = isset($_POST['hospital_code']) ? post('hospital_code') : ($reset['code'] ?? '');
            $username = isset($_POST['username']) ? post('username') : ($reset['username'] ?? '');
            if ($code === '' || $username === '') {
                $error = 'Enter your hospital code and username.';
                break;
            }
            $user = reset_user($code, $username);
            $mobile = normalize_mobile($user['mobile'] ?? '');
            if ($mobile) {
                $result = send_otp($mobile, 'password_reset', (int) $user['hospital_id']);
                if (!$result['ok'] && $reset) {
                    $error = $result['error'];
                    break;
                }
            }
            $_SESSION['password_reset'] = ['code' => $code, 'username' => $username];
            $_SESSION['otp_time'] = time();
            redirect('forgot_password.php');

        case 'reset':
            if (!$reset) {
                redirect('forgot_password.php');
            }
            $password = (string) ($_POST['new_password'] ?? '');
            if (strlen($password) < 8) {
                $error = 'Use at least 8 characters for the new password.';
                break;
            }
            if ($password !== (string) ($_POST['confirm_password'] ?? '')) {
                $error = 'The two passwords do not match.';
                break;
            }
            $user = reset_user($reset['code'], $reset['username']);
            $mobile = normalize_mobile($user['mobile'] ?? '');
            if (!$mobile || !verify_otp($mobile, 'password_reset', post('otp'))['ok']) {
                $error = 'That OTP is wrong or has expired. Check it or ask for a new one.';
                break;
            }
            $stmt = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            unset($_SESSION['password_reset']);
            flash('success', 'Password changed. Sign in with the new password.');
            redirect(hospital_login_path(find_hospital((int) $user['hospital_id'])));
    }
}

$pageTitle = 'Reset Password';
include 'includes/public_header.php';
?>
<section class="public-card">
    <h1 class="h3 mb-3">Reset your password</h1>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$reset): ?>
        <form method="post">
            <?= csrf_field() ?>
            <label class="form-label" for="code">Hospital code</label>
            <input class="form-control mb-3" id="code" name="hospital_code" value="<?= e(post('hospital_code')) ?>" required autofocus>
            <label class="form-label" for="username">Username</label>
            <input class="form-control mb-3" id="username" name="username" value="<?= e(post('username')) ?>" required>
            <button class="btn btn-primary w-100" name="action" value="send_otp">Send OTP</button>
        </form>
    <?php else: ?>
        <p>If this account has a mobile number, an OTP has been sent to it. If nothing arrives, ask your clinic admin to add your number under Manage Staff.</p>
        <form method="post">
            <?= csrf_field() ?>
            <label class="form-label" for="otp">OTP</label>
            <input class="form-control mb-3" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" value="<?= e(post('otp')) ?>" required autofocus>
            <label class="form-label" for="newPassword">New password</label>
            <input class="form-control mb-3" id="newPassword" name="new_password" type="password" minlength="8" autocomplete="new-password" required>
            <label class="form-label" for="confirmPassword">Confirm new password</label>
            <input class="form-control mb-3" id="confirmPassword" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required>
            <button class="btn btn-primary w-100" name="action" value="reset">Change password</button>
        </form>
        <?php $resendAction = 'send_otp'; include 'includes/otp_resend.php'; ?>
        <form method="post" class="mt-2"><?= csrf_field() ?><button class="btn btn-link p-0" name="action" value="restart">Use a different account</button></form>
    <?php endif; ?>
</section>
<p class="text-center mt-3"><a href="login.php">Back to sign in</a></p>
<?php include 'includes/public_footer.php';
