<?php
$patient = $patient ?? [];
$errors = $errors ?? [];
$actionLabel = $actionLabel ?? 'Save Patient Record';
$isStaffIntake = in_array(current_user_role(), ['staff', 'receptionist'], true);
$requireClinicalFields = !$isStaffIntake;
?>

<style>
.form-section-card {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.03);
    margin-bottom: 24px;
    border: 1px solid rgba(0,0,0,0.05);
    overflow: hidden;
}
.form-section-header {
    background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
    padding: 16px 24px;
    border-bottom: 1px solid rgba(0,0,0,0.05);
}
.form-section-header h5 {
    margin: 0;
    color: #2b3452;
    font-weight: 700;
    font-size: 16px;
    display: flex;
    align-items: center;
}
.form-section-header h5 i {
    color: var(--primary);
    background: rgba(31, 155, 180, 0.1); /* fallback accent */
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    margin-right: 12px;
}
.form-section-body {
    padding: 24px;
}
.form-label {
    font-weight: 600;
    color: #495057;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}
.form-control, .form-select {
    border-radius: 10px;
    border: 1px solid #cce0e5;
    border-left: 4px solid #1f9bb4;
    padding: 12px 16px;
    font-size: 14px;
    background-color: #f2f9fa;
    color: #12314a;
    transition: all 0.25s ease;
}
.form-control:focus, .form-select:focus {
    background-color: #ffffff;
    border-color: #1f9bb4;
    border-left-color: #11788d;
    box-shadow: 0 0 0 4px rgba(31, 155, 180, 0.2);
}
textarea.form-control {
    min-height: 100px;
}
.btn-submit {
    padding: 14px 28px;
    font-size: 16px;
    font-weight: 600;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(31, 155, 180, 0.2);
    transition: all 0.2s ease;
}
.btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(31, 155, 180, 0.3);
}
body.dark-mode .form-section-card {
    background: #1e293b;
    border-color: rgba(255,255,255,0.05);
}
body.dark-mode .form-section-header {
    background: rgba(255,255,255,0.02);
    border-bottom-color: rgba(255,255,255,0.05);
}
body.dark-mode .form-section-header h5 {
    color: #f8fafc;
}
body.dark-mode .form-label {
    color: #94a3b8;
}
body.dark-mode .form-control, body.dark-mode .form-select {
    background-color: #0f172a;
    border-color: rgba(255,255,255,0.1);
    color: #f1f5f9;
}
</style>

<div class="">
    <?php if ($errors): ?>
        <div class="alert alert-danger shadow-sm rounded-3 mb-4">
            <h6 class="alert-heading fw-bold mb-2"><i class="fa-solid fa-triangle-exclamation me-2"></i>Please fix the following issues:</h6>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" onsubmit="return true;">
        <!-- General Information -->
        <div class="form-section-card">
            <div class="form-section-header">
                <h5><i class="fa-solid fa-user"></i> 1. General Information</h5>
            </div>
            <div class="form-section-body">
                <div class="row g-4">
                    <div class="col-md-4">
                        <label class="form-label">First Name <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="first_name" value="<?= e($patient['first_name'] ?? '') ?>" required placeholder="e.g. Rohan">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Middle Name</label>
                        <input class="form-control" type="text" name="middle_name" value="<?= e($patient['middle_name'] ?? '') ?>" placeholder="e.g. Paresh">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Last Name</label>
                        <input class="form-control" type="text" name="last_name" value="<?= e($patient['last_name'] ?? '') ?>" placeholder="e.g. Patel">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Mobile <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="mobile" value="<?= e($patient['mobile'] ?? '') ?>" required placeholder="Phone Number">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Email</label>
                        <input class="form-control" type="email" name="email" value="<?= e($patient['email'] ?? '') ?>" placeholder="email@example.com">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date of Birth</label>
                        <input class="form-control" type="date" id="dob" name="dob" value="<?= e($patient['dob'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Age</label>
                        <input class="form-control" type="text" id="age" value="" name="age" placeholder="Auto" >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Gender <span class="text-danger">*</span></label>
                        <select class="form-select" name="gender" required>
                            <option value="" hidden>Select gender</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $gender): ?>
                                <option value="<?= e($gender) ?>" <?= (($patient['gender'] ?? '') === $gender) ? 'selected' : '' ?>><?= e($gender) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Blood Group</label>
                        <select class="form-select" name="blood_group">
                            <option value="" hidden>Select blood group</option>
                            <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $group): ?>
                                <option value="<?= e($group) ?>" <?= (($patient['blood_group'] ?? '') === $group) ? 'selected' : '' ?>><?= e($group) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Weight (kg)</label>
                        <input class="form-control" type="number" step="0.01" name="weight" value="<?= e($patient['weight'] ?? '') ?>" placeholder="e.g. 70.5">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Height (cm)</label>
                        <input class="form-control" type="number" step="0.01" name="height" value="<?= e($patient['height'] ?? '') ?>" placeholder="e.g. 175">
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$isStaffIntake): ?>
        <!-- Medical Information -->
        <div class="form-section-card">
            <div class="form-section-header">
                <h5><i class="fa-solid fa-stethoscope"></i> 2. Medical Information</h5>
            </div>
            <div class="form-section-body">
                <div class="row g-4">
                    <div class="col-md-12">
                        <label class="form-label">Treatment <?= $requireClinicalFields ? '<span class="text-danger">*</span>' : '' ?></label>
                        <textarea class="form-control" name="treatment" <?= $requireClinicalFields ? 'required' : '' ?> placeholder="Prescribed treatment plan..."><?= e($patient['treatment'] ?? '') ?></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Allergies</label>
                        <input class="form-control" type="text" name="allergies" value="<?= e($patient['allergies'] ?? '') ?>" placeholder="Any known allergies...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Existing Conditions</label>
                        <input class="form-control" type="text" name="existing_conditions" value="<?= e($patient['existing_conditions'] ?? '') ?>" placeholder="e.g. Diabetes, Hypertension...">
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label">O2 / Pulse</label>
                        <input class="form-control" name="o2_saturation" value="<?= e($patient['o2_saturation'] ?? '') ?>" placeholder="e.g. 98% / 75bpm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Blood Sugar</label>
                        <input class="form-control" name="blood_sugar" value="<?= e($patient['blood_sugar'] ?? '') ?>" placeholder="e.g. 110 mg/dL">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Blood Pressure</label>
                        <input class="form-control" name="blood_pressure" value="<?= e($patient['blood_pressure'] ?? '') ?>" placeholder="e.g. 120/80 mmHg">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Current Medications</label>
                        <input class="form-control" type="text" name="current_medications" value="<?= e($patient['current_medications'] ?? '') ?>" placeholder="List currently taken medications...">
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Medical History</label>
                        <textarea class="form-control" name="medical_history" placeholder="Detailed past medical history..."><?= e($patient['medical_history'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Investigation</label>
                        <textarea class="form-control" name="investigation" placeholder="Lab results, scans, etc."><?= e($patient['investigation'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label">Diagnosis</label>
                        <textarea class="form-control" name="diagnosis" placeholder="Current diagnosis..."><?= e($patient['diagnosis'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Visit Information -->
        <div class="form-section-card">
            <div class="form-section-header">
                <h5><i class="fa-solid fa-calendar-check"></i> 3. Visit Information</h5>
            </div>
            <div class="form-section-body">
                <div class="row g-4">
                    <div class="col-md-6">
                        <label class="form-label">Visit Date <span class="text-danger">*</span></label>
                        <input class="form-control" type="date" id="visit_date" name="visit_date" value="<?= e($patient['visit_date'] ?? date('Y-m-d')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Revisit Date <span class="text-danger">*</span></label>
                        <input class="form-control" type="date" name="revisit_date" value="<?= e($patient['revisit_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">General Notes</label>
                        <textarea class="form-control" name="notes" placeholder="Any additional notes or observations..."><?= e($patient['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mt-4 mb-5 pb-5">
            <p class="text-muted small mb-3 mb-md-0">
                <i class="fa-solid fa-circle-info me-1"></i>
                <?= $isStaffIntake ? 'Reception staff can add only general information.' : 'Required fields are marked with a red asterisk (*).' ?>
            </p>
            <button class="btn btn-primary btn-submit" type="submit">
                <i class="fa-solid fa-check-circle me-2"></i><?= e($actionLabel) ?>
            </button>
        </div>
    </form>
    
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const dobInput = document.getElementById('dob');
            const ageInput = document.getElementById('age');
            const visitDateInput = document.getElementById('visit_date');

            function calculateAge(dobValue) {
                if (!dobValue) {
                    if (ageInput) ageInput.value = '';
                    return;
                }

                const dob = new Date(dobValue);
                const today = new Date();
                let age = today.getFullYear() - dob.getFullYear();
                const monthDiff = today.getMonth() - dob.getMonth();

                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
                    age--;
                }

                if (ageInput) ageInput.value = age >= 0 ? age + ' yrs' : '';
            }

            if (visitDateInput && !visitDateInput.value) {
                const today = new Date();
                visitDateInput.value = today.toISOString().split('T')[0];
            }

            if (dobInput && ageInput) {
                calculateAge(dobInput.value);
                dobInput.addEventListener('change', function () {
                    calculateAge(this.value);
                });
            }
        });
    </script>
</div>
