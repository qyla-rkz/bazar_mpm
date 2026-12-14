<?php
// peniaga/dashboard.php - Papan Pemuka Peniaga Sistem Bazar Ramadan MPM
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk peniaga (RBAC)
requirePeniagaAuth('../login_peniaga.php');
enforceSessionTimeout(330, '../login_peniaga.php?timeout=1');

$userEmail = $_SESSION['user_emel'] ?? '';
$userName  = $_SESSION['peniaga_nama'] ?? ($_SESSION['user_nama'] ?? 'Pemohon');
$userPic   = '';
$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);
$peniagaUsername = $_SESSION['peniaga_username'] ?? '';

// Ambil rekod peniaga terkini
$peniaga = null;
if ($peniagaId > 0 || !empty($userEmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
    $pStmt->bind_param("is", $peniagaId, $userEmail);
    $pStmt->execute();
    $pRes = $pStmt->get_result();
    if ($pRes && $pRes->num_rows > 0) {
        $peniaga = $pRes->fetch_assoc();
        if (!empty($peniaga['nama'])) $userName = $peniaga['nama'];
        if (!empty($peniaga['email'])) $userEmail = $peniaga['email'];
        if (!empty($peniaga['gambar_pemohon'])) {
            $userPic = resolveDocUrl($peniaga['gambar_pemohon']);
        }
        if (!empty($peniaga['username'])) $peniagaUsername = $peniaga['username'];
    }
    $pStmt->close();
}

// Ambil maklumat pengumuman aktif & countdown (utamakan tetapan_permohonan tahunan)
$activeInfo = null;
$chkTetapan = $conn->query("
    SELECT tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, catatan, status
    FROM tetapan_permohonan
    ORDER BY tahun DESC
    LIMIT 1
");
$tahunAktifBazar = (int)date('Y');
if ($chkTetapan && $chkTetapan->num_rows > 0) {
    $tData = $chkTetapan->fetch_assoc();
    $tahunAktifBazar = !empty($tData['tahun']) ? (int)$tData['tahun'] : (int)date('Y');
    $activeInfo = [
        'id' => 0,
        'tajuk' => !empty($tData['catatan']) ? $tData['catatan'] : ('Permohonan Bazar Ramadan ' . $tData['tahun']),
        'gambar' => null,
        'tarikh_mula' => $tData['tarikh_mula'],
        'masa_mula' => $tData['masa_mula'],
        'tarikh_tutup' => $tData['tarikh_tutup'],
        'masa_tutup' => $tData['masa_tutup'],
        'keterangan' => '',
        'status' => $tData['status']
    ];
} else {
    $infoRes = $conn->query("
        SELECT id, tajuk, gambar, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, keterangan, status
        FROM maklumat
        WHERE status = 'Aktif'
        ORDER BY tarikh_dicipta DESC
        LIMIT 1
    ");
    if ($infoRes && $infoRes->num_rows > 0) {
        $activeInfo = $infoRes->fetch_assoc();
        if (!empty($activeInfo['tarikh_mula'])) {
            $tahunAktifBazar = (int)date('Y', strtotime($activeInfo['tarikh_mula']));
        }
    }
}

// Dapatkan rekod maklumat aktif terkini beserta poster daripada jadual maklumat
$maklumatTerkini = null;
$mRes = $conn->query("
    SELECT id, tajuk, gambar, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, keterangan, status, tarikh_dicipta
    FROM maklumat
    WHERE status = 'Aktif'
    ORDER BY tarikh_dicipta DESC
    LIMIT 1
");
if ($mRes && $mRes->num_rows > 0) {
    $maklumatTerkini = $mRes->fetch_assoc();
} else {
    $mResAll = $conn->query("
        SELECT id, tajuk, gambar, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, keterangan, status, tarikh_dicipta
        FROM maklumat
        ORDER BY tarikh_dicipta DESC
        LIMIT 1
    ");
    if ($mResAll && $mResAll->num_rows > 0) {
        $maklumatTerkini = $mResAll->fetch_assoc();
    }
}

// Dapatkan senarai maklumat & hebahan lepas (arkib)
$maklumatLepasList = [];
$latestId = $maklumatTerkini ? (int)$maklumatTerkini['id'] : 0;
$stmtLepas = $conn->prepare("
    SELECT id, tajuk, gambar, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, keterangan, status, tarikh_dicipta
    FROM maklumat
    WHERE id != ?
    ORDER BY tarikh_dicipta DESC
");
if ($stmtLepas) {
    $stmtLepas->bind_param("i", $latestId);
    $stmtLepas->execute();
    $resLepas = $stmtLepas->get_result();
    if ($resLepas) {
        while ($rL = $resLepas->fetch_assoc()) {
            $maklumatLepasList[] = $rL;
        }
    }
    $stmtLepas->close();
}

// Ambil rekod permohonan pemohon
$applications = [];
$totalApp = 0;
$pending = 0;
$needUpdate = 0;
$approved = 0;
$rejected = 0;

$userNoKp = $peniaga['no_kp'] ?? ($_SESSION['peniaga_no_kp'] ?? ($_SESSION['user_no_kp'] ?? ''));
$cleanNoKp = preg_replace('/\D/', '', $userNoKp);

$appStmt = $conn->prepare("
    SELECT id, nama_penuh, alamat, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan,
           status, created_at, tahun_bazar, no_kp_pdf, ssm_pdf,
           buku_suntikan_tifoid_pdf, sijil_pengendali_makanan_pdf, catatan_kemaskini, sebab_ditolak,
           no_undi, tarikh_no_undi,
           mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, staf_mohon_kemaskini,
           tarikh_mohon_kemaskini, diluluskan_oleh_superadmin, catatan_superadmin
    FROM permohonan_bazar
    WHERE (
        (? != '' AND (gmail = ? OR username = ?))
        OR (? != '' AND username = ?)
        OR (? != '' AND (REPLACE(no_kp, '-', '') = ? OR no_kp = ?))
    )
    ORDER BY id DESC
");
if ($appStmt) {
    $appStmt->bind_param(
        "ssssssss",
        $userEmail, $userEmail, $userEmail,
        $peniagaUsername, $peniagaUsername,
        $cleanNoKp, $cleanNoKp, $userNoKp
    );
    $appStmt->execute();
    $res = $appStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $applications[] = $row;
        $totalApp++;
        if ($row['status'] === 'Menunggu Semakan' || $row['status'] === 'Disemak') $pending++;
        elseif ($row['status'] === 'Perlu Kemaskini' || $row['status'] === 'Kemaskini') $needUpdate++;
        elseif ($row['status'] === 'Diluluskan') $approved++;
        elseif ($row['status'] === 'Ditolak') $rejected++;
    }
    $appStmt->close();
}

// Semak sama ada No. KP (IC) peniaga sudah menghantar permohonan bagi tahun aktif (had 1 permohonan setahun)
$sudahMohonTahunIni = false;
if (!empty($cleanNoKp) && strlen($cleanNoKp) === 12) {
    $chkIcStmt = $conn->prepare("
        SELECT id
        FROM permohonan_bazar
        WHERE REPLACE(REPLACE(TRIM(COALESCE(no_kp, '')), '-', ''), ' ', '') = ?
          AND COALESCE(tahun_bazar, YEAR(created_at)) = ?
        LIMIT 1
    ");
    if ($chkIcStmt) {
        $chkIcStmt->bind_param("si", $cleanNoKp, $tahunAktifBazar);
        $chkIcStmt->execute();
        $chkIcRes = $chkIcStmt->get_result();
        if ($chkIcRes && $chkIcRes->num_rows > 0) {
            $sudahMohonTahunIni = true;
        }
        $chkIcStmt->close();
    }
}

// Ambil senarai lokasi bazar & kuota terkini (mengikut tahun sesi aktif)
$senaraiLokasi = [];
$tahunSemasa = !empty($tahunAktifBazar) ? (int)$tahunAktifBazar : (int)date('Y');
$locSql = "
    SELECT
        l.id,
        l.nama_lokasi,
        COALESCE(NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0) AS jumlah_petak,
        COALESCE(NULLIF(COALESCE(pt.kuota_1petak, 0) + COALESCE(pt.kuota_2petak, 0) + COALESCE(pt.kuota_berbakar, 0), 0), NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0) AS jumlah_peniaga_diperlukan,
        COALESCE(p.jumlah_diluluskan, 0) AS jumlah_diluluskan,
        COALESCE(pm.jumlah_pemohon, 0) AS jumlah_pemohon
    FROM lokasi_bazar l
    LEFT JOIN petak_tahunan pt
        ON pt.lokasi_id = l.id AND pt.tahun = ?
    LEFT JOIN (
        SELECT lokasi_id, COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE status = 'Diluluskan' AND (tahun_bazar = ? OR tahun_bazar IS NULL OR tahun_bazar = 0)
        GROUP BY lokasi_id
    ) p ON p.lokasi_id = l.id
    LEFT JOIN (
        SELECT lokasi_id, COUNT(id) AS jumlah_pemohon
        FROM permohonan_bazar
        WHERE (tahun_bazar = ? OR tahun_bazar IS NULL OR tahun_bazar = 0)
        GROUP BY lokasi_id
    ) pm ON pm.lokasi_id = l.id
    WHERE l.aktif = 1
    ORDER BY l.id ASC
";
$locStmt = $conn->prepare($locSql);
if ($locStmt) {
    $locStmt->bind_param("iii", $tahunSemasa, $tahunSemasa, $tahunSemasa);
    $locStmt->execute();
    $lRes = $locStmt->get_result();
    while ($lr = $lRes->fetch_assoc()) {
        $senaraiLokasi[] = $lr;
    }
    $locStmt->close();
}

function resolveDocUrl($docPath, $username = '') {
    if (empty($docPath)) return '';
    if (filter_var($docPath, FILTER_VALIDATE_URL) || strpos($docPath, 'http://') === 0 || strpos($docPath, 'https://') === 0) {
        return $docPath;
    }

    $docPath = str_replace('\\', '/', trim($docPath));
    $fileName = basename($docPath);

    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return '';
    }

    $cleanPath = ltrim(str_replace(['../', './'], '', $docPath), '/');
    $docRoot = realpath(__DIR__ . '/..');

    $candidates = [];
    if (!empty($username)) {
        $safeUser = preg_replace('/[^A-Za-z0-9_-]/', '_', trim($username));
        $candidates[] = 'uploads/permohonan/' . $safeUser . '/' . $fileName;
    }
    $candidates[] = $cleanPath;
    $candidates[] = 'uploads/permohonan/' . $fileName;
    $candidates[] = 'uploads/profil/' . $fileName;

    if ($docRoot && is_dir($docRoot . '/uploads/permohonan')) {
        $subdirs = glob($docRoot . '/uploads/permohonan/*', GLOB_ONLYDIR);
        if ($subdirs) {
            foreach ($subdirs as $sdir) {
                $candidates[] = 'uploads/permohonan/' . basename($sdir) . '/' . $fileName;
            }
        }
    }

    foreach (array_unique($candidates) as $candidate) {
        if ($docRoot && is_file($docRoot . '/' . $candidate)) {
            return '../' . $candidate;
        }
    }

    return '../' . $cleanPath;
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <?php renderTabSessionGuard('logout.php'); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Papan Pemuka Peniaga | SMART BAZAR@MUAR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html {
            scroll-behavior: smooth;
            scroll-padding-top: 85px;
        }

        html, body {
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            color: #1e293b;
            overflow-x: hidden;
            scrollbar-width: none; /* Firefox */
            -ms-overflow-style: none; /* IE / Edge */
        }

        html::-webkit-scrollbar,
        body::-webkit-scrollbar {
            display: none; /* Chrome, Safari, Edge */
            width: 0;
            height: 0;
        }

        body {
            overflow-x: hidden;
        }

        .staff-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.45rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            gap: 12px;
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
        }

        .staff-brand {
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: #0f172a;
            flex-shrink: 0;
        }

        .staff-brand-logos {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }

        .staff-brand-logos img {
            height: 30px !important;
            width: auto !important;
            object-fit: contain !important;
            vertical-align: middle !important;
        }

        .staff-brand-logos img.logo-mpm {
            height: 34px !important;
        }

        .staff-brand-text {
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            white-space: nowrap !important;
            font-family: 'Outfit', sans-serif !important;
        }

        .staff-brand-text h2 {
            font-size: 0.96rem !important;
            font-weight: 800 !important;
            margin: 0 !important;
            padding: 0 !important;
            color: #0f172a !important;
            letter-spacing: -0.2px !important;
            font-family: 'Outfit', sans-serif !important;
            line-height: 1.2 !important;
        }

        .staff-brand-text span {
            font-size: 0.67rem !important;
            color: #64748b !important;
            font-family: 'Outfit', sans-serif !important;
            line-height: 1.2 !important;
            margin-top: 1px !important;
            display: block !important;
        }

        .dashboard-nav-links {
            display: flex;
            align-items: center;
            gap: 2px;
            margin: 0;
            padding: 0;
            list-style: none;
            flex-shrink: 1;
            flex-wrap: nowrap;
        }

        .dash-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 9px;
            border-radius: 8px;
            font-size: 0.79rem;
            font-weight: 600;
            color: #475569;
            text-decoration: none;
            background: transparent;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .dash-nav-link:hover {
            color: #00897b;
            background: #f0fdf4;
        }

        .dash-nav-link.active {
            color: #00897b;
            background: #e6f4f2;
            font-weight: 700;
        }

        .dash-nav-link-cta {
            background: #00897b;
            color: #ffffff !important;
            font-weight: 700;
            padding: 5px 11px;
            font-size: 0.79rem;
            border-radius: 8px;
        }

        .dash-nav-link-cta:hover {
            background: #007267;
            color: #ffffff !important;
            box-shadow: 0 2px 8px rgba(0, 137, 123, 0.3);
        }

        .tab-pane-custom {
            display: none;
        }

        .tab-pane-custom.active {
            display: block;
            animation: fadeInTab 0.2s ease-out;
        }

        @keyframes fadeInTab {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Profile Dropdown Box */
        .user-dropdown-wrapper {
            position: relative;
            flex-shrink: 0;
        }

        .user-chip-btn {
            display: flex;
            align-items: center;
            gap: 7px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 3px 9px 3px 4px;
            border-radius: 9999px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .user-chip-btn:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }

        .user-avatar-img {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #00897b;
            flex-shrink: 0;
        }

        .user-chip-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #00897b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.88rem;
            flex-shrink: 0;
        }

        .user-chip-details {
            text-align: left;
            line-height: 1.15;
            display: flex;
            flex-direction: column;
        }

        .user-chip-name {
            font-size: 0.79rem;
            font-weight: 700;
            color: #0f172a;
            max-width: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: block;
        }

        .user-chip-role {
            font-size: 0.66rem;
            color: #00897b;
            font-weight: 600;
            white-space: nowrap;
            display: block;
        }

        @media (max-width: 1280px) {
            .staff-navbar {
                padding: 0.4rem 0.85rem;
                gap: 8px;
            }
            .staff-brand-text span {
                display: none !important;
            }
            .dash-nav-link {
                padding: 5px 6px;
                font-size: 0.76rem;
                gap: 3px;
            }
            .dash-nav-link-cta {
                padding: 5px 9px;
                font-size: 0.76rem;
            }
            .user-chip-name {
                max-width: 75px;
            }
        }

        .navbar-right-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .mobile-nav-toggle {
            display: none;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #0f172a;
            font-size: 1.35rem;
            cursor: pointer;
            transition: all 0.2s ease;
            padding: 0;
            flex-shrink: 0;
        }

        .mobile-nav-toggle:hover,
        .mobile-nav-toggle.active {
            background: #e6f4f2;
            border-color: #99f6e4;
            color: #00897b;
        }

        @media (max-width: 1100px) {
            .staff-navbar {
                padding: 0.5rem 0.9rem;
                flex-wrap: nowrap;
            }
            .mobile-nav-toggle {
                display: inline-flex;
            }
            .dashboard-nav-links {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: #ffffff;
                border-bottom: 1px solid #e2e8f0;
                box-shadow: 0 14px 28px rgba(15, 23, 42, 0.12);
                flex-direction: column;
                align-items: stretch;
                gap: 4px;
                padding: 0.75rem 1rem 1rem 1rem;
                z-index: 999;
                max-height: calc(100vh - 64px);
                overflow-y: auto;
            }
            .dashboard-nav-links.mobile-open {
                display: flex;
                animation: fadeInMenu 0.16s ease-out;
            }
            .dashboard-nav-links li {
                width: 100%;
            }
            .dash-nav-link {
                width: 100%;
                padding: 10px 14px;
                font-size: 0.92rem;
                gap: 10px;
                border-radius: 10px;
                justify-content: flex-start;
            }
        }

        @media (max-width: 640px) {
            .staff-navbar {
                padding: 0.45rem 0.7rem;
                gap: 6px;
            }
            .staff-brand {
                gap: 6px;
                min-width: 0;
            }
            .staff-brand-logos {
                gap: 4px !important;
            }
            .staff-brand-logos img {
                height: 23px !important;
            }
            .staff-brand-logos img.logo-mpm {
                height: 26px !important;
            }
            .staff-brand-text h2 {
                font-size: 0.84rem !important;
            }
            .user-chip-btn {
                padding: 3px;
                gap: 0;
            }
            .user-chip-details,
            .user-chip-btn .bi-chevron-down {
                display: none !important;
            }
            .peniaga-dropdown-menu {
                width: min(260px, calc(100vw - 1.4rem));
                right: 0;
            }
            .dashboard-container {
                padding: 0 0.85rem;
                margin-top: 1rem;
            }
            .welcome-card {
                padding: 1.25rem 1.2rem;
            }
            .welcome-card h1 {
                font-size: 1.4rem;
            }
        }

        .peniaga-dropdown-menu {
            position: absolute;
            right: 0;
            top: calc(100% + 8px);
            width: 260px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            padding: 8px 0;
            display: none;
            z-index: 1050;
            animation: fadeInMenu 0.15s ease-out;
        }

        .peniaga-dropdown-menu.show {
            display: block;
        }

        @keyframes fadeInMenu {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .peniaga-menu-header {
            padding: 10px 16px;
        }

        .peniaga-dropdown-menu .dropdown-item {
            padding: 9px 16px;
            font-size: 0.90rem;
            font-weight: 500;
            color: #334155;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            transition: background 0.15s ease, color 0.15s ease;
            font-family: 'Outfit', sans-serif !important;
        }

        .peniaga-dropdown-menu .dropdown-item:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .peniaga-dropdown-menu .dropdown-item i {
            font-size: 1.15rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            flex-shrink: 0;
        }

        .peniaga-dropdown-menu .dropdown-item.item-papan i {
            color: #198754 !important;
        }

        .peniaga-dropdown-menu .dropdown-item.item-profil i {
            color: #0d6efd !important;
        }

        .peniaga-dropdown-menu .dropdown-item.item-logout {
            color: #dc3545 !important;
        }

        .peniaga-dropdown-menu .dropdown-item.item-logout i {
            color: #dc3545 !important;
        }

        .peniaga-dropdown-menu .dropdown-item.item-logout:hover {
            background: #fef2f2;
            color: #b91c1c !important;
        }

        .dashboard-container {
            max-width: 1240px;
            margin: 1.25rem auto 1rem auto;
            padding: 0 1.5rem;
        }

        /* Welcome Card */
        .welcome-card {
            background: linear-gradient(135deg, #00897b 0%, #004d40 100%);
            color: #ffffff;
            padding: 1.6rem 2.2rem;
            border-radius: 18px;
            box-shadow: 0 8px 24px -4px rgba(0, 137, 123, 0.28);
            margin-bottom: 1.2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1.25rem;
        }

        .welcome-card h1 {
            font-size: 1.75rem;
            font-weight: 800;
            margin-bottom: 0.45rem;
            letter-spacing: -0.02em;
        }

        .welcome-card p {
            font-size: 0.95rem;
            opacity: 0.95;
            margin: 0;
        }

        .btn-welcome-manual {
            background: rgba(255, 255, 255, 0.95);
            color: #004d40;
            border: 1.5px solid rgba(255, 255, 255, 0.9);
            border-radius: 12px;
            padding: 0.6rem 1.15rem;
            font-size: 0.86rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.14);
            transition: all 0.2s ease;
            white-space: nowrap;
            cursor: pointer;
        }

        .btn-welcome-manual:hover {
            background: #ffffff;
            color: #00695c;
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.2);
        }

        /* Countdown Card */
        .countdown-card {
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            border-radius: 16px;
            padding: 1.15rem 1.8rem;
            margin-bottom: 1.2rem;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.025);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1.25rem;
        }

        .countdown-info h3 {
            font-size: 1.15rem;
            font-weight: 800;
            margin-bottom: 0.25rem;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .countdown-info p {
            font-size: 0.86rem;
            color: #64748b;
            margin: 0;
        }

        .countdown-badges-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .cd-box {
            background: #f8fafc;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 6px 14px;
            display: inline-flex;
            align-items: baseline;
            gap: 6px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        .cd-num {
            font-size: 1.35rem;
            font-weight: 800;
            color: #00897b;
            font-variant-numeric: tabular-nums;
        }

        .cd-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
        }

        /* Stats */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.2rem;
            margin-bottom: 1.2rem;
        }

        .stat-card {
            background: #ffffff;
            padding: 1.35rem 1.6rem;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 3px 10px rgba(0,0,0,0.02);
            transition: transform 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
        }

        .stat-card-title {
            font-size: 0.82rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.45rem;
        }

        .stat-card-val {
            font-size: 2rem;
            font-weight: 800;
            color: #0f172a;
        }

        /* Quick Grid */
        .quick-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.2rem;
            margin-bottom: 0;
        }

        .quick-card {
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            padding: 1.15rem 1.35rem;
            border-radius: 16px;
            text-decoration: none;
            color: inherit;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.2s ease;
        }

        .quick-card:hover {
            border-color: #00897b;
            box-shadow: 0 8px 20px rgba(0, 137, 123, 0.08);
            transform: translateY(-2px);
            color: #00897b;
        }

        .quick-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #e0f2f1;
            color: #00897b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            flex-shrink: 0;
        }

        .quick-title {
            font-weight: 700;
            font-size: 0.98rem;
            margin-bottom: 0.2rem;
        }

        .quick-desc {
            font-size: 0.78rem;
            color: #64748b;
        }

        /* Table Card */
        .table-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 1.75rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
            margin-bottom: 2.5rem;
        }

        .badge-status {
            padding: 0.35rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.76rem;
            font-weight: 700;
            display: inline-block;
        }

        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-update { background: #fee2e2; color: #b91c1c; }
        .badge-approved { background: #dcfce7; color: #15803d; }
        .badge-rejected { background: #f1f5f9; color: #475569; }

        .btn-action-kemaskini {
            background: #00897b;
            color: #ffffff;
            font-size: 0.8rem;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 8px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
        }

        .btn-action-kemaskini:hover {
            background: #00695c;
            color: #ffffff;
        }

        .btn-action-doc {
            background: #f1f5f9;
            color: #334155;
            font-size: 0.8rem;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-action-doc:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
    </style>
</head>

<body>
    <!-- Top Navbar -->
    <header class="staff-navbar">
        <a href="dashboard.php" class="staff-brand">
            <div class="staff-brand-logos" style="display:flex; align-items:center; gap:6px;">
                <img src="../assets/images/logo1.webp" alt="Jata Negara" style="height:30px; width:auto; object-fit:contain;">
                <img src="../assets/images/logo.png" alt="Logo MPM" class="logo-mpm" style="height:34px; width:auto; object-fit:contain;" onerror="this.src='../logo.png'">
                <img src="../assets/images/logo2.webp" alt="Jata Johor" style="height:30px; width:auto; object-fit:contain;">
            </div>
            <div class="staff-brand-text">
                <h2>SMART BAZAR@MUAR</h2>
                <span>Portal Peniaga - Majlis Perbandaran Muar</span>
            </div>
        </a>

        <!-- Menu Navigasi Lengkap -->
        <ul class="dashboard-nav-links" id="dashboardNavLinks">
            <li>
                <a href="#ringkasan" onclick="switchTab('ringkasan'); return false;" id="nav-ringkasan" class="dash-nav-link active">
                    <i class="bi bi-grid-fill"></i> Ringkasan
                </a>
            </li>
            <li>
                <a href="#maklumat" onclick="switchTab('maklumat'); return false;" id="nav-maklumat" class="dash-nav-link">
                    <i class="bi bi-megaphone"></i> Maklumat Terkini
                </a>
            </li>
            <li>
                <a href="#tentang" onclick="switchTab('tentang'); return false;" id="nav-tentang" class="dash-nav-link">
                    <i class="bi bi-info-circle"></i> Tentang
                </a>
            </li>
            <li>
                <a href="#lokasi" onclick="switchTab('lokasi'); return false;" id="nav-lokasi" class="dash-nav-link">
                    <i class="bi bi-geo-alt"></i> Lokasi
                </a>
            </li>
            <li>
                <a href="#syarat" onclick="switchTab('syarat'); return false;" id="nav-syarat" class="dash-nav-link">
                    <i class="bi bi-journal-text"></i> Syarat
                </a>
            </li>
            <li>
                <a href="sejarah.php" class="dash-nav-link">
                    <i class="bi bi-clock-history"></i> Sejarah Permohonan
                </a>
            </li>
            <li>
                <a href="permohonan.php" class="dash-nav-link">
                    <i class="bi bi-pencil-square"></i> Permohonan
                </a>
            </li>
        </ul>

        <!-- Profile Chip with Box Dropdown + Mobile Menu Toggle -->
        <div class="navbar-right-controls">
        <div class="user-dropdown-wrapper">
            <button class="user-chip-btn" id="userMenuBtn" type="button" onclick="togglePeniagaDropdown(event)">
                <?php if (!empty($userPic)): ?>
                    <img src="<?= htmlspecialchars($userPic) ?>" alt="Avatar" class="user-avatar-img" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                    <div class="user-chip-avatar" style="display: none;"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                <?php else: ?>
                    <div class="user-chip-avatar"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                <?php endif; ?>
                <div class="user-chip-details">
                    <span class="user-chip-name"><?= htmlspecialchars($userName) ?></span>
                    <span class="user-chip-role">Peniaga MPM</span>
                </div>
                <i class="bi bi-chevron-down ms-1" style="font-size:0.8rem; color:#64748b;"></i>
            </button>

            <!-- Dropdown Menu Box -->
            <div class="peniaga-dropdown-menu" id="peniagaDropdownMenu">
                <div class="peniaga-menu-header">
                    <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($userName) ?></div>
                    <div class="text-muted small text-truncate"><?= htmlspecialchars($userEmail) ?></div>
                </div>
                <div class="dropdown-divider my-1"></div>
                <a href="dashboard.php" class="dropdown-item item-papan">
                    <i class="bi bi-speedometer2"></i> Papan Pemuka
                </a>
                <a href="profil.php" class="dropdown-item item-profil">
                    <i class="bi bi-person-circle"></i> Profil Saya
                </a>
                <div class="dropdown-divider my-1"></div>
                <a href="logout.php" class="dropdown-item item-logout" onclick="return confirm('Adakah anda pasti mahu log keluar?');">
                    <i class="bi bi-box-arrow-right"></i> Log Keluar
                </a>
            </div>
        </div>
        <button class="mobile-nav-toggle" id="mobileNavToggle" type="button" aria-label="Buka menu navigasi" aria-expanded="false" onclick="toggleMobileNav(event)">
            <i class="bi bi-list"></i>
        </button>
        </div>
    </header>

    <div class="dashboard-container">
        <!-- ==========================================
             TAB 1: RINGKASAN
        =========================================== -->
        <div id="tab-ringkasan" class="tab-pane-custom active">
            <!-- 1. Welcome Banner -->
            <?php
            $manualPdfHref = '../assets/docs/manual_peniaga.pdf';
            $hasManualPdf = file_exists(__DIR__ . '/../assets/docs/manual_peniaga.pdf');
            ?>
            <div class="welcome-card">
                <div>
                    <h1>Selamat Datang, <?= htmlspecialchars($userName) ?>!</h1>
                    <p>Urus dan semak status permohonan petak Bazar Ramadan anda dengan mudah secara atas talian.</p>
                </div>
                <div class="flex-shrink-0">
                    <?php if ($hasManualPdf): ?>
                        <a href="<?= htmlspecialchars($manualPdfHref, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn-welcome-manual">
                            <i class="bi bi-file-earmark-pdf-fill text-danger"></i> Manual Pengguna (PDF)
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn-welcome-manual" onclick="alert('Fail Manual Pengguna (PDF) akan dimuat naik tidak lama lagi.');">
                            <i class="bi bi-file-earmark-pdf-fill text-danger"></i> Manual Pengguna (PDF)
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Peringatan Lengkapkan Profil jika IC, No Tel, Alamat atau Gambar Pemohon tiada -->
            <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat']) || empty($peniaga['gambar_pemohon'])): ?>
                <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-3 p-3 mb-4 rounded-4 shadow-sm" style="background:#fffbeb; border: 1.5px solid #fde68a; border-left: 5px solid #f59e0b;">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width: 48px; height: 48px; border-radius: 12px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; font-size: 1.45rem; flex-shrink: 0;">
                            <i class="bi bi-person-exclamation"></i>
                        </div>
                        <div>
                            <strong style="color: #92400e; font-size: 0.98rem; display: block; margin-bottom: 2px;">Profil Anda Belum Lengkap!</strong>
                            <p class="mb-0 text-muted" style="font-size: 0.86rem; line-height: 1.45;">
                                Sila lengkapkan <strong>No. Kad Pengenalan (12 digit)</strong>, <strong>No. Telefon</strong>, <strong>Alamat Kediaman</strong>, serta <strong>Muat Naik Gambar Pemohon</strong> di profil anda.
                                Maklumat ini adalah <strong>wajib</strong> dan dikunci secara automatik di borang permohonan petak.
                            </p>
                        </div>
                    </div>
                    <a href="profil.php" class="btn btn-warning fw-bold px-3 py-2 text-dark" style="border-radius: 9px; font-size: 0.85rem; white-space: nowrap; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.25);">
                        <i class="bi bi-person-gear me-1"></i> Lengkapkan Profil &amp; Gambar
                    </a>
                </div>
            <?php endif; ?>

            <!-- Peringatan Ringkas & Padat Status Permohonan Aktif (Terus ke Sejarah Permohonan) -->
            <?php
            $saApprovedList = [];
            $saWaitingList = [];
            $openBeforeCloseList = [];

            foreach ($applications as $app) {
                if ($app['status'] === 'Diluluskan') {
                    continue;
                }

                $isClosed = isTarikhTutupPermohonan($app['tahun_bazar'] ?? null);
                $bukaStatus = $app['status_buka_kemaskini'] ?? '';
                $mohonBuka = (int)($app['mohon_buka_kemaskini'] ?? 0);

                $isExpiredKhusus = false;
                $tarikhTamatKhususStr = '';
                if (!empty($app['tarikh_tamat_kemaskini'])) {
                    try {
                        $dtKhusus = new DateTime($app['tarikh_tamat_kemaskini']);
                        $dtNow = new DateTime();
                        $isExpiredKhusus = ($dtNow > $dtKhusus);
                        $tarikhTamatKhususStr = $dtKhusus->format('d/m/Y h:i A');
                    } catch (Throwable $e) {}
                }

                if ($bukaStatus === 'Diluluskan' && !$isExpiredKhusus) {
                    $app['_tarikh_tamat_str'] = $tarikhTamatKhususStr;
                    $saApprovedList[] = $app;
                } elseif ($mohonBuka === 1 && $bukaStatus === 'Menunggu Kelulusan') {
                    $saWaitingList[] = $app;
                } elseif (!$isClosed) {
                    $openBeforeCloseList[] = $app;
                }
            }

            $cntSaApproved = count($saApprovedList);
            $cntSaWaiting = count($saWaitingList);
            $cntOpenBeforeClose = count($openBeforeCloseList);
            $hasActiveNotice = ($cntSaApproved > 0 || $cntSaWaiting > 0 || $cntOpenBeforeClose > 0);
            ?>

            <?php if ($hasActiveNotice): ?>
                <?php
                if ($cntSaApproved > 0) {
                    $bannerStyle = 'background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border: 1.5px solid #f59e0b; border-left: 5px solid #f59e0b;';
                    $iconBoxStyle = 'background: #f59e0b; color: #ffffff; box-shadow: 0 3px 8px rgba(245, 158, 11, 0.25);';
                    $iconClass = 'bi-shield-exclamation';
                    $bannerTitle = 'Tindakan Diperlukan: Kemas Kini Permohonan';
                    $btnClass = 'btn btn-warning btn-sm fw-bold text-dark';
                    $btnStyle = 'border-radius: 9px; white-space: nowrap; font-size: 0.84rem;';
                } elseif ($cntSaWaiting > 0) {
                    $bannerStyle = 'background: #fffbeb; border: 1.5px solid #fde68a; border-left: 5px solid #d97706;';
                    $iconBoxStyle = 'background: #fef3c7; color: #d97706; border: 1px solid #fde68a;';
                    $iconClass = 'bi-hourglass-split';
                    $bannerTitle = 'Status Kemas Kini Permohonan';
                    $btnClass = 'btn btn-warning btn-sm fw-bold text-dark';
                    $btnStyle = 'border-radius: 9px; white-space: nowrap; font-size: 0.84rem;';
                } else {
                    $bannerStyle = 'background: #f0fdfa; border: 1.5px solid #99f6e4; border-left: 5px solid #00897b;';
                    $iconBoxStyle = 'background: #e6f4f2; color: #00897b; border: 1px solid #99f6e4;';
                    $iconClass = 'bi-pencil-square';
                    $bannerTitle = 'Peringatan Permohonan Aktif';
                    $btnClass = 'btn btn-sm fw-bold text-white';
                    $btnStyle = 'background: #00897b; border-radius: 9px; white-space: nowrap; font-size: 0.84rem;';
                }
                ?>
                <div class="rounded-4 shadow-sm px-3 py-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-3" style="<?= $bannerStyle ?>">
                    <div class="d-flex align-items-center gap-3 flex-grow-1" style="min-width: 240px;">
                        <div style="width: 42px; height: 42px; border-radius: 11px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; <?= $iconBoxStyle ?>">
                            <i class="bi <?= $iconClass ?>"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                <span class="fw-bold text-dark" style="font-size: 0.95rem;"><?= $bannerTitle ?></span>
                                <?php if ($cntSaApproved > 0): ?>
                                    <span class="badge bg-warning text-dark rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                        <i class="bi bi-unlock-fill me-1"></i><?= $cntSaApproved ?> Dibenarkan Super Admin
                                    </span>
                                <?php endif; ?>
                                <?php if ($cntSaWaiting > 0): ?>
                                    <span class="badge bg-white text-warning-emphasis border border-warning-subtle rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                        <i class="bi bi-hourglass-split me-1"></i><?= $cntSaWaiting ?> Menunggu SA
                                    </span>
                                <?php endif; ?>
                                <?php if ($cntOpenBeforeClose > 0): ?>
                                    <span class="badge bg-white border rounded-pill px-2 py-1" style="font-size: 0.72rem; color: #00897b; border-color: #99f6e4 !important;">
                                        <i class="bi bi-pencil-square me-1"></i><?= $cntOpenBeforeClose ?> Sebelum Tarikh Tutup
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="text-secondary" style="font-size: 0.82rem; line-height: 1.45;">
                                <?php if ($cntSaApproved > 0): ?>
                                    <?php
                                    $saHighlights = [];
                                    foreach (array_slice($saApprovedList, 0, 2) as $saApp) {
                                        $itemTxt = '<strong>#' . (int)$saApp['id'] . '</strong> (' . htmlspecialchars($saApp['lokasi_bazar'], ENT_QUOTES, 'UTF-8');
                                        $noteRaw = trim((string)($saApp['sebab_mohon_kemaskini'] ?? ''));
                                        if ($noteRaw !== '') {
                                            $noteShort = function_exists('mb_strimwidth')
                                                ? mb_strimwidth($noteRaw, 0, 45, '...')
                                                : (strlen($noteRaw) > 45 ? substr($noteRaw, 0, 42) . '...' : $noteRaw);
                                            $itemTxt .= ' &mdash; <em>' . htmlspecialchars($noteShort, ENT_QUOTES, 'UTF-8') . '</em>';
                                        }
                                        $itemTxt .= ')';
                                        $saHighlights[] = $itemTxt;
                                    }
                                    $saSummary = implode(', ', $saHighlights);
                                    if ($cntSaApproved > 2) {
                                        $saSummary .= ' dan ' . ($cntSaApproved - 2) . ' lagi';
                                    }
                                    ?>
                                    Permohonan <?= $saSummary ?> telah dibuka untuk kemas kini oleh Super Admin.<?php if ($cntOpenBeforeClose > 0): ?> <strong><?= $cntOpenBeforeClose ?> permohonan</strong> lain juga masih boleh dikemas kini sebelum tarikh tutup.<?php endif; ?>
                                <?php elseif ($cntSaWaiting > 0): ?>
                                    <strong><?= $cntSaWaiting ?> permohonan</strong> sedang menunggu kelulusan buka kemas kini Super Admin<?php if ($cntOpenBeforeClose > 0): ?> dan <strong><?= $cntOpenBeforeClose ?> permohonan</strong> lagi masih boleh dikemas kini sebelum tarikh tutup<?php endif; ?>.
                                <?php else: ?>
                                    Anda mempunyai <strong><?= $cntOpenBeforeClose ?> permohonan</strong> sedang disemak yang masih boleh dikemas kini maklumat atau dokumen sebelum tarikh tutup.
                                <?php endif; ?>
                                Sila ke <strong>Sejarah Permohonan</strong> untuk semakan &amp; tindakan.
                            </div>
                        </div>
                    </div>
                    <div class="flex-shrink-0">
                        <a href="sejarah.php" class="<?= $btnClass ?> px-3 py-2 shadow-sm d-inline-flex align-items-center gap-2" style="<?= $btnStyle ?>">
                            <i class="bi bi-clock-history"></i> Sejarah Permohonan <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Countdown Tarikh Buka & Tarikh Tutup Permohonan -->
            <?php if ($activeInfo): ?>
                <?php
                $startDtStr = $activeInfo['tarikh_mula'] . ' ' . $activeInfo['masa_mula'];
                $closeDtStr = $activeInfo['tarikh_tutup'] . ' ' . $activeInfo['masa_tutup'];
                $startFormatted = date('d/m/Y h:i A', strtotime($startDtStr));
                $closeFormatted = date('d/m/Y h:i A', strtotime($closeDtStr));
                ?>
                <div class="countdown-card mb-3">
                    <div class="countdown-info">
                        <h3 id="cd-title">
                            <i class="bi bi-clock text-primary"></i>
                            <span><?= htmlspecialchars($activeInfo['tajuk']) ?></span>
                        </h3>
                        <p id="cd-subtitle">
                            <i class="bi bi-calendar-event me-1"></i>
                            Tempoh: <strong><?= $startFormatted ?></strong> hingga <strong><?= $closeFormatted ?></strong>
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="countdown-badges-wrap" id="countdown-boxes">
                            <div class="cd-box"><span class="cd-num" id="cd-days">00</span><span class="cd-label">Hari</span></div>
                            <div class="cd-box"><span class="cd-num" id="cd-hours">00</span><span class="cd-label">Jam</span></div>
                            <div class="cd-box"><span class="cd-num" id="cd-mins">00</span><span class="cd-label">Minit</span></div>
                            <div class="cd-box"><span class="cd-num" id="cd-secs">00</span><span class="cd-label">Saat</span></div>
                        </div>
                        <div id="btn-mohon-container">
                            <?php if ($sudahMohonTahunIni): ?>
                                <a href="sejarah.php" class="btn btn-outline-success fw-bold px-3 py-2" style="border-radius:10px; font-size:0.9rem;">
                                    <i class="bi bi-check-circle-fill me-1"></i> Sudah Memohon (<?= (int)$tahunAktifBazar ?>)
                                </a>
                            <?php else: ?>
                                <a href="permohonan.php" class="btn btn-success fw-bold px-3 py-2" style="border-radius:10px; font-size:0.9rem;">
                                    <i class="bi bi-pencil-square me-1"></i> Mohon Petak Sekarang
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Keputusan Cabutan Undi Petak bagi Peniaga yang Berjaya -->
            <?php
            $approvedApps = array_filter($applications, function($a) {
                return $a['status'] === 'Diluluskan';
            });
            ?>
            <?php if (!empty($approvedApps)): ?>
                <?php foreach ($approvedApps as $app): ?>
                    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4" style="background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%); border: 1.5px solid #86efac !important;">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div style="width: 54px; height: 54px; border-radius: 14px; background: #059669; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 1.65rem; flex-shrink: 0; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);">
                                    <i class="bi bi-award-fill"></i>
                                </div>
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                        <span class="badge bg-success text-white px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Permohonan Diluluskan
                                        </span>
                                        <span class="badge bg-white text-secondary border px-2 py-1" style="font-size: 0.75rem;">
                                            Tahun <?= htmlspecialchars($app['tahun_bazar'] ?? date('Y')) ?>
                                        </span>
                                    </div>
                                    <h4 class="fw-bold text-dark mb-1" style="font-size: 1.15rem;">
                                        Tahniah! Permohonan Bazar Anda Telah Berjaya
                                    </h4>
                                    <p class="text-secondary small mb-0">
                                        <i class="bi bi-geo-alt-fill text-danger me-1"></i><strong><?= htmlspecialchars($app['lokasi_bazar']) ?></strong>
                                        &bull; Kategori: <strong><?= htmlspecialchars($app['kategori_jualan']) ?></strong>
                                    </p>
                                </div>
                            </div>

                            <div>
                                <?php if (!empty($app['no_undi'])): ?>
                                    <div class="p-3 rounded-3 bg-white border border-success text-center shadow-sm" style="min-width: 190px;">
                                        <span class="text-muted d-block small text-uppercase fw-bold" style="letter-spacing: 0.5px; font-size: 11px;">
                                            <i class="bi bi-ticket-perforated text-success me-1"></i> No. Petak Undian Anda
                                        </span>
                                        <div class="fw-bold text-success font-monospace" style="font-size: 1.85rem; letter-spacing: 1px; line-height: 1.2; margin: 4px 0;">
                                            Petak <?= htmlspecialchars($app['no_undi']) ?>
                                        </div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" style="font-size: 10.5px;">
                                            <i class="bi bi-lock-fill me-1"></i> Disahkan Kekal MPM
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <div class="p-3 rounded-3 bg-white border border-warning text-center shadow-sm" style="min-width: 190px;">
                                        <span class="text-muted d-block small text-uppercase fw-bold" style="letter-spacing: 0.5px; font-size: 11px;">
                                            <i class="bi bi-clock-history text-warning me-1"></i> Cabutan Undi
                                        </span>
                                        <div class="fw-bold text-warning" style="font-size: 1.1rem; margin: 4px 0;">
                                            Menunggu Sesi Undi
                                        </div>
                                        <span class="text-muted" style="font-size: 10.5px; display: block;">
                                            Nombor petak akan dikemas kini selepas sesi cabutan selesai
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Peringatan Semakan & Kemas Kini Permohonan (dipaparkan jika tiada banner aktif di atas) -->
            <?php if ($totalApp > 0 && empty($hasActiveNotice)): ?>
                <div class="alert alert-warning border-warning-subtle shadow-sm rounded-4 d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4 p-3" style="background:#fffbeb; border:1.5px solid #fde68a;">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width:42px; height:42px; border-radius:10px; background:#fef3c7; color:#d97706; display:flex; align-items:center; justify-content:center; font-size:1.35rem; flex-shrink:0;">
                            <i class="bi bi-bell-fill"></i>
                        </div>
                        <div>
                            <div class="fw-bold text-dark" style="font-size:0.95rem;">Peringatan Semakan Permohonan Petak Bazar</div>
                            <div class="text-secondary small">Sila semak status dan dokumen sokongan permohonan anda di <strong>Sejarah Permohonan</strong>.</div>
                        </div>
                    </div>
                    <a href="sejarah.php" class="btn btn-sm btn-warning fw-bold text-dark d-inline-flex align-items-center gap-1 shadow-sm px-3 py-2" style="border-radius:8px;">
                        <i class="bi bi-clock-history"></i> Sejarah Permohonan
                    </a>
                </div>
            <?php endif; ?>

            <!-- Panduan Permohonan: 3 Langkah Mudah (Menggantikan 3 Kad Asas) -->
            <div id="panduan-permohonan-box" class="onboarding-guide-card p-4 rounded-4 shadow-sm mb-4" style="background: #ffffff; border: 1.5px solid #e2e8f0;">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-3 border-bottom">
                    <div>
                        <h4 class="fw-bold mb-1" style="color: #0f172a; font-size: 1.15rem;">
                            <i class="bi bi-compass text-teal me-2" style="color: #00897b;"></i>
                            Panduan Permohonan: 3 Langkah Mudah
                        </h4>
                        <p class="text-muted mb-0" style="font-size: 0.85rem;">
                            Ikuti langkah mudah di bawah untuk memastikan permohonan petak Bazar Ramadan anda lengkap dan diproses dengan lancar.
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge px-3 py-2" style="background: #e6f4f2; color: #00897b; font-weight: 700; border-radius: 20px; font-size: 0.78rem;">
                            <i class="bi bi-info-circle me-1"></i> Panduan Peniaga
                        </span>
                    </div>
                </div>

                <div class="row g-3">
                    <!-- Langkah 1: Lengkapkan Profil -->
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between" style="background: #f8fafc; border: 1.5px solid <?= (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat']) || empty($peniaga['gambar_pemohon'])) ? '#fde68a' : '#bbf7d0' ?>;">
                            <div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="badge" style="background: #00897b; color: #fff; font-size: 0.75rem;">Langkah 1</span>
                                    <?php if (!empty($peniaga['no_kp']) && !empty($peniaga['no_tel']) && !empty($peniaga['alamat']) && !empty($peniaga['gambar_pemohon'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.72rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Selesai
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                            <i class="bi bi-exclamation-circle-fill me-1"></i> Perlu Tindakan
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    <i class="bi bi-person-vcard text-primary"></i> Lengkapkan Profil &amp; Gambar
                                </h6>
                                <p class="text-muted small mb-3" style="font-size: 0.8rem; line-height: 1.45;">
                                    Pastikan Nama, No. Kad Pengenalan (12 digit), No. Telefon, Alamat dan Gambar Pemohon lengkap. Maklumat ini dikunci dan diselaraskan ke borang permohonan.
                                </p>
                            </div>
                            <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat']) || empty($peniaga['gambar_pemohon'])): ?>
                                <a href="profil.php" class="btn btn-warning btn-sm fw-bold w-100 text-dark" style="border-radius: 8px; font-size: 0.8rem;">
                                    <i class="bi bi-person-gear me-1"></i> Lengkapkan Profil &amp; Gambar
                                </a>
                            <?php else: ?>
                                <a href="profil.php" class="btn btn-outline-secondary btn-sm fw-semibold w-100" style="border-radius: 8px; font-size: 0.8rem;">
                                    <i class="bi bi-person-check me-1"></i> Semak Profil
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Langkah 2: Sediakan Dokumen Sokongan -->
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between" style="background: #f8fafc; border: 1.5px solid #e2e8f0;">
                            <div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="badge" style="background: #0284c7; color: #fff; font-size: 0.75rem;">Langkah 2</span>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 0.72rem;">
                                        Dokumen PDF
                                    </span>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    <i class="bi bi-file-earmark-pdf text-danger"></i> Sediakan Dokumen
                                </h6>
                                <p class="text-muted small mb-3" style="font-size: 0.8rem; line-height: 1.45;">
                                    Sediakan salinan PDF: Sijil SSM / Muar (jika ada), Buku Suntikan Anti-Tifoid, dan Sijil Kursus Pengendali Makanan sebelum memohon.
                                </p>
                            </div>
                            <a href="#syarat" onclick="switchTab('syarat'); return false;" class="btn btn-outline-primary btn-sm fw-semibold w-100" style="border-radius: 8px; font-size: 0.8rem;">
                                <i class="bi bi-file-text me-1"></i> Semak Syarat Dokumen
                            </a>
                        </div>
                    </div>

                    <!-- Langkah 3: Pilih Lokasi & Hantar Permohonan -->
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between" style="background: #f8fafc; border: 1.5px solid #e2e8f0;">
                            <div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="badge" style="background: #16a34a; color: #fff; font-size: 0.75rem;">Langkah 3</span>
                                    <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.72rem;">Permohonan</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    <i class="bi bi-shop text-success"></i> Pilih Lokasi &amp; Hantar
                                </h6>
                                <p class="text-muted small mb-3" style="font-size: 0.8rem; line-height: 1.45;">
                                    Pilih lokasi bazar kegemaran, isi kategori jualan, muat naik fail PDF sokongan dan hantar permohonan sebelum tarikh tutup.
                                </p>
                            </div>
                            <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat']) || empty($peniaga['gambar_pemohon'])): ?>
                                <button class="btn btn-secondary btn-sm fw-semibold w-100" disabled style="border-radius: 8px; font-size: 0.8rem;" title="Sila lengkapkan profil dan muat naik gambar terlebih dahulu">
                                    <i class="bi bi-lock me-1"></i> Lengkapkan Langkah 1 Dahulu
                                </button>
                            <?php elseif ($sudahMohonTahunIni): ?>
                                <a href="sejarah.php" class="btn btn-outline-success btn-sm fw-bold w-100" style="border-radius: 8px; font-size: 0.8rem;">
                                    <i class="bi bi-check-circle-fill me-1"></i> Permohonan <?= (int)$tahunAktifBazar ?> Dihantar
                                </a>
                            <?php else: ?>
                                <a href="permohonan.php" class="btn btn-success btn-sm fw-bold w-100" style="border-radius: 8px; font-size: 0.8rem;">
                                    <i class="bi bi-pencil-square me-1"></i> Mula Permohonan Petak
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- ==========================================
             TAB 2: MAKLUMAT TERKINI & HEBAHAN (POSTER)
        =========================================== -->
        <div id="tab-maklumat" class="tab-pane-custom">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <div>
                    <h4 class="fw-bold mb-1 text-dark" style="font-size: 1.22rem;">
                        <i class="bi bi-megaphone-fill text-teal me-2" style="color: #00897b;"></i> Maklumat &amp; Hebahan Terkini
                    </h4>
                    <p class="text-muted small mb-0">Pengumuman rasmi dan poster hebahan sesi Bazar Ramadan daripada Majlis Perbandaran Muar.</p>
                </div>
                <div>
                    <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="btnToggleLepas" onclick="toggleMaklumatLepas()" style="border-radius: 9px; font-size: 0.83rem;">
                        <i class="bi bi-clock-history me-1"></i> <span id="textToggleLepas">Lihat Maklumat Lepas (<?= count($maklumatLepasList) ?>)</span>
                    </button>
                </div>
            </div>

            <!-- SEKSYEN HEBAHAN TERKINI (DENGAN POSTER) -->
            <div id="seksyen-maklumat-terkini">
                <?php if ($maklumatTerkini): ?>
                    <?php
                    $startDtTerkini = $maklumatTerkini['tarikh_mula'] . ' ' . $maklumatTerkini['masa_mula'];
                    $closeDtTerkini = $maklumatTerkini['tarikh_tutup'] . ' ' . $maklumatTerkini['masa_tutup'];
                    $startFmt = !empty($maklumatTerkini['tarikh_mula']) ? date('d/m/Y h:i A', strtotime($startDtTerkini)) : '-';
                    $closeFmt = !empty($maklumatTerkini['tarikh_tutup']) ? date('d/m/Y h:i A', strtotime($closeDtTerkini)) : '-';
                    $hasPoster = !empty($maklumatTerkini['gambar']) && file_exists(dirname(__DIR__) . '/uploads/maklumat/' . $maklumatTerkini['gambar']);
                    $posterUrl = $hasPoster ? ('../uploads/maklumat/' . htmlspecialchars($maklumatTerkini['gambar'])) : '';
                    ?>
                    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4" style="background:#ffffff; border:1px solid #e2e8f0 !important;">
                        <div class="row g-4 align-items-center">
                            <!-- Butiran Hebahan (Kiri) -->
                            <div class="<?= $hasPoster ? 'col-lg-7' : 'col-12' ?>">
                                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size:0.75rem;">
                                        <i class="bi bi-broadcast me-1"></i> Hebahan Rasmi
                                    </span>
                                    <span class="badge bg-light text-secondary border px-2 py-1" style="font-size:0.75rem;">
                                        <i class="bi bi-calendar3 me-1"></i> Diterbitkan: <?= date('d M Y', strtotime($maklumatTerkini['tarikh_dicipta'])) ?>
                                    </span>
                                </div>

                                <h3 class="fw-bold text-dark mb-3" style="font-size: 1.45rem; letter-spacing: -0.01em;">
                                    <?= htmlspecialchars($maklumatTerkini['tajuk']) ?>
                                </h3>

                                <div class="p-3 rounded-3 mb-3" style="background: #f8fafc; border: 1.5px solid #e2e8f0;">
                                    <div class="d-flex align-items-center gap-2 text-dark fw-bold mb-1" style="font-size: 0.92rem;">
                                        <i class="bi bi-calendar-check-fill text-teal" style="color: #00897b;"></i> Tempoh Permohonan Dibuka:
                                    </div>
                                    <div class="text-secondary small ps-4">
                                        <?= $startFmt ?> &mdash; <?= $closeFmt ?>
                                    </div>
                                </div>

                                <?php if (!empty($maklumatTerkini['keterangan'])): ?>
                                    <div class="mb-4 text-secondary" style="font-size: 0.94rem; line-height: 1.7; white-space: pre-line;">
                                        <?= htmlspecialchars($maklumatTerkini['keterangan']) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex align-items-center gap-2 flex-wrap pt-2">
                                    <?php if ($sudahMohonTahunIni): ?>
                                        <a href="sejarah.php" class="btn btn-outline-success fw-bold px-4 py-2" style="border-radius:10px; font-size:0.9rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Sudah Memohon (<?= (int)$tahunAktifBazar ?>)
                                        </a>
                                    <?php else: ?>
                                        <a href="permohonan.php" class="btn btn-success fw-bold px-4 py-2" style="border-radius:10px; font-size:0.9rem;">
                                            <i class="bi bi-pencil-square me-1"></i> Mohon Petak Sekarang
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($hasPoster): ?>
                                        <a href="<?= $posterUrl ?>" target="_blank" class="btn btn-outline-secondary px-3 py-2" style="border-radius:10px; font-size:0.9rem;">
                                            <i class="bi bi-zoom-in me-1"></i> Buka Poster Penuh
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Poster Gambar (Kanan) -->
                            <?php if ($hasPoster): ?>
                                <div class="col-lg-5 text-center">
                                    <div class="p-2 rounded-4" style="background: #f8fafc; border: 1.5px solid #e2e8f0;">
                                        <a href="<?= $posterUrl ?>" target="_blank" title="Klik untuk lihat poster saiz penuh">
                                            <img src="<?= $posterUrl ?>" alt="Poster Hebahan" class="img-fluid rounded-3 shadow-sm" style="max-height: 480px; width: 100%; object-fit: contain; cursor: pointer;">
                                        </a>
                                        <div class="text-muted small mt-2 py-1" style="font-size: 0.78rem;">
                                            <i class="bi bi-arrows-fullscreen text-teal me-1"></i> Klik pada poster untuk lihat gambar penuh
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center mb-4" style="background:#ffffff; border:1px solid #e2e8f0 !important;">
                        <i class="bi bi-info-circle text-muted" style="font-size: 2.5rem;"></i>
                        <h5 class="fw-bold text-dark mt-3 mb-1">Tiada Maklumat Terkini Diterbitkan</h5>
                        <p class="text-muted small mb-0">Hebahan atau poster sesi bazar terbaharu akan dimuat naik oleh pentadbiran MPM dalam masa terdekat.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- SEKSYEN MAKLUMAT LEPAS (ARKIB) -->
            <div id="seksyen-maklumat-lepas" style="display: none;">
                <div class="d-flex align-items-center justify-content-between mb-3 p-3 rounded-3" style="background: #f1f5f9; border: 1px solid #cbd5e1;">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-archive-fill text-teal" style="font-size: 1.2rem; color: #00897b;"></i>
                        <strong class="text-dark" style="font-size: 0.95rem;">Arkib Maklumat &amp; Hebahan Yang Lepas</strong>
                    </div>
                    <button type="button" class="btn btn-sm btn-light border fw-semibold" onclick="toggleMaklumatLepas()" style="border-radius: 8px; font-size: 0.8rem;">
                        <i class="bi bi-arrow-left me-1"></i> Kembali ke Hebahan Terkini
                    </button>
                </div>

                <?php if (!empty($maklumatLepasList)): ?>
                    <div class="row g-3">
                        <?php foreach ($maklumatLepasList as $mLepas): ?>
                            <?php
                            $hasPosterL = !empty($mLepas['gambar']) && file_exists(dirname(__DIR__) . '/uploads/maklumat/' . $mLepas['gambar']);
                            $posterUrlL = $hasPosterL ? ('../uploads/maklumat/' . htmlspecialchars($mLepas['gambar'])) : '';
                            $tutupDt = $mLepas['tarikh_tutup'] . ' ' . $mLepas['masa_tutup'];
                            $isExpiredL = (!empty($mLepas['tarikh_tutup']) && strtotime($tutupDt) < time());
                            ?>
                            <div class="col-12">
                                <div class="card border-0 shadow-sm rounded-4 p-3 mb-2" style="background: #ffffff; border: 1px solid #e2e8f0 !important;">
                                    <div class="row g-3 align-items-center">
                                        <?php if ($hasPosterL): ?>
                                            <div class="col-md-3 col-lg-2 text-center">
                                                <a href="<?= $posterUrlL ?>" target="_blank" title="Klik untuk lihat poster penuh">
                                                    <img src="<?= $posterUrlL ?>" alt="Poster" class="img-fluid rounded-3 border" style="max-height: 140px; width: auto; object-fit: contain;">
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                        <div class="<?= $hasPosterL ? 'col-md-9 col-lg-10' : 'col-12' ?>">
                                            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                                <?php if ($isExpiredL): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border px-2 py-1" style="font-size: 0.72rem;">
                                                        <i class="bi bi-clock-history me-1"></i> Tempoh Tamat
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border px-2 py-1" style="font-size: 0.72rem;">
                                                        <i class="bi bi-archive me-1"></i> Arkib
                                                    </span>
                                                <?php endif; ?>
                                                <span class="text-muted small" style="font-size: 0.76rem;">
                                                    <i class="bi bi-calendar3 me-1"></i> Diterbitkan: <?= date('d/m/Y', strtotime($mLepas['tarikh_dicipta'])) ?>
                                                </span>
                                            </div>
                                            <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">
                                                <?= htmlspecialchars($mLepas['tajuk']) ?>
                                            </h5>
                                            <div class="text-muted small mb-2" style="font-size: 0.82rem;">
                                                <i class="bi bi-calendar-event me-1"></i> Tempoh: <strong><?= date('d/m/Y', strtotime($mLepas['tarikh_mula'])) ?></strong> - <strong><?= date('d/m/Y', strtotime($mLepas['tarikh_tutup'])) ?></strong>
                                            </div>
                                            <?php if (!empty($mLepas['keterangan'])): ?>
                                                <p class="text-secondary small mb-2" style="font-size: 0.85rem; line-height: 1.5;">
                                                    <?= htmlspecialchars(mb_strimwidth($mLepas['keterangan'], 0, 220, '...')) ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($hasPosterL): ?>
                                                <a href="<?= $posterUrlL ?>" target="_blank" class="btn btn-outline-secondary btn-sm fw-semibold" style="border-radius: 7px; font-size: 0.78rem;">
                                                    <i class="bi bi-zoom-in me-1"></i> Lihat Poster Penuh
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-light border rounded-3 p-4 text-center">
                        <i class="bi bi-folder2-open text-muted" style="font-size: 2rem;"></i>
                        <p class="text-muted mb-0 mt-2 small">Tiada rekod maklumat atau hebahan lepas yang diarkibkan buat masa ini.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ==========================================
             TAB 3: TENTANG PORTAL
        =========================================== -->
        <div id="tab-tentang" class="tab-pane-custom">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <h4 class="fw-bold mb-0 text-dark" style="font-size: 1.18rem;">
                    <i class="bi bi-info-circle-fill text-teal me-2" style="color: #00897b;"></i> Tentang SMART BAZAR@MUAR
                </h4>
                <span class="badge px-3 py-2 bg-info-subtle text-info border border-info-subtle rounded-pill" style="font-size:0.75rem;">
                    <i class="bi bi-patch-check-fill me-1"></i> Inisiatif Digital MPM
                </span>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4" style="background:#ffffff; border:1px solid #e2e8f0 !important;">
                <p class="text-muted mb-4" style="font-size:0.92rem; line-height:1.65;">
                    <strong>SMART BAZAR@MUAR</strong> adalah platform digital rasmi Majlis Perbandaran Muar (MPM) yang dibangunkan untuk memodenkan dan mempercepatkan proses permohonan permit bazar ramadan, verifikasi dokumen kesihatan, serta memastikan ketelusan pengundian nombor petak bazar bagi para peniaga tempatan di seluruh daerah Muar.
                </p>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div style="width:36px; height:36px; border-radius:10px; background:#16a34a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.1rem;">
                                    <i class="bi bi-ticket-perforated-fill"></i>
                                </div>
                                <h6 class="fw-bold text-dark mb-0">Ketelusan Cabutan Undi</h6>
                            </div>
                            <p class="text-secondary small mb-0" style="font-size:0.83rem; line-height:1.5;">
                                Pengundian nombor petak bazar disahkan secara berintegriti di hadapan pegawai dan direkodkan kekal di sistem tanpa sebarang manipulasi.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:#eff6ff; border:1px solid #bfdbfe;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div style="width:36px; height:36px; border-radius:10px; background:#2563eb; color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.1rem;">
                                    <i class="bi bi-lightning-charge-fill"></i>
                                </div>
                                <h6 class="fw-bold text-dark mb-0">Semakan Masa Nyata</h6>
                            </div>
                            <p class="text-secondary small mb-0" style="font-size:0.83rem; line-height:1.5;">
                                Status permohonan, dokumen PDF sokongan, dan surat tawaran boleh disemak pada bila-bila masa terus dari telefon bimbit atau komputer anda.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 h-100" style="background:#faf5ff; border:1px solid #e9d5ff;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div style="width:36px; height:36px; border-radius:10px; background:#9333ea; color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.1rem;">
                                    <i class="bi bi-people-fill"></i>
                                </div>
                                <h6 class="fw-bold text-dark mb-0">Hak Peniaga Tempatan</h6>
                            </div>
                            <p class="text-secondary small mb-0" style="font-size:0.83rem; line-height:1.5;">
                                Memelihara kuota petak peniaga anak jati Muar dengan kawalan ketat terhadap larangan penjualan atau penyewaan petak kepada pihak ketiga.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==========================================
             TAB 4: SENARAI LOKASI BAZAR & KUOTA
        =========================================== -->
        <div id="tab-lokasi" class="tab-pane-custom">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <div>
                    <h4 class="fw-bold mb-1 text-dark" style="font-size: 1.18rem;">
                        <i class="bi bi-geo-alt-fill text-danger me-2"></i> Senarai Lokasi &amp; Petak Bazar
                    </h4>
                    <p class="text-muted small mb-0">Senarai tapak bazar rasmi di bawah seliaan MPM serta maklumat jumlah petak dan pemohon bagi tahun <?= htmlspecialchars((string)$tahunSemasa) ?>.</p>
                </div>
            </div>

            <div class="row g-3">
                <?php if (!empty($senaraiLokasi)): ?>
                    <?php foreach ($senaraiLokasi as $loc): ?>
                        <?php
                        $jmlhPetak = (int)$loc['jumlah_petak'];
                        $jmlhPeniagaDiperlukan = (int)($loc['jumlah_peniaga_diperlukan'] ?? $jmlhPetak);
                        $diluluskan = (int)$loc['jumlah_diluluskan'];
                        $jmlhPemohon = (int)($loc['jumlah_pemohon'] ?? 0);
                        $baki = max(0, $jmlhPetak - $diluluskan);
                        $isPenuh = ($jmlhPetak > 0 && $baki === 0);
                        ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 d-flex flex-column justify-content-between" style="background:#ffffff; border:1px solid <?= $isPenuh ? '#fecaca' : '#e2e8f0' ?> !important;">
                                <div>
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <div style="width:36px; height:36px; border-radius:10px; background:<?= $isPenuh ? '#fee2e2' : '#e6f4f2' ?>; color:<?= $isPenuh ? '#dc2626' : '#00897b' ?>; display:flex; align-items:center; justify-content:center; font-size:1.1rem;">
                                            <i class="bi bi-shop"></i>
                                        </div>
                                        <?php if ($isPenuh): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size:0.72rem;">
                                                <i class="bi bi-x-circle-fill me-1"></i> Penuh
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size:0.72rem;">
                                                <i class="bi bi-check-circle-fill me-1"></i> Dibuka
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h6 class="fw-bold text-dark mb-2" style="font-size:0.95rem;">
                                        <?= htmlspecialchars($loc['nama_lokasi']) ?>
                                    </h6>
                                    <div class="d-flex align-items-center justify-content-between p-2 rounded-3 mb-3 text-center" style="background:#f8fafc; border:1px solid #e2e8f0;">
                                        <div class="text-center py-1" style="flex:1;">
                                            <span class="text-muted d-block" style="font-size:0.75rem; font-weight:500;">Petak Ditawarkan</span>
                                            <strong class="text-dark fs-5 fw-bold"><?= $jmlhPeniagaDiperlukan ?></strong>
                                        </div>
                                        <div style="width:1px; height:32px; background:#e2e8f0;"></div>
                                        <div class="text-center py-1" style="flex:1;">
                                            <span class="text-muted d-block" style="font-size:0.75rem; font-weight:500;">Jumlah Pemohon</span>
                                            <strong class="text-primary fs-5 fw-bold"><?= $jmlhPemohon ?></strong>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <?php if ($isPenuh): ?>
                                        <button class="btn btn-secondary btn-sm w-100 fw-semibold" disabled style="border-radius:8px; font-size:0.8rem;">
                                            <i class="bi bi-lock me-1"></i> Kuota Penuh
                                        </button>
                                    <?php elseif ($sudahMohonTahunIni): ?>
                                        <button class="btn btn-outline-secondary btn-sm w-100 fw-semibold" disabled style="border-radius:8px; font-size:0.8rem;" title="Had 1 permohonan setahun bagi setiap No. Kad Pengenalan">
                                            <i class="bi bi-check-circle me-1"></i> Sudah Memohon Tahun <?= (int)$tahunAktifBazar ?>
                                        </button>
                                    <?php else: ?>
                                        <a href="permohonan.php?lokasi_id=<?= (int)$loc['id'] ?>" class="btn btn-outline-success btn-sm w-100 fw-semibold" style="border-radius:8px; font-size:0.8rem;">
                                            <i class="bi bi-pencil-square me-1"></i> Mohon di Lokasi Ini
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="alert alert-info rounded-3 text-center mb-0">
                            <i class="bi bi-info-circle me-1"></i> Senarai kuota lokasi bagi sesi ini akan dikemas kini oleh pentadbir MPM tidak lama lagi.
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ==========================================
             TAB 5: SYARAT & KELAYAKAN
        =========================================== -->
        <div id="tab-syarat" class="tab-pane-custom">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4" style="background: #ffffff; border: 1.5px solid #e2e8f0 !important;">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-3 border-bottom">
                    <div>
                        <h4 class="fw-bold mb-1" style="color: #0f172a; font-size: 1.15rem;">
                            <i class="bi bi-journal-text text-teal me-2" style="color: #00897b;"></i>
                            Syarat &amp; Kelayakan Pelesenan Bazar
                        </h4>
                        <p class="text-muted mb-0" style="font-size: 0.85rem;">
                            Syarat-syarat rasmi yang ditetapkan oleh Majlis Perbandaran Muar bagi permohonan permit petak Bazar Ramadan.
                        </p>
                    </div>
                    <span class="badge px-3 py-2 bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill fw-bold" style="font-size: 0.78rem;">
                        <i class="bi bi-shield-exclamation me-1"></i> Wajib Dipatuhi
                    </span>
                </div>

                <h6 class="fw-bold text-dark mb-2 d-flex align-items-center gap-2">
                    <i class="bi bi-card-checklist text-success"></i> Syarat Kelayakan Pemohon:
                </h6>
                <ol style="color: #475569; font-size: 0.88rem; line-height: 1.8; margin-bottom: 1.5rem; padding-left: 20px;">
                    <li style="margin-bottom: 6px;">Pemohon mestilah <strong>Warganegara Malaysia</strong> dan berumur <strong>18 tahun ke atas</strong> pada tarikh permohonan dibuat.</li>
                    <li style="margin-bottom: 6px;">Keutamaan diberikan kepada individu yg mempunyai kad pengenalan beralamatkan kawasan daerah Muar serta penduduk yang menetap di dalam kawasan daerah Muar.</li>
                    <li style="margin-bottom: 6px;">Bagi penjual makanan dan minuman, pemohon serta semua pembantu gerai wajib telah menerima <strong>Suntikan Anti-Tifoid</strong> yang masih sah laku.</li>
                    <li style="margin-bottom: 6px;">Pemohon serta pembantu wajib mempunyai <strong>Sijil Kursus Pengendalian Makanan</strong> yang diiktiraf oleh Kementerian Kesihatan Malaysia (KKM).</li>
                    <li style="margin-bottom: 6px;">Permohonan hendaklah dibuat secara atas talian melalui portal <strong>SMART BAZAR@MUAR</strong> sebelum tarikh tutup rasmi.</li>
                </ol>

                <div class="p-3 rounded-3 mb-4" style="background: #fef2f2; border: 1.5px solid #fecaca;">
                    <h6 class="fw-bold text-danger mb-1 d-flex align-items-center gap-2" style="font-size: 0.92rem;">
                        <i class="bi bi-slash-circle-fill"></i> LARANGAN KERAS SUB-SEWA / PINDAH MILIK TAPAK:
                    </h6>
                    <p class="mb-0 text-danger-emphasis small" style="font-size: 0.84rem; line-height: 1.55;">
                        Peniaga yang berjaya memperoleh petak <strong>DILARANG SAMA SEKALI</strong> menjual, menyewakan, atau memindah milik petak kepada mana-mana pihak ketiga.
                        Tindakan pembatalan permit serta-merta dan senarai hitam (blacklist) akan dikenakan ke atas peniaga yang melanggar peraturan ini.
                    </p>
                </div>

                <h6 class="fw-bold text-dark mb-2 d-flex align-items-center gap-2">
                    <i class="bi bi-files text-primary"></i> Senarai Dokumen Sokongan PDF yang Diperlukan:
                </h6>
                <div class="row g-2">
                    <div class="col-md-3">
                        <div class="p-2 px-3 rounded-3 bg-light border text-center small fw-semibold text-secondary">
                            <i class="bi bi-file-earmark-person text-primary me-1"></i> Salinan MyKad
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 px-3 rounded-3 bg-light border text-center small fw-semibold text-secondary">
                            <i class="bi bi-file-earmark-text text-info me-1"></i> Salinan SSM
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 px-3 rounded-3 bg-light border text-center small fw-semibold text-secondary">
                            <i class="bi bi-file-earmark-medical text-danger me-1"></i> Kad Suntikan Anti-Tifoid
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 px-3 rounded-3 bg-light border text-center small fw-semibold text-secondary">
                            <i class="bi bi-file-earmark-check text-success me-1"></i> Sijil Pengendali Makanan
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Profile Dropdown Toggle
        function togglePeniagaDropdown(event) {
            event.stopPropagation();
            closeMobileNav();
            const menu = document.getElementById('peniagaDropdownMenu');
            if (menu) {
                menu.classList.toggle('show');
            }
        }

        // Mobile Navigation Drawer Toggle
        function closeMobileNav() {
            const nav = document.getElementById('dashboardNavLinks');
            const toggleBtn = document.getElementById('mobileNavToggle');
            if (nav) nav.classList.remove('mobile-open');
            if (toggleBtn) {
                toggleBtn.classList.remove('active');
                toggleBtn.setAttribute('aria-expanded', 'false');
                const icon = toggleBtn.querySelector('i');
                if (icon) icon.className = 'bi bi-list';
            }
        }

        function toggleMobileNav(event) {
            if (event) event.stopPropagation();
            const profileMenu = document.getElementById('peniagaDropdownMenu');
            if (profileMenu) profileMenu.classList.remove('show');
            const nav = document.getElementById('dashboardNavLinks');
            const toggleBtn = document.getElementById('mobileNavToggle');
            if (!nav || !toggleBtn) return;
            const isOpen = nav.classList.toggle('mobile-open');
            toggleBtn.classList.toggle('active', isOpen);
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const icon = toggleBtn.querySelector('i');
            if (icon) icon.className = isOpen ? 'bi bi-x-lg' : 'bi bi-list';
        }

        document.addEventListener('click', function(event) {
            const menu = document.getElementById('peniagaDropdownMenu');
            const btn = document.getElementById('userMenuBtn');
            if (menu && menu.classList.contains('show')) {
                if ((!btn || !btn.contains(event.target)) && !menu.contains(event.target)) {
                    menu.classList.remove('show');
                }
            }
            const nav = document.getElementById('dashboardNavLinks');
            const toggleBtn = document.getElementById('mobileNavToggle');
            if (nav && nav.classList.contains('mobile-open')) {
                if (!nav.contains(event.target) && (!toggleBtn || !toggleBtn.contains(event.target))) {
                    closeMobileNav();
                }
            }
        });

        // Countdown Timer Logic
        <?php if ($activeInfo): ?>
        (function() {
            const startDt = new Date("<?= date('Y-m-d\TH:i:s', strtotime($startDtStr)) ?>").getTime();
            const closeDt = new Date("<?= date('Y-m-d\TH:i:s', strtotime($closeDtStr)) ?>").getTime();
            const isStatusClosed = <?= (($activeInfo['status'] ?? 'Aktif') !== 'Aktif') ? 'true' : 'false' ?>;
            const cdTitle = document.getElementById('cd-title');
            const cdSubtitle = document.getElementById('cd-subtitle');
            const btnMohon = document.getElementById('btn-mohon-container');

            function pad(n) { return n < 10 ? '0' + n : n; }

            function updateCountdown() {
                const now = new Date().getTime();

                if (isStatusClosed) {
                    renderDiff(0);
                    if (cdTitle) cdTitle.innerHTML = '<i class="bi bi-x-circle-fill text-danger"></i> Permohonan Ditutup';
                    if (cdSubtitle) cdSubtitle.innerHTML = 'Permohonan dan kemas kini bazar bagi sesi ini telah ditutup oleh pentadbir.';
                    if (btnMohon) btnMohon.style.display = 'none';
                    return;
                }

                if (now < startDt) {
                    // Belum buka
                    const diff = startDt - now;
                    renderDiff(diff);
                    if (cdTitle) cdTitle.innerHTML = '<i class="bi bi-hourglass-split text-warning"></i> Permohonan Akan Dibuka Dalam:';
                    if (btnMohon) btnMohon.style.display = 'none';
                } else if (now >= startDt && now <= closeDt) {
                    // Sedang buka
                    const diff = closeDt - now;
                    renderDiff(diff);
                    if (cdTitle) cdTitle.innerHTML = '<i class="bi bi-check-circle-fill text-success"></i> Permohonan Sedang Dibuka! Berbaki:';
                    if (btnMohon) btnMohon.style.display = 'block';
                } else {
                    // Sudah tutup
                    renderDiff(0);
                    if (cdTitle) cdTitle.innerHTML = '<i class="bi bi-x-circle-fill text-danger"></i> Permohonan Telah Ditutup';
                    if (cdSubtitle) cdSubtitle.innerHTML = 'Tempoh permohonan bazar bagi sesi ini telah tamat.';
                    if (btnMohon) btnMohon.style.display = 'none';
                }
            }

            function renderDiff(diff) {
                if (diff <= 0) {
                    document.getElementById('cd-days').textContent = '00';
                    document.getElementById('cd-hours').textContent = '00';
                    document.getElementById('cd-mins').textContent = '00';
                    document.getElementById('cd-secs').textContent = '00';
                    return;
                }
                const days = Math.floor(diff / (1000 * 60 * 60 * 24));
                const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const mins = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                const secs = Math.floor((diff % (1000 * 60)) / 1000);

                document.getElementById('cd-days').textContent = pad(days);
                document.getElementById('cd-hours').textContent = pad(hours);
                document.getElementById('cd-mins').textContent = pad(mins);
                document.getElementById('cd-secs').textContent = pad(secs);
            }

            updateCountdown();
            setInterval(updateCountdown, 1000);
        })();
        <?php endif; ?>

        // Togol Paparan Maklumat Lepas (Arkib)
        function toggleMaklumatLepas() {
            const terkini = document.getElementById('seksyen-maklumat-terkini');
            const lepas = document.getElementById('seksyen-maklumat-lepas');
            const textToggle = document.getElementById('textToggleLepas');
            if (!terkini || !lepas) return;

            if (lepas.style.display === 'none' || lepas.style.display === '') {
                lepas.style.display = 'block';
                terkini.style.display = 'none';
                if (textToggle) textToggle.textContent = 'Kembali ke Hebahan Terkini';
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                lepas.style.display = 'none';
                terkini.style.display = 'block';
                if (textToggle) textToggle.textContent = 'Lihat Maklumat Lepas (<?= count($maklumatLepasList) ?>)';
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        // Sistem Pertukaran Tab (Single Page Tab Switcher)
        function switchTab(tabId) {
            if (tabId === 'panduan') {
                tabId = 'ringkasan';
                setTimeout(() => {
                    const el = document.getElementById('panduan-permohonan-box');
                    if (el) el.scrollIntoView({ behavior: 'smooth' });
                }, 150);
            }

            const tabs = ['ringkasan', 'maklumat', 'tentang', 'lokasi', 'syarat'];
            if (!tabs.includes(tabId)) {
                tabId = 'ringkasan';
            }

            // Sembunyikan semua tab & padam status aktif nav
            tabs.forEach(t => {
                const pane = document.getElementById('tab-' + t);
                if (pane) pane.classList.remove('active');
                const nav = document.getElementById('nav-' + t);
                if (nav) nav.classList.remove('active');
            });

            // Paparkan tab yang dipilih & aktifkan butang nav
            const targetPane = document.getElementById('tab-' + tabId);
            if (targetPane) {
                targetPane.classList.add('active');
            }

            const activeBtn = document.getElementById('nav-' + tabId);
            if (activeBtn) {
                activeBtn.classList.add('active');
            }

            closeMobileNav();

            // Kemaskini URL hash tanpa scroll melompat
            if (history.pushState) {
                history.pushState(null, null, '#' + tabId);
            } else {
                window.location.hash = tabId;
            }

            if (tabId !== 'ringkasan' || !window.location.hash.includes('panduan')) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        // Semak hash semasa muat semula halaman
        window.addEventListener('DOMContentLoaded', function() {
            const hash = window.location.hash.replace('#', '');
            const validTabs = ['ringkasan', 'maklumat', 'tentang', 'lokasi', 'panduan', 'syarat'];
            if (validTabs.includes(hash)) {
                switchTab(hash);
            } else {
                switchTab('ringkasan');
            }
        });

        // Pengendalian jika pengguna tekan butang Back/Forward browser
        window.addEventListener('hashchange', function() {
            const hash = window.location.hash.replace('#', '');
            const validTabs = ['ringkasan', 'maklumat', 'tentang', 'lokasi', 'panduan', 'syarat'];
            if (validTabs.includes(hash)) {
                switchTab(hash);
            }
        });
    </script>

    <?php include 'footer.php'; ?>
</body>

</html>
