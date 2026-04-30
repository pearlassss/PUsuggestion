<?php
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conn = getDBConnection();
if ($conn && !empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    logActivity(
        $conn,
        (int)$_SESSION['user_id'],
        (string)$_SESSION['role'],
        'logout',
        'auth',
        (int)$_SESSION['user_id'],
        'nonanon',
        'User logged out'
    );
    $conn->close();
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        '/',
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Location: login.html");
exit;
