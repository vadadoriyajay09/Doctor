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

   
    

    if (!$errors) {
        $params = patient_params($_POST);
        $params[':dob'] = $params[':dob'] ?: null;
        // Debugging line to check the parameters before insertion
        if(current_user_role() === 'staff') {
                $sql = 'INSERT INTO patients (
                hospital_id, full_name, mobile, email, dob, age, gender, weight, height, bmi,
                blood_group, allergies, existing_conditions, current_medications, medical_history,
                diagnosis, treatment, investigation,o2_saturation, blood_sugar, blood_pressure, visit_date, revisit_date, notes, created_at, in_queue
            ) VALUES (
                :hospital_id, :full_name, :mobile, :email, :dob, :age, :gender, :weight, :height, :bmi,
                :blood_group, :allergies, :existing_conditions, :current_medications, :medical_history,
                :diagnosis, :treatment, :investigation, :o2_saturation, :blood_sugar, :blood_pressure, :visit_date, :revisit_date, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )';
        }
        else {
            $params[':in_queue'] = null;
            
            $sql = 'INSERT INTO patients (
                hospital_id, full_name, mobile, email, dob, age, gender, weight, height, bmi,
                blood_group, allergies, existing_conditions, current_medications, medical_history,
                diagnosis, treatment, investigation,o2_saturation, blood_sugar, blood_pressure, visit_date, revisit_date, notes, created_at, in_queue
            ) VALUES (
                :hospital_id, :full_name, :mobile, :email, :dob, :age, :gender, :weight, :height, :bmi,
                :blood_group, :allergies, :existing_conditions, :current_medications, :medical_history,
                :diagnosis, :treatment, :investigation, :o2_saturation, :blood_sugar, :blood_pressure, :visit_date, :revisit_date, :notes, CURRENT_TIMESTAMP, :in_queue
            )';
        }
     
        

        $params[':hospital_id'] = current_hospital_id();

        $pdo->prepare($sql)->execute($params);

        $patientId = (int) $pdo->lastInsertId();
        flash('success', 'Patient record added successfully.');
        redirect('view_patients.php?queue=1');
    }
}

include 'includes/header.php';
include 'includes/patient_form_fixed.php';
include 'includes/footer.php';

?>