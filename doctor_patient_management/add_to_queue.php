<?php
require_once 'db.php';
require_patient_access();

$hospitalId = current_hospital_id();
$hospital = find_hospital($hospitalId);
$patient = require_patient((int) ($_GET['id'] ?? 0));
$patientId = (int) $patient['id'];
$doctors = clinic_doctors($hospitalId);
$mobile = normalize_mobile($patient['mobile']);
$self = 'add_to_queue.php?id=' . $patientId;

if (!$doctors) {
    flash('danger', 'Add an active doctor account before using the queue.');
    redirect('view_patients.php');
}

$error = '';
// Ask for the OTP only while one can still be valid; otherwise show Send OTP again.
$pending = ($_SESSION['walkin_otp'] ?? null) === $patientId . '|' . $mobile
    && time() - ($_SESSION['otp_time'] ?? 0) < (int) config('otp_expiry_minutes', 5) * 60;
$doctorId = (int) ($_POST['doctor_id'] ?? $_SESSION['walkin_doctor'] ?? $_SESSION['user_id']);
if (!find_doctor($hospitalId, $doctorId)) {
    $doctorId = (int) $doctors[0]['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['walkin_doctor'] = $doctorId;
    $options = null;

    switch (post('action')) {
        case 'send_otp':
            if (!$mobile) {
                $error = 'This mobile number is not valid. Correct it in the patient record first.';
                break;
            }
            $result = send_otp($mobile, 'walkin', $hospitalId);
            if ($result['ok']) {
                $_SESSION['walkin_otp'] = $patientId . '|' . $mobile;
                $_SESSION['otp_time'] = time();
                if (sms_driver_for($mobile) === 'log') {
                    flash('warning', 'Test mode: no SMS was sent to ' . $patient['mobile'] . '. Add this number to sms_only_to in config.php, or skip the OTP.');
                } else {
                    flash('success', 'The OTP is on its way to ' . $patient['mobile'] . '.');
                }
                redirect($self);
            }
            $error = $result['error'];
            break;

        case 'verify':
            if (!$mobile || !$pending) {
                $error = 'Send an OTP first.';
                break;
            }
            $result = verify_otp($mobile, 'walkin', post('otp'));
            if ($result['ok']) {
                $options = ['otp_verified' => true];
            } else {
                $error = $result['error'];
            }
            break;

        // Clinic staff and doctors only. Patients have no page that can do this.
        case 'skip':
            $reason = post('skip_reason');
            if (mb_strlen($reason) < 3) {
                $error = 'Enter the reason for skipping the OTP.';
            } else {
                $options = ['skip_reason' => clip($reason, 200)];
            }
            break;
    }

    if ($options !== null) {
        $token = issue_token($hospital, $doctorId, $patientId, $options + ['source' => 'walkin', 'created_by' => (int) $_SESSION['user_id']]);
        unset($_SESSION['walkin_otp'], $_SESSION['walkin_doctor']);

        if (!$token['new']) {
            flash('info', $patient['full_name'] . ' already has token ' . $token['number'] . ' today.');
        } else {
            // An unverified number may belong to someone else, so it gets no SMS.
            if (!empty($options['otp_verified'])) {
                send_token_sms($hospital, $mobile, $token);
            }
            flash('success', 'Token ' . $token['number'] . ' given to ' . $patient['full_name'] . '. Estimated time ' . date('h:i A', $token['estimate']) . '.');
        }
        redirect('queue.php?doctor_id=' . $doctorId);
    }
}

$pageTitle = 'Add to Queue';
include 'includes/header.php';

$doctorSelect = function (string $id) use ($doctors, $doctorId): void { ?>
    <label class="form-label" for="<?= e($id) ?>">Doctor</label>
    <select class="form-select mb-3" name="doctor_id" id="<?= e($id) ?>">
        <?php foreach ($doctors as $doctor): ?>
            <option value="<?= (int) $doctor['id'] ?>" <?= (int) $doctor['id'] === $doctorId ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option>
        <?php endforeach; ?>
    </select>
<?php };
?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="unified-card" style="padding: 24px;">
            <h2 class="h5 mb-1"><?= e($patient['full_name']) ?></h2>
            <p class="text-muted"><?= e($patient['mobile']) ?> · <a href="edit_patient.php?id=<?= $patientId ?>">Correct the number</a></p>

            <?php if ($pending): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <?php $doctorSelect('doctorVerify'); ?>
                    <label class="form-label" for="otp">OTP told by the patient</label>
                    <input class="form-control form-control-lg mb-3" id="otp" name="otp" inputmode="numeric" autocomplete="off" maxlength="6" required autofocus>
                    <button class="btn btn-primary w-100" name="action" value="verify">Verify and give token</button>
                </form>
                <?php $resendAction = 'send_otp'; include 'includes/otp_resend.php'; ?>
            <?php else: ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <?php $doctorSelect('doctorSend'); ?>
                    <button class="btn btn-primary w-100" name="action" value="send_otp">Send OTP</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="unified-card" style="padding: 24px;">
            <h2 class="h5">Patient cannot receive the OTP?</h2>
            <p class="text-muted">The token will be marked "Not OTP verified" and no SMS will be sent.</p>
            <form method="post">
                <?= csrf_field() ?>
                <?php $doctorSelect('doctorSkip'); ?>
                <label class="form-label" for="skipReason">Reason</label>
                <input class="form-control mb-3" id="skipReason" name="skip_reason" list="skipReasons" maxlength="200" minlength="3" required value="<?= e(post('skip_reason')) ?>">
                <datalist id="skipReasons"><option>Phone not with patient</option><option>SMS not received</option><option>No mobile phone</option></datalist>
                <button class="btn btn-outline-secondary w-100" name="action" value="skip">Skip OTP and give token</button>
            </form>
        </div>
    </div>
</div>
<?php include 'includes/footer.php';
