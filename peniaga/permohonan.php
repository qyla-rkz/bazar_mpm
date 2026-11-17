<?php

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION['google_email']) && !isset($_SESSION['peniaga_id']) && !isset($_SESSION['user_id'])) {
    header('Location: ../login_peniaga.php');
    exit;
}


/* =========================================================
   GOOGLE ACCOUNT / LOGGED IN PENIAGA
========================================================= */

$gmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');
$username = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? '');
$peniagaId = (int)($_SESSION['peniaga_id'] ?? ($_SESSION['user_id'] ?? 0));

// Dapatkan maklumat akaun peniaga untuk auto-isi borang
$peniagaData = null;
if ($peniagaId > 0 || !empty($gmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
    if ($pStmt) {
        $pStmt->bind_param("is", $peniagaId, $gmail);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        if ($pRes && $pRes->num_rows > 0) {
            $peniagaData = $pRes->fetch_assoc();
        }
        $pStmt->close();
    }
}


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

// Semak tetapan tarikh daripada tetapan_permohonan terlebih dahulu
$tetapanQuery = $conn->query("
    SELECT
        tahun,
        tarikh_mula,
        masa_mula,
        tarikh_tutup,
        masa_tutup,
        status
    FROM tetapan_permohonan
    WHERE status = 'Aktif'
    ORDER BY tahun DESC
    LIMIT 1
");

if ($tetapanQuery && $tetapanQuery->num_rows > 0) {
    $tetapanData = $tetapanQuery->fetch_assoc();
    $tarikhMulaPermohonan = $tetapanData['tarikh_mula'];
    $masaMulaPermohonan = $tetapanData['masa_mula'];
    $tarikhTutupPermohonan = $tetapanData['tarikh_tutup'];
    $masaTutupPermohonan = $tetapanData['masa_tutup'];
    $tahunBazar = (int) $tetapanData['tahun'];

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
} else {
    // Fallback ke jadual maklumat sekiranya tiada dalam tetapan_permohonan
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
}

/* =========================================================
   CLOSED APPLICATION MESSAGE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$permohonanDibuka) {
    $errorMessage = 'Permohonan Tutup.';
}
/* =========================================================
   FORM VALUES (AUTO-ISI MAKLUMAT PENIAGA)
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Auto-isi nama, no_kp dan no_telefon daripada profil peniaga
    $nama_penuh = $peniagaData['nama'] ?? ($_SESSION['peniaga_nama'] ?? ($_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? '')));
    $no_kp = $peniagaData['no_kp'] ?? ($_SESSION['peniaga_no_kp'] ?? ($_SESSION['user_no_kp'] ?? ''));
    $no_telefon = $peniagaData['no_tel'] ?? ($_SESSION['peniaga_tel'] ?? '');
    $alamat = '';
    $tarikh_suntikan = '';
    $opt_ssm = '';
    $opt_tifoid = '';
    $opt_makanan = '';
} else {
    $nama_penuh = trim($_POST['nama_penuh'] ?? '');
    $no_kp = trim($_POST['no_kp'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $no_telefon = trim($_POST['no_telefon'] ?? '');
    $tarikh_suntikan = trim($_POST['tarikh_suntikan'] ?? '');
    $opt_ssm = trim($_POST['opt_ssm'] ?? '');
    $opt_tifoid = trim($_POST['opt_tifoid'] ?? '');
    $opt_makanan = trim($_POST['opt_makanan'] ?? '');
}


$lokasi_bazar = '';
$kategori_jualan = '';
$jenis_kategori_jualan = '';

$pengakuan = false;
$lokasi_id = '';
$lokasiList = [];

$tahunBazarVal = !empty($tahunBazar) ? (int)$tahunBazar : (int)date('Y');

$lokasiStmt = $conn->prepare("
    SELECT 
        l.id, 
        l.nama_lokasi, 
        COALESCE(NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0) AS total_petak,
        COALESCE(p.jumlah_diluluskan, 0) AS jumlah_diluluskan
    FROM lokasi_bazar l
    LEFT JOIN petak_tahunan pt 
        ON pt.lokasi_id = l.id 
        AND pt.tahun = ?
    LEFT JOIN (
        SELECT lokasi_id, COUNT(*) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE status = 'Diluluskan' 
          AND tahun_bazar = ?
        GROUP BY lokasi_id
    ) p 
        ON p.lokasi_id = l.id
    WHERE l.aktif = 1
    ORDER BY l.nama_lokasi ASC
");

if ($lokasiStmt) {
    $lokasiStmt->bind_param("ii", $tahunBazarVal, $tahunBazarVal);
    $lokasiStmt->execute();
    $lokasiResult = $lokasiStmt->get_result();
    while ($row = $lokasiResult->fetch_assoc()) {
        $total = (int)$row['total_petak'];
        $diluluskan = (int)$row['jumlah_diluluskan'];
        $row['kekosongan'] = max(0, $total - $diluluskan);
        $row['total_petak'] = $total;
        $row['bil_petak_mpm'] = $total;
        $lokasiList[] = $row;
    }
    $lokasiStmt->close();
}

/* =========================================================
   SUBMIT FORM
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $permohonanDibuka
) {
    $nama_penuh = trim($_POST['nama_penuh'] ?? '');
    $no_kp = trim($_POST['no_kp'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $no_telefon = trim($_POST['no_telefon'] ?? '');
    $tarikh_suntikan = trim($_POST['tarikh_suntikan'] ?? '');

    $opt_ssm = trim($_POST['opt_ssm'] ?? '');
    $opt_tifoid = trim($_POST['opt_tifoid'] ?? '');
    $opt_makanan = trim($_POST['opt_makanan'] ?? '');

    $clean_no_kp = preg_replace('/\D/', '', $no_kp);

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
        $no_kp === '' ||
        $alamat === '' ||
        $no_telefon === '' ||
        $lokasi_id <= 0 ||
        $kategori_jualan === '' ||
        $jenis_kategori_jualan === '' ||
        $opt_ssm === '' ||
        $opt_tifoid === '' ||
        $opt_makanan === ''
    ) {

        $errorMessage =
            'Sila lengkapkan semua maklumat yang diperlukan (termasuk pilihan dokumen sokongan Ya/Tidak).';
    } elseif (strlen($clean_no_kp) !== 12) {

        $errorMessage =
            'No. Kad Pengenalan baharu Malaysia mestilah mengandungi 12 digit nombor tanpa tanda sempang (-) (Contoh format: XXXXXXXXXXXX).';
    } elseif ($opt_tifoid === 'Ya' && $tarikh_suntikan === '') {

        $errorMessage =
            'Sila nyatakan Tarikh Suntikan Tifoid jika anda mempunyai suntikan tifoid.';
    } elseif (!$pengakuan) {

        $errorMessage =
            'Sila tandakan pengakuan sebelum menghantar permohonan.';
    } else {

        /* =================================================
           REQUIRED FILES (DINAMIK MENGIKUT PILIHAN YA/TIDAK)
        ================================================= */

        $requiredFiles = [
            'no_kp_pdf' => 'Salinan MyKad'
        ];

        if ($opt_ssm === 'Ya') {
            $requiredFiles['ssm_pdf'] = 'Salinan SSM Lengkap (Hanya didaftarkan di Muar)';
        }

        if ($opt_tifoid === 'Ya') {
            $requiredFiles['buku_suntikan_tifoid_pdf'] = 'Buku Suntikan Tifoid';
        }

        if ($opt_makanan === 'Ya') {
            $requiredFiles['sijil_pengendali_makanan_pdf'] = 'Sijil Pengendali Makanan';
        }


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

            foreach ($requiredFiles as $field => $label) {

                $file =
                    $_FILES[$field];

                /* FILE SIZE */
                $currentMax = ($field === 'no_kp_pdf') ? (5 * 1024 * 1024) : (10 * 1024 * 1024);
                $limitText = ($field === 'no_kp_pdf') ? '5MB' : '10MB';

                if ($file['size'] > $currentMax) {

                    $errorMessage =
                        $label .
                        ' tidak boleh melebihi ' . $limitText . '.';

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
            no_kp,
            alamat,
            no_telefon,
            tarikh_suntikan,

            tifoid_status,
            sijil_pengendali_makanan_status,
            ssm_muar_status,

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
                        $uploadedFiles['no_kp_pdf'] ?? null;

                    $ssmPdf =
                        $uploadedFiles['ssm_pdf'] ?? null;

                    $tifoidPdf =
                        $uploadedFiles['buku_suntikan_tifoid_pdf'] ?? null;

                    $foodCertificatePdf =
                        $uploadedFiles['sijil_pengendali_makanan_pdf'] ?? null;

                    $ssmMuarStatus = ($opt_ssm === 'Ya') ? 'Ada' : 'Tiada';
                    $tifoidStatus = ($opt_tifoid === 'Ya') ? 'Ada' : 'Tiada';
                    $sijilMakananStatus = ($opt_makanan === 'Ya') ? 'Ada' : 'Tiada';
                    $tarikhSuntikanVal = ($opt_tifoid === 'Ya' && !empty($tarikh_suntikan)) ? $tarikh_suntikan : null;

                    $pengakuanValue = 1;

                    $stmt->bind_param(
                        "sssssssssssssssssiii",

                        $gmail,
                        $username,

                        $noKpPdf,
                        $ssmPdf,
                        $tifoidPdf,
                        $foodCertificatePdf,

                        $nama_penuh,
                        $clean_no_kp,
                        $alamat,
                        $no_telefon,
                        $tarikhSuntikanVal,

                        $tifoidStatus,
                        $sijilMakananStatus,
                        $ssmMuarStatus,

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

                        // Kemaskini rekod peniaga jika no_kp atau no_tel belum disimpan dalam profil
                        if ($peniagaData && !empty($peniagaData['id_peniaga'])) {
                            $upP = $conn->prepare("
                                UPDATE peniaga 
                                SET no_kp = COALESCE(NULLIF(no_kp, ''), ?), 
                                    no_tel = COALESCE(NULLIF(no_tel, ''), ?) 
                                WHERE id_peniaga = ?
                            ");
                            if ($upP) {
                                $upP->bind_param("ssi", $clean_no_kp, $no_telefon, $peniagaData['id_peniaga']);
                                $upP->execute();
                                $upP->close();
                                $_SESSION['peniaga_no_kp'] = $clean_no_kp;
                                $_SESSION['user_no_kp'] = $clean_no_kp;
                            }
                        }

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
                                    No. Kad Pengenalan
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="no_kp"
                                    id="no_kp"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $no_kp
                                            );
                                            ?>"
                                    placeholder="XXXXXXXXXXXX"
                                    maxlength="12"
                                    minlength="12"
                                    pattern="[0-9]{12}"
                                    inputmode="numeric"
                                    title="Sila masukkan 12 digit nombor tanpa tanda sempang (-) (Contoh: XXXXXXXXXXXX)"
                                    required>
                                <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                    Format: 12 digit nombor tanpa tanda sempang (-) (Contoh: XXXXXXXXXXXX)
                                </span>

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
                                    PDF sahaja, maksimum 5MB.
                                </div>

                            </div>

                            <div class="file-group">

                                <label>
                                    Salinan SSM Lengkap (Hanya didaftarkan di Muar)
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Dokumen SSM? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_ssm" value="Ya" <?= $opt_ssm === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('ssm', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_ssm" value="Tidak" <?= $opt_ssm === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('ssm', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_ssm" style="display: <?= $opt_ssm === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="ssm_pdf"
                                        id="ssm_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_ssm === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        Sila muat naik salinan lengkap SSM dalam satu fail PDF, termasuk semua muka surat.
                                        PDF sahaja, maksimum 10MB.
                                    </div>
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Buku Suntikan Tifoid
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Suntikan Tifoid? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_tifoid" value="Ya" <?= $opt_tifoid === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('tifoid', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_tifoid" value="Tidak" <?= $opt_tifoid === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('tifoid', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_tifoid" style="display: <?= $opt_tifoid === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="buku_suntikan_tifoid_pdf"
                                        id="buku_suntikan_tifoid_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_tifoid === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        PDF sahaja, maksimum 10MB.
                                    </div>

                                    <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed #cbd5e1;">
                                        <label for="tarikh_suntikan" style="display: block; font-size: 13px; font-weight: 700; color: #263746; margin-bottom: 6px;">
                                            Tarikh Suntikan Tifoid
                                            <span class="required">*</span>
                                        </label>
                                        <input
                                            type="date"
                                            name="tarikh_suntikan"
                                            id="tarikh_suntikan"
                                            value="<?php echo htmlspecialchars($tarikh_suntikan); ?>"
                                            <?= $opt_tifoid === 'Ya' ? 'required' : '' ?>
                                            style="width: 100%; padding: 8px 12px; border: 1px solid #dce6e4; border-radius: 8px; font-size: 13px; box-sizing: border-box; background: #fff;">
                                        <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                                            Sila nyatakan tarikh suntikan tifoid yang tercatat dalam buku suntikan.
                                        </div>
                                    </div>
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Sijil Pengendali Makanan
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Sijil Pengendali Makanan? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_makanan" value="Ya" <?= $opt_makanan === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('makanan', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_makanan" value="Tidak" <?= $opt_makanan === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('makanan', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_makanan" style="display: <?= $opt_makanan === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="sijil_pengendali_makanan_pdf"
                                        id="sijil_pengendali_makanan_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_makanan === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        PDF sahaja, maksimum 10MB.
                                    </div>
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

                                    <?php foreach ($lokasiList as $lokasi): 
                                        $kekosongan = (int)($lokasi['kekosongan'] ?? $lokasi['bil_petak_mpm']);
                                        $total = (int)($lokasi['total_petak'] ?? $lokasi['bil_petak_mpm']);
                                    ?>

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

                                            - <?php echo $kekosongan . '/' . $total; ?> petak<?php echo ($kekosongan <= 0 && $total > 0) ? ' (Penuh)' : ''; ?>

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


    <script>
    function toggleDocUpload(type, val) {
        const container = document.getElementById('container_' + type);
        if (!container) return;
        if (val === 'Ya') {
            container.style.display = 'block';
            const fileInput = container.querySelector('input[type="file"]');
            if (fileInput) fileInput.required = true;
            if (type === 'tifoid') {
                const dateInput = document.getElementById('tarikh_suntikan');
                if (dateInput) dateInput.required = true;
            }
        } else {
            container.style.display = 'none';
            const fileInput = container.querySelector('input[type="file"]');
            if (fileInput) {
                fileInput.required = false;
                fileInput.value = '';
            }
            if (type === 'tifoid') {
                const dateInput = document.getElementById('tarikh_suntikan');
                if (dateInput) {
                    dateInput.required = false;
                    dateInput.value = '';
                }
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const mykadFileInput = document.querySelector('input[name="no_kp_pdf"]');
        if (mykadFileInput) {
            mykadFileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const max5MB = 5 * 1024 * 1024;
                    if (this.files[0].size > max5MB) {
                        alert('Saiz Salinan MyKad tidak boleh melebihi 5MB.');
                        this.value = '';
                    }
                }
            });
        }

        const icInput = document.getElementById('no_kp');
        if (icInput) {
            // Tapis input hanya digit nombor dan hadkan kepada 12 aksara tanpa dash
            icInput.addEventListener('input', function() {
                this.value = this.value.replace(/\D/g, '').slice(0, 12);
            });

            // Tapis kandungan semasa paste
            icInput.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                this.value = text.replace(/\D/g, '').slice(0, 12);
            });
        }

        // Pengesahan sebelum hantar borang
        const form = document.querySelector('form');
        if (form && icInput) {
            form.addEventListener('submit', function(e) {
                const icVal = icInput.value.replace(/\D/g, '');
                if (icVal.length !== 12) {
                    e.preventDefault();
                    alert('Sila pastikan No. Kad Pengenalan mengandungi tepat 12 digit nombor tanpa tanda sempang (-) (Contoh: XXXXXXXXXXXX).');
                    icInput.focus();
                    return false;
                }
            });
        }
    });
    </script>

    <?php include 'footer.php'; ?>