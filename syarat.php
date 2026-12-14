<?php

require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['peniaga_id']) || isset($_SESSION['user_id']);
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
    // Peniaga berdaftar dibawa terus ke paparan syarat di dashboard (Gambar 2)
    header("Location: peniaga/dashboard.php#syarat");
    exit;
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

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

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
            font-family: 'Outfit', sans-serif;
            color: #1e293b;
            background: #f8fafc;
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

    <!-- ========================================================
         SEKSYEN SYARAT KELAYAKAN & PERATURAN (SEBIJI GAMBAR 2)
    ========================================================= -->
    <main style="padding: 100px 4% 80px; background: #f8fafc; min-height: 85vh;">
        <div style="max-width: 1200px; margin: 0 auto;">

            <!-- Header Card (Sebiji Gambar 2) -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.5rem 1.8rem; margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                <div>
                    <h3 style="font-size: 1.35rem; font-weight: 800; color: #0f172a; margin: 0 0 4px 0; display: flex; align-items: center; gap: 8px;">
                        <i class="bi bi-journal-text" style="color:#00897b;"></i> Syarat &amp; Kelayakan Pelesenan Bazar
                    </h3>
                    <p style="font-size: 0.88rem; color: #64748b; margin: 0;">
                        Syarat-syarat rasmi yang ditetapkan oleh Majlis Perbandaran Muar bagi permohonan permit petak Bazar Ramadan.
                    </p>
                </div>
                <span style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 6px 16px; border-radius: 9999px; font-size: 0.8rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;">
                    <i class="bi bi-shield-exclamation"></i> Wajib Dipatuhi
                </span>
            </div>

            <!-- Content Card (Sebiji Gambar 2) -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.8rem; margin-bottom: 2rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
                <h5 style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin-bottom: 1rem; display: flex; align-items: center; gap: 8px;">
                    <i class="bi bi-card-checklist" style="color: #00897b;"></i> Syarat Kelayakan Pemohon:
                </h5>
                <ol style="color: #475569; font-size: 0.92rem; line-height: 1.85; margin-bottom: 1.5rem; padding-left: 20px;">
                    <li style="margin-bottom: 6px;">Pemohon mestilah <strong>Warganegara Malaysia</strong> dan berumur <strong>18 tahun ke atas</strong> pada tarikh permohonan dibuat.</li>
                    <li style="margin-bottom: 6px;">Keutamaan diberikan kepada individu yg mempunyai kad pengenalan beralamatkan kawasan daerah Muar serta penduduk yang menetap di dalam kawasan daerah Muar.</li>
                    <li style="margin-bottom: 6px;">Bagi penjual makanan dan minuman, pemohon serta semua pembantu gerai wajib telah menerima <strong>Suntikan Anti-Tifoid</strong> yang masih sah laku.</li>
                    <li style="margin-bottom: 6px;">Pemohon serta pembantu wajib mempunyai <strong>Sijil Kursus Pengendalian Makanan</strong> yang diiktiraf oleh Kementerian Kesihatan Malaysia (KKM).</li>
                    <li style="margin-bottom: 6px;">Suruhanjaya Syarikat Malaysia (SSM) mestilah yang <strong>didaftarkan di Muar</strong> sahaja.
                    <li style="margin-bottom: 6px;">Permohonan hendaklah dibuat secara atas talian melalui portal <strong>SMART BAZAR@MUAR</strong> sebelum tarikh tutup rasmi.</li>
                </ol>

                <div style="background: #fef2f2; border: 1.5px solid #fecaca; border-radius: 12px; padding: 16px 20px;">
                    <h6 style="color: #dc2626; font-weight: 800; font-size: 0.95rem; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                        <i class="bi bi-slash-circle"></i> LARANGAN KERAS SUB-SEWA / PINDAH MILIK TAPAK:
                    </h6>
                    <p style="color: #b91c1c; font-size: 0.88rem; line-height: 1.55; margin: 0;">
                        Peniaga yang berjaya memperoleh petak <strong>DILARANG SAMA SEKALI</strong> menjual, menyewakan, atau memindah milik petak kepada mana-mana pihak ketiga.
                        Tindakan pembatalan permit serta-merta dan senarai hitam (blacklist) akan dikenakan ke atas peniaga yang melanggar peraturan ini.
                    </p>
                </div>
            </div>

        </div>
    </main>



    <?php include 'footer.php'; ?>


</body>

</html>