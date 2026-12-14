<?php
require_once 'db.php';
$_SESSION = [];
session_destroy();
redirect('login.php');

