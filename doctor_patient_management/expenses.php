<?php
require_once 'db.php';
require_login();

$hospitalId = current_hospital_id();
$userId = (int) $_SESSION['user_id'];
$errors = [];
[$from, $to] = date_range(date('Y-m-01'));
$self = 'expenses.php?' . http_build_query(['from' => $from, 'to' => $to]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'add') {
    $paise = to_paise(post('amount'));
    if (!in_array(post('category'), EXPENSE_CATEGORIES, true)) {
        $errors[] = 'Choose a category.';
    }
    if (!$paise) {
        $errors[] = 'Enter an amount above zero, such as 300 or 250.50.';
    }
    if (!valid_date(post('expense_date')) || post('expense_date') > date('Y-m-d')) {
        $errors[] = 'Enter a valid date that is not in the future.';
    }
    if (!in_array(post('payment_mode'), PAYMENT_MODES, true)) {
        $errors[] = 'Choose how it was paid.';
    }
    if (!$errors) {
        $stmt = $pdo->prepare('INSERT INTO expenses (hospital_id, user_id, category, description, amount, payment_mode, expense_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$hospitalId, $userId, post('category'), clip(post('description'), 255), $paise / 100, post('payment_mode'), post('expense_date')]);
        flash('success', 'Expense saved.');
        redirect($self);
    }
}

// Expenses are never deleted. The person who added one, or the admin, can cancel it.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'cancel') {
    $stmt = $pdo->prepare('UPDATE expenses SET is_cancelled = 1, cancelled_by = ? WHERE id = ? AND hospital_id = ? AND is_cancelled = 0' . (is_hospital_admin() ? '' : ' AND user_id = ?'));
    $stmt->execute(array_merge([$userId, (int) post('expense_id'), $hospitalId], is_hospital_admin() ? [] : [$userId]));
    flash($stmt->rowCount() ? 'success' : 'danger', $stmt->rowCount() ? 'Expense cancelled.' : 'That expense could not be cancelled.');
    redirect($self);
}

$params = [$hospitalId, $from, $to];
$scope = '';
if (!is_hospital_admin()) {
    $scope = ' AND x.user_id = ?';
    $params[] = $userId;
}
$stmt = $pdo->prepare("SELECT x.*, COALESCE(NULLIF(u.full_name, ''), u.username) AS added_by FROM expenses x LEFT JOIN users u ON u.id = x.user_id
    WHERE x.hospital_id = ? AND x.expense_date BETWEEN ? AND ?$scope ORDER BY x.expense_date DESC, x.id DESC LIMIT 500");
$stmt->execute($params);
$expenses = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COALESCE(SUM(x.amount), 0) FROM expenses x WHERE x.hospital_id = ? AND x.expense_date BETWEEN ? AND ?$scope AND x.is_cancelled = 0");
$stmt->execute($params);
$total = $stmt->fetchColumn();

$pageTitle = 'Expenses';
include 'includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" class="unified-card mb-4" style="padding: 24px;" data-once>
    <?= csrf_field() ?>
    <h2 class="h5 mb-3">Add expense</h2>
    <div class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category" required><option value="">Select</option><?php foreach (EXPENSE_CATEGORIES as $category): ?><option <?= post('category') === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="amount">Amount (₹)</label><input class="form-control" id="amount" name="amount" inputmode="decimal" value="<?= e(post('amount')) ?>" required></div>
        <div class="col-md-4"><label class="form-label" for="date">Date</label><input class="form-control" type="date" id="date" name="expense_date" max="<?= date('Y-m-d') ?>" value="<?= e(post('expense_date') ?: date('Y-m-d')) ?>" required></div>
        <div class="col-md-4"><label class="form-label" for="mode">Paid by</label><select class="form-select" id="mode" name="payment_mode" required><?php foreach (PAYMENT_MODES as $mode): ?><option <?= post('payment_mode') === $mode ? 'selected' : '' ?>><?= e($mode) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-5"><label class="form-label" for="description">Description</label><input class="form-control" id="description" name="description" maxlength="255" value="<?= e(post('description')) ?>"></div>
        <div class="col-md-3"><button class="btn btn-primary w-100" name="action" value="add">Save expense</button></div>
    </div>
</form>

<div class="unified-card">
    <div class="unified-toolbar">
        <form class="toolbar-filters" method="get">
            <div><label class="unified-label" for="from">From</label><input class="unified-input" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
            <div><label class="unified-label" for="to">To</label><input class="unified-input" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
            <div class="d-flex align-items-end"><button class="unified-btn unified-btn-secondary">Show</button></div>
        </form>
        <div class="fs-5"><?= is_hospital_admin() ? 'Total' : 'My total' ?>: <strong><?= e(money($total)) ?></strong></div>
    </div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Added by</th><th>Paid by</th><th>Amount</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($expenses as $expense): ?>
            <tr>
                <td class="text-nowrap"><?= e(display_date($expense['expense_date'])) ?></td>
                <td><?= e($expense['category']) ?></td>
                <td><?= e($expense['description']) ?></td>
                <td><?= e($expense['added_by']) ?></td>
                <td><?= e($expense['payment_mode']) ?></td>
                <td class="text-nowrap"><?= $expense['is_cancelled'] ? '<s>' . e(money($expense['amount'])) . '</s>' : e(money($expense['amount'])) ?></td>
                <td class="text-end">
                    <?php if ($expense['is_cancelled']): ?><span class="badge text-bg-danger">Cancelled</span>
                    <?php else: ?>
                        <form method="post" onsubmit="return confirm('Cancel this expense? It stays in the list as cancelled.')"><?= csrf_field() ?><input type="hidden" name="expense_id" value="<?= (int) $expense['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Cancel</button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$expenses): ?><tr><td colspan="7" class="text-muted text-center py-5">No expenses in this period.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include 'includes/footer.php';
