<?php

/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . '/../api/config.php';


/* =========================================================
   SESSION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK ADMIN LOGIN
========================================================= */

if (
    !isset($_SESSION['user_staf']) ||
    empty($_SESSION['user_staf'])
) {
    header("Location: index.php");
    exit;
}


/* =========================================================
   GET FILTER VALUES
========================================================= */

$tahun = isset($_GET['tahun']) ? trim($_GET['tahun']) : '';
$gmail = isset($_GET['gmail']) ? trim($_GET['gmail']) : '';
$lokasi = isset($_GET['lokasi']) ? trim($_GET['lokasi']) : '';
$kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';


/* =========================================================
   GET AVAILABLE YEARS
========================================================= */

$yearSql = "
    SELECT DISTINCT tahun_bazar
    FROM permohonan_bazar
    WHERE tahun_bazar IS NOT NULL
      AND tahun_bazar != ''
    ORDER BY tahun_bazar DESC
";

$yearResult = $conn->query($yearSql);

if (!$yearResult) {
    die("Ralat pangkalan data: " . $conn->error);
}


/* =========================================================
   DEFAULT YEAR
   Use latest year if user did not select a year
========================================================= */

$years = [];

while ($yearRow = $yearResult->fetch_assoc()) {
    $years[] = $yearRow['tahun_bazar'];
}

if ($tahun === '' && !empty($years)) {
    $tahun = $years[0];
}


/* =========================================================
   GET LOCATION LIST
========================================================= */

$lokasiSql = "
    SELECT
        id,
        nama_lokasi
    FROM lokasi_bazar
    WHERE aktif = 1
    ORDER BY nama_lokasi ASC
";

$lokasiResult = $conn->query($lokasiSql);

if (!$lokasiResult) {
    die("Ralat pangkalan data lokasi: " . $conn->error);
}


/* =========================================================
   GET CATEGORY LIST
========================================================= */

$kategoriSql = "
    SELECT DISTINCT kategori_jualan
    FROM permohonan_bazar
    WHERE kategori_jualan IS NOT NULL
      AND kategori_jualan != ''
    ORDER BY kategori_jualan ASC
";

$kategoriResult = $conn->query($kategoriSql);

if (!$kategoriResult) {
    die("Ralat pangkalan data kategori: " . $conn->error);
}


/* =========================================================
   BUILD APPLICATION QUERY
========================================================= */

$sql = "
    SELECT
    id,
        gmail,
        lokasi_bazar,
        kategori_jualan,
        created_at
    FROM permohonan_bazar
    WHERE status = 'Diluluskan'
";

$params = [];
$types = "";


/* =========================================================
   FILTER : TAHUN BAZAR
========================================================= */

if ($tahun !== '') {

    $sql .= " AND tahun_bazar = ? ";

    $params[] = $tahun;
    $types .= "s";
}


/* =========================================================
   FILTER : GMAIL
========================================================= */

if ($gmail !== '') {

    $sql .= " AND gmail LIKE ? ";

    $params[] = "%" . $gmail . "%";
    $types .= "s";
}


/* =========================================================
   FILTER : LOKASI
========================================================= */

if ($lokasi !== '') {

    $sql .= " AND lokasi_bazar = ? ";

    $params[] = $lokasi;
    $types .= "s";
}


/* =========================================================
   FILTER : KATEGORI
========================================================= */

if ($kategori !== '') {

    $sql .= " AND kategori_jualan = ? ";

    $params[] = $kategori;
    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY
        lokasi_bazar ASC,
        created_at DESC
";


/* =========================================================
   PREPARE QUERY
========================================================= */

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Ralat prepare query: " . $conn->error);
}


/* =========================================================
   BIND PARAMETERS
========================================================= */

if (!empty($params)) {

    $stmt->bind_param(
        $types,
        ...$params
    );
}


/* =========================================================
   EXECUTE
========================================================= */

$stmt->execute();

$result = $stmt->get_result();

?>

<!DOCTYPE html>

<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Rekod Permohonan | Bazar Ramadan
    </title>


    <!-- =====================================================
         BOOTSTRAP
    ====================================================== -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet">


    <!-- =====================================================
         BOOTSTRAP ICONS
    ====================================================== -->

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
    </style>

</head>


<body>


    <div class="main-content">


        <!-- =================================================
         PAGE HEADER
    ================================================== -->

        <div class="page-header">


            <div class="page-title">


                <div class="page-title-icon">

                    <i class="bi bi-file-earmark-check"></i>

                </div>


                <div>

                    <h2>
                        Rekod Permohonan
                    </h2>

                    <p>
                        Senarai permohonan Bazar Ramadan yang telah diluluskan.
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


        <!-- =================================================
         FILTER
    ================================================== -->

        <div class="filter-card">


            <div class="filter-title">

                <i class="bi bi-funnel-fill"></i>

                Penapis Rekod

            </div>


            <form
                method="GET"
                action="dashboard.php">

                <input
                    type="hidden"
                    name="page"
                    value="laporan_permohonan">



                <div class="row g-3">


                    <!-- =================================================
                     TAHUN
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Tahun Bazar

                        </label>


                        <select
                            name="tahun"
                            class="filter-select">


                            <?php if (empty($years)): ?>

                                <option value="">
                                    Tiada Tahun
                                </option>

                            <?php else: ?>

                                <?php foreach ($years as $year): ?>

                                    <option
                                        value="<?= htmlspecialchars($year) ?>"
                                        <?= ($tahun == $year) ? 'selected' : '' ?>>

                                        <?= htmlspecialchars($year) ?>

                                    </option>

                                <?php endforeach; ?>

                            <?php endif; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     GMAIL
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Gmail

                        </label>


                        <input
                            type="text"
                            name="gmail"
                            class="filter-input"
                            value="<?= htmlspecialchars($gmail) ?>"
                            placeholder="Cari Gmail...">

                    </div>


                    <!-- =================================================
                     LOKASI
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Lokasi

                        </label>


                        <select
                            name="lokasi"
                            class="filter-select">


                            <option value="">

                                Semua Lokasi

                            </option>


                            <?php while ($lokasiRow = $lokasiResult->fetch_assoc()): ?>

                                <option
                                    value="<?= htmlspecialchars($lokasiRow['nama_lokasi']) ?>"
                                    <?= ($lokasi === $lokasiRow['nama_lokasi']) ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($lokasiRow['nama_lokasi']) ?>

                                </option>

                            <?php endwhile; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     KATEGORI
                ================================================== -->

                    <div class="col-lg-3 col-md-6">

                        <label class="filter-label">

                            Kategori

                        </label>


                        <select
                            name="kategori"
                            class="filter-select">


                            <option value="">

                                Semua Kategori

                            </option>


                            <?php while ($kategoriRow = $kategoriResult->fetch_assoc()): ?>

                                <option
                                    value="<?= htmlspecialchars($kategoriRow['kategori_jualan']) ?>"
                                    <?= ($kategori === $kategoriRow['kategori_jualan']) ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($kategoriRow['kategori_jualan']) ?>

                                </option>

                            <?php endwhile; ?>


                        </select>

                    </div>


                    <!-- =================================================
                     BUTTONS
                ================================================== -->

                    <div class="col-12">


                        <div class="filter-buttons">


                            <button
                                type="submit"
                                class="btn-search">

                                <i class="bi bi-search"></i>

                                Cari Rekod

                            </button>


                            <a
                                href="dashboard.php?page=laporan_permohonan"
                                class="btn-reset">

                                <i class="bi bi-arrow-counterclockwise"></i>

                                Reset

                            </a>


                        </div>


                    </div>


                </div>


            </form>


        </div>


        <!-- =================================================
         TABLE CARD
    ================================================== -->

        <div class="table-card">


            <div class="table-card-header">


                <h3>

                    Permohonan Diluluskan

                    <?php if ($tahun !== ''): ?>

                        - <?= htmlspecialchars($tahun) ?>

                    <?php endif; ?>

                </h3>


                <span class="record-count">

                    <?= $result->num_rows ?>

                    Rekod

                </span>


            </div>


            <?php if ($result->num_rows > 0): ?>


                <!-- =================================================
                 TABLE
            ================================================== -->

                <div class="table-scroll">


                    <table class="application-table">


                        <thead>


                            <tr>


                                <th style="width: 60px;">

                                    Bil.

                                </th>


                                <th>

                                    Email

                                </th>


                                <th>

                                    Lokasi

                                </th>


                                <th>

                                    Kategori

                                </th>


                                <th>

                                    Tarikh Permohonan

                                </th>

                                <th>Tindakan</th>

                            </tr>


                        </thead>


                        <tbody>


                            <?php

                            $bil = 1;

                            while ($row = $result->fetch_assoc()):

                            ?>


                                <tr>


                                    <!-- =================================================
                                 BIL
                            ================================================== -->

                                    <td>

                                        <?= $bil++ ?>

                                    </td>


                                    <!-- =================================================
                                 EMAIL
                            ================================================== -->

                                    <td>

                                        <span class="email-text">

                                            <?= htmlspecialchars(
                                                $row['gmail'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 LOKASI
                            ================================================== -->

                                    <td>

                                        <span class="location-text">

                                            <i class="bi bi-geo-alt-fill"></i>

                                            <?= htmlspecialchars(
                                                $row['lokasi_bazar'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 KATEGORI
                            ================================================== -->

                                    <td>

                                        <span class="category-text">

                                            <?= htmlspecialchars(
                                                $row['kategori_jualan'] ?? '-'
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- =================================================
                                 TARIKH
                            ================================================== -->

                                    <td>

                                        <span class="date-text">

                                            <?php

                                            if (
                                                !empty($row['created_at']) &&
                                                $row['created_at'] !== '0000-00-00'
                                            ) {

                                                echo date(
                                                    'd/m/Y',
                                                    strtotime(
                                                        $row['created_at']
                                                    )
                                                );
                                            } else {

                                                echo '-';
                                            }

                                            ?>

                                        </span>

                                    </td>
                                    <td>
                                        <a
                                            href="laporan_permohonan_detail.php?id=<?= (int)$row['id'] ?>"
                                            class="btn btn-sm btn-outline-success"
                                            target="_blank">
                                            <i class="bi bi-eye"></i>
                                            Lihat
                                        </a>
                                    </td>

                                </tr>


                            <?php endwhile; ?>


                        </tbody>


                    </table>


                </div>


            <?php else: ?>


                <!-- =================================================
                 EMPTY STATE
            ================================================== -->

                <div class="empty-state">


                    <div class="empty-icon">

                        <i class="bi bi-inbox"></i>

                    </div>


                    <h4>

                        Tiada Rekod Permohonan

                    </h4>


                    <p>

                        Tiada permohonan diluluskan yang sepadan dengan penapis yang dipilih.

                    </p>


                </div>


            <?php endif; ?>


        </div>


    </div>


</body>

</html>