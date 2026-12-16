<?php
require_once 'db.php';
require_login();

$hospitalId = current_hospital_id();
[$from, $to] = date_range(date('Y-m-d'));

// The admin sees every bill. Others see the ones they collected or that were for their patients.
$scope = '';
$params = [$hospitalId, $from, $to];
if (!is_hospital_admin()) {
    $scope = ' AND (b.created_by = ? OR b.doctor_id = ?)';
    array_push($params, (int) $_SESSION['user_id'], (int) $_SESSION['user_id']);
}

$stmt = $pdo->prepare("SELECT b.*, p.full_name FROM bills b INNER JOIN patients p ON p.id = b.patient_id
    WHERE b.hospital_id = ? AND b.bill_date BETWEEN ? AND ?$scope ORDER BY b.bill_number DESC LIMIT 500");
$stmt->execute($params);
$bills = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT b.payment_mode, SUM(b.total) AS amount FROM bills b
    WHERE b.hospital_id = ? AND b.bill_date BETWEEN ? AND ?$scope AND b.is_cancelled = 0 GROUP BY b.payment_mode");
$stmt->execute($params);
$totals = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Bills';
include 'includes/header.php';
?>
<?php if (!is_hospital_admin()): ?><p class="text-muted">Bills you collected<?= is_clinician() ? ', or that were for your patients' : '' ?>. Other bills are on each patient's profile.</p><?php endif; ?>
<section class="stats-grid">
    <?php foreach (array_merge(['Total' => array_sum($totals)], array_replace(array_fill_keys(PAYMENT_MODES, 0), $totals)) as $label => $amount): ?>
        <div class="stat-card"><div><span><?= e($label) ?></span><strong><?= e(money($amount)) ?></strong></div></div>
    <?php endforeach; ?>
</section>
<div class="unified-card">
    <div class="unified-toolbar">
        <form class="toolbar-filters" method="get">
            <div><label class="unified-label" for="from">From</label><input class="unified-input" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
            <div><label class="unified-label" for="to">To</label><input class="unified-input" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
            <div class="d-flex align-items-end"><button class="unified-btn unified-btn-secondary">Show</button></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="unified-table w-100">
            <thead><tr><th>No.</th><th>Date</th><th>Patient</th><th>Paid by</th><th>Total</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($bills as $bill): ?>
                <tr>
                    <td><?= (int) $bill['bill_number'] ?></td>
                    <td><?= e(display_date($bill['bill_date'])) ?></td>
                    <td><?= e($bill['full_name']) ?></td>
                    <td><?= e($bill['payment_mode']) ?></td>
                    <td><?= $bill['is_cancelled'] ? '<s>' . e(money($bill['total'])) . '</s> <span class="badge text-bg-danger">Cancelled</span>' : e(money($bill['total'])) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="bill_view.php?id=<?= (int) $bill['id'] ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$bills): ?><tr><td colspan="6" class="text-muted text-center py-5">No bills in this period.<?= can_handle_patients() ? ' Open a patient to create one.' : '' ?></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include 'includes/footer.php';
