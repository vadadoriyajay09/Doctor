<?php
// Sidebar for the patient portal. Same look as includes/sidebar.php, with the patient's own pages.
$sidebarMobile = (string) portal_mobile();
$sidebarPatients = patients_by_mobile($sidebarMobile);
$sidebarClinics = array_unique(array_map('intval', array_column($sidebarPatients, 'hospital_id')));
$sidebarHospital = count($sidebarClinics) === 1 ? find_hospital(reset($sidebarClinics)) : null;
$sidebarUpcoming = count(array_filter(portal_appointments($sidebarMobile), function ($row) {
    return $row['status'] === 'booked' && $row['appointment_date'] >= date('Y-m-d');
}));
$sidebarName = $sidebarPatients[0]['full_name'] ?? 'Patient';
$sidebarLinks = [
    ['patient_portal.php', 'fa-file-medical', 'My Records'],
    ['patient_appointments.php', 'fa-calendar-check', 'My Appointments'],
    ['patient_appointment_form.php', 'fa-calendar-plus', 'Book Appointment'],
];
// Changing an appointment belongs under My Appointments; a new booking under Book Appointment.
$sidebarActive = ($currentPage ?? '') === 'patient_appointment_form.php' && isset($_GET['id']) ? 'patient_appointments.php' : ($currentPage ?? '');
?>
<aside class="sidebar" id="sidebar">
    <button class="sidebar-collapse-toggle" type="button" id="sidebarCollapseBtn" aria-label="Collapse or expand the sidebar" title="Collapse or expand the sidebar"><i class="fa-solid fa-chevron-left"></i></button>
    <div class="brand">
        <div class="brand-icon" style="overflow:hidden;">
            <?php if (!empty($sidebarHospital['logo_path'])): ?>
                <img src="<?= e($sidebarHospital['logo_path']) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;background:#fff;border-radius:8px;padding:2px;">
            <?php else: ?>
                <i class="fa-solid fa-hospital-user"></i>
            <?php endif; ?>
        </div>
        <div class="brand-copy">
            <span><?= e($sidebarHospital['name'] ?? 'Patient Portal') ?></span>
            <small>Patient Workspace</small>
        </div>
    </div>

    <div class="sidebar-profile">
        <div class="profile-avatar" style="overflow:visible;">
            <?= e(mb_strtoupper(mb_substr($sidebarName, 0, 2))) ?>
            <span class="online-dot"></span>
        </div>
        <div class="profile-info">
            <strong><?= e($sidebarName) ?></strong>
            <span><?= e(mask_mobile($sidebarMobile)) ?></span>
        </div>
    </div>

    <div class="sidebar-label">My Health</div>
    <nav class="nav flex-column">
        <?php foreach ($sidebarLinks as [$href, $icon, $label]): ?>
            <a class="nav-link <?= $sidebarActive === $href ? 'active' : '' ?>" href="<?= e($href) ?>">
                <i class="fa-solid <?= e($icon) ?>"></i><span><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
        <form method="post" action="patient_logout.php" class="m-0">
            <?= csrf_field() ?>
            <button class="nav-link nav-link-button" type="submit"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></button>
        </form>
    </nav>

    <div class="sidebar-metrics">
        <div>
            <span>Records</span>
            <strong><?= count($sidebarPatients) ?></strong>
        </div>
        <div>
            <span>Upcoming</span>
            <strong><?= (int) $sidebarUpcoming ?></strong>
        </div>
    </div>

    <div class="sidebar-card">
        <i class="fa-solid fa-shield-heart"></i>
        <strong><?= e($sidebarHospital['name'] ?? 'Your clinics') ?></strong>
        <span>Your records, tokens and appointments in one place</span>
    </div>
</aside>
