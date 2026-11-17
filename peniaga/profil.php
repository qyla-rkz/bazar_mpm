<?php
// peniaga/profil.php - Pengurusan Profil & Keselamatan Peniaga MPM
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk peniaga
if (!isset($_SESSION['google_email']) && !isset($_SESSION['user_id']) && !isset($_SESSION['peniaga_id'])) {
    header('Location: ../login_peniaga.php');
    exit;
}

$userEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');
$peniagaId = $_SESSION['peniaga_id'] ?? ($_SESSION['user_id'] ?? 0);

// Ambil rekod peniaga dari pangkalan data
$stmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
$stmt->bind_param("is", $peniagaId, $userEmail);
$stmt->execute();
$res = $stmt->get_result();
$peniaga = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;

// Jika tiada rekod peniaga lagi tapi log masuk Google, auto cipta rekod peniaga
if (!$peniaga && !empty($userEmail)) {
    $googleName = $_SESSION['google_name'] ?? 'Peniaga';
    $googlePic = $_SESSION['google_picture'] ?? '';
    $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $userEmail)[0]));
    if (empty($baseUsername)) $baseUsername = 'peniaga_' . rand(100, 999);
    $dummyPw = password_hash(bin2hex(random_bytes(10)), PASSWORD_BCRYPT);

    $ins = $conn->prepare("INSERT INTO peniaga (username, password, nama, no_tel, email, google_picture) VALUES (?, ?, ?, '', ?, ?)");
    $ins->bind_param("sssss", $baseUsername, $dummyPw, $googleName, $userEmail, $googlePic);
    $ins->execute();
    $peniagaId = $ins->insert_id;

    $stmt2 = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? LIMIT 1");
    $stmt2->bind_param("i", $peniagaId);
    $stmt2->execute();
    $peniaga = $stmt2->get_result()->fetch_assoc();
}

$successMsg = '';
$errorMsg = '';

// 1. KEMASKINI MAKLUMAT DIRI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $nama = trim($_POST['nama'] ?? '');
    $no_kp = preg_replace('/\D/', '', trim($_POST['no_kp'] ?? ''));
    $no_tel = trim($_POST['no_tel'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    if (empty($nama) || empty($email) || empty($username)) {
        $errorMsg = 'Sila lengkapkan nama, username, dan emel.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Format alamat emel tidak sah.';
    } elseif (empty($no_kp)) {
        $errorMsg = 'Sila masukkan No. Kad Pengenalan anda.';
    } elseif (strlen($no_kp) !== 12) {
        $errorMsg = 'No. Kad Pengenalan mestilah mengandungi 12 digit nombor tanpa tanda sempang (-).';
    } elseif (empty($no_tel)) {
        $errorMsg = 'Sila masukkan nombor telefon anda.';
    } elseif (empty($alamat)) {
        $errorMsg = 'Sila masukkan alamat kediaman anda.';
    } else {
        $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
        $chk = $conn->prepare("SELECT id_peniaga FROM peniaga WHERE (username = ? OR email = ? OR (no_kp = ? AND no_kp != '')) AND id_peniaga != ? LIMIT 1");
        $chk->bind_param("sssi", $username, $email, $no_kp, $curId);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $errorMsg = 'Username, emel atau No. Kad Pengenalan ini telah digunakan oleh akaun lain.';
        } else {
            $up = $conn->prepare("UPDATE peniaga SET nama = ?, no_kp = ?, no_tel = ?, email = ?, username = ?, alamat = ? WHERE id_peniaga = ?");
            $up->bind_param("ssssssi", $nama, $no_kp, $no_tel, $email, $username, $alamat, $curId);
            if ($up->execute()) {
                $_SESSION['peniaga_nama']     = $nama;
                $_SESSION['user_nama']        = $nama;
                $_SESSION['google_name']      = $nama;
                $_SESSION['peniaga_no_kp']    = $no_kp;
                $_SESSION['user_no_kp']       = $no_kp;
                $_SESSION['peniaga_username'] = $username;
                $_SESSION['peniaga_tel']      = $no_tel;
                $_SESSION['peniaga_alamat']   = $alamat;
                $_SESSION['user_emel']        = $email;
                $_SESSION['google_email']     = $email;
                $successMsg = 'Maklumat profil anda telah berjaya dikemaskini!';

                $peniaga['nama'] = $nama;
                $peniaga['no_kp'] = $no_kp;
                $peniaga['no_tel'] = $no_tel;
                $peniaga['email'] = $email;
                $peniaga['username'] = $username;
                $peniaga['alamat'] = $alamat;
            } else {
                $errorMsg = 'Ralat pangkalan data: ' . $conn->error;
            }
        }
    }
}

// 2. KEMASKINI KATA LALUAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $currentPw = $_POST['current_password'] ?? '';
    $newPw = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;

    if (empty($newPw) || empty($confirmPw)) {
        $errorMsg = 'Sila masukkan kata laluan baharu dan sahkan kata laluan.';
    } elseif (strlen($newPw) < 8) {
        $errorMsg = 'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.';
    } elseif (!preg_match('/[A-Z]/', $newPw) || !preg_match('/[a-z]/', $newPw)) {
        $errorMsg = 'Kata laluan baharu mestilah mengandungi kedua-dua huruf besar dan huruf kecil.';
    } elseif (!preg_match('/[0-9]/', $newPw)) {
        $errorMsg = 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 nombor.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $newPw)) {
        $errorMsg = 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 simbol khas (contoh: @, #, $, !).';
    } elseif ($newPw !== $confirmPw) {
        $errorMsg = 'Kata laluan baharu dan pengesahan kata laluan tidak sepadan.';
    } else {
        $hasExistingPw = !empty($peniaga['password']);
        if ($hasExistingPw && !empty($currentPw) && !password_verify($currentPw, $peniaga['password'])) {
            $errorMsg = 'Kata laluan semasa yang anda masukkan tidak tepat.';
        } elseif ($hasExistingPw && empty($currentPw) && empty($peniaga['google_id'])) {
            $errorMsg = 'Sila masukkan kata laluan semasa anda untuk keselamatan.';
        } else {
            $hashed = password_hash($newPw, PASSWORD_BCRYPT);
            $upPw = $conn->prepare("UPDATE peniaga SET password = ? WHERE id_peniaga = ?");
            $upPw->bind_param("si", $hashed, $curId);
            if ($upPw->execute()) {
                $successMsg = 'Kata laluan anda berjaya dikemaskini!';
                $peniaga['password'] = $hashed;
            } else {
                $errorMsg = 'Gagal mengemaskini kata laluan: ' . $conn->error;
            }
        }
    }
}

// 3. MOHON PADAM AKAUN (REQUEST ACCOUNT DELETION)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_delete_account') {
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    $sebabPadam = trim($_POST['sebab_padam'] ?? '');

    if ($curId > 0) {
        $upDel = $conn->prepare("UPDATE peniaga SET mohon_padam = 1, tarikh_mohon_padam = NOW(), sebab_padam = ?, status_akaun = 'Memohon Padam' WHERE id_peniaga = ?");
        $upDel->bind_param("si", $sebabPadam, $curId);
        if ($upDel->execute()) {
            $successMsg = 'Permohonan padam akaun anda telah berjaya dihantar kepada Super Admin. Akaun anda akan disemak dan dipadamkan oleh pihak pentadbir.';
            $peniaga['mohon_padam'] = 1;
            $peniaga['tarikh_mohon_padam'] = date('Y-m-d H:i:s');
            $peniaga['sebab_padam'] = $sebabPadam;
            $peniaga['status_akaun'] = 'Memohon Padam';
        } else {
            $errorMsg = 'Ralat semasa menghantar permohonan padam akaun: ' . $conn->error;
        }
        $upDel->close();
    }
}

// 4. BATALKAN PERMOHONAN PADAM AKAUN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_delete_account') {
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    if ($curId > 0) {
        $upCancel = $conn->prepare("UPDATE peniaga SET mohon_padam = 0, tarikh_mohon_padam = NULL, sebab_padam = NULL, status_akaun = 'Aktif' WHERE id_peniaga = ?");
        $upCancel->bind_param("i", $curId);
        if ($upCancel->execute()) {
            $successMsg = 'Permohonan padam akaun anda telah dibatalkan. Akaun anda kekal Aktif.';
            $peniaga['mohon_padam'] = 0;
            $peniaga['tarikh_mohon_padam'] = null;
            $peniaga['sebab_padam'] = null;
            $peniaga['status_akaun'] = 'Aktif';
        } else {
            $errorMsg = 'Ralat semasa membatalkan permohonan padam: ' . $conn->error;
        }
        $upCancel->close();
    }
}

$userName = $peniaga['nama'] ?? ($_SESSION['google_name'] ?? 'Peniaga');
$userEmail = $peniaga['email'] ?? ($_SESSION['google_email'] ?? '');
$userPic = $peniaga['google_picture'] ?? ($_SESSION['google_picture'] ?? '');
$isGoogleSynced = !empty($peniaga['google_id']) || !empty($_SESSION['google_picture']);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Profil Saya | SMART BAZAR@MUAR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }

        .staff-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.9rem 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .staff-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #0f172a;
        }

        .staff-brand img {
            height: 46px;
            width: auto;
        }

        .staff-brand-text h2 {
            font-size: 1.15rem;
            font-weight: 800;
            margin: 0;
            color: #0f172a;
        }

        .staff-brand-text span {
            font-size: 0.78rem;
            color: #64748b;
        }

        .user-dropdown-wrapper {
            position: relative;
        }

        .user-chip-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 6px 14px 6px 8px;
            border-radius: 9999px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .user-chip-btn:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }

        .user-avatar-img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #00897b;
        }

        .user-chip-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #00897b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.95rem;
        }

        .user-chip-details {
            text-align: left;
            line-height: 1.2;
        }

        .user-chip-name {
            font-size: 0.85rem;
            font-weight: 700;
            color: #0f172a;
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: block;
        }

        .user-chip-role {
            font-size: 0.72rem;
            color: #00897b;
            font-weight: 600;
        }

        .peniaga-dropdown-menu {
            position: absolute;
            right: 0;
            top: calc(100% + 8px);
            width: 260px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            padding: 8px 0;
            display: none;
            z-index: 1050;
            animation: fadeInMenu 0.15s ease-out;
        }

        .peniaga-dropdown-menu.show {
            display: block !important;
        }

        @keyframes fadeInMenu {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .peniaga-menu-header {
            padding: 10px 16px;
        }

        .peniaga-dropdown-menu .dropdown-item {
            padding: 9px 16px;
            font-size: 0.88rem;
            color: #334155;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: background 0.15s ease;
        }

        .peniaga-dropdown-menu .dropdown-item:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .dashboard-container {
            max-width: 1100px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.88rem;
            margin-bottom: 1.5rem;
        }

        .breadcrumb a {
            color: #0f766e;
            text-decoration: none;
            font-weight: 600;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .profile-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 2rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.03);
            margin-bottom: 1.5rem;
        }

        .profile-header-banner {
            background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
            border-radius: 18px;
            padding: 2rem;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .profile-avatar-large {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(255, 255, 255, 0.3);
            object-fit: cover;
        }

        .profile-placeholder-large {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: #ffffff;
            color: #0f766e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 800;
            border: 4px solid rgba(255, 255, 255, 0.3);
        }

        .profile-banner-info h1 {
            font-size: 1.6rem;
            font-weight: 800;
            margin: 0 0 0.3rem;
        }

        .profile-banner-info p {
            margin: 0;
            opacity: 0.9;
            font-size: 0.9rem;
        }

        .sync-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(8px);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        .form-section-title {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-section-subtitle {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 700;
            font-size: 0.88rem;
            color: #334155;
            margin-bottom: 0.4rem;
        }

        .form-control {
            border-radius: 10px;
            border: 1.5px solid #cbd5e1;
            padding: 0.65rem 0.9rem;
            font-size: 0.92rem;
        }

        .form-control:focus {
            border-color: #0f766e;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.15);
        }

        .btn-mpm {
            background: #0f766e;
            color: #ffffff;
            font-weight: 700;
            border-radius: 10px;
            padding: 0.65rem 1.4rem;
            border: none;
            transition: all 0.2s ease;
        }

        .btn-mpm:hover {
            background: #115e59;
            color: #ffffff;
            transform: translateY(-1px);
        }

        .google-sync-box {
            background: #f8fafc;
            border: 1.5px dashed #cbd5e1;
            border-radius: 14px;
            padding: 1.25rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        /* Sembunyikan ikon mata bawaan pelayar (Microsoft Edge & IE) */
        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        /* Password Wrapper with Eye Toggle */
        .pw-input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .pw-input-wrapper .form-control {
            padding-right: 42px;
        }

        .btn-toggle-eye {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            color: #64748b;
            cursor: pointer;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            transition: color 0.2s;
            z-index: 5;
        }

        .btn-toggle-eye:hover {
            color: #0f172a;
        }

        /* Info Badge Icon */
        .info-badge-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 0.75rem;
            cursor: pointer;
            margin-left: 6px;
            transition: all 0.2s;
            border: none;
            vertical-align: middle;
        }

        .info-badge-btn:hover {
            background: #0284c7;
            color: #ffffff;
        }

        /* Floating Requirements Popover Card */
        .pw-requirements-popover {
            position: absolute;
            bottom: calc(100% + 12px);
            left: 0;
            background: #ffffff;
            border-radius: 14px;
            padding: 14px 18px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12), 0 2px 6px rgba(15, 23, 42, 0.04);
            border: 1px solid #e2e8f0;
            z-index: 100;
            width: 320px;
            display: none;
            animation: popoverFadeIn 0.2s ease-out;
        }

        .info-badge-btn:hover ~ .pw-requirements-popover,
        .pw-requirements-popover:hover,
        .pw-requirements-popover.show {
            display: block !important;
        }

        .pw-requirements-popover::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 145px;
            border-width: 8px 8px 0 8px;
            border-style: solid;
            border-color: #ffffff transparent transparent transparent;
        }

        .pw-requirements-popover::before {
            content: '';
            position: absolute;
            top: 100%;
            left: 144px;
            border-width: 9px 9px 0 9px;
            border-style: solid;
            border-color: #cbd5e1 transparent transparent transparent;
        }

        .pw-requirements-popover.show {
            display: block;
        }

        @keyframes popoverFadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .pw-req-title {
            font-weight: 700;
            font-size: 0.88rem;
            color: #0f172a;
            margin-bottom: 10px;
        }

        .pw-req-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .pw-req-item {
            font-size: 0.82rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
            line-height: 1.25;
            transition: color 0.2s;
        }

        .pw-req-item .req-icon {
            width: 18px;
            height: 18px;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            flex-shrink: 0;
            background: #e2e8f0;
            color: #94a3b8;
            transition: all 0.2s;
        }

        .pw-req-item.valid {
            color: #0f172a;
            font-weight: 500;
        }

        .pw-req-item.valid .req-icon {
            background: #10b981;
            color: #ffffff;
        }

        /* Password Strength Meter */
        .pw-strength-track {
            height: 6px;
            border-radius: 9999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: 10px;
            margin-bottom: 6px;
        }

        .pw-strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease, background-color 0.3s ease;
            border-radius: 9999px;
        }

        .pw-strength-label {
            font-size: 0.82rem;
            color: #64748b;
            font-weight: 500;
        }
    </style>
</head>
<body>

    <!-- Header Navbar -->
    <header class="staff-navbar">
        <a href="dashboard.php" class="staff-brand">
            <img src="../assets/images/logo.png" alt="Logo" onerror="this.src='../logo.png'">
            <div class="staff-brand-text">
                <h2>SMART BAZAR@MUAR</h2>
                <span>Portal Peniaga - Majlis Perbandaran Muar</span>
            </div>
        </a>

        <!-- Profile Dropdown Box -->
        <div class="user-dropdown-wrapper">
            <button class="user-chip-btn" id="userMenuBtn" type="button" onclick="togglePeniagaDropdown(event)">
                <?php if (!empty($userPic)): ?>
                    <img src="<?= htmlspecialchars($userPic) ?>" alt="Avatar" class="user-avatar-img" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                    <div class="user-chip-avatar" style="display: none;"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                <?php else: ?>
                    <div class="user-chip-avatar"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                <?php endif; ?>
                <div class="user-chip-details">
                    <span class="user-chip-name"><?= htmlspecialchars($userName) ?></span>
                    <span class="user-chip-role">Peniaga MPM</span>
                </div>
                <i class="bi bi-chevron-down ms-1" style="font-size:0.8rem; color:#64748b;"></i>
            </button>

            <!-- Dropdown Menu Box -->
            <div class="peniaga-dropdown-menu" id="peniagaDropdownMenu">
                <div class="peniaga-menu-header">
                    <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($userName) ?></div>
                    <div class="text-muted small text-truncate"><?= htmlspecialchars($userEmail) ?></div>
                    <?php if (!empty($peniaga['google_id']) || !empty($userPic)): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle mt-1" style="font-size:0.7rem;">
                            <i class="bi bi-google me-1"></i> Google Diselaraskan
                        </span>
                    <?php endif; ?>
                </div>
                <div class="dropdown-divider my-1"></div>
                <a href="dashboard.php" class="dropdown-item">
                    <i class="bi bi-speedometer2 me-2 text-success"></i> Papan Pemuka
                </a>
                <a href="profil.php" class="dropdown-item">
                    <i class="bi bi-person-circle me-2 text-primary"></i> Profil Saya
                </a>
                <button type="button" class="dropdown-item text-danger border-0 bg-transparent w-100 text-start" data-bs-toggle="modal" data-bs-target="#modalRequestDelete">
                    <i class="bi bi-trash3 me-2"></i> Mohon Padam Akaun
                </button>
                <div class="dropdown-divider my-1"></div>
                <a href="logout.php" class="dropdown-item text-danger" onclick="return confirm('Adakah anda pasti mahu log keluar?');">
                    <i class="bi bi-box-arrow-right me-2"></i> Log Keluar
                </a>
            </div>
        </div>
    </header>

    <div class="dashboard-container">

        <nav class="breadcrumb">
            <a href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Papan Pemuka</a>
            <span class="text-muted">/</span>
            <span class="text-secondary fw-semibold">Profil Saya</span>
        </nav>

        <?php if (!empty($successMsg)): ?>
            <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                <div><?= htmlspecialchars($successMsg) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div><?= htmlspecialchars($errorMsg) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Profile Top Banner -->
        <div class="profile-header-banner">
            <?php if (!empty($userPic)): ?>
                <img src="<?= htmlspecialchars($userPic) ?>" alt="Avatar" class="profile-avatar-large" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                <div class="profile-placeholder-large" style="display: none;"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
            <?php else: ?>
                <div class="profile-placeholder-large"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
            <?php endif; ?>
            <div class="profile-banner-info">
                <h1><?= htmlspecialchars($userName) ?></h1>
                <p><i class="bi bi-envelope me-1"></i> <?= htmlspecialchars($userEmail) ?> &bull; <i class="bi bi-person-badge me-1"></i> <?= htmlspecialchars($peniaga['username'] ?? '-') ?></p>
                <?php if ($isGoogleSynced): ?>
                    <div class="sync-badge">
                        <i class="bi bi-google"></i> Akaun Google Diselaraskan
                    </div>
                <?php else: ?>
                    <div class="sync-badge" style="background: rgba(0,0,0,0.2);">
                        <i class="bi bi-shield-lock"></i> Akaun Peniaga MPM
                    </div>
                <?php endif; ?>

                <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                    <?php if (!empty($peniaga['mohon_padam'])): ?>
                        <span class="badge bg-danger p-2 d-inline-flex align-items-center gap-1 shadow-sm" style="font-size: 0.8rem; border: 1px solid rgba(255,255,255,0.4);">
                            <i class="bi bi-exclamation-octagon-fill"></i> Permohonan Padam Akaun Dihantar
                        </span>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Adakah anda pasti mahu membatalkan permohonan padam akaun ini?');">
                            <input type="hidden" name="action" value="cancel_delete_account">
                            <button type="submit" class="btn btn-sm btn-outline-light py-1 px-2 fw-semibold" style="font-size: 0.78rem;">
                                <i class="bi bi-x-circle me-1"></i> Batalkan Permohonan
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn btn-sm bg-white text-danger border-0 py-1 px-3 fw-bold shadow-sm" style="font-size: 0.82rem; border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#modalRequestDelete">
                            <i class="bi bi-trash3 me-1"></i> Mohon Padam Akaun (Request Deletion)
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- 1. MAKLUMAT PENIAGA (BOLEH EDIT) -->
            <div class="col-lg-6">
                <div class="profile-card h-100">
                    <div class="form-section-title">
                        <i class="bi bi-person-vcard text-teal" style="color:#0f766e;"></i>
                        Maklumat Diri Peniaga
                    </div>
                    <div class="form-section-subtitle">
                        Kemaskini maklumat profil anda untuk urusan permohonan petak Bazar Ramadan.
                    </div>

                    <!-- Status Google Account Sync -->
                    <div class="google-sync-box">
                        <div class="d-flex align-items-center gap-3">
                            <i class="bi bi-google fs-3 text-danger"></i>
                            <div>
                                <div class="fw-bold fs-6">Penyelarasan Google</div>
                                <div class="small text-muted">
                                    <?php if ($isGoogleSynced): ?>
                                        Diselaraskan dengan: <strong><?= htmlspecialchars($userEmail) ?></strong>
                                    <?php else: ?>
                                        Belum diselaraskan dengan Google OAuth
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php if (!$isGoogleSynced): ?>
                            <a href="../google_login.php" class="btn btn-sm btn-outline-danger fw-bold">
                                <i class="bi bi-google me-1"></i> Pautkan Akaun
                            </a>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
                                <i class="bi bi-check2-circle me-1"></i> Telah Diselaraskan
                            </span>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="profil.php">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="mb-3">
                            <label class="form-label">Nama Penuh <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($peniaga['nama'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">No. Kad Pengenalan (MyKad) <span class="text-danger">*</span></label>
                            <input type="text" name="no_kp" id="profile_no_kp" class="form-control" value="<?= htmlspecialchars($peniaga['no_kp'] ?? '') ?>" placeholder="Cth: 950101015555" maxlength="12" pattern="[0-9]{12}" inputmode="numeric" required>
                            <div class="form-text" style="font-size:0.78rem;">12 digit nombor tanpa tanda sempang (-)</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Username Akaun <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($peniaga['username'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Alamat E-mel <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($peniaga['email'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nombor Telefon <span class="text-danger">*</span></label>
                            <input type="text" name="no_tel" class="form-control" value="<?= htmlspecialchars($peniaga['no_tel'] ?? '') ?>" placeholder="Cth: 0123456789" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Alamat Kediaman / Surat-menyurat <span class="text-danger">*</span></label>
                            <textarea name="alamat" class="form-control" rows="3" placeholder="Masukkan alamat lengkap kediaman anda" required><?= htmlspecialchars($peniaga['alamat'] ?? '') ?></textarea>
                            <div class="form-text" style="font-size:0.78rem;">Alamat ini akan digunakan secara automatik dalam borang permohonan petak.</div>
                        </div>

                        <button type="submit" class="btn btn-mpm">
                            <i class="bi bi-save me-1"></i> Simpan Maklumat Profil
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. KESELAMATAN & UBAH KATA LALUAN -->
            <div class="col-lg-6">
                <div class="profile-card h-100">
                    <h3 class="fw-bold mb-1" style="color:#0f172a; font-size:1.35rem;">Keselamatan</h3>
                    <p class="text-muted small mb-4">Pastikan akaun anda dilindungi dengan kata laluan yang kukuh.</p>

                    <form method="POST" action="profil.php" id="changePasswordForm">
                        <input type="hidden" name="action" value="change_password">

                        <?php if (!empty($peniaga['password']) && empty($peniaga['google_id'])): ?>
                            <div class="mb-3">
                                <label class="form-label" for="currentPassword">Kata Laluan Semasa <span class="text-danger">*</span></label>
                                <div class="pw-input-wrapper">
                                    <input type="password" id="currentPassword" name="current_password" class="form-control" placeholder="Masukkan kata laluan semasa" required>
                                    <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('currentPassword', this)" title="Papar/Sembunyi Kata Laluan">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <div class="d-flex align-items-center mb-1 position-relative">
                                <label class="form-label mb-0" for="newPassword">Kata Laluan Baru <span class="text-danger">*</span></label>
                                <button type="button" class="info-badge-btn" id="pwInfoBtn" onclick="toggleRequirementsPopover(event)">
                                    <i class="bi bi-info"></i>
                                </button>

                                <!-- Floating Requirements Popover -->
                                <div class="pw-requirements-popover" id="pwRequirementsPopover">
                                    <div class="pw-req-title">Syarat Kata Laluan:</div>
                                    <ul class="pw-req-list">
                                        <li class="pw-req-item" id="req-length">
                                            <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                            <span>Sekurang-kurangnya 8 aksara</span>
                                        </li>
                                        <li class="pw-req-item" id="req-case">
                                            <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                            <span>Mengandungi huruf besar &amp; kecil</span>
                                        </li>
                                        <li class="pw-req-item" id="req-number">
                                            <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                            <span>Mengandungi sekurang-kurangnya 1 nombor</span>
                                        </li>
                                        <li class="pw-req-item" id="req-symbol">
                                            <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                            <span>Mengandungi 1 simbol khas (e.g. @, #, $, !)</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <div class="pw-input-wrapper">
                                <input type="password" id="newPassword" name="new_password" class="form-control" placeholder="Min 8 aksara" required minlength="8" autocomplete="new-password">
                                <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('newPassword', this)" title="Papar/Sembunyi Kata Laluan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                            <!-- Password Strength Meter -->
                            <div class="pw-strength-track">
                                <div class="pw-strength-bar" id="strengthBar"></div>
                            </div>
                            <div class="pw-strength-label" id="strengthText">
                                Kekuatan Kata Laluan: <span class="text-muted">Belum diisi</span>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label" for="confirmPassword">Sahkan Kata Laluan Baru <span class="text-danger">*</span></label>
                            <div class="pw-input-wrapper">
                                <input type="password" id="confirmPassword" name="confirm_password" class="form-control" placeholder="Ulang kata laluan baru" required minlength="8" autocomplete="new-password">
                                <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('confirmPassword', this)" title="Papar/Sembunyi Kata Laluan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div id="matchFeedback" class="small mt-1" style="min-height: 18px;"></div>
                        </div>

                        <button type="submit" class="btn btn-mpm w-100 py-2">
                            <i class="bi bi-key me-1"></i> Kemaskini Kata Laluan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- 3. ZON BAHAYA / PERMOHONAN PADAM AKAUN -->
        <div class="row mt-4" id="zonBahaya">
            <div class="col-12">
                <div class="profile-card border border-danger-subtle" style="background: #fffdfd;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <div class="form-section-title text-danger mb-1" style="font-size: 16px;">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i> Pengurusan Akaun (Zon Bahaya)
                            </div>
                            <div class="form-section-subtitle mb-0">
                                Sekiranya anda tidak lagi ingin menggunakan portal ini, anda boleh menghantar permohonan kepada pihak Super Admin untuk memadamkan akaun anda secara kekal.
                            </div>
                        </div>

                        <div>
                            <?php if (!empty($peniaga['mohon_padam'])): ?>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-danger p-2 fs-6">
                                        <i class="bi bi-hourglass-split me-1"></i> Menunggu Tindakan Super Admin
                                    </span>
                                    <form method="POST" onsubmit="return confirm('Adakah anda pasti mahu membatalkan permohonan padam akaun ini?');">
                                        <input type="hidden" name="action" value="cancel_delete_account">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-x-circle me-1"></i> Batalkan Permohonan
                                        </button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-danger btn-sm fw-bold px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalRequestDelete">
                                    <i class="bi bi-trash3-fill me-1"></i> Mohon Padam Akaun
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($peniaga['mohon_padam'])): ?>
                        <div class="mt-3 p-3 rounded bg-danger-subtle border border-danger-subtle text-danger" style="font-size: 13.5px;">
                            <i class="bi bi-info-circle-fill me-1"></i>
                            Permohonan pemadaman akaun telah dihantar pada <strong><?= !empty($peniaga['tarikh_mohon_padam']) ? date('d/m/Y h:i A', strtotime($peniaga['tarikh_mohon_padam'])) : '-' ?></strong>.
                            <?php if (!empty($peniaga['sebab_padam'])): ?>
                                <div class="mt-1">Sebab dinyatakan: <em>"<?= htmlspecialchars($peniaga['sebab_padam']) ?>"</em></div>
                            <?php endif; ?>
                            <div class="mt-1 small">Super Admin Majlis Perbandaran Muar akan menyemak dan memadamkan rekod akaun anda.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>

    <!-- MODAL PERMOHONAN PADAM AKAUN (PENIAGA) -->
    <div class="modal fade" id="modalRequestDelete" tabindex="-1" aria-labelledby="modalRequestDeleteLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold" id="modalRequestDeleteLabel">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> Permohonan Padam Akaun
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="request_delete_account">
                    <div class="modal-body p-4">
                        <p class="text-secondary" style="font-size: 0.95rem; line-height: 1.5;">
                            Adakah anda pasti mahu memohon pemadaman akaun peniaga anda? Permohonan ini akan dihantar kepada <strong>Super Admin MPM</strong> untuk dipadamkan daripada pangkalan data.
                        </p>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small">Nyatakan Sebab Permohonan (Pilihan):</label>
                            <textarea name="sebab_padam" class="form-control" rows="3" placeholder="Contoh: Sudah tidak berniaga lagi, tersilap maklumat pendaftaran, dsb."></textarea>
                        </div>

                        <div class="alert alert-warning small mb-0 d-flex align-items-start gap-2">
                            <i class="bi bi-info-circle-fill text-warning flex-shrink-0 mt-1"></i>
                            <span>Akaun anda tidak dipadam secara serta-merta, sebaliknya akan dipadamkan setelah disahkan oleh Super Admin. Anda masih boleh membatalkan permohonan ini selagi belum dipadam.</span>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-bold">
                            <i class="bi bi-send-fill me-1"></i> Hantar Permohonan Padam
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePeniagaDropdown(event) {
            if (event) event.stopPropagation();
            const menu = document.getElementById('peniagaDropdownMenu');
            if (menu) {
                menu.classList.toggle('show');
            }
        }

        document.addEventListener('click', function(event) {
            const menu = document.getElementById('peniagaDropdownMenu');
            const btn = document.getElementById('userMenuBtn');
            if (menu && menu.classList.contains('show')) {
                if (!btn || (!btn.contains(event.target) && !menu.contains(event.target))) {
                    menu.classList.remove('show');
                }
            }
        });

        // Toggle Password Visibility
        function togglePasswordVisibility(inputId, btn) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        }

        // Popover toggle & hover
        function toggleRequirementsPopover(e) {
            if (e) e.stopPropagation();
            const pop = document.getElementById('pwRequirementsPopover');
            if (pop) pop.classList.toggle('show');
        }

        // Interactive Password Requirement & Strength Checker
        const newPasswordInput = document.getElementById('newPassword');
        const confirmPasswordInput = document.getElementById('confirmPassword');
        const pwInfoBtn = document.getElementById('pwInfoBtn');
        const popover = document.getElementById('pwRequirementsPopover');

        // HOVER support on Info Button
        if (pwInfoBtn) {
            pwInfoBtn.addEventListener('mouseenter', function() {
                if (popover) popover.classList.add('show');
            });
            pwInfoBtn.addEventListener('mouseleave', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && document.activeElement !== newPasswordInput) {
                        popover.classList.remove('show');
                    }
                }, 100);
            });
        }

        if (popover) {
            popover.addEventListener('mouseenter', function() {
                popover.classList.add('show');
            });
            popover.addEventListener('mouseleave', function() {
                if (document.activeElement !== newPasswordInput) {
                    popover.classList.remove('show');
                }
            });
        }

        if (newPasswordInput) {
            newPasswordInput.addEventListener('focus', function() {
                if (popover) popover.classList.add('show');
            });

            newPasswordInput.addEventListener('blur', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && (!pwInfoBtn || !pwInfoBtn.matches(':hover'))) {
                        popover.classList.remove('show');
                    }
                }, 150);
            });

            newPasswordInput.addEventListener('input', function() {
                const val = this.value;
                const reqLength = val.length >= 8;
                const reqCase = /[A-Z]/.test(val) && /[a-z]/.test(val);
                const reqNumber = /[0-9]/.test(val);
                const reqSymbol = /[^A-Za-z0-9]/.test(val);

                updateReqItem('req-length', reqLength);
                updateReqItem('req-case', reqCase);
                updateReqItem('req-number', reqNumber);
                updateReqItem('req-symbol', reqSymbol);

                let score = 0;
                if (reqLength) score++;
                if (reqCase) score++;
                if (reqNumber) score++;
                if (reqSymbol) score++;

                const bar = document.getElementById('strengthBar');
                const text = document.getElementById('strengthText');

                if (val.length === 0) {
                    bar.style.width = '0%';
                    bar.style.backgroundColor = '#e2e8f0';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span class="text-muted">Belum diisi</span>';
                } else if (score === 1) {
                    bar.style.width = '25%';
                    bar.style.backgroundColor = '#ef4444';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ef4444; font-weight:700;">Sangat Lemah</span>';
                } else if (score === 2) {
                    bar.style.width = '50%';
                    bar.style.backgroundColor = '#f97316';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#f97316; font-weight:700;">Lemah</span>';
                } else if (score === 3) {
                    bar.style.width = '75%';
                    bar.style.backgroundColor = '#eab308';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ca8a04; font-weight:700;">Sederhana</span>';
                } else {
                    bar.style.width = '100%';
                    bar.style.backgroundColor = '#10b981';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#10b981; font-weight:700;">Kuat</span>';
                }

                checkPasswordMatch();
            });
        }

        function updateReqItem(elementId, isValid) {
            const el = document.getElementById(elementId);
            if (!el) return;
            if (isValid) {
                el.classList.add('valid');
                const icon = el.querySelector('.req-icon i');
                if (icon) icon.className = 'bi bi-check-lg';
            } else {
                el.classList.remove('valid');
                const icon = el.querySelector('.req-icon i');
                if (icon) icon.className = 'bi bi-check-lg';
            }
        }

        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }

        function checkPasswordMatch() {
            if (!newPasswordInput || !confirmPasswordInput) return;
            const p1 = newPasswordInput.value;
            const p2 = confirmPasswordInput.value;
            const feedback = document.getElementById('matchFeedback');
            if (!feedback) return;

            if (p2.length === 0) {
                feedback.innerHTML = '';
                return;
            }
            if (p1 === p2) {
                feedback.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Kata laluan sepadan</span>';
            } else {
                feedback.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i>Kata laluan tidak sepadan</span>';
            }
        }

        // Close popover when clicking outside
        document.addEventListener('click', function(e) {
            if (popover && popover.classList.contains('show')) {
                const btn = document.getElementById('pwInfoBtn');
                if (newPasswordInput && !newPasswordInput.contains(e.target) && !popover.contains(e.target) && (!btn || !btn.contains(e.target))) {
                    popover.classList.remove('show');
                }
            }
        });

        // Form submit validation
        const changePasswordForm = document.getElementById('changePasswordForm');
        if (changePasswordForm) {
            changePasswordForm.addEventListener('submit', function(e) {
                const p1 = newPasswordInput ? newPasswordInput.value : '';
                const p2 = confirmPasswordInput ? confirmPasswordInput.value : '';

                const reqLength = p1.length >= 8;
                const reqCase = /[A-Z]/.test(p1) && /[a-z]/.test(p1);
                const reqNumber = /[0-9]/.test(p1);
                const reqSymbol = /[^A-Za-z0-9]/.test(p1);

                if (!reqLength || !reqCase || !reqNumber || !reqSymbol) {
                    e.preventDefault();
                    if (popover) popover.classList.add('show');
                    alert('Sila pastikan kata laluan baharu anda memenuhi semua 4 syarat keselamatan yang ditetapkan.');
                    if (newPasswordInput) newPasswordInput.focus();
                    return false;
                }

                if (p1 !== p2) {
                    e.preventDefault();
                    alert('Kata laluan baharu dan pengesahan kata laluan tidak sepadan.');
                    if (confirmPasswordInput) confirmPasswordInput.focus();
                    return false;
                }
            });
        }
        // Filter No KP (12 digits only)
        const profileNoKp = document.getElementById('profile_no_kp');
        if (profileNoKp) {
            profileNoKp.addEventListener('input', function() {
                this.value = this.value.replace(/\D/g, '').slice(0, 12);
            });
            profileNoKp.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                this.value = text.replace(/\D/g, '').slice(0, 12);
            });
        }
    </script>
</body>
</html>
