<?php
// api/login.php - Authentication API for Sistem Bazar Ramadan MPM
require_once __DIR__ . '/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse('error', 'Kaedah permintaan tidak sah');
}

$username = trim($_POST['username'] ?? $_POST['id_staf'] ?? '');
$password = $_POST['password'] ?? $_POST['kata_laluan'] ?? '';
$selected_role = $_POST['role'] ?? 'Admin';

if (empty($username) || empty($password)) {
    jsonResponse('error', 'Sila masukkan ID Staf dan kata laluan');
}

$rate = checkLoginRateLimit($conn, $username, 'admin', 5, 15);
if ($rate['blocked']) {
    logAuditActivity($conn, 'LOGIN_API_DISEKAT', 'Had percubaan log masuk API dicapai untuk: ' . $username, null, [
        'user_identifier' => $username,
        'user_nama' => $username,
        'peranan' => 'Tetamu'
    ]);
    jsonResponse('error', 'Terlalu banyak percubaan log masuk gagal. Sila cuba lagi selepas ' . $rate['remaining_minutes'] . ' minit.');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM pengguna WHERE id_staf = ? OR emel = ? LIMIT 1");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['kata_laluan'])) {
        if ($user['status'] !== 'Aktif') {
            recordFailedLogin($conn, $username, 'admin');
            jsonResponse('error', 'Akaun anda telah dinyahaktifkan. Sila hubungi pihak staf / pentadbiran MPM.');
        }

        clearFailedLogins($conn, $username, 'admin');

        // Clear old session and regenerate session ID
        session_unset();
        session_regenerate_id(true);
        $_SESSION['last_activity'] = time();

        // Set session
        $_SESSION['user_id']       = $user['id_pengguna'];
        $_SESSION['user_staf']     = $user['id_staf'];
        $_SESSION['user_nama']     = $user['nama'];
        $_SESSION['user_jawatan']  = $user['jawatan'];
        $_SESSION['user_emel']     = $user['emel'];
        $_SESSION['user_jabatan']  = $user['id_jabatan'];
        $_SESSION['user_peranan']  = $user['peranan'];
        $_SESSION['peranan']       = $user['peranan'];
        $_SESSION['user_status']   = $user['status'];
        $_SESSION['user_gambar']   = $user['gambar'] ?? '';

        logAuditActivity($conn, 'LOGIN_API_BERJAYA', 'Log masuk API berjaya (' . $user['peranan'] . ')', $user['id_pengguna']);

        $redirect = ($user['peranan'] === 'Super Admin') ? 'superadmin/dashboard.php' : 'admin/dashboard.php';

        jsonResponse('success', 'Log masuk berjaya', [
            'id'       => $user['id_pengguna'],
            'username' => $user['id_staf'],
            'nama'     => $user['nama'],
            'peranan'  => $user['peranan'],
            'redirect' => $redirect
        ]);
    } else {
        recordFailedLogin($conn, $username, 'admin');
        logAuditActivity($conn, 'LOGIN_API_GAGAL', 'Log masuk API gagal untuk: ' . $username, null, [
            'user_identifier' => $username,
            'user_nama' => $username,
            'peranan' => 'Tetamu'
        ]);
        jsonResponse('error', 'ID Staf atau kata laluan tidak tepat.');
    }
} catch (PDOException $e) {
    error_log('Login API DB error: ' . $e->getMessage());
    jsonResponse('error', 'Ralat sistem pangkalan data. Sila cuba sebentar lagi.');
}
