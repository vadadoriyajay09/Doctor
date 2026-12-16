<?php
// The admin sees the whole hospital. Everyone else sees only their own figures.
// Figures come from tokens, bills and expenses, so nothing is typed in twice.
require_once 'db.php';
require_login();

$hospitalId = current_hospital_id();
$userId = (int) $_SESSION['user_id'];
$isAdmin = is_hospital_admin();
[$from, $to] = date_range(date('Y-m-01'));
$period = [$hospitalId, $from, $to];

$fetch = static function (string $sql, array $params) use ($pdo): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
};
$amount = static function (string $sql, array $params) use ($pdo): float {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float) $stmt->fetchColumn();
};

$billsWhere = 'hospital_id = ? AND bill_date BETWEEN ? AND ? AND is_cancelled = 0';
$expensesWhere = 'hospital_id = ? AND expense_date BETWEEN ? AND ? AND is_cancelled = 0';
$visitsWhere = "hospital_id = ? AND token_date BETWEEN ? AND ? AND status = 'done'";
$name = "COALESCE(NULLIF(u.full_name, ''), u.username)";

if ($isAdmin) {
    $collected = $amount("SELECT COALESCE(SUM(total), 0) FROM bills WHERE $billsWhere", $period);
    $spent = $amount("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE $expensesWhere", $period);
    $cards = ['Collections' => money($collected), 'Expenses' => money($spent), 'Net' => ($collected < $spent ? '-' : '') . money(abs($collected - $spent)),
        'Patients seen' => (string) (int) $amount("SELECT COUNT(*) FROM queue_tokens WHERE $visitsWhere", $period)];

    // Includes past doctors, so old figures never disappear when a role changes.
    $doctors = $fetch("SELECT $name AS name, COALESCE(v.visits, 0) AS visits, COALESCE(b.bills, 0) AS bills, COALESCE(b.amount, 0) AS amount
        FROM users u
        LEFT JOIN (SELECT doctor_id, COUNT(*) AS visits FROM queue_tokens WHERE $visitsWhere GROUP BY doctor_id) v ON v.doctor_id = u.id
        LEFT JOIN (SELECT doctor_id, COUNT(*) AS bills, SUM(total) AS amount FROM bills WHERE $billsWhere GROUP BY doctor_id) b ON b.doctor_id = u.id
        WHERE u.hospital_id = ? AND (v.visits > 0 OR b.bills > 0 OR ((u.role = 'doctor' OR (u.role = 'admin' AND u.is_also_doctor = 1)) AND u.is_active = 1))
        ORDER BY amount DESC, name", array_merge($period, $period, [$hospitalId]));
    $unlinked = $fetch("SELECT COUNT(*) AS bills, COALESCE(SUM(total), 0) AS amount FROM bills WHERE $billsWhere AND doctor_id IS NULL", $period)[0];

    $collectors = $fetch("SELECT $name AS name, COUNT(*) AS bills, SUM(b.total) AS amount,
            SUM(IF(b.payment_mode = 'Cash', b.total, 0)) AS cash, SUM(IF(b.payment_mode = 'UPI', b.total, 0)) AS upi, SUM(IF(b.payment_mode = 'Card', b.total, 0)) AS card
        FROM bills b LEFT JOIN users u ON u.id = b.created_by
        WHERE b.hospital_id = ? AND b.bill_date BETWEEN ? AND ? AND b.is_cancelled = 0 GROUP BY b.created_by, u.full_name, u.username ORDER BY amount DESC", $period);
    $categories = $fetch("SELECT category, COUNT(*) AS entries, SUM(amount) AS amount FROM expenses WHERE $expensesWhere GROUP BY category ORDER BY amount DESC", $period);
} else {
    $mine = array_merge($period, [$userId]);
    $cards = [];
    if (is_clinician()) {
        $cards['Patients I saw'] = (string) (int) $amount("SELECT COUNT(*) FROM queue_tokens WHERE $visitsWhere AND doctor_id = ?", $mine);
        $cards['Fees for my patients'] = money($amount("SELECT COALESCE(SUM(total), 0) FROM bills WHERE $billsWhere AND doctor_id = ?", $mine));
    } else {
        $cards['Tokens I gave'] = (string) (int) $amount('SELECT COUNT(*) FROM queue_tokens WHERE hospital_id = ? AND token_date BETWEEN ? AND ? AND created_by = ?', $mine);
    }
    $cards['Collected by me'] = money($amount("SELECT COALESCE(SUM(total), 0) FROM bills WHERE $billsWhere AND created_by = ?", $mine));
    $cards['My expenses'] = money($amount("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE $expensesWhere AND user_id = ?", $mine));
}

$presets = [
    'Today' => [date('Y-m-d'), date('Y-m-d')],
    'This month' => [date('Y-m-01'), date('Y-m-d')],
    'Last month' => [date('Y-m-d', strtotime('first day of last month')), date('Y-m-d', strtotime('last day of last month'))],
];

$pageTitle = $isAdmin ? 'Reports' : 'My Summary';
include 'includes/header.php';
?>
<div class="unified-card mb-4"><div class="unified-toolbar" style="border: 0;">
    <form class="toolbar-filters" method="get">
        <div><label class="unified-label" for="from">From</label><input class="unified-input" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
        <div><label class="unified-label" for="to">To</label><input class="unified-input" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
        <div class="d-flex align-items-end"><button class="unified-btn unified-btn-secondary">Show</button></div>
    </form>
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($presets as $label => [$start, $end]): ?>
            <a class="unified-btn <?= $start === $from && $end === $to ? 'unified-btn-primary' : 'unified-btn-secondary' ?>" href="reports.php?from=<?= $start ?>&to=<?= $end ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div></div>

<section class="stats-grid">
    <?php foreach ($cards as $label => $figure): ?><div class="stat-card"><div><span><?= e($label) ?></span><strong><?= e($figure) ?></strong></div></div><?php endforeach; ?>
</section>

<?php if ($isAdmin): ?>
<div class="unified-card mb-4">
    <div class="unified-header"><h2>By doctor</h2></div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Doctor</th><th>Patients seen</th><th>Bills</th><th>Collections</th></tr></thead>
        <tbody>
        <?php foreach ($doctors as $row): ?><tr><td><?= e(doctor_label($row['name'])) ?></td><td><?= (int) $row['visits'] ?></td><td><?= (int) $row['bills'] ?></td><td><?= e(money($row['amount'])) ?></td></tr><?php endforeach; ?>
        <?php if ((int) $unlinked['bills']): ?><tr><td class="text-muted">No doctor recorded</td><td>—</td><td><?= (int) $unlinked['bills'] ?></td><td><?= e(money($unlinked['amount'])) ?></td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="unified-card mb-4">
    <div class="unified-header"><h2>By person who collected</h2></div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Name</th><th>Bills</th><th>Cash</th><th>UPI</th><th>Card</th><th>Total</th></tr></thead>
        <tbody>
        <?php foreach ($collectors as $row): ?><tr><td><?= e($row['name'] ?? 'Removed user') ?></td><td><?= (int) $row['bills'] ?></td><td><?= e(money($row['cash'])) ?></td><td><?= e(money($row['upi'])) ?></td><td><?= e(money($row['card'])) ?></td><td><strong><?= e(money($row['amount'])) ?></strong></td></tr><?php endforeach; ?>
        <?php if (!$collectors): ?><tr><td colspan="6" class="text-muted text-center py-4">No collections in this period.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="unified-card">
    <div class="unified-header"><h2>Expenses by category</h2><a class="unified-btn unified-btn-secondary" href="expenses.php?from=<?= e($from) ?>&to=<?= e($to) ?>">See each expense</a></div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Category</th><th>Entries</th><th>Amount</th></tr></thead>
        <tbody>
        <?php foreach ($categories as $row): ?><tr><td><?= e($row['category']) ?></td><td><?= (int) $row['entries'] ?></td><td><?= e(money($row['amount'])) ?></td></tr><?php endforeach; ?>
        <?php if (!$categories): ?><tr><td colspan="3" class="text-muted text-center py-4">No expenses in this period.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>
<p class="text-muted mt-3">"Patients seen" counts finished queue tokens. Patients seen without a token are not counted. Cancelled bills and expenses are left out.</p>
<?php include 'includes/footer.php';
