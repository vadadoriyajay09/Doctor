<?php
/**
 * A printable prescription or bill with the clinic letterhead.
 * Expects $document (from find_prescription or find_bill), $documentType ('rx' or 'bill'),
 * and $toolbar (HTML for the buttons, hidden when printing).
 */
$hospital = find_hospital((int) $document['hospital_id']);
$isRx = $documentType === 'rx';
$title = $isRx ? 'Prescription' : 'Receipt';
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= e($title . ' - ' . $document['full_name'] . ' - ' . ($isRx ? $document['rx_date'] : $document['bill_date'])) ?></title>
    <link rel="stylesheet" href="assets/css/print.css?v=<?= filemtime(__DIR__ . '/../assets/css/print.css') ?>">
</head>
<body>
<nav class="toolbar"><?= $toolbar ?></nav>
<article class="sheet">
    <header class="letterhead">
        <div style="display:flex;align-items:center;gap:14px;">
            <?php if (!empty($hospital['logo_path'])): ?>
                <img src="<?= e($hospital['logo_path']) ?>" alt="Logo" style="max-height:60px;max-width:120px;object-fit:contain;">
            <?php endif; ?>
            <div>
                <h1><?= e($hospital['name']) ?></h1>
                <?php if ($hospital['address']): ?><p><?= nl2br(e($hospital['address'])) ?></p><?php endif; ?>
                <?php if ($hospital['contact_mobile']): ?><p>Phone: <?= e($hospital['contact_mobile']) ?></p><?php endif; ?>
                <?php if (!empty($hospital['email'])): ?><p>Email: <?= e($hospital['email']) ?></p><?php endif; ?>
            </div>
        </div>
        <?php if ($isRx): ?>
            <div class="doctor">
                <strong><?= e(doctor_label($document['doctor_name'])) ?></strong>
                <?php if ($document['qualification']): ?><p><?= e($document['qualification']) ?></p><?php endif; ?>
                <?php if ($document['registration_no']): ?><p>Reg. No. <?= e($document['registration_no']) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>
    </header>

    <section class="facts">
        <div><span>Patient</span><?= e($document['full_name']) ?></div>
        <div><span>Age / Gender</span><?= e(($document['age'] !== null ? $document['age'] . ' years' : '—') . ' / ' . $document['gender']) ?></div>
        <div><span>Mobile</span><?= e($document['mobile']) ?></div>
        <div><span>Date</span><?= e(display_date($isRx ? $document['rx_date'] : $document['bill_date'])) ?></div>
        <?php if (!$isRx): ?><div><span>Receipt no.</span><?= (int) $document['bill_number'] ?></div><div><span>Paid by</span><?= e($document['payment_mode']) ?></div><?php if ($document['doctor_name']): ?><div><span>Doctor</span><?= e(doctor_label($document['doctor_name'])) ?></div><?php endif; ?><?php endif; ?>
    </section>

<?php if ($isRx): ?>
    <?php if ($document['diagnosis']): ?><section><h2>Diagnosis</h2><p><?= nl2br(e($document['diagnosis'])) ?></p></section><?php endif; ?>
    <?php if ($document['items']): ?>
        <div class="rx-sign" aria-hidden="true">&#8478;</div>
        <table>
            <thead><tr><th>#</th><th>Medicine</th><th>Morning - Afternoon - Night</th><th>When</th><th>Duration</th></tr></thead>
            <tbody>
            <?php foreach ($document['items'] as $index => $item): ?>
                <tr>
                    <td><?= $index + 1 ?></td>
                    <td><strong><?= e($item['medicine_name']) ?></strong> <?= e($item['dosage']) ?><?php if ($item['instructions']): ?><br><small><?= e($item['instructions']) ?></small><?php endif; ?></td>
                    <td><?= e(dose($item['morning']) . ' - ' . dose($item['afternoon']) . ' - ' . dose($item['night'])) ?></td>
                    <td><?= e(FOOD_TIMINGS[$item['food_timing']] ?? '—') ?></td>
                    <td><?= $item['duration_days'] ? (int) $item['duration_days'] . ((int) $item['duration_days'] === 1 ? ' day' : ' days') : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php if ($document['advice']): ?><section><h2>Advice</h2><p><?= nl2br(e($document['advice'])) ?></p></section><?php endif; ?>
    <?php if ($document['next_visit_date']): ?><p class="next"><strong>Next visit:</strong> <?= e(display_date($document['next_visit_date'])) ?></p><?php endif; ?>
    <footer class="signature"><?= e(doctor_label($document['doctor_name'])) ?></footer>
<?php else: ?>
    <?php if ($document['is_cancelled']): ?><p class="cancelled">CANCELLED</p><?php endif; ?>
    <table>
        <thead><tr><th>#</th><th>Description</th><th>Type</th><th class="amount">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($document['items'] as $index => $item): ?>
            <tr><td><?= $index + 1 ?></td><td><?= e($item['description']) ?></td><td><?= e(CHARGE_TYPES[$item['charge_type']]) ?></td><td class="amount"><?= e(money($item['amount'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <?php if ((float) $document['discount'] > 0): ?>
                <tr><td colspan="3">Subtotal</td><td class="amount"><?= e(money($document['subtotal'])) ?></td></tr>
                <tr><td colspan="3">Discount</td><td class="amount">-<?= e(money($document['discount'])) ?></td></tr>
            <?php endif; ?>
            <tr class="total"><td colspan="3">Total paid</td><td class="amount"><?= e(money($document['total'])) ?></td></tr>
        </tfoot>
    </table>
    <?php if ($document['notes']): ?><p><strong>Note:</strong> <?= e($document['notes']) ?></p><?php endif; ?>
    <footer class="signature">Received by <?= e($document['created_by_name'] ?? '') ?></footer>
<?php endif; ?>
</article>
</body>
</html>
