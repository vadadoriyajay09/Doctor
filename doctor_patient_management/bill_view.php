<?php
require_once 'db.php';
require_login();

$document = find_bill((int) ($_GET['id'] ?? 0), current_hospital_id());
if (!$document) {
    flash('danger', 'Bill not found.');
    redirect('bills.php');
}
$id = (int) $document['id'];

// Receipts are never edited or deleted; a doctor or the admin can cancel one and it stays on record.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'cancel') {
    require_record_manager();
    $pdo->prepare('UPDATE bills SET is_cancelled = 1 WHERE id = ? AND hospital_id = ?')->execute([$id, current_hospital_id()]);
    redirect('bill_view.php?id=' . $id);
}

$whatsapp = null;
if (!$document['is_cancelled'] && can_handle_patients()) {
    $message = sprintf("Hello %s, your receipt no. %d from %s for %s: %s",
        $document['full_name'], $document['bill_number'], current_hospital_name(), money($document['total']), share_url('bill', $id));
    $whatsapp = whatsapp_url($document['mobile'], $message);
}

$toolbar = '<button class="primary" type="button" onclick="window.print()">Print / Save as PDF</button>'
    . ($whatsapp ? '<a class="whatsapp" href="' . e($whatsapp) . '" target="_blank" rel="noopener">Share on WhatsApp</a>' : '')
    . (can_handle_patients() ? '<a href="patient_profile.php?id=' . (int) $document['patient_id'] . '">Back to patient</a>' : '')
    . '<a href="bills.php">All bills</a>'
    . (can_manage_records() && !$document['is_cancelled']
        ? '<form method="post" onsubmit="return confirm(\'Cancel this receipt? It stays on record as cancelled.\')">' . csrf_field() . '<button name="action" value="cancel">Cancel receipt</button></form>'
        : '');
$documentType = 'bill';
include 'includes/print_document.php';
