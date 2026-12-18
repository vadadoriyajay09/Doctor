<?php
$sidebarHospital = function_exists('find_hospital') ? find_hospital(current_hospital_id()) : null;
$sidebarUserPhoto = null;
if (isset($pdo, $_SESSION['user_id'])) {
    $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([(int) $_SESSION['user_id']]);
    $sidebarUserPhoto = $uStmt->fetch()['profile_image'] ?? null;
}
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
            <span><?= e(current_hospital_name()) ?></span>
            <small><?= e(ucfirst(current_user_role())) ?> Workspace</small>
        </div>
    </div>

    <div class="sidebar-profile">
        <div class="profile-avatar" style="overflow:visible;">
            <?php if (!empty($sidebarUserPhoto)): ?>
                <img src="<?= e($sidebarUserPhoto) ?>" alt="Profile" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
            <?php else: ?>
                <?= e(strtoupper(substr($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'U', 0, 2))) ?>
            <?php endif; ?>
            <span class="online-dot"></span>
        </div>
        <div class="profile-info">
            <?php 
                $displayName = ucwords($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User');
                if (is_clinician() && stripos($displayName, 'Dr.') === false) {
                    $displayName = 'Dr. ' . $displayName;
                }
            ?>
            <strong><?= e($displayName) ?></strong>
            <span><?= e(ucwords($_SESSION['role'] ?? 'Staff')) ?> Workspace</span>
        </div>
    </div>

    <div class="sidebar-label"><?= can_handle_patients() ? 'Patient Care' : 'Management' ?></div>
    <nav class="nav flex-column">
        <a class="nav-link <?= ($currentPage ?? '') === 'index.php' ? 'active' : '' ?>" href="index.php">
            <i class="fa-solid fa-gauge-high"></i><span>Dashboard</span>
        </a>
        <?php if (can_handle_patients()): ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'view_patients.php' ? 'active' : '' ?>" href="view_patients.php">
            <i class="fa-solid fa-users"></i><span>Patients</span>
        </a>
        <a class="nav-link <?= in_array($currentPage ?? '', ['queue.php', 'add_to_queue.php'], true) ? 'active' : '' ?>" href="queue.php">
            <i class="fa-solid fa-list-check"></i><span>Today Queue</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'appointments.php' ? 'active' : '' ?>" href="appointments.php">
            <i class="fa-solid fa-calendar-check"></i><span>Appointments</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'add_patient.php' ? 'active' : '' ?>" href="add_patient.php">
            <i class="fa-solid fa-user-plus"></i><span>Add Patient</span>
        </a>
        <?php endif; ?>
        <a class="nav-link <?= in_array($currentPage ?? '', ['bills.php', 'bill_form.php'], true) ? 'active' : '' ?>" href="bills.php">
            <i class="fa-solid fa-receipt"></i><span>Bills</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'expenses.php' ? 'active' : '' ?>" href="expenses.php">
            <i class="fa-solid fa-wallet"></i><span>Expenses</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'reports.php' ? 'active' : '' ?>" href="reports.php">
            <i class="fa-solid fa-chart-column"></i><span><?= is_hospital_admin() ? 'Reports' : 'My Summary' ?></span>
        </a>
        <?php if (is_clinician()): ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'rx_templates.php' ? 'active' : '' ?>" href="rx_templates.php">
            <i class="fa-solid fa-prescription"></i><span>Saved Medicines</span>
        </a>
        <?php endif; ?>
        <?php if (can_manage_records()): ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'sms_logs.php' ? 'active' : '' ?>" href="sms_logs.php">
            <i class="fa-solid fa-comment-sms"></i><span>SMS Log</span>
        </a>
        <?php endif; ?>
        <?php if (can_manage_staff()): ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'clinic_settings.php' ? 'active' : '' ?>" href="clinic_settings.php">
            <i class="fa-solid fa-gear"></i><span>Clinic Settings</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'manage_staff.php' ? 'active' : '' ?>" href="manage_staff.php">
            <i class="fa-solid fa-user-gear"></i><span>Manage Staff</span>
        </a>
        <?php endif; ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'profile.php' ? 'active' : '' ?>" href="profile.php">
            <i class="fa-solid fa-id-badge"></i><span>My Profile</span>
        </a>
        <a class="nav-link" href="logout.php">
            <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
        </a>
    </nav>

    <?php $counts = sidebar_counts($pdo); ?>
    <div class="sidebar-metrics">
        <div>
            <span>Active Staff</span>
            <strong><?= (int) $counts['users'] ?></strong>
        </div>
        <?php if (can_handle_patients()): ?>
        <div>
            <span>Queue</span>
            <strong><?= (int) $counts['queue'] ?></strong>
        </div>
        <?php endif; ?>
    </div>

    <div class="sidebar-card">
        <i class="fa-solid fa-shield-heart"></i>
        <strong><?= e(current_hospital_name()) ?></strong>
        <span>Secure clinical records and revisit tracking</span>
    </div>

</aside>
