<?php
/**
 * Delivery reports from SMS Gateway for Android (events sms:sent, sms:delivered, sms:failed).
 * Every request must carry a valid signature made with smsgate_webhook_key.
 */
define('SKIP_CSRF', true);
require_once 'db.php';

$key = (string) config('smsgate_webhook_key', '');
$body = (string) file_get_contents('php://input');
$timestamp = (string) ($_SERVER['HTTP_X_TIMESTAMP'] ?? '');
$signature = strtolower((string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $key === ''
    || !ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300
    || !hash_equals(hash_hmac('sha256', $body . $timestamp, $key), $signature)) {
    http_response_code(401);
    exit('Invalid signature');
}

$event = json_decode($body, true);
$statuses = ['sms:sent' => 'sent', 'sms:delivered' => 'delivered', 'sms:failed' => 'failed'];
$status = $statuses[$event['event'] ?? ''] ?? null;
$messageId = $event['payload']['messageId'] ?? null;

if ($status && is_string($messageId)) {
    $reason = $event['payload']['reason'] ?? null;
    update_sms_status($messageId, $status, is_string($reason) ? $reason : null);
}
echo 'OK';
