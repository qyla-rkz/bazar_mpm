<?php
/**
 * ============================================================
 * MODUL SENARAI SIMPANAN (LULUS - LUAR KUOTA)
 * SMART BAZAR@MUAR - MAJLIS PERBANDARAN MUAR (MPM)
 * Kegunaan: Memaparkan peniaga yang diluluskan di luar kuota
 *           dan membolehkan pentadbir merekod / mengedit
 *           pembelian tapak daripada Petak Dijual Semula.
 * ============================================================
 */

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/email_function.php';

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);

date_default_timezone_set('Asia/Kuala_Lumpur');

$adminStaf = $_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Pentadbir MPM');
$successMsg = '';
$errorMsg = '';

// ============================================================
// 1. SENARAI PILIHAN TAPISAN (SAMA SEPERTI SEMAK PERMOHONAN)
// ============================================================
$senaraiLokasi = [];
$lokRes = $conn->query("SELECT id, nama_lokasi FROM lokasi_bazar WHERE aktif = 1 ORDER BY nama_lokasi ASC");
if ($lokRes) {
    while ($lr = $lokRes->fetch_assoc()) {
        $senaraiLokasi[] = $lr;
    }
}

$senaraiTahun = [];
$tRes = $conn->query("
    SELECT DISTINCT tahun_bazar AS thn FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
    UNION
    SELECT DISTINCT tahun AS thn FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    UNION
    SELECT DISTINCT tahun AS thn FROM tetapan_pengundian WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY thn DESC
");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $senaraiTahun[] = (string)$tRow['thn'];
    }
}
if (empty($senaraiTahun)) {
    $senaraiTahun[] = (string)date('Y');
}
$senaraiTahun = array_values(array_unique($senaraiTahun));
rsort($senaraiTahun);

$senaraiKategori = [];
$kRes = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
if ($kRes) {
    while ($kRow = $kRes->fetch_assoc()) {
        $senaraiKategori[] = $kRow['kategori_jualan'];
    }
}
if (empty($senaraiKategori)) {
    $senaraiKategori = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
}

$senaraiJenisPetak = [];
$jpRes = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
if ($jpRes) {
    while ($jpRow = $jpRes->fetch_assoc()) {
        $senaraiJenisPetak[] = $jpRow['pilihan_petak'];
    }
}
if (empty($senaraiJenisPetak)) {
    $senaraiJenisPetak = ['1 Petak', '2 Petak', 'Berbakar (1 Petak)'];
}

// ============================================================
// 2. PROSES POST: SIMPAN / KEMASKINI / BATAL BELI TAPAK
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
        $action = $_POST['action'];

        if ($action === 'simpan_beli_tapak') {
            $simpananId = (int)($_POST['simpanan_id'] ?? 0);
            $tapakId = (int)($_POST['tapak_id'] ?? 0);
            $noPetak = trim($_POST['no_petak'] ?? '');
            $noResit = trim($_POST['no_resit_jual_semula'] ?? '');

            if ($simpananId <= 0 || $tapakId <= 0) {
                $errorMsg = 'Sila pilih petak dijual semula yang sah.';
            } elseif ($noPetak === '') {
                $errorMsg = 'Sila masukkan No. Petak untuk mengesahkan pembelian tapak.';
            } elseif ($noResit === '') {
                $errorMsg = 'Sila masukkan No. Resit Pelbagai untuk mengesahkan pembelian tapak.';
            } else {
                // Semak rekod peniaga simpanan
                $stmtSim = $conn->prepare("SELECT id, no_rujukan, username, gmail, nama_penuh, lokasi_bazar, kategori_jualan, jenis_kategori_jualan, tahun_bazar, status FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $stmtSim->bind_param("i", $simpananId);
                $stmtSim->execute();
                $simRow = $stmtSim->get_result()->fetch_assoc();
                $stmtSim->close();

                // Semak rekod tapak dijual semula
                $stmtTap = $conn->prepare("SELECT id, no_rujukan, nama_penuh, lokasi_bazar, no_undi, pilihan_petak, status, status_jual_semula, pembeli_permohonan_id FROM permohonan_bazar WHERE id = ? LIMIT 1");
                $stmtTap->bind_param("i", $tapakId);
                $stmtTap->execute();
                $tapRow = $stmtTap->get_result()->fetch_assoc();
                $stmtTap->close();

                // Semak jika peniaga simpanan ini sudah mempunyai pembelian tapak yang telah diluluskan Ketua Jabatan
                $stmtLockedSim = $conn->prepare("SELECT id FROM permohonan_bazar WHERE pembeli_permohonan_id = ? AND status_jual_semula = 'Telah Dijual Semula' LIMIT 1");
                $stmtLockedSim->bind_param("i", $simpananId);
                $stmtLockedSim->execute();
                $alreadyApprovedSim = ($stmtLockedSim->get_result()->num_rows > 0);
                $stmtLockedSim->close();

                if (!$simRow || $simRow['status'] !== 'Diluluskan') {
                    $errorMsg = 'Rekod peniaga simpanan tidak dijumpai atau tidak sah.';
                } elseif ($alreadyApprovedSim) {
                    $errorMsg = 'Rekod pembelian tapak bagi peniaga ini telah diluluskan oleh Ketua Jabatan dan tidak boleh diubah semula.';
                } elseif (!$tapRow || $tapRow['status'] !== 'Diluluskan') {
                    $errorMsg = 'Rekod petak dijual semula tidak dijumpai.';
                } elseif (in_array($tapRow['status_jual_semula'] ?? 'Tersedia', ['Telah Dijual Semula', 'Menunggu Kelulusan'], true) && (int)($tapRow['pembeli_permohonan_id'] ?? 0) !== $simpananId) {
                    $errorMsg = 'Maaf, petak yang dipilih telah pun dijual semula atau sedang menunggu kelulusan untuk peniaga lain.';
                } else {
                    // Jika peniaga simpanan ini pernah memilih tapak lain yang masih menunggu kelulusan, lepaskan tapak lama tersebut
                    $relOld = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Tersedia', pembeli_jual_semula = NULL, pembeli_permohonan_id = NULL, no_resit_jual_semula = NULL, tarikh_jual_semula = NULL WHERE pembeli_permohonan_id = ? AND id != ? AND status_jual_semula = 'Menunggu Kelulusan'");
                    if ($relOld) {
                        $relOld->bind_param("ii", $simpananId, $tapakId);
                        $relOld->execute();
                        $relOld->close();
                    }

                    // Rekodkan pembelian tapak baharu -> Menunggu Kelulusan Ketua Jabatan
                    $pembeliNama = $simRow['nama_penuh'];
                    $upd = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Menunggu Kelulusan', no_undi = ?, pembeli_jual_semula = ?, pembeli_permohonan_id = ?, no_resit_jual_semula = ?, tarikh_jual_semula = NOW() WHERE id = ? LIMIT 1");
                    if ($upd) {
                        $upd->bind_param("ssisi", $noPetak, $pembeliNama, $simpananId, $noResit, $tapakId);
                        if ($upd->execute()) {
                            $refTapak = formatNoRujukan($tapRow);
                            $refSim = formatNoRujukan($simRow);
                            $petakLabel = 'Petak ' . $noPetak;
                            logAuditActivity(
                                $conn,
                                'BELI_TAPAK_SIMPANAN',
                                "Peniaga Senarai Simpanan {$pembeliNama} ({$refSim}) direkod membeli petak jualan semula {$refTapak} [{$tapRow['lokasi_bazar']} - {$petakLabel}] (Resit: {$noResit}) - Menunggu kelulusan Ketua Jabatan",
                                $simpananId
                            );

                            $successMsg = "Rekod pembelian tapak bagi " . htmlspecialchars($pembeliNama) . " (" . htmlspecialchars($tapRow['lokasi_bazar']) . " • " . htmlspecialchars($petakLabel) . ", Resit: " . htmlspecialchars($noResit) . ") telah disimpan dan dihantar kepada Ketua Jabatan untuk kelulusan.";
                        } else {
                            $errorMsg = 'Gagal menyimpan rekod pembelian tapak.';
                        }
                        $upd->close();
                    }
                }
            }
        } elseif ($action === 'batal_beli_tapak') {
            $simpananId = (int)($_POST['simpanan_id'] ?? 0);
            $tapakId = (int)($_POST['tapak_id'] ?? 0);

            if ($simpananId <= 0 || $tapakId <= 0) {
                $errorMsg = 'ID rekod tidak sah.';
            } else {
                // Sekat pembatalan jika telah diluluskan oleh Ketua Jabatan
                $chkSt = $conn->prepare("SELECT status_jual_semula FROM permohonan_bazar WHERE id = ? AND pembeli_permohonan_id = ? LIMIT 1");
                $chkSt->bind_param("ii", $tapakId, $simpananId);
                $chkSt->execute();
                $rowSt = $chkSt->get_result()->fetch_assoc();
                $chkSt->close();

                if ($rowSt && ($rowSt['status_jual_semula'] ?? '') === 'Telah Dijual Semula') {
                    $errorMsg = 'Rekod pembelian tapak ini telah diluluskan oleh Ketua Jabatan dan tidak boleh diubah atau dibatalkan.';
                } else {
                    $upd = $conn->prepare("UPDATE permohonan_bazar SET status_jual_semula = 'Tersedia', pembeli_jual_semula = NULL, pembeli_permohonan_id = NULL, no_resit_jual_semula = NULL, tarikh_jual_semula = NULL WHERE id = ? AND pembeli_permohonan_id = ? AND status_jual_semula = 'Menunggu Kelulusan' LIMIT 1");
                    if ($upd) {
                        $upd->bind_param("ii", $tapakId, $simpananId);
                        if ($upd->execute() && $upd->affected_rows > 0) {
                            logAuditActivity($conn, 'BATAL_BELI_TAPAK_SIMPANAN', "Membatalkan pembelian tapak jualan semula bagi peniaga simpanan " . formatNoRujukan($simpananId) . " (Tapak: " . formatNoRujukan($tapakId) . ")", $simpananId);
                            $successMsg = "Rekod pembelian tapak bagi " . formatNoRujukan($simpananId) . " telah dibatalkan dan petak dipulangkan kepada status Tersedia Dijual Semula.";
                        } else {
                            $errorMsg = 'Gagal membatalkan rekod pembelian tapak.';
                        }
                        $upd->close();
                    }
                }
            }
        }
    }
}

// ============================================================
// 3. NILAI TAPISAN GET (SAMA SEPERTI SEMAK PERMOHONAN)
// ============================================================
$carian_tahun = trim($_GET['tahun'] ?? '');
$carian_ic = trim($_GET['no_kp'] ?? '');
$carian_lokasi_id = isset($_GET['lokasi_id']) ? (int)$_GET['lokasi_id'] : 0;
$carian_kategori = trim($_GET['kategori'] ?? '');
$carian_jenis_petak = trim($_GET['jenis_petak'] ?? '');

$namaLokasiDipilih = '';
if ($carian_lokasi_id > 0) {
    foreach ($senaraiLokasi as $sl) {
        if ((int)$sl['id'] === $carian_lokasi_id) {
            $namaLokasiDipilih = $sl['nama_lokasi'];
            break;
        }
    }
}

// Kira kelayakan kuota (ikut tahun dipilih atau semua tahun)
$quotaUndianData = getQuotaEligibilityData($conn, $carian_tahun);

// ============================================================
// 4. KUMPULKAN PETAK DIJUAL SEMULA & SENARAI SIMPANAN
// ============================================================
$petakTersediaByYear = [];
$petakTersediaCountByYearLoc = [];
$dibeliOlehSimpanan = [];
$totalPetakTersedia = 0;

$tahunWhere = ($carian_tahun !== '' && $carian_tahun !== 'semua')
    ? "AND p.tahun_bazar = '" . $conn->real_escape_string($carian_tahun) . "'"
    : "";

$allApprovedRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.gmail, p.alamat, p.lokasi_id, p.lokasi_bazar,
           p.pilihan_petak, p.kategori_jualan, p.jenis_kategori_jualan, p.tahun_bazar, p.no_undi, p.no_resit_pelbagai,
           p.tifoid_status, p.tarikh_suntikan, p.sijil_pengendali_makanan_status, p.ssm_muar_status,
           p.gambar_pemohon, p.no_kp_pdf, p.ssm_pdf, p.buku_suntikan_tifoid_pdf, p.sijil_pengendali_makanan_pdf,
           p.status_kehadiran_undi, p.status_jual_semula, p.pembeli_jual_semula,
           p.pembeli_permohonan_id, p.no_resit_jual_semula, p.tarikh_jual_semula, p.created_at
    FROM permohonan_bazar p
    WHERE p.status = 'Diluluskan' {$tahunWhere}
    ORDER BY p.created_at ASC, p.id ASC
");

$allSimpananRows = [];
if ($allApprovedRes) {
    while ($row = $allApprovedRes->fetch_assoc()) {
        $rid = (int)$row['id'];
        $qInfo = $quotaUndianData['by_id'][$rid] ?? null;
        if (!$qInfo) {
            continue;
        }

        $thnRow = (string)($row['tahun_bazar'] ?? '');
        $hasResit = trim((string)($row['no_resit_pelbagai'] ?? '')) !== '';
        $isHadir = !empty($row['no_undi']) || (($row['status_kehadiran_undi'] ?? '') === 'Hadir');

        // Semak jika rekod ini adalah Petak Dijual Semula
        $isResaleEligible = !empty($qInfo['is_tidak_hadir']) || (!empty($qInfo['is_layak']) && $isHadir && !$hasResit);
        if ($isResaleEligible) {
            $stJualRow = $row['status_jual_semula'] ?? 'Tersedia';
            $isSoldOrPending = in_array($stJualRow, ['Telah Dijual Semula', 'Menunggu Kelulusan'], true);
            $refTapak = formatNoRujukan($row);
            $sebabLabel = !empty($qInfo['is_tidak_hadir']) ? 'Tidak Hadir' : 'Tidak Berminat';

            $tapakInfo = [
                'id' => $rid,
                'no_rujukan' => $refTapak,
                'nama_asal' => $row['nama_penuh'],
                'lokasi_bazar' => $row['lokasi_bazar'],
                'lokasi_id' => (int)$row['lokasi_id'],
                'pilihan_petak' => $row['pilihan_petak'] ?: '1 Petak',
                'kategori_jualan' => $row['kategori_jualan'],
                'no_undi' => $row['no_undi'] ?: '',
                'tahun_bazar' => $thnRow,
                'sebab' => $sebabLabel,
                'status_jual_semula' => $stJualRow,
                'no_resit_jual_semula' => $row['no_resit_jual_semula'] ?? '',
                'tarikh_jual_semula' => $row['tarikh_jual_semula'] ?? ''
            ];

            if ($isSoldOrPending) {
                $pembeliPid = (int)($row['pembeli_permohonan_id'] ?? 0);
                if ($pembeliPid > 0) {
                    $dibeliOlehSimpanan[$pembeliPid] = $tapakInfo;
                }
            } else {
                $totalPetakTersedia++;
                if (!isset($petakTersediaByYear[$thnRow])) {
                    $petakTersediaByYear[$thnRow] = [];
                }
                $petakTersediaByYear[$thnRow][] = $tapakInfo;

                $locKey = $thnRow . '|' . strtolower(trim((string)$row['lokasi_bazar']));
                $petakTersediaCountByYearLoc[$locKey] = ($petakTersediaCountByYearLoc[$locKey] ?? 0) + 1;
            }
        }

        // Semak jika rekod ini adalah Senarai Simpanan
        if (!empty($qInfo['is_simpanan'])) {
            $row['_quota'] = $qInfo;
            $allSimpananRows[] = $row;
        }
    }
}

// Statistik keseluruhan & tapisan Senarai Simpanan
$statTotalSimpanan = 0;
$statSudahBeli = 0;
$statMenunggu = 0;
$senaraiSimpananDitapis = [];
$clean_ic = preg_replace('/[^0-9]/', '', $carian_ic);

foreach ($allSimpananRows as $sRow) {
    $sid = (int)$sRow['id'];
    $purchased = $dibeliOlehSimpanan[$sid] ?? null;

    $statTotalSimpanan++;
    if ($purchased) {
        $statSudahBeli++;
    } else {
        $statMenunggu++;
    }

    // Tapisan Lokasi
    if ($carian_lokasi_id > 0) {
        $matchLoc = ((int)$sRow['lokasi_id'] === $carian_lokasi_id)
            || ($namaLokasiDipilih !== '' && strcasecmp((string)$sRow['lokasi_bazar'], $namaLokasiDipilih) === 0);
        if (!$matchLoc) {
            continue;
        }
    }

    // Tapisan Kategori
    if ($carian_kategori !== '' && $carian_kategori !== 'semua') {
        if (strcasecmp((string)$sRow['kategori_jualan'], $carian_kategori) !== 0) {
            continue;
        }
    }

    // Tapisan Jenis Petak
    if ($carian_jenis_petak !== '' && $carian_jenis_petak !== 'semua') {
        if (strcasecmp((string)$sRow['pilihan_petak'], $carian_jenis_petak) !== 0) {
            continue;
        }
    }

    // Tapisan No. KP / Nama
    if ($carian_ic !== '') {
        $rowIcClean = preg_replace('/[^0-9]/', '', (string)($sRow['no_kp'] ?? ''));
        $matchIc = (!empty($clean_ic) && strpos($rowIcClean, $clean_ic) !== false)
            || (stripos((string)($sRow['no_kp'] ?? ''), $carian_ic) !== false)
            || (stripos((string)($sRow['nama_penuh'] ?? ''), $carian_ic) !== false);
        if (!$matchIc) {
            continue;
        }
    }

    $thnS = (string)($sRow['tahun_bazar'] ?? '');
    $locKeyS = $thnS . '|' . strtolower(trim((string)$sRow['lokasi_bazar']));
    $sRow['_purchased'] = $purchased;
    $sRow['_tersedia_lokasi'] = (int)($petakTersediaCountByYearLoc[$locKeyS] ?? 0);
    $senaraiSimpananDitapis[] = $sRow;
}

// Pagination
$totalActiveList = count($senaraiSimpananDitapis);
$pageNumber = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$limit = 10;
$totalPages = max(1, (int)ceil($totalActiveList / $limit));
if ($pageNumber > $totalPages) {
    $pageNumber = $totalPages;
}
$offset = ($pageNumber - 1) * $limit;
$paparanList = array_slice($senaraiSimpananDitapis, $offset, $limit);

// Query string untuk kekalkan tapisan
$filterParams = ['page' => 'senarai_simpanan'];
if ($carian_tahun !== '') $filterParams['tahun'] = $carian_tahun;
if ($carian_ic !== '') $filterParams['no_kp'] = $carian_ic;
if ($carian_lokasi_id > 0) $filterParams['lokasi_id'] = $carian_lokasi_id;
if ($carian_kategori !== '') $filterParams['kategori'] = $carian_kategori;
if ($carian_jenis_petak !== '') $filterParams['jenis_petak'] = $carian_jenis_petak;
$filterQueryStr = http_build_query($filterParams);
?>

<style>
    .simpanan-wrap {
        padding: 10px 0 30px;
    }

    /* =========================================================
       KAD TAPISAN (SAMA SEPERTI SEMAK PERMOHONAN)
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
        min-width: 200px;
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
       KAD STATISTIK & JADUAL (SAMA SEPERTI KEHADIRAN & UNDI)
    ========================================================= */
    .stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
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
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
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
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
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
        background-color: #0d9488;
        border-color: #0d9488;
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

<div class="simpanan-wrap">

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

    <!-- KAD TAPISAN (GAYA SEMAK PERMOHONAN) -->
    <div class="search-ic-card">
        <div class="search-ic-header">
            <div class="search-ic-icon">
                <i class="bi bi-person-lines-fill"></i>
            </div>
            <div>
                <h2>Senarai Simpanan (Lulus - Had 10% Setiap Jenis Petak)</h2>
                <p>Memaparkan peniaga yang diluluskan di luar kuota utama dengan <strong>had maksimum 10% (bundar ke bawah)</strong> bagi setiap jenis petak (<strong>1 Petak</strong>, <strong>2 Petak</strong> &amp; <strong>Berbakar (1 Petak)</strong>) di semua lokasi bazar. Tapis dan rekodkan pembelian jika peniaga berminat membeli tapak dijual semula.</p>
            </div>
        </div>
        <form method="GET" action="dashboard.php" class="search-ic-form">
            <input type="hidden" name="page" value="senarai_simpanan">

            <div class="filter-grid-row">
                <div class="filter-col-tahun">
                    <label class="filter-label" for="simpanan_tahun">
                        <i class="bi bi-calendar-event text-warning"></i> Sesi Tahun
                    </label>
                    <select name="tahun" id="simpanan_tahun" class="filter-select">
                        <option value="">-- Semua Sesi --</option>
                        <?php foreach ($senaraiTahun as $thnOpt): ?>
                            <option value="<?= htmlspecialchars($thnOpt) ?>" <?= ($carian_tahun === (string)$thnOpt) ? 'selected' : '' ?>>
                                Bazar <?= htmlspecialchars($thnOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-ic">
                    <label class="filter-label" for="simpanan_no_kp">
                        <i class="bi bi-card-heading text-secondary"></i> No. Kad Pengenalan
                    </label>
                    <div class="search-ic-input-group">
                        <span class="search-ic-addon"><i class="bi bi-search"></i></span>
                        <input type="text"
                               name="no_kp"
                               id="simpanan_no_kp"
                               class="search-ic-input"
                               placeholder="Cth: 090909090909 / Nama"
                               value="<?= htmlspecialchars($carian_ic) ?>">
                    </div>
                </div>

                <div class="filter-col-lokasi">
                    <label class="filter-label" for="simpanan_lokasi_id">
                        <i class="bi bi-geo-alt-fill text-danger"></i> Lokasi Bazar
                    </label>
                    <select name="lokasi_id" id="simpanan_lokasi_id" class="filter-select">
                        <option value="">-- Semua Lokasi Bazar --</option>
                        <?php foreach ($senaraiLokasi as $lokOpt): ?>
                            <option value="<?= (int)$lokOpt['id'] ?>" <?= ($carian_lokasi_id === (int)$lokOpt['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lokOpt['nama_lokasi']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-kategori">
                    <label class="filter-label" for="simpanan_kategori">
                        <i class="bi bi-tags-fill text-primary"></i> Kategori Jualan
                    </label>
                    <select name="kategori" id="simpanan_kategori" class="filter-select">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($senaraiKategori as $katOpt): ?>
                            <option value="<?= htmlspecialchars($katOpt) ?>" <?= ($carian_kategori === $katOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($katOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-petak">
                    <label class="filter-label" for="simpanan_jenis_petak">
                        <i class="bi bi-shop text-success"></i> Jenis Petak
                    </label>
                    <select name="jenis_petak" id="simpanan_jenis_petak" class="filter-select">
                        <option value="">-- Semua Jenis Petak --</option>
                        <?php foreach ($senaraiJenisPetak as $jpOpt): ?>
                            <option value="<?= htmlspecialchars($jpOpt) ?>" <?= ($carian_jenis_petak === $jpOpt) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($jpOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-col-actions">
                    <button type="submit" class="search-ic-btn" title="Lakukan Tapisan">
                        <i class="bi bi-funnel-fill"></i> Tapis
                    </button>
                    <?php if (!empty($carian_ic) || $carian_lokasi_id > 0 || !empty($carian_kategori) || !empty($carian_jenis_petak) || !empty($carian_tahun)): ?>
                        <a href="dashboard.php?page=senarai_simpanan" class="search-ic-btn-reset btn-icon-only" title="Reset Semula Tapisan">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- STATS CARDS -->
    <div class="stat-grid">
        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#fef3c7; color:#b45309;">
                <i class="bi bi-person-lines-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statTotalSimpanan ?></h4>
                <span>Jumlah Senarai Simpanan</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#eff6ff; color:#2563eb;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= $statMenunggu ?></h4>
                <span>Menunggu / Belum Beli Tapak</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-bag-check-fill"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#059669;"><?= $statSudahBeli ?></h4>
                <span>Telah Beli Tapak Jualan Semula</span>
            </div>
        </div>

        <div class="stat-card-box">
            <div class="stat-card-icon" style="background:#ede9fe; color:#7c3aed;">
                <i class="bi bi-shop-window"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="color:#6d28d9;"><?= $totalPetakTersedia ?></h4>
                <span>
                    Petak Dijual Semula Tersedia
                    <a href="dashboard.php?page=petak_dijual_semula<?= !empty($carian_tahun) ? '&tahun_filter=' . urlencode($carian_tahun) : '' ?>" class="text-decoration-none ms-1" style="font-size:11px;">(Lihat)</a>
                </span>
            </div>
        </div>
    </div>

    <!-- RINGKASAN HAD 10% SIMPANAN MENGIKUT JENIS PETAK (JIKA LOKASI DIPILIH) -->
    <?php
    $locSumSimpanan = ($carian_lokasi_id > 0 && isset($quotaUndianData['location_summary'][$carian_lokasi_id]))
        ? $quotaUndianData['location_summary'][$carian_lokasi_id]
        : null;
    if ($locSumSimpanan && !empty($locSumSimpanan['by_type'])):
    ?>
        <div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3" style="border-radius:12px; background:#fffbeb; border-color:#fde68a !important; font-size:0.84rem;">
            <div class="fw-bold text-dark">
                <i class="bi bi-pie-chart-fill text-warning me-1"></i>
                Had Simpanan 10% (<?= htmlspecialchars($namaLokasiDipilih) ?><?= !empty($carian_tahun) ? ' • ' . htmlspecialchars($carian_tahun) : '' ?>):
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach (['1petak', '2petak', 'berbakar'] as $tk):
                    $ti = $locSumSimpanan['by_type'][$tk];
                ?>
                    <span class="badge bg-white text-dark border px-2 py-1" style="font-size:0.8rem;">
                        <?= htmlspecialchars($ti['label']) ?>:
                        <strong><?= (int)$ti['simpanan_count'] ?> / <?= (int)$ti['simpanan_limit'] ?></strong>
                        <span class="text-muted">(Kuota: <?= (int)$ti['kuota'] ?>)</span>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- JADUAL SENARAI SIMPANAN (GAYA KEHADIRAN & UNDI PETAK) -->
    <div class="card-box">
        <div class="card-box-header">
            <div>
                <h3 class="mb-1">
                    <i class="bi bi-people-fill text-warning"></i>
                    Senarai Simpanan Peniaga Bazar <?= !empty($carian_tahun) ? '(Tahun ' . htmlspecialchars($carian_tahun) . ')' : '(Semua Sesi)' ?>
                </h3>
                <span class="text-muted small">Klik butang <strong>Edit / Beli Tapak</strong> sekiranya peniaga simpanan berminat membeli petak daripada senarai Petak Dijual Semula.</span>
            </div>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 fw-bold" style="font-size: 13px;">
                <?= $totalActiveList ?> Rekod Dipaparkan
            </span>
        </div>

        <div class="card-box-body p-0">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width: 65px;">Giliran</th>
                            <th>No. Rujukan</th>
                            <th>Nama Peniaga</th>
                            <th>No. Tel &amp; Kad Pengenalan</th>
                            <th>Lokasi Bazar</th>
                            <th>Jenis Petak</th>
                            <th>Kategori Jualan</th>
                            <th>Tarikh &amp; Masa Permohonan (24J)</th>
                            <th class="text-center" style="min-width: 210px;">Status &amp; Tindakan Beli Tapak</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paparanList)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    Tiada peniaga dalam Senarai Simpanan (Lulus - Luar Kuota) bagi tapisan ini.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paparanList as $idx => $p): ?>
                                <?php
                                $refFormatted = formatNoRujukan($p);
                                $sRank = (int)($p['_quota']['simpanan_rank'] ?? ($offset + $idx + 1));
                                $purchased = $p['_purchased'] ?? null;
                                $tersediaLok = (int)($p['_tersedia_lokasi'] ?? 0);
                                $thnRow = (string)($p['tahun_bazar'] ?? '');
                                $hasAnyResaleYear = !empty($petakTersediaByYear[$thnRow]);
                                ?>
                                <tr style="<?= $purchased ? 'background: #f0fdf4;' : '' ?>">
                                    <td>
                                        <span class="badge <?= ($sRank === 1 && !$purchased) ? 'bg-warning text-dark' : 'bg-light text-dark border' ?> fw-bold">#<?= $sRank ?></span>
                                    </td>
                                    <td class="fw-bold text-success font-monospace">
                                        <?= htmlspecialchars($refFormatted) ?>
                                        <?php if ($carian_tahun === '' && !empty($thnRow)): ?>
                                            <div class="small text-muted fw-normal">Bazar <?= htmlspecialchars($thnRow) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['nama_penuh']) ?></td>
                                    <td>
                                        <div><i class="bi bi-telephone"></i> <?= htmlspecialchars($p['no_telefon'] ?: '-') ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['no_kp'] ?: '-') ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($p['lokasi_bazar']) ?></div>
                                        <?php if ($tersediaLok > 0): ?>
                                            <span class="badge" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 10px;">
                                                <?= $tersediaLok ?> petak dijual semula tersedia
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border" style="font-size: 10px;">
                                                Tiada petak tersedia di lokasi ini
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
                                    <td class="text-center">
                                        <?php if ($purchased): ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <?php
                                                $isApprovedPurchase = (($purchased['status_jual_semula'] ?? '') === 'Telah Dijual Semula');
                                                $simDetailJson = htmlspecialchars(json_encode([
                                                    'no_tel' => $p['no_telefon'] ?: '-',
                                                    'gmail' => $p['gmail'] ?: '-',
                                                    'alamat' => $p['alamat'] ?: '-',
                                                    'kategori' => $p['kategori_jualan'] ?: '-',
                                                    'jenis' => $p['jenis_kategori_jualan'] ?: '-',
                                                    'tifoid' => $p['tifoid_status'] ?: '-',
                                                    'tarikh_suntikan' => !empty($p['tarikh_suntikan']) ? date('d/m/Y', strtotime($p['tarikh_suntikan'])) : '-',
                                                    'sijil' => $p['sijil_pengendali_makanan_status'] ?: '-',
                                                    'ssm' => $p['ssm_muar_status'] ?: '-',
                                                    'docs' => [
                                                        'Gambar Pemohon' => $p['gambar_pemohon'] ?? '',
                                                        'Salinan MyKad' => $p['no_kp_pdf'] ?? '',
                                                        'Salinan SSM' => $p['ssm_pdf'] ?? '',
                                                        'Buku Suntikan Tifoid' => $p['buku_suntikan_tifoid_pdf'] ?? '',
                                                        'Sijil Pengendali Makanan' => $p['sijil_pengendali_makanan_pdf'] ?? '',
                                                    ]
                                                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                                ?>
                                                <?php if ($isApprovedPurchase): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                        <i class="bi bi-bag-check-fill me-1"></i> Telah Beli Tapak
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1 fw-bold" style="font-size: 11px;">
                                                        <i class="bi bi-hourglass-split me-1"></i> Menunggu Kelulusan Ketua Jabatan
                                                    </span>
                                                <?php endif; ?>
                                                <div class="small fw-semibold text-dark" style="font-size: 11.5px;">
                                                    <?= htmlspecialchars($purchased['lokasi_bazar']) ?>
                                                    <?php if (!empty($purchased['no_undi'])): ?>
                                                        &bull; <span class="font-monospace" style="color:#6d28d9;">Petak <?= htmlspecialchars($purchased['no_undi']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="small font-monospace text-muted" style="font-size: 10.5px;">
                                                    Resit: <?= htmlspecialchars($purchased['no_resit_jual_semula'] ?: '-') ?>
                                                </div>
                                                <?php if ($isApprovedPurchase): ?>
                                                    <div class="text-muted mt-1" style="font-size: 10.5px;">
                                                        <i class="bi bi-lock-fill me-1"></i>Dikunci (Diluluskan Ketua Jabatan)
                                                    </div>
                                                <?php else: ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-primary py-0 px-2 mt-1 fw-semibold"
                                                            style="font-size: 11px;"
                                                            onclick="bukaModalBeliTapak(this)"
                                                            data-simpanan-id="<?= (int)$p['id'] ?>"
                                                            data-ref="<?= htmlspecialchars($refFormatted) ?>"
                                                            data-nama="<?= htmlspecialchars($p['nama_penuh']) ?>"
                                                            data-nokp="<?= htmlspecialchars($p['no_kp'] ?: '-') ?>"
                                                            data-lokasi="<?= htmlspecialchars($p['lokasi_bazar']) ?>"
                                                            data-petak="<?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>"
                                                            data-tahun="<?= htmlspecialchars($thnRow) ?>"
                                                            data-detail-json="<?= $simDetailJson ?>"
                                                            data-current-tapak-id="<?= (int)$purchased['id'] ?>"
                                                            data-current-tapak-json="<?= htmlspecialchars(json_encode($purchased), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-current-resit="<?= htmlspecialchars($purchased['no_resit_jual_semula'] ?? '') ?>">
                                                        <i class="bi bi-pencil-square me-1"></i> Edit
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <?php
                                            $simDetailJson = htmlspecialchars(json_encode([
                                                'no_tel' => $p['no_telefon'] ?: '-',
                                                'gmail' => $p['gmail'] ?: '-',
                                                'alamat' => $p['alamat'] ?: '-',
                                                'kategori' => $p['kategori_jualan'] ?: '-',
                                                'jenis' => $p['jenis_kategori_jualan'] ?: '-',
                                                'tifoid' => $p['tifoid_status'] ?: '-',
                                                'tarikh_suntikan' => !empty($p['tarikh_suntikan']) ? date('d/m/Y', strtotime($p['tarikh_suntikan'])) : '-',
                                                'sijil' => $p['sijil_pengendali_makanan_status'] ?: '-',
                                                'ssm' => $p['ssm_muar_status'] ?: '-',
                                                'docs' => [
                                                    'Gambar Pemohon' => $p['gambar_pemohon'] ?? '',
                                                    'Salinan MyKad' => $p['no_kp_pdf'] ?? '',
                                                    'Salinan SSM' => $p['ssm_pdf'] ?? '',
                                                    'Buku Suntikan Tifoid' => $p['buku_suntikan_tifoid_pdf'] ?? '',
                                                    'Sijil Pengendali Makanan' => $p['sijil_pengendali_makanan_pdf'] ?? '',
                                                ]
                                            ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                            ?>
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold" style="font-size: 11px;">
                                                    <i class="bi bi-hourglass-split me-1"></i> Menunggu
                                                </span>
                                                <button type="button"
                                                        class="btn btn-sm fw-semibold text-white px-2 py-1 mt-1"
                                                        style="background: <?= $hasAnyResaleYear ? '#7c3aed' : '#94a3b8' ?>; font-size: 11px; border-radius: 6px;"
                                                        onclick="bukaModalBeliTapak(this)"
                                                        data-simpanan-id="<?= (int)$p['id'] ?>"
                                                        data-ref="<?= htmlspecialchars($refFormatted) ?>"
                                                        data-nama="<?= htmlspecialchars($p['nama_penuh']) ?>"
                                                        data-nokp="<?= htmlspecialchars($p['no_kp'] ?: '-') ?>"
                                                        data-lokasi="<?= htmlspecialchars($p['lokasi_bazar']) ?>"
                                                        data-petak="<?= htmlspecialchars($p['pilihan_petak'] ?: '1 Petak') ?>"
                                                        data-tahun="<?= htmlspecialchars($thnRow) ?>"
                                                        data-detail-json="<?= $simDetailJson ?>"
                                                        data-current-tapak-id="0"
                                                        data-current-tapak-json=""
                                                        data-current-resit="">
                                                    <i class="bi bi-shop-window me-1"></i> Edit / Beli Tapak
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
                        <nav aria-label="Navigasi Halaman Senarai Simpanan">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($pageNumber <= 1) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber <= 1): ?>
                                        <span class="page-link"><i class="bi bi-chevron-left"></i> Sebelumnya</span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?<?= $filterQueryStr ?>&p=<?= $pageNumber - 1 ?>">
                                            <i class="bi bi-chevron-left"></i> Sebelumnya
                                        </a>
                                    <?php endif; ?>
                                </li>

                                <?php
                                $startPage = max(1, $pageNumber - 2);
                                $endPage = min($totalPages, $pageNumber + 2);
                                for ($i = $startPage; $i <= $endPage; $i++) {
                                    $activeClass = ($i === $pageNumber) ? 'active' : '';
                                    echo '<li class="page-item ' . $activeClass . '"><a class="page-link" href="dashboard.php?' . $filterQueryStr . '&p=' . $i . '">' . $i . '</a></li>';
                                }
                                ?>

                                <li class="page-item <?= ($pageNumber >= $totalPages) ? 'disabled' : '' ?>">
                                    <?php if ($pageNumber >= $totalPages): ?>
                                        <span class="page-link">Seterusnya <i class="bi bi-chevron-right"></i></span>
                                    <?php else: ?>
                                        <a class="page-link" href="dashboard.php?<?= $filterQueryStr ?>&p=<?= $pageNumber + 1 ?>">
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

<!-- MODAL EDIT / REKOD PEMBELIAN TAPAK DIJUAL SEMULA -->
<style>
    #modalBeliTapak {
        overflow: hidden !important;
    }
    #modalBeliTapak .modal-dialog {
        height: 88vh;
        max-height: 88vh;
        margin: 6vh auto;
    }
    #modalBeliTapak .modal-content {
        border-radius: 18px;
        border: none;
        height: 100%;
        max-height: 88vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
        font-family: 'Outfit', sans-serif;
    }
    #modalBeliTapak .bt-header {
        background: linear-gradient(135deg, #0f766e 0%, #115e59 55%, #134e4a 100%);
        color: #ffffff;
        padding: 18px 24px;
        border-bottom: none;
        flex-shrink: 0;
    }
    #modalBeliTapak #formBeliTapak {
        display: flex;
        flex-direction: column;
        flex: 1;
        min-height: 0;
        overflow: hidden;
        margin: 0;
    }
    #modalBeliTapak .bt-body {
        background: #f8fafc;
        padding: 20px 24px;
        flex: 1;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    #modalBeliTapak .bt-body::-webkit-scrollbar {
        width: 7px;
    }
    #modalBeliTapak .bt-body::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 999px;
    }
    #modalBeliTapak .bt-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px 18px;
        margin-bottom: 14px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    #modalBeliTapak .bt-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-bottom: 10px;
        margin-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }
    #modalBeliTapak .bt-step-badge {
        width: 26px;
        height: 26px;
        border-radius: 8px;
        background: #e6f4f2;
        color: #0f766e;
        font-weight: 800;
        font-size: 12.5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    #modalBeliTapak .bt-field-box {
        background: #f8fafc;
        border: 1px solid #eef2f6;
        border-radius: 10px;
        padding: 8px 11px;
        height: 100%;
    }
    #modalBeliTapak .bt-field-lbl {
        font-size: 11px;
        font-weight: 600;
        color: #64748b;
        margin-bottom: 2px;
    }
    #modalBeliTapak .bt-field-val {
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }
    #modalBeliTapak .bt-select,
    #modalBeliTapak .bt-input {
        padding: 10px 13px;
        font-size: 13.5px;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        background: #f8fafc;
        transition: all 0.2s;
    }
    #modalBeliTapak .bt-select:focus,
    #modalBeliTapak .bt-input:focus {
        border-color: #0f766e;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.14);
    }
    #modalBeliTapak .bt-resit-input {
        background: #f5f3ff;
        border-color: #c4b5fd;
        color: #5b21b6;
        font-weight: 700;
    }
    #modalBeliTapak .bt-resit-input:focus {
        border-color: #7c3aed;
        box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.14);
    }
</style>

<div class="modal fade" id="modalBeliTapak" tabindex="-1" aria-labelledby="modalBeliTapakLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header bt-header">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:42px; height:42px; border-radius:12px; background:rgba(255,255,255,0.16); display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">
                        <i class="bi bi-shop-window"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-white" id="modalBeliTapakLabel" style="font-size: 17px;">
                            <span id="modalBeliTapakTitle">Rekod Pembelian Tapak Dijual Semula</span>
                        </h5>
                        <div style="font-size: 12px; color: #ccfbf1; margin-top: 2px;">
                            Senarai Simpanan &bull; Semak butiran pemohon &amp; pilih petak untuk kelulusan Ketua Jabatan
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <form method="POST" action="dashboard.php?<?= $filterQueryStr ?>&p=<?= $pageNumber ?>" id="formBeliTapak">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="simpan_beli_tapak">
                <input type="hidden" name="simpanan_id" id="modal_simpanan_id" value="0">

                <div class="modal-body bt-body">
                    <!-- Kad 1: Maklumat Peniaga & Permohonan -->
                    <div class="bt-card">
                        <div class="bt-card-head">
                            <div class="d-flex align-items-center gap-2">
                                <span class="bt-step-badge">1</span>
                                <span class="fw-bold text-dark" style="font-size: 14px;">Maklumat Lengkap Permohonan Peniaga</span>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" style="font-size: 11px; border-radius: 999px;">
                                <i class="bi bi-check-circle-fill me-1"></i>Permohonan Diluluskan
                            </span>
                        </div>

                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-person me-1"></i>Nama Penuh</div>
                                    <div class="bt-field-val" id="modal_info_nama">-</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-hash me-1"></i>No. Rujukan</div>
                                    <div class="bt-field-val text-success font-monospace" id="modal_info_ref">-</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-credit-card me-1"></i>No. Kad Pengenalan</div>
                                    <div class="bt-field-val font-monospace" id="modal_info_nokp">-</div>
                                </div>
                            </div>

                            <div class="col-md-4 col-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-telephone me-1"></i>No. Telefon</div>
                                    <div class="bt-field-val" id="modal_info_tel">-</div>
                                </div>
                            </div>
                            <div class="col-md-5 col-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-envelope me-1"></i>Alamat E-mel</div>
                                    <div class="bt-field-val" id="modal_info_email">-</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-calendar3 me-1"></i>Sesi Tahun</div>
                                    <div class="bt-field-val" id="modal_info_tahun">-</div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-geo-alt me-1"></i>Alamat Kediaman</div>
                                    <div class="bt-field-val" id="modal_info_alamat">-</div>
                                </div>
                            </div>

                            <div class="col-md-5">
                                <div class="bt-field-box" style="background: #f0fdfa; border-color: #ccfbf1;">
                                    <div class="bt-field-lbl"><i class="bi bi-pin-map me-1 text-success"></i>Lokasi Dipohon</div>
                                    <div class="bt-field-val" style="color: #0f766e;" id="modal_info_lokasi">-</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="bt-field-box" style="background: #f5f3ff; border-color: #ede9fe;">
                                    <div class="bt-field-lbl"><i class="bi bi-grid-1x2 me-1" style="color:#7c3aed;"></i>Jenis Petak</div>
                                    <div class="bt-field-val" style="color: #6d28d9;" id="modal_info_petak">-</div>
                                </div>
                            </div>
                            <div class="col-md-4 col-6">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-tag me-1"></i>Kategori Jualan</div>
                                    <div class="bt-field-val" id="modal_info_kategori">-</div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-basket2 me-1"></i>Jenis Kategori / Produk Jualan</div>
                                    <div class="bt-field-val" id="modal_info_jenis">-</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kad 2: Status Kelayakan & Dokumen Sokongan -->
                    <div class="bt-card">
                        <div class="bt-card-head">
                            <div class="d-flex align-items-center gap-2">
                                <span class="bt-step-badge">2</span>
                                <span class="fw-bold text-dark" style="font-size: 14px;">Kelayakan &amp; Dokumen Sokongan</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-heart-pulse text-danger me-1"></i>Suntikan Anti-Tifoid</div>
                                    <div class="bt-field-val" id="modal_info_tifoid">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-award text-info me-1"></i>Sijil Pengendali Makanan</div>
                                    <div class="bt-field-val" id="modal_info_sijil">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="bt-field-box">
                                    <div class="bt-field-lbl"><i class="bi bi-file-earmark-text text-warning me-1"></i>Pendaftaran SSM Muar</div>
                                    <div class="bt-field-val" id="modal_info_ssm">-</div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="bt-field-lbl mb-2">Dokumen Dimuat Naik (Klik untuk buka):</div>
                            <div id="modal_info_docs" class="d-flex flex-wrap gap-2"></div>
                        </div>
                    </div>

                    <!-- Kad 3: Pilihan Petak Dijual Semula, No. Petak & Resit -->
                    <div class="bt-card mb-0">
                        <div class="bt-card-head">
                            <div class="d-flex align-items-center gap-2">
                                <span class="bt-step-badge" style="background:#ede9fe; color:#6d28d9;">3</span>
                                <span class="fw-bold text-dark" style="font-size: 14px;">Pilihan Petak Dijual Semula, No. Petak &amp; No. Resit</span>
                            </div>
                        </div>

                        <!-- Amaran jika tiada tapak tersedia -->
                        <div class="alert alert-warning d-none mb-3 py-2 px-3 small" id="modal_no_tapak_alert" style="border-radius: 10px;">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            Tiada petak dijual semula yang berstatus <strong>Tersedia</strong> bagi sesi tahun ini buat masa sekarang.
                        </div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label for="modal_tapak_id" class="form-label fw-bold small text-dark mb-1">
                                    <i class="bi bi-shop-window me-1" style="color:#7c3aed;"></i>Pilih Petak Dijual Semula <span class="text-danger">*</span>
                                </label>
                                <select name="tapak_id" id="modal_tapak_id" class="form-select bt-select" required>
                                    <option value="">-- Pilih Petak Dijual Semula --</option>
                                </select>
                                <div class="form-text" style="font-size: 11.5px;">Petak di lokasi sama dengan permohonan peniaga disenaraikan di atas.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="modal_no_petak" class="form-label fw-bold small text-dark mb-1">
                                    <i class="bi bi-grid-1x2 me-1" style="color:#0f766e;"></i>No. Petak <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       name="no_petak"
                                       id="modal_no_petak"
                                       class="form-control font-monospace fw-bold bt-input"
                                       placeholder="Cth: KTD-20"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label for="modal_no_resit" class="form-label fw-bold small text-dark mb-1">
                                    <i class="bi bi-receipt me-1" style="color:#7c3aed;"></i>No. Resit Pelbagai Baharu <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       name="no_resit_jual_semula"
                                       id="modal_no_resit"
                                       class="form-control font-monospace bt-input bt-resit-input"
                                       placeholder="Cth: MPM-RES-2027-088"
                                       required>
                            </div>
                        </div>

                        <div class="mt-3 p-2 px-3 rounded-3 d-flex align-items-center gap-2" style="background:#eef2ff; border:1px solid #c7d2fe; color:#312e81; font-size:12px;">
                            <i class="bi bi-shield-check" style="color:#4f46e5; font-size:16px; flex-shrink:0;"></i>
                            <span>Rekod ini akan dihantar kepada <strong>Ketua Jabatan</strong> untuk kelulusan rasmi. Selepas diluluskan, rekod akan dikunci dan tidak boleh diubah.</span>
                        </div>
                    </div>
                </div>

                <div class="modal-footer d-flex justify-content-between align-items-center px-4 py-3" style="background: #ffffff; border-top: 1px solid #e2e8f0; flex-shrink: 0;">
                    <div>
                        <button type="button" class="btn btn-outline-danger btn-sm d-none fw-semibold px-3 py-2" style="border-radius: 9px;" id="btnBatalBeliTapak" onclick="submitBatalBeliTapak()">
                            <i class="bi bi-trash3 me-1"></i> Batal Pembelian
                        </button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-light border px-3 py-2 fw-semibold" style="border-radius: 9px;" data-bs-dismiss="modal">Tutup</button>
                        <button type="submit" class="btn btn-sm text-white fw-bold px-4 py-2" id="btnSimpanBeliTapak" style="background: #0f766e; border-radius: 9px; box-shadow: 0 4px 12px rgba(15,118,110,0.28);">
                            <i class="bi bi-send-check me-1"></i> Simpan &amp; Hantar Kepada Ketua Jabatan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Form tersembunyi untuk batal pembelian -->
<form method="POST" action="dashboard.php?<?= $filterQueryStr ?>&p=<?= $pageNumber ?>" id="formBatalBeliTapak" class="d-none">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="batal_beli_tapak">
    <input type="hidden" name="simpanan_id" id="batal_simpanan_id" value="0">
    <input type="hidden" name="tapak_id" id="batal_tapak_id" value="0">
</form>

<script>
    const petakTersediaByYear = <?= json_encode($petakTersediaByYear, JSON_UNESCAPED_UNICODE) ?>;

    function formatTapakOptionLabel(item) {
        return item.lokasi_bazar + ' | ' + item.pilihan_petak + ' | Asal: ' + item.nama_asal + ' (' + item.no_rujukan + ')';
    }

    function bukaModalBeliTapak(btn) {
        const simpananId = btn.getAttribute('data-simpanan-id') || '0';
        const ref = btn.getAttribute('data-ref') || '-';
        const detailJsonStr = btn.getAttribute('data-detail-json') || '';
        let detail = {};
        try { if (detailJsonStr) detail = JSON.parse(detailJsonStr); } catch (e) {}

        document.getElementById('modal_info_tel').textContent = detail.no_tel || '-';
        document.getElementById('modal_info_email').textContent = detail.gmail || '-';
        document.getElementById('modal_info_alamat').textContent = detail.alamat || '-';
        document.getElementById('modal_info_kategori').textContent = detail.kategori || '-';
        document.getElementById('modal_info_jenis').textContent = detail.jenis || '-';
        document.getElementById('modal_info_tifoid').textContent = (detail.tifoid || '-') + (detail.tarikh_suntikan && detail.tarikh_suntikan !== '-' ? (' (' + detail.tarikh_suntikan + ')') : '');
        document.getElementById('modal_info_sijil').textContent = detail.sijil || '-';
        document.getElementById('modal_info_ssm').textContent = detail.ssm || '-';

        const docsWrap = document.getElementById('modal_info_docs');
        if (docsWrap) {
            docsWrap.innerHTML = '';
            const docs = detail.docs || {};
            let hasDoc = false;
            Object.keys(docs).forEach(function(label) {
                const rawPath = (docs[label] || '').trim();
                if (rawPath !== '') {
                    hasDoc = true;
                    const url = (rawPath.startsWith('http://') || rawPath.startsWith('https://') || rawPath.startsWith('../')) ? rawPath : ('../' + rawPath.replace(/^\/+/, ''));
                    const a = document.createElement('a');
                    a.href = url;
                    a.target = '_blank';
                    a.className = 'btn btn-sm btn-light border text-dark fw-semibold';
                    a.style.fontSize = '11px';
                    a.innerHTML = '<i class="bi bi-file-earmark-pdf text-danger me-1"></i>' + label;
                    docsWrap.appendChild(a);
                }
            });
            if (!hasDoc) {
                docsWrap.innerHTML = '<span class="text-muted small">Tiada dokumen dimuat naik.</span>';
            }
        }
        const nama = btn.getAttribute('data-nama') || '-';
        const nokp = btn.getAttribute('data-nokp') || '-';
        const lokasi = btn.getAttribute('data-lokasi') || '-';
        const petak = btn.getAttribute('data-petak') || '-';
        const tahun = btn.getAttribute('data-tahun') || '';
        const currentTapakId = parseInt(btn.getAttribute('data-current-tapak-id') || '0', 10);
        const currentTapakJson = btn.getAttribute('data-current-tapak-json') || '';
        const currentResit = btn.getAttribute('data-current-resit') || '';

        document.getElementById('modal_simpanan_id').value = simpananId;
        document.getElementById('modal_info_nama').textContent = nama;
        document.getElementById('modal_info_ref').textContent = ref;
        document.getElementById('modal_info_nokp').textContent = nokp;
        document.getElementById('modal_info_lokasi').textContent = lokasi;
        document.getElementById('modal_info_petak').textContent = petak;
        document.getElementById('modal_info_tahun').textContent = tahun ? ('Bazar ' + tahun) : '-';
        document.getElementById('modal_no_resit').value = currentResit;
        const noPetakInput = document.getElementById('modal_no_petak');
        if (noPetakInput) {
            let curNoPetak = '';
            if (currentTapakJson) {
                try {
                    const curObj = JSON.parse(currentTapakJson);
                    curNoPetak = curObj.no_undi || '';
                } catch (e) {}
            }
            noPetakInput.value = curNoPetak;
        }

        const titleEl = document.getElementById('modalBeliTapakTitle');
        const btnBatal = document.getElementById('btnBatalBeliTapak');
        const btnSimpan = document.getElementById('btnSimpanBeliTapak');
        const noTapakAlert = document.getElementById('modal_no_tapak_alert');
        const selectEl = document.getElementById('modal_tapak_id');

        if (currentTapakId > 0) {
            titleEl.textContent = 'Edit Pembelian Tapak Dijual Semula';
            btnBatal.classList.remove('d-none');
            document.getElementById('batal_simpanan_id').value = simpananId;
            document.getElementById('batal_tapak_id').value = String(currentTapakId);
        } else {
            titleEl.textContent = 'Rekod Pembelian Tapak Dijual Semula';
            btnBatal.classList.add('d-none');
            document.getElementById('batal_simpanan_id').value = '0';
            document.getElementById('batal_tapak_id').value = '0';
        }

        // Kosongkan dan bina semula senarai pilihan petak
        selectEl.innerHTML = '<option value="">-- Pilih Petak Dijual Semula --</option>';

        let list = Array.isArray(petakTersediaByYear[tahun]) ? petakTersediaByYear[tahun].slice() : [];
        if (currentTapakId > 0 && currentTapakJson) {
            try {
                const curObj = JSON.parse(currentTapakJson);
                if (curObj && !list.some(x => parseInt(x.id, 10) === currentTapakId)) {
                    list.unshift(curObj);
                }
            } catch (e) {}
        }

        const sameLoc = [];
        const otherLoc = [];
        list.forEach(item => {
            if ((item.lokasi_bazar || '').toLowerCase().trim() === lokasi.toLowerCase().trim()) {
                sameLoc.push(item);
            } else {
                otherLoc.push(item);
            }
        });

        if (sameLoc.length > 0) {
            const grpSame = document.createElement('optgroup');
            grpSame.label = 'Lokasi Sama (' + lokasi + ')';
            sameLoc.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = formatTapakOptionLabel(item) + (parseInt(item.id, 10) === currentTapakId ? ' [Semasa]' : '');
                if (parseInt(item.id, 10) === currentTapakId) opt.selected = true;
                grpSame.appendChild(opt);
            });
            selectEl.appendChild(grpSame);
        }

        if (otherLoc.length > 0) {
            const grpOther = document.createElement('optgroup');
            grpOther.label = 'Lokasi Lain (Tersedia)';
            otherLoc.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = formatTapakOptionLabel(item) + (parseInt(item.id, 10) === currentTapakId ? ' [Semasa]' : '');
                if (parseInt(item.id, 10) === currentTapakId) opt.selected = true;
                grpOther.appendChild(opt);
            });
            selectEl.appendChild(grpOther);
        }

        if (list.length === 0) {
            noTapakAlert.classList.remove('d-none');
            selectEl.disabled = true;
            document.getElementById('modal_no_resit').disabled = true;
            btnSimpan.disabled = true;
        } else {
            noTapakAlert.classList.add('d-none');
            selectEl.disabled = false;
            document.getElementById('modal_no_resit').disabled = false;
            btnSimpan.disabled = false;
        }

        const modal = new bootstrap.Modal(document.getElementById('modalBeliTapak'));
        modal.show();
    }

    function submitBatalBeliTapak() {
        if (confirm('Adakah anda pasti ingin membatalkan rekod pembelian tapak bagi peniaga simpanan ini? Petak akan dipulangkan kepada status Tersedia Dijual Semula.')) {
            document.getElementById('formBatalBeliTapak').submit();
        }
    }
</script>
