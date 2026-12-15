<?php
// Stand-in for api.sms-gate.app, used only by tests/run.php. Follows the documented request and reply format.
$file = getenv('MOCK_SMS_FILE');
$messages = is_file($file) ? json_decode(file_get_contents($file), true) : [];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'user' || ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'secret') {
    http_response_code(401);
    exit(json_encode(['message' => 'Unauthorized']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/3rdparty/v1/messages') {
    $body = json_decode(file_get_contents('php://input'), true);
    $mobile = $body['phoneNumbers'][0] ?? '';
    if (empty($body['textMessage']['text']) || !preg_match('/^\+\d{8,15}$/', $mobile)) {
        http_response_code(400);
        exit(json_encode(['message' => 'Invalid request']));
    }
    if ($mobile === '+919000000500') {
        http_response_code(503);
        exit(json_encode(['message' => 'queue limits exceeded']));
    }
    $id = 'msg' . (count($messages) + 1);
    $messages[$id] = $body + ['state' => 'Pending'];
    file_put_contents($file, json_encode($messages));
    http_response_code(202);
    exit(json_encode(['id' => $id, 'state' => 'Pending']));
}

if (preg_match('#^/3rdparty/v1/messages/(\w+)$#', $path, $match) && isset($messages[$match[1]])) {
    exit(json_encode(['id' => $match[1], 'state' => 'Delivered', 'recipients' => [['state' => 'Delivered']]]));
}
http_response_code(404);
echo json_encode(['message' => 'Not found']);
