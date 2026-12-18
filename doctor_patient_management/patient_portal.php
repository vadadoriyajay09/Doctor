<?php
// Read-only: this page shows records and has no form that changes them.
require_once 'db.php';
$mobile = require_portal_login();

$patients = patients_by_mobile($mobile);
$selected = $patients[0] ?? null;
foreach ($patients as $row) {
    if ((int) $row['id'] === (int) ($_GET['patient'] ?? 0)) {
        $selected = $row;
    }
}

$visits = $prescriptions = [];
$appointment = null;
if ($selected) {
    $stmt = db()->prepare('SELECT * FROM patient_revisits WHERE patient_id = ? AND hospital_id = ? ORDER BY visit_date DESC, id DESC');
    $stmt->execute([$selected['id'], $selected['hospital_id']]);
    $visits = $stmt->fetchAll();

    $stmt = db()->prepare("SELECT r.id, r.rx_date, r.diagnosis, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name
        FROM prescriptions r INNER JOIN users u ON u.id = r.doctor_id
        WHERE r.patient_id = ? AND r.hospital_id = ? ORDER BY r.rx_date DESC, r.id DESC");
    $stmt->execute([$selected['id'], $selected['hospital_id']]);
    $prescriptions = $stmt->fetchAll();

    foreach (portal_appointments($mobile) as $row) {
        if ((int) $row['patient_id'] === (int) $selected['id'] && $row['status'] === 'booked' && $row['appointment_date'] >= date('Y-m-d')) {
            $appointment = $row;
        }
    }
}
$upcoming = $selected && $selected['revisit_date'] && $selected['revisit_date'] >= date('Y-m-d') ? $selected['revisit_date'] : null;

$portalPage = true;
$pageTitle = 'My Records';
include 'includes/header.php';
?>
<section id="liveTokens" aria-live="polite"></section>

<?php if (!$selected): ?>
    <section class="unified-card portal-section"><p class="mb-0">No records are held under this mobile number.</p></section>
<?php else: ?>
    <section class="unified-card">
        <?php if (count($patients) > 1): ?>
            <div class="unified-toolbar">
                <form method="get" class="toolbar-filters">
                    <div>
                        <label class="unified-label" for="patient">Show records of</label>
                        <select class="form-select" id="patient" name="patient" onchange="this.form.submit()">
                            <?php foreach ($patients as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= $row['id'] === $selected['id'] ? 'selected' : '' ?>><?= e($row['full_name'] . ' — ' . $row['hospital_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        <div class="portal-section">
            <h2 class="h4 mb-1"><?= e($selected['full_name']) ?></h2>
            <p class="text-muted mb-3"><?= e($selected['hospital_name']) ?></p>
            <div class="portal-next mb-3">
                <div><span>Next visit advised</span><strong><?= $upcoming ? e(display_date($upcoming)) : 'Not scheduled' ?></strong></div>
                <div><span>Appointment</span><strong><?= $appointment ? e(display_date($appointment['appointment_date'])) . ' · ' . e(doctor_label($appointment['doctor_name'])) : 'None booked' ?></strong></div>
            </div>
            <?php if ($appointment): ?>
                <a class="btn btn-outline-primary btn-sm" href="patient_appointments.php">See my appointment</a>
            <?php else: ?>
                <a class="btn btn-primary btn-sm" href="patient_appointment_form.php?patient=<?= (int) $selected['id'] ?>"><i class="fa-solid fa-calendar-plus me-1"></i>Book appointment</a>
            <?php endif; ?>
        </div>
    </section>

    <section class="unified-card">
        <div class="unified-header"><h2><i class="fa-solid fa-prescription" style="color: #0ea5e9;"></i> Prescriptions</h2></div>
        <div class="table-responsive"><table class="unified-table w-100"><tbody>
            <?php foreach ($prescriptions as $row): ?>
                <tr>
                    <td class="text-nowrap"><?= e(display_date($row['rx_date'])) ?></td>
                    <td><?= e($row['diagnosis'] ? clip($row['diagnosis'], 80) : '—') ?><br><small class="text-muted"><?= e(doctor_label($row['doctor_name'])) ?></small></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(share_url('rx', (int) $row['id'], 1)) ?>" target="_blank" rel="noopener">View</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$prescriptions): ?><tr><td class="text-muted">No prescriptions yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>

    <section class="unified-card">
        <div class="unified-header"><h2><i class="fa-solid fa-notes-medical" style="color: #10b981;"></i> Past visits</h2></div>
        <div class="table-responsive"><table class="unified-table w-100"><tbody>
            <?php foreach ($visits as $visit): ?>
                <tr>
                    <td class="text-nowrap align-top"><strong><?= e(display_date($visit['visit_date'])) ?></strong></td>
                    <td>
                        <?= e($visit['diagnosis']) ?>
                        <?php foreach (['Treatment' => 'treatment', 'Investigation' => 'investigation', 'Prescription' => 'prescription'] as $label => $field): ?>
                            <?php if (!empty($visit[$field])): ?><div><span class="text-muted"><?= $label ?>:</span> <?= nl2br(e($visit[$field])) ?></div><?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($visit['next_revisit_date']): ?><div><span class="text-muted">Next visit:</span> <?= e(display_date($visit['next_revisit_date'])) ?></div><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td class="text-nowrap align-top"><strong><?= e(display_date($selected['visit_date'])) ?></strong></td>
                <td>
                    <?= e($selected['diagnosis'] ?: 'First visit') ?>
                    <?php if ($selected['treatment']): ?><div><span class="text-muted">Treatment:</span> <?= nl2br(e($selected['treatment'])) ?></div><?php endif; ?>
                </td>
            </tr>
        </tbody></table></div>
    </section>
<?php endif; ?>
<?php
$tokens = json_encode(portal_tokens($mobile), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$extraScripts = <<<HTML
<script>
(function () {
    var box = document.getElementById('liveTokens');
    var messages = {
        consulting: 'It is your turn. Please go in.',
        done: 'This visit is finished.',
        skipped: 'Your token was called and skipped. Please speak to reception.',
        cancelled: 'This token was cancelled.'
    };

    function add(parent, tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        parent.appendChild(node);
        return node;
    }

    function draw(tokens) {
        box.textContent = '';
        tokens.forEach(function (token) {
            var card = add(box, 'div', 'unified-card portal-section token-card');
            add(card, 'div', 'text-muted mb-2', 'Today · ' + token.patient + ' · ' + token.doctor + ' · ' + token.clinic);
            var grid = add(card, 'div', 'token-grid');
            [['Now consulting', token.current === null ? '—' : token.current],
             ['Your token', token.number],
             ['Estimated time', token.estimate || '—']].forEach(function (cell) {
                var item = add(grid, 'div');
                add(item, 'span', '', cell[0]);
                add(item, 'strong', '', cell[1]);
            });
            var text = messages[token.status] || (token.ahead === 0 ? 'You are next.' : token.ahead + (token.ahead === 1 ? ' patient' : ' patients') + ' ahead of you.');
            add(card, 'p', 'mb-0 mt-3', text);
        });
    }

    draw($tokens);
    setInterval(function () {
        if (document.hidden) return;
        fetch('patient_status.php', { credentials: 'same-origin' }).then(function (response) {
            if (response.status === 401) { location.href = 'patient_login.php'; return null; }
            return response.ok ? response.json() : null;
        }).then(function (data) { if (data) draw(data.tokens); }).catch(function () { /* offline: keep the last values */ });
    }, 10000);
})();
</script>
HTML;
include 'includes/footer.php';
