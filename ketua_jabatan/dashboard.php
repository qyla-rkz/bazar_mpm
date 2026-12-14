<?php
ob_start();

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$page = $_GET['page'] ?? '';
$action = $_GET['action'] ?? '';



/* =========================================================
   CHECK LOGIN & ROLE (RBAC) + SESSION TIMEOUT
========================================================= */

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? ''), ['Ketua Jabatan', 'Super Admin'], true)) {
    if (($_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '')) === 'Staf') {
        header('Location: ../admin/dashboard.php');
        exit;
    }
    header('Location: ../login_administrator.php');
    exit;
}

enforceSessionTimeout(330, '../login_administrator.php?timeout=1');

/* =========================================================
   USER INFORMATION
========================================================= */

if (!empty($_SESSION['user_id'])) {
    $uStmt = $conn->prepare("SELECT nama, jawatan, emel, id_jabatan, id_staf, gambar, peranan, status FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $_SESSION['user_id']);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRes && $uRow = $uRes->fetch_assoc()) {
            if (($uRow['status'] ?? '') !== 'Aktif' || !in_array($uRow['peranan'] ?? '', ['Ketua Jabatan', 'Super Admin'], true)) {
                $uStmt->close();
                session_unset();
                session_destroy();
                header('Location: ../login_administrator.php');
                exit;
            }
            $_SESSION['user_nama'] = $uRow['nama'];
            $_SESSION['user_jawatan'] = $uRow['jawatan'];
            $_SESSION['user_emel'] = $uRow['emel'];
            $_SESSION['user_jabatan'] = $uRow['id_jabatan'];
            $_SESSION['user_staf'] = $uRow['id_staf'];
            $_SESSION['user_gambar'] = $uRow['gambar'] ?? '';
            $_SESSION['user_peranan'] = $uRow['peranan'];
            $_SESSION['peranan'] = $uRow['peranan'];
        } else {
            $uStmt->close();
            session_unset();
            session_destroy();
            header('Location: ../login_administrator.php');
            exit;
        }
        $uStmt->close();
    }
}

$nama = $_SESSION['user_nama'] ?? '';
$id_staf = $_SESSION['user_staf'] ?? '';
$jawatan = $_SESSION['user_jawatan'] ?? '';
$emel = $_SESSION['user_emel'] ?? '';
$id_jabatan = $_SESSION['user_jabatan'] ?? '';


$tahun_semasa = date('Y');


/* =====================================================
   JUMLAH PERMOHONAN TAHUN SEMASA
===================================================== */

$sql = "
    SELECT COUNT(*) AS jumlah
   FROM permohonan_bazar
    WHERE YEAR(created_at) = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $tahun_semasa);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$jumlah_permohonan = $row['jumlah'] ?? 0;

$stmt->close();

/* =====================================================
   STATUS MOHON BUKA KEMASKINI KEPADA SUPER ADMIN
===================================================== */
$badgeMohonBuka = 0;
$cntBukaSedang = 0;
$cResBuka = $conn->query("SELECT 
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Menunggu Kelulusan' THEN 1 ELSE 0 END) AS jml_menunggu,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Diluluskan' AND status = 'Perlu Kemaskini' THEN 1 ELSE 0 END) AS jml_sedang
FROM permohonan_bazar");
if ($cResBuka && $cRowBuka = $cResBuka->fetch_assoc()) {
    $badgeMohonBuka = (int)($cRowBuka['jml_menunggu'] ?? 0);
    $cntBukaSedang = (int)($cRowBuka['jml_sedang'] ?? 0);
}

/* =====================================================
   BILANGAN MENUNGGU KELULUSAN KETUA JABATAN & REKOD SAYA
===================================================== */
$badgeMenungguKelulusan = 0;
$resMk = $conn->query("SELECT COUNT(*) AS jml FROM permohonan_bazar WHERE status = 'Disemak'");
if ($resMk && $rowMk = $resMk->fetch_assoc()) {
    $badgeMenungguKelulusan = (int)($rowMk['jml'] ?? 0);
}
$resMkSim = $conn->query("SELECT COUNT(*) AS jml FROM permohonan_bazar orig INNER JOIN permohonan_bazar buyer ON buyer.id = orig.pembeli_permohonan_id WHERE orig.status_jual_semula = 'Menunggu Kelulusan' AND buyer.status = 'Diluluskan'");
if ($resMkSim && $rowMkSim = $resMkSim->fetch_assoc()) {
    $badgeMenungguKelulusan += (int)($rowMkSim['jml'] ?? 0);
}

$countDiluluskanSaya = 0;
$stmtSaya = $conn->prepare("SELECT COUNT(*) AS jml FROM permohonan_bazar WHERE status = 'Diluluskan' AND (diluluskan_oleh = ? OR diluluskan_oleh = ?)");
if ($stmtSaya) {
    $stmtSaya->bind_param("ss", $id_staf, $nama);
    $stmtSaya->execute();
    $rSaya = $stmtSaya->get_result()->fetch_assoc();
    $countDiluluskanSaya = (int)($rSaya['jml'] ?? 0);
    $stmtSaya->close();
}
/* =====================================================
   STATUS PERMOHONAN TAHUN SEMASA
===================================================== */

function kiraStatusPermohonan($conn, $status, $tahun)
{
    $sql = "
        SELECT COUNT(*) AS jumlah
        FROM permohonan_bazar
        WHERE status = ?
        AND YEAR(created_at) = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $status, $tahun);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $stmt->close();

    return $row['jumlah'] ?? 0;
}

$menunggu_semakan = kiraStatusPermohonan(
    $conn,
    'Menunggu Semakan',
    $tahun_semasa
);

$perlu_kemaskini = kiraStatusPermohonan(
    $conn,
    'Perlu Kemaskini',
    $tahun_semasa
);

$diluluskan = kiraStatusPermohonan(
    $conn,
    'Diluluskan',
    $tahun_semasa
);

/* =====================================================
   DATA GRAF: JUMLAH PERMOHONAN DITERIMA MENGIKUT TAHUN
===================================================== */
$grafSql = "
    SELECT 
        COALESCE(NULLIF(CAST(tahun_bazar AS UNSIGNED), 0), YEAR(created_at)) AS tahun_rekod,
        COUNT(*) AS total_diterima,
        SUM(CASE WHEN status = 'Diluluskan' THEN 1 ELSE 0 END) AS total_lulus,
        SUM(CASE WHEN status = 'Menunggu Semakan' THEN 1 ELSE 0 END) AS total_menunggu,
        SUM(CASE WHEN status IN ('Perlu Kemaskini', 'Kemaskini') THEN 1 ELSE 0 END) AS total_kemaskini,
        SUM(CASE WHEN status = 'Ditolak' THEN 1 ELSE 0 END) AS total_tolak
    FROM permohonan_bazar
    WHERE (tahun_bazar IS NOT NULL AND tahun_bazar > 0) OR (created_at IS NOT NULL AND YEAR(created_at) > 0)
    GROUP BY tahun_rekod
    ORDER BY tahun_rekod ASC
";
$grafRes = $conn->query($grafSql);
$yearlyStats = [];
if ($grafRes) {
    while ($gRow = $grafRes->fetch_assoc()) {
        $yr = (string)($gRow['tahun_rekod'] ?? '');
        if (!empty($yr) && is_numeric($yr)) {
            $yearlyStats[$yr] = [
                'tahun' => $yr,
                'total' => (int)($gRow['total_diterima'] ?? 0),
                'lulus' => (int)($gRow['total_lulus'] ?? 0),
                'menunggu' => (int)($gRow['total_menunggu'] ?? 0),
                'kemaskini' => (int)($gRow['total_kemaskini'] ?? 0),
                'tolak' => (int)($gRow['total_tolak'] ?? 0),
            ];
        }
    }
}

if (empty($yearlyStats)) {
    $curY = date('Y');
    $yearlyStats[$curY] = [
        'tahun' => $curY,
        'total' => $jumlah_permohonan,
        'lulus' => $diluluskan,
        'menunggu' => $menunggu_semakan,
        'kemaskini' => $perlu_kemaskini,
        'tolak' => 0
    ];
}

$grandTotalPermohonan = 0;
$grandTotalLulus = 0;
$maxTahun = '';
$maxVal = -1;

foreach ($yearlyStats as $yr => $d) {
    $grandTotalPermohonan += $d['total'];
    $grandTotalLulus += $d['lulus'];
    if ($d['total'] > $maxVal) {
        $maxVal = $d['total'];
        $maxTahun = $yr;
    }
}
$avgPerYear = count($yearlyStats) > 0 ? round($grandTotalPermohonan / count($yearlyStats), 1) : 0;
$overallRate = $grandTotalPermohonan > 0 ? round(($grandTotalLulus / $grandTotalPermohonan) * 100, 1) : 0;

$chartLabels = array_values(array_map('strval', array_keys($yearlyStats)));
$chartTotals = array_values(array_column($yearlyStats, 'total'));
$chartLulus = array_values(array_column($yearlyStats, 'lulus'));
$chartMenunggu = array_values(array_column($yearlyStats, 'menunggu'));
$chartKemaskini = array_values(array_column($yearlyStats, 'kemaskini'));
$chartTolak = array_values(array_column($yearlyStats, 'tolak'));
?>

<!DOCTYPE html>
<html lang="ms">

<head>
    <?php renderTabSessionGuard('logout.php'); ?>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Dashboard | SMART BAZAR@MUAR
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

    <!-- =====================================================
         CHART.JS CDN
    ====================================================== -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>


    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #F4F7F7;
            color: #263B3A;
        }



        .topbar {
            height: 100px;
            background: #FFFFFF;
            border-bottom: 1px solid #DCE6E4;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 35px;
            position: sticky;
            top: 0;
            z-index: 1000;
        }



        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-icon {
            display: flex;
            align-items: center;
            gap: 8px;
            background: transparent;
            height: 90px;
        }

        .brand-icon img {
            width: auto;
            height: 60px;
            object-fit: contain;
        }

        .brand-icon .logo-bazar {
            height: 90px;
            width: auto;
            object-fit: contain;
        }

        .brand-text h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #263B3A;
        }

        .brand-text span {
            display: block;
            margin-top: 3px;
            font-size: 11px;
            color: #71807E;
        }



        .user-top {
            position: relative;
            display: flex;
            align-items: center;
        }

        .user-top-btn {
            display: flex;
            align-items: center;
            gap: 12px;
            background: transparent;
            border: 1px solid transparent;
            border-radius: 999px;
            padding: 4px 6px 4px 12px;
            cursor: pointer;
            transition: background 0.2s ease, border-color 0.2s ease;
        }

        .user-top-btn:hover {
            background: #F4F7F7;
            border-color: #DCE6E4;
        }

        .user-top-dropdown {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 245px;
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 14px;
            box-shadow: 0 12px 28px rgba(38, 59, 58, 0.14);
            padding: 8px 0;
            display: none;
            z-index: 1100;
        }

        .user-top-dropdown.show {
            display: block;
        }

        .user-top-dropdown-header {
            padding: 10px 16px;
            border-bottom: 1px solid #EEF2F1;
            margin-bottom: 4px;
        }

        .user-top-dropdown-header strong {
            display: block;
            font-size: 14px;
            color: #263B3A;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .user-top-dropdown-header span {
            display: block;
            font-size: 11.5px;
            color: #71807E;
            margin-top: 2px;
        }

        .user-top-dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            font-size: 13.5px;
            font-weight: 500;
            color: #334155;
            text-decoration: none;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .user-top-dropdown-item:hover {
            background: #F4F7F7;
            color: #2F8178;
        }

        .user-top-dropdown-item i {
            font-size: 16px;
            width: 20px;
            text-align: center;
        }

        .user-top-dropdown-divider {
            height: 1px;
            background: #EEF2F1;
            margin: 5px 0;
        }

        .user-top-dropdown-item.item-logout {
            color: #dc2626;
        }

        .user-top-dropdown-item.item-logout:hover {
            background: #fef2f2;
            color: #b91c1c;
        }

        .user-info {
            text-align: right;
        }

        .user-info strong {
            display: block;
            font-size: 14px;
            color: #263B3A;
        }

        .user-info span {
            display: block;
            margin-top: 3px;
            font-size: 11px;
            color: #71807E;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #2F8178;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            font-weight: 600;
        }


        .page-wrapper {
            display: flex;
            min-height: calc(100vh - 100px);
            background: #F4F7F7;
        }



        .sidebar {
            width: 255px;
            background: #E8F0EF;
            border: none;
            border-right: 1px solid #DCE6E4;
            padding: 25px 16px 36px;
            flex-shrink: 0;
            margin: 0;
            border-radius: 0;
            position: sticky;
            top: 100px;
            height: calc(100vh - 100px);
            height: calc(100dvh - 100px);
            max-height: calc(100dvh - 100px);
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            z-index: 100;
        }

        .sidebar::-webkit-scrollbar {
            width: 5px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: transparent;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }



        .sidebar-title {
            font-size: 11px;
            font-weight: 700;
            color: #667774;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 4px 14px 12px;
            margin-bottom: 5px;
        }



        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            margin-bottom: 5px;
            border-radius: 10px;
            color: #536563;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;

            transition:
                background 0.2s ease,
                color 0.2s ease,
                box-shadow 0.2s ease;
        }

        .sidebar-link i {
            font-size: 16px;
            width: 20px;
            text-align: center;
        }



        .sidebar-link:hover {
            background: #F4F7F7;
            color: #2F8178;
        }




        .sidebar-link.active {
            background: #E2F0EE;
            color: #2F8178;
            font-weight: 600;

            box-shadow:
                0 2px 8px rgba(47, 129, 120, 0.08);
        }

        .sidebar-link.active i {
            color: #2F8178;
        }


        .sidebar-divider {
            height: 1px;
            background: #D3E0DE;
            margin: 18px 10px;
        }



        .sidebar-link.logout {
            color: #8B6562;
        }

        .sidebar-link.logout:hover {
            background: #F7EEEE;
            color: #7A5350;
        }

        .content {
            flex: 1;
            min-width: 0;
        }

        .main {
            max-width: 1250px;
            margin: 0 auto;
            padding: 35px 30px 50px;
        }



        .welcome {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            padding: 28px 30px;
            margin-bottom: 28px;

            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .welcome-text h1 {
            margin: 0;
            font-size: 25px;
            color: #263B3A;
        }

        .welcome-text p {
            margin: 8px 0 0;
            color: #71807E;
            font-size: 14px;
        }


        .welcome-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;

            background: #E2F0EE;
            color: #2F8178;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 32px;
            flex-shrink: 0;
        }


        .section-title {

            margin: 0 0 15px;
            font-size: 18px;
            font-weight: 700;
            color: #263B3A;
        }



        .stat-card {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;

            padding: 20px 22px;
            min-height: 110px;

            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 15px;
            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                border-color 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);

            border-color: #B9D4D0;

            box-shadow:
                0 8px 22px rgba(38, 59, 58, 0.07);
        }


        /* =====================================================
   STAT ICON
===================================================== */

        .stat-icon {
            width: 52px;
            height: 52px;

            min-width: 52px;

            border-radius: 14px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 24px;
        }


        /* =====================================================
   ICON COLOURS
===================================================== */

        /* Jumlah Permohonan - Teal */

        .stat-card:nth-child(1) .stat-icon {
            background: #DFF3EF;
            color: #168C7E;
        }


        /* Menunggu Semakan - Orange */

        .stat-card:nth-child(2) .stat-icon {
            background: #FFF1D6;
            color: #D99000;
        }


        /* Perlu Kemaskini - Purple */

        .stat-card:nth-child(3) .stat-icon {
            background: #E8E4FF;
            color: #6956C7;
        }


        /* Diluluskan - Green */

        .stat-card:nth-child(4) .stat-icon {
            background: #DDF5E7;
            color: #219653;
        }


        /* =====================================================
   STAT CONTENT
===================================================== */

        .stat-content {
            flex: 1;

            display: flex;
            flex-direction: column;
            justify-content: center;

            min-width: 0;
        }


        /* =====================================================
   STAT TITLE
===================================================== */

        .stat-title {
            font-size: 13px;
            color: #71807E;

            margin-bottom: 5px;

            line-height: 1.4;
        }


        /* =====================================================
   STAT NUMBER
===================================================== */

        .stat-number {
            width: 100%;

            font-size: 28px;
            font-weight: 700;

            color: #263B3A;

            line-height: 1.2;

            text-align: center;
        }

        .quick-card {
            display: block;
            margin-top: 0px;
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;

            padding: 24px;

            text-decoration: none;
            color: inherit;

            height: 100%;

            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                border-color 0.2s ease;
        }

        .quick-card:hover {
            transform: translateY(-2px);

            border-color: #B9D4D0;

            box-shadow:
                0 8px 22px rgba(38, 59, 58, 0.07);
        }



        .quick-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;

            background: #E2F0EE;
            color: #2F8178;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 23px;
            margin-bottom: 16px;
        }

        .quick-card h3 {
            margin: 0;
            font-size: 16px;
            color: #263B3A;
            font-weight: 700;
        }

        .quick-card p {
            margin: 7px 0 0;
            font-size: 13px;
            line-height: 1.5;
            color: #71807E;
        }

        /* =====================================================
           YEARLY CHART CARD & ANALYTICS
        ===================================================== */
        .yearly-chart-card {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 4px 18px rgba(38, 59, 58, 0.05);
            margin-top: 25px;
            transition: box-shadow 0.2s ease;
        }

        .chart-header-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: #E6F4F1;
            color: #0F766E;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }

        .kpi-mini-card {
            background: #F8FAFA;
            border: 1px solid #E5EBEA;
            border-radius: 14px;
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 14px;
            height: 100%;
            transition: all 0.2s ease;
        }

        .kpi-mini-card:hover {
            background: #FFFFFF;
            border-color: #0F766E;
            box-shadow: 0 6px 16px rgba(15, 118, 110, 0.08);
            transform: translateY(-2px);
        }

        .kpi-mini-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

        .kpi-mini-val {
            font-size: 19px;
            font-weight: 800;
            color: #1E293B;
            line-height: 1.2;
        }

        .kpi-mini-lbl {
            font-size: 11px;
            font-weight: 700;
            color: #64748B;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 3px;
        }

        .kpi-mini-sub {
            font-size: 11px;
            color: #94A3B8;
        }

        .chart-canvas-wrapper {
            position: relative;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 18px;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
        }

        .print-only-header {
            display: none;
        }

        @media print {
            /* Sembunyikan semua elemen dashboard kecuali seksyen laporan graf */
            .topbar,
            .sidebar,
            .welcome,
            .main > .section-title,
            .main > .row,
            .btn-print-hide,
            .mobile-menu-btn,
            .footer {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: hidden !important;
            }

            body {
                background: #FFFFFF !important;
                padding: 0 !important;
                margin: 0 !important;
                font-family: 'Segoe UI', Tahoma, Arial, sans-serif !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .page-wrapper {
                display: block !important;
                min-height: auto !important;
                background: #FFFFFF !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .main {
                display: block !important;
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .yearly-chart-card {
                display: block !important;
                border: none !important;
                box-shadow: none !important;
                padding: 5mm 10mm !important;
                margin: 0 !important;
                width: 100% !important;
                background: #FFFFFF !important;
            }

            .print-only-header {
                display: block !important;
                margin-bottom: 24px !important;
            }

            .chart-canvas-wrapper {
                border: 1px solid #CBD5E1 !important;
                padding: 12px !important;
                box-shadow: none !important;
                height: 380px !important;
                page-break-inside: avoid;
            }

            .kpi-mini-card {
                border: 1px solid #CBD5E1 !important;
                background: #F8FAFC !important;
                box-shadow: none !important;
                page-break-inside: avoid;
            }

            .table-responsive {
                overflow: visible !important;
                page-break-inside: avoid;
            }

            @page {
                size: A4 portrait;
                margin: 10mm 8mm;
            }
        }


        .footer {
            text-align: center;
            padding: 25px;

            color: #71807E;
            font-size: 12px;

            border-top: 1px solid #DCE6E4;

            margin-top: 20px;

            background: #FFFFFF;
        }

        .footer strong {
            color: #536563;
        }

        .mobile-menu-btn {
            display: none;
        }

        @media (max-width: 900px) {

            .sidebar {
                width: 210px;
            }

            .main {
                padding: 30px 20px 45px;
            }
        }



        @media (max-width: 768px) {

            .topbar {
                height: 85px;
                padding: 0 18px;
            }

            .page-wrapper {
                min-height: calc(100vh - 85px);
            }


            /* Logo */

            .brand-icon {
                height: 75px;
            }

            .brand-icon img {
                height: 48px;
            }

            .brand-icon .logo-bazar {
                height: 65px;
            }

            .brand-text {
                display: none;
            }


            /* User */

            .user-info {
                display: none;
            }

            .user-top-btn {
                padding: 3px;
                gap: 0;
            }


            /* Mobile button */

            .mobile-menu-btn {
                display: inline-flex;

                align-items: center;
                justify-content: center;

                width: 40px;
                height: 40px;

                border: 1px solid #DCE6E4;
                border-radius: 10px;

                background: #FFFFFF;
                color: #2F8178;

                font-size: 20px;

                margin-right: 8px;

                cursor: pointer;
            }


            .topbar {
                justify-content: space-between;
            }


            /* Sidebar */

            .sidebar {
                position: fixed;

                top: 85px;
                bottom: 0;
                left: -260px;

                width: 245px;
                height: auto;
                max-height: calc(100dvh - 85px);

                z-index: 999;

                transition: left 0.25s ease;

                overflow-y: auto;
                overscroll-behavior: contain;
                -webkit-overflow-scrolling: touch;
                touch-action: pan-y;

                margin: 0;
                padding: 20px 14px 48px;

                border-radius: 0 16px 16px 0;

                box-shadow:
                    5px 0 20px rgba(38, 59, 58, 0.10);
            }

            .sidebar.show {
                left: 0;
            }


            /* Content */

            .content {
                width: 100%;
            }

            .main {
                padding: 25px 15px 40px;
            }


            /* Welcome */

            .welcome {
                padding: 22px;
            }

            .welcome-text h1 {
                font-size: 21px;
            }

            .welcome-icon {
                width: 55px;
                height: 55px;

                font-size: 25px;
            }
        }



        @media (max-width: 500px) {

            .brand-icon {
                gap: 4px;
            }

            .brand-icon img {
                height: 42px;
            }

            .brand-icon .logo-bazar {
                height: 58px;
            }


            .welcome {
                align-items: flex-start;
            }

            .welcome-icon {
                width: 50px;
                height: 50px;

                font-size: 22px;
            }
        }
    </style>

</head>


<body>


    <!-- =========================================================
         HEADER
    ========================================================== -->

    <header class="topbar">

        <div class="brand">

            <!-- Mobile Menu Button -->

            <button
                type="button"
                class="mobile-menu-btn"
                id="mobileMenuBtn">

                <i class="bi bi-list"></i>

            </button>


            <!-- Logos -->

            <div class="brand-icon">

                <img
                    src="../assets/images/logo1.webp"
                    alt="Logo MPM">

                <img
                    src="../assets/images/logo.png"
                    alt="Logo Bazar"
                    class="logo-bazar">

                <img
                    src="../assets/images/logo2.webp"
                    alt="Logo">

            </div>


            <!-- Brand Text -->

            <div class="brand-text">

                <h2>
                    SMART BAZAR@MUAR
                </h2>

                <span>
                    Majlis Perbandaran Muar
                </span>

            </div>

        </div>


        <!-- User -->
        <?php
        $kjTopManualPdf = '';
        if (file_exists(__DIR__ . '/../assets/docs/manual_ketua_jabatan.pdf')) {
            $kjTopManualPdf = '../assets/docs/manual_ketua_jabatan.pdf';
        } elseif (file_exists(__DIR__ . '/../assets/docs/manual_pengguna.pdf')) {
            $kjTopManualPdf = '../assets/docs/manual_pengguna.pdf';
        }
        ?>
        <div class="user-top">

            <button type="button" class="user-top-btn" id="userDropdownBtn" onclick="toggleTopUserDropdown(event)" aria-label="Menu Profil" aria-expanded="false">

                <div class="user-info">

                    <strong>
                        <?php echo htmlspecialchars($nama); ?>
                    </strong>

                    <span>
                        ID Staf:
                        <?php echo htmlspecialchars($id_staf); ?>
                    </span>

                </div>


                <div class="user-avatar" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                    <?php
                    $userGambar = $_SESSION['user_gambar'] ?? '';
                    if (!empty($userGambar) && file_exists(__DIR__ . '/../' . ltrim($userGambar, '/'))):
                    ?>
                        <img src="../<?= htmlspecialchars(ltrim($userGambar, '/')) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                        <?= htmlspecialchars(strtoupper(substr($nama, 0, 1))) ?>
                    <?php endif; ?>
                </div>

            </button>

            <div class="user-top-dropdown" id="userTopDropdown">
                <div class="user-top-dropdown-header">
                    <strong><?= htmlspecialchars($nama) ?></strong>
                    <span>ID Staf: <?= htmlspecialchars($id_staf) ?></span>
                </div>
                <a href="dashboard.php?page=profil" class="user-top-dropdown-item">
                    <i class="bi bi-person-circle" style="color: #0d6efd;"></i>
                    <span>Profil</span>
                </a>
                <?php if ($kjTopManualPdf !== ''): ?>
                    <a href="<?= htmlspecialchars($kjTopManualPdf, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="user-top-dropdown-item">
                        <i class="bi bi-file-earmark-pdf-fill" style="color: #dc2626;"></i>
                        <span>Manual Pengguna (PDF)</span>
                    </a>
                <?php else: ?>
                    <a href="javascript:void(0)" class="user-top-dropdown-item" onclick="alert('Fail Manual Pengguna Ketua Jabatan (PDF) akan dimuat naik tidak lama lagi.');">
                        <i class="bi bi-file-earmark-pdf-fill" style="color: #dc2626;"></i>
                        <span>Manual Pengguna (PDF)</span>
                    </a>
                <?php endif; ?>
                <div class="user-top-dropdown-divider"></div>
                <a href="logout.php" class="user-top-dropdown-item item-logout" onclick="return confirm('Adakah anda pasti ingin log keluar daripada sistem?');">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Log Keluar</span>
                </a>
            </div>

        </div>

    </header>


    <!-- =========================================================
         PAGE WRAPPER
    ========================================================== -->

    <div class="page-wrapper">


        <!-- =====================================================
             SIDEBAR
        ====================================================== -->

        <aside class="sidebar" id="sidebar">


            <div class="sidebar-title">

                Menu Utama

            </div>


            <nav class="sidebar-menu">


                <!-- Dashboard -->
                <a href="dashboard.php"
                    class="sidebar-link <?= $page == '' ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2"></i>
                    <span>Dashboard</span>
                </a>

                <!-- Permohonan (Semak & Lulus) -->
                <a href="dashboard.php?page=semak"
                    class="sidebar-link <?= ($page == 'semak' || $page == 'semak_detail' || $page == 'semak_action') ? 'active' : '' ?>">
                    <i class="bi bi-file-earmark-check"></i>
                    <span>Semak &amp; Lulus</span>
                    <?php if ($badgeMenungguKelulusan > 0): ?>
                        <span class="badge bg-primary text-white ms-auto" style="font-size: 10px; font-weight: 700; border-radius: 8px; padding: 2px 6px;" title="<?= $badgeMenungguKelulusan ?> permohonan telah disemak staf dan menunggu kelulusan anda">
                            <?= $badgeMenungguKelulusan ?>
                        </span>
                    <?php elseif ($badgeMohonBuka > 0): ?>
                        <span class="badge bg-warning text-dark ms-auto" style="font-size: 10px; font-weight: 700; border-radius: 8px; padding: 2px 6px;" title="<?= $badgeMohonBuka ?> permohonan sedang menunggu kelulusan Super Admin">
                            <?= $badgeMohonBuka ?>
                        </span>
                    <?php endif; ?>
                </a>

                <!-- Rekod Kelulusan Ketua Jabatan -->
                <a href="dashboard.php?page=rekod_kelulusan"
                    class="sidebar-link <?= $page == 'rekod_kelulusan' ? 'active' : '' ?>">
                    <i class="bi bi-patch-check-fill"></i>
                    <span>Rekod Kelulusan</span>
                    <?php if ($countDiluluskanSaya > 0): ?>
                        <span class="badge bg-success text-white ms-auto" style="font-size: 10px; font-weight: 700; border-radius: 8px; padding: 2px 6px;" title="<?= $countDiluluskanSaya ?> permohonan telah anda luluskan">
                            <?= $countDiluluskanSaya ?>
                        </span>
                    <?php endif; ?>
                </a>

                <!-- Laporan -->
                <a href="dashboard.php?page=laporan"
                    class="sidebar-link <?= in_array($page, ['laporan', 'laporan_permohonan', 'laporan_lokasi']) ? 'active' : '' ?>">
                    <i class="bi bi-bar-chart"></i>
                    <span>Laporan</span>
                </a>


                <div class="sidebar-divider"></div>

                <!-- Profil -->
                <a href="dashboard.php?page=profil"
                    class="sidebar-link <?= $page == 'profil' ? 'active' : '' ?>">
                    <i class="bi bi-person"></i>
                    <span>Profil</span>
                </a>

                <!-- Manual Pengguna (PDF) -->
                <?php
                $kjManualPdf = '';
                if (file_exists(__DIR__ . '/../assets/docs/manual_ketua_jabatan.pdf')) {
                    $kjManualPdf = '../assets/docs/manual_ketua_jabatan.pdf';
                } elseif (file_exists(__DIR__ . '/../assets/docs/manual_pengguna.pdf')) {
                    $kjManualPdf = '../assets/docs/manual_pengguna.pdf';
                }
                ?>
                <?php if ($kjManualPdf !== ''): ?>
                    <a href="<?= htmlspecialchars($kjManualPdf, ENT_QUOTES, 'UTF-8') ?>"
                        target="_blank"
                        class="sidebar-link">
                        <i class="bi bi-file-earmark-pdf"></i>
                        <span>Manual Pengguna</span>
                    </a>
                <?php else: ?>
                    <a href="javascript:void(0)"
                        class="sidebar-link"
                        onclick="alert('Fail Manual Pengguna Ketua Jabatan (PDF) akan dimuat naik tidak lama lagi.');">
                        <i class="bi bi-file-earmark-pdf"></i>
                        <span>Manual Pengguna</span>
                    </a>
                <?php endif; ?>

                <!-- Log Keluar -->

                <a
                    href="logout.php"
                    class="sidebar-link logout"
                    onclick="return confirm('Adakah anda pasti ingin log keluar daripada sistem?');">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Log Keluar</span>
                </a>



            </nav>

        </aside>


        <!-- =====================================================
             CONTENT
        ====================================================== -->

        <div class="content">


            <!-- =================================================
                 MAIN
            ================================================== -->

            <main class="main">

                <?php

                if ($page == 'semak' || $page == 'semak_detail' || $page == 'semak_action') {

                    include '../admin/semak.php';
                } elseif ($page == 'rekod_kelulusan') {

                    include 'rekod_kelulusan.php';
                } elseif ($page == 'senarai_kelulusan' || $page == 'kelulusan_kuota') {

                    // Alihkan ke Laporan tab Senarai Keseluruhan
                    header('Location: dashboard.php?page=laporan&tab=overall');
                    exit;
                } elseif ($page == 'laporan' || $page == 'laporan_permohonan' || $page == 'laporan_lokasi') {

                    include '../admin/laporan.php';
                } elseif ($page == 'profil') {

                    include '../admin/profil.php';
                } else {
                ?>
                    <!-- =============================================
                     WELCOME
                ============================================== -->

                    <section class="welcome">

                        <div class="welcome-text">

                            <h1>

                                Selamat Datang,
                                <?php echo htmlspecialchars($nama); ?>

                            </h1>

                            <p>

                                SMART BAZAR@MUAR - Majlis Perbandaran Muar.

                            </p>

                        </div>


                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <?php if ($kjManualPdf !== ''): ?>
                                <a href="<?= htmlspecialchars($kjManualPdf, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn btn-sm fw-bold d-inline-flex align-items-center gap-2 shadow-sm px-3 py-2" style="background: #00897b; color: #ffffff; border-radius: 10px; font-size: 0.85rem; text-decoration: none;">
                                    <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                                </a>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm fw-bold d-inline-flex align-items-center gap-2 shadow-sm px-3 py-2" style="background: #00897b; color: #ffffff; border-radius: 10px; font-size: 0.85rem;" onclick="alert('Fail Manual Pengguna Ketua Jabatan (PDF) akan dimuat naik tidak lama lagi.');">
                                    <i class="bi bi-file-earmark-pdf-fill"></i> Manual Pengguna (PDF)
                                </button>
                            <?php endif; ?>
                            <div class="welcome-icon">
                                <i class="bi bi-grid-1x2"></i>
                            </div>
                        </div>

                    </section>


                    <!-- =============================================
                     STATISTICS
                ============================================== -->

                    <h2 class="section-title">

                        Ringkasan Permohonan

                    </h2>

                    <?php if ($badgeMenungguKelulusan > 0): ?>
                        <div style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); border: 1.5px solid #a5b4fc; border-radius: 14px; padding: 16px 20px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div style="display: flex; align-items: center; gap: 14px;">
                                <div style="width: 44px; height: 44px; border-radius: 12px; background: #4f46e5; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                                    <i class="bi bi-check2-all"></i>
                                </div>
                                <div>
                                    <div style="font-weight: 800; color: #312e81; font-size: 15px;">
                                        <?= $badgeMenungguKelulusan ?> Permohonan Telah Disemak Staf &amp; Menunggu Kelulusan Anda
                                    </div>
                                    <div style="font-size: 13px; color: #4338ca; margin-top: 2px;">
                                        Sila semak dan berikan kelulusan rasmi bagi permohonan yang telah ditandakan disemak oleh staf.
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <a href="dashboard.php?page=semak&tab=disemak" class="btn btn-sm text-white fw-semibold px-3 py-2 rounded-3" style="background: #4f46e5;">
                                    <i class="bi bi-arrow-right-circle me-1"></i> Semak &amp; Lulus Sekarang
                                </a>
                                <a href="dashboard.php?page=rekod_kelulusan" class="btn btn-sm btn-outline-primary fw-semibold px-3 py-2 rounded-3">
                                    <i class="bi bi-patch-check me-1"></i> Rekod Kelulusan Saya (<?= $countDiluluskanSaya ?>)
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($badgeMohonBuka > 0 || $cntBukaSedang > 0): ?>
                        <div class="alert alert-warning d-flex align-items-center justify-content-between p-3 mb-4 rounded-3 shadow-sm border-warning flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-3">
                                <div style="font-size: 1.8rem; color: #b45309;"><i class="bi bi-hourglass-split"></i></div>
                                <div>
                                    <h5 class="mb-1 fw-bold text-dark" style="font-size: 0.95rem;">Penjejakan Permohonan Buka Kemas Kini</h5>
                                    <p class="mb-0 text-muted small">
                                        <?php if ($badgeMohonBuka > 0): ?>
                                            Terdapat <strong><?= $badgeMohonBuka ?></strong> permohonan yang anda pohon sedang <strong>menunggu tindakan Super Admin</strong>.
                                        <?php endif; ?>
                                        <?php if ($cntBukaSedang > 0): ?>
                                            <strong><?= $cntBukaSedang ?></strong> permohonan telah dibuka oleh Super Admin dan <strong>sedang dikemaskini oleh pemohon</strong>.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($badgeMohonBuka > 0): ?>
                                    <a href="dashboard.php?page=semak&buka=menunggu" class="btn btn-sm btn-warning text-dark fw-bold px-3 py-1 shadow-sm rounded-2 text-nowrap">
                                        <i class="bi bi-hourglass-split"></i> Menunggu Super Admin (<?= $badgeMohonBuka ?>)
                                    </a>
                                <?php endif; ?>
                                <?php if ($cntBukaSedang > 0): ?>
                                    <a href="dashboard.php?page=semak&buka=sedang" class="btn btn-sm btn-outline-dark fw-bold px-3 py-1 shadow-sm rounded-2 text-nowrap">
                                        <i class="bi bi-pencil-square"></i> Sedang Dikemaskini Pemohon (<?= $cntBukaSedang ?>)
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>


                    <div class="row g-4 mb-4">


                        <!-- Jumlah Permohonan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-file-earmark-text">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">
                                        Jumlah Permohonan (<?php echo date('Y'); ?>)
                                    </div>

                                    <div class="stat-number">

                                        <?php echo $jumlah_permohonan; ?>

                                    </div>

                                </div>
                            </div>
                        </div>


                        <!-- Menunggu Semakan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-hourglass-split">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Menunggu Semakan

                                    </div>

                                    <div class="stat-number">
                                        <?php echo $menunggu_semakan; ?>
                                    </div>

                                </div>
                            </div>
                        </div>


                        <!-- Perlu Kemaskini -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-pencil-square">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Perlu Kemaskini

                                    </div>

                                    <div class="stat-number">
                                        <?php echo $perlu_kemaskini; ?>
                                    </div>

                                </div>
                            </div>

                        </div>


                        <!-- Diluluskan -->

                        <div class="col-12 col-sm-6 col-xl-3">

                            <div class="stat-card">

                                <div class="stat-icon">

                                    <i
                                        class="bi bi-check-circle">
                                    </i>

                                </div>
                                <div class="stat-content">

                                    <div class="stat-title">

                                        Diluluskan

                                        <div class="stat-number">
                                            <?php echo $diluluskan; ?>
                                        </div>

                                    </div>
                                </div>
                            </div>


                        </div>

                    </div>
                    <!-- =============================================
                         GRAF JUMLAH PERMOHONAN MENGIKUT TAHUN
                    ============================================== -->
                    <div class="yearly-chart-card mb-4" id="sectionGrafTahunan">

                        <!-- Print Only Letterhead -->
                        <div class="print-only-header text-center mb-4 pb-3 border-bottom border-2 border-dark">
                            <img src="../assets/images/logo.png" alt="MPM" style="height: 70px; margin-bottom: 8px; object-fit:contain;" onerror="this.src='../logo.png'">
                            <h2 style="font-size: 16pt; font-weight: 800; margin: 0; text-transform: uppercase;">MAJLIS PERBANDARAN MUAR</h2>
                            <h4 style="font-size: 13pt; font-weight: 700; color: #0f766e; margin: 4px 0 0; text-transform: uppercase;">LAPORAN JUMLAH PERMOHONAN BAZAR RAMADAN MENGIKUT TAHUN</h4>
                            <p style="font-size: 10pt; color: #64748b; margin: 2px 0 0;">Unit Pelesenan &amp; Pengurusan Bazar Ramadan MPM | Tarikh Cetakan: <?= date('d/m/Y H:i:s') ?></p>
                        </div>

                        <!-- Card Header -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 pb-3 border-bottom btn-print-hide">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="chart-header-icon">
                                        <i class="bi bi-bar-chart-line-fill"></i>
                                    </div>
                                    <div>
                                        <h2 class="section-title mb-0" style="font-size: 20px;">Graf Jumlah Permohonan Diterima Mengikut Tahun</h2>
                                        <p class="text-muted mb-0 small" style="font-size: 12.5px;">Statistik perbandingan bilangan permohonan yang didaftarkan dalam sistem bagi setiap tahun</p>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-2 flex-wrap btn-print-hide">
                                <div class="btn-group btn-group-sm shadow-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary active" id="btnChartLine" onclick="setChartType('line')">
                                        <i class="bi bi-graph-up me-1"></i> Garisan
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary" id="btnChartBar" onclick="setChartType('bar')">
                                        <i class="bi bi-bar-chart-fill me-1"></i> Bar
                                    </button>
                                </div>

                                <button type="button" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-2 px-3 py-2 shadow-sm rounded-3 fw-semibold" onclick="cetakGrafTahunan()" title="Cetak Graf Terus">
                                    <i class="bi bi-printer-fill"></i> Cetak Graf
                                </button>

                                <a href="../admin/cetak_graf_permohonan.php" target="_blank" class="btn btn-sm text-white d-inline-flex align-items-center gap-2 px-3 py-2 shadow-sm rounded-3 fw-semibold" style="background:#0f766e;" title="Buka Dokumen Cetakan Rasmi">
                                    <i class="bi bi-file-earmark-text-fill"></i> Cetak Dokumen Rasmi
                                </a>
                            </div>
                        </div>

                        <!-- Mini KPI Cards -->
                        <div class="row g-3 mb-4">
                            <div class="col-6 col-md-3">
                                <div class="kpi-mini-card">
                                    <div class="kpi-mini-icon" style="background: #e0f2fe; color: #0284c7;">
                                        <i class="bi bi-folder2-open"></i>
                                    </div>
                                    <div>
                                        <div class="kpi-mini-val"><?= number_format($grandTotalPermohonan) ?></div>
                                        <div class="kpi-mini-lbl">Jumlah Rekod</div>
                                        <div class="kpi-mini-sub">Semua Tahun</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="kpi-mini-card">
                                    <div class="kpi-mini-icon" style="background: #fef3c7; color: #d97706;">
                                        <i class="bi bi-trophy-fill"></i>
                                    </div>
                                    <div>
                                        <div class="kpi-mini-val">Tahun <?= htmlspecialchars($maxTahun) ?></div>
                                        <div class="kpi-mini-lbl">Tahun Tertinggi</div>
                                        <div class="kpi-mini-sub"><?= number_format($maxVal) ?> Permohonan</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="kpi-mini-card">
                                    <div class="kpi-mini-icon" style="background: #f1f5f9; color: #475569;">
                                        <i class="bi bi-calculator"></i>
                                    </div>
                                    <div>
                                        <div class="kpi-mini-val"><?= number_format($avgPerYear, 1) ?></div>
                                        <div class="kpi-mini-lbl">Purata / Tahun</div>
                                        <div class="kpi-mini-sub"><?= count($yearlyStats) ?> Tahun Direkodkan</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="kpi-mini-card">
                                    <div class="kpi-mini-icon" style="background: #ecfdf5; color: #059669;">
                                        <i class="bi bi-patch-check-fill"></i>
                                    </div>
                                    <div>
                                        <div class="kpi-mini-val text-success"><?= $overallRate ?>%</div>
                                        <div class="kpi-mini-lbl">Kadar Diluluskan</div>
                                        <div class="kpi-mini-sub"><?= number_format($grandTotalLulus) ?> Layak</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Canvas Graf -->
                        <div class="chart-canvas-wrapper p-3 mb-4 rounded-3" style="background:#ffffff; border:1px solid #e2e8f0;">
                            <canvas id="grafPermohonanTahunan" style="max-height: 350px; width:100%;"></canvas>
                        </div>

                        <!-- Jadual Data Ringkasan Mengikut Tahun -->
                        <div class="chart-table-section">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h5 class="mb-0 fw-bold text-dark" style="font-size: 15px;">
                                    <i class="bi bi-table text-teal me-1" style="color:#0f766e;"></i> Ringkasan Data Statistik Mengikut Tahun
                                </h5>
                                <span class="badge bg-light text-dark border"><?= count($yearlyStats) ?> Tahun</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 13px;">
                                    <thead style="background: #f8fafc; color: #1e293b; text-align: center;">
                                        <tr>
                                            <th style="width: 100px;">Tahun</th>
                                            <th>Jumlah Diterima</th>
                                            <th>Lulus</th>
                                            <th>Tolak</th>
                                            <th style="width: 130px;">Kadar Lulus (%)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($yearlyStats as $yr => $data): ?>
                                            <?php
                                            $rate = $data['total'] > 0 ? round(($data['lulus'] / $data['total']) * 100, 1) : 0;
                                            ?>
                                            <tr>
                                                <td class="text-center fw-bold" style="background:#f8fafc;">
                                                    <i class="bi bi-calendar3 me-1 text-primary"></i><?= htmlspecialchars($yr) ?>
                                                </td>
                                                <td class="text-center fw-bold text-dark">
                                                    <span class="badge rounded-pill bg-light text-dark border px-3 py-1" style="font-size:13px;">
                                                        <?= number_format($data['total']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill">
                                                        <?= number_format($data['lulus']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill">
                                                        <?= number_format($data['tolak']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" style="height: 6px;">
                                                            <div class="progress-bar bg-success" role="progressbar" style="width: <?= $rate ?>%;" aria-valuenow="<?= $rate ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                        <span class="fw-bold text-dark small" style="min-width: 38px; text-align: right;"><?= $rate ?>%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div>


                <?php
                }
                ?>

            </main>

        </div>

    </div>


    <!-- =========================================================
         BOOTSTRAP JS
    ========================================================== -->

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
    </script>


    <!-- =========================================================
         SIDEBAR MOBILE
    ========================================================== -->

    <script>
        const mobileMenuBtn =
            document.getElementById('mobileMenuBtn');

        const sidebar =
            document.getElementById('sidebar');

        if (mobileMenuBtn && sidebar) {
            mobileMenuBtn.addEventListener(
                'click',
                function(e) {
                    e.stopPropagation();
                    const dd = document.getElementById('userTopDropdown');
                    if (dd) dd.classList.remove('show');
                    sidebar.classList.toggle('show');
                }
            );
        }

        function toggleTopUserDropdown(event) {
            if (event) event.stopPropagation();
            if (sidebar) sidebar.classList.remove('show');
            const dd = document.getElementById('userTopDropdown');
            const btn = document.getElementById('userDropdownBtn');
            if (!dd) return;
            const isOpen = dd.classList.toggle('show');
            if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        document.addEventListener('click', function(e) {
            const dd = document.getElementById('userTopDropdown');
            const btn = document.getElementById('userDropdownBtn');
            if (dd && dd.classList.contains('show')) {
                if (!dd.contains(e.target) && (!btn || !btn.contains(e.target))) {
                    dd.classList.remove('show');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                }
            }
            if (sidebar && sidebar.classList.contains('show')) {
                if (!sidebar.contains(e.target) && (!mobileMenuBtn || !mobileMenuBtn.contains(e.target))) {
                    sidebar.classList.remove('show');
                }
            }
        });

        // =====================================================
        // INISIALISASI GRAF PERMOHONAN MENGIKUT TAHUN
        // =====================================================
        let yearlyChart = null;
        let currentChartType = 'line';

        const chartLabels = <?= json_encode($chartLabels) ?>;
        const chartTotals = <?= json_encode($chartTotals) ?>;
        const chartLulus = <?= json_encode($chartLulus) ?>;
        const chartMenunggu = <?= json_encode($chartMenunggu) ?>;
        const chartKemaskini = <?= json_encode($chartKemaskini) ?>;
        const chartTolak = <?= json_encode($chartTolak) ?>;

        function renderYearlyChart(type) {
            const canvasEl = document.getElementById('grafPermohonanTahunan');
            if (!canvasEl) return;

            const ctx = canvasEl.getContext('2d');

            if (yearlyChart) {
                yearlyChart.destroy();
            }

            const datasets = type === 'line' ? [
                {
                    label: 'Total Pemohon',
                    data: chartTotals,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.08)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointBackgroundColor: '#2563eb',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                },
                {
                    label: 'Total Lulus',
                    data: chartLulus,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.06)',
                    fill: false,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointBackgroundColor: '#10b981',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                },
                {
                    label: 'Total Tolak',
                    data: chartTolak,
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.06)',
                    fill: false,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointBackgroundColor: '#ef4444',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 8
                }
            ] : [
                {
                    label: 'Total Pemohon',
                    data: chartTotals,
                    backgroundColor: '#2563eb',
                    borderRadius: 6
                },
                {
                    label: 'Total Lulus',
                    data: chartLulus,
                    backgroundColor: '#10b981',
                    borderRadius: 6
                },
                {
                    label: 'Total Tolak',
                    data: chartTolak,
                    backgroundColor: '#ef4444',
                    borderRadius: 6
                }
            ];

            yearlyChart = new Chart(ctx, {
                type: type,
                data: {
                    labels: chartLabels.map(y => 'Tahun ' + y),
                    datasets: datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                boxWidth: 14,
                                font: { size: 12, weight: 'bold', family: 'Inter, system-ui, sans-serif' },
                                color: '#334155',
                                padding: 16
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(15, 23, 42, 0.92)',
                            titleFont: { size: 13, weight: 'bold' },
                            bodyFont: { size: 12 },
                            padding: 12,
                            cornerRadius: 8,
                            callbacks: {
                                footer: function(items) {
                                    if (type === 'bar') {
                                        let total = 0;
                                        items.forEach(item => total += item.raw);
                                        return 'Jumlah: ' + total + ' Permohonan';
                                    }
                                    return '';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: {
                                font: { size: 12, weight: '600' },
                                color: '#475569'
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1,
                                font: { size: 12 },
                                color: '#64748b'
                            },
                            grid: { color: '#f1f5f9' },
                            title: {
                                display: true,
                                text: 'Bilangan Permohonan Diterima',
                                font: { size: 11, weight: 'bold' },
                                color: '#64748b'
                            }
                        }
                    }
                }
            });
        }

        function setChartType(type) {
            currentChartType = type;
            const bBar = document.getElementById('btnChartBar');
            const bLine = document.getElementById('btnChartLine');
            if (bBar && bLine) {
                bBar.classList.toggle('active', type === 'bar');
                bLine.classList.toggle('active', type === 'line');
            }
            renderYearlyChart(type);
        }

        function cetakGrafTahunan() {
            window.print();
        }

        document.addEventListener('DOMContentLoaded', function() {
            renderYearlyChart('line');
        });
    </script>


</body>

</html>