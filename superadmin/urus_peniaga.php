<?php
/**
 * PENGURUSAN PENIAGA - SMART BAZAR@MUAR
 * Membolehkan Super Admin mengurus senarai peniaga dan meluluskan/memadamkan akaun
 * atas permohonan peniaga (Request Account Deletion).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../api/config.php';

// Semak kebenaran akses (Hanya Super Admin)
$currentRole = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
if ($currentRole !== 'Super Admin') {
    echo '<div class="alert alert-danger m-4">Akses tidak dibenarkan. Halaman ini hanya untuk Super Admin.</div>';
    return;
}

$successMsg = '';
$errorMsg = '';

// =========================================================
// TINDAKAN POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. PADAM AKAUN PENIAGA (LULUSKAN PADAM ATAU PADAM TERUS OLEH SUPER ADMIN)
    if ($action === 'padam_peniaga') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        $padamPermohonanSekali = isset($_POST['padam_permohonan_sekali']) && $_POST['padam_permohonan_sekali'] === '1';

        if ($idPeniaga > 0) {
            // Ambil info peniaga terlebih dahulu
            $stmtC = $conn->prepare("SELECT nama, email, username FROM peniaga WHERE id_peniaga = ? LIMIT 1");
            $stmtC->bind_param("i", $idPeniaga);
            $stmtC->execute();
            $resC = $stmtC->get_result();
            $pData = ($resC && $resC->num_rows > 0) ? $resC->fetch_assoc() : null;
            $stmtC->close();

            if ($pData) {
                // Padam rekod peniaga
                $stmtDel = $conn->prepare("DELETE FROM peniaga WHERE id_peniaga = ?");
                $stmtDel->bind_param("i", $idPeniaga);
                if ($stmtDel->execute()) {
                    // Jika diminta padam sekali data permohonan bazar
                    if ($padamPermohonanSekali) {
                        $stmtDelApp = $conn->prepare("DELETE FROM permohonan_bazar WHERE gmail = ? OR username = ?");
                        $stmtDelApp->bind_param("ss", $pData['email'], $pData['username']);
                        $stmtDelApp->execute();
                        $stmtDelApp->close();
                    }

                    $successMsg = "Akaun peniaga '<strong>" . htmlspecialchars($pData['nama']) . "</strong>' (" . htmlspecialchars($pData['email']) . ") telah berjaya dipadamkan secara kekal daripada sistem.";
                } else {
                    $errorMsg = "Gagal memadam akaun: " . $conn->error;
                }
                $stmtDel->close();
            } else {
                $errorMsg = "Akaun peniaga tidak dijumpai.";
            }
        }
    }

    // 2. TOLAK PERMOHONAN PADAM (KEKALKAN AKAUN AKTIF)
    elseif ($action === 'tolak_mohon_padam') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        if ($idPeniaga > 0) {
            $stmtUp = $conn->prepare("UPDATE peniaga SET mohon_padam = 0, tarikh_mohon_padam = NULL, sebab_padam = NULL, status_akaun = 'Aktif' WHERE id_peniaga = ?");
            $stmtUp->bind_param("i", $idPeniaga);
            if ($stmtUp->execute()) {
                $successMsg = "Permohonan padam akaun telah ditolak. Status akaun peniaga telah ditetapkan semula kepada Aktif.";
            } else {
                $errorMsg = "Ralat mengemaskini status: " . $conn->error;
            }
            $stmtUp->close();
        }
    }

    // 3. TUKAR STATUS AKAUN PENIAGA (AKTIF / DISEKAT)
    elseif ($action === 'tukar_status_peniaga') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        $statusBaru = ($_POST['status_akaun'] ?? '') === 'Disekat' ? 'Disekat' : 'Aktif';
        if ($idPeniaga > 0) {
            $stmtSt = $conn->prepare("UPDATE peniaga SET status_akaun = ? WHERE id_peniaga = ?");
            $stmtSt->bind_param("si", $statusBaru, $idPeniaga);
            if ($stmtSt->execute()) {
                $successMsg = "Status akaun peniaga telah ditukar kepada " . htmlspecialchars($statusBaru) . ".";
            }
            $stmtSt->close();
        }
    }
}

// =========================================================
// DATA & STATISTIK
// =========================================================

// Senarai permohonan padam akaun (Prioriti Tinggi)
$deletionRequests = [];
$resDel = $conn->query("
    SELECT id_peniaga, username, nama, no_kp, no_tel, email, google_picture, google_id, 
           mohon_padam, tarikh_mohon_padam, sebab_padam, status_akaun, tarikh_dicipta
    FROM peniaga
    WHERE mohon_padam = 1
    ORDER BY tarikh_mohon_padam DESC
");
if ($resDel) {
    while ($row = $resDel->fetch_assoc()) {
        $deletionRequests[] = $row;
    }
}

// Carian dan penapisan peniaga
$carian = trim($_GET['carian'] ?? '');
$filterStatus = trim($_GET['status_filter'] ?? '');

$sqlAll = "SELECT id_peniaga, username, nama, no_kp, no_tel, email, alamat, google_picture, google_id, 
                  mohon_padam, tarikh_mohon_padam, sebab_padam, status_akaun, tarikh_dicipta
           FROM peniaga WHERE 1=1";
$params = [];
$types = "";

if ($carian !== '') {
    $sqlAll .= " AND (nama LIKE ? OR username LIKE ? OR email LIKE ? OR no_tel LIKE ? OR no_kp LIKE ?)";
    $like = "%" . $carian . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sssss";
}

if ($filterStatus === 'Memohon Padam') {
    $sqlAll .= " AND mohon_padam = 1";
} elseif ($filterStatus === 'Disekat') {
    $sqlAll .= " AND status_akaun = 'Disekat'";
} elseif ($filterStatus === 'Aktif') {
    $sqlAll .= " AND (status_akaun = 'Aktif' OR status_akaun IS NULL) AND mohon_padam = 0";
}

$sqlAll .= " ORDER BY id_peniaga DESC";

$stmtAll = $conn->prepare($sqlAll);
if (!empty($params)) {
    $stmtAll->bind_param($types, ...$params);
}
$stmtAll->execute();
$allPeniaga = $stmtAll->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtAll->close();

// Statistik keseluruhan peniaga
$statTotal = (int)($conn->query("SELECT COUNT(*) AS c FROM peniaga")->fetch_assoc()['c'] ?? 0);
$statPendingDel = count($deletionRequests);
$statGoogle = (int)($conn->query("SELECT COUNT(*) AS c FROM peniaga WHERE google_id IS NOT NULL OR google_picture IS NOT NULL")->fetch_assoc()['c'] ?? 0);
$statActive = (int)($conn->query("SELECT COUNT(*) AS c FROM peniaga WHERE (status_akaun = 'Aktif' OR status_akaun IS NULL) AND (mohon_padam = 0 OR mohon_padam IS NULL)")->fetch_assoc()['c'] ?? 0);
?>

<style>
    .urus-peniaga-wrap {
        padding: 5px 0 35px;
    }

    .page-header-box {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    .page-header-box h2 {
        font-size: 24px;
        font-weight: 800;
        color: #164e47;
        margin: 0;
    }

    .page-header-box p {
        margin: 5px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }

    .stat-badge-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }

    .stat-card-custom {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 14px;
        padding: 16px 20px;
        display: flex;
        align-items: center;
        gap: 15px;
        box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
    }

    .stat-card-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        flex-shrink: 0;
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
        color: #164e47;
    }

    .stat-card-info span {
        font-size: 13px;
        color: #6b7d79;
        font-weight: 600;
    }

    .card-panel {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 14px;
        padding: 22px;
        margin-bottom: 25px;
        box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
    }

    .card-panel-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 18px;
        padding-bottom: 14px;
        border-bottom: 1px solid #edf2f1;
    }

    .card-panel-title {
        font-size: 17px;
        font-weight: 800;
        color: #164e47;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .user-avatar-circle {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        object-fit: cover;
        border: 1.5px solid #16866a;
        flex-shrink: 0;
    }

    .user-avatar-placeholder {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: #e6f4f2;
        color: #16866a;
        font-weight: 700;
        font-size: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .badge-google {
        font-size: 11px;
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
        padding: 2px 7px;
        border-radius: 4px;
        font-weight: 600;
    }

    .badge-google i {
        color: #ea4335;
    }
</style>

<div class="urus-peniaga-wrap">

    <!-- Header Box -->
    <div class="page-header-box">
        <div>
            <h2><i class="bi bi-shop me-2"></i> Pengurusan Peniaga &amp; Akaun</h2>
            <p>Urus senarai peniaga yang berdaftar dalam sistem SMART BAZAR@MUAR dan laksanakan tindakan pemadaman akaun atas permohonan peniaga.</p>
        </div>
    </div>

    <!-- Alert Mesej -->
    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?= $successMsg ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($errorMsg) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Statistik Ringkas -->
    <div class="stat-badge-grid">
        <div class="stat-card-custom">
            <div class="stat-card-icon" style="background: #e6f4f2; color: #16866a;">
                <i class="bi bi-people-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= number_format($statTotal) ?></h4>
                <span>Jumlah Peniaga</span>
            </div>
        </div>

        <div class="stat-card-custom" style="<?= $statPendingDel > 0 ? 'border: 2px solid #ef4444; background: #fff5f5;' : '' ?>">
            <div class="stat-card-icon" style="background: #fee2e2; color: #dc2626;">
                <i class="bi bi-trash3-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="<?= $statPendingDel > 0 ? 'color: #dc2626;' : '' ?>"><?= number_format($statPendingDel) ?></h4>
                <span>Permohonan Padam Akaun</span>
            </div>
        </div>

        <div class="stat-card-custom">
            <div class="stat-card-icon" style="background: #e0f2fe; color: #0284c7;">
                <i class="bi bi-google"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= number_format($statGoogle) ?></h4>
                <span>Peniaga Akaun Google</span>
            </div>
        </div>

        <div class="stat-card-custom">
            <div class="stat-card-icon" style="background: #f0fdf4; color: #16a34a;">
                <i class="bi bi-shield-check"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= number_format($statActive) ?></h4>
                <span>Peniaga Aktif</span>
            </div>
        </div>
    </div>

    <!-- =====================================================
         1. PERMOHONAN PADAM AKAUN (REQUEST ACCOUNT DELETION)
    ====================================================== -->
    <div class="card-panel" style="<?= $statPendingDel > 0 ? 'border-left: 4px solid #dc2626;' : 'border-left: 4px solid #16866a;' ?>">
        <div class="card-panel-header">
            <div>
                <h3 class="card-panel-title">
                    <i class="bi bi-exclamation-octagon-fill text-danger"></i>
                    Permohonan Padam Akaun (Request Account Deletion)
                </h3>
                <span class="text-muted small">Peniaga yang menghantar permohonan untuk memadamkan akaun mereka daripada sistem.</span>
            </div>
            <?php if ($statPendingDel > 0): ?>
                <span class="badge bg-danger rounded-pill px-3 py-2 fw-bold" style="font-size: 13px;">
                    <i class="bi bi-bell-fill me-1"></i> <?= $statPendingDel ?> Permintaan Menunggu Tindakan
                </span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary px-3 py-2">
                    <i class="bi bi-check2-all me-1"></i> Tiada Permintaan Tertunggak
                </span>
            <?php endif; ?>
        </div>

        <?php if (empty($deletionRequests)): ?>
            <div class="text-center py-4 text-muted">
                <i class="bi bi-shield-check text-success" style="font-size: 40px; display: block; margin-bottom: 8px;"></i>
                <div class="fw-semibold">Tiada permohonan padam akaun daripada peniaga pada masa ini.</div>
                <small>Semua akaun peniaga berada dalam keadaan baik.</small>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 13.5px;">
                    <thead class="table-danger text-dark">
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th>Peniaga</th>
                            <th>Maklumat Hubungan</th>
                            <th style="width: 150px;">Tarikh Mohon</th>
                            <th>Sebab Permohonan Padam</th>
                            <th style="width: 190px; text-align: center;">Tindakan Super Admin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deletionRequests as $idx => $dRow): ?>
                            <tr>
                                <td class="text-center fw-bold"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if (!empty($dRow['google_picture'])): ?>
                                            <img src="<?= htmlspecialchars($dRow['google_picture']) ?>" alt="Avatar" class="user-avatar-circle" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                            <div class="user-avatar-placeholder" style="display:none;"><?= strtoupper(substr($dRow['nama'], 0, 1)) ?></div>
                                        <?php else: ?>
                                            <div class="user-avatar-placeholder"><?= strtoupper(substr($dRow['nama'], 0, 1)) ?></div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($dRow['nama']) ?></div>
                                            <small class="text-muted">Username: <?= htmlspecialchars($dRow['username']) ?></small>
                                            <?php if (!empty($dRow['google_id']) || !empty($dRow['google_picture'])): ?>
                                                <div class="mt-1"><span class="badge-google"><i class="bi bi-google me-1"></i> Google</span></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div><i class="bi bi-envelope text-secondary me-1"></i> <?= htmlspecialchars($dRow['email']) ?></div>
                                    <div class="mt-1"><i class="bi bi-telephone text-secondary me-1"></i> <?= htmlspecialchars($dRow['no_tel'] ?: '-') ?></div>
                                    <div class="mt-1"><i class="bi bi-card-text text-secondary me-1"></i> No. KP: <?= htmlspecialchars($dRow['no_kp'] ?: '-') ?></div>
                                </td>
                                <td>
                                    <i class="bi bi-calendar-event me-1 text-danger"></i>
                                    <?= !empty($dRow['tarikh_mohon_padam']) ? date('d/m/Y h:i A', strtotime($dRow['tarikh_mohon_padam'])) : '-' ?>
                                </td>
                                <td>
                                    <div class="p-2 rounded bg-light border text-danger fw-medium" style="font-size: 13px;">
                                        <i class="bi bi-chat-quote me-1"></i>
                                        <?= !empty($dRow['sebab_padam']) ? htmlspecialchars($dRow['sebab_padam']) : '<em class="text-muted">Tiada sebab dinyatakan oleh pemohon.</em>' ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-column gap-1">
                                        <!-- Butang Padam Akaun Peniaga -->
                                        <button type="button" class="btn btn-sm btn-danger fw-bold py-1 px-2"
                                            onclick="openDeleteModal(<?= htmlspecialchars(json_encode($dRow)) ?>)">
                                            <i class="bi bi-trash3-fill me-1"></i> Padam Akaun
                                        </button>

                                        <!-- Butang Tolak Permohonan -->
                                        <form method="POST" onsubmit="return confirm('Adakah anda pasti mahu menolak permohonan padam akaun bagi peniaga <?= petak_h($dRow['nama']) ?>? Akaun akan kekal Aktif.');">
                                            <input type="hidden" name="action" value="tolak_mohon_padam">
                                            <input type="hidden" name="id_peniaga" value="<?= (int)$dRow['id_peniaga'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100 py-1 px-2" style="font-size: 12px;">
                                                <i class="bi bi-x-circle me-1"></i> Tolak Permohonan
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- =====================================================
         2. SENARAI KESELURUHAN PENIAGA
    ====================================================== -->
    <div class="card-panel">
        <div class="card-panel-header">
            <div>
                <h3 class="card-panel-title">
                    <i class="bi bi-person-lines-fill text-success"></i>
                    Senarai Keseluruhan Peniaga Berdaftar
                </h3>
                <span class="text-muted small">Cari, semak dan urus maklumat profil semua peniaga bazar.</span>
            </div>
            <div>
                <span class="badge bg-success-subtle text-success px-3 py-2 fw-semibold">
                    Jumlah: <?= count($allPeniaga) ?> Rekod
                </span>
            </div>
        </div>

        <!-- Filter & Search Bar -->
        <form method="GET" action="dashboard.php" class="row g-2 align-items-center mb-3">
            <input type="hidden" name="page" value="urus_peniaga">

            <div class="col-md-5 col-sm-12">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" name="carian" class="form-control" placeholder="Cari nama, e-mel, no. telefon, no. KP, atau username..." value="<?= petak_h($carian) ?>">
                </div>
            </div>

            <div class="col-md-3 col-sm-6">
                <select name="status_filter" class="form-select form-select-sm">
                    <option value="">-- Semua Status --</option>
                    <option value="Aktif" <?= $filterStatus === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="Memohon Padam" <?= $filterStatus === 'Memohon Padam' ? 'selected' : '' ?>>Memohon Padam</option>
                    <option value="Disekat" <?= $filterStatus === 'Disekat' ? 'selected' : '' ?>>Disekat</option>
                </select>
            </div>

            <div class="col-md-2 col-sm-6">
                <button type="submit" class="btn btn-sm btn-success w-100">
                    <i class="bi bi-funnel me-1"></i> Tapis
                </button>
            </div>

            <?php if (!empty($carian) || !empty($filterStatus)): ?>
                <div class="col-md-2 col-sm-12">
                    <a href="dashboard.php?page=urus_peniaga" class="btn btn-sm btn-outline-secondary w-100">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </a>
                </div>
            <?php endif; ?>
        </form>

        <!-- Jadual Semua Peniaga -->
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 13.5px;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Peniaga</th>
                        <th>No. Kad Pengenalan</th>
                        <th>No. Telefon &amp; E-mel</th>
                        <th>Alamat</th>
                        <th style="width: 120px;">Status</th>
                        <th style="width: 120px;">Tarikh Daftar</th>
                        <th style="width: 120px; text-align: center;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allPeniaga)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">
                                <i class="bi bi-search fs-3 text-muted d-block mb-1"></i>
                                Tiada rekod peniaga dijumpai bagi carian yang dibuat.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allPeniaga as $i => $p): ?>
                            <tr>
                                <td class="text-center text-muted fw-bold"><?= $i + 1 ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if (!empty($p['google_picture'])): ?>
                                            <img src="<?= htmlspecialchars($p['google_picture']) ?>" alt="Avatar" class="user-avatar-circle" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                            <div class="user-avatar-placeholder" style="display:none;"><?= strtoupper(substr($p['nama'], 0, 1)) ?></div>
                                        <?php else: ?>
                                            <div class="user-avatar-placeholder"><?= strtoupper(substr($p['nama'], 0, 1)) ?></div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($p['nama']) ?></div>
                                            <small class="text-muted">Username: <?= htmlspecialchars($p['username']) ?></small>
                                            <?php if (!empty($p['google_id']) || !empty($p['google_picture'])): ?>
                                                <div class="mt-1"><span class="badge-google"><i class="bi bi-google me-1"></i> Google</span></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?= !empty($p['no_kp']) ? htmlspecialchars($p['no_kp']) : '<span class="text-muted">Belum Diisi</span>' ?>
                                </td>
                                <td>
                                    <div><i class="bi bi-telephone text-secondary me-1"></i> <?= htmlspecialchars($p['no_tel'] ?: '-') ?></div>
                                    <div class="mt-1"><i class="bi bi-envelope text-secondary me-1"></i> <?= htmlspecialchars($p['email']) ?></div>
                                </td>
                                <td style="max-width: 220px;">
                                    <?php if (!empty($p['alamat'])): ?>
                                        <div class="text-truncate" title="<?= htmlspecialchars($p['alamat']) ?>">
                                            <?= htmlspecialchars($p['alamat']) ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Belum Diisi</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['mohon_padam'])): ?>
                                        <span class="badge bg-danger">Memohon Padam</span>
                                    <?php elseif (($p['status_akaun'] ?? '') === 'Disekat'): ?>
                                        <span class="badge bg-dark">Disekat</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?= !empty($p['tarikh_dicipta']) ? date('d/m/Y', strtotime($p['tarikh_dicipta'])) : '-' ?>
                                    </small>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 12px; height: 26px; line-height: 24px;"
                                        title="Padam akaun peniaga ini secara kekal"
                                        onclick="openDeleteModal(<?= htmlspecialchars(json_encode($p)) ?>)">
                                        <i class="bi bi-trash3"></i> Padam
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- =====================================================
     MODAL PENGESAHAN PADAM AKAUN PENIAGA (SUPER ADMIN)
====================================================== -->
<div class="modal fade" id="modalConfirmDeletePeniaga" tabindex="-1" aria-labelledby="modalConfirmDeleteLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="modalConfirmDeleteLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Pengesahan Padam Akaun Peniaga
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="dashboard.php?page=urus_peniaga">
                <input type="hidden" name="action" value="padam_peniaga">
                <input type="hidden" name="id_peniaga" id="delete_modal_id">

                <div class="modal-body p-4">
                    <div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
                        <i class="bi bi-shield-exclamation fs-4 flex-shrink-0"></i>
                        <div>
                            Tindakan ini <strong>tidak boleh dikembalikan</strong>! Akaun peniaga akan dipadamkan daripada sistem secara kekal.
                        </div>
                    </div>

                    <div class="p-3 bg-light rounded border mb-3">
                        <div class="fw-bold text-dark fs-6" id="delete_modal_nama">-</div>
                        <div class="text-muted small mt-1" id="delete_modal_email">-</div>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="padam_permohonan_sekali" value="1" id="checkDelApp" checked>
                        <label class="form-check-label text-secondary small fw-semibold" for="checkDelApp">
                            Padam juga semua rekod permohonan petak bazar yang berkaitan dengan peniaga ini
                        </label>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-bold">
                        <i class="bi bi-trash3-fill me-1"></i> Ya, Padam Akaun Peniaga
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openDeleteModal(p) {
    document.getElementById('delete_modal_id').value = p.id_peniaga;
    document.getElementById('delete_modal_nama').innerText = p.nama + ' (@' + p.username + ')';
    document.getElementById('delete_modal_email').innerText = 'E-mel: ' + p.email + ' | No. Tel: ' + (p.no_tel || '-');
    var modal = new bootstrap.Modal(document.getElementById('modalConfirmDeletePeniaga'));
    modal.show();
}
</script>
