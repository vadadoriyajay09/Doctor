<?php
require_once 'db.php';
require_record_manager();

$hospitalId = current_hospital_id();

$testNumber = sms_test_numbers()[0] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'test') {
    // Only ever goes to the first number in sms_only_to.
    if ($testNumber && send_sms($testNumber, 'Test message from ' . current_hospital_name() . ' at ' . date('h:i A') . '.', 'test', $hospitalId)) {
        flash('info', 'The gateway accepted the test SMS. Wait a few seconds, then check its delivery status.');
    } else {
        flash('danger', 'The test SMS was not accepted. The reason is in the log below.');
    }
    redirect('sms_logs.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $read = refresh_sms_statuses($hospitalId);
    flash('info', $read ? "Checked $read recent messages." : 'No recent message needed an update, or the gateway did not answer.');
    redirect('sms_logs.php');
}

$stmt = $pdo->prepare('SELECT * FROM sms_logs WHERE hospital_id = ? ORDER BY id DESC LIMIT 200');
$stmt->execute([$hospitalId]);
$logs = $stmt->fetchAll();
$badges = ['pending' => 'warning', 'sent' => 'info', 'delivered' => 'success', 'failed' => 'danger'];

$pageTitle = 'SMS Log';
include 'includes/header.php';
?>
<?php if ($notice = sms_mode_notice()): ?><div class="alert alert-warning"><?= e($notice) ?></div><?php endif; ?>
<div class="unified-card">
    <div class="unified-header">
        <h2>Last 200 messages</h2>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($testNumber): ?>
                <form method="post" data-once><?= csrf_field() ?><button class="unified-btn unified-btn-secondary" name="action" value="test">Send test SMS to <?= e(mask_mobile($testNumber)) ?></button></form>
            <?php endif; ?>
            <form method="post"><?= csrf_field() ?><button class="unified-btn unified-btn-secondary">Check delivery status</button></form>
        </div>
    </div>
    <div class="table-responsive"><table class="unified-table w-100">
        <thead><tr><th>Time</th><th>Mobile</th><th>Message</th><th>Gateway ID</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td class="text-nowrap"><?= e(display_date($log['created_at'], 'd M, h:i A')) ?></td>
                <td><?= e($log['mobile']) ?></td>
                <td><?= e($log['message']) ?></td>
                <td><small class="text-muted"><?= e($log['provider'] === 'smsgate' ? $log['provider_message_id'] : '') ?></small></td>
                <td><?php if ($log['provider'] === 'log' && $log['status'] === 'sent'): ?><span class="badge text-bg-secondary">Test, not sent</span>
                    <?php else: ?><span class="badge text-bg-<?= $badges[$log['status']] ?>"><?= e(ucfirst($log['status'])) ?></span><?php endif; ?><?php if ($log['error']): ?><br><small class="text-danger"><?= e($log['error']) ?></small><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="5" class="text-muted text-center py-5">No messages yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include 'includes/footer.php';
