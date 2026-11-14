<?php

// =====================================================
// NO CACHE
// =====================================================

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");


// =====================================================
// SESSION
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// =====================================================
// SESSION TIMEOUT
// 30 MINUTES
// =====================================================

$timeout = 1800;


// =====================================================
// LOGIN CHECK
// BAZAR RAMADAN USES user_staf
// =====================================================

if (
    !isset($_SESSION['user_staf']) ||
    empty($_SESSION['user_staf'])
) {

    header("Location: google_login.php");
    exit();
}


// =====================================================
// CHECK INACTIVITY
// =====================================================

if (
    isset($_SESSION['last_activity']) &&
    (time() - $_SESSION['last_activity'] >= $timeout)
) {

    // Clear session
    $_SESSION = [];


    // Delete session cookie
    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            $params['secure'],
            $params['httponly']
        );
    }


    // Destroy session
    session_destroy();


    // Redirect to Bazar login
    header("Location: google_login.php?timeout=1");
    exit();
}


// =====================================================
// UPDATE LAST ACTIVITY
// =====================================================

$_SESSION['last_activity'] = time();


// =====================================================
// ADMIN ROLE CHECK
// Admin / Super Admin ONLY
// =====================================================

if (
    !isset($_SESSION['peranan']) ||
    !in_array(
        $_SESSION['peranan'],
        ['Admin', 'Super Admin'],
        true
    )
) {

    header("Location: google_login.php");
    exit();
}
