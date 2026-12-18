<?php
/**
 * End-to-end tests: real pages over HTTP, a real MySQL/MariaDB database, a fake SMS gateway.
 *
 *   php tests/run.php [db_port] [db_user] [db_password]
 *
 * It creates and DROPS the database "clinic_e2e_test" on 127.0.0.1. It never reads config.php,
 * so it cannot reach the live database.
 */
if (PHP_SAPI !== 'cli') { exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

const APP = 'http://127.0.0.1:8971';
const GATEWAY_PORT = 8972;
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/clinic_e2e_' . getmypid();
mkdir($tmp . '/uploads', 0777, true);
mkdir($tmp . '/sessions');
$dbPort = (int) ($argv[1] ?? 3306);
$dbUser = $argv[2] ?? 'root';
$dbPass = $argv[3] ?? '';

$passed = 0;
$failed = [];
function check(string $name, $ok, $detail = ''): void
{
    global $passed, $failed;
    if ($ok) { $passed++; return; }
    $failed[] = $name;
    echo "  FAIL  $name" . ($detail !== '' ? '  -> ' . substr(preg_replace('/\s+/', ' ', strip_tags((string) $detail)), 0, 400) : '') . "\n";
}
function section(string $name): void { echo "\n$name\n"; }

/* ---------- database ---------- */
$pdo = new PDO("mysql:host=127.0.0.1;port=$dbPort;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS clinic_e2e_test');
$pdo->exec('CREATE DATABASE clinic_e2e_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE clinic_e2e_test');
$pdo->exec("SET time_zone = '+05:30'");

function run_sql(string $file): void
{
    global $pdo;
    $sql = preg_replace('/^--.*$/m', '', file_get_contents($file));
    $sql = preg_replace('/CREATE DATABASE.*?;|USE \w+;/s', '', $sql);
    foreach (preg_split('/;\s*(?:\r?\n|(?=EXECUTE|DEALLOCATE))/', $sql . "\n") as $statement) {
        if (trim($statement) !== '') {
            $result = $pdo->query($statement);
            if ($result) { $result->closeCursor(); }
        }
    }
}
function value(string $sql, array $params = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchColumn(); }
function row(string $sql, array $params = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($params); return $s->fetch(); }

section('Migration');
run_sql("$root/database/schema.sql");
$pdo->exec('ALTER TABLE patients ADD COLUMN in_queue TIMESTAMP NULL'); // exists on the live database
$migrations = glob("$root/database/migrations/*.sql");
$pdo->exec("INSERT INTO hospitals (name, code, contact_mobile, address) VALUES ('City <Care>', 'CITY', '079 1234', 'Main Road'), ('Other Clinic', 'OTHER', NULL, NULL)");
$pdo->exec("INSERT INTO patients (hospital_id, full_name, mobile, dob, gender, visit_date) VALUES (1, 'Before Migration', '+91 98765 43210', '1990-01-01', 'Male', '2026-01-01')");
foreach ([1, 2] as $round) {
    array_map('run_sql', $migrations);
}
check('runs twice and keeps existing rows', value('SELECT full_name FROM patients WHERE id = 1') === 'Before Migration');
check('creates every table', (int) value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()") === 18, value("SELECT GROUP_CONCAT(TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"));

$hash = password_hash('Password1', PASSWORD_DEFAULT);
$add = $pdo->prepare('INSERT INTO users (hospital_id, full_name, username, password, role, mobile) VALUES (?, ?, ?, ?, ?, ?)');
$add->execute([1, 'Asha Rao', 'doc', $hash, 'doctor', '9811111111']);
$add->execute([1, 'Ravi Desk', 'desk', $hash, 'staff', '']);
$add->execute([2, 'Other Doc', 'doc', $hash, 'doctor', '']);
$add->execute([1, 'Clinic Admin', 'boss', $hash, 'admin', '']);
$pdo->exec("UPDATE hospitals SET opd_start_time = '00:00:00', opd_end_time = '23:59:59'");
$pdo->exec("UPDATE super_admins SET password_hash = " . $pdo->quote($hash));

/* ---------- servers ---------- */
$config = [
    'db_host' => '127.0.0.1', 'db_port' => $dbPort, 'db_name' => 'clinic_e2e_test', 'db_user' => $dbUser, 'db_pass' => $dbPass,
    'app_key' => str_repeat('k', 40), 'app_url' => APP, 'timezone' => 'Asia/Kolkata',
    'sms_driver' => 'smsgate', 'smsgate_url' => 'http://127.0.0.1:' . GATEWAY_PORT . '/3rdparty/v1', 'smsgate_username' => 'user', 'smsgate_password' => 'secret',
    'smsgate_webhook_key' => 'hook-key', 'upload_dir' => "$tmp/uploads",
];
file_put_contents("$tmp/config.php", '<?php return ' . var_export($config, true) . ';');
putenv("APP_CONFIG=$tmp/config.php");
putenv("MOCK_SMS_FILE=$tmp/sms.json");
$log = "$tmp/php_errors.log";
$ini = ['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "error_log=$log", '-d', 'error_reporting=32767', '-d', "session.save_path=$tmp/sessions", '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=14M'];
$null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
$servers = [
    proc_open(array_merge([PHP_BINARY], $ini, ['-S', '127.0.0.1:8971', '-t', $root]), [1 => $null, 2 => $null], $pipes1),
    proc_open(array_merge([PHP_BINARY], $ini, ['-S', '127.0.0.1:' . GATEWAY_PORT, "$root/tests/mock_sms_gateway.php"]), [1 => $null, 2 => $null], $pipes2),
];
register_shutdown_function(function () use (&$servers) { foreach ($servers as $server) { proc_terminate($server); } });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8971); $i++) { usleep(100000); }
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', GATEWAY_PORT); $i++) { usleep(100000); }

/** A browser with its own cookies. Adds the form token by itself, like a real form. */
class Browser
{
    public int $code = 0;
    public string $body = '';
    public string $url = '';
    public string $type = '';
    private string $jar;
    private string $token = '';

    public function __construct() { global $tmp; $this->jar = tempnam($tmp, 'jar'); }
    public function get(string $path): self { return $this->request($path, null); }
    public function post(string $path, array $data, bool $withToken = true): self
    {
        if ($withToken) {
            if ($this->token === '') { $this->get($path); }
            $data += ['csrf_token' => $this->token];
        }
        return $this->request($path, $data);
    }
    private function request(string $path, ?array $data): self
    {
        $curl = curl_init(strpos($path, 'http') === 0 ? $path : APP . '/' . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 30]);
        if ($data !== null) {
            $hasFile = (bool) array_filter($data, 'is_object');
            curl_setopt($curl, CURLOPT_POSTFIELDS, $hasFile ? $data : http_build_query($data));
        }
        $this->body = (string) curl_exec($curl);
        $this->code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $this->url = substr(curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), strlen(APP) + 1);
        $this->type = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        curl_close($curl);
        if ($this->code >= 500) { check("no server error on $path", false, $this->code . ' ' . $this->body); }
        if (preg_match('/name="csrf_token" value="(\w+)"/', $this->body, $match)) { $this->token = $match[1]; }
        return $this;
    }
    public function has(string $text): bool { return strpos(html_entity_decode($this->body, ENT_QUOTES), $text) !== false; }
    public function login(string $user, string $code = 'CITY', string $password = 'Password1'): self
    {
        return $this->post('login.php', ['hospital_code' => $code, 'username' => $user, 'password' => $password]);
    }
}

function sms(): array { global $tmp; clearstatcache(); return is_file("$tmp/sms.json") ? array_values(json_decode(file_get_contents("$tmp/sms.json"), true)) : []; }
function last_sms(): array { $all = sms(); return end($all) ?: []; }
function last_otp(): string { foreach (array_reverse(sms()) as $m) { if (preg_match('/^(\d{6}) is your OTP/', $m['textMessage']['text'], $x)) { return $x[1]; } } return 'none'; }
/** Moves earlier OTP requests into the past, so limits do not block the next test. */
function forget_otp_limits(): void { global $pdo; $pdo->exec('UPDATE otp_requests SET created_at = DATE_SUB(created_at, INTERVAL 2 HOUR)'); }

/* ---------- tests ---------- */
section('Login, roles and form security');
$doctor = (new Browser())->login('doc');
check('doctor signs in', $doctor->url === 'index.php' && $doctor->code === 200, $doctor->body);
$desk = (new Browser())->login('desk');
check('receptionist signs in', $desk->url === 'index.php', $desk->body);
$boss = (new Browser())->login('boss');
$other = (new Browser())->login('doc', 'OTHER');
check('wrong password is refused', (new Browser())->login('doc', 'CITY', 'nope')->has('Invalid username or password'));
$visitor = new Browser();
foreach (['index.php', 'queue.php', 'add_to_queue.php?id=1', 'bills.php', 'bill_view.php?id=1', 'prescription_view.php?id=1', 'document.php?id=1', 'clinic_settings.php', 'sms_logs.php', 'patient_profile.php?id=1'] as $page) {
    check("visitor cannot open $page", $visitor->get($page)->url === 'login.php', $visitor->url);
}
check('visitor cannot open the patient portal', $visitor->get('patient_portal.php')->url === 'patient_login.php');
check('patient status needs login', $visitor->get('patient_status.php')->code === 401);
check('a form without a token is refused', $doctor->post('delete_patient.php', ['id' => 1], false)->code === 419 && (int) value('SELECT is_deleted FROM patients WHERE id = 1') === 0);
foreach (['delete_patient.php', 'add_revisit.php?patient_id=1', 'prescription_form.php?patient_id=1', 'rx_templates.php', 'clinic_settings.php', 'sms_logs.php', 'manage_staff.php'] as $page) {
    check("receptionist cannot open $page", $desk->get($page)->url === 'index.php', $desk->url);
}
$desk->post('delete_patient.php', ['id' => 1]);
check('receptionist cannot delete a patient', (int) value('SELECT is_deleted FROM patients WHERE id = 1') === 0);
check('receptionist sees no delete button', !$desk->get('view_patients.php')->has('title="Delete Patient"') && $doctor->get('view_patients.php')->has('title="Delete Patient"'));
foreach (['clinic_settings.php', 'manage_staff.php'] as $page) {
    check("doctor cannot open $page", $doctor->get($page)->url === 'index.php', $doctor->url);
    check("hospital admin opens $page", $boss->get($page)->url === $page, $boss->url);
}
foreach (['prescription_form.php?patient_id=1', 'add_revisit.php?patient_id=1', 'rx_templates.php'] as $page) {
    check("admin who is not a doctor cannot open $page", $boss->get($page)->url === 'index.php', $boss->url);
}
check('create_user.php needs a super admin', !$visitor->get('superadmin/create_user.php')->has('Create Doctor User'));
$super = new Browser();
$super->post('superadmin/index.php', ['username' => 'admin123', 'password' => 'Password1']);
check('super admin signs in and sees hospitals', $super->code === 200 && $super->url === 'superadmin/admin_dashboard.php' && $super->has('Total Hospitals'), $super->body);
foreach (['admin_hospitals.php', 'admin_doctors.php', 'admin_users.php', 'create_user.php'] as $page) {
    check("super admin opens $page", $super->get("superadmin/$page")->code === 200 && $super->url === "superadmin/$page", $super->url);
}
$super->post('superadmin/admin_hospitals.php', ['action' => 'create_hospital', 'hospital_name' => 'New Clinic', 'hospital_code' => 'new', 'subscription_plan' => 'starter', 'subscription_status' => 'active', 'subscription_expires_at' => '']);
check('super admin creates a hospital', value("SELECT name FROM hospitals WHERE code = 'NEW'") === 'New Clinic');

section('Patients');
$form = ['first_name' => 'Meera', 'middle_name' => '', 'last_name' => 'Shah', 'mobile' => '98250 11111', 'email' => '', 'dob' => '', 'age' => '42', 'gender' => 'Female', 'blood_group' => '', 'weight' => '', 'height' => ''];
$desk->post('add_patient.php', $form);
$meera = (int) value("SELECT id FROM patients WHERE full_name = 'Meera Shah'");
check('reception adds a patient and goes to the OTP step', $meera > 0 && $desk->url === "add_to_queue.php?id=$meera", $desk->url . $desk->body);
check('age typed by hand is kept without a birth date', (int) value('SELECT age FROM patients WHERE id = ?', [$meera]) === 42);
check('edit form shows that age', $desk->get("edit_patient.php?id=$meera")->has('id="age" value="42"'));
$desk->post("edit_patient.php?id=$meera", ['last_name' => 'Shah-Patel'] + $form);
check('reception edits and the age survives', value('SELECT full_name FROM patients WHERE id = ?', [$meera]) === 'Meera Shah-Patel' && (int) value('SELECT age FROM patients WHERE id = ?', [$meera]) === 42, $desk->body);
$desk->post('add_patient.php', ['first_name' => '', 'last_name' => 'Keepme'] + $form);
check('errors keep what was typed', $desk->has('First name is required') && $desk->has('Keepme'));
$clinical = ['first_name' => 'Full', 'last_name' => 'Record', 'dob' => '1980-05-05', 'treatment' => 'Rest', 'allergies' => 'Penicillin', 'diagnosis' => 'Fever', 'visit_date' => date('Y-m-d'), 'revisit_date' => date('Y-m-d', strtotime('+7 days')), 'notes' => '', 'existing_conditions' => '', 'current_medications' => '', 'medical_history' => '', 'investigation' => '', 'o2_saturation' => '98', 'blood_sugar' => '110', 'blood_pressure' => '120/80', 'mobile' => '+91-98250-22222'] + $form;
$doctor->post('add_patient.php', $clinical);
$full = (int) value("SELECT id FROM patients WHERE full_name = 'Full Record'");
check('doctor adds a full record', $full > 0 && $doctor->url === "patient_profile.php?id=$full", $doctor->body);
$doctor->post("edit_patient.php?id=$full", ['blood_sugar' => '115'] + $clinical);
check('doctor edits a full record', value('SELECT blood_sugar FROM patients WHERE id = ?', [$full]) === '115', $doctor->body);
$doctor->post("add_revisit.php?patient_id=$full", ['patient_id' => $full, 'revisit_visit_date' => date('Y-m-d'), 'next_revisit_date' => date('Y-m-d', strtotime('+10 days')), 'revisit_diagnosis' => 'Follow-up cough', 'revisit_treatment' => 'Steam']);
$revisit = (int) value('SELECT id FROM patient_revisits WHERE patient_id = ?', [$full]);
check('doctor adds a revisit', $revisit > 0, $doctor->body);
$doctor->post("edit_revisit.php?id=$revisit&patient_id=$full", ['revisit_visit_date' => date('Y-m-d'), 'next_revisit_date' => '', 'revisit_diagnosis' => 'Follow-up cold', 'revisit_treatment' => 'Steam']);
check('doctor edits a revisit', value('SELECT diagnosis FROM patient_revisits WHERE id = ?', [$revisit]) === 'Follow-up cold');
check('search finds a patient', $desk->get('view_patients.php?search=meera')->has('Meera Shah-Patel'));
check('old queue link redirects', $desk->get('view_patients.php?queue=1')->url === 'queue.php');
check('profile shows a WhatsApp revisit reminder', $doctor->get("patient_profile.php?id=$full")->has('https://wa.me/919825022222?text=Hello%20Full%20Record'));

section('Walk-in queue with OTP');
$desk->get("add_to_queue.php?id=$meera");
check('opening the page gives no token', (int) value('SELECT COUNT(*) FROM queue_tokens') === 0);
$desk->post("add_to_queue.php?id=$meera", ['action' => 'send_otp', 'doctor_id' => 1]);
$sent = last_sms();
check('OTP goes to the patient in +91 format', ($sent['phoneNumbers'][0] ?? '') === '+919825011111' && $sent['priority'] === 100 && $sent['ttl'] === 300, json_encode($sent));
$otp = last_otp();
check('OTP is stored hashed and masked in the log', !value("SELECT COUNT(*) FROM otp_requests WHERE code_hash LIKE ?", ["%$otp%"]) && !value('SELECT COUNT(*) FROM sms_logs WHERE message LIKE ?', ["%$otp%"]) && value("SELECT COUNT(*) FROM sms_logs WHERE message LIKE '******%'") > 0);
$desk->post("add_to_queue.php?id=$meera", ['action' => 'send_otp', 'doctor_id' => 1]);
check('resend before 60 seconds is refused', $desk->has('seconds before asking') && count(sms()) === 1, $desk->body);
sleep(2);
check('the resend countdown continues when the page is reopened', preg_match('/var left = (\d+)/', $desk->get("add_to_queue.php?id=$meera")->body, $m) && $m[1] > 0 && $m[1] < 59, $m[1] ?? '');
$wrong = $otp === '111111' ? '222222' : '111111';
$desk->post("add_to_queue.php?id=$meera", ['action' => 'verify', 'otp' => $wrong, 'doctor_id' => 1]);
check('wrong OTP gives no token', $desk->has('not correct') && (int) value('SELECT COUNT(*) FROM queue_tokens') === 0, $desk->body);
$desk->post("add_to_queue.php?id=$meera", ['action' => 'verify', 'otp' => $otp, 'doctor_id' => 1]);
$token = row('SELECT * FROM queue_tokens WHERE patient_id = ?', [$meera]);
check('correct OTP gives token 1', $token && (int) $token['token_number'] === 1 && (int) $token['otp_verified'] === 1 && $token['source'] === 'walkin' && $desk->url === 'queue.php?doctor_id=1', $desk->body);
check('patient gets the token by SMS', strpos(last_sms()['textMessage']['text'], 'your token number is 1. Estimated time ') !== false, json_encode(last_sms()));

$desk->post("add_to_queue.php?id=$full", ['action' => 'verify', 'otp' => $otp, 'doctor_id' => 1]);
check('an OTP cannot be used for another patient', $desk->has('Send an OTP first'));
$desk->post("add_to_queue.php?id=$full", ['action' => 'skip', 'skip_reason' => '', 'doctor_id' => 1]);
check('skipping needs a reason', $desk->has('Enter the reason'));
$before = count(sms());
$desk->post("add_to_queue.php?id=$full", ['action' => 'skip', 'skip_reason' => 'SMS not received', 'doctor_id' => 1]);
$token = row('SELECT * FROM queue_tokens WHERE patient_id = ?', [$full]);
check('reception can skip with a reason', $token && (int) $token['token_number'] === 2 && !(int) $token['otp_verified'] && $token['otp_skip_reason'] === 'SMS not received' && count(sms()) === $before, $desk->body);
check('queue marks it as not verified', $desk->has('Not OTP verified'));
check('queue page counts waiting patients', $desk->has('2 waiting, 0 done, 0 skipped') && $desk->has('Call next patient'), $desk->body);
$wait = strtotime($token['estimated_at']) - time();
check('second patient is estimated 10 minutes later', abs($wait - 600) < 20, $wait);
$desk->post("add_to_queue.php?id=$full", ['action' => 'skip', 'skip_reason' => 'again', 'doctor_id' => 1]);
check('a patient cannot hold two tokens', $desk->has('already has token 2') && (int) value('SELECT COUNT(*) FROM queue_tokens') === 2);
$pdo->exec("INSERT INTO patients (hospital_id, full_name, mobile, gender, visit_date) VALUES (1, 'Bad Number', '12345678', 'Male', CURDATE()), (1, 'Gateway Down', '9000000500', 'Male', CURDATE())");
$bad = (int) value("SELECT id FROM patients WHERE full_name = 'Bad Number'");
check('an invalid number is reported', $desk->post("add_to_queue.php?id=$bad", ['action' => 'send_otp'])->has('not valid'));
check('a gateway failure is reported', $desk->post('add_to_queue.php?id=' . ($bad + 1), ['action' => 'send_otp'])->has('could not be sent') && value("SELECT error FROM sms_logs WHERE status = 'failed'") === 'HTTP 503 queue limits exceeded');

section('OTP limits');
forget_otp_limits();
$guess = new Browser();
$guess->post('book.php?h=CITY', ['action' => 'send_otp', 'mobile' => '9825099999']);
$otp = last_otp();
$wrong = $otp === '111111' ? '222222' : '111111';
for ($i = 0; $i < 5; $i++) { $guess->post('book.php?h=CITY', ['action' => 'verify', 'otp' => $wrong]); }
$guess->post('book.php?h=CITY', ['action' => 'verify', 'otp' => $otp]);
check('after 5 wrong tries even the right OTP fails', $guess->has('Too many wrong attempts'), $guess->body);
$pdo->exec('UPDATE otp_requests SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
$guess->post('book.php?h=CITY', ['action' => 'send_otp']);
$otp = last_otp();
$pdo->exec("UPDATE otp_requests SET expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE used_at IS NULL");
check('an expired OTP fails', $guess->post('book.php?h=CITY', ['action' => 'verify', 'otp' => $otp])->has('expired'));
for ($i = 0; $i < 4; $i++) {
    $pdo->exec('UPDATE otp_requests SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
    $guess->post('book.php?h=CITY', ['action' => 'send_otp']);
}
check('the sixth OTP in an hour is refused', $guess->has('Too many OTP requests for this number'), $guess->body);
forget_otp_limits();

section('Online booking');
$patient = new Browser();
check('a wrong link is explained', $patient->get('book.php?h=NOPE')->has('not valid'));
check('a doctor of another clinic is refused', $patient->get('book.php?h=CITY&d=3')->has('not valid'));
$link = 'book.php?h=CITY&d=1';
check('booking opens without login', $patient->get($link)->has('Send OTP') && $patient->has('City <Care>') && strpos($patient->body, 'City <Care>') === false);
check('booking refuses a bad number', $patient->post($link, ['action' => 'send_otp', 'mobile' => '12345'])->has('valid 10-digit'));
$patient->post($link, ['action' => 'book', 'patient_id' => 0, 'full_name' => 'No Otp', 'age' => '20', 'gender' => 'Male']);
$patient->post($link, ['action' => 'skip', 'skip_reason' => 'please']);
check('a patient cannot book or skip without an OTP', !value("SELECT COUNT(*) FROM patients WHERE full_name = 'No Otp'") && (int) value('SELECT COUNT(*) FROM queue_tokens') === 2);
$patient->post($link, ['action' => 'send_otp', 'mobile' => '09825033333']);
$patient->post($link, ['action' => 'verify', 'otp' => last_otp()]);
check('after the OTP the patient form opens', $patient->has('Get my token'), $patient->body);
check('booking checks the form', $patient->post($link, ['action' => 'book', 'patient_id' => 0, 'full_name' => 'Kiran', 'age' => '200', 'gender' => 'Male'])->has('0 to 120'));
check('booking refuses somebody else\'s record', $patient->post($link, ['action' => 'book', 'patient_id' => $meera])->has('from the list'));
$patient->post($link, ['action' => 'book', 'patient_id' => 0, 'full_name' => 'કિરણ <b>Joshi</b>', 'age' => '30', 'gender' => 'Male']);
check('booking gives token 3 and opens the portal', $patient->url === 'patient_portal.php' && $patient->has('Your token number is 3'), $patient->url . $patient->body);
check('names are escaped', strpos($patient->body, '<b>Joshi</b>') === false && $patient->has('કિરણ'));
$kiran = (int) value("SELECT id FROM patients WHERE mobile = '+919825033333'");
check('status feed shows current, own and estimated', ($status = json_decode($patient->get('patient_status.php')->body, true)) && $status['tokens'][0]['number'] === 3 && $status['tokens'][0]['current'] === null && $status['tokens'][0]['ahead'] === 2 && $status['tokens'][0]['estimate'], $patient->body);
$pdo->exec('UPDATE hospitals SET online_booking = 0 WHERE id = 1');
check('booking can be switched off', (new Browser())->get($link)->has('booking is off'));
$pdo->exec("UPDATE hospitals SET online_booking = 1, opd_end_time = '00:00:01' WHERE id = 1");
check('booking closes after OPD hours', (new Browser())->get($link)->has('has closed'));
$pdo->exec("UPDATE hospitals SET opd_end_time = '23:59:59' WHERE id = 1");

section('Running the queue');
$move = function (string $action, int $number = 0) use ($doctor) {
    $id = $number ? (int) value('SELECT id FROM queue_tokens WHERE doctor_id = 1 AND token_number = ?', [$number]) : 0;
    return $doctor->post('queue.php', ['action' => $action, 'token_id' => $id, 'doctor_id' => 1]);
};
$state = function (): string { return (string) value("SELECT GROUP_CONCAT(status ORDER BY token_number) FROM queue_tokens WHERE doctor_id = 1"); };
$move('next');
check('next calls token 1', $state() === 'consulting,waiting,waiting', $state());
$status = json_decode($patient->get('patient_status.php')->body, true)['tokens'][0];
check('patient sees token 1 with the doctor', $status['current'] === 1 && $status['ahead'] === 2, json_encode($status));
$move('next');
check('next finishes 1 and calls 2', $state() === 'done,consulting,waiting', $state());
$status = json_decode($patient->get('patient_status.php')->body, true)['tokens'][0];
$minutes = (strtotime($status['estimate']) - time()) / 60;
check('estimated time moves forward', $status['ahead'] === 1 && $minutes > 8 && $minutes < 11, json_encode($status));
$move('skip', 2);
$move('next');
check('skip then next', $state() === 'done,skipped,consulting', $state());
check('patient is told it is their turn', json_decode($patient->get('patient_status.php')->body, true)['tokens'][0]['status'] === 'consulting');
$move('requeue', 2);
check('a skipped patient returns', $state() === 'done,waiting,consulting', $state());
check('a finished token cannot be cancelled', $move('cancel', 1)->has('already changed') && $state() === 'done,waiting,consulting');
$move('cancel', 2);
$move('done', 3);
check('cancel and done', $state() === 'done,cancelled,done', $state());
$move('next');
check('next on an empty queue does nothing', $state() === 'done,cancelled,done');
$other->post('queue.php', ['action' => 'next', 'doctor_id' => 1]);
check('another clinic cannot see this queue', !$other->get('queue.php?doctor_id=1')->has('Meera'));
$pdo->exec("UPDATE queue_tokens SET token_date = DATE_SUB(token_date, INTERVAL 1 DAY)");
$pdo->exec("DELETE FROM number_counters WHERE scope LIKE 'token:%'");
check('yesterday\'s tokens leave the queue', $doctor->get('queue.php')->has('No tokens yet today'));

section('Many patients at the same moment');
$jobs = [];
for ($i = 1; $i <= 15; $i++) {
    $pdo->prepare('INSERT INTO patients (hospital_id, full_name, mobile, gender, visit_date) VALUES (1, ?, ?, ?, CURDATE())')->execute(["Rush $i", '98000000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Male']);
    $ids[] = (int) $pdo->lastInsertId();
}
$ids[] = $ids[0]; // the same patient twice
foreach ($ids as $id) { $jobs[] = [proc_open(array_merge([PHP_BINARY], $ini, ["$root/tests/take_token.php", '1', '1', (string) $id]), [1 => ['pipe', 'w'], 2 => $null], $pipes), $pipes[1]]; }
$numbers = array_map(function ($job) { $out = stream_get_contents($job[1]); proc_close($job[0]); return (int) $out; }, $jobs);
check('the same patient gets the same token', $numbers[0] === $numbers[15], json_encode($numbers));
$unique = array_unique($numbers); sort($unique);
check('15 simultaneous patients get tokens 1 to 15', $unique === range(1, 15), json_encode($numbers));

section('Skip and cancel messages');
$tokenOf = function (int $patientId): int { return (int) value('SELECT id FROM queue_tokens WHERE patient_id = ? AND token_date = CURDATE()', [$patientId]); };
$act = function (string $action, int $tokenId) use ($desk): Browser { return $desk->post('queue.php', ['action' => $action, 'token_id' => $tokenId, 'doctor_id' => 1]); };
$rush = $tokenOf($ids[0]);
$before = count(sms());
$act('skip', $rush);
check('a skipped patient gets an SMS', count(sms()) === $before + 1 && last_sms()['phoneNumbers'] === ['+919800000001'] && strpos(last_sms()['textMessage']['text'], "City <Care>: your token number {$numbers[0]} has been skipped") === 0 && $desk->has('An SMS is on its way'), json_encode(last_sms()));
$act('skip', $rush);
check('a repeated click sends nothing', count(sms()) === $before + 1 && $desk->has('already changed'));
$act('requeue', $rush);
check('returning to the queue sends nothing', count(sms()) === $before + 1);
$act('cancel', $rush);
check('a cancelled patient gets an SMS', count(sms()) === $before + 2 && strpos(last_sms()['textMessage']['text'], 'has been cancelled') !== false && $desk->has('cancelled.'), json_encode(last_sms()));
$second = $tokenOf($ids[1]);
$other->post('queue.php', ['action' => 'cancel', 'token_id' => $second, 'doctor_id' => 1]);
check('another clinic cannot cancel or message', count(sms()) === $before + 2 && value('SELECT status FROM queue_tokens WHERE id = ?', [$second]) === 'waiting');
$pdo->exec("UPDATE queue_tokens SET otp_verified = 0 WHERE id = $second");
$act('cancel', $second);
check('an unverified number gets no SMS and staff are told', count(sms()) === $before + 2 && $desk->has('not OTP verified. Please tell the patient'), $desk->body);
$third = $tokenOf($ids[2]);
$pdo->exec("UPDATE patients SET mobile = '9000000500' WHERE id = {$ids[2]}");
$act('skip', $third);
check('a failed SMS still skips the token and is reported', value('SELECT status FROM queue_tokens WHERE id = ?', [$third]) === 'skipped' && $desk->has('could not be sent. Please tell the patient'), $desk->body);

section('Prescriptions');
$rx = [
    'rx_date' => date('Y-m-d'), 'next_visit_date' => date('Y-m-d', strtotime('+5 days')), 'diagnosis' => 'Viral <fever>', 'advice' => "Drink water\nRest", 'save_diagnosis' => '1',
    'items' => [
        ['medicine_name' => 'Paracetamol', 'dosage' => '500 mg', 'morning' => '1', 'afternoon' => '0.5', 'night' => '1', 'food_timing' => 'after', 'duration_days' => '3', 'instructions' => 'With water', 'save' => '1'],
        ['medicine_name' => 'દવા', 'dosage' => '', 'morning' => '', 'afternoon' => '', 'night' => '1', 'food_timing' => 'hack', 'duration_days' => '', 'instructions' => ''],
        ['medicine_name' => '', 'dosage' => '', 'morning' => '', 'afternoon' => '', 'night' => '', 'food_timing' => '', 'duration_days' => '', 'instructions' => ''],
    ],
];
check('allergy warning is shown', $doctor->get("prescription_form.php?patient_id=$full")->has('Penicillin'));
$doctor->post("prescription_form.php?patient_id=$full", $rx);
$rxId = (int) value('SELECT MAX(id) FROM prescriptions');
check('saved and opened for printing', $rxId && $doctor->url === "prescription_view.php?id=$rxId", $doctor->body);
check('letterhead, doctor and medicines are printed', $doctor->has('City <Care>') && $doctor->has('Dr. Asha Rao') && $doctor->has('1 - 0.5 - 1') && $doctor->has('After food') && $doctor->has('3 days') && $doctor->has('દવા') && $doctor->has('Print / Save as PDF'), $doctor->body);
check('blank rows are ignored', (int) value('SELECT COUNT(*) FROM prescription_items WHERE prescription_id = ?', [$rxId]) === 2);
check('text is escaped', strpos($doctor->body, 'Viral <fever>') === false);
check('next visit updates the patient', value('SELECT revisit_date FROM patients WHERE id = ?', [$full]) === date('Y-m-d', strtotime('+5 days')));
check('medicine and diagnosis become 1-click items', $doctor->get("prescription_form.php?patient_id=$meera")->has('data-medicine="0">Paracetamol 500 mg') && $doctor->has('data-diagnosis="0">Viral <fever>'), $doctor->body);
$rx['items'] = [['medicine_name' => 'Cetirizine', 'dosage' => '10 mg', 'morning' => '', 'afternoon' => '', 'night' => '1', 'food_timing' => 'bedtime', 'duration_days' => '1', 'instructions' => '']];
$doctor->post("prescription_form.php?id=$rxId", $rx);
check('editing replaces the medicines', $doctor->has('Cetirizine') && !$doctor->has('Paracetamol') && $doctor->has('1 day') && (int) value('SELECT COUNT(*) FROM prescriptions') === 1, $doctor->body);
$badRx = $rx; $badRx['items'][0]['duration_days'] = '999'; $badRx['next_visit_date'] = '2020-01-01';
$doctor->post("prescription_form.php?id=$rxId", $badRx);
check('bad values are refused and kept on screen', $doctor->has('1 to 365 days') && $doctor->has('cannot be before') && $doctor->has('Cetirizine'));
check('an empty prescription is refused', $doctor->post("prescription_form.php?patient_id=$full", ['rx_date' => date('Y-m-d'), 'next_visit_date' => '', 'diagnosis' => 'x', 'advice' => ''])->has('at least one medicine'));
$boss->get('profile.php');
$boss->post("prescription_form.php?patient_id=$full", $rx);
check('an admin who is not a doctor cannot write a prescription', (int) value('SELECT COUNT(*) FROM prescriptions') === 1);
check('reception can print but not edit', $desk->get("prescription_view.php?id=$rxId")->has('Cetirizine') && !$desk->has('>Edit</a>'));
check('another clinic cannot open it', $other->get("prescription_view.php?id=$rxId")->url === 'view_patients.php');
check('another clinic cannot edit it', $other->get("prescription_form.php?id=$rxId")->url === 'view_patients.php');
$doctor->post('rx_templates.php', ['type' => 'medicine', 'id' => 1]);
check('a saved medicine can be removed', (int) value('SELECT COUNT(*) FROM medicine_templates') === 0);

section('Billing');
$bill = ['doctor_id' => 1, 'discount' => '50.50', 'payment_mode' => 'UPI', 'notes' => '', 'items' => [
    ['charge_type' => 'consultation', 'description' => 'Consultation fee', 'amount' => '300'],
    ['charge_type' => 'lab', 'description' => 'CBC', 'amount' => '250.75'],
    ['charge_type' => 'lab', 'description' => '', 'amount' => ''],
]];
$desk->post("bill_form.php?patient_id=$full", $bill);
$billId = (int) value('SELECT MAX(id) FROM bills');
$saved = row('SELECT * FROM bills WHERE id = ?', [$billId]);
check('totals are exact', $saved && $saved['subtotal'] === '550.75' && $saved['discount'] === '50.50' && $saved['total'] === '500.25' && (int) $saved['bill_number'] === 1, $desk->body);
check('receipt is shown', $desk->url === "bill_view.php?id=$billId" && $desk->has('₹500.25') && $desk->has('UPI') && $desk->has('Ravi Desk'), $desk->body);
$desk->post("bill_form.php?patient_id=$meera", ['payment_mode' => 'Cash', 'discount' => ''] + $bill);
check('bill numbers continue', (int) value('SELECT MAX(bill_number) FROM bills') === 2);
check('discount above the subtotal is refused', $desk->post("bill_form.php?patient_id=$full", ['discount' => '999'] + $bill)->has('more than the subtotal'));
check('negative amounts are refused', $desk->post("bill_form.php?patient_id=$full", ['items' => [['charge_type' => 'lab', 'description' => 'x', 'amount' => '-5']]] + $bill)->has('as a number'));
check('a doctor of another clinic is refused on a bill', $desk->post("bill_form.php?patient_id=$full", ['doctor_id' => 3] + $bill)->has('Choose the doctor'));
check('the bill records and prints the doctor', (int) value('SELECT doctor_id FROM bills WHERE id = ?', [$billId]) === 1 && $desk->get("bill_view.php?id=$billId")->has('Dr. Asha Rao'));
check('payment mode is required', $desk->post("bill_form.php?patient_id=$full", ['payment_mode' => 'Crypto'] + $bill)->has('how the patient paid'));
check('no bad bill was saved', (int) value('SELECT COUNT(*) FROM bills') === 2);
check('daily totals by mode', $desk->get('bills.php')->has('₹1,051.00') && $desk->has('₹550.75') && $desk->has('₹500.25'), $desk->body);
$desk->post("bill_view.php?id=$billId", ['action' => 'cancel']);
check('reception cannot cancel a receipt', (int) value('SELECT is_cancelled FROM bills WHERE id = ?', [$billId]) === 0);
$doctor->post("bill_view.php?id=$billId", ['action' => 'cancel']);
check('a doctor can cancel it and it leaves the total', $doctor->has('CANCELLED') && !$desk->get('bills.php')->has('₹1,051.00'));
check('another clinic cannot open a bill', $other->get("bill_view.php?id=$billId")->url === 'bills.php');

section('WhatsApp sharing');
$doctor->get("prescription_view.php?id=$rxId");
preg_match('#https://wa\.me/(\d+)\?text=([^"]+)"#', html_entity_decode($doctor->body), $match);
$text = rawurldecode($match[2] ?? '');
preg_match('#http\S+share\.php\S+#', $text, $share);
check('link goes to the patient\'s number', ($match[1] ?? '') === '919825022222' && $share, $text);
$link = $share[0] ?? APP;
check('patient opens the prescription without login', (new Browser())->get($link)->has('Cetirizine'));
check('a changed link is refused', $visitor->get(str_replace("id=$rxId", 'id=' . ($rxId + 1), $link))->code === 404);
check('a prescription link cannot open a bill', $visitor->get(str_replace('t=rx', 't=bill', $link))->code === 404);
check('an extended expiry is refused', $visitor->get(preg_replace('/exp=\d+/', 'exp=' . (time() + 9999999), $link))->code === 404);
$old = time() - 10;
check('an expired link is refused', $visitor->get("share.php?t=rx&id=$rxId&exp=$old&sig=" . hash_hmac('sha256', "rx|$rxId|$old", str_repeat('k', 40)))->code === 404);
check('a bill has a WhatsApp link too', $desk->get('bill_view.php?id=2')->has('https://wa.me/919825011111?text='));

section('Documents');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
file_put_contents("$tmp/x ray.png", $png);
file_put_contents("$tmp/report.pdf", "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
file_put_contents("$tmp/evil.pdf", '<?php echo "owned";');
file_put_contents("$tmp/big.pdf", "%PDF-1.4\n" . str_repeat('x', 11 * 1024 * 1024));
file_put_contents("$tmp/huge.pdf", "%PDF-1.4\n" . str_repeat('x', 15 * 1024 * 1024));
$upload = function (Browser $who, string $file, string $title = '') use ($full, $tmp) {
    return $who->post('document.php', ['action' => 'upload', 'patient_id' => $full, 'title' => $title, 'category' => 'X-ray', 'document' => new CURLFile("$tmp/$file", 'application/pdf', $file)]);
};
$desk->get("patient_profile.php?id=$full");
check('reception uploads an image', $upload($desk, 'x ray.png', 'Chest <X-ray>')->has('Document uploaded') && $desk->has('Chest <X-ray>'), $desk->body);
$document = (int) value('SELECT MAX(id) FROM patient_documents');
check('image opens with the right type', $doctor->get("document.php?id=$document")->type === 'image/png' && $doctor->body === $png, $doctor->type);
$doctor->get("patient_profile.php?id=$full");
check('PDF uploads and is viewed in the profile', $upload($doctor, 'report.pdf')->has('<iframe src="document.php?id=') && $doctor->has('report.pdf'), $doctor->body);
check('a script named .pdf is refused', $upload($doctor, 'evil.pdf')->has('Only PDF, JPG'));
check('a file over 10 MB is refused', $upload($doctor, 'big.pdf')->has('too large'));
check('a file over the server limit is explained', $upload($doctor, 'huge.pdf')->code === 413);
check('only good files are stored', (int) value('SELECT COUNT(*) FROM patient_documents') === 2 && count(glob("$tmp/uploads/*")) === 2);
check('another clinic cannot open a document', $other->get("document.php?id=$document")->code === 404);
$desk->get("patient_profile.php?id=$full");
$desk->post('document.php', ['action' => 'delete', 'patient_id' => $full, 'document_id' => $document]);
check('reception cannot remove a document', !(int) value('SELECT is_deleted FROM patient_documents WHERE id = ?', [$document]));
$doctor->post('document.php', ['action' => 'delete', 'patient_id' => $full, 'document_id' => $document]);
check('a doctor can remove it', $doctor->get("document.php?id=$document")->code === 404);

section('Patient portal');
$pdo->prepare("INSERT INTO patients (hospital_id, full_name, mobile, gender, visit_date, diagnosis) VALUES (2, 'Full Record Son', '98250-22222', 'Male', '2026-02-02', 'Other clinic visit')")->execute();
$portal = new Browser();
$before = count(sms());
$portal->post('patient_login.php', ['action' => 'send_otp', 'mobile' => '9825088888']);
$unknown = preg_replace('/\+91\d+|\w{64}/', '', $portal->body);
check('an unknown number gets no SMS', count(sms()) === $before && $portal->has('is registered'));
$portal->post('patient_login.php', ['action' => 'restart']);
$portal->post('patient_login.php', ['action' => 'send_otp', 'mobile' => '9825022222']);
check('known and unknown numbers look the same', preg_replace('/\+91\d+|\w{64}/', '', $portal->body) === $unknown && count(sms()) === $before + 1);
check('a wrong OTP is refused', $portal->post('patient_login.php', ['action' => 'verify', 'otp' => '000'])->has('wrong or has expired'));
$portal->post('patient_login.php', ['action' => 'verify', 'otp' => last_otp()]);
check('patient signs in with mobile and OTP', $portal->url === 'patient_portal.php' && $portal->has('Full Record'), $portal->body);
check('past visits, next visit and prescriptions are shown', $portal->has('Follow-up cold') && $portal->has(date('d M Y', strtotime('+5 days'))) && $portal->has('Viral <fever>'), $portal->body);
preg_match('#href="([^"]+share\.php[^"]+)"#', $portal->body, $match);
check('patient opens a prescription', $portal->get(html_entity_decode($match[1] ?? ''))->has('Cetirizine'));
$son = (int) value("SELECT id FROM patients WHERE full_name = 'Full Record Son'");
check('family records under the number can be chosen', $portal->get("patient_portal.php?patient=$son")->has('Other clinic visit'));
check('somebody else\'s record cannot', !$portal->get("patient_portal.php?patient=$meera")->has('Meera'));
check('a patient login opens no staff page', $portal->get("patient_profile.php?id=$full")->url === 'login.php' && $portal->get("edit_patient.php?id=$full")->url === 'login.php');
$portal->get('patient_portal.php');
check('patient signs out', $portal->post('patient_logout.php', [])->url === 'patient_login.php' && $portal->get('patient_portal.php')->url === 'patient_login.php');

forget_otp_limits();
$fill = $pdo->prepare("INSERT INTO otp_requests (mobile, purpose, code_hash, expires_at, created_at) VALUES (?, 'portal_login', 'x', NOW(), DATE_SUB(NOW(), INTERVAL 2 MINUTE))");
$pages = [];
foreach (['9825022222', '9825088888'] as $number) {
    for ($i = 0; $i < 5; $i++) { $fill->execute(['+91' . $number]); }
    $before = count(sms());
    $pages[] = preg_replace('/(\+91)?\d{10}|\w{64}/', '', (new Browser())->post('patient_login.php', ['action' => 'send_otp', 'mobile' => $number])->body);
    check("the hourly OTP limit is shown on the patient login ($number)", strpos(end($pages), 'Too many OTP requests') !== false && count(sms()) === $before);
}
check('the limit message is the same for registered and unknown numbers', $pages[0] === $pages[1]);
$unknown = new Browser();
$unknown->post('patient_login.php', ['action' => 'send_otp', 'mobile' => '9825044444']);
check('an unknown number counts toward the limits too', (int) value("SELECT COUNT(*) FROM otp_requests WHERE mobile = '+919825044444'") === 1 && $unknown->post('patient_login.php', ['action' => 'send_otp'])->has('seconds before asking'));
forget_otp_limits();

section('Hospital admin');
$admins = function (): string { return (string) value("SELECT GROUP_CONCAT(id ORDER BY id) FROM users WHERE hospital_id = 1 AND role = 'admin'"); };
$boss->get('profile.php');
$doctor->get('profile.php');
$doctor->post('manage_staff.php', ['action' => 'update_mobile', 'user_id' => 4, 'mobile' => '9876500000']);
check('a doctor cannot change the admin\'s mobile and take the account', !value('SELECT mobile FROM users WHERE id = 4'));
$boss->post('manage_staff.php', ['action' => 'change_role', 'user_id' => 2, 'role' => 'admin']);
check('the admin cannot create a second admin', $boss->has('valid role') && $admins() === '4');
$boss->post('manage_staff.php', ['action' => 'change_role', 'user_id' => 3, 'role' => 'staff']);
check('the admin cannot change another clinic', value('SELECT role FROM users WHERE id = 3') === 'doctor');
$boss->post('manage_staff.php', ['action' => 'change_role', 'user_id' => 1, 'role' => 'staff']);
check('a doctor with waiting patients keeps the role', $boss->has('still waiting') && value('SELECT role FROM users WHERE id = 1') === 'doctor');
$boss->post('manage_staff.php', ['action' => 'change_role', 'user_id' => 2, 'role' => 'doctor']);
check('staff become a doctor at once', value('SELECT role FROM users WHERE id = 2') === 'doctor' && $desk->get("prescription_form.php?patient_id=$full")->url === "prescription_form.php?patient_id=$full", $desk->url);
$boss->post('manage_staff.php', ['action' => 'change_role', 'user_id' => 2, 'role' => 'staff']);
check('and go back to staff', $desk->get("prescription_form.php?patient_id=$full")->url === 'index.php');

$public = new Browser();
check('the admin is not bookable yet', $public->get('book.php?h=CITY&d=4')->has('not valid') && !$boss->has('Dr. Clinic Admin'));
$doctor->post('profile.php', ['name' => 'Asha Rao', 'mobile' => '9811111111', 'email' => '', 'is_also_doctor' => '1']);
check('a doctor cannot use the admin switch', (int) value('SELECT is_also_doctor FROM users WHERE id = 1') === 0);
$me = ['name' => 'Clinic Admin', 'mobile' => '', 'email' => '', 'qualification' => 'MS Ortho', 'registration_no' => 'A-9'];
$boss->post('profile.php', ['is_also_doctor' => '1'] + $me);
check('the admin starts acting as a doctor', (int) value('SELECT is_also_doctor FROM users WHERE id = 4') === 1 && $boss->has('Hospital Admin and Doctor') && $public->get('book.php?h=CITY&d=4')->has('Dr. Clinic Admin'), $boss->body);
$boss->post("prescription_form.php?patient_id=$full", $rx);
check('and writes prescriptions', strpos($boss->url, 'prescription_view.php') === 0 && $boss->has('MS Ortho') && $boss->has('A-9'), $boss->body);
$desk->post("add_to_queue.php?id=$kiran", ['action' => 'skip', 'skip_reason' => 'No phone', 'doctor_id' => 4]);
check('and has an own queue', $desk->url === 'queue.php?doctor_id=4' && $desk->has('Token 1 given'), $desk->body);
$boss->post('profile.php', $me);
check('the switch stays on while patients wait', $boss->has('still waiting for you') && (int) value('SELECT is_also_doctor FROM users WHERE id = 4') === 1);
foreach (['next', 'next'] as $step) { $boss->post('queue.php', ['action' => $step, 'doctor_id' => 4, 'token_id' => 0]); }
$boss->post('profile.php', $me);
check('then it can be switched off', (int) value('SELECT is_also_doctor FROM users WHERE id = 4') === 0 && $boss->get("prescription_form.php?patient_id=$full")->url === 'index.php');
$boss->get("edit_patient.php?id=$full");
$boss->post("edit_patient.php?id=$full", ['treatment' => 'Changed', 'allergies' => ''] + $clinical);
check('an admin who is not a doctor cannot change medical details', value('SELECT allergies FROM patients WHERE id = ?', [$full]) === 'Penicillin' && value('SELECT treatment FROM patients WHERE id = ?', [$full]) === 'Rest');

$super->get('superadmin/admin_users.php');
$super->post('superadmin/admin_users.php', ['action' => 'create_user', 'hospital_id' => 1, 'full_name' => 'Second', 'username' => 'second', 'password' => 'Password1', 'role' => 'admin']);
check('super admin cannot add a second admin by mistake', $super->has('already has an admin') && $admins() === '4');
$super->post('superadmin/admin_users.php', ['action' => 'make_admin', 'user_id' => 1]);
$one = row('SELECT role, is_also_doctor FROM users WHERE id = 1');
check('making a doctor admin keeps them a doctor and replaces the old admin', $admins() === '1' && (int) $one['is_also_doctor'] === 1 && value('SELECT role FROM users WHERE id = 4') === 'staff' && $boss->get('clinic_settings.php')->url === 'index.php' && $doctor->get('clinic_settings.php')->url === 'clinic_settings.php');
$super->post('superadmin/admin_users.php', ['action' => 'make_admin', 'user_id' => 4]);
check('and the change can be reversed', $admins() === '4' && value('SELECT role FROM users WHERE id = 1') === 'doctor' && (int) value('SELECT is_also_doctor FROM users WHERE id = 1') === 0);
check('a hospital without an admin is flagged', $super->get('superadmin/admin_hospitals.php')->has('No admin: choose one') && $super->has('Admin: Clinic Admin'));
check('its doctor cannot manage it', $other->get('clinic_settings.php')->url === 'index.php');

section('Expenses and reports');
$spend = ['action' => 'add', 'category' => 'Rent', 'amount' => '100.25', 'expense_date' => date('Y-m-d'), 'payment_mode' => 'Cash', 'description' => 'Room <1>'];
$desk->post('expenses.php', $spend);
check('staff add an expense', $desk->has('Expense saved') && value('SELECT amount FROM expenses') === '100.25' && $desk->has('Room <1>') && strpos($desk->body, 'Room <1>') === false, $desk->body);
check('bad expenses are refused', $desk->post('expenses.php', ['amount' => '0'] + $spend)->has('above zero') && $desk->post('expenses.php', ['amount' => '-5'] + $spend)->has('above zero') && $desk->post('expenses.php', ['expense_date' => date('Y-m-d', strtotime('+1 day'))] + $spend)->has('not in the future') && $desk->post('expenses.php', ['category' => 'Hack'] + $spend)->has('Choose a category') && (int) value('SELECT COUNT(*) FROM expenses') === 1);
$doctor->post('expenses.php', ['category' => 'Travel', 'amount' => '50'] + $spend);
$boss->post('expenses.php', ['category' => 'Rent', 'amount' => '200'] + $spend);
check('staff see only their own expenses', $desk->get('expenses.php')->has('₹100.25') && !$desk->has('₹200.00') && !$desk->has('₹50.00'));
check('the admin sees all of them', $boss->get('expenses.php')->has('₹350.25') && $boss->has('Asha Rao'), $boss->body);
$doctorExpense = (int) value("SELECT id FROM expenses WHERE category = 'Travel'");
$desk->post('expenses.php', ['action' => 'cancel', 'expense_id' => $doctorExpense]);
$other->get('expenses.php');
$other->post('expenses.php', ['action' => 'cancel', 'expense_id' => $doctorExpense]);
check('nobody else can cancel an expense', $desk->has('could not be cancelled') && (int) value('SELECT is_cancelled FROM expenses WHERE id = ?', [$doctorExpense]) === 0);
$boss->post('expenses.php', ['action' => 'cancel', 'expense_id' => $doctorExpense]);
check('the admin can, and it leaves the total', $boss->has('₹300.25') && $boss->has('Cancelled') && (int) value('SELECT cancelled_by FROM expenses WHERE id = ?', [$doctorExpense]) === 4);

// So far one valid bill: 500.25 cash for Dr. Asha Rao, collected by reception (the UPI one was cancelled).
$doctor->post("bill_form.php?patient_id=$full", ['payment_mode' => 'Card', 'discount' => ''] + $bill);
$pdo->exec("INSERT INTO bills (hospital_id, patient_id, bill_number, bill_date, subtotal, total, payment_mode, created_by) VALUES (1, $full, 900, CURDATE(), 10, 10, 'UPI', 2), (2, $son, 1, CURDATE(), 7777, 7777, 'Cash', 3), (1, $full, 901, '2020-01-01', 8888, 8888, 'Cash', 2)");
$report = $boss->get('reports.php');
$sum = (float) value("SELECT SUM(total) FROM bills WHERE hospital_id = 1 AND is_cancelled = 0 AND bill_date = CURDATE()");
$rupees = function ($value): string { return '₹' . number_format((float) $value, 2); };
check('net is collections minus expenses', $sum === 1111.5 && $report->has($rupees($sum)) && $report->has($rupees($sum - 300.25)), $sum . $report->body);
$plain = preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', html_entity_decode($report->body))));
$seen = (int) value("SELECT COUNT(*) FROM queue_tokens WHERE hospital_id = 1 AND doctor_id = 1 AND status = 'done' AND token_date >= ?", [date('Y-m-01')]);
check('figures by doctor are right', strpos($plain, "Dr. Asha Rao $seen 2 " . $rupees(1101.5)) !== false && strpos($plain, 'No doctor recorded — 1 ₹10.00') !== false, $plain);
check('an admin who was a doctor keeps that day\'s patient', strpos($plain, 'Dr. Clinic Admin 1 0 ₹0.00') !== false, $plain);
check('figures by collector are right', strpos($plain, 'Ravi Desk 2 ₹550.75 ₹10.00 ₹0.00 ₹560.75') !== false && strpos($plain, 'Asha Rao 1 ₹0.00 ₹0.00 ₹550.75 ₹550.75') !== false, $plain);
check('expenses by category are right', strpos($plain, 'Rent 2 ₹300.25') !== false && strpos($plain, 'Travel') === false);
check('other clinics and other dates stay out', !$report->has('7,777') && !$report->has('8,888') && $boss->get('reports.php?from=2020-01-01&to=2020-01-31')->has('₹8,888.00'));
check('bad dates do not break the report', $boss->get('reports.php?from=x&to[]=1')->code === 200 && $boss->has('Collections'));
check('a doctor sees only their own summary', $doctor->get('reports.php')->has('₹1,101.50') && $doctor->has('₹550.75') && !$doctor->has('By person who collected') && !$doctor->has('Net'), $doctor->body);
check('staff see only their own summary', $desk->get('reports.php')->has('₹560.75') && $desk->has('₹100.25') && !$desk->has('1,101.50'), $desk->body);
check('bills list follows the same rule', !$desk->get('bills.php')->has('₹1,111.50') && $boss->get('bills.php')->has('₹1,111.50') && $desk->has('₹560.75'));

section('Password reset and settings');
$reset = new Browser();
$before = count(sms());
$reset->post('forgot_password.php', ['action' => 'send_otp', 'hospital_code' => 'CITY', 'username' => 'desk']);
check('an account without a mobile gets no SMS', count(sms()) === $before && $reset->has('has been sent'));
$reset->post('forgot_password.php', ['action' => 'restart']);
$reset->post('forgot_password.php', ['action' => 'send_otp', 'hospital_code' => 'CITY', 'username' => 'doc']);
check('OTP goes to the account\'s mobile', last_sms()['phoneNumbers'][0] === '+919811111111');
check('a wrong OTP changes nothing', $reset->post('forgot_password.php', ['action' => 'reset', 'otp' => 'x', 'new_password' => 'NewPass12', 'confirm_password' => 'NewPass12'])->has('wrong or has expired'));
check('passwords must match', $reset->post('forgot_password.php', ['action' => 'reset', 'otp' => last_otp(), 'new_password' => 'NewPass12', 'confirm_password' => 'Different1'])->has('do not match'));
$reset->post('forgot_password.php', ['action' => 'reset', 'otp' => last_otp(), 'new_password' => 'NewPass12', 'confirm_password' => 'NewPass12']);
check('password is changed', strpos($reset->url, 'login.php?t=') === 0 && $reset->has('Password changed'), $reset->body);
check('the new password works and the old does not', (new Browser())->login('doc', 'CITY', 'NewPass12')->url === 'index.php' && (new Browser())->login('doc')->url === 'login.php');
$settings = ['action' => 'clinic', 'avg_consultation_minutes' => '15', 'opd_start_time' => '00:00', 'opd_end_time' => '23:59', 'online_booking' => '1', 'address' => 'New Road', 'contact_mobile' => '079 999'];
$boss->post('clinic_settings.php', $settings);
check('clinic settings are saved', $boss->has('settings saved') && (int) value('SELECT avg_consultation_minutes FROM hospitals WHERE id = 1') === 15 && $boss->has(APP . '/book.php?h=CITY&d=1'), $boss->body);
check('closing before opening is refused', $boss->post('clinic_settings.php', ['opd_start_time' => '18:00', 'opd_end_time' => '09:00'] + $settings)->has('after the opening'));
$doctor->post('profile.php', ['name' => 'Asha Rao', 'email' => '', 'qualification' => 'MBBS, MD', 'registration_no' => 'G-123', 'mobile' => '9811111111']);
check('qualification is printed', $doctor->get("prescription_view.php?id=$rxId")->has('MBBS, MD') && $doctor->has('G-123') && $doctor->has('New Road'));
$boss->post('manage_staff.php', ['action' => 'create_staff', 'full_name' => 'New Desk', 'username' => 'new@x.com', 'password' => 'Password1', 'role' => 'staff', 'mobile' => '9822222222']);
check('staff are created with a mobile', value("SELECT mobile FROM users WHERE username = 'new@x.com'") === '9822222222', $boss->body);
$boss->post('manage_staff.php', ['action' => 'update_mobile', 'user_id' => 2, 'mobile' => '9833333333']);
check('a staff mobile can be changed', value('SELECT mobile FROM users WHERE id = 2') === '9833333333');
check('you cannot deactivate yourself', $boss->post('manage_staff.php', ['action' => 'toggle_staff', 'user_id' => 4, 'is_active' => 0])->has('your own account'));
$boss->post('manage_staff.php', ['action' => 'toggle_staff', 'user_id' => 2, 'is_active' => 0]);
check('a deactivated user is signed out at once', $desk->get('queue.php')->url === 'login.php');
$doctor->post('change_password.php', ['change_password' => '1', 'current_password' => 'NewPass12', 'new_password' => 'Password9', 'confirm_password' => 'Password9']);
check('change password still works', (new Browser())->login('doc', 'CITY', 'Password9')->url === 'index.php');

section('SMS status');
$messageId = value("SELECT provider_message_id FROM sms_logs WHERE status = 'pending' ORDER BY id LIMIT 1");
$hook = function (string $event, string $id, int $time, string $key = 'hook-key', array $extra = []): int {
    $body = json_encode(['event' => $event, 'payload' => ['messageId' => $id] + $extra]);
    $curl = curl_init(APP . '/sms_webhook.php');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Timestamp: $time", 'X-Signature: ' . hash_hmac('sha256', $body . $time, $key)]]);
    curl_exec($curl);
    return curl_getinfo($curl, CURLINFO_HTTP_CODE);
};
$now = function () use ($messageId) { return value('SELECT status FROM sms_logs WHERE provider_message_id = ?', [$messageId]); };
check('a webhook with a wrong signature is refused', $hook('sms:delivered', $messageId, time(), 'bad') === 401 && $now() === 'pending');
check('an old webhook is refused', $hook('sms:delivered', $messageId, time() - 4000) === 401 && $now() === 'pending');
check('sent is recorded', $hook('sms:sent', $messageId, time()) === 200 && $now() === 'sent');
check('delivered is recorded', $hook('sms:delivered', $messageId, time()) === 200 && $now() === 'delivered');
$hook('sms:sent', $messageId, time());
check('a late "sent" does not undo it', $now() === 'delivered');
$doctor->post('sms_logs.php', []);
check('statuses can be refreshed by hand', $doctor->has('Checked') && $doctor->has('Delivered'), $doctor->body);

section('SMS safety');
$pdo->exec('UPDATE users SET is_also_doctor = 1 WHERE id = 4'); // the admin handles patients from here on
$use = function (array $changes) use ($config, $tmp): void { file_put_contents("$tmp/config.php", '<?php return ' . var_export($changes + $config, true) . ';'); };
$last = function (): array { return row('SELECT * FROM sms_logs ORDER BY id DESC LIMIT 1'); };
$otpTo = function (string $mobile) use ($pdo): Browser { forget_otp_limits(); return (new Browser())->post('book.php?h=CITY', ['action' => 'send_otp', 'mobile' => $mobile]); };
$use(['sms_only_to' => ['98250 77777'], 'smsgate_sim' => 1]);
$before = count(sms());
check('a patient outside the test list gets no real SMS', $otpTo('9825066666')->has('Enter the OTP') && count(sms()) === $before && $last()['provider'] === 'log');
check('the log does not call it sent', $doctor->get('sms_logs.php')->has('Test, not sent') && $doctor->has('limited to the test numbers'));
check('reception is told when no SMS was sent', $boss->post("add_to_queue.php?id=$kiran", ['action' => 'send_otp', 'doctor_id' => 1])->has('no SMS was sent'), $boss->body);
$otpTo('+91 98250-77777');
check('the test number gets a real SMS from SIM 1', count(sms()) === $before + 1 && last_sms()['phoneNumbers'] === ['+919825077777'] && last_sms()['simNumber'] === 1);
$doctor->post('sms_logs.php', ['action' => 'test']);
check('the test button reaches only the test number', count(sms()) === $before + 2 && last_sms()['phoneNumbers'] === ['+919825077777'] && $doctor->has('gateway accepted') && $last()['status'] === 'pending' && $last()['provider_message_id'] !== null, $doctor->body);
$use(['sms_only_to' => []]);
forget_otp_limits();
$boss->post("add_to_queue.php?id=$meera", ['action' => 'send_otp', 'doctor_id' => 1]);
$use(['sms_only_to' => []]);
check('a fresh OTP shows the OTP box', $boss->get("add_to_queue.php?id=$meera")->has('Verify and give token'));
foreach (glob("$tmp/sessions/sess_*") as $file) { file_put_contents($file, preg_replace_callback('/otp_time\|i:(\d+)/', function ($m) { return 'otp_time|i:' . ($m[1] - 400); }, file_get_contents($file))); }
check('an old OTP shows Send OTP again', $boss->get("add_to_queue.php?id=$meera")->has('value="send_otp">Send OTP<') && !$boss->has('Verify and give token'), $boss->body);
$before = count(sms());
$use(['sms_only_to' => ['typo']]);
$otpTo('9825066667');
check('a typo in the test list never opens SMS to everyone', count(sms()) === $before);
$use(['smsgate_password' => 'WrongPass77']);
check('a refused login is reported', $otpTo('9825066668')->has('could not be sent') && strpos($last()['error'], 'HTTP 401') === 0, json_encode($last()));
check('credentials never reach the log', !value("SELECT COUNT(*) FROM sms_logs WHERE CONCAT_WS(' ', message, error) LIKE '%WrongPass77%'"));
$use(['smsgate_password' => '']);
check('missing credentials are reported', $otpTo('9825066669')->has('could not be sent') && strpos($last()['error'], 'missing in config.php') !== false);
$silent = stream_socket_server('tcp://127.0.0.1:8973'); // accepts the connection but never answers
$use(['smsgate_url' => 'http://127.0.0.1:8973']);
$start = microtime(true);
check('a gateway that never answers times out cleanly', $otpTo('9825066670')->has('could not be sent') && microtime(true) - $start < 20 && stripos($last()['error'], 'timed out') !== false, json_encode($last()));
fclose($silent);
$use(['sms_only_to' => []]);
$before = count(sms());
$otpTo('9825066671');
check('an empty list is live for everyone', count(sms()) === $before + 1 && !$doctor->get('queue.php')->has('receive no messages'));

section('Clinic branding and login links');
$link = 'login.php?t=' . value("SELECT login_token FROM hospitals WHERE code = 'CITY'");
$branded = (new Browser())->get($link);
check('the clinic link shows the clinic and fills in its code', $branded->has('City <Care>') && $branded->has('value="CITY" readonly'), $branded->body);
check('staff sign in through it without a code', $branded->post($link, ['t' => substr($link, 12), 'username' => 'boss', 'password' => 'Password1'])->url === 'index.php', $branded->body);
check('signing out returns to the clinic link', $branded->get('logout.php')->url === $link, $branded->url);
$bad = (new Browser())->get('login.php?t=wrong');
check('a wrong link still lets staff use the code', $bad->has('not valid') && $bad->login('boss')->url === 'index.php');
check('a malformed link does not crash', (new Browser())->get('login.php?t[]=1')->code === 200);
$super->get('superadmin/admin_hospitals.php');
$newLink = 'login.php?t=' . value("SELECT login_token FROM hospitals WHERE code = 'NEW'");
check('a new hospital gets its own link', strlen($newLink) === 44 && $super->has('../' . $newLink) && (new Browser())->get($newLink)->has('New Clinic'), $newLink);
check('clinic settings show the link', $boss->get('clinic_settings.php')->has(APP . '/' . $link));
check('one clinic\'s link cannot open another', (new Browser())->post($newLink, ['t' => substr($newLink, 12), 'hospital_code' => 'CITY', 'username' => 'boss', 'password' => 'Password1'])->has('Invalid username or password'));

$photo = function (string $file) use ($boss, $tmp): Browser {
    $boss->get('profile.php');
    return $boss->post('profile.php', ['name' => 'Clinic Admin', 'is_also_doctor' => '1', 'mobile' => '', 'email' => 'boss@example.com', 'profile_image' => new CURLFile("$tmp/$file", 'image/png', 'me.png')]);
};
$image = function (): string { return (string) value("SELECT profile_image FROM users WHERE username = 'boss'"); };
check('a photo that is not an image is refused', $photo('evil.pdf')->has('Only JPG, PNG and WebP') && $image() === '');
check('a photo over 2 MB is refused', $photo('big.pdf')->has('under 2 MB') && $image() === '');
check('a real photo is saved and shown', $photo('x ray.png')->has('profile has been updated') && $image() !== '' && $boss->has($image()) && $boss->get($image())->body === $png, $boss->body);
$first = $image();
$photo('x ray.png');
check('a new photo replaces the old file', $image() !== $first && !is_file("$root/$first") && is_file("$root/" . $image()));
$brand = ['hospital_name' => 'City <Care>', 'tagline' => 'Care <first>', 'email' => 'city@example.com'] + $settings;
$boss->get('clinic_settings.php');
$boss->post('clinic_settings.php', $brand + ['logo' => new CURLFile("$tmp/evil.pdf", 'image/png', 'logo.png')]);
check('a logo that is not an image is refused', $boss->has('Only JPG, PNG and WebP') && !value('SELECT logo_path FROM hospitals WHERE id = 1'));
$boss->post('clinic_settings.php', $brand + ['logo' => new CURLFile("$tmp/x ray.png", 'image/png', 'logo.png')]);
$logo = (string) value('SELECT logo_path FROM hospitals WHERE id = 1');
check('the logo appears on prescriptions and the login page', $logo !== '' && $boss->get("prescription_view.php?id=$rxId")->has($logo) && $boss->has('city@example.com') && (new Browser())->get($link)->has($logo), $boss->body);
check('saving without a new file keeps the logo', $boss->post('clinic_settings.php', $brand)->has('settings saved') && value('SELECT logo_path FROM hospitals WHERE id = 1') === $logo);
foreach ([$logo, $image()] as $file) { if ($file !== '') { unlink("$root/$file"); } }

section('Every page, no PHP warnings');
foreach (['index.php', 'profile.php', 'view_patients.php', 'add_patient.php', 'queue.php', 'appointments.php', 'bills.php', 'rx_templates.php', 'sms_logs.php', 'expenses.php', 'reports.php', 'change_password.php', "patient_profile.php?id=$full", "patient_profile.php?id=$kiran", "add_revisit.php?patient_id=$full", "edit_revisit.php?id=$revisit&patient_id=$full", "edit_patient.php?id=$full", "bill_form.php?patient_id=$full", "prescription_form.php?patient_id=$kiran"] as $page) {
    $doctor->get($page);
    check("$page loads", $doctor->code === 200 && $doctor->url === $page && strpos($doctor->body, '</html>') !== false, $doctor->code . ' ' . $doctor->url);
}
foreach (['index.php', 'clinic_settings.php', 'manage_staff.php', 'reports.php', 'expenses.php', 'bills.php', 'profile.php', 'sms_logs.php', 'add_patient.php', "edit_patient.php?id=$full", "patient_profile.php?id=$full", "bill_form.php?patient_id=$full"] as $page) {
    $boss->get($page);
    check("admin: $page loads", $boss->code === 200 && $boss->url === $page && strpos($boss->body, '</html>') !== false, $boss->code . ' ' . $boss->url);
}

section('Admin who is not a doctor');
$docId = (int) value('SELECT id FROM patient_documents WHERE is_deleted = 0 ORDER BY id LIMIT 1');
$validBill = (int) value('SELECT id FROM bills WHERE hospital_id = 1 AND is_cancelled = 0 ORDER BY id LIMIT 1');
check('as a doctor the admin has the patient menu', $boss->get('index.php')->url === 'index.php' && $boss->has('href="view_patients.php"') && $boss->has('href="queue.php"'));
$pdo->exec('UPDATE users SET is_also_doctor = 0 WHERE id = 4');
foreach (['view_patients.php', 'add_patient.php', 'queue.php', "patient_profile.php?id=$full", "edit_patient.php?id=$full", "add_to_queue.php?id=$full", "bill_form.php?patient_id=$full", "prescription_form.php?patient_id=$full", "prescription_view.php?id=$rxId", "document.php?id=$docId", "delete_patient.php?id=$full", "add_revisit.php?patient_id=$full", 'rx_templates.php'] as $page) {
    check("admin only: $page is blocked", $boss->get($page)->url === 'index.php', $boss->url);
}
$links = '/href="(view_patients|add_patient|queue|add_to_queue|patient_profile|edit_patient|bill_form|prescription_\w+|rx_templates)\.php/';
foreach (['index.php', 'reports.php', 'expenses.php', 'bills.php', "bill_view.php?id=$validBill", 'sms_logs.php', 'clinic_settings.php', 'manage_staff.php', 'profile.php', 'change_password.php'] as $page) {
    $boss->get($page);
    check("admin only: $page opens without patient links", $boss->code === 200 && $boss->url === $page && !preg_match($links, $boss->body, $m), $boss->url . ' ' . ($m[0] ?? ''));
}
$names = $pdo->query('SELECT full_name FROM patients WHERE hospital_id = 1')->fetchAll(PDO::FETCH_COLUMN);
$boss->get('index.php');
check('admin only: the dashboard shows totals but no patient names', $boss->has('Total Patients') && $boss->has('Gender Distribution') && !$boss->has('Recent Activity') && !array_filter($names, function ($name) use ($boss) { return $boss->has($name); }), $boss->body);
check('admin only: signing in opens the dashboard', (new Browser())->login('boss')->url === 'index.php');
check('doctors still see recent patients on the dashboard', $doctor->get('index.php')->has('Recent Activity') && preg_match('/<a href="view_patients\.php" class="stat-card/', $doctor->body) === 1);
$before = [value('SELECT COUNT(*) FROM patients WHERE is_deleted = 0'), value('SELECT COUNT(*) FROM queue_tokens'), value('SELECT COUNT(*) FROM bills'), value('SELECT COUNT(*) FROM patient_documents WHERE is_deleted = 0')];
$boss->get('expenses.php');
$boss->post("delete_patient.php?id=$full", ['id' => $full]);
$boss->post('add_patient.php', ['full_name' => 'Blocked', 'mobile' => '9898989898', 'age' => '30', 'gender' => 'Male']);
$boss->post("add_to_queue.php?id=$full", ['action' => 'skip', 'skip_reason' => 'x', 'doctor_id' => 1]);
$boss->post("bill_form.php?patient_id=$full", $bill);
$boss->post('document.php', ['action' => 'delete', 'patient_id' => $full, 'document_id' => $docId]);
check('admin only: submitting a patient form directly changes nothing', $before === [value('SELECT COUNT(*) FROM patients WHERE is_deleted = 0'), value('SELECT COUNT(*) FROM queue_tokens'), value('SELECT COUNT(*) FROM bills'), value('SELECT COUNT(*) FROM patient_documents WHERE is_deleted = 0')]);
$boss->get("bill_view.php?id=$validBill");
$boss->post("bill_view.php?id=$validBill", ['action' => 'cancel']);
check('admin only: can still cancel a receipt', (int) value('SELECT is_cancelled FROM bills WHERE id = ?', [$validBill]) === 1);
check('doctors keep the patient pages', $doctor->get('view_patients.php')->url === 'view_patients.php' && $doctor->get("patient_profile.php?id=$full")->code === 200);

section('Patient appointments');
$add->execute([1, 'Neha Second', 'doc2', $hash, 'doctor', '']);
$doc2 = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO patients (hospital_id, full_name, mobile, gender, visit_date) VALUES (1, 'Appt Patient', '9825077777', 'Female', '2026-01-10'), (2, 'Appt Other Clinic', '9825077777', 'Female', '2026-01-11')");
$ap = (int) value("SELECT id FROM patients WHERE full_name = 'Appt Patient'");
$apOther = (int) value("SELECT id FROM patients WHERE full_name = 'Appt Other Clinic'");
$addToken = $pdo->prepare("INSERT INTO queue_tokens (hospital_id, doctor_id, patient_id, token_date, token_number, source, estimated_at, status) VALUES (1, ?, ?, ?, 90, 'walkin', NOW(), 'done')");
$addToken->execute([1, $ap, date('Y-m-d', strtotime('-10 days'))]);
$addToken->execute([$doc2, $ap, date('Y-m-d', strtotime('-2 days'))]);
$day = function (int $days): string { return date('Y-m-d', strtotime("+$days days")); };

forget_otp_limits();
$me = new Browser();
$me->post('patient_login.php', ['action' => 'send_otp', 'mobile' => '9825077777']);
$me->post('patient_login.php', ['action' => 'verify', 'otp' => last_otp()]);
check('portal opens in the app layout with the patient menu', $me->url === 'patient_portal.php' && $me->has('id="sidebar"') && $me->has('My Appointments') && $me->has('Book Appointment') && !$me->has('view_patients.php') && !$me->has('Manage Staff') && !$me->has('change_password.php'), $me->body);
$me->get("patient_appointment_form.php?patient=$ap");
check('the doctor of the last visit is chosen by default', preg_match('/value="' . $doc2 . '" selected>[^<]*\(your last visit\)/', $me->body) === 1, $me->body);
check('every doctor of the clinic can be chosen', $me->has('Asha Rao') && $me->has('Neha Second') && !$me->has('Other Doc'));
$form = ['action' => 'save', 'patient_id' => $ap, 'doctor_id' => $doc2, 'note' => 'Follow-up <b>check</b>'];
check('today cannot be booked', $me->post('patient_appointment_form.php', $form + ['appointment_date' => date('Y-m-d')])->has('Choose a date from'));
check('more than 60 days ahead cannot be booked', $me->post('patient_appointment_form.php', $form + ['appointment_date' => $day(61)])->has('Choose a date from'));
check('a doctor of another clinic cannot be booked', $me->post('patient_appointment_form.php', ['doctor_id' => 3] + $form + ['appointment_date' => $day(3)])->has('Choose a doctor'));
check('somebody else\'s record cannot be booked', $me->post('patient_appointment_form.php', ['patient_id' => $meera] + $form + ['appointment_date' => $day(3)])->has('from the list'));
$me->post('patient_appointment_form.php', ['appointment_date' => [$day(3)]] + $form);
check('nothing was booked by the refused tries', (int) value('SELECT COUNT(*) FROM appointments') === 0);
$me->post('patient_appointment_form.php', $form + ['appointment_date' => $day(3)]);
$appt = row('SELECT * FROM appointments WHERE patient_id = ?', [$ap]);
check('patient books an appointment', $me->url === 'patient_appointments.php' && $me->has('Appointment booked') && $appt && (int) $appt['doctor_id'] === $doc2 && $appt['appointment_date'] === $day(3) && $appt['status'] === 'booked' && (int) $appt['hospital_id'] === 1 && $appt['booked_mobile'] === '+919825077777', $me->body);
check('the page says until when it can be changed', $me->has('until ' . date('d M Y', strtotime($day(2))) . ', 11:59 PM'), $me->body);
check('the reason is escaped', $me->has('Follow-up <b>check</b>') && strpos($me->body, '<b>check</b>') === false);
check('a second upcoming appointment is refused', $me->post('patient_appointment_form.php', $form + ['appointment_date' => $day(5)])->has('already has an appointment') && (int) value('SELECT COUNT(*) FROM appointments') === 1);
$me->get("patient_appointment_form.php?patient=$apOther");
check('a clinic with one doctor shows that doctor without a choice', $me->has('Dr. Other Doc') && !$me->has('name="doctor_id"') && $me->has('Other Clinic'), $me->body);
$me->post('patient_appointment_form.php', ['action' => 'save', 'patient_id' => $apOther, 'appointment_date' => $day(4)]);
check('each record books at its own clinic', (int) value('SELECT hospital_id FROM appointments WHERE patient_id = ?', [$apOther]) === 2 && (int) value('SELECT doctor_id FROM appointments WHERE patient_id = ?', [$apOther]) === 3);

$id = (int) $appt['id'];
check('the change form opens with the saved values', $me->get("patient_appointment_form.php?id=$id")->has('Change appointment') && $me->has('value="' . $day(3) . '"'));
$me->post("patient_appointment_form.php?id=$id", ['action' => 'save', 'doctor_id' => 1, 'appointment_date' => $day(6), 'note' => 'Moved']);
$appt = row('SELECT * FROM appointments WHERE id = ?', [$id]);
check('patient changes the date and doctor', $me->has('Appointment changed') && $appt['appointment_date'] === $day(6) && (int) $appt['doctor_id'] === 1 && $appt['note'] === 'Moved' && (int) value('SELECT COUNT(*) FROM appointments') === 2, $me->body);

$pdo->prepare("UPDATE appointments SET appointment_date = ? WHERE id = ?")->execute([$day(1), $id]);
$me->get('patient_appointments.php');
check('tomorrow\'s appointment can still be changed today until 11:59 PM', $me->has("patient_appointment_form.php?id=$id") && $me->has('until ' . date('d M Y') . ', 11:59 PM'), $me->body);
$pdo->prepare("UPDATE appointments SET appointment_date = CURDATE() WHERE id = ?")->execute([$id]);
$me->get('patient_appointments.php');
check('on the day the appointment is locked', !$me->has("patient_appointment_form.php?id=$id") && $me->has('Changes are closed'));
$me->get("patient_appointment_form.php?id=$id");
check('the change form refuses a locked appointment', $me->url === 'patient_appointments.php' && $me->has('can no longer be changed'));
$me->post("patient_appointment_form.php?id=$id", ['action' => 'save', 'doctor_id' => $doc2, 'appointment_date' => $day(9)]);
$me->post('patient_appointments.php', ['action' => 'cancel', 'appointment_id' => $id]);
$appt = row('SELECT * FROM appointments WHERE id = ?', [$id]);
check('a locked appointment cannot be changed or cancelled', $appt['appointment_date'] === date('Y-m-d') && (int) $appt['doctor_id'] === 1 && $appt['status'] === 'booked' && $me->has('can no longer be cancelled'));

$pdo->exec("INSERT INTO appointments (hospital_id, patient_id, doctor_id, appointment_date, booked_mobile) VALUES (1, $meera, 1, '" . $day(7) . "', '+919825011111')");
$foreignId = (int) $pdo->lastInsertId();
$me->get("patient_appointment_form.php?id=$foreignId");
$me->post('patient_appointments.php', ['action' => 'cancel', 'appointment_id' => $foreignId]);
check('somebody else\'s appointment cannot be seen, changed or cancelled', $me->url === 'patient_appointments.php' && !$me->has('Meera') && value('SELECT status FROM appointments WHERE id = ?', [$foreignId]) === 'booked');

$otherId = (int) value('SELECT id FROM appointments WHERE patient_id = ?', [$apOther]);
$me->post('patient_appointments.php', ['action' => 'cancel', 'appointment_id' => $otherId]);
check('patient cancels before the deadline', value('SELECT status FROM appointments WHERE id = ?', [$otherId]) === 'cancelled' && value('SELECT cancelled_by FROM appointments WHERE id = ?', [$otherId]) === 'patient' && $me->has('Cancelled by you'), $me->body);
$pdo->exec('UPDATE hospitals SET online_booking = 0 WHERE id = 2');
$me->post('patient_appointment_form.php', ['action' => 'save', 'patient_id' => $apOther, 'appointment_date' => $day(8)]);
check('no new appointment when the clinic has online booking off', $me->has('does not take online appointments') && (int) value("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'booked'", [$apOther]) === 0);
$pdo->exec('UPDATE hospitals SET online_booking = 1 WHERE id = 2');

$pdo->exec('UPDATE users SET is_active = 1 WHERE id = 2'); // turned off by an earlier test
$desk = (new Browser())->login('desk');
$desk->get('appointments.php');
check('reception sees appointments of every doctor', $desk->has('Appt Patient') && $desk->has('Meera') && $desk->has('Give token'), $desk->body);
check('the clinic sees only its own appointments', !$desk->has('Appt Other Clinic'));
$doctor->get('appointments.php');
check('a doctor sees their own appointments first', $doctor->has('Appt Patient') && $doctor->has('Meera') && $doctor->has('href="appointments.php"'));
$before = count(sms());
$desk->post('appointments.php', ['action' => 'token', 'appointment_id' => $id]);
$appt = row('SELECT * FROM appointments WHERE id = ?', [$id]);
$token = row('SELECT * FROM queue_tokens WHERE id = ?', [(int) $appt['token_id']]);
check('on the day reception turns it into a token', $appt['status'] === 'attended' && $token && (int) $token['patient_id'] === $ap && (int) $token['doctor_id'] === 1 && $token['source'] === 'online' && (int) $token['otp_verified'] === 1 && $desk->url === 'queue.php?doctor_id=1', $desk->url . $desk->body);
check('the patient gets the token by SMS', count(sms()) === $before + 1 && strpos(last_sms()['textMessage']['text'], 'your token number is ' . $token['token_number']) !== false);
check('the portal shows the visit with its token', $me->get('patient_appointments.php')->has('Visited, token ' . $token['token_number']));
$desk->post('appointments.php', ['action' => 'token', 'appointment_id' => $foreignId]);
check('a future appointment gets no token yet', value('SELECT status FROM appointments WHERE id = ?', [$foreignId]) === 'booked' && $desk->has('only on the day'));
$desk->post('appointments.php', ['action' => 'cancel', 'appointment_id' => $foreignId]);
check('the clinic cancels and the patient is told by SMS', value('SELECT cancelled_by FROM appointments WHERE id = ?', [$foreignId]) === 'clinic' && strpos(last_sms()['textMessage']['text'], 'cancelled by the clinic') !== false && last_sms()['phoneNumbers'][0] === '+919825011111' && $desk->has('told by SMS'), json_encode(last_sms()));
$otherDesk = (new Browser())->login('doc', 'OTHER');
$otherDesk->post('appointments.php', ['action' => 'cancel', 'appointment_id' => $id]);
check('another clinic cannot touch these appointments', value('SELECT status FROM appointments WHERE id = ?', [$id]) === 'attended' && !$otherDesk->get('appointments.php')->has('Appt Patient'));
check('an admin who is not a doctor has no appointments page', $boss->get('appointments.php')->url === 'index.php' && !$boss->has('href="appointments.php"'));

check('patient login looks like the staff login', (new Browser())->get('patient_login.php')->has('login-panel') && (new Browser())->get('patient_login.php')->has('I am clinic staff'));
check('booking page shows the clinic in the same panel', (new Browser())->get('book.php?h=CITY')->has('login-panel'));
foreach (['patient_portal.php', 'patient_appointments.php', 'patient_appointment_form.php', "patient_appointment_form.php?patient=$apOther"] as $page) {
    $me->get($page);
    check("patient: $page loads", $me->code === 200 && $me->url === $page && strpos($me->body, '</html>') !== false && $me->has('id="sidebar"'), $me->code . ' ' . $me->url);
}
check('a patient login opens no staff appointments page', $me->get('appointments.php')->url === 'login.php');
$me->post('patient_logout.php', []);
check('signed out patients go back to the login', $me->get('patient_appointments.php')->url === 'patient_login.php' && $me->get('patient_appointment_form.php')->url === 'patient_login.php');

$errors = is_file($log) ? file_get_contents($log) : '';
$errors = trim(preg_replace('/^.*POST Content-Length of .* exceeds.*$/m', '', $errors)); // from the oversized upload above
check('the PHP error log is empty', $errors === '', $errors);
if ($errors !== '') { echo substr($errors, 0, 3000) . "\n"; }

$pdo->exec('DROP DATABASE clinic_e2e_test');
echo "\n$passed passed, " . count($failed) . " failed\n";
exit($failed ? 1 : 0);
