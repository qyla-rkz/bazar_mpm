<?php
/**
 * MODUL KEMASKINI PERMOHONAN (Senarai & Butiran Status Kemaskini)
 * Sistem Bazar Ramadan MPM
 */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    // =========================================================
    // PAPARAN BUTIRAN KEMASKINI
    // =========================================================
?>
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
        pb.gambar_pemohon,
        pb.ssm_pdf, 
        pb.buku_suntikan_tifoid_pdf, 
        pb.sijil_pengendali_makanan_pdf, 
        pb.nama_penuh, 
        pb.no_kp_pdf, 
        pb.alamat, 
        pb.no_telefon, 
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
$pilihan_petak = $permohonan['pilihan_petak'] ?? '1 Petak';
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
$gambar_pemohon = $permohonan['gambar_pemohon'] ?? '';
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
                href="dashboard.php?page=a.kemaskini"
                class="detail-back">

                <i class="bi bi-arrow-left"></i>

                Kembali ke Senarai Kemaskini

            </a>

        </div>

        <div class="detail-title-area">

            <h2>Butiran Permohonan</h2>

            <p>
                No. Rujukan: <?php echo htmlspecialchars(formatNoRujukan($permohonan)); ?>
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

            window.location.href = 'dashboard.php?page=a.kemaskini';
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

            <?php
            $safeUsername = preg_replace('/[^A-Za-z0-9_\-]/', '_', $username);
            $photoUrl = '';
            if (!empty($gambar_pemohon)) {
                $photoPath = __DIR__ . '/../uploads/permohonan/' . $safeUsername . '/' . basename($gambar_pemohon);
                if (file_exists($photoPath)) {
                    $photoUrl = '../uploads/permohonan/' . $safeUsername . '/' . basename($gambar_pemohon);
                } else {
                    $photoUrl = '../' . ltrim($gambar_pemohon, '/');
                }
            }
            ?>
            <?php if (!empty($photoUrl)): ?>
                <div class="applicant-photo-card mb-4 p-3 bg-light rounded-3 border d-flex align-items-center gap-3">
                    <div style="width: 85px; height: 110px; border-radius: 8px; overflow: hidden; border: 2px solid #0d9488; flex-shrink: 0; background: #e2e8f0; display:flex; align-items:center; justify-content:center;">
                        <img src="<?php echo htmlspecialchars($photoUrl); ?>" alt="Gambar Pemohon" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div>
                        <div class="badge bg-success-subtle text-success border border-success-subtle mb-1">Gambar Pemohon</div>
                        <div class="fw-bold text-dark mt-1" style="font-size:1.05rem;"><?php echo htmlspecialchars($nama_penuh); ?></div>
                        <div class="text-muted small">Username: <strong><?php echo htmlspecialchars($username); ?></strong></div>
                        <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" class="btn btn-sm btn-outline-success mt-2" style="font-size:0.75rem; border-radius:6px;">
                            <i class="bi bi-arrows-fullscreen me-1"></i> Buka Gambar Penuh
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning py-2 px-3 my-2 small d-flex align-items-center gap-2" style="border-radius:8px;">
                    <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                    <span>Tiada gambar pemohon dimuat naik bagi permohonan ini.</span>
                </div>
            <?php endif; ?>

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
                        Pilihan Petak
                    </div>

                    <div class="info-value">
                        <span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1" style="font-size: 0.85rem;">
                            <?php echo detailValue($pilihan_petak); ?>
                        </span>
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
                if (!empty($gambar_pemohon)) {
                    echo documentLink(
                        $gambar_pemohon,
                        'Gambar Pemohon',
                        $username
                    );
                }
                ?>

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

                <?php if ($status === 'Diluluskan' || $status === 'Ditolak'): ?>
                    <div style="background: #f8fafc; border: 2px dashed <?php echo ($status === 'Diluluskan' ? '#10b981' : '#ef4444'); ?>; border-radius: 12px; padding: 20px; text-align: center; margin-top: 15px;">
                        <div style="display: inline-flex; align-items: center; justify-content: center; width: 50px; height: 50px; border-radius: 50%; background: <?php echo ($status === 'Diluluskan' ? '#dcfce7' : '#fee2e2'); ?>; color: <?php echo ($status === 'Diluluskan' ? '#166534' : '#991b1b'); ?>; margin-bottom: 12px; font-size: 1.5rem;">
                            <i class="bi <?php echo ($status === 'Diluluskan' ? 'bi-check-circle-fill' : 'bi-x-circle-fill'); ?>"></i>
                        </div>
                        <h4 style="margin: 0 0 6px 0; font-size: 1.1rem; font-weight: 700; color: #1e293b;">
                            Status Permohonan Telah Dimuktamadkan: <?php echo badgeStatusKemaskini($status); ?>
                        </h4>
                        <p style="margin: 0; font-size: 0.9rem; color: #64748b;">
                            Permohonan ini telah dimuktamadkan dan <strong>tidak boleh diedit semula</strong>.
                        </p>
                        <?php if (!empty($disemak_oleh)): ?>
                            <div style="margin-top: 10px; font-size: 0.85rem; color: #475569;">
                                Disemak oleh: <strong><?php echo htmlspecialchars($semak_nama ?: $disemak_oleh); ?></strong>
                                <?php if (!empty($tarikh_semakan)): ?>
                                    pada <?php echo date('d/m/Y H:i A', strtotime($tarikh_semakan)); ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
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
                <?php endif; ?>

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
<?php
} else {
    // =========================================================
    // PAPARAN SENARAI PERMOHONAN KEMASKINI
    // =========================================================
?>
<?php
/* =========================================================
   SEARCH & FILTER
========================================================= */

$cari = trim($_GET['cari'] ?? '');
$lokasi_filter = $_GET['lokasi'] ?? '';
$kategori_filter = $_GET['kategori'] ?? '';


/* =========================================================
   GET LOKASI
========================================================= */

$lokasi_list = [];

$sql_lokasi = "
    SELECT DISTINCT lokasi_bazar
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
    AND lokasi_bazar IS NOT NULL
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

$default_kategori = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
$kategori_list = $default_kategori;

$sql_kategori = "
    SELECT DISTINCT kategori_jualan
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
    AND kategori_jualan IS NOT NULL
    AND kategori_jualan != ''
    ORDER BY kategori_jualan ASC
";

$result_kategori = $conn->query($sql_kategori);

if ($result_kategori) {

    while ($row_kategori = $result_kategori->fetch_assoc()) {
        $val = trim($row_kategori['kategori_jualan']);
        if (!empty($val) && !in_array($val, $kategori_list)) {
            $kategori_list[] = $val;
        }
    }
}


/* =========================================================
   BUILD QUERY
   ONLY STATUS = KEMASKINI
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
        created_at,
        tarikh_kemaskini,
        catatan_kemaskini,
        disemak_oleh
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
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
   LOKASI FILTER
========================================================= */

if ($lokasi_filter !== '') {

    $sql .= "
        AND lokasi_bazar = ?
    ";

    $params[] = $lokasi_filter;

    $types .= "s";
}


/* =========================================================
   KATEGORI FILTER
========================================================= */

if ($kategori_filter !== '') {

    $sql .= "
        AND kategori_jualan = ?
    ";

    $params[] = $kategori_filter;

    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY
        tarikh_kemaskini DESC,
        created_at DESC
";


/* =========================================================
   EXECUTE
========================================================= */

$stmt = $conn->prepare($sql);

if (!$stmt) {

    die("Database error: " .
        htmlspecialchars($conn->error));
}


if (!empty($params)) {

    $stmt->bind_param(
        $types,
        ...$params
    );
}


$stmt->execute();

$result = $stmt->get_result();


/* =========================================================
   FORMAT DATE
========================================================= */

function formatTarikh($date)
{

    if (
        empty($date) ||
        $date === '0000-00-00 00:00:00'
    ) {

        return '-';
    }


    return date(
        'd/m/Y H:i',
        strtotime($date)
    );
}


/* =========================================================
   STATUS BADGE
========================================================= */

function badgeStatusKemaskini($status)
{

    if ($status === 'Kemaskini') {

        return '
            <span class="status-badge status-kemaskini">
                <i class="bi bi-pencil-square"></i>
                Kemaskini
            </span>
        ';
    }


    return '
        <span class="status-badge">
            ' .
        htmlspecialchars($status)
        . '
        </span>
    ';
}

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
           PAGE HEADER
        ================================================= */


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
            min-width: 1150px;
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
   DATE
========================================================= */

        .date-main {
            color: #263B3A;
            font-weight: 600;
            white-space: nowrap;
        }

        .date-label {
            display: block;
            margin-top: 3px;
            color: #8A9694;
            font-size: 10px;
        }


        /* =========================================================
   CATATAN KEMASKINI
========================================================= */

        .catatan-cell {
            width: 300px;
            min-width: 280px;
            max-width: 350px;
        }

        .catatan-box {
            padding: 10px 12px;
            background: #FFF8E8;
            border: 1px solid #F0DFC0;
            border-left: 3px solid #D99A25;
            border-radius: 8px;
            color: #5F5138;
            font-size: 12px;
            line-height: 1.55;
            white-space: normal;
            word-break: break-word;
        }

        .catatan-title {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 5px;
            color: #9A6A13;
            font-size: 11px;
            font-weight: 700;
        }

        .catatan-empty {
            color: #A0AAA8;
            font-size: 12px;
            font-style: italic;
        }


        /* =========================================================
   DISEMAK OLEH
========================================================= */

        .disemak-oleh {
            color: #263B3A;
            font-size: 12px;
            font-weight: 600;
        }

        .disemak-label {
            display: block;
            margin-top: 3px;
            color: #8A9694;
            font-size: 10px;
        }


        /* =========================================================
   STATUS
========================================================= */

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-kemaskini {
            background: #E8E4FF;
            color: #6956C7;
        }


        /* =========================================================
   ACTION
========================================================= */

        .btn-view {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 13px;
            border: 1px solid #B9D4D0;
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
            border-color: #2F8178;
            color: #276F68;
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

        <h2>
            Permohonan Kemaskini
        </h2>

        <p>
            Semak semula permohonan yang telah dikemaskini oleh pemohon.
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
                value="a.kemaskini">


            <div class="row g-3">


                <!-- SEARCH -->

                <div class="col-12 col-lg-5">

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


                <!-- LOKASI -->

                <div class="col-12 col-md-6 col-lg-3">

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
                                <?php
                                echo $lokasi_filter === $lokasi
                                    ? 'selected'
                                    : '';
                                ?>>

                                <?php
                                echo htmlspecialchars($lokasi);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- KATEGORI -->

                <div class="col-12 col-md-6 col-lg-2">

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
                                <?php
                                echo $kategori_filter === $kategori
                                    ? 'selected'
                                    : '';
                                ?>>

                                <?php
                                echo htmlspecialchars($kategori);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- BUTTONS -->

                <div class="col-12 col-lg-2">

                    <div class="filter-actions">

                        <button
                            type="submit"
                            class="btn-search">

                            <i class="bi bi-search"></i>

                            Cari

                        </button>


                        <a
                            href="dashboard.php?page=a.kemaskini"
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
                Senarai Permohonan Kemaskini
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
                                Tarikh Hantar Kemaskini
                            </th>

                            <th>
                                Catatan Kemaskini
                            </th>

                            <th>
                                Disemak Oleh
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

                        while (
                            $row = $result->fetch_assoc()
                        ):

                        ?>


                            <tr>


                                <!-- BIL -->

                                <td>

                                    <?php
                                    echo $bil++;
                                    ?>

                                </td>


                                <!-- PEMOHON -->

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


                                <!-- LOKASI -->

                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row['lokasi_bazar']
                                    );

                                    ?>

                                </td>


                                <!-- KATEGORI -->

                                <td>

                                    <span class="category-main">

                                        <?php

                                        echo htmlspecialchars(
                                            $row['kategori_jualan']
                                        );

                                        ?>

                                    </span>


                                    <?php

                                    if (
                                        !empty($row['jenis_kategori_jualan'])
                                    ):

                                    ?>

                                        <span class="category-sub">

                                            <?php

                                            echo htmlspecialchars(
                                                $row['jenis_kategori_jualan']
                                            );

                                            ?>

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- TARIKH HANTAR KEMASKINI -->

                                <td>

                                    <div class="date-main">

                                        <?php

                                        echo formatTarikh(
                                            $row['tarikh_kemaskini']
                                        );

                                        ?>

                                    </div>


                                    <span class="date-label">

                                        Hantar Kemaskini

                                    </span>

                                </td>


                                <!-- CATATAN KEMASKINI -->

                                <td class="catatan-cell">

                                    <?php

                                    if (
                                        !empty($row['catatan_kemaskini'])
                                    ):

                                    ?>

                                        <div class="catatan-box">

                                            <div class="catatan-title">

                                                <i class="bi bi-exclamation-circle"></i>

                                                Sebab Kemaskini

                                            </div>


                                            <?php

                                            echo nl2br(
                                                htmlspecialchars(
                                                    $row['catatan_kemaskini']
                                                )
                                            );

                                            ?>

                                        </div>

                                    <?php else: ?>

                                        <span class="catatan-empty">

                                            Tiada catatan kemaskini

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- DISEMAK OLEH -->

                                <td>

                                    <?php

                                    if (
                                        !empty($row['disemak_oleh'])
                                    ):

                                    ?>

                                        <div class="disemak-oleh">

                                            <?php

                                            echo htmlspecialchars(
                                                $row['disemak_oleh']
                                            );

                                            ?>

                                        </div>


                                        <span class="disemak-label">

                                            Admin

                                        </span>

                                    <?php else: ?>

                                        <span class="catatan-empty">

                                            -

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <?php

                                    echo badgeStatusKemaskini(
                                        $row['status']
                                    );

                                    ?>

                                </td>


                                <!-- ACTION -->

                                <td>

                                    <a
                                        href="dashboard.php?page=a.kemaskini_detail&id=<?php echo (int)$row['id']; ?>&from=kemaskini"
                                        class="btn-view">

                                        <i class="bi bi-arrow-repeat"></i>

                                        Semak Semula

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

                    <i class="bi bi-check2-circle"></i>

                </div>


                <h3>
                    Tiada Permohonan Kemaskini
                </h3>


                <p>
                    Tiada permohonan yang menunggu semakan semula.
                </p>


            </div>


        <?php endif; ?>


    </div>


    <?php

    $stmt->close();

}
?>
