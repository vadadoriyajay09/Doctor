<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-icon" type="button" id="sidebarToggle" aria-label="Toggle sidebar"><i class="fa-solid fa-hospital-user"></i></div>
        <div class="brand-copy">
            <span><?= e(current_hospital_name()) ?></span>
            <small><?= e(ucfirst(current_user_role())) ?> Workspace</small>
        </div>
    </div>

    <div class="sidebar-profile">
        <div class="profile-avatar">
            <?= e(strtoupper(substr($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'U', 0, 2))) ?>
            <span class="online-dot"></span>
        </div>
        <div class="profile-info">
            <?php 
                $displayName = ucwords($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User');
                if (current_user_role() === 'doctor' && stripos($displayName, 'Dr.') === false) {
                    $displayName = 'Dr. ' . $displayName;
                }
            ?>
            <strong><?= e($displayName) ?></strong>
            <span><?= e(ucwords($_SESSION['role'] ?? 'Staff')) ?> Workspace</span>
        </div>
    </div>

    <div class="sidebar-label">Patient Care</div>
    <nav class="nav flex-column">
        <a class="nav-link <?= ($currentPage ?? '') === 'index.php' ? 'active' : '' ?>" href="index.php">
            <i class="fa-solid fa-gauge-high"></i><span>Dashboard</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'view_patients.php' ? 'active' : '' ?>" href="view_patients.php">
            <i class="fa-solid fa-users"></i><span>Patients</span>
        </a>
        <a class="nav-link <?= (($currentPage ?? '') === 'view_patients.php' && ($_GET['queue'] ?? '') === '1') ? 'active' : '' ?>" href="view_patients.php?queue=1">
            <i class="fa-solid fa-list-check"></i><span>Today Queue</span>
        </a>
        <a class="nav-link <?= ($currentPage ?? '') === 'add_patient.php' ? 'active' : '' ?>" href="add_patient.php">
            <i class="fa-solid fa-user-plus"></i><span>Add Patient</span>
        </a>
        <?php if (can_manage_staff()): ?>
        <a class="nav-link <?= ($currentPage ?? '') === 'manage_staff.php' ? 'active' : '' ?>" href="manage_staff.php">
            <i class="fa-solid fa-user-gear"></i><span>Manage Staff</span>
        </a>
        <?php endif; ?>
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
        <div>
            <span>Queue</span>
            <strong><?= (int) $counts['queue'] ?></strong>
        </div>
    </div>

    <div class="sidebar-card">
        <i class="fa-solid fa-shield-heart"></i>
        <strong><?= e(current_hospital_name()) ?></strong>
        <span>Secure clinical records and revisit tracking</span>
    </div>

</aside>
