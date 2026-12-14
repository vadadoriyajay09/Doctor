<?php
$patient = $patient ?? [];
$actionLabel = $actionLabel ?? 'Save Patient';
$isStaffIntake = $isStaffIntake ?? false;
?>
<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<form class="patient-form needs-validation" method="post" novalidate>
    <div class="form-section">
        <h2><i class="fa-solid fa-user me-2"></i><?= $isStaffIntake ? 'Reception Patient Intake' : 'Personal Information' ?></h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Full Name</label>
                <input class="form-control" name="full_name" value="<?= e($patient['full_name'] ?? $_POST['full_name'] ?? '') ?>" required>
                <div class="invalid-feedback">Full name is required.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Mobile Number</label>
                <input class="form-control" name="mobile" value="<?= e($patient['mobile'] ?? $_POST['mobile'] ?? '') ?>" required pattern="[0-9+\-\s()]{7,20}">
                <div class="invalid-feedback">Enter a valid mobile number.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Email Address</label>
                <input class="form-control" type="email" name="email" value="<?= e($patient['email'] ?? $_POST['email'] ?? '') ?>">
                <div class="invalid-feedback">Enter a valid email address.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date of Birth</label>
                <input class="form-control" type="date" id="dob" name="dob" value="<?= e($patient['dob'] ?? $_POST['dob'] ?? '') ?>" required>
                <div class="invalid-feedback">Date of birth is required.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Age</label>
                <input class="form-control" id="age" name="age_display" value="<?= e((string) ($patient['age'] ?? '')) ?>" readonly>
            </div>
            <div class="col-md-3">
                <label class="form-label">Gender</label>
                <?php $gender = $patient['gender'] ?? $_POST['gender'] ?? ''; ?>
                <select class="form-select" name="gender" required>
                    <option value="">Select</option>
                    <?php foreach (['Male', 'Female', 'Other'] as $option): ?>
                        <option value="<?= e($option) ?>" <?= $gender === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Select gender.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Blood Group</label>
                <select class="form-select" name="blood_group">
                    <?php $blood = $patient['blood_group'] ?? $_POST['blood_group'] ?? ''; ?>
                    <option value="">Select</option>
                    <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $option): ?>
                        <option value="<?= e($option) ?>" <?= $blood === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="form-section">
        <h2><i class="fa-solid fa-weight-scale me-2"></i>Physical Information</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Weight (kg)</label>
                <input class="form-control" type="number" step="0.1" min="1" id="weight" name="weight" value="<?= e((string) ($patient['weight'] ?? $_POST['weight'] ?? '')) ?>">
                <div class="invalid-feedback">Enter a valid weight if provided.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Height (cm)</label>
                <input class="form-control" type="number" step="0.1" min="1" id="height" name="height" value="<?= e((string) ($patient['height'] ?? $_POST['height'] ?? '')) ?>">
                <div class="invalid-feedback">Enter a valid height if provided.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">BMI</label>
                <input class="form-control" id="bmi" value="<?= e((string) ($patient['bmi'] ?? '')) ?>" readonly>
            </div>
        </div>
    </div>

    <?php if (!$isStaffIntake): ?>
    <div class="form-section">
        <h2><i class="fa-solid fa-notes-medical me-2"></i>Medical Information</h2>
        <div class="row g-3">
            <?php
            $areas = [
                'allergies' => 'Allergies',
                'existing_conditions' => 'Existing Conditions',
                'current_medications' => 'Current Medications',
                'medical_history' => 'Medical History',
                'notes' => 'Notes',
            ];
            foreach ($areas as $name => $label): ?>
                <div class="col-md-<?= $name === 'notes' ? '12' : '6' ?>">
                    <label class="form-label"><?= e($label) ?></label>
                    <textarea class="form-control" name="<?= e($name) ?>" rows="3"><?= e($patient[$name] ?? $_POST[$name] ?? '') ?></textarea>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="form-section">
        <h2><i class="fa-solid fa-briefcase-medical me-2"></i>Visit Information</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Visit Date</label>
                <input class="form-control" type="date" name="visit_date" value="<?= e($patient['visit_date'] ?? $_POST['visit_date'] ?? date('Y-m-d')) ?>" required>
                <div class="invalid-feedback">Visit date is required.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Revisit Date</label>
                <input class="form-control" type="date" name="revisit_date" value="<?= e($patient['revisit_date'] ?? $_POST['revisit_date'] ?? '') ?>" required>
                <div class="invalid-feedback">Revisit date is required.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Diagnosis</label>
                <input class="form-control" name="diagnosis" value="<?= e($patient['diagnosis'] ?? $_POST['diagnosis'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Treatment</label>
                <textarea class="form-control" name="treatment" rows="3" required><?= e($patient['treatment'] ?? $_POST['treatment'] ?? '') ?></textarea>
                <div class="invalid-feedback">Treatment is required.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Prescription</label>
                <textarea class="form-control" name="prescription" rows="3" required><?= e($patient['prescription'] ?? $_POST['prescription'] ?? '') ?></textarea>
                <div class="invalid-feedback">Prescription is required.</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="form-actions">
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk me-2"></i><?= e($actionLabel) ?></button>
        <button class="btn btn-outline-secondary" type="reset"><i class="fa-solid fa-rotate-left me-2"></i>Reset Form</button>
        <a class="btn btn-light" href="view_patients.php">Cancel</a>
    </div>
</form>
