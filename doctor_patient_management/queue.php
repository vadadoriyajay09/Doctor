<?php
require_once 'db.php';
require_patient_access();

$hospitalId = current_hospital_id();
$hospital = find_hospital($hospitalId);
$doctors = clinic_doctors($hospitalId);

// A doctor opens their own queue; everyone else starts with the first doctor.
$doctorId = (int) ($_POST['doctor_id'] ?? $_GET['doctor_id'] ?? 0);
if (!find_doctor($hospitalId, $doctorId)) {
    $doctorId = find_doctor($hospitalId, (int) $_SESSION['user_id']) ? (int) $_SESSION['user_id'] : (int) ($doctors[0]['id'] ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $doctorId) {
    $error = change_queue($hospitalId, $doctorId, post('action'), (int) post('token_id'));
    if ($error) {
        flash('warning', $error);
    } elseif (in_array(post('action'), ['skip', 'cancel'], true)) {
        $notice = notify_queue_change($hospital, (int) post('token_id'), post('action'));
        flash($notice['type'], $notice['message']);
    }
    redirect('queue.php?doctor_id=' . $doctorId);
}

$tokens = $doctorId ? todays_queue($hospital, $doctorId) : [];
$current = null;
$tally = ['waiting' => 0, 'consulting' => 0, 'done' => 0, 'skipped' => 0, 'cancelled' => 0];
foreach ($tokens as $token) {
    $tally[$token['status']]++;
    if ($token['status'] === 'consulting') {
        $current = $token;
    }
}
$badges = ['waiting' => 'info', 'consulting' => 'success', 'done' => 'secondary', 'skipped' => 'warning', 'cancelled' => 'danger'];

/** One queue button, sent as its own POST form. */
function queue_button(int $doctorId, int $tokenId, string $action, string $label, string $class, bool $disabled = false): string
{
    return '<form method="post" class="d-inline">' . csrf_field()
        . '<input type="hidden" name="doctor_id" value="' . $doctorId . '">'
        . '<input type="hidden" name="token_id" value="' . $tokenId . '">'
        . '<button class="btn ' . $class . '" name="action" value="' . $action . '"' . ($disabled ? ' disabled' : '') . '>' . e($label) . '</button></form>';
}

$pageTitle = "Today's Queue";
include 'includes/header.php';
?>
<?php if ($notice = sms_mode_notice()): ?><div class="alert alert-warning"><?= e($notice) ?></div><?php endif; ?>

<?php if (!$doctors): ?>
    <div class="alert alert-info">Add an active doctor account before using the queue.</div>
<?php else: ?>
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="unified-card queue-now h-100">
            <span class="eyebrow">Now consulting</span>
            <div class="queue-now-number"><?= $current ? (int) $current['token_number'] : '—' ?></div>
            <?php if ($current): ?>
                <strong><?= e($current['full_name']) ?></strong>
                <div class="d-flex gap-2 flex-wrap justify-content-center mt-3">
                    <a class="btn btn-sm btn-outline-primary" href="patient_profile.php?id=<?= (int) $current['patient_id'] ?>">Open profile</a>
                    <?php if (is_clinician()): ?>
                        <a class="btn btn-sm btn-outline-primary" href="prescription_form.php?patient_id=<?= (int) $current['patient_id'] ?>">Write prescription</a>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-outline-primary" href="bill_form.php?patient_id=<?= (int) $current['patient_id'] ?>">Create bill</a>
                </div>
            <?php else: ?>
                <span class="text-muted">No patient is with the doctor</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="unified-card h-100" style="padding: 24px;">
            <form method="get" class="mb-3">
                <label class="unified-label" for="doctorSelect">Doctor</label>
                <select class="unified-select w-100" id="doctorSelect" name="doctor_id" onchange="this.form.submit()">
                    <?php foreach ($doctors as $doctor): ?>
                        <option value="<?= (int) $doctor['id'] ?>" <?= (int) $doctor['id'] === $doctorId ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <div class="d-flex gap-2 flex-wrap mb-3">
                <?= queue_button($doctorId, 0, 'next', $tally['waiting'] || !$current ? 'Call next patient' : 'Finish current patient', 'btn-primary', !$tally['waiting'] && !$current) ?>
                <a class="btn btn-outline-secondary" href="view_patients.php">Add existing patient</a>
                <a class="btn btn-outline-secondary" href="add_patient.php">New patient</a>
            </div>
            <div class="text-muted">
                <?= $tally['waiting'] ?> waiting, <?= $tally['done'] ?> done, <?= $tally['skipped'] ?> skipped.
                Average consultation: <?= (int) $hospital['avg_consultation_minutes'] ?> minutes.
            </div>
        </div>
    </div>
</div>

<div class="unified-card">
    <div class="unified-header"><h2><i class="fa-solid fa-clipboard-list" style="color: #0ea5e9;"></i> Tokens for <?= e(date('d M Y')) ?></h2></div>
    <div class="table-responsive">
        <table class="unified-table w-100">
            <thead><tr><th>Token</th><th>Patient</th><th>Source</th><th>Estimated time</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($tokens as $token): $id = (int) $token['id']; ?>
                <tr>
                    <td><strong class="fs-5"><?= (int) $token['token_number'] ?></strong></td>
                    <td>
                        <a href="patient_profile.php?id=<?= (int) $token['patient_id'] ?>"><?= e($token['full_name']) ?></a><br>
                        <small class="text-muted"><?= e($token['mobile']) ?></small>
                        <?php if (!$token['otp_verified']): ?>
                            <span class="badge text-bg-warning" title="<?= e($token['otp_skip_reason']) ?>">Not OTP verified</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $token['source'] === 'online' ? 'Online' : 'Walk-in' ?></td>
                    <td><?= $token['live_estimate'] ? e(date('h:i A', $token['live_estimate'])) : '—' ?></td>
                    <td><span class="badge text-bg-<?= $badges[$token['status']] ?>"><?= e(ucfirst($token['status'])) ?></span></td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-1 flex-wrap">
                        <?php if ($token['status'] === 'waiting'): ?>
                            <?= queue_button($doctorId, $id, 'call', 'Call', 'btn-sm btn-outline-primary') ?>
                            <?= queue_button($doctorId, $id, 'skip', 'Skip', 'btn-sm btn-outline-secondary') ?>
                            <?= queue_button($doctorId, $id, 'cancel', 'Cancel', 'btn-sm btn-outline-danger') ?>
                        <?php elseif ($token['status'] === 'consulting'): ?>
                            <?= queue_button($doctorId, $id, 'done', 'Done', 'btn-sm btn-success') ?>
                            <?= queue_button($doctorId, $id, 'skip', 'Skip', 'btn-sm btn-outline-secondary') ?>
                        <?php elseif ($token['status'] === 'skipped'): ?>
                            <?= queue_button($doctorId, $id, 'requeue', 'Back to queue', 'btn-sm btn-outline-primary') ?>
                            <?= queue_button($doctorId, $id, 'cancel', 'Cancel', 'btn-sm btn-outline-danger') ?>
                        <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$tokens): ?><tr><td colspan="6" class="text-center text-muted py-5">No tokens yet today.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php
// Keep the list fresh so new online bookings appear by themselves.
$extraScripts = '<script>setTimeout(function () { location.href = "queue.php?doctor_id=' . $doctorId . '"; }, 30000);</script>';
include 'includes/footer.php';
