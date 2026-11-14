<?php

/* =========================================================
   SEARCH & FILTER
========================================================= */

$cari = trim($_GET['cari'] ?? '');
$status_filter = $_GET['status'] ?? '';
$lokasi_filter = $_GET['lokasi'] ?? '';
$kategori_filter = $_GET['kategori'] ?? '';


/* =========================================================
   GET LOKASI
========================================================= */

$lokasi_list = [];

$sql_lokasi = "
    SELECT DISTINCT lokasi_bazar
    FROM permohonan_bazar
    WHERE lokasi_bazar IS NOT NULL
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
    WHERE kategori_jualan IS NOT NULL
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
        created_at
    FROM permohonan_bazar
    WHERE status = 'Menunggu Semakan'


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
   STATUS FILTER
========================================================= */

if ($status_filter !== '') {

    $sql .= " AND status = ? ";

    $params[] = $status_filter;

    $types .= "s";
}


/* =========================================================
   LOKASI FILTER
========================================================= */

if ($lokasi_filter !== '') {

    $sql .= " AND lokasi_bazar = ? ";

    $params[] = $lokasi_filter;

    $types .= "s";
}


/* =========================================================
   KATEGORI FILTER
========================================================= */

if ($kategori_filter !== '') {

    $sql .= " AND kategori_jualan = ? ";

    $params[] = $kategori_filter;

    $types .= "s";
}


/* =========================================================
   ORDER
========================================================= */

$sql .= "
    ORDER BY created_at DESC
";


/* =========================================================
   EXECUTE
========================================================= */

$stmt = $conn->prepare($sql);

if (!empty($params)) {

    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();


/* =========================================================
   STATUS BADGE
========================================================= */

function badgeStatus($status)
{

    if ($status === 'Menunggu Semakan') {

        return '<span class="status-badge status-menunggu">
                    Menunggu Semakan
                </span>';
    }

    if ($status === 'Perlu Kemaskini') {

        return '<span class="status-badge status-kemaskini">
                    Perlu Kemaskini
                </span>';
    }

    if ($status === 'Diluluskan') {

        return '<span class="status-badge status-diluluskan">
                    Diluluskan
                </span>';
    }

    if ($status === 'Ditolak') {

        return '<span class="status-badge status-ditolak">
                    Ditolak
                </span>';
    }

    return '<span class="status-badge">
                ' . htmlspecialchars($status) . '
            </span>';
}

?>

<style>
    /* =========================================================
   SEMAK PERMOHONAN
========================================================= */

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
        font-size: 14px;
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
        min-width: 850px;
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
   STATUS
========================================================= */

    .status-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .status-menunggu {
        background: #FFF1D6;
        color: #B97900;
    }

    .status-kemaskini {
        background: #E8E4FF;
        color: #6956C7;
    }

    .status-diluluskan {
        background: #DDF5E7;
        color: #219653;
    }

    .status-ditolak {
        background: #F7E5E5;
        color: #A84D4D;
    }


    /* =========================================================
   ACTION
========================================================= */

    .btn-view {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 7px 12px;
        border: 1px solid #DCE6E4;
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
        border-color: #B9D4D0;
        color: #2F8178;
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

    <h1>
        Semak Permohonan
    </h1>

    <p>
        Semak dan urus permohonan Bazar Ramadan yang telah dihantar oleh pemohon.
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
            value="semak">

        <div class="row g-3">

            <!-- Search -->

            <div class="col-12 col-lg-4">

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


            <!-- Status -->

            <div class="col-12 col-md-4 col-lg-2">

                <label class="filter-label">
                    Status
                </label>

                <select
                    name="status"
                    class="filter-select">

                    <option value="">
                        Semua Status
                    </option>

                    <option
                        value="Menunggu Semakan"
                        <?php echo $status_filter === 'Menunggu Semakan' ? 'selected' : ''; ?>>
                        Menunggu Semakan
                    </option>

                    <option
                        value="Perlu Kemaskini"
                        <?php echo $status_filter === 'Perlu Kemaskini' ? 'selected' : ''; ?>>
                        Perlu Kemaskini
                    </option>

                    <option
                        value="Diluluskan"
                        <?php echo $status_filter === 'Diluluskan' ? 'selected' : ''; ?>>
                        Diluluskan
                    </option>

                    <option
                        value="Ditolak"
                        <?php echo $status_filter === 'Ditolak' ? 'selected' : ''; ?>>
                        Ditolak
                    </option>

                </select>

            </div>


            <!-- Lokasi -->

            <div class="col-12 col-md-4 col-lg-2">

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
                            <?php echo $lokasi_filter === $lokasi ? 'selected' : ''; ?>>

                            <?php echo htmlspecialchars($lokasi); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Kategori -->

            <div class="col-12 col-md-4 col-lg-2">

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
                            <?php echo $kategori_filter === $kategori ? 'selected' : ''; ?>>

                            <?php echo htmlspecialchars($kategori); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Buttons -->

            <div class="col-12 col-lg-2">

                <div class="filter-actions">

                    <button
                        type="submit"
                        class="btn-search">

                        <i class="bi bi-search"></i>
                        Cari

                    </button>

                    <a
                        href="a.dashboard.php?page=semak"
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
            Senarai Permohonan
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
                            Tarikh Hantar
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

                    while ($row = $result->fetch_assoc()):

                    ?>

                        <tr>

                            <!-- Bil -->

                            <td>
                                <?php echo $bil++; ?>
                            </td>


                            <!-- Pemohon -->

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


                            <!-- Lokasi -->

                            <td>

                                <?php
                                echo htmlspecialchars(
                                    $row['lokasi_bazar']
                                );
                                ?>

                            </td>


                            <!-- Kategori -->

                            <td>

                                <span class="category-main">

                                    <?php
                                    echo htmlspecialchars(
                                        $row['kategori_jualan']
                                    );
                                    ?>

                                </span>

                                <?php if (!empty($row['jenis_kategori_jualan'])): ?>

                                    <span class="category-sub">

                                        <?php
                                        echo htmlspecialchars(
                                            $row['jenis_kategori_jualan']
                                        );
                                        ?>

                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- Tarikh -->

                            <td>

                                <?php

                                echo date(
                                    'd/m/Y H:i',
                                    strtotime($row['created_at'])
                                );

                                ?>

                            </td>


                            <!-- Status -->

                            <td>

                                <?php
                                echo badgeStatus(
                                    $row['status']
                                );
                                ?>

                            </td>


                            <!-- Action -->

                            <td>

                                <a
                                    href="a.dashboard.php?page=semak_detail&id=<?php echo (int)$row['id']; ?>"
                                    class="btn-view">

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

        <div class="empty-state">

            <div class="empty-icon">

                <i class="bi bi-file-earmark-text"></i>

            </div>

            <h3>
                Tiada Permohonan
            </h3>

            <p>
                Tiada permohonan yang sepadan dengan carian atau tapisan anda.
            </p>

        </div>

    <?php endif; ?>

</div>


<?php

$stmt->close();

?>