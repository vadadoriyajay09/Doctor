<?php
require_once 'db.php';
require_clinician();

$patientId = (int) ($_POST['patient_id'] ?? $_GET['patient_id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ? AND hospital_id = ? AND is_deleted = 0');
$stmt->execute([$patientId, current_hospital_id()]);
$patient = $stmt->fetch();

if (!$patient) {
    flash('danger', 'Patient not found.');
    redirect('view_patients.php');
}

$pageTitle = 'Add Revisit';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $visitDate = $_POST['revisit_visit_date'] ?? '';
    $nextRevisitDate = $_POST['next_revisit_date'] ?: null;
    $diagnosis = trim($_POST['revisit_diagnosis'] ?? '');
    $treatment = trim($_POST['revisit_treatment'] ?? '');
    $investigation = trim($_POST['revisit_investigation'] ?? '');
    $o2Saturation = trim($_POST['revisit_o2_saturation'] ?? '');
    $bloodSugar = trim($_POST['revisit_blood_sugar'] ?? '');
    $bloodPressure = trim($_POST['revisit_blood_pressure'] ?? '');
    $notes = trim($_POST['revisit_notes'] ?? '');

    if ($visitDate === '') {
        $errors[] = 'Revisit date is required.';
    }

    if ($diagnosis === '') {
        $errors[] = 'Diagnosis is required.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare("
            INSERT INTO patient_revisits (
                hospital_id, patient_id, visit_date, diagnosis, treatment, investigation, o2_saturation, blood_sugar, blood_pressure, next_revisit_date, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([current_hospital_id(), $patientId, $visitDate, $diagnosis, $treatment, $investigation, $o2Saturation, $bloodSugar, $bloodPressure, $nextRevisitDate, $notes]);

        if ($nextRevisitDate) {
            $stmt = $pdo->prepare('UPDATE patients SET revisit_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND hospital_id = ?');
            $stmt->execute([$nextRevisitDate, $patientId, current_hospital_id()]);
        }

        flash('success', 'Revisit details added to patient history.');
        redirect('patient_profile.php?id=' . $patientId);
    }
}

include 'includes/header.php';
?>
<article class="profile-hero">
    <div class="avatar"><?= e(strtoupper(substr($patient['full_name'], 0, 1))) ?></div>
    <div>
        <span class="badge text-bg-info mb-2">Patient #<?= (int) $patient['id'] ?></span>
        <h2><?= e($patient['full_name']) ?></h2>
        <p>
            <i class="fa-solid fa-phone me-2"></i><?= e($patient['mobile']) ?>
            <span class="mx-2">|</span>
            <i class="fa-solid fa-envelope me-2"></i><?= e($patient['email'] ?: 'No email') ?>
        </p>
    </div>
    <div class="profile-actions">
        <a class="btn btn-outline-primary" href="patient_profile.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-eye me-2"></i>View Profile</a>
        <a class="btn btn-light" href="view_patients.php">Back</a>
    </div>
</article>

<section class="panel mb-4">
    <div class="panel-heading">
        <h2>Patient Details</h2>
    </div>
    <div class="row g-3">
        <div class="col-md-3"><div class="mini-detail"><span>Age</span><strong><?= e((string) ($patient['age'] ?: 'N/A')) ?></strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Gender</span><strong><?= e($patient['gender']) ?></strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Visit Date</span><strong><?= e($patient['visit_date']) ?></strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Revisit Date</span><strong><?= e($patient['revisit_date'] ?: 'N/A') ?></strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Weight</span><strong><?= e((string) $patient['weight']) ?> kg</strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Height</span><strong><?= e((string) $patient['height']) ?> cm</strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>BMI</span><strong><?= e((string) ($patient['bmi'] ?: 'N/A')) ?></strong></div></div>
        <div class="col-md-3"><div class="mini-detail"><span>Blood Group</span><strong><?= e($patient['blood_group'] ?: 'N/A') ?></strong></div></div>
        <div class="col-12"><div class="mini-detail"><span>Last Diagnosis</span><strong><?= e($patient['diagnosis'] ?: 'N/A') ?></strong></div></div>
    </div>
</section>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<form class="panel needs-validation" method="post" novalidate><?= csrf_field() ?>
    <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
    <div class="panel-heading">
        <h2>Add Revisit Details</h2>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Revisit Visit Date</label>
            <input class="form-control" type="date" name="revisit_visit_date" value="<?= e($_POST['revisit_visit_date'] ?? date('Y-m-d')) ?>" required>
            <div class="invalid-feedback">Revisit date is required.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">Next Revisit Date</label>
            <input class="form-control" type="date" name="next_revisit_date" value="<?= e($_POST['next_revisit_date'] ?? '') ?>">
        </div>
        <div class="col-6">
            <label class="form-label">Diagnosis</label>
            <textarea class="form-control" name="revisit_diagnosis" rows="4"><?= e($_POST['revisit_diagnosis'] ?? '') ?></textarea>
            <div class="invalid-feedback">Diagnosis is required.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">Treatment</label>
            <textarea class="form-control" name="revisit_treatment" rows="4"><?= e($_POST['revisit_treatment'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label">Investigation</label>
            <textarea class="form-control" name="revisit_investigation" rows="4"><?= e($_POST['revisit_investigation'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label">O2 Saturation</label>
            <input class="form-control" name="revisit_o2_saturation" value="<?= e($_POST['revisit_o2_saturation'] ?? '') ?>">
        </div>
        <div class="col-md-6">
            <label class="form-label">Blood Sugar</label>
            <textarea class="form-control" name="revisit_blood_sugar" rows="4"><?= e($_POST['revisit_blood_sugar'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label">Blood Pressure</label>
            <textarea class="form-control" name="revisit_blood_pressure" rows="4"><?= e($_POST['revisit_blood_pressure'] ?? '') ?></textarea>
        </div>
        <div class="col-12">
            <label class="form-label">Notes</label>
            <textarea class="form-control" name="revisit_notes" rows="3"><?= e($_POST['revisit_notes'] ?? '') ?></textarea>
        </div>
    </div>
    <div class="form-actions mt-4">
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk me-2"></i>Save Revisit</button>
        <a class="btn btn-light" href="view_patients.php">Cancel</a>
    </div>
</form>
<?php include 'includes/footer.php'; ?>
