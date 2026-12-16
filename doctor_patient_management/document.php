<?php
// Patient documents. GET shows a file; POST uploads or removes one.
require_once 'db.php';
require_patient_access();

$hospitalId = current_hospital_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient = require_patient((int) post('patient_id'));
    $back = 'patient_profile.php?id=' . (int) $patient['id'] . '#documents';

    if (post('action') === 'delete') {
        require_clinician();
        $stmt = $pdo->prepare('UPDATE patient_documents SET is_deleted = 1 WHERE id = ? AND patient_id = ? AND hospital_id = ?');
        $stmt->execute([(int) post('document_id'), (int) $patient['id'], $hospitalId]);
        flash('success', 'Document removed.');
        redirect($back);
    }

    $error = store_document($patient, is_array($_FILES['document'] ?? null) ? $_FILES['document'] : [], post('title'), post('category'), (int) $_SESSION['user_id']);
    flash($error ? 'danger' : 'success', $error ?? 'Document uploaded.');
    redirect($back);
}

$stmt = $pdo->prepare('SELECT d.* FROM patient_documents d INNER JOIN patients p ON p.id = d.patient_id
    WHERE d.id = ? AND d.hospital_id = ? AND d.is_deleted = 0 AND p.is_deleted = 0');
$stmt->execute([(int) ($_GET['id'] ?? 0), $hospitalId]);
$document = $stmt->fetch();
$path = $document ? upload_dir() . '/' . $document['stored_name'] : '';

if (!$document || !is_file($path)) {
    http_response_code(404);
    exit('Document not found.');
}

session_write_close();
header('Content-Type: ' . $document['mime_type']);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($document['original_name']));
readfile($path);
