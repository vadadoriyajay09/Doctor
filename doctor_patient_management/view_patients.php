<?php
require_once 'db.php';
require_login();

$queueView = ($_GET['queue'] ?? '') === '1';
$pageTitle = $queueView ? "Today's Queue" : "View Patients";
$where = ['hospital_id = :hospital_id', 'is_deleted = 0'];
$params = [':hospital_id' => current_hospital_id()];

if ($queueView) {
    $where[] = '(in_queue IS NOT NULL)';
}

if (($search = trim($_GET['search'] ?? '')) !== '') {
    $pattern = '%' . implode('%', str_split(strtolower($search))) . '%';
    $where[]="(LOWER(full_name) LIKE :pattern OR mobile LIKE :mobile_search)";
    $params[':pattern'] = $pattern;
    $params[':mobile_search'] = '%' . $search . '%';
}

if (($gender = $_GET['gender'] ?? '') !== '' && in_array($gender, ['Male', 'Female', 'Other'], true)) {
    $where[] = 'gender = :gender';
    $params[':gender'] = $gender;
}

if (($visitDate = $_GET['visit_date'] ?? '') !== '') {
    $where[] = 'visit_date = :visit_date';
    $params[':visit_date'] = $visitDate;
}

if (($revisit = $_GET['revisit_date'] ?? '') !== '') {
    $where[] = 'revisit_date = :revisit_date';
    $params[':revisit_date'] = $revisit;
}

if (($createdFrom = $_GET['created_from'] ?? '') !== '') {
    $where[] = 'created_at >= :created_from';
    $params[':created_from'] = $createdFrom;
}

if (($_GET['upcoming_revisits'] ?? '') === '1') {
    $where[] = 'revisit_date >= CURDATE()';
}

$allowedSort = ['id', 'full_name', 'mobile', 'visit_date', 'revisit_date'];
$sort = in_array($_GET['sort'] ?? '', $allowedSort, true) ? $_GET['sort'] : 'id';
$order = strtoupper($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

if ($queueView) {
    $sort = 'in_queue';
    $order = 'Asc';
}

// Pagination logic
$allowedLimits = [10, 25, 50, 100];
$limit = isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowedLimits) ? (int)$_GET['limit'] : 50;
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Get total count for pagination
$countSql = 'SELECT COUNT(*) FROM patients WHERE ' . implode(' AND ', $where);
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

$stmt = $pdo->prepare('SELECT * FROM patients WHERE ' . implode(' AND ', $where) . " ORDER BY $sort $order LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$patients = $stmt->fetchAll();

// Function to generate pagination URLs
function getPaginationUrl($pageNum) {
    $queryParams = $_GET;
    $queryParams['page'] = $pageNum;
    return '?' . http_build_query($queryParams);
}

include 'includes/header.php';
?>


<div class="unified-card">
    <div class="unified-header">
        <h2>
            <i class="fa-solid <?= $queueView ? 'fa-clipboard-list' : 'fa-users' ?>" style="color: #0ea5e9;"></i>
            <?= $queueView ? 'Today\'s Queue' : 'Patient Records' ?>
        </h2>
        <a class="unified-btn unified-btn-primary shadow-sm" href="add_patient.php">
            <i class="fa-solid fa-plus me-2"></i> Add Patient
        </a>
    </div>

    <div class="unified-toolbar">
        <form class="toolbar-filters" method="get">
            <div>
                <label class="unified-label">Search</label>
                <input class="unified-input" style="width: 250px;" name="search" id="searchInput" value="<?= e($_GET['search'] ?? '') ?>" placeholder="Search patients...">
            </div>
            <div>
                <label class="unified-label">Per Page</label>
                <select class="unified-select" name="limit" onchange="this.form.submit()">
                    <option value="10" <?= $limit === 10 ? 'selected' : '' ?>>10</option>
                    <option value="25" <?= $limit === 25 ? 'selected' : '' ?>>25</option>
                    <option value="50" <?= $limit === 50 ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $limit === 100 ? 'selected' : '' ?>>100</option>
                </select>
            </div>
            <div class="d-flex align-items-end gap-2">
                <button class="unified-btn unified-btn-secondary" type="submit">Filter</button>
                <?php if (!empty($_GET['search']) || !empty($_GET['limit']) && $_GET['limit'] != 50): ?>
                    <a class="unified-btn unified-btn-secondary" href="<?= $queueView ? 'view_patients.php?queue=1' : 'view_patients.php' ?>">Clear</a>
                <?php endif; ?>
            </div>
            <?php if ($queueView): ?>
                <input type="hidden" name="queue" value="1">
            <?php endif; ?>
        </form>
        
        <!-- DataTables Buttons will be moved here by JS -->
        <div id="dtButtonsContainer"></div>
    </div>

    <div class="table-responsive">
        <table id="patientsTable" class="unified-table w-100">
            <thead>
            <tr>
                <th width="5%">No</th>
                <th width="30%">Patient</th>
                <th width="15%">Mobile</th>
                <th width="15%">Visit Date</th>
                <th width="15%">Revisit Date</th>
                <th width="20%" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($patients as $index => $patient): ?>
                <tr class="patient-row">
                    <td class="text-muted"><?= $offset + $index + 1 ?></td>
                    <td>
                        <div class="name-cell">
                            <div class="table-avatar"><?= e(strtoupper(substr($patient['full_name'], 0, 1))) ?></div>
                            <?= e($patient['full_name']) ?>
                        </div>
                    </td>
                    <td><?= e($patient['mobile']) ?></td>
                    <td><span class="status-badge bg-light"><i class="fa-regular fa-calendar"></i> <?= e($patient['visit_date']) ?></span></td>
                    <td>
                        <?php if ($patient['revisit_date']): ?>
                            <span class="status-badge bg-info"><i class="fa-regular fa-calendar-check"></i> <?= e($patient['revisit_date']) ?></span>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-1">
                            <a class="action-icon view" title="View Profile" href="patient_profile.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-eye"></i></a>
                            <?php if(current_user_role() === 'staff' && $patient['in_queue'] === null){ ?>
                                <a class="action-icon add-revisit" title="Add to Queue" href="add_to_queue.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-plus"></i></a>
                            <?php }else if(current_user_role() === 'doctor'){ ?>
                                <a class="action-icon add-revisit" title="Add Revisit" href="add_revisit.php?patient_id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-calendar-plus"></i></a>
                            <?php } ?>
                            <a class="action-icon edit" title="Edit Patient" href="edit_patient.php?id=<?= (int) $patient['id'] ?>"><i class="fa-solid fa-pen"></i></a>
                            <button class="action-icon delete delete-btn" title="Delete Patient" data-id="<?= (int) $patient['id'] ?>" data-name="<?= e($patient['full_name']) ?>" data-bs-toggle="modal" data-bs-target="#deleteModal"><i class="fa-solid fa-trash"></i></button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$patients): ?>
                <tr>
                    <td colspan="6" class="text-center py-5">
                        <div class="text-muted mb-2"><i class="fa-solid fa-inbox fa-2x opacity-50"></i></div>
                        <h6 class="text-muted fw-semibold mb-0">No Patients Found</h6>
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Custom Pagination Controls -->
    <?php if ($totalPages > 1): ?>
        <div class="custom-pagination-container" style="border-top: 1px solid #e2e8f0; margin:0;">
            <a class="custom-page-link <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= $page <= 1 ? '#' : getPaginationUrl($page - 1) ?>">
                <i class="fa-solid fa-chevron-left me-1"></i> Prev
            </a>
            
            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);

            if ($startPage > 1) {
                echo '<a class="custom-page-link" href="' . getPaginationUrl(1) . '">1</a>';
                if ($startPage > 2) echo '<span class="custom-pagination-dots">...</span>';
            }

            for ($i = $startPage; $i <= $endPage; $i++) {
                $active = $i === $page ? 'active' : '';
                echo '<a class="custom-page-link ' . $active . '" href="' . getPaginationUrl($i) . '">' . $i . '</a>';
            }

            if ($endPage < $totalPages) {
                if ($endPage < $totalPages - 1) echo '<span class="custom-pagination-dots">...</span>';
                echo '<a class="custom-page-link" href="' . getPaginationUrl($totalPages) . '">' . $totalPages . '</a>';
            }
            ?>
            
            <a class="custom-page-link <?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= $page >= $totalPages ? '#' : getPaginationUrl($page + 1) ?>">
                Next <i class="fa-solid fa-chevron-right ms-1"></i>
            </a>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        const val = searchInput.value;
        if (val) {
            searchInput.focus();
            searchInput.setSelectionRange(val.length, val.length);
        }
    }
});
</script>

<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="delete_patient.php">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id" id="deletePatientId">
                <p class="mb-0">Soft delete <strong id="deletePatientName"></strong>? The record will be hidden from active lists.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash me-2"></i>Delete</button>
            </div>
        </form>
    </div>
</div>
<?php include 'includes/footer.php'; ?>