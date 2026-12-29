<?php
// peniaga/notifikasi.php - Peti Masuk Notifikasi Sistem Peniaga
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requirePeniagaAuth('../login_peniaga.php');
enforceSessionTimeout(330, '../login_peniaga.php?timeout=1');

$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);
$userEmail = trim((string)($_SESSION['user_emel'] ?? ''));
$userUsername = trim((string)($_SESSION['peniaga_username'] ?? ''));

if ($conn instanceof mysqli && ($peniagaId > 0 || $userEmail !== '')) {
    $pStmt = $conn->prepare("SELECT id_peniaga, email, username FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
    if ($pStmt) {
        $pStmt->bind_param("is", $peniagaId, $userEmail);
        $pStmt->execute();
        if ($pRow = $pStmt->get_result()->fetch_assoc()) {
            if ($peniagaId <= 0 && !empty($pRow['id_peniaga'])) $peniagaId = (int)$pRow['id_peniaga'];
            if ($userEmail === '' && !empty($pRow['email'])) $userEmail = trim((string)$pRow['email']);
            if ($userUsername === '' && !empty($pRow['username'])) $userUsername = trim((string)$pRow['username']);
        }
        $pStmt->close();
    }
}

// CSRF token
if (empty($_SESSION['notif_csrf'])) {
    $_SESSION['notif_csrf'] = bin2hex(random_bytes(24));
}

// Tindakan POST (tanda semua dibaca)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    $tok = (string)($_POST['csrf_token'] ?? '');
    if (hash_equals($_SESSION['notif_csrf'], $tok)) {
        $upAll = $conn->prepare("
            UPDATE notifikasi_peniaga
            SET dibaca = 1, tarikh_dibaca = NOW()
            WHERE dibaca = 0
              AND (
                  (? > 0 AND peniaga_id = ?)
                  OR (? != '' AND email = ?)
                  OR (? != '' AND username = ?)
              )
        ");
        if ($upAll) {
            $upAll->bind_param("iissss", $peniagaId, $peniagaId, $userEmail, $userEmail, $userUsername, $userUsername);
            $upAll->execute();
            $upAll->close();
        }
    }
    header('Location: notifikasi.php' . (!empty($_GET['filter']) ? '?filter=' . urlencode((string)$_GET['filter']) : ''));
    exit;
}

$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$onlyUnread = ($filter === 'unread');
$selectedId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Jika ada ?id=, tandakan sebagai dibaca terus
if ($selectedId > 0) {
    $upOne = $conn->prepare("
        UPDATE notifikasi_peniaga
        SET dibaca = 1, tarikh_dibaca = NOW()
        WHERE id = ?
          AND dibaca = 0
          AND (
              (? > 0 AND peniaga_id = ?)
              OR (? != '' AND email = ?)
              OR (? != '' AND username = ?)
          )
    ");
    if ($upOne) {
        $upOne->bind_param("iiissss", $selectedId, $peniagaId, $peniagaId, $userEmail, $userEmail, $userUsername, $userUsername);
        $upOne->execute();
        $upOne->close();
    }
}

$unreadCount = getPeniagaUnreadNotificationCount($conn, $peniagaId, $userEmail, $userUsername);
$notifications = getPeniagaNotifications($conn, $peniagaId, $userEmail, $userUsername, 100, 0, $onlyUnread);

function notifJenisStyle(string $jenis): array {
    $j = strtolower(trim($jenis));
    if (strpos($j, 'lulus') !== false) return ['bg' => '#dcfce7', 'color' => '#15803d', 'icon' => 'bi-check-circle-fill', 'label' => 'Diluluskan'];
    if (strpos($j, 'tolak') !== false) return ['bg' => '#fee2e2', 'color' => '#b91c1c', 'icon' => 'bi-x-circle-fill', 'label' => 'Tidak Diluluskan'];
    if (strpos($j, 'perlu kemaskini') !== false) return ['bg' => '#fef3c7', 'color' => '#b45309', 'icon' => 'bi-exclamation-triangle-fill', 'label' => 'Perlu Kemas Kini'];
    if (strpos($j, 'peringatan') !== false) return ['bg' => '#fef3c7', 'color' => '#b45309', 'icon' => 'bi-megaphone-fill', 'label' => 'Peringatan Semakan'];
    if (strpos($j, 'undi') !== false) return ['bg' => '#d1fae5', 'color' => '#047857', 'icon' => 'bi-calendar2-event-fill', 'label' => 'Jemputan Pengundian'];
    if (strpos($j, 'disemak') !== false) return ['bg' => '#e0e7ff', 'color' => '#4338ca', 'icon' => 'bi-clipboard-check-fill', 'label' => 'Disemak'];
    if (strpos($j, 'dihantar') !== false) return ['bg' => '#dbeafe', 'color' => '#1d4ed8', 'icon' => 'bi-send-check-fill', 'label' => 'Permohonan Dihantar'];
    return ['bg' => '#ccfbf1', 'color' => '#0f766e', 'icon' => 'bi-info-circle-fill', 'label' => $jenis !== '' ? $jenis : 'Kemaskini'];
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi Sistem | SMART BAZAR@MUAR</title>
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
        .notif-page-wrap {
            max-width: 1020px;
            margin: 1.5rem auto 3rem;
            padding: 0 1.25rem;
        }
        .notif-hero {
            background: linear-gradient(135deg, #00897b 0%, #004d40 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 1.5rem 1.85rem;
            margin-bottom: 1.35rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            box-shadow: 0 8px 24px -4px rgba(0, 137, 123, 0.25);
        }
        .notif-hero h1 {
            font-size: 1.55rem;
            font-weight: 800;
            margin: 0 0 4px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .notif-hero p {
            margin: 0;
            font-size: 0.9rem;
            opacity: 0.92;
        }
        .notif-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 1rem;
        }
        .notif-filter-tabs {
            display: inline-flex;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            padding: 4px;
            gap: 4px;
        }
        .notif-filter-tab {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.84rem;
            font-weight: 700;
            color: #475569;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .notif-filter-tab.active {
            background: #00897b;
            color: #ffffff;
        }
        .notif-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            margin-bottom: 12px;
            overflow: hidden;
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }
        .notif-card:hover {
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
        }
        .notif-card.is-unread {
            border-left: 4px solid #00897b;
            background: #f0fdfa;
        }
        .notif-card-header {
            padding: 15px 18px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            cursor: pointer;
        }
        .notif-card-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .notif-card-main {
            flex: 1;
            min-width: 0;
        }
        .notif-card-title-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 4px;
        }
        .notif-card-title {
            font-size: 0.96rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
        }
        .notif-card-summary {
            font-size: 0.86rem;
            color: #475569;
            margin: 0 0 8px;
            line-height: 1.5;
        }
        .notif-card-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.76rem;
            color: #64748b;
        }
        .notif-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 9px;
            border-radius: 9999px;
            font-weight: 700;
            font-size: 0.72rem;
        }
        .notif-card-detail {
            display: none;
            padding: 18px 20px;
            border-top: 1px solid #e2e8f0;
            background: #ffffff;
        }
        .notif-card.is-open .notif-card-detail {
            display: block;
        }
        .notif-empty-box {
            background: #ffffff;
            border: 1.5px dashed #cbd5e1;
            border-radius: 16px;
            padding: 3rem 1.5rem;
            text-align: center;
            color: #64748b;
        }
        .notif-empty-box i {
            font-size: 2.6rem;
            color: #cbd5e1;
            margin-bottom: 10px;
            display: block;
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>

    <main class="notif-page-wrap">
        <div class="notif-hero">
            <div>
                <h1><i class="bi bi-bell-fill"></i> Notifikasi Sistem</h1>
                <p>Semua pemakluman automatik permohonan, kelulusan, kemas kini &amp; sesi pengundian turut direkodkan di sini selain dihantar ke e-mel anda.</p>
            </div>
            <?php if ($unreadCount > 0): ?>
                <form method="POST" action="notifikasi.php<?= $onlyUnread ? '?filter=unread' : '' ?>" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['notif_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="btn btn-light fw-bold px-3 py-2" style="border-radius:10px; font-size:0.85rem; color:#00695c;">
                        <i class="bi bi-check2-all me-1"></i> Tanda Semua Dibaca (<?= (int)$unreadCount ?>)
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="notif-toolbar">
            <div class="notif-filter-tabs">
                <a href="notifikasi.php" class="notif-filter-tab <?= !$onlyUnread ? 'active' : '' ?>">
                    Semua Notifikasi
                </a>
                <a href="notifikasi.php?filter=unread" class="notif-filter-tab <?= $onlyUnread ? 'active' : '' ?>">
                    Belum Dibaca <?= $unreadCount > 0 ? '(' . (int)$unreadCount . ')' : '' ?>
                </a>
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm fw-semibold" style="border-radius:9px;">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Papan Pemuka
            </a>
        </div>

        <?php if (empty($notifications)): ?>
            <div class="notif-empty-box">
                <i class="bi bi-bell-slash"></i>
                <h5 class="fw-bold text-dark mb-1"><?= $onlyUnread ? 'Tiada notifikasi belum dibaca' : 'Belum ada notifikasi' ?></h5>
                <p class="mb-0" style="font-size:0.88rem;">
                    Apabila pihak MPM menghantar e-mel automatik berkaitan permohonan atau pengundian anda, salinan notifikasi akan muncul secara automatik di sini.
                </p>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $n):
                $nid = (int)$n['id'];
                $st = notifJenisStyle((string)$n['jenis']);
                $isUnread = ((int)$n['dibaca'] === 0);
                $isOpen = ($selectedId === $nid);
            ?>
                <div class="notif-card <?= $isUnread ? 'is-unread' : '' ?> <?= $isOpen ? 'is-open' : '' ?>" id="notif-card-<?= $nid ?>">
                    <div class="notif-card-header" onclick="toggleNotifCard(<?= $nid ?>)">
                        <div class="notif-card-icon" style="background:<?= $st['bg'] ?>; color:<?= $st['color'] ?>;">
                            <i class="bi <?= $st['icon'] ?>"></i>
                        </div>
                        <div class="notif-card-main">
                            <div class="notif-card-title-row">
                                <h2 class="notif-card-title"><?= htmlspecialchars((string)$n['tajuk'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <span class="notif-pill" style="background:<?= $st['bg'] ?>; color:<?= $st['color'] ?>;">
                                    <?= htmlspecialchars($st['label'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <?php if (!empty($n['ringkasan'])): ?>
                                <p class="notif-card-summary"><?= htmlspecialchars((string)$n['ringkasan'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <div class="notif-card-meta">
                                <span><i class="bi bi-calendar3"></i> <?= !empty($n['created_at']) ? date('d/m/Y h:i A', strtotime($n['created_at'])) : '-' ?></span>
                                <?php if (!empty($n['no_rujukan'])): ?>
                                    <span><i class="bi bi-hash"></i> <?= htmlspecialchars((string)$n['no_rujukan'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($n['emel_dihantar'])): ?>
                                    <span class="notif-pill" style="background:#f1f5f9; color:#334155;">
                                        <i class="bi bi-envelope-check-fill text-success"></i> Dihantar ke e-mel
                                    </span>
                                <?php endif; ?>
                                <?php if ($isUnread): ?>
                                    <span class="notif-pill notif-baru-badge" style="background:#00897b; color:#ffffff;">Baharu</span>
                                <?php endif; ?>
                                <span class="ms-auto fw-semibold" style="color:#00897b;">
                                    <i class="bi bi-chevron-down"></i> Lihat butiran penuh
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="notif-card-detail">
                        <?php if (!empty($n['kandungan_html'])): ?>
                            <div><?= $n['kandungan_html'] ?></div>
                        <?php else: ?>
                            <p class="mb-0"><?= nl2br(htmlspecialchars((string)($n['ringkasan'] ?? ''), ENT_QUOTES, 'UTF-8')) ?></p>
                        <?php endif; ?>

                        <?php if (!empty($n['pautan'])): ?>
                            <div class="mt-3 pt-3 border-top d-flex justify-content-end">
                                <a href="<?= htmlspecialchars((string)$n['pautan'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm fw-bold text-white px-3 py-2" style="background:#00897b; border-radius:9px;">
                                    <?php if (strpos((string)$n['pautan'], 'kemaskini.php') !== false): ?>
                                        <i class="bi bi-pencil-square me-1"></i> Kemas Kini Permohonan
                                    <?php else: ?>
                                        <i class="bi bi-clock-history me-1"></i> Lihat Sejarah Permohonan
                                    <?php endif; ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <?php include 'footer.php'; ?>

    <script>
    async function toggleNotifCard(id) {
        const card = document.getElementById('notif-card-' + id);
        if (!card) return;
        const nowOpen = card.classList.toggle('is-open');

        if (nowOpen && card.classList.contains('is-unread')) {
            card.classList.remove('is-unread');
            const badgeBaru = card.querySelector('.notif-baru-badge');
            if (badgeBaru) badgeBaru.remove();

            try {
                const fd = new FormData();
                fd.append('action', 'mark_read');
                fd.append('id', String(id));
                const res = await fetch('../api/peniaga_notifikasi.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (data && data.ok) {
                    const navBadge = document.getElementById('peniagaNotifBadge');
                    if (navBadge) {
                        const n = parseInt(data.unread_count || 0, 10);
                        if (n > 0) {
                            navBadge.textContent = n > 99 ? '99+' : String(n);
                            navBadge.classList.remove('is-hidden');
                        } else {
                            navBadge.textContent = '0';
                            navBadge.classList.add('is-hidden');
                        }
                    }
                }
            } catch (e) {}
        }
    }
    </script>
</body>
</html>
