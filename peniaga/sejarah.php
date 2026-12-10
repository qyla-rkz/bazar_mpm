<?php
// peniaga/sejarah.php - Sejarah & Rekod Permohonan Peniaga MPM
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk peniaga (RBAC)
requirePeniagaAuth('../login_peniaga.php');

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
        if (!empty($peniaga['username'])) $peniagaUsername = $peniaga['username'];
    }
    $pStmt->close();
}

// Parameter Tapisan
$filter_tahun = trim($_GET['tahun'] ?? '');
$filter_lokasi = trim($_GET['lokasi'] ?? '');
$filter_jenis_petak = trim($_GET['jenis_petak'] ?? '');
$filter_kategori = trim($_GET['kategori'] ?? '');
$isFiltered = ($filter_tahun !== '' || $filter_lokasi !== '' || $filter_jenis_petak !== '' || $filter_kategori !== '');

// Dapatkan senarai tahun bazar untuk dropdown (gabungkan rekod permohonan dan tetapan sesi)
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
    UNION
    SELECT tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY tahun DESC
");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $tahunList[] = (string)$tRow['tahun'];
    }
}
$currentYear = (string)date('Y');
if (!in_array($currentYear, $tahunList)) {
    $tahunList[] = $currentYear;
}
$tahunList = array_values(array_unique($tahunList));
rsort($tahunList);

// Dapatkan senarai lokasi bazar untuk dropdown
$lokasiList = [];
$lRes = $conn->query("SELECT DISTINCT nama_lokasi FROM lokasi_bazar ORDER BY nama_lokasi ASC");
if ($lRes) {
    while ($lRow = $lRes->fetch_assoc()) {
        if (!empty(trim($lRow['nama_lokasi']))) {
            $lokasiList[] = trim($lRow['nama_lokasi']);
        }
    }
}

// Dapatkan senarai jenis petak untuk dropdown
$jenisPetakList = [];
$jpRes = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
if ($jpRes) {
    while ($jpRow = $jpRes->fetch_assoc()) {
        if (!empty(trim($jpRow['pilihan_petak']))) {
            $jenisPetakList[] = trim($jpRow['pilihan_petak']);
        }
    }
}
if (empty($jenisPetakList)) {
    $jenisPetakList = ['1 Petak', '2 Petak', 'Berbakar (1 Petak)'];
}

// Dapatkan senarai kategori jualan untuk dropdown
$kategoriList = [];
$kRes = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
if ($kRes) {
    while ($kRow = $kRes->fetch_assoc()) {
        if (!empty(trim($kRow['kategori_jualan']))) {
            $kategoriList[] = trim($kRow['kategori_jualan']);
        }
    }
}
if (empty($kategoriList)) {
    $kategoriList = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
}

// Kira statistik keseluruhan peniaga (tanpa dipengaruhi filter untuk kad ringkasan)
$totalApp = 0;
$pending = 0;
$needUpdate = 0;
$approved = 0;
$rejected = 0;

$countStmt = $conn->prepare("
    SELECT status, COUNT(*) as cnt
    FROM permohonan_bazar
    WHERE (gmail = ? AND gmail != '') OR (username = ? AND username != '')
    GROUP BY status
");
if ($countStmt) {
    $countStmt->bind_param("ss", $userEmail, $peniagaUsername);
    $countStmt->execute();
    $cRes = $countStmt->get_result();
    while ($cRow = $cRes->fetch_assoc()) {
        $c = (int)$cRow['cnt'];
        $s = $cRow['status'];
        $totalApp += $c;
        if ($s === 'Menunggu Semakan' || $s === 'Disemak') $pending += $c;
        elseif ($s === 'Perlu Kemaskini' || $s === 'Kemaskini') $needUpdate += $c;
        elseif ($s === 'Diluluskan') $approved += $c;
        elseif ($s === 'Ditolak') $rejected += $c;
    }
    $countStmt->close();
}

// Ambil rekod permohonan peniaga mengikut tapisan
$applications = [];
$whereClauses = ["((gmail = ? AND gmail != '') OR (username = ? AND username != ''))"];
$paramTypes = "ss";
$paramValues = [$userEmail, $peniagaUsername];

if ($filter_tahun !== '' && $filter_tahun !== 'semua') {
    $whereClauses[] = "tahun_bazar = ?";
    $paramTypes .= "s";
    $paramValues[] = $filter_tahun;
}
if ($filter_lokasi !== '' && $filter_lokasi !== 'semua') {
    $whereClauses[] = "lokasi_bazar = ?";
    $paramTypes .= "s";
    $paramValues[] = $filter_lokasi;
}
if ($filter_jenis_petak !== '' && $filter_jenis_petak !== 'semua') {
    $whereClauses[] = "pilihan_petak = ?";
    $paramTypes .= "s";
    $paramValues[] = $filter_jenis_petak;
}
if ($filter_kategori !== '' && $filter_kategori !== 'semua') {
    $whereClauses[] = "kategori_jualan = ?";
    $paramTypes .= "s";
    $paramValues[] = $filter_kategori;
}

$whereSql = implode(" AND ", $whereClauses);
$appSql = "
    SELECT id, nama_penuh, alamat, no_telefon, lokasi_bazar, pilihan_petak, kategori_jualan, jenis_kategori_jualan,
           status, created_at, tahun_bazar, no_kp_pdf, ssm_pdf,
           buku_suntikan_tifoid_pdf, sijil_pengendali_makanan_pdf, catatan_kemaskini, sebab_ditolak,
           no_undi, tarikh_no_undi,
           mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, catatan_superadmin
    FROM permohonan_bazar
    WHERE {$whereSql}
    ORDER BY id DESC
";

$appStmt = $conn->prepare($appSql);
if ($appStmt) {
    $appStmt->bind_param($paramTypes, ...$paramValues);
    $appStmt->execute();
    $res = $appStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $applications[] = $row;
    }
    $appStmt->close();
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

    // Cari juga jika fail berada di mana-mana subfolder uploads/permohonan/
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Sejarah Permohonan | SMART BAZAR@MUAR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            color: #1e293b;
        }

        .dashboard-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            margin-bottom: 1.5rem;
        }

        .breadcrumb a {
            color: #00897b;
            text-decoration: none;
            font-weight: 600;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.75rem;
        }

        .page-header h1 {
            font-size: 1.6rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-header p {
            color: #64748b;
            font-size: 0.9rem;
            margin: 0;
        }

        /* Stats Cards */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: #ffffff;
            padding: 1.25rem;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }

        .stat-card-title {
            font-size: 0.78rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 0.35rem;
        }

        .stat-card-val {
            font-size: 1.75rem;
            font-weight: 800;
            color: #0f172a;
        }

        /* Table Card */
        .table-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 1.75rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.02);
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
            padding: 6px 12px;
            border-radius: 8px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
            transition: all 0.2s;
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
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-action-doc:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        /* Filter Card */
        .filter-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            margin-bottom: 1.5rem;
        }

        .filter-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 1.15rem;
        }

        .filter-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #e6f4f2;
            color: #00897b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .filter-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .filter-subtitle {
            font-size: 0.83rem;
            color: #64748b;
            margin: 0;
        }

        .filter-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.35rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .filter-select {
            font-size: 0.88rem;
            border-radius: 9px;
            border: 1.5px solid #cbd5e1;
            padding: 0.45rem 0.75rem;
            height: 42px;
            color: #0f172a;
            background-color: #ffffff;
            transition: all 0.2s ease;
        }

        .filter-select:focus {
            border-color: #00897b;
            box-shadow: 0 0 0 3px rgba(0, 137, 123, 0.15);
            outline: none;
        }

        .btn-filter-submit {
            background: #00897b;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.88rem;
            height: 42px;
            border-radius: 9px;
            border: none;
            padding: 0 1.25rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.2s;
            cursor: pointer;
        }

        .btn-filter-submit:hover {
            background: #00695c;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(0, 137, 123, 0.25);
        }

        .btn-filter-reset {
            background: #f1f5f9;
            color: #475569;
            font-weight: 600;
            font-size: 0.88rem;
            height: 42px;
            width: 42px;
            border-radius: 9px;
            border: 1px solid #cbd5e1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-filter-reset:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
    </style>
</head>

<body>
    <!-- Top Navbar -->
    <?php include 'header.php'; ?>

    <div class="dashboard-container">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1><i class="bi bi-clock-history text-warning"></i> Sejarah Permohonan</h1>
                <p>Senarai lengkap rekod permohonan petak Bazar Ramadan anda beserta status semakan dan dokumen berkaitan.</p>
            </div>
            <div>
                <a href="permohonan.php" class="btn btn-success fw-bold px-3 py-2" style="border-radius:10px;">
                    <i class="bi bi-plus-circle me-1"></i> Permohonan Baharu
                </a>
            </div>
        </div>

        <!-- Mesej Notifikasi Status -->
        <?php if (!empty($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm rounded-3 mb-4" role="alert">
                <i class="bi bi-check-circle-fill fs-5 text-success"></i>
                <div class="flex-grow-1"><?= htmlspecialchars($_SESSION['success']) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (!empty($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm rounded-3 mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-5 text-danger"></i>
                <div class="flex-grow-1"><?= htmlspecialchars($_SESSION['error']) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Summary Stats -->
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

        <!-- Filter Card -->
        <div class="filter-card">
            <div class="filter-header">
                <div class="filter-icon">
                    <i class="bi bi-funnel-fill"></i>
                </div>
                <div>
                    <h2 class="filter-title">Tapisan Sejarah Permohonan</h2>
                    <p class="filter-subtitle">Tapis senarai permohonan mengikut tahun, lokasi bazar, jenis petak, dan kategori jualan.</p>
                </div>
            </div>
            <form method="GET" action="sejarah.php" class="row g-2 align-items-end">
                <!-- 1. Tahun -->
                <div class="col-12 col-sm-6 col-md-3 col-lg-2">
                    <label class="filter-label"><i class="bi bi-calendar3 text-primary"></i> Tahun</label>
                    <select name="tahun" class="form-select filter-select">
                        <option value="">Semua Tahun</option>
                        <?php foreach ($tahunList as $tOpt): ?>
                            <option value="<?= htmlspecialchars($tOpt) ?>" <?= ($filter_tahun === (string)$tOpt) ? 'selected' : '' ?>>
                                Tahun <?= htmlspecialchars($tOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Lokasi Bazar -->
                <div class="col-12 col-sm-6 col-md-3 col-lg-3">
                    <label class="filter-label"><i class="bi bi-geo-alt-fill text-danger"></i> Lokasi Bazar</label>
                    <select name="lokasi" class="form-select filter-select">
                        <option value="">Semua Lokasi</option>
                        <?php foreach ($lokasiList as $lOpt): ?>
                            <option value="<?= htmlspecialchars($lOpt) ?>" <?= ($filter_lokasi === $lOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 3. Jenis Petak -->
                <div class="col-12 col-sm-6 col-md-3 col-lg-2">
                    <label class="filter-label"><i class="bi bi-shop text-success"></i> Jenis Petak</label>
                    <select name="jenis_petak" class="form-select filter-select">
                        <option value="">Semua Jenis Petak</option>
                        <?php foreach ($jenisPetakList as $jpOpt): ?>
                            <option value="<?= htmlspecialchars($jpOpt) ?>" <?= ($filter_jenis_petak === $jpOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($jpOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 4. Kategori Jualan -->
                <div class="col-12 col-sm-6 col-md-3 col-lg-3">
                    <label class="filter-label"><i class="bi bi-tags-fill text-warning"></i> Kategori Jualan</label>
                    <select name="kategori" class="form-select filter-select">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($kategoriList as $kOpt): ?>
                            <option value="<?= htmlspecialchars($kOpt) ?>" <?= ($filter_kategori === $kOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Butang Tapis & Reset -->
                <div class="col-12 col-sm-12 col-md-12 col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn-filter-submit flex-grow-1">
                        <i class="bi bi-funnel"></i> Tapis
                    </button>
                    <?php if ($isFiltered): ?>
                        <a href="sejarah.php" class="btn-filter-reset" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Main Table Card -->
        <div class="table-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="fw-bold text-dark" style="font-size:1.05rem;">
                    <i class="bi bi-table me-1 text-teal"></i> Senarai Rekod Permohonan
                </div>
                <span class="badge bg-light text-secondary border px-2 py-1" style="font-size:0.82rem;">
                    <?= count($applications) ?> rekod ditemui
                </span>
            </div>

            <?php if (empty($applications)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-inbox" style="font-size:3rem; opacity:0.5;"></i>
                    <?php if ($isFiltered): ?>
                        <p class="mt-3 mb-2 fw-semibold text-dark">Tiada permohonan yang sepadan dengan tapisan anda.</p>
                        <p class="text-muted small mb-3">Cuba ubah pilihan tapisan tahun, lokasi, jenis petak atau kategori di atas.</p>
                        <a href="sejarah.php" class="btn btn-outline-secondary px-3 py-2" style="border-radius:10px;">
                            <i class="bi bi-arrow-clockwise me-1"></i> Set Semula Tapisan
                        </a>
                    <?php else: ?>
                        <p class="mt-3 mb-3 fw-semibold">Tiada permohonan ditemui untuk akaun ini.</p>
                        <a href="permohonan.php" class="btn btn-success px-4 py-2" style="border-radius:10px;">
                            <i class="bi bi-plus-circle me-1"></i> Hantar Permohonan Sekarang
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php
                $sejLimit = 10;
                $sejTotal = count($applications);
                $sejTotalPages = max(1, (int)ceil($sejTotal / $sejLimit));
                $sejPage = max(1, min($sejTotalPages, (int)($_GET['p'] ?? 1)));
                $sejOffset = ($sejPage - 1) * $sejLimit;
                $applicationsPage = array_slice($applications, $sejOffset, $sejLimit);
                $sejShowStart = $sejTotal > 0 ? ($sejOffset + 1) : 0;
                $sejShowEnd = min($sejOffset + $sejLimit, $sejTotal);
                ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr style="font-size:0.85rem; text-transform:uppercase; letter-spacing:0.04em;">
                                <th style="width: 50px;">#</th>
                                <th>Tahun</th>
                                <th>Tempat Tapak &amp; Pilihan Petak</th>
                                <th>Kategori Jualan</th>
                                <th class="text-center">No. Petak</th>
                                <th>Tarikh Hantar</th>
                                <th>Status</th>
                                <th style="min-width: 170px;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applicationsPage as $idx => $app): ?>
                                <?php
                                $tahun = !empty($app['tahun_bazar']) ? $app['tahun_bazar'] : date('Y', strtotime($app['created_at']));
                                ?>
                                <tr>
                                    <td><span class="fw-bold text-muted"><?= $sejOffset + $idx + 1 ?></span></td>
                                    <td>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                            <?= htmlspecialchars($tahun) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <i class="bi bi-geo-alt-fill text-danger me-1"></i>
                                            <?= htmlspecialchars($app['lokasi_bazar']) ?>
                                        </div>
                                        <?php if (!empty($app['pilihan_petak'])): ?>
                                            <div class="mt-1">
                                                <span class="badge bg-light text-secondary border px-2 py-0" style="font-size:0.75rem; border-radius:6px;">
                                                    <i class="bi bi-shop me-1 text-primary"></i><?= htmlspecialchars($app['pilihan_petak']) ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($app['kategori_jualan']) ?></div>
                                        <?php if (!empty($app['jenis_kategori_jualan'])): ?>
                                            <div class="text-muted small text-truncate" style="max-width:220px;">
                                                <?= htmlspecialchars($app['jenis_kategori_jualan']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty(trim((string)($app['no_undi'] ?? '')))): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace fw-bold px-2 py-1" style="font-size:0.82rem;">
                                                <i class="bi bi-grid-1x2-fill me-1"></i>Petak <?= htmlspecialchars($app['no_undi']) ?>
                                            </span>
                                            <?php if (!empty($app['tarikh_no_undi']) && $app['tarikh_no_undi'] !== '0000-00-00 00:00:00'): ?>
                                                <div class="text-muted" style="font-size:0.72rem; margin-top:2px;">
                                                    <?= date('d/m/Y', strtotime($app['tarikh_no_undi'])) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-size:0.88rem;"><?= date('d/m/Y', strtotime($app['created_at'])) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= date('h:i A', strtotime($app['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($app['status'] === 'Menunggu Semakan'): ?>
                                            <span class="badge-status badge-pending">Menunggu Semakan</span>
                                        <?php elseif ($app['status'] === 'Disemak'): ?>
                                            <span class="badge-status" style="background:#eef2ff; color:#4338ca; border:1px solid #c7d2fe;">Disemak (Menunggu Kelulusan)</span>
                                        <?php elseif ($app['status'] === 'Perlu Kemaskini' || $app['status'] === 'Kemaskini'): ?>
                                            <span class="badge-status badge-update">Perlu Kemaskini</span>
                                            <?php if (!empty($app['catatan_kemaskini'])): ?>
                                                <div class="text-danger small mt-1" style="font-size:0.75rem;">
                                                    <i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($app['catatan_kemaskini']) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($app['status'] === 'Diluluskan'): ?>
                                            <span class="badge-status badge-approved">Diluluskan</span>
                                        <?php elseif ($app['status'] === 'Ditolak'): ?>
                                            <span class="badge-status badge-rejected">Ditolak</span>
                                            <?php if (!empty($app['sebab_ditolak'])): ?>
                                                <div class="text-muted small mt-1" style="font-size:0.75rem;">
                                                    <i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($app['sebab_ditolak']) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge-status badge-rejected"><?= htmlspecialchars($app['status']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <!-- Button / Status Kemaskini Maklumat & Dokumen -->
                                            <?php
                                            $appIsClosed = isTarikhTutupPermohonan($app['tahun_bazar'] ?? null);
                                            $appBukaStatus = $app['status_buka_kemaskini'] ?? '';
                                            $appMohonBuka = (int)($app['mohon_buka_kemaskini'] ?? 0);

                                            $appIsExpiredKhusus = false;
                                            $appTarikhTamatKhususStr = '';
                                            if (!empty($app['tarikh_tamat_kemaskini'])) {
                                                try {
                                                    $dtKhusus = new DateTime($app['tarikh_tamat_kemaskini']);
                                                    $dtNow = new DateTime();
                                                    $appIsExpiredKhusus = ($dtNow > $dtKhusus);
                                                    $appTarikhTamatKhususStr = $dtKhusus->format('d/m/Y h:i A');
                                                } catch (Throwable $e) {}
                                            }

                                            $canEditSejarah = (!$appIsClosed && $app['status'] !== 'Diluluskan') || ($appBukaStatus === 'Diluluskan' && !$appIsExpiredKhusus);
                                            ?>

                                            <?php if ($canEditSejarah): ?>
                                                <a href="kemaskini.php?id=<?= $app['id'] ?>" class="btn-action-kemaskini" style="<?= ($appBukaStatus === 'Diluluskan') ? 'background:#f59e0b; border-color:#d97706; color:#ffffff;' : '' ?>" title="<?= ($appBukaStatus === 'Diluluskan') ? 'Kemas kini dibenarkan oleh Super Admin' . (!empty($appTarikhTamatKhususStr) ? ' sehingga ' . $appTarikhTamatKhususStr : '') : 'Kemaskini maklumat/dokumen sebelum tarikh tutup' ?>">
                                                    <i class="bi bi-pencil-square"></i> Kemaskini
                                                </a>
                                            <?php elseif ($appBukaStatus === 'Diluluskan' && $appIsExpiredKhusus): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-1 px-2" style="font-size:0.75rem;" title="Tempoh kemaskini khas telah tamat pada <?= $appTarikhTamatKhususStr ?>">
                                                    <i class="bi bi-clock-history"></i> Tempoh Tamat
                                                </span>
                                            <?php elseif ($appMohonBuka === 1 && $appBukaStatus === 'Menunggu Kelulusan'): ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle py-1 px-2" style="font-size:0.75rem;" title="Staf telah menghantar permohonan ke Super Admin untuk membuka akses kemaskini">
                                                    <i class="bi bi-hourglass-split"></i> Menunggu SA
                                                </span>
                                            <?php elseif ($app['status'] !== 'Diluluskan'): ?>
                                                <span class="badge bg-light text-muted border py-1 px-2" style="font-size:0.75rem;" title="Permohonan ditutup dan terkunci">
                                                    <i class="bi bi-lock-fill"></i> Terkunci
                                                </span>
                                            <?php endif; ?>

                                            <!-- Button Lihat Dokumen (Modal) -->
                                            <?php
                                            $appUsername = $app['username'] ?? ($app['nama_penuh'] ?? '');
                                            ?>
                                            <button type="button" class="btn-action-doc"
                                                    onclick='openDocModal(<?= json_encode([
                                                        "id" => $app["id"],
                                                        "no_rujukan" => formatNoRujukan($app),
                                                        "nama" => $app["nama_penuh"],
                                                        "lokasi" => $app["lokasi_bazar"],
                                                        "no_kp_pdf" => resolveDocUrl($app["no_kp_pdf"], $appUsername),
                                                        "ssm_pdf" => resolveDocUrl($app["ssm_pdf"], $appUsername),
                                                        "buku_suntikan_tifoid_pdf" => resolveDocUrl($app["buku_suntikan_tifoid_pdf"], $appUsername),
                                                        "sijil_pengendali_makanan_pdf" => resolveDocUrl($app["sijil_pengendali_makanan_pdf"], $appUsername),
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                <i class="bi bi-files"></i> Dokumen
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($sejTotalPages > 1): ?>
                    <?php
                    $sejPagBase = $_GET;
                    $buildSejPagUrl = function($targetP) use ($sejPagBase) {
                        $q = $sejPagBase;
                        $q['p'] = $targetP;
                        return 'sejarah.php?' . http_build_query($q);
                    };
                    ?>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-3 mt-2" style="border-top: 1px solid #e2e8f0; background: #f8fafc; border-radius: 0 0 12px 12px;">
                        <div class="small text-muted">
                            Menunjukkan <strong><?= $sejShowStart ?></strong> hingga <strong><?= $sejShowEnd ?></strong> daripada <strong><?= $sejTotal ?></strong> rekod
                            <span class="ms-1">(Halaman <?= $sejPage ?> / <?= $sejTotalPages ?>)</span>
                        </div>
                        <nav aria-label="Navigasi Halaman Rekod Permohonan">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($sejPage <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($sejPage <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelum</span>
                                    <?php else: ?>
                                        <a class="page-link" href="<?= htmlspecialchars($buildSejPagUrl($sejPage - 1)) ?>"><i class="bi bi-chevron-left"></i> Sebelum</a>
                                    <?php endif; ?>
                                </li>
                                <?php
                                $sejWinStart = max(1, $sejPage - 2);
                                $sejWinEnd = min($sejTotalPages, $sejPage + 2);
                                for ($sp = $sejWinStart; $sp <= $sejWinEnd; $sp++):
                                ?>
                                    <li class="page-item <?= ($sp === $sejPage) ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= htmlspecialchars($buildSejPagUrl($sp)) ?>"><?= $sp ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($sejPage >= $sejTotalPages) ? 'disabled' : '' ?>">
                                    <?php if ($sejPage >= $sejTotalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="<?= htmlspecialchars($buildSejPagUrl($sejPage + 1)) ?>">Seterusnya <i class="bi bi-chevron-right"></i></a>
                                    <?php endif; ?>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Dokumen Permohonan -->
    <div class="modal fade" id="docModal" tabindex="-1" aria-labelledby="docModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:18px; border:none; box-shadow:0 15px 35px rgba(0,0,0,0.15);">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold" id="docModalLabel">
                        <i class="bi bi-folder2-open text-primary me-2"></i> Dokumen Permohonan
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3" id="docModalSubtitle"></p>

                    <div class="list-group list-group-flush" id="docListGroup">
                        <!-- Senarai dokumen diisi oleh JavaScript -->
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Dokumen Modal Handler
        const docModal = new bootstrap.Modal(document.getElementById('docModal'));

        function openDocModal(data) {
            const refNo = data.no_rujukan || ('#MPM-' + String(data.id).padStart(5, '0'));
            document.getElementById('docModalSubtitle').textContent = 'Permohonan ' + refNo + ' - ' + data.lokasi;
            const list = document.getElementById('docListGroup');
            list.innerHTML = '';

            const docs = [
                { name: 'Salinan Kad Pengenalan', url: data.no_kp_pdf, icon: 'bi-person-vcard' },
                { name: 'Sijil Pendaftaran Perniagaan (SSM)', url: data.ssm_pdf, icon: 'bi-building' },
                { name: 'Buku / Kad Suntikan Anti-Tifoid', url: data.buku_suntikan_tifoid_pdf, icon: 'bi-shield-plus' },
                { name: 'Sijil Kursus Pengendali Makanan', url: data.sijil_pengendali_makanan_pdf, icon: 'bi-award' }
            ];

            docs.forEach(function(doc) {
                const item = document.createElement('div');
                item.className = 'list-group-item d-flex justify-content-between align-items-center py-3';

                if (doc.url && doc.url !== '../' && doc.url.trim() !== '') {
                    item.innerHTML = `
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi ${doc.icon} text-primary fs-5"></i>
                            <div>
                                <div class="fw-semibold text-dark small">${doc.name}</div>
                                <span class="badge bg-success-subtle text-success" style="font-size:0.7rem;">Telah Dimuat Naik</span>
                            </div>
                        </div>
                        <a href="${doc.url}" target="_blank" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Buka PDF
                        </a>
                    `;
                } else {
                    item.innerHTML = `
                        <div class="d-flex align-items-center gap-2 opacity-50">
                            <i class="bi ${doc.icon} text-muted fs-5"></i>
                            <div>
                                <div class="fw-semibold text-dark small">${doc.name}</div>
                                <span class="badge bg-secondary-subtle text-muted" style="font-size:0.7rem;">Tiada Dokumen</span>
                            </div>
                        </div>
                        <a href="kemaskini.php?id=${data.id}" class="btn btn-sm btn-outline-warning">
                            <i class="bi bi-upload me-1"></i> Muat Naik
                        </a>
                    `;
                }
                list.appendChild(item);
            });

            docModal.show();
        }
    </script>
</body>
</html>
