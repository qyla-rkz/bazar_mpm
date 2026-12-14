<?php

/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . '/../api/config.php';

requireStaffRole(['Super Admin']);


/* =========================================================
   UPLOAD FOLDER
========================================================= */

$uploadDir = dirname(__DIR__) . '/uploads/maklumat/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}
$localUploadDir = __DIR__ . '/uploads/maklumat/';
if (!is_dir($localUploadDir)) {
    @mkdir($localUploadDir, 0755, true);
}


/* =========================================================
   MESSAGE
========================================================= */

$success = '';
$error = '';


/* =========================================================
   CSRF CHECK FOR ALL POST ACTIONS
========================================================= */

$csrfValid = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
    $csrfValid = false;
    $error = 'Sesi borang tidak sah atau tamat tempoh. Sila muat semula halaman dan cuba lagi.';
}


/* =========================================================
   DELETE (POST + CSRF)
========================================================= */

if (
    $csrfValid &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'delete'
) {

    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {

        $error = 'ID maklumat tidak sah.';
    } else {

        /* GET IMAGE */

        $stmt = mysqli_prepare(
            $conn,
            "SELECT gambar FROM maklumat WHERE id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "i",
            $id
        );

        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        $row = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);


        if (!$row) {

            $error = 'Maklumat tidak dijumpai.';
        } else {

            /* DELETE DATABASE */

            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM maklumat WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "i",
                $id
            );

            $deleteSuccess =
                mysqli_stmt_execute($stmt);

            mysqli_stmt_close($stmt);


            if ($deleteSuccess) {

                /* DELETE IMAGE */

                if (!empty($row['gambar'])) {

                    $imagePath =
                        $uploadDir .
                        basename($row['gambar']);

                    if (file_exists($imagePath)) {
                        unlink($imagePath);
                    }
                }

                echo "<script>
    window.location.href = 'dashboard.php?page=maklumat&success=deleted';
</script>";
                exit;
            } else {

                $error =
                    'Gagal memadam maklumat.';
            }
        }
    }
}


/* =========================================================
   EDIT MAKLUMAT
========================================================= */

if (
    $csrfValid &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'edit'
) {
    $id = (int)($_POST['id'] ?? 0);

    $tajuk = trim($_POST['tajuk'] ?? '');
    $tarikh_mula = trim($_POST['tarikh_mula'] ?? '');
    $masa_mula = trim($_POST['masa_mula'] ?? '');
    $tarikh_tutup = trim($_POST['tarikh_tutup'] ?? '');
    $masa_tutup = trim($_POST['masa_tutup'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    $gambar = null;
    $gambarLama = '';

    /* GET EXISTING RECORD */

    $stmt = mysqli_prepare(
        $conn,
        "SELECT gambar FROM maklumat WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $resultEdit = mysqli_stmt_get_result($stmt);
    $record = mysqli_fetch_assoc($resultEdit);

    mysqli_stmt_close($stmt);

    if ($id <= 0 || !$record) {
        $error = 'Maklumat tidak dijumpai.';
    } else {
        $gambarLama = $record['gambar'] ?? '';
    }

    /* VALIDATION */

    if (
        $error === '' &&
        (
            $tajuk === '' ||
            $tarikh_mula === '' ||
            $masa_mula === '' ||
            $tarikh_tutup === '' ||
            $masa_tutup === ''
        )
    ) {
        $error = 'Sila lengkapkan semua maklumat wajib.';
    }

    /* DATE VALIDATION */

    if ($error === '') {
        $mula = strtotime($tarikh_mula . ' ' . $masa_mula);
        $tutup = strtotime($tarikh_tutup . ' ' . $masa_tutup);

        if ($mula === false || $tutup === false) {
            $error = 'Tarikh atau masa tidak sah.';
        } elseif ($tutup <= $mula) {
            $error = 'Tarikh dan masa tutup mesti selepas tarikh dan masa mula.';
        }
    }

    /* OPTIONAL NEW IMAGE */

    if (
        $error === '' &&
        isset($_FILES['gambar']) &&
        $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['gambar']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Gagal memuat naik gambar.';
        } elseif ($_FILES['gambar']['size'] > 5 * 1024 * 1024) {
            $error = 'Saiz gambar tidak boleh melebihi 5MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['gambar']['tmp_name']);

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed[$mime])) {
                $error = 'Format gambar tidak dibenarkan.';
            } else {
                $gambar = 'maklumat_' . date('YmdHis') . '_' .
                    bin2hex(random_bytes(4)) . '.' . $allowed[$mime];

                if (!move_uploaded_file(
                    $_FILES['gambar']['tmp_name'],
                    $uploadDir . $gambar
                )) {
                    $error = 'Gagal menyimpan gambar.';
                    $gambar = null;
                } else {
                    @copy($uploadDir . $gambar, $localUploadDir . $gambar);
                }
            }
        }
    }

    /* UPDATE DATABASE */

    if ($error === '') {
        if ($gambar !== null) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE maklumat SET
                    tajuk = ?,
                    gambar = ?,
                    tarikh_mula = ?,
                    masa_mula = ?,
                    tarikh_tutup = ?,
                    masa_tutup = ?,
                    keterangan = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "sssssssi",
                $tajuk,
                $gambar,
                $tarikh_mula,
                $masa_mula,
                $tarikh_tutup,
                $masa_tutup,
                $keterangan,
                $id
            );
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE maklumat SET
                    tajuk = ?,
                    tarikh_mula = ?,
                    masa_mula = ?,
                    tarikh_tutup = ?,
                    masa_tutup = ?,
                    keterangan = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssssssi",
                $tajuk,
                $tarikh_mula,
                $masa_mula,
                $tarikh_tutup,
                $masa_tutup,
                $keterangan,
                $id
            );
        }

        $updateSuccess = mysqli_stmt_execute($stmt);
        $updateError = mysqli_stmt_error($stmt);

        mysqli_stmt_close($stmt);

        if ($updateSuccess) {
            /* Remove old image only after successful update */
            if (
                $gambar !== null &&
                $gambarLama !== ''
            ) {
                $oldPath = $uploadDir . basename($gambarLama);

                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

            echo "<script>
    window.location.href = 'dashboard.php?page=maklumat&success=updated';
</script>";
            exit;
        } else {
            /* Remove newly uploaded image if update fails */
            if ($gambar !== null) {
                $newPath = $uploadDir . basename($gambar);

                if (is_file($newPath)) {
                    unlink($newPath);
                }
            }

            $error = 'Gagal mengemas kini maklumat: ' . $updateError;
        }
    }
}
/* =========================================================
   CREATE
========================================================= */

if (
    $csrfValid &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'create'
) {

    /* -----------------------------------------------------
       GET DATA
    ----------------------------------------------------- */

    $tajuk = trim(
        $_POST['tajuk'] ?? ''
    );

    $tarikh_mula = trim(
        $_POST['tarikh_mula'] ?? ''
    );

    $masa_mula = trim(
        $_POST['masa_mula'] ?? ''
    );

    $tarikh_tutup = trim(
        $_POST['tarikh_tutup'] ?? ''
    );

    $masa_tutup = trim(
        $_POST['masa_tutup'] ?? ''
    );

    $keterangan = trim(
        $_POST['keterangan'] ?? ''
    );


    /* -----------------------------------------------------
       VALIDATION
    ----------------------------------------------------- */

    if (
        $tajuk === '' ||
        $tarikh_mula === '' ||
        $masa_mula === '' ||
        $tarikh_tutup === '' ||
        $masa_tutup === ''
    ) {

        $error =
            'Sila lengkapkan semua maklumat wajib.';
    }

    /* -----------------------------------------------------
   STATUS
----------------------------------------------------- */

    $status = 'Aktif';

    /* -----------------------------------------------------
       DATE VALIDATION
    ----------------------------------------------------- */

    if ($error === '') {

        $mula = strtotime(
            $tarikh_mula . ' ' . $masa_mula
        );

        $tutup = strtotime(
            $tarikh_tutup . ' ' . $masa_tutup
        );


        if (
            $mula === false ||
            $tutup === false
        ) {

            $error =
                'Tarikh atau masa tidak sah.';
        } elseif ($tutup <= $mula) {

            $error =
                'Tarikh dan masa tutup mesti selepas tarikh dan masa mula.';
        }
    }


    /* -----------------------------------------------------
       IMAGE
    ----------------------------------------------------- */

    $gambar = null;


    if (
        $error === '' &&
        isset($_FILES['gambar']) &&
        $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if (
            $_FILES['gambar']['error'] !== UPLOAD_ERR_OK
        ) {

            $error =
                'Gagal memuat naik gambar.';
        }


        /* MAX 5MB */

        if (
            $error === '' &&
            $_FILES['gambar']['size'] > 5 * 1024 * 1024
        ) {

            $error =
                'Saiz gambar tidak boleh melebihi 5MB.';
        }


        /* MIME */

        if ($error === '') {

            $finfo = new finfo(
                FILEINFO_MIME_TYPE
            );

            $mime = $finfo->file(
                $_FILES['gambar']['tmp_name']
            );


            $allowed = [

                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'

            ];


            if (
                !isset($allowed[$mime])
            ) {

                $error =
                    'Format gambar tidak dibenarkan.';
            } else {

                $gambar =
                    'maklumat_' .
                    date('YmdHis') .
                    '_' .
                    bin2hex(random_bytes(4)) .
                    '.' .
                    $allowed[$mime];


                $destination =
                    $uploadDir .
                    $gambar;


                if (
                    !move_uploaded_file(
                        $_FILES['gambar']['tmp_name'],
                        $destination
                    )
                ) {

                    $error =
                        'Gagal menyimpan gambar.';

                    $gambar = null;
                } else {
                    @copy($destination, $localUploadDir . $gambar);
                }
            }
        }
    }


    /* -----------------------------------------------------
       INSERT DATABASE
    ----------------------------------------------------- */

    if ($error === '') {

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO maklumat
            (
                tajuk,
                gambar,
                tarikh_mula,
                masa_mula,
                tarikh_tutup,
                masa_tutup,
                keterangan,
                status
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
            )"
        );


        mysqli_stmt_bind_param(
            $stmt,
            "ssssssss",
            $tajuk,
            $gambar,
            $tarikh_mula,
            $masa_mula,
            $tarikh_tutup,
            $masa_tutup,
            $keterangan,
            $status
        );


        $insertSuccess =
            mysqli_stmt_execute($stmt);


        mysqli_stmt_close($stmt);


        if ($insertSuccess) {

            echo "<script>
        window.location.href = 'dashboard.php?page=maklumat&success=created';
    </script>";
            exit;
        } else {

            /* DELETE IMAGE IF INSERT FAILED */

            if ($gambar !== null) {

                $imagePath =
                    $uploadDir .
                    basename($gambar);

                if (file_exists($imagePath)) {
                    unlink($imagePath);
                }
            }


            $error = safeErrorMessage('Gagal menerbitkan maklumat. Sila cuba semula.', mysqli_error($conn));
        }
    }
}

/* =========================================================
   SUCCESS MESSAGE
========================================================= */

$successType = $_GET['success'] ?? '';

if ($successType === 'created') {
    $success = 'Maklumat berjaya diterbitkan.';
} elseif ($successType === 'deleted') {
    $success = 'Maklumat berjaya dipadam.';
} elseif ($successType === 'updated') {
    $success = 'Maklumat berjaya dikemas kini.';
}


/* =========================================================
   GET ALL MAKLUMAT
========================================================= */

$sql = "
    SELECT *
    FROM maklumat
    ORDER BY tarikh_dicipta DESC
";

$result = mysqli_query(
    $conn,
    $sql
);

?>

<style>
    /* =========================================================
   CONTAINER
========================================================= */

    .maklumat-container {
        padding: 25px;
    }


    /* =========================================================
   HEADER
========================================================= */

    .maklumat-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        margin-bottom: 25px;
    }

    .maklumat-title {
        margin: 0;
        font-size: 28px;
        font-weight: 800;
        color: #164e47;
    }

    .maklumat-subtitle {
        margin: 7px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }


    /* =========================================================
   BUTTON
========================================================= */

    .btn-tambah {
        border: none;
        background: #0f766e;
        color: white;
        padding: 11px 18px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-tambah:hover {
        background: #115e59;
    }


    /* =========================================================
   ALERT
========================================================= */

    .alert-success {
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
        padding: 12px 15px;
        border-radius: 8px;
        margin-bottom: 20px;
    }

    .alert-error {
        background: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fecaca;
        padding: 12px 15px;
        border-radius: 8px;
        margin-bottom: 20px;
    }


    /* =========================================================
   FORM
========================================================= */

    .form-card {
        display: none;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 25px;
    }

    .form-card.show {
        display: block;
    }

    .form-card-title {
        margin: 0 0 5px;
        font-size: 21px;
        font-weight: 700;
        color: #1f2937;
    }

    .form-card-subtitle {
        color: #6b7280;
        font-size: 14px;
        margin-bottom: 25px;
    }

    .form-group {
        margin-bottom: 18px;
    }

    .form-label {
        display: block;
        margin-bottom: 7px;
        font-size: 14px;
        font-weight: 600;
        color: #374151;
    }

    .form-control {
        width: 100%;
        box-sizing: border-box;
        padding: 11px 13px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        font-size: 14px;
        outline: none;
    }

    .form-control:focus {
        border-color: #0f766e;
    }

    textarea.form-control {
        min-height: 120px;
        resize: vertical;
    }

    .date-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
    }

    .radio-group {
        display: flex;
        gap: 25px;
    }

    .radio-item {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 14px;
    }

    .image-preview {
        display: none;
        margin-top: 12px;
        width: 300px;
        max-width: 100%;
        max-height: 200px;
        object-fit: cover;
        border-radius: 8px;
    }

    .form-actions {
        border-top: 1px solid #e5e7eb;
        padding-top: 20px;
        margin-top: 20px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .btn-cancel {
        border: none;
        background: #f3f4f6;
        color: #374151;
        padding: 10px 17px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-submit {
        border: none;
        background: #0f766e;
        color: white;
        padding: 10px 18px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-submit:hover {
        background: #115e59;
    }


    /* =========================================================
   LIST CARD
========================================================= */

    .maklumat-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 18px;
    }

    .maklumat-content {
        display: flex;
        gap: 20px;
        padding: 20px;
    }

    .maklumat-image {
        width: 220px;
        height: 135px;
        object-fit: cover;
        border-radius: 8px;
        background: #f3f4f6;
        flex-shrink: 0;
    }

    .maklumat-info {
        flex: 1;
    }

    .maklumat-info h3 {
        margin: 0 0 8px;
        font-size: 19px;
        color: #111827;
    }

    .maklumat-info p {
        margin: 6px 0;
        color: #6b7280;
        font-size: 14px;
    }

    .tarikh-box {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 12px;
    }

    .tarikh-item {
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        padding: 9px 12px;
        border-radius: 7px;
        font-size: 13px;
    }

    .status-aktif {
        display: inline-block;
        background: #dcfce7;
        color: #166534;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .status-tidak {
        display: inline-block;
        background: #fee2e2;
        color: #991b1b;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .maklumat-actions {
        border-top: 1px solid #e5e7eb;
        padding: 12px 20px;
        display: flex;
        gap: 8px;
    }

    .btn-edit {
        border: none;
        background: #eff6ff;
        color: #1d4ed8;
        padding: 8px 13px;
        border-radius: 7px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-edit:hover {
        background: #dbeafe;
    }

    .btn-delete {
        border: none;
        background: #fef2f2;
        color: #dc2626;
        padding: 8px 13px;
        border-radius: 7px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }

    .empty-maklumat {
        background: white;
        border: 1px dashed #d1d5db;
        border-radius: 12px;
        text-align: center;
        padding: 60px 20px;
        color: #6b7280;
    }


    /* =========================================================
   RESPONSIVE
========================================================= */

    @media (max-width: 700px) {

        .maklumat-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 15px;
        }

        .date-row {
            grid-template-columns: 1fr;
        }

        .maklumat-content {
            flex-direction: column;
        }

        .maklumat-image {
            width: 100%;
            height: 180px;
        }

    }
</style>


<div class="maklumat-container">


    <!-- =====================================================
         HEADER
    ====================================================== -->

    <div class="maklumat-header">

        <div>

            <h2 class="maklumat-title">
                Pengurusan Hebahan
            </h2>

            <div class="maklumat-subtitle">
                Urus hebahan pengumuman dan maklumat permohonan Bazar Ramadan kepada peniaga.
            </div>

        </div>


        <button
            type="button"
            class="btn-tambah"
            onclick="showMaklumatForm()">
            + Tambah Maklumat
        </button>

    </div>


    <!-- =====================================================
         ALERT
    ====================================================== -->

    <?php if ($success !== ''): ?>

        <div class="alert-success">
            <?php echo htmlspecialchars($success); ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="alert-error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>


    <!-- =====================================================
         TAMBAH FORM
    ====================================================== -->

    <div
        id="maklumatForm"
        class="form-card <?php echo ($error !== '') ? 'show' : ''; ?>">

        <h3 class="form-card-title" id="formTitle">
            <?php echo (($_POST['action'] ?? '') === 'edit')
                ? 'Edit Maklumat'
                : 'Tambah Maklumat'; ?>
        </h3>

        <div class="form-card-subtitle">
            Terbitkan maklumat baharu untuk permohonan Bazar Ramadan.
        </div>


        <form
            method="POST"
            action="dashboard.php?page=maklumat"
            enctype="multipart/form-data">
            <?php echo csrfField(); ?>

            <input
                type="hidden"
                name="action"
                id="formAction"
                value="<?php echo htmlspecialchars($_POST['action'] ?? 'create'); ?>">

            <input
                type="hidden"
                name="id"
                id="maklumatId"
                value="<?php echo (int)($_POST['id'] ?? 0); ?>">


            <!-- TAJUK -->

            <div class="form-group">

                <label class="form-label">

                    Tajuk
                    <span style="color:red;">*</span>

                </label>

                <input
                    type="text"
                    name="tajuk"
                    class="form-control"
                    placeholder="Contoh: Permohonan Bazar Ramadan 2027"
                    value="<?php echo htmlspecialchars($_POST['tajuk'] ?? ''); ?>"
                    required>

            </div>


            <!-- GAMBAR -->

            <div class="form-group">
                <div id="existingImage" style="display:none; margin-top:12px;">
                    <small style="color:#6b7280;">
                        Gambar semasa:
                    </small>

                    <img
                        id="currentImage"
                        class="image-preview"
                        style="display:block;"
                        alt="Gambar Semasa">
                </div>

                <label class="form-label">
                    Gambar / Banner
                </label>

                <input
                    type="file"
                    name="gambar"
                    class="form-control"
                    accept="image/jpeg,image/png,image/webp"
                    onchange="previewImage(this)">

                <small style="color:#6b7280;">
                    Format JPG, PNG atau WEBP. Saiz maksimum 5MB.
                </small>


                <img
                    id="imagePreview"
                    class="image-preview"
                    alt="Preview">

            </div>


            <!-- TARIKH & MASA -->

            <div class="date-row">


                <!-- TARIKH MULA -->

                <div class="form-group">

                    <label class="form-label">

                        Tarikh Mula Permohonan
                        <span style="color:red;">*</span>

                    </label>

                    <input
                        type="date"
                        name="tarikh_mula"
                        class="form-control"
                        value="<?php echo htmlspecialchars($_POST['tarikh_mula'] ?? ''); ?>"
                        required>

                </div>


                <!-- MASA MULA -->

                <div class="form-group">

                    <label class="form-label">

                        Masa Mula
                        <span style="color:red;">*</span>

                    </label>

                    <input
                        type="time"
                        name="masa_mula"
                        class="form-control"
                        value="<?php echo htmlspecialchars($_POST['masa_mula'] ?? '08:00'); ?>"
                        required>

                </div>


                <!-- TARIKH TUTUP -->

                <div class="form-group">

                    <label class="form-label">

                        Tarikh Tutup Permohonan
                        <span style="color:red;">*</span>

                    </label>

                    <input
                        type="date"
                        name="tarikh_tutup"
                        class="form-control"
                        value="<?php echo htmlspecialchars($_POST['tarikh_tutup'] ?? ''); ?>"
                        required>

                </div>


                <!-- MASA TUTUP -->

                <div class="form-group">

                    <label class="form-label">

                        Masa Tutup
                        <span style="color:red;">*</span>

                    </label>

                    <input
                        type="time"
                        name="masa_tutup"
                        class="form-control"
                        value="<?php echo htmlspecialchars($_POST['masa_tutup'] ?? '17:00'); ?>"
                        required>

                </div>

            </div>


            <!-- KETERANGAN -->

            <div class="form-group">

                <label class="form-label">
                    Keterangan
                </label>

                <textarea
                    name="keterangan"
                    class="form-control"
                    placeholder="Masukkan keterangan berkaitan permohonan..."><?php echo htmlspecialchars($_POST['keterangan'] ?? ''); ?></textarea>

            </div>

            <!-- BUTTON -->

            <div class="form-actions">

                <button
                    type="button"
                    class="btn-cancel"
                    onclick="hideMaklumatForm()">
                    Batal
                </button>

                <button
                    type="submit"
                    class="btn-submit"
                    id="submitButton">
                    Terbitkan Maklumat
                </button>

            </div>

        </form>

    </div>


    <!-- =====================================================
         SENARAI MAKLUMAT
    ====================================================== -->

    <?php if ($result && mysqli_num_rows($result) > 0): ?>


        <?php while ($row = mysqli_fetch_assoc($result)): ?>


            <div class="maklumat-card">


                <div class="maklumat-content">


                    <!-- IMAGE -->

                    <?php if (!empty($row['gambar'])): ?>

                        <?php
                        $gambarFile = $row['gambar'];
                        $imgSrc = '../uploads/maklumat/' . htmlspecialchars($gambarFile);
                        if (!file_exists(dirname(__DIR__) . '/uploads/maklumat/' . $gambarFile) && file_exists(__DIR__ . '/uploads/maklumat/' . $gambarFile)) {
                            $imgSrc = 'uploads/maklumat/' . htmlspecialchars($gambarFile);
                        }
                        ?>
                        <img
                            src="<?php echo $imgSrc; ?>"
                            class="maklumat-image"
                            alt="Gambar Maklumat">

                    <?php else: ?>

                        <div
                            class="maklumat-image"
                            style="
                                display:flex;
                                align-items:center;
                                justify-content:center;
                                color:#9ca3af;
                            ">
                            Tiada gambar
                        </div>

                    <?php endif; ?>


                    <!-- INFO -->

                    <div class="maklumat-info">


                        <h3>

                            <?php
                            echo htmlspecialchars(
                                $row['tajuk']
                            );
                            ?>

                        </h3>


                        <?php if (!empty($row['keterangan'])): ?>

                            <p>

                                <?php
                                echo nl2br(
                                    htmlspecialchars(
                                        $row['keterangan']
                                    )
                                );
                                ?>

                            </p>

                        <?php endif; ?>


                        <div class="tarikh-box">


                            <div class="tarikh-item">

                                <strong>
                                    Mula:
                                </strong>

                                <?php
                                echo date(
                                    'd/m/Y',
                                    strtotime(
                                        $row['tarikh_mula']
                                    )
                                );
                                ?>

                                <?php
                                echo date(
                                    'h:i A',
                                    strtotime(
                                        $row['masa_mula']
                                    )
                                );
                                ?>

                            </div>


                            <div class="tarikh-item">

                                <strong>
                                    Tutup:
                                </strong>

                                <?php
                                echo date(
                                    'd/m/Y',
                                    strtotime(
                                        $row['tarikh_tutup']
                                    )
                                );
                                ?>

                                <?php
                                echo date(
                                    'h:i A',
                                    strtotime(
                                        $row['masa_tutup']
                                    )
                                );
                                ?>

                            </div>


                        </div>

                    </div>


                </div>


                <!-- ACTION -->

                <div class="maklumat-actions">
                    <button
                        type="button"
                        class="btn-edit"
                        data-maklumat="<?php
                                        echo htmlspecialchars(
                                            json_encode([
                                                'id' => (int)$row['id'],
                                                'tajuk' => $row['tajuk'],
                                                'gambar' => $row['gambar'] ?? '',
                                                'tarikh_mula' => $row['tarikh_mula'],
                                                'masa_mula' => substr($row['masa_mula'], 0, 5),
                                                'tarikh_tutup' => $row['tarikh_tutup'],
                                                'masa_tutup' => substr($row['masa_tutup'], 0, 5),
                                                'keterangan' => $row['keterangan'] ?? ''
                                            ]),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>"
                        onclick="editMaklumat(this)">
                        <i class="bi bi-pencil-square"></i>
                        Edit
                    </button>

                    <form method="POST" action="dashboard.php?page=maklumat" style="display:inline;margin:0;" onsubmit="return confirm('Adakah anda pasti mahu memadam maklumat ini?');">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                        <button type="submit" class="btn-delete">
                            Padam
                        </button>
                    </form>


                </div>


            </div>


        <?php endwhile; ?>


    <?php else: ?>


        <div class="empty-maklumat">

            <div
                style="
                    font-size:40px;
                    margin-bottom:10px;
                ">
                📢
            </div>

            <strong>
                Tiada maklumat
            </strong>

            <div style="margin-top:5px;">
                Belum ada maklumat yang diterbitkan.
            </div>

        </div>


    <?php endif; ?>


</div>


<script>
    /* =========================================================
   SHOW ADD FORM
========================================================= */

    function showMaklumatForm() {
        const form = document.getElementById('maklumatForm');

        document.getElementById('formAction').value = 'create';
        document.getElementById('maklumatId').value = '';

        document.getElementById('formTitle').textContent =
            'Tambah Maklumat';

        document.getElementById('submitButton').textContent =
            'Terbitkan Maklumat';

        document.getElementById('existingImage').style.display =
            'none';

        document.getElementById('imagePreview').style.display =
            'none';

        document.getElementById('imagePreview').src = '';

        form.querySelector('form').reset();

        form.classList.add('show');

        form.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }


    /* =========================================================
       EDIT EXISTING RECORD
    ========================================================= */

    function editMaklumat(button) {
        const data = JSON.parse(button.dataset.maklumat);

        const form = document.getElementById('maklumatForm');

        form.querySelector('form').reset();

        document.getElementById('formAction').value = 'edit';
        document.getElementById('maklumatId').value = data.id;

        document.querySelector('[name="tajuk"]').value =
            data.tajuk;

        document.querySelector('[name="tarikh_mula"]').value =
            data.tarikh_mula;

        document.querySelector('[name="masa_mula"]').value =
            data.masa_mula;

        document.querySelector('[name="tarikh_tutup"]').value =
            data.tarikh_tutup;

        document.querySelector('[name="masa_tutup"]').value =
            data.masa_tutup;

        document.querySelector('[name="keterangan"]').value =
            data.keterangan;

        document.querySelector('[name="gambar"]').value = '';

        document.getElementById('formTitle').textContent =
            'Edit Maklumat';

        document.getElementById('submitButton').textContent =
            'Simpan Perubahan';

        const existingImage =
            document.getElementById('existingImage');

        const currentImage =
            document.getElementById('currentImage');

        const preview =
            document.getElementById('imagePreview');

        preview.style.display = 'none';
        preview.src = '';

        if (data.gambar) {
            currentImage.src =
                '../uploads/maklumat/' +
                encodeURIComponent(data.gambar);

            existingImage.style.display = 'block';
        } else {
            existingImage.style.display = 'none';
        }

        form.classList.add('show');

        form.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }


    /* =========================================================
       HIDE FORM
    ========================================================= */

    function hideMaklumatForm() {
        document.getElementById('maklumatForm')
            .classList.remove('show');
    }


    /* =========================================================
       IMAGE PREVIEW
    ========================================================= */

    function previewImage(input) {
        const preview = document.getElementById('imagePreview');

        if (input.files && input.files[0]) {
            const file = input.files[0];

            const reader = new FileReader();

            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };

            reader.readAsDataURL(file);
        } else {
            preview.src = '';
            preview.style.display = 'none';
        }
    }
</script>