<?php
// Helper for tests/run.php: issues one token, so many copies can run at the same moment.
if (PHP_SAPI !== 'cli') { exit; }
require dirname(__DIR__) . '/db.php';
[, $hospitalId, $doctorId, $patientId] = $argv;
echo issue_token(find_hospital((int) $hospitalId), (int) $doctorId, (int) $patientId, ['source' => 'online', 'otp_verified' => true])['number'];
