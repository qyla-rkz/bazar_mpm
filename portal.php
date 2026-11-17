<?php
// portal.php - Portal Papan Pemuka Sistem Bazar Ramadan MPM
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_peranan'])) {
    if ($_SESSION['user_peranan'] === 'Super Admin') {
        header("Location: superadmin/dashboard.php");
        exit;
    } elseif ($_SESSION['user_peranan'] === 'Peniaga') {
        header("Location: peniaga/dashboard.php");
        exit;
    } else {
        header("Location: admin/dashboard.php");
        exit;
    }
}

if (isset($_SESSION['google_email']) || isset($_SESSION['user_id'])) {
    header("Location: peniaga/dashboard.php");
    exit;
}

header("Location: index.php");
exit;

