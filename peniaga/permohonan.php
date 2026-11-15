<?php

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION['google_email'])) {
    header('Location: google_login.php?redirect=permohonan.php');
    exit;
}


/* =========================================================
   GOOGLE ACCOUNT
========================================================= */

$gmail = $_SESSION['google_email'] ?? '';
$username = $_SESSION['google_name'] ?? '';


/* =========================================================
   MESSAGE
========================================================= */

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);

/* =========================================================
   CHECK PERMOHONAN BAZAR STATUS
========================================================= */

date_default_timezone_set('Asia/Kuala_Lumpur');

$permohonanDibuka = false;
$tarikhMulaPermohonan = null;
$masaMulaPermohonan = null;
$tarikhTutupPermohonan = null;
$masaTutupPermohonan = null;

$maklumatQuery = $conn->query("
    SELECT
        tarikh_mula,
        masa_mula,
        tarikh_tutup,
        masa_tutup,
        status
    FROM maklumat
    WHERE status = 'Aktif'
    ORDER BY id DESC
    LIMIT 1
");

if ($maklumatQuery && $maklumatQuery->num_rows > 0) {

    $maklumat = $maklumatQuery->fetch_assoc();

    $tarikhMulaPermohonan = $maklumat['tarikh_mula'];
    $masaMulaPermohonan = $maklumat['masa_mula'];
    $tarikhTutupPermohonan = $maklumat['tarikh_tutup'];
    $masaTutupPermohonan = $maklumat['masa_tutup'];

    /* Tahun Bazar berdasarkan tarikh mula permohonan */
    $tahunBazar = (int) date(
        'Y',
        strtotime($tarikhMulaPermohonan)
    );

    $sekarang = new DateTime();

    $tarikhMula = new DateTime(
        $tarikhMulaPermohonan . ' ' . $masaMulaPermohonan
    );

    $tarikhTutup = new DateTime(
        $tarikhTutupPermohonan . ' ' . $masaTutupPermohonan
    );

    $permohonanDibuka = (
        $sekarang >= $tarikhMula &&
        $sekarang <= $tarikhTutup
    );
}

/* =========================================================
   CLOSED APPLICATION MESSAGE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$permohonanDibuka) {
    $errorMessage = 'Permohonan Tutup.';
}
/* =========================================================
   FORM VALUES
========================================================= */

$nama_penuh = '';
$alamat = '';
$no_telefon = '';


$lokasi_bazar = '';
$kategori_jualan = '';
$jenis_kategori_jualan = '';

$pengakuan = false;
$lokasi_id = '';
$lokasiList = [];

$lokasiQuery = $conn->query("
    SELECT id, nama_lokasi, bil_petak_mpm
    FROM lokasi_bazar
    WHERE aktif = 1
    ORDER BY nama_lokasi ASC
");

if ($lokasiQuery) {
    while ($row = $lokasiQuery->fetch_assoc()) {
        $lokasiList[] = $row;
    }
}

/* =========================================================
   SUBMIT FORM
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $permohonanDibuka
) {
    $nama_penuh = trim($_POST['nama_penuh'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $no_telefon = trim($_POST['no_telefon'] ?? '');

    $lokasi_id =
        (int)($_POST['lokasi_id'] ?? 0);

    $lokasi_bazar = '';

    if ($lokasi_id > 0) {
        $lokasiStmt = $conn->prepare("
        SELECT nama_lokasi
        FROM lokasi_bazar
        WHERE id = ?
          AND aktif = 1
        LIMIT 1
    ");

        $lokasiStmt->bind_param("i", $lokasi_id);
        $lokasiStmt->execute();

        $lokasiResult = $lokasiStmt->get_result();

        if ($lokasiRow = $lokasiResult->fetch_assoc()) {
            $lokasi_bazar = $lokasiRow['nama_lokasi'];
        }

        $lokasiStmt->close();
    }

    $kategori_jualan =
        trim($_POST['kategori_jualan'] ?? '');

    $jenis_kategori_jualan =
        trim($_POST['jenis_kategori_jualan'] ?? '');

    $pengakuan =
        isset($_POST['pengakuan']);


    /* =====================================================
       REQUIRED FIELD
    ===================================================== */

    if (
        $nama_penuh === '' ||
        $alamat === '' ||
        $no_telefon === '' ||
        $lokasi_id <= 0 ||
        $kategori_jualan === '' ||
        $jenis_kategori_jualan === ''
    ) {

        $errorMessage =
            'Sila lengkapkan semua maklumat yang diperlukan.';
    } elseif (!$pengakuan) {

        $errorMessage =
            'Sila tandakan pengakuan sebelum menghantar permohonan.';
    } else {

        /* =================================================
           REQUIRED FILES
        ================================================= */

        $requiredFiles = [

            'no_kp_pdf' =>
            'Salinan MyKad',

            'ssm_pdf' =>
            'Salinan SSM Lengkap',

            'buku_suntikan_tifoid_pdf' =>
            'Buku Suntikan Tifoid',

            'sijil_pengendali_makanan_pdf' =>
            'Sijil Pengendali Makanan'
        ];


        $fileError = '';


        /* =================================================
           CHECK REQUIRED FILES
        ================================================= */

        foreach ($requiredFiles as $field => $label) {

            if (
                !isset($_FILES[$field]) ||
                $_FILES[$field]['error'] !== UPLOAD_ERR_OK
            ) {

                $fileError =
                    'Sila muat naik: ' . $label . '.';

                break;
            }
        }


        if ($fileError !== '') {

            $errorMessage = $fileError;
        } else {

            /* =================================================
               UPLOAD DIRECTORY
            ================================================= */

            $safeUsername = preg_replace(
                '/[^A-Za-z0-9_\-]/',
                '_',
                $username
            );

            $uploadDir =
                __DIR__ . '/../uploads/permohonan/' .
                $safeUsername . '/';

            if (!is_dir($uploadDir)) {

                mkdir(
                    $uploadDir,
                    0777,
                    true
                );
            }

            /* =================================================
               FILE VALIDATION
            ================================================= */

            $uploadedFiles = [];

            $maxFileSize =
                10 * 1024 * 1024;


            foreach ($requiredFiles as $field => $label) {

                $file =
                    $_FILES[$field];


                /* FILE SIZE */

                if ($file['size'] > $maxFileSize) {

                    $errorMessage =
                        $label .
                        ' tidak boleh melebihi 10MB.';

                    break;
                }


                /* FILE EXTENSION */

                $extension =
                    strtolower(
                        pathinfo(
                            $file['name'],
                            PATHINFO_EXTENSION
                        )
                    );


                if ($extension !== 'pdf') {

                    $errorMessage =
                        $label .
                        ' mestilah dalam format PDF.';

                    break;
                }


                /* MIME TYPE */

                $finfo =
                    finfo_open(
                        FILEINFO_MIME_TYPE
                    );

                $mime =
                    finfo_file(
                        $finfo,
                        $file['tmp_name']
                    );

                finfo_close($finfo);


                if ($mime !== 'application/pdf') {

                    $errorMessage =
                        $label .
                        ' mestilah fail PDF yang sah.';

                    break;
                }
            }


            /* =================================================
               MOVE FILES
            ================================================= */

            if ($errorMessage === '') {

                foreach ($requiredFiles as $field => $label) {

                    $file =
                        $_FILES[$field];


                    $safeFileName =
                        preg_replace(
                            '/[^A-Za-z0-9_\-]/',
                            '_',
                            pathinfo(
                                $file['name'],
                                PATHINFO_FILENAME
                            )
                        );


                    $newFileName =
                        date('Ymd_His') .
                        '_' .
                        uniqid() .
                        '_' .
                        $safeFileName .
                        '.pdf';


                    $targetPath =
                        $uploadDir .
                        $newFileName;


                    if (
                        !move_uploaded_file(
                            $file['tmp_name'],
                            $targetPath
                        )
                    ) {

                        $errorMessage =
                            $label .
                            ' gagal dimuat naik.';

                        break;
                    }


                    $uploadedFiles[$field] =
                        '../uploads/permohonan/' .
                        $newFileName;
                }
            }


            /* =================================================
   INSERT DATABASE
================================================= */

            if ($errorMessage === '') {

                $sql = "

        INSERT INTO permohonan_bazar (

            gmail,
            username,

            no_kp_pdf,
            ssm_pdf,

            buku_suntikan_tifoid_pdf,
            sijil_pengendali_makanan_pdf,

            nama_penuh,
            alamat,
            no_telefon,

            lokasi_bazar,
            kategori_jualan,
            jenis_kategori_jualan,

            pengakuan,
            created_at,
            lokasi_id,
            tahun_bazar

        )

        VALUES (

            ?,
            ?,

            ?,
            ?,

            ?,
            ?,

            ?,
            ?,
            ?,

            ?,
            ?,
            ?,

            ?,
            NOW(),
            ?,
            ?

        )
    ";

                $stmt = $conn->prepare($sql);

                if (!$stmt) {

                    $errorMessage =
                        'Database error: ' .
                        $conn->error;
                } else {

                    $noKpPdf =
                        $uploadedFiles['no_kp_pdf'];

                    $ssmPdf =
                        $uploadedFiles['ssm_pdf'];

                    $tifoidPdf =
                        $uploadedFiles['buku_suntikan_tifoid_pdf'];

                    $foodCertificatePdf =
                        $uploadedFiles['sijil_pengendali_makanan_pdf'];

                    $pengakuanValue = 1;

                    $stmt->bind_param(
                        "ssssssssssssiii",

                        $gmail,
                        $username,

                        $noKpPdf,
                        $ssmPdf,

                        $tifoidPdf,
                        $foodCertificatePdf,

                        $nama_penuh,
                        $alamat,
                        $no_telefon,

                        $lokasi_bazar,
                        $kategori_jualan,
                        $jenis_kategori_jualan,

                        $pengakuanValue,
                        $lokasi_id,
                        $tahunBazar
                    );

                    if ($stmt->execute()) {

                        require_once __DIR__ . '/../api/email_function.php';

                        sendPermohonanEmail(
                            $gmail,
                            $nama_penuh,
                            'Dihantar'
                        );

                        $stmt->close();

                        $_SESSION['success'] =
                            'Permohonan anda telah berjaya dihantar. Sebarang makluman lanjut mengenai permohonan akan dimaklumkan melalui e-mel. Sila pastikan alamat e-mel anda sentiasa aktif dan semak peti masuk serta folder spam/junk.';

                        header(
                            'Location: permohonan.php'
                        );

                        exit;
                    } else {

                        $errorMessage =
                            'Permohonan gagal dihantar: ' .
                            $stmt->error;

                        $stmt->close();
                    }
                }
            }
        }
    }
}

/* =========================================================
   HEADER
========================================================= */

include 'header.php';

?>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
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



        .permohonan-page {

            padding: 140px 6% 80px;

            background: #f1f5f4;

            min-height: 100vh;
        }


        .permohonan-container {

            max-width: 1100px;

            margin: auto;
        }



        .permohonan-header {

            text-align: center;

            margin-bottom: 45px;
        }


        .permohonan-header h1 {

            margin: 0 0 12px;

            color: #263746;

            font-size: 40px;

            line-height: 1.2;
        }


        .permohonan-header p {

            margin: 0;

            color: #687477;

            font-size: 15px;

            line-height: 1.7;
        }




        .form-alert {

            max-width: 900px;

            margin: 0 auto 25px;

            padding: 14px 18px;

            border-radius: 10px;

            font-size: 14px;
        }

        .form-alert.success {
            background: #eaf7f2;
            color: #167a68;
            border: 1px solid #cce9df;
            padding: 18px 20px;
            border-radius: 12px;
            line-height: 1.7;
        }


        .form-alert.error {

            background: #fff1f1;

            color: #b42318;

            border: 1px solid #f0c7c7;
        }




        .form-card {

            background: #ffffff;

            border: 1px solid #e3ebe9;

            border-radius: 18px;

            padding: 35px;

            margin-bottom: 25px;

            box-shadow:
                0 5px 20px rgba(0, 0, 0, 0.03);
        }



        .form-section-title {

            display: flex;

            align-items: center;

            gap: 10px;

            margin-bottom: 25px;

            padding-bottom: 14px;

            border-bottom: 1px solid #edf1f0;
        }


        .form-section-title span {

            display: flex;

            align-items: center;

            justify-content: center;

            width: 34px;

            height: 34px;

            border-radius: 50%;

            background: #eaf7f2;

            color: #168c83;

            font-size: 14px;

            font-weight: 700;
        }


        .form-section-title h2 {

            margin: 0;

            color: #263746;

            font-size: 20px;
        }



        .google-account {

            display: flex;

            align-items: center;

            gap: 12px;

            padding: 14px 16px;

            margin-bottom: 25px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 10px;
        }


        .google-account i {

            font-size: 20px;

            color: #168c83;
        }


        .google-account-text strong {

            display: block;

            color: #263746;

            font-size: 14px;
        }


        .google-account-text span {

            display: block;

            color: #687477;

            font-size: 13px;

            margin-top: 3px;
        }

        .form-grid {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 20px;
        }


        .form-group {

            display: flex;

            flex-direction: column;
        }


        .form-group.full {

            grid-column: 1 / -1;
        }


        .form-group label {

            margin-bottom: 7px;

            color: #263746;

            font-size: 14px;

            font-weight: 600;
        }


        .required {

            color: #d9534f;
        }


        .form-group input,
        .form-group textarea,
        .form-group select {

            width: 100%;

            box-sizing: border-box;

            padding: 12px 13px;

            border: 1px solid #d8e2df;

            border-radius: 8px;

            background: #ffffff;

            color: #263746;

            font-family: inherit;

            font-size: 14px;

            outline: none;

            transition: 0.2s ease;
        }


        .form-group textarea {

            min-height: 110px;

            resize: vertical;
        }


        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {

            border-color: #168c83;

            box-shadow:
                0 0 0 3px rgba(22, 140, 131, 0.08);
        }


        .form-help {

            margin-top: 6px;

            color: #8a9597;

            font-size: 12px;

            line-height: 1.5;
        }



        .file-list {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 18px;
        }


        .file-group {

            padding: 18px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 10px;
        }


        .file-group label {

            display: block;

            margin-bottom: 9px;

            color: #263746;

            font-size: 14px;

            font-weight: 600;
        }


        .file-group input[type="file"] {

            width: 100%;

            box-sizing: border-box;

            padding: 9px;

            background: #ffffff;

            border: 1px solid #d8e2df;

            border-radius: 7px;

            font-size: 12px;
        }


        .file-note {

            margin-top: 7px;

            color: #7b8789;

            font-size: 11px;
        }



        .declaration {

            padding: 18px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 10px;
        }


        .declaration label {

            display: flex;

            align-items: flex-start;

            gap: 10px;

            cursor: pointer;

            color: #4f5d60;

            font-size: 14px;

            line-height: 1.7;
        }


        .declaration input {

            width: 18px;

            height: 18px;

            margin-top: 3px;

            accent-color: #168c83;
        }


        .submit-area {

            text-align: center;

            margin-top: 30px;
        }


        .submit-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 9px;

            padding: 13px 28px;

            border: none;

            border-radius: 8px;

            background: #168c83;

            color: #ffffff;

            font-family: inherit;

            font-size: 14px;

            font-weight: 600;

            cursor: pointer;

            transition: 0.25s ease;
        }


        .submit-button:hover {

            background: #11756d;

            transform: translateY(-2px);
        }


        .submit-note {

            margin-top: 12px;

            color: #8a9597;

            font-size: 12px;
        }


        @media (max-width: 768px) {

            .permohonan-page {

                padding: 120px 5% 60px;
            }


            .permohonan-header h1 {

                font-size: 30px;
            }


            .form-card {

                padding: 22px;
            }


            .form-grid,
            .file-list {

                grid-template-columns: 1fr;
            }


            .form-group.full {

                grid-column: auto;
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


    <main class="permohonan-page">

        <div class="breadcrumb-container">
            <div class="breadcrumb">
                <span class="breadcrumb-title">Anda berada di sini:</span>

                <a href="index.php">Utama</a>
                <span>/</span>


                <span class="current">Permohonan</span>
            </div>
        </div>

        <div class="permohonan-container">


            <!-- =================================================
             PAGE HEADER
        ================================================== -->

            <div class="permohonan-header">

                <h1>
                    Permohonan Bazar Ramadan
                </h1>

                <p>
                    Sila lengkapkan maklumat dan muat naik dokumen
                    yang diperlukan untuk membuat permohonan petak
                    Bazar Ramadan.
                </p>

            </div>


            <!-- =================================================
             SUCCESS MESSAGE
        ================================================== -->

            <?php if ($successMessage): ?>

                <div class="form-alert success">

                    <i class="bi bi-check-circle-fill"></i>

                    <?php
                    echo htmlspecialchars(
                        $successMessage
                    );
                    ?>

                </div>

            <?php endif; ?>


            <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

            <?php if ($errorMessage): ?>

                <div class="form-alert error">

                    <i class="bi bi-exclamation-circle-fill"></i>

                    <?php
                    echo htmlspecialchars(
                        $errorMessage
                    );
                    ?>

                </div>

            <?php endif; ?>

            <?php if (!$permohonanDibuka): ?>

                <div class="form-card" style="
        text-align: center;
        padding: 50px 25px;
    ">

                    <i class="bi bi-calendar-x" style="
            font-size: 48px;
            color: #dc3545;
            display: block;
            margin-bottom: 15px;
        "></i>

                    <h2 style="
            color: #263746;
            margin-bottom: 12px;
        ">
                        Permohonan Tutup
                    </h2>

                    <p style="
            color: #687477;
            margin-bottom: 10px;
        ">
                        Maaf, permohonan Bazar Ramadan tidak dibuka
                        buat masa ini.
                    </p>

                    <?php if ($tarikhTutupPermohonan && $masaTutupPermohonan): ?>

                        <p style="color: #687477; font-size: 14px;">
                            Tarikh Tutup:
                            <strong>
                                <?php
                                echo date(
                                    'd/m/Y',
                                    strtotime($tarikhTutupPermohonan)
                                );
                                ?>
                            </strong>
                            pada
                            <strong>
                                <?php
                                echo date(
                                    'h:i A',
                                    strtotime($masaTutupPermohonan)
                                );
                                ?>
                            </strong>
                        </p>

                    <?php endif; ?>

                    <a href="index.php" class="submit-button"
                        style="margin-top: 20px; text-decoration: none;">
                        <i class="bi bi-house"></i>
                        Kembali ke Utama
                    </a>

                </div>

            <?php else: ?>

                <form
                    method="POST"
                    enctype="multipart/form-data"
                    autocomplete="off">



                    <!-- =================================================
                 02 PERSONAL INFORMATION
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>01</span>

                            <h2>
                                Maklumat Pemohon
                            </h2>

                        </div>


                        <div class="form-grid">


                            <div class="form-group">

                                <label>
                                    Nama Penuh
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="nama_penuh"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $nama_penuh
                                            );
                                            ?>"
                                    required>

                            </div>


                            <div class="form-group">

                                <label>
                                    No. Telefon
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="tel"
                                    name="no_telefon"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $no_telefon
                                            );
                                            ?>"
                                    placeholder="Contoh: 0123456789"
                                    required>

                            </div>


                            <div class="form-group full">

                                <label>
                                    Alamat
                                    <span class="required">*</span>
                                </label>

                                <textarea
                                    name="alamat"
                                    required><?php
                                                echo htmlspecialchars(
                                                    $alamat
                                                );
                                                ?></textarea>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                 03 DOCUMENTS
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>02</span>

                            <h2>
                                Dokumen Sokongan
                            </h2>

                        </div>


                        <div class="file-list">
                            <div class="file-group">

                                <label>
                                    Salinan MyKad
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="file"
                                    name="no_kp_pdf"
                                    accept=".pdf,application/pdf"
                                    required>

                                <div class="file-note">
                                    PDF sahaja, maksimum 10MB.
                                </div>

                            </div>

                            <div class="file-group">

                                <label>
                                    Salinan SSM Lengkap
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="file"
                                    name="ssm_pdf"
                                    accept=".pdf,application/pdf"
                                    required>

                                <div class="file-note">
                                    Sila muat naik salinan lengkap SSM dalam satu fail PDF, termasuk semua muka surat.
                                    PDF sahaja, maksimum 10MB.
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Buku Suntikan Tifoid
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="file"
                                    name="buku_suntikan_tifoid_pdf"
                                    accept=".pdf,application/pdf"
                                    required>

                                <div class="file-note">
                                    PDF sahaja, maksimum 10MB.
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Sijil Pengendali Makanan
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="file"
                                    name="sijil_pengendali_makanan_pdf"
                                    accept=".pdf,application/pdf"
                                    required>

                                <div class="file-note">
                                    PDF sahaja, maksimum 10MB.
                                </div>

                            </div>

                        </div>

                    </div>
                    <!-- =================================================
                 05 BAZAR INFORMATION
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>03</span>

                            <h2>
                                Maklumat Bazar
                            </h2>

                        </div>


                        <div class="form-grid">


                            <div class="form-group full">

                                <label>
                                    Lokasi Bazar
                                    <span class="required">*</span>
                                </label>

                                <select name="lokasi_id" required>

                                    <option value="">
                                        -- Sila Pilih Lokasi Bazar --
                                    </option>

                                    <?php foreach ($lokasiList as $lokasi): ?>

                                        <option
                                            value="<?php echo (int)$lokasi['id']; ?>"
                                            <?php
                                            echo ((int)$lokasi_id === (int)$lokasi['id'])
                                                ? 'selected'
                                                : '';
                                            ?>>

                                            <?php
                                            echo htmlspecialchars(
                                                $lokasi['nama_lokasi']
                                            );
                                            ?>

                                            - <?php echo (int)$lokasi['bil_petak_mpm']; ?> petak

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <div class="form-help">
                                    Pilih lokasi bazar yang ingin dipohon.
                                </div>

                            </div>


                            <div class="form-group">

                                <label>
                                    Kategori Jualan
                                    <span class="required">*</span>
                                </label>

                                <select
                                    name="kategori_jualan"
                                    required>

                                    <option value="">
                                        -- Sila Pilih --
                                    </option>

                                    <option
                                        value="Makanan Berbakar"
                                        <?php
                                        echo $kategori_jualan === 'Makanan Berbakar'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Makanan Berbakar
                                    </option>

                                    <option
                                        value="Makanan Tidak Berbakar"
                                        <?php
                                        echo $kategori_jualan === 'Makanan Tidak Berbakar'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Makanan Tidak Berbakar
                                    </option>

                                    <option
                                        value="Minuman"
                                        <?php
                                        echo $kategori_jualan === 'Minuman'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Minuman
                                    </option>
                                </select>

                            </div>


                            <div class="form-group">

                                <label>
                                    Jenis Kategori Jualan
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="jenis_kategori_jualan"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $jenis_kategori_jualan
                                            );
                                            ?>"
                                    placeholder="Contoh: AYAM GUNTING,KEROPOK LEKOR & SOSEJ THAI KUKUS"
                                    required>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                 06 DECLARATION
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>04</span>

                            <h2>
                                Pengakuan
                            </h2>

                        </div>


                        <div class="declaration">

                            <label>

                                <input
                                    type="checkbox"
                                    name="pengakuan"
                                    value="1"
                                    <?php
                                    echo $pengakuan
                                        ? 'checked'
                                        : '';
                                    ?>
                                    required>

                                <span>
                                    Saya mengaku bahawa semua maklumat yang
                                    diberikan adalah benar dan dokumen yang
                                    dimuat naik adalah sah. Saya bersetuju
                                    dengan syarat-syarat permohonan Bazar
                                    Ramadan yang telah ditetapkan oleh
                                    Majlis Perbandaran Muar.
                                </span>

                            </label>

                        </div>


                        <div class="submit-area">

                            <button
                                type="submit"
                                class="submit-button">

                                <i class="bi bi-send"></i>

                                Hantar Permohonan

                            </button>


                            <div class="submit-note">

                                Sila semak semua maklumat sebelum menghantar
                                permohonan.

                            </div>

                        </div>

                    </div>


                </form>
            <?php endif; ?>
        </div>

    </main>


    <?php include 'footer.php'; ?>