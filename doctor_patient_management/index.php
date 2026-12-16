<?php
require_once 'db.php';
require_login();

// An admin who is not a doctor sees totals and charts, without patient names or links.
$showPatients = can_handle_patients();

$pageTitle = 'Dashboard';
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$hospitalId = current_hospital_id();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0');
$stmt->execute([$hospitalId]);
$stats = ['total' => (int) $stmt->fetchColumn()];

$stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND visit_date = ?');
$stmt->execute([$hospitalId, $today]);
$todayVisits = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND created_at >= ?');
$stmt->execute([$hospitalId, $monthStart]);
$newThisMonth = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND revisit_date = ?');
$stmt->execute([$hospitalId, $today]);
$todayRevisits = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND gender = 'Male'");
$stmt->execute([$hospitalId]);
$male = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND gender = 'Female'");
$stmt->execute([$hospitalId]);
$female = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND revisit_date >= ?');
$stmt->execute([$hospitalId, $today]);
$upcoming = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT AVG(age) FROM patients WHERE hospital_id = ? AND is_deleted = 0');
$stmt->execute([$hospitalId]);
$avgAge = round((float) $stmt->fetchColumn(), 1);

$monthlyStmt = $pdo->prepare("
    SELECT DATE_FORMAT(created_at, '%b') AS label, COUNT(*) AS total
    FROM patients
    WHERE hospital_id = ? AND is_deleted = 0 AND created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
    GROUP BY YEAR(created_at), MONTH(created_at), DATE_FORMAT(created_at, '%b')
    ORDER BY MIN(created_at)
");
$monthlyStmt->execute([$hospitalId]);
$monthlyRows = $monthlyStmt->fetchAll();

$genderStmt = $pdo->prepare("
    SELECT gender, COUNT(*) AS total
    FROM patients
    WHERE hospital_id = ? AND is_deleted = 0
    GROUP BY gender
");
$genderStmt->execute([$hospitalId]);
$genderRows = $genderStmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, full_name, mobile, gender, visit_date, created_at FROM patients WHERE hospital_id = ? AND is_deleted = 0 ORDER BY created_at DESC LIMIT 10');
$stmt->execute([$hospitalId]);
$recent = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, full_name, mobile, revisit_date, diagnosis FROM patients WHERE hospital_id = ? AND is_deleted = 0 AND revisit_date >= ? ORDER BY revisit_date ASC LIMIT 8');
$stmt->execute([$hospitalId, $today]);
$revisits = $stmt->fetchAll();

include 'includes/header.php';
?>
<section class="stats-grid">
    <?php
    $cards = [
        ['Total Patients', $stats['total'], 'fa-users', 'primary', 'view_patients.php'],
        ["Today's Visits", $todayVisits, 'fa-stethoscope', 'success', 'view_patients.php?visit_date=' . urlencode($today)],
        ['New This Month', $newThisMonth, 'fa-user-plus', 'info', 'view_patients.php?created_from=' . urlencode($monthStart)],
        ["Today's Revisits", $todayRevisits, 'fa-calendar-day', 'warning', 'view_patients.php?revisit_date=' . urlencode($today)],
        ['Male Patients', $male, 'fa-mars', 'primary', 'view_patients.php?gender=Male'],
        ['Female Patients', $female, 'fa-venus', 'danger', 'view_patients.php?gender=Female'],
        ['Upcoming Revisits', $upcoming, 'fa-calendar-check', 'info', 'view_patients.php?upcoming_revisits=1'],
        ['Average Age', $avgAge ?: 0, 'fa-cake-candles', 'success', 'view_patients.php'],
    ];
    foreach ($cards as $card): ?>
        <<?= $showPatients ? 'a href="' . e($card[4]) . '"' : 'div' ?> class="stat-card accent-<?= e($card[3]) ?>" style="text-decoration:none; color:inherit;">
            <div>
                <span><?= e($card[0]) ?></span>
                <strong><?= e((string) $card[1]) ?></strong>
            </div>
            <i class="fa-solid <?= e($card[2]) ?>"></i>
        </<?= $showPatients ? 'a' : 'div' ?>>
    <?php endforeach; ?>
</section>

<section class="unified-toolbar" style="border-radius: 12px; margin-bottom: 2rem;">
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <?php if ($showPatients): ?>
        <a href="add_patient.php" class="unified-btn unified-btn-primary"><i class="fa-solid fa-user-plus me-2"></i>Add Patient</a>
        <a href="view_patients.php" class="unified-btn unified-btn-secondary"><i class="fa-solid fa-magnifying-glass me-2"></i>Search Records</a>
        <?php else: ?>
        <a href="reports.php" class="unified-btn unified-btn-primary"><i class="fa-solid fa-chart-column me-2"></i>Reports</a>
        <a href="expenses.php" class="unified-btn unified-btn-secondary"><i class="fa-solid fa-wallet me-2"></i>Expenses</a>
        <?php endif; ?>
        <?php if (can_manage_staff()): ?>
            <a href="manage_staff.php" class="unified-btn unified-btn-secondary" style="color: #10b981;"><i class="fa-solid fa-user-gear me-2"></i>Manage Staff</a>
        <?php endif; ?>
        <button class="unified-btn unified-btn-secondary" onclick="window.print()"><i class="fa-solid fa-print me-2"></i>Print Dashboard</button>
    </div>
</section>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="unified-card">
            <div class="unified-header">
                <h2><i class="fa-solid fa-chart-area" style="color: #0ea5e9;"></i> Monthly Patient Registration</h2>
            </div>
            <div style="padding: 24px;">
                <canvas id="monthlyChart" height="120"></canvas>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="unified-card">
            <div class="unified-header">
                <h2><i class="fa-solid fa-chart-pie" style="color: #8b5cf6;"></i> Gender Distribution</h2>
            </div>
            <div style="padding: 24px;">
                <canvas id="genderChart" height="260"></canvas>
            </div>
        </div>
    </div>
</div>

<?php if ($showPatients): ?>
<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="unified-card">
            <div class="unified-header">
                <h2><i class="fa-solid fa-clock-rotate-left" style="color: #10b981;"></i> Recent Activity</h2>
                <a href="view_patients.php" class="unified-btn unified-btn-secondary">View all</a>
            </div>
            <div class="table-responsive">
                <table class="unified-table w-100">
                    <thead><tr><th>Name</th><th>Mobile</th><th>Gender</th><th>Visit</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $patient): ?>
                        <tr class="patient-row">
                            <td>
                                <div class="name-cell">
                                    <div class="table-avatar"><?= e(strtoupper(substr($patient['full_name'], 0, 1))) ?></div>
                                    <?= e($patient['full_name']) ?>
                                </div>
                            </td>
                            <td><?= e($patient['mobile']) ?></td>
                            <td><span class="status-badge bg-light"><?= e($patient['gender']) ?></span></td>
                            <td><span class="status-badge bg-info"><i class="fa-regular fa-calendar"></i> <?= e($patient['visit_date']) ?></span></td>
                            <td><a class="action-icon view" title="View Profile" href="patient_profile.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-eye"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-muted py-4">No patients yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="unified-card">
            <div class="unified-header">
                <h2><i class="fa-solid fa-calendar-check" style="color: #f59e0b;"></i> Upcoming Revisits</h2>
            </div>
            <div class="revisit-list" style="padding: 20px;">
                <?php foreach ($revisits as $row): ?>
                    <a href="patient_profile.php?id=<?= (int) $row['id'] ?>" class="revisit-item" style="border-radius: 8px; border: 1px solid #e2e8f0; padding: 16px; display: flex; align-items: center; justify-content: space-between; text-decoration: none; background: #f8fafc; transition: all 0.2s;">
                        <div style="display: flex; flex-direction: column;">
                            <strong style="color: #0f172a; font-size: 15px;"><?= e($row['full_name']) ?></strong>
                            <span style="color: #64748b; font-size: 13px; margin-top: 4px;"><?= e($row['diagnosis'] ?: 'Follow-up visit') ?></span>
                        </div>
                        <span class="status-badge bg-info"><i class="fa-regular fa-clock"></i> <?= e($row['revisit_date']) ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$revisits): ?><p class="text-muted text-center py-4 mb-0">No upcoming revisits scheduled.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = '<script>
window.dashboardData = {
    monthlyLabels: ' . json_encode(array_column($monthlyRows, 'label')) . ',
    monthlyValues: ' . json_encode(array_map('intval', array_column($monthlyRows, 'total'))) . ',
    genderLabels: ' . json_encode(array_column($genderRows, 'gender')) . ',
    genderValues: ' . json_encode(array_map('intval', array_column($genderRows, 'total'))) . '
};
</script>';
include 'includes/footer.php';
?>
