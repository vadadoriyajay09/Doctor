<?php
// Public booking page: book.php?h=HOSPITALCODE or book.php?h=HOSPITALCODE&d=DOCTORID
require_once 'db.php';

const MAX_PATIENTS_PER_MOBILE = 8;

$code = is_string($_GET['h'] ?? null) ? trim($_GET['h']) : '';
$stmt = db()->prepare('SELECT * FROM hospitals WHERE code = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$code]);
$hospital = $stmt->fetch() ?: null;
$hospitalId = (int) ($hospital['id'] ?? 0);
$doctors = $hospital ? clinic_doctors($hospitalId) : [];
$linkDoctor = (int) ($_GET['d'] ?? 0);
$fixedDoctor = $linkDoctor ? find_doctor($hospitalId, $linkDoctor) : (count($doctors) === 1 ? $doctors[0] : null);
$self = 'book.php?' . http_build_query(['h' => $code] + ($linkDoctor ? ['d' => $linkDoctor] : []));

$closed = null;
if (!$hospital || !$doctors || ($linkDoctor && !$fixedDoctor)) {
    $closed = 'This booking link is not valid. Please check it with the clinic.';
} elseif (!(int) $hospital['online_booking']) {
    $closed = 'Online booking is off at this clinic. Please call or visit.';
} elseif (date('H:i:s') >= $hospital['opd_end_time']) {
    $closed = 'Booking for today has closed. Please try again tomorrow.';
}

$error = '';
$booking = $_SESSION['booking'] ?? null;
if ($booking && $booking['hospital_id'] !== $hospitalId) {
    $booking = null;
}
$step = !$booking ? 'mobile' : ($booking['verified'] ? 'patient' : 'otp');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$closed) {
    switch (post('action')) {
        case 'restart':
            unset($_SESSION['booking']);
            redirect($self);

        case 'send_otp':
            $mobile = isset($_POST['mobile']) ? normalize_mobile(post('mobile')) : ($booking['mobile'] ?? null);
            if (!$mobile) {
                $error = 'Enter a valid 10-digit mobile number.';
                break;
            }
            $result = send_otp($mobile, 'booking', $hospitalId);
            if ($result['ok']) {
                $_SESSION['booking'] = ['hospital_id' => $hospitalId, 'mobile' => $mobile, 'verified' => false];
                $_SESSION['otp_time'] = time();
                redirect($self);
            }
            $error = $result['error'];
            break;

        case 'verify':
            if ($step !== 'otp') {
                redirect($self);
            }
            $result = verify_otp($booking['mobile'], 'booking', post('otp'));
            if ($result['ok']) {
                session_regenerate_id(true);
                $_SESSION['booking']['verified'] = true;
                $_SESSION['portal_mobile'] = $booking['mobile'];
                redirect($self);
            }
            $error = $result['error'];
            break;

        case 'book':
            if ($step !== 'patient') {
                redirect($self);
            }
            $mobile = $booking['mobile'];
            $doctor = $fixedDoctor ?: find_doctor($hospitalId, (int) post('doctor_id'));
            $patientId = (int) post('patient_id');
            $known = patients_by_mobile($mobile, $hospitalId);

            if (!$doctor) {
                $error = 'Choose a doctor.';
            } elseif ($patientId) {
                if (!in_array($patientId, array_map('intval', array_column($known, 'id')), true)) {
                    $error = 'Choose a patient from the list.';
                }
            } else {
                $name = (string) preg_replace('/\s+/u', ' ', post('full_name'));
                $age = post('age');
                if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
                    $error = "Enter the patient's full name.";
                } elseif (!ctype_digit($age) || (int) $age > 120) {
                    $error = 'Enter the age in years, from 0 to 120.';
                } elseif (!in_array(post('gender'), ['Male', 'Female', 'Other'], true)) {
                    $error = 'Select the gender.';
                } else {
                    // Entering a name that is already held must not create a second record.
                    foreach ($known as $row) {
                        if (mb_strtolower($row['full_name']) === mb_strtolower($name)) {
                            $patientId = (int) $row['id'];
                        }
                    }
                    if (!$patientId && count($known) >= MAX_PATIENTS_PER_MOBILE) {
                        $error = 'This number already has many patients. Please contact the clinic.';
                    } elseif (!$patientId) {
                        $stmt = db()->prepare('INSERT INTO patients (hospital_id, full_name, mobile, email, age, gender, visit_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$hospitalId, $name, $mobile, '', (int) $age, post('gender'), date('Y-m-d')]);
                        $patientId = (int) db()->lastInsertId();
                    }
                }
            }

            if (!$error) {
                $token = issue_token($hospital, (int) $doctor['id'], $patientId, ['source' => 'online', 'otp_verified' => true]);
                if ($token['new']) {
                    send_token_sms($hospital, $mobile, $token);
                    flash('success', 'Booked. Your token number is ' . $token['number'] . '. Estimated time ' . date('h:i A', $token['estimate']) . '.');
                } else {
                    flash('info', 'You already have token ' . $token['number'] . ' for today.');
                }
                unset($_SESSION['booking']);
                redirect('patient_portal.php');
            }
            break;
    }
}

$known = $step === 'patient' ? patients_by_mobile($booking['mobile'], $hospitalId) : [];
$pageTitle = 'Book a Token' . ($hospital ? ' — ' . $hospital['name'] : '');
$publicHospital = $hospital;
include 'includes/public_header.php';
?>
<section class="public-card">
    <p class="eyebrow mb-1">Book today's token</p>
    <h1 class="h3 mb-1"><?= e($hospital['name'] ?? 'Clinic') ?></h1>
    <?php if ($fixedDoctor): ?><p class="text-muted"><?= e(doctor_label($fixedDoctor['name'])) ?></p><?php endif; ?>

    <?php if ($closed): ?>
        <div class="alert alert-info mt-3 mb-0"><?= e($closed) ?></div>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-danger mt-3"><?= e($error) ?></div><?php endif; ?>

        <?php if ($step === 'mobile'): ?>
            <form method="post" class="mt-3">
                <?= csrf_field() ?>
                <label class="form-label" for="mobile">Mobile number</label>
                <input class="form-control form-control-lg mb-3" id="mobile" name="mobile" type="tel" inputmode="numeric" autocomplete="tel" placeholder="10-digit number" value="<?= e(post('mobile')) ?>" required autofocus>
                <button class="btn btn-primary btn-lg w-100" name="action" value="send_otp">Send OTP</button>
            </form>

        <?php elseif ($step === 'otp'): ?>
            <p class="mt-3">Enter the OTP sent to <?= e($booking['mobile']) ?>.</p>
            <form method="post">
                <?= csrf_field() ?>
                <label class="form-label" for="otp">OTP</label>
                <input class="form-control form-control-lg mb-3" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
                <button class="btn btn-primary btn-lg w-100" name="action" value="verify">Verify</button>
            </form>
            <?php $resendAction = 'send_otp'; include 'includes/otp_resend.php'; ?>

        <?php else: ?>
            <?php $chosen = isset($_POST['patient_id']) ? (int) post('patient_id') : (int) ($known[0]['id'] ?? 0); ?>
            <form method="post" class="mt-3">
                <?= csrf_field() ?>
                <?php if (!$fixedDoctor): ?>
                    <label class="form-label" for="doctor">Doctor</label>
                    <select class="form-select mb-3" id="doctor" name="doctor_id" required>
                        <?php foreach ($doctors as $doctor): ?>
                            <option value="<?= (int) $doctor['id'] ?>" <?= (int) post('doctor_id') === (int) $doctor['id'] ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($known): ?>
                    <span class="form-label d-block">Who is the token for?</span>
                    <?php foreach ($known as $row): ?>
                        <label class="public-choice"><input type="radio" name="patient_id" value="<?= (int) $row['id'] ?>" <?= $chosen === (int) $row['id'] ? 'checked' : '' ?>> <?= e($row['full_name']) ?></label>
                    <?php endforeach; ?>
                    <label class="public-choice mb-3"><input type="radio" name="patient_id" value="0" <?= $chosen === 0 ? 'checked' : '' ?>> Someone else</label>
                <?php else: ?>
                    <input type="hidden" name="patient_id" value="0">
                <?php endif; ?>

                <div id="newPatient">
                    <label class="form-label" for="fullName">Patient's full name</label>
                    <input class="form-control mb-3" id="fullName" name="full_name" maxlength="150" autocomplete="name" value="<?= e(post('full_name')) ?>">
                    <div class="row g-3 mb-3">
                        <div class="col-6"><label class="form-label" for="age">Age (years)</label><input class="form-control" id="age" name="age" type="number" min="0" max="120" value="<?= e(post('age')) ?>"></div>
                        <div class="col-6"><label class="form-label" for="gender">Gender</label>
                            <select class="form-select" id="gender" name="gender"><option value="">Select</option>
                                <?php foreach (['Male', 'Female', 'Other'] as $gender): ?><option <?= post('gender') === $gender ? 'selected' : '' ?>><?= $gender ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <button class="btn btn-primary btn-lg w-100" name="action" value="book">Get my token</button>
            </form>
            <script>
            (function () {
                var box = document.getElementById('newPatient');
                function update() {
                    var picked = document.querySelector('input[type=radio][name=patient_id]:checked');
                    box.hidden = !!picked && picked.value !== '0';
                }
                document.querySelectorAll('input[type=radio][name=patient_id]').forEach(function (radio) { radio.addEventListener('change', update); });
                update();
            })();
            </script>
        <?php endif; ?>

        <?php if ($step !== 'mobile'): ?>
            <form method="post" class="mt-2"><?= csrf_field() ?><button class="btn btn-link p-0" name="action" value="restart">Use a different number</button></form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<p class="text-center mt-3"><a href="patient_login.php">Already booked? See your token and records</a></p>
<?php include 'includes/public_footer.php';
