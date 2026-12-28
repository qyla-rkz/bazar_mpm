<?php
/**
 * PENGURUSAN PENIAGA - SMART BAZAR@MUAR
 * Membolehkan Super Admin mengurus senarai peniaga dan meluluskan/memadamkan akaun
 * atas permohonan peniaga (Request Account Deletion).
 */

require_once __DIR__ . '/../api/config.php';

if (!function_exists('petak_h')) {
    function petak_h($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Semak kebenaran akses (Hanya Super Admin)
requireStaffRole(['Super Admin']);

$successMsg = '';
$errorMsg = '';
$namaSuperAdmin = trim($_SESSION['user_nama'] ?? ($_SESSION['user_staf'] ?? 'Super Admin'));

// Pastikan jadual rekod permohonan padam akaun wujud
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS `rekod_padam_peniaga` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `id_peniaga` int(11) DEFAULT NULL,
          `username` varchar(100) NOT NULL,
          `nama` varchar(255) NOT NULL,
          `no_kp` varchar(20) DEFAULT NULL,
          `no_tel` varchar(30) DEFAULT NULL,
          `email` varchar(255) DEFAULT NULL,
          `poskod` varchar(10) DEFAULT NULL,
          `sebab_padam` text DEFAULT NULL,
          `status_permohonan` enum('Menunggu Tindakan','Diluluskan & Dipadam','Ditolak','Dibatalkan Peniaga','Dipadam Terus') NOT NULL DEFAULT 'Menunggu Tindakan',
          `padam_permohonan_sekali` tinyint(1) NOT NULL DEFAULT 0,
          `tarikh_mohon` datetime NOT NULL DEFAULT current_timestamp(),
          `tarikh_tindakan` datetime DEFAULT NULL,
          `diproses_oleh` varchar(150) DEFAULT NULL,
          `catatan_tindakan` text DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_id_peniaga` (`id_peniaga`),
          KEY `idx_status_permohonan` (`status_permohonan`),
          KEY `idx_tarikh_mohon` (`tarikh_mohon`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
} catch (Throwable $e) {}

// =========================================================
// TINDAKAN POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
    $action = $_POST['action'] ?? '';

    // 1. PADAM AKAUN PENIAGA (LULUSKAN PADAM ATAU PADAM TERUS OLEH SUPER ADMIN)
    if ($action === 'padam_peniaga') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        $padamPermohonanSekali = isset($_POST['padam_permohonan_sekali']) && $_POST['padam_permohonan_sekali'] === '1';

        if ($idPeniaga > 0) {
            // Ambil info penuh peniaga terlebih dahulu untuk simpanan rekod
            $stmtC = $conn->prepare("SELECT id_peniaga, nama, email, username, no_kp, no_tel, poskod, mohon_padam, tarikh_mohon_padam, sebab_padam FROM peniaga WHERE id_peniaga = ? LIMIT 1");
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

                    // Simpan / kemaskini rekod padam akaun
                    try {
                        $padamAppInt = $padamPermohonanSekali ? 1 : 0;
                        $statusRekod = !empty($pData['mohon_padam']) ? 'Diluluskan & Dipadam' : 'Dipadam Terus';
                        $catatanTindakan = $padamPermohonanSekali
                            ? 'Akaun peniaga dan rekod permohonan bazar berkaitan telah dipadamkan.'
                            : 'Akaun peniaga dipadamkan (rekod permohonan bazar dikekalkan).';

                        $chkLog = $conn->prepare("SELECT id FROM rekod_padam_peniaga WHERE id_peniaga = ? AND status_permohonan = 'Menunggu Tindakan' ORDER BY id DESC LIMIT 1");
                        $existingLogId = 0;
                        if ($chkLog) {
                            $chkLog->bind_param("i", $idPeniaga);
                            $chkLog->execute();
                            $rLog = $chkLog->get_result();
                            if ($rLog && $rowL = $rLog->fetch_assoc()) {
                                $existingLogId = (int)$rowL['id'];
                            }
                            $chkLog->close();
                        }

                        if ($existingLogId > 0) {
                            $upLog = $conn->prepare("
                                UPDATE rekod_padam_peniaga
                                SET status_permohonan = ?,
                                    padam_permohonan_sekali = ?,
                                    tarikh_tindakan = NOW(),
                                    diproses_oleh = ?,
                                    catatan_tindakan = ?
                                WHERE id = ?
                            ");
                            if ($upLog) {
                                $upLog->bind_param("sissi", $statusRekod, $padamAppInt, $namaSuperAdmin, $catatanTindakan, $existingLogId);
                                $upLog->execute();
                                $upLog->close();
                            }
                        } else {
                            $tarikhMohonVal = !empty($pData['tarikh_mohon_padam']) ? $pData['tarikh_mohon_padam'] : date('Y-m-d H:i:s');
                            $sebabVal = !empty($pData['sebab_padam']) ? $pData['sebab_padam'] : ($statusRekod === 'Dipadam Terus' ? 'Dipadam terus oleh Super Admin.' : '');
                            $insLog = $conn->prepare("
                                INSERT INTO rekod_padam_peniaga
                                    (id_peniaga, username, nama, no_kp, no_tel, email, poskod, sebab_padam, status_permohonan, padam_permohonan_sekali, tarikh_mohon, tarikh_tindakan, diproses_oleh, catatan_tindakan)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
                            ");
                            if ($insLog) {
                                $pUser = (string)($pData['username'] ?? '');
                                $pNama = (string)($pData['nama'] ?? '');
                                $pKp = (string)($pData['no_kp'] ?? '');
                                $pTel = (string)($pData['no_tel'] ?? '');
                                $pEm = (string)($pData['email'] ?? '');
                                $pPos = (string)($pData['poskod'] ?? '');
                                $insLog->bind_param("issssssssisss", $idPeniaga, $pUser, $pNama, $pKp, $pTel, $pEm, $pPos, $sebabVal, $statusRekod, $padamAppInt, $tarikhMohonVal, $namaSuperAdmin, $catatanTindakan);
                                $insLog->execute();
                                $insLog->close();
                            }
                        }
                    } catch (Throwable $e) {}

                    logAuditActivity($conn, 'PADAM_PENIAGA', 'Memadam akaun peniaga: ' . ($pData['nama'] ?? '') . ' (' . ($pData['email'] ?? '') . ')' . ($padamPermohonanSekali ? ' termasuk permohonan' : ''), $idPeniaga);
                    $successMsg = "Akaun peniaga '<strong>" . htmlspecialchars($pData['nama']) . "</strong>' (" . htmlspecialchars($pData['email']) . ") telah berjaya dipadamkan secara kekal daripada sistem.";
                } else {
                    $errorMsg = safeErrorMessage('Gagal memadam akaun peniaga.', $conn->error);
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
            // Ambil info sebelum dikosongkan untuk rekod
            $pSnap = null;
            $stmtSnap = $conn->prepare("SELECT id_peniaga, username, nama, no_kp, no_tel, email, poskod, tarikh_mohon_padam, sebab_padam FROM peniaga WHERE id_peniaga = ? LIMIT 1");
            if ($stmtSnap) {
                $stmtSnap->bind_param("i", $idPeniaga);
                $stmtSnap->execute();
                $rSnap = $stmtSnap->get_result();
                if ($rSnap && $rSnap->num_rows > 0) {
                    $pSnap = $rSnap->fetch_assoc();
                }
                $stmtSnap->close();
            }

            $stmtUp = $conn->prepare("UPDATE peniaga SET mohon_padam = 0, tarikh_mohon_padam = NULL, sebab_padam = NULL, status_akaun = 'Aktif' WHERE id_peniaga = ?");
            $stmtUp->bind_param("i", $idPeniaga);
            if ($stmtUp->execute()) {
                // Kemaskini atau masukkan rekod penolakan
                try {
                    $catatanTolak = 'Permohonan padam akaun ditolak oleh Super Admin. Akaun dikekalkan aktif.';
                    $chkLog = $conn->prepare("SELECT id FROM rekod_padam_peniaga WHERE id_peniaga = ? AND status_permohonan = 'Menunggu Tindakan' ORDER BY id DESC LIMIT 1");
                    $existingLogId = 0;
                    if ($chkLog) {
                        $chkLog->bind_param("i", $idPeniaga);
                        $chkLog->execute();
                        $rLog = $chkLog->get_result();
                        if ($rLog && $rowL = $rLog->fetch_assoc()) {
                            $existingLogId = (int)$rowL['id'];
                        }
                        $chkLog->close();
                    }

                    if ($existingLogId > 0) {
                        $upLog = $conn->prepare("
                            UPDATE rekod_padam_peniaga
                            SET status_permohonan = 'Ditolak',
                                tarikh_tindakan = NOW(),
                                diproses_oleh = ?,
                                catatan_tindakan = ?
                            WHERE id = ?
                        ");
                        if ($upLog) {
                            $upLog->bind_param("ssi", $namaSuperAdmin, $catatanTolak, $existingLogId);
                            $upLog->execute();
                            $upLog->close();
                        }
                    } elseif ($pSnap) {
                        $tarikhMohonVal = !empty($pSnap['tarikh_mohon_padam']) ? $pSnap['tarikh_mohon_padam'] : date('Y-m-d H:i:s');
                        $sebabVal = (string)($pSnap['sebab_padam'] ?? '');
                        $insLog = $conn->prepare("
                            INSERT INTO rekod_padam_peniaga
                                (id_peniaga, username, nama, no_kp, no_tel, email, poskod, sebab_padam, status_permohonan, padam_permohonan_sekali, tarikh_mohon, tarikh_tindakan, diproses_oleh, catatan_tindakan)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Ditolak', 0, ?, NOW(), ?, ?)
                        ");
                        if ($insLog) {
                            $pUser = (string)($pSnap['username'] ?? '');
                            $pNama = (string)($pSnap['nama'] ?? '');
                            $pKp = (string)($pSnap['no_kp'] ?? '');
                            $pTel = (string)($pSnap['no_tel'] ?? '');
                            $pEm = (string)($pSnap['email'] ?? '');
                            $pPos = (string)($pSnap['poskod'] ?? '');
                            $insLog->bind_param("issssssssss", $idPeniaga, $pUser, $pNama, $pKp, $pTel, $pEm, $pPos, $sebabVal, $tarikhMohonVal, $namaSuperAdmin, $catatanTolak);
                            $insLog->execute();
                            $insLog->close();
                        }
                    }
                } catch (Throwable $e) {}

                logAuditActivity($conn, 'TOLAK_PADAM_PENIAGA', "Menolak permohonan padam akaun peniaga #{$idPeniaga}", $idPeniaga);
                $successMsg = "Permohonan padam akaun telah ditolak. Status akaun peniaga telah ditetapkan semula kepada Aktif.";
            } else {
                $errorMsg = safeErrorMessage('Ralat mengemaskini status akaun.', $conn->error);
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
                logAuditActivity($conn, 'TUKAR_STATUS_PENIAGA', "Status akaun peniaga #{$idPeniaga} ditukar kepada {$statusBaru}", $idPeniaga);
                $successMsg = "Status akaun peniaga telah ditukar kepada " . htmlspecialchars($statusBaru) . ".";
            }
            $stmtSt->close();
        }
    }

    // 4. KEMASKINI E-MEL PENIAGA
    elseif ($action === 'kemaskini_email_peniaga') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        $emailBaru = trim($_POST['email_baru'] ?? '');
        $selarasPermohonan = isset($_POST['selaras_permohonan']) && $_POST['selaras_permohonan'] === '1';

        if ($idPeniaga <= 0) {
            $errorMsg = "ID peniaga tidak sah.";
        } elseif ($emailBaru === '' || !filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
            $errorMsg = "Sila masukkan alamat e-mel yang sah.";
        } else {
            $stmtC = $conn->prepare("SELECT nama, email, username FROM peniaga WHERE id_peniaga = ? LIMIT 1");
            $stmtC->bind_param("i", $idPeniaga);
            $stmtC->execute();
            $resC = $stmtC->get_result();
            $pData = ($resC && $resC->num_rows > 0) ? $resC->fetch_assoc() : null;
            $stmtC->close();

            if (!$pData) {
                $errorMsg = "Akaun peniaga tidak dijumpai.";
            } else {
                // Semak sama ada e-mel telah digunakan oleh peniaga lain
                $stmtDup = $conn->prepare("SELECT id_peniaga FROM peniaga WHERE LOWER(email) = LOWER(?) AND id_peniaga != ? LIMIT 1");
                $stmtDup->bind_param("si", $emailBaru, $idPeniaga);
                $stmtDup->execute();
                $isDup = $stmtDup->get_result()->num_rows > 0;
                $stmtDup->close();

                if ($isDup) {
                    $errorMsg = "Alamat e-mel '" . $emailBaru . "' telah digunakan oleh akaun peniaga lain.";
                } else {
                    $emailLama = (string)($pData['email'] ?? '');
                    $stmtUp = $conn->prepare("UPDATE peniaga SET email = ? WHERE id_peniaga = ?");
                    $stmtUp->bind_param("si", $emailBaru, $idPeniaga);
                    if ($stmtUp->execute()) {
                        if ($selarasPermohonan) {
                            $stmtSync = $conn->prepare("UPDATE permohonan_bazar SET gmail = ? WHERE username = ? OR (gmail = ? AND gmail != '')");
                            if ($stmtSync) {
                                $stmtSync->bind_param("sss", $emailBaru, $pData['username'], $emailLama);
                                $stmtSync->execute();
                                $stmtSync->close();
                            }
                        }
                        logAuditActivity($conn, 'KEMASKINI_EMAIL_PENIAGA', 'Menukar e-mel peniaga ' . ($pData['nama'] ?? '') . ' daripada ' . $emailLama . ' kepada ' . $emailBaru, $idPeniaga);
                        $successMsg = "E-mel bagi peniaga <strong>" . htmlspecialchars($pData['nama']) . "</strong> telah berjaya dikemaskini kepada <strong>" . htmlspecialchars($emailBaru) . "</strong>.";
                    } else {
                        $errorMsg = safeErrorMessage('Gagal mengemaskini e-mel peniaga.', $conn->error);
                    }
                    $stmtUp->close();
                }
            }
        }
    }

    // 5. RESET KATA LALUAN PENIAGA
    elseif ($action === 'reset_password_peniaga') {
        $idPeniaga = (int)($_POST['id_peniaga'] ?? 0);
        $passwordBaru = $_POST['password_baru'] ?? '';
        $sahkanPassword = $_POST['sahkan_password'] ?? '';

        if ($idPeniaga <= 0) {
            $errorMsg = "ID peniaga tidak sah.";
        } elseif (strlen($passwordBaru) < 8) {
            $errorMsg = "Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.";
        } elseif ($passwordBaru !== $sahkanPassword) {
            $errorMsg = "Pengesahan kata laluan tidak sepadan.";
        } else {
            $stmtC = $conn->prepare("SELECT nama, email, username FROM peniaga WHERE id_peniaga = ? LIMIT 1");
            $stmtC->bind_param("i", $idPeniaga);
            $stmtC->execute();
            $resC = $stmtC->get_result();
            $pData = ($resC && $resC->num_rows > 0) ? $resC->fetch_assoc() : null;
            $stmtC->close();

            if (!$pData) {
                $errorMsg = "Akaun peniaga tidak dijumpai.";
            } else {
                $hashedPassword = password_hash($passwordBaru, PASSWORD_DEFAULT);
                $stmtPw = $conn->prepare("UPDATE peniaga SET password = ? WHERE id_peniaga = ?");
                $stmtPw->bind_param("si", $hashedPassword, $idPeniaga);
                if ($stmtPw->execute()) {
                    logAuditActivity($conn, 'RESET_PASSWORD_PENIAGA', 'Super Admin menetapkan semula kata laluan peniaga: ' . ($pData['nama'] ?? '') . ' (@' . ($pData['username'] ?? '') . ')', $idPeniaga);
                    $successMsg = "Kata laluan bagi peniaga <strong>" . htmlspecialchars($pData['nama']) . "</strong> (@" . htmlspecialchars($pData['username']) . ") telah berjaya ditetapkan semula.";
                } else {
                    $errorMsg = safeErrorMessage('Gagal menetapkan semula kata laluan peniaga.', $conn->error);
                }
                $stmtPw->close();
            }
        }
    }
    }
}

// =========================================================
// DATA & STATISTIK
// =========================================================

// Senarai permohonan padam akaun (Prioriti Tinggi)
$deletionRequests = [];
$resDel = $conn->query("
    SELECT id_peniaga, username, nama, no_kp, no_tel, email, poskod,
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

// Selaraskan permohonan padam sedia ada ke jadual rekod jika belum direkodkan
if (!empty($deletionRequests)) {
    try {
        foreach ($deletionRequests as $dr) {
            $drId = (int)$dr['id_peniaga'];
            $chkEx = $conn->prepare("SELECT id FROM rekod_padam_peniaga WHERE id_peniaga = ? AND status_permohonan = 'Menunggu Tindakan' LIMIT 1");
            $hasEx = false;
            if ($chkEx) {
                $chkEx->bind_param("i", $drId);
                $chkEx->execute();
                $hasEx = $chkEx->get_result()->num_rows > 0;
                $chkEx->close();
            }
            if (!$hasEx) {
                $insEx = $conn->prepare("
                    INSERT INTO rekod_padam_peniaga
                        (id_peniaga, username, nama, no_kp, no_tel, email, poskod, sebab_padam, status_permohonan, tarikh_mohon)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu Tindakan', ?)
                ");
                if ($insEx) {
                    $drUser = (string)($dr['username'] ?? '');
                    $drNama = (string)($dr['nama'] ?? '');
                    $drKp = (string)($dr['no_kp'] ?? '');
                    $drTel = (string)($dr['no_tel'] ?? '');
                    $drEm = (string)($dr['email'] ?? '');
                    $drPos = (string)($dr['poskod'] ?? '');
                    $drSebab = (string)($dr['sebab_padam'] ?? '');
                    $drTarikh = !empty($dr['tarikh_mohon_padam']) ? $dr['tarikh_mohon_padam'] : date('Y-m-d H:i:s');
                    $insEx->bind_param("issssssss", $drId, $drUser, $drNama, $drKp, $drTel, $drEm, $drPos, $drSebab, $drTarikh);
                    $insEx->execute();
                    $insEx->close();
                }
            }
        }
    } catch (Throwable $e) {}
}

// Senarai rekod & sejarah permohonan padam akaun
$deletionHistory = [];
try {
    $resHist = $conn->query("
        SELECT id, id_peniaga, username, nama, no_kp, no_tel, email, poskod,
               sebab_padam, status_permohonan, padam_permohonan_sekali,
               tarikh_mohon, tarikh_tindakan, diproses_oleh, catatan_tindakan
        FROM rekod_padam_peniaga
        ORDER BY COALESCE(tarikh_tindakan, tarikh_mohon) DESC, id DESC
        LIMIT 100
    ");
    if ($resHist) {
        while ($hRow = $resHist->fetch_assoc()) {
            $deletionHistory[] = $hRow;
        }
    }
} catch (Throwable $e) {}

// Carian, penapisan dan paginasi peniaga
$carian = trim($_GET['carian'] ?? '');
$filterPoskod = trim($_GET['poskod_filter'] ?? '');
$filterStatus = trim($_GET['status_filter'] ?? '');
$perPage = 10;
$currentPage = max(1, (int)($_GET['p'] ?? 1));

// Senarai poskod unik untuk dropdown penapis
$poskodOptions = [];
$resPos = $conn->query("SELECT DISTINCT TRIM(poskod) AS poskod FROM peniaga WHERE poskod IS NOT NULL AND TRIM(poskod) != '' ORDER BY poskod ASC");
if ($resPos) {
    while ($rPos = $resPos->fetch_assoc()) {
        $poskodOptions[] = $rPos['poskod'];
    }
}

$whereSql = " WHERE 1=1";
$params = [];
$types = "";

if ($carian !== '') {
    $carianDigits = preg_replace('/[^0-9]/', '', $carian);
    $like = "%" . $carian . "%";
    if ($carianDigits !== '') {
        $whereSql .= " AND (nama LIKE ? OR username LIKE ? OR email LIKE ? OR no_tel LIKE ? OR no_kp LIKE ? OR REPLACE(REPLACE(COALESCE(no_kp, ''), '-', ''), ' ', '') LIKE ? OR REPLACE(REPLACE(COALESCE(no_tel, ''), '-', ''), ' ', '') LIKE ?)";
        $likeDigits = "%" . $carianDigits . "%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $likeDigits;
        $params[] = $likeDigits;
        $types .= "sssssss";
    } else {
        $whereSql .= " AND (nama LIKE ? OR username LIKE ? OR email LIKE ? OR no_tel LIKE ? OR no_kp LIKE ?)";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= "sssss";
    }
}

if ($filterPoskod === '__TIADA__') {
    $whereSql .= " AND (poskod IS NULL OR TRIM(poskod) = '')";
} elseif ($filterPoskod !== '') {
    $whereSql .= " AND TRIM(poskod) = ?";
    $params[] = $filterPoskod;
    $types .= "s";
}

if ($filterStatus === 'Memohon Padam') {
    $whereSql .= " AND mohon_padam = 1";
} elseif ($filterStatus === 'Disekat') {
    $whereSql .= " AND status_akaun = 'Disekat'";
} elseif ($filterStatus === 'Aktif') {
    $whereSql .= " AND (status_akaun = 'Aktif' OR status_akaun IS NULL) AND mohon_padam = 0";
}

// Kira jumlah rekod ditapis untuk paginasi
$totalFiltered = 0;
$stmtCount = $conn->prepare("SELECT COUNT(*) AS c FROM peniaga" . $whereSql);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result();
if ($resCount && $rowCount = $resCount->fetch_assoc()) {
    $totalFiltered = (int)($rowCount['c'] ?? 0);
}
$stmtCount->close();

$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;

$baseFilterParams = array_filter([
    'page' => 'urus_peniaga',
    'carian' => $carian,
    'poskod_filter' => $filterPoskod,
    'status_filter' => $filterStatus,
], function ($v) { return $v !== ''; });

$currentFilterParams = $baseFilterParams;
if ($currentPage > 1) {
    $currentFilterParams['p'] = $currentPage;
}
$formActionUrl = 'dashboard.php?' . http_build_query($currentFilterParams);

$buildPageUrl = function (int $pageNum) use ($baseFilterParams): string {
    $q = $baseFilterParams;
    if ($pageNum > 1) {
        $q['p'] = $pageNum;
    }
    return 'dashboard.php?' . http_build_query($q);
};

$sqlAll = "SELECT id_peniaga, username, nama, no_kp, no_tel, email, alamat, poskod,
                  mohon_padam, tarikh_mohon_padam, sebab_padam, status_akaun, tarikh_dicipta
           FROM peniaga" . $whereSql . " ORDER BY id_peniaga DESC LIMIT ? OFFSET ?";

$pageParams = $params;
$pageParams[] = $perPage;
$pageParams[] = $offset;
$pageTypes = $types . "ii";

$stmtAll = $conn->prepare($sqlAll);
$stmtAll->bind_param($pageTypes, ...$pageParams);
$stmtAll->execute();
$allPeniaga = $stmtAll->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtAll->close();

// Statistik keseluruhan peniaga
$statTotal = (int)($conn->query("SELECT COUNT(*) AS c FROM peniaga")->fetch_assoc()['c'] ?? 0);
$statPendingDel = count($deletionRequests);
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

        <!-- Tab: Menunggu Tindakan vs Rekod / Sejarah -->
        <ul class="nav nav-pills nav-sm mb-3 gap-2" id="deleteReqTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 px-3 fw-semibold" id="tab-del-pending" data-bs-toggle="pill" data-bs-target="#pane-del-pending" type="button" role="tab" style="font-size: 13px;">
                    <i class="bi bi-hourglass-split me-1"></i> Menunggu Tindakan
                    <span class="badge bg-light text-dark ms-1"><?= count($deletionRequests) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-1 px-3 fw-semibold" id="tab-del-history" data-bs-toggle="pill" data-bs-target="#pane-del-history" type="button" role="tab" style="font-size: 13px;">
                    <i class="bi bi-clock-history me-1"></i> Rekod Permohonan Padam
                    <span class="badge bg-secondary-subtle text-dark ms-1"><?= count($deletionHistory) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="deleteReqTabsContent">
            <!-- TAB 1: MENUNGGU TINDAKAN -->
            <div class="tab-pane fade show active" id="pane-del-pending" role="tabpanel" aria-labelledby="tab-del-pending">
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
                                        <div class="user-avatar-placeholder"><?= strtoupper(substr($dRow['nama'], 0, 1)) ?></div>
                                        <div>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($dRow['nama']) ?></div>
                                            <small class="text-muted">Username: <?= htmlspecialchars($dRow['username']) ?></small>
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
                                            <?= csrfField() ?>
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

            <!-- TAB 2: REKOD / SEJARAH PERMOHONAN PADAM AKAUN -->
            <div class="tab-pane fade" id="pane-del-history" role="tabpanel" aria-labelledby="tab-del-history">
                <?php if (empty($deletionHistory)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-journal-text text-secondary" style="font-size: 38px; display: block; margin-bottom: 8px;"></i>
                        <div class="fw-semibold">Belum ada rekod permohonan padam akaun disimpan.</div>
                        <small>Semua permohonan padam akaun daripada peniaga akan direkodkan secara automatik di sini.</small>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 13px;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 45px;">#</th>
                                    <th>Peniaga</th>
                                    <th>Maklumat Hubungan</th>
                                    <th>Sebab Permohonan</th>
                                    <th style="width: 145px;">Tarikh Mohon</th>
                                    <th style="width: 150px;">Status</th>
                                    <th style="width: 185px;">Tindakan / Diproses Oleh</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($deletionHistory as $hIdx => $h): ?>
                                    <?php
                                    $stVal = $h['status_permohonan'] ?? 'Menunggu Tindakan';
                                    $stBadgeClass = 'bg-warning text-dark';
                                    if ($stVal === 'Diluluskan & Dipadam' || $stVal === 'Dipadam Terus') {
                                        $stBadgeClass = 'bg-danger';
                                    } elseif ($stVal === 'Ditolak') {
                                        $stBadgeClass = 'bg-secondary';
                                    } elseif ($stVal === 'Dibatalkan Peniaga') {
                                        $stBadgeClass = 'bg-info text-dark';
                                    }
                                    ?>
                                    <tr>
                                        <td class="text-center text-muted fw-bold"><?= $hIdx + 1 ?></td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($h['nama']) ?></div>
                                            <small class="text-muted">@<?= htmlspecialchars($h['username']) ?></small>
                                            <?php if (!empty($h['no_kp'])): ?>
                                                <div><small class="text-muted">KP: <?= htmlspecialchars($h['no_kp']) ?></small></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><i class="bi bi-envelope text-secondary me-1"></i> <?= htmlspecialchars($h['email'] ?: '-') ?></div>
                                            <div class="mt-1"><i class="bi bi-telephone text-secondary me-1"></i> <?= htmlspecialchars($h['no_tel'] ?: '-') ?></div>
                                            <?php if (!empty($h['poskod'])): ?>
                                                <div class="mt-1"><small class="text-muted">Poskod: <?= htmlspecialchars($h['poskod']) ?></small></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="max-width: 240px;">
                                                <?= !empty($h['sebab_padam']) ? htmlspecialchars($h['sebab_padam']) : '<em class="text-muted">Tiada sebab dinyatakan.</em>' ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?= !empty($h['tarikh_mohon']) ? date('d/m/Y h:i A', strtotime($h['tarikh_mohon'])) : '-' ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $stBadgeClass ?>"><?= htmlspecialchars($stVal) ?></span>
                                            <?php if (!empty($h['padam_permohonan_sekali'])): ?>
                                                <div class="mt-1"><small class="text-danger fw-semibold"><i class="bi bi-trash3 me-1"></i>Termasuk permohonan bazar</small></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($h['diproses_oleh'])): ?>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($h['diproses_oleh']) ?></div>
                                                <?php if (!empty($h['tarikh_tindakan'])): ?>
                                                    <small class="text-muted"><?= date('d/m/Y h:i A', strtotime($h['tarikh_tindakan'])) ?></small>
                                                <?php endif; ?>
                                                <?php if (!empty($h['catatan_tindakan'])): ?>
                                                    <div class="text-muted mt-1" style="font-size: 11.5px;"><?= htmlspecialchars($h['catatan_tindakan']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted small">Belum diproses</span>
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
                    Jumlah: <?= number_format($totalFiltered) ?> Rekod
                </span>
            </div>
        </div>

        <!-- Bar Carian & Penapis -->
        <form method="GET" action="dashboard.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="page" value="urus_peniaga">
            <div class="col-12 col-md-5 col-lg-4">
                <label for="carianPeniaga" class="form-label small fw-semibold text-secondary mb-1">
                    Carian (Nama, No. KP, No. Telefon atau E-mel)
                </label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" id="carianPeniaga" name="carian" class="form-control"
                        placeholder="Contoh: Ahmad, 900101-01-1234, 0123456789, email@..."
                        value="<?= petak_h($carian) ?>">
                </div>
            </div>
            <div class="col-6 col-md-2 col-lg-2">
                <label for="poskodFilterPeniaga" class="form-label small fw-semibold text-secondary mb-1">
                    Poskod
                </label>
                <select id="poskodFilterPeniaga" name="poskod_filter" class="form-select form-select-sm">
                    <option value="">Semua Poskod</option>
                    <?php foreach ($poskodOptions as $posOpt): ?>
                        <option value="<?= petak_h($posOpt) ?>" <?= $filterPoskod === $posOpt ? 'selected' : '' ?>>
                            <?= petak_h($posOpt) ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="__TIADA__" <?= $filterPoskod === '__TIADA__' ? 'selected' : '' ?>>Belum Diisi</option>
                </select>
            </div>
            <div class="col-6 col-md-2 col-lg-2">
                <label for="statusFilterPeniaga" class="form-label small fw-semibold text-secondary mb-1">
                    Status Akaun
                </label>
                <select id="statusFilterPeniaga" name="status_filter" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="Aktif" <?= $filterStatus === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="Memohon Padam" <?= $filterStatus === 'Memohon Padam' ? 'selected' : '' ?>>Memohon Padam</option>
                    <option value="Disekat" <?= $filterStatus === 'Disekat' ? 'selected' : '' ?>>Disekat</option>
                </select>
            </div>
            <div class="col-12 col-md-3 col-lg-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-success fw-semibold px-3">
                    <i class="bi bi-funnel-fill me-1"></i> Tapis
                </button>
                <?php if ($carian !== '' || $filterPoskod !== '' || $filterStatus !== ''): ?>
                    <a href="dashboard.php?page=urus_peniaga" class="btn btn-sm btn-outline-secondary px-3">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </a>
                <?php endif; ?>
            </div>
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
                        <th style="width: 95px;">Poskod</th>
                        <th style="width: 110px;">Status</th>
                        <th style="width: 110px;">Tarikh Daftar</th>
                        <th style="width: 245px; text-align: center;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allPeniaga)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">
                                <i class="bi bi-search fs-3 text-muted d-block mb-1"></i>
                                Tiada rekod peniaga dijumpai bagi carian yang dibuat.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allPeniaga as $i => $p): ?>
                            <tr>
                                <td class="text-center text-muted fw-bold"><?= $offset + $i + 1 ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="user-avatar-placeholder"><?= strtoupper(substr($p['nama'], 0, 1)) ?></div>
                                        <div>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($p['nama']) ?></div>
                                            <small class="text-muted">Username: <?= htmlspecialchars($p['username']) ?></small>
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
                                <td style="max-width: 210px;">
                                    <?php if (!empty($p['alamat'])): ?>
                                        <div class="text-truncate" title="<?= htmlspecialchars($p['alamat']) ?>">
                                            <?= htmlspecialchars($p['alamat']) ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Belum Diisi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if (!empty(trim((string)($p['poskod'] ?? '')))): ?>
                                        <span class="badge bg-light text-dark border fw-semibold"><?= htmlspecialchars(trim((string)$p['poskod'])) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum Diisi</span>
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
                                    <div class="d-flex flex-wrap justify-content-center gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 12px; height: 26px; line-height: 24px;"
                                            title="Kemaskini alamat e-mel peniaga"
                                            onclick="openEditEmailModal(<?= htmlspecialchars(json_encode($p)) ?>)">
                                            <i class="bi bi-envelope-at"></i> E-mel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-warning text-dark py-0 px-2" style="font-size: 12px; height: 26px; line-height: 24px;"
                                            title="Tetapkan semula kata laluan peniaga"
                                            onclick="openResetPasswordModal(<?= htmlspecialchars(json_encode($p)) ?>)">
                                            <i class="bi bi-key"></i> Reset PW
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 12px; height: 26px; line-height: 24px;"
                                            title="Padam akaun peniaga ini secara kekal"
                                            onclick="openDeleteModal(<?= htmlspecialchars(json_encode($p)) ?>)">
                                            <i class="bi bi-trash3"></i> Padam
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Paginasi (10 Rekod Setiap Halaman) -->
        <?php if ($totalFiltered > 0): ?>
            <?php
            $showFrom = $offset + 1;
            $showTo = min($offset + count($allPeniaga), $totalFiltered);
            $startPage = max(1, $currentPage - 2);
            $endPage = min($totalPages, $currentPage + 2);
            ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
                <div class="text-muted small">
                    Memaparkan <strong><?= number_format($showFrom) ?>–<?= number_format($showTo) ?></strong> daripada <strong><?= number_format($totalFiltered) ?></strong> rekod
                    (Halaman <strong><?= $currentPage ?></strong> / <?= $totalPages ?>)
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Paginasi senarai peniaga">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= $currentPage > 1 ? petak_h($buildPageUrl($currentPage - 1)) : '#' ?>">
                                    <i class="bi bi-chevron-left"></i> Sebelumnya
                                </a>
                            </li>

                            <?php if ($startPage > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= petak_h($buildPageUrl(1)) ?>">1</a>
                                </li>
                                <?php if ($startPage > 2): ?>
                                    <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php for ($pg = $startPage; $pg <= $endPage; $pg++): ?>
                                <li class="page-item <?= $pg === $currentPage ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= petak_h($buildPageUrl($pg)) ?>"><?= $pg ?></a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($endPage < $totalPages): ?>
                                <?php if ($endPage < $totalPages - 1): ?>
                                    <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                <?php endif; ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= petak_h($buildPageUrl($totalPages)) ?>"><?= $totalPages ?></a>
                                </li>
                            <?php endif; ?>

                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= $currentPage < $totalPages ? petak_h($buildPageUrl($currentPage + 1)) : '#' ?>">
                                    Seterusnya <i class="bi bi-chevron-right"></i>
                                </a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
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
            <form method="POST" action="<?= petak_h($formActionUrl) ?>">
                <?= csrfField() ?>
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

<!-- =====================================================
     MODAL EDIT E-MEL PENIAGA (SUPER ADMIN)
====================================================== -->
<div class="modal fade" id="modalEditEmailPeniaga" tabindex="-1" aria-labelledby="modalEditEmailLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="modalEditEmailLabel">
                    <i class="bi bi-envelope-at-fill me-2"></i> Kemaskini E-mel Peniaga
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= petak_h($formActionUrl) ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="kemaskini_email_peniaga">
                <input type="hidden" name="id_peniaga" id="edit_email_modal_id">

                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded border mb-3">
                        <div class="fw-bold text-dark fs-6" id="edit_email_modal_nama">-</div>
                        <div class="text-muted small mt-1" id="edit_email_modal_semasa">-</div>
                    </div>

                    <div class="mb-3">
                        <label for="edit_email_baru" class="form-label fw-semibold small text-dark">
                            Alamat E-mel Baharu <span class="text-danger">*</span>
                        </label>
                        <input type="email" class="form-control" id="edit_email_baru" name="email_baru"
                            placeholder="contoh@email.com" required>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="selaras_permohonan" value="1" id="checkSyncAppEmail" checked>
                        <label class="form-check-label text-secondary small fw-semibold" for="checkSyncAppEmail">
                            Selaraskan juga alamat e-mel pada rekod permohonan petak bazar peniaga ini
                        </label>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="bi bi-check-lg me-1"></i> Simpan E-mel Baharu
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =====================================================
     MODAL RESET KATA LALUAN PENIAGA (SUPER ADMIN)
====================================================== -->
<div class="modal fade" id="modalResetPasswordPeniaga" tabindex="-1" aria-labelledby="modalResetPasswordLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold" id="modalResetPasswordLabel">
                    <i class="bi bi-key-fill me-2"></i> Reset Kata Laluan Peniaga
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= petak_h($formActionUrl) ?>" onsubmit="return validateResetPasswordForm();">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_password_peniaga">
                <input type="hidden" name="id_peniaga" id="reset_pw_modal_id">

                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded border mb-3">
                        <div class="fw-bold text-dark fs-6" id="reset_pw_modal_nama">-</div>
                        <div class="text-muted small mt-1" id="reset_pw_modal_email">-</div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="reset_password_baru" class="form-label fw-semibold small text-dark mb-0">
                                Kata Laluan Baharu <span class="text-danger">*</span>
                            </label>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" style="font-size: 12px;" onclick="generateRandomPeniagaPassword()">
                                <i class="bi bi-magic me-1"></i> Jana Kata Laluan
                            </button>
                        </div>
                        <div class="input-group">
                            <input type="password" class="form-control" id="reset_password_baru" name="password_baru"
                                placeholder="Minimum 8 aksara" minlength="8" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePeniagaPwVisibility('reset_password_baru', this)" title="Tunjuk/Sembunyi">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="reset_sahkan_password" class="form-label fw-semibold small text-dark">
                            Sahkan Kata Laluan Baharu <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="reset_sahkan_password" name="sahkan_password"
                                placeholder="Ulang kata laluan baharu" minlength="8" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePeniagaPwVisibility('reset_sahkan_password', this)" title="Tunjuk/Sembunyi">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div id="reset_pw_error" class="text-danger small fw-semibold mt-1" style="display: none;"></div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning text-dark btn-sm fw-bold">
                        <i class="bi bi-shield-lock-fill me-1"></i> Tetapkan Kata Laluan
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

function openEditEmailModal(p) {
    document.getElementById('edit_email_modal_id').value = p.id_peniaga;
    document.getElementById('edit_email_modal_nama').innerText = p.nama + ' (@' + p.username + ')';
    document.getElementById('edit_email_modal_semasa').innerText = 'E-mel Semasa: ' + (p.email || '-');
    document.getElementById('edit_email_baru').value = p.email || '';
    document.getElementById('checkSyncAppEmail').checked = true;
    var modal = new bootstrap.Modal(document.getElementById('modalEditEmailPeniaga'));
    modal.show();
}

function openResetPasswordModal(p) {
    document.getElementById('reset_pw_modal_id').value = p.id_peniaga;
    document.getElementById('reset_pw_modal_nama').innerText = p.nama + ' (@' + p.username + ')';
    document.getElementById('reset_pw_modal_email').innerText = 'E-mel: ' + (p.email || '-') + ' | No. KP: ' + (p.no_kp || '-');
    var pw1 = document.getElementById('reset_password_baru');
    var pw2 = document.getElementById('reset_sahkan_password');
    pw1.value = '';
    pw2.value = '';
    pw1.type = 'password';
    pw2.type = 'password';
    var errEl = document.getElementById('reset_pw_error');
    errEl.style.display = 'none';
    errEl.innerText = '';
    var modal = new bootstrap.Modal(document.getElementById('modalResetPasswordPeniaga'));
    modal.show();
}

function togglePeniagaPwVisibility(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input) return;
    var icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) { icon.classList.remove('bi-eye'); icon.classList.add('bi-eye-slash'); }
    } else {
        input.type = 'password';
        if (icon) { icon.classList.remove('bi-eye-slash'); icon.classList.add('bi-eye'); }
    }
}

function generateRandomPeniagaPassword() {
    var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789@#';
    var pw = '';
    for (var i = 0; i < 10; i++) {
        pw += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    var pw1 = document.getElementById('reset_password_baru');
    var pw2 = document.getElementById('reset_sahkan_password');
    pw1.value = pw;
    pw2.value = pw;
    pw1.type = 'text';
    pw2.type = 'text';
    document.getElementById('reset_pw_error').style.display = 'none';
}

function validateResetPasswordForm() {
    var pw1 = document.getElementById('reset_password_baru').value;
    var pw2 = document.getElementById('reset_sahkan_password').value;
    var errEl = document.getElementById('reset_pw_error');
    if (pw1.length < 8) {
        errEl.innerText = 'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.';
        errEl.style.display = 'block';
        return false;
    }
    if (pw1 !== pw2) {
        errEl.innerText = 'Pengesahan kata laluan tidak sepadan.';
        errEl.style.display = 'block';
        return false;
    }
    errEl.style.display = 'none';
    return true;
}
</script>
