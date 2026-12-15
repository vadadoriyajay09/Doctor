<?php
require_once 'db.php';

$token = '';
if (!empty($_SESSION['hospital_id'])) {
    $stmt = $pdo->prepare('SELECT login_token FROM hospitals WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['hospital_id']]);
    $token = (string) ($stmt->fetchColumn() ?: '');
}

$_SESSION = [];
session_destroy();
redirect($token !== '' ? 'login.php?t=' . urlencode($token) : 'login.php');

