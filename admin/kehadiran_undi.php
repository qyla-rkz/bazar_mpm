<?php
/**
 * ============================================================
 * MODUL REKOD KEHADIRAN & UNDI PETAK PENIAGA BAZAR
 * SMART BAZAR@MUAR - MAJLIS PERBANDARAN MUAR (MPM)
 * Kegunaan: Pentadbir memasukkan data daripada Borang Kehadiran
 *           Undi Petak (No. Resit Pelbagai, No. Undi Petak, Kehadiran)
 * ============================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login_administrator.php');
    exit;
}

require_once __DIR__ . '/../api/config.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$adminStaf = $_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM');
$successMsg = '';
$errorMsg = '';

// Dapatkan senarai tahun bazar yang tersedia
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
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
    $jenisPetakList = ['1 Petak', '2 Petak', 'Petak Berbakar'];
}

// ============================================================
// 1. PROSES POST: KEY-IN NO. RESIT, NO. UNDI PETAK & KEHADIRAN
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
        $action = $_POST['action'];

        if ($action === 'tetap_no_resit') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            $noResitInput = trim($_POST['no_resit_pelbagai'] ?? '');

            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                $chkJ = $conn->prepare("SELECT status_kehadiran_undi, status_jual_semula FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $chkJ->bind_param("i", $pId);
                $chkJ->execute();
                $rowJ = $chkJ->get_result()->fetch_assoc();
                $chkJ->close();

                if (!$rowJ) {
                    $errorMsg = "Permohonan peniaga tidak dijumpai.";
                } elseif (($rowJ['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula') {
                    $errorMsg = "Petak bagi permohonan ini telah pun direkodkan sebagai Telah Dijual Semula. Sila batalkan rekod jualan semula terlebih dahulu jika ingin mengubah No. Resit Pelbagai peniaga asal.";
                } else {
                    if ($noResitInput !== '') {
                        $upd = $conn->prepare("UPDATE permohonan_bazar SET no_resit_pelbagai = ?, status_kehadiran_undi = CASE WHEN status_kehadiran_undi = 'Belum Disahkan' THEN 'Hadir' ELSE status_kehadiran_undi END WHERE id = ?");
                        $upd->bind_param("si", $noResitInput, $pId);
                    } else {
                        $upd = $conn->prepare("UPDATE permohonan_bazar SET no_resit_pelbagai = NULL WHERE id = ?");
                        $upd->bind_param("i", $pId);
                    }
                    if ($upd && $upd->execute()) {
                        logAuditActivity($conn, 'KEMASKINI_NO_RESIT', "No. Resit Pelbagai dikemas kini kepada " . ($noResitInput !== '' ? $noResitInput : '(Kosong)'), $pId);
                        if ($noResitInput !== '') {
                            $successMsg = "No. Resit Pelbagai bagi permohonan " . formatNoRujukan($pId) . " berjaya disimpan (" . htmlspecialchars($noResitInput) . ").";
                        } else {
                            $successMsg = "No. Resit Pelbagai bagi permohonan " . formatNoRujukan($pId) . " telah dikosongkan. Jika peniaga hadir tanpa resit, petak akan disenaraikan dalam bahagian Petak Dijual Semula.";
                        }
                    } else {
                        $errorMsg = "Gagal menyimpan nombor resit pelbagai.";
                    }
                    if ($upd) $upd->close();
                }
            }
        } elseif ($action === 'tanda_hadir') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                $chk = $conn->prepare("SELECT id, nama_penuh, no_resit_pelbagai FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $chk->bind_param("i", $pId);
                $chk->execute();
                $cRow = $chk->get_result()->fetch_assoc();
                $chk->close();

                if (!$cRow) {
                    $errorMsg = "Permohonan peniaga tidak dijumpai.";
                } else {
                    $upd = $conn->prepare("UPDATE permohonan_bazar SET status_kehadiran_undi = 'Hadir' WHERE id = ? LIMIT 1");
                    $upd->bind_param("i", $pId);
                    if ($upd->execute()) {
                        logAuditActivity($conn, 'TANDA_HADIR_UNDI', "Menanda peniaga Hadir pengundian: " . ($cRow['nama_penuh'] ?? ''), $pId);
                        if (trim((string)($cRow['no_resit_pelbagai'] ?? '')) === '') {
                            $successMsg = "Peniaga " . htmlspecialchars($cRow['nama_penuh']) . " ditandakan Hadir. Oleh kerana No. Resit Pelbagai tidak diisi, peniaga dikira tidak berminat dan petak dimasukkan ke bahagian Petak Dijual Semula.";
                        } else {
                            $successMsg = "Peniaga " . htmlspecialchars($cRow['nama_penuh']) . " telah disahkan Hadir.";
                        }
                    } else {
                        $errorMsg = "Gagal mengemas kini status kehadiran.";
                    }
                    $upd->close();
                }
            }
        } elseif ($action === 'tetap_no_undi') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            $noUndiInput = trim($_POST['no_undi'] ?? '');
            $noResitInput = trim($_POST['no_resit_pelbagai'] ?? '');

            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } elseif (empty($noUndiInput)) {
                $errorMsg = "Sila masukkan nombor undi/petak yang sah.";
            } else {
                // Semak jika permohonan wujud dan pastikan belum ada nombor undi (TIDAK BOLEH DIUBAH)
                $chk = $conn->prepare("SELECT id, nama_penuh, no_undi, status FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $chk->bind_param("i", $pId);
                $chk->execute();
                $cRes = $chk->get_result();
                $cRow = $cRes ? $cRes->fetch_assoc() : null;
                $chk->close();

                if (!$cRow) {
                    $errorMsg = "Permohonan peniaga tidak dijumpai.";
                } elseif ($cRow['status'] !== 'Diluluskan') {
                    $errorMsg = "Nombor undi hanya boleh ditetapkan untuk permohonan yang telah Diluluskan.";
                } elseif (!empty($cRow['no_undi'])) {
                    $errorMsg = "Nombor undi bagi peniaga ini telah pun ditetapkan (" . htmlspecialchars($cRow['no_undi']) . ") dan dikunci secara kekal (tidak boleh diubah).";
                } else {
                    if (!empty($noResitInput)) {
                        $upd = $conn->prepare("UPDATE permohonan_bazar SET no_undi = ?, tarikh_no_undi = NOW(), no_resit_pelbagai = ?, status_kehadiran_undi = 'Hadir' WHERE id = ? AND (no_undi IS NULL OR no_undi = '')");
                        $upd->bind_param("ssi", $noUndiInput, $noResitInput, $pId);
                    } else {
                        $upd = $conn->prepare("UPDATE permohonan_bazar SET no_undi = ?, tarikh_no_undi = NOW(), status_kehadiran_undi = 'Hadir' WHERE id = ? AND (no_undi IS NULL OR no_undi = '')");
                        $upd->bind_param("si", $noUndiInput, $pId);
                    }
                    if ($upd && $upd->execute() && $upd->affected_rows > 0) {
                        logAuditActivity($conn, 'TETAP_NO_UNDI', "Nombor undi [{$noUndiInput}] dikunci kekal bagi " . ($cRow['nama_penuh'] ?? ''), $pId);
                        $successMsg = "Nombor undi bagi " . htmlspecialchars($cRow['nama_penuh']) . " berjaya didaftarkan sebagai [" . htmlspecialchars($noUndiInput) . "] dan telah dikunci secara kekal.";
                    } else {
                        $errorMsg = "Gagal menyimpan nombor undi.";
                    }
                    if ($upd) $upd->close();
                }
            }
        } elseif ($action === 'tanda_tidak_hadir') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                $chk = $conn->prepare("SELECT id, nama_penuh, lokasi_bazar, no_undi, status, tahun_bazar FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $chk->bind_param("i", $pId);
                $chk->execute();
                $cRow = $chk->get_result()->fetch_assoc();
                $chk->close();

                if (!$cRow) {
                    $errorMsg = "Permohonan peniaga tidak dijumpai.";
                } elseif (!empty($cRow['no_undi'])) {
                    $errorMsg = "Peniaga ini telah mempunyai No. Undi (" . htmlspecialchars($cRow['no_undi']) . ") dan tidak boleh ditandakan Tidak Hadir.";
                } else {
                    $upd = $conn->prepare("UPDATE permohonan_bazar SET status_kehadiran_undi = 'Tidak Hadir' WHERE id = ? LIMIT 1");
                    $upd->bind_param("i", $pId);
                    if ($upd->execute()) {
                        logAuditActivity($conn, 'TANDA_TIDAK_HADIR_UNDI', "Menanda peniaga Tidak Hadir pengundian: " . ($cRow['nama_penuh'] ?? '') . " (" . ($cRow['lokasi_bazar'] ?? '') . ")", $pId);
                        $successMsg = "Peniaga " . htmlspecialchars($cRow['nama_penuh']) . " telah ditandakan Tidak Hadir dan petak telah dimasukkan ke bahagian Petak Dijual Semula.";
                    } else {
                        $errorMsg = "Gagal mengemas kini status kehadiran.";
                    }
                    $upd->close();
                }
            }
        } elseif ($action === 'batal_tidak_hadir') {
            $pId = (int)($_POST['permohonan_id'] ?? 0);
            if ($pId <= 0) {
                $errorMsg = "ID permohonan tidak sah.";
            } else {
                $chk = $conn->prepare("SELECT id, nama_penuh, lokasi_id, lokasi_bazar, pilihan_petak, tahun_bazar, status_jual_semula FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $chk->bind_param("i", $pId);
                $chk->execute();
                $cRow = $chk->get_result()->fetch_assoc();
                $chk->close();

                if (!$cRow) {
                    $errorMsg = "Permohonan peniaga tidak dijumpai.";
                } elseif (($cRow['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula') {
                    $errorMsg = "Tidak dapat membatalkan status Tidak Hadir kerana petak ini telah pun direkodkan sebagai Telah Dijual Semula.";
                } else {
                    $qCheck = getQuotaEligibilityData($conn, (string)($cRow['tahun_bazar'] ?? date('Y')));
                    $lid = (int)($cRow['lokasi_id'] ?? 0);
                    $locSum = $qCheck['location_summary'][$lid] ?? ($qCheck['location_summary_by_name'][strtolower(trim((string)($cRow['lokasi_bazar'] ?? '')))] ?? null);
                    $petakNeed = (strpos((string)($cRow['pilihan_petak'] ?? ''), '2') !== false) ? 2 : 1;
                    $kuotaLoc = (int)($locSum['kuota'] ?? 0);
                    $activePetak = (int)($locSum['active_petak'] ?? 0);

                    if ($kuotaLoc > 0 && ($activePetak + $petakNeed) > $kuotaLoc) {
                        $errorMsg = "Tidak dapat membatalkan status Tidak Hadir kerana slot petak di lokasi ini telah pun diisi oleh peniaga gantian.";
                    } else {
                        $upd = $conn->prepare("UPDATE permohonan_bazar SET status_kehadiran_undi = 'Belum Disahkan' WHERE id = ? LIMIT 1");
                        $upd->bind_param("i", $pId);
                        if ($upd->execute()) {
                            logAuditActivity($conn, 'BATAL_TIDAK_HADIR_UNDI', "Membatalkan status Tidak Hadir bagi: " . ($cRow['nama_penuh'] ?? ''), $pId);
                            $successMsg = "Status Tidak Hadir bagi " . htmlspecialchars($cRow['nama_penuh']) . " telah dibatalkan dan dipulihkan ke Senarai Layak Undi.";
                        } else {
                            $errorMsg = "Gagal memulihkan status kehadiran.";
                        }
                        $upd->close();
                    }
                }
            }
        }
    }
}

// 2. Pilihan Tahun & Statistik Ringkas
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

$quotaUndianData = getQuotaEligibilityData($conn, $tahunSemasa);

// Kira statistik keseluruhan tahun ini
$statDiluluskan = 0;
$statSahBayar = 0;
$statTidakHadirTotal = 0;
$statTidakBerminatTotal = 0;
$statDijualSemulaTotal = 0;
$statDijualSemulaPetak = 0;
$statSimpananTotal = 0;
$statSlotGantianTotal = 0;
foreach ($quotaUndianData['location_summary'] as $lSum) {
    $statSlotGantianTotal += (int)($lSum['slot_gantian_tersedia'] ?? 0);
}
$sAllRes = $conn->query("SELECT id, pilihan_petak, no_undi, no_resit_pelbagai, status_kehadiran_undi FROM permohonan_bazar WHERE status = 'Diluluskan' AND tahun_bazar = '{$tahunSemasa}' ORDER BY created_at ASC, id ASC");
if ($sAllRes) {
    while ($sRow = $sAllRes->fetch_assoc()) {
        $qS = $quotaUndianData['by_id'][(int)$sRow['id']] ?? null;
        $petakRow = (strpos((string)($sRow['pilihan_petak'] ?? ''), '2') !== false) ? 2 : 1;
        $hasResitRow = trim((string)($sRow['no_resit_pelbagai'] ?? '')) !== '';
        $isHadirRow = !empty($sRow['no_undi']) || (($sRow['status_kehadiran_undi'] ?? '') === 'Hadir');

        if (!empty($qS['is_layak'])) {
            $statDiluluskan++;
            if ($isHadirRow && $hasResitRow) {
                $statSahBayar++;
            } elseif ($isHadirRow && !$hasResitRow) {
                $statTidakBerminatTotal++;
                $statDijualSemulaTotal++;
                $statDijualSemulaPetak += $petakRow;
            }
        } elseif (!empty($qS['is_tidak_hadir'])) {
            $statTidakHadirTotal++;
            $statDijualSemulaTotal++;
            $statDijualSemulaPetak += $petakRow;
        } elseif (!empty($qS['is_simpanan'])) {
            $statSimpananTotal++;
        }
    }
}

// Pilihan Filter Tambahan
$noIcPilihan = trim($_GET['no_ic_filter'] ?? ($_GET['no_ic'] ?? ''));
$lokasiPilihan = trim($_GET['lokasi_filter'] ?? ($_GET['lokasi'] ?? ''));
$jenisPetakPilihan = trim($_GET['jenis_petak_filter'] ?? ($_GET['jenis_petak'] ?? ''));
$kategoriPilihan = trim($_GET['kategori_filter'] ?? ($_GET['kategori'] ?? ''));
$undiTab = trim($_GET['undi_tab'] ?? 'layak');
if (!in_array($undiTab, ['layak', 'simpanan'], true)) {
    $undiTab = 'layak';
}

$kuotaLokasiDipilih = 0;
$slotGantianDipilih = 0;
if ($lokasiPilihan !== '' && $lokasiPilihan !== 'Semua Lokasi') {
    $lkKey = strtolower($lokasiPilihan);
    $kuotaLokasiDipilih = (int)($quotaUndianData['location_quotas_by_name'][$lkKey] ?? 0);
    $slotGantianDipilih = (int)($quotaUndianData['location_summary_by_name'][$lkKey]['slot_gantian_tersedia'] ?? 0);
} else {
    $kuotaLokasiDipilih = (int)array_sum($quotaUndianData['location_quotas']);
    $slotGantianDipilih = $statSlotGantianTotal;
}

// Syarat tapisan senarai peniaga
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
        $whereClauses[] = "(REPLACE(p.no_kp, '-', '') LIKE '%{$safeIcClean}%' OR p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%')";
    } else {
        $whereClauses[] = "(p.no_kp LIKE '%{$safeIcRaw}%' OR p.nama_penuh LIKE '%{$safeIcRaw}%')";
    }
}
$whereSql = implode(" AND ", $whereClauses);

// 3. Asingkan peniaga diluluskan kepada 3 senarai: Layak Undi, Senarai Simpanan, Tidak Hadir
$semuaPeniagaLayak = [];
$semuaPeniagaSimpanan = [];
$semuaPeniagaTidakHadir = [];

$pRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.gmail, p.lokasi_id, p.lokasi_bazar, p.pilihan_petak, p.kategori_jualan, p.tahun_bazar, p.emel_pengundian_dihantar, p.no_undi, p.tarikh_no_undi, p.no_resit_pelbagai, p.status_kehadiran_undi, p.status_gantian, p.tarikh_dipilih_gantian, p.status_jual_semula, p.created_at, p.tarikh_semakan, p.disemak_oleh, COALESCE(pg.email, p.gmail) AS emel_rasmi
    FROM permohonan_bazar p
    LEFT JOIN peniaga pg ON pg.username = p.username
    WHERE {$whereSql}
    ORDER BY p.created_at ASC, p.id ASC
");
if ($pRes) {
    while ($pRow = $pRes->fetch_assoc()) {
        $qInfo = $quotaUndianData['by_id'][(int)$pRow['id']] ?? null;
        if (!$qInfo) continue;
        $pRow['_quota'] = $qInfo;
        $locKeyRow = strtolower(trim((string)($pRow['lokasi_bazar'] ?? '')));
        $pRow['_slot_gantian_lokasi'] = (int)($quotaUndianData['location_summary'][(int)($pRow['lokasi_id'] ?? 0)]['slot_gantian_tersedia'] ?? ($quotaUndianData['location_summary_by_name'][$locKeyRow]['slot_gantian_tersedia'] ?? 0));

        $hasResit = trim((string)($pRow['no_resit_pelbagai'] ?? '')) !== '';
        $isHadir = !empty($pRow['no_undi']) || (($pRow['status_kehadiran_undi'] ?? '') === 'Hadir');
        $pRow['_has_resit'] = $hasResit;
        $pRow['_is_hadir'] = $isHadir;
        $pRow['_is_tidak_berminat'] = ($isHadir && !$hasResit);

        if (!empty($qInfo['is_layak'])) {
            $semuaPeniagaLayak[] = $pRow;
        } elseif (!empty($qInfo['is_simpanan'])) {
            $semuaPeniagaSimpanan[] = $pRow;
        }
    }
}

$totalPeniagaLayak = count($semuaPeniagaLayak);
$totalPeniagaSimpanan = count($semuaPeniagaSimpanan);

$activeList = ($undiTab === 'simpanan') ? $semuaPeniagaSimpanan : $semuaPeniagaLayak;
$totalActiveList = count($activeList);

$pageNumber = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 25;
$totalPages = max(1, (int)ceil($totalActiveList / $limit));
if ($pageNumber > $totalPages) {
    $pageNumber = $totalPages;
}
$offset = ($pageNumber - 1) * $limit;
$peniagaPaparan = array_slice($activeList, $offset, $limit);

// Bina query string untuk mengekalkan tapisan pada pagination & form
$filterQueryBase = '&tahun_filter=' . urlencode($tahunSemasa);
if (!empty($noIcPilihan)) {
    $filterQueryBase .= '&no_ic_filter=' . urlencode($noIcPilihan);
}
if (!empty($lokasiPilihan)) {
    $filterQueryBase .= '&lokasi_filter=' . urlencode($lokasiPilihan);
}
if (!empty($jenisPetakPilihan)) {
    $filterQueryBase .= '&jenis_petak_filter=' . urlencode($jenisPetakPilihan);
}
if (!empty($kategoriPilihan)) {
    $filterQueryBase .= '&kategori_filter=' . urlencode($kategoriPilihan);
}
$filterQuery = $filterQueryBase . '&undi_tab=' . urlencode($undiTab);

// URL cetak borang kehadiran
$printPrefix = (strpos($_SERVER['PHP_SELF'] ?? '', '/superadmin/') !== false) ? '../admin/' : '';
$printUrl = $printPrefix . "cetak_kehadiran_taklimat.php?tahun=" . urlencode($tahunSemasa) .
            (!empty($lokasiPilihan) ? "&lokasi=" . urlencode($lokasiPilihan) : "") .
            (!empty($jenisPetakPilihan) ? "&jenis_petak=" . urlencode($jenisPetakPilihan) : "") .
            (!empty($kategoriPilihan) ? "&kategori=" . urlencode($kategoriPilihan) : "");
?>

<style>
    .kehadiran-wrap {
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
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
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
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 24px;
        font-weight: 700;
        color: #0f172a;
    }

    .stat-card-info span {
        font-size: 13px;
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

    .badge-status {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 12px;
        font-size: 11.5px;
        font-weight: 600;
    }

    .badge-success { background: #d1fae5; color: #065f46; }
    .badge-warning { background: #fef3c7; color: #92400e; }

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
        transition: all 0.15s ease;
    }

    .pagination .page-item.active .page-link {
        background-color: #059669;
        border-color: #059669;
        color: #ffffff;
        font-weight: 600;
    }

    .pagination .page-item.disabled .page-link {
        color: #94a3b8;
        background-color: #f8fafc;
        border-color: #e2e8f0;
        cursor: not-allowed;
    }

    .pagination .page-item:not(.active):not(.disabled) .page-link:hover {
        background-color: #ecfdf5;
        border-color: #059669;
        color: #059669;
    }
</style>

<div class="kehadiran-wrap">

    <!-- PAGE HEADER -->
    <div class="page-header-box">
        <div>
            <h1>
                <i class="bi bi-clipboard2-check text-success"></i>
                Rekod Kehadiran &amp; Undi Petak
            </h1>
            <p>
                Masukkan maklumat daripada Borang Kehadiran Undi Petak yang telah dicetak termasuk <strong>No. Resit Pelbagai</strong>, <strong>No. Undi Petak</strong> dan status <strong>Kehadiran</strong> peniaga.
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
    <div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-check2-circle"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statDiluluskan ?></h4>
                <span>Layak Undi (<?= htmlspecialchars($tahunSemasa) ?>)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#eff6ff; color:#2563eb;">
                <i class="bi bi-receipt-cutoff"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statSahBayar ?> / <?= $statDiluluskan ?></h4>
                <span>Hadir &amp; Ada No. Resit (Sah)</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef2f2; color:#dc2626;">
                <i class="bi bi-person-x-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statTidakHadirTotal ?></h4>
                <span>Tidak Hadir</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef3c7; color:#b45309;">
                <i class="bi bi-person-lines-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statSimpananTotal ?></h4>
                <span>Senarai Simpanan</span>
            </div>
        </div>
    </div>

    <!-- SENARAI PENUH PENIAGA UNTUK KEMASUKAN DATA KEHADIRAN & UNDI PETAK -->
    <div class="card-box">
        <div class="card-box-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h3 class="mb-1"><i class="bi bi-people text-success"></i> Senarai Peniaga Pengundian Petak (Tahun <?= htmlspecialchars($tahunSemasa) ?>)</h3>
                <span class="text-muted small">Gunakan jadual di bawah untuk merekod <strong>No. Resit Pelbagai</strong>, <strong>No. Undi Petak</strong> dan status <strong>Kehadiran</strong> peniaga.</span>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($kuotaLokasiDipilih > 0): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fw-bold" style="font-size: 13px;">
                        <i class="bi bi-grid-3x3-gap-fill me-1"></i>Kuota Tapak: <?= $kuotaLokasiDipilih ?> Petak
                    </span>
                <?php endif; ?>
                <span class="badge bg-light text-dark border px-3 py-2 fw-bold" style="font-size: 13px;">
                    <i class="bi bi-person-check text-success me-1"></i><?= $totalPeniagaLayak ?><?= ($kuotaLokasiDipilih > 0 && !empty($lokasiPilihan)) ? ' / ' . $kuotaLokasiDipilih : '' ?> Layak
                </span>
                <a href="<?= $printUrl ?>" target="_blank" class="btn btn-sm btn-outline-success fw-bold d-inline-flex align-items-center gap-1 shadow-sm px-3 py-2" style="border-radius: 8px;">
                    <i class="bi bi-printer-fill"></i> Cetak Borang Kehadiran (PDF)
                </a>
            </div>
        </div>

        <!-- Filter Ikut Tahun, No. KP, Tempat, Jenis Petak & Kategori -->
        <div class="p-3 bg-light border-top border-bottom">
            <form method="GET" action="dashboard.php" class="d-flex align-items-center gap-2 flex-wrap m-0">
                <input type="hidden" name="page" value="kehadiran_undi">
                <input type="hidden" name="undi_tab" value="<?= htmlspecialchars($undiTab) ?>">

                <!-- Tahun -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_tahun_ku" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-calendar3"></i> Tahun:
                    </label>
                    <select name="tahun_filter" id="filter_tahun_ku" class="form-select form-select-sm" style="min-width: 95px; font-weight: 500;" onchange="this.form.submit()">
                        <?php foreach ($tahunList as $thn): ?>
                            <option value="<?= htmlspecialchars($thn) ?>" <?= ($thn == $tahunSemasa) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($thn) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- No. Kad Pengenalan / Nama -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_ic_ku" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-card-text"></i> No. KP:
                    </label>
                    <input type="text" name="no_ic_filter" id="filter_ic_ku" class="form-control form-control-sm" value="<?= htmlspecialchars($noIcPilihan) ?>" placeholder="Cari No. KP / Nama..." style="min-width: 170px;">
                </div>

                <!-- Tempat / Lokasi -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_lokasi_ku" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-geo-alt"></i> Tempat:
                    </label>
                    <select name="lokasi_filter" id="filter_lokasi_ku" class="form-select form-select-sm" style="min-width: 185px; font-weight: 500;" onchange="this.form.submit()">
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
                    <label for="filter_petak_ku" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-shop"></i> Jenis Petak:
                    </label>
                    <select name="jenis_petak_filter" id="filter_petak_ku" class="form-select form-select-sm" style="min-width: 155px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Petak --</option>
                        <?php foreach ($jenisPetakList as $jp): ?>
                            <option value="<?= htmlspecialchars($jp) ?>" <?= ($jenisPetakPilihan === $jp) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($jp) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Kategori Jualan -->
                <div class="d-flex align-items-center gap-1">
                    <label for="filter_kategori_ku" class="form-label mb-0 small fw-bold text-muted text-nowrap">
                        <i class="bi bi-tag"></i> Kategori:
                    </label>
                    <select name="kategori_filter" id="filter_kategori_ku" class="form-select form-select-sm" style="min-width: 165px; font-weight: 500;" onchange="this.form.submit()">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= htmlspecialchars($kat) ?>" <?= ($kategoriPilihan === $kat) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Butang Tapis & Reset -->
                <div class="d-flex align-items-center gap-1 ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 px-3">
                        <i class="bi bi-funnel"></i> Tapis
                    </button>
                    <?php if (!empty($noIcPilihan) || !empty($lokasiPilihan) || !empty($jenisPetakPilihan) || !empty($kategoriPilihan)): ?>
                        <a href="dashboard.php?page=kehadiran_undi&tahun_filter=<?= urlencode($tahunSemasa) ?>&undi_tab=<?= urlencode($undiTab) ?>" class="btn btn-sm btn-outline-secondary" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- SUB-TABS: LAYAK UNDI | SENARAI SIMPANAN -->
        <div class="px-3 pt-3 pb-2 bg-white border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="dashboard.php?page=kehadiran_undi<?= $filterQueryBase ?>&undi_tab=layak" class="btn btn-sm fw-bold <?= $undiTab === 'layak' ? 'btn-success' : 'btn-outline-secondary' ?>" style="border-radius: 999px; padding: 6px 14px;">
                    <i class="bi bi-check-circle-fill me-1"></i> Layak Undi
                    <span class="badge <?= $undiTab === 'layak' ? 'bg-white text-success' : 'bg-light text-dark border' ?> ms-1"><?= $totalPeniagaLayak ?></span>
                </a>
                <a href="dashboard.php?page=kehadiran_undi<?= $filterQueryBase ?>&undi_tab=simpanan" class="btn btn-sm fw-bold <?= $undiTab === 'simpanan' ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>" style="border-radius: 999px; padding: 6px 14px;">
                    <i class="bi bi-person-plus-fill me-1"></i> Senarai Simpanan (Lulus - Luar Kuota)
                    <span class="badge <?= $undiTab === 'simpanan' ? 'bg-dark text-white' : 'bg-light text-dark border' ?> ms-1"><?= $totalPeniagaSimpanan ?></span>
                </a>
            </div>
        </div>

        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <?php if ($undiTab === 'simpanan'): ?>
                            <tr>
                                <th style="width: 65px;">Giliran</th>
                                <th>No. Rujukan</th>
                                <th>Nama Peniaga</th>
                                <th>No. Tel &amp; Kad Pengenalan</th>
                                <th>Lokasi Bazar</th>
                                <th>Jenis Petak</th>
                                <th>Kategori Jualan</th>
                                <th>Tarikh &amp; Masa Permohonan (24J)</th>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <th style="width: 50px;">Bil</th>
                                <th>No. Rujukan</th>
                                <th>Nama Peniaga</th>
                                <th>No. Tel &amp; Kad Pengenalan</th>
                                <th>E-mel Dihantar</th>
                                <th>Lokasi Bazar</th>
                                <th>Jenis Petak</th>
                                <th>Kategori Jualan</th>
                                <th>Tarikh &amp; Masa Permohonan (24J)</th>
                                <th>Tarikh &amp; Masa Pengesahan Staff</th>
                                <th class="text-center">Status Notifikasi</th>
                                <th class="text-center" style="min-width: 145px;">No. Resit Pelbagai</th>
                                <th class="text-center" style="min-width: 155px;">No. Undi Petak</th>
                                <th class="text-center" style="min-width: 165px;">Kehadiran</th>
                            </tr>
                        <?php endif; ?>
                    </thead>
                    <tbody>
                        <?php if (empty($peniagaPaparan)): ?>
                            <tr>
                                <td colspan="<?= $undiTab === 'layak' ? 14 : 8 ?>" class="text-center py-4 text-muted">
                                    <?php if ($undiTab === 'simpanan'): ?>
                                        Tiada peniaga dalam Senarai Simpanan (Lulus - Luar Kuota) bagi tapisan ini.
                                    <?php else: ?>
                                        Tiada peniaga yang layak bagi tapisan ini (Tahun <?= htmlspecialchars($tahunSemasa) ?><?= !empty($lokasiPilihan) ? ' | Tempat: ' . htmlspecialchars($lokasiPilihan) : '' ?><?= !empty($jenisPetakPilihan) ? ' | Petak: ' . htmlspecialchars($jenisPetakPilihan) : '' ?><?= !empty($kategoriPilihan) ? ' | Kategori: ' . htmlspecialchars($kategoriPilihan) : '' ?>).
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php elseif ($undiTab === 'simpanan'): ?>
                            <?php foreach ($peniagaPaparan as $idx => $p): ?>
                                <?php
                                $refFormatted = formatNoRujukan($p);
                                $sRank = (int)($p['_quota']['simpanan_rank'] ?? ($offset + $idx + 1));
                                $slotLocRow = (int)($p['_slot_gantian_lokasi'] ?? 0);
                                ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= $sRank === 1 ? 'bg-warning text-dark' : 'bg-light text-dark border' ?> fw-bold">#<?= $sRank ?></span>
                                        <?php if ($sRank === 1): ?>
                                            <div style="font-size: 9.5px; color: #b45309; font-weight: 700; margin-top: 2px;">Seterusnya</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold text-success font-monospace"><?= $refFormatted ?></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['nama_penuh']) ?></td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($p['lokasi_bazar']) ?></div>
                                        <?php if ($slotLocRow > 0): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 10px;">
                                                <?= $slotLocRow ?> petak kosong
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border" style="font-size: 10px;">
                                                Kuota penuh
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1" style="font-size: 11px;">
                                            <?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($p['kategori_jualan']) ?></td>
                                    <td>
                                        <?php if (!empty($p['created_at']) && $p['created_at'] !== '0000-00-00 00:00:00'): ?>
                                            <?php $tMohon = strtotime($p['created_at']); ?>
                                            <div class="fw-bold text-dark font-monospace" style="font-size: 11.5px;"><?= date('d/m/Y', $tMohon) ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><i class="bi bi-clock me-1 text-primary"></i><?= date('H:i:s', $tMohon) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($peniagaPaparan as $idx => $p): ?>
                                <?php $refFormatted = formatNoRujukan($p); ?>
                                <tr>
                                    <td><?= $offset + $idx + 1 ?></td>
                                    <td class="fw-bold text-success font-monospace"><?= $refFormatted ?></td>
                                    <td class="fw-bold text-dark">
                                        <?= htmlspecialchars($p['nama_penuh']) ?>
                                        <?php if (!empty($p['_quota']['is_gantian'])): ?>
                                            <div class="mt-1">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10px;">
                                                    <i class="bi bi-arrow-repeat me-1"></i>Gantian (Simpanan)
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td>
                                        <a href="mailto:<?= htmlspecialchars($p['emel_rasmi']) ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($p['emel_rasmi']) ?>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars($p['lokasi_bazar']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1" style="font-size: 11px;">
                                            <?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($p['kategori_jualan']) ?></td>
                                    <td>
                                        <?php if (!empty($p['created_at']) && $p['created_at'] !== '0000-00-00 00:00:00'): ?>
                                            <?php $tMohon = strtotime($p['created_at']); ?>
                                            <div class="fw-bold text-dark font-monospace" style="font-size: 11.5px;"><?= date('d/m/Y', $tMohon) ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><i class="bi bi-clock me-1 text-primary"></i><?= date('H:i:s', $tMohon) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['tarikh_semakan']) && $p['tarikh_semakan'] !== '0000-00-00 00:00:00'): ?>
                                            <?php $tSemak = strtotime($p['tarikh_semakan']); ?>
                                            <div class="fw-bold text-dark font-monospace" style="font-size: 11.5px;"><?= date('d/m/Y', $tSemak) ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><i class="bi bi-clock me-1 text-success"></i><?= date('H:i:s', $tSemak) ?></div>
                                            <?php if (!empty($p['disemak_oleh'])): ?>
                                                <div class="text-secondary" style="font-size: 10px; margin-top: 2px;"><i class="bi bi-person-check me-1"></i><?= htmlspecialchars($p['disemak_oleh']) ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($p['emel_pengundian_dihantar'])): ?>
                                            <span class="badge badge-success">
                                                <i class="bi bi-check-all"></i> E-mel Dihantar
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">
                                                <i class="bi bi-hourglass-split"></i> Belum Dihantar
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($p['no_resit_pelbagai'])): ?>
                                            <div class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded border fw-bold font-monospace" style="font-size: 12px; background: #f0fdfa; color: #0d9488; border-color: #99f6e4 !important;" title="No. Resit Pelbagai">
                                                <i class="bi bi-receipt"></i> <?= htmlspecialchars($p['no_resit_pelbagai']) ?>
                                            </div>
                                            <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-secondary" title="Kemaskini No. Resit" onclick="document.getElementById('edit-resit-<?= $p['id'] ?>').style.display='inline-flex'; this.style.display='none';">
                                                <i class="bi bi-pencil-square" style="font-size: 11px;"></i>
                                            </button>
                                            <form id="edit-resit-<?= $p['id'] ?>" method="POST" action="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="align-items-center gap-1 m-0 mt-1" style="display: none;">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="tetap_no_resit">
                                                <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                <input type="text" name="no_resit_pelbagai" value="<?= htmlspecialchars($p['no_resit_pelbagai']) ?>" class="form-control form-control-sm text-center fw-bold font-monospace" placeholder="Cth: R-01" style="width: 80px; font-size: 11px; padding: 3px 5px;">
                                                <button type="submit" class="btn btn-sm btn-primary px-2 py-1" title="Simpan" style="font-size: 11px;">
                                                    <i class="bi bi-check2"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary px-1 py-1" onclick="document.getElementById('edit-resit-<?= $p['id'] ?>').style.display='none'; this.closest('td').querySelector('button[title=\'Kemaskini No. Resit\']').style.display='inline-block';" style="font-size: 11px;">
                                                    <i class="bi bi-x"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="d-inline-flex align-items-center gap-1 m-0">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="tetap_no_resit">
                                                <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                <input type="text" name="no_resit_pelbagai" class="form-control form-control-sm text-center fw-bold font-monospace" placeholder="Cth: R-01" required style="width: 80px; font-size: 11.5px; padding: 4px 6px;">
                                                <button type="submit" class="btn btn-sm btn-outline-primary px-2 py-1" title="Simpan No. Resit Pelbagai" style="font-size: 11.5px;">
                                                    <i class="bi bi-check2"></i> Simpan
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($p['no_undi'])): ?>
                                            <div class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded bg-success-subtle text-success border border-success-subtle fw-bold" style="font-size: 13px;" title="No. Undi telah dikunci kekal ke dalam sistem dan tidak boleh diubah">
                                                <i class="bi bi-lock-fill text-success"></i> Petak <?= htmlspecialchars($p['no_undi']) ?>
                                            </div>
                                            <?php if (!empty($p['tarikh_no_undi'])): ?>
                                                <div class="text-muted" style="font-size: 10px; margin-top: 2px;">
                                                    Disahkan: <?= date('d/m/Y', strtotime($p['tarikh_no_undi'])) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <form method="POST" action="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="d-inline-flex align-items-center gap-1 m-0" onsubmit="return confirm('PENTING: Adakah anda pasti menetapkan No. Undi / Petak [ ' + this.no_undi.value + ' ] untuk peniaga <?= addslashes(htmlspecialchars($p['nama_penuh'])) ?>?\n\nSetelah disimpan, nombor ini KEKAL dan TIDAK BOLEH DIUBAH lagi.');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="tetap_no_undi">
                                                <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                <input type="text" name="no_undi" class="form-control form-control-sm text-center fw-bold font-monospace" placeholder="Cth: P-01" required style="width: 78px; font-size: 12px; padding: 4px 6px;">
                                                <button type="submit" class="btn btn-sm btn-success px-2 py-1" title="Kunci &amp; Simpan No. Undi" style="font-size: 12px;">
                                                    <i class="bi bi-check2"></i> Simpan
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        $isHadirRowLayak = !empty($p['_is_hadir']);
                                        $hasResitRowLayak = !empty($p['_has_resit']);
                                        $isSoldRowLayak = (($p['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');
                                        ?>
                                        <?php if ($isHadirRowLayak && $hasResitRowLayak): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                <i class="bi bi-check-circle-fill me-1"></i> Hadir (Sah)
                                            </span>
                                        <?php elseif ($isHadirRowLayak && !$hasResitRowLayak): ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i> Hadir - Tidak Berminat
                                                </span>
                                                <div style="font-size: 10px; color: #7c3aed; font-weight: 600;">
                                                    <?= $isSoldRowLayak ? 'Telah Dijual Semula' : 'Petak Dijual Semula (Tiada Resit)' ?>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-center">
                                                <form method="POST" action="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="d-inline m-0">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="tanda_hadir">
                                                    <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success fw-semibold px-2 py-1" style="font-size: 11.5px; white-space: nowrap;" title="Tandakan Hadir (jika tiada No. Resit Pelbagai, dikira tidak berminat & petak dijual semula)">
                                                        <i class="bi bi-person-check me-1"></i> Hadir
                                                    </button>
                                                </form>
                                                <form method="POST" action="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber ?>" class="d-inline m-0" onsubmit="return confirm('Tandakan <?= addslashes(htmlspecialchars($p['nama_penuh'])) ?> sebagai TIDAK HADIR?\n\nPetak ini akan dimasukkan ke bahagian Petak Dijual Semula.');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="tanda_tidak_hadir">
                                                    <input type="hidden" name="permohonan_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold px-2 py-1" style="font-size: 11.5px; white-space: nowrap;" title="Tandakan Tidak Hadir (petak dijual semula)">
                                                        <i class="bi bi-person-x me-1"></i> Tidak Hadir
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Navigasi Pagination -->
            <?php if ($totalActiveList > 0): ?>
                <div class="card-box-footer d-flex justify-content-between align-items-center flex-wrap gap-3 px-4 py-3" style="border-top: 1px solid #e2e8f0; background: #fafbfc;">
                    <div class="small text-muted">
                        Menunjukkan <strong><?= min($offset + 1, $totalActiveList) ?></strong> hingga <strong><?= min($offset + count($peniagaPaparan), $totalActiveList) ?></strong> daripada <strong><?= $totalActiveList ?></strong> orang peniaga
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Navigasi Halaman Peniaga">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($pageNumber <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelumnya</span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber - 1 ?>">
                                            <i class="bi bi-chevron-left"></i> Sebelumnya
                                        </a>
                                    <?php endif; ?>
                                </li>

                                <?php
                                $startPage = max(1, $pageNumber - 2);
                                $endPage = min($totalPages, $pageNumber + 2);
                                if ($startPage > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="dashboard.php?page=kehadiran_undi' . $filterQuery . '&p=1">1</a></li>';
                                    if ($startPage > 2) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                }
                                for ($i = $startPage; $i <= $endPage; $i++) {
                                    $activeClass = ($i === $pageNumber) ? 'active' : '';
                                    echo '<li class="page-item ' . $activeClass . '"><a class="page-link" href="dashboard.php?page=kehadiran_undi' . $filterQuery . '&p=' . $i . '">' . $i . '</a></li>';
                                }
                                if ($endPage < $totalPages) {
                                    if ($endPage < $totalPages - 1) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                    echo '<li class="page-item"><a class="page-link" href="dashboard.php?page=kehadiran_undi' . $filterQuery . '&p=' . $totalPages . '">' . $totalPages . '</a></li>';
                                }
                                ?>

                                <li class="page-item <?= ($pageNumber >= $totalPages) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber >= $totalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?page=kehadiran_undi<?= $filterQuery ?>&p=<?= $pageNumber + 1 ?>">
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
