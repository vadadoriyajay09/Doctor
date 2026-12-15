<?php
require_once 'db.php';
require_login();

$pageTitle = 'Add Patient';
$actionLabel = 'Create Patient';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isStaffIntake = in_array(current_user_role(), ['staff', 'receptionist'], true);

    if ($isStaffIntake) {
        $_POST['visit_date'] = $_POST['visit_date'] ?? date('Y-m-d');
        $_POST['revisit_date'] = $_POST['revisit_date'] ?? null;
    }

    $errors = validate_patient($_POST, $isStaffIntake);
    $patient = $_POST; // keeps what was typed when there is an error

    if (!$errors) {
        $params = patient_params($_POST);
        $params[':dob'] = $params[':dob'] ?: null;
        $sql = 'INSERT INTO patients (
                hospital_id, full_name, mobile, email, dob, age, gender, weight, height, bmi,
                blood_group, allergies, existing_conditions, current_medications, medical_history,
                diagnosis, treatment, investigation, o2_saturation, blood_sugar, blood_pressure, visit_date, revisit_date, notes, created_at
            ) VALUES (
                :hospital_id, :full_name, :mobile, :email, :dob, :age, :gender, :weight, :height, :bmi,
                :blood_group, :allergies, :existing_conditions, :current_medications, :medical_history,
                :diagnosis, :treatment, :investigation, :o2_saturation, :blood_sugar, :blood_pressure, :visit_date, :revisit_date, :notes, CURRENT_TIMESTAMP
            )';
        $params[':hospital_id'] = current_hospital_id();

        $pdo->prepare($sql)->execute($params);

        $patientId = (int) $pdo->lastInsertId();
        flash('success', 'Patient record added successfully.');
        redirect($isStaffIntake ? 'add_to_queue.php?id=' . $patientId : 'patient_profile.php?id=' . $patientId);
    }
}

include 'includes/header.php';
include 'includes/patient_form.php';
include 'includes/footer.php';

?>