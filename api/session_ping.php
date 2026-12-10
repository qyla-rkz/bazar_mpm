<?php
// api/session_ping.php - Kemas kini masa aktiviti sesi apabila pengguna masih aktif
require_once __DIR__ . '/security_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    configureSecureSession();
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$hasSession = isset($_SESSION['user_id']) || isset($_SESSION['peniaga_id']);
if (!$hasSession) {
    http_response_code(401);
    echo json_encode(['active' => false]);
    exit;
}

$timeoutSeconds = 150;
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) >= $timeoutSeconds) {
    $_SESSION = [];
    @session_destroy();
    http_response_code(401);
    echo json_encode(['active' => false, 'timeout' => true]);
    exit;
}

$_SESSION['last_activity'] = time();
echo json_encode(['active' => true]);
