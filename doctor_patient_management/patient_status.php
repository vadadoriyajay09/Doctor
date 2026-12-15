<?php
// Live token data for the signed-in patient, polled by patient_portal.php.
require_once 'db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$mobile = portal_mobile();
if (!$mobile) {
    http_response_code(401);
    echo json_encode(['error' => 'login']);
    exit;
}
session_write_close();

echo json_encode(['tokens' => portal_tokens($mobile)], JSON_UNESCAPED_UNICODE);
