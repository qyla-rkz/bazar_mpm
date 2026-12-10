<?php
/**
 * REKOD KELULUSAN KETUA JABATAN - SMART BAZAR@MUAR
 * Memaparkan rekod permohonan bazar yang telah diluluskan oleh Ketua Jabatan.
 */

require_once __DIR__ . '/../api/config.php';
requireStaffRole(['Ketua Jabatan', 'Super Admin']);

$currentStafId   = trim($_SESSION['user_staf'] ?? ($_SESSION['id_staf'] ?? ''));
$currentStafNama = trim($_SESSION['user_nama'] ?? '');

$scope         = trim($_GET['scope'] ?? 'saya'); // 'saya' | 'semua'
$carian        = trim($_GET['carian'] ?? '');
$filterTahun   = trim($_GET['tahun'] ?? '');
$filterLokasi  = trim($_GET['lokasi'] ?? '');
$filterJenis   = trim($_GET['jenis'] ?? ''); // '' | 'biasa' | 'jual_semula'

// Senarai tahun & lokasi untuk dropdown tapisan
$senaraiTahun = [];
$tRes = $conn->query("SELECT DISTINCT tahun_bazar AS thn FROM permohonan_bazar WHERE status = 'Diluluskan' AND tahun_bazar IS NOT NULL AND tahun_bazar != '' ORDER BY thn DESC");
if ($tRes) {
    while ($tr = $tRes->fetch_assoc()) {
        $senaraiTahun[] = $tr['thn'];
    }
}

$senaraiLokasi = [];
$lRes = $conn->query("SELECT id, nama_lokasi FROM lokasi_bazar WHERE aktif = 1 ORDER BY nama_lokasi ASC");
if ($lRes) {
    while ($lr = $lRes->fetch_assoc()) {
        $senaraiLokasi[] = $lr['nama_lokasi'];
    }
}

// Statistik ringkas
$statDiluluskanSaya = 0;
$stmtStat1 = $conn->prepare("SELECT COUNT(*) AS cnt FROM permohonan_bazar WHERE status = 'Diluluskan' AND (diluluskan_oleh = ? OR diluluskan_oleh = ?)");
if ($stmtStat1) {
    $stmtStat1->bind_param("ss", $currentStafId, $currentStafNama);
    $stmtStat1->execute();
    $statDiluluskanSaya = (int)($stmtStat1->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmtStat1->close();
}

$statSemuaDiluluskan = 0;
$resStat2 = $conn->query("SELECT COUNT(*) AS cnt FROM permohonan_bazar WHERE status = 'Diluluskan'");
if ($resStat2) {
    $statSemuaDiluluskan = (int)($resStat2->fetch_assoc()['cnt'] ?? 0);
}

$statMenungguKelulusan = 0;
$resStat3 = $conn->query("SELECT COUNT(*) AS cnt FROM permohonan_bazar WHERE status = 'Disemak'");
if ($resStat3) {
    $statMenungguKelulusan = (int)($resStat3->fetch_assoc()['cnt'] ?? 0);
}

$statJualSemula = 0;
$resStat4 = $conn->query("
    SELECT COUNT(DISTINCT p.id) AS cnt
    FROM permohonan_bazar p
    LEFT JOIN permohonan_bazar orig ON orig.pembeli_permohonan_id = p.id
    WHERE p.status = 'Diluluskan'
      AND (p.username LIKE 'jual_semula_%' OR orig.id IS NOT NULL)
");
if ($resStat4) {
    $statJualSemula = (int)($resStat4->fetch_assoc()['cnt'] ?? 0);
}

// Bina query rekod kelulusan
$where  = ["p.status = 'Diluluskan'"];
$params = [];
$types  = "";

if ($scope !== 'semua') {
    $where[]  = "(p.diluluskan_oleh = ? OR p.diluluskan_oleh = ?)";
    $params[] = $currentStafId;
    $params[] = $currentStafNama;
    $types   .= "ss";
}

if ($carian !== '') {
    $where[]  = "(p.nama_penuh LIKE ? OR p.no_kp LIKE ? OR p.no_rujukan LIKE ? OR p.lokasi_bazar LIKE ? OR p.disemak_oleh LIKE ? OR p.diluluskan_oleh LIKE ?)";
    $like     = "%{$carian}%";
    for ($i = 0; $i < 6; $i++) {
        $params[] = $like;
    }
    $types .= "ssssss";
}

if ($filterTahun !== '') {
    $where[]  = "p.tahun_bazar = ?";
    $params[] = $filterTahun;
    $types   .= "s";
}

if ($filterLokasi !== '') {
    $where[]  = "p.lokasi_bazar = ?";
    $params[] = $filterLokasi;
    $types   .= "s";
}

if ($filterJenis === 'jual_semula') {
    $where[] = "(p.username LIKE 'jual_semula_%' OR orig.id IS NOT NULL)";
} elseif ($filterJenis === 'biasa') {
    $where[] = "(p.username NOT LIKE 'jual_semula_%' AND orig.id IS NULL)";
}

$whereSql = "WHERE " . implode(" AND ", $where);
$sql = "
    SELECT
        p.id,
        p.no_rujukan,
        p.username,
        p.nama_penuh,
        p.no_kp,
        p.no_telefon,
        p.lokasi_bazar,
        p.pilihan_petak,
        p.kategori_jualan,
        p.jenis_kategori_jualan,
        p.tahun_bazar,
        p.no_undi,
        p.no_resit_pelbagai,
        p.disemak_oleh,
        p.tarikh_semakan,
        p.diluluskan_oleh,
        p.tarikh_diluluskan,
        p.created_at,
        orig.id AS asal_id,
        orig.no_rujukan AS asal_no_rujukan,
        orig.nama_penuh AS asal_nama,
        orig.no_undi AS asal_no_undi,
        orig.no_resit_jual_semula AS asal_no_resit
    FROM permohonan_bazar p
    LEFT JOIN permohonan_bazar orig ON orig.pembeli_permohonan_id = p.id
    {$whereSql}
    GROUP BY p.id
    ORDER BY p.created_at ASC, p.id ASC
";

$records = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $records[] = $row;
    }
    $stmt->close();
}

// Pagination 10 rekod setiap halaman
$rkLimit = 10;
$rkTotal = count($records);
$rkTotalPages = max(1, (int)ceil($rkTotal / $rkLimit));
$rkPage = max(1, min($rkTotalPages, (int)($_GET['p'] ?? 1)));
$rkOffset = ($rkPage - 1) * $rkLimit;
$recordsPage = array_slice($records, $rkOffset, $rkLimit);
$rkShowStart = $rkTotal > 0 ? ($rkOffset + 1) : 0;
$rkShowEnd = min($rkOffset + $rkLimit, $rkTotal);
?>

<style>
    .rk-wrap {
        max-width: 100%;
    }
    .rk-header {
        background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
        color: #ffffff;
        border-radius: 16px;
        padding: 22px 26px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        box-shadow: 0 8px 24px rgba(15, 118, 110, 0.18);
    }
    .rk-header h2 {
        margin: 0;
        font-size: 20px;
        font-weight: 800;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .rk-header p {
        margin: 4px 0 0 0;
        font-size: 13px;
        color: #ccfbf1;
    }
    .rk-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 14px;
        margin-bottom: 20px;
    }
    .rk-stat-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px 18px;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }
    .rk-stat-icon {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }
    .rk-stat-num {
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
    }
    .rk-stat-lbl {
        font-size: 12.5px;
        color: #64748b;
        font-weight: 600;
        margin-top: 2px;
    }
    .rk-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 18px 20px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    }
    .rk-tabs {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }
    .rk-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 15px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        border: 1.5px solid #e2e8f0;
        color: #475569;
        background: #f8fafc;
        transition: all 0.2s;
    }
    .rk-tab.active {
        background: #0f766e;
        color: #ffffff;
        border-color: #0f766e;
    }
    .rk-filter-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 16px;
        align-items: center;
    }
    .rk-filter-bar input,
    .rk-filter-bar select {
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        font-size: 13px;
        background: #ffffff;
    }
    .rk-table-wrap {
        overflow-x: auto;
    }
    .rk-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .rk-table thead th {
        background: #f8fafc;
        color: #475569;
        font-weight: 700;
        padding: 11px 12px;
        border-bottom: 2px solid #e2e8f0;
        text-align: left;
        white-space: nowrap;
    }
    .rk-table tbody td {
        padding: 12px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #1e293b;
    }
    .rk-table tbody tr:hover {
        background: #f8fafc;
    }
    .rk-badge-lulus {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .rk-btn-view {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 12px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        background: #e6f4f2;
        color: #0f766e;
        border: 1px solid #99f6e4;
    }
    .rk-btn-view:hover {
        background: #0f766e;
        color: #ffffff;
    }
</style>

<div class="rk-wrap">
    <div class="rk-header">
        <div>
            <h2><i class="bi bi-patch-check-fill"></i> Rekod Kelulusan Permohonan</h2>
            <p>Senarai permohonan bazar yang telah diluluskan oleh Ketua Jabatan beserta rekod semakan staf.</p>
        </div>
        <a href="dashboard.php?page=semak&tab=disemak" class="btn btn-light btn-sm fw-bold px-3 py-2 rounded-3" style="color: #0f766e;">
            <i class="bi bi-check2-all me-1"></i> Menunggu Kelulusan (<?= $statMenungguKelulusan ?>)
        </a>
    </div>

    <div class="rk-stats">
        <div class="rk-stat-card">
            <div class="rk-stat-icon" style="background: #dcfce7; color: #15803d;">
                <i class="bi bi-patch-check-fill"></i>
            </div>
            <div>
                <div class="rk-stat-num"><?= $statDiluluskanSaya ?></div>
                <div class="rk-stat-lbl">Diluluskan Oleh Saya</div>
            </div>
        </div>

        <div class="rk-stat-card">
            <div class="rk-stat-icon" style="background: #e0f2fe; color: #0369a1;">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            <div>
                <div class="rk-stat-num"><?= $statSemuaDiluluskan ?></div>
                <div class="rk-stat-lbl">Jumlah Semua Kelulusan</div>
            </div>
        </div>

        <div class="rk-stat-card">
            <div class="rk-stat-icon" style="background: #eef2ff; color: #4338ca;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div>
                <div class="rk-stat-num"><?= $statMenungguKelulusan ?></div>
                <div class="rk-stat-lbl">Telah Disemak (Menunggu Kelulusan)</div>
            </div>
        </div>

        <div class="rk-stat-card">
            <div class="rk-stat-icon" style="background: #f3e8ff; color: #7c3aed;">
                <i class="bi bi-arrow-left-right"></i>
            </div>
            <div>
                <div class="rk-stat-num"><?= $statJualSemula ?></div>
                <div class="rk-stat-lbl">Jual Beli Tapak Diluluskan</div>
            </div>
        </div>
    </div>

    <div class="rk-panel">
        <div class="rk-tabs">
            <a href="dashboard.php?page=rekod_kelulusan&scope=saya" class="rk-tab <?= $scope !== 'semua' ? 'active' : '' ?>">
                <i class="bi bi-person-check-fill"></i> Diluluskan Oleh Saya (<?= $statDiluluskanSaya ?>)
            </a>
            <a href="dashboard.php?page=rekod_kelulusan&scope=semua" class="rk-tab <?= $scope === 'semua' ? 'active' : '' ?>">
                <i class="bi bi-collection-fill"></i> Semua Rekod Kelulusan (<?= $statSemuaDiluluskan ?>)
            </a>
        </div>

        <form method="GET" action="dashboard.php" class="rk-filter-bar">
            <input type="hidden" name="page" value="rekod_kelulusan">
            <input type="hidden" name="scope" value="<?= htmlspecialchars($scope) ?>">

            <input type="text" name="carian" value="<?= htmlspecialchars($carian) ?>" placeholder="Cari nama, No. KP, rujukan, lokasi..." style="flex: 1; min-width: 220px;">

            <select name="tahun" onchange="this.form.submit()">
                <option value="">-- Semua Tahun --</option>
                <?php foreach ($senaraiTahun as $thn): ?>
                    <option value="<?= htmlspecialchars($thn) ?>" <?= $filterTahun === (string)$thn ? 'selected' : '' ?>>
                        Tahun <?= htmlspecialchars($thn) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="lokasi" onchange="this.form.submit()">
                <option value="">-- Semua Lokasi --</option>
                <?php foreach ($senaraiLokasi as $lok): ?>
                    <option value="<?= htmlspecialchars($lok) ?>" <?= $filterLokasi === $lok ? 'selected' : '' ?>>
                        <?= htmlspecialchars($lok) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="jenis" onchange="this.form.submit()">
                <option value="">-- Semua Jenis --</option>
                <option value="biasa" <?= $filterJenis === 'biasa' ? 'selected' : '' ?>>Permohonan Biasa</option>
                <option value="jual_semula" <?= $filterJenis === 'jual_semula' ? 'selected' : '' ?>>Jual Beli Tapak (Dijual Semula)</option>
            </select>

            <button type="submit" class="btn btn-sm btn-success px-3 fw-semibold">
                <i class="bi bi-search me-1"></i> Cari
            </button>
            <?php if ($carian !== '' || $filterTahun !== '' || $filterLokasi !== '' || $filterJenis !== ''): ?>
                <a href="dashboard.php?page=rekod_kelulusan&scope=<?= urlencode($scope) ?>" class="btn btn-sm btn-light border px-2">Set Semula</a>
            <?php endif; ?>
        </form>

        <div class="rk-table-wrap">
            <table class="rk-table">
                <thead>
                    <tr>
                        <th style="width: 48px; text-align: center;">Bil.</th>
                        <th>No. Rujukan</th>
                        <th>Pemohon</th>
                        <th>Lokasi &amp; Petak</th>
                        <th>Disemak Oleh (Staf)</th>
                        <th>Diluluskan Oleh</th>
                        <th style="text-align: center;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recordsPage)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                <?php if ($scope !== 'semua'): ?>
                                    Tiada rekod permohonan yang diluluskan oleh anda ditemui.
                                <?php else: ?>
                                    Tiada rekod kelulusan ditemui.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recordsPage as $i => $rec): ?>
                            <?php
                            $isJualSemula = (strpos((string)($rec['username'] ?? ''), 'jual_semula_') === 0 || !empty($rec['asal_id']));
                            $resitJs = !empty($rec['asal_no_resit']) ? $rec['asal_no_resit'] : ($rec['no_resit_pelbagai'] ?? '');
                            $petakJs = !empty($rec['asal_no_undi']) ? $rec['asal_no_undi'] : ($rec['no_undi'] ?? '');
                            ?>
                            <tr>
                                <td style="text-align: center; color: #64748b; font-weight: 600;"><?= $rkOffset + $i + 1 ?></td>
                                <td>
                                    <div style="font-weight: 700; color: #0f766e;"><?= htmlspecialchars($rec['no_rujukan'] ?: ('#' . $rec['id'])) ?></div>
                                    <div style="font-size: 11.5px; color: #64748b;">Tahun <?= htmlspecialchars($rec['tahun_bazar'] ?: '-') ?></div>
                                    <div style="margin-top: 4px;">
                                        <?php if ($isJualSemula): ?>
                                            <span style="display:inline-flex; align-items:center; gap:4px; background:#f3e8ff; color:#6d28d9; border:1px solid #d8b4fe; font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px;">
                                                <i class="bi bi-arrow-left-right"></i> Jual Beli Tapak
                                            </span>
                                            <?php if ($petakJs !== '' || $resitJs !== ''): ?>
                                                <div style="font-size: 11px; color: #6d28d9; margin-top: 2px;">
                                                    <?= $petakJs !== '' ? 'Petak: ' . htmlspecialchars($petakJs) : '' ?>
                                                    <?= ($petakJs !== '' && $resitJs !== '') ? ' &bull; ' : '' ?>
                                                    <?= $resitJs !== '' ? 'Resit: ' . htmlspecialchars($resitJs) : '' ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($rec['asal_nama'])): ?>
                                                <div style="font-size: 11px; color: #64748b; margin-top: 1px;">
                                                    Asal: <?= htmlspecialchars($rec['asal_nama']) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="display:inline-flex; align-items:center; gap:4px; background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; font-size:11px; font-weight:600; padding:2px 8px; border-radius:999px;">
                                                <i class="bi bi-file-earmark-text"></i> Permohonan Biasa
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 700; color: #0f172a;"><?= htmlspecialchars($rec['nama_penuh']) ?></div>
                                    <div style="font-size: 11.5px; color: #64748b;">
                                        IC: <?= htmlspecialchars($rec['no_kp'] ?: '-') ?> &bull; <?= htmlspecialchars($rec['no_telefon'] ?: '-') ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #1e293b;"><?= htmlspecialchars($rec['lokasi_bazar']) ?></div>
                                    <div style="font-size: 11.5px; color: #64748b;">
                                        <?= htmlspecialchars($rec['pilihan_petak'] ?: '1 Petak') ?> &bull; <?= htmlspecialchars($rec['kategori_jualan'] ?: '-') ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #334155;">
                                        <i class="bi bi-person-check text-primary me-1"></i><?= htmlspecialchars($rec['disemak_oleh'] ?: '-') ?>
                                    </div>
                                    <div style="font-size: 11.5px; color: #64748b;">
                                        <?= !empty($rec['tarikh_semakan']) ? date('d/m/Y h:i A', strtotime($rec['tarikh_semakan'])) : '-' ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="rk-badge-lulus">
                                        <i class="bi bi-patch-check-fill"></i>
                                        <?= htmlspecialchars($rec['diluluskan_oleh'] ?: ($rec['disemak_oleh'] ?: 'Ketua Jabatan')) ?>
                                    </span>
                                    <div style="font-size: 11.5px; color: #64748b; margin-top: 3px;">
                                        <?= !empty($rec['tarikh_diluluskan']) ? date('d/m/Y h:i A', strtotime($rec['tarikh_diluluskan'])) : (!empty($rec['tarikh_semakan']) ? date('d/m/Y h:i A', strtotime($rec['tarikh_semakan'])) : '-') ?>
                                    </div>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <a href="dashboard.php?page=semak&id=<?= (int)$rec['id'] ?>" class="rk-btn-view">
                                        <i class="bi bi-eye"></i> Lihat
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($rkTotal > 0): ?>
            <?php
            $rkPagBase = $_GET;
            $rkPagBase['page'] = 'rekod_kelulusan';
            $buildRkPagUrl = function($targetP) use ($rkPagBase) {
                $q = $rkPagBase;
                $q['p'] = $targetP;
                return 'dashboard.php?' . http_build_query($q);
            };
            ?>
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; padding:14px 20px; border-top:1px solid #e2e8f0; background:#f8fafc;">
                <div style="font-size:13px; color:#475569; font-weight:500;">
                    Menunjukkan <strong style="color:#0f172a;"><?= $rkShowStart ?></strong> hingga <strong style="color:#0f172a;"><?= $rkShowEnd ?></strong> daripada <strong style="color:#0f172a;"><?= $rkTotal ?></strong> rekod
                    <span style="color:#94a3b8; margin-left:6px;">(Halaman <?= $rkPage ?> / <?= $rkTotalPages ?>)</span>
                </div>

                <?php if ($rkTotalPages > 1): ?>
                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <?php if ($rkPage > 1): ?>
                            <a href="<?= htmlspecialchars($buildRkPagUrl($rkPage - 1)) ?>" style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;">
                                <i class="bi bi-chevron-left"></i> Sebelum
                            </a>
                        <?php else: ?>
                            <span style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #e2e8f0; background:#f1f5f9; color:#94a3b8; font-size:13px; font-weight:600; cursor:not-allowed;">
                                <i class="bi bi-chevron-left"></i> Sebelum
                            </span>
                        <?php endif; ?>

                        <?php
                        $rkWinStart = max(1, $rkPage - 2);
                        $rkWinEnd = min($rkTotalPages, $rkPage + 2);
                        if ($rkWinStart > 1): ?>
                            <a href="<?= htmlspecialchars($buildRkPagUrl(1)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;">1</a>
                            <?php if ($rkWinStart > 2): ?><span style="color:#94a3b8; padding:0 4px;">...</span><?php endif; ?>
                        <?php endif; ?>

                        <?php for ($rpg = $rkWinStart; $rpg <= $rkWinEnd; $rpg++): ?>
                            <?php if ($rpg === $rkPage): ?>
                                <span style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #0f766e; background:#0f766e; color:#ffffff; font-size:13px; font-weight:700;"><?= $rpg ?></span>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars($buildRkPagUrl($rpg)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;"><?= $rpg ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($rkWinEnd < $rkTotalPages): ?>
                            <?php if ($rkWinEnd < $rkTotalPages - 1): ?><span style="color:#94a3b8; padding:0 4px;">...</span><?php endif; ?>
                            <a href="<?= htmlspecialchars($buildRkPagUrl($rkTotalPages)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;"><?= $rkTotalPages ?></a>
                        <?php endif; ?>

                        <?php if ($rkPage < $rkTotalPages): ?>
                            <a href="<?= htmlspecialchars($buildRkPagUrl($rkPage + 1)) ?>" style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #0f766e; background:#0f766e; color:#ffffff; font-size:13px; font-weight:600; text-decoration:none;">
                                Seterusnya <i class="bi bi-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #e2e8f0; background:#f1f5f9; color:#94a3b8; font-size:13px; font-weight:600; cursor:not-allowed;">
                                Seterusnya <i class="bi bi-chevron-right"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
