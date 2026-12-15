<?php // Prescriptions, bills and documents on patient_profile.php ?>
<div class="row g-4 mt-1">
    <div class="col-lg-6">
        <section class="unified-card h-100">
            <div class="unified-header"><h2><i class="fa-solid fa-prescription" style="color: #0ea5e9;"></i> Prescriptions</h2></div>
            <div class="table-responsive"><table class="unified-table w-100"><tbody>
                <?php foreach ($prescriptions as $row): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(display_date($row['rx_date'])) ?></td>
                        <td><?= e($row['diagnosis'] ?: '—') ?><br><small class="text-muted"><?= e(doctor_label($row['doctor_name'])) ?></small></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="prescription_view.php?id=<?= (int) $row['id'] ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$prescriptions): ?><tr><td class="text-muted">No prescriptions yet.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="unified-card h-100">
            <div class="unified-header"><h2><i class="fa-solid fa-receipt" style="color: #10b981;"></i> Bills</h2></div>
            <div class="table-responsive"><table class="unified-table w-100"><tbody>
                <?php foreach ($bills as $row): ?>
                    <tr>
                        <td>No. <?= (int) $row['bill_number'] ?></td>
                        <td class="text-nowrap"><?= e(display_date($row['bill_date'])) ?></td>
                        <td><?= e(money($row['total'])) ?> <small class="text-muted"><?= $row['is_cancelled'] ? 'Cancelled' : e($row['payment_mode']) ?></small></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="bill_view.php?id=<?= (int) $row['id'] ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$bills): ?><tr><td class="text-muted">No bills yet.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    </div>
</div>

<section class="unified-card mt-4" id="documents">
    <div class="unified-header"><h2><i class="fa-solid fa-file-medical" style="color: #8b5cf6;"></i> Lab Reports & Documents</h2></div>
    <form method="post" action="document.php" enctype="multipart/form-data" class="row g-3 align-items-end" style="padding: 24px;" data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
        <div class="col-md-3"><label class="form-label" for="docFile">File (PDF or image, up to 10 MB)</label><input class="form-control" type="file" id="docFile" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" required></div>
        <div class="col-md-3"><label class="form-label" for="docTitle">Title</label><input class="form-control" id="docTitle" name="title" maxlength="150" placeholder="CBC report"></div>
        <div class="col-md-3"><label class="form-label" for="docCategory">Type</label><select class="form-select" id="docCategory" name="category"><?php foreach (DOCUMENT_CATEGORIES as $category): ?><option><?= e($category) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><button class="btn btn-primary w-100" name="action" value="upload">Upload</button></div>
    </form>
    <?php foreach ($documents as $document): $url = 'document.php?id=' . (int) $document['id']; ?>
        <details class="document-item">
            <summary><strong><?= e($document['title']) ?></strong> <span class="text-muted"><?= e($document['category']) ?>, <?= e(display_date($document['created_at'])) ?></span></summary>
            <div class="d-flex gap-2 my-3">
                <a class="btn btn-sm btn-outline-primary" href="<?= e($url) ?>" target="_blank" rel="noopener">Open in new tab</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($url) ?>&download=1">Download</a>
                <?php if (is_clinician()): ?>
                    <form method="post" action="document.php" onsubmit="return confirm('Remove this document?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
                        <input type="hidden" name="document_id" value="<?= (int) $document['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger" name="action" value="delete">Remove</button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($document['mime_type'] === 'application/pdf'): ?>
                <iframe src="<?= e($url) ?>" title="<?= e($document['title']) ?>" loading="lazy"></iframe>
            <?php else: ?>
                <img src="<?= e($url) ?>" alt="<?= e($document['title']) ?>" loading="lazy">
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
    <?php if (!$documents): ?><p class="text-muted" style="padding: 0 24px 24px; margin: 0;">No documents yet.</p><?php endif; ?>
</section>
