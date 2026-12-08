<?php
/**
 * MODUL SEMAKAN PERMOHONAN (Melalui No. Kad Pengenalan Sahaja)
 * Sistem SMART BAZAR@MUAR - Majlis Perbandaran Muar
 */

require_once __DIR__ . '/../api/config.php';
requireStaffRole(['Admin', 'Super Admin']);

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
   HANDLE REQUEST BUKA KEMASKINI KEPADA SUPER ADMIN (POST)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_buka_kemaskini') {
    $post_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if (!verifyCsrfToken()) {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=csrf');
    }
    $sebab_mohon = trim($_POST['sebab_mohon'] ?? '');
    $disemak_oleh = trim($_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM'));
    $carian_ic = trim($_POST['no_kp'] ?? '');

    if ($post_id > 0 && $sebab_mohon !== '') {
        $upSql = "UPDATE permohonan_bazar SET 
                    mohon_buka_kemaskini = 1,
                    status_buka_kemaskini = 'Menunggu Kelulusan',
                    sebab_mohon_kemaskini = ?,
                    staf_mohon_kemaskini = ?,
                    tarikh_mohon_kemaskini = NOW()
                  WHERE id = ?";
        $stmt = $conn->prepare($upSql);
        if ($stmt) {
            $stmt->bind_param("ssi", $sebab_mohon, $disemak_oleh, $post_id);
            $stmt->execute();
            $stmt->close();
            logAuditActivity($conn, 'MOHON_BUKA_KEMASKINI', 'Staf memohon buka kemaskini: ' . $sebab_mohon, $post_id);
            $redIc = !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '';
            safeRedirect('dashboard.php?page=semak&id=' . $post_id . $redIc . '&requested=1');
        }
    }
    safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=sebab');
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

    // Sekat tindakan lulus atau tolak jika peniaga masih belum menghantar borang kemaskini
    if ($permohonanRow['status'] === 'Perlu Kemaskini' && in_array($status, ['Diluluskan', 'Ditolak'], true)) {
        safeRedirect('dashboard.php?page=semak&id=' . $post_id . '&error=sedang_kemaskini');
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
            'Admin menetapkan status ' . $status . ' bagi ' . ($permohonanRow['nama_penuh'] ?? '') . ($catatan !== '' ? ' | Catatan: ' . $catatan : ''),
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
        die(htmlspecialchars(safeErrorMessage('Ralat memproses permohonan. Sila cuba semula.', $e->getMessage()), ENT_QUOTES, 'UTF-8'));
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
$carian_tahun = trim($_GET['tahun'] ?? ($_POST['tahun'] ?? ''));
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

// Dapatkan senarai tahun bazar untuk tapisan
$senaraiTahunSemak = [];
$tResSemak = $conn->query("
    SELECT DISTINCT tahun_bazar AS thn FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
    UNION
    SELECT DISTINCT tahun AS thn FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY thn DESC
");
if ($tResSemak) {
    while ($tRow = $tResSemak->fetch_assoc()) {
        if (!empty($tRow['thn'])) {
            $senaraiTahunSemak[] = $tRow['thn'];
        }
    }
}
if (empty($senaraiTahunSemak)) {
    $senaraiTahunSemak = ['2027', '2026'];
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
    if ($carian_tahun !== '' && $carian_tahun !== 'semua') {
        $whereParts[] = "tahun_bazar = ?";
        $paramTypes .= "s";
        $paramValues[] = $carian_tahun;
    }

    $whereSqlIc = implode(" AND ", $whereParts);
    $sqlIc = "
        SELECT 
            id, no_kp, nama_penuh, no_telefon, lokasi_bazar, lokasi_id, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at, tahun_bazar,
            mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, staf_mohon_kemaskini, tarikh_mohon_kemaskini, diluluskan_oleh_superadmin, tarikh_lulus_kemaskini, catatan_superadmin, maklumat_dikunci, tarikh_kemaskini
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
            catatan_superadmin,
            maklumat_dikunci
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
                SELECT 
                    id, no_kp, nama_penuh, no_telefon, lokasi_bazar, lokasi_id, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at,
                    mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, staf_mohon_kemaskini, tarikh_mohon_kemaskini, diluluskan_oleh_superadmin, tarikh_lulus_kemaskini, catatan_superadmin, maklumat_dikunci, tarikh_kemaskini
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
$filter_buka = trim($_GET['buka'] ?? '');
$active_tab = trim($_GET['tab'] ?? '');
if (empty($active_tab)) {
    if (!empty($_GET['buka'])) {
        $active_tab = 'buka';
    } else {
        $active_tab = 'menunggu_semakan'; // Default view: Jadual Permohonan Untuk Disemak Oleh Admin
    }
}

// Statistik permohonan untuk tab & penjejakan
$statCounts = [
    'menunggu_semakan' => 0,
    'buka_kemaskini'   => 0,
    'sedang_kemaskini' => 0,
    'ditolak'          => 0,
    'semua'            => 0,
];

$statBuka = [
    'menunggu'   => 0,
    'diluluskan' => 0,
    'selesai'    => 0,
    'ditolak'    => 0,
    'total'      => 0
];

$cntRes = $conn->query("SELECT 
    SUM(CASE WHEN status IN ('Menunggu Semakan', 'Kemaskini') THEN 1 ELSE 0 END) AS jml_menunggu_semakan,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 THEN 1 ELSE 0 END) AS jml_buka_kemaskini,
    SUM(CASE WHEN status = 'Perlu Kemaskini' THEN 1 ELSE 0 END) AS jml_sedang_kemaskini,
    SUM(CASE WHEN status = 'Ditolak' THEN 1 ELSE 0 END) AS jml_ditolak,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Menunggu Kelulusan' THEN 1 ELSE 0 END) AS jml_sb_menunggu,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Diluluskan' AND status = 'Perlu Kemaskini' THEN 1 ELSE 0 END) AS jml_sb_diluluskan,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Diluluskan' AND status IN ('Kemaskini', 'Menunggu Semakan') THEN 1 ELSE 0 END) AS jml_sb_selesai,
    SUM(CASE WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Ditolak' THEN 1 ELSE 0 END) AS jml_sb_ditolak,
    COUNT(*) AS jml_semua
FROM permohonan_bazar");

if ($cntRes && $cntRow = $cntRes->fetch_assoc()) {
    $statCounts['menunggu_semakan'] = (int)($cntRow['jml_menunggu_semakan'] ?? 0);
    $statCounts['buka_kemaskini']   = (int)($cntRow['jml_buka_kemaskini'] ?? 0);
    $statCounts['sedang_kemaskini'] = (int)($cntRow['jml_sedang_kemaskini'] ?? 0);
    $statCounts['ditolak']          = (int)($cntRow['jml_ditolak'] ?? 0);
    $statCounts['semua']            = (int)($cntRow['jml_semua'] ?? 0);

    $statBuka['menunggu']   = (int)($cntRow['jml_sb_menunggu'] ?? 0);
    $statBuka['diluluskan'] = (int)($cntRow['jml_sb_diluluskan'] ?? 0);
    $statBuka['selesai']    = (int)($cntRow['jml_sb_selesai'] ?? 0);
    $statBuka['ditolak']    = (int)($cntRow['jml_sb_ditolak'] ?? 0);
    $statBuka['total']      = (int)($cntRow['jml_buka_kemaskini'] ?? 0);
}

if ($id <= 0 && !$ic_not_found) {
    $whereRecent = [];
    $paramTypesR = "";
    $paramValuesR = [];
    $orderBy = "created_at ASC, id ASC"; // Default FIFO untuk semakan (siapa hantar dulu, di atas)

    if ($active_tab === 'menunggu_semakan') {
        // Permohonan baharu atau permohonan yang telah dikemas kini yang menunggu semakan admin
        $whereRecent[] = "status IN ('Menunggu Semakan', 'Kemaskini')";
        $orderBy = "created_at ASC, id ASC"; // FIFO: Siapa hantar dulu, di atas!
    } elseif ($active_tab === 'sedang') {
        // Sedang dikemaskini oleh pemohon
        $whereRecent[] = "status = 'Perlu Kemaskini'";
        $orderBy = "created_at DESC, id DESC";
    } elseif ($active_tab === 'buka') {
        $whereRecent[] = "mohon_buka_kemaskini = 1";
        if ($filter_buka === 'menunggu') {
            $whereRecent[] = "status_buka_kemaskini = 'Menunggu Kelulusan'";
        } elseif ($filter_buka === 'sedang' || $filter_buka === 'diluluskan') {
            $whereRecent[] = "status_buka_kemaskini = 'Diluluskan' AND status = 'Perlu Kemaskini'";
        } elseif ($filter_buka === 'selesai') {
            $whereRecent[] = "status_buka_kemaskini IN ('Diluluskan', 'Telah Dikemaskini') AND status IN ('Kemaskini', 'Menunggu Semakan')";
        } elseif ($filter_buka === 'ditolak') {
            $whereRecent[] = "status_buka_kemaskini = 'Ditolak'";
        }
        $orderBy = "tarikh_mohon_kemaskini DESC, created_at DESC";
    } elseif ($active_tab === 'ditolak') {
        $whereRecent[] = "status = 'Ditolak'";
        $orderBy = "created_at DESC, id DESC";
    } elseif ($active_tab === 'semua') {
        $whereRecent[] = "status != 'Diluluskan'";
        $orderBy = "created_at DESC, id DESC";
    }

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
    if ($carian_tahun !== '' && $carian_tahun !== 'semua') {
        $whereRecent[] = "tahun_bazar = ?";
        $paramTypesR .= "s";
        $paramValuesR[] = $carian_tahun;
    }

    $whereClauseRecent = !empty($whereRecent) ? ("WHERE " . implode(" AND ", $whereRecent)) : "";
    $sqlRecent = "
        SELECT 
            id, nama_penuh, no_kp, no_telefon, lokasi_bazar, lokasi_id, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at, tahun_bazar,
            mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, staf_mohon_kemaskini, tarikh_mohon_kemaskini, diluluskan_oleh_superadmin, tarikh_lulus_kemaskini, catatan_superadmin, maklumat_dikunci, tarikh_kemaskini
        FROM permohonan_bazar
        {$whereClauseRecent}
        ORDER BY {$orderBy}
        LIMIT 100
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
if (!function_exists('getReadableLockedFields')) {
    function getReadableLockedFields($json) {
        if (empty($json)) return [];
        $arr = json_decode($json, true);
        if (!is_array($arr)) return [];
        $fieldLabels = [
            'lokasi_petak' => 'Lokasi & Pilihan Petak',
            'kategori_jualan' => 'Kategori Jualan & Produk',
            'dokumen_ic' => 'Salinan Kad Pengenalan',
            'dokumen_suntikan' => 'Buku Suntikan Anti-Tifoid',
            'dokumen_sijil' => 'Sijil Kursus Pengendali Makanan',
            'dokumen_ssm' => 'Salinan Pendaftaran SSM',
            'gambar_pemohon' => 'Gambar Pemohon'
        ];
        $readable = [];
        foreach ($arr as $f) {
            $readable[] = $fieldLabels[$f] ?? $f;
        }
        return $readable;
    }
}
if (!function_exists('detailValue')) {
    function detailValue($value)
    {
        if ($value === null || trim((string)$value) === '') {
            return '<span class="not-available">-</span>';
        }
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('statusClass')) {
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
}
if (!function_exists('badgeStatus')) {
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
}

function resolveSemakFileUrl($filePath, $username = '')
{
    if (empty($filePath)) return '';
    if (filter_var($filePath, FILTER_VALIDATE_URL) || strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) {
        return $filePath;
    }

    $filePath = str_replace('\\', '/', trim($filePath));
    $fileName = basename($filePath);
    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return '';
    }

    $docRoot = realpath(__DIR__ . '/..');
    $cleanPath = ltrim(str_replace(['../', './'], '', $filePath), '/');

    // 1. Cuba laluan asal fail jika fail wujud
    if ($docRoot && is_file($docRoot . '/' . $cleanPath)) {
        return '../' . $cleanPath;
    }

    $candidates = [];
    if (!empty($username)) {
        $safeUser = preg_replace('/[^A-Za-z0-9_-]/', '_', trim($username));
        $candidates[] = 'uploads/permohonan/' . $safeUser . '/' . $fileName;
    }
    $candidates[] = $cleanPath;
    $candidates[] = 'uploads/permohonan/' . $fileName;
    $candidates[] = 'uploads/profil/' . $fileName;

    // Cari juga jika berada dalam mana-mana subfolder uploads/permohonan/
    if ($docRoot && is_dir($docRoot . '/uploads/permohonan')) {
        $subdirs = glob($docRoot . '/uploads/permohonan/*', GLOB_ONLYDIR);
        if ($subdirs) {
            foreach ($subdirs as $sdir) {
                $candidates[] = 'uploads/permohonan/' . basename($sdir) . '/' . $fileName;
            }
        }
    }

    foreach (array_unique($candidates) as $candidate) {
        if ($docRoot && is_file($docRoot . '/' . $candidate)) {
            return '../' . $candidate;
        }
    }

    return '../' . $cleanPath;
}

function resolveApplicantPhotoUrl($gambarPemohon, $username = '', $no_kp = '', $gmail = '', $conn = null)
{
    // Jika gambar_pemohon kosong dalam rekod permohonan, dapatkan dari akaun profil peniaga
    if (empty($gambarPemohon) && $conn) {
        $cleanKp = preg_replace('/[^0-9]/', '', $no_kp);
        $pStmt = $conn->prepare("SELECT gambar_pemohon, google_picture, username FROM peniaga WHERE (REPLACE(no_kp, '-', '') = ? AND no_kp != '') OR username = ? OR email = ? LIMIT 1");
        if ($pStmt) {
            $pStmt->bind_param("sss", $cleanKp, $username, $gmail);
            $pStmt->execute();
            $pRes = $pStmt->get_result();
            if ($pRes && $pRow = $pRes->fetch_assoc()) {
                if (!empty($pRow['gambar_pemohon'])) {
                    $gambarPemohon = $pRow['gambar_pemohon'];
                } elseif (!empty($pRow['google_picture'])) {
                    $gambarPemohon = $pRow['google_picture'];
                }
                if (empty($username) && !empty($pRow['username'])) {
                    $username = $pRow['username'];
                }
            }
            $pStmt->close();
        }
    }

    if (empty($gambarPemohon)) {
        return '';
    }

    return resolveSemakFileUrl($gambarPemohon, $username);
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

    $file_url = resolveSemakFileUrl($file, $username);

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
       KOTAK CARIAN NO. KAD PENGENALAN (IC SEARCH BOX & FILTER)
    ========================================================= */
    .search-ic-card {
        background: #ffffff;
        border: 1px solid #E1E8E6;
        border-radius: 14px;
        padding: 22px 24px;
        margin-bottom: 24px;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    }

    .search-ic-header {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 18px;
    }

    .search-ic-icon {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        flex-shrink: 0;
        box-shadow: 0 3px 10px rgba(13, 148, 136, 0.25);
    }

    .search-ic-header h2 {
        font-size: 1.18rem;
        font-weight: 700;
        color: #1e293b;
        margin: 0 0 3px 0;
        letter-spacing: -0.2px;
    }

    .search-ic-header p {
        font-size: 0.86rem;
        color: #64748b;
        margin: 0;
        line-height: 1.4;
    }

    .search-ic-form {
        width: 100%;
        max-width: 100%;
    }

    .filter-grid-row {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: flex-end;
        width: 100%;
    }

    .filter-col-tahun {
        flex: 1 1 145px;
        min-width: 140px;
    }

    .filter-col-ic {
        flex: 1.2 1 185px;
        min-width: 175px;
    }

    .filter-col-lokasi {
        flex: 1.3 1 220px;
        min-width: 200px;
    }

    .filter-col-kategori {
        flex: 1.1 1 190px;
        min-width: 180px;
    }

    .filter-col-petak {
        flex: 1.25 1 210px;
        min-width: 200px; /* Pastikan teks '-- Semua Jenis Petak --' tidak terpotong */
    }

    .filter-col-actions {
        flex: 1 0 100%;
        width: 100%;
        display: flex;
        gap: 8px;
        align-items: center;
        margin-top: 4px;
    }

    .filter-label {
        font-size: 0.80rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 6px;
        display: flex;
        align-items: center;
        gap: 6px;
        letter-spacing: 0.2px;
    }

    .filter-select {
        width: 100%;
        height: 44px;
        padding: 8px 34px 8px 12px;
        font-size: 0.88rem;
        font-weight: 500;
        color: #0f172a;
        background-color: #f8fafc;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        transition: all 0.2s ease;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 12px center;
        background-size: 14px 10px;
        appearance: none;
        -webkit-appearance: none;
        -moz-appearance: none;
        font-family: inherit;
    }

    .filter-select:hover {
        border-color: #94a3b8;
        background-color: #ffffff;
    }

    .filter-select:focus {
        outline: none;
        border-color: #0d9488;
        background-color: #ffffff;
        box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
    }

    .search-ic-input-group {
        display: flex;
        align-items: center;
        width: 100%;
        position: relative;
    }

    .search-ic-addon {
        position: absolute;
        left: 13px;
        color: #94a3b8;
        font-size: 15px;
        pointer-events: none;
    }

    .search-ic-input {
        width: 100%;
        height: 44px;
        padding: 9px 12px 9px 38px;
        font-size: 0.88rem;
        font-weight: 500;
        letter-spacing: 0.3px;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        background: #f8fafc;
        color: #0f172a;
        transition: all 0.2s ease;
        font-family: inherit;
    }

    .search-ic-input:hover {
        border-color: #94a3b8;
        background-color: #ffffff;
    }

    .search-ic-input:focus {
        outline: none;
        border-color: #0d9488;
        background-color: #ffffff;
        box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
    }

    .search-ic-btn {
        height: 44px;
        padding: 0 20px;
        background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
        color: #ffffff;
        border: none;
        border-radius: 10px;
        font-size: 0.88rem;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        transition: all 0.2s ease;
        white-space: nowrap;
        box-shadow: 0 2px 6px rgba(13, 148, 136, 0.22);
    }

    .search-ic-btn:hover {
        background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
        color: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(13, 148, 136, 0.32);
    }

    .search-ic-btn-reset {
        height: 44px;
        padding: 0 16px;
        background: #f1f5f9;
        color: #475569;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        font-size: 0.88rem;
        font-weight: 500;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .search-ic-btn-reset.btn-icon-only {
        width: 44px;
        padding: 0;
        font-size: 1.05rem;
    }

    .search-ic-btn-reset:hover {
        background: #e2e8f0;
        border-color: #94a3b8;
        color: #1e293b;
        transform: translateY(-1px);
    }

    /* =========================================================
       PENJEJAKAN PERMOHONAN BUKA KEMASKINI (TRACKING BAR)
    ========================================================= */
    .tracking-panel {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 16px 22px;
    }

    .tracking-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 12px;
    }

    .tracking-title {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .tracking-icon-badge {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        background: #fef3c7;
        color: #d97706;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }

    .tracking-title-text {
        font-weight: 700;
        font-size: 0.90rem;
        color: #1e293b;
        line-height: 1.2;
    }

    .tracking-subtitle-text {
        font-size: 0.76rem;
        color: #64748b;
        font-weight: 500;
    }

    .tracking-total-badge {
        background: #ffffff;
        color: #475569;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 20px;
        border: 1px solid #e2e8f0;
        display: inline-flex;
        align-items: center;
    }

    .tracking-pills-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .tracking-pill {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 14px;
        border-radius: 9999px;
        font-size: 0.81rem;
        font-weight: 600;
        color: #475569;
        background: #ffffff;
        border: 1.5px solid #e2e8f0;
        text-decoration: none;
        transition: all 0.2s ease;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
    }

    .tracking-pill:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #1e293b;
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(0, 0, 0, 0.06);
    }

    .tracking-pill .badge {
        font-size: 0.73rem;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 9999px;
        background: #f1f5f9;
        color: #64748b;
        border: 1px solid #e2e8f0;
        transition: all 0.2s ease;
    }

    /* Active States */
    .tracking-pill.active-menunggu-admin {
        background: #047857;
        border-color: #047857;
        color: #ffffff;
        box-shadow: 0 2px 6px rgba(4, 120, 87, 0.25);
    }
    .tracking-pill.active-menunggu-admin i {
        color: #a7f3d0;
    }
    .tracking-pill.active-menunggu-admin .badge {
        background: #065f46;
        color: #ffffff;
        border-color: #047857;
    }

    .tracking-pill.active-buka {
        background: #4338ca;
        border-color: #4338ca;
        color: #ffffff;
        box-shadow: 0 2px 6px rgba(67, 56, 202, 0.25);
    }
    .tracking-pill.active-buka i {
        color: #c7d2fe;
    }
    .tracking-pill.active-buka .badge {
        background: #3730a3;
        color: #ffffff;
        border-color: #4338ca;
    }

    .tracking-pill.active-all {
        background: #0f172a;
        border-color: #0f172a;
        color: #ffffff;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.2);
    }
    .tracking-pill.active-all .badge {
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
        border-color: transparent;
    }

    .tracking-pill.active-menunggu {
        background: #fffbeb;
        border-color: #f59e0b;
        color: #92400e;
        box-shadow: 0 2px 6px rgba(245, 158, 11, 0.2);
    }
    .tracking-pill.active-menunggu i {
        color: #d97706;
    }
    .tracking-pill.active-menunggu .badge {
        background: #f59e0b;
        color: #ffffff;
        border-color: #f59e0b;
    }

    .tracking-pill.active-sedang {
        background: #f0f9ff;
        border-color: #0284c7;
        color: #0369a1;
        box-shadow: 0 2px 6px rgba(2, 132, 199, 0.2);
    }
    .tracking-pill.active-sedang i {
        color: #0284c7;
    }
    .tracking-pill.active-sedang .badge {
        background: #0284c7;
        color: #ffffff;
        border-color: #0284c7;
    }

    .tracking-pill.active-selesai {
        background: #f0fdf4;
        border-color: #16a34a;
        color: #166534;
        box-shadow: 0 2px 6px rgba(22, 163, 74, 0.2);
    }
    .tracking-pill.active-selesai i {
        color: #16a34a;
    }
    .tracking-pill.active-selesai .badge {
        background: #16a34a;
        color: #ffffff;
        border-color: #16a34a;
    }

    .tracking-pill.active-ditolak {
        background: #fff1f2;
        border-color: #e11d48;
        color: #9f1239;
        box-shadow: 0 2px 6px rgba(225, 29, 72, 0.2);
    }
    .tracking-pill.active-ditolak i {
        color: #e11d48;
    }
    .tracking-pill.active-ditolak .badge {
        background: #e11d48;
        color: #ffffff;
        border-color: #e11d48;
    }

    /* Badges Sesi Bazar & Pilihan Petak */
    .badge-sesi-current {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        font-size: 0.74rem;
        font-weight: 600;
        line-height: 1.2;
        border-radius: 6px;
        background: #f0fdf4;
        color: #166534;
        border: 1px solid #bbf7d0;
        white-space: nowrap;
    }

    .badge-sesi-future {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        font-size: 0.74rem;
        font-weight: 600;
        line-height: 1.2;
        border-radius: 6px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        white-space: nowrap;
    }

    .badge-petak-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        font-size: 0.74rem;
        font-weight: 600;
        line-height: 1.2;
        border-radius: 6px;
        background: #f8fafc;
        color: #475569;
        border: 1px solid #e2e8f0;
        white-space: nowrap;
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
                if (!empty($carian_tahun)) $backParams['tahun'] = $carian_tahun;
                if (!empty($carian_ic)) $backParams['no_kp'] = $carian_ic;
                ?>
                <a href="dashboard.php?<?php echo http_build_query($backParams); ?>" class="search-ic-btn-reset">
                    <i class="bi bi-arrow-left"></i> Kembali ke Senarai
                </a>
            </div>
        <?php endif; ?>
    </div>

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
                <p>Tapis senarai permohonan mengikut <strong>Sesi Tahun</strong>, <strong>No. Kad Pengenalan</strong> pemohon, <strong>Lokasi Bazar</strong>, <strong>Kategori Jualan</strong>, atau <strong>Jenis Petak</strong>.</p>
            </div>
        </div>
        <form method="GET" action="dashboard.php" class="search-ic-form">
            <input type="hidden" name="page" value="semak">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($active_tab); ?>">
            
            <div class="filter-grid-row">
                <div class="filter-col-tahun">
                    <label class="filter-label">
                        <i class="bi bi-calendar-event text-warning"></i> Sesi Tahun
                    </label>
                    <select name="tahun" id="semak_tahun" class="filter-select">
                        <option value="">-- Semua Sesi --</option>
                        <?php foreach ($senaraiTahunSemak as $thnOpt): ?>
                            <option value="<?php echo htmlspecialchars($thnOpt); ?>" <?php echo ($carian_tahun === (string)$thnOpt) ? 'selected' : ''; ?>>
                                Bazar <?php echo htmlspecialchars($thnOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-ic">
                    <label class="filter-label">
                        <i class="bi bi-card-heading text-secondary"></i> No. Kad Pengenalan
                    </label>
                    <div class="search-ic-input-group">
                        <span class="search-ic-addon"><i class="bi bi-search"></i></span>
                        <input type="text" 
                               name="no_kp" 
                               id="semak_no_kp"
                               class="search-ic-input" 
                               placeholder="Cth: 090909090909" 
                               value="<?php echo htmlspecialchars($carian_ic); ?>">
                    </div>
                </div>

                <div class="filter-col-lokasi">
                    <label class="filter-label">
                        <i class="bi bi-geo-alt-fill text-danger"></i> Lokasi Bazar
                    </label>
                    <select name="lokasi_id" id="semak_lokasi_id" class="filter-select">
                        <option value="">-- Semua Lokasi Bazar --</option>
                        <?php foreach ($senaraiLokasiSemak as $lokOpt): ?>
                            <option value="<?php echo (int)$lokOpt['id']; ?>" <?php echo ($carian_lokasi_id === (int)$lokOpt['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($lokOpt['nama_lokasi']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-kategori">
                    <label class="filter-label">
                        <i class="bi bi-tags-fill text-primary"></i> Kategori Jualan
                    </label>
                    <select name="kategori" id="semak_kategori" class="filter-select">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($senaraiKategoriSemak as $katOpt): ?>
                            <option value="<?php echo htmlspecialchars($katOpt); ?>" <?php echo ($carian_kategori === $katOpt) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($katOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-petak">
                    <label class="filter-label">
                        <i class="bi bi-shop text-success"></i> Jenis Petak
                    </label>
                    <select name="jenis_petak" id="semak_jenis_petak" class="filter-select">
                        <option value="">-- Semua Jenis Petak --</option>
                        <?php foreach ($senaraiJenisPetakSemak as $jpOpt): ?>
                            <option value="<?php echo htmlspecialchars($jpOpt); ?>" <?php echo ($carian_jenis_petak === $jpOpt) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($jpOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-actions">
                    <button type="submit" class="search-ic-btn" title="Lakukan Tapisan">
                        <i class="bi bi-funnel-fill"></i> Tapis
                    </button>
                    <?php if (!empty($carian_ic) || $carian_lokasi_id > 0 || !empty($carian_kategori) || !empty($carian_jenis_petak) || !empty($carian_tahun) || $id > 0): ?>
                        <a href="dashboard.php?page=semak" class="search-ic-btn-reset btn-icon-only" title="Reset Semula Tapisan">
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

    <?php if (isset($_GET['error']) && $_GET['error'] === 'sedang_kemaskini'): ?>
        <div class="alert alert-warning d-flex align-items-center my-3 shadow-sm" style="border-radius:12px; background:#fffbeb; border:1px solid #fde68a;">
            <i class="bi bi-hourglass-split fs-3 text-warning me-3"></i>
            <div>
                <div class="fw-bold text-dark" style="font-size: 1rem;">Tindakan Ditangguhkan: Peniaga Masih Mengemas Kini Borang</div>
                <div class="text-muted small">Permohonan ini sedang dalam proses kemas kini oleh peniaga. Keputusan kelulusan hanya boleh dibuat selepas peniaga selesai menghantar borang kemas kini mereka.</div>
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
                <?php 
                $photoUrl = resolveApplicantPhotoUrl($gambar_pemohon, $username, $no_kp, $gmail, $conn);
                if (!empty($photoUrl)): 
                ?>
                    <div class="d-flex align-items-center gap-3 p-3 my-2 rounded-3" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                        <a href="<?php echo htmlspecialchars($photoUrl); ?>" target="_blank" title="Klik untuk lihat gambar penuh">
                            <img src="<?php echo htmlspecialchars($photoUrl); ?>" alt="Gambar Pemohon" style="width:90px; height:115px; object-fit:cover; border-radius:8px; border:2px solid #16a34a; box-shadow:0 3px 8px rgba(0,0,0,0.08);" onerror="this.onerror=null; this.src='../assets/images/logo.png';">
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
                        <div class="info-label">Tahun Sesi Bazar</div>
                        <div class="info-value">
                            <?php 
                            $thnPer = $tahun_bazar ?? ($permohonan['tahun_bazar'] ?? date('Y'));
                            $isDepanPer = ((int)$thnPer > (int)date('Y'));
                            ?>
                            <span class="badge <?php echo $isDepanPer ? 'bg-primary' : 'bg-success'; ?> text-white px-3 py-1" style="font-size:0.85rem; font-weight:700; border-radius:6px; display:inline-flex; align-items:center; gap:6px;">
                                <i class="bi bi-calendar-check"></i> Bazar Ramadan <?php echo htmlspecialchars($thnPer); ?>
                                <?php if ($isDepanPer): ?>
                                    <span style="font-size:0.72rem; background:rgba(255,255,255,0.25); color:#ffffff; padding:2px 7px; border-radius:4px; font-weight:600;">Sesi Tahun Hadapan</span>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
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
                    <div class="info-item">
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

                <?php if (isset($_GET['requested'])): ?>
                    <div style="background: #f0fdf4; border: 1.5px solid #86efac; color: #166534; padding: 12px 16px; border-radius: 10px; margin-bottom: 15px; font-size: 0.88rem; display: flex; align-items: center; gap: 8px;">
                        <i class="bi bi-check-circle-fill" style="font-size: 1.2rem; color: #16a34a;"></i>
                        <span>Permohonan buka kemaskini telah berjaya dihantar kepada <strong>Super Admin</strong> untuk kelulusan.</span>
                    </div>
                <?php endif; ?>

                <?php if ($isClosedSemak): ?>
                    <div style="background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 10px 14px; border-radius: 9px; font-size: 0.84rem; margin-bottom: 14px; display: flex; align-items: flex-start; gap: 8px; line-height: 1.45;">
                        <i class="bi bi-clock-history text-warning" style="font-size: 1.15rem; flex-shrink: 0; margin-top: 1px;"></i>
                        <div>
                            <strong>Tempoh Permohonan Telah Ditutup.</strong> Sebarang kemaskini oleh peniaga selepas tarikh tutup memerlukan kelulusan khas daripada <strong>Super Admin</strong> atas permohonan staf.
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

                        <!-- Status Buka Kemaskini Panel -->
                        <?php if ($stBuka === 'Menunggu Kelulusan'): ?>
                            <div style="background: #fefce8; border: 1.5px solid #fde047; padding: 14px; border-radius: 10px; margin-top: 15px; text-align: left;">
                                <div style="font-weight: 700; color: #854d0e; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                                    <i class="bi bi-hourglass-split"></i> Permohonan Buka Kemaskini Sedang Menunggu Kelulusan Super Admin
                                </div>
                                <div style="font-size: 0.83rem; color: #713f12; margin-top: 5px;">
                                    <strong>Catatan / Sebab Staf:</strong> <?= htmlspecialchars($permohonan['sebab_mohon_kemaskini'] ?? '-') ?>
                                </div>
                                <div style="font-size: 0.77rem; color: #a16207; margin-top: 5px;">
                                    Dimohon oleh: <strong><?= htmlspecialchars($permohonan['staf_mohon_kemaskini'] ?? 'Staf') ?></strong> pada <?= !empty($permohonan['tarikh_mohon_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_mohon_kemaskini'])) : '-' ?>
                                </div>
                            </div>
                        <?php elseif ($stBuka === 'Diluluskan'): ?>
                            <div style="background: #f0fdf4; border: 1.5px solid #86efac; padding: 14px; border-radius: 10px; margin-top: 15px; text-align: left;">
                                <div style="font-weight: 700; color: #166534; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                                    <i class="bi bi-check-circle-fill"></i> Telah Diluluskan Buka Kemas Kini oleh Super Admin
                                </div>
                                <div style="font-size: 0.83rem; color: #15803d; margin-top: 5px;">
                                    Super Admin (<strong><?= htmlspecialchars($permohonan['diluluskan_oleh_superadmin'] ?? 'Super Admin') ?></strong>) telah meluluskan kebenaran kemas kini pada <?= !empty($permohonan['tarikh_lulus_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_lulus_kemaskini'])) : '-' ?>.
                                </div>
                                <div style="margin-top: 8px; padding: 8px 12px; background: #ffffff; border-radius: 8px; border: 1px solid #bbf7d0; font-size: 0.82rem;">
                                    <?php if ($status === 'Perlu Kemaskini'): ?>
                                        <div class="text-primary fw-bold">
                                            <i class="bi bi-pencil-square"></i> Status Peniaga: Sedang Mengemas Kini Maklumat (Peniaga belum hantar borang).
                                        </div>
                                    <?php else: ?>
                                        <div class="text-success fw-bold">
                                            <i class="bi bi-check2-all"></i> Status Peniaga: Peniaga telah selesai mengemas kini borang <?= !empty($permohonan['tarikh_kemaskini']) ? 'pada ' . date('d/m/Y H:i A', strtotime($permohonan['tarikh_kemaskini'])) : '' ?>.
                                        </div>
                                    <?php endif; ?>
                                    <?php
                                    $lockedReadable = getReadableLockedFields($permohonan['maklumat_dikunci'] ?? '');
                                    if (!empty($lockedReadable)):
                                    ?>
                                        <div class="mt-2 text-danger" style="font-size: 0.8rem;">
                                            <strong><i class="bi bi-lock-fill"></i> Medan Dikunci oleh Super Admin:</strong> <?= htmlspecialchars(implode(', ', $lockedReadable)) ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="mt-1 text-muted" style="font-size: 0.78rem;">
                                            <i class="bi bi-unlock"></i> Tiada medan dikunci (semua bahagian boleh dikemaskini oleh peniaga).
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php elseif ($stBuka === 'Ditolak'): ?>
                            <div style="background: #fef2f2; border: 1.5px solid #fca5a5; padding: 14px; border-radius: 10px; margin-top: 15px; text-align: left;">
                                <div style="font-weight: 700; color: #991b1b; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                                    <i class="bi bi-x-circle-fill"></i> Permohonan Buka Kemaskini Ditolak oleh Super Admin
                                </div>
                                <?php if (!empty($permohonan['catatan_superadmin'])): ?>
                                    <div style="font-size: 0.83rem; color: #b91c1c; margin-top: 5px;">
                                        <strong>Catatan / Sebab Ditolak:</strong> <?= htmlspecialchars($permohonan['catatan_superadmin']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Butang Mohon Kemaskini jika Ditolak -->
                        <?php if ($status === 'Ditolak' && $stBuka !== 'Menunggu Kelulusan' && $stBuka !== 'Diluluskan'): ?>
                            <div style="margin-top: 16px; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                                <p style="font-size: 0.84rem; color: #64748b; margin-bottom: 10px;">
                                    Sekiranya peniaga perlu membetulkan dokumen atau maklumat untuk dinilai semula:
                                </p>
                                <button type="button" class="btn btn-warning" onclick="openRequestKemaskiniModal()" style="display: inline-flex; align-items: center; gap: 7px; padding: 9px 18px; font-size: 0.86rem; font-weight: 700; border-radius: 9px; border: none; background: #f59e0b; color: #ffffff; cursor: pointer; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.3);">
                                    <i class="bi bi-shield-lock-fill"></i> Mohon Super Admin Buka Kemaskini Peniaga
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="review-description">
                        Sila semak maklumat dan dokumen pemohon sebelum menentukan status permohonan.
                    </p>

                    <!-- Status Buka Kemaskini Panel jika ada -->
                    <?php if ($stBuka === 'Menunggu Kelulusan'): ?>
                        <div style="background: #fefce8; border: 1.5px solid #fde047; padding: 14px; border-radius: 10px; margin-bottom: 15px; text-align: left;">
                            <div style="font-weight: 700; color: #854d0e; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                                <i class="bi bi-hourglass-split"></i> Permohonan Buka Kemaskini Sedang Menunggu Kelulusan Super Admin
                            </div>
                            <div style="font-size: 0.83rem; color: #713f12; margin-top: 5px;">
                                <strong>Catatan / Sebab Staf:</strong> <?= htmlspecialchars($permohonan['sebab_mohon_kemaskini'] ?? '-') ?>
                            </div>
                            <div style="font-size: 0.77rem; color: #a16207; margin-top: 5px;">
                                Dimohon oleh: <strong><?= htmlspecialchars($permohonan['staf_mohon_kemaskini'] ?? 'Staf') ?></strong> pada <?= !empty($permohonan['tarikh_mohon_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_mohon_kemaskini'])) : '-' ?>
                            </div>
                        </div>
                    <?php elseif ($stBuka === 'Diluluskan'): ?>
                        <div style="background: #f0fdf4; border: 1.5px solid #86efac; padding: 14px; border-radius: 10px; margin-bottom: 15px; text-align: left;">
                            <div style="font-weight: 700; color: #166534; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                                <i class="bi bi-check-circle-fill"></i> Telah Diluluskan Buka Kemas Kini oleh Super Admin
                            </div>
                            <div style="font-size: 0.83rem; color: #15803d; margin-top: 5px;">
                                Super Admin (<strong><?= htmlspecialchars($permohonan['diluluskan_oleh_superadmin'] ?? 'Super Admin') ?></strong>) telah meluluskan kebenaran kemas kini pada <?= !empty($permohonan['tarikh_lulus_kemaskini']) ? date('d/m/Y H:i A', strtotime($permohonan['tarikh_lulus_kemaskini'])) : '-' ?>.
                            </div>
                            <div style="margin-top: 8px; padding: 8px 12px; background: #ffffff; border-radius: 8px; border: 1px solid #bbf7d0; font-size: 0.82rem;">
                                <?php if ($status === 'Perlu Kemaskini'): ?>
                                    <div class="text-primary fw-bold">
                                        <i class="bi bi-pencil-square"></i> Status Peniaga: Sedang Mengemas Kini Maklumat (Peniaga belum hantar borang).
                                    </div>
                                <?php else: ?>
                                    <div class="text-success fw-bold">
                                        <i class="bi bi-check2-all"></i> Status Peniaga: Peniaga telah selesai mengemas kini borang <?= !empty($permohonan['tarikh_kemaskini']) ? 'pada ' . date('d/m/Y H:i A', strtotime($permohonan['tarikh_kemaskini'])) : '' ?>. Sila semak maklumat yang dikemaskini.
                                    </div>
                                <?php endif; ?>
                                <?php
                                $lockedReadable = getReadableLockedFields($permohonan['maklumat_dikunci'] ?? '');
                                if (!empty($lockedReadable)):
                                ?>
                                    <div class="mt-2 text-danger" style="font-size: 0.8rem;">
                                        <strong><i class="bi bi-lock-fill"></i> Medan Dikunci oleh Super Admin:</strong> <?= htmlspecialchars(implode(', ', $lockedReadable)) ?>
                                    </div>
                                <?php else: ?>
                                    <div class="mt-1 text-muted" style="font-size: 0.78rem;">
                                        <i class="bi bi-unlock"></i> Tiada medan dikunci (semua bahagian boleh dikemaskini oleh peniaga).
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($status === 'Perlu Kemaskini'): ?>
                        <div style="background: #f0fdf4; border: 1.5px solid #86efac; border-radius: 12px; padding: 14px 18px; display: flex; align-items: center; gap: 14px; width: 100%; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
                            <div style="width: 42px; height: 42px; border-radius: 10px; background: #dcfce7; color: #166534; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                                <i class="bi bi-hourglass-split"></i>
                            </div>
                            <div>
                                <div style="font-weight: 700; color: #166534; font-size: 0.90rem; margin-bottom: 2px;">
                                    Tindakan Ditangguhkan: Peniaga Sedang Mengemas Kini Borang
                                </div>
                                <div style="color: #15803d; font-size: 0.83rem; line-height: 1.4;">
                                    Butang <strong>Diluluskan</strong> dan <strong>Ditolak</strong> ditangguhkan buat sementara waktu kerana peniaga masih belum menghantar borang yang dikemas kini. Butang tindakan akan dipaparkan semula secara automatik sebaik sahaja peniaga selesai menghantar kemas kini mereka.
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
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

                            <!-- MOHON SUPER ADMIN BUKA KEMASKINI (JIKA SELEPAS TARIKH TUTUP ATAU PERLU PEMBETULAN) -->
                            <?php if ($stBuka !== 'Menunggu Kelulusan' && $stBuka !== 'Diluluskan'): ?>
                                <button type="button" class="review-btn" onclick="openRequestKemaskiniModal()" style="background: #f59e0b; color: #ffffff; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 0.85rem;">
                                    <i class="bi bi-shield-lock-fill"></i> Mohon Buka Kemaskini
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- MODAL MOHON BUKA KEMASKINI KEPADA SUPER ADMIN -->
        <div id="requestKemaskiniModal" style="display:none; position:fixed; z-index:99999; left:0; top:0; width:100%; height:100%; background:rgba(15,23,42,0.6); backdrop-filter:blur(3px); align-items:center; justify-content:center;">
            <div style="background:#ffffff; border-radius:16px; max-width:500px; width:92%; padding:26px; box-shadow:0 25px 50px rgba(0,0,0,0.25); font-family:'Outfit', sans-serif;">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
                    <h4 style="margin:0; color:#0f172a; font-size:1.15rem; font-weight:700; display:flex; align-items:center; gap:8px;">
                        <i class="bi bi-send-exclamation-fill text-warning"></i> Mohon Buka Kemaskini
                    </h4>
                    <button type="button" onclick="closeRequestKemaskiniModal()" style="border:none; background:transparent; font-size:1.25rem; color:#94a3b8; cursor:pointer;">&times;</button>
                </div>
                <p style="font-size:0.86rem; color:#64748b; line-height:1.5; margin-bottom:16px;">
                    Nyatakan sebab mengapa permohonan <strong><?= htmlspecialchars($nama_penuh) ?></strong> perlu dibuka untuk kemas kini semula oleh peniaga. Permintaan ini akan disemak dan diluluskan oleh <strong>Super Admin MPM</strong>.
                </p>
                <form method="POST" action="dashboard.php?page=semak&id=<?= (int)$id ?><?= !empty($carian_ic) ? '&no_kp=' . urlencode($carian_ic) : '' ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="request_buka_kemaskini">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                    <input type="hidden" name="no_kp" value="<?= htmlspecialchars($carian_ic ?? '') ?>">
                    <div style="margin-bottom:18px;">
                        <label style="display:block; font-size:0.82rem; font-weight:700; color:#334155; margin-bottom:6px;">
                            Catatan / Dokumen Yang Perlu Dibetulkan Oleh Peniaga: <span style="color:#ef4444;">*</span>
                        </label>
                        <textarea name="sebab_mohon" rows="4" style="width:100%; padding:10px 12px; border:1.5px solid #cbd5e1; border-radius:9px; font-size:0.88rem; box-sizing:border-box; outline:none; font-family:inherit;" placeholder="Contoh: Dokumen SSM kabur / suntikan tifoid telah tamat tempoh, pemohon perlu muat naik semula..." required></textarea>
                    </div>
                    <div style="display:flex; justify-content:flex-end; gap:10px;">
                        <button type="button" onclick="closeRequestKemaskiniModal()" style="padding:9px 18px; border:1px solid #cbd5e1; background:#f1f5f9; color:#475569; border-radius:9px; font-size:0.86rem; font-weight:600; cursor:pointer;">Batal</button>
                        <button type="submit" style="padding:9px 20px; border:none; background:#00897b; color:#ffffff; border-radius:9px; font-size:0.86rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                            <i class="bi bi-send-fill"></i> Hantar Permohonan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openRequestKemaskiniModal() {
                const m = document.getElementById('requestKemaskiniModal');
                if (m) {
                    m.style.display = 'flex';
                }
            }
            function closeRequestKemaskiniModal() {
                const m = document.getElementById('requestKemaskiniModal');
                if (m) {
                    m.style.display = 'none';
                }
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

        <?php
        // Bina query string tapisan untuk link tab
        $filterUrlParams = [];
        if ($carian_lokasi_id > 0) $filterUrlParams['lokasi_id'] = $carian_lokasi_id;
        if (!empty($carian_kategori) && $carian_kategori !== 'semua') $filterUrlParams['kategori'] = $carian_kategori;
        if (!empty($carian_jenis_petak) && $carian_jenis_petak !== 'semua') $filterUrlParams['jenis_petak'] = $carian_jenis_petak;
        if (!empty($carian_tahun) && $carian_tahun !== 'semua') $filterUrlParams['tahun'] = $carian_tahun;
        $filterQueryStr = !empty($filterUrlParams) ? ('&' . http_build_query($filterUrlParams)) : '';
        ?>

        <div class="table-card">
            <div class="tracking-panel">
                <div class="tracking-header">
                    <div class="tracking-title">
                        <?php if ($active_tab === 'menunggu_semakan'): ?>
                            <span class="tracking-icon-badge" style="background:#ecfdf5; color:#059669; border-color:#a7f3d0;"><i class="bi bi-clipboard-check-fill"></i></span>
                            <div>
                                <div class="tracking-title-text">Jadual Permohonan Untuk Disemak Oleh Admin</div>
                                <div class="tracking-subtitle-text">Senarai permohonan yang dihantar oleh peniaga mengikut giliran masa (siapa hantar dahulu dipaparkan di atas).</div>
                            </div>
                        <?php elseif ($active_tab === 'buka'): ?>
                            <span class="tracking-icon-badge" style="background:#eef2ff; color:#4f46e5; border-color:#c7d2fe;"><i class="bi bi-shield-lock-fill"></i></span>
                            <div>
                                <div class="tracking-title-text">Penjejakan Permohonan Buka Kemas Kini (Kepada Super Admin)</div>
                                <div class="tracking-subtitle-text">Pantau status kebenaran kemas kini borang yang dimohon kepada Super Admin.</div>
                            </div>
                        <?php elseif ($active_tab === 'sedang'): ?>
                            <span class="tracking-icon-badge" style="background:#f0f9ff; color:#0284c7; border-color:#bae6fd;"><i class="bi bi-pencil-square"></i></span>
                            <div>
                                <div class="tracking-title-text">Permohonan Sedang Dikemaskini oleh Pemohon</div>
                                <div class="tracking-subtitle-text">Senarai permohonan yang telah dibuka semula untuk dikemaskini oleh peniaga.</div>
                            </div>
                        <?php elseif ($active_tab === 'ditolak'): ?>
                            <span class="tracking-icon-badge" style="background:#fff1f2; color:#e11d48; border-color:#fecdd3;"><i class="bi bi-x-circle-fill"></i></span>
                            <div>
                                <div class="tracking-title-text">Senarai Permohonan Ditolak</div>
                                <div class="tracking-subtitle-text">Senarai permohonan bazar yang telah ditolak oleh pentadbir.</div>
                            </div>
                        <?php else: ?>
                            <span class="tracking-icon-badge"><i class="bi bi-grid-fill"></i></span>
                            <div>
                                <div class="tracking-title-text">Semua Rekod Permohonan Bazar</div>
                                <div class="tracking-subtitle-text">Senarai rekod permohonan bazar yang belum diluluskan sepenuhnya.</div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($active_tab === 'menunggu_semakan'): ?>
                        <span class="tracking-total-badge" style="background:#ecfdf5; color:#065f46; border-color:#a7f3d0; font-weight:700;">
                            <i class="bi bi-clock-history me-1 text-success"></i> <?= $statCounts['menunggu_semakan'] ?> Menunggu Semakan
                        </span>
                    <?php elseif ($active_tab === 'buka'): ?>
                        <span class="tracking-total-badge" style="background:#eef2ff; color:#3730a3; border-color:#c7d2fe; font-weight:700;">
                            <i class="bi bi-folder2-open me-1 text-primary"></i> <?= $statCounts['buka_kemaskini'] ?> Rekod Dipohon
                        </span>
                    <?php endif; ?>
                </div>

                <!-- TAB / FILTER BUTTONS -->
                <div class="tracking-pills-row">
                    <a href="dashboard.php?page=semak&tab=menunggu_semakan<?= $filterQueryStr ?>" class="tracking-pill <?= $active_tab === 'menunggu_semakan' ? 'active-menunggu-admin' : '' ?>">
                        <i class="bi bi-clock-history"></i>
                        <span>Menunggu Semakan Admin</span>
                        <span class="badge"><?= $statCounts['menunggu_semakan'] ?></span>
                    </a>

                    <a href="dashboard.php?page=semak&tab=sedang<?= $filterQueryStr ?>" class="tracking-pill <?= $active_tab === 'sedang' ? 'active-sedang' : '' ?>">
                        <i class="bi bi-pencil-square"></i>
                        <span>Sedang Dikemaskini Pemohon</span>
                        <span class="badge"><?= $statCounts['sedang_kemaskini'] ?></span>
                    </a>

                    <a href="dashboard.php?page=semak&tab=ditolak<?= $filterQueryStr ?>" class="tracking-pill <?= $active_tab === 'ditolak' ? 'active-ditolak' : '' ?>">
                        <i class="bi bi-x-circle-fill"></i>
                        <span>Ditolak</span>
                        <span class="badge"><?= $statCounts['ditolak'] ?></span>
                    </a>

                    <a href="dashboard.php?page=semak&tab=semua<?= $filterQueryStr ?>" class="tracking-pill <?= $active_tab === 'semua' ? 'active-all' : '' ?>">
                        <i class="bi bi-grid-fill"></i>
                        <span>Semua Rekod</span>
                        <span class="badge"><?= $statCounts['semua'] ?></span>
                    </a>
                </div>
            </div>

            <div class="table-header">
                <div>
                    <h2>
                        <?php if ($active_tab === 'menunggu_semakan'): ?>
                            Senarai Permohonan Menunggu Semakan (Giliran Hantar Awal di Atas)
                        <?php elseif ($active_tab === 'buka'): ?>
                            Senarai Permohonan Buka Kemas Kini (Super Admin)
                        <?php elseif ($active_tab === 'sedang'): ?>
                            Senarai Permohonan Sedang Dikemaskini oleh Pemohon
                        <?php elseif ($active_tab === 'ditolak'): ?>
                            Senarai Permohonan Ditolak
                        <?php else: ?>
                            Senarai Permohonan Terkini
                        <?php endif; ?>
                    </h2>
                    <p class="text-muted small mb-0 mt-1">
                        <?php if ($active_tab === 'menunggu_semakan'): ?>
                            Disusun secara automatik mengikut susunan masa permohonan dihantar (siapa hantar dahulu dipaparkan di atas). Klik butang <strong>"Semak"</strong> untuk memproses permohonan.
                        <?php else: ?>
                            Klik pada butang <strong>"Semak"</strong> untuk menyemak butiran penuh atau status permohonan.
                        <?php endif; ?>
                    </p>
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
                                <th>Tarikh &amp; Masa Hantar</th>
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
                                        <div class="d-flex align-items-center gap-1 flex-wrap mt-1">
                                            <?php 
                                            $thnBazar = $rApp['tahun_bazar'] ?? '';
                                            if (empty($thnBazar)) $thnBazar = date('Y', strtotime($rApp['created_at']));
                                            $isTahunDepan = ((int)$thnBazar > (int)date('Y'));
                                            ?>
                                            <span class="<?php echo $isTahunDepan ? 'badge-sesi-future' : 'badge-sesi-current'; ?>">
                                                <i class="bi <?php echo $isTahunDepan ? 'bi-calendar-check text-primary' : 'bi-calendar3 text-success'; ?>"></i>
                                                Bazar <?php echo htmlspecialchars($thnBazar); ?>
                                            </span>
                                            <?php if (!empty($rApp['pilihan_petak'])): ?>
                                                <span class="badge-petak-pill">
                                                    <i class="bi bi-shop text-primary"></i><?php echo htmlspecialchars($rApp['pilihan_petak']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="category-main"><?php echo htmlspecialchars($rApp['kategori_jualan']); ?></span>
                                        <?php if (!empty($rApp['jenis_kategori_jualan'])): ?>
                                            <span class="category-sub"><?php echo htmlspecialchars($rApp['jenis_kategori_jualan']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; flex-direction: column; gap: 2px; white-space: nowrap;">
                                            <span class="fw-bold text-dark"><i class="bi bi-calendar3 text-primary me-1"></i><?php echo date('d/m/Y', strtotime($rApp['created_at'])); ?></span>
                                            <span class="text-muted small"><i class="bi bi-clock me-1"></i><?php echo date('h:i:s A', strtotime($rApp['created_at'])); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div><?php echo badgeStatus($rApp['status']); ?></div>
                                        <?php if (!empty($rApp['mohon_buka_kemaskini']) && (int)$rApp['mohon_buka_kemaskini'] === 1): ?>
                                            <?php $sbStatus = $rApp['status_buka_kemaskini'] ?? ''; ?>
                                            <?php if ($sbStatus === 'Menunggu Kelulusan'): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1" style="font-size: 0.72rem; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px;" title="Permohonan sedang menunggu kelulusan Super Admin">
                                                        <i class="bi bi-hourglass-split"></i> Menunggu Super Admin
                                                    </span>
                                                </div>
                                            <?php elseif ($sbStatus === 'Diluluskan'): ?>
                                                <?php if ($rApp['status'] === 'Perlu Kemaskini'): ?>
                                                    <div class="mt-1">
                                                        <span class="badge bg-info-subtle text-info-emphasis border border-info px-2 py-1" style="font-size: 0.72rem; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px;" title="Super Admin telah meluluskan kebenaran kemaskini dan pemohon sedang mengisi borang semula">
                                                            <i class="bi bi-pencil-square"></i> Sedang Dikemaskini Pemohon
                                                        </span>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="mt-1">
                                                        <span class="badge bg-success-subtle text-success-emphasis border border-success px-2 py-1" style="font-size: 0.72rem; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px;" title="Pemohon telah selesai mengemas kini borang permohonan">
                                                            <i class="bi bi-check-circle-fill"></i> Pemohon Selesai Kemaskini
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            <?php elseif ($sbStatus === 'Ditolak'): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1" style="font-size: 0.72rem; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px;" title="Permohonan buka kemaskini ditolak oleh Super Admin">
                                                        <i class="bi bi-x-circle-fill"></i> Buka Ditolak Super Admin
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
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
                                        if (!empty($carian_tahun)) $semakParams['tahun'] = $carian_tahun;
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
                    <p class="small text-muted">Belum ada permohonan bagi kategori ini dalam sistem.</p>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>
