<?php
/**
 * MODUL SEMAKAN PERMOHONAN (Melalui No. Kad Pengenalan Sahaja)
 * Sistem SMART BAZAR@MUAR - Majlis Perbandaran Muar
 */

if (!function_exists('safeRedirect')) {
    function safeRedirect($url) {
        if (!headers_sent()) {
            if (ob_get_level() > 0 && ob_get_length()) {
                ob_clean();
            }
            header('Location: ' . $url);
            exit();
        } else {
            echo '<script type="text/javascript">window.location.href = ' . json_encode($url) . ';</script>';
            echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"></noscript>';
            exit();
        }
    }
}

/* =========================================================
   HANDLE KELULUSAN BUKA KEMASKINI DARIPADA STAF (POST)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'lulus_buka_kemaskini') {
    require_once __DIR__ . '/../api/email_function.php';
    $post_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if (!verifyCsrfToken()) {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=csrf');
    }
    $catatan = trim($_POST['catatan_kemaskini'] ?? '');
    $namaSuper = trim($_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Super Admin MPM'));
    $carian_ic = trim($_POST['no_kp'] ?? '');

    $chk = $conn->query("SELECT * FROM permohonan_bazar WHERE id = " . $post_id . " LIMIT 1");
    if ($chk && $row = $chk->fetch_assoc()) {
        if (empty($catatan)) {
            $catatan = !empty($row['sebab_mohon_kemaskini']) ? $row['sebab_mohon_kemaskini'] : 'Pihak pengurusan membenarkan anda mengemas kini maklumat/dokumen permohonan.';
        }
        $up = $conn->prepare("UPDATE permohonan_bazar SET 
                                status = 'Perlu Kemaskini',
                                status_buka_kemaskini = 'Diluluskan',
                                catatan_kemaskini = ?,
                                diluluskan_oleh_superadmin = ?,
                                tarikh_lulus_kemaskini = NOW()
                              WHERE id = ?");
        if ($up) {
            $up->bind_param("ssi", $catatan, $namaSuper, $post_id);
            $up->execute();
            $up->close();

            // Dapatkan emel peniaga
            $targetEmail = $row['gmail'];
            if (!empty($row['username'])) {
                $pStmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                if ($pStmt) {
                    $pStmt->bind_param("s", $row['username']);
                    $pStmt->execute();
                    $pRes = $pStmt->get_result();
                    if ($pRow = $pRes->fetch_assoc()) {
                        if (!empty($pRow['email'])) $targetEmail = $pRow['email'];
                    }
                    $pStmt->close();
                }
            }
            // Hantar e-mel pemakluman kepada peniaga
            sendPermohonanEmail($targetEmail, $row['nama_penuh'], 'Perlu Kemaskini', $catatan, '', $row);
            logAuditActivity($conn, 'LULUS_BUKA_KEMASKINI', 'Super Admin membuka kemaskini bagi ' . ($row['nama_penuh'] ?? '') . ' | Catatan: ' . $catatan, $post_id);
        }
    }
    $redIc = !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '';
    safeRedirect('dashboard.php?page=semak&id=' . $post_id . $redIc . '&approved_kemaskini=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tolak_buka_kemaskini') {
    $post_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if (!verifyCsrfToken()) {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=csrf');
    }
    $catatan = trim($_POST['catatan_superadmin'] ?? '');
    $namaSuper = trim($_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Super Admin MPM'));
    $carian_ic = trim($_POST['no_kp'] ?? '');

    $up = $conn->prepare("UPDATE permohonan_bazar SET 
                            status_buka_kemaskini = 'Ditolak',
                            catatan_superadmin = ?,
                            diluluskan_oleh_superadmin = ?
                          WHERE id = ?");
    if ($up) {
        $up->bind_param("ssi", $catatan, $namaSuper, $post_id);
        $up->execute();
        $up->close();
        logAuditActivity($conn, 'TOLAK_BUKA_KEMASKINI', 'Super Admin menolak permintaan buka kemaskini | Catatan: ' . $catatan, $post_id);
    }
    $redIc = !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '';
    safeRedirect('dashboard.php?page=semak&id=' . $post_id . $redIc . '&rejected_kemaskini=1');
}

/* =========================================================
   HANDLE SEMAK ACTION (POST) - LULUS / TOLAK / KEMASKINI
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status'])) {
    require_once __DIR__ . '/../api/email_function.php';

    $post_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if (!verifyCsrfToken()) {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=csrf');
    }
    $status = trim($_POST['status'] ?? '');
    $catatan = trim($_POST['catatan'] ?? '');
    $email_content = trim($_POST['email_content'] ?? '');
    $disemak_oleh = trim($_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM'));

    if ($post_id <= 0 || empty($disemak_oleh)) {
        safeRedirect('dashboard.php?page=semak&error=invalid');
    }

    $allowedStatus = ['Diluluskan', 'Perlu Kemaskini', 'Ditolak'];
    if (!in_array($status, $allowedStatus, true)) {
        safeRedirect('dashboard.php?page=semak&error=status');
    }

    if (($status === 'Perlu Kemaskini' || $status === 'Ditolak') && $catatan === '') {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=catatan');
    }

    if ($status === 'Diluluskan' && $email_content === '') {
        $email_content = 'Permohonan telah disemak dan diluluskan.';
    }

    $chkSql = "SELECT id, gmail, username, nama_penuh, no_kp, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan, tahun_bazar, status FROM permohonan_bazar WHERE id = ? LIMIT 1";
    $chkStmt = mysqli_prepare($conn, $chkSql);
    mysqli_stmt_bind_param($chkStmt, 'i', $post_id);
    mysqli_stmt_execute($chkStmt);
    $permohonanRow = mysqli_fetch_assoc(mysqli_stmt_get_result($chkStmt));
    mysqli_stmt_close($chkStmt);

    if (!$permohonanRow) {
        safeRedirect('dashboard.php?page=semak&error=notfound');
    }

    // Sekat jika permohonan telah Diluluskan atau Ditolak (tidak boleh diedit balik)
    if ($permohonanRow['status'] === 'Diluluskan' || $permohonanRow['status'] === 'Ditolak') {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=finalized');
    }

    // Dapatkan alamat e-mel daripada profil peniaga berdaftar (jadual peniaga)
    $targetEmail = '';
    if (!empty($permohonanRow['username'])) {
        $pStmt = mysqli_prepare($conn, "SELECT email FROM peniaga WHERE username = ? LIMIT 1");
        if ($pStmt) {
            mysqli_stmt_bind_param($pStmt, 's', $permohonanRow['username']);
            mysqli_stmt_execute($pStmt);
            $pRes = mysqli_stmt_get_result($pStmt);
            if ($pRow = mysqli_fetch_assoc($pRes)) {
                $targetEmail = trim($pRow['email'] ?? '');
            }
            mysqli_stmt_close($pStmt);
        }
    }
    if (empty($targetEmail) && !empty($permohonanRow['gmail'])) {
        $pStmt = mysqli_prepare($conn, "SELECT email FROM peniaga WHERE email = ? LIMIT 1");
        if ($pStmt) {
            mysqli_stmt_bind_param($pStmt, 's', $permohonanRow['gmail']);
            mysqli_stmt_execute($pStmt);
            $pRes = mysqli_stmt_get_result($pStmt);
            if ($pRow = mysqli_fetch_assoc($pRes)) {
                $targetEmail = trim($pRow['email'] ?? '');
            }
            mysqli_stmt_close($pStmt);
        }
    }
    if (empty($targetEmail)) {
        $targetEmail = trim($permohonanRow['gmail']);
    }

    mysqli_begin_transaction($conn);
    try {
        if ($status === 'Diluluskan') {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = NULL, email_content = ?, sebab_ditolak = NULL WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $email_content, $post_id);
        } elseif ($status === 'Perlu Kemaskini') {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = ?, sebab_ditolak = NULL WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $catatan, $post_id);
        } else {
            $upSql = "UPDATE permohonan_bazar SET status = ?, tarikh_semakan = NOW(), disemak_oleh = ?, catatan_kemaskini = NULL, sebab_ditolak = ? WHERE id = ?";
            $upStmt = mysqli_prepare($conn, $upSql);
            mysqli_stmt_bind_param($upStmt, 'sssi', $status, $disemak_oleh, $catatan, $post_id);
        }

        if (!mysqli_stmt_execute($upStmt)) {
            mysqli_stmt_close($upStmt);
            throw new Exception('Status permohonan gagal dikemaskini.');
        }
        mysqli_stmt_close($upStmt);
        mysqli_commit($conn);

        logAuditActivity(
            $conn,
            'SEMAK_PERMOHONAN_' . strtoupper(str_replace(' ', '_', $status)),
            'Super Admin menetapkan status ' . $status . ' bagi ' . ($permohonanRow['nama_penuh'] ?? '') . ($catatan !== '' ? ' | Catatan: ' . $catatan : ''),
            $post_id
        );

        // Hantar e-mel pengesahan kelulusan/status permohonan automatik kepada peniaga
        sendPermohonanEmail(
            $targetEmail,
            $permohonanRow['nama_penuh'],
            $status,
            $catatan,
            $email_content,
            $permohonanRow
        );

        // Jika permohonan diluluskan, LAYAK dalam had kuota tapak lokasi & tarikh pengundian telah ditetapkan, hantar e-mel pengundian secara automatik
        if ($status === 'Diluluskan') {
            $thn = $permohonanRow['tahun_bazar'] ?? date('Y');
            $lok = $permohonanRow['lokasi_bazar'] ?? '';
            $quotaSemakData = getQuotaEligibilityData($conn, $thn);
            $isLayakTapak = !empty($quotaSemakData['by_id'][(int)$post_id]['is_layak']);

            if ($isLayakTapak) {
                $uStmt = $conn->prepare("
                    SELECT * FROM tetapan_pengundian 
                    WHERE tahun = ? AND (lokasi_bazar = ? OR lokasi_bazar = 'Semua Lokasi')
                    ORDER BY (lokasi_bazar = ?) DESC, id DESC LIMIT 1
                ");
                if ($uStmt) {
                    $uStmt->bind_param("sss", $thn, $lok, $lok);
                    $uStmt->execute();
                    $uRes = $uStmt->get_result();
                    if ($undianRow = $uRes->fetch_assoc()) {
                        sendPengundianEmail($targetEmail, $permohonanRow['nama_penuh'], $undianRow, $permohonanRow);
                        $conn->query("UPDATE permohonan_bazar SET emel_pengundian_dihantar = 1 WHERE id = " . (int)$post_id);
                    }
                    $uStmt->close();
                }
            }
        }

        $redIc = !empty($permohonanRow['no_kp']) ? '&no_kp=' . urlencode($permohonanRow['no_kp']) : '';
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . $redIc . '&updated=1');
    } catch (Exception $e) {
        mysqli_rollback($conn);
        die('Ralat: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}

/* =========================================================
   SENARAI LOKASI BAZAR (UNTUK PILIHAN SEMAKAN)
========================================================= */
$senaraiLokasiSemak = [];
$lokRes = $conn->query("SELECT id, nama_lokasi FROM lokasi_bazar WHERE aktif = 1 ORDER BY nama_lokasi ASC");
if ($lokRes) {
    while ($lr = $lokRes->fetch_assoc()) {
        $senaraiLokasiSemak[] = $lr;
    }
}

$carian_lokasi_id = isset($_GET['lokasi_id']) ? (int)$_GET['lokasi_id'] : (isset($_POST['lokasi_id']) ? (int)$_POST['lokasi_id'] : 0);
$carian_kategori = trim($_GET['kategori'] ?? ($_POST['kategori'] ?? ''));
$carian_jenis_petak = trim($_GET['jenis_petak'] ?? ($_POST['jenis_petak'] ?? ''));
$carian_ic = trim($_GET['no_kp'] ?? ($_POST['no_kp'] ?? ($_GET['cari_ic'] ?? ($_GET['cari'] ?? ''))));
$clean_ic = preg_replace('/[^0-9]/', '', $carian_ic);
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$matchedApps = [];
$ic_not_found = false;
$namaLokasiDipilih = '';

if ($carian_lokasi_id > 0) {
    foreach ($senaraiLokasiSemak as $sl) {
        if ((int)$sl['id'] === $carian_lokasi_id) {
            $namaLokasiDipilih = $sl['nama_lokasi'];
            break;
        }
    }
}

// Dapatkan senarai kategori jualan untuk tapisan
$senaraiKategoriSemak = [];
$kResSemak = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
if ($kResSemak) {
    while ($kRow = $kResSemak->fetch_assoc()) {
        $senaraiKategoriSemak[] = $kRow['kategori_jualan'];
    }
}
if (empty($senaraiKategoriSemak)) {
    $senaraiKategoriSemak = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
}

// Dapatkan senarai jenis / pilihan petak untuk tapisan
$senaraiJenisPetakSemak = [];
$jpResSemak = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
if ($jpResSemak) {
    while ($jpRow = $jpResSemak->fetch_assoc()) {
        $senaraiJenisPetakSemak[] = $jpRow['pilihan_petak'];
    }
}
if (empty($senaraiJenisPetakSemak)) {
    $senaraiJenisPetakSemak = ['1 Petak', '2 Petak', 'Petak Berbakar'];
}

/* =========================================================
   CARIAN MELALUI LOKASI BAZAR DAN NO. KAD PENGENALAN
========================================================= */
if ($clean_ic !== '') {
    $whereParts = ["(REPLACE(no_kp, '-', '') = ? OR no_kp = ?)"];
    $paramTypes = "ss";
    $paramValues = [$clean_ic, $carian_ic];

    if ($carian_lokasi_id > 0) {
        $whereParts[] = "(lokasi_id = ? OR lokasi_bazar = ?)";
        $paramTypes .= "is";
        $paramValues[] = $carian_lokasi_id;
        $paramValues[] = $namaLokasiDipilih;
    }
    if ($carian_kategori !== '' && $carian_kategori !== 'semua') {
        $whereParts[] = "kategori_jualan = ?";
        $paramTypes .= "s";
        $paramValues[] = $carian_kategori;
    }
    if ($carian_jenis_petak !== '' && $carian_jenis_petak !== 'semua') {
        $whereParts[] = "pilihan_petak = ?";
        $paramTypes .= "s";
        $paramValues[] = $carian_jenis_petak;
    }

    $whereSqlIc = implode(" AND ", $whereParts);
    $sqlIc = "
        SELECT id, no_kp, nama_penuh, no_telefon, lokasi_bazar, lokasi_id, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at 
        FROM permohonan_bazar 
        WHERE {$whereSqlIc}
        ORDER BY created_at DESC
    ";
    $stmtIc = $conn->prepare($sqlIc);
    if ($stmtIc) {
        $stmtIc->bind_param($paramTypes, ...$paramValues);
        $stmtIc->execute();
        $resIc = $stmtIc->get_result();
        while ($mRow = $resIc->fetch_assoc()) {
            $matchedApps[] = $mRow;
        }
        $stmtIc->close();
    }

    if (!empty($matchedApps)) {
        $foundInMatches = false;
        if ($id > 0) {
            foreach ($matchedApps as $m) {
                if ($m['id'] == $id) {
                    $foundInMatches = true;
                    break;
                }
            }
        }
        if (!$foundInMatches) {
            $id = (int)$matchedApps[0]['id'];
        }
        if ($carian_lokasi_id <= 0 && !empty($matchedApps[0]['lokasi_id'])) {
            $carian_lokasi_id = (int)$matchedApps[0]['lokasi_id'];
            foreach ($senaraiLokasiSemak as $sl) {
                if ((int)$sl['id'] === $carian_lokasi_id) {
                    $namaLokasiDipilih = $sl['nama_lokasi'];
                    break;
                }
            }
        }
    } else {
        $id = 0;
        $ic_not_found = true;
    }
}

/* =========================================================
   DAPATKAN REKOD BUTIRAN PENUH JIKA $id WUJUD
========================================================= */
$permohonan = null;
if ($id > 0) {
    $sql = "
        SELECT
            id,
            gmail,
            username,
            gambar_pemohon,
            ssm_pdf,
            buku_suntikan_tifoid_pdf,
            sijil_pengendali_makanan_pdf,
            nama_penuh,
            no_kp,
            no_kp_pdf,
            alamat,
            no_telefon,
            tarikh_suntikan,
            lokasi_bazar,
            lokasi_id,
            pilihan_petak,
            kategori_jualan,
            jenis_kategori_jualan,
            pengakuan,
            status,
            created_at,
            disemak_oleh,
            tarikh_semakan,
            tahun_bazar,
            catatan_kemaskini,
            sebab_ditolak,
            mohon_buka_kemaskini,
            status_buka_kemaskini,
            sebab_mohon_kemaskini,
            staf_mohon_kemaskini,
            tarikh_mohon_kemaskini,
            diluluskan_oleh_superadmin,
            tarikh_lulus_kemaskini,
            catatan_superadmin
        FROM permohonan_bazar
        WHERE id = ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $permohonan = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
    }

    if ($permohonan) {
        if (empty($carian_ic)) {
            $carian_ic = $permohonan['no_kp'];
            $clean_ic = preg_replace('/[^0-9]/', '', $carian_ic);
        }
        if ($carian_lokasi_id <= 0 && !empty($permohonan['lokasi_id'])) {
            $carian_lokasi_id = (int)$permohonan['lokasi_id'];
            foreach ($senaraiLokasiSemak as $sl) {
                if ((int)$sl['id'] === $carian_lokasi_id) {
                    $namaLokasiDipilih = $sl['nama_lokasi'];
                    break;
                }
            }
        }
        if (empty($matchedApps) && !empty($clean_ic)) {
            $stmtIc = $conn->prepare("
                SELECT id, no_kp, nama_penuh, no_telefon, lokasi_bazar, lokasi_id, kategori_jualan, jenis_kategori_jualan, status, created_at 
                FROM permohonan_bazar 
                WHERE REPLACE(no_kp, '-', '') = ? OR no_kp = ? 
                ORDER BY created_at DESC
            ");
            if ($stmtIc) {
                $stmtIc->bind_param("ss", $clean_ic, $carian_ic);
                $stmtIc->execute();
                $resIc = $stmtIc->get_result();
                while ($mRow = $resIc->fetch_assoc()) {
                    $matchedApps[] = $mRow;
                }
                $stmtIc->close();
            }
        }
    } else {
        $id = 0;
    }
}

/* =========================================================
   SENARAI PERMOHONAN TERKINI / DITAPIS (JIKA BELUM PILIH PERMOHONAN)
========================================================= */
$recentApps = [];
if ($id <= 0 && !$ic_not_found) {
    $whereRecent = [];
    $paramTypesR = "";
    $paramValuesR = [];

    if ($carian_lokasi_id > 0) {
        $whereRecent[] = "(lokasi_id = ? OR lokasi_bazar = ?)";
        $paramTypesR .= "is";
        $paramValuesR[] = $carian_lokasi_id;
        $paramValuesR[] = $namaLokasiDipilih;
    }
    if ($carian_kategori !== '' && $carian_kategori !== 'semua') {
        $whereRecent[] = "kategori_jualan = ?";
        $paramTypesR .= "s";
        $paramValuesR[] = $carian_kategori;
    }
    if ($carian_jenis_petak !== '' && $carian_jenis_petak !== 'semua') {
        $whereRecent[] = "pilihan_petak = ?";
        $paramTypesR .= "s";
        $paramValuesR[] = $carian_jenis_petak;
    }

    $whereClauseRecent = !empty($whereRecent) ? ("WHERE " . implode(" AND ", $whereRecent)) : "";
    $sqlRecent = "
        SELECT id, nama_penuh, no_kp, no_telefon, lokasi_bazar, lokasi_id, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at
        FROM permohonan_bazar
        {$whereClauseRecent}
        ORDER BY created_at DESC
        LIMIT 50
    ";

    if (!empty($paramValuesR)) {
        $stmtRecent = $conn->prepare($sqlRecent);
        if ($stmtRecent) {
            $stmtRecent->bind_param($paramTypesR, ...$paramValuesR);
            $stmtRecent->execute();
            $resRecent = $stmtRecent->get_result();
            while ($rRow = $resRecent->fetch_assoc()) {
                $recentApps[] = $rRow;
            }
            $stmtRecent->close();
        }
    } else {
        $resRecent = $conn->query($sqlRecent);
        if ($resRecent) {
            while ($rRow = $resRecent->fetch_assoc()) {
                $recentApps[] = $rRow;
            }
        }
    }
}

/* =========================================================
   HELPER FUNCTIONS
========================================================= */
function detailValue($value)
{
    if ($value === null || trim((string)$value) === '') {
        return '<span class="not-available">-</span>';
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function statusClass($status)
{
    switch ($status) {
        case 'Menunggu Semakan':
            return 'status-menunggu';
        case 'Perlu Kemaskini':
        case 'Kemaskini':
            return 'status-kemaskini';
        case 'Diluluskan':
            return 'status-diluluskan';
        case 'Ditolak':
            return 'status-ditolak';
        default:
            return 'status-default';
    }
}

function badgeStatus($status)
{
    if ($status === 'Menunggu Semakan') {
        return '<span class="status-badge status-menunggu">Menunggu Semakan</span>';
    }
    if ($status === 'Perlu Kemaskini' || $status === 'Menunggu Kemaskini' || $status === 'Kemaskini') {
        return '<span class="status-badge status-kemaskini">Perlu Kemaskini</span>';
    }
    if ($status === 'Diluluskan') {
        return '<span class="status-badge status-diluluskan">Diluluskan</span>';
    }
    if ($status === 'Ditolak') {
        return '<span class="status-badge status-ditolak">Ditolak</span>';
    }
    return '<span class="status-badge status-default">' . htmlspecialchars((string)$status, ENT_QUOTES, 'UTF-8') . '</span>';
}

function documentLink($file, $label, $username)
{
    if (empty($file)) {
        return '
            <div class="document-empty">
                <i class="bi bi-file-earmark-x"></i>
                <span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ' (Tiada)</span>
            </div>
        ';
    }

    $safeUsername = preg_replace('/[^A-Za-z0-9_\-]/', '_', $username);
    $fileName = basename($file);
    $file_url = '../uploads/permohonan/' . $safeUsername . '/' . $fileName;

    return '
        <a 
            href="' . htmlspecialchars($file_url, ENT_QUOTES, 'UTF-8') . '" 
            target="_blank"
            class="document-btn">
            <i class="bi bi-file-earmark-pdf"></i>
            <span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>
            <i class="bi bi-box-arrow-up-right document-arrow"></i>
        </a>
    ';
}

if ($permohonan) {
    $status = $permohonan['status'] ?? '';
    $nama_penuh = $permohonan['nama_penuh'] ?? '';
    $no_kp = $permohonan['no_kp'] ?? '';
    $gmail = $permohonan['gmail'] ?? '';
    $username = $permohonan['username'] ?? '';
    $no_telefon = $permohonan['no_telefon'] ?? '';
    $tarikh_suntikan = $permohonan['tarikh_suntikan'] ?? '';
    $alamat = $permohonan['alamat'] ?? '';
    $lokasi_bazar = $permohonan['lokasi_bazar'] ?? '';
    $pilihan_petak = $permohonan['pilihan_petak'] ?? '1 Petak';
    $kategori_jualan = $permohonan['kategori_jualan'] ?? '';
    $jenis_kategori_jualan = $permohonan['jenis_kategori_jualan'] ?? '';
    $created_at = $permohonan['created_at'] ?? '';
    $gambar_pemohon = $permohonan['gambar_pemohon'] ?? '';
    $ssm_pdf = $permohonan['ssm_pdf'] ?? '';
    $no_kp_pdf = $permohonan['no_kp_pdf'] ?? '';
    $buku_tifoid_pdf = $permohonan['buku_suntikan_tifoid_pdf'] ?? '';
    $sijil_makanan_pdf = $permohonan['sijil_pengendali_makanan_pdf'] ?? '';
}
?>

<style>
    /* =========================================================
       LAYOUT DETAIL PAGE
    ========================================================= */
    .detail-page {
        width: 100%;
        max-width: 1180px;
        margin: 0 auto;
        padding-bottom: 30px;
        color: #263B3A;
    }

    .detail-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 20px;
    }

    .detail-back {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        color: #657572;
        text-decoration: none;
        font-size: 13px;
        font-weight: 600;
    }

    .detail-back:hover {
        color: #2F8178;
    }

    .detail-back i {
        font-size: 15px;
    }

    .detail-title-area {
        text-align: right;
    }

    .detail-title-area h2 {
        margin: 0;
        color: #263B3A;
        font-size: 22px;
        font-weight: 700;
        line-height: 1.3;
    }

    .detail-title-area p {
        margin: 4px 0 0;
        color: #899592;
        font-size: 12px;
    }

    /* =========================================================
       KOTAK CARIAN NO. KAD PENGENALAN (IC SEARCH BOX)
    ========================================================= */
    .search-ic-card {
        background: #ffffff;
        border: 1px solid #E1E8E6;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.03);
    }

    .search-ic-header {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 18px;
    }

    .search-ic-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        background: #EDF5F3;
        color: #2F8178;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }

    .search-ic-header h2 {
        font-size: 1.25rem;
        font-weight: 700;
        color: #1e293b;
        margin: 0 0 4px 0;
    }

    .search-ic-header p {
        font-size: 0.88rem;
        color: #64748b;
        margin: 0;
    }

    .search-ic-form {
        display: flex;
        gap: 12px;
        align-items: center;
        flex-wrap: wrap;
        max-width: 600px;
    }

    .search-ic-input-group {
        display: flex;
        align-items: center;
        flex: 1;
        min-width: 260px;
        max-width: 420px;
        position: relative;
    }

    .search-ic-addon {
        position: absolute;
        left: 14px;
        color: #94a3b8;
        font-size: 16px;
        pointer-events: none;
    }

    .search-ic-input {
        width: 100%;
        padding: 10px 14px 10px 40px;
        font-size: 0.95rem;
        font-weight: 500;
        letter-spacing: 0.3px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: #0f172a;
        transition: all 0.2s ease;
        font-family: inherit;
    }

    .search-ic-input:focus {
        outline: none;
        border-color: #2F8178;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.15);
    }

    .search-ic-btn {
        padding: 10px 22px;
        background: #2F8178;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        font-size: 0.92rem;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .search-ic-btn:hover {
        background: #236760;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(47, 129, 120, 0.25);
    }

    .search-ic-btn-reset {
        padding: 10px 16px;
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.92rem;
        font-weight: 500;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .search-ic-btn-reset:hover {
        background: #e2e8f0;
        color: #1e293b;
    }

    /* Multi Application Pill Switcher */
    .multi-app-pill-container {
        background: #F0F8F5;
        border: 1px solid #D7EAE4;
        border-radius: 10px;
        padding: 12px 16px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .multi-app-pill-title {
        font-size: 0.88rem;
        font-weight: 600;
        color: #34766B;
    }

    .multi-app-pill {
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .multi-app-pill:hover {
        border-color: #2F8178;
        color: #2F8178;
    }

    .multi-app-pill.active {
        background: #2F8178;
        color: #ffffff;
        border-color: #2F8178;
        box-shadow: 0 2px 6px rgba(47, 129, 120, 0.25);
    }

    /* =========================================================
       CURRENT STATUS
    ========================================================= */
    .current-status {
        display: flex;
        align-items: center;
        padding: 13px 16px;
        margin-bottom: 14px;
        background: #FFFFFF;
        border: 1px solid #E2E9E7;
        border-radius: 9px;
    }

    .current-status-left {
        display: flex;
        align-items: center;
        gap: 11px;
    }

    .current-status-icon {
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 7px;
        background: #EDF5F3;
        color: #2F8178;
        font-size: 16px;
    }

    .current-status-title {
        margin-bottom: 4px;
        color: #7C8986;
        font-size: 11px;
        font-weight: 600;
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        min-height: 25px;
        padding: 4px 10px;
        border-radius: 5px;
        font-size: 12px;
        font-weight: 700;
    }

    .status-menunggu {
        background: #FFF5DD;
        color: #927016;
    }

    .status-kemaskini {
        background: #EEF2FA;
        color: #536A9C;
    }

    .status-diluluskan {
        background: #EAF5EE;
        color: #33764F;
    }

    .status-ditolak {
        background: #FBEDED;
        color: #9D5252;
    }

    .status-default {
        background: #F0F3F2;
        color: #687673;
    }

    /* =========================================================
       DETAIL CARDS (Gambar 1 & 2)
    ========================================================= */
    .detail-card,
    .review-card {
        background: #FFFFFF;
        border: 1px solid #E1E8E6;
        border-radius: 9px;
        margin-bottom: 14px;
        overflow: hidden;
    }

    .detail-card-header {
        display: flex;
        align-items: center;
        gap: 9px;
        height: 48px;
        padding: 0 16px;
        background: #FAFCFB;
        border-bottom: 1px solid #E8EEEC;
    }

    .detail-card-header i {
        width: 27px;
        height: 27px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        background: #EDF5F3;
        color: #2F8178;
        font-size: 14px;
    }

    .detail-card-header h3 {
        margin: 0;
        color: #30413F;
        font-size: 13.5px;
        font-weight: 700;
    }

    .detail-card-body {
        padding: 4px 16px 6px;
    }

    .info-grid {
        width: 100%;
    }

    .info-item {
        display: grid;
        grid-template-columns: 180px minmax(0, 1fr);
        align-items: start;
        min-height: 42px;
        padding: 9px 0;
        border-bottom: 1px solid #EEF2F1;
    }

    .info-item:last-child {
        border-bottom: none;
    }

    .info-item.full {
        grid-column: auto;
    }

    .info-label {
        padding-right: 20px;
        color: #71817E;
        font-size: 12.5px;
        font-weight: 600;
        line-height: 1.45;
    }

    .info-value {
        color: #263B3A;
        font-size: 13px;
        font-weight: 600;
        line-height: 1.45;
        word-break: break-word;
    }

    .not-available {
        color: #A3B1AE;
        font-weight: 500;
    }

    /* =========================================================
       DOKUMEN SOKONGAN
    ========================================================= */
    .document-list {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 12px;
        padding: 12px 0 14px;
    }

    .document-btn {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 10px 12px;
        background: #FFFFFF;
        border: 1px solid #DFE6E4;
        border-radius: 8px;
        color: #2F8178;
        text-decoration: none;
        font-size: 12.5px;
        font-weight: 600;
        transition: 0.15s ease;
    }

    .document-btn:hover {
        background: #F4F9F7;
        border-color: #BED5CF;
        color: #226760;
    }

    .document-btn i:first-child {
        color: #E24C4C;
        font-size: 15px;
    }

    .document-btn span {
        flex: 1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        color: #2A3C3A;
    }

    .document-arrow {
        color: #9FB2AE;
        font-size: 11px;
    }

    .document-empty {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 12px;
        background: #FAFCFB;
        border: 1px dashed #D6E0DD;
        border-radius: 8px;
        color: #95A5A1;
        font-size: 12px;
        font-weight: 500;
    }

    .document-empty i {
        font-size: 14px;
        color: #B5C3C0;
    }

    /* =========================================================
       SEMAKAN PERMOHONAN (ACTION BUTTONS)
    ========================================================= */
    .review-body {
        padding: 14px 16px 16px;
    }

    .review-description {
        margin: 0 0 14px;
        color: #6F7F7C;
        font-size: 12.5px;
        line-height: 1.5;
    }

    .review-actions {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .review-form {
        margin: 0;
    }

    .review-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        height: 36px;
        padding: 0 16px;
        border-radius: 7px;
        border: 1px solid transparent;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        transition: 0.15s ease;
    }

    .review-btn.approve {
        background: #EAF5EE;
        border-color: #CBE6D5;
        color: #2F7C4E;
    }

    .review-btn.approve:hover {
        background: #DCF0E3;
        border-color: #B4DEC2;
        color: #23653E;
    }

    .review-btn.reject {
        background: #FBEDED;
        border-color: #F3D2D2;
        color: #A34848;
    }

    .review-btn.reject:hover {
        background: #F8DFDF;
        border-color: #E8BCBC;
        color: #8C3737;
    }

    /* =========================================================
       TABEL REKOD PERMOHONAN
    ========================================================= */
    .table-card {
        background: #FFFFFF;
        border: 1px solid #E1E8E6;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02);
    }

    .table-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 18px 24px;
        border-bottom: 1px solid #EEF2F1;
    }

    .table-header h2 {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 700;
        color: #1e293b;
    }

    .total-record {
        font-size: 0.85rem;
        font-weight: 600;
        color: #64748b;
        background: #f1f5f9;
        padding: 4px 10px;
        border-radius: 6px;
    }

    .table-wrapper {
        width: 100%;
        overflow-x: auto;
    }

    .application-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .application-table th {
        background: #f8fafc;
        padding: 12px 16px;
        font-weight: 700;
        color: #475569;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .application-table td {
        padding: 14px 16px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #334155;
    }

    .application-table tr:hover td {
        background: #f8fafc;
    }

    .applicant-name {
        font-weight: 700;
        color: #0f172a;
    }

    .applicant-phone {
        font-size: 12px;
        color: #64748b;
    }

    .category-main {
        font-weight: 600;
        color: #1e293b;
        display: block;
    }

    .category-sub {
        font-size: 12px;
        color: #64748b;
        display: block;
    }

    .btn-view-ic {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 14px;
        background: #ffffff;
        border: 1px solid #2F8178;
        border-radius: 6px;
        color: #2F8178;
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s;
        white-space: nowrap;
    }

    .btn-view-ic:hover {
        background: #2F8178;
        color: #ffffff;
    }

    .detail-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
    }

    .detail-alert.success {
        background: #F0F8F5;
        border: 1px solid #D7EAE4;
        color: #34766B;
    }

    @media (max-width: 992px) {
        .document-list {
            grid-template-columns: repeat(2, 1fr);
        }
        .info-item {
            grid-template-columns: 140px minmax(0, 1fr);
        }
    }

    @media (max-width: 576px) {
        .document-list {
            grid-template-columns: 1fr;
        }
        .info-item {
            grid-template-columns: 1fr;
            gap: 4px;
        }
        .info-label {
            padding-right: 0;
        }
    }
</style>

<div class="detail-page">

    <!-- Header Tajuk Halaman -->
    <div class="detail-top mb-3">
        <div>
            <h2 style="font-size: 1.45rem; font-weight: 800; color: #1e293b; margin: 0;">Semak Permohonan</h2>
            <p style="color: #64748b; font-size: 0.88rem; margin: 4px 0 0 0;">Semakan maklumat permohonan, dokumen sokongan, dan status kelulusan melalui No. Kad Pengenalan pemohon.</p>
        </div>
        <?php if ($id > 0): ?>
            <div>
                <?php
                $backParams = ['page' => 'semak'];
                if ($carian_lokasi_id > 0) $backParams['lokasi_id'] = $carian_lokasi_id;
                if (!empty($carian_kategori)) $backParams['kategori'] = $carian_kategori;
                if (!empty($carian_jenis_petak)) $backParams['jenis_petak'] = $carian_jenis_petak;
                if (!empty($carian_ic)) $backParams['no_kp'] = $carian_ic;
                ?>
                <a href="dashboard.php?<?php echo http_build_query($backParams); ?>" class="search-ic-btn-reset">
                    <i class="bi bi-arrow-left"></i> Kembali ke Senarai
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- NOTIFIKASI PERMINTAAN BUKA KEMASKINI DARIPADA STAF UNTUK SUPER ADMIN -->
    <?php
    $pendingStaffRequests = $conn->query("
        SELECT id, nama_penuh, no_kp, lokasi_bazar, staf_mohon_kemaskini, tarikh_mohon_kemaskini, sebab_mohon_kemaskini 
        FROM permohonan_bazar 
        WHERE status_buka_kemaskini = 'Menunggu Kelulusan'
        ORDER BY tarikh_mohon_kemaskini DESC
    ");
    $pendingStaffCount = ($pendingStaffRequests) ? $pendingStaffRequests->num_rows : 0;
    ?>
    <?php if ($pendingStaffCount > 0 && $id <= 0): ?>
        <div class="alert alert-warning mb-4 shadow-sm" style="background: #fffbeb; border: 1.5px solid #f59e0b; border-radius: 12px; padding: 16px;">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                <div style="font-weight: 800; color: #b45309; font-size: 0.98rem; display: flex; align-items: center; gap: 8px;">
                    <i class="bi bi-bell-fill text-warning" style="font-size: 1.2rem;"></i>
                    <span>Terdapat <?= $pendingStaffCount ?> Permohonan Buka Kemaskini Daripada Staf Menunggu Kelulusan</span>
                </div>
                <span class="badge bg-warning text-dark fw-bold"><?= $pendingStaffCount ?> Menunggu</span>
            </div>
            <p style="font-size: 0.84rem; color: #92400e; margin-bottom: 10px;">
                Staf MPM telah memohon kebenaran untuk membuka sesi kemaskini permohonan peniaga selepas tarikh tutup. Klik pada pemohon di bawah untuk membuat tindakan kelulusan:
            </p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered bg-white mb-0" style="font-size: 0.83rem;">
                    <thead style="background: #fef3c7;">
                        <tr>
                            <th>Pemohon</th>
                            <th>No. Kad Pengenalan</th>
                            <th>Lokasi Bazar</th>
                            <th>Sebab / Dokumen</th>
                            <th>Staf Memohon</th>
                            <th style="width: 110px;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($psr = $pendingStaffRequests->fetch_assoc()): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($psr['nama_penuh']) ?></td>
                                <td><?= htmlspecialchars($psr['no_kp']) ?></td>
                                <td><?= htmlspecialchars($psr['lokasi_bazar']) ?></td>
                                <td style="max-width: 250px;"><?= htmlspecialchars($psr['sebab_mohon_kemaskini']) ?></td>
                                <td><?= htmlspecialchars($psr['staf_mohon_kemaskini'] ?? 'Staf') ?></td>
                                <td>
                                    <a href="dashboard.php?page=semak&id=<?= (int)$psr['id'] ?>&no_kp=<?= urlencode($psr['no_kp']) ?>" class="btn btn-sm btn-warning fw-bold py-0 px-2" style="font-size: 0.78rem;">
                                        Semak &amp; Lulus
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- =========================================================
         KOTAK TAPISAN & CARIAN SEMAKAN PERMOHONAN
    ========================================================= -->
    <div class="search-ic-card">
        <div class="search-ic-header">
            <div class="search-ic-icon">
                <i class="bi bi-funnel-fill"></i>
            </div>
            <div>
                <h2>Semakan &amp; Tapisan Permohonan</h2>
                <p>Tapis senarai permohonan mengikut <strong>Lokasi Bazar</strong>, <strong>Kategori Jualan</strong>, <strong>Jenis Petak</strong>, atau masukkan <strong>No. Kad Pengenalan</strong> pemohon.</p>
            </div>
        </div>
        <form method="GET" action="dashboard.php" class="search-ic-form" style="max-width: 100%;">
            <input type="hidden" name="page" value="semak">
            
            <div class="row g-2 w-100 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label fw-bold text-dark small mb-1" style="font-size:0.83rem;">
                        <i class="bi bi-geo-alt-fill text-danger me-1"></i> Lokasi Bazar
                    </label>
                    <select name="lokasi_id" id="semak_lokasi_id" class="form-select" style="font-size:0.90rem; height:44px; border-radius:8px; border:1.5px solid #cbd5e1;">
                        <option value="">-- Semua Lokasi Bazar --</option>
                        <?php foreach ($senaraiLokasiSemak as $lokOpt): ?>
                            <option value="<?php echo (int)$lokOpt['id']; ?>" <?php echo ($carian_lokasi_id === (int)$lokOpt['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($lokOpt['nama_lokasi']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label fw-bold text-dark small mb-1" style="font-size:0.83rem;">
                        <i class="bi bi-tags-fill text-primary me-1"></i> Kategori Jualan
                    </label>
                    <select name="kategori" id="semak_kategori" class="form-select" style="font-size:0.90rem; height:44px; border-radius:8px; border:1.5px solid #cbd5e1;">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($senaraiKategoriSemak as $katOpt): ?>
                            <option value="<?php echo htmlspecialchars($katOpt); ?>" <?php echo ($carian_kategori === $katOpt) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($katOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label fw-bold text-dark small mb-1" style="font-size:0.83rem;">
                        <i class="bi bi-shop text-success me-1"></i> Jenis Petak
                    </label>
                    <select name="jenis_petak" id="semak_jenis_petak" class="form-select" style="font-size:0.90rem; height:44px; border-radius:8px; border:1.5px solid #cbd5e1;">
                        <option value="">-- Semua Jenis Petak --</option>
                        <?php foreach ($senaraiJenisPetakSemak as $jpOpt): ?>
                            <option value="<?php echo htmlspecialchars($jpOpt); ?>" <?php echo ($carian_jenis_petak === $jpOpt) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($jpOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label fw-bold text-dark small mb-1" style="font-size:0.83rem;">
                        <i class="bi bi-card-heading text-secondary me-1"></i> No. Kad Pengenalan
                    </label>
                    <div class="search-ic-input-group" style="max-width: 100%; min-width: 100%;">
                        <span class="search-ic-addon"><i class="bi bi-search"></i></span>
                        <input type="text" 
                               name="no_kp" 
                               id="semak_no_kp"
                               class="search-ic-input" 
                               placeholder="Cth: 090909090909" 
                               value="<?php echo htmlspecialchars($carian_ic); ?>">
                    </div>
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="search-ic-btn flex-grow-1" style="height:44px; justify-content:center;">
                        <i class="bi bi-funnel me-1"></i> Tapis
                    </button>
                    <?php if (!empty($carian_ic) || $carian_lokasi_id > 0 || !empty($carian_kategori) || !empty($carian_jenis_petak) || $id > 0): ?>
                        <a href="dashboard.php?page=semak" class="search-ic-btn-reset d-inline-flex align-items-center justify-content-center" style="height:44px; width:44px;" title="Reset Tapisan">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- =========================================================
         NOTIS STATUS DIMUKTAMADKAN / ERROR
    ========================================================= -->
    <?php if (isset($_GET['error']) && $_GET['error'] === 'finalized'): ?>
        <div class="alert alert-danger d-flex align-items-center my-3 shadow-sm" style="border-radius:12px; background:#fef2f2; border:1px solid #fecaca;">
            <i class="bi bi-shield-lock-fill fs-3 text-danger me-3"></i>
            <div>
                <div class="fw-bold text-danger" style="font-size: 1rem;">Tindakan Disekat: Permohonan Telah Dimuktamadkan</div>
                <div class="text-muted small">Permohonan ini telah berstatus <strong>Diluluskan</strong> atau <strong>Ditolak</strong>. Mengikut ketetapan sistem, permohonan yang telah selesai dinilai tidak boleh diubah semula.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- =========================================================
         NOTIS JIKA IC TIDAK DIJUMPAI
    ========================================================= -->
    <?php if ($ic_not_found): ?>
        <div class="alert alert-warning d-flex align-items-center my-4 shadow-sm" style="border-radius:12px; background:#fffbeb; border:1px solid #fde68a;">
            <i class="bi bi-exclamation-triangle-fill fs-3 text-warning me-3"></i>
            <div>
                <div class="fw-bold text-dark" style="font-size: 1rem;">Tiada Rekod Permohonan Dijumpai</div>
                <div class="text-muted small">
                    Tiada permohonan ditemui bagi No. Kad Pengenalan <strong><?php echo htmlspecialchars($carian_ic); ?></strong>
                    <?php if (!empty($namaLokasiDipilih)): ?>
                        di lokasi <strong><?php echo htmlspecialchars($namaLokasiDipilih); ?></strong>.
                    <?php else: ?>
                        .
                    <?php endif; ?>
                    Sila pastikan pilihan lokasi dan nombor kad pengenalan adalah betul.
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- =========================================================
         PAPARAN PENUH (FULL DETAILS) SEPERTI GAMBAR 1 & GAMBAR 2
    ========================================================= -->
    <?php if ($id > 0 && $permohonan): ?>

        <?php if (isset($_GET['updated']) && $_GET['updated'] == '1'): ?>
            <div class="detail-alert success mb-3">
                <i class="bi bi-check-circle-fill"></i>
                <div>Status permohonan berjaya dikemaskini. Email makluman rasmi telah dihantar kepada pemohon.</div>
            </div>
        <?php endif; ?>



        <!-- 1. STATUS PERMOHONAN (GAMBAR 1) -->
        <div class="current-status">
            <div class="current-status-left">
                <div class="current-status-icon">
                    <i class="bi bi-clipboard-check"></i>
                </div>
                <div>
                    <div class="current-status-title">Status Permohonan</div>
                    <span class="status-badge <?php echo statusClass($status); ?>">
                        <?php echo detailValue($status); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- 2. MAKLUMAT PEMOHON (GAMBAR 1) -->
        <div class="detail-card">
            <div class="detail-card-header">
                <i class="bi bi-person"></i>
                <h3>Maklumat Pemohon</h3>
            </div>
            <div class="detail-card-body">
                <?php if (!empty($gambar_pemohon)): 
                    $safeUser = preg_replace('/[^A-Za-z0-9_\-]/', '_', $username);
                    $photoUrl = '../uploads/permohonan/' . $safeUser . '/' . basename($gambar_pemohon);
                ?>
                    <div class="d-flex align-items-center gap-3 p-3 my-2 rounded-3" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                        <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" title="Klik untuk lihat gambar penuh">
                            <img src="<?php echo htmlspecialchars($photoUrl); ?>" alt="Gambar Pemohon" style="width:90px; height:115px; object-fit:cover; border-radius:8px; border:2px solid #16a34a; box-shadow:0 3px 8px rgba(0,0,0,0.08);">
                        </a>
                        <div>
                            <span class="badge bg-success text-white px-2 py-1 mb-1" style="font-size:0.75rem;">
                                <i class="bi bi-person-bounding-box me-1"></i> Gambar Rasmi Pemohon
                            </span>
                            <div class="fw-bold text-dark mt-1" style="font-size:1.05rem;"><?php echo htmlspecialchars($nama_penuh); ?></div>
                            <div class="text-muted small">No. Kad Pengenalan: <strong><?php echo htmlspecialchars($no_kp); ?></strong></div>
                            <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" class="btn btn-sm btn-outline-success mt-2" style="font-size:0.75rem; border-radius:6px;">
                                <i class="bi bi-arrows-fullscreen me-1"></i> Buka Gambar Penuh
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning py-2 px-3 my-2 small d-flex align-items-center gap-2" style="border-radius:8px;">
                        <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                        <span>Tiada gambar pemohon dimuat naik bagi permohonan ini.</span>
                    </div>
                <?php endif; ?>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Nama Penuh</div>
                        <div class="info-value"><?php echo detailValue($nama_penuh); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">No. Kad Pengenalan</div>
                        <div class="info-value"><?php echo detailValue($no_kp); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value"><?php echo detailValue($username); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">No. Telefon</div>
                        <div class="info-value"><?php echo detailValue($no_telefon); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Gmail</div>
                        <div class="info-value"><?php echo detailValue($gmail); ?></div>
                    </div>
                    <div class="info-item full">
                        <div class="info-label">Alamat</div>
                        <div class="info-value"><?php echo detailValue($alamat); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Tarikh Permohonan</div>
                        <div class="info-value"><?php echo detailValue($created_at); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Tarikh Suntikan Anti-Tifoid</div>
                        <div class="info-value"><?php echo !empty($tarikh_suntikan) ? date('d/m/Y', strtotime($tarikh_suntikan)) : '-'; ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. MAKLUMAT PERNIAGAAN (GAMBAR 2) -->
        <div class="detail-card">
            <div class="detail-card-header">
                <i class="bi bi-shop"></i>
                <h3>Maklumat Perniagaan</h3>
            </div>
            <div class="detail-card-body">
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Lokasi Bazar</div>
                        <div class="info-value"><?php echo detailValue($lokasi_bazar); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Pilihan Petak</div>
                        <div class="info-value">
                            <span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1" style="font-size:0.85rem;">
                                <?php echo detailValue($pilihan_petak); ?>
                            </span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Kategori Jualan</div>
                        <div class="info-value"><?php echo detailValue($kategori_jualan); ?></div>
                    </div>
                    <div class="info-item full">
                        <div class="info-label">Jenis Kategori / Produk</div>
                        <div class="info-value"><?php echo detailValue($jenis_kategori_jualan); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. DOKUMEN SOKONGAN (GAMBAR 2) -->
        <div class="detail-card">
            <div class="detail-card-header">
                <i class="bi bi-file-earmark-pdf"></i>
                <h3>Dokumen Sokongan</h3>
            </div>
            <div class="detail-card-body">
                <div class="document-list">
                    <?php if (!empty($gambar_pemohon)): ?>
                        <?php echo documentLink($gambar_pemohon, 'Gambar Pemohon', $username); ?>
                    <?php endif; ?>
                    <?php echo documentLink($no_kp_pdf, 'Salinan MyKad', $username); ?>
                    <?php echo documentLink($ssm_pdf, 'Salinan SSM', $username); ?>
                    <?php echo documentLink($buku_tifoid_pdf, 'Buku Suntikan Anti-Tifoid', $username); ?>
                    <?php echo documentLink($sijil_makanan_pdf, 'Sijil Pengendali Makanan', $username); ?>
                </div>
            </div>
        </div>

        <!-- 5. SEMAKAN PERMOHONAN (GAMBAR 2) -->
        <div class="review-card">
            <div class="detail-card-header">
                <i class="bi bi-check2-square"></i>
                <h3>Semakan Permohonan</h3>
            </div>
            <div class="review-body">
                <?php
                $isClosedSemak = isTarikhTutupPermohonan($permohonan['tahun_bazar'] ?? null);
                $stBuka = $permohonan['status_buka_kemaskini'] ?? 'Tiada';
                ?>

                <?php if (isset($_GET['approved_kemaskini'])): ?>
                    <div style="background: #f0fdf4; border: 1.5px solid #86efac; color: #166534; padding: 12px 16px; border-radius: 10px; margin-bottom: 15px; font-size: 0.88rem; display: flex; align-items: center; gap: 8px;">
                        <i class="bi bi-check-circle-fill" style="font-size: 1.2rem; color: #16a34a;"></i>
                        <span>Kebenaran buka kemaskini berjaya <strong>diluluskan</strong>. Notifikasi e-mel telah dihantar secara automatik kepada peniaga.</span>
                    </div>
                <?php elseif (isset($_GET['rejected_kemaskini'])): ?>
                    <div style="background: #fef2f2; border: 1.5px solid #fca5a5; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 15px; font-size: 0.88rem; display: flex; align-items: center; gap: 8px;">
                        <i class="bi bi-x-circle-fill" style="font-size: 1.2rem; color: #dc2626;"></i>
                        <span>Permintaan buka kemaskini daripada staf telah <strong>ditolak</strong>.</span>
                    </div>
                <?php endif; ?>

                <?php if ($isClosedSemak): ?>
                    <div style="background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 10px 14px; border-radius: 9px; font-size: 0.84rem; margin-bottom: 14px; display: flex; align-items: flex-start; gap: 8px; line-height: 1.45;">
                        <i class="bi bi-clock-history text-warning" style="font-size: 1.15rem; flex-shrink: 0; margin-top: 1px;"></i>
                        <div>
                            <strong>Tempoh Permohonan Telah Ditutup.</strong> Sebagai Super Admin, anda mempunyai kuasa penuh untuk meluluskan permohonan staf bagi membuka sesi kemaskini khas kepada peniaga.
                        </div>
                    </div>
                <?php endif; ?>

                <!-- TINDAKAN KELULUSAN BUKA KEMASKINI JIKA DIMOHON STAF -->
                <?php if ($stBuka === 'Menunggu Kelulusan'): ?>
                    <div style="background: #fffbeb; border: 2px solid #f59e0b; padding: 18px; border-radius: 12px; margin-bottom: 18px; text-align: left; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.15);">
                        <div style="font-weight: 800; color: #b45309; font-size: 1.02rem; display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-exclamation-triangle-fill" style="font-size: 1.25rem;"></i> Permohonan Buka Kemaskini Daripada Staf (Selepas Tarikh Tutup)
                        </div>
                        <p style="font-size: 0.86rem; color: #78350f; margin: 6px 0 10px; line-height: 1.5;">
                            Staf MPM telah memohon kebenaran Super Admin untuk membenarkan peniaga mengemas kini permohonan ini.
                        </p>
                        <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 8px; padding: 12px; margin-bottom: 14px;">
                            <div style="font-size: 0.85rem; color: #1e293b;">
                                <strong>Catatan / Sebab Dari Staf:</strong>
                                <div style="color: #334155; margin-top: 3px; font-style: italic;">
                                    "<?= htmlspecialchars($permohonan['sebab_mohon_kemaskini'] ?? '-') ?>"
                                </div>
                            </div>
                            <div style="font-size: 0.78rem; color: #854d0e; margin-top: 6px; border-top: 1px dashed #fde68a; padding-top: 6px;">
                                Dimohon oleh: <strong><?= htmlspecialchars($permohonan['staf_mohon_kemaskini'] ?? 'Staf') ?></strong> pada <?= !empty($permohonan['tarikh_mohon_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_mohon_kemaskini'])) : '-' ?>
                            </div>
                        </div>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <!-- LULUSKAN PERMOHONAN STAF -->
                            <form method="POST" action="dashboard.php?page=semak&id=<?= (int)$id ?><?= !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '' ?>" style="margin: 0;" onsubmit="return confirm('Adakah anda pasti mahu meluluskan pembukaan kemaskini bagi peniaga ini?\n\nSistem akan mengemas kini status kepada Perlu Kemaskini dan menghantar e-mel pemakluman kepada pemohon.');">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="lulus_buka_kemaskini">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <input type="hidden" name="no_kp" value="<?= htmlspecialchars($carian_ic ?? '') ?>">
                                <input type="hidden" name="catatan_kemaskini" value="<?= htmlspecialchars($permohonan['sebab_mohon_kemaskini'] ?? '') ?>">
                                <button type="submit" style="padding: 10px 20px; border: none; background: #059669; color: #ffffff; border-radius: 9px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; box-shadow: 0 2px 8px rgba(5, 150, 105, 0.3);">
                                    <i class="bi bi-check-circle-fill"></i> Luluskan &amp; Buka Kemaskini Peniaga
                                </button>
                            </form>

                            <!-- TOLAK PERMOHONAN STAF -->
                            <form method="POST" action="dashboard.php?page=semak&id=<?= (int)$id ?><?= !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '' ?>" style="margin: 0;" onsubmit="return submitWithReason(this, 'Adakah anda pasti mahu menolak permohonan staf ini?', 'Masukkan sebab penolakan permohonan staf:');">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="tolak_buka_kemaskini">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <input type="hidden" name="no_kp" value="<?= htmlspecialchars($carian_ic ?? '') ?>">
                                <input type="hidden" name="catatan_superadmin" value="">
                                <button type="submit" style="padding: 10px 18px; border: none; background: #dc2626; color: #ffffff; border-radius: 9px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 7px;">
                                    <i class="bi bi-x-circle-fill"></i> Tolak Permintaan Staf
                                </button>
                            </form>
                        </div>
                    </div>
                <?php elseif ($stBuka === 'Diluluskan'): ?>
                    <div style="background: #f0fdf4; border: 1.5px solid #86efac; padding: 14px; border-radius: 10px; margin-bottom: 16px; text-align: left;">
                        <div style="font-weight: 700; color: #166534; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                            <i class="bi bi-check-circle-fill"></i> Telah Dibuka untuk Kemaskini Peniaga
                        </div>
                        <div style="font-size: 0.83rem; color: #15803d; margin-top: 5px;">
                            Kebenaran kemaskini telah diluluskan oleh Super Admin (<strong><?= htmlspecialchars($permohonan['diluluskan_oleh_superadmin'] ?? 'Super Admin') ?></strong>) pada <?= !empty($permohonan['tarikh_lulus_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_lulus_kemaskini'])) : '-' ?>. Peniaga kini dibenarkan mengemas kini permohonan.
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($status === 'Diluluskan' || $status === 'Ditolak'): ?>
                    <div style="background: #f8fafc; border: 2px dashed <?php echo ($status === 'Diluluskan' ? '#10b981' : '#ef4444'); ?>; border-radius: 12px; padding: 20px; text-align: center;">
                        <div style="display: inline-flex; align-items: center; justify-content: center; width: 50px; height: 50px; border-radius: 50%; background: <?php echo ($status === 'Diluluskan' ? '#dcfce7' : '#fee2e2'); ?>; color: <?php echo ($status === 'Diluluskan' ? '#166534' : '#991b1b'); ?>; margin-bottom: 12px; font-size: 1.5rem;">
                            <i class="bi <?php echo ($status === 'Diluluskan' ? 'bi-check-circle-fill' : 'bi-x-circle-fill'); ?>"></i>
                        </div>
                        <h4 style="margin: 0 0 6px 0; font-size: 1.1rem; font-weight: 700; color: #1e293b;">
                            Status Permohonan: <?php echo badgeStatus($status); ?>
                        </h4>
                        <p style="margin: 0; font-size: 0.9rem; color: #64748b;">
                            <?php if ($status === 'Diluluskan'): ?>
                                Permohonan ini telah diluluskan dan <strong>tidak boleh diedit semula</strong>.
                            <?php else: ?>
                                Permohonan ini telah <strong>ditolak</strong>.
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($disemak_oleh)): ?>
                            <div style="margin-top: 10px; font-size: 0.85rem; color: #475569;">
                                Disemak oleh: <strong><?php echo htmlspecialchars($disemak_oleh); ?></strong>
                                <?php if (!empty($tarikh_semakan)): ?>
                                    pada <?php echo date('d/m/Y H:i A', strtotime($tarikh_semakan)); ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Direct Super Admin Action to Open Kemaskini if Ditolak -->
                        <?php if ($status === 'Ditolak' && $stBuka !== 'Menunggu Kelulusan' && $stBuka !== 'Diluluskan'): ?>
                            <div style="margin-top: 16px; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                                <p style="font-size: 0.84rem; color: #64748b; margin-bottom: 10px;">
                                    Sebagai Super Admin, anda boleh terus membuka kebenaran kemaskini khas kepada pemohon ini:
                                </p>
                                <form method="POST" action="dashboard.php?page=semak&id=<?= (int)$id ?><?= !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '' ?>" style="margin: 0;" onsubmit="return promptForReasonAndSubmit(this, 'Buka Kemaskini Khas', 'Masukkan catatan/keperluan pembetulan untuk peniaga:');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="lulus_buka_kemaskini">
                                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                                    <input type="hidden" name="no_kp" value="<?= htmlspecialchars($carian_ic ?? '') ?>">
                                    <input type="hidden" name="catatan_kemaskini" value="">
                                    <button type="submit" style="display: inline-flex; align-items: center; gap: 7px; padding: 9px 18px; font-size: 0.86rem; font-weight: 700; border-radius: 9px; border: none; background: #00897b; color: #ffffff; cursor: pointer; box-shadow: 0 2px 6px rgba(0, 137, 123, 0.3);">
                                        <i class="bi bi-unlock-fill"></i> Buka Kemaskini Khas Peniaga
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="review-description">
                        Sila semak maklumat dan dokumen pemohon sebelum menentukan status permohonan.
                    </p>
                    <div class="review-actions" style="flex-wrap: wrap; gap: 10px;">
                        <!-- DILULUSKAN -->
                        <form method="POST" action="dashboard.php?page=semak&id=<?php echo (int)$id; ?><?php echo !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : ''; ?>" class="review-form" onsubmit="return submitApproval(this);">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
                            <input type="hidden" name="status" value="Diluluskan">
                            <input type="hidden" name="email_content" value="">
                            <button type="submit" class="review-btn approve">
                                <i class="bi bi-check-circle"></i> Diluluskan
                            </button>
                        </form>

                        <!-- DITOLAK -->
                        <form method="POST" action="dashboard.php?page=semak&id=<?php echo (int)$id; ?><?php echo !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : ''; ?>" class="review-form" onsubmit="return submitWithReason(this, 'Adakah anda pasti mahu menolak permohonan ini?', 'Masukkan sebab permohonan tidak diluluskan:');">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
                            <input type="hidden" name="status" value="Ditolak">
                            <input type="hidden" name="catatan" value="">
                            <button type="submit" class="review-btn reject">
                                <i class="bi bi-x-circle"></i> Ditolak
                            </button>
                        </form>

                        <!-- BUKA KEMASKINI SECARA TERUS (SUPER ADMIN) -->
                        <?php if ($stBuka !== 'Diluluskan'): ?>
                            <form method="POST" action="dashboard.php?page=semak&id=<?= (int)$id ?><?= !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '' ?>" style="margin: 0;" onsubmit="return promptForReasonAndSubmit(this, 'Buka Kemaskini Peniaga', 'Masukkan arahan pembetulan / catatan kemaskini untuk peniaga:');">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="lulus_buka_kemaskini">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <input type="hidden" name="no_kp" value="<?= htmlspecialchars($carian_ic ?? '') ?>">
                                <input type="hidden" name="catatan_kemaskini" value="">
                                <button type="submit" class="review-btn" style="background: #00897b; color: #ffffff; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 0.85rem;">
                                    <i class="bi bi-unlock-fill"></i> Buka Kemaskini Peniaga
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <script>
            function promptForReasonAndSubmit(form, title, promptText) {
                const reason = prompt(promptText);
                if (reason === null) return false;
                if (reason.trim() === '') {
                    alert('Sila masukkan catatan untuk peniaga.');
                    return false;
                }
                form.querySelector('input[name="catatan_kemaskini"]').value = reason.trim();
                return true;
            }

            function submitWithReason(form, confirmMessage, reasonMessage) {
                if (!confirm(confirmMessage)) {
                    return false;
                }
                const reason = prompt(reasonMessage);
                if (reason === null) {
                    return false;
                }
                if (reason.trim() === '') {
                    alert('Sila masukkan sebab atau catatan.');
                    return false;
                }
                form.querySelector('input[name="catatan"]').value = reason.trim();
                return true;
            }

            function submitApproval(form) {
                return confirm('Adakah anda pasti mahu meluluskan permohonan ini?\n\nE-mel kelulusan rasmi akan dijana dan dihantar secara automatik ke alamat e-mel berdaftar pemohon.');
            }
        </script>

    <!-- =========================================================
         SENARAI PERMOHONAN UNTUK DISEMAK (JIKA BELUM MASUKKAN IC)
    ========================================================= -->
    <?php elseif ($id <= 0 && !$ic_not_found): ?>

        <div class="table-card">
            <div class="table-header">
                <div>
                    <h2>Senarai Permohonan Terkini</h2>
                    <p class="text-muted small mb-0 mt-1">Klik pada butang <strong>"Semak"</strong> atau masukkan No. Kad Pengenalan di atas untuk menyemak butiran penuh permohonan.</p>
                </div>
                <span class="total-record"><?php echo count($recentApps); ?> rekod</span>
            </div>

            <?php if (!empty($recentApps)): ?>
                <div class="table-wrapper">
                    <table class="application-table">
                        <thead>
                            <tr>
                                <th style="width: 50px;">Bil.</th>
                                <th>Pemohon</th>
                                <th>No. Kad Pengenalan</th>
                                <th>Lokasi &amp; Pilihan Petak</th>
                                <th>Kategori Jualan</th>
                                <th>Tarikh Hantar</th>
                                <th>Status</th>
                                <th style="width: 140px;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentApps as $rIdx => $rApp): ?>
                                <tr>
                                    <td><strong><?php echo $rIdx + 1; ?></strong></td>
                                    <td>
                                        <div class="applicant-name"><?php echo htmlspecialchars($rApp['nama_penuh']); ?></div>
                                        <span class="applicant-phone"><?php echo htmlspecialchars($rApp['no_telefon']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border px-2 py-1" style="font-family: monospace; font-size: 0.88rem; letter-spacing: 0.5px;">
                                            <?php echo htmlspecialchars($rApp['no_kp']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($rApp['lokasi_bazar']); ?></div>
                                        <?php if (!empty($rApp['pilihan_petak'])): ?>
                                            <span class="badge bg-light text-secondary border px-2 py-0 mt-1" style="font-size:0.75rem; border-radius:6px;">
                                                <i class="bi bi-shop me-1 text-primary"></i><?php echo htmlspecialchars($rApp['pilihan_petak']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="category-main"><?php echo htmlspecialchars($rApp['kategori_jualan']); ?></span>
                                        <?php if (!empty($rApp['jenis_kategori_jualan'])): ?>
                                            <span class="category-sub"><?php echo htmlspecialchars($rApp['jenis_kategori_jualan']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($rApp['created_at'])); ?></td>
                                    <td><?php echo badgeStatus($rApp['status']); ?></td>
                                    <td>
                                        <?php
                                        $semakParams = [
                                            'page' => 'semak',
                                            'id' => (int)$rApp['id'],
                                            'no_kp' => $rApp['no_kp'],
                                        ];
                                        if ($carian_lokasi_id > 0) $semakParams['lokasi_id'] = $carian_lokasi_id;
                                        if (!empty($carian_kategori)) $semakParams['kategori'] = $carian_kategori;
                                        if (!empty($carian_jenis_petak)) $semakParams['jenis_petak'] = $carian_jenis_petak;
                                        $semakUrl = 'dashboard.php?' . http_build_query($semakParams);
                                        ?>
                                        <a href="<?php echo htmlspecialchars($semakUrl); ?>" class="btn-view-ic">
                                            <i class="bi bi-eye"></i> Semak
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-file-earmark-text" style="font-size: 3rem; opacity: 0.5;"></i>
                    <h3 class="mt-3 mb-1 fw-bold text-dark" style="font-size: 1.1rem;">Tiada Permohonan</h3>
                    <p class="small text-muted">Belum ada permohonan bazar didaftarkan dalam sistem.</p>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>
