<?php
// api/reset_password.php
header('Content-Type: application/json');
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse('error', 'Kaedah permintaan tidak sah');
}

$token    = trim($_POST['token'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm_password'] ?? '';

if (empty($token) || empty($password) || empty($confirm)) {
    jsonResponse('error', 'Semua ruangan kata laluan diperlukan.');
}

if (strlen($password) < 8) {
    jsonResponse('error', 'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.');
}

if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) {
    jsonResponse('error', 'Kata laluan baharu mestilah mengandungi kedua-dua huruf besar dan huruf kecil.');
}

if (!preg_match('/[0-9]/', $password)) {
    jsonResponse('error', 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 nombor.');
}

if (!preg_match('/[^A-Za-z0-9]/', $password)) {
    jsonResponse('error', 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 simbol khas (contoh: @, #, $, !).');
}

if ($password !== $confirm) {
    jsonResponse('error', 'Kata laluan baharu dan pengesahan kata laluan tidak sepadan.');
}

try {
    // 1. Sahkan token (bandingkan hash SHA-256)
    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare("
        SELECT id, email, role, expires_at 
        FROM password_resets 
        WHERE token = ? AND used = 0 AND expires_at > NOW()
        LIMIT 1
    ");
    if (!$stmt) {
        jsonResponse('error', 'Ralat sistem pangkalan data.');
    }
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $res = $stmt->get_result();
    $reset = $res->fetch_assoc();
    $stmt->close();

    if (!$reset) {
        jsonResponse('error', 'Pautan tetapan semula ini tidak sah atau telah tamat tempoh (sah 1 jam). Sila mohon semula.');
    }

    $email = $reset['email'];
    $role = $reset['role'] ?? 'peniaga';
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $updated = false;

    // 2. Kemaskini kata laluan dalam jadual yang berkaitan
    if ($role === 'peniaga') {
        $upP = $conn->prepare("UPDATE peniaga SET password = ? WHERE email = ?");
        if ($upP) {
            $upP->bind_param("ss", $hashed, $email);
            $upP->execute();
            if ($upP->affected_rows > 0) {
                $updated = true;
            }
            $upP->close();
        }
    }

    // Jika belum dikemaskini atau role pengguna, semak pengguna (Admin/Super Admin)
    if (!$updated) {
        $upA = $conn->prepare("UPDATE pengguna SET kata_laluan = ? WHERE emel = ?");
        if ($upA) {
            $upA->bind_param("ss", $hashed, $email);
            $upA->execute();
            if ($upA->affected_rows > 0) {
                $updated = true;
                $role = 'pengguna';
            }
            $upA->close();
        }
    }

    // Jika masih belum berjaya, cuba kemaskini peniaga jika sebelum ini gagal
    if (!$updated && $role !== 'peniaga') {
        $upP = $conn->prepare("UPDATE peniaga SET password = ? WHERE email = ?");
        if ($upP) {
            $upP->bind_param("ss", $hashed, $email);
            $upP->execute();
            if ($upP->affected_rows > 0) {
                $updated = true;
                $role = 'peniaga';
            }
            $upP->close();
        }
    }

    // 3. Tandakan token sebagai digunakan
    $del = $conn->prepare("UPDATE password_resets SET used = 1 WHERE token = ?");
    if ($del) {
        $del->bind_param("s", $tokenHash);
        $del->execute();
        $del->close();
    }

    jsonResponse('success', 'Kata laluan anda telah berjaya ditetapkan semula! Sila log masuk.', [
        'role' => $role,
        'redirect' => ($role === 'peniaga') ? 'login_peniaga.php' : 'login_administrator.php'
    ]);

} catch (Exception $e) {
    error_log('DB Error in reset_password: ' . $e->getMessage());
    jsonResponse('error', 'Ralat sistem semasa menetapkan semula kata laluan. Sila cuba sebentar lagi.');
}
