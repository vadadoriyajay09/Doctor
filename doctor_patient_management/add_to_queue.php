<?php 

require_once 'db.php';
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('UPDATE patients SET in_queue = CURRENT_TIMESTAMP WHERE id = ? AND hospital_id = ? AND is_deleted = 0');
$stmt->execute([$id, current_hospital_id()]);

redirect('view_patients.php?queue=1');

?>