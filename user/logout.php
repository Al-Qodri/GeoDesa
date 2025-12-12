<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION = [];
session_regenerate_id(true);
header('Location: /user/login.php'); exit;
