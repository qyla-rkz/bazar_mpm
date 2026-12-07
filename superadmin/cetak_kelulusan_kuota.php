<?php
/**
 * CETAK SENARAI KELAYAKAN HAD KUOTA PETAK MENGIKUT MASA PERMOHONAN
 * MAJLIS PERBANDARAN MUAR (MPM)
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_staf']) && empty($_SESSION['user_id'])) {
    header("Location: ../login_administrator.php");
    exit;
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$tarikhMasaCetak = date('d/m/Y H:i:s');

$lokasiId = isset($_GET['lokasi_id']) ? (int)$_GET['lokasi_id'] : 0;
$tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');

// Dapatkan maklumat lokasi
$namaLokasi = 'Semua Lokasi';
if ($lokasiId > 0) {
    $lStmt = $conn->prepare("SELECT nama_lokasi FROM lokasi_bazar WHERE id = ? LIMIT 1");
    $lStmt->bind_param("i", $lokasiId);
    $lStmt->execute();
    $lRes = $lStmt->get_result()->fetch_assoc();
    if ($lRes) {
        $namaLokasi = $lRes['nama_lokasi'];
    }
    $lStmt->close();
}

// Dapatkan had kuota kategori
$k1Had = 0;
$k2Had = 0;
$kbHad = 0;
$jmlPetak = 0;

if ($lokasiId > 0) {
    $qStmt = $conn->prepare("SELECT kuota_1petak, kuota_2petak, kuota_berbakar, jumlah_petak FROM petak_tahunan WHERE lokasi_id = ? AND tahun = ? LIMIT 1");
    $qStmt->bind_param("ii", $lokasiId, $tahun);
    $qStmt->execute();
    $qRes = $qStmt->get_result()->fetch_assoc();
    if ($qRes) {
        $k1Had = (int)$qRes['kuota_1petak'];
        $k2Had = (int)$qRes['kuota_2petak'];
        $kbHad = (int)$qRes['kuota_berbakar'];
        $jmlPetak = (int)$qRes['jumlah_petak'];
    }
    $qStmt->close();
}

// Ambil semua permohonan disusun mengikut MASA created_at ASC
$sql = "SELECT id, nama_penuh, no_kp, no_telefon, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, created_at 
        FROM permohonan_bazar 
        WHERE lokasi_id = ? AND tahun_bazar = ? 
        ORDER BY created_at ASC, id ASC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $lokasiId, $tahun);
$stmt->execute();
$res = $stmt->get_result();

$applicants = [];
$r1 = 0;
$r2 = 0;
$rb = 0;

while ($row = $res->fetch_assoc()) {
    $pilihan = trim((string)$row['pilihan_petak']);
    $katJualan = trim((string)$row['kategori_jualan']);

    if (strpos($pilihan, '2') !== false) {
        $cat = '2 Petak';
        $r2++;
        $rank = $r2;
        $maxQuota = $k2Had;
    } elseif (stripos($pilihan, 'Bakar') !== false || stripos($katJualan, 'Bakar') !== false) {
        $cat = 'Berbakar';
        $rb++;
        $rank = $rb;
        $maxQuota = $kbHad;
    } else {
        $cat = '1 Petak';
        $r1++;
        $rank = $r1;
        $maxQuota = $k1Had;
    }

    $row['kategori_standard'] = $cat;
    $row['rank_in_cat'] = $rank;
    $row['max_quota'] = $maxQuota;
    $row['is_eligible'] = ($maxQuota > 0 && $rank <= $maxQuota);

    $applicants[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Senarai Kelayakan Had Kuota Petak - <?= htmlspecialchars($namaLokasi) ?> (<?= $tahun ?>)</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 20px;
            background: #f1f5f9;
            color: #0f172a;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .action-bar {
            max-width: 1050px;
            margin: 0 auto 20px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #ffffff;
            padding: 12px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        .btn-print {
            background: #00897b;
            color: #ffffff;
            border: none;
            padding: 8px 18px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 13.5px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-close-win {
            background: #e2e8f0;
            color: #334155;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
        }
        .sheet-container {
            max-width: 1050px;
            margin: 0 auto;
            background: #ffffff;
            padding: 35px 40px;
            border-radius: 12px;
            box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        }
        .report-header {
            text-align: center;
            border-bottom: 2.5px solid #00897b;
            padding-bottom: 14px;
            margin-bottom: 18px;
        }
        .report-logo img {
            height: 65px;
            margin-bottom: 8px;
        }
        .header-title {
            font-size: 18px;
            font-weight: 800;
            margin: 0;
            letter-spacing: 0.5px;
            color: #0f172a;
        }
        .header-subtitle {
            font-size: 14px;
            font-weight: 700;
            margin: 4px 0;
            color: #00897b;
        }
        .header-desc {
            font-size: 11px;
            color: #64748b;
            margin: 0;
        }
        .filter-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 16px;
            margin-bottom: 18px;
            font-size: 12px;
        }
        .summary-item strong {
            display: block;
            color: #64748b;
            font-size: 10.5px;
            text-transform: uppercase;
        }
        .summary-item span {
            font-weight: 700;
            color: #0f172a;
            font-size: 13px;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
            margin-bottom: 25px;
        }
        .report-table th, .report-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
            text-align: left;
        }
        .report-table th {
            background: #e6f4f2 !important;
            color: #004d40;
            font-weight: 700;
            text-align: center;
        }
        .text-center { text-align: center !important; }
        .badge-layak {
            background: #dcfce7 !important;
            color: #15803d !important;
            border: 1px solid #86efac;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
            font-size: 10.5px;
        }
        .badge-menunggu {
            background: #fef3c7 !important;
            color: #b45309 !important;
            border: 1px solid #fcd34d;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
            font-size: 10.5px;
        }
        .signature-section {
            margin-top: 35px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            font-size: 11.5px;
            page-break-inside: avoid;
        }
        .sig-box {
            border-top: 1px solid #94a3b8;
            padding-top: 6px;
            margin-top: 50px;
        }
        @media print {
            body { padding: 0; background: #fff; }
            .action-bar { display: none; }
            .sheet-container { box-shadow: none; padding: 15px; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="action-bar">
        <div>
            <strong>Laporan Kelayakan Kuota Petak Bazar</strong> &bull; <?= htmlspecialchars($namaLokasi) ?> (<?= $tahun ?>)
        </div>
        <div style="display:flex; gap:10px;">
            <button class="btn-print" onclick="window.print()"><i class="bi bi-printer"></i> Cetak Dokumen</button>
            <a href="javascript:window.close()" class="btn-close-win">Tutup</a>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-header">
            <div class="report-logo">
                <img src="../assets/images/logo.png" alt="Logo MPM">
            </div>
            <h1 class="header-title">MAJLIS PERBANDARAN MUAR</h1>
            <h2 class="header-subtitle">SENARAI KELAYAKAN HAD KUOTA PETAK BAZAR RAMADAN MENGIKUT MASA</h2>
            <p class="header-desc">Disusun Berdasarkan Masa Pendaftaran (First Come, First Served) Mengikut Had Kategori yang Ditetapkan</p>
        </div>

        <div class="filter-summary-grid">
            <div class="summary-item">
                <strong>Lokasi Bazar:</strong>
                <span><?= htmlspecialchars($namaLokasi) ?></span>
            </div>
            <div class="summary-item">
                <strong>Tahun Bazar:</strong>
                <span><?= $tahun ?></span>
            </div>
            <div class="summary-item">
                <strong>Had Kuota Kategori:</strong>
                <span>1 Petak: <?= $k1Had ?> | 2 Petak: <?= $k2Had ?> | Bakar: <?= $kbHad ?></span>
            </div>
            <div class="summary-item">
                <strong>Tarikh Cetakan (24J):</strong>
                <span style="font-family:'JetBrains Mono', monospace; font-size:12px;"><?= $tarikhMasaCetak ?></span>
            </div>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 45px;">No.</th>
                    <th style="width: 140px;">Masa Permohonan (24J)</th>
                    <th>Nama Peniaga</th>
                    <th style="width: 110px;">No. Kad Pengenalan</th>
                    <th style="width: 85px;">Kategori</th>
                    <th>Kategori Jualan</th>
                    <th style="width: 90px;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($applicants)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding: 25px; color:#64748b;">
                            Tiada permohonan direkodkan untuk lokasi dan tahun ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    foreach ($applicants as $row): 
                        $time24 = date('d/m/Y H:i:s', strtotime($row['created_at']));
                    ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td class="text-center" style="font-family:'JetBrains Mono', monospace; font-size:11px;"><?= $time24 ?></td>
                            <td><strong><?= htmlspecialchars($row['nama_penuh']) ?></strong></td>
                            <td class="text-center" style="font-family:'JetBrains Mono', monospace;"><?= htmlspecialchars($row['no_kp']) ?></td>
                            <td class="text-center"><strong><?= htmlspecialchars($row['kategori_standard']) ?></strong></td>
                            <td><?= htmlspecialchars($row['kategori_jualan']) ?></td>
                            <td class="text-center"><?= htmlspecialchars($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="signature-section">
            <div>
                <p style="margin:0; font-weight:700;">Disediakan Oleh:</p>
                <div class="sig-box">
                    <strong>Pegawai Pelesenan Bazar</strong><br>
                    Majlis Perbandaran Muar
                </div>
            </div>
            <div>
                <p style="margin:0; font-weight:700;">Disahkan &amp; Diluluskan Oleh:</p>
                <div class="sig-box">
                    <strong>Ketua Jabatan Pelesenan</strong><br>
                    Majlis Perbandaran Muar
                </div>
            </div>
        </div>
    </div>
</body>
</html>
