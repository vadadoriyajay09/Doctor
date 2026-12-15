<aside class="sidebar" id="sidebar">
    <button class="sidebar-collapse-toggle" type="button" id="sidebarCollapseBtn" aria-label="Collapse or expand the sidebar" title="Collapse or expand the sidebar"><i class="fa-solid fa-chevron-left"></i></button>
    <div class="brand">
        <div class="brand-icon"><i class="fa-solid fa-shield-halved"></i></div>
        <div class="brand-copy">
            <span>Super Admin</span>
            <small>Subscription Hub</small>
        </div>
    </div>

    <div class="sidebar-label">Admin Workspace</div>
    <nav class="nav flex-column">
        <a class="nav-link <?= $currentPage === 'admin_dashboard.php' ? 'active' : '' ?>" href="admin_dashboard.php">
            <i class="fa-solid fa-gauge-high"></i><span>Overview</span>
        </a>
        <a class="nav-link <?= $currentPage === 'admin_hospitals.php' ? 'active' : '' ?>" href="admin_hospitals.php">
            <i class="fa-solid fa-hospital"></i><span>Hospitals</span>
        </a>
        <a class="nav-link <?= $currentPage === 'admin_doctors.php' ? 'active' : '' ?>" href="admin_doctors.php">
            <i class="fa-solid fa-user-doctor"></i><span>Doctors</span>
        </a>
        <a class="nav-link <?= $currentPage === 'admin_users.php' ? 'active' : '' ?>" href="admin_users.php">
            <i class="fa-solid fa-users"></i><span>Users</span>
        </a>
        <a class="nav-link" href="admin_logout.php">
            <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
        </a>
    </nav>
</aside>
