<?php
/**
 * ============================================================
 * CETAK LAPORAN & GRAF JUMLAH PERMOHONAN MENGIKUT TAHUN
 * MAJLIS PERBANDARAN MUAR (MPM)
 * ============================================================
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Sambungan database tidak tersedia. Sila semak config.php.');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Semak log masuk admin / pentadbir
if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}
if (empty($_SESSION['user_staf']) && empty($_SESSION['user_id'])) {
    header("Location: ../login_administrator.php");
    exit;
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$tarikhMasaCetak = date('d/m/Y H:i:s');
$staffName = $_SESSION['user_nama'] ?? 'Pegawai MPM';
$staffID = $_SESSION['user_staf'] ?? 'Super Admin';

// Dapatkan data tahunan
$grafSql = "
    SELECT 
        COALESCE(NULLIF(tahun_bazar, ''), YEAR(created_at)) AS tahun_rekod,
        COUNT(*) AS total_diterima,
        SUM(CASE WHEN status = 'Diluluskan' THEN 1 ELSE 0 END) AS total_lulus,
        SUM(CASE WHEN status = 'Menunggu Semakan' THEN 1 ELSE 0 END) AS total_menunggu,
        SUM(CASE WHEN status IN ('Perlu Kemaskini', 'Kemaskini') THEN 1 ELSE 0 END) AS total_kemaskini,
        SUM(CASE WHEN status IN ('Ditolak', 'Tidak Diluluskan') THEN 1 ELSE 0 END) AS total_tolak
    FROM permohonan_bazar
    WHERE (tahun_bazar IS NOT NULL AND tahun_bazar != '') OR (created_at IS NOT NULL AND created_at != '0000-00-00 00:00:00')
    GROUP BY tahun_rekod
    ORDER BY tahun_rekod ASC
";
$grafRes = $conn->query($grafSql);
$yearlyStats = [];
if ($grafRes) {
    while ($gRow = $grafRes->fetch_assoc()) {
        $yr = (string)($gRow['tahun_rekod'] ?? '');
        if (!empty($yr) && is_numeric($yr)) {
            $yearlyStats[$yr] = [
                'tahun' => $yr,
                'total' => (int)($gRow['total_diterima'] ?? 0),
                'lulus' => (int)($gRow['total_lulus'] ?? 0),
                'menunggu' => (int)($gRow['total_menunggu'] ?? 0),
                'kemaskini' => (int)($gRow['total_kemaskini'] ?? 0),
                'tolak' => (int)($gRow['total_tolak'] ?? 0),
            ];
        }
    }
}

if (empty($yearlyStats)) {
    $curY = date('Y');
    $yearlyStats[$curY] = [
        'tahun' => $curY,
        'total' => 0,
        'lulus' => 0,
        'menunggu' => 0,
        'kemaskini' => 0,
        'tolak' => 0
    ];
}

$grandTotalPermohonan = 0;
$grandTotalLulus = 0;
$grandTotalMenunggu = 0;
$grandTotalKemaskini = 0;
$grandTotalTolak = 0;
$maxTahun = '';
$maxVal = -1;

foreach ($yearlyStats as $yr => $d) {
    $grandTotalPermohonan += $d['total'];
    $grandTotalLulus += $d['lulus'];
    $grandTotalMenunggu += $d['menunggu'];
    $grandTotalKemaskini += $d['kemaskini'];
    $grandTotalTolak += $d['tolak'];
    if ($d['total'] > $maxVal) {
        $maxVal = $d['total'];
        $maxTahun = $yr;
    }
}
$avgPerYear = count($yearlyStats) > 0 ? round($grandTotalPermohonan / count($yearlyStats), 1) : 0;
$overallRate = $grandTotalPermohonan > 0 ? round(($grandTotalLulus / $grandTotalPermohonan) * 100, 1) : 0;

$chartLabels = array_values(array_map('strval', array_keys($yearlyStats)));
$chartTotals = array_values(array_column($yearlyStats, 'total'));
$chartLulus = array_values(array_column($yearlyStats, 'lulus'));
$chartMenunggu = array_values(array_column($yearlyStats, 'menunggu'));
$chartKemaskini = array_values(array_column($yearlyStats, 'kemaskini'));
$chartTolak = array_values(array_column($yearlyStats, 'tolak'));
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Graf Permohonan Mengikut Tahun - MPM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #e2e8f0;
            color: #1e293b;
            margin: 0;
            padding: 20px 0;
            font-size: 12px;
            line-height: 1.4;
        }

        .no-print-bar {
            max-width: 1050px;
            margin: 0 auto 16px auto;
            background: #ffffff;
            padding: 12px 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .sheet-container {
            max-width: 1050px;
            margin: 0 auto;
            background: #ffffff;
            padding: 28px 36px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #cbd5e1;
        }

        /* HEADER */
        .report-header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2.5px solid #0f766e;
            padding-bottom: 16px;
            position: relative;
        }

        .report-logo img {
            width: 80px;
            height: auto;
            max-height: 80px;
            object-fit: contain;
            margin-bottom: 6px;
        }

        .header-title {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .header-subtitle {
            margin: 4px 0 0 0;
            font-size: 14px;
            font-weight: 700;
            color: #0f766e;
            text-transform: uppercase;
        }

        .header-desc {
            margin: 2px 0 0 0;
            font-size: 11px;
            color: #64748b;
        }

        /* SUMMARY BOX */
        .filter-summary-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px 24px;
            justify-content: space-between;
            align-items: center;
            font-size: 11px;
        }

        .summary-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .summary-label {
            color: #64748b;
            font-weight: 600;
        }

        .summary-value {
            color: #0f172a;
            font-weight: 700;
            background: #ffffff;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #cbd5e1;
        }

        /* KPI GRID */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 22px;
        }

        .kpi-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 12px 14px;
            text-align: center;
        }

        .kpi-box.highlight {
            background: #f0fdf4;
            border-color: #86efac;
        }

        .kpi-val {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 2px;
        }

        .kpi-lbl {
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* CHART CONTAINER */
        .chart-box {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 22px;
        }

        .chart-title {
            font-size: 12.5px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* TABLE */
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            margin-bottom: 24px;
        }

        .report-table th, .report-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
        }

        .report-table thead th {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 700;
            text-align: center;
        }

        .report-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .report-table tfoot th {
            background: #e2e8f0;
            color: #0f172a;
            font-weight: 800;
        }

        /* SIGNATURE */
        .report-footer {
            margin-top: 36px;
            display: flex;
            justify-content: space-between;
            padding-top: 15px;
            page-break-inside: avoid;
        }

        .sign-box {
            width: 240px;
            text-align: center;
        }

        .sign-line {
            height: 48px;
            border-bottom: 1px dashed #64748b;
            margin-bottom: 6px;
        }

        .sign-title {
            font-weight: 700;
            color: #1e293b;
            font-size: 11px;
        }

        .sign-subtitle {
            font-size: 10px;
            color: #64748b;
        }

        /* PRINT STYLES */
        @media print {
            @page {
                size: portrait;
                margin: 10mm 12mm 10mm 12mm;
            }

            body {
                background: #ffffff !important;
                padding: 0 !important;
            }

            .no-print-bar {
                display: none !important;
            }

            .sheet-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
            }
        }
    </style>
</head>
<body>

    <!-- ACTION BAR (NO PRINT) -->
    <div class="no-print-bar">
        <div style="display: flex; align-items: center; gap: 8px;">
            <i class="bi bi-printer-fill text-success fs-5"></i>
            <span style="font-weight: 700; font-size: 13px;">Cetak Graf &amp; Laporan Jumlah Permohonan Mengikut Tahun</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" style="background: #0f766e; color: #ffffff; border: none; padding: 7px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px; font-size: 12px;">
                <i class="bi bi-printer"></i> Cetak Dokumen
            </button>
            <button onclick="window.close()" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; padding: 7px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 12px;">
                Tutup
            </button>
        </div>
    </div>

    <!-- SHEET CONTAINER -->
    <div class="sheet-container">

        <!-- HEADER -->
        <div class="report-header">
            <div class="report-logo">
                <img src="../assets/images/logo.png" alt="Logo MPM">
            </div>
            <h1 class="header-title">MAJLIS PERBANDARAN MUAR</h1>
            <h2 class="header-subtitle">LAPORAN &amp; ANALISIS GRAF JUMLAH PERMOHONAN BAZAR RAMADAN MENGIKUT TAHUN</h2>
            <p class="header-desc">Unit Pelesenan, Majlis Perbandaran Muar, Johor Darul Ta'zim</p>
        </div>

        <!-- SUMMARY BOX -->
        <div class="filter-summary-box">
            <div class="summary-item">
                <span class="summary-label">Tahun Liputan:</span>
                <span class="summary-value"><?= implode(', ', array_keys($yearlyStats)) ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Jumlah Rekod Keseluruhan:</span>
                <span class="summary-value" style="color: #0f766e;"><?= number_format($grandTotalPermohonan) ?> Permohonan</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Dijana Oleh:</span>
                <span class="summary-value"><?= htmlspecialchars($staffName) ?> (<?= htmlspecialchars($staffID) ?>)</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Tarikh Cetakan (24J):</span>
                <span class="summary-value" style="font-family: monospace;"><?= $tarikhMasaCetak ?></span>
            </div>
        </div>

        <!-- KPI SUMMARY -->
        <div class="kpi-grid">
            <div class="kpi-box">
                <div class="kpi-val"><?= number_format($grandTotalPermohonan) ?></div>
                <div class="kpi-lbl">Jumlah Permohonan</div>
            </div>
            <div class="kpi-box">
                <div class="kpi-val">Tahun <?= htmlspecialchars($maxTahun) ?></div>
                <div class="kpi-lbl">Tahun Tertinggi (<?= number_format($maxVal) ?>)</div>
            </div>
            <div class="kpi-box">
                <div class="kpi-val"><?= number_format($avgPerYear, 1) ?></div>
                <div class="kpi-lbl">Purata / Tahun</div>
            </div>
            <div class="kpi-box highlight">
                <div class="kpi-val" style="color: #059669;"><?= $overallRate ?>%</div>
                <div class="kpi-lbl" style="color: #059669;">Kadar Kelulusan (<?= number_format($grandTotalLulus) ?>)</div>
            </div>
        </div>

        <!-- VISUAL CHART -->
        <div class="chart-box">
            <div class="chart-title">
                <i class="bi bi-graph-up" style="color:#0f766e;"></i> Graf Garis Jumlah Permohonan Diterima Mengikut Tahun
            </div>
            <div style="height: 260px; width: 100%;">
                <canvas id="printChartCanvas"></canvas>
            </div>
        </div>

        <!-- TABULATED DATA -->
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 50px;">Bil.</th>
                    <th>Tahun Bazar</th>
                    <th>Jumlah Permohonan Diterima</th>
                    <th>Lulus</th>
                    <th>Tolak</th>
                    <th>Kadar Kelulusan (%)</th>
                </tr>
            </thead>
            <tbody>
                <?php $bil = 1; foreach ($yearlyStats as $yr => $data): ?>
                    <?php
                    $rate = $data['total'] > 0 ? round(($data['lulus'] / $data['total']) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td style="text-align: center;"><?= $bil++ ?></td>
                        <td style="text-align: center; font-weight: 700;">Tahun <?= htmlspecialchars($yr) ?></td>
                        <td style="text-align: center; font-weight: 700; color: #0f766e;"><?= number_format($data['total']) ?></td>
                        <td style="text-align: center; color: #16a34a; font-weight: 600;"><?= number_format($data['lulus']) ?></td>
                        <td style="text-align: center; color: #dc2626; font-weight: 600;"><?= number_format($data['tolak']) ?></td>
                        <td style="text-align: center; font-weight: 700;"><?= $rate ?>%</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2" style="text-align: right;">JUMLAH KESELURUHAN:</th>
                    <th style="text-align: center; color: #0f766e; font-size: 12px;"><?= number_format($grandTotalPermohonan) ?></th>
                    <th style="text-align: center; color: #16a34a; font-size: 12px;"><?= number_format($grandTotalLulus) ?></th>
                    <th style="text-align: center; color: #dc2626; font-size: 12px;"><?= number_format($grandTotalTolak) ?></th>
                    <th style="text-align: center; font-size: 12px;"><?= $overallRate ?>%</th>
                </tr>
            </tfoot>
        </table>

        <!-- FOOTER SIGNATURES -->
        <div class="report-footer">
            <div class="sign-box">
                <div class="sign-title">Disediakan Oleh:</div>
                <div class="sign-line"></div>
                <div class="sign-title"><?= htmlspecialchars($staffName) ?></div>
                <div class="sign-subtitle"><?= htmlspecialchars($_SESSION['user_jawatan'] ?? 'Pegawai Pelesenan') ?></div>
            </div>

            <div class="sign-box">
                <div class="sign-title">Disemak &amp; Disahkan Oleh:</div>
                <div class="sign-line"></div>
                <div class="sign-title">Ketua Unit Pelesenan</div>
                <div class="sign-subtitle">Majlis Perbandaran Muar</div>
            </div>
        </div>

    </div>

    <script>
        const chartLabels = <?= json_encode($chartLabels) ?>;
        const chartTotals = <?= json_encode($chartTotals) ?>;
        const chartLulus = <?= json_encode($chartLulus) ?>;
        const chartMenunggu = <?= json_encode($chartMenunggu) ?>;
        const chartKemaskini = <?= json_encode($chartKemaskini) ?>;
        const chartTolak = <?= json_encode($chartTolak) ?>;

        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('printChartCanvas').getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: chartLabels.map(y => 'Tahun ' + y),
                    datasets: [
                        {
                            label: 'Total Pemohon',
                            data: chartTotals,
                            borderColor: '#2563eb',
                            backgroundColor: 'rgba(37, 99, 235, 0.08)',
                            fill: true,
                            tension: 0.35,
                            borderWidth: 2.5,
                            pointBackgroundColor: '#2563eb',
                            pointRadius: 5
                        },
                        {
                            label: 'Total Lulus',
                            data: chartLulus,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.06)',
                            fill: false,
                            tension: 0.35,
                            borderWidth: 2,
                            pointBackgroundColor: '#10b981',
                            pointRadius: 5
                        },
                        {
                            label: 'Total Tolak',
                            data: chartTolak,
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239, 68, 68, 0.06)',
                            fill: false,
                            tension: 0.35,
                            borderWidth: 2,
                            pointBackgroundColor: '#ef4444',
                            pointRadius: 5
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                boxWidth: 12,
                                font: { size: 10.5, weight: 'bold' },
                                color: '#1e293b',
                                padding: 10
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10.5, weight: 'bold' }, color: '#1e293b' }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { stepSize: 1, font: { size: 10 }, color: '#475569' },
                            grid: { color: '#e2e8f0' },
                            title: {
                                display: true,
                                text: 'Bilangan Permohonan Diterima',
                                font: { size: 10, weight: 'bold' },
                                color: '#475569'
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>
