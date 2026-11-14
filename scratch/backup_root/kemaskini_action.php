<?php

/* =========================================================
   SEMAK ACTION
   Handle:
   - Diluluskan
   - Perlu Kemaskini
   - Ditolak
========================================================= */

session_start();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_function.php';

/* =========================================================
   CHECK ADMIN LOGIN
========================================================= */

if (!isset($_SESSION['user_staf']) || empty($_SESSION['user_staf'])) {
    header('Location: a_login.php');
    exit();
}


/* =========================================================
   ONLY POST
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Location: a.dashboard.php?page=a.kemaskini');

    exit();
}


/* =========================================================
   GET POST DATA
========================================================= */

$id = isset($_POST['id'])
    ? (int) $_POST['id']
    : 0;

$status = trim($_POST['status'] ?? '');

$catatan = trim($_POST['catatan'] ?? '');
$email_content = trim($_POST['email_content'] ?? '');

/* =========================================================
   GET CURRENT STAFF ID
========================================================= */

$disemak_oleh = trim(
    $_SESSION['user_staf']
);


/* =========================================================
   CHECK ID
========================================================= */

if ($id <= 0) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini&error=invalid'
    );

    exit();
}


/* =========================================================
   CHECK STAFF ID
========================================================= */

if ($disemak_oleh === '') {

    header(
        'Location: a.dashboard.php?page=a.kemaskini&error=staff'
    );

    exit();
}


/* =========================================================
   CHECK STATUS
========================================================= */

$allowedStatus = [
    'Diluluskan',
    'Perlu Kemaskini',
    'Ditolak'
];

if (!in_array($status, $allowedStatus, true)) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini&error=status'
    );

    exit();
}


/* =========================================================
   CATATAN REQUIRED
   For:
   - Perlu Kemaskini
   - Ditolak
========================================================= */

if (
    ($status === 'Perlu Kemaskini' || $status === 'Ditolak')
    && $catatan === ''
) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini_detail&id='
            . $id
            . '&error=catatan'
    );

    exit();
}

/* =========================================================
   EMAIL CONTENT REQUIRED
   For:
   - Diluluskan
========================================================= */

if (
    $status === 'Diluluskan'
    && $email_content === ''
) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini_detail&id='
            . $id
            . '&error=email_content'
    );

    exit();
}


/* =========================================================
   CHECK APPLICATION EXISTS
========================================================= */

$sql = "
    SELECT
        id,
        gmail,
        username,
        nama_penuh,
        status
    FROM permohonan_bazar
    WHERE id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini_detail&id='
            . $id
            . '&error=system'
    );

    exit();
}

mysqli_stmt_bind_param(
    $stmt,
    'i',
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$permohonan = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);


/* =========================================================
   APPLICATION NOT FOUND
========================================================= */

if (!$permohonan) {

    header(
        'Location: a.dashboard.php?page=a.kemaskini&error=notfound'
    );
    exit();
}


/* =========================================================
   BEGIN DATABASE TRANSACTION
========================================================= */

mysqli_begin_transaction($conn);

try {


    /* =====================================================
       PREPARE DIFFERENT UPDATE
       BASED ON STATUS
    ===================================================== */

    if ($status === 'Diluluskan') {

        /* -------------------------------------------------
           DILULUSKAN
           Clear previous update/rejection notes
        ------------------------------------------------- */

        $updateSql = "
            UPDATE permohonan_bazar
            SET
                status = ?,
                tarikh_semakan = NOW(),
                disemak_oleh = ?,
                catatan_kemaskini = NULL,
            email_content = ?,

                sebab_ditolak = NULL
            WHERE id = ?
        ";

        $updateStmt = mysqli_prepare(
            $conn,
            $updateSql
        );

        if (!$updateStmt) {

            throw new Exception(
                'Database statement gagal disediakan.'
            );
        }

        mysqli_stmt_bind_param(
            $updateStmt,
            'sssi',
            $status,
            $disemak_oleh,
            $email_content,
            $id
        );
    } elseif ($status === 'Perlu Kemaskini') {

        /* -------------------------------------------------
           PERLU KEMASKINI
        ------------------------------------------------- */

        $updateSql = "
            UPDATE permohonan_bazar
            SET
                status = ?,
                tarikh_semakan = NOW(),
                disemak_oleh = ?,
                catatan_kemaskini = ?,
                sebab_ditolak = NULL
            WHERE id = ?
        ";

        $updateStmt = mysqli_prepare(
            $conn,
            $updateSql
        );

        if (!$updateStmt) {

            throw new Exception(
                'Database statement gagal disediakan.'
            );
        }

        mysqli_stmt_bind_param(
            $updateStmt,
            'sssi',
            $status,
            $disemak_oleh,
            $catatan,
            $id
        );
    } else {

        /* -------------------------------------------------
           DITOLAK
        ------------------------------------------------- */

        $updateSql = "
            UPDATE permohonan_bazar
            SET
                status = ?,
                tarikh_semakan = NOW(),
                disemak_oleh = ?,
                catatan_kemaskini = NULL,
                sebab_ditolak = ?
            WHERE id = ?
        ";

        $updateStmt = mysqli_prepare(
            $conn,
            $updateSql
        );

        if (!$updateStmt) {

            throw new Exception(
                'Database statement gagal disediakan.'
            );
        }

        mysqli_stmt_bind_param(
            $updateStmt,
            'sssi',
            $status,
            $disemak_oleh,
            $catatan,
            $id
        );
    }


    /* =====================================================
       EXECUTE UPDATE
    ===================================================== */

    if (!mysqli_stmt_execute($updateStmt)) {

        mysqli_stmt_close($updateStmt);

        throw new Exception(
            'Status permohonan gagal dikemaskini.'
        );
    }


    mysqli_stmt_close($updateStmt);


    /* =====================================================
       COMMIT
    ===================================================== */

    mysqli_commit($conn);

    /* =====================================================
   SEND EMAIL
===================================================== */

    sendPermohonanEmail(
        $permohonan['gmail'],
        $permohonan['nama_penuh'],
        $status,
        $catatan,
        $email_content
    );


    /* =====================================================
       SUCCESS REDIRECT
    ===================================================== */

    header(
        'Location: a.dashboard.php?page=a.kemaskini_detail&id='
            . $id
            . '&updated=1'
    );

    exit();
} catch (Exception $e) {

    mysqli_rollback($conn);

    die('Ralat: ' .
        htmlspecialchars(
            $e->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        ));
}
