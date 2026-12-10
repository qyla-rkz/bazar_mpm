<?php
// peniaga/logout.php - Log Keluar Peniaga
session_start();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();
$query = (isset($_GET['timeout']) && $_GET['timeout'] === '1') ? '?timeout=1' : '?logout=success';
header('Location: ../login_peniaga.php' . $query);
exit;

