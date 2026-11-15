<?php
// login_peniaga.php - Log Masuk Peniaga Sistem Bazar Ramadan MPM
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in
if (isset($_SESSION['user_peranan'])) {
    if ($_SESSION['user_peranan'] === 'Super Admin') {
        header('Location: superadmin/dashboard.php');
        exit;
    } else {
        header('Location: admin/dashboard.php');
        exit;
    }
}

if (isset($_SESSION['google_email']) || isset($_SESSION['user_id'])) {
    header('Location: staff/dashboard.php');
    exit;
}

$error = '';
if (isset($_GET['error']) && $_GET['error'] === 'login_failed') {
    $error = 'Log masuk Google gagal. Sila cuba lagi atau gunakan akaun Google yang sah.';
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Masuk Peniaga - Sistem Bazar Ramadan MPM</title>
    <link rel="stylesheet" href="assets/css/style.css?v=2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body.login-body {
            min-height: 100vh;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif;
            background: #ffffff !important;
            overflow-x: hidden;
        }

        .login-split-container {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        .login-visual-side {
            flex: 1;
            position: relative;
            background: url('assets/images/login.jpg') no-repeat center center / cover;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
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
            background: linear-gradient(to top, rgba(15, 23, 42, 0.85) 0%, rgba(15, 23, 42, 0.2) 60%, rgba(15, 23, 42, 0.4) 100%);
            z-index: 1;
        }

        .visual-overlay-content {
            position: relative;
            z-index: 2;
            color: #ffffff;
            max-width: 540px;
        }

        .visual-title {
            font-size: 2.2rem;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 0.8rem;
        }

        .visual-subtitle {
            font-size: 1rem;
            color: #cbd5e1;
            line-height: 1.6;
        }

        .login-form-side {
            flex: 0 0 440px;
            width: 440px;
            max-width: 440px;
            min-height: 100vh;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2.5rem 2.2rem;
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            box-shadow: -10px 0 30px rgba(0, 0, 0, 0.04);
        }

        .login-box {
            width: 100%;
            max-width: 380px;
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
            height: 60px;
            width: auto;
            margin-bottom: 0.5rem;
        }

        .side-brand-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
        }

        .side-brand-title span {
            color: #00897b;
        }

        .side-brand-sub {
            font-size: 0.75rem;
            font-weight: 700;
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
        }

        .page-heading p {
            font-size: 0.88rem;
            color: #64748b;
            margin: 0;
            line-height: 1.5;
        }

        .google-btn-primary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            padding: 0.95rem 1.25rem;
            background: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.98rem;
            font-weight: 700;
            color: #1e293b;
            text-decoration: none;
            transition: all 0.25s ease;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.05);
            box-sizing: border-box;
        }

        .google-btn-primary:hover {
            background: #f8fafc;
            border-color: #00897b;
            color: #00897b;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 137, 123, 0.15);
        }

        .info-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1.1rem;
            margin-top: 1.5rem;
        }

        .info-card-title {
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .info-card-title i {
            color: #00897b;
            font-size: 1rem;
        }

        .info-list {
            margin: 0;
            padding: 0;
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .info-list li {
            font-size: 0.82rem;
            color: #64748b;
            line-height: 1.45;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .info-list li i {
            color: #10b981;
            font-size: 0.9rem;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            padding: 0.75rem 1rem;
            border-radius: 10px;
            font-size: 0.85rem;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-links {
            margin-top: 1.75rem;
            text-align: center;
            font-size: 0.82rem;
            color: #64748b;
        }

        .footer-links a {
            color: #00897b;
            text-decoration: none;
            font-weight: 600;
        }

        .footer-links a:hover {
            text-decoration: underline;
        }

        @media (max-width: 900px) {
            .login-visual-side {
                display: none;
            }
            .login-form-side {
                flex: 1;
                max-width: 100%;
                width: 100%;
            }
        }
    </style>
</head>

<body class="login-body">
    <div class="login-split-container">
        <!-- Visual Side -->
        <div class="login-visual-side">
            <div class="visual-overlay-content">
                <h1 class="visual-title">Sistem Permohonan Bazar Ramadan MPM</h1>
                <p class="visual-subtitle">
                    Portal digital sehenti bagi peniaga membuat permohonan petak bazar ramadan di bawah pentadbiran Majlis Perbandaran Muar.
                </p>
            </div>
        </div>

        <!-- Form Side -->
        <div class="login-form-side">
            <div class="login-box">
                <a href="index.php" class="side-brand">
                    <img src="assets/images/logo.png" alt="MPM Logo" onerror="this.src='logo.png'">
                    <span class="side-brand-title">BAZAR <span>MPM</span></span>
                    <span class="side-brand-sub">Majlis Perbandaran Muar</span>
                </a>

                <div class="page-heading">
                    <div class="badge-portal">
                        <i class="bi bi-shop"></i> Portal Peniaga
                    </div>
                    <h2>Log Masuk Peniaga</h2>
                    <p>Sila log masuk menggunakan akaun Google untuk permohonan petak atau semakan status.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Google OAuth Button -->
                <a href="api/google_login.php" class="google-btn-primary">
                    <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="22" height="22" alt="Google">
                    <span>Log Masuk dengan Google</span>
                </a>

                <!-- Panduan Peniaga -->
                <div class="info-card">
                    <div class="info-card-title">
                        <i class="bi bi-info-circle-fill"></i> Panduan Permohonan
                    </div>
                    <ul class="info-list">
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Log masuk pantas dan selamat menggunakan akaun Google anda.</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Pilih lokasi bazar dan lengkapkan butiran perniagaan.</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Semak keputusan dan muat turun borang secara dalam talian.</span>
                        </li>
                    </ul>
                </div>

                <div class="footer-links">
                    <p>Pegawai pentadbir MPM? <a href="login.php">Log Masuk Administrator</a></p>
                    <p style="margin-top:0.6rem;"><a href="index.php"><i class="bi bi-arrow-left"></i> Kembali ke Halaman Utama</a></p>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
