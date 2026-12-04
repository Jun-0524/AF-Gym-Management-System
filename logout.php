<?php
require_once __DIR__ . '/security.php';
gymStartSession();
gymEndSession();
header('Location: login.php');
exit();
