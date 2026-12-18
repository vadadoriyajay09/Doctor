<?php
// The signed-in patient's appointments: upcoming ones can be changed or cancelled until 11:59 PM the day before.
require_once 'db.php';
$mobile = require_portal_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'cancel') {
    $appointment = find_portal_appointment($mobile, (int) post('appointment_id'));
    if ($appointment && appointment_editable($appointment)) {
        $stmt = db()->prepare("UPDATE appointments SET status = 'cancelled', cancelled_by = 'patient' WHERE id = ? AND status = 'booked'");
        $stmt->execute([(int) $appointment['id']]);
        flash('success', 'Your appointment on ' . display_date($appointment['appointment_date']) . ' is cancelled.');
    } else {
        flash('warning', 'This appointment can no longer be cancelled. Please call the clinic.');
    }
    redirect('patient_appointments.php');
}

$upcoming = $history = [];
foreach (portal_appointments($mobile) as $row) {
    if ($row['status'] === 'booked' && $row['appointment_date'] >= date('Y-m-d')) {
        $upcoming[] = $row;
    } else {
        $history[] = $row;
    }
}
usort($upcoming, function ($a, $b) { return strcmp($a['appointment_date'], $b['appointment_date']); });

function appointment_status_label(array $row): array
{
    if ($row['status'] === 'cancelled') {
        return ['danger', $row['cancelled_by'] === 'clinic' ? 'Cancelled by the clinic' : 'Cancelled by you'];
    }
    if ($row['status'] === 'attended') {
        return ['success', $row['token_number'] ? 'Visited, token ' . $row['token_number'] : 'Visited'];
    }
    return $row['appointment_date'] < date('Y-m-d') ? ['secondary', 'Not attended'] : ['primary', 'Booked'];
}

$portalPage = true;
$pageTitle = 'My Appointments';
include 'includes/header.php';
?>
<section class="unified-card">
    <div class="unified-header">
        <h2><i class="fa-solid fa-calendar-check" style="color: #0ea5e9;"></i> Upcoming</h2>
        <a class="btn btn-primary btn-sm" href="patient_appointment_form.php"><i class="fa-solid fa-calendar-plus me-1"></i>Book appointment</a>
    </div>
    <?php foreach ($upcoming as $row): ?>
        <article class="appointment-item">
            <div>
                <strong class="d-block"><?= e(display_date($row['appointment_date'], 'D, d M Y')) ?></strong>
                <div><?= e($row['full_name']) ?> · <?= e(doctor_label($row['doctor_name'])) ?></div>
                <small class="text-muted"><?= e($row['hospital_name']) ?><?= $row['note'] ? ' · ' . e($row['note']) : '' ?></small>
            </div>
            <div class="appointment-actions">
                <?php if (appointment_editable($row)): ?>
                    <div class="d-flex gap-2">
                        <a class="btn btn-sm btn-outline-primary" href="patient_appointment_form.php?id=<?= (int) $row['id'] ?>">Change</a>
                        <form method="post" onsubmit="return confirm('Cancel this appointment?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="appointment_id" value="<?= (int) $row['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Cancel</button>
                        </form>
                    </div>
                    <div class="appointment-deadline mt-1">Can be changed until <?= e(appointment_deadline_text($row['appointment_date'])) ?></div>
                <?php else: ?>
                    <span class="badge text-bg-primary">Booked</span>
                    <div class="appointment-deadline mt-1">Changes are closed. Please call the clinic.</div>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$upcoming): ?><p class="text-muted text-center py-5 mb-0">No upcoming appointments.</p><?php endif; ?>
</section>

<?php if ($history): ?>
<section class="unified-card">
    <div class="unified-header"><h2><i class="fa-solid fa-clock-rotate-left" style="color: #64748b;"></i> Past and cancelled</h2></div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Date</th><th>Patient</th><th>Doctor</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $row): [$tone, $label] = appointment_status_label($row); ?>
            <tr>
                <td class="text-nowrap"><?= e(display_date($row['appointment_date'])) ?></td>
                <td><?= e($row['full_name']) ?><br><small class="text-muted"><?= e($row['hospital_name']) ?></small></td>
                <td><?= e(doctor_label($row['doctor_name'])) ?></td>
                <td><span class="badge text-bg-<?= e($tone) ?>"><?= e($label) ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php endif; ?>
<?php include 'includes/footer.php';
