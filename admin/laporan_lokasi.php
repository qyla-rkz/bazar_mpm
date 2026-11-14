<?php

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

    if (
        $tahunDiminta !== '' &&
        in_array($tahunDiminta, $senaraiTahun, true)
    ) {
        $tahunDipilih = $tahunDiminta;
    } elseif (!empty($senaraiTahun)) {
        // Default kepada tahun terbaru yang mempunyai rekod.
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
                    COUNT(*) AS bil_dipohon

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
?>

<style>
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
</style>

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


        <a
            href="dashboard.php?page=laporan"
            class="back-button">

            <i class="bi bi-arrow-left"></i>

            Kembali

        </a>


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
                    — <?= laporanLokasiEscape($tahunDipilih) ?>
                </h3>

                <a
                    href="cetak_borang_lokasi.php?tahun=<?= urlencode($tahunDipilih) ?>"
                    target="_blank"
                    class="filter-button"
                    style="text-decoration:none;">
                    <i class="bi bi-printer"></i>
                    Cetak Borang
                </a>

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