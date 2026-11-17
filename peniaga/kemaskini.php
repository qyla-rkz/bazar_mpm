<?php
/**
 * MODUL KEMASKINI PENIAGA (Senarai & Borang Pembetulan Dokumen)
 * Sistem Bazar Ramadan MPM
 */

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['google_email']) && !isset($_SESSION['peniaga_id']) && !isset($_SESSION['user_id'])) {
    header('Location: ../login_peniaga.php');
    exit;
}

$edit_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $edit_id = (int)$_POST['id'];
}

// Jika ada parameter ID atau permintaan POST kemaskini, paparkan borang kemaskini
if ($edit_id > 0 || $_SERVER['REQUEST_METHOD'] === 'POST') {
?>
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
   GOOGLE ACCOUNT
========================================================= */

$gmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');
$username = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? '');


/* =========================================================
   MESSAGE
========================================================= */

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);


/* =========================================================
   GET APPLICATION
========================================================= */

$application = null;

$stmt = $conn->prepare("
    SELECT *
    FROM permohonan_bazar
    WHERE gmail = ?
      AND status = 'Perlu Kemaskini'
    ORDER BY id DESC
    LIMIT 1
");

if (!$stmt) {
    die('Database error: ' . $conn->error);
}

$stmt->bind_param("s", $gmail);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $application = $result->fetch_assoc();
}

$stmt->close();


/* =========================================================
   CHECK APPLICATION
========================================================= */

if (!$application) {
    $noApplication = true;
}


/* =========================================================
   APPLICATION ID & PENIAGA DATA
========================================================= */

$applicationId =
    (int)$application['id'];

$peniagaId = (int)($_SESSION['peniaga_id'] ?? ($_SESSION['user_id'] ?? 0));
$peniagaData = null;
if ($peniagaId > 0 || !empty($gmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR (email = ? AND email != '') LIMIT 1");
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

$profileNama = trim($peniagaData['nama'] ?? ($application['nama_penuh'] ?? ($_SESSION['peniaga_nama'] ?? ($_SESSION['google_name'] ?? ''))));
$profileNoKp = trim($peniagaData['no_kp'] ?? ($application['no_kp'] ?? ($_SESSION['peniaga_no_kp'] ?? '')));
$profileNoTel = trim($peniagaData['no_tel'] ?? ($application['no_telefon'] ?? ($_SESSION['peniaga_tel'] ?? '')));


/* =========================================================
   FORM VALUES (DIKUNCI DARI PROFIL)
========================================================= */

$nama_penuh = $profileNama;
$no_kp = $profileNoKp;
$no_telefon = $profileNoTel;

$alamat =
    $application['alamat'] ?? '';

$lokasi_bazar =
    $application['lokasi_bazar'] ?? '';

$kategori_jualan =
    $application['kategori_jualan'] ?? '';

$jenis_kategori_jualan =
    $application['jenis_kategori_jualan'] ?? '';

$lokasi_id =
    (int)($application['lokasi_id'] ?? 0);

$pengakuan = false;

/* =========================================================
   CURRENT FILES
========================================================= */

$noKpPdf =
    $application['no_kp_pdf'] ?? '';

$ssmPdf =
    $application['ssm_pdf'] ?? '';

$tifoidPdf =
    $application['buku_suntikan_tifoid_pdf'] ?? '';

$foodCertificatePdf =
    $application['sijil_pengendali_makanan_pdf'] ?? '';


/* =========================================================
   RESOLVE EXISTING PDF URL
========================================================= */

$safeUsername = preg_replace(
    '/[^A-Za-z0-9_-]/',
    '_',
    trim($username)
);

$getPdfUrl = function ($filePath) use ($safeUsername) {

    if (empty($filePath)) {
        return '';
    }

    $filePath = str_replace('\\', '/', trim($filePath));
    $fileName = basename($filePath);

    // 防止不安全的文件路径
    if (
        $fileName === '' ||
        $fileName === '.' ||
        $fileName === '..'
    ) {
        return '';
    }

    // 检查数据库原本保存的路径
    $candidates = [];

    if (
        strpos($filePath, '../uploads/permohonan/') === 0 &&
        strpos($filePath, '..') === false
    ) {
        $candidates[] = $filePath;
    }

    // 同时检查 username 文件夹
    $candidates[] =
        '../uploads/permohonan/' .
        $safeUsername . '/' .
        $fileName;

    foreach (array_unique($candidates) as $candidate) {

        $fullPath = __DIR__ . '/' . $candidate;

        if (is_file($fullPath)) {

            return '/bazar/' .
                implode(
                    '/',
                    array_map(
                        'rawurlencode',
                        explode('/', $candidate)
                    )
                );
        }
    }

    return '';
};

$noKpPdfUrl = $getPdfUrl($noKpPdf);
$ssmPdfUrl = $getPdfUrl($ssmPdf);
$tifoidPdfUrl = $getPdfUrl($tifoidPdf);
$foodCertificatePdfUrl = $getPdfUrl($foodCertificatePdf);

/* =========================================================
   LOKASI LIST
========================================================= */

$lokasiList = [];

$tahunBazarVal = !empty($application['tahun_bazar']) ? (int)$application['tahun_bazar'] : (int)date('Y');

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
   SUBMIT KEMASKINI
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kunci nilai nama dan no_telefon daripada profil peniaga
    $nama_penuh = $profileNama;
    $no_telefon = $profileNoTel;

    $alamat =
        trim($_POST['alamat'] ?? '');

    $lokasi_id =
        (int)($_POST['lokasi_id'] ?? 0);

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
            'Sila tandakan pengakuan sebelum menghantar kemaskini.';
    } else {


        /* =================================================
           GET LOCATION NAME
        ================================================= */

        $lokasi_bazar = '';

        $lokasiStmt = $conn->prepare("
            SELECT nama_lokasi
            FROM lokasi_bazar
            WHERE id = ?
              AND aktif = 1
            LIMIT 1
        ");

        if ($lokasiStmt) {

            $lokasiStmt->bind_param(
                "i",
                $lokasi_id
            );

            $lokasiStmt->execute();

            $lokasiResult =
                $lokasiStmt->get_result();

            if ($lokasiRow =
                $lokasiResult->fetch_assoc()
            ) {

                $lokasi_bazar =
                    $lokasiRow['nama_lokasi'];
            }

            $lokasiStmt->close();
        }


        /* =================================================
           VALIDATE LOCATION
        ================================================= */

        if ($lokasi_bazar === '') {

            $errorMessage =
                'Lokasi bazar yang dipilih tidak sah.';
        }




        $fileFields = [

            'no_kp_pdf' => [
                'label' => 'Salinan MyKad',
                'current' => $noKpPdf
            ],

            'ssm_pdf' => [
                'label' => 'Salinan SSM Lengkap (Hanya didaftarkan di Muar)',
                'current' => $ssmPdf
            ],

            'buku_suntikan_tifoid_pdf' => [
                'label' => 'Buku Suntikan Tifoid',
                'current' => $tifoidPdf
            ],

            'sijil_pengendali_makanan_pdf' => [
                'label' => 'Sijil Pengendali Makanan',
                'current' => $foodCertificatePdf
            ]
        ];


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
            mkdir($uploadDir, 0777, true);
        }
        /* =================================================
           FILE VALIDATION
        ================================================= */

        if ($errorMessage === '') {

            foreach ($fileFields as $field => $fileInfo) {

                /*
                 * Jika user tidak upload file baru,
                 * terus guna file lama.
                 */

                if (
                    !isset($_FILES[$field]) ||
                    $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
                ) {

                    continue;
                }


                /*
                 * Upload error
                 */

                if (
                    $_FILES[$field]['error']
                    !== UPLOAD_ERR_OK
                ) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' gagal dimuat naik.';

                    break;
                }


                $file =
                    $_FILES[$field];


                /*
                 * File size
                 */
                $currentMax = ($field === 'no_kp_pdf') ? (5 * 1024 * 1024) : (10 * 1024 * 1024);
                $limitText = ($field === 'no_kp_pdf') ? '5MB' : '10MB';

                if ($file['size'] > $currentMax) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' tidak boleh melebihi ' . $limitText . '.';

                    break;
                }


                /*
                 * Extension
                 */

                $extension =
                    strtolower(
                        pathinfo(
                            $file['name'],
                            PATHINFO_EXTENSION
                        )
                    );


                if ($extension !== 'pdf') {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' mestilah dalam format PDF.';

                    break;
                }


                /*
                 * MIME TYPE
                 */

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


                if (
                    $mime !== 'application/pdf'
                ) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' mestilah fail PDF yang sah.';

                    break;
                }
            }
        }


        /* =================================================
           MOVE NEW FILES
        ================================================= */

        if ($errorMessage === '') {

            foreach ($fileFields as $field => $fileInfo) {

                /*
                 * Tiada file baru.
                 * Kekalkan file lama.
                 */

                if (
                    !isset($_FILES[$field]) ||
                    $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
                ) {

                    continue;
                }


                $file =
                    $_FILES[$field];


                /*
                 * Safe original filename
                 */

                $safeFileName =
                    preg_replace(
                        '/[^A-Za-z0-9_\-]/',
                        '_',
                        pathinfo(
                            $file['name'],
                            PATHINFO_FILENAME
                        )
                    );


                /*
                 * Generate unique filename
                 */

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


                /*
                 * Move file
                 */

                if (
                    !move_uploaded_file(
                        $file['tmp_name'],
                        $targetPath
                    )
                ) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' gagal dimuat naik.';

                    break;
                }


                /*
                 * Database path
                 */

                $relativePath =
                    '../uploads/permohonan/' .
                    $safeUsername .
                    '/' .
                    $newFileName;


                /*
                 * Replace only uploaded file
                 */

                switch ($field) {

                    case 'no_kp_pdf':
                        $noKpPdf = $relativePath;
                        break;

                    case 'ssm_pdf':
                        $ssmPdf = $relativePath;
                        break;

                    case 'buku_suntikan_tifoid_pdf':
                        $tifoidPdf = $relativePath;
                        break;

                    case 'sijil_pengendali_makanan_pdf':
                        $foodCertificatePdf = $relativePath;
                        break;
                }
            }
        }


        /* =================================================
           UPDATE DATABASE
        ================================================= */

        if ($errorMessage === '') {

            $sql = "

                UPDATE permohonan_bazar

                SET

                    no_kp_pdf = ?,
                    ssm_pdf = ?,

                    buku_suntikan_tifoid_pdf = ?,
                    sijil_pengendali_makanan_pdf = ?,

                    nama_penuh = ?,
                    alamat = ?,
                    no_telefon = ?,

                    lokasi_bazar = ?,
                    kategori_jualan = ?,
                    jenis_kategori_jualan = ?,

                    pengakuan = ?,
        tarikh_kemaskini = NOW(),

                   status = 'Kemaskini'

                WHERE id = ?
                  AND gmail = ?
                  AND status = 'Perlu Kemaskini'

                LIMIT 1
            ";


            $stmt =
                $conn->prepare($sql);


            if (!$stmt) {

                $errorMessage =
                    'Database error: ' .
                    $conn->error;
            } else {

                $pengakuanValue = 1;


                $stmt->bind_param(

                    "ssssssssssiss",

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

                    $applicationId,
                    $gmail
                );


                if ($stmt->execute()) {

                    if ($stmt->affected_rows >= 0) {

                        /*
                         * Email selepas berjaya kemaskini
                         */

                        require_once __DIR__ . '/../api/email_function.php';


                        if (function_exists(
                            'sendKemaskiniEmail'
                        )) {

                            sendKemaskiniEmail(
                                $gmail,
                                $nama_penuh
                            );
                        }


                        $stmt->close();


                        $_SESSION['success'] =

                            'Kemaskini permohonan anda telah berjaya dihantar. Sebarang makluman lanjut mengenai permohonan akan dimaklumkan melalui e-mel. Sila pastikan alamat e-mel anda sentiasa aktif dan semak peti masuk serta folder spam/junk.';


                        header(
                            'Location: kemaskini.php'
                        );

                        exit;
                    } else {

                        $errorMessage =
                            'Kemaskini permohonan gagal dihantar.';
                    }
                } else {

                    $errorMessage =
                        'Kemaskini permohonan gagal dihantar: ' .
                        $stmt->error;
                }


                $stmt->close();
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


    <meta
        name="description"
        content="Kemaskini Permohonan Bazar Ramadan Majlis Perbandaran Muar.">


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
                0 0 0 3px rgba(22,
                    140,
                    131,
                    0.08);
        }


        .form-help {

            margin-top: 6px;

            color: #8a9597;

            font-size: 12px;

            line-height: 1.5;
        }



        .file-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            width: 100%;
            min-width: 0;
        }

        .file-list>.form-group {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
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

            line-height: 1.5;
        }


        .current-file {

            display: flex;

            align-items: center;

            gap: 7px;

            margin-bottom: 10px;

            padding: 8px 10px;

            background: #eaf7f2;

            border: 1px solid #cce9df;

            border-radius: 7px;

            color: #167a68;

            font-size: 12px;
        }


        .current-file i {

            font-size: 14px;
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




        .uploaded-pdf-link {
            display: flex;
            align-items: center;
            gap: 10px;

            width: 100%;
            max-width: 100%;
            min-width: 0;
            height: 65px;
            padding: 10px 12px;
            margin-bottom: 10px;

            box-sizing: border-box;
            overflow: hidden;

            background: #eaf7f2;
            border: 1px solid #cce9df;
            border-radius: 8px;

            color: #167a68;
            text-decoration: none;
            transition: background 0.2s ease;
        }

        .uploaded-pdf-link:hover {
            background: #ddf1e9;
            color: #11756d;
        }

        .uploaded-pdf-link>i:first-child {
            flex: 0 0 24px;
            font-size: 24px;
        }

        .uploaded-pdf-info {
            display: flex;
            flex-direction: column;

            flex: 1 1 0;
            width: 0;
            min-width: 0;
            overflow: hidden;
        }

        .uploaded-pdf-info strong {
            display: block;
            max-width: 100%;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;

            font-size: 12px;
            font-weight: 600;
            line-height: 1.5;
        }

        .uploaded-pdf-name {
            display: block;
            width: 100%;
            max-width: 100%;
            min-width: 0;

            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;

            font-size: 12px;
            line-height: 1.5;
        }

        .uploaded-pdf-open {
            flex: 0 0 15px;
            font-size: 15px;
            text-align: right;
        }


        /* =========================================================
   NOTIS KEMAS KINI DOKUMEN
========================================================= */

        .document-notice {
            display: flex;
            align-items: flex-start;
            gap: 12px;

            padding: 15px 18px;
            margin-bottom: 22px;

            background: #f0f9f7;
            border: 1px solid #cce9e1;
            border-left: 4px solid #299b80;
            border-radius: 10px;

            color: #355f55;
            font-size: 14px;
            line-height: 1.7;
        }

        .document-notice i {
            color: #299b80;
            font-size: 18px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .document-notice strong {
            display: block;
            margin-bottom: 3px;
            color: #236b59;
            font-size: 14px;
        }

        .document-notice p {
            margin: 0;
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


            <a href="kemaskini.php">
                Kemaskini Permohonan
            </a>


            <span>/</span>


            <span class="current">
                Ubah Maklumat
            </span>

        </div>

    </div>


    <div class="permohonan-container">


        <!-- =================================================
             PAGE HEADER
        ================================================== -->

        <div class="permohonan-header">

            <h1>
                Kemaskini Permohonan Bazar Ramadan
            </h1>


            <p>
                Sila kemas kini maklumat dan dokumen yang
                diperlukan sebelum menghantar semula
                permohonan anda.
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


        <!-- =================================================
             FORM
        ================================================== -->

        <form
            method="POST"
            enctype="multipart/form-data"
            autocomplete="off">


            <!-- =================================================
                 01 PERSONAL INFORMATION
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        01
                    </span>


                    <h2>
                        Maklumat Pemohon
                    </h2>

                </div>

                <!-- Banner Info Maklumat Dikunci Dari Profil -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: #475569;">
                        <i class="bi bi-lock-fill" style="font-size: 17px; color: #0f766e;"></i>
                        <span>Maklumat nama, No. Kad Pengenalan, dan No. telefon diambil secara automatik daripada profil akaun anda dan dikunci. Sekiranya terdapat kesilapan, sila kemaskini di <b>Profil Saya</b>.</span>
                    </div>
                    <a href="profil.php" style="font-size: 12.5px; font-weight: 700; color: #0f766e; text-decoration: underline; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;">
                        <i class="bi bi-pencil-square"></i> Kemaskini di Profil
                    </a>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>Nama Penuh <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="text"
                            name="nama_penuh"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($nama_penuh); ?>"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                            required>
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>

                    <?php if (!empty($no_kp)): ?>
                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>No. Kad Pengenalan <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="text"
                            name="no_kp"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($no_kp); ?>"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya.">
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun (12 digit nombor). <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>No. Telefon <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="tel"
                            name="no_telefon"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($no_telefon); ?>"
                            placeholder="Contoh: 0123456789"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                            required>
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>


                    <div class="form-group full">

                        <label>

                            Alamat

                            <span class="required">
                                *
                            </span>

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
                 02 DOCUMENTS
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        02
                    </span>


                    <h2>
                        Dokumen Sokongan
                    </h2>

                </div>



                <div class="document-notice">
                    <i class="bi bi-info-circle-fill"></i>

                    <div>
                        <strong>Makluman Kemaskini Dokumen</strong>
                        <p>
                            Anda tidak perlu memuat naik semula semua dokumen.
                            Sila muat naik semula dokumen yang perlu diperbetulkan
                            sahaja. Dokumen lain yang tidak perlu dikemas kini
                            boleh dikekalkan.
                        </p>
                    </div>
                </div>



                <div class="file-list">



                    <!-- MYKAD -->
                    <div class="form-group">

                        <label for="no_kp_pdf">
                            Salinan MyKad
                        </label>

                        <?php if (!empty($noKpPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($noKpPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($noKpPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="no_kp_pdf"
                                name="no_kp_pdf"
                                accept=".pdf,application/pdf">
                        </div>

                        <div class="file-note" style="font-size: 11px; color: #64748b; margin-top: 5px;">
                            PDF sahaja, maksimum 5MB.
                        </div>

                    </div>


                    <!-- SSM -->
                    <div class="form-group">

                        <label for="ssm_pdf">
                            SSM (Hanya didaftarkan di Muar)
                        </label>

                        <?php if (!empty($ssmPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($ssmPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($ssmPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">


                            <input
                                type="file"
                                id="ssm_pdf"
                                name="ssm_pdf"
                                accept=".pdf,application/pdf">
                        </div>

                    </div>


                    <!-- TIFOID -->
                    <div class="form-group">

                        <label for="buku_suntikan_tifoid_pdf">
                            Buku Suntikan Tifoid
                        </label>

                        <?php if (!empty($tifoidPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($tifoidPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($tifoidPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="buku_suntikan_tifoid_pdf"
                                name="buku_suntikan_tifoid_pdf"
                                accept=".pdf,application/pdf">
                        </div>

                    </div>


                    <!-- SIJIL PENGENDALI MAKANAN -->
                    <div class="form-group">

                        <label for="sijil_pengendali_makanan_pdf">
                            Sijil Pengendali Makanan
                        </label>

                        <?php if (!empty($foodCertificatePdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($tifoidPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($foodCertificatePdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="sijil_pengendali_makanan_pdf"
                                name="sijil_pengendali_makanan_pdf"
                                accept=".pdf,application/pdf">
                        </div>

                    </div>

                </div>



            </div>


            <!-- =================================================
                 03 BAZAR INFORMATION
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        03
                    </span>


                    <h2>
                        Maklumat Bazar
                    </h2>

                </div>


                <div class="form-grid">


                    <!-- LOCATION -->

                    <div class="form-group full">

                        <label>

                            Lokasi Bazar

                            <span class="required">
                                *
                            </span>

                        </label>


                        <select
                            name="lokasi_id"
                            required>


                            <option value="">
                                -- Sila Pilih Lokasi Bazar --
                            </option>


                            <?php foreach ($lokasiList as $lokasi): 
                                $kekosongan = (int)($lokasi['kekosongan'] ?? $lokasi['bil_petak_mpm']);
                                $total = (int)($lokasi['total_petak'] ?? $lokasi['bil_petak_mpm']);
                            ?>


                                <option
                                    value="<?php
                                            echo (int)$lokasi['id'];
                                            ?>"
                                    <?php
                                    echo (
                                        $lokasi_id
                                        ===
                                        (int)$lokasi['id']
                                    )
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


                    <!-- CATEGORY -->

                    <div class="form-group">

                        <label>

                            Kategori Jualan

                            <span class="required">
                                *
                            </span>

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
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Makanan Berbakar'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Makanan Berbakar

                            </option>


                            <option
                                value="Makanan Tidak Berbakar"
                                <?php
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Makanan Tidak Berbakar'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Makanan Tidak Berbakar

                            </option>


                            <option
                                value="Minuman"
                                <?php
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Minuman'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Minuman

                            </option>


                        </select>

                    </div>


                    <!-- TYPE -->

                    <div class="form-group">

                        <label>

                            Jenis Kategori Jualan

                            <span class="required">
                                *
                            </span>

                        </label>


                        <input
                            type="text"
                            name="jenis_kategori_jualan"
                            value="<?php
                                    echo htmlspecialchars(
                                        $jenis_kategori_jualan
                                    );
                                    ?>"
                            placeholder="Contoh: AYAM GUNTING, KEROPOK LEKOR & SOSEJ THAI KUKUS"
                            required>

                    </div>


                </div>

            </div>


            <!-- =================================================
                 04 DECLARATION
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        04
                    </span>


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
                            required>


                        <span>

                            Saya mengaku bahawa semua maklumat
                            yang diberikan adalah benar dan
                            dokumen yang dimuat naik adalah sah.
                            Saya bersetuju dengan syarat-syarat
                            permohonan Bazar Ramadan yang telah
                            ditetapkan oleh Majlis Perbandaran Muar.

                        </span>


                    </label>

                </div>


                <div class="submit-area">


                    <button
                        type="submit"
                        class="submit-button"
                        onclick="return confirm('Adakah anda pasti mahu menghantar kemaskini permohonan ini?');">


                        <i class="bi bi-pencil-square"></i>


                        Hantar Kemaskini


                    </button>


                    <div class="submit-note">

                        Sila semak semua maklumat sebelum
                        menghantar kemaskini permohonan.

                    </div>


                </div>

            </div>


        </form>


    </div>

</main>


<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const lockedFields = document.querySelectorAll('.locked-profile-field');
        lockedFields.forEach(function(field) {
            field.addEventListener('click', function(e) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Maklumat Dikunci',
                        html: 'Maklumat <b>Nama, No. Kad Pengenalan</b> dan <b>No. Telefon</b> diambil secara terus daripada profil akaun anda.<br><br>Sekiranya terdapat sebarang kesilapan atau pindaan, sila kemaskini di bahagian <b>Profil Saya</b>.',
                        showCancelButton: true,
                        confirmButtonText: '<i class="bi bi-person-gear"></i> Kemaskini di Profil Saya',
                        cancelButtonText: 'Tutup',
                        confirmButtonColor: '#006666',
                        cancelButtonColor: '#64748b'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = 'profil.php';
                        }
                    });
                } else {
                    if (confirm('Maklumat ini diambil daripada profil akaun anda dan dikunci. Sekiranya ada kesilapan, adakah anda ingin pergi ke Profil Saya untuk mengemaskininya?')) {
                        window.location.href = 'profil.php';
                    }
                }
            });
        });
    });
</script>
?>
<?php
} else {
    // Paparkan senarai status permohonan yang perlu kemaskini
?>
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
                            href="kemaskini.php?id=<?php echo (int)$application['id']; ?>"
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
?>
<?php
}
