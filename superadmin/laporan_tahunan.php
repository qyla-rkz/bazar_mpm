<?php
/*
|--------------------------------------------------------------------------
| LAPORAN TAHUNAN PERMOHONAN BAZAR - SUPER ADMIN
|--------------------------------------------------------------------------
| Paparan jumlah peniaga yang memohon mengikut tempat berbanding
| jumlah tapak (petak fizikal) dan bilangan peniaga yang diperlukan.
|--------------------------------------------------------------------------
*/

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

requireStaffRole(['Super Admin']);

if (!function_exists('lt_h')) {
    function lt_h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$currentYear = (int)date('Y');

/* =========================================================
   1. SENARAI TAHUN & TAHUN LALAI
========================================================= */
$tahunList = [];
try {
    $sqlTahun = "
        SELECT CAST(tahun AS UNSIGNED) AS tahun FROM petak_tahunan WHERE tahun IS NOT NULL AND tahun <> ''
        UNION
        SELECT CAST(tahun_bazar AS UNSIGNED) AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar > 0
        UNION
        SELECT CAST(tahun AS UNSIGNED) AS tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun <> ''
        ORDER BY tahun DESC
    ";
    $resTahun = $conn->query($sqlTahun);
    if ($resTahun) {
        while ($r = $resTahun->fetch_assoc()) {
            $y = (int)$r['tahun'];
            if ($y >= 2000 && $y <= 2155) {
                $tahunList[] = $y;
            }
        }
    }
} catch (Throwable $e) {
    error_log('Laporan Tahunan (tahun): ' . $e->getMessage());
}

if (empty($tahunList)) {
    $tahunList[] = $currentYear;
}
$tahunList = array_values(array_unique($tahunList));
rsort($tahunList);

// Dapatkan tahun sesi aktif sebagai nilai lalai
$defaultYear = $tahunList[0] ?? $currentYear;
try {
    $resAktif = $conn->query("
        SELECT tahun
        FROM tetapan_permohonan
        ORDER BY
            CASE WHEN status = 'Aktif' AND NOW() BETWEEN CONCAT(tarikh_mula, ' ', masa_mula) AND CONCAT(tarikh_tutup, ' ', masa_tutup) THEN 1
                 WHEN status = 'Aktif' AND NOW() < CONCAT(tarikh_mula, ' ', masa_mula) THEN 2
                 WHEN status = 'Aktif' THEN 3
                 ELSE 4 END ASC,
            tahun DESC
        LIMIT 1
    ");
    if ($resAktif && $rowAktif = $resAktif->fetch_assoc()) {
        $yAktif = (int)($rowAktif['tahun'] ?? 0);
        if ($yAktif >= 2000 && $yAktif <= 2155) {
            $defaultYear = $yAktif;
        }
    }
} catch (Throwable $e) {}

$selectedYear = isset($_GET['tahun']) && $_GET['tahun'] !== ''
    ? (int)$_GET['tahun']
    : $defaultYear;

if ($selectedYear < 2000 || $selectedYear > 2155) {
    $selectedYear = $defaultYear;
}
if (!in_array($selectedYear, $tahunList, true)) {
    $tahunList[] = $selectedYear;
    rsort($tahunList);
}

/* =========================================================
   2. DATA LAPORAN MENGIKUT TEMPAT BAGI TAHUN DIPILIH
========================================================= */
$laporanLokasi = [];
$ralatLaporan = '';

$sumLokasi = 0;
$sumTotalTapak = 0;
$sumPeniagaDiperlukan = 0;
$sumKuota1 = 0;
$sumKuota2 = 0;
$sumKuotaBerbakar = 0;
$sumPeniagaMohon = 0;
$sumPetakDipohon = 0;
$sumDiluluskan = 0;
$sumMenunggu = 0;
$sumKemaskini = 0;
$sumDitolak = 0;

try {
    $sqlLokasi = "
        SELECT
            l.id,
            l.nama_lokasi,
            l.aktif,
            l.bil_petak_mpm,
            pt.id AS pt_id,
            COALESCE(pt.jumlah_petak, 0) AS pt_jumlah_petak,
            COALESCE(pt.kuota_1petak, 0) AS kuota_1petak,
            COALESCE(pt.kuota_2petak, 0) AS kuota_2petak,
            COALESCE(pt.kuota_berbakar, 0) AS kuota_berbakar,
            COALESCE(pb.bil_mohon, 0) AS bil_mohon,
            COALESCE(pb.bil_petak_dipohon, 0) AS bil_petak_dipohon,
            COALESCE(pb.bil_diluluskan, 0) AS bil_diluluskan,
            COALESCE(pb.bil_menunggu, 0) AS bil_menunggu,
            COALESCE(pb.bil_kemaskini, 0) AS bil_kemaskini,
            COALESCE(pb.bil_ditolak, 0) AS bil_ditolak
        FROM lokasi_bazar l
        LEFT JOIN petak_tahunan pt
            ON pt.lokasi_id = l.id
           AND pt.tahun = ?
        LEFT JOIN (
            SELECT
                lokasi_id,
                COUNT(*) AS bil_mohon,
                COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS bil_petak_dipohon,
                SUM(CASE WHEN status = 'Diluluskan' THEN 1 ELSE 0 END) AS bil_diluluskan,
                SUM(CASE WHEN status IN ('Menunggu Semakan', 'Disemak') THEN 1 ELSE 0 END) AS bil_menunggu,
                SUM(CASE WHEN status = 'Perlu Kemaskini' THEN 1 ELSE 0 END) AS bil_kemaskini,
                SUM(CASE WHEN status = 'Ditolak' THEN 1 ELSE 0 END) AS bil_ditolak
            FROM permohonan_bazar
            WHERE tahun_bazar = ?
              AND lokasi_id IS NOT NULL
            GROUP BY lokasi_id
        ) pb
            ON pb.lokasi_id = l.id
        WHERE l.aktif = 1 OR pt.id IS NOT NULL OR pb.bil_mohon > 0
        ORDER BY l.nama_lokasi ASC
    ";

    $stmt = $conn->prepare($sqlLokasi);
    if ($stmt) {
        $stmt->bind_param('ii', $selectedYear, $selectedYear);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $k1 = (int)$row['kuota_1petak'];
            $k2 = (int)$row['kuota_2petak'];
            $kb = (int)$row['kuota_berbakar'];

            // Total Tapak (petak fizikal)
            $totalTapak = ((int)$row['pt_jumlah_petak'] > 0)
                ? (int)$row['pt_jumlah_petak']
                : (int)$row['bil_petak_mpm'];

            // Bilangan Peniaga Diperlukan (kuota peniaga: 1P + 2P + Berbakar; fallback totalTapak jika pecahan tiada)
            $kuotaPecahan = $k1 + $k2 + $kb;
            $peniagaDiperlukan = $kuotaPecahan > 0 ? $kuotaPecahan : $totalTapak;

            $bilMohon = (int)$row['bil_mohon'];
            $bilPetakDipohon = (int)$row['bil_petak_dipohon'];
            $bilDiluluskan = (int)$row['bil_diluluskan'];
            $bilMenunggu = (int)$row['bil_menunggu'];
            $bilKemaskini = (int)$row['bil_kemaskini'];
            $bilDitolak = (int)$row['bil_ditolak'];

            $peratusPeniaga = $peniagaDiperlukan > 0
                ? round(($bilMohon / $peniagaDiperlukan) * 100, 1)
                : ($bilMohon > 0 ? 100.0 : 0.0);

            $bakiPeniaga = $peniagaDiperlukan - $bilMohon;

            $rowData = [
                'id' => (int)$row['id'],
                'nama_lokasi' => $row['nama_lokasi'],
                'aktif' => (int)$row['aktif'],
                'total_tapak' => $totalTapak,
                'kuota_1petak' => $k1,
                'kuota_2petak' => $k2,
                'kuota_berbakar' => $kb,
                'has_pecahan' => ($kuotaPecahan > 0),
                'peniaga_diperlukan' => $peniagaDiperlukan,
                'bil_mohon' => $bilMohon,
                'bil_petak_dipohon' => $bilPetakDipohon,
                'bil_diluluskan' => $bilDiluluskan,
                'bil_menunggu' => $bilMenunggu,
                'bil_kemaskini' => $bilKemaskini,
                'bil_ditolak' => $bilDitolak,
                'peratus_peniaga' => $peratusPeniaga,
                'baki_peniaga' => $bakiPeniaga,
            ];

            $laporanLokasi[] = $rowData;

            $sumLokasi++;
            $sumTotalTapak += $totalTapak;
            $sumPeniagaDiperlukan += $peniagaDiperlukan;
            $sumKuota1 += $k1;
            $sumKuota2 += $k2;
            $sumKuotaBerbakar += $kb;
            $sumPeniagaMohon += $bilMohon;
            $sumPetakDipohon += $bilPetakDipohon;
            $sumDiluluskan += $bilDiluluskan;
            $sumMenunggu += $bilMenunggu;
            $sumKemaskini += $bilKemaskini;
            $sumDitolak += $bilDitolak;
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    error_log('Laporan Tahunan (lokasi): ' . $e->getMessage());
    $ralatLaporan = 'Gagal memuatkan data laporan tahunan. Sila cuba sebentar lagi.';
}

$overallPeratusPeniaga = $sumPeniagaDiperlukan > 0
    ? round(($sumPeniagaMohon / $sumPeniagaDiperlukan) * 100, 1)
    : 0.0;

$overallBakiPeniaga = $sumPeniagaDiperlukan - $sumPeniagaMohon;

/* =========================================================
   3. RINGKASAN PERBANDINGAN MENGIKUT TAHUN
========================================================= */
$ringkasanTahunan = [];
foreach ($tahunList as $yr) {
    $yrTapak = 0;
    $yrPeniagaPerlu = 0;
    $yrMohon = 0;
    $yrLulus = 0;
    try {
        $stYr = $conn->prepare("
            SELECT
                COALESCE(SUM(COALESCE(NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0)), 0) AS total_tapak,
                COALESCE(SUM(COALESCE(NULLIF(COALESCE(pt.kuota_1petak, 0) + COALESCE(pt.kuota_2petak, 0) + COALESCE(pt.kuota_berbakar, 0), 0), NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0)), 0) AS peniaga_diperlukan
            FROM lokasi_bazar l
            LEFT JOIN petak_tahunan pt ON pt.lokasi_id = l.id AND pt.tahun = ?
            WHERE l.aktif = 1 OR pt.id IS NOT NULL
        ");
        if ($stYr) {
            $stYr->bind_param('i', $yr);
            $stYr->execute();
            $rYr = $stYr->get_result()->fetch_assoc();
            $yrTapak = (int)($rYr['total_tapak'] ?? 0);
            $yrPeniagaPerlu = (int)($rYr['peniaga_diperlukan'] ?? 0);
            $stYr->close();
        }

        $stPb = $conn->prepare("
            SELECT
                COUNT(*) AS bil_mohon,
                SUM(CASE WHEN status = 'Diluluskan' THEN 1 ELSE 0 END) AS bil_lulus
            FROM permohonan_bazar
            WHERE tahun_bazar = ?
        ");
        if ($stPb) {
            $stPb->bind_param('i', $yr);
            $stPb->execute();
            $rPb = $stPb->get_result()->fetch_assoc();
            $yrMohon = (int)($rPb['bil_mohon'] ?? 0);
            $yrLulus = (int)($rPb['bil_lulus'] ?? 0);
            $stPb->close();
        }
    } catch (Throwable $e) {}

    $ringkasanTahunan[] = [
        'tahun' => $yr,
        'total_tapak' => $yrTapak,
        'peniaga_diperlukan' => $yrPeniagaPerlu,
        'bil_mohon' => $yrMohon,
        'bil_lulus' => $yrLulus,
        'peratus' => $yrPeniagaPerlu > 0 ? round(($yrMohon / $yrPeniagaPerlu) * 100, 1) : 0.0,
    ];
}

$tarikhCetak = date('d/m/Y, h:i A');
?>

<style>
    .lt-page {
        color: #1f2d3d;
    }

    .lt-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 22px;
    }

    .lt-header-left {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .lt-header-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        background: linear-gradient(135deg, #0f766e, #2f8178);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        box-shadow: 0 6px 16px rgba(15, 118, 110, 0.22);
        flex-shrink: 0;
    }

    .lt-header h2 {
        margin: 0;
        font-size: 24px;
        font-weight: 700;
        color: #1d3533;
    }

    .lt-header p {
        margin: 4px 0 0;
        font-size: 13.5px;
        color: #5c7371;
    }

    .lt-toolbar {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .lt-btn-primary {
        background: #0f766e;
        color: #ffffff;
        border: 1px solid #0f766e;
        border-radius: 10px;
        padding: 9px 15px;
        font-size: 13.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .lt-btn-primary:hover {
        background: #0d625c;
        color: #ffffff;
    }

    .lt-btn-outline {
        background: #ffffff;
        color: #0f766e;
        border: 1px solid #cfe0dd;
        border-radius: 10px;
        padding: 9px 15px;
        font-size: 13.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .lt-btn-outline:hover {
        background: #eef7f6;
        border-color: #0f766e;
    }

    .lt-kpi-card {
        background: #ffffff;
        border: 1px solid #e2ecea;
        border-radius: 16px;
        padding: 18px 20px;
        height: 100%;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .lt-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }

    .lt-kpi-label {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #64748b;
    }

    .lt-kpi-icon {
        width: 40px;
        height: 40px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .lt-kpi-value {
        font-size: 28px;
        font-weight: 800;
        color: #1e293b;
        line-height: 1.15;
    }

    .lt-kpi-sub {
        margin-top: 8px;
        font-size: 12.5px;
        color: #64748b;
    }

    .lt-card {
        background: #ffffff;
        border: 1px solid #e2ecea;
        border-radius: 16px;
        padding: 20px 22px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        margin-bottom: 22px;
    }

    .lt-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 16px;
    }

    .lt-card-title {
        font-size: 16px;
        font-weight: 700;
        color: #1d3533;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
    }

    .lt-filter-bar {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .lt-search-box {
        position: relative;
        min-width: 220px;
    }

    .lt-search-box i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 13.5px;
    }

    .lt-search-box input {
        padding-left: 34px;
        border-radius: 9px;
        font-size: 13px;
        border: 1px solid #d5e2e0;
    }

    .lt-table-wrap {
        width: 100%;
        overflow-x: auto;
        border-radius: 10px;
        border: 1px solid #e6efed;
    }

    .lt-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 0;
        font-size: 13.5px;
    }

    .lt-table thead th {
        background: #f1f7f6;
        color: #2f4d4a;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        padding: 13px 12px;
        border-bottom: 1px solid #d9e6e4;
        white-space: nowrap;
        vertical-align: middle;
    }

    .lt-table tbody td {
        padding: 13px 12px;
        border-bottom: 1px solid #edf3f2;
        vertical-align: middle;
    }

    .lt-table tbody tr:hover {
        background: #f9fcfb;
    }

    .lt-table tfoot td {
        background: #eef6f5;
        font-weight: 700;
        color: #163734;
        padding: 14px 12px;
        border-top: 2px solid #b8d8d3;
        vertical-align: middle;
    }

    .lt-sub-meta {
        font-size: 11.5px;
        color: #64748b;
        margin-top: 2px;
    }

    .lt-ratio-pill {
        display: inline-flex;
        align-items: baseline;
        gap: 4px;
        font-weight: 700;
        font-size: 14px;
        color: #0f172a;
    }

    .lt-ratio-pill .denom {
        font-size: 12.5px;
        font-weight: 600;
        color: #64748b;
    }

    .lt-progress-track {
        width: 100%;
        min-width: 110px;
        height: 7px;
        background: #e2e8f0;
        border-radius: 999px;
        overflow: hidden;
        margin-top: 5px;
    }

    .lt-progress-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.3s ease;
    }

    .lt-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        white-space: nowrap;
    }

    .lt-badge-ok {
        background: #e6f7ee;
        color: #157347;
    }

    .lt-badge-warn {
        background: #fff4e0;
        color: #a15c07;
    }

    .lt-badge-over {
        background: #fdecec;
        color: #b42318;
    }

    .lt-badge-muted {
        background: #f1f5f9;
        color: #64748b;
    }

    .lt-print-header {
        display: none;
    }

    @media print {
        .topbar,
        .sidebar,
        .lt-no-print {
            display: none !important;
        }

        .page-wrapper {
            display: block !important;
        }

        .content,
        .main {
            padding: 0 !important;
            margin: 0 !important;
            width: 100% !important;
        }

        body {
            background: #ffffff !important;
            color: #000000 !important;
            font-size: 11pt !important;
        }

        .lt-print-header {
            display: block !important;
            text-align: center;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }

        .lt-card,
        .lt-kpi-card {
            box-shadow: none !important;
            border: 1px solid #cbd5e1 !important;
            break-inside: avoid;
        }

        .lt-table-wrap {
            overflow: visible !important;
            border: 1px solid #94a3b8 !important;
        }

        .lt-table thead th,
        .lt-table tfoot td {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    }
</style>

<div class="lt-page">

    <!-- Header Khusus Cetakan -->
    <div class="lt-print-header">
        <h3 style="margin:0; font-weight:800; color:#0f766e;">MAJLIS PERBANDARAN MUAR</h3>
        <div style="font-size:15px; font-weight:700; margin-top:4px;">
            LAPORAN TAHUNAN PERMOHONAN BAZAR RAMADAN TAHUN <?= lt_h($selectedYear) ?>
        </div>
        <div style="font-size:12px; color:#475569; margin-top:3px;">
            Perbandingan Bilangan Peniaga Memohon Mengikut Tempat, Jumlah Tapak &amp; Bilangan Peniaga Diperlukan &bull; Dicetak pada: <?= lt_h($tarikhCetak) ?>
        </div>
    </div>

    <!-- Header Halaman -->
    <div class="lt-header lt-no-print">
        <div class="lt-header-left">
            <div class="lt-header-icon">
                <i class="bi bi-file-earmark-bar-graph"></i>
            </div>
            <div>
                <h2>Laporan Tahunan Permohonan Bazar <?= lt_h($selectedYear) ?></h2>
                <p>Ringkasan bilangan peniaga yang memohon mengikut tempat berbanding jumlah tapak dan bilangan peniaga yang diperlukan.</p>
            </div>
        </div>

        <div class="lt-toolbar">
            <form method="GET" action="dashboard.php" class="d-inline-flex align-items-center gap-2 m-0">
                <input type="hidden" name="page" value="laporan_tahunan">
                <label for="lt_select_tahun" class="form-label mb-0 fw-semibold small text-muted">Tahun:</label>
                <select id="lt_select_tahun" name="tahun" class="form-select form-select-sm fw-bold" style="width:auto; min-width:105px; border-radius:9px; padding:8px 30px 8px 12px;" onchange="this.form.submit()">
                    <?php foreach ($tahunList as $yr): ?>
                        <option value="<?= $yr ?>" <?= $selectedYear === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                    <?php endforeach; ?>
                </select>
            </form>

            <button type="button" class="lt-btn-outline" onclick="exportLaporanTahunanCSV()">
                <i class="bi bi-file-earmark-spreadsheet"></i>
                <span>Muat Turun CSV</span>
            </button>

            <button type="button" class="lt-btn-primary" onclick="window.print()">
                <i class="bi bi-printer"></i>
                <span>Cetak Laporan</span>
            </button>
        </div>
    </div>

    <?php if ($ralatLaporan !== ''): ?>
        <div class="alert alert-danger rounded-3 mb-4">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= lt_h($ralatLaporan) ?>
        </div>
    <?php endif; ?>

    <!-- Kad KPI Ringkasan -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="lt-kpi-card">
                <div class="lt-kpi-top">
                    <span class="lt-kpi-label">Jumlah Tempat / Lokasi</span>
                    <div class="lt-kpi-icon" style="background:#e6f7f5; color:#0f766e;">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                </div>
                <div class="lt-kpi-value"><?= number_format($sumLokasi) ?></div>
                <div class="lt-kpi-sub">Lokasi bazar direkodkan bagi tahun <?= lt_h($selectedYear) ?></div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="lt-kpi-card">
                <div class="lt-kpi-top">
                    <span class="lt-kpi-label">Jumlah Tapak (Petak)</span>
                    <div class="lt-kpi-icon" style="background:#ecfdf5; color:#059669;">
                        <i class="bi bi-grid-3x3-gap-fill"></i>
                    </div>
                </div>
                <div class="lt-kpi-value"><?= number_format($sumTotalTapak) ?></div>
                <div class="lt-kpi-sub">Jumlah keseluruhan petak fizikal MPM</div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="lt-kpi-card">
                <div class="lt-kpi-top">
                    <span class="lt-kpi-label">Peniaga Diperlukan</span>
                    <div class="lt-kpi-icon" style="background:#eff6ff; color:#2563eb;">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
                <div class="lt-kpi-value"><?= number_format($sumPeniagaDiperlukan) ?></div>
                <div class="lt-kpi-sub">
                    <?php if (($sumKuota1 + $sumKuota2 + $sumKuotaBerbakar) > 0): ?>
                        1P: <?= number_format($sumKuota1) ?> &bull; 2P: <?= number_format($sumKuota2) ?> &bull; Berbakar: <?= number_format($sumKuotaBerbakar) ?>
                    <?php else: ?>
                        Kuota peniaga bagi tahun <?= lt_h($selectedYear) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="lt-kpi-card">
                <div class="lt-kpi-top">
                    <span class="lt-kpi-label">Peniaga Memohon</span>
                    <div class="lt-kpi-icon" style="background:<?= $overallPeratusPeniaga > 100 ? '#fef2f2' : '#fffbeb' ?>; color:<?= $overallPeratusPeniaga > 100 ? '#dc2626' : '#d97706' ?>;">
                        <i class="bi bi-person-lines-fill"></i>
                    </div>
                </div>
                <div class="lt-kpi-value">
                    <?= number_format($sumPeniagaMohon) ?>
                    <span style="font-size:15px; font-weight:700; color:#64748b;">/ <?= number_format($sumPeniagaDiperlukan) ?></span>
                </div>
                <div class="lt-kpi-sub">
                    <strong><?= number_format($overallPeratusPeniaga, 1) ?>%</strong> daripada keperluan peniaga
                    &bull; <?= number_format($sumDiluluskan) ?> lulus
                </div>
            </div>
        </div>
    </div>

    <!-- Jadual Utama: Permohonan Mengikut Tempat -->
    <div class="lt-card">
        <div class="lt-card-header">
            <h3 class="lt-card-title">
                <i class="bi bi-table text-success"></i>
                Perincian Permohonan Mengikut Tempat (Tahun <?= lt_h($selectedYear) ?>)
            </h3>

            <div class="lt-filter-bar lt-no-print">
                <div class="lt-search-box">
                    <i class="bi bi-search"></i>
                    <input type="text" id="ltSearchLokasi" class="form-control form-control-sm" placeholder="Cari nama tempat..." oninput="filterLaporanTable()">
                </div>

                <select id="ltFilterStatus" class="form-select form-select-sm" style="width:auto; border-radius:9px;" onchange="filterLaporanTable()">
                    <option value="semua">Semua Status Keperluan</option>
                    <option value="melebihi">Melebihi Keperluan (&gt;100%)</option>
                    <option value="penuh">Mencapai Keperluan (100%)</option>
                    <option value="belum">Belum Penuh (&lt;100%)</option>
                    <option value="tiada">Tiada Permohonan (0)</option>
                </select>
            </div>
        </div>

        <div class="lt-table-wrap">
            <table class="lt-table" id="ltMainTable">
                <thead>
                    <tr>
                        <th style="width:48px; text-align:center;">Bil.</th>
                        <th>Tempat / Lokasi Bazar</th>
                        <th style="text-align:center;">Total Tapak<br><span style="font-weight:500; font-size:10.5px; text-transform:none;">(Petak Fizikal)</span></th>
                        <th style="text-align:center;">Peniaga Diperlukan<br><span style="font-weight:500; font-size:10.5px; text-transform:none;">(Kuota Peniaga)</span></th>
                        <th style="text-align:center;">Peniaga Memohon<br><span style="font-weight:500; font-size:10.5px; text-transform:none;">(Per Peniaga Diperlukan)</span></th>
                        <th style="text-align:center;">Peratus Permohonan</th>
                        <th style="text-align:center;">Status Semakan<br><span style="font-weight:500; font-size:10.5px; text-transform:none;">(Lulus / Semak / Tolak)</span></th>
                        <th style="text-align:center;">Baki / Lebihan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($laporanLokasi)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-3 d-block mb-2 opacity-50"></i>
                                Tiada rekod lokasi atau permohonan bagi tahun <?= lt_h($selectedYear) ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($laporanLokasi as $idx => $item): ?>
                            <?php
                            $pct = $item['peratus_peniaga'];
                            $pctBar = min(100, max(0, $pct));
                            if ($item['bil_mohon'] === 0) {
                                $rowCat = 'tiada';
                                $barColor = '#cbd5e1';
                            } elseif ($item['baki_peniaga'] < 0) {
                                $rowCat = 'melebihi';
                                $barColor = '#dc2626';
                            } elseif ($item['baki_peniaga'] === 0 && $item['peniaga_diperlukan'] > 0) {
                                $rowCat = 'penuh';
                                $barColor = '#059669';
                            } else {
                                $rowCat = 'belum';
                                $barColor = $pct >= 75 ? '#d97706' : '#0f766e';
                            }
                            ?>
                            <tr data-lokasi="<?= lt_h(mb_strtolower($item['nama_lokasi'])) ?>" data-cat="<?= lt_h($rowCat) ?>">
                                <td class="text-center fw-semibold text-muted"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="fw-bold text-dark">
                                        <?= lt_h($item['nama_lokasi']) ?>
                                        <?php if ($item['aktif'] === 0): ?>
                                            <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size:10.5px;">Tidak Aktif</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($item['has_pecahan']): ?>
                                        <div class="lt-sub-meta">
                                            Pecahan Kuota: 1 Petak (<?= number_format($item['kuota_1petak']) ?>) &bull; 2 Petak (<?= number_format($item['kuota_2petak']) ?>) &bull; Berbakar (<?= number_format($item['kuota_berbakar']) ?>)
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold" style="font-size:15px; color:#0f766e;"><?= number_format($item['total_tapak']) ?></span>
                                    <div class="lt-sub-meta">tapak</div>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold" style="font-size:15px; color:#1d4ed8;"><?= number_format($item['peniaga_diperlukan']) ?></span>
                                    <div class="lt-sub-meta">peniaga</div>
                                </td>
                                <td class="text-center">
                                    <div class="lt-ratio-pill">
                                        <span><?= number_format($item['bil_mohon']) ?></span>
                                        <span class="denom">/ <?= number_format($item['peniaga_diperlukan']) ?></span>
                                    </div>
                                    <div class="lt-sub-meta">
                                        <?= number_format($item['bil_petak_dipohon']) ?> / <?= number_format($item['total_tapak']) ?> tapak dipohon
                                    </div>
                                </td>
                                <td style="min-width:135px;">
                                    <div class="d-flex justify-content-between align-items-center" style="font-size:12px;">
                                        <span class="fw-bold" style="color:<?= $barColor ?>;"><?= number_format($pct, 1) ?>%</span>
                                        <span class="text-muted"><?= number_format($item['bil_mohon']) ?> org</span>
                                    </div>
                                    <div class="lt-progress-track">
                                        <div class="lt-progress-fill" style="width:<?= $pctBar ?>%; background:<?= $barColor ?>;"></div>
                                    </div>
                                </td>
                                <td class="text-center" style="white-space:nowrap;">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" title="Diluluskan">
                                        Lulus: <?= number_format($item['bil_diluluskan']) ?>
                                    </span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" title="Menunggu Semakan / Perlu Kemaskini">
                                        Proses: <?= number_format($item['bil_menunggu'] + $item['bil_kemaskini']) ?>
                                    </span>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" title="Ditolak">
                                        Tolak: <?= number_format($item['bil_ditolak']) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <?php if ($item['baki_peniaga'] < 0): ?>
                                        <span class="lt-badge lt-badge-over">
                                            Lebih <?= number_format(abs($item['baki_peniaga'])) ?> peniaga
                                        </span>
                                    <?php elseif ($item['baki_peniaga'] === 0 && $item['peniaga_diperlukan'] > 0): ?>
                                        <span class="lt-badge lt-badge-ok">
                                            Tepat / Penuh
                                        </span>
                                    <?php elseif ($item['bil_mohon'] === 0): ?>
                                        <span class="lt-badge lt-badge-muted">
                                            Baki <?= number_format($item['baki_peniaga']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="lt-badge lt-badge-warn">
                                            Baki <?= number_format($item['baki_peniaga']) ?> peniaga
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($laporanLokasi)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="2">JUMLAH KESELURUHAN (<?= number_format($sumLokasi) ?> TEMPAT)</td>
                            <td class="text-center"><?= number_format($sumTotalTapak) ?></td>
                            <td class="text-center"><?= number_format($sumPeniagaDiperlukan) ?></td>
                            <td class="text-center">
                                <?= number_format($sumPeniagaMohon) ?> / <?= number_format($sumPeniagaDiperlukan) ?>
                                <div class="lt-sub-meta fw-normal"><?= number_format($sumPetakDipohon) ?> / <?= number_format($sumTotalTapak) ?> tapak</div>
                            </td>
                            <td class="text-center"><?= number_format($overallPeratusPeniaga, 1) ?>%</td>
                            <td class="text-center" style="font-size:12px;">
                                Lulus: <?= number_format($sumDiluluskan) ?> &bull;
                                Proses: <?= number_format($sumMenunggu + $sumKemaskini) ?> &bull;
                                Tolak: <?= number_format($sumDitolak) ?>
                            </td>
                            <td class="text-center">
                                <?php if ($overallBakiPeniaga < 0): ?>
                                    <span class="text-danger">Lebih <?= number_format(abs($overallBakiPeniaga)) ?></span>
                                <?php elseif ($overallBakiPeniaga === 0): ?>
                                    <span class="text-success">Penuh</span>
                                <?php else: ?>
                                    <span>Baki <?= number_format($overallBakiPeniaga) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Jadual Ringkasan Perbandingan Tahunan -->
    <?php if (count($ringkasanTahunan) > 1): ?>
        <div class="lt-card">
            <div class="lt-card-header">
                <h3 class="lt-card-title">
                    <i class="bi bi-calendar3 text-success"></i>
                    Ringkasan Perbandingan Mengikut Tahun
                </h3>
            </div>

            <div class="lt-table-wrap">
                <table class="lt-table">
                    <thead>
                        <tr>
                            <th>Tahun</th>
                            <th style="text-align:center;">Jumlah Tapak</th>
                            <th style="text-align:center;">Peniaga Diperlukan</th>
                            <th style="text-align:center;">Peniaga Memohon</th>
                            <th style="text-align:center;">Diluluskan</th>
                            <th style="text-align:center;">Peratus Permohonan</th>
                            <th class="lt-no-print" style="text-align:center;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ringkasanTahunan as $ry): ?>
                            <tr class="<?= $ry['tahun'] === $selectedYear ? 'table-success' : '' ?>">
                                <td class="fw-bold">
                                    <?= lt_h($ry['tahun']) ?>
                                    <?php if ($ry['tahun'] === $selectedYear): ?>
                                        <span class="badge bg-success ms-1" style="font-size:10.5px;">Dipapar</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center fw-semibold"><?= number_format($ry['total_tapak']) ?></td>
                                <td class="text-center fw-semibold"><?= number_format($ry['peniaga_diperlukan']) ?></td>
                                <td class="text-center fw-bold"><?= number_format($ry['bil_mohon']) ?> / <?= number_format($ry['peniaga_diperlukan']) ?></td>
                                <td class="text-center"><?= number_format($ry['bil_lulus']) ?></td>
                                <td class="text-center fw-semibold"><?= number_format($ry['peratus'], 1) ?>%</td>
                                <td class="text-center lt-no-print">
                                    <?php if ($ry['tahun'] === $selectedYear): ?>
                                        <span class="text-muted small">Sedang dilihat</span>
                                    <?php else: ?>
                                        <a href="dashboard.php?page=laporan_tahunan&tahun=<?= (int)$ry['tahun'] ?>" class="btn btn-sm btn-outline-success py-0 px-2" style="font-size:12px;">
                                            <i class="bi bi-eye me-1"></i>Lihat
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
function filterLaporanTable() {
    const searchVal = (document.getElementById('ltSearchLokasi')?.value || '').trim().toLowerCase();
    const statusVal = document.getElementById('ltFilterStatus')?.value || 'semua';
    const rows = document.querySelectorAll('#ltMainTable tbody tr[data-lokasi]');

    rows.forEach(function (tr) {
        const lokasi = tr.getAttribute('data-lokasi') || '';
        const cat = tr.getAttribute('data-cat') || '';
        const matchText = !searchVal || lokasi.indexOf(searchVal) !== -1;
        const matchCat = (statusVal === 'semua') || (cat === statusVal);
        tr.style.display = (matchText && matchCat) ? '' : 'none';
    });
}

function exportLaporanTahunanCSV() {
    const tahun = <?= json_encode((string)$selectedYear) ?>;
    const data = <?= json_encode(array_map(function ($item) {
        return [
            'nama_lokasi' => $item['nama_lokasi'],
            'total_tapak' => $item['total_tapak'],
            'kuota_1petak' => $item['kuota_1petak'],
            'kuota_2petak' => $item['kuota_2petak'],
            'kuota_berbakar' => $item['kuota_berbakar'],
            'peniaga_diperlukan' => $item['peniaga_diperlukan'],
            'bil_mohon' => $item['bil_mohon'],
            'bil_petak_dipohon' => $item['bil_petak_dipohon'],
            'peratus_peniaga' => $item['peratus_peniaga'],
            'bil_diluluskan' => $item['bil_diluluskan'],
            'bil_proses' => $item['bil_menunggu'] + $item['bil_kemaskini'],
            'bil_ditolak' => $item['bil_ditolak'],
            'baki_peniaga' => $item['baki_peniaga'],
        ];
    }, $laporanLokasi), JSON_UNESCAPED_UNICODE) ?>;

    const headers = [
        'Bil',
        'Tempat / Lokasi Bazar',
        'Total Tapak (Petak Fizikal)',
        'Kuota 1 Petak',
        'Kuota 2 Petak',
        'Kuota Berbakar',
        'Bilangan Peniaga Diperlukan',
        'Bilangan Peniaga Memohon',
        'Tapak Dipohon',
        'Peratus Permohonan (%)',
        'Diluluskan',
        'Dalam Proses',
        'Ditolak',
        'Baki / Lebihan Peniaga'
    ];

    const escapeCsv = (val) => {
        const s = String(val ?? '');
        if (/[",\n\r]/.test(s)) {
            return '"' + s.replace(/"/g, '""') + '"';
        }
        return s;
    };

    const lines = [headers.map(escapeCsv).join(',')];
    data.forEach((row, idx) => {
        lines.push([
            idx + 1,
            row.nama_lokasi,
            row.total_tapak,
            row.kuota_1petak,
            row.kuota_2petak,
            row.kuota_berbakar,
            row.peniaga_diperlukan,
            row.bil_mohon,
            row.bil_petak_dipohon,
            row.peratus_peniaga,
            row.bil_diluluskan,
            row.bil_proses,
            row.bil_ditolak,
            row.baki_peniaga
        ].map(escapeCsv).join(','));
    });

    const csvContent = '\uFEFF' + lines.join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'Laporan_Tahunan_Bazar_MPM_' + tahun + '.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}
</script>
