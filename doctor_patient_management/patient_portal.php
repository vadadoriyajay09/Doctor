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
if ($selected) {
    $stmt = db()->prepare('SELECT * FROM patient_revisits WHERE patient_id = ? AND hospital_id = ? ORDER BY visit_date DESC, id DESC');
    $stmt->execute([$selected['id'], $selected['hospital_id']]);
    $visits = $stmt->fetchAll();

    $stmt = db()->prepare("SELECT r.id, r.rx_date, r.diagnosis, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name
        FROM prescriptions r INNER JOIN users u ON u.id = r.doctor_id
        WHERE r.patient_id = ? AND r.hospital_id = ? ORDER BY r.rx_date DESC, r.id DESC");
    $stmt->execute([$selected['id'], $selected['hospital_id']]);
    $prescriptions = $stmt->fetchAll();
}
$upcoming = $selected && $selected['revisit_date'] && $selected['revisit_date'] >= date('Y-m-d') ? $selected['revisit_date'] : null;

$pageTitle = 'Patient Portal';
$publicWide = true;
include 'includes/public_header.php';
?>
<header class="d-flex justify-content-between align-items-center mb-3">
    <div><p class="eyebrow mb-0">Patient portal</p><span class="text-muted"><?= e($mobile) ?></span></div>
    <form method="post" action="patient_logout.php"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm">Log out</button></form>
</header>

<section id="liveTokens" aria-live="polite"></section>

<?php if (!$selected): ?>
    <section class="public-card"><p class="mb-0">No records are held under this mobile number.</p></section>
<?php else: ?>
    <?php if (count($patients) > 1): ?>
        <form method="get" class="mb-3">
            <label class="form-label" for="patient">Show records of</label>
            <select class="form-select" id="patient" name="patient" onchange="this.form.submit()">
                <?php foreach ($patients as $row): ?>
                    <option value="<?= (int) $row['id'] ?>" <?= $row['id'] === $selected['id'] ? 'selected' : '' ?>><?= e($row['full_name'] . ' — ' . $row['hospital_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>

    <section class="public-card mb-3">
        <h1 class="h4 mb-1"><?= e($selected['full_name']) ?></h1>
        <p class="text-muted mb-3"><?= e($selected['hospital_name']) ?></p>
        <div class="public-next"><span>Next visit</span><strong><?= $upcoming ? e(display_date($upcoming)) : 'Not scheduled' ?></strong></div>
    </section>

    <section class="public-card mb-3">
        <h2 class="h5">Prescriptions</h2>
        <?php foreach ($prescriptions as $row): ?>
            <a class="public-row" href="<?= e(share_url('rx', (int) $row['id'], 1)) ?>" target="_blank" rel="noopener">
                <span><strong><?= e(display_date($row['rx_date'])) ?></strong><br><small class="text-muted"><?= e(doctor_label($row['doctor_name'])) ?><?= $row['diagnosis'] ? ' · ' . e(clip($row['diagnosis'], 80)) : '' ?></small></span>
                <span>View</span>
            </a>
        <?php endforeach; ?>
        <?php if (!$prescriptions): ?><p class="text-muted mb-0">No prescriptions yet.</p><?php endif; ?>
    </section>

    <section class="public-card">
        <h2 class="h5">Past visits</h2>
        <?php foreach ($visits as $visit): ?>
            <article class="public-visit">
                <strong><?= e(display_date($visit['visit_date'])) ?></strong> — <?= e($visit['diagnosis']) ?>
                <?php foreach (['Treatment' => 'treatment', 'Investigation' => 'investigation', 'Prescription' => 'prescription'] as $label => $field): ?>
                    <?php if (!empty($visit[$field])): ?><div><span class="text-muted"><?= $label ?>:</span> <?= nl2br(e($visit[$field])) ?></div><?php endif; ?>
                <?php endforeach; ?>
                <?php if ($visit['next_revisit_date']): ?><div><span class="text-muted">Next visit:</span> <?= e(display_date($visit['next_revisit_date'])) ?></div><?php endif; ?>
            </article>
        <?php endforeach; ?>
        <article class="public-visit">
            <strong><?= e(display_date($selected['visit_date'])) ?></strong> — <?= e($selected['diagnosis'] ?: 'First visit') ?>
            <?php if ($selected['treatment']): ?><div><span class="text-muted">Treatment:</span> <?= nl2br(e($selected['treatment'])) ?></div><?php endif; ?>
        </article>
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
            var card = add(box, 'div', 'public-card token-card mb-3');
            add(card, 'div', 'text-muted mb-2', token.patient + ' · ' + token.doctor + ' · ' + token.clinic);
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
include 'includes/public_footer.php';
