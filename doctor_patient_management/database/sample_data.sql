USE doctor_patient_management;

INSERT INTO hospitals (name, code, contact_name, contact_mobile)
VALUES ('City Care Hospital', 'CITYCARE', 'Dr. Admin', '+91 90000 00000')
ON DUPLICATE KEY UPDATE name = VALUES(name);

SET @hospital_id := (SELECT id FROM hospitals WHERE code = 'CITYCARE' LIMIT 1);

INSERT INTO patients (
    hospital_id, full_name, mobile, email, dob, age, gender, weight, height, bmi, blood_group,
    allergies, existing_conditions, current_medications, medical_history, diagnosis,
    treatment, prescription, visit_date, revisit_date, notes
) VALUES
(@hospital_id, 'Aarav Mehta', '+91 98765 43210', 'aarav.mehta@example.com', '1989-04-14', 37, 'Male', 78.50, 176.00, 25.34, 'B+', 'Penicillin', 'Hypertension', 'Amlodipine 5mg', 'Family history of cardiac disease', 'Seasonal viral fever', 'Rest, hydration, monitor temperature', 'Paracetamol 500mg twice daily for 3 days', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Follow-up if fever persists.'),
(@hospital_id, 'Priya Sharma', '+91 99887 77665', 'priya.sharma@example.com', '1994-09-22', 31, 'Female', 61.00, 164.00, 22.68, 'O+', 'None', 'Asthma', 'Inhaler as needed', 'Mild asthma since childhood', 'Cough and wheezing', 'Nebulization and breathing exercises', 'Salbutamol inhaler as advised', DATE_SUB(CURDATE(), INTERVAL 1 DAY), CURDATE(), 'Revisit scheduled today.'),
(@hospital_id, 'Kabir Khan', '+91 91234 56780', 'kabir.khan@example.com', '1978-12-05', 47, 'Male', 84.00, 172.00, 28.39, 'A-', 'Dust allergy', 'Diabetes Type 2', 'Metformin 500mg', 'Diabetes controlled with medication', 'Routine diabetic review', 'Diet plan and glucose monitoring', 'Continue Metformin', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'Bring fasting glucose report.'),
(@hospital_id, 'Neha Iyer', '+91 90123 45678', 'neha.iyer@example.com', '2001-02-18', 25, 'Female', 55.40, 160.00, 21.64, 'AB+', 'Sulfa drugs', 'None', 'None', 'No significant history', 'Migraine', 'Lifestyle changes and medication', 'Sumatriptan as needed', DATE_SUB(CURDATE(), INTERVAL 8 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Review headache diary.'),
(@hospital_id, 'Sam Taylor', '+1 415 555 0198', 'sam.taylor@example.com', '1991-07-09', 34, 'Other', 69.00, 170.00, 23.88, 'O-', 'None', 'Thyroid disorder', 'Levothyroxine', 'Stable thyroid profile', 'General wellness visit', 'Continue medication and annual labs', 'Levothyroxine as prescribed', DATE_SUB(CURDATE(), INTERVAL 15 DAY), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Annual follow-up planned.');

INSERT INTO patient_revisits (
    hospital_id, patient_id, visit_date, diagnosis, treatment, prescription, next_revisit_date, notes
) VALUES
(@hospital_id, 1, DATE_SUB(CURDATE(), INTERVAL 21 DAY), 'Initial fever consultation', 'Vitals checked, hydration advised', 'Paracetamol 500mg as needed', DATE_SUB(CURDATE(), INTERVAL 14 DAY), 'Patient responded well to medication.'),
(@hospital_id, 2, CURDATE(), 'Asthma follow-up', 'Nebulization review and peak flow check', 'Continue inhaler as advised', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'Symptoms improved; monitor night cough.'),
(@hospital_id, 3, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'Diabetes review', 'Diet counseling and glucose log reviewed', 'Continue Metformin 500mg', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'Fasting glucose report requested.');
