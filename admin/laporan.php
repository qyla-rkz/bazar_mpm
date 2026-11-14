<?php

/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . '/../api/config.php';


/* =========================================================
   SESSION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK ADMIN LOGIN
========================================================= */

if (
    !isset($_SESSION['user_staf']) ||
    empty($_SESSION['user_staf'])
) {
    header("Location: index.php");
    exit;
}


/* =========================================================
   ADMIN INFORMATION
========================================================= */

$currentStaffID = $_SESSION['user_staf'];

$currentStaffName = $_SESSION['user_nama'] ?? 'Admin';


/* =========================================================
   PAGE TITLE
========================================================= */

$pageTitle = "Laporan";

?>

<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($pageTitle) ?> | Bazar Ramadan
    </title>


    <!-- Bootstrap 5 -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">


    <!-- Bootstrap Icons -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>
        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            background: #f5f7f9;

            font-family:
                Arial,
                Helvetica,
                sans-serif;

            color: #263238;

        }


        /* =================================================
           MAIN CONTENT
        ================================================= */

        .main-content {

            padding: 35px 40px;

            min-height: 100vh;

        }


        /* =================================================
           PAGE HEADER
        ================================================= */


        .page-header {
            margin-bottom: 25px;
        }


        .page-header h2 {
            margin: 0;
            font-size: 28px;
            font-weight: 700;
            color: #164e47;
        }

        .page-header p {
            margin: 7px 0 0;
            color: #6b7d79;


        }

        /* =================================================
           REPORT GRID
        ================================================= */

        .report-grid {

            display: grid;

            grid-template-columns:
                repeat(2, minmax(0, 1fr));

            gap: 25px;

        }


        /* =================================================
           REPORT CARD
        ================================================= */

        .report-card {

            background: #ffffff;

            border-radius: 18px;

            padding: 30px;

            border: 1px solid #e5e9ec;

            box-shadow:
                0 4px 15px rgba(0, 0, 0, 0.05);

            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease;

            display: flex;

            flex-direction: column;

            min-height: 260px;

        }


        .report-card:hover {

            transform: translateY(-4px);

            box-shadow:
                0 10px 25px rgba(0, 0, 0, 0.08);

        }


        /* =================================================
           ICON
        ================================================= */

        .report-icon {

            width: 62px;

            height: 62px;

            border-radius: 15px;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 28px;

            margin-bottom: 22px;

        }


        .icon-permohonan {

            background: #e8f5e9;

            color: #198754;

        }


        .icon-lokasi {

            background: #fff8e1;

            color: #d39e00;

        }


        /* =================================================
           CARD CONTENT
        ================================================= */

        .report-card h3 {

            margin: 0 0 10px;

            font-size: 21px;

            font-weight: 700;

            color: #263238;

        }


        .report-card p {

            margin: 0;

            color: #6c757d;

            font-size: 14px;

            line-height: 1.7;

            flex-grow: 1;

        }


        /* =================================================
           BUTTON
        ================================================= */

        .report-button {

            margin-top: 25px;

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            width: fit-content;

            padding: 11px 20px;

            border-radius: 9px;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            transition: 0.2s ease;

        }


        .button-green {

            background: #198754;

            color: #ffffff;

        }


        .button-green:hover {

            background: #157347;

            color: #ffffff;

        }


        .button-yellow {

            background: #d39e00;

            color: #ffffff;

        }


        .button-yellow:hover {

            background: #b88600;

            color: #ffffff;

        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media (max-width: 900px) {

            .report-grid {

                grid-template-columns: 1fr;

            }

        }


        @media (max-width: 600px) {

            .main-content {

                padding: 25px 18px;

            }


            .page-header h2 {

                font-size: 24px;

            }


            .report-card {

                padding: 24px;

            }

        }
    </style>

</head>


<body>

    <div class="page-header">

        <h2>

            Laporan

        </h2>

        <p>

            Sila pilih jenis laporan yang ingin dilihat.

        </p>

    </div>



    <!-- =================================================
         REPORT CARDS
    ================================================= -->

    <div class="report-grid">


        <!-- =================================================
             REKOD PERMOHONAN
        ================================================= -->

        <div class="report-card">


            <div class="report-icon icon-permohonan">

                <i class="bi bi-file-earmark-text"></i>

            </div>


            <h3>

                Rekod Permohonan

            </h3>


            <p>

                Lihat dan semak rekod permohonan Bazar Ramadan
                yang telah diterima mengikut maklumat pemohon,
                lokasi, kategori dan status permohonan.

            </p>


            <a
                href="dashboard.php?page=laporan_permohonan"
                class="report-button button-green">

                <i class="bi bi-arrow-right-circle"></i>

                Lihat Laporan

            </a>


        </div>



        <!-- =================================================
             LOKASI & KEKOSONGAN
        ================================================= -->

        <div class="report-card">


            <div class="report-icon icon-lokasi">

                <i class="bi bi-geo-alt"></i>

            </div>


            <h3>

                Lokasi & Kekosongan

            </h3>


            <p>

                Lihat jumlah petak, jumlah permohonan dan
                kekosongan bagi setiap lokasi mengikut tahun
                penganjuran Bazar Ramadan.

            </p>


            <a
                href="dashboard.php?page=laporan_lokasi"
                class="report-button button-yellow">

                <i class="bi bi-arrow-right-circle"></i>

                Lihat Laporan

            </a>


        </div>


    </div>


    </div>


</body>

</html>