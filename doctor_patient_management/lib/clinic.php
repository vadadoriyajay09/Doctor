<?php
declare(strict_types=1);

function find_hospital(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM hospitals WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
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

/** Pass $hospitalId for staff pages. Leave it out only for signed share links. */
function find_bill(int $id, ?int $hospitalId = null): ?array
{
    $sql = "SELECT b.*, p.full_name, p.mobile, p.age, p.gender, COALESCE(NULLIF(u.full_name, ''), u.username) AS created_by_name
        FROM bills b INNER JOIN patients p ON p.id = b.patient_id LEFT JOIN users u ON u.id = b.created_by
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
