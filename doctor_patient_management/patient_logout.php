<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    unset($_SESSION['portal_mobile'], $_SESSION['portal_login'], $_SESSION['booking']);
    session_regenerate_id(true);
}
redirect('patient_login.php');
