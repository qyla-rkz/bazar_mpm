<?php



/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . '/../api/config.php';


/* =========================================================
   GET APPLICATION ID
========================================================= */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {

    echo '
        <div class="detail-error">

            <i class="bi bi-exclamation-circle"></i>

            <div>

                <strong>Permohonan tidak sah.</strong>

                <p>
                    ID permohonan tidak dijumpai.
                </p>

            </div>

        </div>
    ';

    return;
}


/* =========================================================
   GET APPLICATION DATA
========================================================= */

$sql = "
    SELECT

        pb.id,
        pb.gmail,
        pb.username,
        COALESCE(NULLIF(pb.gambar_pemohon, ''), NULLIF(pg.gambar_pemohon, ''), pg.google_picture, '') AS gambar_pemohon,

        pb.ssm_pdf,
        pb.buku_suntikan_tifoid_pdf,
        pb.sijil_pengendali_makanan_pdf,
        pb.no_kp_pdf,

        pb.nama_penuh,
        pb.no_kp,
        pb.alamat,
        pb.no_telefon,
        pb.tarikh_suntikan,

        pb.lokasi_bazar,
        pb.pilihan_petak,
        pb.kategori_jualan,
        pb.jenis_kategori_jualan,

        pb.pengakuan,
        pb.status,

        pb.created_at,
        pb.tarikh_kemaskini,
        pb.tarikh_semakan,

        pb.catatan_kemaskini,
        pb.disemak_oleh,

        pb.tahun_bazar,

        p.id_staf AS semak_id_staf,
        p.nama AS semak_nama,
        p.jawatan AS semak_jawatan,
        j.nama_jabatan AS semak_jabatan

    FROM permohonan_bazar pb

    LEFT JOIN peniaga pg
        ON (pg.username = pb.username OR (pg.email = pb.gmail AND pb.gmail != ''))

    LEFT JOIN pengguna p
        ON pb.disemak_oleh = p.id_staf

    LEFT JOIN jabatan j
        ON p.id_jabatan = j.id_jabatan

    WHERE pb.id = ?
    AND pb.status = 'Diluluskan'

    LIMIT 1
";


$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {

    echo '
        <div class="detail-error">

            <i class="bi bi-exclamation-circle"></i>

            <div>

                <strong>Ralat sistem.</strong>

                <p>
                    Permohonan tidak dapat diproses.
                </p>

            </div>

        </div>
    ';

    return;
}


mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$permohonan = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);


/* =========================================================
   CHECK APPLICATION
========================================================= */

if (!$permohonan) {

    echo '
        <div class="detail-error">

            <i class="bi bi-file-earmark-x"></i>

            <div>

                <strong>Permohonan tidak dijumpai.</strong>

                <p>
                    Rekod permohonan yang diluluskan ini mungkin
                    telah dipadam atau tidak wujud.
                </p>

            </div>

        </div>
    ';

    return;
}


/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function detailValue($value)
{
    if (
        $value === null ||
        trim((string)$value) === ''
    ) {

        return '<span class="not-available">-</span>';
    }

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   FORMAT DATE
========================================================= */

function detailDate($value)
{
    if (
        empty($value) ||
        $value === '0000-00-00' ||
        $value === '0000-00-00 00:00:00'
    ) {

        return '<span class="not-available">-</span>';
    }

    $timestamp = strtotime($value);

    if ($timestamp === false) {

        return detailValue($value);
    }

    return date(
        'd/m/Y H:i:s',
        $timestamp
    );
}


/* =========================================================
   DOCUMENT LINK FUNCTION
========================================================= */

function documentLink($file, $label, $username)
{

    if (empty($file)) {

        return '
            <div class="document-empty">

                <i class="bi bi-file-earmark-x"></i>

                <span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ' (Tiada)</span>

            </div>
        ';
    }


    /*
     * Bersihkan username
     * Sama seperti folder semasa upload
     */

    $safeUsername = preg_replace(
        '/[^A-Za-z0-9_\-]/',
        '_',
        $username
    );


    /*
     * Ambil nama fail sahaja
     */

    $fileName = basename($file);


    /*
     * Laluan fail sebenar
     */

    $fileUrl =
        '../uploads/permohonan/' .
        $safeUsername .
        '/' .
        $fileName;


    return '
        <a
            href="' .
        htmlspecialchars(
            $fileUrl,
            ENT_QUOTES,
            'UTF-8'
        ) .
        '"
            target="_blank"
            rel="noopener noreferrer"
            class="document-btn">

            <i class="bi bi-file-earmark-pdf"></i>

            <span>' .
        htmlspecialchars(
            $label,
            ENT_QUOTES,
            'UTF-8'
        ) .
        '</span>

            <i class="bi bi-box-arrow-up-right document-arrow"></i>

        </a>
    ';
}


/* =========================================================
   DATA
========================================================= */

$nama_penuh =
    $permohonan['nama_penuh'] ?? '';

$no_kp =
    $permohonan['no_kp'] ?? '';

$gmail =
    $permohonan['gmail'] ?? '';

$username =
    $permohonan['username'] ?? '';

$no_telefon =
    $permohonan['no_telefon'] ?? '';

$tarikh_suntikan =
    $permohonan['tarikh_suntikan'] ?? '';

$alamat =
    $permohonan['alamat'] ?? '';


$lokasi_bazar =
    $permohonan['lokasi_bazar'] ?? '';
$pilihan_petak =
    $permohonan['pilihan_petak'] ?? '1 Petak';

$kategori_jualan =
    $permohonan['kategori_jualan'] ?? '';

$jenis_kategori_jualan =
    $permohonan['jenis_kategori_jualan'] ?? '';


$created_at =
    $permohonan['created_at'] ?? '';

$tarikh_kemaskini =
    $permohonan['tarikh_kemaskini'] ?? '';

$tarikh_semakan =
    $permohonan['tarikh_semakan'] ?? '';

$catatan_kemaskini =
    $permohonan['catatan_kemaskini'] ?? '';

$disemak_oleh =
    $permohonan['disemak_oleh'] ?? '';

$tahun_bazar =
    $permohonan['tahun_bazar'] ?? '';


$semak_nama =
    $permohonan['semak_nama'] ?? '';

$semak_id_staf =
    $permohonan['semak_id_staf'] ?? '';

$semak_jawatan =
    $permohonan['semak_jawatan'] ?? '';

$semak_jabatan =
    $permohonan['semak_jabatan'] ?? '';

$gambar_pemohon =
    $permohonan['gambar_pemohon'] ?? '';

$ssm_pdf =
    $permohonan['ssm_pdf'] ?? '';

$no_kp_pdf =
    $permohonan['no_kp_pdf'] ?? '';

$buku_tifoid_pdf =
    $permohonan['buku_suntikan_tifoid_pdf'] ?? '';

$sijil_makanan_pdf =
    $permohonan['sijil_pengendali_makanan_pdf'] ?? '';

?>

<!DOCTYPE html>
<html lang="ms">
<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Borang Butiran Permohonan <?php echo htmlspecialchars(formatNoRujukan($permohonan)); ?> | SMART BAZAR@MUAR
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
        /* =========================================================
   DETAIL PAGE
========================================================= */

        .detail-page {
            width: 210mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 12mm;
            box-sizing: border-box;
            background: #FFFFFF;
            color: #263B3A;

            border: 1px solid #333333;
            height: auto;
            min-height: 0;
        }


        /* =========================================================
   TOP
========================================================= */

        .detail-top {

            display: flex;

            align-items: center;

            justify-content: space-between;

            margin-bottom: 20px;
        }


        .detail-back {

            display: inline-flex;

            align-items: center;

            gap: 7px;

            color: #657572;

            text-decoration: none;

            font-size: 13px;

            font-weight: 600;
        }


        .detail-back:hover {

            color: #2F8178;
        }


        .detail-back i {

            font-size: 15px;
        }


        .detail-title-area {

            text-align: right;
        }


        .detail-title-area h2 {

            margin: 0;

            color: #263B3A;

            font-size: 22px;

            font-weight: 700;

            line-height: 1.3;
        }


        .detail-title-area p {

            margin: 4px 0 0;

            color: #899592;

            font-size: 12px;
        }


        /* =========================================================
   STATUS
========================================================= */

        .current-status {

            display: flex;

            align-items: center;

            padding: 13px 16px;

            margin-bottom: 14px;

            background: #FFFFFF;

            border: 1px solid #E2E9E7;

            border-radius: 9px;
        }


        .current-status-left {

            display: flex;

            align-items: center;

            gap: 11px;
        }


        .current-status-icon {

            width: 34px;

            height: 34px;

            display: flex;

            align-items: center;

            justify-content: center;

            border-radius: 7px;

            background: #EAF5EE;

            color: #33764F;

            font-size: 16px;
        }


        .current-status-title {

            margin-bottom: 4px;

            color: #7C8986;

            font-size: 11px;

            font-weight: 600;
        }


        .status-badge {

            display: inline-flex;

            align-items: center;

            min-height: 25px;

            padding: 4px 10px;

            border-radius: 5px;

            font-size: 12px;

            font-weight: 700;

            background: #EAF5EE;

            color: #33764F;
        }


        /* =========================================================
   DETAIL CARD
========================================================= */

        .detail-card,
        .review-card {

            background: #FFFFFF;

            border: 1px solid #E1E8E6;

            border-radius: 9px;

            margin-bottom: 14px;

            overflow: hidden;
        }


        /* =========================================================
   CARD HEADER
========================================================= */

        .detail-card-header {

            display: flex;

            align-items: center;

            gap: 9px;

            height: 48px;

            padding: 0 16px;

            background: #FAFCFB;

            border-bottom: 1px solid #E8EEEC;
        }


        .detail-card-header i {

            width: 27px;

            height: 27px;

            display: flex;

            align-items: center;

            justify-content: center;

            border-radius: 6px;

            background: #EDF5F3;

            color: #2F8178;

            font-size: 14px;
        }


        .detail-card-header h3 {

            margin: 0;

            color: #30413F;

            font-size: 13.5px;

            font-weight: 700;
        }


        /* =========================================================
   CARD BODY
========================================================= */

        .detail-card-body {

            padding: 4px 16px 6px;
        }


        /* =========================================================
   INFORMATION
========================================================= */

        .info-grid {

            width: 100%;
        }


        .info-item {

            display: grid;

            grid-template-columns: 180px minmax(0, 1fr);

            align-items: start;

            min-height: 42px;

            padding: 9px 0;

            border-bottom: 1px solid #EEF2F1;
        }


        .info-item:last-child {

            border-bottom: none;
        }


        .info-item.full {

            grid-column: auto;
        }

        /* =========================================================
           MAKLUMAT PEMOHON LAYOUT & FOTO CORNER
        ========================================================= */

        .pemohon-detail-flex {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 24px;
        }

        .pemohon-detail-flex .info-grid {
            flex: 1;
            min-width: 0;
        }

        .pemohon-photo-corner {
            flex-shrink: 0;
            width: 125px;
            text-align: center;
            padding-top: 5px;
        }

        .pemohon-photo-frame {
            width: 115px;
            height: 145px;
            border-radius: 8px;
            border: 2px solid #0d9488;
            overflow: hidden;
            background: #f8fafc;
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
        }

        .pemohon-photo-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .pemohon-photo-frame.no-photo {
            border: 2px dashed #cbd5e1;
            color: #94a3b8;
            background: #f1f5f9;
        }

        .pemohon-photo-caption {
            font-size: 11px;
            font-weight: 700;
            color: #0f766e;
            margin-top: 6px;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }

        @media (max-width: 680px) {
            .pemohon-detail-flex {
                flex-direction: column-reverse;
                align-items: center;
            }
            .pemohon-photo-corner {
                margin-bottom: 15px;
                padding-top: 0;
            }
        }

        @media print {
            .pemohon-detail-flex {
                display: flex !important;
                flex-direction: row !important;
            }
            .pemohon-photo-corner {
                display: block !important;
            }
            .pemohon-photo-frame {
                border: 1.5px solid #000 !important;
                box-shadow: none !important;
            }
            .no-print {
                display: none !important;
            }
        }


        /* =========================================================
   LABEL
========================================================= */

        .info-label {

            padding-right: 20px;

            color: #71817E;

            font-size: 12px;

            font-weight: 600;

            line-height: 1.5;
        }


        /* =========================================================
   VALUE
========================================================= */

        .info-value {

            min-width: 0;

            color: #293A37;

            font-size: 13px;

            font-weight: 500;

            line-height: 1.5;

            overflow-wrap: anywhere;
        }


        /* =========================================================
   EMPTY
========================================================= */

        .not-available {

            color: #A5AEAC;

            font-weight: 400;
        }


        /* =========================================================
   DOCUMENTS
========================================================= */

        .document-list {

            display: grid;

            grid-template-columns: repeat(4, 1fr);

            gap: 10px;

            padding: 12px 0 14px;
        }


        .document-btn {

            min-width: 0;

            display: flex;

            align-items: center;

            gap: 8px;

            height: 44px;

            padding: 0 10px;

            background: #FAFCFB;

            border: 1px solid #E1E8E6;

            border-radius: 7px;

            color: #40514E;

            text-decoration: none;

            font-size: 11.5px;

            font-weight: 600;

            transition: 0.15s ease;
        }


        .document-btn:hover {

            background: #F3F9F7;

            border-color: #BFD9D4;

            color: #2F8178;
        }


        .document-btn>i:first-child {

            width: 26px;

            height: 26px;

            display: flex;

            align-items: center;

            justify-content: center;

            flex-shrink: 0;

            border-radius: 6px;

            background: #FBEFEF;

            color: #C05B5B;

            font-size: 14px;
        }


        .document-btn span {

            min-width: 0;

            overflow: hidden;

            text-overflow: ellipsis;

            white-space: nowrap;
        }


        .document-arrow {

            margin-left: auto;

            flex-shrink: 0;

            color: #9AA5A3 !important;

            font-size: 11px !important;
        }


        .document-btn:hover .document-arrow {

            color: #2F8178 !important;
        }


        /* =========================================================
   EMPTY DOCUMENT
========================================================= */

        .document-empty {

            display: flex;

            align-items: center;

            gap: 8px;

            height: 44px;

            padding: 0 10px;

            background: #FCFDFD;

            border: 1px dashed #DCE4E2;

            border-radius: 7px;

            color: #9AA5A3;

            font-size: 11.5px;
        }


        .document-empty i {

            font-size: 14px;
        }


        /* =========================================================
   REVIEW CARD
========================================================= */

        .review-card {

            margin-bottom: 0;
        }


        .review-body {

            padding: 15px 16px;
        }


        .review-description {

            margin: 0 0 13px;

            color: #788683;

            font-size: 12.5px;

            line-height: 1.5;
        }


        /* =========================================================
   REVIEW INFORMATION
========================================================= */

        .previous-review {

            display: grid;

            grid-template-columns: repeat(2, 1fr);

            gap: 10px;

            margin-bottom: 0;
        }


        .previous-review-item {

            display: flex;

            align-items: center;

            gap: 10px;

            padding: 11px 13px;

            background: #FAFCFB;

            border: 1px solid #E3EAE8;

            border-radius: 8px;
        }


        .previous-review-icon {

            width: 31px;

            height: 31px;

            display: flex;

            align-items: center;

            justify-content: center;

            flex-shrink: 0;

            background: #EDF5F3;

            color: #2F8178;

            border-radius: 7px;

            font-size: 14px;
        }


        .previous-review-label {

            margin-bottom: 3px;

            color: #7C8986;

            font-size: 10.5px;

            font-weight: 600;
        }


        .previous-review-value {

            color: #30413F;

            font-size: 12px;

            font-weight: 600;

            line-height: 1.5;
        }


        /* =========================================================
   CATATAN
========================================================= */

        .review-note {

            margin-top: 10px;

            padding: 11px 13px;

            background: #FAFCFB;

            border: 1px solid #E3EAE8;

            border-radius: 8px;
        }


        .review-note-label {

            margin-bottom: 5px;

            color: #7C8986;

            font-size: 10.5px;

            font-weight: 600;
        }


        .review-note-value {

            color: #30413F;

            font-size: 12px;

            line-height: 1.5;
        }


        /* =========================================================
   ERROR
========================================================= */

        .detail-error {

            display: flex;

            align-items: flex-start;

            gap: 12px;

            padding: 17px;

            background: #FFFFFF;

            border: 1px solid #E2E9E7;

            border-radius: 9px;

            color: #985555;
        }


        .detail-error>i {

            flex-shrink: 0;

            font-size: 19px;
        }


        .detail-error strong {

            display: block;

            margin-bottom: 3px;

            color: #7F4848;

            font-size: 13.5px;
        }


        .detail-error p {

            margin: 0;

            color: #7D8987;

            font-size: 12.5px;

            line-height: 1.5;
        }


        /* =========================================================
   TABLET
========================================================= */

        @media (max-width: 900px) {

            .document-list {

                grid-template-columns: repeat(2, 1fr);
            }

        }


        /* =========================================================
   MOBILE
========================================================= */

        @media (max-width: 700px) {

            .detail-top {

                align-items: flex-start;

                gap: 10px;
            }


            .detail-title-area {

                text-align: left;
            }


            .detail-title-area h2 {

                font-size: 20px;
            }


            .document-list {

                grid-template-columns: 1fr;
            }


            .previous-review {

                grid-template-columns: 1fr;
            }

        }


        /* =========================================================
   SMALL MOBILE
========================================================= */

        @media (max-width: 500px) {

            .detail-top {

                flex-direction: column;
            }


            .detail-title-area {

                width: 100%;
            }


            .current-status {

                padding: 12px;
            }


            .detail-card-header {

                padding: 0 13px;
            }


            .detail-card-body,
            .review-body {

                padding-left: 13px;

                padding-right: 13px;
            }


            .info-item {

                grid-template-columns: 105px minmax(0, 1fr);

                column-gap: 10px;
            }

        }



        .borang-header {
            width: 100%;
            color: #263B3A;
        }

        /* 第一行：Logo + MPM */
        .borang-identity {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 18px;
        }

        .borang-logo {
            flex: 0 0 100px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .borang-logo img {
            display: block;
            width: 100px;
            height: auto;
            object-fit: contain;
        }

        .borang-identity-info {
            text-align: left;
        }

        .borang-identity-info h2 {
            margin: 0 0 5px;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }

        .borang-identity-info p {
            margin: 0;
            font-size: 11px;
            color: #555;
        }

        /* 第二行：独立的 Borang 标题 */
        .borang-main-title {
            margin-top: 0;
            text-align: center;
            padding: 14px 8px 18px;
            margin-bottom: 10px;
        }

        .borang-main-title div:first-child {
            font-size: 17px;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .borang-main-title div:last-child {
            font-size: 18px;
            font-weight: 900;
            letter-spacing: 1.5px;
        }

        .borang-header-line {
            border-bottom: 2px solid #263B3A;
            margin-bottom: 18px;
        }

        /* TOP ACTION BAR (NON-PRINTABLE) */
        .top-action-bar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #ffffff;
            border-bottom: 1px solid #cbd5e1;
            padding: 10px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        .bar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 14px;
            color: #0f172a;
        }

        .bar-right {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-print-bar {
            background: #0d9488;
            color: #ffffff;
            border: 1px solid #0f766e;
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }

        .btn-print-bar:hover {
            background: #0f766e;
            color: #ffffff;
        }

        .btn-close-bar {
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-close-bar:hover {
            background: #f1f5f9;
        }

        /* PRINT STYLES */
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm 12mm 12mm 12mm;
            }

            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .top-action-bar,
            .no-print {
                display: none !important;
            }

            .detail-page {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
            }

            .detail-card {
                page-break-inside: avoid;
                border: 1px solid #cbd5e1 !important;
                box-shadow: none !important;
                margin-bottom: 14px !important;
            }

            .borang-header {
                page-break-inside: avoid;
            }

            .borang-pengesahan-print {
                display: flex !important;
                page-break-inside: avoid;
            }

            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body>

    <!-- TOP BAR NON-PRINTABLE -->
    <div class="top-action-bar no-print">
        <div class="bar-left">
            <i class="bi bi-file-earmark-text text-teal" style="font-size: 1.2rem;"></i>
            <span>Borang Butiran Permohonan Bazar Ramadan (<?php echo htmlspecialchars(formatNoRujukan($permohonan)); ?>)</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle ms-2">Diluluskan</span>
        </div>
        <div class="bar-right">
            <button type="button" onclick="window.print()" class="btn-print-bar">
                <i class="bi bi-printer-fill"></i> Cetak Borang
            </button>
            <a href="javascript:window.close();" class="btn-close-bar">
                <i class="bi bi-x-lg"></i> Tutup
            </a>
        </div>
    </div>

    <div class="detail-page">


        <!-- =====================================================
         TOP
    ====================================================== -->


        <!-- HEADER RASMI MPM -->


        <div class="borang-header">

            <!-- 第一行：Logo + MPM 名称 -->
            <div class="borang-identity">
                <div class="borang-logo">
                    <img src="../assets/images/logo.png" alt="Logo Majlis Perbandaran Muar">
                </div>

                <div class="borang-identity-info">
                    <h2>MAJLIS PERBANDARAN MUAR</h2>
                    <p><a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: inherit; text-decoration: none;">Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta'zim</a></p>
                </div>
            </div>

            <!-- 第二行：Borang 标题 -->
            <div class="borang-main-title">
                <div>BORANG BUTIRAN PERMOHONAN BAZAR RAMADAN</div>
            </div>

        </div>

        <div class="borang-header-line"></div>



        <div class="detail-title-area d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <h2 class="mb-1">
                    Butiran Permohonan
                </h2>
                <p class="mb-0 text-muted">
                    No. Rujukan:
                    <strong><?php echo htmlspecialchars(formatNoRujukan($permohonan)); ?></strong>
                </p>
            </div>

            <div class="no-print">
                <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-success fw-bold d-inline-flex align-items-center gap-1 shadow-sm px-3 py-2">
                    <i class="bi bi-printer-fill"></i> Cetak Borang Ini
                </button>
            </div>

        </div>



        <!-- =====================================================
         MAKLUMAT PEMOHON
    ====================================================== -->

        <div class="detail-card">

            <div class="detail-card-header">

                <i class="bi bi-person"></i>

                <h3>
                    Maklumat Pemohon
                </h3>

            </div>


            <div class="detail-card-body">

                <?php
                $photoUrl = '';
                $photoSource = trim($gambar_pemohon ?? '');
                
                // Jika gambar permohonan kosong, semak gambar dalam profil peniaga
                if (empty($photoSource) && !empty($conn)) {
                    $pStmt = $conn->prepare("SELECT gambar_pemohon, google_picture FROM peniaga WHERE username = ? OR (email = ? AND email != '') LIMIT 1");
                    if ($pStmt) {
                        $pStmt->bind_param("ss", $username, $gmail);
                        $pStmt->execute();
                        $pRes = $pStmt->get_result();
                        if ($pRow = $pRes->fetch_assoc()) {
                            if (!empty($pRow['gambar_pemohon'])) {
                                $photoSource = trim($pRow['gambar_pemohon']);
                            } elseif (!empty($pRow['google_picture'])) {
                                $photoUrl = trim($pRow['google_picture']);
                            }
                        }
                        $pStmt->close();
                    }
                }

                if (empty($photoUrl) && !empty($photoSource)) {
                    if (strpos($photoSource, 'http://') === 0 || strpos($photoSource, 'https://') === 0) {
                        $photoUrl = $photoSource;
                    } else {
                        $cleanPath = ltrim(str_replace('\\', '/', $photoSource), '/');
                        while (strpos($cleanPath, '../') === 0) {
                            $cleanPath = substr($cleanPath, 3);
                        }
                        $docRoot = dirname(__DIR__);
                        $safeUser = preg_replace('/[^A-Za-z0-9_\-]/', '_', $username);
                        
                        $candidates = [
                            $cleanPath,
                            'uploads/permohonan/' . $safeUser . '/' . basename($photoSource),
                            'uploads/permohonan/' . basename($photoSource),
                            'uploads/profil/' . basename($photoSource)
                        ];
                        
                        $found = false;
                        foreach ($candidates as $cand) {
                            if (file_exists($docRoot . '/' . $cand)) {
                                $photoUrl = '../' . $cand;
                                $found = true;
                                break;
                            }
                        }
                        if (!$found) {
                            $photoUrl = '../' . $cleanPath;
                        }
                    }
                }
                ?>

                <div class="pemohon-detail-flex">

                    <div class="info-grid">


                    <div class="info-item">

                        <div class="info-label">
                            Nama Penuh (Seperti Dalam No. K/P)
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $nama_penuh
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            No. Kad Pengenalan
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $no_kp
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Username
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $username
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            No. Telefon
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $no_telefon
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Gmail
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $gmail
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Tarikh Suntikan Anti-Tifoid
                        </div>

                        <div class="info-value">

                            <?php
                            echo !empty($tarikh_suntikan) ? date('d/m/Y', strtotime($tarikh_suntikan)) : '-';
                            ?>

                        </div>

                    </div>


                    <div class="info-item full">

                        <div class="info-label">
                            Alamat
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $alamat
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Tarikh Permohonan
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailDate(
                                $created_at
                            );
                            ?>

                        </div>

                    </div>


                    <?php if (
                        !empty($tarikh_kemaskini) &&
                        $tarikh_kemaskini !== '0000-00-00' &&
                        $tarikh_kemaskini !== '0000-00-00 00:00:00'
                    ): ?>

                        <div class="info-item">

                            <div class="info-label">
                                Tarikh Kemaskini
                            </div>

                            <div class="info-value">
                                <?= detailDate($tarikh_kemaskini) ?>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>

                    <!-- FOTO PEMOHON (PENJURU KANAN ATAS BERMULA BARIS NAMA) -->
                    <div class="pemohon-photo-corner">
                        <div class="pemohon-photo-frame <?php echo empty($photoUrl) ? 'no-photo' : ''; ?>">
                            <?php if (!empty($photoUrl)): ?>
                                <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" title="Klik untuk lihat gambar penuh" style="display:block; width:100%; height:100%;">
                                    <img src="<?php echo htmlspecialchars($photoUrl); ?>" alt="Gambar Pemohon" referrerpolicy="no-referrer">
                                </a>
                            <?php else: ?>
                                <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; color:#94a3b8; height:100%;">
                                    <i class="bi bi-person-fill" style="font-size: 44px; line-height:1;"></i>
                                    <span style="font-size: 10px; font-weight:600; margin-top:2px;">Tiada Gambar</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="pemohon-photo-caption">
                            Gambar Pemohon
                        </div>
                        <?php if (!empty($photoUrl)): ?>
                            <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" class="no-print" style="font-size: 11px; color: #0d9488; text-decoration: none; display: inline-block; margin-top: 3px; font-weight:600;">
                                <i class="bi bi-arrows-fullscreen"></i> Penuh
                            </a>
                        <?php endif; ?>
                    </div>

                </div>

            </div>

        </div>


        <!-- =====================================================
         MAKLUMAT PERNIAGAAN
    ====================================================== -->

        <div class="detail-card">

            <div class="detail-card-header">

                <i class="bi bi-shop"></i>

                <h3>
                    Maklumat Perniagaan
                </h3>

            </div>


            <div class="detail-card-body">

                <div class="info-grid">


                    <div class="info-item">

                        <div class="info-label">
                            Lokasi Bazar
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $lokasi_bazar
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Pilihan Petak
                        </div>

                        <div class="info-value">

                            <span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1" style="font-size:0.85rem;">
                                <?php
                                echo detailValue(
                                    $pilihan_petak
                                );
                                ?>
                            </span>

                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Kategori Jualan
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $kategori_jualan
                            );
                            ?>

                        </div>

                    </div>


                    <div class="info-item full">

                        <div class="info-label">
                            Jenis Kategori / Produk
                        </div>

                        <div class="info-value">

                            <?php
                            echo detailValue(
                                $jenis_kategori_jualan
                            );
                            ?>

                        </div>

                    </div>


                    <?php if (!empty($tahun_bazar)): ?>

                        <div class="info-item">

                            <div class="info-label">
                                Tahun Bazar
                            </div>

                            <div class="info-value">

                                <?php
                                echo detailValue(
                                    $tahun_bazar
                                );
                                ?>

                            </div>

                        </div>

                    <?php endif; ?>


                </div>

            </div>

        </div>


        <!-- =====================================================
         DOKUMEN
    ====================================================== -->

        <div class="detail-card">

            <div class="detail-card-header">

                <i class="bi bi-file-earmark-pdf"></i>

                <h3>
                    Dokumen Sokongan
                </h3>

            </div>


            <div class="detail-card-body">

                <div class="document-list">

                    <?php
                    if (!empty($gambar_pemohon)) {
                        echo documentLink(
                            $gambar_pemohon,
                            'Gambar Pemohon',
                            $username
                        );
                    }
                    ?>

                    <?php

                    /*
                 * MyKad
                 * Hanya papar "Lihat Dokumen"
                 */

                    echo documentLink(
                        $no_kp_pdf,
                        'Lihat Dokumen',
                        $username
                    );

                    ?>


                    <?php

                    echo documentLink(
                        $ssm_pdf,
                        'Salinan SSM',
                        $username
                    );

                    ?>


                    <?php

                    echo documentLink(
                        $buku_tifoid_pdf,
                        'Buku Suntikan Anti-Tifoid',
                        $username
                    );

                    ?>


                    <?php

                    echo documentLink(
                        $sijil_makanan_pdf,
                        'Sijil Pengendali Makanan',
                        $username
                    );

                    ?>


                </div>

            </div>

        </div>


        <!-- =====================================================
         MAKLUMAT SEMAKAN
    ====================================================== -->

        <div class="review-card">

            <div class="detail-card-header">

                <i class="bi bi-check2-square"></i>

                <h3>
                    Maklumat Semakan
                </h3>

            </div>


            <div class="review-body">


                <p class="review-description">

                    Maklumat pegawai yang membuat semakan
                    terhadap permohonan ini.

                </p>


                <div class="previous-review">

                    <!-- NAMA PEGAWAI -->
                    <div class="previous-review-item">
                        <div class="previous-review-icon">
                            <i class="bi bi-person-check"></i>
                        </div>

                        <div>
                            <div class="previous-review-label">
                                Nama Pegawai
                            </div>

                            <div class="previous-review-value">
                                <?= detailValue($semak_nama) ?>

                                <?php if (!empty($semak_jawatan)): ?>
                                    <span class="pegawai-jawatan">
                                        (<?= htmlspecialchars($semak_jawatan) ?>)
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <!-- JABATAN -->

                    <div class="previous-review-item">

                        <div class="previous-review-icon">

                            <i class="bi bi-building"></i>

                        </div>


                        <div>

                            <div class="previous-review-label">
                                Jabatan
                            </div>


                            <div class="previous-review-value">

                                <?php
                                echo detailValue(
                                    $semak_jabatan
                                );
                                ?>

                            </div>

                        </div>

                    </div>




                    <!-- ID STAF -->

                    <div class="previous-review-item">

                        <div class="previous-review-icon">

                            <i class="bi bi-person-badge"></i>

                        </div>


                        <div>

                            <div class="previous-review-label">
                                ID Staf
                            </div>


                            <div class="previous-review-value">

                                <?php
                                echo detailValue(
                                    $semak_id_staf
                                );
                                ?>

                            </div>

                        </div>

                    </div>


                    <!-- TARIKH SEMAKAN -->

                    <div class="previous-review-item">

                        <div class="previous-review-icon">

                            <i class="bi bi-calendar-check"></i>

                        </div>


                        <div>

                            <div class="previous-review-label">
                                Tarikh Semakan
                            </div>


                            <div class="previous-review-value">

                                <?php
                                echo detailDate(
                                    $tarikh_semakan
                                );
                                ?>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- CATATAN -->

                <!-- CATATAN -->
                <?php if (!empty(trim($catatan_kemaskini ?? ''))): ?>

                    <div class="review-note">
                        <div class="review-note-label">
                            CATATAN SEMAKAN TERDAHULU
                        </div>

                        <div class="review-note-value">
                            <?= nl2br(htmlspecialchars($catatan_kemaskini)) ?>
                        </div>
                    </div>

                <?php endif; ?>

            </div>

        </div>


        <!-- PENGESAHAN DOKUMEN CETAKAN -->
        <div class="borang-pengesahan-print" style="margin-top: 30px; padding-top: 15px; border-top: 1px dashed #cbd5e1; display: flex; justify-content: space-between; page-break-inside: avoid;">
            <div style="width: 220px; text-align: center;">
                <div style="height: 55px; border-bottom: 1px dashed #475569; margin-bottom: 6px;"></div>
                <div style="font-size: 11px; font-weight: 700; color: #1e293b;">Tandatangan Pemohon</div>
                <div style="font-size: 10px; color: #64748b;"><?= htmlspecialchars($nama_penuh) ?></div>
            </div>
            <div style="width: 220px; text-align: center;">
                <div style="height: 55px; border-bottom: 1px dashed #475569; margin-bottom: 6px;"></div>
                <div style="font-size: 11px; font-weight: 700; color: #1e293b;">Disahkan Oleh (Pegawai MPM)</div>
                <div style="font-size: 10px; color: #64748b;"><?= htmlspecialchars($semak_nama ?: 'Unit Pelesenan MPM') ?></div>
            </div>
        </div>

    </div>
</body>
</html>