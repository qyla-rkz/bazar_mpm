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
            height: auto;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif;
            background: #ffffff !important;
            overflow-x: hidden;
            overflow-y: auto;
        }

        .login-split-container {
            display: flex;
            align-items: stretch;
            min-height: 100vh;
            height: auto;
            width: 100%;
            overflow-x: hidden;
        }

        /* BAHAGIAN KIRI (VISUAL GAMBAR & BRANDING) */
        .login-visual-side {
            flex: 1 1 auto;
            min-width: 0;
            min-height: 100vh;
            position: relative;
            background: url('assets/images/login.jpg') no-repeat center center / cover;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 1.25rem;
            padding: 2.5rem 2.75rem 1.85rem 2.75rem;
            box-sizing: border-box;
            overflow-x: hidden;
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

        .visual-bottom-section {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .visual-manual-wrap {
            display: flex;
            justify-content: flex-end;
        }

        .btn-user-manual {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 9px 16px;
            border-radius: 9px;
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(52, 211, 153, 0.45);
            color: #ecfdf5;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            backdrop-filter: blur(8px);
            transition: all 0.2s ease;
        }

        .btn-user-manual:hover {
            background: rgba(16, 185, 129, 0.35);
            color: #ffffff;
            transform: translateY(-1px);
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

        /* BAHAGIAN KANAN (SPLIT SIZE RESPONSIF SAMA DENGAN PENIAGA) */
        .login-form-side {
            flex: 0 0 clamp(420px, 42vw, 540px);
            width: clamp(420px, 42vw, 540px);
            min-width: 0;
            max-width: 540px;
            min-height: 100vh;
            height: auto;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 2rem 2.2rem;
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            box-shadow: -10px 0 35px rgba(0, 0, 0, 0.05);
            overflow-y: visible;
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

        /* Modal Lupa Kata Laluan */
        .forgot-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            box-sizing: border-box;
        }

        .forgot-modal-backdrop {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(4px);
        }

        .forgot-modal-dialog {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 440px;
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.18);
            padding: 1.8rem;
            box-sizing: border-box;
            border: 1px solid #e2e8f0;
            animation: modalFadeIn 0.22s ease-out;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }

        .forgot-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.2rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .btn-step-next {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            flex: 1;
            padding: 0.75rem 1.1rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 700;
            font-family: inherit;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.22);
        }

        .btn-step-next:hover:not(:disabled) {
            background: #00796b;
            transform: translateY(-1px);
        }

        .btn-step-next:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .btn-step-prev {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 0.75rem 1rem;
            background: #ffffff;
            color: #475569;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-step-prev:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #1e293b;
        }

        .modal-spinner {
            width: 14px;
            height: 14px;
            border: 2px solid rgba(255, 255, 255, 0.4);
            border-top-color: #ffffff;
            border-radius: 50%;
            display: inline-block;
            animation: modalSpin 0.7s linear infinite;
        }

        @keyframes modalSpin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 1200px) {
            .login-visual-side {
                padding: 1.75rem 1.75rem 1.5rem 1.75rem;
            }
            .visual-title {
                font-size: 2rem;
            }
            .visual-footer-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
            .login-form-side {
                padding: 1.5rem 1.6rem;
            }
        }

        @media (max-width: 992px) {
            body.login-body {
                overflow-y: auto;
                height: auto;
            }
            .login-split-container {
                flex-direction: column;
                height: auto;
                min-height: 100vh;
                overflow: visible;
            }
            .login-visual-side {
                display: flex;
                flex: 0 0 auto;
                width: 100%;
                min-height: auto;
                height: auto;
                padding: 1.75rem 1.5rem 1.5rem 1.5rem;
                gap: 1.15rem;
            }
            .visual-overlay-content {
                max-width: 100%;
            }
            .visual-manual-wrap {
                justify-content: flex-start;
            }
            .login-form-side {
                flex: 1 1 auto;
                width: 100%;
                min-width: 100%;
                max-width: 100%;
                height: auto;
                min-height: auto;
                overflow-y: visible;
                box-shadow: 0 -8px 28px rgba(0, 0, 0, 0.08);
                padding: 1.75rem 1.5rem 2.25rem 1.5rem;
            }
            .login-box {
                max-width: 540px;
                margin: 0 auto;
            }
        }

        @media (max-width: 576px) {
            .login-visual-side {
                padding: 1.35rem 1rem 1.25rem 1rem;
                gap: 1rem;
            }
            .visual-top-brand {
                gap: 10px;
            }
            .visual-top-brand img {
                height: 40px;
            }
            .visual-brand-text h3 {
                font-size: 1.05rem;
            }
            .visual-brand-text p {
                font-size: 0.72rem;
            }
            .visual-badge {
                font-size: 0.75rem;
                padding: 5px 12px;
                margin-bottom: 0.75rem;
            }
            .visual-title {
                font-size: 1.7rem;
                margin-bottom: 0.65rem;
            }
            .visual-subtitle {
                font-size: 0.88rem;
                margin-bottom: 0.9rem;
            }
            .visual-features-list {
                grid-template-columns: 1fr;
                gap: 8px;
                margin-bottom: 0.5rem;
            }
            .visual-feature-item {
                padding: 8px 12px;
                font-size: 0.82rem;
            }
            .btn-user-manual {
                width: 100%;
            }
            .visual-footer-info {
                font-size: 0.75rem;
                padding-top: 0.75rem;
            }
            .login-form-side {
                padding: 1.35rem 1rem 1.85rem 1rem;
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

            <?php
            $stafManualPdf = '';
            if (file_exists(__DIR__ . '/assets/docs/manual_staf.pdf')) {
                $stafManualPdf = 'assets/docs/manual_staf.pdf';
            } elseif (file_exists(__DIR__ . '/assets/docs/manual_pengguna.pdf')) {
                $stafManualPdf = 'assets/docs/manual_pengguna.pdf';
            }
            ?>
            <div class="visual-bottom-section">
                <div class="visual-manual-wrap">
                    <?php if ($stafManualPdf !== ''): ?>
                        <a href="<?= htmlspecialchars($stafManualPdf, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn-user-manual">
                            <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn-user-manual" onclick="alert('Fail Manual Pengguna Staf (PDF) akan dimuat naik tidak lama lagi.');">
                            <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                        </button>
                    <?php endif; ?>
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
                            <input type="text" id="id_staf" name="id_staf" class="auth-input" placeholder="cth: 10000" required autocomplete="username" value="<?= htmlspecialchars($_POST['id_staf'] ?? '') ?>">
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
                        <a href="reset_password.php" onclick="openForgotModal(event)" style="font-size:0.8rem; color:#00897b; text-decoration:none; font-weight:600;">Lupa Kata Laluan?</a>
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

        // ─── Modal Lupa Kata Laluan Staf ───
        function openForgotModal(e) {
            if (e) e.preventDefault();
            document.getElementById('forgotPasswordModal').style.display = 'flex';
            document.getElementById('modalForgotAlert').style.display = 'none';
            const input = document.getElementById('modalForgotInput');
            const staffInput = document.getElementById('id_staf');
            input.value = staffInput ? staffInput.value.trim() : '';
            setTimeout(() => input.focus(), 150);
        }

        function closeForgotModal() {
            document.getElementById('forgotPasswordModal').style.display = 'none';
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('forgotPasswordModal');
                if (modal && modal.style.display === 'flex') {
                    closeForgotModal();
                }
            }
        });

        async function submitForgotPassword() {
            const input = document.getElementById('modalForgotInput');
            const val = input.value.trim();
            const alertBox = document.getElementById('modalForgotAlert');
            const btn = document.getElementById('modalForgotSubmitBtn');

            if (!val) {
                alertBox.style.cssText = 'display:block; background:#fef2f2; border:1px solid #fecaca; border-left:4px solid #ef4444; color:#dc2626; padding:10px 12px; border-radius:8px; font-size:0.82rem; margin-bottom:12px;';
                alertBox.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i> Sila masukkan ID Staf atau alamat e-mel rasmi anda.';
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="modal-spinner"></span> Menghantar pautan...';
            alertBox.style.display = 'none';

            const fd = new FormData();
            fd.append('email', val);

            try {
                const res = await fetch('api/forgot_password.php', { method: 'POST', body: fd });
                const data = await res.json();

                if (data.status === 'success') {
                    alertBox.style.cssText = 'display:block; background:#f0fdf4; border:1px solid #bbf7d0; border-left:4px solid #16a34a; color:#15803d; padding:12px 14px; border-radius:10px; font-size:0.82rem; margin-bottom:14px; line-height:1.45;';
                    let htmlMsg = '<i class="bi bi-check-circle-fill"></i> ' + data.message;
                    if (data.reset_link) {
                        htmlMsg += '<div style="margin-top:10px;"><a href="' + data.reset_link + '" class="btn-step-next" style="text-decoration:none; display:inline-flex; width:100%; justify-content:center; padding:9px 12px; font-size:0.84rem;"><i class="bi bi-key-fill"></i> Klik Di Sini Untuk Terus Tukar Kata Laluan &raquo;</a></div>';
                    }
                    alertBox.innerHTML = htmlMsg;
                    input.value = '';
                    btn.innerHTML = '<i class="bi bi-check2"></i> Pautan Dijana';
                    setTimeout(() => { btn.disabled = false; btn.innerHTML = '<i class="bi bi-send-fill"></i> Hantar Semula'; }, 4000);
                } else {
                    alertBox.style.cssText = 'display:block; background:#fef2f2; border:1px solid #fecaca; border-left:4px solid #ef4444; color:#dc2626; padding:10px 12px; border-radius:8px; font-size:0.82rem; margin-bottom:12px;';
                    alertBox.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i> ' + (data.message || 'Gagal memproses permohonan.');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-send-fill"></i> Hantar Pautan';
                }
            } catch (err) {
                alertBox.style.cssText = 'display:block; background:#fef2f2; border:1px solid #fecaca; border-left:4px solid #ef4444; color:#dc2626; padding:10px 12px; border-radius:8px; font-size:0.82rem; margin-bottom:12px;';
                alertBox.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i> Ralat sambungan ke pelayan. Sila cuba lagi.';
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-send-fill"></i> Hantar Pautan';
            }
        }
    </script>

    <!-- Modal Lupa Kata Laluan -->
    <div id="forgotPasswordModal" class="forgot-modal" style="display:none;">
        <div class="forgot-modal-backdrop" onclick="closeForgotModal()"></div>
        <div class="forgot-modal-dialog">
            <div class="forgot-modal-header">
                <div style="display:flex; align-items:center; gap:12px;">
                    <div style="width:40px; height:40px; border-radius:50%; background:#e6f4f2; color:#00897b; display:flex; align-items:center; justify-content:center; font-size:1.2rem;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <h5 style="margin:0; font-size:1.15rem; font-weight:800; color:#0f172a;">Lupa Kata Laluan?</h5>
                        <p style="margin:0; font-size:0.75rem; color:#64748b; font-weight:600;">SMART BAZAR@MUAR</p>
                    </div>
                </div>
                <button type="button" onclick="closeForgotModal()" style="background:none; border:none; font-size:1.35rem; color:#94a3b8; cursor:pointer; line-height:1;">&times;</button>
            </div>
            <div class="forgot-modal-body">
                <div id="modalForgotAlert" style="display:none;"></div>
                <p style="font-size:0.85rem; color:#475569; margin:0 0 14px 0; line-height:1.5;">
                    Masukkan ID Staf atau alamat e-mel akaun anda. Kami akan menghantar pautan tetapan semula ke peti masuk e-mel anda.
                </p>
                <div class="auth-form-group" style="margin-bottom:16px;">
                    <label class="auth-label" for="modalForgotInput">ID Staf atau E-mel Staf</label>
                    <div class="auth-input-wrap">
                        <input type="text" id="modalForgotInput" class="auth-input" placeholder="cth: 10000 atau staf@mpm.gov.my" onkeydown="if(event.key==='Enter'){event.preventDefault();submitForgotPassword();}">
                    </div>
                </div>
                <div style="display:flex; gap:10px;">
                    <button type="button" onclick="closeForgotModal()" class="btn-step-prev">
                        Batal
                    </button>
                    <button type="button" id="modalForgotSubmitBtn" onclick="submitForgotPassword()" class="btn-step-next" style="margin:0;">
                        <i class="bi bi-send-fill"></i> Hantar Pautan
                    </button>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
