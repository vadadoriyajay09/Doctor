<?php
require_once 'db.php';

// Fetch a valid hospital_id from the database
$stmt = $pdo->query('SELECT id FROM hospitals LIMIT 1');
$hospital = $stmt->fetch();

if (!$hospital) {
    die("Error: No hospitals found in the database. Please create a hospital first.");
}
$hospital_id = $hospital['id']; 

// Start a transaction for faster inserts
$pdo->beginTransaction();

$stmt = $pdo->prepare('
    INSERT INTO patients (hospital_id, full_name, mobile, gender, visit_date, revisit_date, created_at, is_deleted) 
    VALUES (:hospital_id, :full_name, :mobile, :gender, :visit_date, :revisit_date, NOW(), 0)
');

$firstNames = ['John', 'Jane', 'Michael', 'Emily', 'David', 'Sarah', 'Robert', 'Jessica', 'William', 'Ashley'];
$lastNames = ['Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis', 'Rodriguez', 'Martinez'];
$genders = ['Male', 'Female', 'Other'];

echo "Starting to seed 10,000 records...<br>\n";

for ($i = 0; $i < 10000; $i++) {
    $firstName = $firstNames[array_rand($firstNames)];
    $lastName = $lastNames[array_rand($lastNames)];
    $fullName = $firstName . ' ' . $lastName . ' ' . $i;
    
    // Generate a random mobile number
    $mobile = '9' . str_pad(random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    
    $gender = $genders[array_rand($genders)];
    
    // Random visit date in the last 60 days
    $daysAgo = random_int(0, 60);
    $visitDate = date('Y-m-d', strtotime("-$daysAgo days"));
    
    // 30% chance for a revisit date
    $revisitDate = random_int(1, 100) > 70 ? date('Y-m-d', strtotime("+$daysAgo days")) : null;

    $stmt->execute([
        ':hospital_id' => $hospital_id,
        ':full_name' => $fullName,
        ':mobile' => $mobile,
        ':gender' => $gender,
        ':visit_date' => $visitDate,
        ':revisit_date' => $revisitDate
    ]);

    if ($i > 0 && $i % 1000 === 0) {
        echo "Inserted $i records...<br>\n";
    }
}

$pdo->commit();

echo "Successfully seeded 10,000 patients!";
?>
