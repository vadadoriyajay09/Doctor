<?php
require_once 'db.php';
require_patient_access();

$hospitalId = current_hospital_id();
$patient = require_patient((int) ($_GET['patient_id'] ?? 0));
$errors = [];
$rows = [['charge_type' => 'consultation', 'description' => 'Consultation fee', 'amount' => '']];

$doctors = clinic_doctors($hospitalId);

// Suggest the doctor of today's token, then the signed-in doctor, then the only doctor.
$stmt = $pdo->prepare("SELECT doctor_id FROM queue_tokens WHERE patient_id = ? AND hospital_id = ? AND token_date = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1");
$stmt->execute([(int) $patient['id'], $hospitalId, date('Y-m-d')]);
$doctorId = (int) ($stmt->fetchColumn() ?: (is_clinician() ? $_SESSION['user_id'] : (count($doctors) === 1 ? $doctors[0]['id'] : 0)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rows = [];
    $subtotal = 0;
    foreach (is_array($_POST['items'] ?? null) ? $_POST['items'] : [] as $row) {
        $row = is_array($row) ? $row : [];
        $clean = [];
        foreach (['charge_type', 'description', 'amount'] as $field) {
            $clean[$field] = is_string($row[$field] ?? null) ? trim($row[$field]) : '';
        }
        if ($clean['description'] === '' && $clean['amount'] === '') {
            continue;
        }
        $paise = to_paise($clean['amount']);
        if ($clean['description'] === '') {
            $errors[] = 'Enter a description for every charge.';
        }
        if (!isset(CHARGE_TYPES[$clean['charge_type']])) {
            $errors[] = 'Choose a type for every charge.';
        }
        if ($paise === null) {
            $errors[] = 'Enter every amount as a number, such as 300 or 250.50.';
        }
        $subtotal += (int) $paise;
        $rows[] = $clean + ['paise' => $paise];
    }
    $discount = to_paise(post('discount') === '' ? '0' : post('discount'));

    if (!$rows) {
        $errors[] = 'Add at least one charge.';
    }
    if ($discount === null) {
        $errors[] = 'Enter the discount as a number.';
    } elseif ($rows && $discount > $subtotal) {
        $errors[] = 'The discount cannot be more than the subtotal.';
    }
    if ($subtotal > 9999999999) {
        $errors[] = 'The total is too large.';
    }
    $doctorId = (int) post('doctor_id');
    if ($doctors && !find_doctor($hospitalId, $doctorId)) {
        $errors[] = 'Choose the doctor this bill is for.';
    }
    if (!in_array(post('payment_mode'), PAYMENT_MODES, true)) {
        $errors[] = 'Choose how the patient paid.';
    }
    $errors = array_values(array_unique($errors));

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $number = next_number($hospitalId, 'bill');
            $stmt = $pdo->prepare('INSERT INTO bills (hospital_id, patient_id, doctor_id, bill_number, bill_date, subtotal, discount, total, payment_mode, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                $hospitalId, (int) $patient['id'], $doctorId ?: null, $number, date('Y-m-d'), $subtotal / 100, $discount / 100, ($subtotal - $discount) / 100,
                post('payment_mode'), clip(post('notes'), 255), (int) $_SESSION['user_id'],
            ]);
            $billId = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare('INSERT INTO bill_items (bill_id, charge_type, description, amount) VALUES (?, ?, ?, ?)');
            foreach ($rows as $row) {
                $stmt->execute([$billId, $row['charge_type'], clip($row['description'], 180), $row['paise'] / 100]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('bill_view.php?id=' . $billId);
    }
}

$pageTitle = 'New Bill';
include 'includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" class="unified-card" style="padding: 24px;" data-once>
    <?= csrf_field() ?>
    <h2 class="h5"><?= e($patient['full_name']) ?> <small class="text-muted"><?= e($patient['mobile']) ?></small></h2>
    <div class="table-responsive">
        <table class="table align-middle bill-table">
            <thead><tr><th>Type</th><th>Description</th><th>Amount (₹)</th><th></th></tr></thead>
            <tbody id="billRows"></tbody>
        </table>
    </div>
    <button class="btn btn-outline-primary mb-4" type="button" id="addCharge">Add charge</button>

    <div class="row g-3">
        <?php if ($doctors): ?>
        <div class="col-md-12"><label class="form-label" for="doctor">Doctor</label>
            <select class="form-select" id="doctor" name="doctor_id" required><option value="">Select</option>
                <?php foreach ($doctors as $doctor): ?><option value="<?= (int) $doctor['id'] ?>" <?= (int) $doctor['id'] === $doctorId ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-md-4"><label class="form-label" for="discount">Discount (₹)</label><input class="form-control" id="discount" name="discount" inputmode="decimal" value="<?= e(post('discount')) ?>" placeholder="0"></div>
        <div class="col-md-4"><label class="form-label" for="mode">Paid by</label>
            <select class="form-select" id="mode" name="payment_mode" required><option value="">Select</option>
                <?php foreach (PAYMENT_MODES as $mode): ?><option <?= post('payment_mode') === $mode ? 'selected' : '' ?>><?= e($mode) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4"><label class="form-label" for="notes">Note</label><input class="form-control" id="notes" name="notes" maxlength="255" value="<?= e(post('notes')) ?>"></div>
    </div>
    <p class="fs-4 my-4">Total: <strong id="billTotal">₹0.00</strong></p>
    <button class="btn btn-primary btn-lg" type="submit">Save and show receipt</button>
    <a class="btn btn-light btn-lg" href="patient_profile.php?id=<?= (int) $patient['id'] ?>">Cancel</a>
</form>

<template id="billRow">
    <tr>
        <td><select class="form-select" data-field="charge_type" aria-label="Charge type"><?php foreach (CHARGE_TYPES as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></td>
        <td><input class="form-control" data-field="description" maxlength="180" aria-label="Description"></td>
        <td><input class="form-control" data-field="amount" inputmode="decimal" aria-label="Amount"></td>
        <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove aria-label="Remove charge">&times;</button></td>
    </tr>
</template>
<?php
$rowsJson = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$extraScripts = <<<HTML
<script>
(function () {
    var rows = $rowsJson, index = 0;
    var body = document.getElementById('billRows'), template = document.getElementById('billRow'), discount = document.getElementById('discount');

    function total() {
        var sum = 0;
        body.querySelectorAll('[data-field=amount]').forEach(function (input) { sum += parseFloat(input.value) || 0; });
        sum = Math.max(0, sum - (parseFloat(discount.value) || 0));
        document.getElementById('billTotal').textContent = '₹' + sum.toFixed(2);
    }

    function addRow(data) {
        var row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(function (input) {
            input.name = 'items[' + index + '][' + input.dataset.field + ']';
            if (data && data[input.dataset.field]) input.value = data[input.dataset.field];
        });
        row.querySelector('[data-remove]').addEventListener('click', function () { row.remove(); total(); });
        index++;
        body.appendChild(row);
        return row;
    }

    rows.forEach(addRow);
    if (!rows.length) addRow();
    document.getElementById('addCharge').addEventListener('click', function () { addRow({ charge_type: 'lab' }).querySelector('input').focus(); });
    body.addEventListener('input', total);
    discount.addEventListener('input', total);
    total();
})();
</script>
HTML;
include 'includes/footer.php';
