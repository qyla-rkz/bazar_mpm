<?php
// register_peniaga.php - Pendaftaran Akaun Peniaga Sistem Bazar Ramadan MPM
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

if (isset($_SESSION['google_email']) || isset($_SESSION['user_id']) || isset($_SESSION['peniaga_id'])) {
    header('Location: peniaga/dashboard.php');
    exit;
}

$error = '';
$success = '';

$nama = '';
$no_kp = '';
$username = '';
$email = '';
$no_tel = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama             = trim($_POST['nama'] ?? '');
    $no_kp            = trim($_POST['no_kp'] ?? '');
    $username         = trim($_POST['username'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $no_tel           = trim($_POST['no_tel'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $clean_no_kp      = preg_replace('/\D/', '', $no_kp);

    // Validasi borang
    if (empty($nama) || empty($clean_no_kp) || empty($username) || empty($email) || empty($no_tel) || empty($password)) {
        $error = 'Sila lengkapkan semua ruangan yang diperlukan.';
    } elseif (strlen($clean_no_kp) !== 12) {
        $error = 'No. Kad Pengenalan mestilah mengandungi 12 digit nombor tanpa tanda sempang (-).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format alamat e-mel tidak sah.';
    } elseif (strlen($username) < 4) {
        $error = 'Username mestilah sekurang-kurangnya 4 aksara.';
    } elseif (strlen($password) < 6) {
        $error = 'Kata laluan mestilah sekurang-kurangnya 6 aksara.';
    } elseif ($password !== $confirm_password) {
        $error = 'Pengesahan kata laluan tidak sepadan.';
    } else {
        // Semak keunikan username, e-mel dan No. KP dalam jadual peniaga
        $checkStmt = $conn->prepare("
            SELECT id_peniaga, username, email, no_kp 
            FROM peniaga 
            WHERE username = ? OR email = ? OR no_kp = ? 
            LIMIT 1
        ");
        $checkStmt->bind_param("sss", $username, $email, $clean_no_kp);
        $checkStmt->execute();
        $checkRes = $checkStmt->get_result();

        if ($checkRes && $checkRes->num_rows > 0) {
            $existing = $checkRes->fetch_assoc();
            if (strtolower($existing['username']) === strtolower($username)) {
                $error = 'Username ini telah digunakan. Sila pilih username lain.';
            } elseif (strtolower($existing['email']) === strtolower($email)) {
                $error = 'Alamat e-mel ini telah didaftarkan. Sila log masuk atau gunakan e-mel lain.';
            } else {
                $error = 'No. Kad Pengenalan ini telah didaftarkan dalam sistem. Sila log masuk.';
            }
            $checkStmt->close();
        } else {
            $checkStmt->close();

            // Hash password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // Masukkan rekod peniaga baru
            $insertStmt = $conn->prepare("
                INSERT INTO peniaga (username, password, nama, no_kp, no_tel, email)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->bind_param("ssssss", $username, $hashedPassword, $nama, $clean_no_kp, $no_tel, $email);

            if ($insertStmt->execute()) {
                $newId = $insertStmt->insert_id;
                $insertStmt->close();

                // Cipta sesi log masuk automatik
                session_regenerate_id(true);
                $_SESSION['peniaga_id']       = $newId;
                $_SESSION['peniaga_username'] = $username;
                $_SESSION['peniaga_nama']     = $nama;
                $_SESSION['peniaga_no_kp']    = $clean_no_kp;
                $_SESSION['user_no_kp']       = $clean_no_kp;
                $_SESSION['peniaga_tel']      = $no_tel;
                $_SESSION['google_email']     = $email;
                $_SESSION['google_name']      = $nama;

                header('Location: peniaga/dashboard.php?welcome=1');
                exit;
            } else {
                $error = 'Ralat pendaftaran: ' . $conn->error;
                $insertStmt->close();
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
    <title>Daftar Akaun Peniaga - Sistem Bazar Ramadan MPM</title>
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
            line-height: 1.6;
            color: rgba(255, 255, 255, 0.85);
            margin: 0;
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
            padding: 2.5rem 2rem;
            box-sizing: border-box;
            position: relative;
            z-index: 2;
            overflow-y: auto;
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

        .google-btn-primary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            padding: 0.75rem;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 600;
            color: #1e293b;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            box-sizing: border-box;
        }

        .google-btn-primary:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #0f172a;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.05);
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

        @media (max-width: 991.98px) {
            .login-visual-side {
                display: none;
            }

            .login-form-side {
                flex: 1;
                max-width: 100%;
                width: 100%;
                padding: 2.5rem 1.5rem;
            }
        }
    </style>
</head>

<body class="login-body">
    <div class="login-split-container">
        <!-- Visual Side -->
        <div class="login-visual-side">
            <div class="visual-overlay-content">
                <h1 class="visual-title">Sertai Komuniti Peniaga Bazar Ramadan MPM</h1>
                <p class="visual-subtitle">
                    Daftar akaun peniaga anda hari ini untuk memohon petak bazar ramadan secara dalam talian dengan pantas, telus dan mudah.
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
                <form method="POST" action="register_peniaga.php">
                    <div class="auth-form-group">
                        <label class="auth-label" for="nama">Nama Penuh (seperti dalam MyKad) <span style="color:#ef4444;">*</span></label>
                        <div class="auth-input-wrap">
                            <input type="text" id="nama" name="nama" class="auth-input" placeholder="cth: Ahmad bin Abdullah" required value="<?= htmlspecialchars($nama) ?>">
                        </div>
                    </div>

                    <div class="row" style="display:flex; gap:10px;">
                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="no_kp">No. Kad Pengenalan (MyKad) <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="text" id="no_kp" name="no_kp" class="auth-input" placeholder="cth: 950101015555" maxlength="12" minlength="12" pattern="[0-9]{12}" inputmode="numeric" title="12 digit nombor MyKad tanpa tanda sempang (-)" required value="<?= htmlspecialchars($no_kp) ?>">
                            </div>
                            <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                12 digit tanpa tanda sempang (-)
                            </span>
                        </div>

                        <div class="auth-form-group" style="flex:1;">
                            <label class="auth-label" for="no_tel">No. Telefon <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="tel" id="no_tel" name="no_tel" class="auth-input" placeholder="cth: 0123456789" required value="<?= htmlspecialchars($no_tel) ?>">
                            </div>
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
                            <label class="auth-label" for="email">Alamat E-mel <span style="color:#ef4444;">*</span></label>
                            <div class="auth-input-wrap">
                                <input type="email" id="email" name="email" class="auth-input" placeholder="cth: ahmad@gmail.com" required value="<?= htmlspecialchars($email) ?>">
                            </div>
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

                <div class="divider-text">
                    <span>ATAU DAFTAR DENGAN GOOGLE</span>
                </div>

                <!-- Google OAuth Button -->
                <a href="api/google_login.php" class="google-btn-primary">
                    <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="22" height="22" alt="Google">
                    <span>Daftar / Log Masuk Google</span>
                </a>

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
    </script>
</body>

</html>
