<?php
declare(strict_types=1);

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/** Runs on every request; only POST requests are checked. */
function verify_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    // PHP drops the whole body, token included, when an upload exceeds post_max_size.
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('The upload is too large for this server. Go back and choose a smaller file.');
    }

    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('This page has expired. Go back, refresh the page and try again.');
    }
}

/* ---------- Input ---------- */

/** A trimmed text value from $_POST; arrays and missing keys become ''. */
function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function valid_date($value): bool
{
    if (!is_string($value)) {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/** Cuts text to a column's length without breaking a multi-byte character. */
function clip(string $text, int $length): string
{
    return mb_substr($text, 0, $length);
}

function money($amount): string
{
    return '₹' . number_format((float) $amount, 2);
}

function display_date(?string $date, string $format = 'd M Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/** '250.50' becomes 25050 paise; null when it is not a valid amount. */
function to_paise(string $value): ?int
{
    return preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value) ? (int) round((float) $value * 100) : null;
}

/** [from, to] taken from the query string; $from is used when none is given. */
function date_range(string $from): array
{
    $from = valid_date($_GET['from'] ?? '') ? $_GET['from'] : $from;
    $to = valid_date($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
    return [$from, max($from, $to)];
}

function role_label(array $user): string
{
    if ($user['role'] === 'admin') {
        return empty($user['is_also_doctor']) ? 'Hospital Admin' : 'Hospital Admin and Doctor';
    }
    return $user['role'] === 'doctor' ? 'Doctor' : 'Staff / Receptionist';
}

/* ---------- Mobile numbers ---------- */

/** Returns +919876543210 style, or null when the number is not usable. */
function normalize_mobile(?string $raw): ?string
{
    $raw = trim((string) $raw);
    $digits = (string) preg_replace('/\D/', '', $raw);

    if (strlen($digits) === 13 && strpos($digits, '091') === 0) {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) === 11 && $digits[0] === '0') {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) === 10 && strpos($raw, '+') !== 0) {
        return preg_match('/^[6-9]/', $digits) ? '+91' . $digits : null;
    }
    if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
        return preg_match('/^91[6-9]/', $digits) ? '+' . $digits : null;
    }
    if (strpos($raw, '+') === 0 && strpos($digits, '91') !== 0 && strlen($digits) >= 8 && strlen($digits) <= 15) {
        return '+' . $digits;
    }
    return null;
}

/** Four digits-only spellings under which older records may hold this number. */
function mobile_variants(string $normalized): array
{
    $digits = ltrim($normalized, '+');
    if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
        $local = substr($digits, 2);
        return [$local, '91' . $local, '0' . $local, '091' . $local];
    }
    return [$digits, $digits, $digits, $digits];
}

/** SQL that strips the punctuation allowed in patients.mobile. */
function mobile_sql(string $column): string
{
    $sql = $column;
    foreach ([' ', '-', '+', '(', ')'] as $char) {
        $sql = "REPLACE($sql, '$char', '')";
    }
    return $sql;
}

function mask_mobile(string $mobile): string
{
    return str_repeat('•', max(0, strlen($mobile) - 4)) . substr($mobile, -4);
}

/* ---------- Counters (token and bill numbers) ---------- */

/**
 * Next number in a per-clinic sequence. Call inside a transaction: the row stays
 * locked until commit, so two people can never get the same number.
 */
function next_number(int $hospitalId, string $scope): int
{
    if (!db()->inTransaction()) {
        throw new LogicException('next_number() needs a transaction.');
    }
    $stmt = db()->prepare('INSERT INTO number_counters (hospital_id, scope, last_number) VALUES (?, ?, LAST_INSERT_ID(1))
        ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)');
    $stmt->execute([$hospitalId, $scope]);
    return (int) db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
}

/* ---------- Links ---------- */

function app_url(string $path = ''): string
{
    return rtrim((string) config('app_url', ''), '/') . '/' . ltrim($path, '/');
}

function app_key(): string
{
    $key = (string) config('app_key', '');
    if (strlen($key) < 32) {
        http_response_code(500);
        exit('Set app_key in config.php to at least 32 random characters.');
    }
    return $key;
}

/** Signed, expiring link a patient can open without logging in. */
function share_url(string $type, int $id, ?int $days = null): string
{
    $expires = time() + 86400 * ($days ?? (int) config('share_link_days', 7));
    $signature = hash_hmac('sha256', "$type|$id|$expires", app_key());
    return app_url('share.php?' . http_build_query(['t' => $type, 'id' => $id, 'exp' => $expires, 'sig' => $signature]));
}

function share_url_is_valid(string $type, int $id, int $expires, string $signature): bool
{
    return $expires >= time() && hash_equals(hash_hmac('sha256', "$type|$id|$expires", app_key()), $signature);
}

/** wa.me link, or null when the patient's number is unusable. */
function whatsapp_url(?string $mobile, string $message): ?string
{
    $normalized = normalize_mobile($mobile);
    return $normalized ? 'https://wa.me/' . ltrim($normalized, '+') . '?text=' . rawurlencode($message) : null;
}
