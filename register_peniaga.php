<?php
// register_peniaga.php - Pendaftaran Akaun Peniaga Sistem Bazar Ramadan MPM
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

enforceMaintenanceMode($conn, 'maintenance.php');

// Redirect jika sudah log masuk
if (isset($_SESSION['user_peranan'])) {
    if ($_SESSION['user_peranan'] === 'Super Admin') {
        header('Location: superadmin/dashboard.php');
        exit;
    } elseif ($_SESSION['user_peranan'] === 'Peniaga') {
        header('Location: peniaga/dashboard.php');
        exit;
    } else {
        header('Location: admin/dashboard.php');
        exit;
    }
}

if (isset($_SESSION['user_id']) || isset($_SESSION['peniaga_id'])) {
    header('Location: peniaga/dashboard.php');
    exit;
}

$error = '';
$success = '';

$nama = '';
$username = '';
$email = '';
$no_tel = '';
$no_kp = '';
$poskod = '';
$senaraiPoskodMuar = getPoskodDaerahMuar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $error = 'Token keselamatan (CSRF) tidak sah. Sila muat semula halaman dan cuba lagi.';
    } else {
    $nama             = trim($_POST['nama'] ?? '');
    $username         = trim($_POST['username'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $no_tel           = trim($_POST['no_tel'] ?? '');
    $raw_no_kp        = trim($_POST['no_kp'] ?? '');
    $digits_no_kp     = preg_replace('/\D/', '', $raw_no_kp);
    $no_kp            = formatNoKp($digits_no_kp);
    $poskod           = trim($_POST['poskod'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validasi borang
    if (empty($nama) || empty($username) || empty($email) || empty($no_tel) || empty($digits_no_kp) || empty($poskod) || empty($password)) {
        $error = 'Sila lengkapkan semua ruangan yang diperlukan.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format alamat e-mel tidak sah.';
    } elseif (strlen($digits_no_kp) !== 12 || !preg_match('/^\d{6}-\d{2}-\d{4}$/', $no_kp)) {
        $error = 'Format No. Kad Pengenalan tidak sah. Sila gunakan format XXXXXX-XX-XXXX (12 digit nombor).';
    } elseif (!isJohorIc($no_kp)) {
        $error = 'Maaf, pendaftaran peniaga Bazar Ramadan MPM hanya terbuka kepada pemegang No. Kad Pengenalan kod negeri Johor (01, 21, 22, 23, 24) sahaja.';
    } elseif (!isPoskodMuar($poskod)) {
        $error = 'Maaf, pendaftaran peniaga Bazar Ramadan MPM hanya terbuka kepada pemohon berposkod Daerah Muar sahaja.';
    } elseif (strlen($username) < 4) {
        $error = 'Username mestilah sekurang-kurangnya 4 aksara.';
    } elseif (strlen($password) < 6) {
        $error = 'Kata laluan mestilah sekurang-kurangnya 6 aksara.';
    } elseif ($password !== $confirm_password) {
        $error = 'Pengesahan kata laluan tidak sepadan.';
    } else {
        // Semak keunikan username, e-mel dan No. Kad Pengenalan dalam jadual peniaga
        $checkStmt = $conn->prepare("
            SELECT id_peniaga, username, email, no_kp 
            FROM peniaga 
            WHERE username = ? OR email = ? OR (REPLACE(REPLACE(TRIM(COALESCE(no_kp, '')), '-', ''), ' ', '') = ? AND no_kp != '')
            LIMIT 1
        ");
        $checkStmt->bind_param("sss", $username, $email, $digits_no_kp);
        $checkStmt->execute();
        $checkRes = $checkStmt->get_result();

        if ($checkRes && $checkRes->num_rows > 0) {
            $existing = $checkRes->fetch_assoc();
            $existingCleanIc = preg_replace('/\D/', '', (string)($existing['no_kp'] ?? ''));
            if (strtolower($existing['username']) === strtolower($username)) {
                $error = 'Username ini telah digunakan. Sila pilih username lain.';
            } elseif (!empty($existingCleanIc) && $existingCleanIc === $digits_no_kp) {
                $error = 'No. Kad Pengenalan ini telah didaftarkan. Sila log masuk menggunakan akaun sedia ada.';
            } else {
                $error = 'Alamat e-mel ini telah didaftarkan. Sila log masuk atau gunakan e-mel lain.';
            }
            $checkStmt->close();
        } else {
            $checkStmt->close();

            // Hash password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // Masukkan rekod peniaga baru beserta No. KP (XXXXXX-01-XXXX) & Poskod Daerah Muar
            $insertStmt = $conn->prepare("
                INSERT INTO peniaga (username, password, nama, no_kp, no_tel, email, poskod)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->bind_param("sssssss", $username, $hashedPassword, $nama, $no_kp, $no_tel, $email, $poskod);

            if ($insertStmt->execute()) {
                $newId = $insertStmt->insert_id;
                $insertStmt->close();

                // Cipta sesi log masuk automatik
                session_unset();
                session_regenerate_id(true);
                initTabSessionToken();
                $_SESSION['account_type']     = 'peniaga';
                $_SESSION['last_activity']    = time();
                $_SESSION['peniaga_id']       = $newId;
                $_SESSION['peniaga_username'] = $username;
                $_SESSION['peniaga_nama']     = $nama;
                $_SESSION['peniaga_no_kp']    = $no_kp;
                $_SESSION['user_no_kp']       = $no_kp;
                $_SESSION['peniaga_tel']      = $no_tel;
                $_SESSION['peniaga_alamat']   = '';
                $_SESSION['peniaga_poskod']   = $poskod;
                $_SESSION['user_nama']        = $nama;
                $_SESSION['user_emel']        = $email;
                $_SESSION['peranan']          = 'Peniaga';
                $_SESSION['user_peranan']     = 'Peniaga';

                header('Location: peniaga/dashboard.php?welcome=1');
                exit;
            } else {
                $error = safeErrorMessage('Ralat pendaftaran. Sila cuba semula.', $conn->error);
                $insertStmt->close();
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akaun Peniaga - SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        body.login-body {
            min-height: 100vh;
            height: 100vh;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif;
            background: #ffffff !important;
            overflow: hidden;
        }

        .login-split-container {
            display: flex;
            min-height: 100vh;
            height: 100vh;
            width: 100%;
            overflow: hidden;
        }

        /* BAHAGIAN KIRI (VISUAL GAMBAR & BRANDING) */
        .login-visual-side {
            flex: 1 1 auto;
            min-width: 0;
            height: 100vh;
            position: relative;
            background: url('assets/images/login.jpg') no-repeat center center / cover;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 3rem;
            box-sizing: border-box;
            overflow: hidden;
        }

        .login-visual-side::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(6, 78, 59, 0.88) 0%, rgba(15, 23, 42, 0.85) 60%, rgba(15, 23, 42, 0.95) 100%);
            z-index: 1;
        }

        .visual-top-brand {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .visual-top-brand img {
            height: 52px;
            width: auto;
            filter: drop-shadow(0 4px 10px rgba(0,0,0,0.3));
        }

        .visual-brand-text h3 {
            margin: 0;
            color: #ffffff;
            font-weight: 800;
            font-size: 1.35rem;
            letter-spacing: 0.5px;
        }

        .visual-brand-text p {
            margin: 0;
            color: #a7f3d0;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        .visual-overlay-content {
            position: relative;
            z-index: 2;
            color: #ffffff;
            max-width: 580px;
        }

        .visual-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(52, 211, 153, 0.4);
            color: #6ee7b7;
            padding: 6px 14px;
            border-radius: 9999px;
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 1.2rem;
            backdrop-filter: blur(8px);
        }

        .visual-title {
            font-size: 2.4rem;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 1rem;
            color: #ffffff;
        }

        .visual-title span {
            color: #34d399;
        }

        .visual-subtitle {
            font-size: 1.05rem;
            color: #cbd5e1;
            line-height: 1.65;
            margin-bottom: 1.8rem;
        }

        .visual-features-list {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 1.5rem;
        }

        .visual-feature-item {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 0.85rem;
            color: #e2e8f0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .visual-feature-item i {
            color: #34d399;
            font-size: 1.1rem;
        }

        .visual-footer-info {
            position: relative;
            z-index: 2;
            color: #94a3b8;
            font-size: 0.82rem;
            border-top: 1px solid rgba(255, 255, 255, 0.15);
            padding-top: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* BAHAGIAN KANAN (SPLIT SIZE 540px SAMA SEPERTI LOGIN PENIAGA & STAF) */
        .login-form-side {
            flex: 0 0 540px;
            width: 540px;
            min-width: 540px;
            max-width: 540px;
            height: 100vh;
            max-height: 100vh;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            padding: 2.2rem 2.6rem;
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            box-shadow: -10px 0 35px rgba(0, 0, 0, 0.05);
            overflow-y: auto;
        }

        .login-form-side::-webkit-scrollbar {
            width: 6px;
        }
        .login-form-side::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        .login-form-side::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        .login-box {
            width: 100%;
            max-width: 440px;
            margin: 0 auto;
            padding: 1rem 0 2rem 0;
            box-sizing: border-box;
        }

        .side-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 1.2rem;
            text-decoration: none;
        }

        .side-brand img {
            height: 52px;
            width: auto;
            margin-bottom: 0.4rem;
            display: block;
        }

        .side-brand-title {
            font-size: 1.3rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.3px;
        }

        .side-brand-title span {
            color: #00897b;
        }

        .side-brand-sub {
            font-size: 0.74rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-top: 2px;
        }
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .badge-portal {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            background: #e6f4f2;
            color: #00897b;
            font-size: 0.78rem;
            font-weight: 700;
            border-radius: 20px;
            margin-bottom: 0.8rem;
        }

        .page-heading {
            text-align: center;
            margin-bottom: 1.5rem;
        }

        .page-heading h2 {
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 0.4rem 0;
            letter-spacing: -0.02em;
        }

        .page-heading p {
            font-size: 0.88rem;
            color: #64748b;
            margin: 0;
            line-height: 1.45;
        }

        .auth-form-group {
            margin-bottom: 0.95rem;
        }

        .auth-label {
            display: block;
            font-size: 0.82rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.35rem;
        }

        .auth-input-wrap {
            position: relative;
        }

        .auth-input {
            width: 100%;
            padding: 0.72rem 1rem;
            font-size: 0.9rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            color: #1e293b;
            box-sizing: border-box;
            transition: all 0.2s;
        }

        .auth-input:focus {
            outline: none;
            border-color: #00897b;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(0, 137, 123, 0.15);
        }

        .toggle-pw {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            font-size: 1.1rem;
            padding: 0;
        }

        .login-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 0.8rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
            margin-top: 0.5rem;
        }

        .login-btn:hover {
            background: #00796b;
            transform: translateY(-1px);
        }

        .divider-text {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1.1rem 0;
            color: #94a3b8;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.05em;
        }

        .divider-text::before,
        .divider-text::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e2e8f0;
        }

        .divider-text span {
            padding: 0 10px;
        }

        .alert-error {
            width: 100%;
            box-sizing: border-box;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            padding: 0.65rem 0.9rem;
            border-radius: 10px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-links {
            margin-top: 1.5rem;
            text-align: center;
            font-size: 0.85rem;
            color: #64748b;
        }

        .footer-links p {
            margin: 0 0 0.5rem 0;
            font-size: 0.85rem;
            line-height: 1.5;
        }

        .footer-links a {
            color: #00897b;
            text-decoration: none;
            font-weight: 700;
        }

        .footer-links a:hover {
            text-decoration: underline;
        }

        @media (max-width: 900px) {
            body.login-body {
                overflow: auto;
                height: auto;
            }
            .login-split-container {
                height: auto;
                min-height: 100vh;
                overflow: visible;
            }
            .login-visual-side {
                display: none;
            }
            .login-form-side {
                flex: 1 1 100%;
                width: 100%;
                min-width: 100%;
                max-width: 100%;
                height: auto;
                min-height: 100vh;
                overflow-y: visible;
                padding: 2.5rem 1.5rem;
            }
        }
    </style>
</head>

<body class="login-body">
    <div class="login-split-container">
        <!-- Visual Side (Kiri) -->
        <div class="login-visual-side">
            <div class="visual-top-brand">
                <img src="assets/images/logo.png" alt="Logo MPM" onerror="this.src='logo.png'">
                <div class="visual-brand-text">
                    <h3>MAJLIS PERBANDARAN MUAR</h3>
                    <p>Sistem Permohonan Bazar Ramadan</p>
                </div>
            </div>

            <div class="visual-overlay-content">
                <div class="visual-badge">
                    <i class="bi bi-patch-check-fill"></i> Portal Rasmi Peniaga
                </div>
                <h1 class="visual-title">
                    SMART BAZAR<span>@MUAR</span>
                </h1>
                <p class="visual-subtitle">
                    Sistem Permohonan &amp; Pendaftaran Peniaga Bazar Ramadan anjuran Majlis Perbandaran Muar.
                </p>

                <div class="visual-features-list">
                    <div class="visual-feature-item">
                        <i class="bi bi-lightning-charge-fill"></i>
                        <span>Permohonan Pantas Atas Talian</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-envelope-check-fill"></i>
                        <span>Notifikasi E-mel Automatik</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-shield-check"></i>
                        <span>Log Masuk Akaun Selamat</span>
                    </div>
                </div>
            </div>

            <div class="visual-footer-info">
                <span>
                    <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: inherit; text-decoration: none;" title="Buka Google Maps">
                        <i class="bi bi-geo-alt-fill me-1"></i> Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta'zim
                    </a>
                </span>
                <span>&copy; <?= date('Y') ?> Majlis Perbandaran Muar</span>
            </div>
        </div>

        <!-- Form Side (Kanan - 540px) -->
        <div class="login-form-side">
            <div class="login-box">
                <a href="index.php" class="side-brand">
                    <img src="assets/images/logo.png" alt="MPM Logo" onerror="this.src='logo.png'">
                    <span class="side-brand-title">SMART BAZAR<span>@MUAR</span></span>
                    <span class="side-brand-sub">Majlis Perbandaran Muar</span>
                </a>

                <div class="page-heading">
                    <div class="badge-portal">
                        <i class="bi bi-person-plus-fill"></i> Pendaftaran Baharu
                    </div>
                    <h2>Daftar Akaun Peniaga</h2>
                    <p>Sila lengkapkan maklumat di bawah untuk mencipta akaun peniaga anda.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Borang Pendaftaran Peniaga -->
                <form method="POST" action="register_peniaga.php" id="registerPeniagaForm">
                    <?= csrfField() ?>
                    <div class="auth-form-group">
                        <label class="auth-label" for="nama">Nama Penuh <span style="color:#ef4444;">*</span></label>
                        <div class="auth-input-wrap">
                            <input type="text" id="nama" name="nama" class="auth-input" placeholder="cth: Ahmad bin Abdullah" required value="<?= htmlspecialchars($nama) ?>">
                        </div>
                    </div>

                    <div class="row" style="display:flex; gap:10px;">
                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="no_kp">No. Kad Pengenalan <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="text" id="no_kp" name="no_kp" class="auth-input" placeholder="cth: 950101-01-5555" maxlength="14" minlength="14" pattern="[0-9]{6}-(01|21|22|23|24)-[0-9]{4}" inputmode="numeric" required value="<?= htmlspecialchars($no_kp) ?>" title="Format XXXXXX-XX-XXXX (hanya kod negeri Johor: 01, 21, 22, 23, 24)">
                            </div>
                            <small style="display:block; margin-top:4px; font-size:0.74rem; color:#64748b;">Format: <strong>XXXXXX-XX-XXXX</strong> (Kod Johor: 01, 21, 22, 23, 24)</small>
                        </div>

                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="poskod">Poskod Daerah Muar <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <select id="poskod" name="poskod" class="auth-input" required style="cursor:pointer;">
                                    <option value="">-- Pilih Poskod Muar --</option>
                                    <?php foreach ($senaraiPoskodMuar as $kod => $labelKod): ?>
                                        <option value="<?= htmlspecialchars($kod) ?>" <?= ($poskod === (string)$kod) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($labelKod) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <small style="display:block; margin-top:4px; font-size:0.74rem; color:#64748b;">Hanya poskod Daerah Muar dibenarkan</small>
                        </div>
                    </div>

                    <div class="row" style="display:flex; gap:10px;">
                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="username">Username <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="text" id="username" name="username" class="auth-input" placeholder="cth: ahmadpeniaga" required value="<?= htmlspecialchars($username) ?>">
                            </div>
                        </div>

                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="no_tel">No. Telefon <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="tel" id="no_tel" name="no_tel" class="auth-input" placeholder="cth: 0123456789" required value="<?= htmlspecialchars($no_tel) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="auth-form-group">
                        <label class="auth-label" for="email">Alamat E-mel <span style="color:#ef4444;">*</span></label>
                        <div class="auth-input-wrap">
                            <input type="email" id="email" name="email" class="auth-input" placeholder="cth: ahmad@gmail.com" required value="<?= htmlspecialchars($email) ?>">
                        </div>
                    </div>

                    <div class="row" style="display:flex; gap:10px;">
                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="password">Kata Laluan</label>
                            <div class="auth-input-wrap">
                                <input type="password" id="password" name="password" class="auth-input" placeholder="Min. 6 aksara" required autocomplete="new-password">
                                <button type="button" class="toggle-pw" onclick="togglePasswordVisibility('password', this)" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="confirm_password">Sahkan Kata Laluan</label>
                            <div class="auth-input-wrap">
                                <input type="password" id="confirm_password" name="confirm_password" class="auth-input" placeholder="Ulang kata laluan" required autocomplete="new-password">
                                <button type="button" class="toggle-pw" onclick="togglePasswordVisibility('confirm_password', this)" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="login-btn">
                        <i class="bi bi-person-check-fill"></i> Cipta Akaun Peniaga
                    </button>
                </form>

                <div class="footer-links">
                    <p>Sudah mempunyai akaun peniaga? <a href="login_peniaga.php">Log Masuk di sini</a></p>
                    <p style="margin-top:0.6rem;"><a href="index.php"><i class="bi bi-arrow-left"></i> Kembali ke Halaman Utama</a></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePasswordVisibility(fieldId, btn) {
            const input = document.getElementById(fieldId);
            const icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        }

        // Auto-format No. Kad Pengenalan ke XXXXXX-XX-XXXX & semak kod 01
        const regNoKp = document.getElementById('no_kp');
        if (regNoKp) {
            const formatIcValue = (val) => {
                const digits = String(val || '').replace(/\D/g, '').slice(0, 12);
                if (digits.length > 8) {
                    return digits.slice(0, 6) + '-' + digits.slice(6, 8) + '-' + digits.slice(8);
                }
                if (digits.length > 6) {
                    return digits.slice(0, 6) + '-' + digits.slice(6);
                }
                return digits;
            };
            regNoKp.value = formatIcValue(regNoKp.value);
            regNoKp.addEventListener('input', function() {
                this.value = formatIcValue(this.value);
            });
            regNoKp.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                this.value = formatIcValue(text);
            });
        }

        const regForm = document.getElementById('registerPeniagaForm');
        if (regForm && regNoKp) {
            regForm.addEventListener('submit', function(e) {
                const icVal = regNoKp.value.trim();
                if (!/^\d{6}-(01|21|22|23|24)-\d{4}$/.test(icVal)) {
                    e.preventDefault();
                    alert('Pendaftaran hanya dibenarkan untuk pemegang No. Kad Pengenalan kod negeri Johor (01, 21, 22, 23, 24) sahaja.');
                    regNoKp.focus();
                    return false;
                }
            });
        }
    </script>
</body>

</html>
