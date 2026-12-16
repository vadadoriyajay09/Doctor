<?php
require_once 'db.php';

$hospital = is_logged_in() ? find_hospital(current_hospital_id()) : null;
$loginPage = empty($hospital['login_token']) ? 'login.php' : hospital_login_path($hospital);

$_SESSION = [];
session_destroy();
redirect($loginPage);

