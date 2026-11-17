<?php
/**
 * MODUL SEMAKAN PERMOHONAN (Senarai & Butiran Semakan)
 * Sistem Bazar Ramadan MPM
 */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0 || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status']))) {
    // =========================================================
    // PAPARAN BUTIRAN & TINDAKAN SEMAKAN
    // =========================================================
?>
<?php
/* =========================================================
   HANDLE SEMAK ACTION (POST)
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status'])) {
    require_once __DIR__ . '/../api/email_function.php';

    $post_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status = trim($_POST['status'] ?? '');
    $catatan = trim($_POST['catatan'] ?? '');
    $email_content = trim($_POST['email_content'] ?? '');
    $disemak_oleh = trim($_SESSION['user_staf'] ?? '');

    if ($post_id <= 0 || empty($disemak_oleh)) {
        header('Location: dashboard.php?page=semak&error=invalid');
        exit();
    }

    $allowedStatus = ['Diluluskan', 'Perlu Kemaskini', 'Ditolak'];
    if (!in_array($status, $allowedStatus, true)) {
        header('Location: dashboard.php?page=semak&error=status');
        exit();
    }

    if (($status === 'Perlu Kemaskini' || $status === 'Ditolak') && $catatan === '') {
        header('Location: dashboard.php?page=semak_detail&id=' . $post_id . '&error=catatan');
        exit();
    }

    if ($status === 'Diluluskan' && $email_content === '') {
        header('Location: dashboard.php?page=semak_detail&id=' . $post_id . '&error=email_content');
        exit();
    }

    $chkSql = "SELECT id, gmail, username, nama_penuh, status FROM permohonan_bazar WHERE id = ? LIMIT 1";
    $chkStmt = mysqli_prepare($conn, $chkSql);
    mysqli_stmt_bind_param($chkStmt, 'i', $post_id);
    mysqli_stmt_execute($chkStmt);
    $permohonanRow = mysqli_fetch_assoc(mysqli_stmt_get_result($chkStmt));
    mysqli_stmt_close($chkStmt);

    if (!$permohonanRow) {
        header('Location: dashboard.php?page=semak&error=notfound');
        exit();
    }

    mysqli_begin_transaction($conn);
    try {
        if ($status === 'Diluluskan') {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = NULL, email_content = ?, sebab_ditolak = NULL WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $email_content, $post_id);
        } elseif ($status === 'Perlu Kemaskini') {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = ?, sebab_ditolak = NULL WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $catatan, $post_id);
        } else {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = NULL, sebab_ditolak = ? WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $catatan, $post_id);
        }

        if (!mysqli_stmt_execute($upStmt)) {
            mysqli_stmt_close($upStmt);
            throw new Exception('Status permohonan gagal dikemaskini.');
        }
        mysqli_stmt_close($upStmt);
        mysqli_commit($conn);

        sendPermohonanEmail(
            $permohonanRow['gmail'],
            $permohonanRow['nama_penuh'],
            $status,
            $catatan,
            $email_content
        );

        header('Location: dashboard.php?page=semak_detail&id=' . $post_id . '&updated=1');
        exit();
    } catch (Exception $e) {
        mysqli_rollback($conn);
        die('Ralat: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}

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
        id,
        gmail,
        username,
        ssm_pdf,
        buku_suntikan_tifoid_pdf,
        sijil_pengendali_makanan_pdf,
        nama_penuh,
        no_kp,
        no_kp_pdf,
        alamat,
        no_telefon,
        tarikh_suntikan,
        lokasi_bazar,
        kategori_jualan,
        jenis_kategori_jualan,
        pengakuan,
        status,
        created_at
    FROM permohonan_bazar
    WHERE id = ?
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
$no_kp = $permohonan['no_kp'] ?? '';
$gmail = $permohonan['gmail'] ?? '';
$username = $permohonan['username'] ?? '';
$no_telefon = $permohonan['no_telefon'] ?? '';
$tarikh_suntikan = $permohonan['tarikh_suntikan'] ?? '';
$alamat = $permohonan['alamat'] ?? '';

$lokasi_bazar = $permohonan['lokasi_bazar'] ?? '';
$kategori_jualan = $permohonan['kategori_jualan'] ?? '';
$jenis_kategori_jualan = $permohonan['jenis_kategori_jualan'] ?? '';

$created_at = $permohonan['created_at'] ?? '';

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
                <span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ' (Tiada)</span>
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
        '../uploads/permohonan/' .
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
</style>
<div class="detail-page">


    <!-- =====================================================
         TOP
    ====================================================== -->

    <div class="detail-top">

        <div>

            <a
                href="dashboard.php?page=semak"
                class="detail-back">

                <i class="bi bi-arrow-left"></i>

                Kembali ke Senarai Permohonan

            </a>

        </div>

        <div class="detail-title-area">

            <h2>Butiran Permohonan</h2>

            <p>
                No. Rujukan: BZ/<?php echo date('y'); ?>/<?php echo str_pad((int)$permohonan['id'], 4, '0', STR_PAD_LEFT); ?> </p>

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
            window.location.href = 'dashboard.php?page=semak';
        </script>

    <?php endif; ?>


    <?php if (isset($_GET['error'])): ?>

        <script>
            const errorType = <?php echo json_encode($_GET['error']); ?>;

            switch (errorType) {

                case 'catatan':

                    alert(
                        'Sila masukkan sebab atau catatan.'
                    );

                    break;


                case 'email_content':

                    alert(
                        'Sila isi email content / remark.\n\n' +
                        'Contoh: Sila hadir ke Majlis Perbandaran Muar (MPM) pada 10 Oktober 2026, jam 9.00 pagi hingga 12.00 tengah hari bagi urusan pengesahan dan pengambilan dokumen berkaitan permohonan Bazar Ramadan. Sila membawa dokumen asal untuk tujuan pengesahan.'
                    );

                    break;


                case 'system':

                    alert(
                        'Ralat sistem.\n\n' +
                        'Status permohonan tidak dapat dikemaskini.'
                    );

                    break;


                default:

                    alert(
                        'Permohonan tidak dapat diproses.'
                    );

                    break;
            }
        </script>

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
                        No. Kad Pengenalan
                    </div>

                    <div class="info-value">
                        <?php echo detailValue($no_kp); ?>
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
                        Tarikh Suntikan Tifoid
                    </div>

                    <div class="info-value">
                        <?php echo !empty($tarikh_suntikan) ? date('d/m/Y', strtotime($tarikh_suntikan)) : '-'; ?>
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


            <div class="review-actions">


                <!-- DILULUSKAN -->

                <!-- DILULUSKAN -->

                <form
                    method="POST"
                    action="dashboard.php?page=semak_detail&id=<?= $id ?>"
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
                    action="dashboard.php?page=semak_detail&id=<?= $id ?>"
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
                    action="dashboard.php?page=semak_detail&id=<?= $id ?>"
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

        /* =====================================================
           CONFIRM APPROVAL
        ===================================================== */

        if (!confirm(
                'Adakah anda pasti mahu meluluskan permohonan ini?'
            )) {
            return false;
        }


        /* =====================================================
           GET EMAIL CONTENT / REMARK
        ===================================================== */

        const emailContent = prompt(
            'Sila isi email content / remark untuk dihantar kepada pemohon:'
        );


        /* =====================================================
           CANCEL
        ===================================================== */

        if (emailContent === null) {
            return false;
        }


        /* =====================================================
           EMPTY CHECK
        ===================================================== */

        if (emailContent.trim() === '') {

            alert(
                'Sila isi email content / remark.'
            );

            return false;
        }


        /* =====================================================
           SET EMAIL CONTENT
        ===================================================== */

        form.querySelector(
            'input[name="email_content"]'
        ).value = emailContent.trim();


        return true;
    }
</script>
?>
<?php
} else {
    // =========================================================
    // PAPARAN SENARAI SEMAKAN PERMOHONAN
    // =========================================================
?>
<?php
/* =========================================================
   SEARCH & FILTER
========================================================= */

$cari = trim($_GET['cari'] ?? '');
$status_filter = $_GET['status'] ?? '';
$lokasi_filter = $_GET['lokasi'] ?? '';
$kategori_filter = $_GET['kategori'] ?? '';


/* =========================================================
   GET LOKASI
========================================================= */

$lokasi_list = [];

$sql_lokasi = "
    SELECT DISTINCT lokasi_bazar
    FROM permohonan_bazar
    WHERE lokasi_bazar IS NOT NULL
    AND lokasi_bazar != ''
    ORDER BY lokasi_bazar ASC
";

$result_lokasi = $conn->query($sql_lokasi);

if ($result_lokasi) {

    while ($row_lokasi = $result_lokasi->fetch_assoc()) {

        $lokasi_list[] = $row_lokasi['lokasi_bazar'];
    }
}


/* =========================================================
   GET KATEGORI
========================================================= */

$kategori_list = [];

$sql_kategori = "
    SELECT DISTINCT kategori_jualan
    FROM permohonan_bazar
    WHERE kategori_jualan IS NOT NULL
    AND kategori_jualan != ''
    ORDER BY kategori_jualan ASC
";

$result_kategori = $conn->query($sql_kategori);

if ($result_kategori) {

    while ($row_kategori = $result_kategori->fetch_assoc()) {

        $kategori_list[] = $row_kategori['kategori_jualan'];
    }
}


/* =========================================================
   BUILD QUERY
========================================================= */

$sql = "
    SELECT
        id,
        nama_penuh,
        no_telefon,
        lokasi_bazar,
        kategori_jualan,
        jenis_kategori_jualan,
        status,
        created_at
    FROM permohonan_bazar
    WHERE status = 'Menunggu Semakan'


";

$params = [];
$types = "";


/* =========================================================
   SEARCH
========================================================= */

if ($cari !== '') {

    $sql .= "
        AND (
            nama_penuh LIKE ?
            OR no_telefon LIKE ?
        )
    ";

    $search_value = "%" . $cari . "%";

    $params[] = $search_value;
    $params[] = $search_value;

    $types .= "ss";
}


/* =========================================================
   STATUS FILTER
========================================================= */

if ($status_filter !== '') {

    $sql .= " AND status = ? ";

    $params[] = $status_filter;

    $types .= "s";
}


/* =========================================================
   LOKASI FILTER
========================================================= */

if ($lokasi_filter !== '') {

    $sql .= " AND lokasi_bazar = ? ";

    $params[] = $lokasi_filter;

    $types .= "s";
}


/* =========================================================
   KATEGORI FILTER
========================================================= */

if ($kategori_filter !== '') {

    $sql .= " AND kategori_jualan = ? ";

    $params[] = $kategori_filter;

    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY created_at DESC
";


/* =========================================================
   EXECUTE
========================================================= */

$stmt = $conn->prepare($sql);

if (!empty($params)) {

    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();


/* =========================================================
   STATUS BADGE
========================================================= */

function badgeStatus($status)
{

    if ($status === 'Menunggu Semakan') {

        return '<span class="status-badge status-menunggu">
                    Menunggu Semakan
                </span>';
    }

    if ($status === 'Perlu Kemaskini') {

        return '<span class="status-badge status-kemaskini">
                    Perlu Kemaskini
                </span>';
    }

    if ($status === 'Diluluskan') {

        return '<span class="status-badge status-diluluskan">
                    Diluluskan
                </span>';
    }

    if ($status === 'Ditolak') {

        return '<span class="status-badge status-ditolak">
                    Ditolak
                </span>';
    }

    return '<span class="status-badge">
                ' . htmlspecialchars($status) . '
            </span>';
}

?>

<style>
    /* =========================================================
   SEMAK PERMOHONAN
========================================================= */

    .page-header {
        margin-bottom: 25px;
    }

    .page-header h1 {
        margin: 0;
        font-size: 28px;
        font-weight: 800;
        color: #164e47;
    }

    .page-header p {
        margin: 7px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }


    /* =========================================================
   FILTER CARD
========================================================= */

    .filter-card {
        background: #FFFFFF;
        border: 1px solid #DCE6E4;
        border-radius: 16px;
        padding: 22px;
        margin-bottom: 25px;
    }

    .filter-title {
        margin: 0 0 18px;
        font-size: 15px;
        font-weight: 700;
        color: #263B3A;
    }

    .filter-label {
        display: block;
        margin-bottom: 7px;
        font-size: 12px;
        font-weight: 600;
        color: #536563;
    }

    .filter-input,
    .filter-select {
        width: 100%;
        height: 42px;
        border: 1px solid #DCE6E4;
        border-radius: 9px;
        padding: 0 12px;
        font-size: 13px;
        color: #263B3A;
        background: #FFFFFF;
        outline: none;
    }

    .filter-input:focus,
    .filter-select:focus {
        border-color: #2F8178;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.08);
    }

    .filter-actions {
        display: flex;
        align-items: end;
        gap: 8px;
    }

    .btn-search {
        height: 42px;
        border: none;
        border-radius: 9px;
        padding: 0 18px;
        background: #2F8178;
        color: #FFFFFF;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-search:hover {
        background: #276F68;
    }

    .btn-reset {
        height: 42px;
        border: 1px solid #DCE6E4;
        border-radius: 9px;
        padding: 0 18px;
        background: #FFFFFF;
        color: #536563;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .btn-reset:hover {
        background: #F4F7F7;
        color: #2F8178;
    }


    /* =========================================================
   TABLE CARD
========================================================= */

    .table-card {
        background: #FFFFFF;
        border: 1px solid #DCE6E4;
        border-radius: 16px;
        overflow: hidden;
    }

    .table-header {
        padding: 20px 22px;
        border-bottom: 1px solid #DCE6E4;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
    }

    .table-header h2 {
        margin: 0;
        font-size: 17px;
        font-weight: 700;
        color: #263B3A;
    }

    .total-record {
        font-size: 12px;
        color: #71807E;
    }


    /* =========================================================
   TABLE
========================================================= */

    .table-wrapper {
        width: 100%;
        overflow-x: auto;
    }

    .application-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 850px;
    }

    .application-table th {
        padding: 13px 15px;
        background: #F7FAFA;
        border-bottom: 1px solid #DCE6E4;
        color: #536563;
        font-size: 11px;
        font-weight: 700;
        text-align: left;
        white-space: nowrap;
    }

    .application-table td {
        padding: 15px;
        border-bottom: 1px solid #E8EFEE;
        color: #536563;
        font-size: 13px;
        vertical-align: middle;
    }

    .application-table tbody tr:hover {
        background: #FAFCFC;
    }

    .application-table tbody tr:last-child td {
        border-bottom: none;
    }


    /* =========================================================
   NAME
========================================================= */

    .applicant-name {
        color: #263B3A;
        font-weight: 600;
    }

    .applicant-phone {
        display: block;
        margin-top: 3px;
        color: #8A9694;
        font-size: 11px;
    }


    /* =========================================================
   CATEGORY
========================================================= */

    .category-main {
        color: #263B3A;
        font-weight: 600;
    }

    .category-sub {
        display: block;
        margin-top: 3px;
        color: #71807E;
        font-size: 11px;
    }


    /* =========================================================
   STATUS
========================================================= */

    .status-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .status-menunggu {
        background: #FFF1D6;
        color: #B97900;
    }

    .status-kemaskini {
        background: #E8E4FF;
        color: #6956C7;
    }

    .status-diluluskan {
        background: #DDF5E7;
        color: #219653;
    }

    .status-ditolak {
        background: #F7E5E5;
        color: #A84D4D;
    }


    /* =========================================================
   ACTION
========================================================= */

    .btn-view {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 7px 12px;
        border: 1px solid #DCE6E4;
        border-radius: 8px;
        background: #FFFFFF;
        color: #2F8178;
        text-decoration: none;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
    }

    .btn-view:hover {
        background: #E2F0EE;
        border-color: #B9D4D0;
        color: #2F8178;
    }


    /* =========================================================
   EMPTY
========================================================= */

    .empty-state {
        padding: 55px 20px;
        text-align: center;
    }

    .empty-icon {
        width: 55px;
        height: 55px;
        margin: 0 auto 15px;
        border-radius: 14px;
        background: #E8F0EF;
        color: #2F8178;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
    }

    .empty-state h3 {
        margin: 0;
        font-size: 15px;
        color: #263B3A;
    }

    .empty-state p {
        margin: 6px 0 0;
        font-size: 12px;
        color: #71807E;
    }


    /* =========================================================
   RESPONSIVE
========================================================= */

    @media (max-width: 768px) {

        .filter-card {
            padding: 18px;
        }

        .filter-actions {
            margin-top: 5px;
        }

        .table-header {
            align-items: flex-start;
            flex-direction: column;
        }

    }
</style>


<!-- =========================================================
     PAGE HEADER
========================================================= -->

<section class="page-header">

    <h1>
        Semak Permohonan
    </h1>

    <p>
        Semak dan urus permohonan Bazar Ramadan yang telah dihantar oleh pemohon.
    </p>

</section>


<!-- =========================================================
     FILTER
========================================================= -->

<div class="filter-card">

    <div class="filter-title">
        Carian & Tapisan
    </div>

    <form
        method="GET"
        action="dashboard.php">

        <input
            type="hidden"
            name="page"
            value="semak">

        <div class="row g-3">

            <!-- Search -->

            <div class="col-12 col-lg-4">

                <label class="filter-label">
                    Cari Pemohon
                </label>

                <input
                    type="text"
                    name="cari"
                    class="filter-input"
                    placeholder="Nama pemohon / no. telefon"
                    value="<?php echo htmlspecialchars($cari); ?>">

            </div>


            <!-- Status -->

            <div class="col-12 col-md-4 col-lg-2">

                <label class="filter-label">
                    Status
                </label>

                <select
                    name="status"
                    class="filter-select">

                    <option value="">
                        Semua Status
                    </option>

                    <option
                        value="Menunggu Semakan"
                        <?php echo $status_filter === 'Menunggu Semakan' ? 'selected' : ''; ?>>
                        Menunggu Semakan
                    </option>

                    <option
                        value="Perlu Kemaskini"
                        <?php echo $status_filter === 'Perlu Kemaskini' ? 'selected' : ''; ?>>
                        Perlu Kemaskini
                    </option>

                    <option
                        value="Diluluskan"
                        <?php echo $status_filter === 'Diluluskan' ? 'selected' : ''; ?>>
                        Diluluskan
                    </option>

                    <option
                        value="Ditolak"
                        <?php echo $status_filter === 'Ditolak' ? 'selected' : ''; ?>>
                        Ditolak
                    </option>

                </select>

            </div>


            <!-- Lokasi -->

            <div class="col-12 col-md-4 col-lg-2">

                <label class="filter-label">
                    Lokasi Bazar
                </label>

                <select
                    name="lokasi"
                    class="filter-select">

                    <option value="">
                        Semua Lokasi
                    </option>

                    <?php foreach ($lokasi_list as $lokasi): ?>

                        <option
                            value="<?php echo htmlspecialchars($lokasi); ?>"
                            <?php echo $lokasi_filter === $lokasi ? 'selected' : ''; ?>>

                            <?php echo htmlspecialchars($lokasi); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Kategori -->

            <div class="col-12 col-md-4 col-lg-2">

                <label class="filter-label">
                    Kategori
                </label>

                <select
                    name="kategori"
                    class="filter-select">

                    <option value="">
                        Semua Kategori
                    </option>

                    <?php foreach ($kategori_list as $kategori): ?>

                        <option
                            value="<?php echo htmlspecialchars($kategori); ?>"
                            <?php echo $kategori_filter === $kategori ? 'selected' : ''; ?>>

                            <?php echo htmlspecialchars($kategori); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Buttons -->

            <div class="col-12 col-lg-2">

                <div class="filter-actions">

                    <button
                        type="submit"
                        class="btn-search">

                        <i class="bi bi-search"></i>
                        Cari

                    </button>

                    <a
                        href="dashboard.php?page=semak"
                        class="btn-reset">

                        Reset

                    </a>

                </div>

            </div>

        </div>

    </form>

</div>


<!-- =========================================================
     APPLICATION TABLE
========================================================= -->

<div class="table-card">

    <div class="table-header">

        <h2>
            Senarai Permohonan
        </h2>

        <span class="total-record">

            <?php echo $result->num_rows; ?>
            rekod

        </span>

    </div>


    <?php if ($result->num_rows > 0): ?>

        <div class="table-wrapper">

            <table class="application-table">

                <thead>

                    <tr>

                        <th>
                            Bil.
                        </th>

                        <th>
                            Pemohon
                        </th>

                        <th>
                            Lokasi Bazar
                        </th>

                        <th>
                            Kategori Jualan
                        </th>

                        <th>
                            Tarikh Hantar
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Tindakan
                        </th>

                    </tr>

                </thead>

                <tbody>

                    <?php

                    $bil = 1;

                    while ($row = $result->fetch_assoc()):

                    ?>

                        <tr>

                            <!-- Bil -->

                            <td>
                                <?php echo $bil++; ?>
                            </td>


                            <!-- Pemohon -->

                            <td>

                                <div class="applicant-name">

                                    <?php
                                    echo htmlspecialchars(
                                        $row['nama_penuh']
                                    );
                                    ?>

                                </div>

                                <span class="applicant-phone">

                                    <?php
                                    echo htmlspecialchars(
                                        $row['no_telefon']
                                    );
                                    ?>

                                </span>

                            </td>


                            <!-- Lokasi -->

                            <td>

                                <?php
                                echo htmlspecialchars(
                                    $row['lokasi_bazar']
                                );
                                ?>

                            </td>


                            <!-- Kategori -->

                            <td>

                                <span class="category-main">

                                    <?php
                                    echo htmlspecialchars(
                                        $row['kategori_jualan']
                                    );
                                    ?>

                                </span>

                                <?php if (!empty($row['jenis_kategori_jualan'])): ?>

                                    <span class="category-sub">

                                        <?php
                                        echo htmlspecialchars(
                                            $row['jenis_kategori_jualan']
                                        );
                                        ?>

                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- Tarikh -->

                            <td>

                                <?php

                                echo date(
                                    'd/m/Y H:i',
                                    strtotime($row['created_at'])
                                );

                                ?>

                            </td>


                            <!-- Status -->

                            <td>

                                <?php
                                echo badgeStatus(
                                    $row['status']
                                );
                                ?>

                            </td>


                            <!-- Action -->

                            <td>

                                <a
                                    href="dashboard.php?page=semak_detail&id=<?php echo (int)$row['id']; ?>"
                                    class="btn-view">

                                    <i class="bi bi-eye"></i>

                                    Lihat

                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <div class="empty-icon">

                <i class="bi bi-file-earmark-text"></i>

            </div>

            <h3>
                Tiada Permohonan
            </h3>

            <p>
                Tiada permohonan yang sepadan dengan carian atau tapisan anda.
            </p>

        </div>

    <?php endif; ?>

</div>


<?php

$stmt->close();

?>
?>
<?php
}
