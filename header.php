<?php
require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
$userDisplayName = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? 'User');
$userDisplayPic = $_SESSION['google_picture'] ?? '';
$userDisplayEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');

// Dapatkan gambar profil Google terkini daripada pangkalan data jika belum ada dalam sesi
if (empty($_SESSION['google_picture']) && isset($conn) && $conn) {
    $peniagaCheckId = $_SESSION['peniaga_id'] ?? ($_SESSION['user_id'] ?? null);
    $peniagaCheckEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? null);
    if ($peniagaCheckId || $peniagaCheckEmail) {
        $checkStmt = $conn->prepare("SELECT google_picture FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
        if ($checkStmt) {
            $checkStmt->bind_param("is", $peniagaCheckId, $peniagaCheckEmail);
            $checkStmt->execute();
            $checkRes = $checkStmt->get_result();
            if ($checkRes && $pRow = $checkRes->fetch_assoc()) {
                if (!empty($pRow['google_picture'])) {
                    $_SESSION['google_picture'] = $pRow['google_picture'];
                    $userDisplayPic = $pRow['google_picture'];
                }
            }
            $checkStmt->close();
        }
    }
}

$base_url = '/bazar_mpm';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$isHomePage = ($currentPage === 'index.php' || $currentPage === '');

$userPeranan = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');

if ($userPeranan === 'Super Admin') {
    $dashboardLink = "$base_url/superadmin/dashboard.php";
    $profilLink = "$base_url/superadmin/profil.php";
    $permohonanLink = $dashboardLink;
    $kemaskiniLink = $dashboardLink;
} elseif ($userPeranan === 'Pentadbir' || $userPeranan === 'Admin' || $userPeranan === 'Pegawai') {
    $dashboardLink = "$base_url/admin/dashboard.php";
    $profilLink = "$base_url/admin/profil.php";
    $permohonanLink = $dashboardLink;
    $kemaskiniLink = $dashboardLink;
} elseif ($userPeranan === 'Peniaga' || $isLoggedIn) {
    $dashboardLink = "$base_url/peniaga/dashboard.php";
    $profilLink = "$base_url/peniaga/profil.php";
    $permohonanLink = "$base_url/peniaga/permohonan.php";
    $kemaskiniLink = "$base_url/peniaga/kemaskini.php";
} else {
    $dashboardLink = "$base_url/login_peniaga.php";
    $profilLink = "$base_url/login_peniaga.php";
    $permohonanLink = "$base_url/login_peniaga.php";
    $kemaskiniLink = "$base_url/login_peniaga.php";
}
?>

<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        /* =========================
           NAVBAR (SEBIJI GAMBAR 2)
        ========================= */

        .navbar,
        .navbar * {
            font-family: 'Outfit', sans-serif !important;
        }

        .navbar {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 1000;

            padding: 0.65rem 4%;
            min-height: 64px;
            box-sizing: border-box;

            display: flex;
            align-items: center;
            justify-content: space-between;

            transition: 0.3s ease;
        }

        /* Di halaman utama semasa berada di atas banner hero gelap */
        .navbar.navbar-transparent {
            background: transparent;
            color: #ffffff;
        }

        .navbar.navbar-transparent .logo-text,
        .navbar.navbar-transparent .logo-text strong {
            color: #ffffff;
        }

        .navbar.navbar-transparent .logo-text span {
            color: rgba(255, 255, 255, 0.85);
        }

        .navbar.navbar-transparent .nav-links > a,
        .navbar.navbar-transparent .nav-dropdown > a,
        .navbar.navbar-transparent .user-profile {
            color: #ffffff !important;
        }

        .navbar.navbar-transparent .nav-links > a:hover,
        .navbar.navbar-transparent .nav-dropdown > a:hover {
            color: #7fe3d5 !important;
        }

        /* Di halaman syarat/lokasi atau selepas discroll: latar putih & teks gelap */
        .navbar.scrolled,
        .navbar.navbar-solid {
            background: rgba(255, 255, 255, 0.98);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            color: #263238 !important;
        }

        .navbar.scrolled .logo-text,
        .navbar.navbar-solid .logo-text,
        .navbar.scrolled .logo-text strong,
        .navbar.navbar-solid .logo-text strong {
            color: #263238 !important;
        }

        .navbar.scrolled .logo-text span,
        .navbar.navbar-solid .logo-text span {
            color: #607d8b !important;
        }

        .navbar.scrolled .nav-links > a,
        .navbar.navbar-solid .nav-links > a,
        .navbar.scrolled .nav-dropdown > a,
        .navbar.navbar-solid .nav-dropdown > a {
            color: #263238 !important;
        }

        .navbar.scrolled .nav-links > a:hover,
        .navbar.navbar-solid .nav-links > a:hover,
        .navbar.scrolled .nav-dropdown > a:hover,
        .navbar.navbar-solid .nav-dropdown > a:hover {
            color: #168c83 !important;
        }

        .navbar.scrolled .user-profile,
        .navbar.navbar-solid .user-profile {
            color: #263238 !important;
        }

        /* Pautan di dalam menu dropdown MESTI KEKAL GELAP dengan latar putih (tidak terjejas oleh navbar-transparent) */
        .navbar .dropdown-menu,
        .navbar.navbar-transparent .dropdown-menu,
        .navbar.scrolled .dropdown-menu,
        .navbar.navbar-solid .dropdown-menu {
            background: #ffffff !important;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15) !important;
            border: 1px solid rgba(0, 0, 0, 0.08) !important;
        }

        .navbar .dropdown-menu a,
        .navbar.navbar-transparent .dropdown-menu a,
        .navbar.scrolled .dropdown-menu a,
        .navbar.navbar-solid .dropdown-menu a {
            color: #263238 !important;
            background: transparent !important;
            font-weight: 500 !important;
            font-size: 14px !important;
            padding: 10px 18px !important;
            display: block !important;
            white-space: nowrap !important;
            transition: all 0.2s ease !important;
        }

        .navbar .dropdown-menu a:hover,
        .navbar.navbar-transparent .dropdown-menu a:hover,
        .navbar.scrolled .dropdown-menu a:hover,
        .navbar.navbar-solid .dropdown-menu a:hover {
            color: #168c83 !important;
            background: #eef7f5 !important;
        }

        /* User profile dropdown */
        .navbar .user-dropdown a,
        .navbar.navbar-transparent .user-dropdown a,
        .navbar.scrolled .user-dropdown a,
        .navbar.navbar-solid .user-dropdown a {
            color: #263746 !important;
        }

        .navbar .user-dropdown a:hover,
        .navbar.navbar-transparent .user-dropdown a:hover,
        .navbar.scrolled .user-dropdown a:hover,
        .navbar.navbar-solid .user-dropdown a:hover {
            color: #168c83 !important;
            background: #f5f8f7 !important;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #0f172a;
            flex-shrink: 0;
        }

        .logo-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .logo-group img {
            height: 38px;
            width: auto;
            max-width: 44px;
            object-fit: contain;
            display: inline-block;
            vertical-align: middle;
        }

        .logo-group img.logo-mpm {
            height: 42px;
        }

        .logo-text {
            display: flex;
            flex-direction: column;
            justify-content: center;
            white-space: nowrap;
            flex-shrink: 0;
            font-family: 'Outfit', sans-serif !important;
        }

        .logo-text strong {
            display: block;
            font-size: 1.12rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.2px;
            white-space: nowrap;
            line-height: 1.2;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif !important;
        }

        .logo-text span {
            font-size: 0.74rem;
            color: #64748b;
            white-space: nowrap;
            line-height: 1.3;
            margin-top: 2px;
            display: block;
            font-family: 'Outfit', sans-serif !important;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .nav-links .dash-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #475569 !important;
            text-decoration: none;
            background: transparent;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .nav-links .dash-nav-link:hover {
            color: #00897b !important;
            background: #f0fdfa !important;
        }

        .nav-links .dash-nav-link.active:not(.dash-nav-link-cta) {
            color: #00897b !important;
            background: #e6f4f2 !important;
            font-weight: 700 !important;
        }

        .navbar .nav-links .dash-nav-link-cta,
        .navbar .nav-links .dash-nav-link-cta.active,
        .navbar.navbar-transparent .nav-links .dash-nav-link-cta,
        .navbar.scrolled .nav-links .dash-nav-link-cta,
        .navbar.navbar-solid .nav-links .dash-nav-link-cta {
            background: #00897b !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            border-radius: 8px !important;
            box-shadow: 0 2px 8px rgba(0, 137, 123, 0.25) !important;
        }

        .navbar .nav-links .dash-nav-link-cta:hover,
        .navbar.navbar-transparent .nav-links .dash-nav-link-cta:hover,
        .navbar.scrolled .nav-links .dash-nav-link-cta:hover,
        .navbar.navbar-solid .nav-links .dash-nav-link-cta:hover {
            background: #007267 !important;
            color: #ffffff !important;
            box-shadow: 0 3px 10px rgba(0, 137, 123, 0.35);
        }

        .navbar.navbar-transparent .nav-links .dash-nav-link {
            color: rgba(255, 255, 255, 0.92) !important;
        }

        .navbar.navbar-transparent .nav-links .dash-nav-link:hover {
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff !important;
        }

        .navbar.navbar-transparent .nav-links .dash-nav-link.active {
            background: rgba(255, 255, 255, 0.22);
            color: #ffffff !important;
        }

        .nav-button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            border-radius: 20px;

            background: #00897b;
            color: #ffffff !important;

            font-weight: 600 !important;
            text-decoration: none;
            transition: background 0.2s ease;
        }

        .nav-button:hover {
            background: #007267;
            color: #ffffff !important;
        }

        .nav-button i.bi-chevron-down {
            font-size: 11px;
            transition: transform 0.25s ease;
        }

        .login-dropdown.open .nav-button i.bi-chevron-down {
            transform: rotate(180deg);
        }

        /* Login Dropdown */
        .login-dropdown {
            position: relative;
        }

        .navbar .login-dropdown > a.nav-button,
        .navbar.navbar-transparent .login-dropdown > a.nav-button,
        .navbar.scrolled .login-dropdown > a.nav-button,
        .navbar.navbar-solid .login-dropdown > a.nav-button {
            color: #ffffff !important;
            background: #168c83 !important;
        }

        .navbar .login-dropdown > a.nav-button:hover,
        .navbar.navbar-transparent .login-dropdown > a.nav-button:hover,
        .navbar.scrolled .login-dropdown > a.nav-button:hover,
        .navbar.navbar-solid .login-dropdown > a.nav-button:hover {
            color: #ffffff !important;
            background: #11736c !important;
        }

        .login-dropdown .dropdown-menu {
            right: 0 !important;
            left: auto !important;
            min-width: 175px;
            border-radius: 10px;
            padding: 6px;
            margin-top: 6px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12) !important;
            border: 1px solid rgba(0, 0, 0, 0.08) !important;
            background: #ffffff !important;
        }

        .login-dropdown .dropdown-menu a {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            padding: 10px 14px !important;
            border-radius: 6px;
            font-size: 14px !important;
            color: #263238 !important;
            background: transparent !important;
            text-decoration: none;
            transition: all 0.2s ease !important;
        }

        .login-dropdown .dropdown-menu a i {
            font-size: 16px;
            color: #168c83;
            width: 18px;
            text-align: center;
            flex-shrink: 0;
            transition: transform 0.2s ease, color 0.2s ease;
        }

        .login-dropdown .dropdown-menu a:hover {
            background: #eef7f5 !important;
            color: #168c83 !important;
        }

        .login-dropdown .dropdown-menu a:hover i {
            color: #11736c;
            transform: scale(1.15);
        }

        .nav-dropdown {
            position: relative;
            flex-shrink: 0;
        }

        .nav-dropdown>a {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .dropdown-menu {
            display: none;

            position: absolute;
            top: calc(100% + 5px);
            left: 0;

            min-width: 150px;

            background: #ffffff;

            border-radius: 8px;

            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);

            padding: 5px 0;

            z-index: 99999;
        }

        .nav-dropdown.open .dropdown-menu {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 10px 16px;
            color: #263238;
            white-space: nowrap;
        }

        .dropdown-menu a:hover {
            background: #f1f7f4;
        }



        .user-profile {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 12px 4px 6px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            border-radius: 30px;
            color: #263238;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s ease;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }

        .user-profile:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .user-profile img {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
        }

        .user-menu {
            position: relative;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 6px 10px;
            border: none;
            background: transparent;
            border-radius: 25px;
            color: #263238;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .user-profile:hover {
            background: #f1f5f4;
        }

        .user-profile img,
        .profile-placeholder {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            object-fit: cover;
        }

        .profile-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #168c83;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
        }

        .user-profile i {
            font-size: 11px;
            margin-left: 2px;
        }

        .user-dropdown {
            display: none;
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 250px;
            background: #ffffff;
            border: 1px solid #e3ebe9;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.10);
            overflow: hidden;
            z-index: 9999;
        }

        .user-dropdown.show {
            display: block;
        }

        .user-info {
            padding: 16px;
        }

        .user-info strong {
            display: block;
            color: #263746;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .user-info span {
            display: block;
            color: #687477;
            font-size: 13px;
            word-break: break-word;
        }

        .dropdown-divider {
            height: 1px;
            background: #edf1f0;
        }

        .user-dropdown>a {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 12px 16px;
            color: #263746;
            font-size: 14px;
            text-decoration: none;
            transition: 0.2s ease;
        }

        .user-dropdown>a:hover {
            background: #f5f8f7;
        }

        .user-dropdown>a i {
            font-size: 16px;
        }

        /* =========================================================
   MOBILE RESPONSIVE NAVBAR
   BAZAR RAMADAN MPM
========================================================= */

        /* =========================================================
   MOBILE NAVBAR
   保留所有 Logo / Navigation / Login / User
========================================================= */

        @media (max-width: 768px) {

            /* =========================
       NAVBAR
    ========================= */

            .navbar {
                padding: 8px 12px;

                min-height: 58px;

                box-sizing: border-box;

                background: rgba(255, 255, 255, 0.97);

                color: #263238;

                gap: 8px;
            }


            /* =========================
       LOGO AREA
    ========================= */

            .logo-area {
                gap: 5px;

                flex-shrink: 0;

                min-width: 0;
            }


            /* =========================
       3 LOGOS
    ========================= */

            .logo-group {
                gap: 2px;

                flex-shrink: 0;
            }

            .logo-group img {
                width: 38px;
                height: 38px;

                object-fit: contain;
            }


            /* =========================
       LOGO TEXT
    ========================= */

            .logo-text {
                margin-left: 3px;

                min-width: 0;

                max-width: 155px;
            }

            .logo-text strong {
                font-size: 12px;

                line-height: 1.2;

                white-space: nowrap;

                overflow: hidden;

                text-overflow: ellipsis;
            }

            .logo-text span {
                display: block;

                font-size: 8px;

                line-height: 1.3;

                white-space: nowrap;

                overflow: hidden;

                text-overflow: ellipsis;

                opacity: 0.8;
            }


            /* =========================
       NAVIGATION AREA
    ========================= */

            .nav-links {
                display: flex;
                align-items: center;
                gap: 10px;

                flex: 1;
                min-width: 0;

                white-space: nowrap;

                overflow: visible;
            }


            /* Hide scrollbar */

            .nav-links::-webkit-scrollbar {
                display: none;
            }


            /* =========================
       NORMAL NAV LINKS
    ========================= */

            .nav-links>a {
                flex-shrink: 0;

                font-size: 11px;

                padding: 6px 2px;

                white-space: nowrap;
            }


            /* =========================
       DROPDOWN
    ========================= */

            .nav-dropdown {
                position: relative;
            }

            .dropdown-menu {
                display: none;
                position: absolute;

                top: calc(100% + 5px);
                left: 0;

                min-width: 150px;

                background: #ffffff;
                border-radius: 8px;

                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);

                padding: 5px 0;

                z-index: 99999;
            }

            .nav-dropdown.open .dropdown-menu {
                display: block;
            }

            .dropdown-menu a {
                display: block;

                padding: 10px 12px;

                color: #263238;

                font-size: 12px;

                white-space: nowrap;
            }



            /* =========================
       LOGIN BUTTON
    ========================= */

            .nav-button {
                flex-shrink: 0;

                padding: 7px 12px;

                border-radius: 18px;

                font-size: 11px !important;

                white-space: nowrap;
                gap: 4px;
            }

            .nav-button i.bi-chevron-down {
                font-size: 9px;
            }

            .login-dropdown .dropdown-menu {
                right: 0 !important;
                left: auto !important;
                min-width: 150px;
                padding: 4px;
            }

            .login-dropdown .dropdown-menu a {
                padding: 8px 10px !important;
                font-size: 11px !important;
                gap: 8px !important;
            }

            .login-dropdown .dropdown-menu a i {
                font-size: 13px;
                width: 15px;
            }


            /* =========================
       USER PROFILE
    ========================= */

            .user-menu {
                flex-shrink: 0;
            }

            .user-profile {
                padding: 4px 6px;

                gap: 5px;

                font-size: 11px;

                white-space: nowrap;
            }


            .user-profile img,
            .profile-placeholder {
                width: 28px;
                height: 28px;

                flex-shrink: 0;
            }


            .profile-placeholder {
                font-size: 11px;
            }


            .user-profile i {
                font-size: 8px;
            }


            /* =========================
       USER DROPDOWN
    ========================= */

            .user-dropdown {
                width: 210px;

                right: 0;
            }

            .user-info {
                padding: 12px;
            }

            .user-info strong {
                font-size: 12px;
            }

            .user-info span {
                font-size: 11px;
            }

            .user-dropdown>a {
                padding: 10px 12px;

                font-size: 12px;
            }

        }


        /* =========================================================
   SMALL MOBILE
========================================================= */

        @media (max-width: 480px) {

            .navbar {
                padding: 6px 9px;

                gap: 5px;
            }


            /* 3 LOGOS */

            .logo-group {
                gap: 1px;
            }

            .logo-group img {
                width: 30px;
                height: 30px;
            }


            /* TEXT */

            .logo-text {
                margin-left: 2px;

                max-width: 120px;
            }

            .logo-text strong {
                font-size: 10px;
            }

            .logo-text span {
                font-size: 7px;
            }


            /* NAVIGATION */

            .nav-links {
                gap: 7px;
            }

            .nav-links>a,
            .nav-dropdown>a {
                font-size: 10px;
            }


            /* LOGIN */

            .nav-button {
                padding: 6px 9px;

                font-size: 10px !important;
            }


            /* USER */

            .user-profile {
                padding: 3px 4px;

                gap: 4px;

                font-size: 10px;
            }

            .user-profile img,
            .profile-placeholder {
                width: 26px;
                height: 26px;
            }

        }


        /* =========================================================
   VERY SMALL MOBILE
========================================================= */

        @media (max-width: 380px) {

            .navbar {
                padding: 5px 7px;
            }


            .logo-group img {
                width: 27px;
                height: 27px;
            }


            .logo-text {
                max-width: 105px;
            }

            .logo-text strong {
                font-size: 9px;
            }

            .logo-text span {
                display: none;
            }


            .nav-links {
                gap: 6px;
            }


            .nav-links>a,
            .nav-dropdown>a {
                font-size: 9px;
            }


            .nav-button {
                padding: 5px 8px;

                font-size: 9px !important;
            }


            .user-profile {
                font-size: 9px;
            }


            .user-profile img,
            .profile-placeholder {
                width: 24px;
                height: 24px;
            }

        }
    </style>
</head>

<body>


    <!-- =========================
     NAVBAR
========================= -->

    <nav class="navbar <?php echo $isHomePage ? 'navbar-transparent' : 'scrolled navbar-solid'; ?>" id="navbar">

        <a href="<?php echo ($userPeranan === 'Peniaga' || ($isLoggedIn && empty($userPeranan))) ? "$base_url/peniaga/dashboard.php" : "$base_url/index.php"; ?>" class="logo-area">

            <div class="logo-group">

                <img src="<?php echo $base_url; ?>/assets/images/logo1.webp"
                    alt="Majlis Perbandaran Muar">

                <img src="<?php echo $base_url; ?>/assets/images/logo.png"
                    alt="Logo" class="logo-mpm">

                <img src="<?php echo $base_url; ?>/assets/images/logo2.webp"
                    alt="Logo">

            </div>

            <div class="logo-text">

                <strong>SMART BAZAR@MUAR</strong>

                <span>
                    <?php echo ($userPeranan === 'Peniaga' || ($isLoggedIn && empty($userPeranan))) ? 'Portal Peniaga - Majlis Perbandaran Muar' : 'Majlis Perbandaran Muar'; ?>
                </span>

            </div>

        </a>


        <div class="nav-links">
            <?php if ($userPeranan === 'Peniaga' || ($isLoggedIn && empty($userPeranan))): ?>
                <a href="<?php echo $base_url; ?>/peniaga/dashboard.php" class="dash-nav-link <?php echo ($currentPage === 'dashboard.php') ? 'active' : ''; ?>">
                    <i class="bi bi-grid-fill"></i> Ringkasan
                </a>

                <a href="<?php echo $base_url; ?>/peniaga/dashboard.php#maklumat" class="dash-nav-link">
                    <i class="bi bi-megaphone"></i> Maklumat Terkini
                </a>

                <a href="<?php echo $base_url; ?>/peniaga/dashboard.php#tentang" class="dash-nav-link">
                    <i class="bi bi-info-circle"></i> Tentang
                </a>

                <a href="<?php echo $base_url; ?>/peniaga/dashboard.php#lokasi" class="dash-nav-link">
                    <i class="bi bi-geo-alt"></i> Lokasi
                </a>

                <a href="<?php echo $base_url; ?>/peniaga/dashboard.php#syarat" class="dash-nav-link <?php echo ($currentPage === 'syarat.php') ? 'active' : ''; ?>">
                    <i class="bi bi-journal-text"></i> Syarat
                </a>

                <a href="<?php echo htmlspecialchars($permohonanLink); ?>" class="dash-nav-link dash-nav-link-cta <?php echo ($currentPage === 'permohonan.php') ? 'active' : ''; ?>">
                    <i class="bi bi-pencil-square"></i> Permohonan
                </a>
            <?php else: ?>
                <a href="<?php echo $base_url; ?>/index.php#pengumuman" class="dash-nav-link">
                    <i class="bi bi-megaphone"></i> Maklumat Terkini
                </a>

                <a href="<?php echo $base_url; ?>/index.php#tentang" class="dash-nav-link">
                    <i class="bi bi-info-circle"></i> Tentang
                </a>

                <a href="<?php echo $base_url; ?>/lokasi.php" class="dash-nav-link <?php echo ($currentPage === 'lokasi.php') ? 'active' : ''; ?>">
                    <i class="bi bi-geo-alt"></i> Lokasi
                </a>

                <a href="<?php echo $base_url; ?>/index.php#panduan" class="dash-nav-link">
                    <i class="bi bi-compass"></i> Panduan
                </a>

                <a href="<?php echo $base_url; ?>/syarat.php" class="dash-nav-link <?php echo ($currentPage === 'syarat.php') ? 'active' : ''; ?>">
                    <i class="bi bi-journal-text"></i> Syarat
                </a>

                <a href="<?php echo htmlspecialchars($permohonanLink); ?>" class="dash-nav-link dash-nav-link-cta <?php echo ($currentPage === 'permohonan.php') ? 'active' : ''; ?>">
                    <i class="bi bi-pencil-square"></i> Permohonan
                </a>
            <?php endif; ?>

            <?php if ($isLoggedIn): ?>

                <div class="user-menu">

                    <button type="button" class="user-profile" onclick="toggleUserMenu()">

                        <?php if (!empty($_SESSION['google_picture'])): ?>
                            <img
                                src="<?php echo htmlspecialchars($_SESSION['google_picture']); ?>"
                                alt="Profile"
                                referrerpolicy="no-referrer"
                                onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                            <div class="profile-placeholder" style="display: none;">
                                <?php echo strtoupper(substr($userDisplayName, 0, 1)); ?>
                            </div>
                        <?php else: ?>
                            <div class="profile-placeholder">
                                <?php echo strtoupper(substr($userDisplayName, 0, 1)); ?>
                            </div>
                        <?php endif; ?>

                        <div style="display:inline-flex; flex-direction:column; text-align:left; line-height:1.15; white-space:nowrap;">
                            <span style="font-size:0.82rem; font-weight:700; color:#0f172a; white-space:nowrap;"><?php echo htmlspecialchars($userDisplayName); ?></span>
                            <?php if ($userPeranan === 'Peniaga' || empty($userPeranan)): ?>
                                <small style="font-size:0.7rem; color:#64748b; font-weight:600; white-space:nowrap;">Peniaga MPM</small>
                            <?php endif; ?>
                        </div>

                        <i class="bi bi-chevron-down ms-1" style="font-size:0.8rem; color:#64748b;"></i>

                    </button>

                    <div class="user-dropdown" id="userDropdown">

                        <div class="user-info">

                            <strong>
                                <?php echo htmlspecialchars($userDisplayName); ?>
                            </strong>

                            <span>
                                <?php echo htmlspecialchars($userDisplayEmail); ?>
                            </span>

                        </div>

                        <div class="dropdown-divider"></div>

                        <a href="<?php echo htmlspecialchars($dashboardLink); ?>">
                            <i class="bi bi-speedometer2 text-success" style="color:#10b981;"></i>
                            Papan Pemuka
                        </a>

                        <a href="<?php echo htmlspecialchars($profilLink); ?>">
                            <i class="bi bi-person-circle text-primary" style="color:#0d6efd;"></i>
                            Profil Saya
                        </a>

                        <div class="dropdown-divider"></div>

                        <a href="#" class="text-danger" style="color:#dc2626 !important;" onclick="confirmLogout(event);">
                            <i class="bi bi-box-arrow-right" style="color:#ef4444;"></i>
                            Log Keluar
                        </a>

                    </div>

                </div>

            <?php else: ?>

                <div class="nav-dropdown login-dropdown">
                    <a href="javascript:void(0)" class="nav-button" role="button" aria-haspopup="true" aria-expanded="false">
                        <span>Log Masuk</span>
                        <i class="bi bi-chevron-down"></i>
                    </a>

                    <div class="dropdown-menu">
                        <a href="<?php echo $base_url; ?>/login_peniaga.php">
                            <i class="bi bi-shop"></i>
                            <span>Log Masuk Peniaga</span>
                        </a>

                        <a href="<?php echo $base_url; ?>/login_administrator.php">
                            <i class="bi bi-shield-lock"></i>
                            <span>Log Masuk Staf</span>
                        </a>
                    </div>
                </div>

            <?php endif; ?>

        </div>

    </nav>
    <script>
        /* =========================
       NAVBAR SCROLL EFFECT
    ========================= */

        const navbar = document.getElementById("navbar");
        const isHomePage = <?php echo $isHomePage ? 'true' : 'false'; ?>;

        if (isHomePage) {
            window.addEventListener("scroll", function() {
                if (window.scrollY > 50) {
                    navbar.classList.add("scrolled");
                    navbar.classList.remove("navbar-transparent");
                } else {
                    navbar.classList.remove("scrolled");
                    navbar.classList.add("navbar-transparent");
                }
            });
        }

        function toggleUserMenu() {
            const dropdown = document.getElementById('userDropdown');

            if (dropdown) {
                dropdown.classList.toggle('show');
            }
        }

        function confirmLogout(event) {
            event.preventDefault();

            const confirmed = confirm(
                'Adakah anda pasti mahu log keluar?'
            );

            if (confirmed) {
                window.location.href = '<?php echo $base_url; ?>/api/logout.php';
            }
        }

        document.addEventListener('click', function(event) {

            const userMenu = document.querySelector('.user-menu');
            const dropdown = document.getElementById('userDropdown');

            if (
                userMenu &&
                dropdown &&
                !userMenu.contains(event.target)
            ) {
                dropdown.classList.remove('show');
            }

        });
        document.querySelectorAll('.nav-dropdown > a').forEach(function(trigger) {

            trigger.addEventListener('click', function(event) {

                event.preventDefault();

                const dropdown = this.parentElement;

                /* 如果已经打开，就关闭 */
                if (dropdown.classList.contains('open')) {

                    dropdown.classList.remove('open');

                    return;
                }

                /* 关闭其他 dropdown */
                document.querySelectorAll('.nav-dropdown').forEach(function(item) {
                    item.classList.remove('open');
                });

                /* 打开当前 dropdown */
                dropdown.classList.add('open');

            });

        });


        /* 点击其他地方时关闭 */

        document.addEventListener('click', function(event) {

            if (!event.target.closest('.nav-dropdown')) {

                document.querySelectorAll('.nav-dropdown').forEach(function(item) {
                    item.classList.remove('open');
                });

            }

        });
    </script>
</body>

</html>