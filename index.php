<?php

require_once __DIR__ . '/api/config.php';
session_start();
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <title>SMART BAZAR@MUAR | Majlis Perbandaran Muar</title>

    <meta name="description"
        content="SMART BAZAR@MUAR - Sistem Permohonan Petak Bazar Ramadan Majlis Perbandaran Muar.">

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
           HERO
        ========================= */

        .hero {
            min-height: 55vh;

            position: relative;

            display: flex;
            align-items: center;

            background:
                linear-gradient(rgba(0, 0, 0, 0.45),
                    rgba(0, 0, 0, 0.45)),
                url("assets/images/hero.jpg");

            background-size: cover;
            background-position: center;
        }

        .hero-content {
            width: 100%;
            max-width: 1200px;

            margin: auto;

            padding: 120px 6% 80px;

            color: #ffffff;
        }

        .hero-small {
            font-size: 14px;
            font-weight: 600;

            letter-spacing: 2px;
            text-transform: uppercase;

            margin-bottom: 18px;
        }

        .hero h1 {
            max-width: 760px;

            font-size: clamp(45px, 7vw, 82px);

            line-height: 1.05;

            margin-bottom: 25px;
        }

        .hero h1 span {
            color: #7fe3d5;
        }

        .hero-description {
            max-width: 600px;

            font-size: 17px;

            color: rgba(255, 255, 255, 0.9);

            margin-bottom: 35px;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;

            padding: 14px 27px;

            border-radius: 30px;

            font-size: 14px;
            font-weight: 600;

            transition: 0.25s;
        }

        .btn-primary {
            background: #168c83;
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #11736c;
            transform: translateY(-2px);
        }

        .btn-outline {
            border: 1px solid rgba(255, 255, 255, 0.7);
            color: #ffffff;
        }

        .btn-outline:hover {
            background: #ffffff;
            color: #263238;
        }


        /* =========================
           INTRO
        ========================= */

        .section {
            padding: 100px 6%;
        }

        .section-container {
            max-width: 1200px;
            margin: auto;
        }

        .intro {
            display: grid;
            grid-template-columns: 1fr 1fr;

            gap: 70px;

            align-items: center;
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
            font-size: 42px;
            line-height: 1.15;

            margin-bottom: 20px;
        }

        .section-text {
            color: #687477;
            font-size: 15px;
        }

        .intro-image {
            height: 420px;

            border-radius: 24px;

            background:
                linear-gradient(rgba(0, 0, 0, 0.15),
                    rgba(0, 0, 0, 0.15)),
                url("assets/images/tentang.jpg");

            background-size: cover;
            background-position: center;
        }


        /* =========================
           INFO CARDS
        ========================= */

        .cards {
            display: grid;

            grid-template-columns:
                repeat(3, 1fr);

            gap: 22px;

            margin-top: 45px;
        }

        .card {
            padding: 30px;

            border-radius: 18px;

            background: #f5f8f7;

            transition: 0.25s;
        }

        .card:hover {
            transform: translateY(-5px);

            box-shadow:
                0 12px 30px rgba(0, 0, 0, 0.08);
        }

        .card-icon {
            width: 50px;
            height: 50px;

            border-radius: 14px;

            background: #dff3f0;

            display: flex;
            align-items: center;
            justify-content: center;

            color: #168c83;

            font-size: 21px;

            margin-bottom: 20px;
        }

        .card h3 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .card p {
            font-size: 14px;
            color: #687477;
        }


        /* =========================
           LOCATION
        ========================= */

        .location-section {
            background: #f5f8f7;
        }

        .location-grid {
            display: grid;

            grid-template-columns:
                1fr 1fr;

            gap: 50px;

            align-items: center;
        }

        .location-image {
            min-height: 430px;

            border-radius: 24px;

            background:
                linear-gradient(rgba(0, 0, 0, 0.2),
                    rgba(0, 0, 0, 0.2)),
                url("assets/images/location.jpg");

            background-size: cover;
            background-position: center;
        }

        .location-list {
            margin-top: 30px;
        }

        .location-item {
            display: flex;
            gap: 15px;

            padding: 18px 0;

            border-bottom: 1px solid #dfe7e5;
        }

        .location-icon {
            width: 40px;
            height: 40px;

            flex-shrink: 0;

            border-radius: 50%;

            background: #dff3f0;

            display: flex;
            align-items: center;
            justify-content: center;

            color: #168c83;
        }

        .location-item h4 {
            font-size: 15px;
            margin-bottom: 3px;
        }

        .location-item p {
            color: #687477;
            font-size: 13px;
        }

        .location-button {
            margin-top: 25px;
        }

        .btn-location {
            display: inline-flex;
            align-items: center;
            gap: 8px;

            padding: 11px 20px;

            background: #0f766e;
            color: #ffffff;

            border-radius: 8px;

            text-decoration: none;
            font-size: 14px;
            font-weight: 600;

            transition: all 0.25s ease;
        }

        .btn-location:hover {
            background: #115e59;
            color: #ffffff;
            transform: translateY(-2px);
        }

        .btn-location i {
            font-size: 15px;
            transition: transform 0.25s ease;
        }

        .btn-location:hover i {
            transform: translateX(4px);
        }

        /* =========================
           PROCESS
        ========================= */

        .process {
            text-align: center;
        }

        .process .section-text {
            max-width: 650px;
            margin: auto;
        }

        .steps {
            display: grid;

            grid-template-columns:
                repeat(5, 1fr);

            gap: 20px;

            margin-top: 55px;
        }

        .step {
            position: relative;
        }

        .step-number {
            width: 55px;
            height: 55px;

            margin: 0 auto 18px;

            border-radius: 50%;

            background: #168c83;

            color: #ffffff;

            display: flex;
            align-items: center;
            justify-content: center;

            font-weight: bold;
        }

        .step h3 {
            font-size: 15px;
            margin-bottom: 8px;
        }

        .step p {
            color: #687477;
            font-size: 13px;
        }

        /* =========================
   ANNOUNCEMENT
========================= */

        .announcement-section {
            background: #f5f8f7;
            padding-top: 70px;
            padding-bottom: 70px;
        }

        .announcement-list {
            margin-top: 35px;
        }

        .announcement-item {
            display: flex;
            align-items: flex-start;
            gap: 22px;
            padding: 28px;
            max-width: 1040px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e9e7;
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.04);
        }

        /* =========================
   DATE
========================= */

        .announcement-date {
            width: 58px;
            height: 62px;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: #dff3f0;
            color: #168c83;
            border-radius: 10px;
        }

        .announcement-date strong {
            font-size: 20px;
            line-height: 1;
        }

        .announcement-date span {
            margin-top: 4px;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        /* =========================
   CONTENT & SIDE-BY-SIDE GRID
========================= */

        .announcement-content {
            flex: 1;
            min-width: 0;
        }

        .announcement-grid {
            display: grid;
            grid-template-columns: 1.08fr 0.92fr;
            gap: 24px;
            align-items: stretch;
        }

        .announcement-grid.no-poster {
            grid-template-columns: 1fr;
        }

        .announcement-left-pane {
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .announcement-content h3 {
            font-size: 20px;
            line-height: 1.35;
            margin: 0 0 10px;
            color: #1e293b;
            font-weight: 800;
        }

        .announcement-desc p {
            margin: 0 0 10px;
            color: #475569;
            font-size: 13.5px;
            line-height: 1.6;
        }

        /* =========================
   PERIOD
========================= */

        .announcement-period {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            width: fit-content;
            margin-bottom: 12px;
            padding: 6px 12px;
            background: #eef8f6;
            border: 1px solid #d1eae5;
            border-radius: 8px;
            color: #0f766e;
            font-size: 12px;
            font-weight: 700;
        }

        .announcement-period i {
            font-size: 13.5px;
            color: #0f766e;
        }

        /* =========================
   POSTER (RIGHT SIDE)
========================= */

        .announcement-right-pane {
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .announcement-poster-card {
            width: 100%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .announcement-poster-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        }

        .announcement-poster-card a {
            display: block;
            background: #f8fafc;
            text-decoration: none;
        }

        .announcement-poster-card img {
            display: block;
            width: 100%;
            height: auto;
            max-height: 480px;
            object-fit: contain;
            margin: 0 auto;
        }

        .poster-zoom-hint {
            padding: 6px 10px;
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            text-align: center;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
        }

        .poster-zoom-hint i {
            margin-right: 4px;
            color: #0f766e;
        }


        /* =========================
   COUNTDOWN
========================= */

        .announcement-countdown {
            margin-top: auto;

            padding: 14px 18px;

            text-align: center;

            background: #f5f8f7;

            border: 1px solid #dfe8e5;

            border-radius: 12px;
        }

        .countdown-title {
            font-size: 14px;

            font-weight: 700;

            color: #263238;

            margin-bottom: 10px;
        }

        .countdown-box {
            display: flex;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .countdown-box>div {
            display: inline-flex;
            align-items: baseline;
            justify-content: center;
            gap: 5px;
            padding: 8px 14px;
            background: #ffffff;
            border: 1px solid #e3e9e7;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
        }

        .countdown-box strong {
            display: inline;
            font-size: 19px;
            line-height: 1;
            font-weight: 800;
            color: #0f766e;
        }

        .countdown-box span {
            display: inline;
            margin-top: 0;
            font-size: 12px;
            color: #526063;
            font-weight: 600;
        }

        .countdown-text {
            margin-top: 8px;

            font-size: 12px;

            color: #687477;
        }


        /* =========================
   EMPTY
========================= */

        .announcement-empty {
            margin-top: 30px;

            padding: 30px;

            text-align: center;

            background: #ffffff;

            border: 1px solid #e2e9e7;

            border-radius: 12px;

            color: #687477;

            font-size: 14px;
        }

        /* =========================
   ACTION: LIHAT INFO LEPAS
========================= */

        .announcement-archive-action {
            margin-top: 30px;
            display: flex;
            justify-content: center;
        }

        .btn-info-lepas {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 26px;
            background: #ffffff;
            color: #0f766e;
            border: 1.5px solid #0f766e;
            border-radius: 12px;
            font-size: 14.5px;
            font-weight: 700;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(15, 118, 110, 0.08);
            transition: all 0.25s ease;
        }

        .btn-info-lepas:hover {
            background: #0f766e;
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(15, 118, 110, 0.2);
        }

        .btn-info-lepas i:first-child {
            font-size: 16px;
        }

        .btn-info-lepas i:last-child {
            font-size: 14px;
            transition: transform 0.2s ease;
        }

        .btn-info-lepas:hover i:last-child {
            transform: translateX(4px);
        }


        /* =========================
   ANNOUNCEMENT MOBILE
========================= */

        @media (max-width: 900px) {
            .announcement-grid {
                grid-template-columns: 1fr;
                gap: 24px;
            }
        }

        @media (max-width: 700px) {

            .announcement-section {
                padding-top: 55px;
                padding-bottom: 55px;
            }

            .announcement-item {
                padding: 20px;

                gap: 14px;
            }

            .announcement-date {
                width: 52px;
                height: 56px;
            }

            .announcement-date strong {
                font-size: 18px;
            }

            .announcement-content h3 {
                font-size: 18px;
            }

            .announcement-content p {
                font-size: 13px;
            }

            .announcement-left-pane {
                height: auto;
            }

            .announcement-countdown {
                margin-top: 14px;
            }

            .countdown-box {
                gap: 8px;
            }

            .countdown-box>div {
                width: auto;
                padding: 6px 12px;
            }

            .countdown-box strong {
                font-size: 16px;
            }

            .countdown-box span {
                font-size: 11px;
            }
        }


        @media (max-width: 500px) {

            .announcement-item {
                display: block;

                padding: 18px;
            }

            .announcement-date {
                margin-bottom: 15px;
            }

            .announcement-period {
                font-size: 11px;
            }

            .announcement-countdown {
                padding: 12px 14px;
                margin-top: 14px;
            }

            .countdown-box {
                gap: 6px;
            }

            .countdown-box>div {
                width: auto;
                padding: 5px 9px;
            }

            .countdown-box strong {
                font-size: 14px;
            }

            .countdown-box span {
                font-size: 10px;
            }
        }
    </style>
</head>

<body>

    <?php include 'header.php'; ?>


    <!-- =========================
     HERO
========================= -->

    <section class="hero">

        <div class="hero-content">

            <div class="hero-small">
                Majlis Perbandaran Muar
            </div>

            <h1>
                SMART BAZAR<span><br>@MUAR</br></span>
            </h1>

            <p class="hero-description">

                Permohonan petak Bazar Ramadan secara
                dalam talian dengan lebih mudah,
                teratur dan sistematik.

            </p>

            <div class="hero-buttons">

                <a
                    href="<?php echo htmlspecialchars($permohonanLink); ?>"
                    class="btn btn-primary">
                    Mohon Sekarang
                </a>

                <a
                    href="#tentang"
                    class="btn btn-outline">
                    Lihat Maklumat
                </a>

            </div>

        </div>

    </section>

    <!-- =========================
     ANNOUNCEMENT
========================= -->

    <?php

    $sqlMaklumat = "
    SELECT *
    FROM maklumat
    WHERE status = 'Aktif'
    ORDER BY tarikh_dicipta DESC
    LIMIT 1
";

    $resultMaklumat = mysqli_query($conn, $sqlMaklumat);

    $bulan = [
        1 => 'JAN',
        2 => 'FEB',
        3 => 'MAC',
        4 => 'APR',
        5 => 'MEI',
        6 => 'JUN',
        7 => 'JUL',
        8 => 'OGOS',
        9 => 'SEP',
        10 => 'OKT',
        11 => 'NOV',
        12 => 'DIS'
    ];

    ?>

    <section class="section announcement-section" id="pengumuman">

        <div class="section-container">

            <div class="section-label">
                Pengumuman
            </div>

            <h2 class="section-title">
                Makluman Terkini
            </h2>

            <p class="section-text">
                Maklumat dan hebahan berkaitan permohonan
                Bazar Ramadan.
            </p>
            <br>


            <?php if (mysqli_num_rows($resultMaklumat) > 0): ?>

                <?php while ($maklumat = mysqli_fetch_assoc($resultMaklumat)): ?>

                    <?php

                    $tarikhMula = new DateTime(
                        $maklumat['tarikh_mula']
                    );

                    $tarikhTutup = new DateTime(
                        $maklumat['tarikh_tutup']
                    );

                    $hari = $tarikhMula->format('d');

                    $bulanNama = $bulan[(int)$tarikhMula->format('m')];

                    $tutupDateTime =
                        $maklumat['tarikh_tutup'] . ' ' .
                        $maklumat['masa_tutup'];

                    ?>

                    <div class="announcement-item">

                        <!-- TARIKH -->
                        <div class="announcement-date">

                            <strong>
                                <?php echo $hari; ?>
                            </strong>

                            <span>
                                <?php echo $bulanNama; ?>
                            </span>

                        </div>


                        <!-- CONTENT -->
                        <div class="announcement-content">

                            <div class="announcement-grid <?php echo empty($maklumat['gambar']) ? 'no-poster' : ''; ?>">

                                <!-- KIRI: TULISAN & COUNTDOWN -->
                                <div class="announcement-left-pane">

                                    <h3>
                                        <?php echo htmlspecialchars(
                                            $maklumat['tajuk']
                                        ); ?>
                                    </h3>


                                    <?php if (!empty($maklumat['keterangan'])): ?>

                                        <div class="announcement-desc">
                                            <p>
                                                <?php echo nl2br(
                                                    htmlspecialchars(
                                                        $maklumat['keterangan']
                                                    )
                                                ); ?>
                                            </p>
                                        </div>

                                    <?php endif; ?>


                                    <!-- TARIKH PERMOHONAN -->
                                    <div class="announcement-period">

                                        <i class="bi bi-calendar-event"></i>

                                        <?php echo date(
                                            'd/m/Y',
                                            strtotime($maklumat['tarikh_mula'])
                                        ); ?>

                                        -

                                        <?php echo date(
                                            'd/m/Y',
                                            strtotime($maklumat['tarikh_tutup'])
                                        ); ?>

                                    </div>


                                    <!-- COUNTDOWN -->
                                    <div
                                        class="announcement-countdown"
                                        data-end="<?php echo $tutupDateTime; ?>">

                                        <div class="countdown-title">
                                            Permohonan Dibuka
                                        </div>

                                        <div class="countdown-box">

                                            <div>
                                                <strong class="days">00</strong>
                                                <span>Hari</span>
                                            </div>

                                            <div>
                                                <strong class="hours">00</strong>
                                                <span>Jam</span>
                                            </div>

                                            <div>
                                                <strong class="minutes">00</strong>
                                                <span>Minit</span>
                                            </div>

                                            <div>
                                                <strong class="seconds">00</strong>
                                                <span>Saat</span>
                                            </div>

                                        </div>

                                        <div class="countdown-text">
                                            sebelum tarikh tutup permohonan
                                        </div>

                                    </div>

                                </div>


                                <!-- KANAN: GAMBAR YANG DIUPLOAD -->
                                <?php if (!empty($maklumat['gambar'])): ?>

                                    <div class="announcement-right-pane">

                                        <div class="announcement-poster-card">

                                            <a href="uploads/maklumat/<?php echo htmlspecialchars($maklumat['gambar']); ?>" target="_blank" title="Klik untuk lihat gambar penuh">
                                                <img
                                                    src="uploads/maklumat/<?php
                                                                            echo htmlspecialchars(
                                                                                $maklumat['gambar']
                                                                            );
                                                                            ?>"
                                                    alt="<?php echo htmlspecialchars(
                                                                $maklumat['tajuk']
                                                            ); ?>">
                                            </a>

                                            <div class="poster-zoom-hint">
                                                <i class="bi bi-zoom-in"></i> Klik gambar untuk saiz penuh
                                            </div>

                                        </div>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="announcement-empty">
                    Tiada makluman terkini buat masa ini.
                </div>

            <?php endif; ?>

            <div class="announcement-archive-action">
                <a href="maklumat_lepas.php" class="btn-info-lepas">
                    <i class="bi bi-clock-history"></i>
                    <span>Lihat Info Lepas</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>

        </div>

    </section>
    <!-- =========================
     ABOUT
========================= -->

    <section class="section" id="tentang">

        <div class="section-container">

            <div class="intro">

                <div>

                    <div class="section-label">
                        Tentang Bazar
                    </div>

                    <h2 class="section-title">
                        Rasai kemeriahan
                        Ramadan bersama komuniti Muar
                    </h2>

                    <p class="section-text">

                        Bazar Ramadan merupakan salah satu
                        lokasi tumpuan masyarakat untuk mendapatkan
                        pelbagai juadah berbuka puasa sepanjang
                        bulan Ramadan.

                        <br><br>

                        Sistem ini disediakan bagi memudahkan
                        peniaga membuat permohonan petak Bazar
                        Ramadan secara dalam talian serta
                        membolehkan status permohonan disemak
                        dengan lebih mudah.

                    </p>

                </div>


                <div class="intro-image"></div>

            </div>


            <div class="cards">

                <div class="card">

                    <div class="card-icon">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>

                    <h3>
                        Lokasi Strategik
                    </h3>

                    <p>
                        Lokasi bazar yang ditetapkan oleh
                        Majlis Perbandaran Muar.
                    </p>

                </div>


                <div class="card">

                    <div class="card-icon">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </div>

                    <h3>
                        Permohonan Dalam Talian
                    </h3>

                    <p>
                        Hantar permohonan tanpa perlu
                        mengisi borang secara manual.
                    </p>

                </div>


                <div class="card">

                    <div class="card-icon">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>

                    <h3>
                        Semakan Status Melalui Email
                    </h3>

                    <p>
                        Terima makluman status permohonan anda
                        melalui email yang didaftarkan.
                    </p>

                </div>

            </div>

        </div>

    </section>



    <!-- =========================
     LOCATION
========================= -->

    <section class="section location-section" id="lokasi">

        <div class="section-container">

            <div class="location-grid">

                <div class="location-image"></div>

                <div>

                    <div class="section-label">
                        Lokasi
                    </div>

                    <h2 class="section-title">
                        Lokasi Bazar Ramadan
                    </h2>

                    <p class="section-text">
                        Antara lokasi Bazar Ramadan yang disediakan oleh
                        Majlis Perbandaran Muar.
                    </p>

                    <div class="location-list">

                        <div class="location-item">

                            <div class="location-icon">
                                <i class="bi bi-geo-alt-fill"></i>
                            </div>

                            <div>
                                <h4>Muar</h4>
                                <p>Lokasi Bazar Ramadan sekitar Muar</p>
                            </div>

                        </div>


                        <div class="location-item">

                            <div class="location-icon">
                                <i class="bi bi-geo-alt-fill"></i>
                            </div>

                            <div>
                                <h4>Pagoh</h4>
                                <p>Lokasi Bazar Ramadan sekitar Pagoh</p>
                            </div>

                        </div>


                        <div class="location-item">

                            <div class="location-icon">
                                <i class="bi bi-geo-alt-fill"></i>
                            </div>

                            <div>
                                <h4>Parit Jawa</h4>
                                <p>Lokasi Bazar Ramadan sekitar Parit Jawa</p>
                            </div>

                        </div>


                        <div class="location-item">

                            <div class="location-icon">
                                <i class="bi bi-geo-alt-fill"></i>
                            </div>

                            <div>
                                <h4>Bukit Pasir</h4>
                                <p>Lokasi Bazar Ramadan sekitar Bukit Pasir</p>
                            </div>

                        </div>

                    </div>


                    <div class="location-button">

                        <a href="lokasi.php" class="btn-location">
                            Lihat Lokasi
                            <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                </div>

            </div>

        </div>

    </section>



    <!-- =========================
     PROCESS
========================= -->

    <section class="section process" id="panduan">

        <div class="section-container">

            <div class="section-label">
                Cara Permohonan
            </div>

            <h2 class="section-title">
                Permohonan lebih mudah
            </h2>

            <p class="section-text">

                Ikuti beberapa langkah mudah untuk
                membuat permohonan Bazar Ramadan.

            </p>


            <div class="steps">

                <div class="step">

                    <div class="step-number">
                        01
                    </div>

                    <h3>
                        Log Masuk
                    </h3>

                    <p>
                        Log masuk menggunakan
                        akaun Google.
                    </p>

                </div>


                <div class="step">

                    <div class="step-number">
                        02
                    </div>

                    <h3>
                        Isi Borang
                    </h3>

                    <p>
                        Lengkapkan maklumat
                        permohonan.
                    </p>

                </div>


                <div class="step">

                    <div class="step-number">
                        03
                    </div>

                    <h3>
                        Muat Naik
                    </h3>

                    <p>
                        Muat naik dokumen
                        yang diperlukan.
                    </p>

                </div>


                <div class="step">

                    <div class="step-number">
                        04
                    </div>

                    <h3>
                        Hantar
                    </h3>

                    <p>
                        Semak maklumat dan
                        hantar permohonan.
                    </p>

                </div>


                <div class="step">

                    <div class="step-number">
                        05
                    </div>

                    <h3>
                        Semak Status
                    </h3>

                    <p>
                        Terima makluman status permohonan anda melalui email yang didaftarkan.
                    </p>

                </div>

            </div>

        </div>

    </section>

    <?php include 'footer.php'; ?>

    <script>
        function updateCountdown() {

            document.querySelectorAll('.announcement-countdown').forEach(function(box) {

                const endDate = box.dataset.end.replace(' ', 'T');
                const target = new Date(endDate).getTime();

                const now = new Date().getTime();

                const distance = target - now;


                if (distance <= 0) {

                    box.querySelector('.countdown-title').textContent =
                        'Permohonan Ditutup';

                    box.querySelector('.countdown-text').textContent =
                        'Tempoh permohonan telah tamat.';

                    box.querySelector('.days').textContent = '00';
                    box.querySelector('.hours').textContent = '00';
                    box.querySelector('.minutes').textContent = '00';
                    box.querySelector('.seconds').textContent = '00';

                    return;
                }


                const days = Math.floor(
                    distance / (1000 * 60 * 60 * 24)
                );

                const hours = Math.floor(
                    (distance % (1000 * 60 * 60 * 24)) /
                    (1000 * 60 * 60)
                );

                const minutes = Math.floor(
                    (distance % (1000 * 60 * 60)) /
                    (1000 * 60)
                );

                const seconds = Math.floor(
                    (distance % (1000 * 60)) /
                    1000
                );


                box.querySelector('.days').textContent =
                    String(days).padStart(2, '0');

                box.querySelector('.hours').textContent =
                    String(hours).padStart(2, '0');

                box.querySelector('.minutes').textContent =
                    String(minutes).padStart(2, '0');

                box.querySelector('.seconds').textContent =
                    String(seconds).padStart(2, '0');

            });

        }


        updateCountdown();

        setInterval(updateCountdown, 1000);
    </script>
</body>

</html>