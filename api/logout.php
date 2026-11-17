<?php
// api/logout.php - Pengendali Log Keluar Berpusat
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

// Sekiranya dipanggil melalui permintaan AJAX / API
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'success',
        'message' => 'Berjaya log keluar',
        'redirect' => '../index.php'
    ]);
    exit;
}

// Pengalihan piawai penyemak imbas ke laman utama
header("Location: ../index.php?logout=success");
exit;
