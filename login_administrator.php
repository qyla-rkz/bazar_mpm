<?php
// login_administrator.php - Log Masuk Sistem Bazar Ramadan MPM
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in as Staf, Ketua Jabatan, or Super Admin
if (isset($_SESSION['user_id']) && in_array($_SESSION['user_peranan'] ?? '', ['Staf', 'Ketua Jabatan', 'Admin', 'Super Admin'], true)) {
    $loggedRole = $_SESSION['user_peranan'] ?? '';
    if ($loggedRole === 'Super Admin') {
        header('Location: superadmin/dashboard.php');
        exit;
    } elseif ($loggedRole === 'Ketua Jabatan') {
        header('Location: ketua_jabatan/dashboard.php');
        exit;
    } else {
        header('Location: admin/dashboard.php');
        exit;
    }
}

$error = '';
$success = '';
if (isset($_GET['timeout']) && $_GET['timeout'] === '1') {
    $error = 'Sesi anda telah tamat tempoh atas faktor keselamatan. Sila log masuk semula.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_staf = trim($_POST['id_staf'] ?? '');
    $kata_laluan = $_POST['kata_laluan'] ?? '';

    if (!verifyCsrfToken()) {
        $error = 'Sesi borang tidak sah atau telah tamat tempoh. Sila cuba lagi.';
    } elseif (empty($id_staf) || empty($kata_laluan)) {
        $error = 'Sila masukkan ID Staf dan kata laluan.';
    } else {
        $rate = checkLoginRateLimit($conn, $id_staf, 'admin', 5, 15);
        if ($rate['blocked']) {
            $error = 'Terlalu banyak percubaan log masuk yang gagal. Sila cuba lagi selepas ' . $rate['remaining_minutes'] . ' minit.';
            logAuditActivity($conn, 'LOGIN_STAF_DISEKAT', 'Had percubaan log masuk staf dicapai untuk: ' . $id_staf, null, [
                'user_identifier' => $id_staf,
                'user_nama' => $id_staf,
                'peranan' => 'Tetamu'
            ]);
        } else {
            $stmt = $conn->prepare("
                SELECT
                    id_pengguna,
                    id_staf,
                    nama,
                    jawatan,
                    emel,
                    kata_laluan,
                    id_jabatan,
                    peranan,
                    status
                FROM pengguna
                WHERE LOWER(id_staf) = LOWER(?) OR LOWER(emel) = LOWER(?)
                LIMIT 1
            ");
            $stmt->bind_param("ss", $id_staf, $id_staf);
            $stmt->execute();
            $res = $stmt->get_result();
            $user = ($res && $res->num_rows === 1) ? $res->fetch_assoc() : null;
            $stmt->close();

            $valid = ($user && password_verify($kata_laluan, $user['kata_laluan']));

            if ($user && $valid) {
                if ($user['status'] !== 'Aktif') {
                    recordFailedLogin($conn, $id_staf, 'admin');
                    $error = 'Akaun anda telah dinyahaktifkan. Sila hubungi pihak staf pentadbiran MPM.';
                    logAuditActivity($conn, 'LOGIN_STAF_GAGAL', 'Cubaan log masuk akaun tidak aktif: ' . $user['id_staf'], $user['id_pengguna'], [
                        'user_id' => $user['id_pengguna'],
                        'user_identifier' => $user['id_staf'],
                        'user_nama' => $user['nama'],
                        'peranan' => $user['peranan']
                    ]);
                } else {
                    clearFailedLogins($conn, $id_staf, 'admin');
                    session_unset();
                    session_regenerate_id(true);
                    initTabSessionToken();
                    $_SESSION['account_type'] = 'staff';
                    $_SESSION['last_activity'] = time();

                    $_SESSION['user_id']      = $user['id_pengguna'];
                    $_SESSION['id_staf']      = $user['id_staf'];
                    $_SESSION['user_staf']    = $user['id_staf'];
                    $_SESSION['user_nama']    = $user['nama'];
                    $_SESSION['nama']         = $user['nama'];
                    $_SESSION['user_jawatan'] = $user['jawatan'];
                    $_SESSION['jawatan']      = $user['jawatan'];
                    $_SESSION['user_emel']    = $user['emel'];
                    $_SESSION['emel']         = $user['emel'];
                    $_SESSION['user_jabatan'] = $user['id_jabatan'];
                    $_SESSION['user_peranan'] = $user['peranan'];
                    $_SESSION['peranan']      = $user['peranan'];
                    $_SESSION['user_status']  = $user['status'];

                    // Dapatkan nama jabatan
                    if (!empty($user['id_jabatan'])) {
                        $jStmt = $conn->prepare("SELECT nama_jabatan FROM jabatan WHERE id_jabatan = ? LIMIT 1");
                        $jStmt->bind_param("i", $user['id_jabatan']);
                        $jStmt->execute();
                        $jRes = $jStmt->get_result();
                        if ($jRow = $jRes->fetch_assoc()) {
                            $_SESSION['nama_jabatan'] = $jRow['nama_jabatan'];
                        }
                        $jStmt->close();
                    }

                    logAuditActivity($conn, 'LOGIN_STAF_BERJAYA', 'Log masuk berjaya (' . $user['peranan'] . ')', $user['id_pengguna']);

                    if ($user['peranan'] === 'Super Admin') {
                        header('Location: superadmin/dashboard.php');
                        exit;
                    } elseif ($user['peranan'] === 'Ketua Jabatan') {
                        header('Location: ketua_jabatan/dashboard.php');
                        exit;
                    } else {
                        header('Location: admin/dashboard.php');
                        exit;
                    }
                }
            } else {
                recordFailedLogin($conn, $id_staf, 'admin');
                $error = 'ID Staf / E-mel atau kata laluan tidak tepat.';
                logAuditActivity($conn, 'LOGIN_STAF_GAGAL', 'Cubaan log masuk gagal untuk: ' . $id_staf, null, [
                    'user_identifier' => $id_staf,
                    'user_nama' => $id_staf,
                    'peranan' => 'Tetamu'
                ]);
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
    <title>Log Masuk Staf - SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20">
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

        /* BAHAGIAN KANAN (SPLIT SIZE SAMA DENGAN PENIAGA: 540px) */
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
            justify-content: space-between;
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
            margin: auto 0;
            box-sizing: border-box;
        }

        .side-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 1.5rem;
            text-decoration: none;
        }

        .side-brand img {
            height: 52px;
            width: auto;
            margin-bottom: 0.4rem;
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
        }

        .auth-form-group {
            margin-bottom: 1.1rem;
        }

        .auth-label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 0.4rem;
        }

        .auth-input-wrap {
            position: relative;
        }

        .auth-input {
            width: 100%;
            padding: 0.8rem 1rem;
            font-size: 0.9rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            color: #1e293b;
            box-sizing: border-box;
            transition: all 0.2s;
            outline: none;
            font-family: inherit;
        }

        .auth-input:focus {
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
            display: flex;
            align-items: center;
        }

        .login-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 0.85rem 1.25rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.25s ease;
            box-shadow: 0 4px 14px rgba(0, 137, 123, 0.25);
            margin-top: 0.5rem;
        }

        .login-btn:hover {
            background: #00796b;
            transform: translateY(-1px);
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
            margin-bottom: 1.1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-links {
            margin-top: 1.4rem;
            text-align: center;
            font-size: 0.85rem;
            color: #64748b;
        }

        .footer-links p {
            margin: 0 0 0.4rem 0;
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

        @media (max-width: 992px) {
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
                padding: 2.2rem 1.5rem;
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
                    <p>Sistem Staf Bazar Ramadan</p>
                </div>
            </div>

            <div class="visual-overlay-content">
                <div class="visual-badge">
                    <i class="bi bi-shield-lock-fill"></i> Portal Staf Rasmi
                </div>
                <h1 class="visual-title">
                    SMART BAZAR<span>@MUAR</span>
                </h1>
                <p class="visual-subtitle">
                    Sistem Pengurusan &amp; Semakan Permohonan Permit Penjaja Bazar Ramadan bagi kegunaan Staf Majlis Perbandaran Muar.
                </p>

                <div class="visual-features-list">
                    <div class="visual-feature-item">
                        <i class="bi bi-sliders"></i>
                        <span>Kawalan Penuh Permohonan</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-file-earmark-check-fill"></i>
                        <span>Semakan Dokumen &amp; Sokongan</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-calendar2-check-fill"></i>
                        <span>Tetapan Cabutan Undi Petak</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-bar-chart-line-fill"></i>
                        <span>Laporan &amp; Statistik Masa Nyata</span>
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
                <a href="login_administrator.php" class="side-brand">
                    <img src="assets/images/logo.png" alt="MPM Logo" onerror="this.src='logo.png'">
                    <span class="side-brand-title">SMART BAZAR<span>@MUAR</span></span>
                    <span class="side-brand-sub">Majlis Perbandaran Muar</span>
                </a>

                <div class="page-heading" style="text-align: center; margin-bottom: 1.5rem;">
                    <div style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; background: #e6f4f2; color: #00897b; font-size: 0.78rem; font-weight: 700; border-radius: 20px; margin-bottom: 0.8rem;">
                        <i class="bi bi-shield-lock-fill"></i> Portal Staf
                    </div>
                    <h2 style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin: 0 0 0.4rem 0;">Log Masuk Staf</h2>
                    <p style="font-size: 0.85rem; color: #64748b; margin: 0; line-height: 1.5;">Untuk kegunaan Staf Majlis Perbandaran Muar.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Admin & Super Admin Credentials Form -->
                <form method="POST" action="login_administrator.php" id="loginForm">
                    <?= csrfField() ?>
                    <div class="auth-form-group">
                        <label class="auth-label" id="usernameLabel">ID Staf / E-mel Staf</label>
                        <div class="auth-input-wrap">
                            <input type="text" name="id_staf" class="auth-input" placeholder="cth: 10000" required autocomplete="username" value="<?= htmlspecialchars($_POST['id_staf'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="auth-form-group">
                        <label class="auth-label">Kata Laluan</label>
                        <div class="auth-input-wrap">
                            <input type="password" id="login_password" name="kata_laluan" class="auth-input" placeholder="Masukkan kata laluan" required autocomplete="current-password">
                            <button type="button" class="toggle-pw" onclick="togglePasswordVisibility()" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                <i class="bi bi-eye" id="pwIcon"></i>
                            </button>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:flex-end; margin-bottom:1.25rem;">
                        <a href="reset_password.php" style="font-size:0.8rem; color:#00897b; text-decoration:none; font-weight:600;">Lupa kata laluan?</a>
                    </div>

                    <button type="submit" class="login-btn">
                        <i class="bi bi-box-arrow-in-right"></i> Log Masuk Staf
                    </button>
                </form>

                <div class="footer-links">
                    <p>Adakah anda peniaga bazar? <a href="login_peniaga.php?step=login">Log Masuk Peniaga</a></p>
                    <p style="margin-top:0.6rem;"><a href="index.php"><i class="bi bi-arrow-left"></i> Kembali ke Halaman Utama</a></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePasswordVisibility() {
            const input = document.getElementById('login_password');
            const icon = document.getElementById('pwIcon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'bi bi-eye';
            }
        }
    </script>
</body>

</html>
