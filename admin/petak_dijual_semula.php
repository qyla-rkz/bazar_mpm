<?php
/**
 * ============================================================
 * MODUL PETAK DIJUAL SEMULA
 * SMART BAZAR@MUAR - MAJLIS PERBANDARAN MUAR (MPM)
 * Menyenaraikan petak daripada peniaga yang:
 * 1) Hadir sesi pengundian tetapi No. Resit Pelbagai tidak diisi
 *    (dikira tidak berminat dengan petak), atau
 * 2) Tidak Hadir sesi pengundian.
 * ============================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login_administrator.php');
    exit;
}

require_once __DIR__ . '/../api/config.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$adminStaf = $_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM');
$successMsg = '';
$errorMsg = '';

// Dapatkan senarai tahun bazar yang tersedia
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
    UNION
    SELECT tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    UNION
    SELECT tahun FROM tetapan_pengundian WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY tahun DESC
");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $tahunList[] = (string)$tRow['tahun'];
    }
}
if (empty($tahunList)) {
    $tahunList[] = (string)date('Y');
}
$tahunList = array_values(array_unique($tahunList));
rsort($tahunList);

// Dapatkan senarai lokasi bazar
$lokasiList = [];
$lRes = $conn->query("SELECT DISTINCT nama_lokasi FROM lokasi_bazar ORDER BY nama_lokasi ASC");
if ($lRes) {
    while ($lRow = $lRes->fetch_assoc()) {
        $lokasiList[] = $lRow['nama_lokasi'];
    }
}

// Dapatkan senarai kategori jualan
$kategoriList = [];
$kRes = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
if ($kRes) {
    while ($kRow = $kRes->fetch_assoc()) {
        $kategoriList[] = $kRow['kategori_jualan'];
    }
}
if (empty($kategoriList)) {
    $kategoriList = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
}

// Dapatkan senarai jenis / pilihan petak
$jenisPetakList = [];
$jpRes = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
if ($jpRes) {
    while ($jpRow = $jpRes->fetch_assoc()) {
        $jenisPetakList[] = $jpRow['pilihan_petak'];
    }
}
if (empty($jenisPetakList)) {
    $jenisPetakList = ['1 Petak', '2 Petak', 'Petak Berbakar'];
}

// ============================================================
// 1. PROSES POST: REKOD / BATAL JUALAN SEMULA PETAK
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
        $action = $_POST['action'];

        if ($action === 'rekod_jual_semula') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            $pembeliNama = trim($_POST['pembeli_jual_semula'] ?? '');
            $resitJual = trim($_POST['no_resit_jual_semula'] ?? '');

            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } elseif ($pembeliNama === '' || $resitJual === '') {
                $errorMsg = "Sila masukkan Nama Peniaga Baharu dan No. Resit Pelbagai Baharu.";
            } else {
                $upd = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Telah Dijual Semula', pembeli_jual_semula = ?, no_resit_jual_semula = ?, tarikh_jual_semula = NOW() WHERE id = ? LIMIT 1");
                if ($upd) {
                    $upd->bind_param("ssi", $pembeliNama, $resitJual, $pId);
                    if ($upd->execute()) {
                        logAuditActivity($conn, 'REKOD_JUAL_SEMULA_PETAK', "Petak bagi " . formatNoRujukan($pId) . " dijual semula kepada {$pembeliNama} (Resit: {$resitJual})", $pId);
                        $successMsg = "Rekod jualan semula petak bagi " . formatNoRujukan($pId) . " berjaya disimpan kepada " . htmlspecialchars($pembeliNama) . " (Resit: " . htmlspecialchars($resitJual) . ").";
                    } else {
                        $errorMsg = "Gagal menyimpan rekod jualan semula petak.";
                    }
                    $upd->close();
                }
            }
        } elseif ($action === 'batal_jual_semula') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                $upd = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Tersedia', pembeli_jual_semula = NULL, no_resit_jual_semula = NULL, tarikh_jual_semula = NULL WHERE id = ? LIMIT 1");
                if ($upd) {
                    $upd->bind_param("i", $pId);
                    if ($upd->execute()) {
                        logAuditActivity($conn, 'BATAL_JUAL_SEMULA_PETAK', "Membatalkan status jualan semula petak bagi " . formatNoRujukan($pId), $pId);
                        $successMsg = "Status jualan semula bagi " . formatNoRujukan($pId) . " telah ditetapkan semula kepada Tersedia Dijual Semula.";
                    } else {
                        $errorMsg = "Gagal menetapkan semula status jualan semula.";
                    }
                    $upd->close();
                }
            }
        }
    }
}

// 2. Pilihan Tahun & Tapisan
$tahunPilihan = trim($_GET['tahun_filter'] ?? ($_GET['tahun'] ?? ''));
if ($tahunPilihan !== '' && (in_array($tahunPilihan, $tahunList) || preg_match('/^\d{4}$/', $tahunPilihan))) {
    $tahunSemasa = $conn->real_escape_string($tahunPilihan);
} else {
    $tahunSemasa = $tahunList[0] ?? (string)date('Y');
}

if (!in_array($tahunSemasa, $tahunList)) {
    $tahunList[] = $tahunSemasa;
    rsort($tahunList);
}

$noIcPilihan = trim($_GET['no_ic_filter'] ?? ($_GET['no_ic'] ?? ''));
$lokasiPilihan = trim($_GET['lokasi_filter'] ?? ($_GET['lokasi'] ?? ''));
$jenisPetakPilihan = trim($_GET['jenis_petak_filter'] ?? ($_GET['jenis_petak'] ?? ''));
$kategoriPilihan = trim($_GET['kategori_filter'] ?? ($_GET['kategori'] ?? ''));
$sebabPilihan = trim($_GET['sebab_filter'] ?? '');
$statusJualPilihan = trim($_GET['status_jual_filter'] ?? '');

$quotaUndianData = getQuotaEligibilityData($conn, $tahunSemasa);

// Syarat SQL asas
$whereClauses = ["p.status = 'Diluluskan'", "p.tahun_bazar = '{$tahunSemasa}'"];
if ($lokasiPilihan !== '' && $lokasiPilihan !== 'Semua Lokasi') {
    $safeLokasi = $conn->real_escape_string($lokasiPilihan);
    $whereClauses[] = "p.lokasi_bazar = '{$safeLokasi}'";
}
if ($jenisPetakPilihan !== '' && $jenisPetakPilihan !== 'Semua Jenis Petak') {
    $safePetak = $conn->real_escape_string($jenisPetakPilihan);
    $whereClauses[] = "p.pilihan_petak = '{$safePetak}'";
}
if ($kategoriPilihan !== '' && $kategoriPilihan !== 'Semua Kategori') {
    $safeKategori = $conn->real_escape_string($kategoriPilihan);
    $whereClauses[] = "p.kategori_jualan = '{$safeKategori}'";
}
if ($noIcPilihan !== '') {
    $cleanIc = preg_replace('/[^0-9]/', '', $noIcPilihan);
    $safeIcRaw = $conn->real_escape_string($noIcPilihan);
    if (!empty($cleanIc)) {
        $safeIcClean = $conn->real_escape_string($cleanIc);
        $whereClauses[] = "(REPLACE(p.no_kp, '-', '') LIKE '%{$safeIcClean}%' OR p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%' OR p.pembeli_jual_semula LIKE '%{$safeIcRaw}%')";
    } else {
        $whereClauses[] = "(p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%' OR p.pembeli_jual_semula LIKE '%{$safeIcRaw}%')";
    }
}
$whereSql = implode(" AND ", $whereClauses);

// 3. Kumpulkan senarai Petak Dijual Semula & Statistik
$senaraiDijualSemula = [];
$jualSemulaByLokasi = [];
$stats = [
    'total_rekod' => 0,
    'total_petak' => 0,
    'tersedia_rekod' => 0,
    'tersedia_petak' => 0,
    'terjual_rekod' => 0,
    'terjual_petak' => 0,
    'sebab_tidak_hadir' => 0,
    'sebab_tidak_berminat' => 0
];

$pRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.lokasi_id, p.lokasi_bazar, p.pilihan_petak, p.kategori_jualan, p.tahun_bazar, p.no_undi, p.no_resit_pelbagai, p.status_kehadiran_undi, p.status_jual_semula, p.pembeli_jual_semula, p.no_resit_jual_semula, p.tarikh_jual_semula, p.created_at
    FROM permohonan_bazar p
    WHERE {$whereSql}
    ORDER BY p.created_at ASC, p.id ASC
");

if ($pRes) {
    while ($pRow = $pRes->fetch_assoc()) {
        $qInfo = $quotaUndianData['by_id'][(int)$pRow['id']] ?? null;
        if (!$qInfo) continue;

        $hasResit = trim((string)($pRow['no_resit_pelbagai'] ?? '')) !== '';
        $isHadir = !empty($pRow['no_undi']) || (($pRow['status_kehadiran_undi'] ?? '') === 'Hadir');
        $petakNeed = (strpos((string)($pRow['pilihan_petak'] ?? ''), '2') !== false) ? 2 : 1;

        $sebab = '';
        if (!empty($qInfo['is_tidak_hadir'])) {
            $sebab = 'tidak_hadir';
        } elseif (!empty($qInfo['is_layak']) && $isHadir && !$hasResit) {
            $sebab = 'tidak_berminat';
        } else {
            continue;
        }

        $isSold = (($pRow['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');

        // Statistik keseluruhan bagi tapisan lokasi/tahun
        $stats['total_rekod']++;
        $stats['total_petak'] += $petakNeed;
        if ($sebab === 'tidak_hadir') {
            $stats['sebab_tidak_hadir']++;
        } else {
            $stats['sebab_tidak_berminat']++;
        }

        if ($isSold) {
            $stats['terjual_rekod']++;
            $stats['terjual_petak'] += $petakNeed;
        } else {
            $stats['tersedia_rekod']++;
            $stats['tersedia_petak'] += $petakNeed;
            $locName = $pRow['lokasi_bazar'] ?: 'Lain-lain';
            $jualSemulaByLokasi[$locName] = ($jualSemulaByLokasi[$locName] ?? 0) + $petakNeed;
        }

        // Tapisan tambahan Sebab & Status Jualan
        if ($sebabPilihan !== '' && $sebab !== $sebabPilihan) {
            continue;
        }
        if ($statusJualPilihan === 'tersedia' && $isSold) {
            continue;
        }
        if ($statusJualPilihan === 'terjual' && !$isSold) {
            continue;
        }

        $pRow['_sebab_jual_semula'] = $sebab;
        $pRow['_petak_count'] = $petakNeed;
        $senaraiDijualSemula[] = $pRow;
    }
}

$totalActiveList = count($senaraiDijualSemula);
$pageNumber = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 25;
$totalPages = max(1, (int)ceil($totalActiveList / $limit));
if ($pageNumber > $totalPages) {
    $pageNumber = $totalPages;
}
$offset = ($pageNumber - 1) * $limit;
$paparanList = array_slice($senaraiDijualSemula, $offset, $limit);

// Query string untuk pagination & form POST
$filterQuery = '&tahun_filter=' . urlencode($tahunSemasa);
if ($noIcPilihan !== '') $filterQuery .= '&no_ic_filter=' . urlencode($noIcPilihan);
if ($lokasiPilihan !== '') $filterQuery .= '&lokasi_filter=' . urlencode($lokasiPilihan);
if ($jenisPetakPilihan !== '') $filterQuery .= '&jenis_petak_filter=' . urlencode($jenisPetakPilihan);
if ($kategoriPilihan !== '') $filterQuery .= '&kategori_filter=' . urlencode($kategoriPilihan);
if ($sebabPilihan !== '') $filterQuery .= '&sebab_filter=' . urlencode($sebabPilihan);
if ($statusJualPilihan !== '') $filterQuery .= '&status_jual_filter=' . urlencode($statusJualPilihan);
?>

<style>
    .resale-wrap {
        padding: 10px 0 30px;
    }

    .page-header-box {
        background: #ffffff;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }

    .page-header-box h1 {
        font-size: 22px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 6px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .page-header-box p {
        color: #64748b;
        font-size: 13.5px;
        margin: 0;
    }

    .stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(215px, 1fr));
        gap: 18px;
        margin-bottom: 24px;
    }

    .stat-card-box {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        display: flex;
        align-items: center;
        gap: 16px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    }

    .stat-card-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 22px;
        font-weight: 700;
        color: #0f172a;
    }

    .stat-card-info span {
        font-size: 12.5px;
        color: #64748b;
        font-weight: 500;
    }

    .card-box {
        background: #ffffff;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        margin-bottom: 24px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        overflow: hidden;
    }

    .card-box-header {
        padding: 18px 24px;
        border-bottom: 1px solid #e2e8f0;
        background: #fafbfc;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-box-header h3 {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .table-modern {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .table-modern th {
        background: #f8fafc;
        color: #475569;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 11.5px;
        letter-spacing: 0.5px;
        padding: 12px 14px;
        border-bottom: 2px solid #e2e8f0;
    }

    .table-modern td {
        padding: 12px 14px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #334155;
    }

    .pagination {
        display: flex;
        padding-left: 0;
        list-style: none;
        gap: 4px;
        margin: 0;
    }

    .pagination .page-item .page-link {
        color: #334155;
        background-color: #ffffff;
        border: 1px solid #cbd5e1;
        padding: 6px 14px;
        font-size: 13px;
        border-radius: 6px;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    .pagination .page-item.active .page-link {
        background-color: #7c3aed;
        border-color: #7c3aed;
        color: #ffffff;
        font-weight: 600;
    }

    .pagination .page-item.disabled .page-link {
        color: #94a3b8;
        background-color: #f8fafc;
        border-color: #e2e8f0;
        cursor: not-allowed;
    }
</style>

<div class="resale-wrap">

    <!-- PAGE HEADER -->
    <div class="page-header-box">
        <div>
            <h1>
                <i class="bi bi-shop-window" style="color: #7c3aed;"></i>
                Petak Dijual Semula
            </h1>
            <p>
                Pengurusan petak bazar yang dibuka untuk jualan semula daripada peniaga yang <strong>Tidak Hadir</strong> atau <strong>Hadir tetapi tidak mengisi No. Resit Pelbagai</strong> (dikira tidak berminat).
            </p>
        </div>
    </div>

    <!-- NOTIFIKASI / ALERT -->
    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success d-flex align-items-center mb-4" role="alert" style="border-radius:10px;">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($successMsg) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger d-flex align-items-center mb-4" role="alert" style="border-radius:10px;">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($errorMsg) ?></div>
        </div>
    <?php endif; ?>

    <!-- STATS CARDS -->
    <div class="stat-grid">
        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ede9fe; color:#7c3aed;">
                <i class="bi bi-shop-window"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#6d28d9;"><?= $stats['total_petak'] ?> Petak</h4>
                <span>Jumlah Dijual Semula (<?= $stats['total_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef3c7; color:#b45309;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#b45309;"><?= $stats['tersedia_petak'] ?> Petak</h4>
                <span>Tersedia Dijual Semula (<?= $stats['tersedia_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#059669;"><?= $stats['terjual_petak'] ?> Petak</h4>
                <span>Telah Dijual Semula (<?= $stats['terjual_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef2f2; color:#dc2626;">
                <i class="bi bi-pie-chart-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $stats['sebab_tidak_hadir'] ?> / <?= $stats['sebab_tidak_berminat'] ?></h4>
                <span>Tidak Hadir / Tidak Berminat</span>
            </div>
        </div>
    </div>

    <!-- SENARAI PETAK DIJUAL SEMULA -->
    <div class="card-box">
        <div class="card-box-header">
            <div>
                <h3 class="mb-1"><i class="bi bi-list-ul" style="color:#7c3aed;"></i> Senarai Petak Untuk Dijual Semula (Tahun <?= htmlspecialchars($tahunSemasa) ?>)</h3>
                <span class="text-muted small">Rekodkan nama peniaga baharu dan No. Resit Pelbagai baharu apabila petak berjaya dijual semula.</span>
            </div>
            <span class="badge px-3 py-2 fw-bold" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 13px;">
                <?= $totalActiveList ?> Rekod Dipaparkan
            </span>
        </div>

        <!-- Penapis -->
        <div class="p-3 bg-light border-top border-bottom">
            <form method="GET" action="dashboard.php" class="d-flex align-items-center gap-2 flex-wrap m-0">
                <input type="hidden" name="page" value="petak_dijual_semula">

                <!-- Tahun -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_tahun_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-calendar3"></i> Tahun:
                    </label>
                    <select name="tahun_filter" id="filter_tahun_js" class="form-select form-select-sm" style="min-width: 95px; font-weight: 500;" onchange="this.form.submit()">
                        <?php foreach ($tahunList as $thn): ?>
                            <option value="<?= htmlspecialchars($thn) ?>" <?= ($thn == $tahunSemasa) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($thn) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- No. KP / Nama -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_ic_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-card-text"></i> No. KP:
                    </label>
                    <input type="text" name="no_ic_filter" id="filter_ic_js" class="form-control form-control-sm" value="<?= htmlspecialchars($noIcPilihan) ?>" placeholder="Cari No. KP / Nama..." style="min-width: 170px;">
                </div>

                <!-- Tempat / Lokasi -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_lokasi_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-geo-alt"></i> Tempat:
                    </label>
                    <select name="lokasi_filter" id="filter_lokasi_js" class="form-select form-select-sm" style="min-width: 175px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Tempat --</option>
                        <?php foreach ($lokasiList as $lok): ?>
                            <option value="<?= htmlspecialchars($lok) ?>" <?= ($lokasiPilihan === $lok) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lok) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Jenis Petak -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_petak_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-shop"></i> Jenis Petak:
                    </label>
                    <select name="jenis_petak_filter" id="filter_petak_js" class="form-select form-select-sm" style="min-width: 145px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Petak --</option>
                        <?php foreach ($jenisPetakList as $jp): ?>
                            <option value="<?= htmlspecialchars($jp) ?>" <?= ($jenisPetakPilihan === $jp) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($jp) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Kategori -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_kategori_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-tag"></i> Kategori:
                    </label>
                    <select name="kategori_filter" id="filter_kategori_js" class="form-select form-select-sm" style="min-width: 155px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= htmlspecialchars($kat) ?>" <?= ($kategoriPilihan === $kat) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Sebab -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_sebab_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-exclamation-circle"></i> Sebab:
                    </label>
                    <select name="sebab_filter" id="filter_sebab_js" class="form-select form-select-sm" style="min-width: 150px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Sebab --</option>
                        <option value="tidak_berminat" <?= ($sebabPilihan === 'tidak_berminat') ? 'selected' : '' ?>>Hadir - Tidak Berminat</option>
                        <option value="tidak_hadir" <?= ($sebabPilihan === 'tidak_hadir') ? 'selected' : '' ?>>Tidak Hadir</option>
                    </select>
                </div>

                <!-- Status Jualan -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_status_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-check2-circle"></i> Status:
                    </label>
                    <select name="status_jual_filter" id="filter_status_js" class="form-select form-select-sm" style="min-width: 145px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Status --</option>
                        <option value="tersedia" <?= ($statusJualPilihan === 'tersedia') ? 'selected' : '' ?>>Tersedia</option>
                        <option value="terjual" <?= ($statusJualPilihan === 'terjual') ? 'selected' : '' ?>>Telah Dijual Semula</option>
                    </select>
                </div>

                <!-- Butang Tapis & Reset -->
                <div class="d-flex align-items-center gap-1 ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 px-3">
                        <i class="bi bi-funnel"></i> Tapis
                    </button>
                    <?php if ($noIcPilihan !== '' || $lokasiPilihan !== '' || $jenisPetakPilihan !== '' || $kategoriPilihan !== '' || $sebabPilihan !== '' || $statusJualPilihan !== ''): ?>
                        <a href="dashboard.php?page=petak_dijual_semula&tahun_filter=<?= urlencode($tahunSemasa) ?>" class="btn btn-sm btn-outline-secondary" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Ringkasan Petak Tersedia Mengikut Lokasi -->
        <?php if (!empty($jualSemulaByLokasi)): ?>
            <div class="px-3 py-2 bg-white border-bottom d-flex align-items-center gap-2 flex-wrap">
                <span class="small fw-bold text-muted"><i class="bi bi-geo-alt-fill text-danger me-1"></i>Petak Tersedia Mengikut Lokasi:</span>
                <?php foreach ($jualSemulaByLokasi as $locLbl => $locCnt): ?>
                    <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 11.5px;">
                        <?= htmlspecialchars($locLbl) ?>: <strong style="color:#7c3aed;"><?= $locCnt ?> Petak</strong>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Jadual -->
        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width: 50px;">Bil</th>
                            <th>No. Rujukan</th>
                            <th>Nama Peniaga Asal</th>
                            <th>No. Tel &amp; Kad Pengenalan</th>
                            <th>Lokasi Bazar</th>
                            <th>Jenis Petak</th>
                            <th>Kategori Jualan</th>
                            <th class="text-center">No. Undi Petak</th>
                            <th class="text-center">Sebab Dijual Semula</th>
                            <th class="text-center" style="min-width: 245px;">Status &amp; Rekod Jualan Semula</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paparanList)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">
                                    Tiada petak untuk dijual semula bagi tapisan ini (Tahun <?= htmlspecialchars($tahunSemasa) ?>).
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paparanList as $idx => $p): ?>
                                <?php
                                $refFormatted = formatNoRujukan($p);
                                $isSold = (($p['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');
                                $sebabJs = $p['_sebab_jual_semula'] ?? 'tidak_hadir';
                                ?>
                                <tr style="<?= $isSold ? 'background: #f0fdf4;' : 'background: #fdfaff;' ?>">
                                    <td><?= $offset + $idx + 1 ?></td>
                                    <td class="fw-bold font-monospace" style="color:#6d28d9;"><?= htmlspecialchars($refFormatted) ?></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['nama_penuh']) ?></td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td class="fw-semibold"><?= htmlspecialchars($p['lokasi_bazar']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1" style="font-size: 11px;">
                                            <?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($p['kategori_jualan']) ?></td>
                                    <td class="text-center">
                                        <?php if (!empty($p['no_undi'])): ?>
                                            <span class="badge px-2 py-1 fw-bold font-monospace" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 12px;">
                                                Petak <?= htmlspecialchars($p['no_undi']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">Belum Diundi</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($sebabJs === 'tidak_berminat'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                <i class="bi bi-exclamation-circle-fill me-1"></i> Hadir - Tidak Berminat
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 2px;">No. Resit Pelbagai tidak diisi</div>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                <i class="bi bi-person-x-fill me-1"></i> Tidak Hadir
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 2px;">Tidak hadir sesi pengundian</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isSold): ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                    <i class="bi bi-check-circle-fill me-1"></i> Telah Dijual Semula
                                                </span>
                                                <div class="small fw-bold text-dark"><?= htmlspecialchars($p['pembeli_jual_semula'] ?? '-') ?></div>
                                                <div class="small font-monospace text-muted" style="font-size: 11px;">
                                                    Resit: <?= htmlspecialchars($p['no_resit_jual_semula'] ?? '-') ?>
                                                    <?php if (!empty($p['tarikh_jual_semula'])): ?>
                                                        &bull; <?= date('d/m/Y', strtotime($p['tarikh_jual_semula'])) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <form method="POST" action="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="m-0 mt-1" onsubmit="return confirm('Tetapkan semula petak ini kepada status Tersedia Dijual Semula?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="batal_jual_semula">
                                                    <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 10.5px;">
                                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Batal Rekod
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <div class="mb-1">
                                                <span class="badge px-2 py-1 fw-bold" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 11px;">
                                                    <i class="bi bi-shop-window me-1"></i> Tersedia Dijual Semula
                                                </span>
                                            </div>
                                            <form method="POST" action="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="d-flex flex-column gap-1 align-items-center m-0">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="rekod_jual_semula">
                                                <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                <input type="text" name="pembeli_jual_semula" class="form-control form-control-sm" placeholder="Nama Peniaga Baharu..." required style="max-width: 215px; font-size: 11.5px; padding: 3px 7px;">
                                                <div class="d-flex gap-1" style="max-width: 215px; width: 100%;">
                                                    <input type="text" name="no_resit_jual_semula" class="form-control form-control-sm font-monospace text-center" placeholder="No. Resit" required style="font-size: 11.5px; padding: 3px 6px;">
                                                    <button type="submit" class="btn btn-sm fw-semibold text-white text-nowrap px-2 py-1" style="background:#7c3aed; font-size: 11px;">
                                                        <i class="bi bi-check2"></i> Rekod
                                                    </button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalActiveList > 0): ?>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 px-4 py-3" style="border-top: 1px solid #e2e8f0; background: #fafbfc;">
                    <div class="small text-muted">
                        Menunjukkan <strong><?= min($offset + 1, $totalActiveList) ?></strong> hingga <strong><?= min($offset + count($paparanList), $totalActiveList) ?></strong> daripada <strong><?= $totalActiveList ?></strong> rekod
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Navigasi Halaman Petak Dijual Semula">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($pageNumber <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelumnya</span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber - 1 ?>">
                                            <i class="bi bi-chevron-left"></i> Sebelumnya
                                        </a>
                                    <?php endif; ?>
                                </li>

                                <?php
                                $startPage = max(1, $pageNumber - 2);
                                $endPage = min($totalPages, $pageNumber + 2);
                                for ($i = $startPage; $i <= $endPage; $i++) {
                                    $activeClass = ($i === $pageNumber) ? 'active' : '';
                                    echo '<li class="page-item ' . $activeClass . '"><a class="page-link" href="dashboard.php?page=petak_dijual_semula' . $filterQuery . '&p=' . $i . '">' . $i . '</a></li>';
                                }
                                ?>

                                <li class="page-item <?= ($pageNumber >= $totalPages) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber >= $totalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber + 1 ?>">
                                            Seterusnya <i class="bi bi-chevron-right"></i>
                                        </a>
                                    <?php endif; ?>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>
