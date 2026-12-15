<?php
// Opens a prescription or bill from a signed link, such as one sent on WhatsApp. No login.
require_once 'db.php';

$documentType = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$id = (int) ($_GET['id'] ?? 0);
$signature = is_string($_GET['sig'] ?? null) ? $_GET['sig'] : '';

$document = null;
if (in_array($documentType, ['rx', 'bill'], true) && share_url_is_valid($documentType, $id, (int) ($_GET['exp'] ?? 0), $signature)) {
    $document = $documentType === 'rx' ? find_prescription($id) : find_bill($id);
}

if (!$document) {
    http_response_code(404);
    $pageTitle = 'Link not available';
    include 'includes/public_header.php';
    echo '<section class="public-card"><h1 class="h4">This link has expired or is not valid</h1>'
        . '<p class="mb-0">Ask the clinic for a new link, or <a href="patient_login.php">log in to the patient portal</a>.</p></section>';
    include 'includes/public_footer.php';
    exit;
}

$toolbar = '<button class="primary" type="button" onclick="window.print()">Print / Save as PDF</button>';
include 'includes/print_document.php';
