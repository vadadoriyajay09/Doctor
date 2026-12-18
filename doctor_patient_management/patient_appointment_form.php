<?php
// Book an appointment (no id) or change one (?id=). Rules are in lib/appointments.php.
require_once 'db.php';
$mobile = require_portal_login();

$patients = patients_by_mobile($mobile);
$editing = null;
if (isset($_GET['id'])) {
    $editing = find_portal_appointment($mobile, (int) $_GET['id']);
    if (!$editing || !appointment_editable($editing)) {
        flash('warning', 'This appointment can no longer be changed. Changes are allowed until 11:59 PM on the day before it.');
        redirect('patient_appointments.php');
    }
}

// Only people registered under this number, each at the clinic that holds their record.
$wanted = $editing ? (int) $editing['patient_id'] : (int) (post('patient_id') ?: ($_GET['patient'] ?? 0));
$patient = null;
foreach ($patients as $row) {
    if ((int) $row['id'] === $wanted) {
        $patient = $row;
    }
}
// A patient id that is not under this number is refused, never swapped for another person.
$foreign = $wanted && !$patient;
if (!$patient && !$editing) {
    $patient = $patients[0] ?? null;
}

$hospital = $patient ? find_hospital((int) $patient['hospital_id']) : null;
$doctors = $hospital ? clinic_doctors((int) $hospital['id']) : [];
$lastDoctor = $patient ? last_doctor_id((int) $patient['id'], (int) $patient['hospital_id']) : null;
[$firstDay, $lastDay] = appointment_date_range();

$booked = null;
if ($patient && !$editing) {
    foreach (portal_appointments($mobile) as $row) {
        if ((int) $row['patient_id'] === (int) $patient['id'] && $row['status'] === 'booked' && $row['appointment_date'] >= date('Y-m-d')) {
            $booked = $row;
        }
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $patient && post('action') === 'save') {
    $doctorId = count($doctors) === 1 ? (int) $doctors[0]['id'] : (int) post('doctor_id');
    $date = post('appointment_date');
    $error = $foreign
        ? 'Choose a patient from the list.'
        : save_appointment($patient, $doctorId, $date, clip(post('note'), 255), $mobile, (int) ($editing['id'] ?? 0));
    if ($error === null) {
        $doctor = find_doctor((int) $patient['hospital_id'], $doctorId);
        flash('success', sprintf(
            '%s for %s on %s with %s. You can change or cancel it until %s.',
            $editing ? 'Appointment changed' : 'Appointment booked',
            $patient['full_name'],
            display_date($date),
            doctor_label($doctor['name']),
            appointment_deadline_text($date)
        ));
        redirect('patient_appointments.php');
    }
}

$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$chosenDoctor = $posted ? (int) post('doctor_id') : (int) ($editing['doctor_id'] ?? $lastDoctor ?? ($doctors[0]['id'] ?? 0));
$chosenDate = $posted ? post('appointment_date') : (string) ($editing['appointment_date'] ?? '');
$chosenNote = $posted ? post('note') : (string) ($editing['note'] ?? '');

$portalPage = true;
$pageTitle = $editing ? 'Change Appointment' : 'Book Appointment';
include 'includes/header.php';
?>
<div class="row justify-content-center">
<div class="col-xl-7 col-lg-9">
<?php if (!$patient): ?>
    <section class="unified-card portal-section">
        <p class="mb-0">No records are held under this mobile number. Appointments can be booked after your first visit to the clinic.</p>
    </section>
<?php else: ?>
    <section class="unified-card">
        <div class="unified-header"><h2><i class="fa-solid fa-calendar-plus" style="color: #0ea5e9;"></i> <?= $editing ? 'Change appointment' : 'New appointment' ?></h2></div>

        <?php if (count($patients) > 1 && !$editing): ?>
            <div class="unified-toolbar">
                <form method="get" class="toolbar-filters w-100">
                    <div class="flex-grow-1">
                        <label class="unified-label" for="patient">Appointment for</label>
                        <select class="form-select" id="patient" name="patient" onchange="this.form.submit()">
                            <?php foreach ($patients as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= (int) $row['id'] === (int) $patient['id'] ? 'selected' : '' ?>><?= e($row['full_name'] . ' — ' . $row['hospital_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <noscript><div class="d-flex align-items-end"><button class="unified-btn unified-btn-secondary">Choose</button></div></noscript>
                </form>
            </div>
        <?php endif; ?>

        <div class="portal-section">
            <p class="mb-3"><strong><?= e($patient['full_name']) ?></strong><br><span class="text-muted"><?= e($patient['hospital_name']) ?></span></p>

            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

            <?php if (!(int) ($hospital['online_booking'] ?? 0)): ?>
                <div class="alert alert-info mb-0">This clinic does not take online appointments at the moment. Please call the clinic.</div>
            <?php elseif (!$doctors): ?>
                <div class="alert alert-info mb-0">No doctor is available at this clinic right now. Please call the clinic.</div>
            <?php elseif ($booked): ?>
                <div class="alert alert-info mb-0">
                    <?= e($patient['full_name']) ?> already has an appointment on <strong><?= e(display_date($booked['appointment_date'])) ?></strong> with <?= e(doctor_label($booked['doctor_name'])) ?>.
                    <?php if (appointment_editable($booked)): ?>
                        <a href="patient_appointment_form.php?id=<?= (int) $booked['id'] ?>">Change that appointment</a>.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post" data-once>
                    <?= csrf_field() ?>
                    <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

                    <?php if (count($doctors) === 1): ?>
                        <div class="mb-3"><span class="form-label d-block">Doctor</span><strong><?= e(doctor_label($doctors[0]['name'])) ?></strong></div>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label" for="doctor">Doctor</label>
                            <select class="form-select" id="doctor" name="doctor_id" required>
                                <?php foreach ($doctors as $doctor): ?>
                                    <option value="<?= (int) $doctor['id'] ?>" <?= (int) $doctor['id'] === $chosenDoctor ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?><?= (int) $doctor['id'] === $lastDoctor ? ' (your last visit)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label" for="date">Date</label>
                        <input class="form-control" type="date" id="date" name="appointment_date" min="<?= e($firstDay) ?>" max="<?= e($lastDay) ?>" value="<?= e($chosenDate) ?>" required>
                        <div class="appointment-deadline mt-1">From <?= e(display_date($firstDay)) ?> to <?= e(display_date($lastDay)) ?>. You can change or cancel it until 11:59 PM on the day before.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="note">Reason for visit (optional)</label>
                        <input class="form-control" id="note" name="note" maxlength="255" value="<?= e($chosenNote) ?>" placeholder="Follow-up, fever, report check">
                    </div>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" name="action" value="save"><?= $editing ? 'Save changes' : 'Book appointment' ?></button>
                        <a class="btn btn-outline-secondary" href="patient_appointments.php">Back</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
</div>
</div>
<?php include 'includes/footer.php';
