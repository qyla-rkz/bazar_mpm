<?php
// api/login.php - Authentication API for Sistem Bazar Ramadan MPM
session_start();
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse('error', 'Kaedah permintaan tidak sah');
}

$username = trim($_POST['username'] ?? $_POST['id_staf'] ?? '');
$password = $_POST['password'] ?? $_POST['kata_laluan'] ?? '';
$selected_role = $_POST['role'] ?? 'Admin';

if (empty($username) || empty($password)) {
    jsonResponse('error', 'Sila masukkan ID Staf dan kata laluan');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM pengguna WHERE id_staf = ? OR emel = ? LIMIT 1");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['kata_laluan'])) {
        if ($user['status'] !== 'Aktif') {
            jsonResponse('error', 'Akaun anda telah dinyahaktifkan. Sila hubungi pihak pentadbir.');
        }

        $db_role = $user['peranan']; // 'Admin' or 'Super Admin'

        // Clear old session
        session_unset();

        // Set session
        $_SESSION['user_id']       = $user['id_pengguna'];
        $_SESSION['user_staf']     = $user['id_staf'];
        $_SESSION['user_nama']     = $user['nama'];
        $_SESSION['user_jawatan']  = $user['jawatan'];
        $_SESSION['user_telefon']  = $user['no_telefon'];
        $_SESSION['user_emel']     = $user['emel'];
        $_SESSION['user_jabatan']  = $user['id_jabatan'];
        $_SESSION['user_peranan']  = $user['peranan'];
        $_SESSION['peranan']       = $user['peranan'];
        $_SESSION['user_status']   = $user['status'];

        $redirect = ($user['peranan'] === 'Super Admin') ? 'superadmin/dashboard.php' : 'admin/dashboard.php';

        jsonResponse('success', 'Log masuk berjaya', [
            'id'       => $user['id_pengguna'],
            'username' => $user['id_staf'],
            'nama'     => $user['nama'],
            'peranan'  => $user['peranan'],
            'redirect' => $redirect
        ]);
    } else {
        jsonResponse('error', 'ID Staf atau kata laluan tidak tepat.');
    }
} catch (PDOException $e) {
    jsonResponse('error', 'Ralat pangkalan data: ' . $e->getMessage());
}
