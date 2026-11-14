<?php

/* =========================================================
   SEARCH & FILTER
========================================================= */

$cari = trim($_GET['cari'] ?? '');
$lokasi_filter = $_GET['lokasi'] ?? '';
$kategori_filter = $_GET['kategori'] ?? '';


/* =========================================================
   GET LOKASI
========================================================= */

$lokasi_list = [];

$sql_lokasi = "
    SELECT DISTINCT lokasi_bazar
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
    AND lokasi_bazar IS NOT NULL
    AND lokasi_bazar != ''
    ORDER BY lokasi_bazar ASC
";

$result_lokasi = $conn->query($sql_lokasi);

if ($result_lokasi) {

    while ($row_lokasi = $result_lokasi->fetch_assoc()) {

        $lokasi_list[] = $row_lokasi['lokasi_bazar'];
    }
}


/* =========================================================
   GET KATEGORI
========================================================= */

$kategori_list = [];

$sql_kategori = "
    SELECT DISTINCT kategori_jualan
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
    AND kategori_jualan IS NOT NULL
    AND kategori_jualan != ''
    ORDER BY kategori_jualan ASC
";

$result_kategori = $conn->query($sql_kategori);

if ($result_kategori) {

    while ($row_kategori = $result_kategori->fetch_assoc()) {

        $kategori_list[] = $row_kategori['kategori_jualan'];
    }
}


/* =========================================================
   BUILD QUERY
   ONLY STATUS = KEMASKINI
========================================================= */

$sql = "
    SELECT
        id,
        nama_penuh,
        no_telefon,
        lokasi_bazar,
        kategori_jualan,
        jenis_kategori_jualan,
        status,
        created_at,
        tarikh_kemaskini,
        catatan_kemaskini,
        disemak_oleh
    FROM permohonan_bazar
    WHERE status = 'Kemaskini'
";


$params = [];
$types = "";


/* =========================================================
   SEARCH
========================================================= */

if ($cari !== '') {

    $sql .= "
        AND (
            nama_penuh LIKE ?
            OR no_telefon LIKE ?
        )
    ";

    $search_value = "%" . $cari . "%";

    $params[] = $search_value;
    $params[] = $search_value;

    $types .= "ss";
}


/* =========================================================
   LOKASI FILTER
========================================================= */

if ($lokasi_filter !== '') {

    $sql .= "
        AND lokasi_bazar = ?
    ";

    $params[] = $lokasi_filter;

    $types .= "s";
}


/* =========================================================
   KATEGORI FILTER
========================================================= */

if ($kategori_filter !== '') {

    $sql .= "
        AND kategori_jualan = ?
    ";

    $params[] = $kategori_filter;

    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY
        tarikh_kemaskini DESC,
        created_at DESC
";


/* =========================================================
   EXECUTE
========================================================= */

$stmt = $conn->prepare($sql);

if (!$stmt) {

    die("Database error: " .
        htmlspecialchars($conn->error));
}


if (!empty($params)) {

    $stmt->bind_param(
        $types,
        ...$params
    );
}


$stmt->execute();

$result = $stmt->get_result();


/* =========================================================
   FORMAT DATE
========================================================= */

function formatTarikh($date)
{

    if (
        empty($date) ||
        $date === '0000-00-00 00:00:00'
    ) {

        return '-';
    }


    return date(
        'd/m/Y H:i',
        strtotime($date)
    );
}


/* =========================================================
   STATUS BADGE
========================================================= */

function badgeStatusKemaskini($status)
{

    if ($status === 'Kemaskini') {

        return '
            <span class="status-badge status-kemaskini">
                <i class="bi bi-pencil-square"></i>
                Kemaskini
            </span>
        ';
    }


    return '
        <span class="status-badge">
            ' .
        htmlspecialchars($status)
        . '
        </span>
    ';
}

?>
<!DOCTYPE html>
<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($pageTitle) ?> | Bazar Ramadan
    </title>


    <!-- Bootstrap 5 -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">


    <!-- Bootstrap Icons -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>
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
           PAGE HEADER
        ================================================= */


        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 800;
            color: #164e47;
        }

        .page-header p {
            margin: 7px 0 0;
            color: #6b7d79;


        }


        /* =========================================================
   FILTER CARD
========================================================= */

        .filter-card {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .filter-title {
            margin: 0 0 18px;
            font-size: 15px;
            font-weight: 700;
            color: #263B3A;
        }

        .filter-label {
            display: block;
            margin-bottom: 7px;
            font-size: 12px;
            font-weight: 600;
            color: #536563;
        }

        .filter-input,
        .filter-select {
            width: 100%;
            height: 42px;
            border: 1px solid #DCE6E4;
            border-radius: 9px;
            padding: 0 12px;
            font-size: 13px;
            color: #263B3A;
            background: #FFFFFF;
            outline: none;
        }

        .filter-input:focus,
        .filter-select:focus {
            border-color: #2F8178;
            box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.08);
        }

        .filter-actions {
            display: flex;
            align-items: end;
            gap: 8px;
        }

        .btn-search {
            height: 42px;
            border: none;
            border-radius: 9px;
            padding: 0 18px;
            background: #2F8178;
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-search:hover {
            background: #276F68;
        }

        .btn-reset {
            height: 42px;
            border: 1px solid #DCE6E4;
            border-radius: 9px;
            padding: 0 18px;
            background: #FFFFFF;
            color: #536563;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-reset:hover {
            background: #F4F7F7;
            color: #2F8178;
        }


        /* =========================================================
   TABLE CARD
========================================================= */

        .table-card {
            background: #FFFFFF;
            border: 1px solid #DCE6E4;
            border-radius: 16px;
            overflow: hidden;
        }

        .table-header {
            padding: 20px 22px;
            border-bottom: 1px solid #DCE6E4;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
        }

        .table-header h2 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #263B3A;
        }

        .total-record {
            font-size: 12px;
            color: #71807E;
        }


        /* =========================================================
   TABLE
========================================================= */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .application-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1150px;
        }

        .application-table th {
            padding: 13px 15px;
            background: #F7FAFA;
            border-bottom: 1px solid #DCE6E4;
            color: #536563;
            font-size: 11px;
            font-weight: 700;
            text-align: left;
            white-space: nowrap;
        }

        .application-table td {
            padding: 15px;
            border-bottom: 1px solid #E8EFEE;
            color: #536563;
            font-size: 13px;
            vertical-align: middle;
        }

        .application-table tbody tr:hover {
            background: #FAFCFC;
        }

        .application-table tbody tr:last-child td {
            border-bottom: none;
        }


        /* =========================================================
   NAME
========================================================= */

        .applicant-name {
            color: #263B3A;
            font-weight: 600;
        }

        .applicant-phone {
            display: block;
            margin-top: 3px;
            color: #8A9694;
            font-size: 11px;
        }


        /* =========================================================
   CATEGORY
========================================================= */

        .category-main {
            color: #263B3A;
            font-weight: 600;
        }

        .category-sub {
            display: block;
            margin-top: 3px;
            color: #71807E;
            font-size: 11px;
        }


        /* =========================================================
   DATE
========================================================= */

        .date-main {
            color: #263B3A;
            font-weight: 600;
            white-space: nowrap;
        }

        .date-label {
            display: block;
            margin-top: 3px;
            color: #8A9694;
            font-size: 10px;
        }


        /* =========================================================
   CATATAN KEMASKINI
========================================================= */

        .catatan-cell {
            width: 300px;
            min-width: 280px;
            max-width: 350px;
        }

        .catatan-box {
            padding: 10px 12px;
            background: #FFF8E8;
            border: 1px solid #F0DFC0;
            border-left: 3px solid #D99A25;
            border-radius: 8px;
            color: #5F5138;
            font-size: 12px;
            line-height: 1.55;
            white-space: normal;
            word-break: break-word;
        }

        .catatan-title {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 5px;
            color: #9A6A13;
            font-size: 11px;
            font-weight: 700;
        }

        .catatan-empty {
            color: #A0AAA8;
            font-size: 12px;
            font-style: italic;
        }


        /* =========================================================
   DISEMAK OLEH
========================================================= */

        .disemak-oleh {
            color: #263B3A;
            font-size: 12px;
            font-weight: 600;
        }

        .disemak-label {
            display: block;
            margin-top: 3px;
            color: #8A9694;
            font-size: 10px;
        }


        /* =========================================================
   STATUS
========================================================= */

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-kemaskini {
            background: #E8E4FF;
            color: #6956C7;
        }


        /* =========================================================
   ACTION
========================================================= */

        .btn-view {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 13px;
            border: 1px solid #B9D4D0;
            border-radius: 8px;
            background: #FFFFFF;
            color: #2F8178;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .btn-view:hover {
            background: #E2F0EE;
            border-color: #2F8178;
            color: #276F68;
        }


        /* =========================================================
   EMPTY
========================================================= */

        .empty-state {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 55px;
            height: 55px;
            margin: 0 auto 15px;
            border-radius: 14px;
            background: #E8F0EF;
            color: #2F8178;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .empty-state h3 {
            margin: 0;
            font-size: 15px;
            color: #263B3A;
        }

        .empty-state p {
            margin: 6px 0 0;
            font-size: 12px;
            color: #71807E;
        }


        /* =========================================================
   RESPONSIVE
========================================================= */

        @media (max-width: 768px) {

            .filter-card {
                padding: 18px;
            }

            .filter-actions {
                margin-top: 5px;
            }

            .table-header {
                align-items: flex-start;
                flex-direction: column;
            }

        }
    </style>


    <!-- =========================================================
     PAGE HEADER
========================================================= -->

    <section class="page-header">

        <h2>
            Permohonan Kemaskini
        </h2>

        <p>
            Semak semula permohonan yang telah dikemaskini oleh pemohon.
        </p>

    </section>


    <!-- =========================================================
     FILTER
========================================================= -->

    <div class="filter-card">

        <div class="filter-title">
            Carian & Tapisan
        </div>


        <form
            method="GET"
            action="a.dashboard.php">


            <input
                type="hidden"
                name="page"
                value="a.kemaskini">


            <div class="row g-3">


                <!-- SEARCH -->

                <div class="col-12 col-lg-5">

                    <label class="filter-label">
                        Cari Pemohon
                    </label>

                    <input
                        type="text"
                        name="cari"
                        class="filter-input"
                        placeholder="Nama pemohon / no. telefon"
                        value="<?php echo htmlspecialchars($cari); ?>">

                </div>


                <!-- LOKASI -->

                <div class="col-12 col-md-6 col-lg-3">

                    <label class="filter-label">
                        Lokasi Bazar
                    </label>

                    <select
                        name="lokasi"
                        class="filter-select">

                        <option value="">
                            Semua Lokasi
                        </option>


                        <?php foreach ($lokasi_list as $lokasi): ?>

                            <option
                                value="<?php echo htmlspecialchars($lokasi); ?>"
                                <?php
                                echo $lokasi_filter === $lokasi
                                    ? 'selected'
                                    : '';
                                ?>>

                                <?php
                                echo htmlspecialchars($lokasi);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- KATEGORI -->

                <div class="col-12 col-md-6 col-lg-2">

                    <label class="filter-label">
                        Kategori
                    </label>

                    <select
                        name="kategori"
                        class="filter-select">

                        <option value="">
                            Semua Kategori
                        </option>


                        <?php foreach ($kategori_list as $kategori): ?>

                            <option
                                value="<?php echo htmlspecialchars($kategori); ?>"
                                <?php
                                echo $kategori_filter === $kategori
                                    ? 'selected'
                                    : '';
                                ?>>

                                <?php
                                echo htmlspecialchars($kategori);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- BUTTONS -->

                <div class="col-12 col-lg-2">

                    <div class="filter-actions">

                        <button
                            type="submit"
                            class="btn-search">

                            <i class="bi bi-search"></i>

                            Cari

                        </button>


                        <a
                            href="a.dashboard.php?page=a.kemaskini"
                            class="btn-reset">

                            Reset

                        </a>

                    </div>

                </div>


            </div>

        </form>

    </div>


    <!-- =========================================================
     APPLICATION TABLE
========================================================= -->

    <div class="table-card">


        <div class="table-header">

            <h2>
                Senarai Permohonan Kemaskini
            </h2>


            <span class="total-record">

                <?php echo $result->num_rows; ?>

                rekod

            </span>

        </div>


        <?php if ($result->num_rows > 0): ?>


            <div class="table-wrapper">


                <table class="application-table">


                    <thead>

                        <tr>

                            <th>
                                Bil.
                            </th>

                            <th>
                                Pemohon
                            </th>

                            <th>
                                Lokasi Bazar
                            </th>

                            <th>
                                Kategori Jualan
                            </th>

                            <th>
                                Tarikh Hantar Kemaskini
                            </th>

                            <th>
                                Catatan Kemaskini
                            </th>

                            <th>
                                Disemak Oleh
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Tindakan
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                        <?php

                        $bil = 1;

                        while (
                            $row = $result->fetch_assoc()
                        ):

                        ?>


                            <tr>


                                <!-- BIL -->

                                <td>

                                    <?php
                                    echo $bil++;
                                    ?>

                                </td>


                                <!-- PEMOHON -->

                                <td>

                                    <div class="applicant-name">

                                        <?php

                                        echo htmlspecialchars(
                                            $row['nama_penuh']
                                        );

                                        ?>

                                    </div>


                                    <span class="applicant-phone">

                                        <?php

                                        echo htmlspecialchars(
                                            $row['no_telefon']
                                        );

                                        ?>

                                    </span>

                                </td>


                                <!-- LOKASI -->

                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row['lokasi_bazar']
                                    );

                                    ?>

                                </td>


                                <!-- KATEGORI -->

                                <td>

                                    <span class="category-main">

                                        <?php

                                        echo htmlspecialchars(
                                            $row['kategori_jualan']
                                        );

                                        ?>

                                    </span>


                                    <?php

                                    if (
                                        !empty($row['jenis_kategori_jualan'])
                                    ):

                                    ?>

                                        <span class="category-sub">

                                            <?php

                                            echo htmlspecialchars(
                                                $row['jenis_kategori_jualan']
                                            );

                                            ?>

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- TARIKH HANTAR KEMASKINI -->

                                <td>

                                    <div class="date-main">

                                        <?php

                                        echo formatTarikh(
                                            $row['tarikh_kemaskini']
                                        );

                                        ?>

                                    </div>


                                    <span class="date-label">

                                        Hantar Kemaskini

                                    </span>

                                </td>


                                <!-- CATATAN KEMASKINI -->

                                <td class="catatan-cell">

                                    <?php

                                    if (
                                        !empty($row['catatan_kemaskini'])
                                    ):

                                    ?>

                                        <div class="catatan-box">

                                            <div class="catatan-title">

                                                <i class="bi bi-exclamation-circle"></i>

                                                Sebab Kemaskini

                                            </div>


                                            <?php

                                            echo nl2br(
                                                htmlspecialchars(
                                                    $row['catatan_kemaskini']
                                                )
                                            );

                                            ?>

                                        </div>

                                    <?php else: ?>

                                        <span class="catatan-empty">

                                            Tiada catatan kemaskini

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- DISEMAK OLEH -->

                                <td>

                                    <?php

                                    if (
                                        !empty($row['disemak_oleh'])
                                    ):

                                    ?>

                                        <div class="disemak-oleh">

                                            <?php

                                            echo htmlspecialchars(
                                                $row['disemak_oleh']
                                            );

                                            ?>

                                        </div>


                                        <span class="disemak-label">

                                            Admin

                                        </span>

                                    <?php else: ?>

                                        <span class="catatan-empty">

                                            -

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <?php

                                    echo badgeStatusKemaskini(
                                        $row['status']
                                    );

                                    ?>

                                </td>


                                <!-- ACTION -->

                                <td>

                                    <a
                                        href="a.dashboard.php?page=a.kemaskini_detail&id=<?php echo (int)$row['id']; ?>&from=kemaskini"
                                        class="btn-view">

                                        <i class="bi bi-arrow-repeat"></i>

                                        Semak Semula

                                    </a>

                                </td>


                            </tr>


                        <?php endwhile; ?>


                    </tbody>

                </table>

            </div>


        <?php else: ?>


            <div class="empty-state">


                <div class="empty-icon">

                    <i class="bi bi-check2-circle"></i>

                </div>


                <h3>
                    Tiada Permohonan Kemaskini
                </h3>


                <p>
                    Tiada permohonan yang menunggu semakan semula.
                </p>


            </div>


        <?php endif; ?>


    </div>


    <?php

    $stmt->close();

    ?>