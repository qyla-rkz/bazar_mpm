<?php
// login.php - Log Masuk Sistem Bazar Ramadan MPM
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if (($_SESSION['user_peranan'] ?? '') === 'Super Admin') {
        header('Location: superadmin/dashboard.php');
        exit;
    } else {
        header('Location: admin/dashboard.php');
        exit;
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = $_POST['role'] ?? 'Admin';
    $id_staf = trim($_POST['id_staf'] ?? '');
    $kata_laluan = $_POST['kata_laluan'] ?? '';

    if (empty($id_staf) || empty($kata_laluan)) {
        $error = 'Sila masukkan ID Staf dan kata laluan.';
    } else {
        $stmt = $conn->prepare("
            SELECT
                id_pengguna,
                id_staf,
                nama,
                jawatan,
                no_telefon,
                emel,
                kata_laluan,
                id_jabatan,
                peranan,
                status
            FROM pengguna
            WHERE id_staf = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $id_staf);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows === 1) {
            $user = $res->fetch_assoc();

            if ($user['status'] !== 'Aktif') {
                $error = 'Akaun anda telah dinyahaktifkan. Sila hubungi pihak pentadbir.';
            } elseif (password_verify($kata_laluan, $user['kata_laluan'])) {
                session_regenerate_id(true);

                $_SESSION['user_id']      = $user['id_pengguna'];
                $_SESSION['user_staf']    = $user['id_staf'];
                $_SESSION['user_nama']    = $user['nama'];
                $_SESSION['user_jawatan'] = $user['jawatan'];
                $_SESSION['user_telefon'] = $user['no_telefon'];
                $_SESSION['user_emel']    = $user['emel'];
                $_SESSION['user_jabatan'] = $user['id_jabatan'];
                $_SESSION['user_peranan'] = $user['peranan'];
                $_SESSION['peranan']      = $user['peranan'];
                $_SESSION['user_status']  = $user['status'];

                if ($user['peranan'] === 'Super Admin') {
                    header('Location: superadmin/dashboard.php');
                    exit;
                } else {
                    header('Location: admin/dashboard.php');
                    exit;
                }
            } else {
                $error = 'ID Staf atau kata laluan tidak tepat.';
            }
        } else {
            $error = 'ID Staf atau kata laluan tidak tepat.';
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Masuk - Sistem Bazar Ramadan MPM</title>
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
            flex: 0 0 420px;
            width: 420px;
            max-width: 420px;
            min-height: 100vh;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2.5rem 2rem;
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            box-shadow: -10px 0 30px rgba(0, 0, 0, 0.04);
        }

        .login-box {
            width: 100%;
            max-width: 360px;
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

        .role-selector {
            display: flex;
            gap: 6px;
            background: #f1f5f9;
            padding: 4px;
            border-radius: 12px;
            margin-bottom: 1.5rem;
        }

        .role-option {
            flex: 1;
            text-align: center;
            padding: 8px 12px;
            font-size: 0.85rem;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            color: #64748b;
            transition: all 0.2s ease;
        }

        .role-option input {
            display: none;
        }

        .role-option.active {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        }

        .auth-form-group {
            margin-bottom: 1.1rem;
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
            padding: 0.75rem 1rem;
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
            width: 100%;
            padding: 0.8rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
        }

        .login-btn:hover {
            background: #00796b;
            transform: translateY(-1px);
        }

        .google-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 0.75rem;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 600;
            color: #334155;
            text-decoration: none;
            transition: all 0.2s ease;
            margin-top: 1rem;
        }

        .google-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1.25rem 0;
            color: #94a3b8;
            font-size: 0.8rem;
        }

        .divider::before, .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e2e8f0;
        }

        .divider span {
            padding: 0 10px;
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
                    Portal digital sehenti bagi pengurusan permohonan petak bazar ramadan di bawah pentadbiran Majlis Perbandaran Muar.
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

                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Role Selector -->
                <div class="role-selector">
                    <label class="role-option" id="roleStaffLabel" onclick="setRole('Staff')">
                        <input type="radio" name="login_type" value="Staff"> Pemohon / Staf
                    </label>
                    <label class="role-option active" id="roleAdminLabel" onclick="setRole('Admin')">
                        <input type="radio" name="login_type" value="Admin" checked> Pentadbir
                    </label>
                </div>

                <!-- Admin & Staff Credentials Form -->
                <form method="POST" action="login.php" id="loginForm">
                    <input type="hidden" name="role" id="selectedRole" value="Admin">

                    <div class="auth-form-group">
                        <label class="auth-label" id="usernameLabel">ID Staf</label>
                        <div class="auth-input-wrap">
                            <input type="text" name="id_staf" class="auth-input" placeholder="Masukkan ID Staf" required autocomplete="username">
                        </div>
                    </div>

                    <div class="auth-form-group">
                        <label class="auth-label">Kata Laluan</label>
                        <div class="auth-input-wrap">
                            <input type="password" id="login_password" name="kata_laluan" class="auth-input" placeholder="Masukkan Kata Laluan" required autocomplete="current-password">
                            <button type="button" class="toggle-pw" onclick="togglePasswordVisibility()">
                                <i class="bi bi-eye" id="pwIcon"></i>
                            </button>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:flex-end; margin-bottom:1.25rem;">
                        <a href="reset_password.php" style="font-size:0.8rem; color:#00897b; text-decoration:none;">Lupa kata laluan?</a>
                    </div>

                    <button type="submit" class="login-btn">Log Masuk</button>
                </form>

                <!-- Google OAuth for Applicants -->
                <div id="staffGoogleSection">
                    <div class="divider">
                        <span>ATAU LOG MASUK PEMOHON</span>
                    </div>
                    <a href="api/google_login.php" class="google-btn">
                        <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="18" height="18" alt="Google">
                        <span>Log Masuk dengan Google</span>
                    </a>
                </div>

                <div class="footer-links">
                    <p>Belum ada akaun pentadbir? <a href="register.php">Daftar Akaun</a></p>
                    <p style="margin-top:0.5rem;"><a href="index.php"><i class="bi bi-arrow-left"></i> Kembali ke Halaman Utama</a></p>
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

        function setRole(role) {
            document.getElementById('selectedRole').value = role;
            const staffLabel = document.getElementById('roleStaffLabel');
            const adminLabel = document.getElementById('roleAdminLabel');
            const staffGoogle = document.getElementById('staffGoogleSection');

            if (role === 'Staff') {
                staffLabel.classList.add('active');
                adminLabel.classList.remove('active');
                staffGoogle.style.display = 'block';
            } else {
                adminLabel.classList.add('active');
                staffLabel.classList.remove('active');
            }
        }
    </script>
</body>

</html>
