<?php
require_once 'db.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ? AND hospital_id = ? AND is_deleted = 0');
$stmt->execute([$id, current_hospital_id()]);
$patient = $stmt->fetch();

if (!$patient) {
    flash('danger', 'Patient not found.');
    redirect('view_patients.php');
}

$pageTitle = 'Patient Profile';
[$statusLabel, $statusClass] = patient_status($patient['revisit_date']);

$stmt = $pdo->prepare('SELECT * FROM patient_revisits WHERE patient_id = ? AND hospital_id = ? ORDER BY visit_date DESC, created_at DESC');
$stmt->execute([$id, current_hospital_id()]);
$revisitHistory = $stmt->fetchAll();

include 'includes/header.php';
?>
<article class="unified-card profile-hero" style="padding: 32px; display: flex; flex-wrap: wrap; align-items: center; gap: 24px; margin-bottom: 2rem;">
    <div class="table-avatar" style="width: 80px; height: 80px; font-size: 32px; background: #e0f2fe; color: #0ea5e9; box-shadow: 0 4px 12px rgba(14,165,233,0.2);"><?= e(strtoupper(substr($patient['full_name'], 0, 1))) ?></div>
    <div style="flex: 1; min-width: 280px;">
        <span class="status-badge text-bg-<?= e($statusClass) ?> mb-2" style="font-size: 13px; padding: 6px 12px;"><?= e($statusLabel) ?></span>
        <h2 style="font-size: 28px; font-weight: 700; color: #0f172a; margin: 4px 0 8px 0;"><?= e($patient['full_name']) ?></h2>
        <p style="color: #64748b; font-size: 15px; margin: 0; display: flex; gap: 16px; align-items: center;">
            <span><i class="fa-solid fa-phone me-2" style="color: #94a3b8;"></i><?= e($patient['mobile']) ?></span>
            <span style="color: #cbd5e1;">|</span>
            <span><i class="fa-solid fa-envelope me-2" style="color: #94a3b8;"></i><?= e($patient['email'] ?: 'No email') ?></span>
        </p>
    </div>
    <div class="profile-actions" style="display: flex; gap: 12px; flex-wrap: wrap;">
        <button class="unified-btn unified-btn-secondary" onclick="window.print()"><i class="fa-solid fa-print me-2"></i>Print Record</button>
        <a class="unified-btn unified-btn-primary" href="add_revisit.php?patient_id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-notes-medical me-2"></i>Add Revisit</a>
        <a class="unified-btn unified-btn-secondary" href="edit_patient.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-pen me-2"></i>Edit Profile</a>
    </div>
</article>

<div class="row g-4">
    <?php
    $groups = [
        'Personal Details' => ['Name' => 'full_name', 'Mobile' => 'mobile', 'Email' => 'email', 'DOB' => 'dob', 'Age' => 'age', 'Gender' => 'gender'],
        'Health Details' => ['Weight' => 'weight', 'Height' => 'height', 'BMI' => 'bmi', 'Blood Group' => 'blood_group'],
        'Medical Details' => ['Allergies' => 'allergies', 'Existing Conditions' => 'existing_conditions', 'Current Medications' => 'current_medications', 'Medical History' => 'medical_history'],
        'Visit Details' => ['Diagnosis' => 'diagnosis', 'Treatment' => 'treatment', 'Investigation' => 'investigation', 'O2 Saturation' => 'o2_saturation','Blood Sugar' => 'blood_sugar','Blood Pressure' => 'blood_pressure', 'Visit Date' => 'visit_date', 'Revisit Date' => 'revisit_date', 'Notes' => 'notes'],
    ];
    $icons = [
        'Personal Details' => '<i class="fa-solid fa-address-card" style="color: #0ea5e9;"></i>',
        'Health Details' => '<i class="fa-solid fa-heart-pulse" style="color: #ef4444;"></i>',
        'Medical Details' => '<i class="fa-solid fa-notes-medical" style="color: #10b981;"></i>',
        'Visit Details' => '<i class="fa-solid fa-stethoscope" style="color: #8b5cf6;"></i>'
    ];
    foreach ($groups as $title => $items): ?>
        <div class="col-lg-6">
            <section class="unified-card detail-panel">
                <div class="unified-header">
                    <h2><?= $icons[$title] ?> <?= e($title) ?></h2>
                </div>
                <div style="padding: 0 24px;">
                <?php foreach ($items as $label => $field): ?>
                    <div class="detail-row" style="padding: 16px 0; border-bottom: 1px solid #e2e8f0; display: grid; grid-template-columns: 140px 1fr; gap: 16px; align-items: start;">
                        <span style="color: #64748b; font-size: 14px; font-weight: 500;"><?= e($label) ?></span>
                        <strong style="color: #0f172a; font-size: 15px; font-weight: 500;"><?= nl2br(e((string) ($patient[$field] ?: 'N/A'))) ?></strong>
                    </div>
                <?php endforeach; ?>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>
<section class="unified-card mt-4">
    <div class="unified-header">
        <h2><i class="fa-solid fa-clock-rotate-left" style="color: #f59e0b;"></i> Patient Revisit History</h2>
        <a class="unified-btn unified-btn-primary" href="add_revisit.php?patient_id=<?= (int) $patient['id'] ?>">
            <i class="fa-solid fa-plus me-2"></i>Add Revisit Details
        </a>
    </div>
    <div class="history-timeline" style="padding: 24px;">
        <?php foreach ($revisitHistory as $visit): ?>
            <article class="history-item" style="border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 16px; background: #ffffff;">
                <div class="history-date" style="display: inline-flex; align-items: center; padding: 6px 12px; background: #f1f5f9; border-radius: 6px; color: #475569; font-size: 13px; font-weight: 600; margin-bottom: 16px;">
                    <i class="fa-solid fa-calendar-check me-2" style="color: #0ea5e9;"></i><?= e($visit['visit_date']) ?>
                </div>
                <div>
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h3 class="mb-0" style="color: #0f172a; font-size: 18px; font-weight: 700;"><?= e($visit['diagnosis']) ?></h3>
                        <a href="edit_revisit.php?id=<?= (int)$visit['id'] ?>&patient_id=<?= (int)$patient['id'] ?>" class="unified-btn unified-btn-secondary" style="height: 32px; font-size: 13px;" title="Edit Revisit">
                            <i class="fa-solid fa-pen me-2"></i> Edit
                        </a>
                    </div>
                    <div class="history-meta" style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
                        <?php if ($visit['next_revisit_date']): ?>
                            <span class="status-badge" style="background: #fef3c7; color: #d97706; border: 1px solid #fde68a;">Next revisit: <?= e($visit['next_revisit_date']) ?></span>
                        <?php endif; ?>
                        <?php if ($visit['treatment']): ?>
                            <span class="status-badge" style="background: #d1fae5; color: #059669; border: 1px solid #a7f3d0;">Treatment added</span>
                        <?php endif; ?>
                        <?php if ($visit['investigation']): ?>
                            <span class="status-badge" style="background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd;">Investigation added</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($visit['treatment']): ?>
                        <p class="history-note"><strong>Treatment:</strong> <?= e($visit['treatment']) ?></p>
                    <?php endif; ?>
                    <?php if ($visit['investigation']): ?>
                        <p class="history-note"><strong>Investigation:</strong> <?= e($visit['investigation']) ?></p>
                    <?php endif; ?>
                    <?php if ($visit['o2_saturation']): ?>
                        <p class="history-note"><strong>O2 Saturation:</strong> <?= e($visit['o2_saturation']) ?></p>
                    <?php endif; ?>
                    <?php if ($visit['blood_sugar']): ?>
                        <p class="history-note"><strong>Blood Sugar:</strong> <?= e($visit['blood_sugar']) ?></p>
                    <?php endif; ?>
                    <?php if ($visit['blood_pressure']): ?> 
                        <p class="history-note"><strong>Blood Pressure:</strong> <?= e($visit['blood_pressure']) ?></p>     
                    <?php endif; ?>
                    <?php if ($visit['notes']): ?>
                        <p class="history-note"><strong>Notes:</strong> <?= e($visit['notes']) ?></p>
                    <?php endif; ?>
                    
                </div>
            </article>
        <?php endforeach; ?>
        <?php if (!$revisitHistory): ?>
            <p class="text-muted mb-0">No revisit history added yet.</p>
        <?php endif; ?>
    </div>
</section>

<div class="modal fade" id="revisitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="add_revisit.php" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">Add Revisit Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Revisit Visit Date</label>
                        <input class="form-control" type="date" name="revisit_visit_date" value="<?= e(date('Y-m-d')) ?>" required>
                        <div class="invalid-feedback">Revisit date is required.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Next Revisit Date</label>
                        <input class="form-control" type="date" name="next_revisit_date">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Diagnosis</label>
                        <input class="form-control" name="revisit_diagnosis" required>
                        <div class="invalid-feedback">Diagnosis is required.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Treatment</label>
                        <textarea class="form-control" name="revisit_treatment" rows="4"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Prescription</label>
                        <textarea class="form-control" name="revisit_prescription" rows="4"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="revisit_notes" rows="3"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-2"></i>Save Revisit</button>
            </div>
        </form>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
