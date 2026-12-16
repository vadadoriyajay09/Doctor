<?php
require_once 'db.php';
require_staff_manager();

$hospitalId = current_hospital_id();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'clinic') {
    $minutes = post('avg_consultation_minutes');
    $start = post('opd_start_time');
    $end = post('opd_end_time');
    $time = '/^([01]\d|2[0-3]):[0-5]\d$/';

    if (!ctype_digit($minutes) || (int) $minutes < 1 || (int) $minutes > 120) {
        $errors[] = 'Average consultation must be 1 to 120 minutes.';
    }
    if (!preg_match($time, $start) || !preg_match($time, $end)) {
        $errors[] = 'Enter valid OPD times.';
    } elseif ($end <= $start) {
        $errors[] = 'OPD closing time must be after the opening time.';
    }
    if (!$errors) {
        $hospitalRow = find_hospital($hospitalId);
        $logo = store_public_image($_FILES['logo'] ?? null, 'logos');
        if ($logo['error']) {
            $errors[] = $logo['error'];
        }
        $logoPath = $logo['path'] ?? $hospitalRow['logo_path'];
    }
    if (!$errors) {
        $clinicName = clip(post('hospital_name'), 150);
        if ($clinicName === '') {
            $clinicName = $hospitalRow['name'] ?? 'Clinic';
        }
        $tagline = trim(post('tagline'));
        if ($tagline === '') {
            $tagline = 'The modern workspace for seamless patient care.';
        }
        $stmt = $pdo->prepare('UPDATE hospitals SET name = ?, tagline = ?, avg_consultation_minutes = ?, opd_start_time = ?, opd_end_time = ?, online_booking = ?, address = ?, contact_mobile = ?, email = ?, logo_path = ? WHERE id = ?');
        $stmt->execute([clip($clinicName, 150), clip($tagline, 255), (int) $minutes, $start, $end, post('online_booking') === '1' ? 1 : 0, clip(post('address'), 500), clip(post('contact_mobile'), 25), clip(post('email'), 120), $logoPath, $hospitalId]);
        if ($logo['path']) {
            delete_public_image($hospitalRow['logo_path']);
        }
        $_SESSION['hospital_name'] = $clinicName;
        flash('success', 'Clinic settings saved.');
        redirect('clinic_settings.php');
    }
}

$hospital = find_hospital($hospitalId);
$links = ['Any doctor' => app_url('book.php?' . http_build_query(['h' => $hospital['code']]))];
foreach (clinic_doctors($hospitalId) as $doctor) {
    $links[doctor_label($doctor['name'])] = app_url('book.php?' . http_build_query(['h' => $hospital['code'], 'd' => $doctor['id']]));
}

$pageTitle = 'Clinic Settings';
include 'includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="row g-4">
    <div class="col-xl-6">
        <form method="post" enctype="multipart/form-data" class="unified-card" style="padding: 24px;">
            <?= csrf_field() ?><input type="hidden" name="action" value="clinic">
            <h2 class="h5 mb-3">Queue and letterhead</h2>
            <label class="form-label" for="hospitalName">Hospital / Clinic Name</label>
            <input class="form-control mb-3" id="hospitalName" name="hospital_name" maxlength="150" value="<?= e($hospital['name'] ?? '') ?>" required>
            <label class="form-label" for="tagline">Tagline (shown on login page)</label>
            <input class="form-control mb-3" id="tagline" name="tagline" maxlength="255" value="<?= e($hospital['tagline'] ?? 'The modern workspace for seamless patient care.') ?>">
            <label class="form-label" for="minutes">Average consultation (minutes)</label>
            <input class="form-control mb-3" type="number" min="1" max="120" id="minutes" name="avg_consultation_minutes" value="<?= (int) $hospital['avg_consultation_minutes'] ?>" required>
            <div class="row g-3 mb-3">
                <div class="col-6"><label class="form-label" for="start">OPD opens</label><input class="form-control" type="time" id="start" name="opd_start_time" value="<?= e(substr($hospital['opd_start_time'], 0, 5)) ?>" required></div>
                <div class="col-6"><label class="form-label" for="end">OPD closes</label><input class="form-control" type="time" id="end" name="opd_end_time" value="<?= e(substr($hospital['opd_end_time'], 0, 5)) ?>" required></div>
            </div>
            <label class="mb-3"><input type="checkbox" name="online_booking" value="1" <?= $hospital['online_booking'] ? 'checked' : '' ?>> Patients can book tokens online</label>
            <label class="form-label d-block" for="address">Clinic address</label>
            <textarea class="form-control mb-3" id="address" name="address" rows="2" maxlength="500"><?= e($hospital['address']) ?></textarea>
            <label class="form-label" for="contact">Clinic phone</label>
            <input class="form-control mb-3" id="contact" name="contact_mobile" maxlength="25" value="<?= e($hospital['contact_mobile']) ?>">
            <label class="form-label" for="clinicEmail">Clinic email</label>
            <input class="form-control mb-3" type="email" id="clinicEmail" name="email" maxlength="120" value="<?= e($hospital['email'] ?? '') ?>">
            <label class="form-label" for="clinicLogo">Clinic logo (JPG, PNG or WebP, up to 2 MB)</label>
            <?php if (!empty($hospital['logo_path'])): ?>
                <div class="mb-2"><img src="<?= e($hospital['logo_path']) ?>" alt="Clinic Logo" style="max-height:56px;border:1px solid #e2e8f0;padding:4px;border-radius:6px;"></div>
            <?php endif; ?>
            <input class="form-control mb-3" type="file" id="clinicLogo" name="logo" accept=".jpg,.jpeg,.png,.webp">
            <button class="btn btn-primary">Save clinic settings</button>
        </form>
    </div>
    <div class="col-xl-6">
        <div class="unified-card" style="padding: 24px;">
            <h2 class="h5 mb-3">Staff login link</h2>
            <p class="text-muted">Opens the login page with your clinic's name and logo. Staff can also use login.php with the hospital code <strong><?= e($hospital['code']) ?></strong>.</p>
            <?php $loginLink = app_url(hospital_login_path($hospital)); ?>
            <div class="input-group mb-4">
                <input class="form-control" value="<?= e($loginLink) ?>" readonly aria-label="Staff login link" onfocus="this.select()">
                <a class="btn btn-outline-secondary" href="<?= e($loginLink) ?>" target="_blank" rel="noopener">Open</a>
            </div>
            <h2 class="h5 mb-3">Online booking links</h2>
            <?php foreach ($links as $label => $link): ?>
                <label class="form-label"><?= e($label) ?></label>
                <div class="input-group mb-3">
                    <input class="form-control" value="<?= e($link) ?>" readonly aria-label="Booking link for <?= e($label) ?>" onfocus="this.select()">
                    <a class="btn btn-outline-secondary" href="<?= e($link) ?>" target="_blank" rel="noopener">Open</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php include 'includes/footer.php';
