<?php
/**
 * MODUL LAPORAN BERPUSAT (Rekod Permohonan & Lokasi/Kekosongan)
 * Sistem Bazar Ramadan MPM
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_staf']) || empty($_SESSION['user_staf'])) {
    header("Location: index.php");
    exit;
}

$currentStaffID = $_SESSION['user_staf'];
$currentStaffName = $_SESSION['user_nama'] ?? 'Admin';

// Tentukan Tab Aktif
$tab = $_GET['tab'] ?? (($_GET['page'] ?? '') === 'laporan_lokasi' ? 'lokasi' : 'permohonan');
if (!in_array($tab, ['permohonan', 'lokasi'])) {
    $tab = 'permohonan';
}

// =========================================================
// LOGIK TAB PERMOHONAN
// =========================================================
if ($tab === 'permohonan') {
/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . '/../api/config.php';


/* =========================================================
   SESSION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK ADMIN LOGIN
========================================================= */

if (
    !isset($_SESSION['user_staf']) ||
    empty($_SESSION['user_staf'])
) {
    header("Location: index.php");
    exit;
}


/* =========================================================
   GET FILTER VALUES
========================================================= */

$tahun = isset($_GET['tahun']) ? trim($_GET['tahun']) : '';
$gmail = isset($_GET['gmail']) ? trim($_GET['gmail']) : '';
$lokasi = isset($_GET['lokasi']) ? trim($_GET['lokasi']) : '';
$kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';


/* =========================================================
   GET AVAILABLE YEARS
========================================================= */

$yearSql = "
    SELECT DISTINCT tahun_bazar
    FROM permohonan_bazar
    WHERE tahun_bazar IS NOT NULL
      AND tahun_bazar != ''
    ORDER BY tahun_bazar DESC
";

$yearResult = $conn->query($yearSql);

if (!$yearResult) {
    die("Ralat pangkalan data: " . $conn->error);
}


/* =========================================================
   DEFAULT YEAR
   Use latest year if user did not select a year
========================================================= */

$years = [];

while ($yearRow = $yearResult->fetch_assoc()) {
    $years[] = $yearRow['tahun_bazar'];
}

if ($tahun === '' && !empty($years)) {
    $tahun = $years[0];
}


/* =========================================================
   GET LOCATION LIST
========================================================= */

$lokasiSql = "
    SELECT
        id,
        nama_lokasi
    FROM lokasi_bazar
    WHERE aktif = 1
    ORDER BY nama_lokasi ASC
";

$lokasiResult = $conn->query($lokasiSql);

if (!$lokasiResult) {
    die("Ralat pangkalan data lokasi: " . $conn->error);
}


/* =========================================================
   GET CATEGORY LIST
========================================================= */

$kategoriSql = "
    SELECT DISTINCT kategori_jualan
    FROM permohonan_bazar
    WHERE kategori_jualan IS NOT NULL
      AND kategori_jualan != ''
    ORDER BY kategori_jualan ASC
";

$kategoriResult = $conn->query($kategoriSql);

if (!$kategoriResult) {
    die("Ralat pangkalan data kategori: " . $conn->error);
}


/* =========================================================
   BUILD APPLICATION QUERY
========================================================= */

$sql = "
    SELECT
    id,
        gmail,
        lokasi_bazar,
        kategori_jualan,
        created_at
    FROM permohonan_bazar
    WHERE status = 'Diluluskan'
";

$params = [];
$types = "";


/* =========================================================
   FILTER : TAHUN BAZAR
========================================================= */

if ($tahun !== '') {

    $sql .= " AND tahun_bazar = ? ";

    $params[] = $tahun;
    $types .= "s";
}


/* =========================================================
   FILTER : GMAIL
========================================================= */

if ($gmail !== '') {

    $sql .= " AND gmail LIKE ? ";

    $params[] = "%" . $gmail . "%";
    $types .= "s";
}


/* =========================================================
   FILTER : LOKASI
========================================================= */

if ($lokasi !== '') {

    $sql .= " AND lokasi_bazar = ? ";

    $params[] = $lokasi;
    $types .= "s";
}


/* =========================================================
   FILTER : KATEGORI
========================================================= */

if ($kategori !== '') {

    $sql .= " AND kategori_jualan = ? ";

    $params[] = $kategori;
    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY
        lokasi_bazar ASC,
        created_at DESC
";


/* =========================================================
   PREPARE QUERY
========================================================= */

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Ralat prepare query: " . $conn->error);
}


/* =========================================================
   BIND PARAMETERS
========================================================= */

if (!empty($params)) {

    $stmt->bind_param(
        $types,
        ...$params
    );
}


/* =========================================================
   EXECUTE
========================================================= */

$stmt->execute();

$result = $stmt->get_result();
}

// =========================================================
// LOGIK TAB LOKASI
// =========================================================
if ($tab === 'lokasi') {
/**
 * LAPORAN LOKASI BAZAR RAMADAN
 * Bil. Petak MPM  : petak_tahunan.jumlah_petak
 * Bil. Dipohon   : Bilangan permohonan Diluluskan sahaja
 * Kekosongan     : Bil. Petak MPM - Bil. Dipohon
 */

// Gunakan sambungan database yang sedia ada.
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Sambungan database tidak tersedia. Sila semak config.php.');
}

if (!function_exists('laporanLokasiEscape')) {
    function laporanLokasiEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$senaraiTahun = [];
$senaraiLokasi = [];
$jumlahPetakMPM = 0;
$jumlahDipohon = 0;
$jumlahKekosongan = 0;
$ralatLaporan = '';
$tahunDipilih = '';
$tarikhMasaCetak = date('d/m/Y, h:i A');

// =====================================================
// 1. DAPATKAN SENARAI TAHUN
// =====================================================

try {
    $sqlTahun = "
        SELECT tahun AS tahun
        FROM petak_tahunan
        WHERE tahun IS NOT NULL
          AND tahun <> ''

        UNION

        SELECT tahun_bazar AS tahun
        FROM permohonan_bazar
        WHERE tahun_bazar IS NOT NULL
          AND tahun_bazar <> ''

        ORDER BY tahun DESC
    ";

    $resultTahun = $conn->query($sqlTahun);

    while ($rowTahun = $resultTahun->fetch_assoc()) {
        $senaraiTahun[] = (string)$rowTahun['tahun'];
    }

    // Pilih tahun daripada URL jika tahun tersebut wujud.
    $tahunDiminta = isset($_GET['tahun_laporan'])
        ? trim((string)$_GET['tahun_laporan'])
        : '';

    if (
        $tahunDiminta !== '' &&
        in_array($tahunDiminta, $senaraiTahun, true)
    ) {
        $tahunDipilih = $tahunDiminta;
    } elseif (!empty($senaraiTahun)) {
        // Default kepada tahun terbaru yang mempunyai rekod.
        $tahunDipilih = $senaraiTahun[0];
    }

    // =====================================================
    // 2. DAPATKAN BILANGAN PETAK DAN PERMOHONAN DILULUSKAN
    // =====================================================

    if ($tahunDipilih !== '') {

        $sqlLokasi = "
            SELECT
                l.id,
                l.nama_lokasi,

                COALESCE(pt.jumlah_petak, 0) AS bil_petak_mpm,

                COALESCE(pb.bil_dipohon, 0) AS bil_dipohon,

                (
                    COALESCE(pt.jumlah_petak, 0)
                    - COALESCE(pb.bil_dipohon, 0)
                ) AS kekosongan

            FROM lokasi_bazar AS l

            LEFT JOIN petak_tahunan AS pt
                ON pt.lokasi_id = l.id
                AND pt.tahun = ?

            LEFT JOIN (
                SELECT
                    lokasi_id,
                    COUNT(*) AS bil_dipohon

                FROM permohonan_bazar

                WHERE tahun_bazar = ?
                  AND status = 'Diluluskan'
                  AND lokasi_id IS NOT NULL

                GROUP BY lokasi_id
            ) AS pb
                ON pb.lokasi_id = l.id

            ORDER BY l.nama_lokasi ASC
        ";

        $stmtLokasi = $conn->prepare($sqlLokasi);
        $stmtLokasi->bind_param(
            'ss',
            $tahunDipilih,
            $tahunDipilih
        );
        $stmtLokasi->execute();

        $resultLokasi = $stmtLokasi->get_result();

        while ($row = $resultLokasi->fetch_assoc()) {

            $row['bil_petak_mpm'] = (int)$row['bil_petak_mpm'];
            $row['bil_dipohon'] = (int)$row['bil_dipohon'];
            $row['kekosongan'] = (int)$row['kekosongan'];

            $senaraiLokasi[] = $row;

            $jumlahPetakMPM += $row['bil_petak_mpm'];
            $jumlahDipohon += $row['bil_dipohon'];
            $jumlahKekosongan += $row['kekosongan'];
        }

        $stmtLokasi->close();
    }
} catch (Throwable $e) {
    error_log('Laporan Lokasi Bazar: ' . $e->getMessage());
    $ralatLaporan = 'Laporan tidak dapat dipaparkan. Sila semak struktur database dan konfigurasi sistem.';
}
}
?>

<style>
/* Tab Navigation Laporan */
.report-nav-wrapper {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #e6edea;
    padding: 6px;
    border-radius: 14px;
    width: fit-content;
    margin-bottom: 24px;
}

.report-nav-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #4b635f;
    text-decoration: none;
    transition: all 0.2s ease;
}

.report-nav-link:hover {
    color: #005E54;
    background: rgba(255, 255, 255, 0.6);
}

.report-nav-link.active {
    background: #005E54;
    color: #ffffff !important;
    box-shadow: 0 4px 12px rgba(0, 94, 84, 0.25);
}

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
           MAIN CONTENT
        ================================================= */

        .main-content {

            padding: 35px 40px;

            min-height: 100vh;

        }


        /* =================================================
           HEADER
        ================================================= */

        .page-header {

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 20px;

            margin-bottom: 25px;

        }


        .page-title {

            display: flex;

            align-items: center;

            gap: 12px;

        }


        .page-title-icon {

            width: 48px;

            height: 48px;

            border-radius: 12px;

            background: #e8f5e9;

            color: #198754;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 22px;

        }


        .page-title h2 {

            margin: 0;

            font-size: 26px;

            font-weight: 700;

            color: #263238;

        }


        .page-title p {

            margin: 4px 0 0;

            color: #6c757d;

            font-size: 14px;

        }


        /* =================================================
           BACK BUTTON
        ================================================= */

        .back-button {

            display: inline-flex;

            align-items: center;

            gap: 7px;

            padding: 10px 17px;

            border-radius: 9px;

            background: #ffffff;

            border: 1px solid #dee2e6;

            color: #495057;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            transition: 0.2s ease;

        }


        .back-button:hover {

            background: #f1f3f5;

            color: #198754;

        }


        /* =================================================
           FILTER CARD
        ================================================= */

        .filter-card {

            background: #ffffff;

            border: 1px solid #e5e9ec;

            border-radius: 16px;

            box-shadow:
                0 4px 15px rgba(0, 0, 0, 0.05);

            padding: 22px 24px;

            margin-bottom: 20px;

        }


        .filter-title {

            display: flex;

            align-items: center;

            gap: 8px;

            margin-bottom: 18px;

            font-size: 16px;

            font-weight: 700;

            color: #263238;

        }


        .filter-title i {

            color: #198754;

            font-size: 18px;

        }


        .filter-label {

            display: block;

            margin-bottom: 7px;

            font-size: 13px;

            font-weight: 600;

            color: #495057;

        }


        .filter-input,
        .filter-select {

            width: 100%;

            min-height: 42px;

            padding: 9px 12px;

            border: 1px solid #ced4da;

            border-radius: 8px;

            background: #ffffff;

            color: #343a40;

            font-size: 14px;

            outline: none;

            transition: 0.2s ease;

        }


        .filter-input:focus,
        .filter-select:focus {

            border-color: #198754;

            box-shadow:
                0 0 0 3px rgba(25, 135, 84, 0.10);

        }


        .filter-buttons {

            display: flex;

            gap: 8px;

            align-items: end;

        }


        .btn-search {

            min-height: 42px;

            padding: 9px 18px;

            border: none;

            border-radius: 8px;

            background: #198754;

            color: #ffffff;

            font-size: 14px;

            font-weight: 600;

            cursor: pointer;

            transition: 0.2s ease;

        }


        .btn-search:hover {

            background: #157347;

        }


        .btn-reset {

            min-height: 42px;

            padding: 9px 16px;

            border-radius: 8px;

            background: #ffffff;

            border: 1px solid #ced4da;

            color: #495057;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            display: inline-flex;

            align-items: center;

            justify-content: center;

            transition: 0.2s ease;

        }


        .btn-reset:hover {

            background: #f1f3f5;

            color: #198754;

        }


        /* =================================================
           TABLE CARD
        ================================================= */

        .table-card {

            background: #ffffff;

            border: 1px solid #e5e9ec;

            border-radius: 16px;

            box-shadow:
                0 4px 15px rgba(0, 0, 0, 0.05);

            overflow: hidden;

        }


        /* =================================================
           TABLE HEADER
        ================================================= */

        .table-card-header {

            padding: 20px 24px;

            border-bottom: 1px solid #e9ecef;

            display: flex;

            align-items: center;

            justify-content: space-between;

        }


        .table-card-header h3 {

            margin: 0;

            font-size: 18px;

            font-weight: 700;

            color: #263238;

        }


        .record-count {

            padding: 6px 12px;

            border-radius: 20px;

            background: #e8f5e9;

            color: #198754;

            font-size: 13px;

            font-weight: 600;

        }


        /* =================================================
           TABLE
        ================================================= */

        .table-responsive {

            width: 100%;

            overflow-x: auto;

        }


        .application-table {

            width: 100%;

            margin: 0;

            border-collapse: collapse;

        }


        .application-table thead th {

            background: #f8f9fa;

            color: #495057;

            font-size: 13px;

            font-weight: 700;

            padding: 15px 20px;

            border-bottom: 1px solid #dee2e6;

            white-space: nowrap;

        }


        .application-table tbody td {

            padding: 17px 20px;

            font-size: 14px;

            color: #343a40;

            border-bottom: 1px solid #edf0f2;

            vertical-align: middle;

        }


        .application-table tbody tr:last-child td {

            border-bottom: none;

        }


        .application-table tbody tr:hover {

            background: #fafdfb;

        }


        /* =================================================
           EMAIL
        ================================================= */

        .email-text {

            color: #343a40;

            font-weight: 500;

        }


        /* =================================================
           LOCATION
        ================================================= */

        .location-text {

            display: inline-flex;

            align-items: center;

            gap: 7px;

        }


        .location-text i {

            color: #198754;

        }


        /* =================================================
           CATEGORY
        ================================================= */

        .category-text {

            font-weight: 500;

        }


        /* =================================================
           DATE
        ================================================= */

        .date-text {

            color: #6c757d;

            white-space: nowrap;

        }


        /* =================================================
           EMPTY
        ================================================= */

        .empty-state {

            padding: 60px 20px;

            text-align: center;

        }


        .empty-icon {

            width: 65px;

            height: 65px;

            margin: 0 auto 18px;

            border-radius: 50%;

            background: #f1f3f5;

            color: #868e96;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 28px;

        }


        .empty-state h4 {

            margin: 0 0 7px;

            font-size: 18px;

            font-weight: 700;

            color: #495057;

        }


        .empty-state p {

            margin: 0;

            font-size: 14px;

            color: #868e96;

        }


        /* =================================================
           MOBILE
        ================================================= */

        @media (max-width: 768px) {

            .main-content {

                padding: 25px 18px;

            }


            .page-header {

                align-items: flex-start;

                flex-direction: column;

            }


            .back-button {

                width: 100%;

                justify-content: center;

            }


            .page-title h2 {

                font-size: 23px;

            }


            .filter-card {

                padding: 18px;

            }


            .filter-buttons {

                width: 100%;

            }


            .btn-search,
            .btn-reset {

                flex: 1;

            }


            .table-card-header {

                padding: 17px;

            }


            .application-table thead th,
            .application-table tbody td {

                padding: 13px 15px;

            }

        }

        .table-scroll {
            max-height: 430px;
            overflow-y: auto;
            overflow-x: auto;
            border-radius: 12px;
        }

        .table-scroll table {
            margin-bottom: 0;
        }

        .table-scroll thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #f8f9fa;
        }

/* =========================================
   LAPORAN LOKASI BAZAR RAMADAN
========================================= */

    .lokasi-report {
        width: 100%;
        color: #263b3a;
    }

    /* =================================================
           HEADER
        ================================================= */

    .page-header {

        display: flex;

        align-items: center;

        justify-content: space-between;

        gap: 20px;

        margin-bottom: 25px;

    }


    .page-title {

        display: flex;

        align-items: center;

        gap: 12px;

    }


    .page-title-icon {

        width: 48px;

        height: 48px;

        border-radius: 12px;

        background: #fff8e1;

        color: #d39e00;

        display: flex;

        align-items: center;

        justify-content: center;

        font-size: 22px;

    }


    .page-title h2 {

        margin: 0;

        font-size: 26px;

        font-weight: 700;

        color: #263238;

    }


    .page-title p {

        margin: 4px 0 0;

        color: #6c757d;

        font-size: 14px;

    }


    /* =================================================
           BACK BUTTON
        ================================================= */

    .back-button {

        display: inline-flex;

        align-items: center;

        gap: 7px;

        padding: 10px 17px;

        border-radius: 9px;

        background: #ffffff;

        border: 1px solid #dee2e6;

        color: #495057;

        text-decoration: none;

        font-size: 14px;

        font-weight: 600;

        transition: 0.2s ease;

    }


    .back-button:hover {

        background: #f1f3f5;

        color: #198754;

    }

    .lokasi-report .year-filter {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .lokasi-report .year-filter label {
        font-size: 13px;
        font-weight: 600;
        margin: 0;
    }

    .lokasi-report .year-filter select {
        min-width: 120px;
        padding: 9px 12px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        background: #fff;
        color: #263b3a;
    }

    .lokasi-report .filter-button {
        border: 0;
        border-radius: 8px;
        padding: 10px 15px;
        background: #24796b;
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }

    .lokasi-report .filter-button:hover {
        background: #1b6257;
    }

    .lokasi-report .summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .lokasi-report .summary-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
    }

    .lokasi-report .summary-label {
        margin-bottom: 10px;
        color: #6b7280;
        font-size: 13px;
        font-weight: 600;
    }

    .lokasi-report .summary-number {
        font-size: 30px;
        font-weight: 800;
        line-height: 1.2;
        color: #263b3a;
    }

    .lokasi-report .summary-note {
        margin-top: 8px;
        color: #6b7280;
        font-size: 12px;
    }

    .lokasi-report .report-table-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
    }

    .lokasi-report .table-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 18px 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    .lokasi-report .table-heading h3 {
        margin: 0;
        font-size: 17px;
        font-weight: 700;
        color: #263b3a;
    }

    .lokasi-report .table-responsive {
        width: 100%;
        overflow-x: auto;
    }

    .lokasi-report table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }

    .lokasi-report thead th {
        background: #f3f7f6;
        color: #374e4a;
        padding: 14px 16px;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        white-space: nowrap;
        border-bottom: 1px solid #e5e7eb;
    }

    .lokasi-report tbody td {
        padding: 15px 16px;
        font-size: 14px;
        border-bottom: 1px solid #edf0ef;
        vertical-align: middle;
    }

    .lokasi-report tbody tr:last-child td {
        border-bottom: 0;
    }

    .lokasi-report tbody tr:hover {
        background: #fafcfb;
    }

    .lokasi-report .number-cell {
        text-align: center;
        font-weight: 700;
        white-space: nowrap;
    }

    .lokasi-report .location-name {
        min-width: 180px;
        font-weight: 600;
    }

    .lokasi-report .empty-value {
        color: #16803d;
    }

    .lokasi-report .negative-value {
        color: #dc2626;
    }

    .lokasi-report .total-row td {
        background: #f3f7f6;
        font-weight: 800;
        border-top: 2px solid #d1dfdb;
    }

    .lokasi-report .empty-state {
        padding: 35px 20px;
        text-align: center;
        color: #6b7280;
    }

    .lokasi-report .report-footer {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 14px;
        color: #6b7280;
        font-size: 12px;
    }

    .lokasi-report .report-alert {
        padding: 15px;
        margin-bottom: 20px;
        border: 1px solid #fecaca;
        border-radius: 8px;
        background: #fef2f2;
        color: #991b1b;
    }


    @media (max-width: 768px) {
        .lokasi-report .summary-grid {
            grid-template-columns: 1fr;
        }

        .lokasi-report .report-title {
            font-size: 21px;
        }

        .lokasi-report .summary-card {
            padding: 16px;
        }
    }
</style>

<div class="report-module-container">

    <!-- TAB NAVIGATION -->
    <div class="report-nav-wrapper">
        <a href="dashboard.php?page=laporan&tab=permohonan" class="report-nav-link <?= $tab === 'permohonan' ? 'active' : '' ?>">
            <i class="bi bi-file-earmark-check"></i>
            <span>Rekod Permohonan</span>
        </a>
        <a href="dashboard.php?page=laporan&tab=lokasi" class="report-nav-link <?= $tab === 'lokasi' ? 'active' : '' ?>">
            <i class="bi bi-geo-alt"></i>
            <span>Lokasi &amp; Kekosongan Petak</span>
        </a>
    </div>

    <?php if ($tab === 'permohonan'): ?>
    <div class="main-content" style="padding:0; background:transparent;">
        <!-- =================================================
         PAGE HEADER
    ================================================== -->

        <div class="page-header">


            <div class="page-title">


                <div class="page-title-icon">

                    <i class="bi bi-file-earmark-check"></i>

                </div>


                <div>

                    <h2>
                        Rekod Permohonan
                    </h2>

                    <p>
                        Senarai permohonan Bazar Ramadan yang telah diluluskan.
                    </p>

                </div>


            </div>


            


        </div>


        <!-- =================================================
         FILTER
    ================================================== -->

        <div class="filter-card">


            <div class="filter-title">

                <i class="bi bi-funnel-fill"></i>

                Penapis Rekod

            </div>


            <form
                method="GET"
                action="dashboard.php">

                <input type="hidden" name="page" value="laporan">
                <input type="hidden" name="tab" value="permohonan">



                <div class="row g-3">


                    <!-- =================================================
                     TAHUN
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Tahun Bazar

                        </label>


                        <select
                            name="tahun"
                            class="filter-select">


                            <?php if (empty($years)): ?>

                                <option value="">
                                    Tiada Tahun
                                </option>

                            <?php else: ?>

                                <?php foreach ($years as $year): ?>

                                    <option
                                        value="<?= htmlspecialchars($year) ?>"
                                        <?= ($tahun == $year) ? 'selected' : '' ?>>

                                        <?= htmlspecialchars($year) ?>

                                    </option>

                                <?php endforeach; ?>

                            <?php endif; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     GMAIL
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Gmail

                        </label>


                        <input
                            type="text"
                            name="gmail"
                            class="filter-input"
                            value="<?= htmlspecialchars($gmail) ?>"
                            placeholder="Cari Gmail...">

                    </div>


                    <!-- =================================================
                     LOKASI
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Lokasi

                        </label>


                        <select
                            name="lokasi"
                            class="filter-select">


                            <option value="">

                                Semua Lokasi

                            </option>


                            <?php while ($lokasiRow = $lokasiResult->fetch_assoc()): ?>

                                <option
                                    value="<?= htmlspecialchars($lokasiRow['nama_lokasi']) ?>"
                                    <?= ($lokasi === $lokasiRow['nama_lokasi']) ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($lokasiRow['nama_lokasi']) ?>

                                </option>

                            <?php endwhile; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     KATEGORI
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Kategori

                        </label>


                        <select
                            name="kategori"
                            class="filter-select">


                            <option value="">

                                Semua Kategori

                            </option>


                            <?php while ($kategoriRow = $kategoriResult->fetch_assoc()): ?>

                                <option
                                    value="<?= htmlspecialchars($kategoriRow['kategori_jualan']) ?>"
                                    <?= ($kategori === $kategoriRow['kategori_jualan']) ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($kategoriRow['kategori_jualan']) ?>

                                </option>

                            <?php endwhile; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     BUTTONS
                ================================================== -->

                    <div class="col-12">


                        <div class="filter-buttons">


                            <button
                                type="submit"
                                class="btn-search">

                                <i class="bi bi-search"></i>

                                Cari Rekod

                            </button>


                            <a
                                href="dashboard.php?page=laporan_permohonan"
                                class="btn-reset">

                                <i class="bi bi-arrow-counterclockwise"></i>

                                Reset

                            </a>


                        </div>


                    </div>


                </div>


            </form>


        </div>


        <!-- =================================================
         TABLE CARD
    ================================================== -->

        <div class="table-card">


            <div class="table-card-header">


                <h3>

                    Permohonan Diluluskan

                    <?php if ($tahun !== ''): ?>

                        - <?= htmlspecialchars($tahun) ?>

                    <?php endif; ?>

                </h3>


                <span class="record-count">

                    <?= $result->num_rows ?>

                    Rekod

                </span>


            </div>


            <?php if ($result->num_rows > 0): ?>


                <!-- =================================================
                 TABLE
            ================================================== -->

                <div class="table-scroll">


                    <table class="application-table">


                        <thead>


                            <tr>


                                <th style="width: 60px;">

                                    Bil.

                                </th>


                                <th>

                                    Email

                                </th>


                                <th>

                                    Lokasi

                                </th>


                                <th>

                                    Kategori

                                </th>


                                <th>

                                    Tarikh Permohonan

                                </th>

                                <th>Tindakan</th>

                            </tr>


                        </thead>


                        <tbody>


                            <?php

                            $bil = 1;

                            while ($row = $result->fetch_assoc()):

                            ?>


                                <tr>


                                    <!-- =================================================
                                 BIL
                            ================================================== -->

                                    <td>

                                        <?= $bil++ ?>

                                    </td>


                                    <!-- =================================================
                                 EMAIL
                            ================================================== -->

                                    <td>

                                        <span class="email-text">

                                            <?= htmlspecialchars(
                                                $row['gmail'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 LOKASI
                            ================================================== -->

                                    <td>

                                        <span class="location-text">

                                            <i class="bi bi-geo-alt-fill"></i>

                                            <?= htmlspecialchars(
                                                $row['lokasi_bazar'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 KATEGORI
                            ================================================== -->

                                    <td>

                                        <span class="category-text">

                                            <?= htmlspecialchars(
                                                $row['kategori_jualan'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 TARIKH
                            ================================================== -->

                                    <td>

                                        <span class="date-text">

                                            <?php

                                            if (
                                                !empty($row['created_at']) &&
                                                $row['created_at'] !== '0000-00-00'
                                            ) {

                                                echo date(
                                                    'd/m/Y',
                                                    strtotime(
                                                        $row['created_at']
                                                    )
                                                );
                                            } else {

                                                echo '-';
                                            }

                                            ?>

                                        </span>

                                    </td>
                                    <td>
                                        <a
                                            href="laporan_permohonan_detail.php?id=<?= (int)$row['id'] ?>"
                                            class="btn btn-sm btn-outline-success"
                                            target="_blank">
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


                <!-- =================================================
                 EMPTY STATE
            ================================================== -->

                <div class="empty-state">


                    <div class="empty-icon">

                        <i class="bi bi-inbox"></i>

                    </div>


                    <h4>

                        Tiada Rekod Permohonan

                    </h4>


                    <p>

                        Tiada permohonan diluluskan yang sepadan dengan penapis yang dipilih.

                    </p>


                </div>


            <?php endif; ?>


        </div>
    </div>
    <?php endif; ?>

    <?php if ($tab === 'lokasi'): ?>
        <div class="lokasi-report">
    <div class="page-header">


        <div class="page-title">


            <div class="page-title-icon">

                <i class="bi bi-geo-alt"></i>

            </div>


            <div>

                <h2>
                    Laporan Lokasi Bazar Ramadan

                </h2>

                <p>
                    Ringkasan jumlah petak, permohonan diluluskan
                    dan kekosongan mengikut tahun Bazar Ramadan.
                </p>

            </div>


        </div>


        


    </div>

    <?php if ($ralatLaporan !== ''): ?>

        <div class="report-alert">
            <i class="bi bi-exclamation-triangle"></i>
            <?= laporanLokasiEscape($ralatLaporan) ?>
        </div>

    <?php elseif ($tahunDipilih === ''): ?>

        <div class="report-table-card">
            <div class="empty-state">
                <i class="bi bi-calendar-x" style="font-size:32px;"></i>
                <p class="mt-2 mb-1">
                    Tiada rekod tahun Bazar Ramadan.
                </p>
                <small>
                    Sila tambah rekod tahun di dalam jadual petak_tahunan
                    atau permohonan_bazar.
                </small>
            </div>
        </div>

    <?php else: ?>

        <!-- KAD RINGKASAN -->
        <div class="summary-grid">

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-grid-3x3-gap"></i>
                    Jumlah Petak MPM
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahPetakMPM) ?>
                </div>

                <div class="summary-note">
                    Tahun Bazar <?= laporanLokasiEscape($tahunDipilih) ?>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-check-circle"></i>
                    Jumlah Petak Dipohon
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahDipohon) ?>
                </div>

                <div class="summary-note">
                    Permohonan berstatus Diluluskan sahaja
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-door-open"></i>
                    Jumlah Kekosongan
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahKekosongan) ?>
                </div>

                <div class="summary-note">
                    Petak MPM ditolak petak dipohon
                </div>
            </div>

        </div>

        <form
            method="GET"
            action="dashboard.php"
            class="year-filter">
            <input
                type="hidden"
                name="page"
                value="laporan_lokasi">

            <label for="tahun_laporan">
                Tahun Bazar
            </label>

            <select
                name="tahun_laporan"
                id="tahun_laporan"
                required>
                <?php if (empty($senaraiTahun)): ?>
                    <option value="">Tiada tahun</option>
                <?php else: ?>
                    <?php foreach ($senaraiTahun as $tahun): ?>
                        <option
                            value="<?= laporanLokasiEscape($tahun) ?>"
                            <?= $tahun === $tahunDipilih ? 'selected' : '' ?>>
                            <?= laporanLokasiEscape($tahun) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>

            <button type="submit" class="filter-button">
                <i class="bi bi-funnel"></i>
                Tapis
            </button>
        </form>

        <br>
        <!-- JADUAL MENGIKUT LOKASI -->
        <div class="report-table-card">

            <div class="table-heading">

                <h3>
                    Butiran Mengikut Lokasi
                    — <?= laporanLokasiEscape($tahunDipilih) ?>
                </h3>

                <a
                    href="cetak_borang_lokasi.php?tahun=<?= urlencode($tahunDipilih) ?>"
                    target="_blank"
                    class="filter-button"
                    style="text-decoration:none;">
                    <i class="bi bi-printer"></i>
                    Cetak Borang
                </a>

            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th style="width:60px;">Bil.</th>
                            <th>Lokasi Bazar</th>
                            <th class="text-center">Bil. Petak MPM</th>
                            <th class="text-center">Bil. Dipohon</th>
                            <th class="text-center">Kekosongan</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($senaraiLokasi)): ?>

                            <tr>
                                <td colspan="5" class="empty-state">
                                    Tiada rekod lokasi dijumpai.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($senaraiLokasi as $index => $lokasi): ?>

                                <tr>
                                    <td>
                                        <?= $index + 1 ?>
                                    </td>

                                    <td class="location-name">
                                        <?= laporanLokasiEscape(
                                            $lokasi['nama_lokasi']
                                        ) ?>
                                    </td>

                                    <td class="number-cell">
                                        <?= number_format(
                                            $lokasi['bil_petak_mpm']
                                        ) ?>
                                    </td>

                                    <td class="number-cell">
                                        <?= number_format(
                                            $lokasi['bil_dipohon']
                                        ) ?>
                                    </td>

                                    <td class="number-cell
                                        <?= $lokasi['kekosongan'] < 0
                                            ? 'negative-value'
                                            : 'empty-value' ?>">
                                        <?= number_format(
                                            $lokasi['kekosongan']
                                        ) ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                            <!-- JUMLAH KESELURUHAN -->
                            <tr class="total-row">
                                <td colspan="2">
                                    JUMLAH KESELURUHAN
                                </td>

                                <td class="number-cell">
                                    <?= number_format($jumlahPetakMPM) ?>
                                </td>

                                <td class="number-cell">
                                    <?= number_format($jumlahDipohon) ?>
                                </td>

                                <td class="number-cell
                                    <?= $jumlahKekosongan < 0
                                        ? 'negative-value'
                                        : 'empty-value' ?>">
                                    <?= number_format($jumlahKekosongan) ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>
        </div>

        <div class="report-footer">
            <span>
                Pengiraan berdasarkan permohonan berstatus Diluluskan sahaja.
            </span>

        </div>
</div>
<?php endif; ?>
</div>
    <?php endif; ?>

</div>
