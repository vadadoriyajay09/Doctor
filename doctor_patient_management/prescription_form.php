<?php
// New: prescription_form.php?patient_id=1   Edit: prescription_form.php?id=1
require_once 'db.php';
require_clinician();

$hospitalId = current_hospital_id();
$prescription = null;
if (isset($_GET['id'])) {
    $prescription = find_prescription((int) $_GET['id'], $hospitalId);
    if (!$prescription) {
        flash('danger', 'Prescription not found.');
        redirect('view_patients.php');
    }
}
$patient = require_patient((int) ($prescription['patient_id'] ?? $_GET['patient_id'] ?? 0));
$patientId = (int) $patient['id'];
$doctors = clinic_doctors($hospitalId);
$isDoctor = find_doctor($hospitalId, (int) $_SESSION['user_id']) !== null;

$errors = [];
$form = [
    'diagnosis' => $prescription['diagnosis'] ?? (string) $patient['diagnosis'],
    'advice' => $prescription['advice'] ?? '',
    'rx_date' => $prescription['rx_date'] ?? date('Y-m-d'),
    'next_visit_date' => $prescription['next_visit_date'] ?? '',
];
$items = $prescription['items'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($form) as $field) {
        $form[$field] = post($field);
    }
    $doctorId = (int) ($prescription['doctor_id'] ?? ($isDoctor ? $_SESSION['user_id'] : post('doctor_id')));
    if (!$prescription && !find_doctor($hospitalId, $doctorId)) {
        $errors[] = 'Choose the prescribing doctor.';
    }
    if (!valid_date($form['rx_date'])) {
        $errors[] = 'Enter a valid prescription date.';
    }
    if ($form['next_visit_date'] !== '' && !valid_date($form['next_visit_date'])) {
        $errors[] = 'Enter a valid next visit date.';
    } elseif ($form['next_visit_date'] !== '' && $form['next_visit_date'] < $form['rx_date']) {
        $errors[] = 'The next visit cannot be before the prescription date.';
    }

    $items = [];
    foreach (is_array($_POST['items'] ?? null) ? $_POST['items'] : [] as $row) {
        $row = array_map(static function ($value) { return is_string($value) ? trim($value) : ''; }, is_array($row) ? $row : []);
        $row += ['medicine_name' => '', 'dosage' => '', 'morning' => '', 'afternoon' => '', 'night' => '', 'food_timing' => '', 'duration_days' => '', 'instructions' => '', 'save' => ''];
        if ($row['medicine_name'] === '') {
            // An untouched row is ignored; a filled row without a name is a mistake worth reporting.
            if ($row['dosage'] . $row['duration_days'] . $row['instructions'] !== '' || (float) $row['morning'] + (float) $row['afternoon'] + (float) $row['night'] > 0) {
                $errors[] = 'Enter the medicine name on every filled row.';
                $items[] = $row;
            }
            continue;
        }
        foreach (['morning', 'afternoon', 'night'] as $time) {
            if ($row[$time] === '') {
                $row[$time] = '0';
            } elseif (!is_numeric($row[$time]) || $row[$time] < 0 || $row[$time] > 100) {
                $errors[] = $row['medicine_name'] . ': doses must be numbers from 0 to 100.';
                break;
            }
        }
        if ($row['duration_days'] !== '' && (!ctype_digit($row['duration_days']) || (int) $row['duration_days'] < 1 || (int) $row['duration_days'] > 365)) {
            $errors[] = $row['medicine_name'] . ': duration must be 1 to 365 days.';
        }
        if (!isset(FOOD_TIMINGS[$row['food_timing']])) {
            $row['food_timing'] = '';
        }
        $row['medicine_name'] = clip($row['medicine_name'], 120);
        $row['dosage'] = clip($row['dosage'], 60);
        $row['instructions'] = clip($row['instructions'], 255);
        $items[] = $row;
    }
    if (!$items && $form['advice'] === '') {
        $errors[] = 'Add at least one medicine, or write some advice.';
    }
    $errors = array_values(array_unique($errors));

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $values = [$form['rx_date'], $form['diagnosis'], $form['advice'], $form['next_visit_date'] ?: null];
            if ($prescription) {
                $id = (int) $prescription['id'];
                $pdo->prepare('UPDATE prescriptions SET rx_date = ?, diagnosis = ?, advice = ?, next_visit_date = ? WHERE id = ? AND hospital_id = ?')
                    ->execute(array_merge($values, [$id, $hospitalId]));
                $pdo->prepare('DELETE FROM prescription_items WHERE prescription_id = ?')->execute([$id]);
            } else {
                $pdo->prepare('INSERT INTO prescriptions (rx_date, diagnosis, advice, next_visit_date, hospital_id, patient_id, doctor_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($values, [$hospitalId, $patientId, $doctorId]));
                $id = (int) $pdo->lastInsertId();
            }

            $insert = $pdo->prepare('INSERT INTO prescription_items
                (medicine_name, dosage, morning, afternoon, night, food_timing, duration_days, instructions, prescription_id, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $favourite = $pdo->prepare('INSERT INTO medicine_templates
                (medicine_name, dosage, morning, afternoon, night, food_timing, duration_days, instructions, hospital_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE morning = VALUES(morning), afternoon = VALUES(afternoon), night = VALUES(night),
                    food_timing = VALUES(food_timing), duration_days = VALUES(duration_days), instructions = VALUES(instructions)');
            foreach ($items as $order => $row) {
                $medicine = [
                    $row['medicine_name'], $row['dosage'], $row['morning'], $row['afternoon'], $row['night'],
                    $row['food_timing'], $row['duration_days'] === '' ? null : (int) $row['duration_days'], $row['instructions'],
                ];
                $insert->execute(array_merge($medicine, [$id, $order]));
                if ($row['save'] === '1') {
                    $favourite->execute(array_merge($medicine, [$hospitalId]));
                }
            }

            if (post('save_diagnosis') === '1' && $form['diagnosis'] !== '') {
                $pdo->prepare('INSERT INTO diagnosis_templates (hospital_id, diagnosis, advice) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE advice = VALUES(advice)')
                    ->execute([$hospitalId, clip($form['diagnosis'], 180), $form['advice']]);
            }
            if ($form['next_visit_date'] !== '') {
                $pdo->prepare('UPDATE patients SET revisit_date = ? WHERE id = ? AND hospital_id = ?')->execute([$form['next_visit_date'], $patientId, $hospitalId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        redirect('prescription_view.php?id=' . $id);
    }
}

$stmt = $pdo->prepare('SELECT * FROM medicine_templates WHERE hospital_id = ? ORDER BY medicine_name, dosage');
$stmt->execute([$hospitalId]);
$medicineTemplates = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM diagnosis_templates WHERE hospital_id = ? ORDER BY diagnosis');
$stmt->execute([$hospitalId]);
$diagnosisTemplates = $stmt->fetchAll();

$pageTitle = $prescription ? 'Edit Prescription' : 'New Prescription';
include 'includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($patient['allergies'] && !in_array(strtolower(trim($patient['allergies'])), ['none', 'no', 'nil', 'na', 'n/a'], true)): ?>
    <div class="alert alert-danger"><strong>Allergies:</strong> <?= e($patient['allergies']) ?></div>
<?php endif; ?>

<form method="post" data-once>
    <?= csrf_field() ?>
    <div class="unified-card mb-4" style="padding: 24px;">
        <h2 class="h5"><?= e($patient['full_name']) ?> <small class="text-muted"><?= e(trim($patient['gender'] . ($patient['age'] !== null ? ', ' . $patient['age'] . ' years' : ''))) ?></small></h2>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="rxDate">Date</label><input class="form-control" type="date" id="rxDate" name="rx_date" value="<?= e($form['rx_date']) ?>" required></div>
            <div class="col-md-6"><label class="form-label" for="nextVisit">Next visit</label><input class="form-control" type="date" id="nextVisit" name="next_visit_date" value="<?= e($form['next_visit_date']) ?>"></div>
            <?php if (!$prescription && !$isDoctor): ?>
                <div class="col-md-6"><label class="form-label" for="doctorId">Prescribing doctor</label>
                    <select class="form-select" id="doctorId" name="doctor_id" required>
                        <option value="">Select</option>
                        <?php foreach ($doctors as $doctor): ?><option value="<?= (int) $doctor['id'] ?>" <?= (int) post('doctor_id') === (int) $doctor['id'] ? 'selected' : '' ?>><?= e(doctor_label($doctor['name'])) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-12">
                <label class="form-label" for="diagnosis">Diagnosis</label>
                <?php if ($diagnosisTemplates): ?>
                    <div class="chip-list mb-2"><?php foreach ($diagnosisTemplates as $index => $row): ?><button type="button" class="chip" data-diagnosis="<?= $index ?>"><?= e($row['diagnosis']) ?></button><?php endforeach; ?></div>
                <?php endif; ?>
                <textarea class="form-control" id="diagnosis" name="diagnosis" rows="2"><?= e($form['diagnosis']) ?></textarea>
            </div>
        </div>
    </div>

    <div class="unified-card mb-4" style="padding: 24px;">
        <h2 class="h5">Medicines</h2>
        <?php if ($medicineTemplates): ?>
            <p class="text-muted mb-2">Click a saved medicine to add it. <a href="rx_templates.php">Manage saved items</a></p>
            <div class="chip-list mb-3"><?php foreach ($medicineTemplates as $index => $row): ?><button type="button" class="chip" data-medicine="<?= $index ?>"><?= e(trim($row['medicine_name'] . ' ' . $row['dosage'])) ?></button><?php endforeach; ?></div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table align-middle rx-table">
                <thead><tr><th>Medicine</th><th>Dosage</th><th>Morning</th><th>Afternoon</th><th>Night</th><th>When</th><th>Days</th><th>Instructions</th><th>Save</th><th></th></tr></thead>
                <tbody id="rxRows"></tbody>
            </table>
        </div>
        <button class="btn btn-outline-primary" type="button" id="addRow">Add medicine</button>
    </div>

    <div class="unified-card mb-4" style="padding: 24px;">
        <label class="form-label" for="advice">Advice</label>
        <textarea class="form-control" id="advice" name="advice" rows="3" placeholder="Diet, rest, tests to do"><?= e($form['advice']) ?></textarea>
        <label class="mt-3"><input type="checkbox" name="save_diagnosis" value="1" <?= post('save_diagnosis') === '1' ? 'checked' : '' ?>> Save this diagnosis and advice for next time</label>
    </div>

    <button class="btn btn-primary btn-lg" type="submit">Save and preview</button>
    <a class="btn btn-light btn-lg" href="patient_profile.php?id=<?= $patientId ?>">Cancel</a>
</form>

<template id="rxRow">
    <tr>
        <td><input class="form-control" data-field="medicine_name" maxlength="120" aria-label="Medicine name"></td>
        <td><input class="form-control" data-field="dosage" maxlength="60" placeholder="500 mg" aria-label="Dosage"></td>
        <td><input class="form-control" data-field="morning" type="number" min="0" max="100" step="0.25" aria-label="Morning dose"></td>
        <td><input class="form-control" data-field="afternoon" type="number" min="0" max="100" step="0.25" aria-label="Afternoon dose"></td>
        <td><input class="form-control" data-field="night" type="number" min="0" max="100" step="0.25" aria-label="Night dose"></td>
        <td><select class="form-select" data-field="food_timing" aria-label="When to take"><?php foreach (FOOD_TIMINGS as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></td>
        <td><input class="form-control" data-field="duration_days" type="number" min="1" max="365" aria-label="Days"></td>
        <td><input class="form-control" data-field="instructions" maxlength="255" aria-label="Instructions"></td>
        <td class="text-center"><input type="checkbox" data-field="save" value="1" title="Save for 1-click use" aria-label="Save for 1-click use"></td>
        <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove aria-label="Remove medicine">&times;</button></td>
    </tr>
</template>
<?php
$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
$itemsJson = json_encode(array_values($items), $flags);
$medicinesJson = json_encode($medicineTemplates, $flags);
$diagnosesJson = json_encode($diagnosisTemplates, $flags);
$extraScripts = <<<HTML
<script>
(function () {
    var medicines = $medicinesJson, diagnoses = $diagnosesJson, items = $itemsJson;
    var body = document.getElementById('rxRows'), template = document.getElementById('rxRow'), index = 0;

    function number(value) { return value === '' || value === null || isNaN(value) ? value : String(parseFloat(value)); }

    function addRow(data) {
        var row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(function (input) {
            var field = input.dataset.field, value = data ? data[field] : null;
            input.name = 'items[' + index + '][' + field + ']';
            if (input.type === 'checkbox') { input.checked = value === '1'; return; }
            if (value === null || value === undefined) return;
            input.value = input.type === 'number' ? number(value) : value;
        });
        row.querySelector('[data-remove]').addEventListener('click', function () { row.remove(); });
        index++;
        body.appendChild(row);
        return row;
    }

    // A saved medicine fills the first empty row, or adds a new one.
    function insert(data) {
        Array.prototype.slice.call(body.rows).forEach(function (row) {
            if (!row.querySelector('[data-field=medicine_name]').value.trim()) row.remove();
        });
        addRow(data);
    }

    items.forEach(addRow);
    if (!items.length) addRow();
    document.getElementById('addRow').addEventListener('click', function () { addRow().querySelector('input').focus(); });
    document.querySelectorAll('[data-medicine]').forEach(function (chip) {
        chip.addEventListener('click', function () { insert(medicines[chip.dataset.medicine]); });
    });
    document.querySelectorAll('[data-diagnosis]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var saved = diagnoses[chip.dataset.diagnosis], advice = document.getElementById('advice');
            document.getElementById('diagnosis').value = saved.diagnosis;
            if (saved.advice && advice.value.indexOf(saved.advice) === -1) {
                advice.value = (advice.value.trim() ? advice.value.trim() + '\\n' : '') + saved.advice;
            }
        });
    });
})();
</script>
HTML;
include 'includes/footer.php';
