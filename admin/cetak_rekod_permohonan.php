<?php
/**
 * ============================================================
 * CETAK REKOD PERMOHONAN BAZAR RAMADAN (DILULUSKAN)
 * MAJLIS PERBANDARAN MUAR (MPM)
 * ============================================================
 * 
 * Boleh dicetak sama ada mempunyai tapisan (filter) atau tanpa tapisan.
 * Format masa: hh:mm:ss dlm sistem 24 jam (d/m/Y H:i:s).
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Sambungan database tidak tersedia. Sila semak config.php.');
}

// Semak log masuk admin / pentadbir (RBAC)
requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);
if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$tarikhMasaCetak = date('d/m/Y H:i:s'); // Format 24 jam

// Ambil parameter penapis
$tahun = isset($_GET['tahun']) ? trim($_GET['tahun']) : '';
$lokasi = isset($_GET['lokasi']) ? trim($_GET['lokasi']) : '';
$kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$jenis_petak = isset($_GET['jenis_petak']) ? trim($_GET['jenis_petak']) : '';
$statusParam = isset($_GET['status']) ? trim($_GET['status']) : '';
$kelayakanParam = isset($_GET['kelayakan']) ? strtolower(trim($_GET['kelayakan'])) : '';
$no_ic = isset($_GET['no_ic']) ? trim($_GET['no_ic']) : (isset($_GET['no_kp']) ? trim($_GET['no_kp']) : '');

$isOverallMode = (strtolower($statusParam) === 'overall' || strtolower($statusParam) === 'semua');

// Bina query
$sql = "
    SELECT
        id,
        no_rujukan,
        username,
        nama_penuh,
        no_kp,
        no_telefon,
        gmail,
        lokasi_bazar,
        lokasi_id,
        pilihan_petak,
        kategori_jualan,
        jenis_kategori_jualan,
        tahun_bazar,
        status,
        created_at,
        tarikh_semakan,
        disemak_oleh,
        no_resit_pelbagai,
        no_undi,
        tarikh_no_undi,
        status_kehadiran_undi,
        status_jual_semula,
        pembeli_jual_semula,
        no_resit_jual_semula
    FROM permohonan_bazar
    WHERE 1=1
";

$params = [];
$types = "";

$stLower = strtolower($statusParam);
if ($isOverallMode) {
    // Senarai Keseluruhan: semua status (Layak & Tidak Layak)
} elseif ($stLower === 'jualan_semula') {
    $sql .= " AND username LIKE 'jual_semula_%' ";
} elseif ($stLower === 'ditolak' || $stLower === 'tolak' || $stLower === 'tidak diluluskan') {
    $sql .= " AND status = 'Ditolak' ";
} elseif ($stLower === 'simpanan' || $stLower === 'tidak_layak' || $stLower === '' || $stLower === 'diluluskan' || $stLower === 'lulus' || $stLower === 'layak') {
    $sql .= " AND status = 'Diluluskan' ";
} else {
    $sql .= " AND status = ? ";
    $params[] = $statusParam;
    $types .= "s";
}

if ($tahun !== '') {
    $sql .= " AND tahun_bazar = ? ";
    $params[] = $tahun;
    $types .= "s";
}

if ($lokasi !== '') {
    $sql .= " AND (lokasi_bazar = ? OR lokasi_id = ?) ";
    $params[] = $lokasi;
    $params[] = $lokasi;
    $types .= "ss";
}

if ($kategori !== '') {
    $sql .= " AND kategori_jualan = ? ";
    $params[] = $kategori;
    $types .= "s";
}

if ($jenis_petak !== '' && $jenis_petak !== 'semua') {
    $sql .= " AND pilihan_petak = ? ";
    $params[] = $jenis_petak;
    $types .= "s";
}

if ($no_ic !== '') {
    $clean_ic = preg_replace('/[^0-9]/', '', $no_ic);
    if (!empty($clean_ic)) {
        $sql .= " AND (REPLACE(no_kp, '-', '') LIKE ? OR no_kp LIKE ?) ";
        $params[] = "%" . $clean_ic . "%";
        $params[] = "%" . $no_ic . "%";
        $types .= "ss";
    } else {
        $sql .= " AND no_kp LIKE ? ";
        $params[] = "%" . $no_ic . "%";
        $types .= "s";
    }
}

$sql .= " ORDER BY created_at ASC, id ASC ";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$quotaPrintRekod = getQuotaEligibilityData($conn, $tahun);

$rekodList = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $qInfo = $quotaPrintRekod['by_id'][(int)$row['id']] ?? [
            'is_layak' => false,
            'label' => 'Tidak Layak',
            'sebab' => '-'
        ];
        $row['_quota'] = $qInfo;

        if ($isOverallMode) {
            if ($kelayakanParam === 'layak' && !$qInfo['is_layak']) continue;
            if ($kelayakanParam === 'tidak_layak' && $qInfo['is_layak']) continue;
            $rekodList[] = $row;
        } elseif ($stLower === 'simpanan') {
            if (!empty($qInfo['is_simpanan'])) $rekodList[] = $row;
        } elseif ($stLower === 'tidak_layak') {
            if (!$qInfo['is_layak']) $rekodList[] = $row;
        } elseif ($stLower === '' || $stLower === 'diluluskan' || $stLower === 'lulus' || $stLower === 'layak') {
            if ($qInfo['is_layak']) $rekodList[] = $row;
        } else {
            $rekodList[] = $row;
        }
    }
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Rekod Permohonan Bazar Ramadan - Majlis Perbandaran Muar</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary: #0d9488;
            --primary-dark: #0f766e;
            --dark: #0f172a;
            --gray-700: #334155;
            --gray-500: #64748b;
            --gray-200: #e2e8f0;
            --gray-100: #f1f5f9;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f8fafc;
            color: #1e293b;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            font-size: 12px;
            line-height: 1.4;
        }

        /* TOOLBAR */
        .no-print-bar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #ffffff;
            border-bottom: 1px solid #cbd5e1;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        .bar-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .bar-actions {
            display: flex;
            gap: 10px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }

        .btn-print {
            background: var(--primary);
            color: #ffffff;
        }

        .btn-print:hover {
            background: var(--primary-dark);
        }

        .btn-back {
            background: #ffffff;
            color: #475569;
            border-color: #cbd5e1;
        }

        .btn-back:hover {
            background: #f1f5f9;
        }

        /* PRINT CONTAINER */
        .sheet-container {
            width: calc(100% - 32px);
            max-width: 1400px;
            margin: 20px auto;
            background: #ffffff;
            padding: 24px 26px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e2e8f0;
        }

        /* HEADER */
        .report-header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 16px;
            position: relative;
        }

        .report-logo img {
            width: 85px;
            height: auto;
            max-height: 85px;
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

        /* FILTER BADGES / SUMMARY */
        .filter-summary-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            margin-bottom: 16px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px 24px;
            justify-content: space-between;
            align-items: center;
            font-size: 11.5px;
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

        /* DATA TABLE */
        .table-responsive-wrap {
            width: 100%;
            overflow-x: auto;
            margin-bottom: 20px;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
            margin-bottom: 0;
        }

        .report-table th,
        .report-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 7px;
            vertical-align: middle;
            text-align: left;
        }

        .report-table th {
            background: #0f766e;
            color: #ffffff;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 9.8px;
            letter-spacing: 0.2px;
        }

        .report-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .report-table tbody tr:hover {
            background-color: #f1f5f9;
        }

        .col-bil {
            width: 35px;
            text-align: center !important;
            font-weight: 700;
        }

        .col-ic {
            font-family: 'JetBrains Mono', monospace;
            font-weight: 600;
            white-space: nowrap;
        }

        .col-time {
            font-family: 'JetBrains Mono', monospace;
            font-size: 10.5px;
            white-space: nowrap;
        }

        .badge-pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 700;
        }

        .badge-kat {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }

        .badge-petak {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        /* FOOTER SIGNATURE */
        .report-footer {
            margin-top: 30px;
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
            height: 50px;
            border-bottom: 1px dashed #64748b;
            margin-bottom: 8px;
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
                size: landscape;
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
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
            }

            .table-responsive-wrap {
                overflow: visible !important;
            }

            .report-table th {
                background-color: #0f766e !important;
                color: #ffffff !important;
            }

            .report-table tbody tr:nth-child(even) {
                background-color: #f8fafc !important;
            }
        }
    </style>
</head>
<body>

    <!-- FLOATING TOP BAR (NON-PRINTABLE) -->
    <div class="no-print-bar">
        <div class="bar-title">
            <i class="bi bi-printer text-teal"></i>
            <span>Pratonton Cetakan Rekod Permohonan</span>
        </div>
        <div class="bar-actions">
            <button onclick="window.print()" class="btn-action btn-print">
                <i class="bi bi-printer-fill"></i> Cetak Dokumen
            </button>
            <a href="javascript:window.close();" class="btn-action btn-back">
                <i class="bi bi-x-lg"></i> Tutup
            </a>
        </div>
    </div>

    <!-- PRINT CONTAINER -->
    <div class="sheet-container">
        
        <!-- HEADER MPM -->
        <div class="report-header">
            <div class="report-logo">
                <img src="../assets/images/logo.png" alt="Logo Majlis Perbandaran Muar">
            </div>
            <h1 class="header-title">MAJLIS PERBANDARAN MUAR</h1>
            <h2 class="header-subtitle">
                <?php
                if ($stLower === 'simpanan') {
                    echo 'LAPORAN SENARAI SIMPANAN PERMOHONAN BAZAR RAMADAN (LULUS - LUAR KUOTA)';
                } elseif ($statusParam === 'overall' || $statusParam === 'semua') {
                    echo 'LAPORAN REKOD KESELURUHAN PERMOHONAN BAZAR RAMADAN (OVERALL)';
                } else {
                    echo 'LAPORAN REKOD PERMOHONAN BAZAR RAMADAN (' . strtoupper(htmlspecialchars($statusParam)) . ')';
                }
                ?>
            </h2>
            <p class="header-desc">Unit Pelesenan, Majlis Perbandaran Muar, Johor Darul Ta'zim</p>
        </div>

        <!-- FILTER SUMMARY -->
        <div class="filter-summary-box">
            <div class="summary-item">
                <span class="summary-label">Tahun Bazar:</span>
                <span class="summary-value"><?= !empty($tahun) ? htmlspecialchars($tahun) : 'Semua Tahun' ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Lokasi / Tempat:</span>
                <span class="summary-value"><?= !empty($lokasi) ? htmlspecialchars($lokasi) : 'Semua Lokasi' ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Kategori:</span>
                <span class="summary-value"><?= !empty($kategori) ? htmlspecialchars($kategori) : 'Semua Kategori' ?></span>
            </div>
            <?php if (!empty($jenis_petak)): ?>
            <div class="summary-item">
                <span class="summary-label">Jenis Petak:</span>
                <span class="summary-value"><?= htmlspecialchars($jenis_petak) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($no_ic)): ?>
            <div class="summary-item">
                <span class="summary-label">Carian No. KP:</span>
                <span class="summary-value"><?= htmlspecialchars($no_ic) ?></span>
            </div>
            <?php endif; ?>
            <div class="summary-item">
                <span class="summary-label">Jumlah Rekod:</span>
                <span class="summary-value" style="color: #0f766e;"><?= count($rekodList) ?> Rekod</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Tarikh Cetakan (24J):</span>
                <span class="summary-value" style="font-family: monospace;"><?= $tarikhMasaCetak ?></span>
            </div>
        </div>

        <!-- TABLE -->
        <div class="table-responsive-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th class="col-bil"><?= $stLower === 'simpanan' ? 'Giliran' : 'Bil.' ?></th>
                    <th>Nama Pemohon</th>
                    <th>No. Kad Pengenalan</th>
                    <th><?= $stLower === 'simpanan' ? 'No. Telefon' : 'No. Telefon / E-mel' ?></th>
                    <th>Lokasi / Tempat Bazar</th>
                    <th>Kategori / Produk</th>
                    <th style="width: 75px; text-align: center;">Petak</th>
                    <th>Tarikh &amp; Masa Permohonan (24J)</th>
                    <th>Tarikh &amp; Masa Pengesahan Staff</th>
                    <th style="width: 90px; text-align: center;">Status</th>
                    <th style="width: 110px; text-align: center;">Kelayakan Tapak</th>
                    <?php if ($stLower !== 'simpanan'): ?>
                        <th style="width: 95px; text-align: center;">Kehadiran</th>
                        <th style="width: 85px; text-align: center;">No. Resit Pelbagai</th>
                        <th style="width: 80px; text-align: center;">No. Undi Petak</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rekodList)): ?>
                    <?php foreach ($rekodList as $idx => $row): ?>
                        <?php
                        $qInfoP = $row['_quota'] ?? ['is_layak' => false, 'label' => 'Tidak Layak', 'sebab' => '-'];
                        $ts = !empty($row['created_at']) && $row['created_at'] !== '0000-00-00' ? strtotime($row['created_at']) : 0;
                        $tarikh24h = $ts ? date('d/m/Y H:i:s', $ts) : '-';
                        ?>
                        <tr>
                            <td class="col-bil"><?= $stLower === 'simpanan' ? '#' . (int)($qInfoP['simpanan_rank'] ?? ($idx + 1)) : ($idx + 1) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($row['nama_penuh'] ?? '-') ?></strong>
                                <?php if (strpos((string)($row['username'] ?? ''), 'jual_semula_') === 0): ?>
                                    <span style="display:inline-block; background:#ede9fe; color:#6d28d9; border:1px solid #c4b5fd; font-size:9px; font-weight:700; padding:1px 6px; border-radius:4px; margin-left:4px;">Jualan Semula</span>
                                <?php endif; ?>
                                <div style="font-size: 9.5px; font-family: monospace; color: #0f766e; font-weight: 600;"><?= htmlspecialchars(formatNoRujukan($row)) ?></div>
                            </td>
                            <td class="col-ic"><?= htmlspecialchars($row['no_kp'] ?? '-') ?></td>
                            <td>
                                <div><?= htmlspecialchars($row['no_telefon'] ?? '-') ?></div>
                                <?php if ($stLower !== 'simpanan'): ?>
                                    <div style="font-size: 10px; color: #64748b; overflow-wrap: anywhere;"><?= htmlspecialchars($row['gmail'] ?? '-') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($row['lokasi_bazar'] ?? '-') ?></strong>
                            </td>
                            <td>
                                <span class="badge-pill badge-kat"><?= htmlspecialchars($row['kategori_jualan'] ?? '-') ?></span>
                                <?php if (!empty($row['jenis_kategori_jualan'])): ?>
                                    <div style="font-size: 10px; color: #475569; margin-top: 2px;">
                                        <?= htmlspecialchars($row['jenis_kategori_jualan']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <span class="badge-pill badge-petak"><?= htmlspecialchars($row['pilihan_petak'] ?? '1 Petak') ?></span>
                            </td>
                            <td class="col-time">
                                <?php if ($ts): ?>
                                    <div><strong><?= date('d/m/Y', $ts) ?></strong></div>
                                    <div style="color: #0f766e;"><?= date('H:i:s', $ts) ?></div>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td class="col-time">
                                <?php
                                $tsS = !empty($row['tarikh_semakan']) && $row['tarikh_semakan'] !== '0000-00-00' && $row['tarikh_semakan'] !== '0000-00-00 00:00:00' ? strtotime($row['tarikh_semakan']) : 0;
                                if ($tsS): ?>
                                    <div><strong><?= date('d/m/Y', $tsS) ?></strong></div>
                                    <div style="color: #059669;"><?= date('H:i:s', $tsS) ?></div>
                                    <?php if (!empty($row['disemak_oleh'])): ?>
                                        <div style="font-size: 9.5px; color: #64748b; margin-top: 1px;"><?= htmlspecialchars($row['disemak_oleh']) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <?php
                                $st = $row['status'] ?? '-';
                                $stColor = '#64748b';
                                $stText = $st;
                                if ($st === 'Diluluskan') {
                                    $stColor = '#15803d';
                                    $stText = 'Lulus';
                                } elseif ($st === 'Ditolak') {
                                    $stColor = '#b91c1c';
                                    $stText = 'Tolak';
                                } elseif ($st === 'Menunggu Semakan') {
                                    $stColor = '#b45309';
                                    $stText = 'Menunggu Semakan';
                                } elseif ($st === 'Perlu Kemaskini' || $st === 'Kemaskini') {
                                    $stColor = '#0369a1';
                                    $stText = 'Perlu Kemaskini';
                                }
                                ?>
                                <span style="font-weight:700; color: <?= $stColor ?>; font-size:10.5px;"><?= htmlspecialchars($stText) ?></span>
                            </td>
                            <td style="text-align: center;">
                                <?php if (!empty($qInfoP['is_layak'])): ?>
                                    <div style="font-weight:700; color: #15803d; font-size:10.5px;"><?= htmlspecialchars($qInfoP['label'] ?? 'Layak') ?></div>
                                    <div style="font-size: 9px; color: #475569;"><?= htmlspecialchars($qInfoP['sebab'] ?? '') ?></div>
                                <?php elseif (!empty($qInfoP['is_simpanan'])): ?>
                                    <div style="font-weight:700; color: #b45309; font-size:10.5px;">Simpanan</div>
                                    <div style="font-size: 9px; color: #64748b;"><?= htmlspecialchars($qInfoP['sebab'] ?? 'Lulus - Luar Kuota') ?></div>
                                <?php else: ?>
                                    <div style="font-weight:700; color: #b91c1c; font-size:10.5px;">Tidak Layak</div>
                                    <div style="font-size: 9px; color: #64748b;"><?= htmlspecialchars($qInfoP['sebab'] ?? '') ?></div>
                                <?php endif; ?>
                            </td>
                            <?php if ($stLower !== 'simpanan'): ?>
                                <?php
                                $kStatusP = trim((string)($row['status_kehadiran_undi'] ?? 'Belum Disahkan'));
                                $noResitP = trim((string)($row['no_resit_pelbagai'] ?? ''));
                                $noUndiP = trim((string)($row['no_undi'] ?? ''));
                                $isHadirP = ($kStatusP === 'Hadir' || $noUndiP !== '');
                                $isSoldP = (($row['status_jual_semula'] ?? 'Tersedia') === 'Telah Dijual Semula');
                                ?>
                                <td style="text-align: center;">
                                    <?php if ($kStatusP === 'Tidak Hadir'): ?>
                                        <div style="font-weight:700; color:#b91c1c; font-size:10px;">Tidak Hadir</div>
                                        <div style="font-size:8.5px; color:#6d28d9;"><?= $isSoldP ? 'Dijual Semula: ' . htmlspecialchars($row['pembeli_jual_semula'] ?? '-') : 'Dijual Semula' ?></div>
                                    <?php elseif ($isHadirP && $noResitP !== ''): ?>
                                        <div style="font-weight:700; color:#15803d; font-size:10px;">Hadir (Sah)</div>
                                    <?php elseif ($isHadirP && $noResitP === ''): ?>
                                        <div style="font-weight:700; color:#b45309; font-size:10px;">Hadir - Tidak Berminat</div>
                                        <div style="font-size:8.5px; color:#6d28d9;"><?= $isSoldP ? 'Dijual Semula: ' . htmlspecialchars($row['pembeli_jual_semula'] ?? '-') : 'Tiada Resit / Dijual Semula' ?></div>
                                    <?php else: ?>
                                        <span style="color:#64748b;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-weight: 600;">
                                    <?php if ($noResitP !== ''): ?>
                                        <?= htmlspecialchars($noResitP) ?>
                                    <?php elseif ($isSoldP && !empty($row['no_resit_jual_semula'])): ?>
                                        <div><?= htmlspecialchars($row['no_resit_jual_semula']) ?></div>
                                        <div style="font-size:8px; color:#6d28d9;">(Jualan Semula)</div>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-weight: 700; color: #0f766e;">
                                    <?= $noUndiP !== '' ? ('Petak ' . htmlspecialchars($noUndiP)) : '-' ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= $stLower === 'simpanan' ? 11 : 14 ?>" style="text-align: center; padding: 30px; color: #64748b;">
                            <i class="bi bi-info-circle" style="font-size: 18px; display: block; margin-bottom: 6px;"></i>
                            Tiada rekod permohonan yang sepadan dengan tapisan yang dipilih.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>

        <!-- FOOTER SIGNATURE -->
        <div class="report-footer">
            <div class="sign-box">
                <div class="sign-line"></div>
                <div class="sign-title">Disediakan Oleh:</div>
                <div class="sign-subtitle"><?= htmlspecialchars($_SESSION['user_nama'] ?? 'Pegawai Bertugas') ?></div>
                <div class="sign-subtitle">Unit Pelesenan MPM</div>
            </div>
            <div class="sign-box">
                <div class="sign-line"></div>
                <div class="sign-title">Disemak &amp; Disahkan Oleh:</div>
                <div class="sign-subtitle">Ketua Bahagian Pelesenan</div>
                <div class="sign-subtitle">Majlis Perbandaran Muar</div>
            </div>
        </div>

    </div>

</body>
</html>
