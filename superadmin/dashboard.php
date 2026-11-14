<?php

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$page = $_GET['page'] ?? '';
$action = $_GET['action'] ?? '';



/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

/* =========================================================
   USER INFORMATION
========================================================= */

$nama = $_SESSION['user_nama'] ?? '';
$id_staf = $_SESSION['user_staf'] ?? '';
$jawatan = $_SESSION['user_jawatan'] ?? '';
$emel = $_SESSION['user_emel'] ?? '';
$id_jabatan = $_SESSION['user_jabatan'] ?? '';


$tahun_semasa = date('Y');


/* =====================================================
   JUMLAH PERMOHONAN TAHUN SEMASA
===================================================== */

$sql = "
    SELECT COUNT(*) AS jumlah
   FROM permohonan_bazar
    WHERE YEAR(created_at) = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $tahun_semasa);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$jumlah_permohonan = $row['jumlah'] ?? 0;

$stmt->close();
/* =====================================================
   STATUS PERMOHONAN TAHUN SEMASA
===================================================== */

function kiraStatusPermohonan($conn, $status, $tahun)
{
    $sql = "
        SELECT COUNT(*) AS jumlah
        FROM permohonan_bazar
        WHERE status = ?
        AND YEAR(created_at) = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $status, $tahun);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $stmt->close();

    return $row['jumlah'] ?? 0;
}

$menunggu_semakan = kiraStatusPermohonan(
    $conn,
    'Menunggu Semakan',
    $tahun_semasa
);

$perlu_kemaskini = kiraStatusPermohonan(
    $conn,
    'Perlu Kemaskini',
    $tahun_semasa
);

$diluluskan = kiraStatusPermohonan(
    $conn,
    'Diluluskan',
    $tahun_semasa
);
?>

<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Dashboard | Sistem Pengurusan Bazar Ramadan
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
            width: 245px;
            background: #E8F0EF;
            border: 1px solid #DCE6E4;
            padding: 25px 15px;
            flex-shrink: 0;
            margin: 20px 0 20px 20px;
            border-radius: 16px;
            height: fit-content;
            min-height: calc(100vh - 140px);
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
                    Sistem Pengurusan Bazar Ramadan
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


            <div class="user-avatar">

                <?php

                echo htmlspecialchars(
                    strtoupper(
                        substr($nama, 0, 1)
                    )
                );

                ?>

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

                <!-- Permohonan -->
                <a href="dashboard.php?page=semak"
                    class="sidebar-link <?= $page == 'semak' ? 'active' : '' ?>">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Semak Permohonan</span>
                </a>
                <a href="dashboard.php?page=kemaskini"
                    class="sidebar-link <?= $page == 'a.kemaskini' ? 'active' : '' ?>">
                    <i class="bi bi-pencil-square"></i>
                    <span>Kemaskini Permohonan</span>
                </a>

                <a href="dashboard.php?page=petak"
                    class="sidebar-link <?= $page == 'petak' ? 'active' : '' ?>">
                    <i class="bi bi-grid-3x3-gap""></i>
                    <span>Pengurus Petak </span>
                </a>

                <!-- Maklumat Terkini -->
                <a href=" dashboard.php?page=maklumat"
                        class="sidebar-link <?= $page == 'maklumat' ? 'active' : '' ?>">
                        <i class="bi bi-megaphone"></i>
                        <span>Maklumat Terkini</span>
                </a>



                <!-- Tambah Admin -->
                <a href="dashboard.php?page=users"
                    class="sidebar-link <?= ($page == 'tambah_admin' || $page == 'users') ? 'active' : '' ?>">
                    <i class="bi bi-person-plus"></i>
                    <span>Pengurusan Admin</span>
                </a>

                <!-- Laporan -->
                <a href="dashboard.php?page=laporan"
                    class="sidebar-link <?= $page == 'laporan' ? 'active' : '' ?>">
                    <i class="bi bi-bar-chart"></i>
                    <span>Laporan</span>
                </a>

                <div class="sidebar-divider"></div>

                
                <!-- Tetapan Sistem -->
                <a href="settings.php" class="sidebar-link">
                    <i class="bi bi-gear"></i>
                    <span>Tetapan Sistem</span>
                </a>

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

                if ($page == 'semak') {

                    include 'semak.php';
                } elseif ($page == 'a.kemaskini') {

                    include 'kemaskini.php';
                } elseif ($page == 'a.kemaskini_detail') {

                    include 'kemaskini_detail.php';
                } elseif ($page == 'semak_detail') {

                    include 'semak_detail.php';
                } elseif ($page == 'maklumat') {

                    include 'maklumat.php';
                } elseif ($page == 'petak') {

                    include 'petak.php';
                } elseif ($page == 'semak_action') {

                    include 'semak_action.php';
                } elseif (($page == 'tambah_admin' || $page == 'users')) {

                    include 'users.php';
                } elseif ($page == 'laporan') {

                    include 'laporan.php';
                } elseif ($page == 'laporan_permohonan') {

                    include 'laporan_permohonan.php';
                } elseif ($page == 'laporan_lokasi') {

                    include 'laporan_lokasi.php';
                } elseif ($page == 'profil') {

                    include 'profil.php';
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

                                Sistem Pengurusan Bazar Ramadan
                                Majlis Perbandaran Muar.

                            </p>

                        </div>


                        <div class="welcome-icon">

                            <i class="bi bi-grid-1x2"></i>

                        </div>

                    </section>


                    <!-- =============================================
                     STATISTICS
                ============================================== -->

                    <h2 class="section-title">

                        Ringkasan Permohonan

                    </h2>


                    <div class="row g-4 mb-4">


                        <!-- Jumlah Permohonan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-file-earmark-text">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">
                                        Jumlah Permohonan (<?php echo date('Y'); ?>)
                                    </div>

                                    <div class="stat-number">

                                        <?php echo $jumlah_permohonan; ?>

                                    </div>

                                </div>
                            </div>
                        </div>


                        <!-- Menunggu Semakan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-hourglass-split">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Menunggu Semakan

                                    </div>

                                    <div class="stat-number">
                                        <?php echo $menunggu_semakan; ?>
                                    </div>

                                </div>
                            </div>
                        </div>


                        <!-- Perlu Kemaskini -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-pencil-square">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Perlu Kemaskini

                                    </div>

                                    <div class="stat-number">
                                        <?php echo $perlu_kemaskini; ?>
                                    </div>

                                </div>
                            </div>

                        </div>


                        <!-- Diluluskan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-check-circle">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Diluluskan

                                        <div class="stat-number">
                                            <?php echo $diluluskan; ?>
                                        </div>

                                    </div>
                                </div>
                            </div>


                        </div>

                    </div>
                    <!-- =============================================
                     QUICK ACCESS
                ============================================== -->

                    <h2 class="section-title">

                        Akses Pantas

                    </h2>


                    <div class="row g-4">


                        <!-- Semak Permohonan -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=semak"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i
                                        class="bi bi-file-earmark-check">
                                    </i>

                                </div>

                                <h3>

                                    Semak Permohonan

                                </h3>

                                <p>

                                    Semak dan urus permohonan
                                    yang telah dihantar oleh pemohon.

                                </p>

                            </a>

                        </div>


                        <!-- Maklumat Terkini -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=maklumat"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i class="bi bi-megaphone"></i>

                                </div>

                                <h3>

                                    Tambah Maklumat Terkini

                                </h3>

                                <p>

                                    Tambah dan urus maklumat terkini
                                    untuk dipaparkan kepada pengguna.

                                </p>

                            </a>

                        </div>


                        <!-- Laporan -->

                        <div class="col-12 col-md-4">

                            <a
                                href="dashboard.php?page=laporan"
                                class="quick-card">

                                <div class="quick-icon">

                                    <i class="bi bi-bar-chart"></i>

                                </div>

                                <h3>

                                    Laporan

                                </h3>

                                <p>

                                    Lihat ringkasan dan laporan
                                    berkaitan permohonan.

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