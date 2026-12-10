<?php
// maintenance.php - Laman Paparan Mod Penyelenggaraan Sistem Bazar Ramadan MPM
require_once __DIR__ . '/api/config.php';
if (!isMaintenanceMode($conn)) {
    header('Location: index.php');
    exit;
}

// Ambil maklumat tarikh & masa buka/tutup terkini daripada tetapan_permohonan
$tetapanInfo = null;
try {
    $qTet = $conn->query("SELECT tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, catatan FROM tetapan_permohonan ORDER BY tahun DESC LIMIT 1");
    if ($qTet && $qTet->num_rows > 0) {
        $tetapanInfo = $qTet->fetch_assoc();
    }
} catch (Throwable $e) {
    $tetapanInfo = null;
}

$tarikhBukaFmt = (!empty($tetapanInfo['tarikh_mula']))
    ? date('d/m/Y', strtotime($tetapanInfo['tarikh_mula'])) . (!empty($tetapanInfo['masa_mula']) ? ' • ' . date('h:i A', strtotime($tetapanInfo['masa_mula'])) : '')
    : '';
$tarikhTutupFmt = (!empty($tetapanInfo['tarikh_tutup']))
    ? date('d/m/Y', strtotime($tetapanInfo['tarikh_tutup'])) . (!empty($tetapanInfo['masa_tutup']) ? ' • ' . date('h:i A', strtotime($tetapanInfo['masa_tutup'])) : '')
    : '';
$catatanInfo = !empty($tetapanInfo['catatan'])
    ? $tetapanInfo['catatan']
    : (!empty($tetapanInfo['tahun']) ? 'Permohonan Bazar Ramadan ' . $tetapanInfo['tahun'] : '');
?>
<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mod Penyelenggaraan - SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
            color: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow-x: hidden;
        }

        .maint-card {
            background: rgba(30, 41, 59, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(16px);
            padding: 3rem 2.5rem;
            border-radius: 24px;
            max-width: 520px;
            width: 90%;
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }

        .maint-logo {
            width: 80px;
            height: auto;
            margin-bottom: 1.5rem;
        }

        .maint-badge {
            display: inline-block;
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
            border: 1px solid rgba(245, 158, 11, 0.4);
            padding: 0.35rem 1rem;
            border-radius: 9999px;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 1.25rem;
        }

        .maint-title {
            font-size: 1.75rem;
            font-weight: 800;
            margin-bottom: 0.75rem;
            color: #ffffff;
        }

        .maint-desc {
            font-size: 0.95rem;
            color: #94a3b8;
            line-height: 1.6;
            margin-bottom: 1.5rem;
        }

        .maint-schedule {
            background: rgba(15, 23, 42, 0.55);
            border: 1px solid rgba(148, 163, 184, 0.2);
            border-radius: 16px;
            padding: 1rem 1.25rem;
            margin-bottom: 1.75rem;
            text-align: left;
        }

        .maint-schedule-title {
            font-size: 0.82rem;
            font-weight: 700;
            color: #fbbf24;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 0.65rem;
            text-align: center;
        }

        .maint-schedule-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 0.45rem 0;
            font-size: 0.88rem;
            border-top: 1px solid rgba(148, 163, 184, 0.12);
        }

        .maint-schedule-row:first-of-type {
            border-top: none;
        }

        .maint-schedule-label {
            color: #94a3b8;
            font-weight: 500;
        }

        .maint-schedule-val {
            color: #f8fafc;
            font-weight: 700;
            text-align: right;
        }

        .maint-schedule-val.tutup {
            color: #fca5a5;
        }

        .btn-portal {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: #2563eb;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.9rem;
            padding: 0.75rem 1.75rem;
            border-radius: 12px;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn-portal:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
        }
    </style>
</head>

<body>
    <div class="maint-card">
        <img src="assets/images/logo.png" alt="MPM Logo" class="maint-logo" onerror="this.src='logo.png'">
        <div>
            <span class="maint-badge">Penyelenggaraan Sistem</span>
        </div>
        <h1 class="maint-title">Sistem Sedang Diselenggara</h1>
        <p class="maint-desc">
            SMART BAZAR@MUAR (Majlis Perbandaran Muar) kini sedang dinaik taraf untuk meningkatkan kualiti perkhidmatan. Sila cuba sebentar lagi.
        </p>
        <?php if ($tarikhBukaFmt !== '' || $tarikhTutupFmt !== ''): ?>
            <div class="maint-schedule">
                <?php if ($catatanInfo !== ''): ?>
                    <div class="maint-schedule-title"><?= htmlspecialchars($catatanInfo) ?></div>
                <?php endif; ?>
                <?php if ($tarikhBukaFmt !== ''): ?>
                    <div class="maint-schedule-row">
                        <span class="maint-schedule-label">Tarikh &amp; Masa Buka</span>
                        <span class="maint-schedule-val"><?= htmlspecialchars($tarikhBukaFmt) ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($tarikhTutupFmt !== ''): ?>
                    <div class="maint-schedule-row">
                        <span class="maint-schedule-label">Tarikh &amp; Masa Tutup</span>
                        <span class="maint-schedule-val tutup"><?= htmlspecialchars($tarikhTutupFmt) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <a href="login_administrator.php" class="btn-portal">Log Masuk Staf</a>
    </div>
</body>

</html>

