<?php
// maintenance.php - Laman Paparan Mod Penyelenggaraan Sistem Bazar Ramadan MPM
require_once __DIR__ . '/api/config.php';
if (!isMaintenanceMode($conn)) {
    header('Location: index.php');
    exit;
}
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
            margin-bottom: 2rem;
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
        <a href="login_administrator.php" class="btn-portal">Log Masuk Staf</a>
    </div>
</body>

</html>

