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

$name = explode(' ', $patient['full_name'], 3);
$patient['first_name'] = $name[0] ?? '';
$patient['middle_name'] = $name[1] ?? '';
$patient['last_name'] = $name[2] ?? '';
$pageTitle = 'Edit Patient';
$actionLabel = 'Update Patient';
$errors = [];
$isStaffIntake = in_array(current_user_role(), ['staff', 'receptionist'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isStaffIntake) {
        $_POST['visit_date'] = $patient['visit_date'];
        $_POST['revisit_date'] = $patient['revisit_date'];
        $_POST['allergies'] = $patient['allergies'];
        $_POST['existing_conditions'] = $patient['existing_conditions'];
        $_POST['current_medications'] = $patient['current_medications'];
        $_POST['medical_history'] = $patient['medical_history'];
        $_POST['diagnosis'] = $patient['diagnosis'];
        $_POST['treatment'] = $patient['treatment'];
        $_POST['investigation'] = $patient['investigation'];
        $_POST['o2_saturation'] = $patient['o2_saturation'];
        $_POST['blood_sugar'] = $patient['blood_sugar'];
        $_POST['blood_pressure'] = $patient['blood_pressure'];
        $_POST['notes'] = $patient['notes'];
    }

    $errors = validate_patient($_POST, $isStaffIntake);
    $patient = array_merge($patient, $_POST); // keeps what was typed when there is an error

    if (!$errors) {
        $params = patient_params($_POST);
        $params[':id'] = $id;
        $params[':age'] = $params[':age'] ?: null;
        $params[':dob'] = $params[':dob'] ?: null;
        $sql = "UPDATE patients SET
            full_name = :full_name, mobile = :mobile, email = :email, dob = :dob, age = :age,
            gender = :gender, weight = :weight, height = :height, bmi = :bmi, blood_group = :blood_group,
            allergies = :allergies, existing_conditions = :existing_conditions, current_medications = :current_medications,
            medical_history = :medical_history, diagnosis = :diagnosis, treatment = :treatment,
            investigation = :investigation, o2_saturation = :o2_saturation, blood_sugar = :blood_sugar, blood_pressure = :blood_pressure, visit_date = :visit_date, revisit_date = :revisit_date,
            notes = :notes, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND hospital_id = :hospital_id AND is_deleted = 0";
        $params[':hospital_id'] = current_hospital_id();
        $pdo->prepare($sql)->execute($params);
        flash('success', 'Patient record updated successfully.');
        redirect('patient_profile.php?id=' . $id);
    }
}

include 'includes/header.php';
include 'includes/patient_form.php';
include 'includes/footer.php';
?>
