<?php
/**
 * MODUL AUTO HAD KELULUSAN PETAK MENGIKUT KATEGORI & MASA PERMOHONAN
 * Sistem SMART BAZAR@MUAR - Majlis Perbandaran Muar
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/email_function.php';

$stafNama = $_SESSION['user_nama'] ?? ($_SESSION['user_staf'] ?? 'Pegawai MPM');

$flashSuccess = '';
$flashError = '';

// Dapatkan senarai tahun yang tersedia
$tahunList = [];
$tRes = $conn->query("SELECT DISTINCT tahun FROM tetapan_permohonan ORDER BY tahun DESC");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $tahunList[] = (int)$tRow['tahun'];
    }
}
if (empty($tahunList)) {
    $tahunList = [(int)date('Y'), (int)date('Y') + 1];
}

$selectedTahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');
if (!in_array($selectedTahun, $tahunList, true)) {
    $selectedTahun = $tahunList[0];
}

// Dapatkan senarai lokasi aktif
$lokasiList = [];
$lRes = $conn->query("SELECT id, nama_lokasi FROM lokasi_bazar WHERE aktif = 1 ORDER BY nama_lokasi ASC");
if ($lRes) {
    while ($lRow = $lRes->fetch_assoc()) {
        $lokasiList[] = $lRow;
    }
}

$selectedLokasiId = isset($_GET['lokasi_id']) ? (int)$_GET['lokasi_id'] : ($lokasiList[0]['id'] ?? 0);
$selectedKategoriFilter = trim($_GET['kategori'] ?? 'semua');

/* =========================================================
   TINDAKAN POST: AUTO LULUS SEMUA DALAM HAD KUOTA
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'auto_luluskan_semua') {
        $postLokasiId = (int)($_POST['lokasi_id'] ?? 0);
        $postTahun = (int)($_POST['tahun'] ?? $selectedTahun);

        if ($postLokasiId <= 0) {
            $flashError = 'Lokasi bazar tidak sah.';
        } else {
            // Dapatkan had kuota lokasi bagi tahun tersebut
            $qStmt = $conn->prepare("SELECT kuota_1petak, kuota_2petak, kuota_berbakar, jumlah_petak FROM petak_tahunan WHERE lokasi_id = ? AND tahun = ? LIMIT 1");
            $qStmt->bind_param("ii", $postLokasiId, $postTahun);
            $qStmt->execute();
            $kuotaRow = $qStmt->get_result()->fetch_assoc();
            $qStmt->close();

            $k1Had = (int)($kuotaRow['kuota_1petak'] ?? 0);
            $k2Had = (int)($kuotaRow['kuota_2petak'] ?? 0);
            $kbHad = (int)($kuotaRow['kuota_berbakar'] ?? 0);

            // Ambil semua pemohon lokasi ini disusun mengikut MASA created_at ASC
            $appStmt = $conn->prepare("SELECT id, nama_penuh, no_kp, pilihan_petak, kategori_jualan, status, gmail, username FROM permohonan_bazar WHERE lokasi_id = ? AND tahun_bazar = ? ORDER BY created_at ASC, id ASC");
            $appStmt->bind_param("ii", $postLokasiId, $postTahun);
            $appStmt->execute();
            $allApps = $appStmt->get_result();

            $rank1 = 0;
            $rank2 = 0;
            $rankBakar = 0;
            $toApproveIds = [];

            while ($app = $allApps->fetch_assoc()) {
                $pilihan = trim((string)$app['pilihan_petak']);
                $katJualan = trim((string)$app['kategori_jualan']);

                if (strpos($pilihan, '2') !== false) {
                    $cat = '2 Petak';
                    $rank2++;
                    $curRank = $rank2;
                    $maxHad = $k2Had;
                } elseif (stripos($pilihan, 'Bakar') !== false || stripos($katJualan, 'Bakar') !== false) {
                    $cat = 'Berbakar';
                    $rankBakar++;
                    $curRank = $rankBakar;
                    $maxHad = $kbHad;
                } else {
                    $cat = '1 Petak';
                    $rank1++;
                    $curRank = $rank1;
                    $maxHad = $k1Had;
                }

                // Jika kedudukan masa dalam had kuota dan status belum lulus
                if ($curRank <= $maxHad && $app['status'] !== 'Diluluskan' && $app['status'] !== 'Ditolak') {
                    $toApproveIds[] = (int)$app['id'];
                }
            }
            $appStmt->close();

            if (empty($toApproveIds)) {
                $flashError = 'Tiada permohonan baharu yang menunggu kelulusan dalam had kuota bagi lokasi ini.';
            } else {
                $conn->begin_transaction();
                try {
                    $idListStr = implode(',', $toApproveIds);
                    $updSql = "UPDATE permohonan_bazar 
                               SET status = 'Diluluskan', 
                                   disemak_oleh = ?, 
                                   tarikh_semakan = NOW(), 
                                   email_content = 'Permohonan anda telah disemak dan DILULUSKAN secara automatik mengikut had kuota petak lokasi & masa permohonan.' 
                               WHERE id IN ($idListStr)";
                    $updStmt = $conn->prepare($updSql);
                    $updStmt->bind_param("s", $stafNama);
                    $updStmt->execute();
                    $affected = $updStmt->affected_rows;
                    $updStmt->close();

                    $conn->commit();
                    $flashSuccess = "Berjaya meluluskan sebanyak {$affected} pemohon yang layak mengikut had kuota dan susunan masa permohonan!";
                } catch (Exception $e) {
                    $conn->rollback();
                    $flashError = 'Ralat semasa meluluskan permohonan: ' . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'luluskan_individu') {
        $appId = (int)($_POST['id'] ?? 0);
        if ($appId > 0) {
            $upd = $conn->prepare("UPDATE permohonan_bazar SET status = 'Diluluskan', disemak_oleh = ?, tarikh_semakan = NOW(), email_content = 'Permohonan anda telah disemak dan DILULUSKAN mengikut kelayakan kuota petak lokasi.' WHERE id = ? LIMIT 1");
            $upd->bind_param("si", $stafNama, $appId);
            $upd->execute();
            $upd->close();
            $flashSuccess = "Permohonan " . formatNoRujukan($appId) . " telah berjaya diluluskan.";
        }
    }
}

/* =========================================================
   DAPATKAN DATA LOKASI, HAD KUOTA & PEMOHON
========================================================= */
$namaLokasiSelected = '';
foreach ($lokasiList as $l) {
    if ((int)$l['id'] === $selectedLokasiId) {
        $namaLokasiSelected = $l['nama_lokasi'];
        break;
    }
}

// Ambil had kuota dari petak_tahunan
$kuota1Petak = 0;
$kuota2Petak = 0;
$kuotaBerbakar = 0;
$jumlahPetak = 0;

$qStmt = $conn->prepare("SELECT kuota_1petak, kuota_2petak, kuota_berbakar, jumlah_petak FROM petak_tahunan WHERE lokasi_id = ? AND tahun = ? LIMIT 1");
if ($qStmt) {
    $qStmt->bind_param("ii", $selectedLokasiId, $selectedTahun);
    $qStmt->execute();
    $qRow = $qStmt->get_result()->fetch_assoc();
    if ($qRow) {
        $kuota1Petak = (int)$qRow['kuota_1petak'];
        $kuota2Petak = (int)$qRow['kuota_2petak'];
        $kuotaBerbakar = (int)$qRow['kuota_berbakar'];
        $jumlahPetak = (int)$qRow['jumlah_petak'];
    }
    $qStmt->close();
}

// Ambil semua permohonan bagi lokasi dan tahun ini, disusun mengikut MASA DAFTAR TERAWAL (created_at ASC)
$applicants = [];
$total1 = 0;
$total2 = 0;
$totalBakar = 0;

$appStmt = $conn->prepare("
    SELECT 
        pb.id,
        pb.nama_penuh,
        pb.no_kp,
        pb.no_telefon,
        pb.gmail,
        pb.pilihan_petak,
        pb.kategori_jualan,
        pb.jenis_kategori_jualan,
        pb.status,
        pb.created_at,
        pb.tarikh_semakan,
        pb.disemak_oleh
    FROM permohonan_bazar pb
    WHERE pb.lokasi_id = ? AND pb.tahun_bazar = ?
    ORDER BY pb.created_at ASC, pb.id ASC
");
if ($appStmt) {
    $appStmt->bind_param("ii", $selectedLokasiId, $selectedTahun);
    $appStmt->execute();
    $res = $appStmt->get_result();

    $r1 = 0;
    $r2 = 0;
    $rb = 0;

    while ($row = $res->fetch_assoc()) {
        $pilihan = trim((string)$row['pilihan_petak']);
        $katJualan = trim((string)$row['kategori_jualan']);

        if (strpos($pilihan, '2') !== false) {
            $kategoriStandard = '2 Petak';
            $r2++;
            $rank = $r2;
            $maxQuota = $kuota2Petak;
            $total2++;
        } elseif (stripos($pilihan, 'Bakar') !== false || stripos($katJualan, 'Bakar') !== false) {
            $kategoriStandard = 'Berbakar';
            $rb++;
            $rank = $rb;
            $maxQuota = $kuotaBerbakar;
            $totalBakar++;
        } else {
            $kategoriStandard = '1 Petak';
            $r1++;
            $rank = $r1;
            $maxQuota = $kuota1Petak;
            $total1++;
        }

        $isEligible = ($maxQuota > 0 && $rank <= $maxQuota);

        $row['kategori_standard'] = $kategoriStandard;
        $row['rank_in_category'] = $rank;
        $row['max_quota'] = $maxQuota;
        $row['is_eligible'] = $isEligible;

        $applicants[] = $row;
    }
    $appStmt->close();
}

// Kira bilangan yang layak tetapi masih belum diluluskan
$eligiblePendingCount = 0;
foreach ($applicants as $a) {
    if ($a['is_eligible'] && $a['status'] !== 'Diluluskan' && $a['status'] !== 'Ditolak') {
        $eligiblePendingCount++;
    }
}
?>

<div class="container-fluid px-0">
    <!-- Header Tajuk & Butang Tindakan -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h2 class="fw-bold mb-1" style="color: #0f172a; font-size: 1.45rem;">
                <i class="bi bi-award text-success me-2"></i> Had &amp; Kelayakan Petak (Auto Kelulusan)
            </h2>
            <p class="text-muted mb-0" style="font-size: 0.88rem;">
                Senarai pemohon disusun automatik mengikut <strong>masa pendaftaran (First Come, First Served)</strong> berdasarkan had kuota setiap kategori yang ditetapkan oleh Super Admin.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="cetak_kelulusan_kuota.php?lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>" target="_blank" class="btn btn-outline-secondary fw-semibold btn-sm px-3 py-2" style="border-radius: 8px;">
                <i class="bi bi-printer me-1"></i> Cetak Senarai Rasmi
            </a>
            <?php if ($eligiblePendingCount > 0): ?>
                <form method="POST" class="m-0" onsubmit="return confirm('Adakah anda pasti mahu MELULUSKAN SEMUA (<?= $eligiblePendingCount ?>) pemohon yang layak dalam had kuota sekarang? Notifikasi kelulusan automatik akan direkodkan.');">
                    <input type="hidden" name="action" value="auto_luluskan_semua">
                    <input type="hidden" name="lokasi_id" value="<?= $selectedLokasiId ?>">
                    <input type="hidden" name="tahun" value="<?= $selectedTahun ?>">
                    <button type="submit" class="btn btn-success fw-bold btn-sm px-3 py-2 shadow-sm" style="border-radius: 8px; background: #00897b; border-color: #00897b;">
                        <i class="bi bi-lightning-charge-fill me-1"></i> Luluskan Semua Yang Layak (<?= $eligiblePendingCount ?>)
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div><?= htmlspecialchars($flashSuccess) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div><?= htmlspecialchars($flashError) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Kotak Pemilihan Lokasi & Tahun -->
    <div class="card border-0 shadow-sm rounded-4 p-3 mb-4" style="background:#ffffff; border:1px solid #e2e8f0 !important;">
        <form method="GET" action="dashboard.php" class="row g-3 align-items-end">
            <input type="hidden" name="page" value="senarai_kelulusan">
            <div class="col-md-6 col-lg-5">
                <label class="form-label fw-bold text-dark small mb-1">
                    <i class="bi bi-shop text-primary me-1"></i> Pilih Lokasi Bazar Ramadan
                </label>
                <select name="lokasi_id" class="form-select form-select-sm fw-semibold" onchange="this.form.submit()" style="border-radius: 8px;">
                    <?php foreach ($lokasiList as $l): ?>
                        <option value="<?= $l['id'] ?>" <?= $selectedLokasiId === (int)$l['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($l['nama_lokasi']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <label class="form-label fw-bold text-dark small mb-1">
                    <i class="bi bi-calendar-event text-secondary me-1"></i> Tahun Bazar
                </label>
                <select name="tahun" class="form-select form-select-sm fw-semibold" onchange="this.form.submit()" style="border-radius: 8px;">
                    <?php foreach ($tahunList as $yr): ?>
                        <option value="<?= $yr ?>" <?= $selectedTahun === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-5 text-md-end text-muted small pb-1">
                <i class="bi bi-info-circle me-1"></i> Tetapan had kuota diselaraskan daripada panel <strong>Super Admin</strong>.
            </div>
        </form>
    </div>

    <!-- 4 Kad Ringkasan Had Kuota Kategori -->
    <div class="row g-3 mb-4">
        <!-- Had 1 Petak -->
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="background: #ffffff; border-left: 4px solid #0284c7 !important;">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">1 Petak</span>
                    <span class="small text-muted fw-semibold">Had: <?= $kuota1Petak ?></span>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size:1.6rem;">
                    <?= min($total1, $kuota1Petak) ?> <span class="text-muted fs-6 fw-normal">/ <?= $kuota1Petak ?></span>
                </h3>
                <div class="small <?= $total1 > $kuota1Petak ? 'text-warning-emphasis fw-bold' : 'text-muted' ?>">
                    Total Mohon: <strong><?= $total1 ?></strong>
                    <?php if ($total1 > $kuota1Petak): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis ms-1">+<?= $total1 - $kuota1Petak ?> Menunggu</span>
                    <?php else: ?>
                        <span class="text-success ms-1">(Baki: <?= max(0, $kuota1Petak - $total1) ?>)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Had 2 Petak -->
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="background: #ffffff; border-left: 4px solid #0891b2 !important;">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1">2 Petak</span>
                    <span class="small text-muted fw-semibold">Had: <?= $kuota2Petak ?></span>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size:1.6rem;">
                    <?= min($total2, $kuota2Petak) ?> <span class="text-muted fs-6 fw-normal">/ <?= $kuota2Petak ?></span>
                </h3>
                <div class="small <?= $total2 > $kuota2Petak ? 'text-warning-emphasis fw-bold' : 'text-muted' ?>">
                    Total Mohon: <strong><?= $total2 ?></strong>
                    <?php if ($total2 > $kuota2Petak): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis ms-1">+<?= $total2 - $kuota2Petak ?> Menunggu</span>
                    <?php else: ?>
                        <span class="text-success ms-1">(Baki: <?= max(0, $kuota2Petak - $total2) ?>)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Had Petak Berbakar -->
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="background: #ffffff; border-left: 4px solid #ea580c !important;">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">Petak Berbakar</span>
                    <span class="small text-muted fw-semibold">Had: <?= $kuotaBerbakar ?></span>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size:1.6rem;">
                    <?= min($totalBakar, $kuotaBerbakar) ?> <span class="text-muted fs-6 fw-normal">/ <?= $kuotaBerbakar ?></span>
                </h3>
                <div class="small <?= $totalBakar > $kuotaBerbakar ? 'text-warning-emphasis fw-bold' : 'text-muted' ?>">
                    Total Mohon: <strong><?= $totalBakar ?></strong>
                    <?php if ($totalBakar > $kuotaBerbakar): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis ms-1">+<?= $totalBakar - $kuotaBerbakar ?> Menunggu</span>
                    <?php else: ?>
                        <span class="text-success ms-1">(Baki: <?= max(0, $kuotaBerbakar - $totalBakar) ?>)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Jumlah Keseluruhan -->
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100" style="background: #ffffff; border-left: 4px solid #16a34a !important;">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Jumlah Petak</span>
                    <span class="small text-muted fw-semibold">Fizikal MPM</span>
                </div>
                <h3 class="fw-bold mb-1 text-success" style="font-size:1.6rem;">
                    <?= number_format($jumlahPetak) ?>
                </h3>
                <div class="small text-muted">
                    Keseluruhan Pemohon: <strong><?= count($applicants) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Tab Kategori Pemohon -->
    <div class="d-flex gap-2 mb-3 flex-wrap">
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=semua" class="btn btn-sm <?= $selectedKategoriFilter === 'semua' ? 'btn-dark' : 'btn-outline-secondary' ?> rounded-pill px-3">
            Semua Pemohon (<?= count($applicants) ?>)
        </a>
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=1petak" class="btn btn-sm <?= $selectedKategoriFilter === '1petak' ? 'btn-primary' : 'btn-outline-primary' ?> rounded-pill px-3">
            1 Petak (<?= $total1 ?>)
        </a>
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=2petak" class="btn btn-sm <?= $selectedKategoriFilter === '2petak' ? 'btn-info text-white' : 'btn-outline-info' ?> rounded-pill px-3">
            2 Petak (<?= $total2 ?>)
        </a>
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=berbakar" class="btn btn-sm <?= $selectedKategoriFilter === 'berbakar' ? 'btn-warning text-dark' : 'btn-outline-warning' ?> rounded-pill px-3">
            Petak Berbakar (<?= $totalBakar ?>)
        </a>
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=layak" class="btn btn-sm <?= $selectedKategoriFilter === 'layak' ? 'btn-success' : 'btn-outline-success' ?> rounded-pill px-3">
            <i class="bi bi-check-circle me-1"></i> Layak Sahaja
        </a>
        <a href="dashboard.php?page=senarai_kelulusan&lokasi_id=<?= $selectedLokasiId ?>&tahun=<?= $selectedTahun ?>&kategori=menunggu" class="btn btn-sm <?= $selectedKategoriFilter === 'menunggu' ? 'btn-secondary' : 'btn-outline-secondary' ?> rounded-pill px-3">
            <i class="bi bi-clock-history me-1"></i> Melebihi Had (Menunggu)
        </a>
    </div>

    <!-- Jadual Senarai Pemohon Berdasarkan Masa & Kuota -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4" style="background:#ffffff; border:1px solid #e2e8f0 !important;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                <thead class="table-light border-bottom">
                    <tr>
                        <th style="width: 70px; text-align: center;">Kedudukan</th>
                        <th style="width: 170px;">Masa Permohonan</th>
                        <th>Maklumat Pemohon</th>
                        <th>Kategori Petak</th>
                        <th>Kategori Jualan</th>
                        <th style="text-align: center;">Kelayakan Had Kuota</th>
                        <th style="text-align: center;">Status Permohonan</th>
                        <th style="text-align: center; width: 140px;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($applicants)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                Tiada sebarang permohonan didaftarkan untuk lokasi <strong><?= htmlspecialchars($namaLokasiSelected) ?></strong> pada tahun <?= $selectedTahun ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $bilFiltered = 0;
                        foreach ($applicants as $app): 
                            // Tapis mengikut filter kategori tab
                            if ($selectedKategoriFilter === '1petak' && $app['kategori_standard'] !== '1 Petak') continue;
                            if ($selectedKategoriFilter === '2petak' && $app['kategori_standard'] !== '2 Petak') continue;
                            if ($selectedKategoriFilter === 'berbakar' && $app['kategori_standard'] !== 'Berbakar') continue;
                            if ($selectedKategoriFilter === 'layak' && !$app['is_eligible']) continue;
                            if ($selectedKategoriFilter === 'menunggu' && $app['is_eligible']) continue;

                            $bilFiltered++;
                            $createdTimestamp = strtotime($app['created_at']);
                            $masaFormat24j = date('d/m/Y H:i:s', $createdTimestamp);
                        ?>
                            <tr class="<?= $app['is_eligible'] ? '' : 'table-light' ?>">
                                <td style="text-align: center;">
                                    <?php if ($app['is_eligible']): ?>
                                        <span class="badge rounded-pill bg-success px-2 py-1" style="font-size:0.78rem;">
                                            #<?= $app['rank_in_category'] ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-secondary px-2 py-1" style="font-size:0.78rem;">
                                            #<?= $app['rank_in_category'] ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark font-monospace" style="font-size: 0.85rem;">
                                        <i class="bi bi-clock me-1 text-primary"></i> <?= $masaFormat24j ?>
                                    </div>
                                    <small class="text-muted" style="font-size:0.75rem;">
                                        <?= htmlspecialchars(formatNoRujukan($app)) ?>
                                    </small>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($app['nama_penuh']) ?></div>
                                    <div class="text-muted small" style="font-size:0.78rem;">
                                        KP: <?= htmlspecialchars($app['no_kp']) ?> &bull; Tel: <?= htmlspecialchars($app['no_telefon']) ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($app['kategori_standard'] === '1 Petak'): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">1 Petak</span>
                                    <?php elseif ($app['kategori_standard'] === '2 Petak'): ?>
                                        <span class="badge bg-info-subtle text-info border border-info-subtle">2 Petak</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Petak Berbakar</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="small fw-semibold"><?= htmlspecialchars($app['kategori_jualan']) ?></div>
                                    <?php if (!empty($app['jenis_kategori_jualan'])): ?>
                                        <div class="text-muted" style="font-size:0.75rem; max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                            <?= htmlspecialchars($app['jenis_kategori_jualan']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($app['is_eligible']): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size:0.78rem;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Layak (<?= $app['rank_in_category'] ?> / <?= $app['max_quota'] ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 rounded-pill" style="font-size:0.78rem;">
                                            <i class="bi bi-exclamation-circle-fill me-1"></i> Melebihi Had (#<?= $app['rank_in_category'] ?>)
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($app['status'] === 'Diluluskan'): ?>
                                        <span class="badge bg-success px-2 py-1">Diluluskan</span>
                                    <?php elseif ($app['status'] === 'Ditolak'): ?>
                                        <span class="badge bg-danger px-2 py-1">Ditolak</span>
                                    <?php elseif ($app['status'] === 'Perlu Kemaskini' || $app['status'] === 'Kemaskini'): ?>
                                        <span class="badge bg-info text-white px-2 py-1"><?= htmlspecialchars($app['status']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark px-2 py-1">Menunggu Semakan</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <div class="d-flex align-items-center justify-content-center gap-1">
                                        <a href="dashboard.php?page=semak&id=<?= $app['id'] ?>" class="btn btn-sm btn-outline-secondary py-1 px-2" style="font-size:0.78rem;" title="Buka Borang Semakan Lengkap">
                                            <i class="bi bi-search"></i> Semak
                                        </a>
                                        <?php if ($app['status'] !== 'Diluluskan' && $app['status'] !== 'Ditolak' && $app['is_eligible']): ?>
                                            <form method="POST" class="m-0" onsubmit="return confirm('Luluskan permohonan <?= htmlspecialchars(addslashes($app['nama_penuh'])) ?> sekarang?');">
                                                <input type="hidden" name="action" value="luluskan_individu">
                                                <input type="hidden" name="id" value="<?= $app['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-success py-1 px-2" style="font-size:0.78rem;" title="Luluskan Pemohon Layak Ini">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($bilFiltered === 0): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    Tiada rekod bagi penapis kategori yang dipilih.
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
