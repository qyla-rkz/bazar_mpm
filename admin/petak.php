<?php
/*
|--------------------------------------------------------------------------
| PENGURUS PETAK - MPM BAZAR RAMADAN
|--------------------------------------------------------------------------
| Database : Bazar Ramadan
| Connection: mysqli ($conn)
| Admin session: user_staf
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../api/config.php';

/* =========================================================
   SEMAK ADMIN LOGIN
========================================================= */

if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}
if (empty($_SESSION['user_staf']) && !empty($_SESSION['user_id'])) {
    $sStmt = $conn->prepare("SELECT id_staf, nama, peranan FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($sStmt) {
        $sStmt->bind_param("i", $_SESSION['user_id']);
        $sStmt->execute();
        $sRes = $sStmt->get_result();
        if ($sRow = $sRes->fetch_assoc()) {
            $_SESSION['user_staf'] = $sRow['id_staf'];
            $_SESSION['id_staf'] = $sRow['id_staf'];
            if (empty($_SESSION['user_nama'])) $_SESSION['user_nama'] = $sRow['nama'];
            if (empty($_SESSION['user_peranan'])) $_SESSION['user_peranan'] = $sRow['peranan'];
        }
        $sStmt->close();
    }
}
if (empty($_SESSION['user_staf']) && empty($_SESSION['user_id'])) {
    header('Location: ../login_administrator.php');
    exit('Akses tidak dibenarkan. Sila log masuk sebagai staf.');
}

/* =========================================================
   HELPER
========================================================= */

if (!function_exists('petak_h')) {
    function petak_h($value)
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$successMessage = '';
$errorMessage = '';

$currentYear = (int) date('Y');

$selectedYear = isset($_GET['tahun'])
    ? (int) $_GET['tahun']
    : $currentYear;

if ($selectedYear < 2000 || $selectedYear > 2155) {
    $selectedYear = $currentYear;
}

/* =========================================================
   CHECK DATABASE CONNECTION
========================================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit('Sambungan database tidak ditemui. ' .
        'Sila semak config.php dan nama pemboleh ubah sambungan.');
}

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['petak_csrf'])) {
    $_SESSION['petak_csrf'] = bin2hex(random_bytes(32));
}

/* =========================================================
   HANDLE FORM SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['petak_csrf'], $token)
    ) {
        $errorMessage = 'Permintaan tidak sah. Sila cuba semula.';
    } else {

        $action = $_POST['action'] ?? '';

        try {

            /* =============================================
               1. TAMBAH LOKASI BAHARU
            ============================================= */

            if ($action === 'tambah_lokasi') {

                $namaLokasi = trim(
                    $_POST['nama_lokasi'] ?? ''
                );

                if ($namaLokasi === '') {
                    throw new Exception(
                        'Sila masukkan nama lokasi.'
                    );
                }

                if (mb_strlen($namaLokasi) > 255) {
                    throw new Exception(
                        'Nama lokasi tidak boleh melebihi 255 aksara.'
                    );
                }

                $stmt = $conn->prepare(
                    "INSERT INTO lokasi_bazar
                        (nama_lokasi, bil_petak_mpm, aktif)
                     VALUES (?, 0, 1)"
                );

                $stmt->bind_param('s', $namaLokasi);
                $stmt->execute();
                $stmt->close();

                $successMessage =
                    'Lokasi baharu berjaya ditambah. ' .
                    'Sila tetapkan jumlah petak mengikut tahun.';
            }

            /* =============================================
               2. KEMASKINI NAMA LOKASI
            ============================================= */ elseif ($action === 'kemaskini_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $namaLokasi = trim(
                    $_POST['nama_lokasi'] ?? ''
                );

                if ($lokasiID <= 0 || $namaLokasi === '') {
                    throw new Exception(
                        'Maklumat lokasi tidak lengkap.'
                    );
                }

                if (mb_strlen($namaLokasi) > 255) {
                    throw new Exception(
                        'Nama lokasi tidak boleh melebihi 255 aksara.'
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE lokasi_bazar
                     SET nama_lokasi = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'si',
                    $namaLokasi,
                    $lokasiID
                );

                $stmt->execute();

                if ($stmt->affected_rows < 0) {
                    throw new Exception(
                        'Gagal mengemaskini lokasi.'
                    );
                }

                $stmt->close();

                $successMessage =
                    'Nama lokasi berjaya dikemaskini.';
            }

            /* =============================================
               3. PADAM / DELETE LOKASI
            ============================================= */ elseif ($action === 'padam_lokasi' || $action === 'delete_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                if ($lokasiID <= 0) {
                    throw new Exception(
                        'Maklumat lokasi tidak sah.'
                    );
                }

                // Semak jika lokasi digunakan dalam permohonan peniaga
                $chkApp = $conn->prepare(
                    "SELECT COUNT(*) AS total FROM permohonan_bazar WHERE lokasi_id = ?"
                );
                $chkApp->bind_param('i', $lokasiID);
                $chkApp->execute();
                $appRes = $chkApp->get_result()->fetch_assoc();
                $appCount = (int) ($appRes['total'] ?? 0);
                $chkApp->close();

                if ($appCount > 0) {
                    throw new Exception(
                        "Lokasi ini tidak boleh dipadam kerana terdapat {$appCount} permohonan peniaga yang menggunakan tapak lokasi ini."
                    );
                }

                // Padam rekod kuota tahunan petak berkaitan
                $delPetak = $conn->prepare(
                    "DELETE FROM petak_tahunan WHERE lokasi_id = ?"
                );
                $delPetak->bind_param('i', $lokasiID);
                $delPetak->execute();
                $delPetak->close();

                // Padam lokasi bazar
                $delLok = $conn->prepare(
                    "DELETE FROM lokasi_bazar WHERE id = ?"
                );
                $delLok->bind_param('i', $lokasiID);
                $delLok->execute();

                if ($delLok->affected_rows < 1) {
                    throw new Exception('Gagal memadam lokasi atau lokasi tidak dijumpai.');
                }
                $delLok->close();

                $successMessage = 'Lokasi dan kuota petak berkaitan telah berjaya dipadam.';

            } /* =============================================
               3B. AKTIF / NYAH AKTIF LOKASI (LEGACY FALLBACK)
            ============================================= */ elseif ($action === 'status_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $statusBaru = (int) (
                    $_POST['status_baru'] ?? 0
                );

                if (
                    $lokasiID <= 0 ||
                    !in_array($statusBaru, [0, 1], true)
                ) {
                    throw new Exception(
                        'Maklumat status lokasi tidak sah.'
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE lokasi_bazar
                     SET aktif = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'ii',
                    $statusBaru,
                    $lokasiID
                );

                $stmt->execute();
                $stmt->close();

                $successMessage = $statusBaru === 1
                    ? 'Lokasi berjaya diaktifkan.'
                    : 'Lokasi berjaya dinyahaktifkan.';
            }

            /* =============================================
               4. SIMPAN KUOTA TAHUNAN
            ============================================= */ elseif ($action === 'simpan_petak') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $tahun = (int) (
                    $_POST['tahun'] ?? 0
                );

                $jumlahPetak = filter_var(
                    $_POST['jumlah_petak'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    $lokasiID <= 0 ||
                    $tahun < 2000 ||
                    $tahun > 2155 ||
                    $jumlahPetak === false ||
                    $jumlahPetak < 0
                ) {
                    throw new Exception(
                        'Maklumat tahun atau jumlah petak tidak sah.'
                    );
                }

                $conn->begin_transaction();

                try {

                    /* Semak lokasi */

                    $stmt = $conn->prepare(
                        "SELECT id
                         FROM lokasi_bazar
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param('i', $lokasiID);
                    $stmt->execute();

                    $lokasiWujud = $stmt->get_result()
                        ->num_rows > 0;

                    $stmt->close();

                    if (!$lokasiWujud) {
                        throw new Exception(
                            'Lokasi tidak ditemui.'
                        );
                    }

                    /* Kira permohonan yang telah diluluskan */

                    $stmt = $conn->prepare(
                        "SELECT COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah
                         FROM permohonan_bazar
                         WHERE lokasi_id = ?
                           AND tahun_bazar = ?
                           AND status = 'Diluluskan'"
                    );

                    $stmt->bind_param(
                        'ii',
                        $lokasiID,
                        $tahun
                    );

                    $stmt->execute();

                    $approvedCount = (int) $stmt
                        ->get_result()
                        ->fetch_assoc()['jumlah'];

                    $stmt->close();

                    if ($jumlahPetak < $approvedCount) {
                        throw new Exception(
                            'Jumlah petak tidak boleh kurang daripada ' .
                                $approvedCount .
                                ' permohonan yang telah diluluskan.'
                        );
                    }

                    /* Simpan atau kemaskini kuota */

                    /* Simpan kuota tahunan */
                    $stmt = $conn->prepare(
                        "INSERT INTO petak_tahunan
        (lokasi_id, tahun, jumlah_petak)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE
        jumlah_petak = VALUES(jumlah_petak)"
                    );

                    $stmt->bind_param(
                        'iii',
                        $lokasiID,
                        $tahun,
                        $jumlahPetak
                    );

                    $stmt->execute();
                    $stmt->close();

                    /* Kemaskini bil_petak_mpm dalam lokasi_bazar */
                    $stmt = $conn->prepare(
                        "UPDATE lokasi_bazar
     SET bil_petak_mpm = ?
     WHERE id = ?"
                    );

                    $stmt->bind_param(
                        'ii',
                        $jumlahPetak,
                        $lokasiID
                    );

                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();

                    $successMessage =
                        'Jumlah petak tahun ' .
                        $tahun .
                        ' berjaya disimpan.';

                    $selectedYear = $tahun;
                } catch (Throwable $e) {

                    $conn->rollback();
                    throw $e;
                }
            }

            /* =============================================
               5. SALIN KUOTA TAHUN SEBELUMNYA
            ============================================= */ elseif ($action === 'salin_tahun') {

                $tahunSasaran = (int) (
                    $_POST['tahun_sasaran'] ?? 0
                );

                $tahunSumber = $tahunSasaran - 1;

                if (
                    $tahunSasaran < 2001 ||
                    $tahunSasaran > 2155
                ) {
                    throw new Exception(
                        'Tahun sasaran tidak sah.'
                    );
                }

                $conn->begin_transaction();

                try {

                    /* Pastikan tahun sumber mempunyai data */

                    $stmt = $conn->prepare(
                        "SELECT COUNT(*) AS jumlah
                         FROM petak_tahunan
                         WHERE tahun = ?"
                    );

                    $stmt->bind_param('i', $tahunSumber);
                    $stmt->execute();

                    $sourceCount = (int) $stmt
                        ->get_result()
                        ->fetch_assoc()['jumlah'];

                    $stmt->close();

                    if ($sourceCount === 0) {
                        throw new Exception(
                            'Tiada kuota untuk tahun ' .
                                $tahunSumber .
                                '. Sila tetapkan kuota tahun tersebut dahulu.'
                        );
                    }

                    /*
                     * Salin lokasi yang masih wujud.
                     * Rekod sasaran yang sedia ada tidak ditindih.
                     */

                    $stmt = $conn->prepare(
                        "INSERT IGNORE INTO petak_tahunan
                            (lokasi_id, tahun, jumlah_petak)
                         SELECT
                            p.lokasi_id,
                            ?,
                            p.jumlah_petak
                         FROM petak_tahunan p
                         INNER JOIN lokasi_bazar l
                            ON l.id = p.lokasi_id
                         WHERE p.tahun = ?"
                    );

                    $stmt->bind_param(
                        'ii',
                        $tahunSasaran,
                        $tahunSumber
                    );

                    $stmt->execute();

                    $copiedCount = $stmt->affected_rows;

                    $stmt->close();

                    $conn->commit();

                    $selectedYear = $tahunSasaran;

                    $successMessage =
                        'Penyalinan selesai. ' .
                        $copiedCount .
                        ' rekod petak baharu disalin daripada tahun ' .
                        $tahunSumber .
                        '. Rekod yang sedia ada tidak ditindih.';
                } catch (Throwable $e) {

                    $conn->rollback();
                    throw $e;
                }
            } else {
                throw new Exception(
                    'Tindakan yang diminta tidak sah.'
                );
            }
        } catch (Throwable $e) {

            $errorMessage = $e->getMessage();
        }
    }
}

/* =========================================================
   AMBIL SENARAI LOKASI & KUOTA
========================================================= */

$lokasiList = [];

$stmt = $conn->prepare(
    "SELECT
        l.id,
        l.nama_lokasi,
        l.aktif,
        p.jumlah_petak,
        COALESCE(a.jumlah_diluluskan, 0) AS jumlah_diluluskan
     FROM lokasi_bazar l

     LEFT JOIN petak_tahunan p
        ON p.lokasi_id = l.id
       AND p.tahun = ?

     LEFT JOIN (
        SELECT
            lokasi_id,
            COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE tahun_bazar = ?
          AND status = 'Diluluskan'
        GROUP BY lokasi_id
     ) a
        ON a.lokasi_id = l.id

     ORDER BY l.nama_lokasi ASC"
);

$stmt->bind_param(
    'ii',
    $selectedYear,
    $selectedYear
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $lokasiList[] = $row;
}

$stmt->close();

/* =========================================================
   TAHUN YANG BOLEH DIPILIH
========================================================= */

$tahunList = [];

for (
    $year = max(2026, $currentYear - 2);
    $year <= max(2035, $currentYear + 5);
    $year++
) {
    $tahunList[] = $year;
}
?>

<style>
    /* =========================================================
   PENGURUS PETAK
========================================================= */

    .petak-page {
        color: #243746;
    }

    .petak-page .petak-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 25px;
    }

    .petak-page .petak-heading h2 {
        margin: 0;
        font-size: 28px;
        font-weight: 800;
        color: #164e47;
    }

    .petak-page .petak-heading p {
        margin: 7px 0 0;
        color: #6b7d79;
    }

    .petak-page .petak-card {
        background: #fff;
        border: 1px solid #e7edf0;
        border-radius: 13px;
        padding: 22px;
        margin-bottom: 22px;
        box-shadow: 0 3px 12px rgba(25, 45, 60, .035);
    }

    .petak-page .petak-card-title {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 17px;
        font-weight: 700;
        margin-bottom: 18px;
    }

    .petak-page .petak-card-title i {
        color: #16866a;
        font-size: 20px;
    }

    .petak-page .form-label {
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 7px;
    }

    .petak-page .form-control,
    .petak-page .form-select {
        min-height: 42px;
        border-color: #dce5e9;
        border-radius: 8px;
        font-size: 14px;
    }

    .petak-page .form-control:focus,
    .petak-page .form-select:focus {
        border-color: #16866a;
        box-shadow: 0 0 0 3px rgba(22, 134, 106, .10);
    }

    .petak-page .btn-petak {
        background: #16866a;
        color: #fff;
        border: 1px solid #16866a;
        border-radius: 8px;
        padding: 9px 15px;
        font-size: 13px;
        font-weight: 600;
    }

    .petak-page .btn-petak:hover {
        background: #116d55;
        color: #fff;
    }

    .petak-page .btn-outline-petak {
        background: #fff;
        color: #16866a;
        border: 1px solid #16866a;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 600;
    }

    .petak-page .btn-outline-petak:hover {
        background: #eaf7f2;
    }

    .petak-page .btn-outline-danger-petak {
        background: #fff;
        color: #dc2626;
        border: 1px solid #dc2626;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 600;
        transition: all 0.2s ease;
    }

    .petak-page .btn-outline-danger-petak:hover {
        background: #fef2f2;
        color: #b91c1c;
        border-color: #b91c1c;
    }

    /* 滚动表格容器 */
    .petak-table-wrap {
        width: 100%;
        overflow-x: auto;
        overflow-y: auto;
        max-height: 600px;
        -webkit-overflow-scrolling: touch;
        border-radius: 8px;
    }

    /* 保持表格宽度，空间不足时显示横向滚动条 */
    .petak-table {
        width: 100%;
        min-width: 1100px;
        border-collapse: separate;
        border-spacing: 0;
    }

    /* 表头固定，向下滚动时仍然看得到 */
    .petak-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f1f5f9;
    }

    /* 滚动条样式 */
    .petak-table-wrap::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }

    .petak-table-wrap::-webkit-scrollbar-track {
        background: #f1f5f9;
        border-radius: 10px;
    }

    .petak-table-wrap::-webkit-scrollbar-thumb {
        background: #94a3b8;
        border-radius: 10px;
    }

    .petak-table-wrap::-webkit-scrollbar-thumb:hover {
        background: #64748b;
    }

    .petak-page .petak-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 850px;
    }

    .petak-page .petak-table th {
        background: #f5f8f8;
        color: #536571;
        font-size: 12px;
        font-weight: 700;
        padding: 14px 12px;
        text-align: left;
        white-space: nowrap;
        border-bottom: 1px solid #e4ebee;
    }

    .petak-page .petak-table td {
        padding: 15px 12px;
        font-size: 13px;
        border-bottom: 1px solid #edf1f3;
        vertical-align: middle;
    }

    .petak-page .petak-table tbody tr:hover {
        background: #fbfdfc;
    }

    .petak-page .petak-number {
        font-weight: 700;
        font-size: 15px;
    }

    .petak-page .petak-muted {
        color: #85939d;
    }

    .petak-page .petak-badge {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .petak-page .petak-badge.active {
        background: #e6f7ee;
        color: #18794e;
    }

    .petak-page .petak-badge.inactive {
        background: #f1f3f5;
        color: #687580;
    }

    .petak-page .petak-badge.warning {
        background: #fff3d9;
        color: #966000;
    }

    .petak-page .petak-badge.danger {
        background: #fdeaea;
        color: #b42318;
    }

    .petak-page .petak-inline-form {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .petak-page .petak-inline-form .form-control {
        width: 105px;
    }

    .petak-page .petak-location-form {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }

    .petak-page .petak-location-form .form-control {
        min-width: 190px;
    }

    .petak-page .petak-actions {
        display: flex;
        gap: 7px;
        flex-wrap: wrap;
    }

    .petak-page .petak-small-btn {
        padding: 6px 9px;
        font-size: 12px;
    }

    .petak-page .petak-help {
        color: #75848e;
        font-size: 12px;
        line-height: 1.6;
        margin-top: 10px;
    }

    .petak-page .petak-empty {
        text-align: center;
        color: #84929b;
        padding: 30px 15px;
    }

    @media (max-width: 768px) {
        .petak-page .petak-card {
            padding: 16px;
        }

        .petak-page .petak-heading h2 {
            font-size: 22px;
        }
    }
</style>

<div class="petak-page">

    <!-- PAGE HEADER -->

    <div class="petak-heading">
        <div>
            <h2>
                Pengurus Petak
            </h2>

            <p>
                Pengurusan lokasi bazar dan kuota petak mengikut tahun.
            </p>
        </div>
    </div>

    <!-- SUCCESS MESSAGE -->

    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?= petak_h($successMessage) ?>

            <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ERROR MESSAGE -->

    <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle-fill me-2"></i>
            <?= petak_h($errorMessage) ?>

            <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>


    <!-- =====================================================
         A. TAMBAH LOKASI
    ====================================================== -->

    <div class="petak-card">

        <div class="petak-card-title">
            <i class="bi bi-geo-alt"></i>
            Tambah Lokasi Bazar
        </div>

        <form method="POST">

            <input type="hidden"
                name="csrf_token"
                value="<?= petak_h($_SESSION['petak_csrf']) ?>">

            <input type="hidden"
                name="action"
                value="tambah_lokasi">

            <div class="row align-items-end g-3">

                <div class="col-md-8">

                    <label class="form-label">
                        Nama Lokasi
                    </label>

                    <input type="text"
                        name="nama_lokasi"
                        class="form-control"
                        maxlength="255"
                        placeholder="Contoh: Taman Bahagia"
                        required>

                </div>

                <div class="col-md-4">

                    <button type="submit"
                        class="btn btn-petak w-100">

                        <i class="bi bi-plus-circle me-1"></i>
                        Tambah Lokasi

                    </button>

                </div>

            </div>

            <div class="petak-help">
                Lokasi baharu tidak menerima kuota secara automatik.
                Tetapkan jumlah petak bagi tahun yang berkaitan selepas lokasi ditambah.
            </div>

        </form>

    </div>


    <!-- =====================================================
         B. PILIH TAHUN & SALIN KUOTA
    ====================================================== -->

    <div class="petak-card">

        <div class="petak-card-title">
            <i class="bi bi-calendar3"></i>
            Pengurusan Petak Tahunan
        </div>

        <div class="row align-items-end g-3">

            <div class="col-md-4">

                <form method="GET"
                    action="dashboard.php">

                    <input type="hidden"
                        name="page"
                        value="petak">

                    <label class="form-label">
                        Tahun Bazar Ramadan
                    </label>

                    <select name="tahun"
                        class="form-select"
                        onchange="this.form.submit()">

                        <?php foreach ($tahunList as $year): ?>

                            <option value="<?= $year ?>"
                                <?= $selectedYear === $year
                                    ? 'selected'
                                    : '' ?>>

                                <?= $year ?>

                            </option>

                        <?php endforeach; ?>

                        <?php if (!in_array($selectedYear, $tahunList, true)): ?>

                            <option value="<?= $selectedYear ?>" selected>
                                <?= $selectedYear ?>
                            </option>

                        <?php endif; ?>

                    </select>

                </form>

            </div>

            <div class="col-md-8">

                <form method="POST"
                    onsubmit="return confirm(
                          'Salin kuota daripada tahun sebelumnya? Rekod tahun sasaran yang sedia ada tidak akan ditindih.'
                      );">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                    <input type="hidden"
                        name="action"
                        value="salin_tahun">

                    <input type="hidden"
                        name="tahun_sasaran"
                        value="<?= $selectedYear ?>">

                    <label class="form-label">
                        Salin Kuota Tahun Sebelumnya
                    </label>

                    <button type="submit"
                        class="btn btn-outline-petak w-100">

                        <i class="bi bi-copy me-1"></i>

                        Salin <?= $selectedYear - 1 ?>
                        ke <?= $selectedYear ?>

                    </button>

                </form>

            </div>

        </div>

        <div class="petak-help">
            Penyalinan hanya menambah rekod yang belum wujud.
            Jumlah petak yang telah disunting bagi tahun sasaran tidak akan ditindih.
        </div>

    </div>


    <!-- =====================================================
         C. SENARAI LOKASI & KUOTA
    ====================================================== -->

    <div class="petak-card">

        <div class="petak-card-title">
            <i class="bi bi-table"></i>
            Senarai Petak Tahun <?= petak_h($selectedYear) ?>
        </div>

        <div class="petak-table-wrap">

            <table class="petak-table">

                <thead>
                    <tr>
                        <th style="width:55px;">Bil.</th>
                        <th>Nama Lokasi</th>
                        <th>Status Lokasi</th>
                        <th>Jumlah Petak</th>
                        <th>Kemaskini Kuota</th>
                        <th>Tindakan Lokasi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($lokasiList)): ?>

                        <tr>
                            <td colspan="6" class="petak-empty">
                                Tiada lokasi dijumpai.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($lokasiList as $index => $lokasi): ?>

                            <?php
                            $jumlahPetak = $lokasi['jumlah_petak'] !== null
                                ? (int) $lokasi['jumlah_petak']
                                : null;

                            $aktif = (int) $lokasi['aktif'] === 1;
                            ?>

                            <tr>

                                <td>
                                    <?= $index + 1 ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= petak_h($lokasi['nama_lokasi']) ?>
                                    </strong>
                                </td>

                                <td>

                                    <?php if ($aktif): ?>

                                        <span class="petak-badge active">
                                            Aktif
                                        </span>

                                    <?php else: ?>

                                        <span class="petak-badge inactive">
                                            Tidak Aktif
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($jumlahPetak === null): ?>

                                        <span class="petak-badge warning">
                                            Belum ditetapkan
                                        </span>

                                    <?php else: ?>

                                        <span class="petak-number">
                                            <?= number_format($jumlahPetak) ?>
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <form method="POST"
                                        class="petak-inline-form"
                                        onsubmit="return confirm(
                                          'Simpan jumlah petak bagi lokasi ini untuk tahun <?= $selectedYear ?>?'
                                      );">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                                        <input type="hidden"
                                            name="action"
                                            value="simpan_petak">

                                        <input type="hidden"
                                            name="lokasi_id"
                                            value="<?= (int) $lokasi['id'] ?>">

                                        <input type="hidden"
                                            name="tahun"
                                            value="<?= $selectedYear ?>">

                                        <input type="number"
                                            name="jumlah_petak"
                                            class="form-control"
                                            min="0"
                                            step="1"
                                            value="<?= $jumlahPetak !== null
                                                        ? $jumlahPetak
                                                        : '' ?>"
                                            placeholder="Jumlah"
                                            aria-label="Jumlah petak"
                                            required>

                                        <button type="submit"
                                            class="btn btn-petak petak-small-btn">

                                            Simpan

                                        </button>

                                    </form>

                                </td>

                                <td>

                                    <div class="petak-actions">

                                        <button type="button"
                                            class="btn btn-outline-petak petak-small-btn"
                                            onclick="petakEditLokasi(
                                                <?= (int) $lokasi['id'] ?>,
                                                <?= htmlspecialchars(
                                                    json_encode(
                                                        $lokasi['nama_lokasi'],
                                                        JSON_HEX_APOS |
                                                            JSON_HEX_QUOT |
                                                            JSON_HEX_TAG |
                                                            JSON_HEX_AMP
                                                    ),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            )">

                                            <i class="bi bi-pencil"></i>
                                            Edit

                                        </button>

                                        <form method="POST"
                                            onsubmit="return confirm('Adakah anda pasti mahu memadam lokasi <?= petak_h($lokasi['nama_lokasi']) ?>? Tindakan ini tidak boleh dibatalkan.');">

                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                                            <input type="hidden"
                                                name="action"
                                                value="padam_lokasi">

                                            <input type="hidden"
                                                name="lokasi_id"
                                                value="<?= (int) $lokasi['id'] ?>">

                                            <button type="submit"
                                                class="btn btn-outline-danger-petak petak-small-btn"
                                                title="Padam Lokasi">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>


<!-- =========================================================
     MODAL EDIT LOKASI
========================================================== -->

<div class="modal fade"
    id="petakEditModal"
    tabindex="-1"
    aria-labelledby="petakEditModalLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title"
                        id="petakEditModalLabel">

                        <i class="bi bi-pencil-square me-2"></i>
                        Kemaskini Lokasi

                    </h5>

                    <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                    <input type="hidden"
                        name="action"
                        value="kemaskini_lokasi">

                    <input type="hidden"
                        name="lokasi_id"
                        id="petakEditID">

                    <label class="form-label">
                        Nama Lokasi
                    </label>

                    <input type="text"
                        name="nama_lokasi"
                        id="petakEditNama"
                        class="form-control"
                        maxlength="255"
                        required>

                </div>

                <div class="modal-footer">

                    <button type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">

                        Batal

                    </button>

                    <button type="submit"
                        class="btn btn-petak">

                        Simpan Perubahan

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>
    function petakEditLokasi(id, nama) {

        document.getElementById('petakEditID').value = id;
        document.getElementById('petakEditNama').value = nama;

        const modalElement = document.getElementById('petakEditModal');

        if (typeof bootstrap === 'undefined') {
            alert('Bootstrap JavaScript belum dimuatkan.');
            return;
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);

        modal.show();
    }
</script>