<?php

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
$userPeranan = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
if ($userPeranan === 'Super Admin') {
    $loginText = "Dashboard";
    $loginLink = "superadmin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($userPeranan === 'Pentadbir' || $userPeranan === 'Admin' || $userPeranan === 'Pegawai') {
    $loginText = "Dashboard";
    $loginLink = "admin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($userPeranan === 'Peniaga' || $isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "peniaga/dashboard.php";
    $permohonanLink = "peniaga/permohonan.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login_peniaga.php";
    $permohonanLink = "login_peniaga.php";
}

?>

<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>Syarat Permohonan | SMART BAZAR@MUAR</title>

    <meta name="description"
        content="Syarat dan dokumen yang diperlukan untuk permohonan petak Bazar Ramadan SMART BAZAR@MUAR (Majlis Perbandaran Muar).">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
            background: #ffffff;
            line-height: 1.6;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        /* =========================
           GENERAL
        ========================= */

        .section {
            padding: 90px 6%;
        }

        .section-container {
            max-width: 1200px;

            margin: auto;
        }

        .section-label {
            color: #168c83;

            font-size: 13px;

            font-weight: 700;

            letter-spacing: 1.5px;

            text-transform: uppercase;

            margin-bottom: 12px;
        }

        .section-title {
            font-size: 40px;
            line-height: 1.15;
            margin-bottom: 18px;
            text-align: center;
        }

        .section-text {
            color: #687477;
            font-size: 15px;
            text-align: center;
        }

        /* =========================
           SYARAT PEMOHON
        ========================= */

        .syarat-list {
            display: grid;

            grid-template-columns: 1fr 1fr;

            gap: 20px;
        }

        .syarat-item {
            display: flex;

            gap: 20px;

            padding: 28px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 18px;

            transition: 0.25s ease;
        }

        .syarat-item:hover {
            transform: translateY(-4px);

            box-shadow:
                0 10px 25px rgba(0, 0, 0, 0.06);
        }

        .syarat-number {
            width: 46px;
            height: 46px;

            flex-shrink: 0;

            border-radius: 50%;

            background: #dff3f0;

            color: #168c83;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 13px;

            font-weight: 700;
        }

        .syarat-content h3 {
            font-size: 17px;

            margin-bottom: 7px;
        }

        .syarat-content p {
            color: #687477;

            font-size: 14px;

            line-height: 1.7;
        }

        /* =========================
           DOKUMEN BAZAR
        ========================= */

        .dokumen-section {
            background: #ffffff;
        }

        .dokumen-grid {
            margin-top: 30px;
            display: grid;

            grid-template-columns:
                repeat(4, 1fr);

            gap: 20px;
        }

        .dokumen-card {
            position: relative;

            padding: 30px 25px;

            background: #f5f8f7;
            border: 1px solid #e3ebe9;

            border-radius: 18px;

            transition: 0.25s ease;
        }

        .dokumen-card:hover {
            transform: translateY(-4px);

            box-shadow:
                0 10px 25px rgba(0, 0, 0, 0.06);
        }

        .dokumen-icon {
            width: 52px;
            height: 52px;

            border-radius: 14px;

            background: #dff3f0;

            color: #168c83;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 21px;

            margin-bottom: 18px;
        }

        .dokumen-number {
            position: absolute;

            top: 27px;
            right: 25px;

            color: #a6b1af;

            font-size: 12px;

            font-weight: 700;
        }

        .dokumen-card h3 {
            font-size: 16px;

            margin-bottom: 8px;
        }

        .dokumen-card p {
            color: #687477;

            font-size: 13px;

            line-height: 1.7;
        }


        /* =========================
           MOBILE
        ========================= */

        @media (max-width: 900px) {

            .syarat-list {
                grid-template-columns: 1fr;
            }

            .dokumen-grid {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media (max-width: 600px) {

            .hero-content {
                padding: 100px 5% 65px;
            }

            .hero h1 {
                font-size: 43px;
            }

            .section {
                padding: 70px 5%;
            }

            .section-title {
                font-size: 32px;
            }

            .dokumen-grid {
                grid-template-columns: 1fr;
            }

            .important-box {
                flex-direction: column;
            }

        }

        /* =========================
   SYARAT PAGE
========================= */

        .syarat-page {
            padding: 140px 6% 80px;
            background: #f1f5f4;
            min-height: 100vh;
        }

        .syarat-container {
            max-width: 1200px;
            margin: auto;
        }

        .syarat-header {
            text-align: center;
            margin-bottom: 45px;
        }

        .syarat-header h1 {
            margin: 0 0 12px;
            font-size: 34px;
            font-weight: 700;
            color: #263746;
        }

        .syarat-header p {
            margin: 0;
            color: #66757d;
            font-size: 15px;
            line-height: 1.7;
        }

        .breadcrumb-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px 20px;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 17px;
            flex-wrap: wrap;
        }

        .breadcrumb-title {
            font-size: 18px;
            font-weight: 600;
            color: #263238;
        }

        .breadcrumb a {
            color: #168c7a;
            text-decoration: none;
            font-weight: 500;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .breadcrumb>span:not(.breadcrumb-title):not(.current) {
            color: #999;
        }

        .breadcrumb .current {
            color: #555;
            font-weight: 500;
        }

        /* =========================
   PERMOHONAN CTA
========================= */

        .permohonan-cta {
            max-width: 900px;
            margin: 70px auto 0;
            padding: 45px 30px;
            text-align: center;
            background: #f1f5f4;
            border: 1px solid #e3ebe9;
            border-radius: 20px;
        }

        .permohonan-cta h2 {
            font-size: 28px;
            color: #263746;
            margin-bottom: 10px;
        }

        .permohonan-cta p {
            max-width: 650px;
            margin: 0 auto 25px;
            color: #687477;
            font-size: 14px;
            line-height: 1.7;
        }

        .permohonan-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 13px 25px;
            background: #168c83;
            color: #ffffff;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            transition: 0.25s ease;
        }

        .permohonan-button:hover {
            background: #11756d;
            transform: translateY(-2px);
        }
    </style>

</head>


<body>


    <?php include 'header.php'; ?>

    <!-- =========================
     SYARAT PAGE
========================= -->

    <section class="syarat-page">

        <div class="breadcrumb-container">

            <div class="breadcrumb">

                <span class="breadcrumb-title">
                    Anda berada di sini:
                </span>

                <a href="index.php">
                    Utama
                </a>

                <span>/</span>

                <span class="current">
                    Syarat Permohonan
                </span>

            </div>

        </div>


        <div class="syarat-container">

            <div class="syarat-header">

                <h1>
                    Syarat-Syarat Permohonan
                </h1>

                <p>
                    Syarat dan dokumen yang diperlukan bagi
                    permohonan petak Bazar Ramadan.
                </p>

            </div>


            <!-- =========================
             SYARAT-SYARAT PEMOHON
        ========================= -->

            <div class="syarat-list">

                <div class="syarat-item">

                    <div class="syarat-number">
                        01
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Warganegara Malaysia
                        </h3>

                        <p>
                            Warganegara Malaysia 18 tahun keatas
                            & beragama Islam.
                        </p>

                    </div>

                </div>


                <div class="syarat-item">

                    <div class="syarat-number">
                        02
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Keutamaan kepada pemastautin
                        </h3>

                        <p>
                            Keutamaan kepada pemastautin yang
                            beralamat di Muar.
                        </p>

                    </div>

                </div>


                <div class="syarat-item">

                    <div class="syarat-number">
                        03
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Satu lokasi bagi satu pemohon
                        </h3>

                        <p>
                            Hanya dibenarkan untuk memohon satu
                            lokasi bagi satu pemohon.
                        </p>

                    </div>

                </div>


                <div class="syarat-item">

                    <div class="syarat-number">
                        04
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Permohonan melebihi satu lokasi
                        </h3>

                        <p>
                            Pihak majlis berhak menolak permohonan
                            yang melebihi satu lokasi.
                        </p>

                    </div>

                </div>


                <div class="syarat-item">

                    <div class="syarat-number">
                        05
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Bayaran
                        </h3>

                        <p>
                            Bersedia untuk menjelaskan bayaran-bayaran
                            yang dikenakan oleh pihak MPM.
                        </p>

                    </div>

                </div>


                <div class="syarat-item">

                    <div class="syarat-number">
                        06
                    </div>

                    <div class="syarat-content">

                        <h3>
                            Pengundian tapak
                        </h3>

                        <p>
                            Hendaklah hadir pada hari pengundian tapak
                            pada tarikh yang akan ditetapkan oleh pihak
                            Majlis.
                        </p>

                    </div>

                </div>

            </div>



        </div>

    </section>


    <!-- =========================
     1) DOKUMEN BAZAR
========================= -->

    <section class="section dokumen-section">

        <div class="section-container">


            <div class="section-heading">


                <h2 class="section-title">
                    Dokumen Bazar
                </h2>

                <p class="section-text">
                    Dokumen yang diperlukan bagi permohonan
                    Bazar Ramadan.
                </p>

            </div>


            <div class="dokumen-grid">


                <div class="dokumen-card">

                    <div class="dokumen-icon">
                        <i class="bi bi-person-vcard"></i>
                    </div>

                    <div class="dokumen-number">
                        01
                    </div>

                    <h3>
                        Salinan IC
                    </h3>

                    <p>
                        Salinan IC
                    </p>

                </div>


                <div class="dokumen-card">

                    <div class="dokumen-icon">
                        <i class="bi bi-building"></i>
                    </div>

                    <div class="dokumen-number">
                        02
                    </div>

                    <h3>
                        Salinan SSM
                    </h3>

                    <p>
                        Salinan SSM yang didaftarkan
                        dalam daerah Muar.
                    </p>

                </div>


                <div class="dokumen-card">

                    <div class="dokumen-icon">
                        <i class="bi bi-file-medical"></i>
                    </div>

                    <div class="dokumen-number">
                        03
                    </div>

                    <h3>
                        Salinan buku Suntikan Tifoid
                    </h3>

                    <p>
                        Salinan buku Suntikan Tifoid.
                    </p>

                </div>


                <div class="dokumen-card">

                    <div class="dokumen-icon">
                        <i class="bi bi-person-badge"></i>
                    </div>

                    <div class="dokumen-number">
                        04
                    </div>

                    <h3>
                        Salinan sijil pengendali makanan
                    </h3>

                    <p>
                        Salinan sijil pengendali makanan.
                    </p>

                </div>


            </div>

        </div>
        <div class="permohonan-cta">

            <h2>Berminat untuk memohon?</h2>

            <p>
                Pastikan anda memenuhi semua syarat dan menyediakan
                dokumen yang diperlukan sebelum membuat permohonan.
            </p>

            <a href="<?php echo $permohonanLink; ?>" class="permohonan-button">
                Mohon Sekarang
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>
    </section>



    <?php include 'footer.php'; ?>


</body>

</html>