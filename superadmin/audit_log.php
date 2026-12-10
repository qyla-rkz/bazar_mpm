<?php
/**
 * MODUL LOG AUDIT SISTEM - SUPER ADMIN
 * SMART BAZAR@MUAR - Majlis Perbandaran Muar
 */

require_once __DIR__ . '/../api/config.php';

requireStaffRole(['Super Admin']);

$carian = trim($_GET['q'] ?? '');
$perananFilter = trim($_GET['peranan'] ?? '');
$tindakanFilter = trim($_GET['tindakan'] ?? '');
$tarikhFilter = trim($_GET['tarikh'] ?? '');
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 25;
$offset = ($pageNum - 1) * $perPage;

// Senarai pilihan tindakan & peranan unik
$tindakanList = [];
$tRes = @$conn->query("SELECT DISTINCT tindakan FROM audit_log WHERE tindakan IS NOT NULL AND tindakan != '' ORDER BY tindakan ASC");
if ($tRes) {
    while ($r = $tRes->fetch_assoc()) {
        $tindakanList[] = $r['tindakan'];
    }
}

$where = ['1=1'];
$params = [];
$types = '';

if ($carian !== '') {
    $like = '%' . $carian . '%';
    $where[] = "(user_identifier LIKE ? OR user_nama LIKE ? OR tindakan LIKE ? OR keterangan LIKE ? OR alamat_ip LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sssss';
}
if ($perananFilter !== '') {
    $where[] = "peranan = ?";
    $params[] = $perananFilter;
    $types .= 's';
}
if ($tindakanFilter !== '') {
    $where[] = "tindakan = ?";
    $params[] = $tindakanFilter;
    $types .= 's';
}
if ($tarikhFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarikhFilter)) {
    $where[] = "DATE(created_at) = ?";
    $params[] = $tarikhFilter;
    $types .= 's';
}

$whereSql = implode(' AND ', $where);

// Jumlah rekod
$totalRows = 0;
$cntStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM audit_log WHERE {$whereSql}");
if ($cntStmt) {
    if ($types !== '') {
        $cntStmt->bind_param($types, ...$params);
    }
    $cntStmt->execute();
    $cntRes = $cntStmt->get_result();
    if ($cntRes && $cRow = $cntRes->fetch_assoc()) {
        $totalRows = (int)$cRow['cnt'];
    }
    $cntStmt->close();
}

$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
    $offset = ($pageNum - 1) * $perPage;
}

// Ambil senarai log
$logs = [];
$sql = "SELECT id, user_id, user_identifier, user_nama, peranan, tindakan, sasaran_id, keterangan, alamat_ip, created_at
        FROM audit_log
        WHERE {$whereSql}
        ORDER BY created_at DESC, id DESC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $bindTypes = $types . 'ii';
    $bindParams = array_merge($params, [$perPage, $offset]);
    $stmt->bind_param($bindTypes, ...$bindParams);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && $row = $res->fetch_assoc()) {
        $logs[] = $row;
    }
    $stmt->close();
}

$baseQuery = 'dashboard.php?page=audit_log'
    . ($carian !== '' ? '&q=' . urlencode($carian) : '')
    . ($perananFilter !== '' ? '&peranan=' . urlencode($perananFilter) : '')
    . ($tindakanFilter !== '' ? '&tindakan=' . urlencode($tindakanFilter) : '')
    . ($tarikhFilter !== '' ? '&tarikh=' . urlencode($tarikhFilter) : '');
?>

<div class="py-2">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.35rem;">
                <i class="bi bi-shield-check text-success me-2"></i>Log Audit Sistem
            </h3>
            <p class="text-muted small mb-0">Rekod aktiviti keselamatan, log masuk, dan perubahan data dalam sistem SMART BAZAR@MUAR.</p>
        </div>
        <span class="badge bg-light text-dark border px-3 py-2 fw-semibold">
            Jumlah Rekod: <strong class="text-success"><?= number_format($totalRows) ?></strong>
        </span>
    </div>

    <!-- Penapis -->
    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-3">
            <form method="GET" action="dashboard.php" class="row g-2 align-items-end">
                <input type="hidden" name="page" value="audit_log">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Carian</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($carian, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nama, ID, IP, keterangan...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Peranan</label>
                    <select name="peranan" class="form-select form-select-sm">
                        <option value="">-- Semua --</option>
                        <?php foreach (['Super Admin', 'Ketua Jabatan', 'Staf', 'Peniaga', 'Tetamu'] as $pOpt): ?>
                            <option value="<?= htmlspecialchars($pOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $perananFilter === $pOpt ? 'selected' : '' ?>>
                                <?= htmlspecialchars($pOpt, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Tindakan</label>
                    <select name="tindakan" class="form-select form-select-sm">
                        <option value="">-- Semua Tindakan --</option>
                        <?php foreach ($tindakanList as $tOpt): ?>
                            <option value="<?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $tindakanFilter === $tOpt ? 'selected' : '' ?>>
                                <?= htmlspecialchars($tOpt, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Tarikh</label>
                    <input type="date" name="tarikh" class="form-control form-control-sm" value="<?= htmlspecialchars($tarikhFilter, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-success fw-semibold flex-grow-1">
                        <i class="bi bi-funnel me-1"></i>Tapis
                    </button>
                    <?php if ($carian !== '' || $perananFilter !== '' || $tindakanFilter !== '' || $tarikhFilter !== ''): ?>
                        <a href="dashboard.php?page=audit_log" class="btn btn-sm btn-outline-secondary" title="Set Semula">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Jadual Log -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.84rem;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 145px;">Tarikh &amp; Masa</th>
                        <th>Pengguna</th>
                        <th style="width: 110px;">Peranan</th>
                        <th style="width: 190px;">Tindakan</th>
                        <th>Keterangan</th>
                        <th style="width: 120px;">Alamat IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                Tiada rekod log audit dijumpai bagi tapisan ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <?php
                            $tindakan = (string)($log['tindakan'] ?? '');
                            $badgeClass = 'bg-secondary-subtle text-secondary';
                            if (stripos($tindakan, 'GAGAL') !== false || stripos($tindakan, 'PADAM') !== false || stripos($tindakan, 'TOLAK') !== false) {
                                $badgeClass = 'bg-danger-subtle text-danger';
                            } elseif (stripos($tindakan, 'BERJAYA') !== false || stripos($tindakan, 'LULUS') !== false || stripos($tindakan, 'REKOD') !== false) {
                                $badgeClass = 'bg-success-subtle text-success';
                            } elseif (stripos($tindakan, 'KEMASKINI') !== false || stripos($tindakan, 'UBAH') !== false) {
                                $badgeClass = 'bg-warning-subtle text-warning-emphasis';
                            }
                            ?>
                            <tr>
                                <td class="font-monospace text-nowrap small">
                                    <?= !empty($log['created_at']) ? date('d/m/Y H:i:s', strtotime($log['created_at'])) : '-' ?>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($log['user_nama'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($log['user_identifier'] ?? '-', ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($log['peranan'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> font-monospace" style="font-size: 0.74rem;">
                                        <?= htmlspecialchars($tindakan, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td class="text-secondary">
                                    <?= htmlspecialchars($log['keterangan'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="font-monospace small text-muted">
                                    <?= htmlspecialchars($log['alamat_ip'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="card-footer bg-white d-flex align-items-center justify-content-between py-2 px-3">
                <small class="text-muted">Halaman <?= $pageNum ?> daripada <?= $totalPages ?></small>
                <div class="btn-group btn-group-sm">
                    <?php if ($pageNum > 1): ?>
                        <a href="<?= $baseQuery ?>&p=<?= $pageNum - 1 ?>" class="btn btn-outline-secondary">&laquo; Sebelum</a>
                    <?php endif; ?>
                    <?php if ($pageNum < $totalPages): ?>
                        <a href="<?= $baseQuery ?>&p=<?= $pageNum + 1 ?>" class="btn btn-outline-secondary">Seterusnya &raquo;</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
