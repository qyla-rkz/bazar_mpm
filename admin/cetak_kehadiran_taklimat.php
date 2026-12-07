<?php
/**
 * ============================================================
 * SENARAI KEHADIRAN SESI TAKLIMAT & PENGUNDIAN PETAK BAZAR
 * Majlis Perbandaran Muar (MPM)
 * ============================================================
 */

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}
if (empty($_SESSION['user_staf']) && empty($_SESSION['user_id'])) {
    header("Location: ../login_administrator.php");
    exit;
}

date_default_timezone_set('Asia/Kuala_Lumpur');
$tarikhMasaCetak = date('d/m/Y, h:i A');

// Dapatkan senarai tahun yang tersedia (gabungkan rekod permohonan, tetapan sesi & pengundian)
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

// Ambil tahun yang dipilih
$defaultY = $tahunList[0] ?? (string)date('Y');
$tahunDipilih = trim($_GET['tahun'] ?? $defaultY);
if (!in_array($tahunDipilih, $tahunList) && !preg_match('/^\d{4}$/', $tahunDipilih)) {
    $tahunDipilih = $defaultY;
}

// Ambil parameter tapisan
$lokasiDipilih = trim($_GET['lokasi'] ?? ($_GET['lokasi_filter'] ?? ''));
$jenisPetakDipilih = trim($_GET['jenis_petak'] ?? ($_GET['jenis_petak_filter'] ?? ''));
$kategoriDipilih = trim($_GET['kategori'] ?? ($_GET['kategori_filter'] ?? ''));

// Ambil maklumat tetapan pengundian bagi tahun berkenaan
$sesiUndi = null;
$sQuery = $conn->prepare("SELECT * FROM tetapan_pengundian WHERE tahun = ? ORDER BY tarikh_undi DESC, id DESC LIMIT 1");
if ($sQuery) {
    $sQuery->bind_param("s", $tahunDipilih);
    $sQuery->execute();
    $sRes = $sQuery->get_result();
    if ($sRes && $sRow = $sRes->fetch_assoc()) {
        $sesiUndi = $sRow;
    }
    $sQuery->close();
}

// Syarat tapisan peniaga
$whereClauses = ["p.status = 'Diluluskan'", "p.tahun_bazar = '{$conn->real_escape_string($tahunDipilih)}'"];
if ($lokasiDipilih !== '' && $lokasiDipilih !== 'Semua Lokasi') {
    $whereClauses[] = "p.lokasi_bazar = '{$conn->real_escape_string($lokasiDipilih)}'";
}
if ($jenisPetakDipilih !== '' && $jenisPetakDipilih !== 'Semua Jenis Petak') {
    $whereClauses[] = "p.pilihan_petak = '{$conn->real_escape_string($jenisPetakDipilih)}'";
}
if ($kategoriDipilih !== '' && $kategoriDipilih !== 'Semua Kategori') {
    $whereClauses[] = "p.kategori_jualan = '{$conn->real_escape_string($kategoriDipilih)}'";
}
$whereSql = implode(" AND ", $whereClauses);

// Kira kelayakan kuota tapak bagi setiap lokasi (siapa hantar dulu: created_at ASC, id ASC)
$quotaPrintData = getQuotaEligibilityData($conn, $tahunDipilih);

// Ambil senarai peniaga yang berstatus Diluluskan DAN LAYAK dalam kuota tapak lokasi
$senaraiPeniaga = [];
$pRes = $conn->query("
    SELECT p.id, p.no_rujukan, p.nama_penuh, p.no_kp, p.no_telefon, p.gmail, p.lokasi_bazar, p.pilihan_petak, p.kategori_jualan, p.tahun_bazar, p.no_undi, p.no_resit_pelbagai, p.created_at, COALESCE(pg.email, p.gmail) AS emel_rasmi
    FROM permohonan_bazar p
    LEFT JOIN peniaga pg ON pg.username = p.username
    WHERE {$whereSql}
    ORDER BY p.created_at ASC, p.id ASC
");
if ($pRes) {
    while ($row = $pRes->fetch_assoc()) {
        if (!empty($quotaPrintData['by_id'][(int)$row['id']]['is_layak'])) {
            $senaraiPeniaga[] = $row;
        }
    }
}
$totalRekod = count($senaraiPeniaga);
$startBil = 1;

function esc($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Senarai Kehadiran Taklimat &amp; Pengundian Petak Bazar <?= esc($tahunDipilih) ?> - Majlis Perbandaran Muar</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #eef2f1;
            color: #263b3a;
            font-size: 13px;
            line-height: 1.5;
        }

        /* TOOLBAR */
        .print-toolbar {
            width: 100%;
            padding: 12px 24px;
            background: #ffffff;
            border-bottom: 1px solid #dce5e2;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .toolbar-left, .toolbar-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
            border: 1px solid transparent;
        }

        .btn-back {
            background: #f1f5f9;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-back:hover { background: #e2e8f0; color: #0f172a; }

        .btn-print {
            background: #059669;
            color: #ffffff;
        }
        .btn-print:hover { background: #047857; }

        .form-select-year {
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            background: #ffffff;
        }

        /* PRINT AREA */
        .print-area {
            width: 100%;
            max-width: 1100px;
            margin: 25px auto 40px;
            padding: 35px 40px 45px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.06);
            border: 1px solid #dce5e2;
        }

        /* REPORT HEADER */
        .report-header {
            text-align: center;
            margin-bottom: 22px;
            position: relative;
        }

        .report-logo {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 10px;
        }

        .report-logo img {
            height: 75px;
            width: auto;
            object-fit: contain;
        }

        .report-header h1 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.8px;
            margin: 0 0 4px;
            text-transform: uppercase;
        }

        .report-header h2 {
            font-size: 15px;
            font-weight: 700;
            color: #059669;
            margin: 0 0 4px;
            text-transform: uppercase;
        }

        .report-header h3 {
            display: inline-block;
            font-size: 12.5px;
            font-weight: 700;
            color: #475569;
            margin: 4px 0 0;
            padding: 4px 16px;
            background: #f1f5f9;
            border-radius: 20px;
            letter-spacing: 0.5px;
        }

        .report-title-line {
            width: 100%;
            height: 2px;
            background: #059669;
            margin: 16px 0 20px;
        }

        /* INFO BOX */
        .report-info {
            display: flex;
            justify-content: space-between;
            align-items: stretch;
            gap: 20px;
            margin-bottom: 20px;
            padding: 14px 18px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #059669;
            border-radius: 8px;
            font-size: 12.5px;
            line-height: 1.7;
        }

        .report-info-left, .report-info-right {
            flex: 1;
        }
        .report-info-right {
            text-align: right;
        }

        .report-info strong {
            color: #0f172a;
            font-weight: 700;
        }

        /* TABLE */
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
            margin-bottom: 25px;
        }

        .attendance-table th, .attendance-table td {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            vertical-align: middle;
        }

        .attendance-table th {
            background: #f1f5f9;
            color: #1e293b;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            font-size: 10.5px;
            letter-spacing: 0.4px;
        }

        .attendance-table tbody tr:nth-child(even) {
            background: #fafbfc;
        }

        .col-bil { width: 35px; text-align: center; }
        .col-ref { width: 85px; text-align: center; font-family: monospace; font-weight: 700; color: #059669; }
        .col-nama { width: 22%; font-weight: 700; color: #0f172a; }
        .col-kp { width: 110px; text-align: center; font-family: monospace; }
        .col-tel { width: 100px; text-align: center; }
        .col-lokasi { width: 18%; }
        .col-kategori { width: 14%; }
        .col-petak { width: 75px; text-align: center; }
        .col-resit { width: 100px; text-align: center; }
        .col-tt { width: 95px; text-align: center; }

        .petak-box {
            display: inline-block;
            width: 50px;
            height: 22px;
            border: 1px dashed #94a3b8;
            border-radius: 4px;
            background: #ffffff;
        }

        .resit-box {
            display: inline-block;
            width: 75px;
            height: 22px;
            border: 1px dashed #94a3b8;
            border-radius: 4px;
            background: #ffffff;
        }

        .signature-line {
            display: inline-block;
            width: 80px;
            height: 28px;
            border-bottom: 1px solid #64748b;
        }

        /* SIGNATURE SECTION */
        .signature-section {
            margin-top: 35px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            page-break-inside: avoid;
        }

        .sign-box {
            width: 250px;
            text-align: center;
            font-size: 12px;
        }

        .sign-box-line {
            margin-top: 60px;
            border-bottom: 1px solid #0f172a;
            margin-bottom: 6px;
        }

        .report-footer {
            margin-top: 25px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 10.5px;
            color: #64748b;
        }

        /* PRINT STYLES */
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; }
            .print-area {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 10px 15px !important;
                border: none !important;
                box-shadow: none !important;
            }
            @page {
                size: A4 landscape;
                margin: 10mm 12mm 10mm 12mm;
            }
            .attendance-table th {
                background: #edf3f1 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .attendance-table tbody tr:nth-child(even) {
                background: #f8fafc !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

    <!-- TOOLBAR -->
    <div class="print-toolbar no-print">
        <div class="toolbar-left">
            <a href="dashboard.php?page=pengundian&tahun_filter=<?= urlencode($tahunDipilih) ?>" class="btn-action btn-back">
                <i class="bi bi-arrow-left"></i> Kembali ke Pengundian
            </a>
            <form method="GET" action="cetak_kehadiran_taklimat.php" class="m-0" style="display:inline-flex; align-items:center; gap:6px;">
                <label for="tahunSelect" style="font-size:12.5px; font-weight:700; color:#475569;">Tahun:</label>
                <select name="tahun" id="tahunSelect" class="form-select-year" onchange="this.form.submit()">
                    <?php foreach ($tahunList as $thn): ?>
                        <option value="<?= esc($thn) ?>" <?= ($thn == $tahunDipilih) ? 'selected' : '' ?>>
                            Tahun <?= esc($thn) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <div class="toolbar-right">
            <button type="button" class="btn-action btn-print" onclick="window.print()">
                <i class="bi bi-printer"></i> Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <!-- PRINT DOCUMENT -->
    <div class="print-area">
        <!-- HEADER -->
        <div class="report-header">
            <div class="report-logo">
                <img src="../assets/images/logo.png" alt="Logo Majlis Perbandaran Muar" onerror="this.style.display='none'">
            </div>
            <h1>Majlis Perbandaran Muar</h1>
            <h2>Senarai Kehadiran Sesi Taklimat &amp; Pengundian Petak Bazar Ramadan</h2>
            <h3>TAHUN BAZAR <?= esc($tahunDipilih) ?></h3>
            <div class="report-title-line"></div>
        </div>

        <!-- INFO SESI & CETAKAN -->
        <div class="report-info">
            <div class="report-info-left">
                <div><strong>Tahun Bazar:</strong> <?= esc($tahunDipilih) ?></div>
                <div><strong>Lokasi / Tempat:</strong> <?= esc(!empty($lokasiDipilih) ? $lokasiDipilih : 'Semua Tempat') ?></div>
                <div><strong>Jenis Petak:</strong> <?= esc(!empty($jenisPetakDipilih) ? $jenisPetakDipilih : 'Semua Petak') ?></div>
                <div><strong>Kategori Jualan:</strong> <?= esc(!empty($kategoriDipilih) ? $kategoriDipilih : 'Semua Kategori') ?></div>
                <?php if ($sesiUndi): ?>
                    <div><strong>Tarikh Sesi:</strong> <?= !empty($sesiUndi['tarikh_undi']) ? date('d/m/Y (l)', strtotime($sesiUndi['tarikh_undi'])) : 'Akan dimaklumkan' ?></div>
                    <div><strong>Masa &amp; Tempat:</strong> <?= !empty($sesiUndi['masa_mula']) ? date('h:i A', strtotime($sesiUndi['masa_mula'])) : '-' ?> - <?= !empty($sesiUndi['masa_tamat']) ? date('h:i A', strtotime($sesiUndi['masa_tamat'])) : '' ?>, <?= esc($sesiUndi['tempat_undi'] ?? '-') ?></div>
                <?php endif; ?>
            </div>
            <div class="report-info-right">
                <div><strong>Status Peniaga:</strong> Diluluskan &amp; Layak Dalam Kuota Tapak</div>
                <div><strong>Jumlah Peniaga Layak:</strong> <strong><?= count($senaraiPeniaga) ?> orang</strong></div>
                <div><strong>Tarikh Cetakan:</strong> <?= esc($tarikhMasaCetak) ?></div>
                <div><strong>Pegawai:</strong> <?= esc($_SESSION['user_nama'] ?? 'Pentadbir MPM') ?></div>
            </div>
        </div>

        <!-- TABLE KEHADIRAN -->
        <table class="attendance-table">
            <thead>
                <tr>
                    <th class="col-bil">Bil.</th>
                    <th class="col-ref">No. Rujukan</th>
                    <th class="col-nama">Nama Peniaga</th>
                    <th class="col-kp">No. Kad Pengenalan</th>
                    <th class="col-tel">No. Telefon</th>
                    <th class="col-lokasi">Lokasi Bazar</th>
                    <th class="col-petak-jenis" style="width: 85px; text-align: center;">Jenis Petak</th>
                    <th class="col-kategori">Kategori Jualan</th>
                    <th class="col-petak">No. Petak Dicabut</th>
                    <th class="col-resit">No. Resit Pelbagai</th>
                    <th class="col-tt">Tandatangan Kehadiran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($senaraiPeniaga)): ?>
                    <tr>
                        <td colspan="11" style="text-align:center; padding: 25px; color:#64748b;">
                            Tiada rekod peniaga berstatus "Diluluskan" bagi tapisan ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($senaraiPeniaga as $idx => $p): ?>
                        <?php $refCode = formatNoRujukan($p); ?>
                        <tr>
                            <td class="col-bil"><?= $startBil + $idx ?></td>
                            <td class="col-ref"><?= $refCode ?></td>
                            <td class="col-nama"><?= esc($p['nama_penuh']) ?></td>
                            <td class="col-kp"><?= esc($p['no_kp'] ?: '-') ?></td>
                            <td class="col-tel"><?= esc($p['no_telefon'] ?: '-') ?></td>
                            <td class="col-lokasi"><?= esc($p['lokasi_bazar']) ?></td>
                            <td class="col-petak-jenis" style="text-align: center; font-weight: 600;"><?= esc($p['pilihan_petak'] ?: '1 Petak') ?></td>
                            <td class="col-kategori"><?= esc($p['kategori_jualan']) ?></td>
                            <td class="col-petak">
                                <?php if (!empty($p['no_undi'])): ?>
                                    <strong style="font-family: monospace; font-size: 12px; color: #059669;">Petak <?= esc($p['no_undi']) ?></strong>
                                <?php else: ?>
                                    <span class="petak-box"></span>
                                <?php endif; ?>
                            </td>
                            <td class="col-resit">
                                <?php if (!empty($p['no_resit_pelbagai'])): ?>
                                    <strong style="font-family: monospace; font-size: 12px; color: #0f766e;"><?= esc($p['no_resit_pelbagai']) ?></strong>
                                <?php else: ?>
                                    <span class="resit-box"></span>
                                <?php endif; ?>
                            </td>
                            <td class="col-tt">
                                <span class="signature-line"></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- PENGESAHAN PEGAWAI BERTUGAS -->
        <div class="signature-section">
            <div class="sign-box">
                <div>Disediakan Oleh:</div>
                <div class="sign-box-line"></div>
                <div><strong>( Pegawai Pendaftaran MPM )</strong></div>
                <div style="font-size:11px; color:#64748b;">Tarikh: &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
            </div>
            <div class="sign-box">
                <div>Disahkan Oleh:</div>
                <div class="sign-box-line"></div>
                <div><strong>( Pegawai Penguasa Pengundian )</strong></div>
                <div style="font-size:11px; color:#64748b;">Majlis Perbandaran Muar</div>
            </div>
        </div>

        <!-- FOOTER -->
        <div class="report-footer">
            <div>Sistem Pengurusan Bazar Ramadan MPM (SMART BAZAR@MUAR) &copy; <?= date('Y') ?> Majlis Perbandaran Muar.</div>
            <div>Halaman Dokumen Rasmi Sesi Pengundian Petak</div>
        </div>
    </div>

</body>
</html>
