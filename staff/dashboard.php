<?php
// staff/dashboard.php - Papan Pemuka Pemohon / Staf Sistem Bazar Ramadan MPM
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk pemohon / staf
if (!isset($_SESSION['google_email']) && !isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$userEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');
$userName  = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? 'Pemohon');
$userPic   = $_SESSION['google_picture'] ?? '';

// Ambil rekod permohonan pemohon
$applications = [];
$totalApp = 0;
$pending = 0;
$needUpdate = 0;
$approved = 0;
$rejected = 0;

if (!empty($userEmail)) {
    $stmt = $conn->prepare("
        SELECT id, nama_penuh, lokasi_bazar, kategori_jualan, status, created_at
        FROM permohonan_bazar
        WHERE gmail = ?
        ORDER BY id DESC
    ");
    $stmt->bind_param("s", $userEmail);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $applications[] = $row;
        $totalApp++;
        if ($row['status'] === 'Menunggu Semakan') $pending++;
        elseif ($row['status'] === 'Perlu Kemaskini') $needUpdate++;
        elseif ($row['status'] === 'Diluluskan') $approved++;
        elseif ($row['status'] === 'Ditolak') $rejected++;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Papan Pemuka Pemohon | Sistem Bazar Ramadan MPM</title>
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
            padding: 1rem 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .staff-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #0f172a;
        }

        .staff-brand img {
            height: 48px;
            width: auto;
        }

        .staff-brand-text h2 {
            font-size: 1.15rem;
            font-weight: 800;
            margin: 0;
        }

        .staff-brand-text span {
            font-size: 0.78rem;
            color: #64748b;
        }

        .user-chip {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .user-chip img {
            width: 38px;
            height: 38px;
            border-radius: 50%;
        }

        .user-chip-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #00897b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1rem;
        }

        .dashboard-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }

        .welcome-card {
            background: linear-gradient(135deg, #00897b 0%, #004d40 100%);
            color: #ffffff;
            padding: 2rem 2.5rem;
            border-radius: 20px;
            box-shadow: 0 10px 25px -5px rgba(0, 137, 123, 0.3);
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.5rem;
        }

        .welcome-text h1 {
            font-size: 1.75rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }

        .welcome-text p {
            font-size: 0.95rem;
            opacity: 0.9;
            margin: 0;
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: #ffffff;
            padding: 1.5rem;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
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
            margin-bottom: 0.5rem;
        }

        .stat-card-val {
            font-size: 2rem;
            font-weight: 800;
            color: #0f172a;
        }

        .quick-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2.5rem;
        }

        .quick-card {
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            padding: 1.5rem;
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
        }

        .quick-title {
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: 0.2rem;
        }

        .quick-desc {
            font-size: 0.8rem;
            color: #64748b;
        }

        .table-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 1.75rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
        }

        .badge-status {
            padding: 0.4rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.78rem;
            font-weight: 700;
            display: inline-block;
        }

        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-update { background: #fee2e2; color: #b91c1c; }
        .badge-approved { background: #dcfce7; color: #15803d; }
        .badge-rejected { background: #f1f5f9; color: #475569; }
    </style>
</head>

<body>
    <!-- Navbar -->
    <header class="staff-navbar">
        <a href="dashboard.php" class="staff-brand">
            <img src="../assets/images/logo.png" alt="Logo" onerror="this.src='../logo.png'">
            <div class="staff-brand-text">
                <h2>Portal Pemohon Bazar MPM</h2>
                <span>Majlis Perbandaran Muar</span>
            </div>
        </a>
        <div class="user-chip">
            <?php if (!empty($userPic)): ?>
                <img src="<?= htmlspecialchars($userPic) ?>" alt="Avatar">
            <?php else: ?>
                <div class="user-chip-avatar"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
            <?php endif; ?>
            <div style="font-size:0.85rem; text-align:right;">
                <div style="font-weight:700;"><?= htmlspecialchars($userName) ?></div>
                <div style="color:#64748b; font-size:0.75rem;"><?= htmlspecialchars($userEmail) ?></div>
            </div>
            <a href="../logout.php" class="btn btn-outline-danger btn-sm ms-2" onclick="return confirm('Log keluar?');">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </header>

    <div class="dashboard-container">
        <!-- Welcome Banner -->
        <div class="welcome-card">
            <div class="welcome-text">
                <h1>Selamat Datang, <?= htmlspecialchars($userName) ?>!</h1>
                <p>Urus dan semak status permohonan petak Bazar Ramadan anda dengan mudah secara atas talian.</p>
            </div>
            <div>
                <a href="permohonan.php" class="btn btn-light fw-bold px-4 py-2" style="color:#004d40; border-radius:12px;">
                    <i class="bi bi-plus-circle me-1"></i> Mohon Petak Baharu
                </a>
            </div>
        </div>

        <!-- Stats -->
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
                <div class="stat-card-title">Perlu Kemaskini</div>
                <div class="stat-card-val" style="color:#dc2626;"><?= $needUpdate ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-title">Diluluskan</div>
                <div class="stat-card-val" style="color:#16a34a;"><?= $approved ?></div>
            </div>
        </div>

        <!-- Quick Access -->
        <h4 class="fw-bold mb-3">Tindakan Pantas</h4>
        <div class="quick-grid">
            <a href="permohonan.php" class="quick-card">
                <div class="quick-icon"><i class="bi bi-file-earmark-plus"></i></div>
                <div>
                    <div class="quick-title">Borang Permohonan</div>
                    <div class="quick-desc">Daftar petak bazar ramadan</div>
                </div>
            </a>
            <a href="kemaskini.php" class="quick-card">
                <div class="quick-icon" style="background:#fef2f2; color:#dc2626;"><i class="bi bi-pencil-square"></i></div>
                <div>
                    <div class="quick-title">Kemaskini Permohonan</div>
                    <div class="quick-desc">Muat naik dokumen pembetulan</div>
                </div>
            </a>
            <a href="syarat.php" class="quick-card">
                <div class="quick-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-info-circle"></i></div>
                <div>
                    <div class="quick-title">Syarat &amp; Kelayakan</div>
                    <div class="quick-desc">Garis panduan dan peraturan</div>
                </div>
            </a>
            <a href="../index.php" class="quick-card">
                <div class="quick-icon" style="background:#f3e8ff; color:#9333ea;"><i class="bi bi-house"></i></div>
                <div>
                    <div class="quick-title">Laman Utama</div>
                    <div class="quick-desc">Kembali ke portal utama MPM</div>
                </div>
            </a>
        </div>

        <!-- Table of Submissions -->
        <div class="table-card">
            <h4 class="fw-bold mb-3">Senarai Permohonan Anda</h4>
            <?php if (empty($applications)): ?>
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-inbox" style="font-size:2.5rem;"></i>
                    <p class="mt-2">Tiada permohonan ditemui untuk akaun ini.</p>
                    <a href="permohonan.php" class="btn btn-sm btn-outline-success">Hantar Permohonan Sekarang</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Nama Pemohon</th>
                                <th>Lokasi Bazar</th>
                                <th>Kategori</th>
                                <th>Tarikh Permohonan</th>
                                <th>Status</th>
                                <th>Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $idx => $app): ?>
                                <tr>
                                    <td><?= $idx + 1 ?></td>
                                    <td class="fw-bold"><?= htmlspecialchars($app['nama_penuh']) ?></td>
                                    <td><?= htmlspecialchars($app['lokasi_bazar']) ?></td>
                                    <td><?= htmlspecialchars($app['kategori_jualan']) ?></td>
                                    <td><?= date('d/m/Y H:i', strtotime($app['created_at'])) ?></td>
                                    <td>
                                        <?php if ($app['status'] === 'Menunggu Semakan'): ?>
                                            <span class="badge-status badge-pending">Menunggu Semakan</span>
                                        <?php elseif ($app['status'] === 'Perlu Kemaskini'): ?>
                                            <span class="badge-status badge-update">Perlu Kemaskini</span>
                                        <?php elseif ($app['status'] === 'Diluluskan'): ?>
                                            <span class="badge-status badge-approved">Diluluskan</span>
                                        <?php else: ?>
                                            <span class="badge-status badge-rejected"><?= htmlspecialchars($app['status']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($app['status'] === 'Perlu Kemaskini'): ?>
                                            <a href="kemaskini_detail.php?id=<?= $app['id'] ?>" class="btn btn-sm btn-danger">
                                                <i class="bi bi-pencil me-1"></i> Kemaskini
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size:0.85rem;">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>

