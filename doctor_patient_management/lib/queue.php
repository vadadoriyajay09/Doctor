<?php
declare(strict_types=1);

/** Doctors who can take tokens in a clinic. */
function clinic_doctors(int $hospitalId): array
{
    $stmt = db()->prepare("SELECT id, COALESCE(NULLIF(full_name, ''), username) AS name
        FROM users WHERE hospital_id = ? AND (role = 'doctor' OR (role = 'admin' AND is_also_doctor = 1)) AND is_active = 1 ORDER BY id");
    $stmt->execute([$hospitalId]);
    return $stmt->fetchAll();
}

function find_doctor(int $hospitalId, int $doctorId): ?array
{
    foreach (clinic_doctors($hospitalId) as $doctor) {
        if ((int) $doctor['id'] === $doctorId) {
            return $doctor;
        }
    }
    return null;
}

function doctor_label(?string $name): string
{
    $name = trim((string) $name);
    return preg_match('/^dr\b/i', $name) ? $name : 'Dr. ' . $name;
}

/** The time waiting is counted from: now, or today's OPD opening time if that is later. */
function queue_base_time(array $hospital): int
{
    return max(time(), (int) strtotime(date('Y-m-d') . ' ' . $hospital['opd_start_time']));
}

/**
 * Today's tokens for one doctor, each with patients_ahead and live_estimate:
 * base time + patients_ahead * average consultation minutes.
 * The patient now with the doctor counts as one patient ahead.
 */
function todays_queue(array $hospital, int $doctorId): array
{
    $stmt = db()->prepare('SELECT q.*, p.full_name, p.mobile, p.gender, p.age
        FROM queue_tokens q INNER JOIN patients p ON p.id = q.patient_id
        WHERE q.hospital_id = ? AND q.doctor_id = ? AND q.token_date = ? ORDER BY q.token_number');
    $stmt->execute([(int) $hospital['id'], $doctorId, date('Y-m-d')]);
    $tokens = $stmt->fetchAll();

    $ahead = current_token_number($tokens) === null ? 0 : 1;
    $base = queue_base_time($hospital);
    $seconds = max(1, (int) $hospital['avg_consultation_minutes']) * 60;

    foreach ($tokens as &$token) {
        $token['patients_ahead'] = null;
        $token['live_estimate'] = null;
        if ($token['status'] === 'waiting') {
            $token['patients_ahead'] = $ahead;
            $token['live_estimate'] = $base + $ahead * $seconds;
            $ahead++;
        }
    }
    unset($token);
    return $tokens;
}

function current_token_number(array $tokens): ?int
{
    foreach ($tokens as $token) {
        if ($token['status'] === 'consulting') {
            return (int) $token['token_number'];
        }
    }
    return null;
}

/** True while today's patients are still waiting for this doctor. */
function has_open_tokens(int $doctorId): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM queue_tokens WHERE doctor_id = ? AND token_date = ? AND status IN ('waiting', 'consulting')");
    $stmt->execute([$doctorId, date('Y-m-d')]);
    return (int) $stmt->fetchColumn() > 0;
}

function token_scope(int $doctorId): string
{
    return 'token:' . $doctorId . ':' . date('Y-m-d');
}

/** Serialises queue changes for one doctor and day. Call inside a transaction. */
function lock_queue(int $hospitalId, int $doctorId): void
{
    $stmt = db()->prepare('INSERT INTO number_counters (hospital_id, scope, last_number) VALUES (?, ?, 0)
        ON DUPLICATE KEY UPDATE last_number = last_number');
    $stmt->execute([$hospitalId, token_scope($doctorId)]);
}

/**
 * Gives the patient today's next token, or returns the active one they already hold.
 * $options: source ('online' or 'walkin'), otp_verified, skip_reason, created_by
 * @return array{id:int, number:int, estimate:int, new:bool}
 */
function issue_token(array $hospital, int $doctorId, int $patientId, array $options): array
{
    $pdo = db();
    $hospitalId = (int) $hospital['id'];
    $today = date('Y-m-d');

    $pdo->beginTransaction();
    try {
        lock_queue($hospitalId, $doctorId);

        $stmt = $pdo->prepare("SELECT id, token_number, estimated_at FROM queue_tokens
            WHERE hospital_id = ? AND doctor_id = ? AND patient_id = ? AND token_date = ?
            AND status IN ('waiting', 'consulting', 'skipped') LIMIT 1 FOR UPDATE");
        $stmt->execute([$hospitalId, $doctorId, $patientId, $today]);
        $existing = $stmt->fetch();
        if ($existing) {
            $pdo->commit();
            return [
                'id' => (int) $existing['id'],
                'number' => (int) $existing['token_number'],
                'estimate' => (int) strtotime($existing['estimated_at']),
                'new' => false,
            ];
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM queue_tokens
            WHERE hospital_id = ? AND doctor_id = ? AND token_date = ? AND status IN ('waiting', 'consulting')");
        $stmt->execute([$hospitalId, $doctorId, $today]);
        $ahead = (int) $stmt->fetchColumn();
        $estimate = queue_base_time($hospital) + $ahead * max(1, (int) $hospital['avg_consultation_minutes']) * 60;

        $number = next_number($hospitalId, token_scope($doctorId));
        $stmt = $pdo->prepare('INSERT INTO queue_tokens
            (hospital_id, doctor_id, patient_id, token_date, token_number, source, estimated_at, otp_verified, otp_skip_reason, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $hospitalId, $doctorId, $patientId, $today, $number, $options['source'], date('Y-m-d H:i:s', $estimate),
            empty($options['otp_verified']) ? 0 : 1, $options['skip_reason'] ?? null, $options['created_by'] ?? null,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['id' => $id, 'number' => $number, 'estimate' => $estimate, 'new' => true];
}

function send_token_sms(array $hospital, string $mobile, array $token): void
{
    $text = sprintf(
        '%s: your token number is %d. Estimated time %s. Live status: %s',
        $hospital['name'], $token['number'], date('h:i A', $token['estimate']), app_url('patient_login.php')
    );
    send_sms($mobile, $text, 'token', (int) $hospital['id']);
}

/**
 * Tells the patient by SMS that their token was skipped or cancelled.
 * Call after change_queue() succeeds. Returns ['type' => ..., 'message' => ...] for staff.
 */
function notify_queue_change(array $hospital, int $tokenId, string $action): array
{
    $stmt = db()->prepare('SELECT q.token_number, q.otp_verified, p.full_name, p.mobile
        FROM queue_tokens q INNER JOIN patients p ON p.id = q.patient_id WHERE q.id = ? AND q.hospital_id = ?');
    $stmt->execute([$tokenId, (int) $hospital['id']]);
    $token = $stmt->fetch();

    $done = 'Token ' . $token['token_number'] . ' (' . $token['full_name'] . ') ' . ($action === 'skip' ? 'skipped' : 'cancelled') . '. ';
    $number = normalize_mobile($token['mobile']);

    // An unverified number may belong to someone else, so it gets no SMS.
    if (!(int) $token['otp_verified'] || !$number) {
        return ['type' => 'warning', 'message' => $done . 'No SMS was sent because the mobile number is not OTP verified. Please tell the patient.'];
    }

    $text = $action === 'skip'
        ? '%s: your token number %d has been skipped. Please contact reception to return to the queue.'
        : '%s: your token number %d for today has been cancelled. Please contact the clinic if you need a new token.';
    if (!send_sms($number, sprintf($text, $hospital['name'], $token['token_number']), 'token_' . $action, (int) $hospital['id'])) {
        return ['type' => 'danger', 'message' => $done . 'The SMS could not be sent. Please tell the patient.'];
    }
    return sms_driver_for($number) === 'log'
        ? ['type' => 'warning', 'message' => $done . 'Test mode: no SMS was sent.']
        : ['type' => 'success', 'message' => $done . 'An SMS is on its way to the patient.'];
}

/**
 * Actions: next (finish the current patient and call the lowest waiting token),
 * call, done, skip, requeue, cancel. Returns an error message or null.
 */
function change_queue(int $hospitalId, int $doctorId, string $action, int $tokenId = 0): ?string
{
    $allowedFrom = [
        'call' => ['waiting', 'skipped'],
        'done' => ['consulting'],
        'skip' => ['waiting', 'consulting'],
        'requeue' => ['skipped'],
        'cancel' => ['waiting', 'skipped'],
    ];
    if ($action !== 'next' && !isset($allowedFrom[$action])) {
        return 'Unknown queue action.';
    }

    $pdo = db();
    $today = date('Y-m-d');
    $pdo->beginTransaction();
    try {
        lock_queue($hospitalId, $doctorId);

        if ($action === 'next') {
            $stmt = $pdo->prepare("SELECT id FROM queue_tokens
                WHERE hospital_id = ? AND doctor_id = ? AND token_date = ? AND status = 'waiting' ORDER BY token_number LIMIT 1 FOR UPDATE");
            $stmt->execute([$hospitalId, $doctorId, $today]);
            $tokenId = (int) $stmt->fetchColumn();
        } else {
            $stmt = $pdo->prepare('SELECT status FROM queue_tokens WHERE id = ? AND hospital_id = ? AND doctor_id = ? AND token_date = ? FOR UPDATE');
            $stmt->execute([$tokenId, $hospitalId, $doctorId, $today]);
            if (!in_array($stmt->fetchColumn(), $allowedFrom[$action], true)) {
                $pdo->rollBack();
                return 'That token has already changed. The list is now up to date.';
            }
        }

        if ($action === 'next' || $action === 'call') {
            $stmt = $pdo->prepare("UPDATE queue_tokens SET status = 'done', completed_at = NOW()
                WHERE hospital_id = ? AND doctor_id = ? AND token_date = ? AND status = 'consulting'");
            $stmt->execute([$hospitalId, $doctorId, $today]);
            if ($tokenId) {
                $stmt = $pdo->prepare("UPDATE queue_tokens SET status = 'consulting', called_at = NOW(), completed_at = NULL WHERE id = ?");
                $stmt->execute([$tokenId]);
            }
        } else {
            $target = ['done' => 'done', 'skip' => 'skipped', 'requeue' => 'waiting', 'cancel' => 'cancelled'][$action];
            $stmt = $pdo->prepare('UPDATE queue_tokens SET status = ?, completed_at = ? WHERE id = ?');
            $stmt->execute([$target, $action === 'done' ? date('Y-m-d H:i:s') : null, $tokenId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return null;
}

/** Today's tokens of every patient under a mobile number, for the portal. */
function portal_tokens(string $mobile): array
{
    $ids = array_map('intval', array_column(patients_by_mobile($mobile), 'id'));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT q.id, q.hospital_id, q.doctor_id, p.full_name, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name
        FROM queue_tokens q INNER JOIN patients p ON p.id = q.patient_id INNER JOIN users u ON u.id = q.doctor_id
        WHERE q.patient_id IN ($marks) AND q.token_date = ? ORDER BY q.id");
    $stmt->execute(array_merge($ids, [date('Y-m-d')]));

    $queues = [];
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $key = $row['hospital_id'] . ':' . $row['doctor_id'];
        if (!isset($queues[$key])) {
            $hospital = find_hospital((int) $row['hospital_id']);
            $queues[$key] = ['hospital' => $hospital, 'tokens' => todays_queue($hospital, (int) $row['doctor_id'])];
        }
        foreach ($queues[$key]['tokens'] as $token) {
            if ((int) $token['id'] !== (int) $row['id']) {
                continue;
            }
            $result[] = [
                'id' => (int) $token['id'],
                'patient' => $row['full_name'],
                'clinic' => $queues[$key]['hospital']['name'],
                'doctor' => doctor_label($row['doctor_name']),
                'number' => (int) $token['token_number'],
                'current' => current_token_number($queues[$key]['tokens']),
                'status' => $token['status'],
                'ahead' => $token['patients_ahead'],
                'estimate' => $token['live_estimate'] ? date('h:i A', $token['live_estimate']) : null,
            ];
        }
    }
    return $result;
}
