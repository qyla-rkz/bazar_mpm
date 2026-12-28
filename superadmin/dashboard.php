<?php
ob_start();

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$page = $_GET['page'] ?? '';
$action = $_GET['action'] ?? '';



/* =========================================================
   CHECK LOGIN & ROLE (SUPER ADMIN SAHAJA) + SESSION TIMEOUT
========================================================= */

if (!isset($_SESSION['user_id']) || ($_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '')) !== 'Super Admin') {
    header('Location: ../login_administrator.php');
    exit;
}

enforceSessionTimeout(330, '../login_administrator.php?timeout=1');

/* =========================================================
   USER INFORMATION
========================================================= */

if (!empty($_SESSION['user_id'])) {
    $uStmt = $conn->prepare("SELECT id_pengguna, id_staf, nama, jawatan, emel, id_jabatan, peranan, status, gambar FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $_SESSION['user_id']);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRes && $uRow = $uRes->fetch_assoc()) {
            if (($uRow['status'] ?? '') !== 'Aktif' || ($uRow['peranan'] ?? '') !== 'Super Admin') {
                $uStmt->close();
                session_unset();
                session_destroy();
                header('Location: ../login_administrator.php');
                exit;
            }
            $_SESSION['user_nama'] = $uRow['nama'];
            $_SESSION['nama'] = $uRow['nama'];
            $_SESSION['user_jawatan'] = $uRow['jawatan'];
            $_SESSION['jawatan'] = $uRow['jawatan'];
            $_SESSION['user_emel'] = $uRow['emel'];
            $_SESSION['emel'] = $uRow['emel'];
            $_SESSION['user_jabatan'] = $uRow['id_jabatan'];
            $_SESSION['user_staf'] = $uRow['id_staf'];
            $_SESSION['id_staf'] = $uRow['id_staf'];
            $_SESSION['user_peranan'] = $uRow['peranan'];
            $_SESSION['peranan'] = $uRow['peranan'];
            $_SESSION['user_status'] = $uRow['status'];
            $_SESSION['user_gambar'] = $uRow['gambar'] ?? '';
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
$id_staf = $_SESSION['user_staf'] ?? ($_SESSION['id_staf'] ?? '');
$jawatan = $_SESSION['user_jawatan'] ?? '';
$emel = $_SESSION['user_emel'] ?? '';
$id_jabatan = $_SESSION['user_jabatan'] ?? '';

$tahun_semasa = date('Y');

// Kira jumlah permohonan padam akaun peniaga yang menunggu tindakan
$pendingDelCount = 0;
try {
    $cDel = $conn->query("SELECT COUNT(*) AS c FROM peniaga WHERE mohon_padam = 1");
    if ($cDel) {
        $pendingDelCount = (int)$cDel->fetch_assoc()['c'];
    }
} catch (Throwable $e) {}

// Kira jumlah permohonan buka kemaskini yang menunggu kelulusan Super Admin
$pendingBukaKemaskiniCount = 0;
try {
    $cOpen = $conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Menunggu Kelulusan'");
    if ($cOpen) {
        $pendingBukaKemaskiniCount = (int)$cOpen->fetch_assoc()['c'];
    }
} catch (Throwable $e) {}

// Data ringkasan Dashboard Utama Super Admin
$totalStaf = 0;
$stafAktif = 0;
$totalPeniaga = 0;
$totalLokasiAktif = 0;
$totalKuotaPeniaga = 0;
$totalPetakFizikal = 0;
$totalHebahanAktif = 0;
$maintenanceActive = false;
$tahunSesiAktif = (int)$tahun_semasa;
$activeSessionInfo = null;
$recentAudits = [];

if ($page === '') {
    try {
        $rStaf = $conn->query("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'Aktif' THEN 1 ELSE 0 END) AS aktif FROM pengguna WHERE peranan != 'Super Admin'");
        if ($rStaf && $row = $rStaf->fetch_assoc()) {
            $totalStaf = (int)($row['total'] ?? 0);
            $stafAktif = (int)($row['aktif'] ?? 0);
        }
    } catch (Throwable $e) {}

    try {
        $rPen = $conn->query("SELECT COUNT(*) AS total FROM peniaga");
        if ($rPen && $row = $rPen->fetch_assoc()) {
            $totalPeniaga = (int)($row['total'] ?? 0);
        }
    } catch (Throwable $e) {}

    try {
        $rSesi = $conn->query("
            SELECT tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, status
            FROM tetapan_permohonan
            ORDER BY
                CASE WHEN status = 'Aktif' AND NOW() BETWEEN CONCAT(tarikh_mula, ' ', masa_mula) AND CONCAT(tarikh_tutup, ' ', masa_tutup) THEN 1
                     WHEN status = 'Aktif' AND NOW() < CONCAT(tarikh_mula, ' ', masa_mula) THEN 2
                     WHEN status = 'Aktif' THEN 3
                     ELSE 4 END ASC,
                tahun DESC
            LIMIT 1
        ");
        if ($rSesi && $row = $rSesi->fetch_assoc()) {
            $activeSessionInfo = $row;
            if (!empty($row['tahun'])) {
                $tahunSesiAktif = (int)$row['tahun'];
            }
        }
    } catch (Throwable $e) {}

    try {
        $rLok = $conn->prepare("
            SELECT
                COUNT(l.id) AS total_lokasi,
                COALESCE(SUM(COALESCE(NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0)), 0) AS total_petak,
                COALESCE(SUM(COALESCE(NULLIF(COALESCE(pt.kuota_1petak, 0) + COALESCE(pt.kuota_2petak, 0) + COALESCE(pt.kuota_berbakar, 0), 0), NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0)), 0) AS total_peniaga_kuota
            FROM lokasi_bazar l
            LEFT JOIN petak_tahunan pt ON pt.lokasi_id = l.id AND pt.tahun = ?
            WHERE l.aktif = 1
        ");
        if ($rLok) {
            $rLok->bind_param('i', $tahunSesiAktif);
            $rLok->execute();
            $resLok = $rLok->get_result();
            if ($resLok && $row = $resLok->fetch_assoc()) {
                $totalLokasiAktif = (int)($row['total_lokasi'] ?? 0);
                $totalPetakFizikal = (int)($row['total_petak'] ?? 0);
                $totalKuotaPeniaga = (int)($row['total_peniaga_kuota'] ?? 0);
            }
            $rLok->close();
        }
    } catch (Throwable $e) {}

    try {
        $rHeb = $conn->query("SELECT COUNT(*) AS c FROM maklumat WHERE status = 'Aktif'");
        if ($rHeb && $row = $rHeb->fetch_assoc()) {
            $totalHebahanAktif = (int)($row['c'] ?? 0);
        }
    } catch (Throwable $e) {}

    try {
        $rMaint = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
        if ($rMaint && $row = $rMaint->fetch_assoc()) {
            $maintenanceActive = ((string)($row['setting_value'] ?? '0') === '1');
        }
    } catch (Throwable $e) {}

    try {
        $rAud = $conn->query("SELECT user_nama, peranan, tindakan, keterangan, created_at FROM audit_log ORDER BY created_at DESC LIMIT 5");
        if ($rAud) {
            while ($aRow = $rAud->fetch_assoc()) {
                $recentAudits[] = $aRow;
            }
        }
    } catch (Throwable $e) {}
}
$totalPendingActions = $pendingDelCount + $pendingBukaKemaskiniCount;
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
            width: 240px;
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

        /* =========================================================
           SUPER ADMIN DASHBOARD KPI & PANELS
        ========================================================= */

        .sa-kpi-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            height: 100%;
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            padding: 20px 22px;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            position: relative;
            overflow: hidden;
        }

        .sa-kpi-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--kpi-accent, #2F8178);
        }

        .sa-kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(38, 59, 58, 0.09);
            border-color: #B7D4D0;
            color: inherit;
        }

        .sa-kpi-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }

        .sa-kpi-label {
            font-size: 12.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
        }

        .sa-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
            background: var(--kpi-bg, #E2F0EE);
            color: var(--kpi-accent, #2F8178);
        }

        .sa-kpi-value {
            font-size: 30px;
            font-weight: 800;
            line-height: 1.1;
            color: #1e293b;
            margin-bottom: 6px;
        }

        .sa-kpi-sub {
            font-size: 12.5px;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .sa-panel {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            padding: 22px 24px;
            box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
            height: 100%;
        }

        .sa-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid #EDF3F2;
        }

        .sa-panel-title {
            margin: 0;
            font-size: 15.5px;
            font-weight: 700;
            color: #263B3A;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sa-panel-link {
            font-size: 12.5px;
            font-weight: 600;
            color: #2F8178;
            text-decoration: none;
        }

        .sa-panel-link:hover {
            text-decoration: underline;
            color: #1f5f58;
        }

        .sa-audit-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 11px 0;
            border-bottom: 1px dashed #E5EEEC;
        }

        .sa-audit-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .sa-audit-dot {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #EDF7F5;
            color: #2F8178;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .sa-status-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #F8FBFA;
            border: 1px solid #E5EEEC;
            margin-bottom: 10px;
            text-decoration: none;
            color: inherit;
            transition: background 0.18s ease, border-color 0.18s ease;
        }

        .sa-status-row:hover {
            background: #EFF7F5;
            border-color: #C3DDD9;
            color: inherit;
        }

        .sa-shortcut-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 999px;
            font-size: 12.5px;
            font-weight: 600;
            background: #F1F6F5;
            color: #263B3A;
            border: 1px solid #DCE6E4;
            text-decoration: none;
            transition: all 0.18s ease;
        }

        .sa-shortcut-pill:hover {
            background: #2F8178;
            color: #FFFFFF;
            border-color: #2F8178;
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

                <!-- Pengurusan Staf -->
                <a href="dashboard.php?page=urus_admin"
                    class="sidebar-link <?= $page == 'urus_admin' ? 'active' : '' ?>">
                    <i class="bi bi-people"></i>
                    <span>Pengurusan Staf &amp; Ketua Jabatan</span>
                </a>

                <!-- Pengurusan Peniaga -->
                <a href="dashboard.php?page=urus_peniaga"
                    class="sidebar-link <?= $page == 'urus_peniaga' ? 'active' : '' ?>">
                    <i class="bi bi-shop"></i>
                    <span>Pengurusan Peniaga</span>
                    <?php if ($pendingDelCount > 0): ?>
                        <span class="badge bg-danger rounded-pill ms-auto" style="font-size: 0.72rem; padding: 3px 8px;" title="<?= $pendingDelCount ?> permohonan padam akaun"><?= $pendingDelCount ?></span>
                    <?php endif; ?>
                </a>

                <!-- Buka Semula Kemaskini -->
                <a href="dashboard.php?page=buka_kemaskini"
                    id="sidebarBukaKemaskiniLink"
                    class="sidebar-link <?= $page == 'buka_kemaskini' ? 'active' : '' ?>">
                    <i class="bi bi-unlock"></i>
                    <span>Buka Kemaskini</span>
                    <?php if ($pendingBukaKemaskiniCount > 0): ?>
                        <span id="sidebarBukaKemaskiniBadge" class="badge bg-warning text-dark rounded-pill ms-auto" style="font-size: 0.72rem; padding: 3px 8px;" title="<?= $pendingBukaKemaskiniCount ?> permohonan buka kemaskini"><?= $pendingBukaKemaskiniCount ?></span>
                    <?php endif; ?>
                </a>

                <!-- Pengurusan Petak -->
                <a href="dashboard.php?page=petak"
                    class="sidebar-link <?= $page == 'petak' ? 'active' : '' ?>">
                    <i class="bi bi-grid-3x3-gap"></i>
                    <span>Pengurusan Petak</span>
                </a>

                <!-- Laporan Tahunan -->
                <a href="dashboard.php?page=laporan_tahunan"
                    class="sidebar-link <?= $page == 'laporan_tahunan' ? 'active' : '' ?>">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <span>Laporan Tahunan</span>
                </a>

                <!-- Pengurusan Hebahan -->
                <a href="dashboard.php?page=maklumat"
                    class="sidebar-link <?= $page == 'maklumat' ? 'active' : '' ?>">
                    <i class="bi bi-megaphone"></i>
                    <span>Pengurusan Hebahan</span>
                </a>

                <!-- Tetapan Sistem -->
                <a href="dashboard.php?page=tetapan"
                    class="sidebar-link <?= $page == 'tetapan' ? 'active' : '' ?>">
                    <i class="bi bi-gear"></i>
                    <span>Tetapan Sistem</span>
                </a>

                <!-- Log Audit Sistem -->
                <a href="dashboard.php?page=audit_log"
                    class="sidebar-link <?= $page == 'audit_log' ? 'active' : '' ?>">
                    <i class="bi bi-shield-check"></i>
                    <span>Log Audit Sistem</span>
                </a>

                <div class="sidebar-divider"></div>

                
                <!-- Profil -->
                <a href="dashboard.php?page=profil"
                    class="sidebar-link <?= $page == 'profil' ? 'active' : '' ?>">
                    <i class="bi bi-person"></i>
                    <span>Profil</span>
                </a>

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

                if ($page == 'urus_admin') {

                    include 'urus_admin.php';
                } elseif ($page == 'urus_peniaga') {

                    include 'urus_peniaga.php';
                } elseif ($page == 'buka_kemaskini') {

                    include 'buka_kemaskini.php';
                } elseif ($page == 'petak') {

                    include 'petak.php';
                } elseif ($page == 'laporan_tahunan') {

                    include 'laporan_tahunan.php';
                } elseif ($page == 'maklumat') {

                    include 'maklumat.php';
                } elseif ($page == 'tetapan') {

                    include 'tetapan.php';
                } elseif ($page == 'audit_log') {

                    include 'audit_log.php';
                } elseif ($page == 'laporan' || $page == 'laporan_permohonan' || $page == 'laporan_lokasi') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Laporan</h4>
                            <p>Modul laporan diuruskan di bawah akaun <strong>Admin</strong>.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
                } elseif ($page == 'profil') {

                    include 'profil.php';
                } elseif ($page == 'pengundian' || $page == 'kehadiran_undi' || $page == 'senarai_simpanan' || $page == 'petak_dijual_semula') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Pengundian &amp; Petak Dijual Semula</h4>
                            <p>Modul pengundian, kehadiran undi petak, dan petak dijual semula diuruskan di bawah akaun <strong>Admin</strong>.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
                } elseif ($page == 'semak' || $page == 'semak_detail' || $page == 'semak_action') {
                    echo '
                        <div class="alert alert-info p-4 rounded-3 shadow-sm my-3">
                            <h4 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Modul Semak Permohonan</h4>
                            <p>Modul semakan permohonan telah dipindahkan ke akaun <strong>Admin</strong> untuk pengurusan semakan dokumen dan pengesahan peniaga.</p>
                            <hr>
                            <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard</a>
                        </div>
                    ';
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


                        <div class="welcome-icon">

                            <i class="bi bi-grid-1x2"></i>

                        </div>

                    </section>



                    <!-- =============================================
                     RINGKASAN SISTEM (KPI CARDS)
                ============================================== -->

                    <div class="row g-3 mb-4">

                        <!-- 1. Staf & Ketua Jabatan -->
                        <div class="col-12 col-sm-6 col-xl-3">
                            <a href="dashboard.php?page=urus_admin" class="sa-kpi-card" style="--kpi-accent:#0d9488; --kpi-bg:#e6f7f5;">
                                <div class="sa-kpi-top">
                                    <span class="sa-kpi-label">Staf &amp; Ketua Jabatan</span>
                                    <div class="sa-kpi-icon">
                                        <i class="bi bi-people-fill"></i>
                                    </div>
                                </div>
                                <div class="sa-kpi-value"><?= number_format($stafAktif) ?></div>
                                <div class="sa-kpi-sub">
                                    <span>Aktif daripada <?= number_format($totalStaf) ?> akaun</span>
                                    <i class="bi bi-arrow-right-short fs-5"></i>
                                </div>
                            </a>
                        </div>

                        <!-- 2. Peniaga Berdaftar -->
                        <div class="col-12 col-sm-6 col-xl-3">
                            <a href="dashboard.php?page=urus_peniaga" class="sa-kpi-card" style="--kpi-accent:#2563eb; --kpi-bg:#eff6ff;">
                                <div class="sa-kpi-top">
                                    <span class="sa-kpi-label">Peniaga Berdaftar</span>
                                    <div class="sa-kpi-icon">
                                        <i class="bi bi-shop"></i>
                                    </div>
                                </div>
                                <div class="sa-kpi-value"><?= number_format($totalPeniaga) ?></div>
                                <div class="sa-kpi-sub">
                                    <?php if ($pendingDelCount > 0): ?>
                                        <span class="text-danger fw-semibold"><?= $pendingDelCount ?> mohon padam akaun</span>
                                    <?php else: ?>
                                        <span>Akaun portal peniaga MPM</span>
                                    <?php endif; ?>
                                    <i class="bi bi-arrow-right-short fs-5"></i>
                                </div>
                            </a>
                        </div>

                        <!-- 3. Tapak & Kuota Sesi Aktif -->
                        <div class="col-12 col-sm-6 col-xl-3">
                            <a href="dashboard.php?page=petak" class="sa-kpi-card" style="--kpi-accent:#059669; --kpi-bg:#ecfdf5;">
                                <div class="sa-kpi-top">
                                    <span class="sa-kpi-label">Kuota Sesi <?= htmlspecialchars((string)$tahunSesiAktif) ?></span>
                                    <div class="sa-kpi-icon">
                                        <i class="bi bi-grid-3x3-gap-fill"></i>
                                    </div>
                                </div>
                                <div class="sa-kpi-value"><?= number_format($totalKuotaPeniaga) ?></div>
                                <div class="sa-kpi-sub">
                                    <span><?= number_format($totalLokasiAktif) ?> tapak aktif &bull; <?= number_format($totalPetakFizikal) ?> petak</span>
                                    <i class="bi bi-arrow-right-short fs-5"></i>
                                </div>
                            </a>
                        </div>

                        <!-- 4. Tindakan Menunggu -->
                        <div class="col-12 col-sm-6 col-xl-3">
                            <a href="dashboard.php?page=<?= $pendingBukaKemaskiniCount > 0 ? 'buka_kemaskini' : ($pendingDelCount > 0 ? 'urus_peniaga' : 'buka_kemaskini') ?>" class="sa-kpi-card" style="--kpi-accent:<?= $totalPendingActions > 0 ? '#d97706' : '#64748b' ?>; --kpi-bg:<?= $totalPendingActions > 0 ? '#fffbeb' : '#f1f5f9' ?>;">
                                <div class="sa-kpi-top">
                                    <span class="sa-kpi-label">Tindakan Menunggu</span>
                                    <div class="sa-kpi-icon">
                                        <i class="bi bi-bell-fill"></i>
                                    </div>
                                </div>
                                <div class="sa-kpi-value"><?= number_format($totalPendingActions) ?></div>
                                <div class="sa-kpi-sub">
                                    <span><?= $pendingBukaKemaskiniCount ?> buka kemaskini &bull; <?= $pendingDelCount ?> padam</span>
                                    <i class="bi bi-arrow-right-short fs-5"></i>
                                </div>
                            </a>
                        </div>

                    </div>


                    <!-- =============================================
                     AKTIVITI AUDIT & STATUS SISTEM
                ============================================== -->

                    <div class="row g-4">

                        <!-- Kiri: Log Audit Terkini -->
                        <div class="col-12 col-lg-7">
                            <div class="sa-panel">
                                <div class="sa-panel-header">
                                    <h3 class="sa-panel-title">
                                        <i class="bi bi-shield-check text-success"></i> Aktiviti Log Audit Terkini
                                    </h3>
                                    <a href="dashboard.php?page=audit_log" class="sa-panel-link">
                                        Lihat Semua <i class="bi bi-arrow-right"></i>
                                    </a>
                                </div>

                                <?php if (!empty($recentAudits)): ?>
                                    <?php foreach ($recentAudits as $aud): ?>
                                        <div class="sa-audit-item">
                                            <div class="sa-audit-dot">
                                                <i class="bi bi-activity"></i>
                                            </div>
                                            <div style="flex:1; min-width:0;">
                                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-1">
                                                    <strong style="font-size:13.5px; color:#1e293b;">
                                                        <?= htmlspecialchars($aud['user_nama'] ?: 'Sistem') ?>
                                                    </strong>
                                                    <small style="font-size:11.5px; color:#64748b;">
                                                        <?= !empty($aud['created_at']) ? date('d M Y, h:i A', strtotime($aud['created_at'])) : '-' ?>
                                                    </small>
                                                </div>
                                                <div style="font-size:12.5px; color:#475569; margin-top:2px; word-break:break-word;">
                                                    <span class="badge bg-light text-dark border me-1" style="font-size:10.5px; font-weight:600;">
                                                        <?= htmlspecialchars($aud['tindakan'] ?? '-') ?>
                                                    </span>
                                                    <?= htmlspecialchars(mb_strimwidth((string)($aud['keterangan'] ?? ''), 0, 95, '...')) ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4 text-muted" style="font-size:13.5px;">
                                        <i class="bi bi-clipboard-check fs-3 d-block mb-2 opacity-50"></i>
                                        Tiada rekod aktiviti log audit buat masa ini.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Kanan: Status Sistem & Pintasan -->
                        <div class="col-12 col-lg-5">
                            <div class="sa-panel d-flex flex-column justify-content-between">
                                <div>
                                    <div class="sa-panel-header">
                                        <h3 class="sa-panel-title">
                                            <i class="bi bi-sliders text-success"></i> Status Operasi Sistem
                                        </h3>
                                    </div>

                                    <!-- Status Sesi Permohonan -->
                                    <a href="dashboard.php?page=petak" class="sa-status-row">
                                        <div>
                                            <div style="font-size:13.5px; font-weight:700; color:#1e293b;">Sesi Permohonan <?= htmlspecialchars((string)$tahunSesiAktif) ?></div>
                                            <div style="font-size:12px; color:#64748b;">
                                                <?php if ($activeSessionInfo): ?>
                                                    <?= date('d M Y', strtotime($activeSessionInfo['tarikh_mula'])) ?> &ndash; <?= date('d M Y', strtotime($activeSessionInfo['tarikh_tutup'])) ?>
                                                <?php else: ?>
                                                    Belum ditetapkan
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if ($activeSessionInfo && ($activeSessionInfo['status'] ?? '') === 'Aktif'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">Aktif</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border rounded-pill px-3 py-1">Tidak Aktif</span>
                                        <?php endif; ?>
                                    </a>

                                    <!-- Status Mod Penyelenggaraan -->
                                    <a href="dashboard.php?page=tetapan" class="sa-status-row">
                                        <div>
                                            <div style="font-size:13.5px; font-weight:700; color:#1e293b;">Mod Penyelenggaraan</div>
                                            <div style="font-size:12px; color:#64748b;">Kawalan akses portal &amp; konfigurasi .env</div>
                                        </div>
                                        <?php if ($maintenanceActive): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3 py-1">Diaktifkan</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">Normal</span>
                                        <?php endif; ?>
                                    </a>

                                    <!-- Status Hebahan Rasmi -->
                                    <a href="dashboard.php?page=maklumat" class="sa-status-row mb-3">
                                        <div>
                                            <div style="font-size:13.5px; font-weight:700; color:#1e293b;">Hebahan Rasmi Peniaga</div>
                                            <div style="font-size:12px; color:#64748b;">Paparan pengumuman di portal log masuk</div>
                                        </div>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1"><?= $totalHebahanAktif ?> Aktif</span>
                                    </a>
                                </div>

                                <div style="border-top:1px solid #EDF3F2; padding-top:14px;">
                                    <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px; color:#64748b; margin-bottom:10px;">
                                        Pintasan Pengurusan
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <a href="dashboard.php?page=urus_admin" class="sa-shortcut-pill"><i class="bi bi-people"></i> Staf</a>
                                        <a href="dashboard.php?page=urus_peniaga" class="sa-shortcut-pill"><i class="bi bi-shop"></i> Peniaga</a>
                                        <a href="dashboard.php?page=buka_kemaskini" class="sa-shortcut-pill"><i class="bi bi-unlock"></i> Buka Kemaskini</a>
                                        <a href="dashboard.php?page=petak" class="sa-shortcut-pill"><i class="bi bi-grid-3x3-gap"></i> Petak</a>
                                        <a href="dashboard.php?page=laporan_tahunan" class="sa-shortcut-pill"><i class="bi bi-file-earmark-bar-graph"></i> Laporan Tahunan</a>
                                        <a href="dashboard.php?page=maklumat" class="sa-shortcut-pill"><i class="bi bi-megaphone"></i> Hebahan</a>
                                        <a href="dashboard.php?page=tetapan" class="sa-shortcut-pill"><i class="bi bi-gear"></i> Tetapan</a>
                                    </div>
                                </div>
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
    </script>


</body>

</html>