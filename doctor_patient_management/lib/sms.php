<?php
declare(strict_types=1);

/**
 * SMS sending. To add a provider: write a class with the SmsGateway methods and
 * add it to sms_gateway(). Nothing else in the application has to change.
 */
interface SmsGateway
{
    /** @return array{ok:bool, id:?string, status:string, error:?string} */
    public function send(string $mobile, string $text, bool $urgent, int $ttlSeconds): array;

    /** Latest ['status' => ..., 'error' => ...] of a message, or null when it cannot be read. */
    public function status(string $providerId): ?array;
}

/** Test mode: writes messages to a file that a web browser cannot read. */
class LogSmsGateway implements SmsGateway
{
    public function send(string $mobile, string $text, bool $urgent, int $ttlSeconds): array
    {
        $file = (string) config('sms_log_file', dirname(__DIR__) . '/storage/logs/sms.log.php');
        if (!is_file($file)) {
            file_put_contents($file, "<?php exit; ?>\n");
        }
        $line = date('Y-m-d H:i:s') . ' | ' . $mobile . ' | ' . str_replace(["\r", "\n"], ' ', $text) . "\n";
        $ok = file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false;

        return [
            'ok' => $ok,
            'id' => 'log-' . bin2hex(random_bytes(6)),
            'status' => $ok ? 'sent' : 'failed',
            'error' => $ok ? null : 'Cannot write the SMS log file.',
        ];
    }

    public function status(string $providerId): ?array
    {
        return null;
    }
}

/** SMS Gateway for Android: https://docs.sms-gate.app */
class AndroidSmsGateway implements SmsGateway
{
    public function send(string $mobile, string $text, bool $urgent, int $ttlSeconds): array
    {
        if (!config('smsgate_username') || !config('smsgate_password')) {
            return ['ok' => false, 'id' => null, 'status' => 'failed', 'error' => 'The gateway username or password is missing in config.php.'];
        }

        $payload = [
            'textMessage' => ['text' => $text],
            'phoneNumbers' => [$mobile],
            'ttl' => $ttlSeconds,
            'priority' => $urgent ? 100 : 0,
            'withDeliveryReport' => true,
        ];
        if (config('smsgate_sim')) {
            $payload['simNumber'] = (int) config('smsgate_sim');
        }

        [$code, $body, $error] = $this->request('POST', '/messages', $payload);
        if ($code >= 200 && $code < 300 && !empty($body['id'])) {
            // Accepted by the gateway, not delivered. The status is updated later.
            return ['ok' => true, 'id' => (string) $body['id'], 'status' => 'pending', 'error' => null];
        }
        if ($code === 401) {
            $error = 'HTTP 401: the gateway refused the username or password.';
        }
        // No automatic retry: after a timeout the phone may still send the first message.
        return [
            'ok' => false,
            'id' => null,
            'status' => 'failed',
            'error' => $error ?: trim('HTTP ' . $code . ' ' . ($body['message'] ?? '')),
        ];
    }

    public function status(string $providerId): ?array
    {
        [$code, $body] = $this->request('GET', '/messages/' . rawurlencode($providerId));
        if ($code !== 200 || empty($body['state'])) {
            return null;
        }
        return [
            'status' => self::mapState((string) $body['state']),
            'error' => $body['recipients'][0]['error'] ?? $body['reason'] ?? null,
        ];
    }

    public static function mapState(string $state): string
    {
        $map = ['sent' => 'sent', 'delivered' => 'delivered', 'failed' => 'failed', 'cancelled' => 'failed'];
        return $map[strtolower($state)] ?? 'pending';
    }

    /** @return array{0:int, 1:array, 2:?string} HTTP code, decoded body, transport error */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $curl = curl_init(rtrim((string) config('smsgate_url', ''), '/') . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => config('smsgate_username', '') . ':' . config('smsgate_password', ''),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
        if ($payload !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $raw = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = $raw === false ? curl_error($curl) : null;
        curl_close($curl);

        $body = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($body) ? $body : [], $error];
    }
}

function sms_gateway(string $driver): SmsGateway
{
    return $driver === 'smsgate' ? new AndroidSmsGateway() : new LogSmsGateway();
}

/** Numbers allowed to get real SMS while testing. An empty list means everyone. */
function sms_test_numbers(): array
{
    return array_map('normalize_mobile', (array) config('sms_only_to', []));
}

/** The driver for one number: numbers outside the test list get test mode. */
function sms_driver_for(string $mobile): string
{
    $driver = (string) config('sms_driver', 'log');
    $only = sms_test_numbers();
    return $only && !in_array($mobile, $only, true) ? 'log' : $driver;
}

/** Warning for staff pages while patients get no real SMS, or null when SMS is live. */
function sms_mode_notice(): ?string
{
    if (config('sms_driver', 'log') === 'log') {
        return 'SMS is in test mode, so nobody receives messages. Set sms_driver in config.php to go live.';
    }
    if (sms_test_numbers()) {
        return 'SMS is limited to the test numbers in config.php, so patients receive no messages. Empty sms_only_to to go live.';
    }
    return null;
}

/**
 * Sends one SMS and records it in sms_logs. Use this from any page:
 *
 *   send_sms('98765 43210', 'Your report is ready.', 'report', current_hospital_id());
 *
 * $purpose is a short label for the log; 'otp' also gives the message priority.
 * $logText is what is stored; pass a masked copy when the text holds a secret.
 * True means the gateway accepted the message, NOT that it was delivered.
 */
function send_sms(string $mobile, string $text, string $purpose, ?int $hospitalId = null, ?string $logText = null, int $ttlSeconds = 3600): bool
{
    $number = normalize_mobile($mobile);
    $driver = sms_driver_for((string) $number);

    if ($number === null || trim($text) === '') {
        $result = ['ok' => false, 'id' => null, 'status' => 'failed', 'error' => $number === null ? 'Invalid mobile number.' : 'The message is empty.'];
    } else {
        $result = sms_gateway($driver)->send($number, $text, $purpose === 'otp', $ttlSeconds);
    }

    $stmt = db()->prepare('INSERT INTO sms_logs (hospital_id, mobile, purpose, message, provider, provider_message_id, status, error)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $hospitalId, $number ?? clip($mobile, 20), $purpose, clip($logText ?? $text, 1000), $driver,
        $result['id'], $result['status'], $result['error'] === null ? null : clip($result['error'], 255),
    ]);

    return $result['ok'];
}

/** Moves a log row forward. A late "sent" never overwrites "delivered" or "failed". */
function update_sms_status(string $providerId, string $status, ?string $error = null): void
{
    $stmt = db()->prepare("UPDATE sms_logs SET error = COALESCE(?, error), status = ?
        WHERE provider_message_id = ? AND (status = 'pending' OR (status = 'sent' AND ? IN ('delivered', 'failed')))");
    $stmt->execute([$error === null ? null : clip($error, 255), $status, $providerId, $status]);
}

/** Asks the gateway about recent messages that have no final status. Returns how many it could read. */
function refresh_sms_statuses(int $hospitalId): int
{
    $stmt = db()->prepare("SELECT provider_message_id FROM sms_logs
        WHERE hospital_id = ? AND provider = 'smsgate' AND status IN ('pending', 'sent') AND provider_message_id IS NOT NULL
        AND created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY) ORDER BY id DESC LIMIT 20");
    $stmt->execute([$hospitalId]);

    $read = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $providerId) {
        $latest = sms_gateway('smsgate')->status((string) $providerId);
        if ($latest) {
            update_sms_status((string) $providerId, $latest['status'], $latest['error']);
            $read++;
        }
    }
    return $read;
}
