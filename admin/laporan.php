<?php
/**
 * MODUL LAPORAN BERPUSAT (Rekod Permohonan & Lokasi/Kekosongan)
 * Sistem Bazar Ramadan MPM
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);
$printPrefixLaporan = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/') === false) ? '../admin/' : '';

if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}

$currentStaffID = $_SESSION['user_staf'] ?? ($_SESSION['id_staf'] ?? ($_SESSION['user_id'] ?? 'Admin'));
$currentStaffName = $_SESSION['user_nama'] ?? 'Admin';

// Tentukan Tab Aktif
$tab = $_GET['tab'] ?? (($_GET['page'] ?? '') === 'laporan_lokasi' ? 'lokasi' : 'overall');
if (!in_array($tab, ['overall', 'lokasi'])) {
    $tab = 'overall';
}


// =========================================================
// LOGIK TAB SENARAI KESELURUHAN (OVERALL) MENGIKUT TEMPAT
// =========================================================
if ($tab === 'overall') {
    require_once __DIR__ . '/../api/config.php';

    // Senarai Tahun
    $yearsOverall = [];
    $yRes = $conn->query("
        SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar != ''
        UNION
        SELECT tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
        ORDER BY tahun DESC
    ");
    if ($yRes) {
        while ($yRow = $yRes->fetch_assoc()) {
            $yearsOverall[] = (int)$yRow['tahun'];
        }
    }
    if (empty($yearsOverall)) {
        $yearsOverall[] = (int)date('Y');
    }
    $yearsOverall = array_values(array_unique($yearsOverall));
    rsort($yearsOverall);

    $curYInt = (int)date('Y');
    $selectedTahunOverall = isset($_GET['tahun']) && $_GET['tahun'] !== ''
        ? (int)$_GET['tahun']
        : ($yearsOverall[0] ?? $curYInt);

    // Senarai Lokasi
    $lokasiListOverall = [];
    $lRes = $conn->query("SELECT id, nama_lokasi FROM lokasi_bazar WHERE aktif = 1 ORDER BY nama_lokasi ASC");
    if ($lRes) {
        while ($lRow = $lRes->fetch_assoc()) {
            $lokasiListOverall[] = $lRow;
        }
    }

    $selectedLokasiIdOverall = isset($_GET['lokasi_id']) ? (int)$_GET['lokasi_id'] : 0;
    $selectedStatusOverall = isset($_GET['status']) ? trim($_GET['status']) : '';
    $selectedKelayakanOverall = isset($_GET['kelayakan']) ? trim($_GET['kelayakan']) : '';
    $selectedPetakOverall = isset($_GET['jenis_petak']) ? trim($_GET['jenis_petak']) : '';
    $selectedKategoriOverall = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
    $selectedIcOverall = isset($_GET['no_ic']) ? trim($_GET['no_ic']) : '';

    // Senarai Jenis Petak
    $jenisPetakListOverall = ['1 Petak', '2 Petak', 'Berbakar (1 Petak)'];
    $jpResO = $conn->query("SELECT DISTINCT pilihan_petak FROM permohonan_bazar WHERE pilihan_petak IS NOT NULL AND pilihan_petak != '' ORDER BY pilihan_petak ASC");
    if ($jpResO) {
        while ($jpRowO = $jpResO->fetch_assoc()) {
            if (!in_array($jpRowO['pilihan_petak'], $jenisPetakListOverall)) {
                $jenisPetakListOverall[] = $jpRowO['pilihan_petak'];
            }
        }
    }

    // Senarai Kategori Jualan (mengikut tempat jika dipilih)
    $kategoriListOverall = [];
    if ($selectedLokasiIdOverall > 0) {
        $kStmtO = $conn->prepare("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE lokasi_id = ? AND kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
        if ($kStmtO) {
            $kStmtO->bind_param("i", $selectedLokasiIdOverall);
            $kStmtO->execute();
            $kResO = $kStmtO->get_result();
            while ($kRowO = $kResO->fetch_assoc()) {
                if (!empty(trim($kRowO['kategori_jualan']))) {
                    $kategoriListOverall[] = trim($kRowO['kategori_jualan']);
                }
            }
            $kStmtO->close();
        }
    }
    if (empty($kategoriListOverall)) {
        $kResO = $conn->query("SELECT DISTINCT kategori_jualan FROM permohonan_bazar WHERE kategori_jualan IS NOT NULL AND kategori_jualan != '' ORDER BY kategori_jualan ASC");
        if ($kResO) {
            while ($kRowO = $kResO->fetch_assoc()) {
                if (!empty(trim($kRowO['kategori_jualan']))) {
                    $kategoriListOverall[] = trim($kRowO['kategori_jualan']);
                }
            }
        }
    }
    if (empty($kategoriListOverall)) {
        $kategoriListOverall = ['Makanan Berbakar', 'Makanan Tidak Berbakar', 'Minuman'];
    }

    $namaLokasiOverall = '';
    foreach ($lokasiListOverall as $l) {
        if ((int)$l['id'] === $selectedLokasiIdOverall) {
            $namaLokasiOverall = $l['nama_lokasi'];
            break;
        }
    }

    $quotaDataOverall = getQuotaEligibilityData($conn, $selectedTahunOverall);
    $kuotaTapakOverall = 0;
    if ($selectedLokasiIdOverall > 0) {
        $kuotaTapakOverall = (int)($quotaDataOverall['location_quotas'][$selectedLokasiIdOverall] ?? 0);
    } else {
        $kuotaTapakOverall = (int)array_sum($quotaDataOverall['location_quotas']);
    }

    // Dapatkan semua pemohon (untuk kiraan statistik tepat Layak vs Tidak Layak + data Kehadiran & Undi Petak)
    $ovAllSql = "
        SELECT 
            id, no_rujukan, username, nama_penuh, no_kp, no_telefon, gmail, 
            lokasi_id, lokasi_bazar, pilihan_petak, kategori_jualan, jenis_kategori_jualan, 
            status, created_at, tarikh_semakan, disemak_oleh, sebab_ditolak,
            no_resit_pelbagai, no_undi, tarikh_no_undi, status_kehadiran_undi,
            status_jual_semula, pembeli_jual_semula, pembeli_permohonan_id, no_resit_jual_semula
        FROM permohonan_bazar
        WHERE tahun_bazar = ?
    ";
    $ovAllParams = [$selectedTahunOverall];
    $ovAllTypes = "i";
    if ($selectedLokasiIdOverall > 0) {
        $ovAllSql .= " AND lokasi_id = ? ";
        $ovAllParams[] = $selectedLokasiIdOverall;
        $ovAllTypes .= "i";
    }
    $ovAllSql .= " ORDER BY created_at ASC, id ASC ";

    $ovAllStmt = $conn->prepare($ovAllSql);
    $ovAllStmt->bind_param($ovAllTypes, ...$ovAllParams);
    $ovAllStmt->execute();
    $allOverallLocationApps = $ovAllStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $ovAllStmt->close();

    $overallStats = [
        'kuota_tapak' => $kuotaTapakOverall,
        'total_all' => 0,
        'total_layak' => 0,
        'total_simpanan' => 0,
        'total_tidak_layak' => 0,
        'total_lulus' => 0,
        'total_menunggu' => 0,
        'total_kemaskini' => 0,
        'total_tolak' => 0
    ];

    $overallApplicants = [];
    $clean_ic_o = preg_replace('/[^0-9]/', '', $selectedIcOverall);
    $stOvLower = strtolower($selectedStatusOverall);
    $kelOvLower = strtolower($selectedKelayakanOverall);
    $isSimpananView = ($stOvLower === 'simpanan' || $stOvLower === 'tidak_layak');

    // Peta rujukan petak asal bagi pembeli jualan semula
    $resaleBuyerMap = [];
    foreach ($allOverallLocationApps as $rMap) {
        if (!empty($rMap['pembeli_permohonan_id'])) {
            $resaleBuyerMap[(int)$rMap['pembeli_permohonan_id']] = [
                'no_rujukan' => formatNoRujukan($rMap),
                'nama_asal' => $rMap['nama_penuh'] ?? '-'
            ];
        }
    }

    foreach ($allOverallLocationApps as $row) {
        $rowIdInt = (int)$row['id'];
        $isJualanSemulaRow = (strpos((string)($row['username'] ?? ''), 'jual_semula_') === 0 || isset($resaleBuyerMap[$rowIdInt]));
        $row['_is_jualan_semula'] = $isJualanSemulaRow;
        $row['_asal_jualan_semula'] = $resaleBuyerMap[$rowIdInt] ?? null;
        $qInfo = $quotaDataOverall['by_id'][(int)$row['id']] ?? [
            'is_layak' => false,
            'is_simpanan' => false,
            'simpanan_rank' => null,
            'label' => 'Tidak Layak',
            'sebab' => '-',
            'rank' => null,
            'kuota' => $kuotaTapakOverall,
            'petak_terkumpul' => 0
        ];
        $row['_quota'] = $qInfo;

        // Statistik keseluruhan bagi lokasi ini
        $overallStats['total_all']++;
        if (!empty($qInfo['is_layak'])) {
            $overallStats['total_layak']++;
        } elseif (!empty($qInfo['is_simpanan'])) {
            $overallStats['total_simpanan']++;
            $overallStats['total_tidak_layak']++;
        } else {
            $overallStats['total_tidak_layak']++;
        }
        $rowSt = $row['status'] ?? '';
        if ($rowSt === 'Diluluskan') {
            $overallStats['total_lulus']++;
        } elseif ($rowSt === 'Menunggu Semakan') {
            $overallStats['total_menunggu']++;
        } elseif ($rowSt === 'Perlu Kemaskini' || $rowSt === 'Kemaskini') {
            $overallStats['total_kemaskini']++;
        } elseif ($rowSt === 'Ditolak') {
            $overallStats['total_tolak']++;
        }

        // Tapisan Paparan Kelayakan (Semua / Lulus / Simpanan / Ditolak / Jualan Semula)
        if ($selectedStatusOverall !== '' && $stOvLower !== 'semua' && $stOvLower !== 'overall') {
            if ($stOvLower === 'jualan_semula') {
                if (!$isJualanSemulaRow) continue;
            } elseif ($stOvLower === 'diluluskan' || $stOvLower === 'lulus' || $stOvLower === 'layak') {
                if ($rowSt !== 'Diluluskan' || empty($qInfo['is_layak'])) continue;
            } elseif ($stOvLower === 'simpanan' || $stOvLower === 'tidak_layak') {
                if (empty($qInfo['is_simpanan'])) continue;
            } elseif ($stOvLower === 'ditolak' || $stOvLower === 'tolak' || $stOvLower === 'tidak diluluskan') {
                if ($rowSt !== 'Ditolak') continue;
            } else {
                if ($rowSt !== $selectedStatusOverall) continue;
            }
        }

        if ($kelOvLower === 'layak' && empty($qInfo['is_layak'])) {
            continue;
        }
        if ($kelOvLower === 'tidak_layak' && !empty($qInfo['is_layak'])) {
            continue;
        }

        if ($selectedPetakOverall !== '' && $selectedPetakOverall !== 'semua') {
            if (($row['pilihan_petak'] ?? '') !== $selectedPetakOverall) continue;
        }

        if ($selectedKategoriOverall !== '' && $selectedKategoriOverall !== 'semua') {
            if (($row['kategori_jualan'] ?? '') !== $selectedKategoriOverall) continue;
        }

        if ($selectedIcOverall !== '') {
            $rowIc = (string)($row['no_kp'] ?? '');
            $rowIcClean = preg_replace('/[^0-9]/', '', $rowIc);
            $matchedIc = (stripos($rowIc, $selectedIcOverall) !== false) || (!empty($clean_ic_o) && strpos($rowIcClean, $clean_ic_o) !== false);
            if (!$matchedIc) continue;
        }

        $overallApplicants[] = $row;
    }

    // Pagination Senarai Rekod Permohonan (10 rekod setiap halaman)
    $perPageOverall = 10;
    $totalOverallRecords = count($overallApplicants);
    $totalOverallPages = max(1, (int)ceil($totalOverallRecords / $perPageOverall));
    $currentOverallPage = max(1, min($totalOverallPages, (int)($_GET['p'] ?? 1)));
    $overallOffset = ($currentOverallPage - 1) * $perPageOverall;
    $overallApplicantsPage = array_slice($overallApplicants, $overallOffset, $perPageOverall);
    $overallShowStart = $totalOverallRecords > 0 ? ($overallOffset + 1) : 0;
    $overallShowEnd = min($overallOffset + $perPageOverall, $totalOverallRecords);
}

// =========================================================
// LOGIK TAB LOKASI
// =========================================================
if ($tab === 'lokasi') {
/**
 * LAPORAN LOKASI BAZAR RAMADAN
 * Bil. Petak MPM  : petak_tahunan.jumlah_petak
 * Bil. Dipohon   : Bilangan permohonan Diluluskan sahaja
 * Kekosongan     : Bil. Petak MPM - Bil. Dipohon
 */

// Gunakan sambungan database yang sedia ada.
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Sambungan database tidak tersedia. Sila semak config.php.');
}

if (!function_exists('laporanLokasiEscape')) {
    function laporanLokasiEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$senaraiTahun = [];
$senaraiLokasi = [];
$jumlahPetakMPM = 0;
$jumlahDipohon = 0;
$jumlahKekosongan = 0;
$ralatLaporan = '';
$tahunDipilih = '';
$tarikhMasaCetak = date('d/m/Y, h:i A');

// =====================================================
// 1. DAPATKAN SENARAI TAHUN
// =====================================================

try {
    $sqlTahun = "
        SELECT tahun AS tahun
        FROM petak_tahunan
        WHERE tahun IS NOT NULL
          AND tahun <> ''

        UNION

        SELECT tahun_bazar AS tahun
        FROM permohonan_bazar
        WHERE tahun_bazar IS NOT NULL
          AND tahun_bazar <> ''

        UNION

        SELECT tahun AS tahun
        FROM tetapan_permohonan
        WHERE tahun IS NOT NULL
          AND tahun <> ''

        ORDER BY tahun DESC
    ";

    $resultTahun = $conn->query($sqlTahun);

    while ($rowTahun = $resultTahun->fetch_assoc()) {
        $senaraiTahun[] = (string)$rowTahun['tahun'];
    }

    // Pilih tahun daripada URL jika tahun tersebut wujud.
    $tahunDiminta = isset($_GET['tahun_laporan'])
        ? trim((string)$_GET['tahun_laporan'])
        : '';

    $tahunSemasa = (string)date('Y');

    // Semak juga tahun aktif dalam tetapan_permohonan jika ada
    $tahunAktifTetapan = '';
    $resTetapan = $conn->query("SELECT tahun FROM tetapan_permohonan ORDER BY id DESC LIMIT 1");
    if ($resTetapan && $rTet = $resTetapan->fetch_assoc()) {
        $tahunAktifTetapan = (string)$rTet['tahun'];
    }

    if (
        $tahunDiminta !== '' &&
        in_array($tahunDiminta, $senaraiTahun, true)
    ) {
        $tahunDipilih = $tahunDiminta;
    } elseif (in_array('2026', $senaraiTahun, true)) {
        // Utamakan tahun 2026 sebagai default projek
        $tahunDipilih = '2026';
    } elseif ($tahunAktifTetapan !== '' && in_array($tahunAktifTetapan, $senaraiTahun, true)) {
        // Utamakan tahun aktif sistem permohonan
        $tahunDipilih = $tahunAktifTetapan;
    } elseif (in_array($tahunSemasa, $senaraiTahun, true)) {
        // Utamakan tahun semasa kalendar
        $tahunDipilih = $tahunSemasa;
    } elseif (!empty($senaraiTahun)) {
        // Default kepada tahun pertama jika tahun semasa tiada
        $tahunDipilih = $senaraiTahun[0];
    }

    // =====================================================
    // 2. DAPATKAN BILANGAN PETAK DAN PERMOHONAN DILULUSKAN
    // =====================================================

    if ($tahunDipilih !== '') {

        $sqlLokasi = "
            SELECT
                l.id,
                l.nama_lokasi,

                COALESCE(pt.jumlah_petak, 0) AS bil_petak_mpm,

                COALESCE(pb.bil_dipohon, 0) AS bil_dipohon,

                (
                    COALESCE(pt.jumlah_petak, 0)
                    - COALESCE(pb.bil_dipohon, 0)
                ) AS kekosongan

            FROM lokasi_bazar AS l

            LEFT JOIN petak_tahunan AS pt
                ON pt.lokasi_id = l.id
                AND pt.tahun = ?

            LEFT JOIN (
                SELECT
                    lokasi_id,
                    COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS bil_dipohon

                FROM permohonan_bazar

                WHERE tahun_bazar = ?
                  AND status = 'Diluluskan'
                  AND lokasi_id IS NOT NULL

                GROUP BY lokasi_id
            ) AS pb
                ON pb.lokasi_id = l.id

            ORDER BY l.nama_lokasi ASC
        ";

        $stmtLokasi = $conn->prepare($sqlLokasi);
        $stmtLokasi->bind_param(
            'ss',
            $tahunDipilih,
            $tahunDipilih
        );
        $stmtLokasi->execute();

        $resultLokasi = $stmtLokasi->get_result();

        while ($row = $resultLokasi->fetch_assoc()) {

            $row['bil_petak_mpm'] = (int)$row['bil_petak_mpm'];
            $row['bil_dipohon'] = (int)$row['bil_dipohon'];
            $row['kekosongan'] = (int)$row['kekosongan'];

            $senaraiLokasi[] = $row;

            $jumlahPetakMPM += $row['bil_petak_mpm'];
            $jumlahDipohon += $row['bil_dipohon'];
            $jumlahKekosongan += $row['kekosongan'];
        }

        $stmtLokasi->close();
    }
} catch (Throwable $e) {
    error_log('Laporan Lokasi Bazar: ' . $e->getMessage());
    $ralatLaporan = 'Laporan tidak dapat dipaparkan. Sila semak struktur database dan konfigurasi sistem.';
}
}
?>

<style>
/* Tab Navigation Laporan */
.report-nav-wrapper {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #e6edea;
    padding: 6px;
    border-radius: 14px;
    width: fit-content;
    margin-bottom: 24px;
}

.report-nav-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #4b635f;
    text-decoration: none;
    transition: all 0.2s ease;
}

.report-nav-link:hover {
    color: #005E54;
    background: rgba(255, 255, 255, 0.6);
}

.report-nav-link.active {
    background: #005E54;
    color: #ffffff !important;
    box-shadow: 0 4px 12px rgba(0, 94, 84, 0.25);
}

* {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            background: #f5f7f9;

            font-family:
                Arial,
                Helvetica,
                sans-serif;

            color: #263238;

        }


        /* =================================================
           MAIN CONTENT
        ================================================= */

        .main-content {

            padding: 35px 40px;

            min-height: 100vh;

        }


        /* =================================================
           HEADER
        ================================================= */

        .page-header {

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 20px;

            margin-bottom: 25px;

        }


        .page-title {

            display: flex;

            align-items: center;

            gap: 12px;

        }


        .page-title-icon {

            width: 48px;

            height: 48px;

            border-radius: 12px;

            background: #e8f5e9;

            color: #198754;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 22px;

        }


        .page-title h2 {

            margin: 0;

            font-size: 26px;

            font-weight: 700;

            color: #263238;

        }


        .page-title p {

            margin: 4px 0 0;

            color: #6c757d;

            font-size: 14px;

        }


        /* =================================================
           BACK BUTTON
        ================================================= */

        .back-button {

            display: inline-flex;

            align-items: center;

            gap: 7px;

            padding: 10px 17px;

            border-radius: 9px;

            background: #ffffff;

            border: 1px solid #dee2e6;

            color: #495057;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            transition: 0.2s ease;

        }


        .back-button:hover {

            background: #f1f3f5;

            color: #198754;

        }


        /* =================================================
           FILTER CARD
        ================================================= */

        .filter-card {

            background: #ffffff;

            border: 1px solid #e5e9ec;

            border-radius: 16px;

            box-shadow:
                0 4px 15px rgba(0, 0, 0, 0.05);

            padding: 22px 24px;

            margin-bottom: 20px;

        }


        .filter-title {

            display: flex;

            align-items: center;

            gap: 8px;

            margin-bottom: 18px;

            font-size: 16px;

            font-weight: 700;

            color: #263238;

        }


        .filter-title i {

            color: #198754;

            font-size: 18px;

        }


        .filter-label {

            display: block;

            margin-bottom: 7px;

            font-size: 13px;

            font-weight: 600;

            color: #495057;

        }


        .filter-input,
        .filter-select {

            width: 100%;

            min-height: 42px;

            padding: 9px 12px;

            border: 1px solid #ced4da;

            border-radius: 8px;

            background: #ffffff;

            color: #343a40;

            font-size: 14px;

            outline: none;

            transition: 0.2s ease;

        }


        .filter-input:focus,
        .filter-select:focus {

            border-color: #198754;

            box-shadow:
                0 0 0 3px rgba(25, 135, 84, 0.10);

        }


        .filter-buttons {

            display: flex;

            gap: 8px;

            align-items: end;

        }


        .btn-search {

            min-height: 42px;

            padding: 9px 18px;

            border: none;

            border-radius: 8px;

            background: #198754;

            color: #ffffff;

            font-size: 14px;

            font-weight: 600;

            cursor: pointer;

            transition: 0.2s ease;

        }


        .btn-search:hover {

            background: #157347;

        }


        .btn-reset {

            min-height: 42px;

            padding: 9px 16px;

            border-radius: 8px;

            background: #ffffff;

            border: 1px solid #ced4da;

            color: #495057;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            display: inline-flex;

            align-items: center;

            justify-content: center;

            transition: 0.2s ease;

        }


        .btn-reset:hover {

            background: #f1f3f5;

            color: #198754;

        }

        .btn-print-report {

            min-height: 42px;

            padding: 9px 18px;

            border-radius: 8px;

            background: #0d9488;

            border: 1px solid #0f766e;

            color: #ffffff;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            transition: 0.2s ease;

            cursor: pointer;

        }

        .btn-print-report:hover {

            background: #0f766e;

            color: #ffffff;

            box-shadow: 0 4px 10px rgba(13, 148, 136, 0.25);

        }


        /* =================================================
           TABLE CARD
        ================================================= */

        .table-card {

            background: #ffffff;

            border: 1px solid #e5e9ec;

            border-radius: 16px;

            box-shadow:
                0 4px 15px rgba(0, 0, 0, 0.05);

            overflow: hidden;

        }


        /* =================================================
           TABLE HEADER
        ================================================= */

        .table-card-header {

            padding: 20px 24px;

            border-bottom: 1px solid #e9ecef;

            display: flex;

            align-items: center;

            justify-content: space-between;

        }


        .table-card-header h3 {

            margin: 0;

            font-size: 18px;

            font-weight: 700;

            color: #263238;

        }


        .record-count {

            padding: 6px 12px;

            border-radius: 20px;

            background: #e8f5e9;

            color: #198754;

            font-size: 13px;

            font-weight: 600;

        }


        /* =================================================
           TABLE
        ================================================= */

        .table-responsive {

            width: 100%;

            overflow-x: auto;

        }


        .application-table {

            width: 100%;

            margin: 0;

            border-collapse: collapse;

        }


        .application-table thead th {

            background: #f8f9fa;

            color: #495057;

            font-size: 13px;

            font-weight: 700;

            padding: 15px 20px;

            border-bottom: 1px solid #dee2e6;

            white-space: nowrap;

        }


        .application-table tbody td {

            padding: 17px 20px;

            font-size: 14px;

            color: #343a40;

            border-bottom: 1px solid #edf0f2;

            vertical-align: middle;

        }


        .application-table tbody tr:last-child td {

            border-bottom: none;

        }


        .application-table tbody tr:hover {

            background: #fafdfb;

        }


        /* =================================================
           EMAIL
        ================================================= */

        .email-text {

            color: #343a40;

            font-weight: 500;

        }


        /* =================================================
           LOCATION
        ================================================= */

        .location-text {

            display: inline-flex;

            align-items: center;

            gap: 7px;

        }


        .location-text i {

            color: #198754;

        }


        /* =================================================
           CATEGORY
        ================================================= */

        .category-text {

            font-weight: 500;

        }


        /* =================================================
           DATE
        ================================================= */

        .date-text {

            color: #6c757d;

            white-space: nowrap;

        }


        /* =================================================
           EMPTY
        ================================================= */

        .empty-state {

            padding: 60px 20px;

            text-align: center;

        }


        .empty-icon {

            width: 65px;

            height: 65px;

            margin: 0 auto 18px;

            border-radius: 50%;

            background: #f1f3f5;

            color: #868e96;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 28px;

        }


        .empty-state h4 {

            margin: 0 0 7px;

            font-size: 18px;

            font-weight: 700;

            color: #495057;

        }


        .empty-state p {

            margin: 0;

            font-size: 14px;

            color: #868e96;

        }


        /* =================================================
           MOBILE
        ================================================= */

        @media (max-width: 768px) {

            .main-content {

                padding: 25px 18px;

            }


            .page-header {

                align-items: flex-start;

                flex-direction: column;

            }


            .back-button {

                width: 100%;

                justify-content: center;

            }


            .page-title h2 {

                font-size: 23px;

            }


            .filter-card {

                padding: 18px;

            }


            .filter-buttons {

                width: 100%;

            }


            .btn-search,
            .btn-reset {

                flex: 1;

            }


            .table-card-header {

                padding: 17px;

            }


            .application-table thead th,
            .application-table tbody td {

                padding: 13px 15px;

            }

        }

        .table-scroll {
            max-height: 430px;
            overflow-y: auto;
            overflow-x: auto;
            border-radius: 12px;
        }

        .table-scroll table {
            margin-bottom: 0;
        }

        .table-scroll thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #f8f9fa;
        }

/* =========================================
   LAPORAN LOKASI BAZAR RAMADAN
========================================= */

    .lokasi-report {
        width: 100%;
        color: #263b3a;
    }

    /* =================================================
           HEADER
        ================================================= */

    .page-header {

        display: flex;

        align-items: center;

        justify-content: space-between;

        gap: 20px;

        margin-bottom: 25px;

    }


    .page-title {

        display: flex;

        align-items: center;

        gap: 12px;

    }


    .page-title-icon {

        width: 48px;

        height: 48px;

        border-radius: 12px;

        background: #fff8e1;

        color: #d39e00;

        display: flex;

        align-items: center;

        justify-content: center;

        font-size: 22px;

    }


    .page-title h2 {

        margin: 0;

        font-size: 26px;

        font-weight: 700;

        color: #263238;

    }


    .page-title p {

        margin: 4px 0 0;

        color: #6c757d;

        font-size: 14px;

    }


    /* =================================================
           BACK BUTTON
        ================================================= */

    .back-button {

        display: inline-flex;

        align-items: center;

        gap: 7px;

        padding: 10px 17px;

        border-radius: 9px;

        background: #ffffff;

        border: 1px solid #dee2e6;

        color: #495057;

        text-decoration: none;

        font-size: 14px;

        font-weight: 600;

        transition: 0.2s ease;

    }


    .back-button:hover {

        background: #f1f3f5;

        color: #198754;

    }

    .lokasi-report .year-filter {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .lokasi-report .year-filter label {
        font-size: 13px;
        font-weight: 600;
        margin: 0;
    }

    .lokasi-report .year-filter select {
        min-width: 120px;
        padding: 9px 12px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        background: #fff;
        color: #263b3a;
    }

    .lokasi-report .filter-button {
        border: 0;
        border-radius: 8px;
        padding: 10px 15px;
        background: #24796b;
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }

    .lokasi-report .filter-button:hover {
        background: #1b6257;
    }

    .lokasi-report .summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .lokasi-report .summary-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
    }

    .lokasi-report .summary-label {
        margin-bottom: 10px;
        color: #6b7280;
        font-size: 13px;
        font-weight: 600;
    }

    .lokasi-report .summary-number {
        font-size: 30px;
        font-weight: 800;
        line-height: 1.2;
        color: #263b3a;
    }

    .lokasi-report .summary-note {
        margin-top: 8px;
        color: #6b7280;
        font-size: 12px;
    }

    .lokasi-report .report-table-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
    }

    .lokasi-report .table-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 18px 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    .lokasi-report .table-heading h3 {
        margin: 0;
        font-size: 17px;
        font-weight: 700;
        color: #263b3a;
    }

    .lokasi-report .table-responsive {
        width: 100%;
        overflow-x: auto;
    }

    .lokasi-report table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }

    .lokasi-report thead th {
        background: #f3f7f6;
        color: #374e4a;
        padding: 14px 16px;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        white-space: nowrap;
        border-bottom: 1px solid #e5e7eb;
    }

    .lokasi-report tbody td {
        padding: 15px 16px;
        font-size: 14px;
        border-bottom: 1px solid #edf0ef;
        vertical-align: middle;
    }

    .lokasi-report tbody tr:last-child td {
        border-bottom: 0;
    }

    .lokasi-report tbody tr:hover {
        background: #fafcfb;
    }

    .lokasi-report .number-cell {
        text-align: center;
        font-weight: 700;
        white-space: nowrap;
    }

    .lokasi-report .location-name {
        min-width: 180px;
        font-weight: 600;
    }

    .lokasi-report .empty-value {
        color: #16803d;
    }

    .lokasi-report .negative-value {
        color: #dc2626;
    }

    .lokasi-report .total-row td {
        background: #f3f7f6;
        font-weight: 800;
        border-top: 2px solid #d1dfdb;
    }

    .lokasi-report .empty-state {
        padding: 35px 20px;
        text-align: center;
        color: #6b7280;
    }

    .lokasi-report .report-footer {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 14px;
        color: #6b7280;
        font-size: 12px;
    }

    .lokasi-report .report-alert {
        padding: 15px;
        margin-bottom: 20px;
        border: 1px solid #fecaca;
        border-radius: 8px;
        background: #fef2f2;
        color: #991b1b;
    }


    @media (max-width: 768px) {
        .lokasi-report .summary-grid {
            grid-template-columns: 1fr;
        }

        .lokasi-report .report-title {
            font-size: 21px;
        }

        .lokasi-report .summary-card {
            padding: 16px;
        }
    }

    /* =========================================================
       CSS KHAS: SENARAI KESELURUHAN (OVERALL)
    ========================================================== */
    .overall-report-container {
        padding: 0;
        background: transparent;
        animation: fadeInOverall 0.25s ease-in-out;
    }

    @keyframes fadeInOverall {
        from { opacity: 0; transform: translateY(6px); }
        to { opacity: 1; transform: translateY(0); }
    }

    /* Header Card */
    .overall-header-card {
        background: #ffffff;
        border-radius: 14px;
        padding: 22px 26px;
        margin-bottom: 22px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }

    .overall-header-left {
        display: flex;
        align-items: center;
        gap: 16px;
    }

    .overall-icon-box {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        background: #eef7f4;
        color: #0b6644;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }

    .overall-title {
        font-size: 20px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 4px;
        letter-spacing: -0.3px;
    }

    .overall-subtitle {
        font-size: 13px;
        color: #64748b;
        margin: 0;
        line-height: 1.4;
    }

    .overall-header-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .overall-badge-location {
        display: inline-flex;
        align-items: center;
        padding: 6px 14px;
        border-radius: 9999px;
        background: #f1f5f9;
        color: #1e293b;
        font-size: 13px;
        font-weight: 600;
        border: 1px solid #e2e8f0;
    }

    .overall-badge-year {
        display: inline-flex;
        align-items: center;
        padding: 6px 14px;
        border-radius: 9999px;
        background: #eef7f4;
        color: #0b6644;
        font-size: 13px;
        font-weight: 600;
        border: 1px solid #cce5dc;
    }

    /* Filter Card */
    .overall-filter-card {
        background: #ffffff;
        border-radius: 14px;
        padding: 20px 24px;
        margin-bottom: 22px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
    }

    .overall-filter-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }

    .overall-filter-title {
        font-size: 14px;
        font-weight: 700;
        color: #1e293b;
        display: flex;
        align-items: center;
        gap: 8px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
    }

    .overall-filter-hint {
        font-size: 12.5px;
        color: #94a3b8;
    }

    .overall-filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
        gap: 14px;
        align-items: flex-end;
    }

    .overall-filter-group label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        margin-bottom: 6px;
    }

    .overall-form-select,
    .overall-form-input {
        width: 100%;
        padding: 9px 13px;
        font-size: 13.5px;
        font-weight: 500;
        color: #1e293b;
        background-color: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 9px;
        outline: none;
        transition: all 0.2s ease;
    }

    .overall-form-select:focus,
    .overall-form-input:focus {
        background-color: #ffffff;
        border-color: #198754;
        box-shadow: 0 0 0 3px rgba(25, 135, 84, 0.15);
    }

    .overall-filter-buttons {
        display: inline-flex;
        gap: 8px;
        align-items: center;
        flex-wrap: nowrap;
    }

    .btn-overall-filter {
        padding: 7px 16px;
        height: 38px;
        background: #198754;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        white-space: nowrap;
        box-shadow: 0 1px 3px rgba(25, 135, 84, 0.2);
    }

    .btn-overall-filter:hover {
        background: #157347;
        color: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(25, 135, 84, 0.25);
    }

    .btn-overall-reset {
        padding: 7px 14px;
        height: 38px;
        background: #ffffff;
        color: #475569;
        border: 1.5px solid #e2e8f0;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        white-space: nowrap;
    }

    .btn-overall-reset:hover {
        background: #f8fafc;
        color: #1e293b;
        border-color: #cbd5e1;
    }

    /* Stat Cards Grid */
    .overall-stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 14px;
        margin-bottom: 22px;
    }

    .overall-stat-card {
        background: #ffffff;
        border-radius: 13px;
        padding: 16px 18px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        display: flex;
        align-items: center;
        gap: 14px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .overall-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.05);
    }

    .stat-icon-wrapper {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .stat-content {
        flex: 1;
        min-width: 0;
    }

    .stat-val {
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
    }

    .stat-label {
        font-size: 12.5px;
        font-weight: 700;
        color: #475569;
        margin-top: 3px;
    }

    .stat-sub {
        font-size: 11px;
        color: #94a3b8;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .overall-stat-card.card-total { border-left: 4px solid #475569; }
    .overall-stat-card.card-lulus { border-left: 4px solid #10b981; }
    .overall-stat-card.card-menunggu { border-left: 4px solid #f59e0b; }
    .overall-stat-card.card-kemaskini { border-left: 4px solid #0284c7; }
    .overall-stat-card.card-tolak { border-left: 4px solid #ef4444; }

    /* Table Card */
    .overall-table-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
        overflow: hidden;
    }

    .overall-table-header {
        padding: 18px 24px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        background: #fafbfc;
    }

    .overall-table-title {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
    }

    .overall-count-pill {
        padding: 4px 11px;
        border-radius: 9999px;
        background: #eef7f4;
        color: #0b6644;
        font-size: 12px;
        font-weight: 700;
        border: 1px solid #cce5dc;
    }

    .btn-overall-print {
        padding: 8px 16px;
        border-radius: 8px;
        background: #ffffff;
        color: #0b6644;
        border: 1.5px solid #0b6644;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        transition: all 0.2s ease;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
    }

    .btn-overall-print:hover {
        background: #0b6644;
        color: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(11, 102, 68, 0.2);
    }

    .overall-table-wrapper {
        overflow-x: auto;
    }

    .overall-custom-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .overall-custom-table thead th {
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        padding: 14px 18px;
        border-bottom: 1.5px solid #e2e8f0;
        white-space: nowrap;
    }

    .overall-custom-table tbody td {
        padding: 16px 18px;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        font-size: 13.5px;
    }

    .overall-custom-table tbody tr:hover td {
        background-color: #fafbfc;
    }

    .overall-custom-table tbody tr:last-child td {
        border-bottom: none;
    }

    .cell-rank {
        text-align: center;
    }

    .rank-number {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
    }

    .applicant-name {
        font-weight: 700;
        color: #0f172a;
        font-size: 14px;
        margin-bottom: 2px;
    }

    .applicant-email, .applicant-phone {
        font-size: 12px;
        color: #64748b;
    }

    .ic-tag {
        display: inline-flex;
        align-items: center;
        padding: 4px 9px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 7px;
        font-size: 12px;
        color: #1e293b;
        font-weight: 600;
    }

    .location-name {
        font-weight: 600;
        color: #1e293b;
        font-size: 13px;
        margin-bottom: 4px;
    }

    .petak-pill {
        display: inline-block;
        padding: 3px 8px;
        background: #eef7f4;
        color: #0b6644;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        border: 1px solid #cce5dc;
    }

    .category-name {
        font-size: 13px;
        font-weight: 500;
        color: #334155;
    }

    .time-stamp {
        font-size: 12px;
        color: #475569;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 2px;
        line-height: 1.35;
        white-space: nowrap;
    }

    .overall-status-pill {
        display: inline-flex;
        align-items: center;
        padding: 5px 12px;
        border-radius: 9999px;
        font-size: 11.5px;
        font-weight: 700;
        white-space: nowrap;
    }

    .status-lulus {
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .status-menunggu {
        background: #fffbeb;
        color: #92400e;
        border: 1px solid #fde68a;
    }

    .status-kemaskini {
        background: #f0f9ff;
        color: #075985;
        border: 1px solid #bae6fd;
    }

    .status-tolak {
        background: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }

    .status-default {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #e2e8f0;
    }

    .btn-view-app {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 12px;
        background: #f8fafc;
        color: #0b6644;
        border: 1px solid #cbd5e1;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .btn-view-app:hover {
        background: #0b6644;
        color: #ffffff;
        border-color: #0b6644;
        box-shadow: 0 2px 6px rgba(11, 102, 68, 0.2);
    }

    .overall-empty-state {
        text-align: center;
        padding: 50px 20px;
    }

    .empty-icon-circle {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #94a3b8;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 28px;
        margin-bottom: 14px;
    }

    .overall-empty-state h4 {
        font-size: 16px;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 4px;
    }

    .overall-empty-state p {
        font-size: 13px;
        color: #64748b;
        margin: 0;
    }

    @media (max-width: 768px) {
        .overall-header-card {
            flex-direction: column;
            align-items: flex-start;
        }
        .overall-filter-grid {
            grid-template-columns: 1fr;
        }
        .overall-stats-grid {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 480px) {
        .overall-stats-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="report-module-container">

    <!-- TAB NAVIGATION -->
    <div class="report-nav-wrapper" style="flex-wrap: wrap;">
        <a href="dashboard.php?page=laporan&tab=overall" class="report-nav-link <?= $tab === 'overall' ? 'active' : '' ?>">
            <i class="bi bi-card-checklist"></i>
            <span>Senarai Keseluruhan</span>
        </a>
        <a href="dashboard.php?page=laporan&tab=lokasi" class="report-nav-link <?= $tab === 'lokasi' ? 'active' : '' ?>">
            <i class="bi bi-geo-alt"></i>
            <span>Lokasi &amp; Kekosongan Petak</span>
        </a>
    </div>


    <!-- =========================================================
         TAB 2: SENARAI KESELURUHAN (OVERALL) MENGIKUT TEMPAT
    ========================================================== -->
    <?php if ($tab === 'overall'): ?>
    <div class="overall-report-container">
        <!-- Page Header Card -->
        <div class="overall-header-card">
            <div class="overall-header-left">
                <div class="overall-icon-box">
                    <i class="bi bi-card-checklist"></i>
                </div>
                <div>
                    <h2 class="overall-title">Senarai Keseluruhan Pemohon Mengikut Tempat</h2>
                    <p class="overall-subtitle">Rekod lengkap permohonan mengikut lokasi bazar, status kelulusan, kategori jualan dan susunan masa pendaftaran rasmi.</p>
                </div>
            </div>
            <div class="overall-header-right">
                <span class="overall-badge-location">
                    <i class="bi bi-geo-alt-fill text-danger me-1"></i> <?= htmlspecialchars($namaLokasiOverall ?: 'Semua Lokasi') ?>
                </span>
                <?php if (!empty($selectedPetakOverall)): ?>
                    <span class="overall-badge-location" style="background: #eef2ff; color: #4338ca; border-color: #c7d2fe;">
                        <i class="bi bi-shop me-1"></i> <?= htmlspecialchars($selectedPetakOverall) ?>
                    </span>
                <?php endif; ?>
                <?php if (!empty($selectedKategoriOverall)): ?>
                    <span class="overall-badge-location" style="background: #fef3c7; color: #b45309; border-color: #fde68a;">
                        <i class="bi bi-tag-fill me-1"></i> <?= htmlspecialchars($selectedKategoriOverall) ?>
                    </span>
                <?php endif; ?>
                <span class="overall-badge-year">
                    <i class="bi bi-calendar3 me-1"></i> Tahun <?= htmlspecialchars($selectedTahunOverall) ?>
                </span>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="overall-filter-card">
            <div class="overall-filter-header">
                <div class="overall-filter-title">
                    <i class="bi bi-funnel-fill text-success"></i>
                    <span>Penapis Senarai Rekod</span>
                </div>
                <div class="overall-filter-hint">Pilih tahun, tempat, dan status untuk memaparkan senarai berkaitan</div>
            </div>
            <form method="GET" action="dashboard.php" class="overall-filter-form">
                <input type="hidden" name="page" value="laporan">
                <input type="hidden" name="tab" value="overall">

                <div class="overall-filter-grid">
                    <!-- Tahun -->
                    <div class="overall-filter-group">
                        <label for="tahun_o"><i class="bi bi-calendar3"></i> Tahun Bazar</label>
                        <select id="tahun_o" name="tahun" class="overall-form-select" onchange="this.form.submit()">
                            <?php foreach ($yearsOverall as $y): ?>
                                <option value="<?= $y ?>" <?= $selectedTahunOverall == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- No. Kad Pengenalan -->
                    <div class="overall-filter-group">
                        <label for="no_ic_o"><i class="bi bi-card-text"></i> No. Kad Pengenalan</label>
                        <input type="text" id="no_ic_o" name="no_ic" class="overall-form-input" value="<?= htmlspecialchars($selectedIcOverall) ?>" placeholder="Cari No. KP...">
                    </div>

                    <!-- Lokasi / Tempat -->
                    <div class="overall-filter-group">
                        <label for="lokasi_id_o"><i class="bi bi-geo-alt"></i> Tempat / Lokasi Bazar</label>
                        <select id="lokasi_id_o" name="lokasi_id" class="overall-form-select" onchange="this.form.submit()">
                            <option value="0" <?= $selectedLokasiIdOverall === 0 ? 'selected' : '' ?>>Semua Lokasi</option>
                            <?php foreach ($lokasiListOverall as $lok): ?>
                                <option value="<?= (int)$lok['id'] ?>" <?= $selectedLokasiIdOverall == (int)$lok['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($lok['nama_lokasi']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Jenis Petak -->
                    <div class="overall-filter-group">
                        <label for="jenis_petak_o"><i class="bi bi-shop"></i> Jenis Petak</label>
                        <select id="jenis_petak_o" name="jenis_petak" class="overall-form-select" onchange="this.form.submit()">
                            <option value="" <?= $selectedPetakOverall === '' ? 'selected' : '' ?>>Semua Petak</option>
                            <?php foreach ($jenisPetakListOverall as $jp): ?>
                                <option value="<?= htmlspecialchars($jp) ?>" <?= $selectedPetakOverall === $jp ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($jp) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Kategori Jualan -->
                    <div class="overall-filter-group">
                        <label for="kategori_o"><i class="bi bi-tag-fill"></i> Kategori Jualan</label>
                        <select id="kategori_o" name="kategori" class="overall-form-select" onchange="this.form.submit()">
                            <option value="" <?= $selectedKategoriOverall === '' ? 'selected' : '' ?>>Semua Kategori</option>
                            <?php foreach ($kategoriListOverall as $kat): ?>
                                <option value="<?= htmlspecialchars($kat) ?>" <?= $selectedKategoriOverall === $kat ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($kat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Paparan Kelayakan -->
                    <div class="overall-filter-group">
                        <label for="status_o"><i class="bi bi-check2-circle"></i> Paparan Kelayakan</label>
                        <select id="status_o" name="status" class="overall-form-select" onchange="this.form.submit()">
                            <option value="" <?= ($selectedStatusOverall === '' || $stOvLower === 'semua' || $stOvLower === 'overall') ? 'selected' : '' ?>>Semua (Keseluruhan)</option>
                            <option value="lulus" <?= ($stOvLower === 'lulus' || $stOvLower === 'diluluskan' || $stOvLower === 'layak') ? 'selected' : '' ?>>Lulus</option>
                            <option value="simpanan" <?= ($stOvLower === 'simpanan' || $stOvLower === 'tidak_layak') ? 'selected' : '' ?>>Simpanan</option>
                            <option value="jualan_semula" <?= ($stOvLower === 'jualan_semula') ? 'selected' : '' ?>>Jualan Semula</option>
                            <option value="Ditolak" <?= ($stOvLower === 'ditolak' || $stOvLower === 'tolak' || $stOvLower === 'tidak diluluskan') ? 'selected' : '' ?>>Ditolak</option>
                        </select>
                    </div>

                    <!-- Butang Tindakan -->
                    <div class="overall-filter-buttons">
                        <button type="submit" class="btn-overall-filter">
                            <i class="bi bi-funnel"></i> Tapis Rekod
                        </button>
                        <a href="dashboard.php?page=laporan&tab=overall" class="btn-overall-reset" title="Set Semula Tapisan">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Statistik Ringkasan Tempat -->
        <div class="overall-stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));">
            <div class="overall-stat-card">
                <div class="stat-icon-wrapper" style="background:#eef2ff; color:#4338ca;">
                    <i class="bi bi-grid-3x3-gap-fill"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-val" style="color:#4338ca;"><?= $overallStats['kuota_tapak'] ?></div>
                    <div class="stat-label">Kuota Tapak</div>
                    <div class="stat-sub">Jumlah petak tersedia di lokasi ini</div>
                </div>
            </div>

            <div class="overall-stat-card card-total">
                <div class="stat-icon-wrapper" style="background:#f1f5f9; color:#475569;">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-val"><?= $overallStats['total_all'] ?></div>
                    <div class="stat-label">Jumlah Pemohon</div>
                    <div class="stat-sub">Keseluruhan pemohon lokasi ini</div>
                </div>
            </div>

            <div class="overall-stat-card card-lulus">
                <div class="stat-icon-wrapper" style="background:#ecfdf5; color:#059669;">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-val" style="color:#059669;"><?= $overallStats['total_layak'] ?></div>
                    <div class="stat-label">Lulus (Layak Tapak)</div>
                    <div class="stat-sub">Lulus &amp; dalam had kuota (ikut awal hantar)</div>
                </div>
            </div>

            <div class="overall-stat-card">
                <div class="stat-icon-wrapper" style="background:#fef3c7; color:#b45309;">
                    <i class="bi bi-person-lines-fill"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-val" style="color:#b45309;"><?= $overallStats['total_simpanan'] ?></div>
                    <div class="stat-label">Simpanan</div>
                    <div class="stat-sub">Lulus tetapi di luar had kuota tapak</div>
                </div>
            </div>

            <div class="overall-stat-card card-tolak">
                <div class="stat-icon-wrapper" style="background:#fef2f2; color:#dc2626;">
                    <i class="bi bi-x-circle-fill"></i>
                </div>
                <div class="stat-content">
                    <div class="stat-val" style="color:#dc2626;"><?= $overallStats['total_tolak'] ?></div>
                    <div class="stat-label">Ditolak</div>
                    <div class="stat-sub">Permohonan yang tidak diluluskan</div>
                </div>
            </div>
        </div>

        <!-- Table Card -->
        <div class="overall-table-card">
            <div class="overall-table-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="overall-table-title">
                        <i class="bi bi-table text-success me-1"></i> Senarai Rekod Permohonan
                    </div>
                    <?php if ($stOvLower === 'lulus' || $stOvLower === 'diluluskan' || $stOvLower === 'layak'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Lulus</span>
                    <?php elseif ($isSimpananView): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Simpanan</span>
                    <?php elseif ($stOvLower === 'ditolak' || $stOvLower === 'tolak' || $stOvLower === 'tidak diluluskan'): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Ditolak</span>
                    <?php endif; ?>
                    <span class="overall-count-pill"><?= count($overallApplicants) ?> Rekod</span>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <?php
                    $printStatusOverall = 'overall';
                    $printBtnLabel = 'Cetak Senarai Keseluruhan';
                    if ($stOvLower === 'jualan_semula') {
                        $printStatusOverall = 'jualan_semula';
                        $printBtnLabel = 'Cetak Senarai Jualan Semula';
                    } elseif ($stOvLower === 'lulus' || $stOvLower === 'diluluskan' || $stOvLower === 'layak') {
                        $printStatusOverall = 'lulus';
                        $printBtnLabel = 'Cetak Senarai Lulus';
                    } elseif ($isSimpananView) {
                        $printStatusOverall = 'simpanan';
                        $printBtnLabel = 'Cetak Senarai Simpanan';
                    } elseif ($stOvLower === 'ditolak' || $stOvLower === 'tolak' || $stOvLower === 'tidak diluluskan') {
                        $printStatusOverall = 'Ditolak';
                        $printBtnLabel = 'Cetak Senarai Ditolak';
                    }
                    ?>
                    <a href="<?= $printPrefixLaporan ?>cetak_rekod_permohonan.php?lokasi=<?= urlencode($namaLokasiOverall) ?>&tahun=<?= $selectedTahunOverall ?>&status=<?= urlencode($printStatusOverall) ?><?= !empty($selectedPetakOverall) ? '&jenis_petak=' . urlencode($selectedPetakOverall) : '' ?><?= !empty($selectedKategoriOverall) ? '&kategori=' . urlencode($selectedKategoriOverall) : '' ?><?= !empty($selectedIcOverall) ? '&no_ic=' . urlencode($selectedIcOverall) : '' ?>" target="_blank" class="btn-overall-print">
                        <i class="bi bi-printer"></i> <?= htmlspecialchars($printBtnLabel) ?>
                    </a>
                </div>
            </div>

            <?php if (!empty($overallApplicants)): ?>
                <div class="overall-table-wrapper">
                    <table class="overall-custom-table">
                        <thead>
                            <tr>
                                <th style="width: 60px; text-align: center;"><?= $isSimpananView ? 'Giliran' : 'Bil.' ?></th>
                                <th>Maklumat Pemohon</th>
                                <th>No. Kad Pengenalan</th>
                                <th>Tempat &amp; Pilihan Petak</th>
                                <th>Kategori Jualan</th>
                                <th>Tarikh &amp; Masa (24J)</th>
                                <th>Tarikh &amp; Masa Pengesahan Staff</th>
                                <th style="text-align: center;">Status Semakan</th>
                                <th style="text-align: center;">Kelayakan Tapak</th>
                                <?php if (!$isSimpananView): ?>
                                    <th style="text-align: center;">Kehadiran</th>
                                    <th style="text-align: center;">No. Resit Pelbagai</th>
                                    <th style="text-align: center;">No. Undi Petak</th>
                                <?php endif; ?>
                                <th style="width: 90px; text-align: center;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $bilO = $overallOffset + 1; foreach ($overallApplicantsPage as $row): ?>
                                <?php
                                $qInfoO = $row['_quota'] ?? ['is_layak' => false, 'is_simpanan' => false, 'simpanan_rank' => null, 'label' => 'Tidak Layak', 'sebab' => '-'];
                                $ts = !empty($row['created_at']) ? strtotime($row['created_at']) : 0;
                                $time24 = $ts ? date('d/m/Y H:i:s', $ts) : '-';
                                $st = $row['status'] ?? '-';
                                
                                $statusBadgeClass = 'status-default';
                                $statusIcon = 'bi-circle';
                                $statusLabel = $st;
                                if ($st === 'Diluluskan') {
                                    $statusBadgeClass = 'status-lulus';
                                    $statusIcon = 'bi-check-circle-fill';
                                    $statusLabel = 'Lulus';
                                } elseif ($st === 'Disemak') {
                                    $statusBadgeClass = 'status-menunggu';
                                    $statusIcon = 'bi-check2-all';
                                    $statusLabel = 'Disemak';
                                } elseif ($st === 'Menunggu Semakan') {
                                    $statusBadgeClass = 'status-menunggu';
                                    $statusIcon = 'bi-clock-fill';
                                } elseif ($st === 'Perlu Kemaskini' || $st === 'Kemaskini') {
                                    $statusBadgeClass = 'status-kemaskini';
                                    $statusIcon = 'bi-exclamation-circle-fill';
                                } elseif ($st === 'Ditolak') {
                                    $statusBadgeClass = 'status-tolak';
                                    $statusIcon = 'bi-x-circle-fill';
                                    $statusLabel = 'Ditolak';
                                }
                                ?>
                                <tr style="<?= empty($qInfoO['is_layak']) && empty($qInfoO['is_simpanan']) ? 'background: #fffafb;' : '' ?>">
                                    <td class="cell-rank">
                                        <?php if ($isSimpananView): ?>
                                            <span class="rank-number" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a;">#<?= (int)($qInfoO['simpanan_rank'] ?? $bilO) ?></span>
                                            <?php $bilO++; ?>
                                        <?php else: ?>
                                            <span class="rank-number"><?= $bilO++ ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="applicant-name">
                                            <?= htmlspecialchars($row['nama_penuh'] ?? '-') ?>
                                            <?php if (!empty($row['_is_jualan_semula'])): ?>
                                                <span class="badge ms-1" style="background:#ede9fe; color:#6d28d9; border:1px solid #c4b5fd; font-size:10px; font-weight:700; vertical-align:middle;" title="<?= !empty($row['_asal_jualan_semula']) ? ('Ganti petak asal: ' . htmlspecialchars($row['_asal_jualan_semula']['no_rujukan'] . ' - ' . $row['_asal_jualan_semula']['nama_asal'])) : 'Peniaga Petak Dijual Semula' ?>">
                                                    <i class="bi bi-shop-window me-1"></i>Jualan Semula
                                                </span>
                                            <?php elseif (($row['status_jual_semula'] ?? '') === 'Telah Dijual Semula'): ?>
                                                <span class="badge ms-1" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; font-size:10px; font-weight:600; vertical-align:middle;">
                                                    Petak Dijual Semula
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small fw-bold font-monospace" style="color:#0f766e; font-size:11px;"><?= htmlspecialchars(formatNoRujukan($row)) ?></div>
                                        <?php if (!$isSimpananView): ?>
                                            <div class="applicant-email"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($row['gmail'] ?? '-') ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($row['no_telefon'])): ?>
                                            <div class="applicant-phone"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($row['no_telefon']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="ic-tag font-monospace">
                                            <?= htmlspecialchars($row['no_kp'] ?? '-') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="location-name"><?= htmlspecialchars($row['lokasi_bazar'] ?? $namaLokasiOverall) ?></div>
                                        <span class="petak-pill"><?= htmlspecialchars($row['pilihan_petak'] ?? '1 Petak') ?></span>
                                    </td>
                                    <td>
                                        <div class="category-name"><?= htmlspecialchars($row['kategori_jualan'] ?? '-') ?></div>
                                        <?php if (!empty($row['jenis_kategori_jualan'])): ?>
                                            <small class="text-muted" style="font-size: 11px;"><?= htmlspecialchars($row['jenis_kategori_jualan']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ts): ?>
                                            <div class="time-stamp font-monospace">
                                                <div class="fw-bold text-dark" style="font-size: 12.5px;"><?= date('d/m/Y', $ts) ?></div>
                                                <div class="text-muted" style="font-size: 11px;"><i class="bi bi-clock me-1 text-primary"></i><?= date('H:i:s', $ts) ?></div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $tsSemak = (!empty($row['tarikh_semakan']) && $row['tarikh_semakan'] !== '0000-00-00' && $row['tarikh_semakan'] !== '0000-00-00 00:00:00') ? strtotime($row['tarikh_semakan']) : 0;
                                        if ($tsSemak): ?>
                                            <div class="time-stamp font-monospace">
                                                <div class="fw-bold text-dark" style="font-size: 12.5px;"><?= date('d/m/Y', $tsSemak) ?></div>
                                                <div style="color: #059669; font-size: 11px;"><i class="bi bi-clock me-1"></i><?= date('H:i:s', $tsSemak) ?></div>
                                                <?php if (!empty($row['disemak_oleh'])): ?>
                                                    <div class="text-secondary" style="font-size: 10.5px; margin-top: 3px; display: inline-flex; align-items: center; gap: 3px;">
                                                        <i class="bi bi-person-badge text-muted"></i><?= htmlspecialchars($row['disemak_oleh']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="overall-status-pill <?= $statusBadgeClass ?>">
                                            <i class="bi <?= $statusIcon ?> me-1"></i><?= htmlspecialchars($statusLabel) ?>
                                        </span>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if (!empty($qInfoO['is_layak'])): ?>
                                            <span class="overall-status-pill status-lulus">
                                                <i class="bi bi-award-fill me-1"></i><?= htmlspecialchars($qInfoO['label'] ?? 'Lulus') ?>
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 3px;">
                                                <?= htmlspecialchars($qInfoO['sebab'] ?? '') ?>
                                            </div>
                                        <?php elseif (!empty($qInfoO['is_simpanan'])): ?>
                                            <span class="overall-status-pill" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a;">
                                                <i class="bi bi-hourglass-split me-1"></i>Simpanan
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 3px;">
                                                <?= htmlspecialchars($qInfoO['sebab'] ?? 'Lulus - Luar Kuota') ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="overall-status-pill status-tolak">
                                                <i class="bi bi-x-octagon-fill me-1"></i>Tidak Layak
                                            </span>
                                            <div class="text-muted" style="font-size: 10.5px; margin-top: 3px;">
                                                <?= htmlspecialchars($qInfoO['sebab'] ?? '') ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (!$isSimpananView): ?>
                                        <?php
                                        $kStatusRow = trim((string)($row['status_kehadiran_undi'] ?? 'Belum Disahkan'));
                                        $noResitRow = trim((string)($row['no_resit_pelbagai'] ?? ''));
                                        $noUndiRow = trim((string)($row['no_undi'] ?? ''));
                                        $isHadirRow = ($kStatusRow === 'Hadir' || $noUndiRow !== '');
                                        $isSoldRow = (($row['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');
                                        ?>
                                        <td style="text-align: center;">
                                            <?php if ($kStatusRow === 'Tidak Hadir'): ?>
                                                <span class="overall-status-pill status-tolak">
                                                    <i class="bi bi-person-x-fill me-1"></i>Tidak Hadir
                                                </span>
                                                <div style="font-size: 10px; color: #7c3aed; margin-top: 2px; font-weight: 600;">
                                                    <?= $isSoldRow ? 'Dijual Semula: ' . htmlspecialchars($row['pembeli_jual_semula'] ?? '-') : 'Petak Dijual Semula' ?>
                                                </div>
                                            <?php elseif ($isHadirRow && $noResitRow !== ''): ?>
                                                <span class="overall-status-pill status-lulus">
                                                    <i class="bi bi-check-circle-fill me-1"></i>Hadir (Sah)
                                                </span>
                                            <?php elseif ($isHadirRow && $noResitRow === ''): ?>
                                                <span class="overall-status-pill" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a;">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Hadir - Tidak Berminat
                                                </span>
                                                <div style="font-size: 10px; color: #7c3aed; margin-top: 2px; font-weight: 600;">
                                                    <?= $isSoldRow ? 'Dijual Semula: ' . htmlspecialchars($row['pembeli_jual_semula'] ?? '-') : 'Tiada Resit / Dijual Semula' ?>
                                                </div>
                                            <?php elseif ($st === 'Diluluskan' && !empty($qInfoO['is_layak'])): ?>
                                                <span class="text-muted small">Belum Disahkan</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($noResitRow !== ''): ?>
                                                <span class="badge font-monospace fw-bold px-2 py-1" style="background:#f0fdfa; color:#0d9488; border:1px solid #99f6e4; font-size: 11.5px;">
                                                    <i class="bi bi-receipt me-1"></i><?= htmlspecialchars($noResitRow) ?>
                                                </span>
                                            <?php elseif ($isSoldRow && !empty($row['no_resit_jual_semula'])): ?>
                                                <span class="badge font-monospace fw-bold px-2 py-1" style="background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe; font-size: 11px;">
                                                    <?= htmlspecialchars($row['no_resit_jual_semula']) ?>
                                                </span>
                                                <div class="text-muted" style="font-size: 9.5px; margin-top: 2px;">Resit Jualan Semula</div>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($noUndiRow !== ''): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace fw-bold px-2 py-1" style="font-size: 11.5px;">
                                                    Petak <?= htmlspecialchars($noUndiRow) ?>
                                                </span>
                                                <?php if (!empty($row['tarikh_no_undi']) && $row['tarikh_no_undi'] !== '0000-00-00 00:00:00'): ?>
                                                    <div class="text-muted" style="font-size: 10px; margin-top: 2px;">
                                                        <?= date('d/m/Y', strtotime($row['tarikh_no_undi'])) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td style="text-align: center;">
                                        <a href="<?= $printPrefixLaporan ?>laporan_permohonan_detail.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn-view-app" title="Lihat Butiran Permohonan">
                                            <i class="bi bi-eye"></i> Lihat
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php
                // Bina URL asas bagi pautan pagination dengan mengekalkan semua tapisan aktif
                $pagBaseParams = $_GET;
                $pagBaseParams['page'] = $_GET['page'] ?? 'laporan';
                $pagBaseParams['tab'] = 'overall';
                $buildPagUrl = function($targetPage) use ($pagBaseParams) {
                    $p = $pagBaseParams;
                    $p['p'] = $targetPage;
                    return 'dashboard.php?' . http_build_query($p);
                };
                ?>
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; padding:16px 20px; border-top:1px solid #e2e8f0; background:#f8fafc; border-radius:0 0 14px 14px;">
                    <div style="font-size:13px; color:#475569; font-weight:500;">
                        Menunjukkan <strong style="color:#0f172a;"><?= $overallShowStart ?></strong> hingga <strong style="color:#0f172a;"><?= $overallShowEnd ?></strong> daripada <strong style="color:#0f172a;"><?= $totalOverallRecords ?></strong> rekod
                        <span style="color:#94a3b8; margin-left:6px;">(Halaman <?= $currentOverallPage ?> / <?= $totalOverallPages ?>)</span>
                    </div>

                    <?php if ($totalOverallPages > 1): ?>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <?php if ($currentOverallPage > 1): ?>
                                <a href="<?= htmlspecialchars($buildPagUrl($currentOverallPage - 1)) ?>" style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;">
                                    <i class="bi bi-chevron-left"></i> Sebelum
                                </a>
                            <?php else: ?>
                                <span style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #e2e8f0; background:#f1f5f9; color:#94a3b8; font-size:13px; font-weight:600; cursor:not-allowed;">
                                    <i class="bi bi-chevron-left"></i> Sebelum
                                </span>
                            <?php endif; ?>

                            <?php
                            $winStart = max(1, $currentOverallPage - 2);
                            $winEnd = min($totalOverallPages, $currentOverallPage + 2);
                            if ($winStart > 1): ?>
                                <a href="<?= htmlspecialchars($buildPagUrl(1)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;">1</a>
                                <?php if ($winStart > 2): ?><span style="color:#94a3b8; padding:0 4px;">...</span><?php endif; ?>
                            <?php endif; ?>

                            <?php for ($pg = $winStart; $pg <= $winEnd; $pg++): ?>
                                <?php if ($pg === $currentOverallPage): ?>
                                    <span style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #0f766e; background:#0f766e; color:#ffffff; font-size:13px; font-weight:700;"><?= $pg ?></span>
                                <?php else: ?>
                                    <a href="<?= htmlspecialchars($buildPagUrl($pg)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;"><?= $pg ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <?php if ($winEnd < $totalOverallPages): ?>
                                <?php if ($winEnd < $totalOverallPages - 1): ?><span style="color:#94a3b8; padding:0 4px;">...</span><?php endif; ?>
                                <a href="<?= htmlspecialchars($buildPagUrl($totalOverallPages)) ?>" style="min-width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; border:1px solid #cbd5e1; background:#ffffff; color:#334155; font-size:13px; font-weight:600; text-decoration:none;"><?= $totalOverallPages ?></a>
                            <?php endif; ?>

                            <?php if ($currentOverallPage < $totalOverallPages): ?>
                                <a href="<?= htmlspecialchars($buildPagUrl($currentOverallPage + 1)) ?>" style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #0f766e; background:#0f766e; color:#ffffff; font-size:13px; font-weight:600; text-decoration:none;">
                                    Seterusnya <i class="bi bi-chevron-right"></i>
                                </a>
                            <?php else: ?>
                                <span style="display:inline-flex; align-items:center; gap:5px; padding:7px 13px; border-radius:8px; border:1px solid #e2e8f0; background:#f1f5f9; color:#94a3b8; font-size:13px; font-weight:600; cursor:not-allowed;">
                                    Seterusnya <i class="bi bi-chevron-right"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overall-empty-state">
                    <div class="empty-icon-circle">
                        <i class="bi bi-inbox"></i>
                    </div>
                    <h4>Tiada Rekod Permohonan</h4>
                    <p>Tiada permohonan yang sepadan dengan tapisan lokasi atau status yang dipilih.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; /* tamat overall */ ?>

    <?php if ($tab === 'lokasi'): ?>
        <div class="lokasi-report">
    <div class="page-header">


        <div class="page-title">


            <div class="page-title-icon">

                <i class="bi bi-geo-alt"></i>

            </div>


            <div>

                <h2>
                    Laporan Lokasi Bazar Ramadan

                </h2>

                <p>
                    Ringkasan jumlah petak, permohonan diluluskan
                    dan kekosongan mengikut tahun Bazar Ramadan.
                </p>

            </div>


        </div>


        


    </div>

    <?php if ($ralatLaporan !== ''): ?>

        <div class="report-alert">
            <i class="bi bi-exclamation-triangle"></i>
            <?= laporanLokasiEscape($ralatLaporan) ?>
        </div>

    <?php elseif ($tahunDipilih === ''): ?>

        <div class="report-table-card">
            <div class="empty-state">
                <i class="bi bi-calendar-x" style="font-size:32px;"></i>
                <p class="mt-2 mb-1">
                    Tiada rekod tahun Bazar Ramadan.
                </p>
                <small>
                    Sila tambah rekod tahun di dalam jadual petak_tahunan
                    atau permohonan_bazar.
                </small>
            </div>
        </div>

    <?php else: ?>

        <!-- KAD RINGKASAN -->
        <div class="summary-grid">

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-grid-3x3-gap"></i>
                    Jumlah Petak MPM
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahPetakMPM) ?>
                </div>

                <div class="summary-note">
                    Tahun Bazar <?= laporanLokasiEscape($tahunDipilih) ?>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-check-circle"></i>
                    Jumlah Petak Dipohon
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahDipohon) ?>
                </div>

                <div class="summary-note">
                    Permohonan berstatus Diluluskan sahaja
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">
                    <i class="bi bi-door-open"></i>
                    Jumlah Kekosongan
                </div>

                <div class="summary-number">
                    <?= number_format($jumlahKekosongan) ?>
                </div>

                <div class="summary-note">
                    Petak MPM ditolak petak dipohon
                </div>
            </div>

        </div>

        <form
            method="GET"
            action="dashboard.php"
            class="year-filter">
            <input
                type="hidden"
                name="page"
                value="laporan_lokasi">

            <label for="tahun_laporan">
                Tahun Bazar
            </label>

            <select
                name="tahun_laporan"
                id="tahun_laporan"
                required>
                <?php if (empty($senaraiTahun)): ?>
                    <option value="">Tiada tahun</option>
                <?php else: ?>
                    <?php foreach ($senaraiTahun as $tahun): ?>
                        <option
                            value="<?= laporanLokasiEscape($tahun) ?>"
                            <?= $tahun === $tahunDipilih ? 'selected' : '' ?>>
                            <?= laporanLokasiEscape($tahun) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>

            <button type="submit" class="filter-button">
                <i class="bi bi-funnel"></i>
                Tapis
            </button>
        </form>

        <br>
        <!-- JADUAL MENGIKUT LOKASI -->
        <div class="report-table-card">

            <div class="table-heading">

                <h3>
                    Butiran Mengikut Lokasi
                    &mdash; <?= laporanLokasiEscape($tahunDipilih) ?>
                </h3>

                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <a
                        href="<?= $printPrefixLaporan ?>cetak_borang_lokasi.php?tahun=<?= urlencode($tahunDipilih) ?>"
                        target="_blank"
                        class="filter-button"
                        style="text-decoration:none;">
                        <i class="bi bi-printer"></i>
                        Cetak Borang
                    </a>
                </div>

            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th style="width:60px;">Bil.</th>
                            <th>Lokasi Bazar</th>
                            <th class="text-center">Bil. Petak MPM</th>
                            <th class="text-center">Bil. Dipohon</th>
                            <th class="text-center">Kekosongan</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($senaraiLokasi)): ?>

                            <tr>
                                <td colspan="5" class="empty-state">
                                    Tiada rekod lokasi dijumpai.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($senaraiLokasi as $index => $lokasi): ?>

                                <tr>
                                    <td>
                                        <?= $index + 1 ?>
                                    </td>

                                    <td class="location-name">
                                        <?= laporanLokasiEscape(
                                            $lokasi['nama_lokasi']
                                        ) ?>
                                    </td>

                                    <td class="number-cell">
                                        <?= number_format(
                                            $lokasi['bil_petak_mpm']
                                        ) ?>
                                    </td>

                                    <td class="number-cell">
                                        <?= number_format(
                                            $lokasi['bil_dipohon']
                                        ) ?>
                                    </td>

                                    <td class="number-cell
                                        <?= $lokasi['kekosongan'] < 0
                                            ? 'negative-value'
                                            : 'empty-value' ?>">
                                        <?= number_format(
                                            $lokasi['kekosongan']
                                        ) ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                            <!-- JUMLAH KESELURUHAN -->
                            <tr class="total-row">
                                <td colspan="2">
                                    JUMLAH KESELURUHAN
                                </td>

                                <td class="number-cell">
                                    <?= number_format($jumlahPetakMPM) ?>
                                </td>

                                <td class="number-cell">
                                    <?= number_format($jumlahDipohon) ?>
                                </td>

                                <td class="number-cell
                                    <?= $jumlahKekosongan < 0
                                        ? 'negative-value'
                                        : 'empty-value' ?>">
                                    <?= number_format($jumlahKekosongan) ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>
        </div>

        <div class="report-footer">
            <span>
                Pengiraan berdasarkan permohonan berstatus Diluluskan sahaja.
            </span>

        </div>
</div>
<?php endif; ?>
</div>
    <?php endif; ?>

</div>
