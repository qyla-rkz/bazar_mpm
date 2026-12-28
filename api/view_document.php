<?php
// api/view_document.php
// Pelayan dokumen terlindung untuk fail dalam uploads/permohonan/
// Mengesahkan sesi log masuk (Staf atau Peniaga pemilik dokumen sahaja) sebelum menghidangkan fail.

require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$accountType = $_SESSION['account_type'] ?? '';
$staffRole   = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
$isStaff     = (
    $accountType !== 'peniaga'
    && !empty($_SESSION['user_id'])
    && in_array($staffRole, ['Staf', 'Ketua Jabatan', 'Super Admin'], true)
);
$isPeniaga   = (!$isStaff && !empty($_SESSION['peniaga_id']));

if (!$isStaff && !$isPeniaga) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Akses ditolak. Sila log masuk terlebih dahulu.');
}

$rawFile = trim((string)($_GET['file'] ?? ''));
if ($rawFile === '' || strpos($rawFile, "\0") !== false) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Permintaan fail tidak sah.');
}

// Normalkan laluan relatif
$norm = str_replace('\\', '/', $rawFile);
$norm = ltrim(preg_replace('#^(\.\./|\./)+#', '', $norm), '/');

if (strpos($norm, 'uploads/permohonan/') !== 0) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Laluan dokumen tidak dibenarkan.');
}

$baseDir = realpath(__DIR__ . '/../uploads/permohonan');
if ($baseDir === false) {
    http_response_code(404);
    exit('Direktori dokumen tidak ditemui.');
}

$targetReal = realpath(__DIR__ . '/../' . $norm);
if ($targetReal === false || !is_file($targetReal)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Dokumen tidak ditemui.');
}

// Pastikan fail berada betul-betul dalam uploads/permohonan (halang Path Traversal)
$baseNorm   = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
$targetNorm = str_replace('\\', '/', $targetReal);
if (stripos($targetNorm, $baseNorm) !== 0) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Akses laluan ditolak.');
}

// Jika pengguna ialah Peniaga, sahkan hak milik dokumen (halang IDOR antara peniaga)
if ($isPeniaga) {
    $peniagaId = (int)$_SESSION['peniaga_id'];
    $allowedOwner = false;

    $penUsername = '';
    $penPic      = '';
    $stP = $conn->prepare("SELECT username, gambar_pemohon FROM peniaga WHERE id_peniaga = ? LIMIT 1");
    if ($stP) {
        $stP->bind_param('i', $peniagaId);
        $stP->execute();
        $rowP = $stP->get_result()->fetch_assoc();
        $stP->close();
        if ($rowP) {
            $penUsername = trim((string)($rowP['username'] ?? ''));
            $penPic      = trim((string)($rowP['gambar_pemohon'] ?? ''));
        }
    }

    // 1. Semak folder milik username peniaga
    if ($penUsername !== '') {
        $safeUser = preg_replace('/[^A-Za-z0-9_-]/', '_', $penUsername);
        $safeUserAlt = preg_replace('/[^A-Za-z0-9_\-]/', '_', $penUsername);
        $relInside = substr($targetNorm, strlen($baseNorm));
        if (
            stripos($relInside, $safeUser . '/') === 0 ||
            stripos($relInside, $safeUserAlt . '/') === 0 ||
            stripos($relInside, 'user_' . $peniagaId . '/') === 0
        ) {
            $allowedOwner = true;
        }
    }

    // 2. Semak jika sepadan dengan gambar_pemohon dalam profil peniaga
    if (!$allowedOwner && $penPic !== '') {
        $cleanPic = ltrim(str_replace(['../', './', '\\'], ['', '', '/'], $penPic), '/');
        if (strcasecmp($cleanPic, $norm) === 0 || basename($cleanPic) === basename($norm)) {
            $allowedOwner = true;
        }
    }

    // 3. Semak jika fail disebut dalam mana-mana permohonan milik peniaga ini
    if (!$allowedOwner && $penUsername !== '') {
        $stApp = $conn->prepare("
            SELECT ssm_pdf, buku_suntikan_tifoid_pdf, sijil_pengendali_makanan_pdf, no_kp_pdf, gambar_pemohon
            FROM permohonan_bazar
            WHERE username = ?
        ");
        if ($stApp) {
            $stApp->bind_param('s', $penUsername);
            $stApp->execute();
            $resApp = $stApp->get_result();
            $targetBase = basename($norm);
            while ($aRow = $resApp->fetch_assoc()) {
                foreach ($aRow as $val) {
                    if (empty($val)) continue;
                    $cVal = ltrim(str_replace(['../', './', '\\'], ['', '', '/'], (string)$val), '/');
                    if (strcasecmp($cVal, $norm) === 0 || basename($cVal) === $targetBase) {
                        $allowedOwner = true;
                        break 2;
                    }
                }
            }
            $stApp->close();
        }
    }

    if (!$allowedOwner) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Akses ditolak. Anda tidak mempunyai kebenaran untuk melihat dokumen ini.');
    }
}

// Semak sambungan & MIME dibenarkan sahaja
$ext = strtolower(pathinfo($targetReal, PATHINFO_EXTENSION));
$allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
if (!in_array($ext, $allowedExts, true)) {
    http_response_code(403);
    exit('Jenis fail tidak dibenarkan.');
}

$mimeMap = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';
if (function_exists('finfo_open')) {
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detected = @finfo_file($finfo, $targetReal);
        @finfo_close($finfo);
        if (is_string($detected) && in_array($detected, array_values($mimeMap), true)) {
            $mime = $detected;
        }
    }
}

$disposition = (!empty($_GET['download']) && $_GET['download'] === '1') ? 'attachment' : 'inline';
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($targetReal));

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($targetReal));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');

readfile($targetReal);
exit;
