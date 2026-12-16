<?php
declare(strict_types=1);

function find_hospital(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM hospitals WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function hospital_admin(int $hospitalId): ?array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE hospital_id = ? AND role = 'admin' ORDER BY is_active DESC, id LIMIT 1");
    $stmt->execute([$hospitalId]);
    return $stmt->fetch() ?: null;
}

/**
 * Makes a user the only admin of their hospital. A doctor keeps seeing patients
 * (is_also_doctor = 1). The previous admin becomes a doctor again, or staff.
 * Returns an error message or null.
 */
function set_hospital_admin(int $userId): ?string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT hospital_id FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hospitalId = (int) $stmt->fetchColumn();
        // The lock stops two changes at once from leaving two admins.
        $pdo->prepare('SELECT id FROM hospitals WHERE id = ? FOR UPDATE')->execute([$hospitalId]);

        $stmt = $pdo->prepare('SELECT role, is_active FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user || !(int) $user['is_active']) {
            $pdo->rollBack();
            return 'Only an active user can be the hospital admin.';
        }

        $pdo->prepare("UPDATE users SET role = IF(is_also_doctor = 1, 'doctor', 'staff'), is_also_doctor = 0 WHERE hospital_id = ? AND role = 'admin' AND id <> ?")
            ->execute([$hospitalId, $userId]);
        if ($user['role'] !== 'admin') {
            $pdo->prepare("UPDATE users SET is_also_doctor = ?, role = 'admin' WHERE id = ?")->execute([$user['role'] === 'doctor' ? 1 : 0, $userId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return null;
}

/** The clinic's own login link. Creates the link's token the first time it is needed. */
function hospital_login_path(array $hospital): string
{
    $token = (string) ($hospital['login_token'] ?? '');
    if ($token === '') {
        db()->prepare("UPDATE hospitals SET login_token = ? WHERE id = ? AND (login_token IS NULL OR login_token = '')")
            ->execute([bin2hex(random_bytes(16)), (int) $hospital['id']]);
        $token = (string) find_hospital((int) $hospital['id'])['login_token'];
    }
    return 'login.php?t=' . $token;
}

const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const IMAGE_MAX_BYTES = 2097152; // 2 MB

/**
 * Stores a logo or profile photo in uploads/$folder and returns ['path' => ?string, 'error' => ?string].
 * Both are null when no file was chosen. These files are public; patient documents use store_document().
 */
function store_public_image(?array $file, string $folder): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > IMAGE_MAX_BYTES) {
        return ['path' => null, 'error' => 'The image must be under 2 MB.'];
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['path' => null, 'error' => 'The image upload did not finish. Please try again.'];
    }

    // Trust the content, never the file name.
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(IMAGE_TYPES[$mime]) || !@getimagesize($file['tmp_name'])) {
        return ['path' => null, 'error' => 'Only JPG, PNG and WebP images are allowed.'];
    }

    $directory = dirname(__DIR__) . '/uploads/' . $folder;
    $path = 'uploads/' . $folder . '/' . bin2hex(random_bytes(16)) . '.' . IMAGE_TYPES[$mime];
    if ((!is_dir($directory) && !mkdir($directory, 0755, true)) || !move_uploaded_file($file['tmp_name'], dirname(__DIR__) . '/' . $path)) {
        return ['path' => null, 'error' => 'The image could not be saved. Check that uploads/ is writable.'];
    }
    return ['path' => $path, 'error' => null];
}

/** Removes a replaced logo or photo. Ignores anything outside uploads/. */
function delete_public_image(?string $path): void
{
    if ($path && preg_match('#^uploads/(logos|profiles)/[\w.-]+$#', $path) && is_file(dirname(__DIR__) . '/' . $path)) {
        unlink(dirname(__DIR__) . '/' . $path);
    }
}

function find_patient(int $id, int $hospitalId): ?array
{
    $stmt = db()->prepare('SELECT * FROM patients WHERE id = ? AND hospital_id = ? AND is_deleted = 0');
    $stmt->execute([$id, $hospitalId]);
    return $stmt->fetch() ?: null;
}

/** A patient of the signed-in user's clinic, or a redirect to the list. */
function require_patient(int $id): array
{
    $patient = find_patient($id, current_hospital_id());
    if (!$patient) {
        flash('danger', 'Patient not found.');
        redirect('view_patients.php');
    }
    return $patient;
}

/* ---------- Patients by mobile (portal and booking) ---------- */

/** Active records held under a mobile number, in one clinic or in all of them. */
function patients_by_mobile(string $mobile, ?int $hospitalId = null): array
{
    $sql = 'SELECT p.*, h.name AS hospital_name FROM patients p INNER JOIN hospitals h ON h.id = p.hospital_id
        WHERE p.is_deleted = 0 AND h.is_active = 1 AND ' . mobile_sql('p.mobile') . ' IN (?, ?, ?, ?)';
    $params = mobile_variants($mobile);
    if ($hospitalId !== null) {
        $sql .= ' AND p.hospital_id = ?';
        $params[] = $hospitalId;
    }
    $stmt = db()->prepare($sql . ' ORDER BY p.full_name, p.id');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function portal_mobile(): ?string
{
    return $_SESSION['portal_mobile'] ?? null;
}

function require_portal_login(): string
{
    if (!portal_mobile()) {
        redirect('patient_login.php');
    }
    return (string) portal_mobile();
}

/* ---------- Prescriptions ---------- */

const FOOD_TIMINGS = ['' => '—', 'after' => 'After food', 'before' => 'Before food', 'empty' => 'Empty stomach', 'bedtime' => 'At bedtime'];

/** Pass $hospitalId for staff pages. Leave it out only for signed share links. */
function find_prescription(int $id, ?int $hospitalId = null): ?array
{
    $sql = "SELECT r.*, p.full_name, p.mobile, p.age, p.gender, p.weight, p.allergies,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name, u.qualification, u.registration_no
        FROM prescriptions r INNER JOIN patients p ON p.id = r.patient_id INNER JOIN users u ON u.id = r.doctor_id
        WHERE r.id = ? AND p.is_deleted = 0";
    $params = [$id];
    if ($hospitalId !== null) {
        $sql .= ' AND r.hospital_id = ?';
        $params[] = $hospitalId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $prescription = $stmt->fetch();
    if (!$prescription) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY sort_order, id');
    $stmt->execute([$id]);
    $prescription['items'] = $stmt->fetchAll();
    return $prescription;
}

/** 0, 0.5, 1 ... without trailing zeros. */
function dose($value): string
{
    return (string) round((float) $value, 2);
}

/* ---------- Bills ---------- */

const PAYMENT_MODES = ['Cash', 'UPI', 'Card'];
const CHARGE_TYPES = ['consultation' => 'Consultation', 'lab' => 'Lab test', 'procedure' => 'Procedure', 'other' => 'Other'];

const EXPENSE_CATEGORIES = ['Rent', 'Salary', 'Medicines', 'Equipment', 'Electricity', 'Travel', 'Cleaning', 'Other'];

/** Pass $hospitalId for staff pages. Leave it out only for signed share links. */
function find_bill(int $id, ?int $hospitalId = null): ?array
{
    $sql = "SELECT b.*, p.full_name, p.mobile, p.age, p.gender, COALESCE(NULLIF(u.full_name, ''), u.username) AS created_by_name,
            COALESCE(NULLIF(d.full_name, ''), d.username) AS doctor_name
        FROM bills b INNER JOIN patients p ON p.id = b.patient_id LEFT JOIN users u ON u.id = b.created_by LEFT JOIN users d ON d.id = b.doctor_id
        WHERE b.id = ? AND p.is_deleted = 0";
    $params = [$id];
    if ($hospitalId !== null) {
        $sql .= ' AND b.hospital_id = ?';
        $params[] = $hospitalId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $bill = $stmt->fetch();
    if (!$bill) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM bill_items WHERE bill_id = ? ORDER BY id');
    $stmt->execute([$id]);
    $bill['items'] = $stmt->fetchAll();
    return $bill;
}

/* ---------- Documents ---------- */

const DOCUMENT_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const DOCUMENT_CATEGORIES = ['Lab report', 'Blood test', 'X-ray', 'Scan', 'Other'];
const DOCUMENT_MAX_BYTES = 10485760; // 10 MB

function upload_dir(): string
{
    return rtrim((string) config('upload_dir', dirname(__DIR__) . '/storage/uploads'), '/\\');
}

/** Checks and stores one $_FILES entry. Returns an error message or null. */
function store_document(array $patient, array $file, string $title, string $category, int $userId): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($error) || $error === UPLOAD_ERR_NO_FILE) {
        return 'Choose a file to upload.';
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > DOCUMENT_MAX_BYTES) {
        return 'The file is too large. The limit is 10 MB.';
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The upload did not finish. Please try again.';
    }

    // Trust the content, never the name or the type the browser claims.
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(DOCUMENT_TYPES[$mime])) {
        return 'Only PDF, JPG, PNG and WebP files are allowed.';
    }

    $stored = bin2hex(random_bytes(20)) . '.' . DOCUMENT_TYPES[$mime];
    if (!move_uploaded_file($file['tmp_name'], upload_dir() . '/' . $stored)) {
        return 'The file could not be saved. Check that storage/uploads is writable.';
    }

    $original = clip(basename(str_replace('\\', '/', (string) $file['name'])), 200);
    $stmt = db()->prepare('INSERT INTO patient_documents
        (hospital_id, patient_id, title, category, original_name, stored_name, mime_type, file_size, uploaded_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        (int) $patient['hospital_id'], (int) $patient['id'], clip($title !== '' ? $title : $original, 150),
        in_array($category, DOCUMENT_CATEGORIES, true) ? $category : 'Other', $original, $stored, $mime, (int) $file['size'], $userId,
    ]);
    return null;
}
