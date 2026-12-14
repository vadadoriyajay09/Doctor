<?php
declare(strict_types=1);

session_start();

define('DB_HOST', 'server51.dnsbootclub.com');
define('DB_NAME', 'medipati_medipatient');
define('DB_USER', 'medipati_medipatient');
define('DB_PASS', 'PT9581@@');

// define('SUPER_ADMIN_USERNAME', 'admin123');
// define('SUPER_ADMIN_PASSWORD_HASH', '$2y$10$VIFdXBZjqqOTZ.1xKGfbx.ZFKyE0EKoXWJmufn6fm5FP5oVCj.6nO');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed. Update db.php with your MySQL credentials.');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['hospital_id']);
}

function is_super_admin_logged_in(): bool
{
    return !empty($_SESSION['super_admin']);
}

function authenticate_super_admin(string $username, string $password): bool
{
    global $pdo;

    try {
        $stmt = $pdo->prepare('SELECT password_hash FROM super_admins WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        return $row && password_verify($password, (string) $row['password_hash']);
    } catch (PDOException $e) {
        return $username === SUPER_ADMIN_USERNAME && password_verify($password, SUPER_ADMIN_PASSWORD_HASH);
    }
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

function require_super_admin_login(): void
{
    if (!is_super_admin_logged_in()) {
        flash('danger', 'Please sign in with the super admin account.');
        redirect('index.php');
    }
}

function current_hospital_id(): int
{
    return (int) ($_SESSION['hospital_id'] ?? 0);
}

function current_hospital_name(): string
{
    return (string) ($_SESSION['hospital_name'] ?? 'Hospital');
}

function current_user_role(): string
{
    return (string) ($_SESSION['role'] ?? 'staff');
}

function can_manage_staff(): bool
{
    return current_user_role() === 'doctor' || is_super_admin_logged_in();
}

function require_staff_manager(): void
{
    require_login();

    if (!can_manage_staff()) {
        flash('danger', 'Only doctors or super admins can manage staff users.');
        redirect('index.php');
    }
}

function sidebar_counts(PDO $pdo): array
{
    if (!is_logged_in()) {
        return ['users' => 0, 'queue' => 0];
    }

    $hospitalId = current_hospital_id();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE hospital_id = ? AND is_active = 1');
    $stmt->execute([$hospitalId]);
    $users = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE hospital_id = ? AND is_deleted = 0  AND (in_queue IS NOT NULL )');
    $stmt->execute([$hospitalId]);
    $queue = (int) $stmt->fetchColumn();

    return ['users' => $users, 'queue' => $queue];
}

function ensure_subscription_columns(PDO $pdo): void
{
    $columns = $pdo->query('SHOW COLUMNS FROM hospitals')->fetchAll();
    $existing = array_column($columns, 'Field');

    $sql = [];
    if (!in_array('subscription_plan', $existing, true)) {
        $sql[] = 'ALTER TABLE hospitals ADD COLUMN subscription_plan VARCHAR(40) NOT NULL DEFAULT "starter"';
    }
    if (!in_array('subscription_status', $existing, true)) {
        $sql[] = 'ALTER TABLE hospitals ADD COLUMN subscription_status VARCHAR(20) NOT NULL DEFAULT "active"';
    }
    if (!in_array('subscription_expires_at', $existing, true)) {
        $sql[] = 'ALTER TABLE hospitals ADD COLUMN subscription_expires_at DATE NULL';
    }

    foreach ($sql as $statement) {
        $pdo->exec($statement);
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function calculate_age(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }

    try {
        return (new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (Exception $e) {
        return null;
    }
}

function calculate_bmi($weight, $height): ?float
{
    $weight = (float) $weight;
    $height = (float) $height;

    if ($weight <= 0 || $height <= 0) {
        return null;
    }

    $meters = $height / 100;
    return round($weight / ($meters * $meters), 2);
}

function validate_patient(array $data, bool $isStaffIntake = false): array
{
    $errors = [];

    if (trim($data['first_name'] ?? '') === '') {
        $errors[] = 'First name is required.';
    }


    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', (string) ($data['mobile'] ?? ''))) {
        $errors[] = 'Enter a valid mobile number.';
    }

    if (($data['email'] ?? '') !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (!in_array(($data['gender'] ?? ''), ['Male', 'Female', 'Other'], true)) {
        $errors[] = 'Select a valid gender.';
    }

    if (isset($data['weight']) && trim((string) $data['weight']) !== '') {
        if ((float) $data['weight'] <= 0) {
            $errors[] = 'Weight must be greater than zero.';
        }
    }

    if (isset($data['height']) && trim((string) $data['height']) !== '') {
        if ((float) $data['height'] <= 0) {
            $errors[] = 'Height must be greater than zero.';
        }
    }

    if (!$isStaffIntake && empty($data['visit_date'])) {
        $errors[] = 'Visit date is required.';
    }

    if (!$isStaffIntake) {
        if (empty($data['revisit_date'])) {
            $errors[] = 'Revisit date is required.';
        }
        if (trim($data['treatment'] ?? '') === '') {
            $errors[] = 'Treatment is required.';
        }
        // if (trim($data['prescription'] ?? '') === '') {
        //     $errors[] = 'Prescription is required.';
        // }
    }

    return $errors;
}

function patient_params(array $data): array
{
    $age = calculate_age($data['dob'] ?? null)??$data['age'];
    
    $bmi = calculate_bmi($data['weight'] ?? 0, $data['height'] ?? 0);
    $fullname = trim(($data['first_name'] ?? '') . ' ' . ($data['middle_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));

    return [
        ':full_name' => $fullname,
        ':mobile' => trim($data['mobile'] ?? ''),
        ':email' => trim($data['email'] ?? ''),
        ':dob' => $data['dob'] ?: null,
        ':age' => $age,
        ':gender' => $data['gender'] ?? '',
        ':weight' => $data['weight'] ?: null,
        ':height' => $data['height'] ?: null,
        ':bmi' => $bmi,
        ':blood_group' => trim($data['blood_group'] ?? ''),
        ':allergies' => trim($data['allergies'] ?? ''),
        ':existing_conditions' => trim($data['existing_conditions'] ?? ''),
        ':current_medications' => trim($data['current_medications'] ?? ''),
        ':medical_history' => trim($data['medical_history'] ?? ''),
        ':diagnosis' => trim($data['diagnosis'] ?? ''),
        ':treatment' => trim($data['treatment'] ?? ''),
        ':investigation' => trim($data['investigation'] ?? ''),
        ':o2_saturation' => trim($data['o2_saturation'] ?? ''),
        ':blood_sugar' => trim($data['blood_sugar'] ?? ''),
        ':blood_pressure' => trim($data['blood_pressure'] ?? ''),
        ':visit_date' => $data['visit_date'] ?: null,
        ':revisit_date' => $data['revisit_date'] ?: null,
        ':notes' => trim($data['notes'] ?? ''),
    ];
}

function patient_status(?string $revisitDate): array
{
    if (!$revisitDate) {
        return ['Completed', 'secondary'];
    }

    $today = new DateTime('today');
    $revisit = new DateTime($revisitDate);

    if ($revisit->format('Y-m-d') === $today->format('Y-m-d')) {
        return ['Due Today', 'warning'];
    }

    if ($revisit > $today) {
        return ['Upcoming', 'info'];
    }

    return ['Overdue', 'danger'];
}

function change_password(string $currentPassword, string $newPassword): bool
{
    global $pdo;

    if (!is_logged_in()) {
        return false;
    }

    $userId = (int) $_SESSION['user_id'];

    try {
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
            return false;
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updateStmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $updateStmt->execute([$newHash, $userId]);

        return true;
    } catch (PDOException $e) {
        return false;
    }
}