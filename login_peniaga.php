<?php
// login_peniaga.php - Log Masuk Peniaga & Onboarding Sistem SMART BAZAR@MUAR
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

enforceMaintenanceMode($conn, 'maintenance.php');

// Alihkan jika pengguna sudah log masuk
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
$error_detail = '';
$info_msg = '';

if (isset($_GET['logout']) && $_GET['logout'] === 'success') {
    $info_msg = 'Anda telah berjaya log keluar daripada sistem.';
}
if (isset($_GET['timeout']) && $_GET['timeout'] === '1') {
    $info_msg = 'Sesi anda telah tamat tempoh atas faktor keselamatan. Sila log masuk semula.';
}

// 1. Dapatkan maklumat aktif (tetapan permohonan tahunan)
$activeInfo = null;
$chkTetapan = $conn->query("
    SELECT tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, catatan, status
    FROM tetapan_permohonan
    ORDER BY 
        CASE WHEN status = 'Aktif' AND NOW() BETWEEN CONCAT(tarikh_mula, ' ', masa_mula) AND CONCAT(tarikh_tutup, ' ', masa_tutup) THEN 1
             WHEN status = 'Aktif' AND NOW() < CONCAT(tarikh_mula, ' ', masa_mula) THEN 2
             ELSE 3 END ASC,
        tahun DESC
    LIMIT 1
");
if ($chkTetapan && $chkTetapan->num_rows > 0) {
    $tData = $chkTetapan->fetch_assoc();
    $activeInfo = [
        'id' => 0,
        'tahun' => $tData['tahun'],
        'tajuk' => !empty($tData['catatan']) ? $tData['catatan'] : ('Permohonan Bazar Ramadan ' . $tData['tahun']),
        'tarikh_mula' => $tData['tarikh_mula'],
        'masa_mula' => $tData['masa_mula'],
        'tarikh_tutup' => $tData['tarikh_tutup'],
        'masa_tutup' => $tData['masa_tutup'],
        'keterangan' => '',
        'status' => $tData['status']
    ];
} else {
    $infoRes = $conn->query("
        SELECT id, tajuk, gambar, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, keterangan, status
        FROM maklumat
        WHERE status = 'Aktif'
        ORDER BY tarikh_dicipta DESC
        LIMIT 1
    ");
    if ($infoRes && $infoRes->num_rows > 0) {
        $mRow = $infoRes->fetch_assoc();
        $activeInfo = [
            'id' => $mRow['id'],
            'tahun' => date('Y'),
            'tajuk' => $mRow['tajuk'],
            'tarikh_mula' => $mRow['tarikh_mula'],
            'masa_mula' => $mRow['masa_mula'],
            'tarikh_tutup' => $mRow['tarikh_tutup'],
            'masa_tutup' => $mRow['masa_tutup'],
            'keterangan' => $mRow['keterangan'],
            'status' => $mRow['status']
        ];
    }
}

// 2. Dapatkan senarai hebahan terkini
$pengumumanList = [];
$resPeng = $conn->query("
    SELECT id, tajuk, keterangan, gambar, tarikh_mula, tarikh_tutup, status, tarikh_dicipta
    FROM maklumat
    WHERE status = 'Aktif'
    ORDER BY tarikh_dicipta DESC
    LIMIT 3
");
if ($resPeng) {
    while ($pRow = $resPeng->fetch_assoc()) {
        $pengumumanList[] = $pRow;
    }
}

// 3. Proses Log Masuk Borang POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verifyCsrfToken()) {
        $error = 'Sesi borang tidak sah atau telah tamat tempoh. Sila cuba lagi.';
    } elseif (empty($identifier) || empty($password)) {
        $error = 'Sila masukkan Username / E-mel dan kata laluan.';
    } else {
        $rate = checkLoginRateLimit($conn, $identifier, 'peniaga', 5, 15);
        if ($rate['blocked']) {
            $error = 'Terlalu banyak percubaan log masuk yang gagal. Sila cuba lagi selepas ' . $rate['remaining_minutes'] . ' minit.';
            logAuditActivity($conn, 'LOGIN_PENIAGA_DISEKAT', 'Had percubaan log masuk peniaga dicapai untuk: ' . $identifier, null, [
                'user_identifier' => $identifier,
                'user_nama' => $identifier,
                'peranan' => 'Tetamu'
            ]);
        } else {
            $stmt = $conn->prepare("
                SELECT id_peniaga, username, password, nama, no_kp, no_tel, email, poskod
                FROM peniaga
                WHERE LOWER(TRIM(username)) = LOWER(?) OR LOWER(TRIM(email)) = LOWER(?)
                LIMIT 1
            ");
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($res && $res->num_rows === 1) {
                $peniaga = $res->fetch_assoc();
                if (password_verify($password, $peniaga['password'])) {
                    clearFailedLogins($conn, $identifier, 'peniaga');
                    session_unset();
                    session_regenerate_id(true);
                    initTabSessionToken();
                    $_SESSION['account_type']     = 'peniaga';
                    $_SESSION['last_activity']    = time();
                    $_SESSION['peniaga_id']       = $peniaga['id_peniaga'];
                    $_SESSION['peniaga_username'] = $peniaga['username'];
                    $_SESSION['peniaga_nama']     = $peniaga['nama'];
                    $_SESSION['peniaga_no_kp']    = $peniaga['no_kp'] ?? '';
                    $_SESSION['user_no_kp']       = $peniaga['no_kp'] ?? '';
                    $_SESSION['peniaga_tel']      = $peniaga['no_tel'];
                    $_SESSION['peniaga_poskod']   = $peniaga['poskod'] ?? '';
                    $_SESSION['user_nama']        = $peniaga['nama'];
                    $_SESSION['user_emel']        = $peniaga['email'];
                    $_SESSION['peranan']          = 'Peniaga';
                    $_SESSION['user_peranan']     = 'Peniaga';

                    logAuditActivity($conn, 'LOGIN_PENIAGA_BERJAYA', 'Log masuk peniaga berjaya', $peniaga['id_peniaga']);

                    $nextPage = trim((string)($_POST['next'] ?? ($_GET['next'] ?? '')));
                    $nextId   = (int)($_POST['next_id'] ?? ($_GET['id'] ?? 0));
                    if ($nextPage === 'kemaskini' && $nextId > 0) {
                        header('Location: peniaga/kemaskini.php?id=' . $nextId);
                    } else {
                        header('Location: peniaga/dashboard.php');
                    }
                    exit;
                } else {
                    recordFailedLogin($conn, $identifier, 'peniaga');
                    logAuditActivity($conn, 'LOGIN_PENIAGA_GAGAL', 'Kata laluan tidak tepat bagi: ' . $identifier, $peniaga['id_peniaga'], [
                        'user_id' => $peniaga['id_peniaga'],
                        'user_identifier' => $peniaga['username'],
                        'user_nama' => $peniaga['nama'],
                        'peranan' => 'Peniaga'
                    ]);
                    $error = 'Username / E-mel atau kata laluan tidak tepat.';
                }
            } else {
                recordFailedLogin($conn, $identifier, 'peniaga');
                logAuditActivity($conn, 'LOGIN_PENIAGA_GAGAL', 'Akaun tidak dijumpai bagi: ' . $identifier, null, [
                    'user_identifier' => $identifier,
                    'user_nama' => $identifier,
                    'peranan' => 'Tetamu'
                ]);
                $error = 'Username / E-mel atau kata laluan tidak tepat.';
            }
            $stmt->close();
        }
    }
}

// Tentukan tab awal: jika ada ralat atau info atau parameter URL, mulakan di langkah 3 (Log Masuk)
$initialStep = 1;
if (!empty($error) || !empty($info_msg) || (isset($_GET['step']) && $_GET['step'] === 'login') || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $initialStep = 3;
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Masuk Peniaga - SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=3">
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
            padding: 2.25rem 2.75rem 1.75rem 2.75rem;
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
            font-size: 1rem;
            color: #cbd5e1;
            line-height: 1.55;
            margin-bottom: 1.2rem;
        }

        .visual-features-list {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 1rem;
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

        .visual-info-panel {
            position: relative;
            z-index: 2;
            display: grid;
            grid-template-columns: 1.3fr 1fr;
            gap: 14px;
            align-items: stretch;
        }

        .visual-glass-box {
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(52, 211, 153, 0.25);
            border-radius: 14px;
            padding: 13px 16px;
            color: #e2e8f0;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.22);
        }

        .visual-glass-title {
            font-size: 0.8rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #6ee7b7;
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 8px;
        }

        .visual-syarat-list {
            margin: 0;
            padding: 0;
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 5px;
            font-size: 0.78rem;
            line-height: 1.4;
            color: #cbd5e1;
        }

        .visual-syarat-list li {
            display: flex;
            align-items: flex-start;
            gap: 6px;
        }

        .visual-syarat-list li i {
            color: #34d399;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .visual-rate-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 5px 0;
            font-size: 0.8rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .visual-rate-row:last-of-type {
            border-bottom: none;
            margin-bottom: 8px;
        }

        .visual-rate-price {
            font-weight: 800;
            color: #34d399;
            font-size: 0.88rem;
            white-space: nowrap;
        }

        .btn-user-manual {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            width: 100%;
            padding: 8px 12px;
            border-radius: 9px;
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(52, 211, 153, 0.45);
            color: #ecfdf5;
            font-size: 0.8rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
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

        /* BAHAGIAN KANAN (SPLIT ONBOARDING & LOGIN FORM) */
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
            padding: 1.25rem 2rem;
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            box-shadow: -10px 0 35px rgba(0, 0, 0, 0.05);
            overflow-y: visible;
        }

        .login-box {
            width: 100%;
            height: auto;
            margin: auto 0;
            display: flex;
            flex-direction: column;
            box-sizing: border-box;
            min-height: 0;
        }

        .side-brand {
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 0.45rem;
            text-decoration: none;
        }

        .side-brand img {
            height: 40px;
            width: auto;
            margin-bottom: 0.25rem;
        }

        .side-brand-title {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.3px;
        }

        .side-brand-title span {
            color: #00897b;
        }

        .side-brand-sub {
            font-size: 0.7rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        /* STEPPER INDICATOR */
        .onboarding-stepper {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            margin: 0.4rem 0 0.7rem 0;
            padding: 0 0.5rem;
        }

        .onboarding-stepper::before {
            content: '';
            position: absolute;
            top: 15px;
            left: 2.5rem;
            right: 2.5rem;
            height: 2px;
            background: #e2e8f0;
            z-index: 1;
        }

        .stepper-step {
            position: relative;
            z-index: 2;
            background: #ffffff;
            border: none;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            padding: 0 4px;
            outline: none;
            transition: all 0.2s ease;
        }

        .stepper-circle {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #f8fafc;
            border: 2px solid #cbd5e1;
            color: #64748b;
            font-weight: 700;
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s ease;
        }

        .stepper-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: #64748b;
            white-space: nowrap;
            transition: color 0.2s;
        }

        .stepper-step.active .stepper-circle {
            background: #00897b;
            border-color: #00897b;
            color: #ffffff;
            box-shadow: 0 0 0 4px rgba(0, 137, 123, 0.18);
        }

        .stepper-step.active .stepper-label {
            color: #00897b;
        }

        .stepper-step.completed .stepper-circle {
            background: #10b981;
            border-color: #10b981;
            color: #ffffff;
        }

        .stepper-step.step-blocked {
            cursor: not-allowed !important;
            opacity: 0.55;
        }

        .stepper-step.step-blocked .stepper-circle {
            background: #f8fafc;
            border-color: #e2e8f0;
            color: #94a3b8;
        }

        .stepper-step.step-blocked .stepper-label {
            color: #94a3b8;
        }

        .stepper-step.step-blocked:hover {
            transform: none !important;
        }

        .stepper-step.step-blocked:hover .stepper-circle {
            box-shadow: none !important;
        }

        /* SLIDE PANES */
        .step-pane {
            display: none;
            animation: none;
        }

        .step-pane.active {
            display: flex;
            flex-direction: column;
            flex: 0 0 auto;
            min-height: 0;
            overflow: visible;
        }

        @keyframes fadeInSlide {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .pane-badge {
            display: inline-flex;
            align-items: center;
            align-self: flex-start;
            gap: 6px;
            padding: 3px 10px;
            background: #e6f4f2;
            color: #00897b;
            font-size: 0.72rem;
            font-weight: 700;
            border-radius: 20px;
            margin-bottom: 0.35rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .pane-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 0.2rem 0;
            line-height: 1.25;
        }

        .pane-desc {
            font-size: 0.82rem;
            color: #64748b;
            margin: 0 0 0.65rem 0;
            line-height: 1.4;
        }

        /* CARD GAYA MAKLUMAT & PANDUAN */
        .info-highlight-card {
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.85rem;
            margin-bottom: 0.7rem;
        }

        .countdown-strip {
            background: linear-gradient(135deg, #064e3b 0%, #00897b 100%);
            border-radius: 12px;
            padding: 0.75rem 1rem;
            color: #ffffff;
            margin-bottom: 0.7rem;
            box-shadow: 0 4px 14px rgba(0, 137, 123, 0.2);
        }

        .countdown-strip-title {
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #a7f3d0;
            font-weight: 700;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .countdown-strip-dates {
            font-size: 0.9rem;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.35;
        }

        .announcement-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.65rem 0.85rem;
            margin-bottom: 0.45rem;
            transition: all 0.2s;
        }

        .announcement-box:last-child {
            margin-bottom: 0;
        }

        .announcement-box:hover {
            border-color: #00897b;
            box-shadow: 0 3px 10px rgba(0,0,0,0.04);
        }

        .announcement-box h5 {
            font-size: 0.85rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 3px 0;
        }

        .announcement-box p {
            font-size: 0.76rem;
            color: #64748b;
            margin: 0;
            line-height: 1.4;
        }

        /* WORKFLOW STEPS LIST */
        .guide-steps-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 7px;
            margin-bottom: 0.55rem;
        }

        .guide-step-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 7px 9px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 0;
            transition: background 0.2s;
        }

        .guide-step-row:hover {
            background: #f1f5f9;
        }

        .guide-num {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #00897b;
            color: #ffffff;
            font-weight: 800;
            font-size: 0.74rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .guide-content h6 {
            font-size: 0.8rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 1px 0;
        }

        .guide-content p {
            font-size: 0.72rem;
            color: #64748b;
            margin: 0;
            line-height: 1.32;
        }

        .rules-badge-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-left: 4px solid #f59e0b;
            padding: 7px 10px;
            border-radius: 8px;
            font-size: 0.73rem;
            color: #92400e;
            line-height: 1.35;
            margin-bottom: 0.5rem;
        }

        /* BUTANG NAVIGASI ONBOARDING */
        .step-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 0.6rem;
            padding-top: 0.6rem;
            border-top: 1px solid #f1f5f9;
        }

        .btn-step-next {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            flex: 1;
            padding: 0.65rem 1.1rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
        }

        .btn-step-next:hover {
            background: #00796b;
            transform: translateY(-1px);
        }

        .btn-step-prev {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 0.65rem 1rem;
            background: #ffffff;
            color: #475569;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-step-prev:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #1e293b;
        }

        .btn-skip-direct {
            background: none;
            border: none;
            color: #64748b;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: underline;
            padding: 6px 10px;
            border-radius: 6px;
            transition: color 0.2s;
        }

        .btn-skip-direct:hover {
            color: #00897b;
        }

        /* FORM LOG MASUK (LANGKAH 3) */
        .auth-form-group {
            margin-bottom: 0.9rem;
        }

        .auth-label {
            display: block;
            font-size: 0.8rem;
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
            font-size: 0.88rem;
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
            padding: 0.78rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
            margin-top: 0.25rem;
        }

        .login-btn:hover {
            background: #00796b;
            transform: translateY(-1px);
        }

        .divider-text {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1rem 0;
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

        /* Modal Lupa Kata Laluan (OTP E-mel) */
        .forgot-modal {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 1rem;
            box-sizing: border-box;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
        }

        .forgot-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(4px);
        }

        .forgot-modal-dialog {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 450px;
            max-height: calc(100vh - 32px);
            max-height: calc(100dvh - 32px);
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
            margin: auto;
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.18);
            padding: 1.65rem;
            box-sizing: border-box;
            border: 1px solid #e2e8f0;
            animation: modalFadeIn 0.22s ease-out;
        }

        .forgot-otp-input {
            width: 100%;
            padding: 13px 16px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            text-align: center;
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: 10px;
            color: #0f766e;
            background: #f8fafc;
            box-sizing: border-box;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .forgot-otp-input:focus {
            border-color: #00897b;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(0, 137, 123, 0.14);
        }

        .forgot-pw-reqs {
            list-style: none;
            padding: 10px 12px;
            margin: 8px 0 0;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            display: grid;
            grid-template-columns: 1fr;
            gap: 5px;
            font-size: 0.76rem;
            color: #64748b;
        }

        .forgot-pw-reqs li {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .forgot-pw-reqs li.met {
            color: #15803d;
            font-weight: 600;
        }

        @media (max-width: 576px) {
            .forgot-modal {
                padding: 0.75rem;
            }
            .forgot-modal-dialog {
                max-height: calc(100vh - 24px);
                max-height: calc(100dvh - 24px);
                padding: 1.25rem 1.1rem;
                border-radius: 15px;
            }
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

        .footer-links {
            margin-top: 1.2rem;
            text-align: center;
            font-size: 0.82rem;
            color: #64748b;
        }

        .footer-links p {
            margin: 0 0 0.4rem 0;
            font-size: 0.82rem;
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

        @media (max-width: 1200px) {
            .login-visual-side {
                padding: 1.75rem 1.75rem 1.5rem 1.75rem;
            }
            .visual-title {
                font-size: 2rem;
            }
            .visual-info-panel {
                grid-template-columns: 1fr;
            }
            .visual-footer-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
            .login-form-side {
                padding: 1.25rem 1.5rem;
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
            .visual-glass-box {
                padding: 12px 14px;
            }
            .visual-footer-info {
                font-size: 0.75rem;
                padding-top: 0.75rem;
            }
            .login-form-side {
                padding: 1.35rem 1rem 1.85rem 1rem;
            }
            .guide-steps-grid {
                grid-template-columns: 1fr;
            }
            .onboarding-stepper::before {
                left: 1.75rem;
                right: 1.75rem;
            }
            .step-actions {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body class="login-body">
    <div class="login-split-container">
        <!-- Visual Side (Belah Kiri) -->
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
                    Sistem Permohonan & Pendaftaran Peniaga Bazar Ramadan anjuran Majlis Perbandaran Muar.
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

            <?php
            $manualPdfRelPath = 'assets/docs/manual_peniaga.pdf';
            $hasManualPdf = file_exists(__DIR__ . '/' . $manualPdfRelPath);
            ?>
            <div class="visual-bottom-section">
                <div class="visual-info-panel">
                    <!-- Syarat Ringkas & Dokumen -->
                    <div class="visual-glass-box">
                        <div class="visual-glass-title">
                            <i class="bi bi-clipboard2-check-fill"></i> Syarat Ringkas &amp; Dokumen
                        </div>
                        <ul class="visual-syarat-list">
                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Pemegang No. IC kod negeri Johor <strong>01, 21, 22, 23, 24</strong> &amp; beralamat <strong>Poskod Daerah Muar</strong> sahaja.</span>
                            </li>
                            <li>
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Setiap <strong>1 No. IC</strong> hanya dibenarkan membuat <strong>1 permohonan sahaja</strong> setahun.</span>
                            </li>
                            <li>
                                <i class="bi bi-file-earmark-pdf-fill" style="color:#fca5a5;"></i>
                                <span><strong>Dokumen PDF:</strong> Kad Pengenalan, Sijil SSM, Buku/Kad Suntikan Anti-Tifoid &amp; Sijil Pengendali Makanan.</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Kadar Bayaran & Manual Pengguna -->
                    <div class="visual-glass-box" style="display:flex; flex-direction:column; justify-content:space-between;">
                        <div>
                            <div class="visual-glass-title">
                                <i class="bi bi-cash-coin"></i> Kadar Bayaran Petak
                            </div>
                            <div class="visual-rate-row">
                                <span>1 Petak / Petak Berbakar</span>
                                <span class="visual-rate-price">RM230</span>
                            </div>
                            <div class="visual-rate-row">
                                <span>2 Petak</span>
                                <span class="visual-rate-price">RM460</span>
                            </div>
                        </div>

                        <?php if ($hasManualPdf): ?>
                            <a href="<?= htmlspecialchars($manualPdfRelPath) ?>" target="_blank" class="btn-user-manual">
                                <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                            </a>
                        <?php else: ?>
                            <button type="button" class="btn-user-manual" onclick="alert('Fail Manual Pengguna (PDF) akan dimuat naik tidak lama lagi.');">
                                <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                            </button>
                        <?php endif; ?>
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
        </div>

        <!-- Form & Onboarding Side (Belah Kanan) -->
        <div class="login-form-side">
            <div class="login-box">
                <!-- Brand Header -->
                <a href="login_peniaga.php" class="side-brand">
                    <img src="assets/images/logo.png" alt="MPM Logo" onerror="this.src='logo.png'">
                    <span class="side-brand-title">SMART BAZAR<span>@MUAR</span></span>
                    <span class="side-brand-sub">Majlis Perbandaran Muar</span>
                </a>

                <!-- Stepper Progress Header -->
                <div class="onboarding-stepper" id="onboardingStepper">
                    <button type="button" class="stepper-step active" id="stepBtn-1" onclick="clickStep(1)">
                        <div class="stepper-circle"><i class="bi bi-megaphone"></i></div>
                        <span class="stepper-label">1. Maklumat</span>
                    </button>
                    <button type="button" class="stepper-step step-blocked" id="stepBtn-2" onclick="clickStep(2)">
                        <div class="stepper-circle"><i class="bi bi-journal-check"></i></div>
                        <span class="stepper-label">2. Panduan</span>
                    </button>
                    <button type="button" class="stepper-step step-blocked" id="stepBtn-3" onclick="clickStep(3)">
                        <div class="stepper-circle"><i class="bi bi-box-arrow-in-right"></i></div>
                        <span class="stepper-label">3. Log Masuk</span>
                    </button>
                </div>

                <!-- Notis Sekatan Melangkau Langkah -->
                <div id="stepperBlockedNotice" style="display:none; background:#fffbeb; border:1px solid #fde68a; border-left:4px solid #f59e0b; color:#92400e; padding:8px 12px; border-radius:8px; font-size:0.78rem; margin-bottom:12px; animation:fadeInSlide 0.2s ease-out;">
                    <i class="bi bi-exclamation-triangle-fill me-1 text-warning"></i>
                    <span id="stepperBlockedNoticeText"></span>
                </div>

                <!-- ========================================================
                     LANGKAH 1: MAKLUMAT & HEBAHAN TERKINI
                ========================================================= -->
                <div class="step-pane active" id="pane-1">
                    <div class="pane-badge">
                        <i class="bi bi-bell-fill"></i> Pengumuman &amp; Sesi Terkini
                    </div>
                    <h2 class="pane-title">Maklumat Terkini</h2>
                    <p class="pane-desc">
                        Sila semak maklumat dan status sesi permohonan tapak Bazar Ramadan Majlis Perbandaran Muar terkini.
                    </p>

                    <!-- Status Pembukaan & Tarikh Sesi -->
                    <?php if ($activeInfo): ?>
                        <?php
                        $startDtStr = $activeInfo['tarikh_mula'] . ' ' . $activeInfo['masa_mula'];
                        $closeDtStr = $activeInfo['tarikh_tutup'] . ' ' . $activeInfo['masa_tutup'];
                        $startFormatted = date('d/m/Y h:i A', strtotime($startDtStr));
                        $closeFormatted = date('d/m/Y h:i A', strtotime($closeDtStr));
                        ?>
                        <div class="countdown-strip">
                            <div class="countdown-strip-title">
                                <i class="bi bi-calendar-check"></i>
                                <?= htmlspecialchars($activeInfo['tajuk']) ?>
                            </div>
                            <div class="countdown-strip-dates">
                                <?= $startFormatted ?> &mdash; <?= $closeFormatted ?>
                            </div>
                            <div style="font-size:0.76rem; color:#a7f3d0; margin-top:4px;">
                                <i class="bi bi-info-circle me-1"></i> Permohonan dibuka secara dalam talian sepanjang tempoh di atas.
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="countdown-strip" style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%);">
                            <div class="countdown-strip-title">
                                <i class="bi bi-clock-history"></i> Makluman Sesi Permohonan
                            </div>
                            <div class="countdown-strip-dates">
                                Sesi Baharu Akan Ditetapkan Tidak Lama Lagi
                            </div>
                            <div style="font-size:0.76rem; color:#cbd5e1; margin-top:4px;">
                                Sila rujuk pengumuman rasmi MPM atau log masuk untuk persediaan dokumen.
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Senarai Hebahan Terkini (Poster / Gambar) -->
                    <div style="margin-bottom: 0.25rem;">
                        <div style="font-size: 0.76rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">
                            <i class="bi bi-megaphone me-1 text-teal"></i> Hebahan Rasmi Peniaga:
                        </div>

                        <?php
                        $hebahanBergambar = [];
                        if (!empty($pengumumanList)) {
                            foreach ($pengumumanList as $peng) {
                                $rawImg = trim((string)($peng['gambar'] ?? ''));
                                if ($rawImg === '') continue;

                                $resolvedImg = '';
                                if (preg_match('#^https?://#i', $rawImg)) {
                                    $resolvedImg = $rawImg;
                                } else {
                                    $norm = str_replace('\\', '/', $rawImg);
                                    $fname = basename($norm);
                                    $candidates = [
                                        'uploads/maklumat/' . $fname,
                                        'superadmin/uploads/maklumat/' . $fname,
                                        ltrim(str_replace('../', '', $norm), '/')
                                    ];
                                    foreach (array_unique($candidates) as $cand) {
                                        if ($cand !== '' && is_file(__DIR__ . '/' . $cand)) {
                                            $resolvedImg = $cand;
                                            break;
                                        }
                                    }
                                }

                                if ($resolvedImg !== '') {
                                    $hebahanBergambar[] = [
                                        'tajuk' => $peng['tajuk'] ?? 'Hebahan Rasmi',
                                        'src'   => $resolvedImg
                                    ];
                                }
                            }
                        }
                        ?>

                        <?php if (!empty($hebahanBergambar)): ?>
                            <?php foreach ($hebahanBergambar as $hb): ?>
                                <div class="announcement-box" style="padding: 6px; overflow: hidden;">
                                    <a href="<?= htmlspecialchars($hb['src'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" title="Klik untuk lihat gambar penuh" style="display: block;">
                                        <img
                                            src="<?= htmlspecialchars($hb['src'], ENT_QUOTES, 'UTF-8') ?>"
                                            alt="<?= htmlspecialchars($hb['tajuk'], ENT_QUOTES, 'UTF-8') ?>"
                                            style="width: 100%; height: auto; max-height: 260px; object-fit: contain; border-radius: 8px; display: block; background: #f8fafc;">
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="announcement-box" style="text-align: center; padding: 1.1rem 0.9rem;">
                                <p style="margin: 0; color: #64748b; font-size: 0.84rem; font-weight: 500;">Tiada hebahan buat masa ini.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Navigation Action Buttons (Step 1) -->
                    <div class="step-actions" style="justify-content: flex-end;">
                        <button type="button" class="btn-step-next" onclick="proceedFromStep1()">
                            <span>Seterusnya: Panduan &amp; Syarat</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- ========================================================
                     LANGKAH 2: PANDUAN & SYARAT KELAYAKAN
                ========================================================= -->
                <div class="step-pane" id="pane-2">
                    <div class="pane-badge" style="background: #e0f2fe; color: #0284c7;">
                        <i class="bi bi-file-earmark-ruled-fill"></i> Garis Panduan Permohonan
                    </div>
                    <h2 class="pane-title">Panduan &amp; Syarat</h2>
                    <p class="pane-desc">
                        Ikuti aliran mudah permohonan dan pastikan anda memenuhi syarat kelayakan penjaja MPM.
                    </p>

                    <!-- 4 Langkah Mudah -->
                    <div class="guide-steps-grid">
                        <div class="guide-step-row">
                            <div class="guide-num">1</div>
                            <div class="guide-content">
                                <h6>Lengkapkan Profil</h6>
                                <p>Log masuk &amp; lengkapkan No. KP 12 digit, no telefon serta alamat.</p>
                            </div>
                        </div>

                        <div class="guide-step-row">
                            <div class="guide-num">2</div>
                            <div class="guide-content">
                                <h6>Sediakan Dokumen PDF</h6>
                                <p>Sediakan PDF: Kad Pengenalan, SSM, Anti-Tifoid &amp; Pengendali Makanan.</p>
                            </div>
                        </div>

                        <div class="guide-step-row">
                            <div class="guide-num">3</div>
                            <div class="guide-content">
                                <h6>Pilih Lokasi &amp; Hantar</h6>
                                <p>Pilih lokasi bazar sekitar Muar &amp; kategori jualan, lalu hantar.</p>
                            </div>
                        </div>

                        <div class="guide-step-row">
                            <div class="guide-num">4</div>
                            <div class="guide-content">
                                <h6>Semakan &amp; E-mel</h6>
                                <p>Status semakan &amp; notis cabutan undi dihantar ke e-mel berdaftar.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Syarat Kelayakan Utama -->
                    <div class="rules-badge-box">
                        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i> Syarat Penting:</strong>
                        Pemohon wajib warganegara Malaysia (18 tahun ke atas). Suntikan Anti-Tifoid wajib sah bagi penjaja makanan &amp; minuman. Pemohon dilarang sama sekali menyewakan petak kepada pihak lain.
                    </div>

                    <!-- Kotak Persetujuan Syarat (Tick Box) -->
                    <div id="agreementContainer" style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 8px 11px; margin-bottom: 0.25rem; transition: all 0.2s ease;">
                        <label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer; margin: 0; user-select: none;">
                            <input type="checkbox" id="agreeSyaratCheck" onchange="toggleAgreeSyarat(this)" style="width: 16px; height: 16px; margin-top: 2px; accent-color: #00897b; cursor: pointer; flex-shrink: 0;">
                            <span style="font-size: 0.76rem; color: #1e293b; line-height: 1.35; font-weight: 500;">
                                Saya telah membaca, memahami dan <strong>bersetuju dengan segala syarat kelayakan &amp; peraturan permohonan</strong> yang ditetapkan oleh Majlis Perbandaran Muar.
                            </span>
                        </label>
                    </div>

                    <!-- Navigation Action Buttons (Step 2) -->
                    <div class="step-actions">
                        <button type="button" class="btn-step-prev" onclick="goToStep(1)">
                            <i class="bi bi-arrow-left"></i>
                            <span>Kembali</span>
                        </button>
                        <button type="button" class="btn-step-next" id="btnStep2Next" onclick="proceedFromStep2()">
                            <span>Seterusnya: Log Masuk</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- ========================================================
                     LANGKAH 3: BORANG LOG MASUK PENIAGA
                ========================================================= -->
                <div class="step-pane" id="pane-3">
                    <div class="pane-badge">
                        <i class="bi bi-shield-lock-fill"></i> Log Masuk Portal
                    </div>
                    <h2 class="pane-title">Selamat Datang Peniaga</h2>
                    <p class="pane-desc">
                        Sila log masuk untuk membuat atau menyemak status permohonan petak Bazar Ramadan anda.
                    </p>

                    <!-- Mesej Maklumat / Info -->
                    <?php if (!empty($info_msg)): ?>
                        <div style="width: 100%; box-sizing: border-box; background: #f0fdfa; border: 1px solid #99f6e4; color: #0f766e; padding: 0.65rem 0.9rem; border-radius: 10px; font-size: 0.85rem; margin-bottom: 1rem; display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-info-circle-fill" style="color: #0d9488; font-size: 1.1rem; flex-shrink: 0;"></i>
                            <div><?= htmlspecialchars($info_msg) ?></div>
                        </div>
                    <?php endif; ?>

                    <!-- Mesej Ralat -->
                    <?php if (!empty($error)): ?>
                        <div class="alert-error" style="align-items: flex-start;">
                            <i class="bi bi-exclamation-triangle-fill" style="margin-top: 2px; font-size: 1.1rem; flex-shrink: 0;"></i>
                            <div>
                                <div><?= htmlspecialchars($error) ?></div>
                                <?php if (!empty($error_detail)): ?>
                                    <small style="display: block; margin-top: 4px; color: #991b1b; font-size: 0.78rem;">Ralat: <?= htmlspecialchars($error_detail) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Form Log Masuk Peniaga (Username / Email & Password) -->
                    <form method="POST" action="login_peniaga.php" style="margin-bottom: 0.5rem;">
                        <?= csrfField() ?>
                        <?php
                        $loginNext = trim((string)($_GET['next'] ?? ($_POST['next'] ?? '')));
                        $loginNextId = (int)($_GET['id'] ?? ($_POST['next_id'] ?? 0));
                        if ($loginNext === 'kemaskini' && $loginNextId > 0):
                        ?>
                            <input type="hidden" name="next" value="kemaskini">
                            <input type="hidden" name="next_id" value="<?= $loginNextId ?>">
                        <?php endif; ?>
                        <div class="auth-form-group">
                            <label class="auth-label" for="username">Username atau E-mel Peniaga</label>
                            <div class="auth-input-wrap">
                                <input type="text" id="username" name="username" class="auth-input" placeholder="cth: peniaga1 atau peniaga@gmail.com" required autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="auth-form-group">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.35rem;">
                                <label class="auth-label" for="password" style="margin-bottom:0;">Kata Laluan</label>
                                <a href="reset_password.php" onclick="openForgotModal(event)" style="font-size:0.76rem; color:#00897b; text-decoration:none; font-weight:600;">Lupa Kata Laluan?</a>
                            </div>
                            <div class="auth-input-wrap">
                                <input type="password" id="password" name="password" class="auth-input" placeholder="Masukkan kata laluan" required autocomplete="current-password">
                                <button type="button" class="toggle-pw" onclick="togglePasswordVisibility('password', this)" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="login-btn">
                            <i class="bi bi-box-arrow-in-right"></i> Log Masuk ke Portal
                        </button>
                    </form>

                    <!-- Pautan Footer -->
                    <div class="footer-links">
                        <p>Belum ada akaun peniaga? <a href="register_peniaga.php">Daftar Peniaga Baharu</a></p>
                        <p>Staf MPM? <a href="login_administrator.php">Log Masuk Staf</a></p>
                        <p style="margin-top:0.6rem;">
                            <button type="button" onclick="goToStep(1)" style="background:none; border:none; color:#64748b; font-size:0.8rem; cursor:pointer; text-decoration:underline;">
                                <i class="bi bi-arrow-left me-1"></i> Kembali ke Maklumat &amp; Panduan
                            </button>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ONBOARDING STEPPER LOGIC (Next, Next, Next -> Login)
        let currentStep = <?= $initialStep ?>;
        let noticeTimer = null;

        function showStepNotice(msg) {
            const box = document.getElementById('stepperBlockedNotice');
            const text = document.getElementById('stepperBlockedNoticeText');
            if (!box || !text) return;

            text.innerText = msg;
            box.style.display = 'block';

            if (noticeTimer) clearTimeout(noticeTimer);
            noticeTimer = setTimeout(() => {
                box.style.display = 'none';
            }, 4000);
        }

        function clickStep(step) {
            if (step > currentStep) {
                // Block melangkau ke hadapan
                if (currentStep === 1) {
                    showStepNotice('Langkah ke hadapan disekat: Sila semak maklumat dan klik butang "Seterusnya: Panduan & Syarat" di bawah untuk meneruskan.');
                } else if (currentStep === 2) {
                    showStepNotice('Langkah ke hadapan disekat: Sila baca, tandakan kotak persetujuan syarat kelayakan dan klik butang "Seterusnya: Log Masuk" di bawah.');
                }
                return false;
            }
            goToStep(step, true);
        }

        function proceedFromStep1() {
            goToStep(2, true);
        }

        function goToStep(step, force = false) {
            if (step < 1 || step > 3) return;

            // Block jika cuba melangkau ke hadapan
            if (!force && step > currentStep) {
                clickStep(step);
                return;
            }

            // Sembunyikan notis amaran
            const box = document.getElementById('stepperBlockedNotice');
            if (box) box.style.display = 'none';

            currentStep = step;

            // Kemaskini pane paparan
            for (let i = 1; i <= 3; i++) {
                const pane = document.getElementById('pane-' + i);
                const btn = document.getElementById('stepBtn-' + i);

                if (pane) {
                    if (i === step) {
                        pane.classList.add('active');
                    } else {
                        pane.classList.remove('active');
                    }
                }

                if (btn) {
                    btn.classList.remove('active', 'completed', 'step-blocked');

                    if (i === step) {
                        btn.classList.add('active');
                        btn.style.cursor = 'default';
                    } else if (i < step) {
                        btn.classList.add('completed');
                        btn.style.cursor = 'pointer';
                    } else {
                        // i > step: Sekat langkah kehadapan
                        btn.classList.add('step-blocked');
                        btn.style.cursor = 'not-allowed';
                    }
                }
            }

            // Scroll ke bahagian atas form
            const formSide = document.querySelector('.login-form-side');
            if (formSide) {
                formSide.scrollTop = 0;
            }
        }

        // Tunjuk/Sembunyi Kata Laluan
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

        // ─── Pengesahan Persetujuan Syarat (Langkah 2) ───
        function toggleAgreeSyarat(chk) {
            const container = document.getElementById('agreementContainer');
            if (!container) return;
            if (chk.checked) {
                container.style.borderColor = '#00897b';
                container.style.backgroundColor = '#f0fdf4';
            } else {
                container.style.borderColor = '#cbd5e1';
                container.style.backgroundColor = '#f8fafc';
            }
        }

        function proceedFromStep2() {
            const chk = document.getElementById('agreeSyaratCheck');
            const container = document.getElementById('agreementContainer');

            if (!chk || !chk.checked) {
                if (container) {
                    container.style.borderColor = '#ef4444';
                    container.style.backgroundColor = '#fef2f2';
                    container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                alert('Sila tandakan kotak persetujuan syarat terlebih dahulu sebelum meneruskan ke log masuk.');
                if (chk) chk.focus();
                return;
            }

            // Simpan status persetujuan dalam tab sesi (sessionStorage)
            sessionStorage.setItem('peniaga_onboarding_agreed', '1');
            goToStep(3, true);
        }

        // Mulakan mengikut langkah awal
        document.addEventListener('DOMContentLoaded', function() {
            const hasAgreed = sessionStorage.getItem('peniaga_onboarding_agreed');
            const urlParams = new URLSearchParams(window.location.search);
            const stepParam = urlParams.get('step');

            // Jika dalam tab ini pengguna pernah setuju, atau dipanggil dengan ?step=login, atau ralat POST
            if (hasAgreed === '1' || stepParam === 'login' || <?= $initialStep ?> === 3) {
                const chk = document.getElementById('agreeSyaratCheck');
                if (chk) {
                    chk.checked = true;
                    toggleAgreeSyarat(chk);
                }
                sessionStorage.setItem('peniaga_onboarding_agreed', '1');
                goToStep(3, true);
            } else {
                // Tab baharu: Mula dari Maklumat Terkini
                goToStep(1, true);
            }
        });

        // ─── Modal Lupa Kata Laluan (OTP E-mel 3 Langkah) ───
        const forgotOtpState = {
            email: '',
            maskedEmail: '',
            role: 'peniaga',
            resetToken: '',
            identifier: ''
        };

        function showForgotAlert(type, msg) {
            const alertBox = document.getElementById('modalForgotAlert');
            if (!alertBox) return;
            if (!msg) {
                alertBox.style.display = 'none';
                return;
            }
            if (type === 'success') {
                alertBox.style.cssText = 'display:block; background:#f0fdf4; border:1px solid #bbf7d0; border-left:4px solid #16a34a; color:#15803d; padding:11px 13px; border-radius:10px; font-size:0.82rem; margin-bottom:14px; line-height:1.45;';
                alertBox.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> ' + msg;
            } else {
                alertBox.style.cssText = 'display:block; background:#fef2f2; border:1px solid #fecaca; border-left:4px solid #ef4444; color:#dc2626; padding:10px 12px; border-radius:8px; font-size:0.82rem; margin-bottom:12px; line-height:1.45;';
                alertBox.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1"></i> ' + msg;
            }
        }

        function setForgotStep(step) {
            document.getElementById('forgotStep1').style.display = (step === 1) ? 'block' : 'none';
            document.getElementById('forgotStep2').style.display = (step === 2) ? 'block' : 'none';
            document.getElementById('forgotStep3').style.display = (step === 3) ? 'block' : 'none';
            const titleEl = document.getElementById('forgotModalTitle');
            if (titleEl) {
                if (step === 1) titleEl.textContent = 'Lupa Kata Laluan?';
                if (step === 2) titleEl.textContent = 'Pengesahan OTP';
                if (step === 3) titleEl.textContent = 'Tetapkan Kata Laluan Baharu';
            }
            const dlg = document.querySelector('#forgotPasswordModal .forgot-modal-dialog');
            if (dlg) dlg.scrollTop = 0;
        }

        function openForgotModal(e) {
            if (e) e.preventDefault();
            document.getElementById('forgotPasswordModal').style.display = 'flex';
            showForgotAlert('', '');
            setForgotStep(1);
            forgotOtpState.email = '';
            forgotOtpState.maskedEmail = '';
            forgotOtpState.resetToken = '';
            const input = document.getElementById('modalForgotInput');
            input.value = document.getElementById('username') ? document.getElementById('username').value.trim() : '';
            document.getElementById('modalForgotOtpInput').value = '';
            document.getElementById('modalForgotNewPw').value = '';
            document.getElementById('modalForgotConfirmPw').value = '';
            updateForgotPwStrength();
            setTimeout(() => input.focus(), 150);
        }

        function closeForgotModal() {
            document.getElementById('forgotPasswordModal').style.display = 'none';
        }

        async function submitForgotSendOtp(isResend = false) {
            const input = document.getElementById('modalForgotInput');
            const val = isResend ? (forgotOtpState.identifier || input.value.trim()) : input.value.trim();
            const btn = isResend ? document.getElementById('modalForgotResendBtn') : document.getElementById('modalForgotSubmitBtn');

            if (!val) {
                showForgotAlert('error', 'Sila masukkan alamat e-mel atau username akaun anda.');
                return;
            }

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menghantar OTP...';
            showForgotAlert('', '');

            const fd = new FormData();
            fd.append('action', 'send_otp');
            fd.append('portal', 'peniaga');
            fd.append('email', val);

            try {
                const res = await fetch('api/forgot_password.php', { method: 'POST', body: fd });
                const data = await res.json();

                if (data.status === 'success') {
                    forgotOtpState.identifier = val;
                    forgotOtpState.email = data.email || '';
                    forgotOtpState.maskedEmail = data.masked_email || '';
                    forgotOtpState.role = data.role || 'peniaga';

                    const emailLbl = document.getElementById('forgotOtpEmailLabel');
                    if (emailLbl) emailLbl.textContent = forgotOtpState.maskedEmail || 'emel berdaftar anda';

                    setForgotStep(2);
                    showForgotAlert('success', data.message);
                    const otpInput = document.getElementById('modalForgotOtpInput');
                    otpInput.value = '';
                    setTimeout(() => otpInput.focus(), 150);
                } else {
                    showForgotAlert('error', data.message || 'Gagal menghantar kod OTP.');
                }
            } catch (err) {
                showForgotAlert('error', 'Ralat sambungan ke pelayan. Sila cuba lagi.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }

        async function submitForgotVerifyOtp() {
            const otpInput = document.getElementById('modalForgotOtpInput');
            const otp = otpInput.value.replace(/\D/g, '').trim();
            const btn = document.getElementById('modalForgotVerifyBtn');

            if (!/^[0-9]{6}$/.test(otp)) {
                showForgotAlert('error', 'Sila masukkan kod OTP 6 digit yang dihantar ke e-mel anda.');
                otpInput.focus();
                return;
            }

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengesahkan...';
            showForgotAlert('', '');

            const fd = new FormData();
            fd.append('action', 'verify_otp');
            fd.append('email', forgotOtpState.email);
            fd.append('role', forgotOtpState.role);
            fd.append('otp', otp);

            try {
                const res = await fetch('api/forgot_password.php', { method: 'POST', body: fd });
                const data = await res.json();

                if (data.status === 'success') {
                    forgotOtpState.resetToken = data.reset_token || '';
                    setForgotStep(3);
                    showForgotAlert('success', data.message);
                    setTimeout(() => document.getElementById('modalForgotNewPw').focus(), 150);
                } else {
                    showForgotAlert('error', data.message || 'Kod OTP tidak sah.');
                }
            } catch (err) {
                showForgotAlert('error', 'Ralat sambungan ke pelayan. Sila cuba lagi.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }

        function updateForgotPwStrength() {
            const pw = document.getElementById('modalForgotNewPw')?.value || '';
            const cfm = document.getElementById('modalForgotConfirmPw')?.value || '';
            const bar = document.getElementById('forgotStrengthBar');
            const txt = document.getElementById('forgotStrengthText');
            const fb = document.getElementById('forgotMatchFeedback');

            const hasLen = pw.length >= 8;
            const hasCase = /[A-Z]/.test(pw) && /[a-z]/.test(pw);
            const hasNum = /[0-9]/.test(pw);
            const hasSym = /[^A-Za-z0-9]/.test(pw);

            const toggleReq = (id, met) => {
                const el = document.getElementById(id);
                if (!el) return;
                el.classList.toggle('met', met);
                const icon = el.querySelector('i');
                if (icon) icon.className = met ? 'bi bi-check-circle-fill' : 'bi bi-circle';
            };
            toggleReq('fReqLen', hasLen);
            toggleReq('fReqCase', hasCase);
            toggleReq('fReqNum', hasNum);
            toggleReq('fReqSym', hasSym);

            const score = [hasLen, hasCase, hasNum, hasSym].filter(Boolean).length;
            if (bar && txt) {
                if (!pw) {
                    bar.style.width = '0%';
                    bar.style.background = '#e2e8f0';
                    txt.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#94a3b8;">Belum diisi</span>';
                } else if (score <= 1) {
                    bar.style.width = '25%';
                    bar.style.background = '#ef4444';
                    txt.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ef4444;">Lemah</span>';
                } else if (score === 2) {
                    bar.style.width = '50%';
                    bar.style.background = '#f59e0b';
                    txt.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#f59e0b;">Sederhana</span>';
                } else if (score === 3) {
                    bar.style.width = '75%';
                    bar.style.background = '#3b82f6';
                    txt.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#3b82f6;">Baik</span>';
                } else {
                    bar.style.width = '100%';
                    bar.style.background = '#10b981';
                    txt.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#10b981;">Kukuh</span>';
                }
            }

            if (fb) {
                if (!cfm) {
                    fb.innerHTML = '';
                } else if (pw === cfm) {
                    fb.innerHTML = '<span style="color:#10b981; font-weight:600;"><i class="bi bi-check-circle"></i> Kata laluan sepadan</span>';
                } else {
                    fb.innerHTML = '<span style="color:#ef4444; font-weight:600;"><i class="bi bi-x-circle"></i> Kata laluan tidak sepadan</span>';
                }
            }
        }

        async function submitForgotResetPassword() {
            const pw = document.getElementById('modalForgotNewPw').value;
            const cfm = document.getElementById('modalForgotConfirmPw').value;
            const btn = document.getElementById('modalForgotSavePwBtn');

            if (!pw || !cfm) {
                showForgotAlert('error', 'Sila isi kata laluan baharu dan pengesahan kata laluan.');
                return;
            }
            if (pw !== cfm) {
                showForgotAlert('error', 'Kata laluan baharu dan pengesahan tidak sepadan.');
                return;
            }

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';
            showForgotAlert('', '');

            const fd = new FormData();
            fd.append('action', 'reset_with_otp');
            fd.append('reset_token', forgotOtpState.resetToken);
            fd.append('password', pw);
            fd.append('confirm_password', cfm);

            try {
                const res = await fetch('api/forgot_password.php', { method: 'POST', body: fd });
                const data = await res.json();

                if (data.status === 'success') {
                    showForgotAlert('success', data.message);
                    btn.innerHTML = '<i class="bi bi-check-circle-fill"></i> Berjaya Disimpan';
                    setTimeout(() => {
                        closeForgotModal();
                        btn.disabled = false;
                        btn.innerHTML = origHtml;
                    }, 1800);
                } else {
                    showForgotAlert('error', data.message || 'Gagal menetapkan semula kata laluan.');
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            } catch (err) {
                showForgotAlert('error', 'Ralat sambungan ke pelayan. Sila cuba lagi.');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    </script>

    <!-- Modal Lupa Kata Laluan (OTP E-mel) -->
    <div id="forgotPasswordModal" class="forgot-modal" style="display:none;">
        <div class="forgot-modal-backdrop" onclick="closeForgotModal()"></div>
        <div class="forgot-modal-dialog">
            <div class="forgot-modal-header">
                <div style="display:flex; align-items:center; gap:12px;">
                    <div style="width:40px; height:40px; border-radius:50%; background:#e6f4f2; color:#00897b; display:flex; align-items:center; justify-content:center; font-size:1.2rem; flex-shrink:0;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <h5 id="forgotModalTitle" style="margin:0; font-size:1.1rem; font-weight:800; color:#0f172a;">Lupa Kata Laluan?</h5>
                        <p style="margin:0; font-size:0.75rem; color:#64748b; font-weight:600;">SMART BAZAR@MUAR</p>
                    </div>
                </div>
                <button type="button" onclick="closeForgotModal()" style="background:none; border:none; font-size:1.35rem; color:#94a3b8; cursor:pointer; line-height:1;">&times;</button>
            </div>
            <div class="forgot-modal-body">
                <div id="modalForgotAlert" style="display:none;"></div>

                <!-- Langkah 1: Masukkan E-mel / Username -->
                <div id="forgotStep1">
                    <p style="font-size:0.84rem; color:#475569; margin:0 0 14px 0; line-height:1.5;">
                        Masukkan alamat e-mel atau username akaun anda. Kod OTP 6 digit akan dihantar ke e-mel berdaftar anda untuk pengesahan.
                    </p>
                    <div class="auth-form-group" style="margin-bottom:16px;">
                        <label class="auth-label" for="modalForgotInput">E-mel atau Username Peniaga</label>
                        <div class="auth-input-wrap">
                            <input type="text" id="modalForgotInput" class="auth-input" placeholder="cth: peniaga@gmail.com atau peniaga1" onkeydown="if(event.key==='Enter'){event.preventDefault();submitForgotSendOtp(false);}">
                        </div>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <button type="button" onclick="closeForgotModal()" class="btn-step-prev" style="padding:0.75rem 1rem;">
                            Batal
                        </button>
                        <button type="button" id="modalForgotSubmitBtn" onclick="submitForgotSendOtp(false)" class="btn-step-next" style="margin:0;">
                            <i class="bi bi-envelope-fill"></i> Hantar Kod OTP
                        </button>
                    </div>
                </div>

                <!-- Langkah 2: Sahkan Kod OTP 6 Digit -->
                <div id="forgotStep2" style="display:none;">
                    <p style="font-size:0.84rem; color:#475569; margin:0 0 14px 0; line-height:1.55;">
                        Kod OTP 6 digit telah dihantar ke <strong id="forgotOtpEmailLabel">emel berdaftar anda</strong>. Sila masukkan kod tersebut dalam tempoh <strong>5 minit</strong>.
                    </p>
                    <div class="auth-form-group" style="margin-bottom:14px;">
                        <label class="auth-label" for="modalForgotOtpInput">Kod OTP (6 Digit)</label>
                        <input type="text" id="modalForgotOtpInput" class="forgot-otp-input" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,6)" onkeydown="if(event.key==='Enter'){event.preventDefault();submitForgotVerifyOtp();}">
                    </div>
                    <div style="display:flex; gap:10px; margin-bottom:10px;">
                        <button type="button" onclick="setForgotStep(1); showForgotAlert('','');" class="btn-step-prev" style="padding:0.72rem 1rem;">
                            Kembali
                        </button>
                        <button type="button" id="modalForgotVerifyBtn" onclick="submitForgotVerifyOtp()" class="btn-step-next" style="margin:0;">
                            <i class="bi bi-check-circle-fill"></i> Sahkan OTP
                        </button>
                    </div>
                    <div style="text-align:center;">
                        <button type="button" id="modalForgotResendBtn" onclick="submitForgotSendOtp(true)" style="background:none; border:none; color:#00897b; font-size:0.8rem; font-weight:700; cursor:pointer; padding:4px 8px;">
                            <i class="bi bi-arrow-clockwise"></i> Hantar Semula Kod OTP
                        </button>
                    </div>
                </div>

                <!-- Langkah 3: Tetapkan Kata Laluan Baharu -->
                <div id="forgotStep3" style="display:none;">
                    <div class="auth-form-group" style="margin-bottom:12px;">
                        <label class="auth-label" for="modalForgotNewPw">Kata Laluan Baharu</label>
                        <div class="auth-input-wrap">
                            <input type="password" id="modalForgotNewPw" class="auth-input" placeholder="Min 8 aksara" autocomplete="new-password" oninput="updateForgotPwStrength()">
                            <button type="button" class="toggle-pw" onclick="togglePasswordVisibility('modalForgotNewPw', this)" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div style="height:6px; border-radius:9999px; background:#e2e8f0; overflow:hidden; margin-top:8px; margin-bottom:4px;">
                            <div id="forgotStrengthBar" style="height:100%; width:0%; transition:all 0.25s; border-radius:9999px;"></div>
                        </div>
                        <div id="forgotStrengthText" style="font-size:0.75rem; color:#64748b; font-weight:600;">
                            Kekuatan Kata Laluan: <span style="color:#94a3b8;">Belum diisi</span>
                        </div>
                        <ul class="forgot-pw-reqs">
                            <li id="fReqLen"><i class="bi bi-circle"></i> Sekurang-kurangnya 8 aksara</li>
                            <li id="fReqCase"><i class="bi bi-circle"></i> Huruf besar &amp; huruf kecil</li>
                            <li id="fReqNum"><i class="bi bi-circle"></i> Sekurang-kurangnya 1 nombor</li>
                            <li id="fReqSym"><i class="bi bi-circle"></i> Sekurang-kurangnya 1 simbol khas (@, #, $, !)</li>
                        </ul>
                    </div>
                    <div class="auth-form-group" style="margin-bottom:16px;">
                        <label class="auth-label" for="modalForgotConfirmPw">Sahkan Kata Laluan Baharu</label>
                        <div class="auth-input-wrap">
                            <input type="password" id="modalForgotConfirmPw" class="auth-input" placeholder="Ulang kata laluan baharu" autocomplete="new-password" oninput="updateForgotPwStrength()" onkeydown="if(event.key==='Enter'){event.preventDefault();submitForgotResetPassword();}">
                            <button type="button" class="toggle-pw" onclick="togglePasswordVisibility('modalForgotConfirmPw', this)" aria-label="Tunjuk/Sembunyi Kata Laluan">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="forgotMatchFeedback" style="font-size:0.75rem; margin-top:4px; min-height:16px;"></div>
                    </div>
                    <button type="button" id="modalForgotSavePwBtn" onclick="submitForgotResetPassword()" class="btn-step-next" style="width:100%; margin:0;">
                        <i class="bi bi-check-circle-fill"></i> Simpan Kata Laluan Baharu
                    </button>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
