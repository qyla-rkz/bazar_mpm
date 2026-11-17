<?php
// peniaga/sejarah.php - Sejarah & Rekod Permohonan Peniaga MPM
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

// Ambil rekod permohonan peniaga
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

        .staff-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.85rem 5%;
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
            display: block !important;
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
                <div class="dropdown-divider my-1"></div>
                <a href="logout.php" class="dropdown-item text-danger" onclick="return confirm('Adakah anda pasti mahu log keluar?');">
                    <i class="bi bi-box-arrow-right me-2"></i> Log Keluar
                </a>
            </div>
        </div>
    </header>

    <div class="dashboard-container">
        <!-- Breadcrumbs -->
        <nav class="breadcrumb">
            <a href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Papan Pemuka</a>
            <span class="text-muted">/</span>
            <span class="text-secondary fw-semibold">Sejarah Permohonan</span>
        </nav>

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

        <!-- Main Table Card -->
        <div class="table-card">
            <?php if (empty($applications)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-inbox" style="font-size:3rem; opacity:0.5;"></i>
                    <p class="mt-3 mb-3 fw-semibold">Tiada permohonan ditemui untuk akaun ini.</p>
                    <a href="permohonan.php" class="btn btn-success px-4 py-2" style="border-radius:10px;">
                        <i class="bi bi-plus-circle me-1"></i> Hantar Permohonan Sekarang
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr style="font-size:0.85rem; text-transform:uppercase; letter-spacing:0.04em;">
                                <th style="width: 50px;">#</th>
                                <th>Tahun</th>
                                <th>Tempat Tapak (Lokasi)</th>
                                <th>Jenis Tapak / Kategori</th>
                                <th>Tarikh Hantar</th>
                                <th>Status</th>
                                <th style="min-width: 170px;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $idx => $app): ?>
                                <?php
                                $tahun = !empty($app['tahun_bazar']) ? $app['tahun_bazar'] : date('Y', strtotime($app['created_at']));
                                ?>
                                <tr>
                                    <td><span class="fw-bold text-muted"><?= $idx + 1 ?></span></td>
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
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($app['kategori_jualan']) ?></div>
                                        <?php if (!empty($app['jenis_kategori_jualan'])): ?>
                                            <div class="text-muted small text-truncate" style="max-width:220px;">
                                                <?= htmlspecialchars($app['jenis_kategori_jualan']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-size:0.88rem;"><?= date('d/m/Y', strtotime($app['created_at'])) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= date('h:i A', strtotime($app['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($app['status'] === 'Menunggu Semakan'): ?>
                                            <span class="badge-status badge-pending">Menunggu Semakan</span>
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
                                            <!-- Button Kemaskini Maklumat & Dokumen -->
                                            <a href="kemaskini.php?id=<?= $app['id'] ?>" class="btn-action-kemaskini" title="Kemaskini maklumat atau dokumen">
                                                <i class="bi bi-pencil-square"></i> Kemaskini
                                            </a>

                                            <!-- Button Lihat Dokumen (Modal) -->
                                            <button type="button" class="btn-action-doc"
                                                    onclick='openDocModal(<?= json_encode([
                                                        "id" => $app["id"],
                                                        "nama" => $app["nama_penuh"],
                                                        "lokasi" => $app["lokasi_bazar"],
                                                        "no_kp_pdf" => resolveDocUrl($app["no_kp_pdf"]),
                                                        "ssm_pdf" => resolveDocUrl($app["ssm_pdf"]),
                                                        "buku_suntikan_tifoid_pdf" => resolveDocUrl($app["buku_suntikan_tifoid_pdf"]),
                                                        "sijil_pengendali_makanan_pdf" => resolveDocUrl($app["sijil_pengendali_makanan_pdf"]),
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

        // Dokumen Modal Handler
        const docModal = new bootstrap.Modal(document.getElementById('docModal'));

        function openDocModal(data) {
            document.getElementById('docModalSubtitle').textContent = 'Permohonan #' + data.id + ' - ' + data.lokasi;
            const list = document.getElementById('docListGroup');
            list.innerHTML = '';

            const docs = [
                { name: 'Salinan Kad Pengenalan', url: data.no_kp_pdf, icon: 'bi-person-vcard' },
                { name: 'Sijil Pendaftaran Perniagaan (SSM)', url: data.ssm_pdf, icon: 'bi-building' },
                { name: 'Buku / Kad Suntikan Tifoid', url: data.buku_suntikan_tifoid_pdf, icon: 'bi-shield-plus' },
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
