<?php
ob_start();

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$page = $_GET['page'] ?? '';
$action = $_GET['action'] ?? '';



/* =========================================================
   CHECK LOGIN & ROLE (SUPER ADMIN SAHAJA) + SESSION TIMEOUT
========================================================= */

if (!isset($_SESSION['user_id']) || ($_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '')) !== 'Super Admin') {
    header('Location: ../login_administrator.php');
    exit;
}

enforceSessionTimeout(150, '../login_administrator.php?timeout=1');

/* =========================================================
   USER INFORMATION
========================================================= */

if (!empty($_SESSION['user_id'])) {
    $uStmt = $conn->prepare("SELECT id_pengguna, id_staf, nama, jawatan, emel, id_jabatan, peranan, status, gambar FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $_SESSION['user_id']);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRes && $uRow = $uRes->fetch_assoc()) {
            if (($uRow['status'] ?? '') !== 'Aktif' || ($uRow['peranan'] ?? '') !== 'Super Admin') {
                $uStmt->close();
                session_unset();
                session_destroy();
                header('Location: ../login_administrator.php');
                exit;
            }
            $_SESSION['user_nama'] = $uRow['nama'];
            $_SESSION['nama'] = $uRow['nama'];
            $_SESSION['user_jawatan'] = $uRow['jawatan'];
            $_SESSION['jawatan'] = $uRow['jawatan'];
            $_SESSION['user_emel'] = $uRow['emel'];
            $_SESSION['emel'] = $uRow['emel'];
            $_SESSION['user_jabatan'] = $uRow['id_jabatan'];
            $_SESSION['user_staf'] = $uRow['id_staf'];
            $_SESSION['id_staf'] = $uRow['id_staf'];
            $_SESSION['user_peranan'] = $uRow['peranan'];
            $_SESSION['peranan'] = $uRow['peranan'];
            $_SESSION['user_status'] = $uRow['status'];
            $_SESSION['user_gambar'] = $uRow['gambar'] ?? '';
        } else {
            $uStmt->close();
            session_unset();
            session_destroy();
            header('Location: ../login_administrator.php');
            exit;
        }
        $uStmt->close();
    }
}

$nama = $_SESSION['user_nama'] ?? '';
$id_staf = $_SESSION['user_staf'] ?? ($_SESSION['id_staf'] ?? '');
$jawatan = $_SESSION['user_jawatan'] ?? '';
$emel = $_SESSION['user_emel'] ?? '';
$id_jabatan = $_SESSION['user_jabatan'] ?? '';

$tahun_semasa = date('Y');

// Kira jumlah permohonan padam akaun peniaga yang menunggu tindakan
$pendingDelCount = 0;
try {
    $cDel = $conn->query("SELECT COUNT(*) AS c FROM peniaga WHERE mohon_padam = 1");
    if ($cDel) {
        $pendingDelCount = (int)$cDel->fetch_assoc()['c'];
    }
} catch (Throwable $e) {}

// Kira jumlah permohonan buka kemaskini yang menunggu kelulusan Super Admin
$pendingBukaKemaskiniCount = 0;
try {
    $cOpen = $conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE status_buka_kemaskini = 'Menunggu Kelulusan'");
    if ($cOpen) {
        $pendingBukaKemaskiniCount = (int)$cOpen->fetch_assoc()['c'];
    }
} catch (Throwable $e) {}
?>

<!DOCTYPE html>
<html lang="ms">

<head>
    <?php renderTabSessionGuard('logout.php'); ?>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Dashboard | SMART BAZAR@MUAR
    </title>

    <!-- =====================================================
         BOOTSTRAP 5
    ====================================================== -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">

    <!-- =====================================================
         BOOTSTRAP ICONS
    ====================================================== -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #F4F7F7;
            color: #263B3A;
        }



        .topbar {
            height: 100px;
            background: #FFFFFF;
            border-bottom: 1px solid #DCE6E4;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 35px;
            position: sticky;
            top: 0;
            z-index: 1000;
        }



        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-icon {
            display: flex;
            align-items: center;
            gap: 8px;
            background: transparent;
            height: 90px;
        }

        .brand-icon img {
            width: auto;
            height: 60px;
            object-fit: contain;
        }

        .brand-icon .logo-bazar {
            height: 90px;
            width: auto;
            object-fit: contain;
        }

        .brand-text h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #263B3A;
        }

        .brand-text span {
            display: block;
            margin-top: 3px;
            font-size: 11px;
            color: #71807E;
        }



        .user-top {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-info {
            text-align: right;
        }

        .user-info strong {
            display: block;
            font-size: 14px;
            color: #263B3A;
        }

        .user-info span {
            display: block;
            margin-top: 3px;
            font-size: 11px;
            color: #71807E;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #2F8178;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            font-weight: 600;
        }


        .page-wrapper {
            display: flex;
            min-height: calc(100vh - 100px);
            background: #F4F7F7;
        }



        .sidebar {
            width: 255px;
            background: #E8F0EF;
            border: none;
            border-right: 1px solid #DCE6E4;
            padding: 25px 16px;
            flex-shrink: 0;
            margin: 0;
            border-radius: 0;
            position: sticky;
            top: 100px;
            height: calc(100vh - 100px);
            overflow-y: auto;
            z-index: 100;
        }

        .sidebar::-webkit-scrollbar {
            width: 5px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: transparent;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }



        .sidebar-title {
            font-size: 11px;
            font-weight: 700;
            color: #667774;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 4px 14px 12px;
            margin-bottom: 5px;
        }



        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            margin-bottom: 5px;
            border-radius: 10px;
            color: #536563;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;

            transition:
                background 0.2s ease,
                color 0.2s ease,
                box-shadow 0.2s ease;
        }

        .sidebar-link i {
            font-size: 16px;
            width: 20px;
            text-align: center;
        }



        .sidebar-link:hover {
            background: #F4F7F7;
            color: #2F8178;
        }




        .sidebar-link.active {
            background: #E2F0EE;
            color: #2F8178;
            font-weight: 600;

            box-shadow:
                0 2px 8px rgba(47, 129, 120, 0.08);
        }

        .sidebar-link.active i {
            color: #2F8178;
        }


        .sidebar-divider {
            height: 1px;
            background: #D3E0DE;
            margin: 18px 10px;
        }



        .sidebar-link.logout {
            color: #8B6562;
        }

        .sidebar-link.logout:hover {
            background: #F7EEEE;
            color: #7A5350;
        }

        .content {
            flex: 1;
            min-width: 0;
        }

        .main {
            max-width: 1250px;
            margin: 0 auto;
            padding: 35px 30px 50px;
        }



        .welcome {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            padding: 28px 30px;
            margin-bottom: 28px;

            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .welcome-text h1 {
            margin: 0;
            font-size: 25px;
            color: #263B3A;
        }

        .welcome-text p {
            margin: 8px 0 0;
            color: #71807E;
            font-size: 14px;
        }


        .welcome-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;

            background: #E2F0EE;
            color: #2F8178;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 32px;
            flex-shrink: 0;
        }


        .section-title {

            margin: 0 0 15px;
            font-size: 18px;
            font-weight: 700;
            color: #263B3A;
        }



        .stat-card {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;

            padding: 20px 22px;
            min-height: 110px;

            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 15px;
            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                border-color 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);

            border-color: #B9D4D0;

            box-shadow:
                0 8px 22px rgba(38, 59, 58, 0.07);
        }


        /* =====================================================
   STAT ICON
===================================================== */

        .stat-icon {
            width: 52px;
            height: 52px;

            min-width: 52px;

            border-radius: 14px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 24px;
        }


        /* =====================================================
   ICON COLOURS
===================================================== */

        /* Jumlah Permohonan - Teal */

        .stat-card:nth-child(1) .stat-icon {
            background: #DFF3EF;
            color: #168C7E;
        }


        /* Menunggu Semakan - Orange */

        .stat-card:nth-child(2) .stat-icon {
            background: #FFF1D6;
            color: #D99000;
        }


        /* Perlu Kemaskini - Purple */

        .stat-card:nth-child(3) .stat-icon {
            background: #E8E4FF;
            color: #6956C7;
        }


        /* Diluluskan - Green */

        .stat-card:nth-child(4) .stat-icon {
            background: #DDF5E7;
            color: #219653;
        }


        /* =====================================================
   STAT CONTENT
===================================================== */

        .stat-content {
            flex: 1;

            display: flex;
            flex-direction: column;
            justify-content: center;

            min-width: 0;
        }


        /* =====================================================
   STAT TITLE
===================================================== */

        .stat-title {
            font-size: 13px;
            color: #71807E;

            margin-bottom: 5px;

            line-height: 1.4;
        }


        /* =====================================================
   STAT NUMBER
===================================================== */

        .stat-number {
            width: 100%;

            font-size: 28px;
            font-weight: 700;

            color: #263B3A;

            line-height: 1.2;

            text-align: center;
        }

        .quick-card {
            display: block;
            margin-top: 0px;
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;

            padding: 24px;

            text-decoration: none;
            color: inherit;

            height: 100%;

            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                border-color 0.2s ease;
        }

        .quick-card:hover {
            transform: translateY(-2px);

            border-color: #B9D4D0;

            box-shadow:
                0 8px 22px rgba(38, 59, 58, 0.07);
        }



        .quick-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;

            background: #E2F0EE;
            color: #2F8178;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 23px;
            margin-bottom: 16px;
        }

        .quick-card h3 {
            margin: 0;
            font-size: 16px;
            color: #263B3A;
            font-weight: 700;
        }

        .quick-card p {
            margin: 7px 0 0;
            font-size: 13px;
            line-height: 1.5;
            color: #71807E;
        }


        .footer {
            text-align: center;
            padding: 25px;

            color: #71807E;
            font-size: 12px;

            border-top: 1px solid #DCE6E4;

            margin-top: 20px;

            background: #FFFFFF;
        }

        .footer strong {
            color: #536563;
        }

        .mobile-menu-btn {
            display: none;
        }

        @media (max-width: 900px) {

            .sidebar {
                width: 210px;
            }

            .main {
                padding: 30px 20px 45px;
            }
        }



        @media (max-width: 768px) {

            .topbar {
                height: 85px;
                padding: 0 18px;
            }

            .page-wrapper {
                min-height: calc(100vh - 85px);
            }


            /* Logo */

            .brand-icon {
                height: 75px;
            }

            .brand-icon img {
                height: 48px;
            }

            .brand-icon .logo-bazar {
                height: 65px;
            }

            .brand-text {
                display: none;
            }


            /* User */

            .user-info {
                display: none;
            }


            /* Mobile button */

            .mobile-menu-btn {
                display: inline-flex;

                align-items: center;
                justify-content: center;

                width: 40px;
                height: 40px;

                border: 1px solid #DCE6E4;
                border-radius: 10px;

                background: #FFFFFF;
                color: #2F8178;

                font-size: 20px;

                margin-right: 8px;

                cursor: pointer;
            }


            .topbar {
                justify-content: space-between;
            }


            /* Sidebar */

            .sidebar {
                position: fixed;

                top: 85px;
                left: -260px;

                width: 245px;
                height: calc(100vh - 85px);

                z-index: 999;

                transition: left 0.25s ease;

                overflow-y: auto;

                margin: 0;

                border-radius: 0 16px 16px 0;

                box-shadow:
                    5px 0 20px rgba(38, 59, 58, 0.10);
            }

            .sidebar.show {
                left: 0;
            }


            /* Content */

            .content {
                width: 100%;
            }

            .main {
                padding: 25px 15px 40px;
            }


            /* Welcome */

            .welcome {
                padding: 22px;
            }

            .welcome-text h1 {
                font-size: 21px;
            }

            .welcome-icon {
                width: 55px;
                height: 55px;

                font-size: 25px;
            }
        }



        @media (max-width: 500px) {

            .brand-icon {
                gap: 4px;
            }

            .brand-icon img {
                height: 42px;
            }

            .brand-icon .logo-bazar {
                height: 58px;
            }


            .welcome {
                align-items: flex-start;
            }

            .welcome-icon {
                width: 50px;
                height: 50px;

                font-size: 22px;
            }
        }
    </style>

</head>


<body>


    <!-- =========================================================
         HEADER
    ========================================================== -->

    <header class="topbar">

        <div class="brand">

            <!-- Mobile Menu Button -->

            <button
                type="button"
                class="mobile-menu-btn"
                id="mobileMenuBtn">

                <i class="bi bi-list"></i>

            </button>


            <!-- Logos -->

            <div class="brand-icon">

                <img
                    src="../assets/images/logo1.webp"
                    alt="Logo MPM">

                <img
                    src="../assets/images/logo.png"
                    alt="Logo Bazar"
                    class="logo-bazar">

                <img
                    src="../assets/images/logo2.webp"
                    alt="Logo">

            </div>


            <!-- Brand Text -->

            <div class="brand-text">

                <h2>
                    SMART BAZAR@MUAR
                </h2>

                <span>
                    Majlis Perbandaran Muar
                </span>

            </div>

        </div>


        <!-- User -->

        <div class="user-top">

            <div class="user-info">

                <strong>
                    <?php echo htmlspecialchars($nama); ?>
                </strong>

                <span>
                    ID Staf:
                    <?php echo htmlspecialchars($id_staf); ?>
                </span>

            </div>


            <div class="user-avatar" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                <?php
                $userGambar = $_SESSION['user_gambar'] ?? '';
                if (!empty($userGambar) && file_exists(__DIR__ . '/../' . ltrim($userGambar, '/'))):
                ?>
                    <img src="../<?= htmlspecialchars(ltrim($userGambar, '/')) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;">
                <?php else: ?>
                    <?= htmlspecialchars(strtoupper(substr($nama, 0, 1))) ?>
                <?php endif; ?>
            </div>

        </div>

    </header>


    <!-- =========================================================
         PAGE WRAPPER
    ========================================================== -->

    <div class="page-wrapper">


        <!-- =====================================================
             SIDEBAR
        ====================================================== -->

        <aside class="sidebar" id="sidebar">


            <div class="sidebar-title">

                Menu Utama

            </div>


            <nav class="sidebar-menu">


                <!-- Dashboard -->
                <a href="dashboard.php"
                    class="sidebar-link <?= $page == '' ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2"></i>
                    <span>Dashboard</span>
                </a>

                <!-- Pengurusan Staf -->
                <a href="dashboard.php?page=urus_admin"
                    class="sidebar-link <?= $page == 'urus_admin' ? 'active' : '' ?>">
                    <i class="bi bi-people"></i>
                    <span>Pengurusan Staf &amp; Ketua Jabatan</span>
                </a>

                <!-- Pengurusan Peniaga -->
                <a href="dashboard.php?page=urus_peniaga"
                    class="sidebar-link <?= $page == 'urus_peniaga' ? 'active' : '' ?>">
                    <i class="bi bi-shop"></i>
                    <span>Pengurusan Peniaga</span>
                    <?php if ($pendingDelCount > 0): ?>
                        <span class="badge bg-danger rounded-pill ms-auto" style="font-size: 0.72rem; padding: 3px 8px;" title="<?= $pendingDelCount ?> permohonan padam akaun"><?= $pendingDelCount ?></span>
                    <?php endif; ?>
                </a>

                <!-- Buka Semula Kemaskini -->
                <a href="dashboard.php?page=buka_kemaskini"
                    class="sidebar-link <?= $page == 'buka_kemaskini' ? 'active' : '' ?>">
                    <i class="bi bi-unlock"></i>
                    <span>Buka Kemaskini</span>
                    <?php if ($pendingBukaKemaskiniCount > 0): ?>
                        <span class="badge bg-warning text-dark rounded-pill ms-auto" style="font-size: 0.72rem; padding: 3px 8px;" title="<?= $pendingBukaKemaskiniCount ?> permohonan buka kemaskini"><?= $pendingBukaKemaskiniCount ?></span>
                    <?php endif; ?>
                </a>

                <!-- Pengurusan Petak -->
                <a href="dashboard.php?page=petak"
                    class="sidebar-link <?= $page == 'petak' ? 'active' : '' ?>">
                    <i class="bi bi-grid-3x3-gap"></i>
                    <span>Pengurusan Petak</span>
                </a>

                <!-- Pengurusan Hebahan -->
                <a href="dashboard.php?page=maklumat"
                    class="sidebar-link <?= $page == 'maklumat' ? 'active' : '' ?>">
                    <i class="bi bi-megaphone"></i>
                    <span>Pengurusan Hebahan</span>
                </a>

                <!-- Tetapan Sistem -->
                <a href="dashboard.php?page=tetapan"
                    class="sidebar-link <?= $page == 'tetapan' ? 'active' : '' ?>">
                    <i class="bi bi-gear"></i>
                    <span>Tetapan Sistem</span>
                </a>

                <!-- Log Audit Sistem -->
                <a href="dashboard.php?page=audit_log"
                    class="sidebar-link <?= $page == 'audit_log' ? 'active' : '' ?>">
                    <i class="bi bi-shield-check"></i>
                    <span>Log Audit Sistem</span>
                </a>

                <div class="sidebar-divider"></div>

                
                <!-- Profil -->
                <a href="dashboard.php?page=profil"
                    class="sidebar-link <?= $page == 'profil' ? 'active' : '' ?>">
                    <i class="bi bi-person"></i>
                    <span>Profil</span>
                </a>

                <!-- Log Keluar -->

                <a
                    href="logout.php"
                    class="sidebar-link logout"
                    onclick="return confirm('Adakah anda pasti ingin log keluar daripada sistem?');">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Log Keluar</span>
                </a>



            </nav>

        </aside>


        <!-- =====================================================
             CONTENT
        ====================================================== -->

        <div class="content">


            <!-- =================================================
                 MAIN
            ================================================== -->

            <main class="main">

                <?php

                if ($page == 'urus_admin') {

                    include 'urus_admin.php';
                } elseif ($page == 'urus_peniaga') {

                    include 'urus_peniaga.php';
                } elseif ($page == 'buka_kemaskini') {

                    include 'buka_kemaskini.php';
                } elseif ($page == 'petak') {

                    include 'petak.php';
                } elseif ($page == 'maklumat') {

                    include 'maklumat.php';
                } elseif ($page == 'tetapan') {

                    include 'tetapan.php';
                } elseif ($page == 'audit_log') {

                    include 'audit_log.php';
                } elseif ($page == 'laporan' || $page == 'laporan_permohonan' || $page == 'laporan_lokasi') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Laporan</h4>
                            <p>Modul laporan diuruskan di bawah akaun <strong>Admin</strong>.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
                } elseif ($page == 'profil') {

                    include 'profil.php';
                } elseif ($page == 'pengundian' || $page == 'kehadiran_undi' || $page == 'senarai_simpanan' || $page == 'petak_dijual_semula') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Pengundian &amp; Petak Dijual Semula</h4>
                            <p>Modul pengundian, kehadiran undi petak, dan petak dijual semula diuruskan di bawah akaun <strong>Admin</strong>.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
                } elseif ($page == 'semak' || $page == 'semak_detail' || $page == 'semak_action') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Semak Permohonan</h4>
                            <p>Modul semakan permohonan telah dipindahkan ke akaun <strong>Admin</strong> untuk pengurusan semakan dokumen dan pengesahan peniaga.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
                } else {
                ?>
                    <!-- =============================================
                     WELCOME
                ============================================== -->

                    <section class="welcome">

                        <div class="welcome-text">

                            <h1>

                                Selamat Datang,
                                <?php echo htmlspecialchars($nama); ?>

                            </h1>

                            <p>

                                SMART BAZAR@MUAR - Majlis Perbandaran Muar.

                            </p>

                        </div>


                        <div class="welcome-icon">

                            <i class="bi bi-grid-1x2"></i>

                        </div>

                    </section>



                    <!-- =============================================
                     QUICK ACCESS
                ============================================== -->

                    <h2 class="section-title">

                        Akses Pantas

                    </h2>


                    <div class="row g-4">


                        <!-- Urus Admin -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=urus_admin"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i
                                        class="bi bi-people-fill">
                                    </i>

                                </div>

                                <h3>
                                    Urus Staf
                                </h3>

                                <p>
                                    Daftar dan urus akaun staf sistem Majlis Perbandaran Muar.
                                </p>

                            </a>

                        </div>


                        <!-- Pengurusan Petak & Tarikh -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=petak"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i class="bi bi-grid-3x3-gap"></i>

                                </div>

                                <h3>

                                    Pengurusan Petak &amp; Tarikh

                                </h3>

                                <p>

                                    Tetapkan kuota petak dan tarikh buka/tutup permohonan tahunan.

                                </p>

                            </a>

                        </div>


                        <!-- Tetapan Sistem -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=tetapan"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i class="bi bi-gear-fill"></i>

                                </div>

                                <h3>

                                    Tetapan Sistem

                                </h3>

                                <p>

                                    Kawalan mod penyelenggaraan dan editor konfigurasi fail .env.

                                </p>

                            </a>

                        </div>


                    </div>


                <?php
                }
                ?>

            </main>

        </div>

    </div>


    <!-- =========================================================
         BOOTSTRAP JS
    ========================================================== -->

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
    </script>


    <!-- =========================================================
         SIDEBAR MOBILE
    ========================================================== -->

    <script>
        const mobileMenuBtn =
            document.getElementById('mobileMenuBtn');

        const sidebar =
            document.getElementById('sidebar');


        mobileMenuBtn.addEventListener(
            'click',
            function() {

                sidebar.classList.toggle('show');

            }
        );
    </script>


</body>

</html>