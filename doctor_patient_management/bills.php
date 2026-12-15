<?php
require_once 'db.php';
require_login();

$hospitalId = current_hospital_id();
$from = valid_date($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d');
$to = valid_date($_GET['to'] ?? '') ? $_GET['to'] : $from;
if ($to < $from) {
    $to = $from;
}

$stmt = $pdo->prepare('SELECT b.*, p.full_name FROM bills b INNER JOIN patients p ON p.id = b.patient_id
    WHERE b.hospital_id = ? AND b.bill_date BETWEEN ? AND ? ORDER BY b.bill_number DESC LIMIT 500');
$stmt->execute([$hospitalId, $from, $to]);
$bills = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT payment_mode, SUM(total) AS amount FROM bills
    WHERE hospital_id = ? AND bill_date BETWEEN ? AND ? AND is_cancelled = 0 GROUP BY payment_mode');
$stmt->execute([$hospitalId, $from, $to]);
$totals = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Bills';
include 'includes/header.php';
?>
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
            <?php if (!$bills): ?><tr><td colspan="6" class="text-muted text-center py-5">No bills in this period. Open a patient to create one.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include 'includes/footer.php';
