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
} elseif ($userPeranan === 'Pentadbir' || $userPeranan === 'Admin' || $userPeranan === 'Pegawai') {
    $loginText = "Dashboard";
    $loginLink = "admin/dashboard.php";
} elseif ($userPeranan === 'Peniaga' || $isLoggedIn) {
    $loginText = "Papan Pemuka";
    $loginLink = "peniaga/dashboard.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login_peniaga.php";
}

/* =========================
   AMBIL KUOTA TAHUNAN LOKASI
========================= */

// Paparkan kuota bagi tahun bazar yang ingin dipaparkan
$tahunBazar = (int) date('Y');

$sql = "
    SELECT
        l.id,
        l.nama_lokasi,
        l.aktif,

        COALESCE(pt.jumlah_petak, 0) AS jumlah_petak,

        COALESCE(p.jumlah_diluluskan, 0) AS jumlah_diluluskan

    FROM lokasi_bazar l

    LEFT JOIN petak_tahunan pt
        ON pt.lokasi_id = l.id
        AND pt.tahun = ?

    LEFT JOIN (
        SELECT
            lokasi_id,
            COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE status = 'Diluluskan'
          AND tahun_bazar = ?
        GROUP BY lokasi_id
    ) p
        ON p.lokasi_id = l.id

    WHERE l.aktif = 1

    ORDER BY l.id ASC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die(htmlspecialchars(safeErrorMessage('Ralat pangkalan data. Sila cuba sebentar lagi.', mysqli_error($conn)), ENT_QUOTES, 'UTF-8'));
}

mysqli_stmt_bind_param(
    $stmt,
    "ii",
    $tahunBazar,
    $tahunBazar
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (!$result) {
    die('Ralat mendapatkan data lokasi.');
}
?>

<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>Lokasi Bazar | SMART BAZAR@MUAR</title>

    <meta name="description"
        content="SMART BAZAR@MUAR - Senarai Lokasi Petak Bazar Ramadan Majlis Perbandaran Muar.">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
            background: #ffffff;
            line-height: 1.6;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        img {
            max-width: 100%;
            display: block;
        }

        /* =========================
           LOKASI PAGE
        ========================= */

        .lokasi-page {
            padding: 140px 6% 80px;
            background: #f1f5f6;
            min-height: 100vh;
        }

        .lokasi-container {
            max-width: 1200px;
            margin: auto;
        }

        .lokasi-header {
            text-align: center;
            margin-bottom: 45px;
        }

        .lokasi-header h1 {
            margin: 0 0 12px;
            font-size: 34px;
            font-weight: 700;
            color: #263746;
        }

        .lokasi-header p {
            margin: 0;
            color: #66757d;
            font-size: 15px;
            line-height: 1.7;
        }

        .lokasi-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
        }

        .lokasi-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px 26px;
            border: 1px solid #e2e7e9;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.05);
            transition: 0.25s ease;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .lokasi-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.08);
        }

        .lokasi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .lokasi-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: #e7f5f3;
            color: #168c83;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-bottom: 0;
        }

        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.2px;
        }

        .badge-status.available {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .badge-status.limited {
            background: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .badge-status.full {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .lokasi-card h3 {
            margin: 0 0 16px;
            color: #263746;
            font-size: 18.5px;
            font-weight: 700;
            line-height: 1.35;
        }

        .lokasi-availability-box {
            padding-top: 15px;
            border-top: 1px solid #edf0f1;
        }

        .avail-main {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 8px;
            flex-wrap: wrap;
            gap: 6px;
        }

        .avail-label {
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
        }

        .avail-numbers {
            display: inline-flex;
            align-items: baseline;
            gap: 3px;
        }

        .avail-baki {
            font-size: 22px;
            font-weight: 800;
            line-height: 1;
        }

        .avail-baki.text-green {
            color: #0f766e;
        }

        .avail-baki.text-orange {
            color: #d97706;
        }

        .avail-baki.text-red {
            color: #dc2626;
        }

        .avail-slash {
            font-size: 15px;
            color: #94a3b8;
            font-weight: 500;
            margin: 0 1px;
        }

        .avail-total {
            font-size: 15px;
            color: #64748b;
            font-weight: 700;
        }

        .avail-unit {
            font-size: 12px;
            color: #64748b;
            font-weight: 500;
            margin-left: 2px;
        }

        .avail-progress-bar {
            width: 100%;
            height: 6px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-bottom: 8px;
        }

        .avail-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.4s ease;
        }

        .avail-fill.fill-green {
            background: #10b981;
        }

        .avail-fill.fill-orange {
            background: #f59e0b;
        }

        .avail-fill.fill-red {
            background: #ef4444;
        }

        .avail-subtext {
            font-size: 12px;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .avail-subtext i {
            font-size: 13px;
        }

        .empty-location {
            grid-column: 1 / -1;

            background: #ffffff;

            border-radius: 16px;

            padding: 50px 20px;

            text-align: center;

            color: #7b878d;

            border: 1px solid #e2e7e9;
        }

        @media (max-width: 800px) {

            .lokasi-grid {
                grid-template-columns: 1fr;
            }

            .lokasi-header h1 {
                font-size: 28px;
            }

        }

        @media (max-width: 600px) {

            .lokasi-page {
                padding: 120px 5% 60px;
            }

            .lokasi-card {
                padding: 22px;
            }

            .lokasi-card h3 {
                font-size: 18px;
            }

            .lokasi-info {
                align-items: flex-start;
            }

        }

        .breadcrumb-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px 20px;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 17px;
            flex-wrap: wrap;
        }

        .breadcrumb-title {
            font-size: 18px;
            font-weight: 600;
            color: #263238;
        }

        .breadcrumb a {
            color: #168c7a;
            text-decoration: none;
            font-weight: 500;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .breadcrumb>span:not(.breadcrumb-title):not(.current) {
            color: #999;
        }

        .breadcrumb .current {
            color: #555;
            font-weight: 500;
        }
    </style>

</head>

<body>

    <?php include 'header.php'; ?>



    <!-- =========================
         LOKASI SECTION
    ========================= -->

    <section class="lokasi-page" style="padding-top: 100px;">

        <div class="lokasi-container">

            <div class="lokasi-header">

                <h1>
                    Lokasi Bazar Ramadan
                </h1>

                <p>
                    Senarai lokasi bazar Ramadan yang disediakan oleh
                    Majlis Perbandaran Muar.
                </p>

            </div>


            <div class="lokasi-grid">

                <?php if (mysqli_num_rows($result) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): 
                        $jumlahPetak = (int) ($row['jumlah_petak'] ?? 0);
                        $jumlahDiluluskan = (int) ($row['jumlah_diluluskan'] ?? 0);
                        $bakiPetak = max(0, $jumlahPetak - $jumlahDiluluskan);
                        $peratusTinggal = $jumlahPetak > 0 ? round(($bakiPetak / $jumlahPetak) * 100) : 0;

                        if ($bakiPetak == 0) {
                            $statusClass = 'full';
                            $statusText = 'Penuh';
                            $statusIcon = 'bi-x-circle-fill';
                            $colorClass = 'text-red';
                            $fillClass = 'fill-red';
                        } elseif ($peratusTinggal <= 20) {
                            $statusClass = 'limited';
                            $statusText = 'Petak Terhad';
                            $statusIcon = 'bi-exclamation-circle-fill';
                            $colorClass = 'text-orange';
                            $fillClass = 'fill-orange';
                        } else {
                            $statusClass = 'available';
                            $statusText = 'Ada Kekosongan';
                            $statusIcon = 'bi-check-circle-fill';
                            $colorClass = 'text-green';
                            $fillClass = 'fill-green';
                        }
                    ?>

                        <div class="lokasi-card">

                            <div class="lokasi-top">
                                <div class="lokasi-icon">
                                    <i class="bi bi-geo-alt-fill"></i>
                                </div>
                                <span class="badge-status <?php echo $statusClass; ?>">
                                    <i class="bi <?php echo $statusIcon; ?>"></i>
                                    <?php echo $statusText; ?>
                                </span>
                            </div>

                            <h3>
                                <?php
                                echo htmlspecialchars($row['nama_lokasi']);
                                ?>
                            </h3>

                            <div class="lokasi-availability-box">

                                <div class="avail-main">
                                    <span class="avail-label">Kekosongan Tapak</span>
                                    <div class="avail-numbers">
                                        <span class="avail-baki <?php echo $colorClass; ?>">
                                            <?php echo $bakiPetak; ?>
                                        </span>
                                        <span class="avail-slash">/</span>
                                        <span class="avail-total" title="Jumlah Petak Disediakan MPM">
                                            <?php echo $jumlahPetak; ?>
                                        </span>
                                        <span class="avail-unit">petak</span>
                                    </div>
                                </div>

                                <div class="avail-progress-bar">
                                    <div class="avail-fill <?php echo $fillClass; ?>" style="width: <?php echo $peratusTinggal; ?>%;"></div>
                                </div>

                                <div class="avail-subtext">
                                    <?php if ($bakiPetak > 0): ?>
                                        <span><i class="bi bi-info-circle"></i> <strong><?php echo $bakiPetak; ?></strong> daripada <strong><?php echo $jumlahPetak; ?></strong> petak masih tinggal</span>
                                    <?php else: ?>
                                        <span class="text-danger"><i class="bi bi-x-circle"></i> Semua petak telah penuh diisi</span>
                                    <?php endif; ?>
                                </div>

                                <div class="mt-3 pt-2 border-top d-flex justify-content-end">
                                    <a href="peniaga/permohonan.php?lokasi_id=<?php echo (int)$row['id']; ?>" style="display:inline-flex; align-items:center; gap:5px; font-size:12.5px; font-weight:700; color:#00897b; text-decoration:none; padding:4px 12px; border:1px solid #00897b; border-radius:20px; transition:all 0.2s;">
                                        <i class="bi bi-pencil-square"></i> Mohon Tapak Ini &raquo;
                                    </a>
                                </div>

                            </div>

                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-location">

                        <i class="bi bi-info-circle"
                            style="font-size: 30px;"></i>

                        <p>
                            Tiada lokasi bazar tersedia buat masa ini.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>


    <?php include 'footer.php'; ?>

</body>

</html>