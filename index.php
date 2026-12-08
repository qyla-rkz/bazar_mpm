<?php
/**
 * SMART BAZAR@MUAR - Majlis Perbandaran Muar
 * Pengalihan Pintar (Direct to Onboarding & Login / Dashboard)
 */
require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

enforceMaintenanceMode($conn, 'maintenance.php');

$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']) || isset($_SESSION['peniaga_id']);
$userPeranan = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');

$queryString = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';

if ($userPeranan === 'Super Admin') {
    header('Location: superadmin/dashboard.php' . $queryString);
    exit;
} elseif ($userPeranan === 'Pentadbir' || $userPeranan === 'Admin' || $userPeranan === 'Pegawai') {
    header('Location: admin/dashboard.php' . $queryString);
    exit;
} elseif ($userPeranan === 'Peniaga' || $isLoggedIn) {
    header('Location: peniaga/dashboard.php' . $queryString);
    exit;
} else {
    // Alihkan terus ke halaman onboarding & log masuk peniaga
    header('Location: login_peniaga.php' . $queryString);
    exit;
}
