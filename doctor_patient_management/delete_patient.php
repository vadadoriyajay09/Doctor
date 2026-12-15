<?php
require_once 'db.php';
require_clinician();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('view_patients.php');
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('danger', 'Invalid patient selected.');
    redirect('view_patients.php');
}
$stmt = $pdo->prepare('UPDATE patients SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND hospital_id = ?');
$stmt->execute([$id, current_hospital_id()]);
flash('success', 'Patient record deleted successfully.');
redirect('view_patients.php');
