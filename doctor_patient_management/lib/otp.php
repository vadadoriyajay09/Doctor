<?php
declare(strict_types=1);

/** Purposes in use: booking, walkin, portal_login, password_reset. */
function otp_hash(string $mobile, string $purpose, string $code): string
{
    return hash_hmac('sha256', "$mobile|$purpose|$code", app_key());
}

/**
 * Counts a request for a number that gets no SMS (not registered), so the limits and their
 * messages are the same for every number and do not reveal which numbers are registered.
 */
function record_unsent_otp(string $mobile, string $purpose): void
{
    $stmt = db()->prepare('INSERT INTO otp_requests (hospital_id, mobile, purpose, code_hash, expires_at, ip_address) VALUES (NULL, ?, ?, ?, NOW(), ?)');
    $stmt->execute([$mobile, $purpose, otp_hash($mobile, $purpose, bin2hex(random_bytes(16))), client_ip()]);
}

/** Error text when another OTP may not be sent yet, or null when it may. */
function otp_limit_error(string $mobile, string $purpose): ?string
{
    $pdo = db();
    $wait = (int) config('otp_resend_seconds', 60);

    $stmt = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM otp_requests WHERE mobile = ? AND purpose = ?');
    $stmt->execute([$mobile, $purpose]);
    $age = $stmt->fetchColumn();
    if ($age !== null && $age !== false && (int) $age < $wait) {
        return 'Please wait ' . ($wait - (int) $age) . ' seconds before asking for another OTP.';
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM otp_requests WHERE mobile = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $stmt->execute([$mobile]);
    if ((int) $stmt->fetchColumn() >= (int) config('otp_max_per_mobile_hour', 5)) {
        return 'Too many OTP requests for this number. Try again after one hour.';
    }

    // Reception sends every walk-in OTP from one connection, so this limit is for public pages only.
    if ($purpose !== 'walkin') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM otp_requests
            WHERE ip_address = ? AND purpose <> 'walkin' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $stmt->execute([client_ip()]);
        if ((int) $stmt->fetchColumn() >= (int) config('otp_max_per_ip_hour', 30)) {
            return 'Too many OTP requests from this connection. Try again later.';
        }
    }
    return null;
}

/**
 * Creates and sends a 6-digit code.
 * @return array{ok:bool, error:?string}
 */
function send_otp(string $mobile, string $purpose, ?int $hospitalId = null): array
{
    $pdo = db();
    $minutes = (int) config('otp_expiry_minutes', 5);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    // A named lock stops two quick clicks from both passing the limits.
    $lock = 'otp_' . sha1($mobile);
    $pdo->prepare('DO GET_LOCK(?, 5)')->execute([$lock]);
    try {
        $error = otp_limit_error($mobile, $purpose);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        // Only the newest code works.
        $stmt = $pdo->prepare('UPDATE otp_requests SET expires_at = NOW() WHERE mobile = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([$mobile, $purpose]);

        $stmt = $pdo->prepare('INSERT INTO otp_requests (hospital_id, mobile, purpose, code_hash, expires_at, ip_address)
            VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?)');
        $stmt->execute([$hospitalId, $mobile, $purpose, otp_hash($mobile, $purpose, $code), $minutes, client_ip()]);
    } finally {
        $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$lock]);
    }

    $text = "%s is your OTP. It is valid for $minutes minutes. Do not share it with anyone.";
    $sent = send_sms($mobile, sprintf($text, $code), 'otp', $hospitalId, sprintf($text, '******'), $minutes * 60);

    return $sent
        ? ['ok' => true, 'error' => null]
        : ['ok' => false, 'error' => 'The OTP could not be sent. Please try again in a minute.'];
}

/**
 * Checks a code. It works once, and only for the same number and purpose.
 * @return array{ok:bool, error:?string}
 */
function verify_otp(string $mobile, string $purpose, string $code): array
{
    $pdo = db();
    $code = (string) preg_replace('/\D/', '', $code);

    $stmt = $pdo->prepare('SELECT id, code_hash FROM otp_requests
        WHERE mobile = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
    $stmt->execute([$mobile, $purpose]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'This OTP has expired. Ask for a new one.'];
    }

    // Count the attempt first, so parallel guesses cannot exceed the limit.
    $stmt = $pdo->prepare('UPDATE otp_requests SET attempts = attempts + 1 WHERE id = ? AND used_at IS NULL AND attempts < ?');
    $stmt->execute([$row['id'], (int) config('otp_max_attempts', 5)]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Too many wrong attempts. Ask for a new OTP.'];
    }

    if (!hash_equals((string) $row['code_hash'], otp_hash($mobile, $purpose, $code))) {
        return ['ok' => false, 'error' => 'That OTP is not correct.'];
    }

    $stmt = $pdo->prepare('UPDATE otp_requests SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
    $stmt->execute([$row['id']]);
    return $stmt->rowCount() === 1 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'This OTP was already used.'];
}
