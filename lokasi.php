<?php
require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
if (isset($_SESSION['user_peranan'])) {
    $loginText = "Dashboard";
    $loginLink = ($_SESSION['user_peranan'] === 'Super Admin') ? "superadmin/dashboard.php" : "admin/dashboard.php";
} elseif ($isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "peniaga/dashboard.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login_peniaga.php";
}

/* =========================
   AMBIL KUOTA TAHUNAN LOKASI
========================= */

// Paparkan kuota bagi tahun bazar yang ingin dipaparkan
$tahunBazar = (int) date('Y');

$sql = "
    SELECT
        l.id,
        l.nama_lokasi,
        l.aktif,

        COALESCE(pt.jumlah_petak, 0) AS jumlah_petak,

        COALESCE(p.jumlah_diluluskan, 0) AS jumlah_diluluskan

    FROM lokasi_bazar l

    LEFT JOIN petak_tahunan pt
        ON pt.lokasi_id = l.id
        AND pt.tahun = ?

    LEFT JOIN (
        SELECT
            lokasi_id,
            COUNT(*) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE status = 'Diluluskan'
          AND tahun_bazar = ?
        GROUP BY lokasi_id
    ) p
        ON p.lokasi_id = l.id

    WHERE l.aktif = 1

    ORDER BY l.id ASC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Ralat pangkalan data: ' . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $stmt,
    "ii",
    $tahunBazar,
    $tahunBazar
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (!$result) {
    die('Ralat mendapatkan data lokasi.');
}
?>

<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>Bazar Ramadan | Majlis Perbandaran Muar</title>

    <meta name="description"
        content="Sistem Permohonan Bazar Ramadan Majlis Perbandaran Muar.">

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

        img {
            max-width: 100%;
            display: block;
        }

        /* =========================
           LOKASI PAGE
        ========================= */

        .lokasi-page {
            padding: 140px 6% 80px;
            background: #f1f5f6;
            min-height: 100vh;
        }

        .lokasi-container {
            max-width: 1200px;
            margin: auto;
        }

        .lokasi-header {
            text-align: center;
            margin-bottom: 45px;
        }

        .lokasi-header h1 {
            margin: 0 0 12px;
            font-size: 34px;
            font-weight: 700;
            color: #263746;
        }

        .lokasi-header p {
            margin: 0;
            color: #66757d;
            font-size: 15px;
            line-height: 1.7;
        }

        .lokasi-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
        }

        .lokasi-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 28px;
            border: 1px solid #e2e7e9;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.05);
            transition: 0.25s ease;
        }

        .lokasi-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.08);
        }

        .lokasi-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #e7f5f3;
            color: #168c83;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 22px;
            margin-bottom: 18px;
        }

        .lokasi-card h3 {
            margin: 0 0 10px;
            color: #263746;
            font-size: 20px;
            font-weight: 700;
        }

        .lokasi-card p {
            margin: 0 0 20px;
            color: #6d7a81;
            font-size: 14px;
        }

        .lokasi-info {
            display: flex;
            align-items: center;
            justify-content: space-between;

            padding-top: 18px;

            border-top: 1px solid #edf0f1;

            gap: 15px;
        }

        .lokasi-label {
            color: #7b878d;
            font-size: 13px;
        }

        .lokasi-number {
            color: #168c83;
            font-size: 22px;
            font-weight: 700;
        }

        .lokasi-unit {
            color: #7b878d;
            font-size: 12px;
            margin-left: 3px;
        }

        .empty-location {
            grid-column: 1 / -1;

            background: #ffffff;

            border-radius: 16px;

            padding: 50px 20px;

            text-align: center;

            color: #7b878d;

            border: 1px solid #e2e7e9;
        }

        @media (max-width: 800px) {

            .lokasi-grid {
                grid-template-columns: 1fr;
            }

            .lokasi-header h1 {
                font-size: 28px;
            }

        }

        @media (max-width: 600px) {

            .lokasi-page {
                padding: 120px 5% 60px;
            }

            .lokasi-card {
                padding: 22px;
            }

            .lokasi-card h3 {
                font-size: 18px;
            }

            .lokasi-info {
                align-items: flex-start;
            }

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
    </style>

</head>

<body>

    <?php include 'header.php'; ?>



    <!-- =========================
         LOKASI SECTION
    ========================= -->

    <section class="lokasi-page">

        <div class="breadcrumb-container">
            <div class="breadcrumb">
                <span class="breadcrumb-title">Anda berada di sini:</span>

                <a href="index.php">Utama</a>
                <span>/</span>

                <a href="index.php#lokasi">Lokasi</a>
                <span>/</span>

                <span class="current">Butiran Lokasi</span>
            </div>
        </div>

        <div class="lokasi-container">

            <div class="lokasi-header">

                <h1>
                    Lokasi Bazar Ramadan
                </h1>

                <p>
                    Senarai lokasi bazar Ramadan yang disediakan oleh
                    Majlis Perbandaran Muar.
                </p>

            </div>


            <div class="lokasi-grid">

                <?php if (mysqli_num_rows($result) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <div class="lokasi-card">

                            <div class="lokasi-icon">
                                <i class="bi bi-geo-alt-fill"></i>
                            </div>

                            <h3>
                                <?php
                                echo htmlspecialchars($row['nama_lokasi']);
                                ?>
                            </h3>

                            <div class="lokasi-info">

                                <div class="lokasi-label">
                                    Bilangan Petak MPM
                                </div>

                                <div>

                                    <span class="lokasi-number">
                                        <?php

                                        $jumlahPetak = (int) ($row['jumlah_petak'] ?? 0);

                                        $bakiPetak = max(
                                            0,
                                            $jumlahPetak - (int) $row['jumlah_diluluskan']
                                        );

                                        echo $bakiPetak;
                                        ?>
                                    </span>

                                    <span class="lokasi-unit">
                                        petak
                                    </span>

                                </div>

                            </div>

                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-location">

                        <i class="bi bi-info-circle"
                            style="font-size: 30px;"></i>

                        <p>
                            Tiada lokasi bazar tersedia buat masa ini.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>


    <?php include 'footer.php'; ?>

</body>

</html>