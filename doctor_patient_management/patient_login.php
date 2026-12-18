<?php
require_once 'db.php';

if (portal_mobile()) {
    redirect('patient_portal.php');
}

$error = '';
$mobile = $_SESSION['portal_login'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch (post('action')) {
        case 'restart':
            unset($_SESSION['portal_login']);
            redirect('patient_login.php');

        case 'send_otp':
            $target = isset($_POST['mobile']) ? normalize_mobile(post('mobile')) : $mobile;
            if (!$target) {
                $error = 'Enter a valid 10-digit mobile number.';
                break;
            }
            // Limits apply to every number alike, so their message is shown without revealing anything.
            $limit = otp_limit_error($target, 'portal_login');
            if ($limit !== null) {
                $error = $limit;
                break;
            }
            // Only registered numbers get an SMS, but the page never says which those are.
            if (patients_by_mobile($target)) {
                $result = send_otp($target, 'portal_login');
                if (!$result['ok'] && $target === $mobile) {
                    $error = $result['error'];
                    break;
                }
            } else {
                record_unsent_otp($target, 'portal_login');
            }
            $_SESSION['portal_login'] = $target;
            $_SESSION['otp_time'] = time();
            redirect('patient_login.php');

        case 'verify':
            if (!$mobile) {
                redirect('patient_login.php');
            }
            $result = verify_otp($mobile, 'portal_login', post('otp'));
            if ($result['ok']) {
                session_regenerate_id(true);
                unset($_SESSION['portal_login']);
                $_SESSION['portal_mobile'] = $mobile;
                redirect('patient_portal.php');
            }
            $error = 'That OTP is wrong or has expired. Check it or ask for a new one.';
            break;
    }
}

$pageTitle = 'Patient Login';
include 'includes/public_header.php';
?>
<section class="public-card">
    <div class="mb-4">
        <p class="eyebrow mb-1">Patient Login</p>
        <h2>Welcome</h2>
        <p class="text-muted mb-0">See your token, records and appointments.</p>
    </div>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$mobile): ?>
        <form method="post">
            <?= csrf_field() ?>
            <label class="form-label" for="mobile">Mobile number given to the clinic</label>
            <div class="input-group mb-4">
                <span class="input-group-text"><i class="fa-solid fa-mobile-screen"></i></span>
                <input class="form-control" id="mobile" name="mobile" type="tel" inputmode="numeric" autocomplete="tel" placeholder="10-digit number" value="<?= e(post('mobile')) ?>" required autofocus>
            </div>
            <button class="btn btn-primary w-100" name="action" value="send_otp"><i class="fa-solid fa-paper-plane me-2"></i>Send OTP</button>
        </form>
    <?php else: ?>
        <p>If <?= e($mobile) ?> is registered with a clinic, an OTP has been sent to it.</p>
        <form method="post">
            <?= csrf_field() ?>
            <label class="form-label" for="otp">OTP</label>
            <div class="input-group mb-4">
                <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
                <input class="form-control" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
            </div>
            <button class="btn btn-primary w-100" name="action" value="verify"><i class="fa-solid fa-shield-heart me-2"></i>Log in</button>
        </form>
        <?php $resendAction = 'send_otp'; include 'includes/otp_resend.php'; ?>
        <form method="post" class="mt-2"><?= csrf_field() ?><button class="btn btn-link p-0" name="action" value="restart">Use a different number</button></form>
    <?php endif; ?>
    <p class="text-center mt-4 mb-0"><a href="login.php">I am clinic staff</a></p>
</section>
<?php include 'includes/public_footer.php';
