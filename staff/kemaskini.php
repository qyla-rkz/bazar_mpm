<?php

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION['google_email'])) {
    header('Location: google_login.php?redirect=kemaskini.php');
    exit;
}


/* =========================================================
   GOOGLE ACCOUNT
========================================================= */

$gmail = $_SESSION['google_email'] ?? '';

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);
/* =========================================================
   GET APPLICATION
   ONLY STATUS = PerluKemaskini WILL SHOW THE CARD
========================================================= */

$applications = [];

$stmt = $conn->prepare("
    SELECT
        id,
        nama_penuh,
        lokasi_bazar,
        kategori_jualan,
        jenis_kategori_jualan,
        catatan_kemaskini,
        created_at
    FROM permohonan_bazar
    WHERE gmail = ?
      AND status = 'Perlu Kemaskini'
    ORDER BY id DESC
");

if (!$stmt) {
    die('Database error: ' . $conn->error);
}

$stmt->bind_param("s", $gmail);
$stmt->execute();

$result = $stmt->get_result();


while ($row = $result->fetch_assoc()) {
    $applications[] = $row;
}

$stmt->close();


/* =========================================================
   HEADER
========================================================= */

include 'header.php';

?>

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>
        Kemaskini Permohonan Bazar Ramadan |
        Majlis Perbandaran Muar
    </title>


    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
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


        /* =====================================================
           PAGE
        ===================================================== */

        .permohonan-page {
            padding: 140px 6% 80px;
            background: #f1f5f4;
            min-height: 100vh;
        }


        .permohonan-container {
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
        }


        /* =====================================================
           BREADCRUMB
        ===================================================== */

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
            font-weight: 500;
        }


        .breadcrumb .current {
            color: #555;
            font-weight: 500;
        }


        /* =====================================================
           PAGE HEADER
        ===================================================== */

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }


        .page-header h1 {
            margin: 0 0 12px;
            color: #263746;
            font-size: 38px;
            line-height: 1.2;
        }


        .page-header p {
            margin: 0;
            color: #687477;
            font-size: 15px;
            line-height: 1.7;
        }


        /* =====================================================
           UPDATE CARD
        ===================================================== */

        .update-card {
            background: #ffffff;
            border: 1px solid #e3ebe9;
            border-radius: 12px;
            padding: 20px;
            min-width: 0;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
            transition: box-shadow 0.2s ease, transform 0.2s ease;
        }

        .update-card:hover {
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.07);
        }

        /* SMALLER ICON */
        .update-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            border-radius: 10px;
            background: #eaf7f2;
            color: #168c83;
            font-size: 20px;
        }

        /* TITLE */
        .update-card h2 {
            margin: 0 0 8px;
            color: #263746;
            font-size: 17px;
            line-height: 1.45;
        }

        /* DESCRIPTION */
        .update-card>p {
            margin: 0 0 15px;
            color: #687477;
            font-size: 12px;
            line-height: 1.6;
        }

        /* APPLICATION INFORMATION */
        .application-info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }

        .info-item {
            min-width: 0;
            padding: 9px 10px;
            background: #f5f8f7;
            border: 1px solid #e3ebe9;
            border-radius: 7px;
        }

        .info-item span {
            display: block;
            margin-bottom: 3px;
            color: #8a9597;
            font-size: 10px;
            line-height: 1.4;
        }

        .info-item strong {
            display: block;
            color: #263746;
            font-size: 12px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        /* UPDATE NOTE */
        .catatan-box {
            padding: 10px 12px;
            margin-bottom: 14px;
            background: #fff8e8;
            border: 1px solid #f0dfad;
            border-radius: 8px;
        }

        .catatan-title {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 5px;
            color: #8a6500;
            font-size: 12px;
            font-weight: 600;
        }

        .catatan-text {
            color: #625b47;
            font-size: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        /* BUTTON */
        .button-area {
            display: flex;
            justify-content: flex-end;
        }

        .update-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 9px 12px;
            border-radius: 6px;
            background: #168c83;
            color: #ffffff;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            line-height: 1.5;
            transition: 0.2s ease;
        }

        .update-button:hover {
            background: #11756d;
            color: #ffffff;
        }


        /* =====================================================
           EMPTY CARD
        ===================================================== */

        .empty-card {
            background: #ffffff;
            border: 1px solid #e3ebe9;
            border-radius: 18px;

            padding: 55px 30px;

            text-align: center;

            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.03);
        }


        .empty-card i {
            font-size: 45px;
            color: #168c83;
        }


        .empty-card h2 {
            margin: 18px 0 8px;

            color: #263746;
            font-size: 21px;
        }


        .empty-card p {
            margin: 0;

            color: #687477;
            font-size: 14px;
        }


        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;

            margin-top: 22px;
            padding: 11px 20px;

            border: 1px solid #d8e2df;
            border-radius: 8px;

            color: #168c83;
            background: #ffffff;

            font-size: 14px;
            font-weight: 600;
        }


        .back-button:hover {
            background: #f5f8f7;
            color: #11756d;
        }


        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 768px) {

            .permohonan-page {
                padding: 120px 5% 60px;
            }


            .page-header h1 {
                font-size: 30px;
            }


            .update-card {
                padding: 24px;
            }


            .application-info {
                grid-template-columns: 1fr;
            }


            .button-area {
                justify-content: stretch;
            }


            .update-button {
                width: 100%;
            }

        }

        .application-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            align-items: start;
        }

        @media (max-width: 768px) {
            .permohonan-page {
                padding: 115px 5% 45px;
            }

            .page-header {
                margin-bottom: 25px;
            }

            .page-header h1 {
                font-size: 27px;
            }

            .page-header p {
                font-size: 13px;
            }

            .application-grid {
                grid-template-columns: 1fr;
                gap: 14px;
            }

            .update-card {
                padding: 16px;
            }
        }

        @media (min-width: 769px) and (max-width: 1000px) {
            .application-grid {
                gap: 12px;
            }

            .update-card {
                padding: 15px;
            }
        }

        /* =====================================================
   SUCCESS & ERROR MESSAGE
===================================================== */

        .form-alert {
            display: flex;
            align-items: flex-start;
            gap: 12px;

            padding: 16px 20px;
            margin: 0 0 25px;

            border-radius: 10px;

            font-size: 14px;
            line-height: 1.7;

            overflow-wrap: anywhere;
        }

        /* SUCCESS MESSAGE */
        .form-alert.success {
            color: #176b50;
            background: #edf9f2;
            border: 1px solid #bce7cf;
            border-left: 5px solid #239b69;
        }

        .form-alert.success i {
            color: #239b69;
            font-size: 20px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* ERROR MESSAGE */
        .form-alert.error {
            color: #a52b35;
            background: #fff1f1;
            border: 1px solid #f2c5c8;
            border-left: 5px solid #dc3545;
        }

        .form-alert.error i {
            color: #dc3545;
            font-size: 20px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* MOBILE RESPONSIVE */
        @media (max-width: 576px) {
            .form-alert {
                padding: 13px 15px;
                margin-bottom: 20px;
                font-size: 13px;
                gap: 10px;
            }

            .form-alert i {
                font-size: 18px;
            }
        }
    </style>

</head>


<main class="permohonan-page">


    <!-- =====================================================
         BREADCRUMB
    ====================================================== -->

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
                Kemaskini Permohonan
            </span>

        </div>

    </div>


    <div class="permohonan-container">


        <!-- =================================================
             PAGE HEADER
        ================================================== -->

        <div class="page-header">

            <h1>
                Kemaskini Permohonan
            </h1>

            <p>
                Semak maklumat dan catatan yang diberikan
                sebelum membuat kemaskini permohonan anda.
            </p>

        </div>

    </div>

    <!-- =================================================
             SUCCESS MESSAGE
        ================================================== -->

    <?php if (!empty($successMessage)): ?>

        <div class="form-alert success">

            <i class="bi bi-check-circle-fill"></i>

            <?php
            echo htmlspecialchars($successMessage);
            ?>

        </div>

    <?php endif; ?>


    <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

    <?php if (!empty($errorMessage)): ?>

        <div class="form-alert error">

            <i class="bi bi-exclamation-circle-fill"></i>

            <?php
            echo htmlspecialchars($errorMessage);
            ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($applications)): ?>

        <div class="application-grid">

            <?php foreach ($applications as $application): ?>

                <div class="update-card">

                    <div class="update-icon">

                        <i class="bi bi-pencil-square"></i>

                    </div>


                    <h2>
                        Permohonan Memerlukan Kemaskini
                    </h2>


                    <p>
                        Permohonan Bazar Ramadan anda memerlukan
                        kemaskini. Sila semak catatan daripada
                        pihak Majlis Perbandaran Muar dan kemas kini
                        maklumat atau dokumen yang diperlukan.
                    </p>


                    <!-- =================================================
                     APPLICATION INFORMATION
                ================================================== -->

                    <div class="application-info">


                        <div class="info-item">

                            <span>
                                Nama Pemohon
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['nama_penuh']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Lokasi Bazar
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['lokasi_bazar']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Kategori Jualan
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['kategori_jualan']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Jenis Kategori Jualan
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['jenis_kategori_jualan']
                                );
                                ?>
                            </strong>

                        </div>


                    </div>


                    <!-- =================================================
                     CATATAN KEMASKINI
                     ONLY DISPLAY IF THERE IS A NOTE
                ================================================== -->

                    <?php if (!empty($application['catatan_kemaskini'])): ?>

                        <div class="catatan-box">

                            <div class="catatan-title">

                                <i class="bi bi-chat-left-text"></i>

                                Catatan Kemaskini

                            </div>


                            <div class="catatan-text">

                                <?php
                                echo nl2br(
                                    htmlspecialchars(
                                        $application['catatan_kemaskini']
                                    )
                                );
                                ?>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- =================================================
                     GO TO DETAIL PAGE
                ================================================== -->

                    <div class="button-area">

                        <a
                            href="kemaskini_detail.php?id=<?php echo (int)$application['id']; ?>"
                            class="update-button">

                            <i class="bi bi-pencil-square"></i>

                            Kemaskini Permohonan

                        </a>

                    </div>


                </div>

            <?php endforeach; ?>
        </div>
    <?php else: ?>


        <!-- =================================================
                 NO APPLICATION
            ================================================== -->

        <div class="empty-card">

            <i class="bi bi-check-circle"></i>

            <h2>
                Tiada Permohonan Untuk Dikemaskini
            </h2>

            <p>
                Pada masa ini, tiada permohonan Bazar Ramadan
                yang memerlukan kemaskini.
            </p>

        </div>


    <?php endif; ?>


    </div>



</main>


<?php include 'footer.php'; ?>