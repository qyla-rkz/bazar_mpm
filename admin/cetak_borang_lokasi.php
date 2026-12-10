<?php

/**
 * ============================================================
 * CETAK BORANG / LAPORAN LOKASI BAZAR RAMADAN
 * ============================================================
 *
 * Fungsi:
 * - Paparkan laporan rasmi dalam format A4
 * - Boleh terus Print / Save as PDF
 * - Data berdasarkan tahun_bazar yang dipilih
 * - Bil. Petak MPM berdasarkan petak_tahunan
 * - Bil. Dipohon = permohonan berstatus Diluluskan sahaja
 * - Kekosongan = Bil. Petak MPM - Bil. Dipohon
 *
 * URL contoh:
 * cetak_borang_lokasi.php?tahun=2027
 * ============================================================
 */

// ============================================================
// 1. DATABASE
// ============================================================

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../api/config.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Sambungan database tidak tersedia. Sila semak config.php.');
}

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);


// ============================================================
// 2. FUNGSI ESCAPE
// ============================================================

if (!function_exists('cetakLaporanEscape')) {

    function cetakLaporanEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}


// ============================================================
// 3. AMBIL TAHUN
// ============================================================

$tahunDipilih = isset($_GET['tahun'])
    ? trim((string)$_GET['tahun'])
    : '';


// Jika tahun kosong
if ($tahunDipilih === '') {
    die('Tahun Bazar Ramadan tidak ditentukan.');
}


// ============================================================
// 4. DATA LAPORAN
// ============================================================

$senaraiLokasi = [];

$jumlahPetakMPM = 0;
$jumlahDipohon = 0;
$jumlahKekosongan = 0;

$ralatLaporan = '';


// Tarikh cetakan
date_default_timezone_set('Asia/Kuala_Lumpur');

$tarikhMasaCetak = date('d/m/Y, h:i A');

try {

    // ========================================================
    // 4.1 DAPATKAN DATA LOKASI
    // ========================================================

    $sqlLokasi = "

        SELECT

            l.id,

            l.nama_lokasi,

            COALESCE(
                pt.jumlah_petak,
                0
            ) AS bil_petak_mpm,

            COALESCE(
                pb.bil_dipohon,
                0
            ) AS bil_dipohon,

            (
                COALESCE(
                    pt.jumlah_petak,
                    0
                )
                -
                COALESCE(
                    pb.bil_dipohon,
                    0
                )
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

        ORDER BY
            l.nama_lokasi ASC

    ";


    $stmtLokasi = $conn->prepare($sqlLokasi);


    if (!$stmtLokasi) {

        throw new Exception(
            'Gagal menyediakan query lokasi.'
        );
    }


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


        $jumlahPetakMPM +=
            $row['bil_petak_mpm'];


        $jumlahDipohon +=
            $row['bil_dipohon'];


        $jumlahKekosongan +=
            $row['kekosongan'];
    }


    $stmtLokasi->close();
} catch (Throwable $e) {

    error_log(
        'Cetak Laporan Lokasi Bazar: '
            . $e->getMessage()
    );


    $ralatLaporan =
        'Laporan tidak dapat dipaparkan. '
        . 'Sila semak struktur database dan konfigurasi sistem.';
}

?>

<!DOCTYPE html>

<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Laporan Lokasi Bazar Ramadan
        <?= cetakLaporanEscape($tahunDipilih) ?>
    </title>


    <!-- Bootstrap Icons -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>
        /* =====================================================
       RESET
    ===================================================== */

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            font-family:
                Arial,
                Helvetica,
                sans-serif;

            background: #eef2f1;

            color: #263b3a;

            font-size: 14px;

            line-height: 1.5;
        }


        /* =====================================================
       PRINT TOOLBAR
    ===================================================== */

        .print-toolbar {
            width: 100%;

            padding: 14px 20px;

            background: rgba(255, 255, 255, 0.97);

            border-bottom: 1px solid #dce5e2;

            display: flex;

            justify-content: center;

            align-items: center;

            gap: 10px;

            position: sticky;

            top: 0;

            z-index: 1000;

            box-shadow:
                0 2px 10px rgba(0, 0, 0, 0.04);
        }


        .print-button,
        .back-button {
            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            min-height: 42px;

            padding: 10px 18px;

            border-radius: 9px;

            font-size: 14px;

            font-weight: 700;

            cursor: pointer;

            transition:
                background 0.2s ease,
                border-color 0.2s ease,
                transform 0.2s ease;

            text-decoration: none;
        }


        .print-button {
            border: 1px solid #24796b;

            background: #24796b;

            color: #ffffff;
        }


        .print-button:hover {
            background: #1b6257;

            border-color: #1b6257;

            transform: translateY(-1px);
        }


        .back-button {
            border: 1px solid #d1d9d6;

            background: #ffffff;

            color: #3f4d4a;
        }


        .back-button:hover {
            background: #f4f7f6;

            border-color: #b9c8c3;

            color: #24796b;
        }


        /* =====================================================
       A4 PAGE
    ===================================================== */

        .print-area {
            width: 210mm;

            min-height: 297mm;

            margin: 24px auto;

            padding: 17mm 16mm 20mm;

            background: #ffffff;

            border: 1px solid #e2e8e5;

            box-shadow:
                0 8px 30px rgba(35, 61, 56, 0.09);

            position: relative;
        }


        /* =====================================================
       HEADER
    ===================================================== */

        .report-header {
            text-align: center;

            margin-bottom: 22px;
        }


        .report-logo {
            margin-bottom: 10px;
        }


        .report-logo img {
            width: 105px;

            max-height: 105px;

            height: auto;

            object-fit: contain;
        }


        .report-header h1 {
            margin: 0;

            font-size: 21px;

            line-height: 1.3;

            font-weight: 800;

            color: #000000;

            letter-spacing: 0.5px;
        }


        .report-header h2 {
            margin: 5px 0 0;

            font-size: 17px;

            line-height: 1.35;

            font-weight: 800;

            color: #000000;

            letter-spacing: 0.4px;

            text-transform: uppercase;
        }


        .report-header h3 {
            display: inline-block;

            margin: 9px 0 0;

            padding: 5px 14px;

            border-radius: 6px;

            background: #f0f7f5;

            color: #3f514d;

            font-size: 14px;

            line-height: 1.4;

            font-weight: 700;

            letter-spacing: 0.3px;
        }


        .report-title-line {
            width: 100%;

            height: 3px;

            margin-top: 15px;

            background:
                linear-gradient(to right,
                    #24796b 0%,
                    #24796b 72%,
                    #d9a900 72%,
                    #d9a900 100%);

            border-radius: 5px;
        }


        /* =====================================================
       REPORT INFORMATION
    ===================================================== */

        .report-info {
            display: flex;

            justify-content: space-between;

            align-items: flex-start;

            gap: 30px;

            margin-bottom: 15px;

            padding: 11px 13px;

            background: #f8faf9;

            border: 1px solid #e0e8e5;

            border-left: 4px solid #24796b;

            border-radius: 7px;

            font-size: 12px;

            line-height: 1.7;

            color: #596966;
        }


        .report-info-left,
        .report-info-right {
            flex: 1;
        }


        .report-info-right {
            text-align: right;
        }


        .report-info strong {
            color: #263b3a;

            font-weight: 700;
        }


        /* =====================================================
       TABLE WRAPPER
    ===================================================== */

        .table-wrapper {
            width: 100%;
        }


        /* =====================================================
       TABLE
    ===================================================== */

        .report-table {
            width: 100%;

            border-collapse: collapse;

            table-layout: fixed;

            border: 1px solid #b8c9c4;

            background: #ffffff;
        }


        /* TABLE HEADER */

        .report-table thead th {
            background: #e9f2ef;

            color: #263b3a;

            border: 1px solid #b8c9c4;

            padding: 11px 8px;

            font-size: 11px;

            line-height: 1.35;

            font-weight: 800;

            text-align: center;

            vertical-align: middle;

            letter-spacing: 0.2px;

            text-transform: uppercase;
        }


        /* TABLE BODY */

        .report-table tbody td {
            border: 1px solid #d7e0dd;

            padding: 10px 9px;

            font-size: 12px;

            line-height: 1.45;

            vertical-align: middle;

            color: #334743;

            background: #ffffff;
        }


        /* ZEBRA */

        .report-table tbody tr:nth-child(even):not(.total-row) td {
            background: #fbfcfc;
        }


        /* COLUMN WIDTH */

        .report-table th:nth-child(1),
        .report-table td:nth-child(1) {
            width: 9%;

            text-align: center;
        }


        .report-table th:nth-child(2),
        .report-table td:nth-child(2) {
            width: 43%;

            text-align: left;
        }


        .report-table th:nth-child(3),
        .report-table td:nth-child(3) {
            width: 16%;

            text-align: center;
        }


        .report-table th:nth-child(4),
        .report-table td:nth-child(4) {
            width: 16%;

            text-align: center;
        }


        .report-table th:nth-child(5),
        .report-table td:nth-child(5) {
            width: 16%;

            text-align: center;
        }


        /* =====================================================
       LOCATION NAME
    ===================================================== */

        .location-name {
            font-size: 12.5px !important;

            font-weight: 700;

            color: #263b3a !important;
        }


        /* =====================================================
       NUMBER
    ===================================================== */

        .number-cell {
            text-align: center;

            font-size: 13px !important;

            font-weight: 700;

            color: #263b3a;
        }


        /* =====================================================
       KEKOSONGAN
    ===================================================== */

        .empty-value {
            color: #167044 !important;

            font-weight: 800 !important;
        }


        .negative-value {
            color: #b42318 !important;

            font-weight: 800 !important;
        }


        /* =====================================================
       TOTAL ROW
    ===================================================== */

        .total-row td {
            background: #edf5f2 !important;

            color: #203a35;

            font-size: 13px !important;

            font-weight: 800;

            padding-top: 12px;

            padding-bottom: 12px;

            border-top: 2px solid #24796b;

            border-bottom: 2px solid #24796b;
        }


        .total-row td:first-child {
            letter-spacing: 0.3px;
        }


        /* =====================================================
       EMPTY STATE
    ===================================================== */

        .empty-state {
            padding: 28px 15px !important;

            text-align: center;

            font-size: 14px !important;

            color: #6b7774 !important;

            background: #fafcfb !important;
        }


        /* =====================================================
       REPORT FOOTER
    ===================================================== */

        .report-footer {
            margin-top: 20px;

            padding-top: 11px;

            border-top: 1px solid #d7e0dd;

            display: flex;

            justify-content: space-between;

            align-items: flex-start;

            gap: 20px;

            font-size: 10.5px;

            line-height: 1.5;

            color: #6b7774;
        }


        .footer-left {
            text-align: left;
        }


        .footer-left strong {
            color: #475954;
        }


        /* =====================================================
       ERROR
    ===================================================== */

        .report-error {
            padding: 16px;

            border: 1px solid #f0b4b4;

            background: #fff5f5;

            color: #991b1b;

            border-radius: 8px;

            font-size: 13px;
        }


        /* =====================================================
       PRINT
    ===================================================== */

        @media print {

            @page {
                size: A4 portrait;

                margin: 11mm 12mm 12mm;
            }


            html,
            body {
                width: 210mm;

                background: #ffffff;
            }


            body {
                margin: 0;

                padding: 0;

                font-size: 13px;

                color: #222222;
            }


            .no-print {
                display: none !important;
            }


            .print-area {
                width: 100%;

                min-height: auto;

                margin: 0;

                padding: 0;

                border: 0;

                box-shadow: none;

                background: #ffffff;
            }


            /* HEADER PRINT */

            .report-header {
                margin-bottom: 17px;
            }


            .report-logo img {
                width: 100px;
            }


            .report-header h1 {
                font-size: 20px;
            }


            .report-header h2 {
                font-size: 16px;
            }


            .report-header h3 {
                font-size: 13px;

                background: #f3f6f5;
            }


            /* INFO PRINT */

            .report-info {
                padding: 9px 11px;

                margin-bottom: 12px;

                font-size: 11px;

                background: #ffffff;
            }


            /* TABLE PRINT */

            .report-table {
                width: 100%;
            }


            .report-table thead {
                display: table-header-group;
            }


            .report-table thead th {
                padding: 9px 7px;

                font-size: 10.5px;

                background: #edf3f1 !important;

                -webkit-print-color-adjust: exact;

                print-color-adjust: exact;
            }


            .report-table tbody td {
                padding: 9px 8px;

                font-size: 11.5px;
            }


            .location-name {
                font-size: 12px !important;
            }


            .number-cell {
                text-align: center;

                font-size: 12px !important;
            }


            .total-row td {
                padding-top: 10px;

                padding-bottom: 10px;

                font-size: 12px !important;

                background: #edf5f2 !important;

                -webkit-print-color-adjust: exact;

                print-color-adjust: exact;
            }


            .report-table tr {
                page-break-inside: avoid;

                break-inside: avoid;
            }


            .report-footer {
                margin-top: 15px;

                font-size: 9.5px;
            }


            /* KEEP IMPORTANT COLOURS */

            .report-title-line {
                -webkit-print-color-adjust: exact;

                print-color-adjust: exact;
            }


            .report-header h3 {
                -webkit-print-color-adjust: exact;

                print-color-adjust: exact;
            }


            .empty-value,
            .negative-value {
                -webkit-print-color-adjust: exact;

                print-color-adjust: exact;
            }

        }


        /* =====================================================
       SCREEN - LARGE EMPTY PAGE
       如果资料很少，视觉上不要显得太小
    ===================================================== */

        @media screen and (min-width: 801px) {

            .print-area {
                min-height: 297mm;
            }

        }


        /* =====================================================
       MOBILE
    ===================================================== */

        @media screen and (max-width: 800px) {

            body {
                background: #eef2f1;
            }


            .print-toolbar {
                padding: 10px;

                position: sticky;

                gap: 7px;
            }


            .print-button,
            .back-button {
                min-height: 40px;

                padding: 9px 13px;

                font-size: 13px;
            }


            .print-area {
                width: calc(100% - 20px);

                min-height: auto;

                margin: 10px;

                padding: 25px 18px;

                border-radius: 8px;
            }


            .report-logo img {
                width: 90px;
            }


            .report-header h1 {
                font-size: 18px;
            }


            .report-header h2 {
                font-size: 15px;
            }


            .report-header h3 {
                font-size: 13px;
            }


            .report-info {
                flex-direction: column;

                gap: 5px;

                font-size: 12px;
            }


            .report-info-right {
                text-align: left;
            }


            .table-wrapper {
                width: 100%;

                overflow-x: auto;

                -webkit-overflow-scrolling: touch;
            }


            .report-table {
                min-width: 700px;
            }


            .report-footer {
                flex-direction: column;

                gap: 5px;
            }

        }

        .total-row .total-label {
            width: 52%;
            text-align: center !important;
            vertical-align: middle;
        }

        .total-row .total-number {
            width: 16%;
            text-align: center !important;
            vertical-align: middle;
        }
    </style>

</head>


<body>


    <!-- ========================================================
     TOOLBAR
========================================================= -->

    <div class="print-toolbar no-print">

        <a
            href="dashboard.php?page=laporan_lokasi&tahun_laporan=<?= urlencode($tahunDipilih) ?>"
            class="back-button">

            <i class="bi bi-arrow-left"></i>

            Kembali

        </a>


        <button
            type="button"
            class="print-button"
            onclick="window.print()">

            <i class="bi bi-printer"></i>

            Cetak / Simpan PDF

        </button>

    </div>


    <!-- ========================================================
     A4 DOCUMENT
========================================================= -->

    <div class="print-area">


        <!-- ====================================================
         HEADER
    ===================================================== -->

        <div class="report-header">


            <div class="report-logo">

                <img
                    src="../assets/images/logo.png"
                    alt="Logo Majlis Perbandaran Muar">

            </div>


            <h1>
                MAJLIS PERBANDARAN MUAR
            </h1>


            <h2>
                LAPORAN LOKASI BAZAR RAMADAN
            </h2>


            <h3>
                TAHUN BAZAR <?= cetakLaporanEscape($tahunDipilih) ?>
            </h3>


            <div class="report-title-line"></div>


        </div>


        <?php if ($ralatLaporan !== ''): ?>


            <div class="report-error">

                <strong>
                    Ralat:
                </strong>

                <?= cetakLaporanEscape($ralatLaporan) ?>

            </div>


        <?php else: ?>


            <!-- =================================================
             INFO
        ================================================== -->

            <div class="report-info">


                <div class="report-info-left">

                    <div>
                        <strong>
                            Tahun Bazar:
                        </strong>

                        <?= cetakLaporanEscape($tahunDipilih) ?>
                    </div>


                    <div>

                        <strong>
                            Bilangan Lokasi:
                        </strong>

                        <?= number_format(count($senaraiLokasi)) ?>

                    </div>

                </div>


                <div class="report-info-right">

                    <div>

                        <strong>
                            Data dijana pada:
                        </strong>

                        <?= cetakLaporanEscape($tarikhMasaCetak) ?>

                    </div>

                </div>


            </div>


            <!-- =================================================
             TABLE
        ================================================== -->

            <div class="table-wrapper">

                <table class="report-table">


                    <thead>

                        <tr>

                            <th>
                                Bil.
                            </th>

                            <th>
                                Lokasi Bazar
                            </th>

                            <th>
                                Bil. Petak MPM
                            </th>

                            <th>
                                Bil. Dipohon
                            </th>

                            <th>
                                Kekosongan
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                        <?php if (empty($senaraiLokasi)): ?>


                            <tr>

                                <td
                                    colspan="5"
                                    class="empty-state">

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

                                        <?= cetakLaporanEscape(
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


                                    <td
                                        class="number-cell
                                    <?= $lokasi['kekosongan'] < 0
                                        ? 'negative-value'
                                        : 'empty-value' ?>">

                                        <?= number_format(
                                            $lokasi['kekosongan']
                                        ) ?>

                                    </td>


                                </tr>


                            <?php endforeach; ?>


                            <!-- =================================
                             TOTAL
                        ================================== -->

                            <tr class="total-row">

                                <td colspan="2" class="total-label">
                                    JUMLAH KESELURUHAN
                                </td>

                                <td class="number-cell total-number">
                                    <?= number_format($jumlahPetakMPM) ?>
                                </td>

                                <td class="number-cell total-number">
                                    <?= number_format($jumlahDipohon) ?>
                                </td>

                                <td class="number-cell total-number <?= $jumlahKekosongan < 0
                                                                        ? 'negative-value'
                                                                        : 'empty-value' ?>">
                                    <?= number_format($jumlahKekosongan) ?>
                                </td>

                            </tr>


                        <?php endif; ?>


                    </tbody>


                </table>

            </div>


            <!-- =================================================
             FOOTER
        ================================================== -->

            <div class="report-footer">


                <div class="footer-left">

                    Pengiraan berdasarkan permohonan
                    berstatus <strong>Diluluskan</strong> sahaja.

                </div>

            </div>


        <?php endif; ?>


    </div>


</body>

</html>