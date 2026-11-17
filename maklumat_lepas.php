<?php
require_once __DIR__ . '/api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
$userPeranan = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
if ($userPeranan === 'Super Admin') {
    $loginText = "Dashboard";
    $loginLink = "superadmin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($userPeranan === 'Pentadbir' || $userPeranan === 'Admin' || $userPeranan === 'Pegawai') {
    $loginText = "Dashboard";
    $loginLink = "admin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($userPeranan === 'Peniaga' || $isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "peniaga/dashboard.php";
    $permohonanLink = "peniaga/permohonan.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login_peniaga.php";
    $permohonanLink = "login_peniaga.php";
}

// Dapatkan maklumat aktif terkini untuk dikecualikan daripada senarai arkib
$latestActiveId = 0;
$latestQuery = $conn->query("
    SELECT id 
    FROM maklumat 
    WHERE status = 'Aktif' 
    ORDER BY tarikh_dicipta DESC 
    LIMIT 1
");
if ($latestQuery && $latestRow = $latestQuery->fetch_assoc()) {
    $latestActiveId = (int)$latestRow['id'];
}

// Ambil semua maklumat lepas (semua rekod selain daripada maklumat aktif terkini di landing page)
$sql = "
    SELECT * 
    FROM maklumat 
    WHERE id != ? 
    ORDER BY tarikh_dicipta DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $latestActiveId);
$stmt->execute();
$result = $stmt->get_result();

$bulan = [
    1 => 'JAN', 2 => 'FEB', 3 => 'MAC', 4 => 'APR',
    5 => 'MEI', 6 => 'JUN', 7 => 'JUL', 8 => 'OGOS',
    9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DIS'
];
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <title>Maklumat &amp; Hebahan Lepas | Bazar Ramadan MPM</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
            background: #f8faf9;
            min-height: 100vh;
        }

        .breadcrumb-container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 100px 20px 20px;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14.5px;
            flex-wrap: wrap;
        }

        .breadcrumb-title {
            font-weight: 700;
            color: #0f766e;
        }

        .breadcrumb a {
            color: #475569;
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb a:hover {
            color: #0f766e;
            text-decoration: underline;
        }

        .breadcrumb span.sep {
            color: #cbd5e1;
        }

        .breadcrumb span.current {
            color: #0f766e;
            font-weight: 600;
        }

        .page-content {
            max-width: 1100px;
            margin: 0 auto;
            padding: 10px 20px 80px;
        }

        .header-section {
            margin-bottom: 30px;
        }

        .section-label {
            display: inline-block;
            font-size: 12.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #0f766e;
            background: #e6f6f4;
            padding: 4px 12px;
            border-radius: 6px;
            margin-bottom: 10px;
        }

        .header-section h1 {
            font-size: 28px;
            font-weight: 800;
            color: #1e293b;
            margin-bottom: 8px;
        }

        .header-section p {
            color: #64748b;
            font-size: 15px;
            line-height: 1.6;
        }

        .archive-list {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .archive-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 26px 28px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .archive-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.07);
        }

        .archive-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .archive-date-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            color: #475569;
            font-size: 13px;
            font-weight: 700;
        }

        .archive-date-badge i {
            color: #0f766e;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-badge.expired {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .status-badge.inactive {
            background: #f1f5f9;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }

        .status-badge.active {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .archive-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 24px;
            align-items: start;
        }

        .archive-grid.no-poster {
            grid-template-columns: 1fr;
        }

        .archive-left h2 {
            font-size: 21px;
            font-weight: 800;
            color: #1e293b;
            line-height: 1.35;
            margin-bottom: 12px;
        }

        .archive-desc {
            color: #475569;
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 16px;
        }

        .archive-period {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            color: #475569;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .archive-meta {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 10px;
        }

        .archive-poster-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
        }

        .archive-poster-card a {
            display: block;
            text-decoration: none;
        }

        .archive-poster-card img {
            display: block;
            width: 100%;
            height: auto;
            max-height: 380px;
            object-fit: contain;
            margin: 0 auto;
        }

        .poster-zoom-hint {
            padding: 6px 10px;
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            text-align: center;
            background: #ffffff;
            border-top: 1px solid #e2e8f0;
        }

        .poster-zoom-hint i {
            color: #0f766e;
            margin-right: 4px;
        }

        .empty-archive {
            text-align: center;
            padding: 60px 20px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            color: #64748b;
        }

        .empty-archive i {
            font-size: 48px;
            color: #cbd5e1;
            margin-bottom: 14px;
            display: block;
        }

        .empty-archive h3 {
            font-size: 18px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }

        .bottom-actions {
            margin-top: 36px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #ffffff;
            border: 1.5px solid #0f766e;
            color: #0f766e;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn-back:hover {
            background: #0f766e;
            color: #ffffff;
            transform: translateX(-3px);
        }

        @media (max-width: 900px) {
            .archive-grid {
                grid-template-columns: 1fr;
            }

            .breadcrumb-container {
                padding-top: 90px;
            }
        }
    </style>
</head>
<body>

    <?php include 'header.php'; ?>

    <div class="breadcrumb-container">
        <div class="breadcrumb">
            <span class="breadcrumb-title">Bazar Ramadan MPM</span>
            <span class="sep">/</span>
            <a href="index.php">Halaman Utama</a>
            <span class="sep">/</span>
            <a href="index.php#pengumuman">Maklumat Terkini</a>
            <span class="sep">/</span>
            <span class="current">Arkib Maklumat Lepas</span>
        </div>
    </div>

    <main class="page-content">

        <div class="header-section">
            <span class="section-label">Arkib Maklumat</span>
            <h1>Maklumat &amp; Hebahan Lepas</h1>
            <p>Senarai maklumat dan hebahan permohonan Bazar Ramadan yang pernah diterbitkan sebelum ini oleh Majlis Perbandaran Muar.</p>
        </div>

        <?php if ($result && $result->num_rows > 0): ?>

            <div class="archive-list">

                <?php while ($maklumat = $result->fetch_assoc()): 
                    $tarikhMula = new DateTime($maklumat['tarikh_mula']);
                    $tarikhTutup = new DateTime($maklumat['tarikh_tutup']);
                    $tutupDateTime = $maklumat['tarikh_tutup'] . ' ' . $maklumat['masa_tutup'];
                    $isExpired = (strtotime($tutupDateTime) < time());
                ?>

                    <article class="archive-card">

                        <div class="archive-header">

                            <div class="archive-date-badge">
                                <i class="bi bi-calendar3"></i>
                                Diterbitkan: <?php echo date('d/m/Y', strtotime($maklumat['tarikh_dicipta'])); ?>
                            </div>

                            <?php if ($isExpired): ?>
                                <span class="status-badge expired">
                                    <i class="bi bi-clock-history"></i> Tempoh Tamat
                                </span>
                            <?php elseif ($maklumat['status'] === 'Tidak Aktif'): ?>
                                <span class="status-badge inactive">
                                    <i class="bi bi-archive-fill"></i> Arkib
                                </span>
                            <?php else: ?>
                                <span class="status-badge active">
                                    <i class="bi bi-check-circle-fill"></i> Aktif
                                </span>
                            <?php endif; ?>

                        </div>

                        <div class="archive-grid <?php echo empty($maklumat['gambar']) ? 'no-poster' : ''; ?>">

                            <div class="archive-left">

                                <h2><?php echo htmlspecialchars($maklumat['tajuk']); ?></h2>

                                <div class="archive-period">
                                    <i class="bi bi-calendar-event"></i>
                                    Tempoh Permohonan:
                                    <strong><?php echo date('d/m/Y', strtotime($maklumat['tarikh_mula'])); ?></strong>
                                    -
                                    <strong><?php echo date('d/m/Y', strtotime($maklumat['tarikh_tutup'])); ?></strong>
                                </div>

                                <?php if (!empty($maklumat['keterangan'])): ?>
                                    <div class="archive-desc">
                                        <?php echo nl2br(htmlspecialchars($maklumat['keterangan'])); ?>
                                    </div>
                                <?php endif; ?>

                                <div class="archive-meta">
                                    <i class="bi bi-info-circle"></i> Sesi permohonan bagi hebahan ini telah selesai dan direkodkan sebagai arkib rujukan.
                                </div>

                            </div>

                            <?php if (!empty($maklumat['gambar'])): ?>
                                <div class="archive-right">
                                    <div class="archive-poster-card">
                                        <a href="uploads/maklumat/<?php echo htmlspecialchars($maklumat['gambar']); ?>" target="_blank" title="Klik untuk lihat gambar penuh">
                                            <img src="uploads/maklumat/<?php echo htmlspecialchars($maklumat['gambar']); ?>" alt="<?php echo htmlspecialchars($maklumat['tajuk']); ?>">
                                        </a>
                                        <div class="poster-zoom-hint">
                                            <i class="bi bi-zoom-in"></i> Klik gambar untuk saiz penuh
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                        </div>

                    </article>

                <?php endwhile; ?>

            </div>

        <?php else: ?>

            <div class="empty-archive">
                <i class="bi bi-folder2-open"></i>
                <h3>Tiada Maklumat Lepas</h3>
                <p>Belum ada rekod maklumat atau hebahan lepas yang diarkibkan buat masa ini.</p>
            </div>

        <?php endif; ?>

        <div class="bottom-actions">
            <a href="index.php#pengumuman" class="btn-back">
                <i class="bi bi-arrow-left"></i> Kembali ke Makluman Terkini
            </a>
            <a href="index.php" class="btn-back" style="border-color: #cbd5e1; color: #475569;">
                <i class="bi bi-house"></i> Halaman Utama
            </a>
        </div>

    </main>

    <?php include 'footer.php'; ?>

</body>
</html>
