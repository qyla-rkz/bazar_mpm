<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (empty($_SESSION['peniaga_id']) && empty($_SESSION['user_emel'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi tidak sah. Sila log masuk semula.']);
    exit;
}

$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);
$userEmail = trim((string)($_SESSION['user_emel'] ?? ''));
$userUsername = trim((string)($_SESSION['peniaga_username'] ?? ''));

// Pastikan maklumat peniaga (email & username) lengkap daripada pangkalan data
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

function formatMasaRelatifNotif(string $datetimeStr): string {
    $ts = strtotime($datetimeStr);
    if ($ts === false) return $datetimeStr;
    $diff = time() - $ts;
    if ($diff < 60) return 'Baru sebentar tadi';
    if ($diff < 3600) return floor($diff / 60) . ' minit lalu';
    if ($diff < 86400) return floor($diff / 3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff / 86400) . ' hari lalu';
    return date('d/m/Y h:i A', $ts);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string)($_REQUEST['action'] ?? 'list'));

if ($method === 'GET' && $action === 'list') {
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $onlyUnread = !empty($_GET['unread']);

    $items = getPeniagaNotifications($conn, $peniagaId, $userEmail, $userUsername, $limit, $offset, $onlyUnread);
    $unreadCount = getPeniagaUnreadNotificationCount($conn, $peniagaId, $userEmail, $userUsername);

    $formatted = [];
    foreach ($items as $it) {
        $formatted[] = [
            'id'            => (int)$it['id'],
            'permohonan_id' => $it['permohonan_id'] !== null ? (int)$it['permohonan_id'] : null,
            'no_rujukan'    => (string)($it['no_rujukan'] ?? ''),
            'jenis'         => (string)($it['jenis'] ?? 'Umum'),
            'tajuk'         => (string)($it['tajuk'] ?? ''),
            'ringkasan'     => (string)($it['ringkasan'] ?? ''),
            'pautan'        => (string)($it['pautan'] ?? ''),
            'emel_dihantar' => (int)($it['emel_dihantar'] ?? 0),
            'dibaca'        => (int)($it['dibaca'] ?? 0),
            'created_at'    => (string)($it['created_at'] ?? ''),
            'tarikh_papar'  => !empty($it['created_at']) ? date('d/m/Y h:i A', strtotime($it['created_at'])) : '-',
            'masa_relatif'  => !empty($it['created_at']) ? formatMasaRelatifNotif($it['created_at']) : '',
        ];
    }

    echo json_encode([
        'ok'           => true,
        'unread_count' => $unreadCount,
        'items'        => $formatted,
    ]);
    exit;
}

if ($method === 'GET' && $action === 'detail') {
    $notifId = (int)($_GET['id'] ?? 0);
    if ($notifId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'ID notifikasi tidak sah.']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT id, permohonan_id, no_rujukan, jenis, tajuk, ringkasan, kandungan_html, pautan, emel_dihantar, dibaca, created_at
        FROM notifikasi_peniaga
        WHERE id = ?
          AND (
              (? > 0 AND peniaga_id = ?)
              OR (? != '' AND email = ?)
              OR (? != '' AND username = ?)
          )
        LIMIT 1
    ");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Ralat pangkalan data.']);
        exit;
    }
    $stmt->bind_param("iiissss", $notifId, $peniagaId, $peniagaId, $userEmail, $userEmail, $userUsername, $userUsername);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Notifikasi tidak dijumpai.']);
        exit;
    }

    if ((int)$row['dibaca'] === 0) {
        $up = $conn->prepare("UPDATE notifikasi_peniaga SET dibaca = 1, tarikh_dibaca = NOW() WHERE id = ?");
        if ($up) {
            $up->bind_param("i", $notifId);
            $up->execute();
            $up->close();
        }
        $row['dibaca'] = 1;
    }

    $unreadCount = getPeniagaUnreadNotificationCount($conn, $peniagaId, $userEmail, $userUsername);

    echo json_encode([
        'ok'           => true,
        'unread_count' => $unreadCount,
        'item'         => [
            'id'             => (int)$row['id'],
            'permohonan_id'  => $row['permohonan_id'] !== null ? (int)$row['permohonan_id'] : null,
            'no_rujukan'     => (string)($row['no_rujukan'] ?? ''),
            'jenis'          => (string)($row['jenis'] ?? 'Umum'),
            'tajuk'          => (string)($row['tajuk'] ?? ''),
            'ringkasan'      => (string)($row['ringkasan'] ?? ''),
            'kandungan_html' => (string)($row['kandungan_html'] ?? ''),
            'pautan'         => (string)($row['pautan'] ?? ''),
            'emel_dihantar'  => (int)($row['emel_dihantar'] ?? 0),
            'dibaca'         => 1,
            'created_at'     => (string)($row['created_at'] ?? ''),
            'tarikh_papar'   => !empty($row['created_at']) ? date('d/m/Y h:i A', strtotime($row['created_at'])) : '-',
            'masa_relatif'   => !empty($row['created_at']) ? formatMasaRelatifNotif($row['created_at']) : '',
        ],
    ]);
    exit;
}

if ($method === 'POST' && $action === 'mark_read') {
    $notifId = (int)($_POST['id'] ?? 0);
    if ($notifId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'ID notifikasi tidak sah.']);
        exit;
    }

    $stmt = $conn->prepare("
        UPDATE notifikasi_peniaga
        SET dibaca = 1, tarikh_dibaca = NOW()
        WHERE id = ?
          AND (
              (? > 0 AND peniaga_id = ?)
              OR (? != '' AND email = ?)
              OR (? != '' AND username = ?)
          )
    ");
    if ($stmt) {
        $stmt->bind_param("iiissss", $notifId, $peniagaId, $peniagaId, $userEmail, $userEmail, $userUsername, $userUsername);
        $stmt->execute();
        $stmt->close();
    }

    $unreadCount = getPeniagaUnreadNotificationCount($conn, $peniagaId, $userEmail, $userUsername);
    echo json_encode(['ok' => true, 'unread_count' => $unreadCount]);
    exit;
}

if ($method === 'POST' && $action === 'mark_all_read') {
    $stmt = $conn->prepare("
        UPDATE notifikasi_peniaga
        SET dibaca = 1, tarikh_dibaca = NOW()
        WHERE dibaca = 0
          AND (
              (? > 0 AND peniaga_id = ?)
              OR (? != '' AND email = ?)
              OR (? != '' AND username = ?)
          )
    ");
    if ($stmt) {
        $stmt->bind_param("iissss", $peniagaId, $peniagaId, $userEmail, $userEmail, $userUsername, $userUsername);
        $stmt->execute();
        $stmt->close();
    }

    echo json_encode(['ok' => true, 'unread_count' => 0]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'message' => 'Tindakan tidak sah.']);
