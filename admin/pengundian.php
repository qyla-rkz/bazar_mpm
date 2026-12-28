<?php
/**
 * ============================================================
 * MODUL PENETAPAN TARIKH PENGUNDIAN & TAKLIMAT PENIAGA BAZAR
 * SMART BAZAR@MUAR - MAJLIS PERBANDARAN MUAR (MPM)
 * ============================================================
 */

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/email_function.php';

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);

date_default_timezone_set('Asia/Kuala_Lumpur');

$adminStaf = $_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM');
$successMsg = '';
$errorMsg = '';

// Dapatkan senarai tahun bazar yang tersedia (gabungkan rekod permohonan, tetapan sesi & pengundian)
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar > 0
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

// ============================================================
// 1. PROSES POST: SIMPAN / KEMASKINI & HANTAR E-MEL PENGUNDIAN
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
    $action = $_POST['action'];

    if ($action === 'simpan_pengundian') {
        $tahun = trim($_POST['tahun'] ?? date('Y'));
        $lokasi_bazar = trim($_POST['lokasi_bazar'] ?? 'Semua Lokasi');
        $tarikh_undi = trim($_POST['tarikh_undi'] ?? '');
        $masa_mula = trim($_POST['masa_mula'] ?? '09:00');
        $masa_tamat = trim($_POST['masa_tamat'] ?? '13:00');
        $tempat_undi = trim($_POST['tempat_undi'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');
        $hantar_emel = isset($_POST['hantar_emel']) ? 1 : 0;

        if (empty($tarikh_undi) || empty($tempat_undi)) {
            $errorMsg = 'Sila lengkapkan tarikh pengundian dan tempat/dewan sesi.';
        } else {
            // Semak rekod sedia ada
            $chk = $conn->prepare("SELECT id FROM tetapan_pengundian WHERE tahun = ? AND lokasi_bazar = ?");
            $chk->bind_param("ss", $tahun, $lokasi_bazar);
            $chk->execute();
            $cRes = $chk->get_result();
            $undianId = 0;

            if ($cRow = $cRes->fetch_assoc()) {
                $undianId = (int)$cRow['id'];
                $up = $conn->prepare("
                    UPDATE tetapan_pengundian 
                    SET tarikh_undi = ?, masa_mula = ?, masa_tamat = ?, tempat_undi = ?, catatan = ?, ditetapkan_oleh = ? 
                    WHERE id = ?
                ");
                $up->bind_param("ssssssi", $tarikh_undi, $masa_mula, $masa_tamat, $tempat_undi, $catatan, $adminStaf, $undianId);
                $up->execute();
                $up->close();
            } else {
                $ins = $conn->prepare("
                    INSERT INTO tetapan_pengundian (tahun, lokasi_bazar, tarikh_undi, masa_mula, masa_tamat, tempat_undi, catatan, ditetapkan_oleh) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->bind_param("ssssssss", $tahun, $lokasi_bazar, $tarikh_undi, $masa_mula, $masa_tamat, $tempat_undi, $catatan, $adminStaf);
                $ins->execute();
                $undianId = $ins->insert_id;
                $ins->close();
            }
            $chk->close();

            $undianData = [
                'id' => $undianId,
                'tahun' => $tahun,
                'lokasi_bazar' => $lokasi_bazar,
                'tarikh_undi' => $tarikh_undi,
                'masa_mula' => $masa_mula,
                'masa_tamat' => $masa_tamat,
                'tempat_undi' => $tempat_undi,
                'catatan' => $catatan
            ];

            // AUTO-GENERATE & HANTAR E-MEL KEPADA PENIAGA DILULUSKAN
            $bilEmelBerjaya = 0;
            $bilPeniagaLayak = 0;

            if ($hantar_emel) {
                $quotaEmailData = getQuotaEligibilityData($conn, $tahun);

                // Query peniaga layak (status 'Diluluskan', susunan awal hantar & dalam had kuota tapak lokasi)
                $qSql = "SELECT id, no_rujukan, username, gmail, nama_penuh, no_kp, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan, tahun_bazar FROM permohonan_bazar WHERE status = 'Diluluskan' AND tahun_bazar = ?";
                $qParams = [$tahun];
                $qTypes = "s";

                if ($lokasi_bazar !== 'Semua Lokasi') {
                    $qSql .= " AND lokasi_bazar = ?";
                    $qParams[] = $lokasi_bazar;
                    $qTypes .= "s";
                }
                $qSql .= " ORDER BY created_at ASC, id ASC";

                $qStmt = $conn->prepare($qSql);
                $qStmt->bind_param($qTypes, ...$qParams);
                $qStmt->execute();
                $qRes = $qStmt->get_result();

                // Lanjut had masa PHP untuk penghantaran e-mel berganda
                @set_time_limit(300);

                while ($pRow = $qRes->fetch_assoc()) {
                    // Hanya hantar kepada peniaga yang LAYAK dalam had kuota tapak lokasi
                    if (empty($quotaEmailData['by_id'][(int)$pRow['id']]['is_layak'])) {
                        continue;
                    }
                    $bilPeniagaLayak++;

                    // Ambil e-mel terkini daripada profil peniaga (jadual peniaga)
                    $targetEmail = '';
                    if (!empty($pRow['username'])) {
                        $pUserStmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                        if ($pUserStmt) {
                            $pUserStmt->bind_param("s", $pRow['username']);
                            $pUserStmt->execute();
                            $uRes = $pUserStmt->get_result();
                            if ($uRow = $uRes->fetch_assoc()) {
                                $targetEmail = trim($uRow['email'] ?? '');
                            }
                            $pUserStmt->close();
                        }
                    }
                    if (empty($targetEmail) && !empty($pRow['gmail'])) {
                        $targetEmail = trim($pRow['gmail']);
                    }

                    if (!empty($targetEmail)) {
                        $sent = sendPengundianEmail($targetEmail, $pRow['nama_penuh'], $undianData, $pRow);
                        if ($sent) {
                            $bilEmelBerjaya++;
                            // Tandakan bahawa e-mel telah dihantar
                            $conn->query("UPDATE permohonan_bazar SET emel_pengundian_dihantar = 1 WHERE id = " . (int)$pRow['id']);
                        }
                    }
                }
                $qStmt->close();

                // Kemaskini jumlah e-mel dalam rekod tetapan
                $stUpUndi = $conn->prepare("UPDATE tetapan_pengundian SET jumlah_emel_dihantar = jumlah_emel_dihantar + ? WHERE id = ?");
                if ($stUpUndi) {
                    $stUpUndi->bind_param("ii", $bilEmelBerjaya, $undianId);
                    $stUpUndi->execute();
                    $stUpUndi->close();
                }

                $successMsg = "Tarikh pengundian berjaya disimpan! E-mel notifikasi rasmi telah dijana dan dihantar secara automatik kepada {$bilEmelBerjaya} orang peniaga yang layak.";
            } else {
                $successMsg = "Tarikh pengundian berjaya disimpan tanpa penghantaran e-mel.";
            }
        }
    } elseif ($action === 'hantar_semula') {
        $undianId = (int)($_POST['undian_id'] ?? 0);
        $uRow = null;
        $stGetUndi = $conn->prepare("SELECT * FROM tetapan_pengundian WHERE id = ? LIMIT 1");
        if ($stGetUndi) {
            $stGetUndi->bind_param("i", $undianId);
            $stGetUndi->execute();
            $uRes = $stGetUndi->get_result();
            $uRow = $uRes ? $uRes->fetch_assoc() : null;
            $stGetUndi->close();
        }
        if ($uRow) {
            $tahun = $uRow['tahun'];
            $lokasi_bazar = $uRow['lokasi_bazar'];
            $quotaResendData = getQuotaEligibilityData($conn, $tahun);

            $qSql = "SELECT id, no_rujukan, username, gmail, nama_penuh, no_kp, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan, tahun_bazar FROM permohonan_bazar WHERE status = 'Diluluskan' AND tahun_bazar = ?";
            $qParams = [$tahun];
            $qTypes = "s";

            if ($lokasi_bazar !== 'Semua Lokasi') {
                $qSql .= " AND lokasi_bazar = ?";
                $qParams[] = $lokasi_bazar;
                $qTypes .= "s";
            }
            $qSql .= " ORDER BY created_at ASC, id ASC";

            $qStmt = $conn->prepare($qSql);
            $qStmt->bind_param($qTypes, ...$qParams);
            $qStmt->execute();
            $qRes = $qStmt->get_result();

            $bilSemula = 0;
            @set_time_limit(300);

            while ($pRow = $qRes->fetch_assoc()) {
                if (empty($quotaResendData['by_id'][(int)$pRow['id']]['is_layak'])) {
                    continue;
                }
                $targetEmail = '';
                if (!empty($pRow['username'])) {
                    $pUserStmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                    if ($pUserStmt) {
                        $pUserStmt->bind_param("s", $pRow['username']);
                        $pUserStmt->execute();
                        $uUserRes = $pUserStmt->get_result();
                        if ($uUserRow = $uUserRes->fetch_assoc()) {
                            $targetEmail = trim($uUserRow['email'] ?? '');
                        }
                        $pUserStmt->close();
                    }
                }
                if (empty($targetEmail) && !empty($pRow['gmail'])) {
                    $targetEmail = trim($pRow['gmail']);
                }

                if (!empty($targetEmail)) {
                    $sent = sendPengundianEmail($targetEmail, $pRow['nama_penuh'], $uRow, $pRow);
                    if ($sent) {
                        $bilSemula++;
                        $pRowIdInt = (int)$pRow['id'];
                        $stUpEm = $conn->prepare("UPDATE permohonan_bazar SET emel_pengundian_dihantar = 1 WHERE id = ?");
                        if ($stUpEm) {
                            $stUpEm->bind_param("i", $pRowIdInt);
                            $stUpEm->execute();
                            $stUpEm->close();
                        }
                    }
                }
            }
            $qStmt->close();

            $stUpSem = $conn->prepare("UPDATE tetapan_pengundian SET jumlah_emel_dihantar = jumlah_emel_dihantar + ? WHERE id = ?");
            if ($stUpSem) {
                $stUpSem->bind_param("ii", $bilSemula, $undianId);
                $stUpSem->execute();
                $stUpSem->close();
            }
            logAuditActivity($conn, 'HANTAR_SEMULA_EMEL_UNDIAN', "Hantar semula e-mel sesi pengundian #{$undianId} kepada {$bilSemula} peniaga", $undianId);
            $successMsg = "E-mel pemberitahuan sesi pengundian telah berjaya dihantar semula kepada {$bilSemula} orang peniaga.";
        } else {
            $errorMsg = "Rekod sesi pengundian tidak ditemui.";
        }
    } elseif ($action === 'padam_pengundian') {
        $delId = (int)($_POST['undian_id'] ?? 0);
        if ($delId > 0) {
            $stDelUndi = $conn->prepare("DELETE FROM tetapan_pengundian WHERE id = ?");
            if ($stDelUndi) {
                $stDelUndi->bind_param("i", $delId);
                $stDelUndi->execute();
                $stDelUndi->close();
            }
            logAuditActivity($conn, 'PADAM_SESI_PENGUNDIAN', "Memadam rekod sesi pengundian #{$delId}", $delId);
            $successMsg = "Rekod sesi pengundian telah dipadam.";
        }
    }
    }
}

// 2. Dapatkan Senarai Sesi Pengundian Sedia Ada
$senaraiUndi = [];
$uQuery = $conn->query("SELECT * FROM tetapan_pengundian ORDER BY tahun DESC, tarikh_undi DESC");
if ($uQuery) {
    while ($row = $uQuery->fetch_assoc()) {
        $senaraiUndi[] = $row;
    }
}

// 3. Statistik Ringkas & Pilihan Tahun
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

$quotaUndianData = getQuotaEligibilityData($conn, $tahunSemasa);

// Kira statistik keseluruhan tahun ini (layak & e-mel)
$statDiluluskan = 0;
$statEmelDihantar = 0;
$stAll = $conn->prepare("SELECT id, emel_pengundian_dihantar FROM permohonan_bazar WHERE status = 'Diluluskan' AND tahun_bazar = ? ORDER BY created_at ASC, id ASC");
$sAllRes = null;
if ($stAll) {
    $stAll->bind_param("s", $tahunSemasa);
    $stAll->execute();
    $sAllRes = $stAll->get_result();
}
if ($sAllRes) {
    while ($sRow = $sAllRes->fetch_assoc()) {
        $qS = $quotaUndianData['by_id'][(int)$sRow['id']] ?? null;
        if (!empty($qS['is_layak'])) {
            $statDiluluskan++;
            if ((int)($sRow['emel_pengundian_dihantar'] ?? 0) === 1) {
                $statEmelDihantar++;
            }
        }
    }
}
if ($stAll) {
    $stAll->close();
}

// Pilihan Filter Tambahan: Lokasi
$lokasiPilihan = trim($_GET['lokasi_filter'] ?? ($_GET['lokasi'] ?? ''));

$kuotaLokasiDipilih = 0;
if ($lokasiPilihan !== '' && $lokasiPilihan !== 'Semua Lokasi') {
    $lkKey = strtolower($lokasiPilihan);
    $kuotaLokasiDipilih = (int)($quotaUndianData['location_quotas_by_name'][$lkKey] ?? 0);
} else {
    $kuotaLokasiDipilih = (int)array_sum($quotaUndianData['location_quotas']);
}

// Syarat tapisan untuk senarai peniaga layak undi sahaja (susunan siapa hantar dahulu)
$whereClauses = ["p.status = 'Diluluskan'", "p.tahun_bazar = '{$tahunSemasa}'"];
if ($lokasiPilihan !== '' && $lokasiPilihan !== 'Semua Lokasi') {
    $safeLokasi = $conn->real_escape_string($lokasiPilihan);
    $whereClauses[] = "p.lokasi_bazar = '{$safeLokasi}'";
}
$whereSql = implode(" AND ", $whereClauses);

// 4. Dapatkan hanya senarai peniaga LAYAK UNDI
$semuaPeniagaLayak = [];
$pRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.gmail, p.lokasi_id, p.lokasi_bazar, p.pilihan_petak, p.kategori_jualan, p.tahun_bazar, p.emel_pengundian_dihantar, p.created_at, p.tarikh_semakan, p.disemak_oleh, COALESCE(pg.email, p.gmail) AS emel_rasmi
    FROM permohonan_bazar p
    LEFT JOIN peniaga pg ON pg.username = p.username
    WHERE {$whereSql}
    ORDER BY p.created_at ASC, p.id ASC
");
if ($pRes) {
    while ($pRow = $pRes->fetch_assoc()) {
        $qInfo = $quotaUndianData['by_id'][(int)$pRow['id']] ?? null;
        if (!$qInfo || empty($qInfo['is_layak'])) continue;
        $pRow['_quota'] = $qInfo;
        $semuaPeniagaLayak[] = $pRow;
    }
}

$totalPeniagaLayak = count($semuaPeniagaLayak);
$totalActiveList = $totalPeniagaLayak;

$pageNumber = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 10;
$totalPages = max(1, (int)ceil($totalActiveList / $limit));
if ($pageNumber > $totalPages) {
    $pageNumber = $totalPages;
}
$offset = ($pageNumber - 1) * $limit;
$peniagaDiluluskan = array_slice($semuaPeniagaLayak, $offset, $limit);

// Bina query string untuk mengekalkan tapisan pada pagination & form
$filterQuery = '&tahun_filter=' . urlencode($tahunSemasa);
if (!empty($lokasiPilihan)) {
    $filterQuery .= '&lokasi_filter=' . urlencode($lokasiPilihan);
}
?>

<style>
    .pengundian-wrap {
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

    /* STATS CARDS */
    .stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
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
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 24px;
        font-weight: 700;
        color: #0f172a;
    }

    .stat-card-info span {
        font-size: 13px;
        color: #64748b;
        font-weight: 500;
    }

    /* CARD CONTAINER */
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

    .card-box-body {
        padding: 24px;
    }

    /* FORM STYLES */
    .form-label {
        font-weight: 600;
        font-size: 13px;
        color: #334155;
        margin-bottom: 6px;
    }

    .form-control {
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        padding: 10px 14px;
        font-size: 13.5px;
    }

    .form-select {
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        padding: 10px 2.25rem 10px 14px;
        font-size: 13.5px;
    }

    .form-select.form-select-sm {
        padding: 0.25rem 2.25rem 0.25rem 0.5rem;
        font-size: 0.875rem;
    }

    .form-control:focus, .form-select:focus {
        border-color: #059669;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15);
    }

    .btn-submit-undi {
        background: #059669;
        color: #ffffff;
        font-weight: 600;
        font-size: 14px;
        padding: 11px 24px;
        border-radius: 8px;
        border: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .btn-submit-undi:hover {
        background: #047857;
        color: #fff;
    }

    /* TABLE */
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

    .badge-status {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 12px;
        font-size: 11.5px;
        font-weight: 600;
    }

    .badge-success { background: #d1fae5; color: #065f46; }
    .badge-warning { background: #fef3c7; color: #92400e; }
    .badge-info { background: #e0f2fe; color: #0369a1; }

    /* PAGINATION */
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
        transition: all 0.15s ease;
    }

    .pagination .page-item.active .page-link {
        background-color: #059669;
        border-color: #059669;
        color: #ffffff;
        font-weight: 600;
    }

    .pagination .page-item.disabled .page-link {
        color: #94a3b8;
        background-color: #f8fafc;
        border-color: #e2e8f0;
        cursor: not-allowed;
    }

    .pagination .page-item:not(.active):not(.disabled) .page-link:hover {
        background-color: #ecfdf5;
        border-color: #059669;
        color: #059669;
    }
</style>

<div class="pengundian-wrap">

    <!-- PAGE HEADER -->
    <div class="page-header-box">
        <div>
            <h1>
                <i class="bi bi-calendar2-check text-success"></i>
                Penetapan Tarikh Pengundian &amp; Taklimat Peniaga
            </h1>
            <p>
                Tetapkan tarikh sesi cabutan undi petak bazar dan sistem akan menjana serta menghantar e-mel pemakluman rasmi secara automatik kepada semua peniaga yang telah diluluskan.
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
            <div class="stat-card-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-check2-circle"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statDiluluskan ?></h4>
                <span>Layak Undi (<?= $tahunSemasa ?>)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#eff6ff; color:#2563eb;">
                <i class="bi bi-envelope-check"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statEmelDihantar ?> / <?= $statDiluluskan ?></h4>
                <span>E-mel Pengundian Dihantar</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fffbeb; color:#d97706;">
                <i class="bi bi-geo-alt"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= count($senaraiUndi) ?></h4>
                <span>Sesi Pengundian Berjadual</span>
            </div>
        </div>
    </div>

    <!-- BORANG PENETAPAN TARIKH PENGUNDIAN -->
    <div class="card-box">
        <div class="card-box-header">
            <h3><i class="bi bi-pencil-square text-success"></i> Borang Penetapan Sesi Pengundian &amp; E-mel Automatik</h3>
            <span class="badge badge-info">Sesi Tahun <?= htmlspecialchars($tahunSemasa) ?></span>
        </div>
        <div class="card-box-body">
            <form method="POST" action="dashboard.php?page=pengundian">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="simpan_pengundian">

                <div class="row g-3">
                    <!-- Tahun Bazar -->
                    <div class="col-md-3">
                        <label class="form-label">Tahun Bazar <span class="text-danger">*</span></label>
                        <select name="tahun" class="form-select" required>
                            <?php foreach ($tahunList as $thn): ?>
                                <option value="<?= htmlspecialchars($thn) ?>" <?= $thn === $tahunSemasa ? 'selected' : '' ?>>
                                    Bazar Ramadan <?= htmlspecialchars($thn) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Lokasi Bazar -->
                    <div class="col-md-5">
                        <label class="form-label">Lokasi Tapak Bazar <span class="text-danger">*</span></label>
                        <select name="lokasi_bazar" class="form-select" required>
                            <option value="Semua Lokasi">-- Semua Lokasi Bazar (Sesi Serentak) --</option>
                            <?php foreach ($lokasiList as $locName): ?>
                                <option value="<?= htmlspecialchars($locName) ?>">
                                    <?= htmlspecialchars($locName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Pilih lokasi khusus atau pilih 'Semua Lokasi' bagi sesi gabungan.</small>
                    </div>

                    <!-- Tarikh Pengundian -->
                    <div class="col-md-4">
                        <label class="form-label">Tarikh Pengundian &amp; Taklimat <span class="text-danger">*</span></label>
                        <input type="date" name="tarikh_undi" class="form-control" required min="<?= date('Y-m-d') ?>">
                    </div>

                    <!-- Masa Mula -->
                    <div class="col-md-3">
                        <label class="form-label">Masa Mula Sesi <span class="text-danger">*</span></label>
                        <input type="time" name="masa_mula" class="form-control" value="09:00" required>
                    </div>

                    <!-- Masa Tamat -->
                    <div class="col-md-3">
                        <label class="form-label">Masa Tamat Sesi</label>
                        <input type="time" name="masa_tamat" class="form-control" value="13:00">
                    </div>

                    <!-- Tempat / Dewan Sesi -->
                    <div class="col-md-6">
                        <label class="form-label">Tempat / Dewan Sesi Pengundian <span class="text-danger">*</span></label>
                        <input type="text" name="tempat_undi" class="form-control" placeholder="Cth: Dewan Jubli Intan Sultan Ibrahim, Muar" required value="Dewan Jubli Intan Sultan Ibrahim, Muar">
                    </div>

                    <!-- Catatan / Arahan Tambahan -->
                    <div class="col-12">
                        <label class="form-label">Catatan / Arahan Tambahan Kepada Peniaga (Pilihan)</label>
                        <textarea name="catatan" class="form-control" rows="2" placeholder="Cth: Sila bawa dokumen asal (MyKad, buku suntikan anti-tifoid, sijil SSM) dan hadir 15 minit lebih awal bagi urusan pendaftaran."></textarea>
                    </div>

                    <!-- Pilihan Hantar E-mel Automatik -->
                    <div class="col-12">
                        <div class="form-check p-3" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px;">
                            <input class="form-check-input" type="checkbox" name="hantar_emel" id="hantar_emel" value="1" checked style="margin-left:0; margin-right:10px;">
                            <label class="form-check-label fw-bold text-success" for="hantar_emel" style="font-size:13.5px;">
                                <i class="bi bi-send-check"></i> Jana &amp; hantar e-mel jemputan pengundian automatik hanya kepada peniaga yang DILULUSKAN &amp; LAYAK DAPAT TAPAK (dalam had kuota lokasi) sekarang.
                            </label>
                            <div class="text-muted small ps-4">
                                E-mel akan dihantar menggunakan akaun rasmi MPM (<?php echo htmlspecialchars($_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'ebazar@mpmuar.gov.my'), ENT_QUOTES, 'UTF-8'); ?>) lengkap dengan tarikh, masa, lokasi dan senarai semak dokumen (pemohon yang melebihi kuota tapak tidak akan menerima e-mel ini).
                            </div>
                        </div>
                    </div>

                    <!-- Butang Submit -->
                    <div class="col-12 d-flex justify-content-end gap-2 pt-2">
                        <button type="submit" class="btn-submit-undi" onclick="return confirm('Adakah anda pasti mahu menetapkan tarikh pengundian ini? E-mel notifikasi rasmi hanya akan dijana dan dihantar kepada peniaga yang diluluskan dan layak dapat tapak (dalam had kuota lokasi).')">
                            <i class="bi bi-save"></i> Simpan &amp; Hantar E-mel Pemakluman
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- SENARAI PENIAGA LAYAK (STATUS: DILULUSKAN) -->
    <div class="card-box">
        <div class="card-box-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h3 class="mb-1"><i class="bi bi-people text-success"></i> Senarai Peniaga Layak Menerima Notis Pengundian (Tahun <?= htmlspecialchars($tahunSemasa) ?>)</h3>
                <span class="text-muted small">Disusun mengikut giliran penghantaran terawal dan dihadkan kepada peniaga berstatus <strong>"Diluluskan"</strong> yang layak dalam had kuota tapak lokasi.</span>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($kuotaLokasiDipilih > 0): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fw-bold" style="font-size: 13px;">
                        <i class="bi bi-grid-3x3-gap-fill me-1"></i>Kuota Tapak: <?= $kuotaLokasiDipilih ?> Petak
                    </span>
                <?php endif; ?>
                <span class="badge bg-light text-dark border px-3 py-2 fw-bold" style="font-size: 13px;">
                    <i class="bi bi-person-check text-success me-1"></i><?= $totalPeniagaLayak ?><?= ($kuotaLokasiDipilih > 0 && !empty($lokasiPilihan)) ? ' / ' . $kuotaLokasiDipilih : '' ?> Layak
                </span>
            </div>
        </div>

        <!-- Filter Ikut Tahun, Tempat, Jenis Petak & Kategori -->
        <div class="p-3 bg-light border-top border-bottom">
            <form method="GET" action="dashboard.php" class="d-flex align-items-center gap-2 flex-wrap m-0">
                <input type="hidden" name="page" value="pengundian">
                
                <!-- Tahun -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_tahun_bazar" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-calendar3"></i> Tahun:
                    </label>
                    <select name="tahun_filter" id="filter_tahun_bazar" class="form-select form-select-sm" style="min-width: 95px; font-weight: 500;" onchange="this.form.submit()">
                        <?php foreach ($tahunList as $thn): ?>
                            <option value="<?= htmlspecialchars($thn) ?>" <?= ($thn == $tahunSemasa) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($thn) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Tempat / Lokasi -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_lokasi_bazar" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-geo-alt"></i> Tempat:
                    </label>
                    <select name="lokasi_filter" id="filter_lokasi_bazar" class="form-select form-select-sm" style="min-width: 185px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Tempat --</option>
                        <?php foreach ($lokasiList as $lok): ?>
                            <option value="<?= htmlspecialchars($lok) ?>" <?= ($lokasiPilihan === $lok) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lok) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Butang Tapis & Reset -->
                <div class="d-flex align-items-center gap-1 ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 px-3">
                        <i class="bi bi-funnel"></i> Tapis
                    </button>
                    <?php if (!empty($lokasiPilihan)): ?>
                        <a href="dashboard.php?page=pengundian&tahun_filter=<?= urlencode($tahunSemasa) ?>" class="btn btn-sm btn-outline-secondary" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width: 50px;">Bil</th>
                            <th>No. Rujukan</th>
                            <th>Nama Peniaga</th>
                            <th>No. Tel &amp; Kad Pengenalan</th>
                            <th>E-mel Dihantar</th>
                            <th>Lokasi Bazar</th>
                            <th>Jenis Petak</th>
                            <th>Kategori Jualan</th>
                            <th>Tarikh &amp; Masa Permohonan (24J)</th>
                            <th>Tarikh &amp; Masa Pengesahan Staff</th>
                            <th class="text-center">Status Notifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($peniagaDiluluskan)): ?>
                            <tr>
                                <td colspan="11" class="text-center py-4 text-muted">
                                    Tiada peniaga yang layak bagi tapisan ini (Tahun <?= htmlspecialchars($tahunSemasa) ?><?= !empty($lokasiPilihan) ? ' | Tempat: ' . htmlspecialchars($lokasiPilihan) : '' ?>).
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($peniagaDiluluskan as $idx => $p): ?>
                                <?php $refFormatted = formatNoRujukan($p); ?>
                                <tr>
                                    <td><?= $offset + $idx + 1 ?></td>
                                    <td class="fw-bold text-success font-monospace"><?= $refFormatted ?></td>
                                    <td class="fw-bold text-dark">
                                        <?= htmlspecialchars($p['nama_penuh']) ?>
                                        <?php if (!empty($p['_quota']['is_gantian'])): ?>
                                            <div class="mt-1">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10px;">
                                                    <i class="bi bi-arrow-repeat me-1"></i>Gantian (Simpanan)
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td>
                                        <a href="mailto:<?= htmlspecialchars($p['emel_rasmi']) ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($p['emel_rasmi']) ?>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars($p['lokasi_bazar']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1" style="font-size: 11px;">
                                            <?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($p['kategori_jualan']) ?></td>
                                    <td>
                                        <?php if (!empty($p['created_at']) && $p['created_at'] !== '0000-00-00 00:00:00'): ?>
                                            <?php $tMohon = strtotime($p['created_at']); ?>
                                            <div class="fw-bold text-dark font-monospace" style="font-size: 11.5px;"><?= date('d/m/Y', $tMohon) ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><i class="bi bi-clock me-1 text-primary"></i><?= date('H:i:s', $tMohon) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['tarikh_semakan']) && $p['tarikh_semakan'] !== '0000-00-00 00:00:00'): ?>
                                            <?php $tSemak = strtotime($p['tarikh_semakan']); ?>
                                            <div class="fw-bold text-dark font-monospace" style="font-size: 11.5px;"><?= date('d/m/Y', $tSemak) ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><i class="bi bi-clock me-1 text-success"></i><?= date('H:i:s', $tSemak) ?></div>
                                            <?php if (!empty($p['disemak_oleh'])): ?>
                                                <div class="text-secondary" style="font-size: 10px; margin-top: 2px;"><i class="bi bi-person-check me-1"></i><?= htmlspecialchars($p['disemak_oleh']) ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($p['emel_pengundian_dihantar'])): ?>
                                            <span class="badge badge-success">
                                                <i class="bi bi-check-all"></i> E-mel Dihantar
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">
                                                <i class="bi bi-hourglass-split"></i> Belum Dihantar
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Navigasi Pagination -->
            <?php if ($totalActiveList > 0): ?>
                <div class="card-box-footer d-flex justify-content-between align-items-center flex-wrap gap-3 px-4 py-3" style="border-top: 1px solid #e2e8f0; background: #fafbfc;">
                    <div class="small text-muted">
                        Menunjukkan <strong><?= min($offset + 1, $totalActiveList) ?></strong> hingga <strong><?= min($offset + count($peniagaDiluluskan), $totalActiveList) ?></strong> daripada <strong><?= $totalActiveList ?></strong> orang peniaga
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Navigasi Halaman Peniaga">
                            <ul class="pagination pagination-sm mb-0">
                                <!-- Butang Sebelumnya -->
                                <li class="page-item <?= ($pageNumber <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelumnya</span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=pengundian<?= $filterQuery ?>&p=<?= $pageNumber - 1 ?>">
                                            <i class="bi bi-chevron-left"></i> Sebelumnya
                                        </a>
                                    <?php endif; ?>
                                </li>

                                <!-- Senarai Nombor Halaman -->
                                <?php
                                $startPage = max(1, $pageNumber - 2);
                                $endPage = min($totalPages, $pageNumber + 2);
                                if ($startPage > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="dashboard.php?page=pengundian' . $filterQuery . '&p=1">1</a></li>';
                                    if ($startPage > 2) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                }
                                for ($i = $startPage; $i <= $endPage; $i++) {
                                    $activeClass = ($i === $pageNumber) ? 'active' : '';
                                    echo '<li class="page-item ' . $activeClass . '"><a class="page-link" href="dashboard.php?page=pengundian' . $filterQuery . '&p=' . $i . '">' . $i . '</a></li>';
                                }
                                if ($endPage < $totalPages) {
                                    if ($endPage < $totalPages - 1) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                    echo '<li class="page-item"><a class="page-link" href="dashboard.php?page=pengundian' . $filterQuery . '&p=' . $totalPages . '">' . $totalPages . '</a></li>';
                                }
                                ?>

                                <!-- Butang Seterusnya (Next) -->
                                <li class="page-item <?= ($pageNumber >= $totalPages) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber >= $totalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=pengundian<?= $filterQuery ?>&p=<?= $pageNumber + 1 ?>">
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

    <!-- JADUAL SESI PENGUNDIAN YANG TELAH DITETAPKAN -->
    <div class="card-box">
        <div class="card-box-header">
            <h3><i class="bi bi-clock-history text-success"></i> Rekod Sesi Pengundian Yang Telah Ditetapkan</h3>
        </div>
        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width: 50px;">Bil</th>
                            <th>Tahun</th>
                            <th>Lokasi Bazar</th>
                            <th>Tarikh &amp; Masa</th>
                            <th>Tempat Pengundian</th>
                            <th class="text-center">E-mel Dihantar</th>
                            <th>Ditetapkan Oleh</th>
                            <th class="text-center" style="width: 170px;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($senaraiUndi)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-calendar-x fs-4 d-block mb-1"></i>
                                    Tiada sesi pengundian yang ditetapkan lagi. Sila gunakan borang di atas untuk menetapkan tarikh.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($senaraiUndi as $idx => $u): ?>
                                <tr>
                                    <td><?= $idx + 1 ?></td>
                                    <td><span class="badge badge-info"><?= htmlspecialchars($u['tahun']) ?></span></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($u['lokasi_bazar']) ?></td>
                                    <td>
                                        <div class="fw-bold"><?= date('d/m/Y', strtotime($u['tarikh_undi'])) ?></div>
                                        <small class="text-muted"><?= date('h:i A', strtotime($u['masa_mula'])) ?> - <?= date('h:i A', strtotime($u['masa_tamat'])) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($u['tempat_undi']) ?></td>
                                    <td class="text-center">
                                        <span class="badge badge-success">
                                            <i class="bi bi-envelope-check"></i> <?= (int)$u['jumlah_emel_dihantar'] ?> E-mel
                                        </span>
                                    </td>
                                    <td>
                                        <div><?= htmlspecialchars($u['ditetapkan_oleh'] ?: 'Admin') ?></div>
                                        <small class="text-muted"><?= date('d/m/Y h:i A', strtotime($u['tarikh_ditetapkan'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <!-- Hantar Semula E-mel -->
                                            <form method="POST" action="dashboard.php?page=pengundian" onsubmit="return confirm('Adakah anda pasti mahu menghantar semula e-mel pemakluman kepada semua peniaga yang diluluskan bagi sesi ini?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="hantar_semula">
                                                <input type="hidden" name="undian_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Hantar semula e-mel kepada peniaga layak" style="padding: 4px 8px; font-size:12px;">
                                                    <i class="bi bi-send"></i> Hantar Semula
                                                </button>
                                            </form>

                                            <!-- Padam Rekod -->
                                            <form method="POST" action="dashboard.php?page=pengundian" onsubmit="return confirm('Adakah anda pasti mahu memadam rekod sesi pengundian ini?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="padam_pengundian">
                                                <input type="hidden" name="undian_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Padam rekod" style="padding: 4px 8px; font-size:12px;">
                                                    <i class="bi bi-trash"></i>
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

</div>
