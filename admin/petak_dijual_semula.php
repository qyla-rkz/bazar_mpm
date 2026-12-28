<?php
/**
 * ============================================================
 * MODUL PETAK DIJUAL SEMULA
 * SMART BAZAR@MUAR - MAJLIS PERBANDARAN MUAR (MPM)
 * Menyenaraikan petak daripada peniaga yang:
 * 1) Hadir sesi pengundian tetapi No. Resit Pelbagai tidak diisi
 *    (dikira tidak berminat dengan petak), atau
 * 2) Tidak Hadir sesi pengundian.
 * ============================================================
 */

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/email_function.php';

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);

date_default_timezone_set('Asia/Kuala_Lumpur');

$adminStaf = $_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM');
$successMsg = '';
$errorMsg = '';

// Dapatkan senarai tahun bazar yang tersedia
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar > 0
    UNION
    SELECT tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    UNION
    SELECT tahun FROM tetapan_pengundian WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY tahun DESC
");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $tahunList[] = (string)$tRow['tahun'];
    }
}
if (empty($tahunList)) {
    $tahunList[] = (string)date('Y');
}
$tahunList = array_values(array_unique($tahunList));
rsort($tahunList);

// Dapatkan senarai lokasi bazar
$lokasiList = [];
$lRes = $conn->query("SELECT DISTINCT nama_lokasi FROM lokasi_bazar ORDER BY nama_lokasi ASC");
if ($lRes) {
    while ($lRow = $lRes->fetch_assoc()) {
        $lokasiList[] = $lRow['nama_lokasi'];
    }
}

// Dapatkan senarai kategori jualan
$kategoriList = [];
$kRes = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
if ($kRes) {
    while ($kRow = $kRes->fetch_assoc()) {
        $kategoriList[] = $kRow['kategori_jualan'];
    }
}
if (empty($kategoriList)) {
    $kategoriList = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
}

// Dapatkan senarai jenis / pilihan petak
$jenisPetakList = [];
$jpRes = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
if ($jpRes) {
    while ($jpRow = $jpRes->fetch_assoc()) {
        $jenisPetakList[] = $jpRow['pilihan_petak'];
    }
}
if (empty($jenisPetakList)) {
    $jenisPetakList = ['1 Petak', '2 Petak', 'Berbakar (1 Petak)'];
}

// ============================================================
// 1. PROSES POST: REKOD / BATAL JUALAN SEMULA PETAK
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
        $action = $_POST['action'];

        if ($action === 'rekod_jual_semula') {
            $pId          = (int)($_POST['permohonan_id'] ?? 0);
            $namaPenuh    = trim($_POST['nama_penuh'] ?? ($_POST['pembeli_jual_semula'] ?? ''));
            $noKp         = trim($_POST['no_kp'] ?? '');
            $noTelefon    = trim($_POST['no_telefon'] ?? '');
            $gmail        = trim($_POST['gmail'] ?? '');
            $alamat       = trim($_POST['alamat'] ?? '');
            $kategori     = trim($_POST['kategori_jualan'] ?? '');
            $jenisJualan  = trim($_POST['jenis_kategori_jualan'] ?? '');
            $tifoidStatus = in_array($_POST['tifoid_status'] ?? '', ['Ada', 'Tiada'], true) ? $_POST['tifoid_status'] : 'Ada';
            $tarikhSuntik = trim($_POST['tarikh_suntikan'] ?? '');
            $tarikhSuntikDb = ($tifoidStatus === 'Ada' && $tarikhSuntik !== '') ? $tarikhSuntik : null;
            $sijilStatus  = in_array($_POST['sijil_pengendali_makanan_status'] ?? '', ['Ada', 'Tiada'], true) ? $_POST['sijil_pengendali_makanan_status'] : 'Ada';
            $ssmStatus    = in_array($_POST['ssm_muar_status'] ?? '', ['Ada', 'Tiada'], true) ? $_POST['ssm_muar_status'] : 'Ada';
            $resitJual    = trim($_POST['no_resit_jual_semula'] ?? '');
            $noPetakInput = trim($_POST['no_petak'] ?? '');

            if ($pId <= 0) {
                $errorMsg = "ID permohonan petak asal tidak sah.";
            } elseif ($namaPenuh === '' || $noKp === '' || $noTelefon === '' || $gmail === '' || $alamat === '' || $kategori === '' || $jenisJualan === '' || $resitJual === '' || $noPetakInput === '') {
                $errorMsg = "Sila lengkapkan semua maklumat wajib peniaga baharu termasuk No. Petak dan No. Resit Pelbagai.";
            } else {
                // Dapatkan maklumat petak asal
                $stmtOrig = $conn->prepare("SELECT id, lokasi_id, lokasi_bazar, pilihan_petak, tahun_bazar, no_undi, status_jual_semula FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $stmtOrig->bind_param("i", $pId);
                $stmtOrig->execute();
                $origRow = $stmtOrig->get_result()->fetch_assoc();
                $stmtOrig->close();

                if (!$origRow) {
                    $errorMsg = "Rekod petak asal tidak dijumpai.";
                } elseif (($origRow['status_jual_semula'] ?? '') === 'Telah Dijual Semula') {
                    $errorMsg = "Rekod petak ini telah diluluskan oleh Ketua Jabatan dan tidak boleh diubah semula.";
                } else {
                    $isOrigBerbakar = (stripos((string)($origRow['pilihan_petak'] ?? ''), 'Berbakar') !== false);
                    $allowedKatJual = $isOrigBerbakar ? ['Makanan Berbakar'] : ['Makanan Tidak Berbakar', 'Minuman'];
                    if (!in_array($kategori, $allowedKatJual, true)) {
                        $errorMsg = $isOrigBerbakar
                            ? 'Bagi petak Berbakar (1 Petak), kategori jualan mestilah Makanan Berbakar sahaja.'
                            : 'Bagi pilihan 1 Petak atau 2 Petak, kategori jualan hanya dibenarkan Makanan Tidak Berbakar atau Minuman sahaja.';
                    }
                }
                if ($errorMsg === '' && $origRow) {
                    // Urus muat naik dokumen (pilihan)
                    $uploadSub = 'uploads/permohonan/jual_semula_' . $pId;
                    $uploadAbs = realpath(__DIR__ . '/..') . '/' . $uploadSub;
                    $saveUpload = function($fieldName, $prefix, $allowedExts) use ($uploadSub, $uploadAbs) {
                        if (empty($_FILES[$fieldName]['name']) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                            return null;
                        }
                        $tmpPath = $_FILES[$fieldName]['tmp_name'];
                        $fileSize = (int)($_FILES[$fieldName]['size'] ?? 0);
                        $ext = strtolower(pathinfo($_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
                        if (!in_array($ext, $allowedExts, true)) {
                            return null;
                        }
                        // Had saiz fail: 5MB untuk gambar, 10MB untuk dokumen PDF
                        $maxSize = ($ext === 'pdf') ? (10 * 1024 * 1024) : (5 * 1024 * 1024);
                        if ($fileSize <= 0 || $fileSize > $maxSize) {
                            return null;
                        }
                        // Semak jenis MIME sebenar fail menggunakan finfo
                        $extToMimes = [
                            'pdf'  => ['application/pdf'],
                            'jpg'  => ['image/jpeg'],
                            'jpeg' => ['image/jpeg'],
                            'png'  => ['image/png'],
                            'webp' => ['image/webp'],
                        ];
                        if (function_exists('finfo_open')) {
                            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                            $mime  = $finfo ? strtolower((string)@finfo_file($finfo, $tmpPath)) : '';
                            if ($finfo) @finfo_close($finfo);
                            $allowedMimes = $extToMimes[$ext] ?? [];
                            if ($mime === '' || !in_array($mime, $allowedMimes, true)) {
                                return null;
                            }
                        }
                        if ($ext !== 'pdf' && @getimagesize($tmpPath) === false) {
                            return null;
                        }
                        if (!is_dir($uploadAbs)) {
                            @mkdir($uploadAbs, 0755, true);
                        }
                        $fname = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        if (move_uploaded_file($tmpPath, $uploadAbs . '/' . $fname)) {
                            return $uploadSub . '/' . $fname;
                        }
                        return null;
                    };

                    $gambarPath = $saveUpload('gambar_pemohon', 'gambar', ['jpg', 'jpeg', 'png', 'webp']);
                    $mykadPath  = $saveUpload('no_kp_pdf', 'mykad', ['pdf', 'jpg', 'jpeg', 'png']);
                    $ssmPath    = ($ssmStatus === 'Ada') ? $saveUpload('ssm_pdf', 'ssm', ['pdf', 'jpg', 'jpeg', 'png']) : null;
                    $tifoidPath = ($tifoidStatus === 'Ada') ? $saveUpload('buku_suntikan_tifoid_pdf', 'tifoid', ['pdf', 'jpg', 'jpeg', 'png']) : null;
                    $sijilPath  = ($sijilStatus === 'Ada') ? $saveUpload('sijil_pengendali_makanan_pdf', 'sijil', ['pdf', 'jpg', 'jpeg', 'png']) : null;

                    $origLokasiId = (int)$origRow['lokasi_id'];
                    $origLokasi   = (string)$origRow['lokasi_bazar'];
                    $origPetak    = (string)($origRow['pilihan_petak'] ?: '1 Petak');
                    $origTahun    = (string)($origRow['tahun_bazar'] ?: date('Y'));
                    $origNoUndi   = ($noPetakInput !== '') ? $noPetakInput : (!empty($origRow['no_undi']) ? (string)$origRow['no_undi'] : null);
                    $noRujukanBaru = generateNoRujukanPermohonan($conn, $origTahun);
                    $usernameBaru  = 'jual_semula_' . preg_replace('/[^0-9]/', '', $noKp);

                    $conn->begin_transaction();
                    try {
                        $ins = $conn->prepare("
                            INSERT INTO permohonan_bazar (
                                no_rujukan, gmail, username, ssm_pdf, buku_suntikan_tifoid_pdf, sijil_pengendali_makanan_pdf,
                                nama_penuh, no_kp, no_kp_pdf, gambar_pemohon, alamat, no_telefon,
                                tifoid_status, tarikh_suntikan, sijil_pengendali_makanan_status, ssm_muar_status,
                                lokasi_bazar, pilihan_petak, kategori_jualan, jenis_kategori_jualan, pengakuan,
                                status, tarikh_semakan, disemak_oleh, lokasi_id, tahun_bazar,
                                no_undi, tarikh_no_undi, no_resit_pelbagai, status_kehadiran_undi
                            ) VALUES (
                                ?, ?, ?, ?, ?, ?,
                                ?, ?, ?, ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, ?, ?, ?, 1,
                                'Disemak', NOW(), ?, ?, ?,
                                ?, NOW(), ?, 'Hadir'
                            )
                        ");
                        $ins->bind_param(
                            "sssssssssssssssssssssisss",
                            $noRujukanBaru, $gmail, $usernameBaru, $ssmPath, $tifoidPath, $sijilPath,
                            $namaPenuh, $noKp, $mykadPath, $gambarPath, $alamat, $noTelefon,
                            $tifoidStatus, $tarikhSuntikDb, $sijilStatus, $ssmStatus,
                            $origLokasi, $origPetak, $kategori, $jenisJualan,
                            $adminStaf, $origLokasiId, $origTahun,
                            $origNoUndi, $resitJual
                        );
                        if (!$ins->execute()) {
                            throw new Exception('Gagal mencipta rekod permohonan peniaga baharu.');
                        }
                        $newAppId = (int)$ins->insert_id;
                        $ins->close();

                        $upd = $conn->prepare("
                            UPDATE permohonan_bazar
                            SET status_jual_semula = 'Menunggu Kelulusan',
                                no_undi = COALESCE(NULLIF(?, ''), no_undi),
                                pembeli_jual_semula = ?,
                                pembeli_permohonan_id = ?,
                                no_resit_jual_semula = ?,
                                tarikh_jual_semula = NOW()
                            WHERE id = ? LIMIT 1
                        ");
                        $upd->bind_param("ssisi", $origNoUndi, $namaPenuh, $newAppId, $resitJual, $pId);
                        if (!$upd->execute()) {
                            throw new Exception('Gagal mengemaskini status jualan semula petak asal.');
                        }
                        $upd->close();

                        $conn->commit();
                        logAuditActivity($conn, 'REKOD_JUAL_SEMULA_PETAK', "Staf merekod jualan semula petak " . formatNoRujukan($pId) . " kepada {$namaPenuh} (Resit: {$resitJual}, Rujukan Baharu: {$noRujukanBaru}) - Menunggu kelulusan Ketua Jabatan", $pId);

                        // Hantar e-mel notifikasi kepada peniaga baharu (Status: Disemak / Menunggu Kelulusan Ketua Jabatan)
                        if (filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                            $catatanJs = "Rekod permohonan petak dijual semula anda di {$origLokasi} (Petak {$origNoUndi}, No. Resit Pelbagai: {$resitJual}) telah direkodkan oleh staf MPM dan kini sedang menunggu kelulusan rasmi Ketua Jabatan.";
                            @sendPermohonanEmail($gmail, $namaPenuh, 'Disemak', $catatanJs, '', [
                                'id' => $newAppId,
                                'no_rujukan' => $noRujukanBaru,
                                'lokasi_bazar' => $origLokasi,
                                'kategori_jualan' => $kategori,
                                'jenis_kategori_jualan' => $jenisJualan,
                                'tahun_bazar' => $origTahun,
                                'no_undi' => $origNoUndi,
                                'no_resit_pelbagai' => $resitJual,
                            ]);
                        }

                        $successMsg = "Maklumat peniaga baharu (" . htmlspecialchars($namaPenuh) . ", Rujukan: " . htmlspecialchars($noRujukanBaru) . ", Resit: " . htmlspecialchars($resitJual) . ") berjaya direkodkan dan telah dihantar kepada Ketua Jabatan untuk kelulusan.";
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $errorMsg = safeErrorMessage('Gagal menyimpan rekod peniaga baharu.', $e->getMessage());
                    }
                }
            }
        } elseif ($action === 'batal_jual_semula') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                // Semak jika ada rekod permohonan baharu yang masih menunggu kelulusan ('Disemak') untuk dibersihkan
                $stmtChkB = $conn->prepare("SELECT pembeli_permohonan_id, status_jual_semula FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $stmtChkB->bind_param("i", $pId);
                $stmtChkB->execute();
                $rowChkB = $stmtChkB->get_result()->fetch_assoc();
                $stmtChkB->close();

                if ($rowChkB && ($rowChkB['status_jual_semula'] ?? '') === 'Telah Dijual Semula') {
                    $errorMsg = "Rekod jualan semula yang telah diluluskan oleh Ketua Jabatan tidak boleh diubah atau dibatalkan.";
                } else {
                    if ($rowChkB && ($rowChkB['status_jual_semula'] ?? '') === 'Menunggu Kelulusan' && !empty($rowChkB['pembeli_permohonan_id'])) {
                        $pendingBuyerId = (int)$rowChkB['pembeli_permohonan_id'];
                        $delPending = $conn->prepare("DELETE FROM permohonan_bazar WHERE id = ? AND status = 'Disemak' LIMIT 1");
                        if ($delPending) {
                            $delPending->bind_param("i", $pendingBuyerId);
                            $delPending->execute();
                            $delPending->close();
                        }
                    }

                    $upd = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Tersedia', pembeli_jual_semula = NULL, pembeli_permohonan_id = NULL, no_resit_jual_semula = NULL, tarikh_jual_semula = NULL WHERE id = ? LIMIT 1");
                    if ($upd) {
                        $upd->bind_param("i", $pId);
                        if ($upd->execute()) {
                            logAuditActivity($conn, 'BATAL_JUAL_SEMULA_PETAK', "Membatalkan status jualan semula petak bagi " . formatNoRujukan($pId), $pId);
                            $successMsg = "Status jualan semula bagi " . formatNoRujukan($pId) . " telah ditetapkan semula kepada Tersedia Dijual Semula.";
                        } else {
                            $errorMsg = "Gagal menetapkan semula status jualan semula.";
                        }
                        $upd->close();
                    }
                }
            }
        }
    }
}

// 2. Pilihan Tahun & Tapisan
$tahunPilihan = trim($_GET['tahun_filter'] ?? ($_GET['tahun'] ?? ''));
if ($tahunPilihan !== '' && (in_array($tahunPilihan, $tahunList) || preg_match('/^\d{4}$/', $tahunPilihan))) {
    $tahunSemasa = $conn->real_escape_string($tahunPilihan);
} else {
    $tahunSemasa = $tahunList[0] ?? (string)date('Y');
}

if (!in_array($tahunSemasa, $tahunList)) {
    $tahunList[] = $tahunSemasa;
    rsort($tahunList);
}

$noIcPilihan = trim($_GET['no_ic_filter'] ?? ($_GET['no_ic'] ?? ''));
$lokasiPilihan = trim($_GET['lokasi_filter'] ?? ($_GET['lokasi'] ?? ''));
$jenisPetakPilihan = trim($_GET['jenis_petak_filter'] ?? ($_GET['jenis_petak'] ?? ''));
$kategoriPilihan = trim($_GET['kategori_filter'] ?? ($_GET['kategori'] ?? ''));
$sebabPilihan = trim($_GET['sebab_filter'] ?? '');
$statusJualPilihan = trim($_GET['status_jual_filter'] ?? '');

$quotaUndianData = getQuotaEligibilityData($conn, $tahunSemasa);

// Syarat SQL asas
$whereClauses = ["p.status = 'Diluluskan'", "p.tahun_bazar = '{$tahunSemasa}'"];
if ($lokasiPilihan !== '' && $lokasiPilihan !== 'Semua Lokasi') {
    $safeLokasi = $conn->real_escape_string($lokasiPilihan);
    $whereClauses[] = "p.lokasi_bazar = '{$safeLokasi}'";
}
if ($jenisPetakPilihan !== '' && $jenisPetakPilihan !== 'Semua Jenis Petak') {
    $safePetak = $conn->real_escape_string($jenisPetakPilihan);
    $whereClauses[] = "p.pilihan_petak = '{$safePetak}'";
}
if ($kategoriPilihan !== '' && $kategoriPilihan !== 'Semua Kategori') {
    $safeKategori = $conn->real_escape_string($kategoriPilihan);
    $whereClauses[] = "p.kategori_jualan = '{$safeKategori}'";
}
if ($noIcPilihan !== '') {
    $cleanIc = preg_replace('/[^0-9]/', '', $noIcPilihan);
    $safeIcRaw = $conn->real_escape_string($noIcPilihan);
    if (!empty($cleanIc)) {
        $safeIcClean = $conn->real_escape_string($cleanIc);
        $whereClauses[] = "(REPLACE(p.no_kp, '-', '') LIKE '%{$safeIcClean}%' OR p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%' OR p.pembeli_jual_semula LIKE '%{$safeIcRaw}%')";
    } else {
        $whereClauses[] = "(p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%' OR p.pembeli_jual_semula LIKE '%{$safeIcRaw}%')";
    }
}
$whereSql = implode(" AND ", $whereClauses);

// 3. Kumpulkan senarai Petak Dijual Semula & Statistik
$senaraiDijualSemula = [];
$stats = [
    'total_rekod' => 0,
    'total_petak' => 0,
    'tersedia_rekod' => 0,
    'tersedia_petak' => 0,
    'terjual_rekod' => 0,
    'terjual_petak' => 0,
    'sebab_tidak_hadir' => 0,
    'sebab_tidak_berminat' => 0
];

$pRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.lokasi_id, p.lokasi_bazar, p.pilihan_petak, p.kategori_jualan, p.tahun_bazar, p.no_undi, p.no_resit_pelbagai, p.status_kehadiran_undi, p.status_jual_semula, p.pembeli_jual_semula, p.pembeli_permohonan_id, p.no_resit_jual_semula, p.tarikh_jual_semula, p.created_at
    FROM permohonan_bazar p
    WHERE {$whereSql}
    ORDER BY p.created_at ASC, p.id ASC
");

if ($pRes) {
    while ($pRow = $pRes->fetch_assoc()) {
        $qInfo = $quotaUndianData['by_id'][(int)$pRow['id']] ?? null;
        if (!$qInfo) continue;

        $hasResit = trim((string)($pRow['no_resit_pelbagai'] ?? '')) !== '';
        $isHadir = !empty($pRow['no_undi']) || (($pRow['status_kehadiran_undi'] ?? '') === 'Hadir');
        $petakNeed = (strpos((string)($pRow['pilihan_petak'] ?? ''), '2') !== false) ? 2 : 1;

        $sebab = '';
        if (!empty($qInfo['is_tidak_hadir'])) {
            $sebab = 'tidak_hadir';
        } elseif (!empty($qInfo['is_layak']) && $isHadir && !$hasResit) {
            $sebab = 'tidak_berminat';
        } else {
            continue;
        }

        $isSold = (($pRow['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');

        // Statistik keseluruhan bagi tapisan lokasi/tahun
        $stats['total_rekod']++;
        $stats['total_petak'] += $petakNeed;
        if ($sebab === 'tidak_hadir') {
            $stats['sebab_tidak_hadir']++;
        } else {
            $stats['sebab_tidak_berminat']++;
        }

        if ($isSold) {
            $stats['terjual_rekod']++;
            $stats['terjual_petak'] += $petakNeed;
        } else {
            $stats['tersedia_rekod']++;
            $stats['tersedia_petak'] += $petakNeed;
        }

        // Tapisan tambahan Sebab & Status Jualan
        if ($sebabPilihan !== '' && $sebab !== $sebabPilihan) {
            continue;
        }
        if ($statusJualPilihan === 'tersedia' && $isSold) {
            continue;
        }
        if ($statusJualPilihan === 'terjual' && !$isSold) {
            continue;
        }

        $pRow['_sebab_jual_semula'] = $sebab;
        $pRow['_petak_count'] = $petakNeed;
        $senaraiDijualSemula[] = $pRow;
    }
}

$totalActiveList = count($senaraiDijualSemula);
$pageNumber = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 10;
$totalPages = max(1, (int)ceil($totalActiveList / $limit));
if ($pageNumber > $totalPages) {
    $pageNumber = $totalPages;
}
$offset = ($pageNumber - 1) * $limit;
$paparanList = array_slice($senaraiDijualSemula, $offset, $limit);

// Query string untuk pagination & form POST
$filterQuery = '&tahun_filter=' . urlencode($tahunSemasa);
if ($noIcPilihan !== '') $filterQuery .= '&no_ic_filter=' . urlencode($noIcPilihan);
if ($lokasiPilihan !== '') $filterQuery .= '&lokasi_filter=' . urlencode($lokasiPilihan);
if ($jenisPetakPilihan !== '') $filterQuery .= '&jenis_petak_filter=' . urlencode($jenisPetakPilihan);
if ($kategoriPilihan !== '') $filterQuery .= '&kategori_filter=' . urlencode($kategoriPilihan);
if ($sebabPilihan !== '') $filterQuery .= '&sebab_filter=' . urlencode($sebabPilihan);
if ($statusJualPilihan !== '') $filterQuery .= '&status_jual_filter=' . urlencode($statusJualPilihan);
?>

<style>
    .resale-wrap {
        padding: 10px 0 30px;
    }

    .page-header-box {
        background: #ffffff;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }

    .page-header-box h1 {
        font-size: 22px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 6px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .page-header-box p {
        color: #64748b;
        font-size: 13.5px;
        margin: 0;
    }

    .stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(215px, 1fr));
        gap: 18px;
        margin-bottom: 24px;
    }

    .stat-card-box {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        display: flex;
        align-items: center;
        gap: 16px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    }

    .stat-card-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 22px;
        font-weight: 700;
        color: #0f172a;
    }

    .stat-card-info span {
        font-size: 12.5px;
        color: #64748b;
        font-weight: 500;
    }

    .card-box {
        background: #ffffff;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        margin-bottom: 24px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        overflow: hidden;
    }

    .card-box-header {
        padding: 18px 24px;
        border-bottom: 1px solid #e2e8f0;
        background: #fafbfc;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-box-header h3 {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .table-modern {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .table-modern th {
        background: #f8fafc;
        color: #475569;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 11.5px;
        letter-spacing: 0.5px;
        padding: 12px 14px;
        border-bottom: 2px solid #e2e8f0;
    }

    .table-modern td {
        padding: 12px 14px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #334155;
    }

    .pagination {
        display: flex;
        padding-left: 0;
        list-style: none;
        gap: 4px;
        margin: 0;
    }

    .pagination .page-item .page-link {
        color: #334155;
        background-color: #ffffff;
        border: 1px solid #cbd5e1;
        padding: 6px 14px;
        font-size: 13px;
        border-radius: 6px;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    .pagination .page-item.active .page-link {
        background-color: #7c3aed;
        border-color: #7c3aed;
        color: #ffffff;
        font-weight: 600;
    }

    .pagination .page-item.disabled .page-link {
        color: #94a3b8;
        background-color: #f8fafc;
        border-color: #e2e8f0;
        cursor: not-allowed;
    }
</style>

<div class="resale-wrap">

    <!-- PAGE HEADER -->
    <div class="page-header-box">
        <div>
            <h1>
                <i class="bi bi-shop-window" style="color: #7c3aed;"></i>
                Petak Dijual Semula
            </h1>
            <p>
                Pengurusan petak bazar yang dibuka untuk jualan semula daripada peniaga yang <strong>Tidak Hadir</strong> atau <strong>Hadir tetapi tidak mengisi No. Resit Pelbagai</strong> (dikira tidak berminat).
            </p>
        </div>
    </div>

    <!-- NOTIFIKASI / ALERT -->
    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success d-flex align-items-center mb-4" role="alert" style="border-radius:10px;">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($successMsg) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger d-flex align-items-center mb-4" role="alert" style="border-radius:10px;">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($errorMsg) ?></div>
        </div>
    <?php endif; ?>

    <!-- STATS CARDS -->
    <div class="stat-grid">
        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ede9fe; color:#7c3aed;">
                <i class="bi bi-shop-window"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#6d28d9;"><?= $stats['total_petak'] ?> Petak</h4>
                <span>Jumlah Dijual Semula (<?= $stats['total_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef3c7; color:#b45309;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#b45309;"><?= $stats['tersedia_petak'] ?> Petak</h4>
                <span>Tersedia Dijual Semula (<?= $stats['tersedia_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#059669;"><?= $stats['terjual_petak'] ?> Petak</h4>
                <span>Telah Dijual Semula (<?= $stats['terjual_rekod'] ?> Rekod)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef2f2; color:#dc2626;">
                <i class="bi bi-pie-chart-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $stats['sebab_tidak_hadir'] ?> / <?= $stats['sebab_tidak_berminat'] ?></h4>
                <span>Tidak Hadir / Tidak Berminat</span>
            </div>
        </div>
    </div>

    <!-- SENARAI PETAK DIJUAL SEMULA -->
    <div class="card-box">
        <div class="card-box-header">
            <div>
                <h3 class="mb-1"><i class="bi bi-list-ul" style="color:#7c3aed;"></i> Senarai Petak Untuk Dijual Semula (Tahun <?= htmlspecialchars($tahunSemasa) ?>)</h3>
                <span class="text-muted small">Rekodkan nama peniaga baharu dan No. Resit Pelbagai baharu apabila petak berjaya dijual semula.</span>
            </div>
            <span class="badge px-3 py-2 fw-bold" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 13px;">
                <?= $totalActiveList ?> Rekod Dipaparkan
            </span>
        </div>

        <!-- Penapis -->
        <div class="p-3 bg-light border-top border-bottom">
            <form method="GET" action="dashboard.php" class="d-flex align-items-center gap-2 flex-wrap m-0">
                <input type="hidden" name="page" value="petak_dijual_semula">

                <!-- Tahun -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_tahun_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-calendar3"></i> Tahun:
                    </label>
                    <select name="tahun_filter" id="filter_tahun_js" class="form-select form-select-sm" style="min-width: 95px; font-weight: 500;" onchange="this.form.submit()">
                        <?php foreach ($tahunList as $thn): ?>
                            <option value="<?= htmlspecialchars($thn) ?>" <?= ($thn == $tahunSemasa) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($thn) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- No. KP / Nama -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_ic_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-card-text"></i> No. KP:
                    </label>
                    <input type="text" name="no_ic_filter" id="filter_ic_js" class="form-control form-control-sm" value="<?= htmlspecialchars($noIcPilihan) ?>" placeholder="Cari No. KP / Nama..." style="min-width: 170px;">
                </div>

                <!-- Tempat / Lokasi -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_lokasi_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-geo-alt"></i> Tempat:
                    </label>
                    <select name="lokasi_filter" id="filter_lokasi_js" class="form-select form-select-sm" style="min-width: 175px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Tempat --</option>
                        <?php foreach ($lokasiList as $lok): ?>
                            <option value="<?= htmlspecialchars($lok) ?>" <?= ($lokasiPilihan === $lok) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lok) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Jenis Petak -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_petak_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-shop"></i> Jenis Petak:
                    </label>
                    <select name="jenis_petak_filter" id="filter_petak_js" class="form-select form-select-sm" style="min-width: 145px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Petak --</option>
                        <?php foreach ($jenisPetakList as $jp): ?>
                            <option value="<?= htmlspecialchars($jp) ?>" <?= ($jenisPetakPilihan === $jp) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($jp) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Kategori -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_kategori_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-tag"></i> Kategori:
                    </label>
                    <select name="kategori_filter" id="filter_kategori_js" class="form-select form-select-sm" style="min-width: 155px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= htmlspecialchars($kat) ?>" <?= ($kategoriPilihan === $kat) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Sebab -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_sebab_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-exclamation-circle"></i> Sebab:
                    </label>
                    <select name="sebab_filter" id="filter_sebab_js" class="form-select form-select-sm" style="min-width: 150px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Sebab --</option>
                        <option value="tidak_berminat" <?= ($sebabPilihan === 'tidak_berminat') ? 'selected' : '' ?>>Hadir - Tidak Berminat</option>
                        <option value="tidak_hadir" <?= ($sebabPilihan === 'tidak_hadir') ? 'selected' : '' ?>>Tidak Hadir</option>
                    </select>
                </div>

                <!-- Status Jualan -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_status_js" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-check2-circle"></i> Status:
                    </label>
                    <select name="status_jual_filter" id="filter_status_js" class="form-select form-select-sm" style="min-width: 145px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Status --</option>
                        <option value="tersedia" <?= ($statusJualPilihan === 'tersedia') ? 'selected' : '' ?>>Tersedia</option>
                        <option value="terjual" <?= ($statusJualPilihan === 'terjual') ? 'selected' : '' ?>>Telah Dijual Semula</option>
                    </select>
                </div>

                <!-- Butang Tapis & Reset -->
                <div class="d-flex align-items-center gap-1 ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 px-3">
                        <i class="bi bi-funnel"></i> Tapis
                    </button>
                    <?php if ($noIcPilihan !== '' || $lokasiPilihan !== '' || $jenisPetakPilihan !== '' || $kategoriPilihan !== '' || $sebabPilihan !== '' || $statusJualPilihan !== ''): ?>
                        <a href="dashboard.php?page=petak_dijual_semula&tahun_filter=<?= urlencode($tahunSemasa) ?>" class="btn btn-sm btn-outline-secondary" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Jadual -->
        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width: 50px;">Bil</th>
                            <th>No. Rujukan</th>
                            <th>Nama Peniaga Asal</th>
                            <th>No. Tel &amp; Kad Pengenalan</th>
                            <th>Lokasi Bazar</th>
                            <th>Jenis Petak</th>
                            <th>Kategori Jualan</th>
                            <th class="text-center">No. Petak</th>
                            <th class="text-center">Sebab Dijual Semula</th>
                            <th class="text-center" style="min-width: 210px;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paparanList)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">
                                    Tiada petak untuk dijual semula bagi tapisan ini (Tahun <?= htmlspecialchars($tahunSemasa) ?>).
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paparanList as $idx => $p): ?>
                                <?php
                                $refFormatted = formatNoRujukan($p);
                                $stJual = $p['status_jual_semula'] ?? 'Tersedia';
                                $isSold = ($stJual === 'Telah Dijual Semula');
                                $isPendingKj = ($stJual === 'Menunggu Kelulusan');
                                $sebabJs = $p['_sebab_jual_semula'] ?? 'tidak_hadir';
                                ?>
                                <tr style="<?= $isSold ? 'background: #f0fdf4;' : ($isPendingKj ? 'background: #fffbeb;' : 'background: #fdfaff;') ?>">
                                    <td><?= $offset + $idx + 1 ?></td>
                                    <td class="fw-bold font-monospace" style="color:#6d28d9;"><?= htmlspecialchars($refFormatted) ?></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['nama_penuh']) ?></td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td class="fw-semibold"><?= htmlspecialchars($p['lokasi_bazar']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1" style="font-size: 11px;">
                                            <?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($p['kategori_jualan']) ?></td>
                                    <td class="text-center">
                                        <?php if (!empty($p['no_undi'])): ?>
                                            <span class="badge px-2 py-1 fw-bold font-monospace" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 12px;">
                                                Petak <?= htmlspecialchars($p['no_undi']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">Belum Ditetapkan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($sebabJs === 'tidak_berminat'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                <i class="bi bi-exclamation-circle-fill me-1"></i> Hadir - Tidak Berminat
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 2px;">No. Resit Pelbagai tidak diisi</div>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                <i class="bi bi-person-x-fill me-1"></i> Tidak Hadir
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 2px;">Tidak hadir sesi pengundian</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isSold): ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                    <i class="bi bi-check-circle-fill me-1"></i> Telah Dijual Semula
                                                </span>
                                                <div class="small fw-bold text-dark">
                                                    <?= htmlspecialchars($p['pembeli_jual_semula'] ?? '-') ?>
                                                </div>
                                                <div class="small font-monospace text-muted" style="font-size: 11px;">
                                                    Resit: <?= htmlspecialchars($p['no_resit_jual_semula'] ?? '-') ?>
                                                    <?php if (!empty($p['tarikh_jual_semula'])): ?>
                                                        &bull; <?= date('d/m/Y', strtotime($p['tarikh_jual_semula'])) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted" style="font-size: 10.5px;">
                                                    <i class="bi bi-lock-fill me-1"></i>Dikunci (Diluluskan Ketua Jabatan)
                                                </div>
                                            </div>
                                        <?php elseif ($isPendingKj): ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1 fw-bold" style="font-size: 11px;">
                                                    <i class="bi bi-hourglass-split me-1"></i> Menunggu Kelulusan Ketua Jabatan
                                                </span>
                                                <div class="small fw-bold text-dark">
                                                    <?= htmlspecialchars($p['pembeli_jual_semula'] ?? '-') ?>
                                                </div>
                                                <div class="small font-monospace text-muted" style="font-size: 11px;">
                                                    Resit: <?= htmlspecialchars($p['no_resit_jual_semula'] ?? '-') ?>
                                                </div>
                                                <form method="POST" action="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="m-0 mt-1" onsubmit="return confirm('Batalkan rekod jualan semula yang sedang menunggu kelulusan Ketua Jabatan ini?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="batal_jual_semula">
                                                    <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 10.5px;">
                                                        <i class="bi bi-x-circle me-1"></i> Batal
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-2">
                                                <span class="badge px-2 py-1 fw-bold" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 11px;">
                                                    <i class="bi bi-shop-window me-1"></i> Tersedia Dijual Semula
                                                </span>
                                                <button type="button"
                                                    class="btn btn-sm fw-bold text-white px-3 py-1"
                                                    style="background:#7c3aed; border-radius:8px; font-size:12px;"
                                                    onclick='openRekodJualSemulaModal(<?= htmlspecialchars(json_encode([
                                                        "id" => (int)$p["id"],
                                                        "no_rujukan" => $refFormatted,
                                                        "nama_asal" => $p["nama_penuh"],
                                                        "lokasi_bazar" => $p["lokasi_bazar"],
                                                        "pilihan_petak" => $p["pilihan_petak"] ?: "1 Petak",
                                                        "no_undi" => $p["no_undi"] ?: "-",
                                                        "tahun_bazar" => $p["tahun_bazar"] ?: $tahunSemasa,
                                                        "kategori_jualan" => $p["kategori_jualan"] ?: ""
                                                    ]), ENT_QUOTES, "UTF-8") ?>)'>
                                                    <i class="bi bi-pencil-square me-1"></i> Rekod
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalActiveList > 0): ?>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 px-4 py-3" style="border-top: 1px solid #e2e8f0; background: #fafbfc;">
                    <div class="small text-muted">
                        Menunjukkan <strong><?= min($offset + 1, $totalActiveList) ?></strong> hingga <strong><?= min($offset + count($paparanList), $totalActiveList) ?></strong> daripada <strong><?= $totalActiveList ?></strong> rekod
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Navigasi Halaman Petak Dijual Semula">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($pageNumber <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelumnya</span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber - 1 ?>">
                                            <i class="bi bi-chevron-left"></i> Sebelumnya
                                        </a>
                                    <?php endif; ?>
                                </li>

                                <?php
                                $startPage = max(1, $pageNumber - 2);
                                $endPage = min($totalPages, $pageNumber + 2);
                                for ($i = $startPage; $i <= $endPage; $i++) {
                                    $activeClass = ($i === $pageNumber) ? 'active' : '';
                                    echo '<li class="page-item ' . $activeClass . '"><a class="page-link" href="dashboard.php?page=petak_dijual_semula' . $filterQuery . '&p=' . $i . '">' . $i . '</a></li>';
                                }
                                ?>

                                <li class="page-item <?= ($pageNumber >= $totalPages) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber >= $totalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber + 1 ?>">
                                            Seterusnya <i class="bi bi-chevron-right"></i>
                                        </a>
                                    <?php endif; ?>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- MODAL REKOD PENIAGA BAHARU (PETAK DIJUAL SEMULA) -->
<style>
    .rjs-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 99999;
        background: rgba(15, 23, 42, 0.58);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
        padding: 20px;
        overflow: hidden;
    }
    .rjs-modal-dialog {
        background: #f8fafc;
        border-radius: 18px;
        width: 100%;
        max-width: 840px;
        height: 88vh;
        max-height: 88vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 28px 65px rgba(15, 23, 42, 0.32);
        font-family: 'Outfit', sans-serif;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    .rjs-modal-header {
        padding: 20px 26px;
        background: linear-gradient(135deg, #0f766e 0%, #115e59 55%, #134e4a 100%);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-shrink: 0;
    }
    .rjs-modal-body {
        padding: 22px 26px;
        overflow-y: auto;
        overscroll-behavior: contain;
        flex: 1;
        min-height: 0;
    }
    .rjs-modal-body::-webkit-scrollbar {
        width: 7px;
    }
    .rjs-modal-body::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 999px;
    }
    .rjs-summary-strip {
        background: linear-gradient(135deg, #f5f3ff 0%, #eef2ff 100%);
        border: 1px solid #ddd6fe;
        border-radius: 14px;
        padding: 14px 18px;
        margin-bottom: 18px;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 14px;
    }
    .rjs-summary-item {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .rjs-summary-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: #ffffff;
        color: #6d28d9;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        box-shadow: 0 2px 6px rgba(109, 40, 217, 0.12);
        flex-shrink: 0;
    }
    .rjs-section-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 18px 20px;
        margin-bottom: 16px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    .rjs-section-head {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
        padding-bottom: 10px;
        border-bottom: 1px solid #f1f5f9;
    }
    .rjs-step-badge {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        background: #e6f4f2;
        color: #0f766e;
        font-weight: 800;
        font-size: 13px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .rjs-section-title {
        font-weight: 700;
        color: #0f172a;
        font-size: 14.5px;
        margin: 0;
    }
    .rjs-label {
        display: block;
        font-size: 12.5px;
        font-weight: 700;
        color: #334155;
        margin-bottom: 5px;
    }
    .rjs-input,
    .rjs-select,
    .rjs-textarea {
        width: 100%;
        padding: 9px 12px;
        font-size: 13px;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
        color: #0f172a;
        transition: all 0.2s ease;
        outline: none;
    }
    .rjs-input:focus,
    .rjs-select:focus,
    .rjs-textarea:focus {
        border-color: #0f766e;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
    }
    .rjs-resit-input {
        background: #f5f3ff;
        border-color: #c4b5fd;
        font-family: monospace;
        font-weight: 700;
        color: #5b21b6;
    }
    .rjs-resit-input:focus {
        border-color: #7c3aed;
        box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.14);
    }
    .rjs-upload-tile {
        background: #f8fafc;
        border: 1.5px dashed #cbd5e1;
        border-radius: 11px;
        padding: 11px 13px;
        transition: border-color 0.2s, background 0.2s;
    }
    .rjs-upload-tile:hover {
        border-color: #0f766e;
        background: #f0fdfa;
    }
    .rjs-upload-tile .rjs-upload-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 6px;
    }
    .rjs-upload-tile .rjs-upload-name {
        font-size: 12.5px;
        font-weight: 700;
        color: #1e293b;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .rjs-upload-tile .rjs-upload-hint {
        font-size: 10.5px;
        font-weight: 600;
        color: #64748b;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        padding: 1px 7px;
        border-radius: 999px;
    }
    .rjs-upload-tile input[type="file"] {
        font-size: 12px;
        border-radius: 8px;
        background: #ffffff;
    }
    .rjs-modal-footer {
        padding: 14px 26px;
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        flex-shrink: 0;
    }
    @media (max-width: 768px) {
        .rjs-summary-strip {
            grid-template-columns: 1fr;
        }
    }
</style>

<div id="modalRekodJualSemula" class="rjs-modal-backdrop">
    <div class="rjs-modal-dialog">
        <div class="rjs-modal-header">
            <div style="display:flex; align-items:center; gap:12px;">
                <div style="width:42px; height:42px; border-radius:12px; background:rgba(255,255,255,0.16); display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">
                    <i class="bi bi-shop-window"></i>
                </div>
                <div>
                    <h5 style="margin:0; font-weight:800; font-size:17px;">Rekod Maklumat Peniaga Baharu</h5>
                    <div style="font-size:12px; color:#ccfbf1; margin-top:2px;">
                        Petak Dijual Semula &bull; Lengkapkan maklumat permohonan &amp; No. Resit Pelbagai
                    </div>
                </div>
            </div>
            <button type="button" onclick="closeRekodJualSemulaModal()" style="border:none; background:rgba(255,255,255,0.16); color:#ffffff; width:36px; height:36px; border-radius:10px; font-size:20px; line-height:1; cursor:pointer; display:flex; align-items:center; justify-content:center;">&times;</button>
        </div>

        <form method="POST" action="dashboard.php?page=petak_dijual_semula<?= $filterQuery ?>&p=<?= $pageNumber ?>" enctype="multipart/form-data" id="formRekodJualSemula" style="display:flex; flex-direction:column; flex:1; overflow:hidden; margin:0;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="rekod_jual_semula">
            <input type="hidden" name="permohonan_id" id="rjs_permohonan_id">

            <div class="rjs-modal-body">
                <!-- Ringkasan Petak Asal -->
                <div class="rjs-summary-strip">
                    <div class="rjs-summary-item">
                        <div class="rjs-summary-icon"><i class="bi bi-geo-alt-fill"></i></div>
                        <div>
                            <div style="color:#64748b; font-size:11px; font-weight:600;">Lokasi Bazar</div>
                            <div id="rjs_lokasi" style="font-weight:700; color:#0f172a; font-size:13px;">-</div>
                        </div>
                    </div>
                    <div class="rjs-summary-item">
                        <div class="rjs-summary-icon"><i class="bi bi-grid-1x2-fill"></i></div>
                        <div>
                            <div style="color:#64748b; font-size:11px; font-weight:600;">Jenis Petak</div>
                            <div id="rjs_petak_undi" style="font-weight:800; color:#6d28d9; font-size:13px;">-</div>
                        </div>
                    </div>
                    <div class="rjs-summary-item">
                        <div class="rjs-summary-icon"><i class="bi bi-person-fill"></i></div>
                        <div>
                            <div style="color:#64748b; font-size:11px; font-weight:600;">Peniaga Asal</div>
                            <div id="rjs_peniaga_asal" style="font-weight:600; color:#334155; font-size:12.5px;">-</div>
                        </div>
                    </div>
                </div>

                <!-- 1. Maklumat Pemohon Baharu -->
                <div class="rjs-section-card">
                    <div class="rjs-section-head">
                        <span class="rjs-step-badge">1</span>
                        <h6 class="rjs-section-title">Maklumat Peniaga Baharu</h6>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="rjs-label">Nama Penuh <span class="text-danger">*</span></label>
                            <input type="text" name="nama_penuh" class="rjs-input" required placeholder="Seperti dalam Kad Pengenalan">
                        </div>
                        <div class="col-md-6">
                            <label class="rjs-label">No. Kad Pengenalan <span class="text-danger">*</span></label>
                            <input type="text" name="no_kp" class="rjs-input font-monospace" required placeholder="Cth: 900101-01-1234">
                        </div>
                        <div class="col-md-6">
                            <label class="rjs-label">No. Telefon <span class="text-danger">*</span></label>
                            <input type="text" name="no_telefon" class="rjs-input" required placeholder="Cth: 012-3456789">
                        </div>
                        <div class="col-md-6">
                            <label class="rjs-label">Alamat E-mel <span class="text-danger">*</span></label>
                            <input type="email" name="gmail" class="rjs-input" required placeholder="Cth: peniaga@gmail.com">
                        </div>
                        <div class="col-12">
                            <label class="rjs-label">Alamat Kediaman <span class="text-danger">*</span></label>
                            <textarea name="alamat" class="rjs-textarea" rows="2" required placeholder="Alamat penuh tempat tinggal"></textarea>
                        </div>
                    </div>
                </div>

                <!-- 2. Maklumat Perniagaan, No. Petak & No. Resit Pelbagai -->
                <div class="rjs-section-card">
                    <div class="rjs-section-head">
                        <span class="rjs-step-badge">2</span>
                        <h6 class="rjs-section-title">Maklumat Perniagaan, No. Petak &amp; Resit Pelbagai</h6>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="rjs-label"><i class="bi bi-grid-1x2 me-1" style="color:#0f766e;"></i>No. Petak <span class="text-danger">*</span></label>
                            <input type="text" name="no_petak" id="rjs_no_petak" class="rjs-input font-monospace fw-bold" required placeholder="Cth: KTD-18">
                        </div>
                        <div class="col-md-4">
                            <label class="rjs-label"><i class="bi bi-receipt me-1" style="color:#7c3aed;"></i>No. Resit Pelbagai <span class="text-danger">*</span></label>
                            <input type="text" name="no_resit_jual_semula" class="rjs-input rjs-resit-input" required placeholder="Cth: MPM-RES-2027-088">
                        </div>
                        <div class="col-md-4">
                            <label class="rjs-label">Kategori Jualan <span class="text-danger">*</span></label>
                            <select name="kategori_jualan" id="rjs_kategori" class="rjs-select" required>
                                <option value="">-- Pilih Kategori --</option>
                                <option value="Makanan Berbakar">Makanan Berbakar</option>
                                <option value="Makanan Tidak Berbakar">Makanan Tidak Berbakar</option>
                                <option value="Minuman">Minuman</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="rjs-label">Jenis Kategori / Produk Jualan <span class="text-danger">*</span></label>
                            <input type="text" name="jenis_kategori_jualan" class="rjs-input" required placeholder="Cth: Ayam Percik, Nasi Lemak &amp; Kuih Muih">
                        </div>
                    </div>
                </div>

                <!-- 3. Dokumen Sokongan & Pengesahan (Pilih Ada/Tiada Dahulu) -->
                <div class="rjs-section-card" style="margin-bottom: 14px;">
                    <div class="rjs-section-head">
                        <span class="rjs-step-badge">3</span>
                        <h6 class="rjs-section-title">Dokumen Sokongan &amp; Kelayakan</h6>
                    </div>
                    <div class="row g-3">
                        <!-- Gambar Pemohon & Salinan MyKad -->
                        <div class="col-md-6">
                            <div class="rjs-upload-tile">
                                <div class="rjs-upload-head">
                                    <span class="rjs-upload-name"><i class="bi bi-person-bounding-box text-success"></i> Gambar Pemohon</span>
                                    <span class="rjs-upload-hint">JPG / PNG</span>
                                </div>
                                <input type="file" name="gambar_pemohon" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="rjs-upload-tile">
                                <div class="rjs-upload-head">
                                    <span class="rjs-upload-name"><i class="bi bi-credit-card-2-front text-primary"></i> Salinan MyKad</span>
                                    <span class="rjs-upload-hint">PDF / Gambar</span>
                                </div>
                                <input type="file" name="no_kp_pdf" class="form-control form-control-sm" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf,.jpg,.jpeg,.png,.webp">
                            </div>
                        </div>

                        <!-- Suntikan Anti-Tifoid -->
                        <div class="col-12">
                            <div class="rjs-upload-tile">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-5">
                                        <label class="rjs-label mb-1"><i class="bi bi-heart-pulse text-danger me-1"></i> Buku Suntikan Anti-Tifoid <span class="text-danger">*</span></label>
                                        <select name="tifoid_status" id="rjs_tifoid_status" class="rjs-select" required onchange="toggleRjsDoc('tifoid')">
                                            <option value="">-- Pilih Status --</option>
                                            <option value="Ada">Ada</option>
                                            <option value="Tiada">Tiada</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3" id="rjs_tifoid_date_wrap" style="display:none;">
                                        <label class="rjs-label mb-1">Tarikh Suntikan</label>
                                        <input type="date" name="tarikh_suntikan" id="rjs_tarikh_suntikan" class="rjs-input">
                                    </div>
                                    <div class="col-md-4" id="rjs_tifoid_file_wrap" style="display:none;">
                                        <label class="rjs-label mb-1">Muat Naik Dokumen (PDF / Gambar)</label>
                                        <input type="file" name="buku_suntikan_tifoid_pdf" id="rjs_tifoid_file" class="form-control form-control-sm" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf,.jpg,.jpeg,.png,.webp">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sijil Pengendali Makanan -->
                        <div class="col-12">
                            <div class="rjs-upload-tile">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-5">
                                        <label class="rjs-label mb-1"><i class="bi bi-award text-info me-1"></i> Sijil Pengendali Makanan <span class="text-danger">*</span></label>
                                        <select name="sijil_pengendali_makanan_status" id="rjs_sijil_status" class="rjs-select" required onchange="toggleRjsDoc('sijil')">
                                            <option value="">-- Pilih Status --</option>
                                            <option value="Ada">Ada</option>
                                            <option value="Tiada">Tiada</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7" id="rjs_sijil_file_wrap" style="display:none;">
                                        <label class="rjs-label mb-1">Muat Naik Sijil Pengendali Makanan (PDF / Gambar)</label>
                                        <input type="file" name="sijil_pengendali_makanan_pdf" id="rjs_sijil_file" class="form-control form-control-sm" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf,.jpg,.jpeg,.png,.webp">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pendaftaran SSM Muar -->
                        <div class="col-12">
                            <div class="rjs-upload-tile">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-5">
                                        <label class="rjs-label mb-1"><i class="bi bi-file-earmark-text text-warning me-1"></i> Pendaftaran SSM Muar <span class="text-danger">*</span></label>
                                        <select name="ssm_muar_status" id="rjs_ssm_status" class="rjs-select" required onchange="toggleRjsDoc('ssm')">
                                            <option value="">-- Pilih Status --</option>
                                            <option value="Ada">Ada</option>
                                            <option value="Tiada">Tiada</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7" id="rjs_ssm_file_wrap" style="display:none;">
                                        <label class="rjs-label mb-1">Muat Naik Salinan SSM (PDF / Gambar)</label>
                                        <input type="file" name="ssm_pdf" id="rjs_ssm_file" class="form-control form-control-sm" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf,.jpg,.jpeg,.png,.webp">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="background:#eef2ff; border:1px solid #c7d2fe; color:#312e81; padding:11px 15px; border-radius:11px; font-size:12.5px; display:flex; align-items:center; gap:9px;">
                    <i class="bi bi-shield-check" style="color:#4f46e5; font-size:17px; flex-shrink:0;"></i>
                    <span>Selepas disimpan, rekod peniaga baharu ini akan dihantar terus kepada <strong>Ketua Jabatan</strong> untuk semakan dan kelulusan rasmi.</span>
                </div>
            </div>

            <div class="rjs-modal-footer">
                <span style="font-size:12px; color:#64748b;"><span class="text-danger fw-bold">*</span> Ruangan wajib diisi</span>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light border px-3 py-2 fw-semibold" style="border-radius:9px;" onclick="closeRekodJualSemulaModal()">Batal</button>
                    <button type="submit" class="btn btn-sm fw-bold text-white px-4 py-2" style="background:#0f766e; border-radius:9px; box-shadow:0 4px 12px rgba(15,118,110,0.28);">
                        <i class="bi bi-send-check me-1"></i> Simpan &amp; Hantar Kepada Ketua Jabatan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function toggleRjsDoc(type) {
    if (type === 'tifoid') {
        const val = document.getElementById('rjs_tifoid_status').value;
        const show = (val === 'Ada');
        document.getElementById('rjs_tifoid_date_wrap').style.display = show ? 'block' : 'none';
        document.getElementById('rjs_tifoid_file_wrap').style.display = show ? 'block' : 'none';
        if (!show) {
            document.getElementById('rjs_tarikh_suntikan').value = '';
            document.getElementById('rjs_tifoid_file').value = '';
        }
    } else if (type === 'sijil') {
        const val = document.getElementById('rjs_sijil_status').value;
        const show = (val === 'Ada');
        document.getElementById('rjs_sijil_file_wrap').style.display = show ? 'block' : 'none';
        if (!show) document.getElementById('rjs_sijil_file').value = '';
    } else if (type === 'ssm') {
        const val = document.getElementById('rjs_ssm_status').value;
        const show = (val === 'Ada');
        document.getElementById('rjs_ssm_file_wrap').style.display = show ? 'block' : 'none';
        if (!show) document.getElementById('rjs_ssm_file').value = '';
    }
}

function openRekodJualSemulaModal(data) {
    const modal = document.getElementById('modalRekodJualSemula');
    const form = document.getElementById('formRekodJualSemula');
    if (form) form.reset();
    toggleRjsDoc('tifoid');
    toggleRjsDoc('sijil');
    toggleRjsDoc('ssm');
    document.getElementById('rjs_permohonan_id').value = data.id || '';
    document.getElementById('rjs_lokasi').textContent = (data.lokasi_bazar || '-') + ' (' + (data.tahun_bazar || '') + ')';
    const noPetakVal = (data.no_undi && data.no_undi !== '-') ? data.no_undi : '';
    document.getElementById('rjs_petak_undi').textContent = (data.pilihan_petak || '1 Petak');
    document.getElementById('rjs_no_petak').value = noPetakVal;
    document.getElementById('rjs_peniaga_asal').textContent = (data.nama_asal || '-') + ' (' + (data.no_rujukan || '') + ')';
    const selKat = document.getElementById('rjs_kategori');
    if (selKat) {
        const isBakar = (data.pilihan_petak && data.pilihan_petak.toLowerCase().indexOf('berbakar') !== -1);
        selKat.innerHTML = '';
        if (isBakar) {
            const opt = document.createElement('option');
            opt.value = 'Makanan Berbakar';
            opt.textContent = 'Makanan Berbakar';
            selKat.appendChild(opt);
            selKat.value = 'Makanan Berbakar';
        } else {
            const opt0 = document.createElement('option');
            opt0.value = '';
            opt0.textContent = '-- Pilih Kategori --';
            selKat.appendChild(opt0);

            ['Makanan Tidak Berbakar', 'Minuman'].forEach(function(k) {
                const opt = document.createElement('option');
                opt.value = k;
                opt.textContent = k;
                selKat.appendChild(opt);
            });
            selKat.value = '';
        }
    }
    if (modal) {
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
}

function closeRekodJualSemulaModal() {
    const modal = document.getElementById('modalRekodJualSemula');
    if (modal) modal.style.display = 'none';
    document.body.style.overflow = '';
}

document.addEventListener('click', function(e) {
    const modal = document.getElementById('modalRekodJualSemula');
    if (e.target === modal) closeRekodJualSemulaModal();
});
</script>
