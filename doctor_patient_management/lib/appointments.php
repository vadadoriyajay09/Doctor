<?php
/**
 * Appointments booked by patients in the portal.
 *
 * Rules:
 * - Only people already registered under the signed-in mobile number can be booked,
 *   and only at the clinic that holds their record (the clinic they visited).
 * - The doctor of the last visit is chosen by default; any active doctor of that clinic can be picked.
 * - A date from tomorrow up to APPOINTMENT_DAYS_AHEAD days ahead. One upcoming appointment per patient.
 * - The patient can change or cancel it until 11:59 PM on the day before the appointment.
 */

const APPOINTMENT_DAYS_AHEAD = 60;

/** The last moment the patient may change an appointment on $date: 23:59:59 the day before. */
function appointment_deadline(string $date): int
{
    return (int) strtotime($date . ' 00:00:00') - 1;
}

function appointment_editable(array $appointment): bool
{
    return $appointment['status'] === 'booked' && time() <= appointment_deadline($appointment['appointment_date']);
}

function appointment_date_range(): array
{
    return [date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+' . APPOINTMENT_DAYS_AHEAD . ' days'))];
}

/** The doctor who saw the patient last (token, prescription or bill), if still a doctor of the clinic. */
function last_doctor_id(int $patientId, int $hospitalId): ?int
{
    $stmt = db()->prepare("SELECT doctor_id FROM (
            SELECT doctor_id, token_date AS day, id FROM queue_tokens WHERE patient_id = ? AND hospital_id = ? AND status <> 'cancelled'
            UNION ALL SELECT doctor_id, rx_date, id FROM prescriptions WHERE patient_id = ? AND hospital_id = ?
            UNION ALL SELECT doctor_id, bill_date, id FROM bills WHERE patient_id = ? AND hospital_id = ? AND doctor_id IS NOT NULL AND is_cancelled = 0
        ) seen ORDER BY day DESC, id DESC");
    $stmt->execute([$patientId, $hospitalId, $patientId, $hospitalId, $patientId, $hospitalId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $doctorId) {
        if (find_doctor($hospitalId, (int) $doctorId)) {
            return (int) $doctorId;
        }
    }
    return null;
}

/** Appointments of every patient registered under the mobile number, newest date first. */
function portal_appointments(string $mobile): array
{
    $ids = array_map('intval', array_column(patients_by_mobile($mobile), 'id'));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT a.*, p.full_name, h.name AS hospital_name, COALESCE(NULLIF(u.full_name, ''), u.username) AS doctor_name, q.token_number
        FROM appointments a
        INNER JOIN patients p ON p.id = a.patient_id
        INNER JOIN hospitals h ON h.id = a.hospital_id
        INNER JOIN users u ON u.id = a.doctor_id
        LEFT JOIN queue_tokens q ON q.id = a.token_id
        WHERE a.patient_id IN ($marks) ORDER BY a.appointment_date DESC, a.id DESC");
    $stmt->execute($ids);
    return $stmt->fetchAll();
}

/** One appointment of the signed-in patient, or null when it belongs to somebody else. */
function find_portal_appointment(string $mobile, int $id): ?array
{
    foreach (portal_appointments($mobile) as $appointment) {
        if ((int) $appointment['id'] === $id) {
            return $appointment;
        }
    }
    return null;
}

/**
 * Books a new appointment ($appointmentId 0) or changes one. Returns an error message, or null when saved.
 * $patient comes from patients_by_mobile(), so it is already known to belong to the signed-in number.
 */
function save_appointment(array $patient, int $doctorId, string $date, string $note, string $mobile, int $appointmentId = 0): ?string
{
    $hospitalId = (int) $patient['hospital_id'];
    $hospital = find_hospital($hospitalId);
    [$first, $last] = appointment_date_range();

    if (!$hospital || !(int) $hospital['online_booking']) {
        return 'This clinic does not take online appointments at the moment. Please call the clinic.';
    }
    if (!find_doctor($hospitalId, $doctorId)) {
        return 'Choose a doctor.';
    }
    if (!valid_date($date) || $date < $first || $date > $last) {
        return 'Choose a date from ' . display_date($first) . ' to ' . display_date($last) . '.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Locking the patient row stops two quick clicks from booking twice.
        $stmt = $pdo->prepare('SELECT id FROM patients WHERE id = ? FOR UPDATE');
        $stmt->execute([(int) $patient['id']]);

        if ($appointmentId) {
            $stmt = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND patient_id = ? FOR UPDATE");
            $stmt->execute([$appointmentId, (int) $patient['id']]);
            $current = $stmt->fetch();
            if (!$current || !appointment_editable($current)) {
                $pdo->rollBack();
                return 'This appointment can no longer be changed. Changes are allowed until 11:59 PM on the day before it.';
            }
        }

        $stmt = $pdo->prepare("SELECT appointment_date FROM appointments
            WHERE patient_id = ? AND status = 'booked' AND appointment_date >= CURDATE() AND id <> ? LIMIT 1");
        $stmt->execute([(int) $patient['id'], $appointmentId]);
        $other = $stmt->fetchColumn();
        if ($other) {
            $pdo->rollBack();
            return $patient['full_name'] . ' already has an appointment on ' . display_date($other) . '. Change that one instead.';
        }

        if ($appointmentId) {
            $stmt = $pdo->prepare('UPDATE appointments SET doctor_id = ?, appointment_date = ?, note = ? WHERE id = ?');
            $stmt->execute([$doctorId, $date, $note === '' ? null : $note, $appointmentId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO appointments (hospital_id, patient_id, doctor_id, appointment_date, note, booked_mobile) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$hospitalId, (int) $patient['id'], $doctorId, $date, $note === '' ? null : $note, $mobile]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return null;
}

/** Text that says until when the patient can change an appointment. */
function appointment_deadline_text(string $date): string
{
    return date('d M Y, h:i A', appointment_deadline($date) - 59);
}
