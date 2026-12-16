<?php
require_once 'db.php';
require_patient_access();

$document = find_prescription((int) ($_GET['id'] ?? 0), current_hospital_id());
if (!$document) {
    flash('danger', 'Prescription not found.');
    redirect('view_patients.php');
}

$message = sprintf("Hello %s, your prescription from %s dated %s: %s",
    $document['full_name'], current_hospital_name(), display_date($document['rx_date']), share_url('rx', (int) $document['id']));
$whatsapp = whatsapp_url($document['mobile'], $message);

$toolbar = '<button class="primary" type="button" onclick="window.print()">Print / Save as PDF</button>'
    . ($whatsapp ? '<a class="whatsapp" href="' . e($whatsapp) . '" target="_blank" rel="noopener">Share on WhatsApp</a>' : '')
    . (is_clinician() ? '<a href="prescription_form.php?id=' . (int) $document['id'] . '">Edit</a>' : '')
    . '<a href="bill_form.php?patient_id=' . (int) $document['patient_id'] . '">Create bill</a>'
    . '<a href="patient_profile.php?id=' . (int) $document['patient_id'] . '">Back to patient</a>';
$documentType = 'rx';
include 'includes/print_document.php';
