<?php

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
                <p>ID permohonan tidak dijumpai.</p>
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
        pb.ssm_pdf, 
        pb.buku_suntikan_tifoid_pdf, 
        pb.sijil_pengendali_makanan_pdf, 
        pb.nama_penuh, 
        pb.no_kp_pdf, 
        pb.alamat, 
        pb.no_telefon, 
        pb.lokasi_bazar, 
        pb.kategori_jualan, 
        pb.jenis_kategori_jualan, 
        pb.pengakuan, 
        pb.status, 
        pb.created_at, 
        pb.tarikh_kemaskini, 
        pb.tarikh_semakan, 
        pb.catatan_kemaskini, 
        pb.disemak_oleh,

        p.id_staf AS semak_id_staf,
        p.nama AS semak_nama,
        j.nama_jabatan AS semak_jabatan

    FROM permohonan_bazar pb

    LEFT JOIN pengguna p
        ON pb.disemak_oleh = p.id_staf

    LEFT JOIN jabatan j
        ON p.id_jabatan = j.id_jabatan

    WHERE pb.id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    echo '
        <div class="detail-error">
            <i class="bi bi-exclamation-circle"></i>
            <div>
                <strong>Ralat sistem.</strong>
                <p>Permohonan tidak dapat diproses.</p>
            </div>
        </div>
    ';
    return;
}

mysqli_stmt_bind_param($stmt, "i", $id);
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
                <p>Rekod permohonan ini mungkin telah dipadam atau tidak wujud.</p>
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
    if ($value === null || trim((string)$value) === '') {
        return '<span class="not-available">-</span>';
    }

    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


function statusClass($status)
{
    switch ($status) {

        case 'Menunggu Semakan':
            return 'status-menunggu';

        case 'Perlu Kemaskini':
            return 'status-kemaskini';

        case 'Diluluskan':
            return 'status-diluluskan';

        case 'Ditolak':
            return 'status-ditolak';

        default:
            return 'status-default';
    }
}


/* =========================================================
   DATA
========================================================= */

$status = $permohonan['status'] ?? '';

$nama_penuh = $permohonan['nama_penuh'] ?? '';
$gmail = $permohonan['gmail'] ?? '';
$username = $permohonan['username'] ?? '';
$no_telefon = $permohonan['no_telefon'] ?? '';
$alamat = $permohonan['alamat'] ?? '';

$lokasi_bazar = $permohonan['lokasi_bazar'] ?? '';
$kategori_jualan = $permohonan['kategori_jualan'] ?? '';
$jenis_kategori_jualan = $permohonan['jenis_kategori_jualan'] ?? '';

$created_at = $permohonan['created_at'] ?? '';
$tarikh_kemaskini = $permohonan['tarikh_kemaskini'] ?? '';
$catatan_kemaskini = $permohonan['catatan_kemaskini'] ?? '';
$disemak_oleh = $permohonan['disemak_oleh'] ?? '';
$tarikh_semakan = $permohonan['tarikh_semakan'] ?? '';
$semak_nama = $permohonan['semak_nama'] ?? '';
$semak_id_staf = $permohonan['semak_id_staf'] ?? '';
$semak_jabatan = $permohonan['semak_jabatan'] ?? '';
$ssm_pdf = $permohonan['ssm_pdf'] ?? '';
$no_kp_pdf = $permohonan['no_kp_pdf'] ?? '';
$buku_tifoid_pdf = $permohonan['buku_suntikan_tifoid_pdf'] ?? '';
$sijil_makanan_pdf = $permohonan['sijil_pengendali_makanan_pdf'] ?? '';


/* =========================================================
   DOCUMENT LINK FUNCTION
========================================================= */
function documentLink($file, $label, $username)
{
    if (empty($file)) {
        return '
            <div class="document-empty">
                <i class="bi bi-file-earmark-x"></i>
                <span>Tiada dokumen</span>
            </div>
        ';
    }

    // Bersihkan username sama seperti semasa upload
    $safeUsername = preg_replace(
        '/[^A-Za-z0-9_\-]/',
        '_',
        $username
    );

    // Ambil nama fail sahaja daripada database
    $fileName = basename($file);

    // Laluan sebenar fail
    $file_url =
        'upload/permohonan/' .
        $safeUsername . '/' .
        $fileName;

    return '
        <a 
            href="' . htmlspecialchars($file_url, ENT_QUOTES, 'UTF-8') . '" 
            target="_blank"
            class="document-btn">

            <i class="bi bi-file-earmark-pdf"></i>

            <span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>

            <i class="bi bi-box-arrow-up-right document-arrow"></i>

        </a>
    ';
}

?>
<style>
    /* =========================================================
   DETAIL PAGE
========================================================= */

    .detail-page {
        width: 100%;
        max-width: 1180px;
        margin: 0 auto;
        padding-bottom: 30px;
        color: #263B3A;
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
   ALERT
========================================================= */

    .detail-alert {
        display: flex;
        align-items: center;
        gap: 10px;

        padding: 11px 14px;
        margin-bottom: 14px;

        border-radius: 8px;

        font-size: 13px;
        font-weight: 500;
    }

    .detail-alert i {
        font-size: 16px;
    }

    .detail-alert.success {
        background: #F0F8F5;
        border: 1px solid #D7EAE4;
        color: #34766B;
    }

    .detail-alert.error {
        background: #FBF1F1;
        border: 1px solid #ECDADA;
        color: #985858;
    }


    /* =========================================================
   CURRENT STATUS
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

        background: #EDF5F3;
        color: #2F8178;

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
    }


    /* =========================================================
   STATUS
========================================================= */

    .status-menunggu {
        background: #FFF5DD;
        color: #927016;
    }

    .status-kemaskini {
        background: #EEF2FA;
        color: #536A9C;
    }

    .status-diluluskan {
        background: #EAF5EE;
        color: #33764F;
    }

    .status-ditolak {
        background: #FBEDED;
        color: #9D5252;
    }

    .status-default {
        background: #F0F3F2;
        color: #687673;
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


    /* LABEL */

    .info-label {
        padding-right: 20px;

        color: #71817E;

        font-size: 12px;
        font-weight: 600;

        line-height: 1.5;
    }


    /* VALUE */

    .info-value {
        min-width: 0;

        color: #293A37;

        font-size: 13px;
        font-weight: 500;

        line-height: 1.5;

        overflow-wrap: anywhere;
    }


    /* EMPTY */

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
   REVIEW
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
   REVIEW ACTIONS
========================================================= */

    .review-actions {
        display: flex;
        align-items: center;
        gap: 9px;

        padding-top: 13px;

        border-top: 1px solid #EDF1F0;
    }

    .review-form {
        margin: 0;
    }


    /* =========================================================
   REVIEW BUTTON
========================================================= */

    .review-btn {
        height: 36px;

        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 7px;

        padding: 0 16px;

        border-radius: 7px;
        border: 1px solid transparent;

        font-family: inherit;
        font-size: 12px;
        font-weight: 700;

        cursor: pointer;

        transition: 0.15s ease;
    }

    .review-btn:hover {
        transform: translateY(-1px);
    }

    .review-btn i {
        font-size: 13px;
    }


    /* Approve */

    .review-btn.approve {
        background: #EAF5EE;
        border-color: #D2E7D9;
        color: #33764F;
    }

    .review-btn.approve:hover {
        background: #DFF0E6;
    }


    /* Update */

    .review-btn.update {
        background: #EEF2FA;
        border-color: #DCE4F3;
        color: #536A9C;
    }

    .review-btn.update:hover {
        background: #E5EAF6;
    }


    /* Reject */

    .review-btn.reject {
        background: #FBEDED;
        border-color: #ECD8D8;
        color: #9D5252;
    }

    .review-btn.reject:hover {
        background: #F6E2E2;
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

        .info-grid {
            column-gap: 25px;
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

        .info-grid {
            grid-template-columns: 1fr;
        }

        .info-item.full {
            grid-column: auto;
        }

        .document-list {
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

        .review-actions {
            flex-direction: column;
            align-items: stretch;
        }

        .review-form {
            width: 100%;
        }

        .review-btn {
            width: 100%;
        }

    }

    /* =========================================================
   PREVIOUS REVIEW
========================================================= */

    .previous-review {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;

        margin-bottom: 14px;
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
    }
</style>
<div class="detail-page">


    <!-- =====================================================
         TOP
    ====================================================== -->

    <div class="detail-top">

        <div>

            <a
                href="a.dashboard.php?page=a.kemaskini"
                class="detail-back">

                <i class="bi bi-arrow-left"></i>

                Kembali ke Senarai Kemaskini

            </a>

        </div>

        <div class="detail-title-area">

            <h2>Butiran Permohonan</h2>

            <p>
                No. Rujukan: BZ/<?php echo date('y'); ?>/<?php echo str_pad((int)$permohonan['id'], 4, '0', STR_PAD_LEFT); ?>
            </p>

        </div>

    </div>


    <!-- =====================================================
         ALERT
    ====================================================== -->

    <?php if (isset($_GET['updated']) && $_GET['updated'] == '1'): ?>

        <script>
            alert(
                'Status permohonan berjaya dikemaskini.\n\n' +
                'Email makluman telah dihantar kepada pemohon.'
            );

            window.location.href = 'a.dashboard.php?page=a.kemaskini';
        </script>

    <?php endif; ?>


    <?php if (isset($_GET['error'])): ?>

        <div class="detail-alert error">

            <i class="bi bi-exclamation-circle"></i>

            <span>
                <?php
                switch ($_GET['error']) {

                    case 'catatan':
                        echo 'Sila masukkan sebab atau catatan.';
                        break;

                    case 'email_content':
                        echo 'Sila isi email content / remark.';
                        break;

                    case 'system':
                        echo 'Ralat sistem. Status permohonan tidak dapat dikemaskini.';
                        break;

                    default:
                        echo 'Permohonan tidak dapat diproses.';
                        break;
                }
                ?>
            </span>

        </div>

    <?php endif; ?>


    <!-- =====================================================
         CURRENT STATUS
    ====================================================== -->

    <div class="current-status">

        <div class="current-status-left">

            <div class="current-status-icon">

                <i class="bi bi-clipboard-check"></i>

            </div>

            <div>

                <div class="current-status-title">
                    Status Permohonan
                </div>

                <span class="status-badge <?php echo statusClass($status); ?>">

                    <?php echo detailValue($status); ?>

                </span>

            </div>

        </div>

    </div>


    <!-- =====================================================
         MAKLUMAT PEMOHON
    ====================================================== -->

    <div class="detail-card">

        <div class="detail-card-header">

            <i class="bi bi-person"></i>

            <h3>Maklumat Pemohon</h3>

        </div>

        <div class="detail-card-body">

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        Nama Penuh
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($nama_penuh); ?>
                    </div>

                </div>


                <div class="info-item">

                    <div class="info-label">
                        Username
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($username); ?>
                    </div>

                </div>


                <div class="info-item">

                    <div class="info-label">
                        No. Telefon
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($no_telefon); ?>
                    </div>

                </div>


                <div class="info-item">

                    <div class="info-label">
                        Gmail
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($gmail); ?>
                    </div>

                </div>



                <div class="info-item full">

                    <div class="info-label">
                        Alamat
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($alamat); ?>
                    </div>

                </div>
                <div class="info-item">

                    <div class="info-label">
                        Tarikh Permohonan
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($created_at); ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Tarikh Kemaskini
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($tarikh_kemaskini); ?>
                    </div>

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

            <h3>Maklumat Perniagaan</h3>

        </div>

        <div class="detail-card-body">

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        Lokasi Bazar
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($lokasi_bazar); ?>
                    </div>

                </div>


                <div class="info-item">

                    <div class="info-label">
                        Kategori Jualan
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($kategori_jualan); ?>
                    </div>

                </div>


                <div class="info-item full">

                    <div class="info-label">
                        Jenis Kategori / Produk
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($jenis_kategori_jualan); ?>
                    </div>

                </div>



            </div>

        </div>

    </div>


    <!-- =====================================================
         DOKUMEN
    ====================================================== -->

    <div class="detail-card">

        <div class="detail-card-header">

            <i class="bi bi-file-earmark-pdf"></i>

            <h3>Dokumen Sokongan</h3>

        </div>

        <div class="detail-card-body">

            <div class="document-list">

                <?php
                echo documentLink(
                    $no_kp_pdf,
                    'Salinan MyKad',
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
                    'Buku Suntikan Tifoid',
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
         SEMAKAN ADMIN
    ====================================================== -->

    <div class="review-card">

        <div class="detail-card-header">

            <i class="bi bi-check2-square"></i>

            <h3>Semakan Permohonan</h3>

        </div>

        <div class="review-body">

            <p class="review-description">

                Sila semak maklumat dan dokumen pemohon sebelum menentukan
                status permohonan.

            </p>

            <div class="previous-review">

                <div class="previous-review-item">

                    <div class="previous-review-icon">
                        <i class="bi bi-person-check"></i>
                    </div>

                    <div>

                        <div class="previous-review-label">
                            Diminta Kemaskini Oleh
                        </div>

                        <div class="previous-review-value">

                            <?php echo detailValue($semak_nama); ?>

                            <?php if (!empty($semak_id_staf)): ?>
                                · <?php echo detailValue($semak_id_staf); ?>
                            <?php endif; ?>

                            <?php if (!empty($semak_jabatan)): ?>
                                · <?php echo detailValue($semak_jabatan); ?>
                            <?php endif; ?>

                        </div>

                    </div>

                </div>


                <div class="previous-review-item">

                    <div class="previous-review-icon">
                        <i class="bi bi-calendar-check"></i>
                    </div>

                    <div>

                        <div class="previous-review-label">
                            Tarikh Permintaan Kemaskini
                        </div>

                        <div class="previous-review-value">
                            <?php echo detailValue($tarikh_semakan); ?>
                        </div>

                    </div>
                </div>

                <div class="review-actions">


                    <!-- DILULUSKAN -->

                    <form
                        method="POST"
                        action="kemaskini_action.php"
                        class="review-form"
                        onsubmit="return submitApproval(this);">

                        <input
                            type="hidden"
                            name="id"
                            value="<?php echo (int)$id; ?>">

                        <input
                            type="hidden"
                            name="status"
                            value="Diluluskan">

                        <input
                            type="hidden"
                            name="email_content"
                            value="">

                        <button
                            type="submit"
                            class="review-btn approve">

                            <i class="bi bi-check-circle"></i>

                            Diluluskan

                        </button>

                    </form>


                    <!-- PERLU KEMASKINI -->

                    <form
                        method="POST"
                        action="kemaskini_action.php"
                        class="review-form"
                        onsubmit="return submitWithReason(
        this,
        'Adakah anda pasti mahu menetapkan status Perlu Kemaskini bagi permohonan ini?',
        'Masukkan perkara yang perlu dikemaskini:'
    );">

                        <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
                        <input type="hidden" name="status" value="Perlu Kemaskini">
                        <input type="hidden" name="catatan" value="">

                        <button type="submit" class="review-btn update">
                            <i class="bi bi-pencil-square"></i>
                            Perlu Kemaskini
                        </button>

                    </form>


                    <!-- DITOLAK -->

                    <form
                        method="POST"
                        action="kemaskini_action.php"
                        class="review-form"
                        onsubmit="return submitWithReason(
        this,
        'Adakah anda pasti mahu menolak permohonan ini?',
        'Masukkan sebab permohonan tidak diluluskan:'
    );">

                        <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
                        <input type="hidden" name="status" value="Ditolak">
                        <input type="hidden" name="catatan" value="">

                        <button type="submit" class="review-btn reject">
                            <i class="bi bi-x-circle"></i>
                            Ditolak
                        </button>

                    </form>


                </div>

            </div>

        </div>


    </div>

    <script>
        function submitWithReason(form, confirmMessage, reasonMessage) {

            if (!confirm(confirmMessage)) {
                return false;
            }

            const reason = prompt(reasonMessage);

            if (reason === null) {
                return false;
            }

            if (reason.trim() === '') {
                alert('Sila masukkan sebab atau catatan.');
                return false;
            }

            form.querySelector('input[name="catatan"]').value = reason.trim();

            return true;
        }

        function submitApproval(form) {

            if (!confirm(
                    'Adakah anda pasti mahu meluluskan permohonan ini?'
                )) {
                return false;
            }

            const emailContent = prompt(
                'Sila isi email content / remark untuk dihantar kepada pemohon.\n\n' +
                'Contoh: Sila hadir ke MPM pada 10 Oktober 2026 untuk pengesahan permohonan. Sila bawa dokumen asal.');

            if (emailContent === null) {
                return false;
            }

            if (emailContent.trim() === '') {

                alert(
                    'Sila isi email content / remark.'
                );

                return false;
            }

            form.querySelector(
                'input[name="email_content"]'
            ).value = emailContent.trim();

            return true;
        }


        function submitWithReason(form, confirmMessage, reasonMessage) {

            if (!confirm(confirmMessage)) {
                return false;
            }

            const reason = prompt(reasonMessage);

            if (reason === null) {
                return false;
            }

            if (reason.trim() === '') {

                alert(
                    'Sila masukkan sebab atau catatan.'
                );

                return false;
            }

            form.querySelector(
                'input[name="catatan"]'
            ).value = reason.trim();

            return true;
        }
    </script>