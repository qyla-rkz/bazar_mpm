<?php
// peniaga/dashboard.php - Papan Pemuka Peniaga Sistem Bazar Ramadan MPM
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk peniaga
if (!isset($_SESSION['google_email']) && !isset($_SESSION['user_id']) && !isset($_SESSION['peniaga_id'])) {
    header('Location: ../login_peniaga.php');
    exit;
}

$userEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');
$userName  = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? 'Pemohon');
$userPic   = $_SESSION['google_picture'] ?? '';
$peniagaId = $_SESSION['peniaga_id'] ?? ($_SESSION['user_id'] ?? 0);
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
        if (!empty($peniaga['google_picture'])) $userPic = $peniaga['google_picture'];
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
if ($chkTetapan && $chkTetapan->num_rows > 0) {
    $tData = $chkTetapan->fetch_assoc();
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
    }
}

// Ambil rekod permohonan pemohon
$applications = [];
$totalApp = 0;
$pending = 0;
$needUpdate = 0;
$approved = 0;
$rejected = 0;

$appStmt = $conn->prepare("
    SELECT id, nama_penuh, alamat, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan,
           status, created_at, tahun_bazar, no_kp_pdf, ssm_pdf,
           buku_suntikan_tifoid_pdf, sijil_pengendali_makanan_pdf, catatan_kemaskini, sebab_ditolak
    FROM permohonan_bazar
    WHERE (gmail = ? AND gmail != '') OR (username = ? AND username != '')
    ORDER BY id DESC
");
$appStmt->bind_param("ss", $userEmail, $peniagaUsername);
$appStmt->execute();
$res = $appStmt->get_result();
while ($row = $res->fetch_assoc()) {
    $applications[] = $row;
    $totalApp++;
    if ($row['status'] === 'Menunggu Semakan') $pending++;
    elseif ($row['status'] === 'Perlu Kemaskini' || $row['status'] === 'Kemaskini') $needUpdate++;
    elseif ($row['status'] === 'Diluluskan') $approved++;
    elseif ($row['status'] === 'Ditolak' || $row['status'] === 'Tidak Diluluskan') $rejected++;
}
$appStmt->close();

function resolveDocUrl($docPath) {
    if (empty($docPath)) return '';
    $clean = ltrim($docPath, '/');
    if (strpos($clean, '../') === 0) {
        $clean = substr($clean, 3);
    }
    return '../' . $clean;
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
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

        .staff-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.65rem 4%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }

        .staff-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #0f172a;
        }

        .staff-brand img {
            height: 46px;
            width: auto;
        }

        .staff-brand-text h2 {
            font-size: 1.15rem;
            font-weight: 800;
            margin: 0;
            color: #0f172a;
        }

        .staff-brand-text span {
            font-size: 0.78rem;
            color: #64748b;
        }

        /* Profile Dropdown Box */
        .user-dropdown-wrapper {
            position: relative;
        }

        .user-chip-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 6px 14px 6px 8px;
            border-radius: 9999px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .user-chip-btn:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }

        .user-avatar-img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #00897b;
        }

        .user-chip-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #00897b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.95rem;
        }

        .user-chip-details {
            text-align: left;
            line-height: 1.2;
        }

        .user-chip-name {
            font-size: 0.85rem;
            font-weight: 700;
            color: #0f172a;
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: block;
        }

        .user-chip-role {
            font-size: 0.72rem;
            color: #00897b;
            font-weight: 600;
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
            font-size: 0.88rem;
            color: #334155;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: background 0.15s ease;
        }

        .peniaga-dropdown-menu .dropdown-item:hover {
            background: #f1f5f9;
            color: #0f172a;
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
            <img src="../assets/images/logo.png" alt="Logo MPM" onerror="this.src='../logo.png'">
            <div class="staff-brand-text">
                <h2>SMART BAZAR@MUAR</h2>
                <span>Portal Peniaga - Majlis Perbandaran Muar</span>
            </div>
        </a>

        <!-- Profile Chip with Box Dropdown -->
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
                    <?php if (!empty($peniaga['google_id']) || !empty($userPic)): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle mt-1" style="font-size:0.7rem;">
                            <i class="bi bi-google me-1"></i> Google Diselaraskan
                        </span>
                    <?php endif; ?>
                </div>
                <div class="dropdown-divider my-1"></div>
                <a href="dashboard.php" class="dropdown-item">
                    <i class="bi bi-speedometer2 me-2 text-success"></i> Papan Pemuka
                </a>
                <a href="profil.php" class="dropdown-item">
                    <i class="bi bi-person-circle me-2 text-primary"></i> Profil Saya
                </a>
                <a href="profil.php#zonBahaya" class="dropdown-item text-danger">
                    <i class="bi bi-trash3 me-2"></i> Mohon Padam Akaun
                </a>
                <div class="dropdown-divider my-1"></div>
                <a href="logout.php" class="dropdown-item text-danger" onclick="return confirm('Adakah anda pasti mahu log keluar?');">
                    <i class="bi bi-box-arrow-right me-2"></i> Log Keluar
                </a>
            </div>
        </div>
    </header>

    <div class="dashboard-container">
        <!-- 1. Welcome Banner (Without Mohon Petak Baharu button) -->
        <div class="welcome-card">
            <h1>Selamat Datang, <?= htmlspecialchars($userName) ?>!</h1>
            <p>Urus dan semak status permohonan petak Bazar Ramadan anda dengan mudah secara atas talian.</p>
        </div>

        <!-- Peringatan Lengkapkan Profil jika IC, No Tel atau Alamat tiada (Cadangan 1A) -->
        <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat'])): ?>
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-3 p-3 mb-4 rounded-4 shadow-sm" style="background:#fffbeb; border: 1.5px solid #fde68a; border-left: 5px solid #f59e0b;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width: 48px; height: 48px; border-radius: 12px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; font-size: 1.45rem; flex-shrink: 0;">
                        <i class="bi bi-person-exclamation"></i>
                    </div>
                    <div>
                        <strong style="color: #92400e; font-size: 0.98rem; display: block; margin-bottom: 2px;">Profil Anda Belum Lengkap!</strong>
                        <p class="mb-0 text-muted" style="font-size: 0.86rem; line-height: 1.45;">
                            Sila lengkapkan <strong>No. Kad Pengenalan (12 digit)</strong>, <strong>No. Telefon</strong>, dan <strong>Alamat Kediaman</strong> di profil anda.
                            Maklumat ini adalah <strong>wajib</strong> dan dikunci secara automatik di borang permohonan petak.
                        </p>
                    </div>
                </div>
                <a href="profil.php" class="btn btn-warning fw-bold px-3 py-2 text-dark" style="border-radius: 9px; font-size: 0.85rem; white-space: nowrap; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.25);">
                    <i class="bi bi-pencil-square me-1"></i> Lengkapkan Profil Sekarang
                </a>
            </div>
        <?php endif; ?>

        <!-- Panduan Permohonan: 3 Langkah Mudah -->
        <div class="onboarding-guide-card mb-4 p-4 rounded-4 shadow-sm" style="background: #ffffff; border: 1.5px solid #e2e8f0;">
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
                <span class="badge px-3 py-2" style="background: #e6f4f2; color: #00897b; font-weight: 700; border-radius: 20px; font-size: 0.78rem;">
                    <i class="bi bi-info-circle me-1"></i> Panduan Peniaga
                </span>
            </div>

            <div class="row g-3">
                <!-- Langkah 1: Lengkapkan Profil -->
                <div class="col-md-4">
                    <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between" style="background: #f8fafc; border: 1.5px solid <?= (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat'])) ? '#fde68a' : '#bbf7d0' ?>;">
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge" style="background: #00897b; color: #fff; font-size: 0.75rem;">Langkah 1</span>
                                <?php if (!empty($peniaga['no_kp']) && !empty($peniaga['no_tel']) && !empty($peniaga['alamat'])): ?>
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
                                <i class="bi bi-person-vcard text-primary"></i> Lengkapkan Profil
                            </h6>
                            <p class="text-muted small mb-3" style="font-size: 0.8rem; line-height: 1.45;">
                                Pastikan Nama, No. Kad Pengenalan (12 digit), No. Telefon dan Alamat lengkap. Maklumat ini dikunci dan diselaraskan ke borang permohonan.
                            </p>
                        </div>
                        <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat'])): ?>
                            <a href="profil.php" class="btn btn-warning btn-sm fw-bold w-100 text-dark" style="border-radius: 8px; font-size: 0.8rem;">
                                <i class="bi bi-pencil-square me-1"></i> Lengkapkan Profil Sekarang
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
                                Sediakan salinan PDF: Sijil SSM / Muar (jika ada), Buku Suntikan Tifoid, dan Sijil Kursus Pengendali Makanan sebelum memohon.
                            </p>
                        </div>
                        <a href="../syarat.php" class="btn btn-outline-primary btn-sm fw-semibold w-100" style="border-radius: 8px; font-size: 0.8rem;">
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
                        <?php if (empty($peniaga['no_kp']) || empty($peniaga['no_tel'])): ?>
                            <button class="btn btn-secondary btn-sm fw-semibold w-100" disabled style="border-radius: 8px; font-size: 0.8rem;" title="Sila lengkapkan profil terlebih dahulu">
                                <i class="bi bi-lock me-1"></i> Lengkapkan Langkah 1 Dahulu
                            </button>
                        <?php else: ?>
                            <a href="permohonan.php" class="btn btn-success btn-sm fw-bold w-100" style="border-radius: 8px; font-size: 0.8rem;">
                                <i class="bi bi-pencil-square me-1"></i> Mula Permohonan Petak
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Countdown Tarikh Buka & Tarikh Tutup Permohonan -->
        <?php if ($activeInfo): ?>
            <?php
            $startDtStr = $activeInfo['tarikh_mula'] . ' ' . $activeInfo['masa_mula'];
            $closeDtStr = $activeInfo['tarikh_tutup'] . ' ' . $activeInfo['masa_tutup'];
            $startFormatted = date('d/m/Y h:i A', strtotime($startDtStr));
            $closeFormatted = date('d/m/Y h:i A', strtotime($closeDtStr));
            ?>
            <div class="countdown-card">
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
                        <a href="permohonan.php" class="btn btn-success fw-bold px-3 py-2" style="border-radius:10px; font-size:0.9rem;">
                            <i class="bi bi-pencil-square me-1"></i> Mohon Petak Sekarang
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Stats Overview -->
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-card-title">Jumlah Permohonan</div>
                <div class="stat-card-val"><?= $totalApp ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-title">Menunggu Semakan</div>
                <div class="stat-card-val" style="color:#d97706;"><?= $pending ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-title">Diluluskan</div>
                <div class="stat-card-val" style="color:#16a34a;"><?= $approved ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-title">Tidak Diluluskan</div>
                <div class="stat-card-val" style="color:#dc2626;"><?= $rejected ?></div>
            </div>
        </div>

        <!-- 7. Tindakan Pantas (Termasuk Sejarah Permohonan) -->
        <h4 class="fw-bold mb-3" style="color: #0f172a; font-size: 1.18rem;">Tindakan Pantas</h4>
        <div class="quick-grid">
            <a href="permohonan.php" class="quick-card">
                <div class="quick-icon"><i class="bi bi-file-earmark-plus"></i></div>
                <div>
                    <div class="quick-title">Borang Permohonan</div>
                    <div class="quick-desc">Daftar petak bazar baharu</div>
                </div>
            </a>
            <a href="sejarah.php" class="quick-card">
                <div class="quick-icon" style="background:#fef3c7; color:#d97706;">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <div class="quick-title">Sejarah Permohonan</div>
                    <div class="quick-desc">Semak status rekod &amp; dokumen</div>
                </div>
            </a>
            <a href="../syarat.php" class="quick-card">
                <div class="quick-icon" style="background:#eff6ff; color:#2563eb;">
                    <i class="bi bi-info-circle"></i>
                </div>
                <div>
                    <div class="quick-title">Syarat &amp; Kelayakan</div>
                    <div class="quick-desc">Garis panduan dan peraturan</div>
                </div>
            </a>
            <a href="../index.php" class="quick-card">
                <div class="quick-icon" style="background:#f3e8ff; color:#9333ea;">
                    <i class="bi bi-house"></i>
                </div>
                <div>
                    <div class="quick-title">Laman Utama</div>
                    <div class="quick-desc">Kembali ke portal utama MPM</div>
                </div>
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Profile Dropdown Toggle
        function togglePeniagaDropdown(event) {
            event.stopPropagation();
            const menu = document.getElementById('peniagaDropdownMenu');
            if (menu) {
                menu.classList.toggle('show');
            }
        }

        document.addEventListener('click', function(event) {
            const menu = document.getElementById('peniagaDropdownMenu');
            const btn = document.getElementById('userMenuBtn');
            if (menu && menu.classList.contains('show')) {
                if (!btn.contains(event.target) && !menu.contains(event.target)) {
                    menu.classList.remove('show');
                }
            }
        });

        // Countdown Timer Logic
        <?php if ($activeInfo): ?>
        (function() {
            const startDt = new Date("<?= date('Y-m-d\TH:i:s', strtotime($startDtStr)) ?>").getTime();
            const closeDt = new Date("<?= date('Y-m-d\TH:i:s', strtotime($closeDtStr)) ?>").getTime();
            const cdTitle = document.getElementById('cd-title');
            const cdSubtitle = document.getElementById('cd-subtitle');
            const btnMohon = document.getElementById('btn-mohon-container');

            function pad(n) { return n < 10 ? '0' + n : n; }

            function updateCountdown() {
                const now = new Date().getTime();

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
    </script>
</body>

</html>
