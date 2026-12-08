<?php
// google_confirm_register.php - Pengesahan Cipta Akaun Baharu Melalui Google
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak jika ada data Google yang belum didaftarkan
if (!isset($_SESSION['pending_google_user']) || empty($_SESSION['pending_google_user']['email'])) {
    header('Location: login_peniaga.php');
    exit;
}

$pendingUser = $_SESSION['pending_google_user'];
$email = $pendingUser['email'];
$name = $pendingUser['name'] ?? explode('@', $email)[0];
$picture = $pendingUser['picture'] ?? '';
$googleId = $pendingUser['google_id'] ?? '';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pilihan = trim($_POST['pilihan'] ?? '');

    if ($pilihan === 'ya') {
        // Cipta akaun peniaga baharu menggunakan maklumat Google
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]));
        if (empty($baseUsername)) {
            $baseUsername = 'peniaga_' . rand(100, 999);
        }
        $checkUser = $conn->query("SELECT id_peniaga FROM peniaga WHERE username = '" . $conn->real_escape_string($baseUsername) . "'");
        $finalUsername = ($checkUser && $checkUser->num_rows > 0) ? $baseUsername . '_' . rand(100, 999) : $baseUsername;

        $dummyPw = password_hash(bin2hex(random_bytes(10)), PASSWORD_BCRYPT);

        try {
            $insStmt = $conn->prepare("
                INSERT INTO peniaga (username, password, nama, no_tel, email, google_picture, google_id)
                VALUES (?, ?, ?, '', ?, ?, ?)
            ");
            if ($insStmt) {
                $insStmt->bind_param("ssssss", $finalUsername, $dummyPw, $name, $email, $picture, $googleId);
                $insStmt->execute();
                $peniagaId = (int)$insStmt->insert_id;
            } else {
                throw new Exception($conn->error);
            }
        } catch (Throwable $e) {
            $insStmt2 = $conn->prepare("
                INSERT INTO peniaga (username, password, nama, no_tel, email)
                VALUES (?, ?, ?, '', ?)
            ");
            $insStmt2->bind_param("ssss", $finalUsername, $dummyPw, $name, $email);
            $insStmt2->execute();
            $peniagaId = (int)$insStmt2->insert_id;
        }

        // Kosongkan session pending
        unset($_SESSION['pending_google_user']);

        // Log masuk sesi peniaga
        session_unset();
        session_regenerate_id(true);
        initTabSessionToken();
        $_SESSION['account_type']     = 'peniaga';
        $_SESSION['last_activity']    = time();
        $_SESSION['peniaga_id']       = $peniagaId;
        $_SESSION['peniaga_username'] = $finalUsername;
        $_SESSION['peniaga_nama']     = $name;
        $_SESSION['peniaga_no_kp']    = '';
        $_SESSION['user_no_kp']       = '';
        $_SESSION['peniaga_tel']      = '';
        $_SESSION['user_nama']        = $name;
        $_SESSION['user_emel']        = $email;
        $_SESSION['google_email']     = $email;
        $_SESSION['google_name']      = $name;
        $_SESSION['google_picture']   = $picture;
        $_SESSION['peranan']          = 'Peniaga';
        $_SESSION['user_peranan']     = 'Peniaga';

        header("Location: peniaga/dashboard.php");
        exit;
    } else {
        // Peniaga memilih 'tidak'
        unset($_SESSION['pending_google_user']);
        header("Location: login_peniaga.php?msg=batal_cipta");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengesahan Akaun Google - SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            font-family: 'Outfit', sans-serif;
        }

        body.login-body {
            margin: 0;
            padding: 0;
            background: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }

        .login-split-container {
            display: flex;
            width: 100%;
            height: 100vh;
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

        .badge-portal {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            background: #fef3c7;
            color: #b45309;
            font-size: 0.78rem;
            font-weight: 700;
            border-radius: 20px;
            margin-bottom: 0.6rem;
        }

        .page-heading {
            text-align: center;
            margin-bottom: 1.2rem;
        }

        .page-heading h2 {
            font-size: 1.35rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 0.35rem 0;
        }

        .page-heading p {
            font-size: 0.85rem;
            color: #64748b;
            margin: 0;
            line-height: 1.45;
        }

        .google-account-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 1.2rem;
        }

        .google-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #00897b;
            flex-shrink: 0;
        }

        .google-avatar-default {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #e6f4f2;
            color: #00897b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            flex-shrink: 0;
        }

        .google-user-info {
            overflow: hidden;
        }

        .google-user-name {
            font-size: 0.92rem;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .google-user-email {
            font-size: 0.8rem;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .question-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 1.2rem;
        }

        .question-box-header {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #b45309;
            font-size: 0.88rem;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .question-box-text {
            color: #92400e;
            font-size: 0.85rem;
            line-height: 1.5;
            margin: 0;
        }

        .choice-option {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            cursor: pointer;
            margin-bottom: 10px;
            transition: all 0.2s ease;
        }

        .choice-option:hover {
            border-color: #00897b;
            background: #f0fdfa;
        }

        .choice-option.active {
            border-color: #00897b;
            background: #f0fdfa;
        }

        .choice-option input[type="radio"] {
            margin-top: 3px;
            width: 18px;
            height: 18px;
            accent-color: #00897b;
            cursor: pointer;
            flex-shrink: 0;
        }

        .choice-option-title {
            font-size: 0.9rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 2px;
        }

        .choice-option-sub {
            font-size: 0.78rem;
            color: #64748b;
            line-height: 1.4;
        }

        .btn-submit-action {
            width: 100%;
            padding: 0.85rem 1rem;
            background: #00897b;
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 700;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s;
            margin-top: 1rem;
        }

        .btn-submit-action:hover {
            background: #00796b;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
        }

        .cancel-link {
            display: block;
            text-align: center;
            margin-top: 1rem;
            color: #64748b;
            font-size: 0.84rem;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s;
        }

        .cancel-link:hover {
            color: #0f172a;
            text-decoration: underline;
        }

        @media (max-width: 900px) {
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
                    <p>Sistem Permohonan Peniaga</p>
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
                    Portal digital bagi peniaga membuat permohonan petak bazar ramadan secara dalam talian di bawah pentadbiran Majlis Perbandaran Muar.
                </p>

                <div class="visual-features-list">
                    <div class="visual-feature-item">
                        <i class="bi bi-lightning-charge-fill"></i>
                        <span>Permohonan Pantas Atas Talian</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-shield-check"></i>
                        <span>Log Masuk Google Selamat</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-envelope-check-fill"></i>
                        <span>Notifikasi E-mel Automatik</span>
                    </div>
                    <div class="visual-feature-item">
                        <i class="bi bi-calendar2-check-fill"></i>
                        <span>Sistem Cabutan Undi Telus</span>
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
                        <i class="bi bi-question-circle-fill"></i> Pengesahan Akaun Google
                    </div>
                    <h2>Akaun Tiada Dalam Rekod</h2>
                    <p>Akaun Google anda telah disahkan, tetapi belum didaftarkan di dalam sistem.</p>
                </div>

                <!-- Google Account Card -->
                <div class="google-account-card">
                    <?php if (!empty($picture)): ?>
                        <img src="<?= htmlspecialchars($picture) ?>" alt="Google Photo" class="google-avatar" referrerpolicy="no-referrer">
                    <?php else: ?>
                        <div class="google-avatar-default">
                            <i class="bi bi-person-fill"></i>
                        </div>
                    <?php endif; ?>
                    <div class="google-user-info">
                        <div class="google-user-name"><?= htmlspecialchars($name) ?></div>
                        <div class="google-user-email"><i class="bi bi-google me-1"></i><?= htmlspecialchars($email) ?></div>
                    </div>
                </div>

                <!-- Soalan & Peringatan -->
                <div class="question-box">
                    <div class="question-box-header">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        Pemberitahuan Sistem
                    </div>
                    <p class="question-box-text">
                        Akaun Google anda <strong>tiada dalam rekod</strong>. Adakah anda ingin <strong>maju untuk mencipta akaun baharu</strong> sebagai peniaga bazar?
                    </p>
                </div>

                <!-- Borang Pilihan Ya / Tidak -->
                <form method="POST" action="google_confirm_register.php">
                    <label class="choice-option active" id="opt-ya-label">
                        <input type="radio" name="pilihan" id="opt-ya" value="ya" checked onchange="toggleOption(this)">
                        <div>
                            <div class="choice-option-title"><i class="bi bi-check-circle-fill text-success me-1"></i> Ya, Cipta Akaun Baharu</div>
                            <div class="choice-option-sub">Daftar dan log masuk serta-merta menggunakan maklumat akaun Google ini.</div>
                        </div>
                    </label>

                    <label class="choice-option" id="opt-tidak-label">
                        <input type="radio" name="pilihan" id="opt-tidak" value="tidak" onchange="toggleOption(this)">
                        <div>
                            <div class="choice-option-title"><i class="bi bi-x-circle-fill text-danger me-1"></i> Tidak, Batalkan</div>
                            <div class="choice-option-sub">Batal dan kembali ke halaman log masuk tanpa mencipta akaun.</div>
                        </div>
                    </label>

                    <button type="submit" class="btn-submit-action" id="btn-submit">
                        <i class="bi bi-arrow-right-circle-fill"></i>
                        Teruskan Tindakan
                    </button>
                </form>

                <a href="login_peniaga.php?msg=batal_cipta" class="cancel-link">
                    <i class="bi bi-arrow-left me-1"></i> Kembali ke Halaman Log Masuk
                </a>
            </div>
        </div>
    </div>

    <script>
    function toggleOption(radio) {
        document.getElementById('opt-ya-label').classList.remove('active');
        document.getElementById('opt-tidak-label').classList.remove('active');
        
        if (radio.value === 'ya') {
            document.getElementById('opt-ya-label').classList.add('active');
            document.getElementById('btn-submit').innerHTML = '<i class="bi bi-arrow-right-circle-fill"></i> Teruskan & Cipta Akaun';
            document.getElementById('btn-submit').style.background = '#00897b';
        } else {
            document.getElementById('opt-tidak-label').classList.add('active');
            document.getElementById('btn-submit').innerHTML = '<i class="bi bi-x-circle-fill"></i> Batalkan & Kembali';
            document.getElementById('btn-submit').style.background = '#dc2626';
        }
    }
    </script>
</body>

</html>
