<?php
// Appointments that patients booked in the portal. On the day, reception turns one into a queue token.
require_once 'db.php';
require_patient_access();

$hospitalId = current_hospital_id();
$hospital = find_hospital($hospitalId);
$doctors = clinic_doctors($hospitalId);
$today = date('Y-m-d');

$from = valid_date($_GET['from'] ?? '') ? $_GET['from'] : $today;
$to = valid_date($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d', strtotime('+30 days'));
$to = max($from, $to);
// A doctor sees their own appointments first; everyone else sees all doctors.
$doctorId = isset($_GET['doctor_id']) ? (int) $_GET['doctor_id'] : (find_doctor($hospitalId, (int) $_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0);
if ($doctorId && !find_doctor($hospitalId, $doctorId)) {
    $doctorId = 0;
}
$self = 'appointments.php?' . http_build_query(['from' => $from, 'to' => $to, 'doctor_id' => $doctorId]);

function find_clinic_appointment(int $id, int $hospitalId): ?array
{
    $stmt = db()->prepare("SELECT a.*, p.full_name, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name
        FROM appointments a INNER JOIN patients p ON p.id = a.patient_id AND p.is_deleted = 0 INNER JOIN users u ON u.id = a.doctor_id
        WHERE a.id = ? AND a.hospital_id = ?");
    $stmt->execute([$id, $hospitalId]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment = find_clinic_appointment((int) post('appointment_id'), $hospitalId);

    if (!$appointment || $appointment['status'] !== 'booked') {
        flash('warning', 'This appointment is no longer open.');
        redirect($self);
    }

    if (post('action') === 'token') {
        if ($appointment['appointment_date'] !== $today) {
            flash('warning', 'A token can be given only on the day of the appointment.');
            redirect($self);
        }
        if (!find_doctor($hospitalId, (int) $appointment['doctor_id'])) {
            flash('warning', 'This doctor is no longer active. Give the patient a token from the patient page instead.');
            redirect($self);
        }
        // The patient signed in to the portal with an OTP to book, so the number is verified.
        $token = issue_token($hospital, (int) $appointment['doctor_id'], (int) $appointment['patient_id'], [
            'source' => 'online', 'otp_verified' => true, 'created_by' => (int) $_SESSION['user_id'],
        ]);
        $stmt = db()->prepare("UPDATE appointments SET status = 'attended', token_id = ? WHERE id = ? AND status = 'booked'");
        $stmt->execute([$token['id'], (int) $appointment['id']]);
        if ($token['new']) {
            send_token_sms($hospital, $appointment['booked_mobile'], $token);
            flash('success', $appointment['full_name'] . ' has token ' . $token['number'] . '.');
        } else {
            flash('info', $appointment['full_name'] . ' already has token ' . $token['number'] . ' today.');
        }
        redirect('queue.php?doctor_id=' . (int) $appointment['doctor_id']);
    }

    if (post('action') === 'cancel') {
        if ($appointment['appointment_date'] < $today) {
            flash('warning', 'A past appointment cannot be cancelled.');
            redirect($self);
        }
        $stmt = db()->prepare("UPDATE appointments SET status = 'cancelled', cancelled_by = 'clinic' WHERE id = ? AND status = 'booked'");
        $stmt->execute([(int) $appointment['id']]);
        $text = sprintf(
            '%s: the appointment of %s on %s with %s is cancelled by the clinic. Please call the clinic or book again: %s',
            $hospital['name'], $appointment['full_name'], display_date($appointment['appointment_date']),
            doctor_label($appointment['doctor_name']), app_url('patient_login.php')
        );
        $sent = send_sms($appointment['booked_mobile'], $text, 'appointment', $hospitalId);
        flash($sent ? 'success' : 'warning', 'Appointment cancelled. ' . ($sent ? 'The patient was told by SMS.' : 'The SMS could not be sent, so please call the patient.'));
        redirect($self);
    }
    redirect($self);
}

$params = [$hospitalId, $from, $to];
$scope = '';
if ($doctorId) {
    $scope = ' AND a.doctor_id = ?';
    $params[] = $doctorId;
}
$stmt = db()->prepare("SELECT a.*, p.full_name, p.mobile, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name, q.token_number
    FROM appointments a
    INNER JOIN patients p ON p.id = a.patient_id AND p.is_deleted = 0
    INNER JOIN users u ON u.id = a.doctor_id
    LEFT JOIN queue_tokens q ON q.id = a.token_id
    WHERE a.hospital_id = ? AND a.appointment_date BETWEEN ? AND ?$scope
    ORDER BY a.appointment_date, a.status = 'cancelled', a.id LIMIT 500");
$stmt->execute($params);
$appointments = $stmt->fetchAll();
$open = count(array_filter($appointments, function ($row) { return $row['status'] === 'booked'; }));

$pageTitle = 'Appointments';
include 'includes/header.php';
?>
<?php if ($notice = sms_mode_notice()): ?><div class="alert alert-warning"><?= e($notice) ?></div><?php endif; ?>
<?php if (!(int) $hospital['online_booking']): ?><div class="alert alert-info">Online booking is off in Clinic Settings, so patients cannot book new appointments. Existing ones are shown below.</div><?php endif; ?>

<div class="unified-card">
    <div class="unified-toolbar">
        <form class="toolbar-filters" method="get">
            <div><label class="unified-label" for="from">From</label><input class="unified-input" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
            <div><label class="unified-label" for="to">To</label><input class="unified-input" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
            <?php if (count($doctors) > 1): ?>
                <div><label class="unified-label" for="doctor">Doctor</label>
                    <select class="unified-input" id="doctor" name="doctor_id">
                        <option value="0">All doctors</option>
                        <?php foreach ($doctors as $doctor): ?>
                            <option value="<?= (int) $doctor['id'] ?>" <?= (int) $doctor['id'] === $doctorId ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="d-flex align-items-end"><button class="unified-btn unified-btn-secondary">Show</button></div>
        </form>
        <div class="fs-5">Booked: <strong><?= (int) $open ?></strong></div>
    </div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Date</th><th>Patient</th><th>Doctor</th><th>Reason</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($appointments as $row): ?>
            <tr>
                <td class="text-nowrap"><strong><?= e(display_date($row['appointment_date'], 'D, d M Y')) ?></strong><?= $row['appointment_date'] === $today ? ' <span class="badge text-bg-info">Today</span>' : '' ?></td>
                <td><a href="patient_profile.php?id=<?= (int) $row['patient_id'] ?>"><?= e($row['full_name']) ?></a><br><small class="text-muted"><?= e($row['mobile']) ?></small></td>
                <td><?= e(doctor_label($row['doctor_name'])) ?></td>
                <td><?= e($row['note'] ?: '—') ?></td>
                <td>
                    <?php if ($row['status'] === 'attended'): ?><span class="badge text-bg-success">Token <?= (int) $row['token_number'] ?></span>
                    <?php elseif ($row['status'] === 'cancelled'): ?><span class="badge text-bg-danger">Cancelled by <?= $row['cancelled_by'] === 'clinic' ? 'clinic' : 'patient' ?></span>
                    <?php elseif ($row['appointment_date'] < $today): ?><span class="badge text-bg-secondary">Not attended</span>
                    <?php else: ?><span class="badge text-bg-primary">Booked</span><?php endif; ?>
                </td>
                <td class="text-end">
                    <?php if ($row['status'] === 'booked' && $row['appointment_date'] >= $today): ?>
                        <div class="d-flex gap-2 justify-content-end">
                            <?php if ($row['appointment_date'] === $today): ?>
                                <form method="post" data-once><?= csrf_field() ?><input type="hidden" name="appointment_id" value="<?= (int) $row['id'] ?>"><button class="btn btn-sm btn-primary" name="action" value="token">Give token</button></form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Cancel this appointment? The patient gets an SMS.')"><?= csrf_field() ?><input type="hidden" name="appointment_id" value="<?= (int) $row['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Cancel</button></form>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$appointments): ?><tr><td colspan="6" class="text-muted text-center py-5">No appointments in this period.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include 'includes/footer.php';
