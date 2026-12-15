<?php
require_once 'db.php';
require_clinician();

$hospitalId = current_hospital_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tables = ['medicine' => 'medicine_templates', 'diagnosis' => 'diagnosis_templates'];
    if (isset($tables[post('type')])) {
        $stmt = $pdo->prepare('DELETE FROM ' . $tables[post('type')] . ' WHERE id = ? AND hospital_id = ?');
        $stmt->execute([(int) post('id'), $hospitalId]);
        flash('success', 'Removed from the saved list.');
    }
    redirect('rx_templates.php');
}

$stmt = $pdo->prepare('SELECT * FROM medicine_templates WHERE hospital_id = ? ORDER BY medicine_name, dosage');
$stmt->execute([$hospitalId]);
$medicines = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM diagnosis_templates WHERE hospital_id = ? ORDER BY diagnosis');
$stmt->execute([$hospitalId]);
$diagnoses = $stmt->fetchAll();

$remove = static function (string $type, int $id): string {
    return '<form method="post">' . csrf_field() . '<input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="id" value="' . $id
        . '"><button class="btn btn-sm btn-outline-danger">Remove</button></form>';
};

$pageTitle = 'Saved Medicines & Diagnoses';
include 'includes/header.php';
?>
<p class="text-muted">To add an item, tick "Save" while writing a prescription. Saving the same medicine and dosage again updates it.</p>
<div class="row g-4">
    <div class="col-xl-7">
        <div class="unified-card">
            <div class="unified-header"><h2>Medicines</h2></div>
            <div class="table-responsive"><table class="unified-table w-100">
                <thead><tr><th>Medicine</th><th>M - A - N</th><th>When</th><th>Days</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($medicines as $row): ?>
                    <tr>
                        <td><?= e(trim($row['medicine_name'] . ' ' . $row['dosage'])) ?></td>
                        <td><?= e(dose($row['morning']) . ' - ' . dose($row['afternoon']) . ' - ' . dose($row['night'])) ?></td>
                        <td><?= e(FOOD_TIMINGS[$row['food_timing']] ?? '—') ?></td>
                        <td><?= $row['duration_days'] ? (int) $row['duration_days'] : '—' ?></td>
                        <td><?= $remove('medicine', (int) $row['id']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$medicines): ?><tr><td colspan="5" class="text-muted text-center py-4">No saved medicines.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="unified-card">
            <div class="unified-header"><h2>Diagnoses</h2></div>
            <div class="table-responsive"><table class="unified-table w-100">
                <thead><tr><th>Diagnosis</th><th>Advice</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($diagnoses as $row): ?>
                    <tr><td><?= e($row['diagnosis']) ?></td><td><?= nl2br(e($row['advice'])) ?></td><td><?= $remove('diagnosis', (int) $row['id']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$diagnoses): ?><tr><td colspan="3" class="text-muted text-center py-4">No saved diagnoses.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>
<?php include 'includes/footer.php';
