<?php

/* =========================================================
   TAMBAH ADMIN - SISTEM BAZAR RAMADAN MPM
========================================================= */

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentStaffID = $_SESSION['user_staf'] ?? '';

/* =========================================================
   CHECK ADMIN LOGIN
========================================================= */

if (!isset($_SESSION['user_staf']) || empty($_SESSION['user_staf'])) {
    header('Location: ../login.php');
    exit;
}


/* =========================================================
   CHECK ROLE
   Only Admin / Super Admin
========================================================= */

$currentRole = $_SESSION['user_role'] ?? '';
/* =========================================================
   MESSAGE
========================================================= */

$successMessage = '';
$errorMessage   = '';


/* =========================================================
   HELPER
========================================================= */

function clean($value)
{
    return htmlspecialchars(
        trim((string)$value),
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   ACTION : ADD ADMIN
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['form_action'] ?? '') === 'add_admin'
) {

    $id_staf    = trim($_POST['id_staf'] ?? '');
    $nama       = trim($_POST['nama'] ?? '');
    $jawatan    = trim($_POST['jawatan'] ?? '');
    $no_telefon = trim($_POST['no_telefon'] ?? '');
    $emel       = trim($_POST['emel'] ?? '');
    $id_jabatan = (int)($_POST['id_jabatan'] ?? 0);


    /* -----------------------------------------------------
       VALIDATION
    ----------------------------------------------------- */

    if (
        $id_staf === ''
        || $nama === ''
        || $jawatan === ''
        || $emel === ''
        || $id_jabatan <= 0
    ) {

        $errorMessage = 'Sila lengkapkan semua maklumat yang diperlukan.';
    } elseif (!filter_var($emel, FILTER_VALIDATE_EMAIL)) {

        $errorMessage = 'Alamat emel tidak sah.';
    } else {

        /* -------------------------------------------------
           CHECK DUPLICATE STAFF ID
        ------------------------------------------------- */

        $checkStmt = $conn->prepare("
            SELECT id_pengguna
            FROM pengguna
            WHERE id_staf = ?
            LIMIT 1
        ");

        $checkStmt->bind_param(
            "s",
            $id_staf
        );

        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {

            $errorMessage = 'ID Staf tersebut telah digunakan.';
        } else {

            /* ---------------------------------------------
               CHECK DUPLICATE EMAIL
            --------------------------------------------- */

            $checkEmailStmt = $conn->prepare("
                SELECT id_pengguna
                FROM pengguna
                WHERE emel = ?
                LIMIT 1
            ");

            $checkEmailStmt->bind_param(
                "s",
                $emel
            );

            $checkEmailStmt->execute();
            $checkEmailResult = $checkEmailStmt->get_result();

            if ($checkEmailResult->num_rows > 0) {

                $errorMessage = 'Alamat emel tersebut telah digunakan.';
            } else {

                /* -----------------------------------------
                   CHECK DEPARTMENT
                ----------------------------------------- */

                $jabatanStmt = $conn->prepare("
                    SELECT nama_jabatan
                    FROM jabatan
                    WHERE id_jabatan = ?
                    LIMIT 1
                ");

                $jabatanStmt->bind_param(
                    "i",
                    $id_jabatan
                );

                $jabatanStmt->execute();
                $jabatanResult = $jabatanStmt->get_result();

                if ($jabatanResult->num_rows === 0) {

                    $errorMessage = 'Jabatan tidak sah.';
                } else {

                    $jabatanData = $jabatanResult->fetch_assoc();
                    $nama_jabatan = $jabatanData['nama_jabatan'];


                    /* -------------------------------------
                       GENERATE INITIAL PASSWORD

                       Example:
                       A@MPMxxxxx
                    ------------------------------------- */

                    $first_letter = '';

                    $nameParts = preg_split(
                        '/\s+/',
                        trim($nama)
                    );

                    if (!empty($nameParts[0])) {
                        $first_letter = substr(
                            $nameParts[0],
                            0,
                            1
                        );
                    }

                    $initial_password =
                        strtoupper($first_letter)
                        . '@MPM'
                        . $id_staf;


                    /* -------------------------------------
                       HASH PASSWORD
                    ------------------------------------- */

                    $hashed_password = password_hash(
                        $initial_password,
                        PASSWORD_DEFAULT
                    );


                    /* -------------------------------------
                       INSERT ADMIN
                    ------------------------------------- */

                    $insertStmt = $conn->prepare("
                        INSERT INTO pengguna
                        (
                            id_staf,
                            nama,
                            jawatan,
                            no_telefon,
                            emel,
                            kata_laluan,
                            id_jabatan,
                            peranan,
                            status,
                            tarikh_dicipta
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
                            'Admin',
'Aktif',
                            NOW()
                        )
                    ");

                    $insertStmt->bind_param(
                        "ssssssi",
                        $id_staf,
                        $nama,
                        $jawatan,
                        $no_telefon,
                        $emel,
                        $hashed_password,
                        $id_jabatan
                    );


                    if ($insertStmt->execute()) {

                        /* =====================================================
       SEND LOGIN INFORMATION BY EMAIL
    ===================================================== */

                        $emailSent = false;

                        try {

                            $mail = new PHPMailer(true);


                            /* =================================================
           SMTP
        ================================================= */

                            $mail->isSMTP();

                            $mail->Host = 'smtp.gmail.com';

                            $mail->SMTPAuth = true;

                            $mail->Username = 'mpmbazarramadan@gmail.com';

                            /*
         * Gmail App Password
         *
         * 不要把真实 App Password 分享出来。
         */
                            $mail->Password = 'sxso wvnu sadh nvqg';

                            $mail->SMTPSecure =
                                PHPMailer::ENCRYPTION_SMTPS;

                            $mail->Port = 465;


                            /* =================================================
           SENDER
        ================================================= */

                            $mail->setFrom(
                                'mpmbazarramadan@gmail.com',
                                'Sistem Bazar Ramadan - MPM'
                            );


                            /* =================================================
           RECIPIENT
        ================================================= */

                            $mail->addAddress(
                                $emel,
                                $nama
                            );


                            /* =================================================
           SUBJECT
        ================================================= */

                            $mail->Subject =
                                'Maklumat Akaun Admin Sistem Bazar Ramadan';


                            /* =================================================
           EMAIL FORMAT
        ================================================= */

                            $mail->isHTML(true);

                            $mail->CharSet = 'UTF-8';


                            /* =================================================
           EMAIL BODY
        ================================================= */

                            $mail->Body = "

<p>Assalamualaikum dan salam sejahtera,</p>

<p>
    Dengan hormatnya dimaklumkan bahawa akaun anda telah berjaya
    didaftarkan dalam
    <strong>Sistem Bazar Ramadan - MPM</strong>.
</p>

<p>
    Sila gunakan <strong>ID Staf</strong> yang telah didaftarkan
    untuk log masuk ke dalam sistem.
</p>

<p>
    <strong>Kata laluan awal</strong> adalah berdasarkan format berikut:
</p>

<p>
    <strong>Huruf pertama nama anda + @MPM + ID Staf</strong>
</p>

<p>
    <strong>Contoh:</strong><br>
    Nama: Ahmad<br>
    ID Staf: 00123<br>
    Kata Laluan Awal: <strong>A@MPM00123</strong>
</p>

<p>
    Demi keselamatan akaun, sila tukar kata laluan anda
    kepada kata laluan pilihan sendiri selepas berjaya log masuk.
</p>

<p>
    Sekian, terima kasih.
</p>

<p>
    <strong><em>CEKAP, AMANAH, DINAMIK, MAKMUR</em></strong><br>
    <strong><em>Majlis Perbandaran Muar (MPM)</em></strong>
</p>

";


                            /* =================================================
           PLAIN TEXT VERSION
        ================================================= */

                            $mail->AltBody =
                                "Sistem Bazar Ramadan - Majlis Perbandaran Muar (MPM)\n\n"
                                . "Akaun Admin anda telah berjaya didaftarkan.\n\n"
                                . "Nama: " . $nama . "\n"
                                . "ID Staf: " . $id_staf . "\n"
                                . "Kata Laluan Awal: " . $initial_password . "\n\n"
                                . "Sila tukar kata laluan selepas berjaya log masuk.";


                            /* =================================================
           SEND
        ================================================= */

                            $mail->send();

                            $emailSent = true;
                        } catch (Exception $e) {

                            /*
         * Email gagal tetapi akaun Admin
         * tetap berjaya dicipta.
         */

                            $emailSent = false;
                        }


                        /* =====================================================
       SUCCESS MESSAGE
    ===================================================== */

                        if ($emailSent) {

                            $successMessage =
                                'Admin berjaya ditambah dan '
                                . 'maklumat log masuk telah dihantar '
                                . 'ke alamat emel yang didaftarkan.';
                        } else {

                            $successMessage =
                                'Admin berjaya ditambah, tetapi '
                                . 'emel maklumat log masuk gagal dihantar.';
                        }
                    } else {

                        $errorMessage =
                            'Admin gagal ditambah.';
                    }

                    $insertStmt->close();
                }

                $jabatanStmt->close();
            }

            $checkEmailStmt->close();
        }

        $checkStmt->close();
    }
}


/* =========================================================
   ACTION : TOGGLE STATUS
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['form_action'] ?? '') === 'toggle_status'
) {

    $id_pengguna = (int)($_POST['id_pengguna'] ?? 0);

    if ($id_pengguna > 0) {

        /* ---------------------------------------------
           GET CURRENT STATUS
        --------------------------------------------- */

        $statusStmt = $conn->prepare("
            SELECT status
            FROM pengguna
            WHERE id_pengguna = ?
            AND peranan = 'Admin'
            LIMIT 1
        ");

        $statusStmt->bind_param(
            "i",
            $id_pengguna
        );

        $statusStmt->execute();

        $statusResult = $statusStmt->get_result();

        if ($statusResult->num_rows === 1) {

            $adminData = $statusResult->fetch_assoc();

            $currentStatus = $adminData['status'];

            $newStatus = ($currentStatus === 'Aktif')
                ? 'Tidak Aktif'
                : 'Aktif';


            /* -----------------------------------------
               UPDATE STATUS
            ----------------------------------------- */

            $updateStmt = $conn->prepare("
                UPDATE pengguna
                SET status = ?
                WHERE id_pengguna = ?
                AND peranan = 'Admin'
            ");

            $updateStmt->bind_param(
                "si",
                $newStatus,
                $id_pengguna
            );

            if ($updateStmt->execute()) {

                if ($newStatus === 'Tidak Aktif') {
                    $successMessage =
                        'Akaun admin telah dinyahaktifkan.';
                } else {
                    $successMessage =
                        'Akaun admin telah diaktifkan.';
                }
            } else {

                $errorMessage =
                    'Status admin gagal dikemaskini.';
            }

            $updateStmt->close();
        } else {

            $errorMessage =
                'Rekod admin tidak dijumpai.';
        }

        $statusStmt->close();
    }
}


/* =========================================================
   ACTION : DELETE ADMIN
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['form_action'] ?? '') === 'delete_admin'
) {

    $id_pengguna = (int)($_POST['id_pengguna'] ?? 0);


    /* ---------------------------------------------
       Prevent deleting current logged-in account
    --------------------------------------------- */

    $currentStaffID = $_SESSION['user_staf'] ?? '';


    $deleteCheckStmt = $conn->prepare("
        SELECT id_staf
        FROM pengguna
        WHERE id_pengguna = ?
        AND peranan = 'Admin'
        LIMIT 1
    ");

    $deleteCheckStmt->bind_param(
        "i",
        $id_pengguna
    );

    $deleteCheckStmt->execute();

    $deleteCheckResult =
        $deleteCheckStmt->get_result();


    if ($deleteCheckResult->num_rows === 1) {

        $deleteData =
            $deleteCheckResult->fetch_assoc();


        if ($deleteData['id_staf'] === $currentStaffID) {

            $errorMessage =
                'Anda tidak boleh memadam akaun yang sedang digunakan.';
        } else {

            $deleteStmt = $conn->prepare("
                DELETE FROM pengguna
                WHERE id_pengguna = ?
                AND peranan = 'Admin'
            ");

            $deleteStmt->bind_param(
                "i",
                $id_pengguna
            );


            if ($deleteStmt->execute()) {

                $successMessage =
                    'Admin berjaya dipadam.';
            } else {

                $errorMessage =
                    'Admin gagal dipadam.';
            }

            $deleteStmt->close();
        }
    } else {

        $errorMessage =
            'Rekod admin tidak dijumpai.';
    }

    $deleteCheckStmt->close();
}


/* =========================================================
   GET JABATAN
========================================================= */

$jabatan_sql = "
    SELECT
        j.id_jabatan,
        j.nama_jabatan,
        COUNT(p.id_pengguna) AS jumlah_admin
    FROM jabatan j
    LEFT JOIN pengguna p
        ON j.id_jabatan = p.id_jabatan
        AND p.peranan = 'Admin'
    GROUP BY
        j.id_jabatan,
        j.nama_jabatan
    ORDER BY
        j.nama_jabatan ASC
";

$jabatanResult = $conn->query($jabatan_sql);


/* =========================================================
   SUMMARY
========================================================= */

$totalAdmin = 0;
$activeAdmin = 0;
$suspendedAdmin = 0;


$summaryStmt = $conn->query("
    SELECT
        COUNT(*) AS jumlah_admin,
        SUM(
            CASE
                WHEN status = 'Aktif'
                THEN 1
                ELSE 0
            END
        ) AS admin_aktif,
        SUM(
            CASE
                WHEN status = 'Tidak Aktif'
                THEN 1
                ELSE 0
            END
        ) AS admin_tidak_aktif
    FROM pengguna
    WHERE peranan = 'Admin'
");

if ($summaryStmt) {

    $summaryData = $summaryStmt->fetch_assoc();

    $totalAdmin =
        (int)($summaryData['jumlah_admin'] ?? 0);

    $activeAdmin =
        (int)($summaryData['admin_aktif'] ?? 0);

    $suspendedAdmin =
        (int)($summaryData['admin_tidak_aktif'] ?? 0);
}


/* =========================================================
   PAGE HEADER
========================================================= */

?>

<style>
    /* =========================================================
   TAMBAH ADMIN
========================================================= */

    .admin-management-page {
        padding: 10px 0 40px;
    }


    /* =========================================================
   PAGE HEADER
========================================================= */

    .admin-page-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        margin-bottom: 25px;
    }

    .admin-page-title {
        margin: 0;
        font-size: 28px;
        font-weight: 800;
        color: #164e47;
    }

    .admin-page-subtitle {
        margin: 7px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }

    .admin-page-icon {
        width: 52px;
        height: 52px;
        border-radius: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #e4f5f0;
        color: #16796b;
        font-size: 24px;
    }


    /* =========================================================
   ALERT
========================================================= */

    .admin-alert {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 14px 17px;
        border-radius: 12px;
        margin-bottom: 20px;
        font-size: 14px;
    }

    .admin-alert i {
        font-size: 18px;
        margin-top: 1px;
    }

    .admin-alert.success {
        background: #edf9f4;
        border: 1px solid #bce7d6;
        color: #176b51;
    }

    .admin-alert.error {
        background: #fff2f1;
        border: 1px solid #f1c2bd;
        color: #a43a31;
    }


    /* =========================================================
   SUMMARY
========================================================= */

    .admin-summary-grid {
        display: grid;
        grid-template-columns:
            repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 25px;
    }

    .admin-summary-card {
        position: relative;
        overflow: hidden;
        background: #ffffff;
        border: 1px solid #e5ecea;
        border-radius: 17px;
        padding: 20px;
        box-shadow:
            0 5px 20px rgba(30, 80, 70, 0.06);
    }

    .admin-summary-card::after {
        content: "";
        position: absolute;
        right: -25px;
        top: -25px;
        width: 90px;
        height: 90px;
        border-radius: 50%;
        background: #eff8f5;
    }

    .admin-summary-icon {
        width: 43px;
        height: 43px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #e7f6f1;
        color: #16796b;
        font-size: 19px;
        margin-bottom: 13px;
    }

    .admin-summary-number {
        font-size: 28px;
        line-height: 1;
        font-weight: 800;
        color: #173f39;
    }

    .admin-summary-label {
        margin-top: 7px;
        color: #71807d;
        font-size: 13px;
    }


    /* =========================================================
   MAIN GRID
========================================================= */

    .admin-main-grid {
        display: grid;
        grid-template-columns:
            minmax(300px, 0.8fr) minmax(500px, 1.5fr);
        gap: 22px;
        align-items: start;
    }


    /* =========================================================
   CARD
========================================================= */

    .admin-card {
        background: #ffffff;
        border: 1px solid #e4ebe9;
        border-radius: 18px;
        box-shadow:
            0 6px 24px rgba(24, 68, 60, 0.06);
        overflow: hidden;
    }

    .admin-card-header {
        padding: 19px 21px;
        border-bottom: 1px solid #edf1f0;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .admin-card-header-icon {
        width: 40px;
        height: 40px;
        border-radius: 11px;
        background: #e7f6f1;
        color: #16796b;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .admin-card-header h3 {
        margin: 0;
        color: #20433e;
        font-size: 17px;
        font-weight: 750;
    }

    .admin-card-header p {
        margin: 3px 0 0;
        font-size: 12px;
        color: #82908d;
    }


    /* =========================================================
   FORM
========================================================= */

    .admin-form-body {
        padding: 22px;
    }

    .form-group {
        margin-bottom: 17px;
    }

    .form-label {
        display: block;
        margin-bottom: 7px;
        color: #38504b;
        font-size: 13px;
        font-weight: 700;
    }

    .form-label .required {
        color: #d9534f;
    }

    .form-control,
    .form-select {
        width: 100%;
        min-height: 45px;
        padding: 10px 13px;
        border: 1px solid #d9e3e0;
        border-radius: 10px;
        background: #fbfdfc;
        color: #263c38;
        font-size: 14px;
        outline: none;
        transition: .2s;
        box-sizing: border-box;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: #4da997;
        box-shadow:
            0 0 0 3px rgba(77, 169, 151, .12);
        background: #ffffff;
    }

    .form-help {
        margin-top: 6px;
        font-size: 11px;
        color: #899692;
    }

    .admin-form-row {
        display: grid;
        grid-template-columns:
            repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .admin-form-actions {
        margin-top: 20px;
        padding-top: 18px;
        border-top: 1px solid #edf1f0;
    }

    .btn-add-admin {
        width: 100%;
        border: none;
        border-radius: 11px;
        padding: 12px 17px;
        background: #16796b;
        color: #ffffff;
        font-weight: 700;
        font-size: 14px;
        cursor: pointer;
        transition: .2s;
    }

    .btn-add-admin:hover {
        background: #12685c;
        transform: translateY(-1px);
    }


    /* =========================================================
   DEPARTMENT
========================================================= */

    .department-list {
        padding: 12px;
    }

    .department-item {
        border: 1px solid #e8efed;
        border-radius: 13px;
        margin-bottom: 10px;
        overflow: hidden;
    }

    .department-item:last-child {
        margin-bottom: 0;
    }

    .department-title {
        padding: 13px 14px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }

    .department-name {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        color: #314c47;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.4;
    }

    .department-name i {
        color: #268c7d;
        margin-top: 1px;
    }

    .department-count {
        min-width: 29px;
        height: 26px;
        padding: 0 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 20px;
        background: #e8f6f1;
        color: #16796b;
        font-size: 12px;
        font-weight: 800;
    }


    /* =========================================================
   ADMIN LIST
========================================================= */

    .admin-list-body {
        padding: 12px;
    }

    .admin-empty {
        text-align: center;
        padding: 45px 20px;
        color: #8a9895;
    }

    .admin-empty i {
        display: block;
        font-size: 38px;
        margin-bottom: 12px;
        color: #b7c8c4;
    }

    .admin-empty strong {
        display: block;
        color: #536762;
        margin-bottom: 5px;
    }

    .department-admin-section {
        border: 1px solid #e7eeec;
        border-radius: 15px;
        overflow: hidden;
        margin-bottom: 14px;
    }

    .department-admin-section:last-child {
        margin-bottom: 0;
    }

    .department-admin-header {
        padding: 13px 16px;
        background: #f5faf8;
        border-bottom: 1px solid #e6eeeb;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }

    .department-admin-header strong {
        color: #244740;
        font-size: 13px;
    }

    .department-admin-header span {
        font-size: 11px;
        color: #7c8b87;
    }

    .admin-user-item {
        padding: 15px 16px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        border-bottom: 1px solid #edf1f0;
    }

    .admin-user-item:last-child {
        border-bottom: none;
    }

    .admin-user-info {
        min-width: 0;
    }

    .admin-user-name {
        color: #243e39;
        font-size: 14px;
        font-weight: 750;
    }

    .admin-user-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 5px 10px;
        margin-top: 5px;
        color: #7b8986;
        font-size: 11px;
    }

    .admin-user-meta span {
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    .admin-user-meta i {
        color: #55988d;
    }

    .admin-user-actions {
        flex-shrink: 0;
        display: flex;
        gap: 7px;
    }

    .action-form {
        margin: 0;
    }

    .action-btn {
        min-width: 36px;
        height: 36px;
        border: none;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: .2s;
        font-size: 14px;
    }

    .action-btn:hover {
        transform: translateY(-1px);
    }

    .action-btn.suspend {
        background: #fff7df;
        color: #a87909;
    }

    .action-btn.activate {
        background: #e8f7f0;
        color: #21805e;
    }

    .action-btn.delete {
        background: #fff0ee;
        color: #c04b42;
    }


    /* =========================================================
   STATUS
========================================================= */

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 750;
    }

    .status-badge.active {
        background: #e9f8f1;
        color: #227a59;
    }

    .status-badge.suspended {
        background: #fff4dc;
        color: #a3740a;
    }


    /* =========================================================
   PASSWORD NOTICE
========================================================= */

    .password-notice {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 12px 13px;
        margin-bottom: 18px;
        background: #fff9e8;
        border: 1px solid #f2df9d;
        border-left: 4px solid #e0b83f;
        border-radius: 10px;
        color: #735c1c;
        font-size: 12px;
        line-height: 1.5;
    }

    .password-notice i {
        font-size: 16px;
        margin-top: 1px;
    }


    /* =========================================================
   RESPONSIVE
========================================================= */

    @media (max-width: 1100px) {

        .admin-main-grid {
            grid-template-columns: 1fr;
        }

    }

    @media (max-width: 700px) {

        .admin-summary-grid {
            grid-template-columns: 1fr;
        }

        .admin-form-row {
            grid-template-columns: 1fr;
        }

        .admin-page-header {
            align-items: center;
        }

        .admin-page-title {
            font-size: 23px;
        }

        .admin-user-item {
            align-items: flex-start;
            flex-direction: column;
        }

        .admin-user-actions {
            width: 100%;
        }

        .action-btn {
            flex: 1;
        }

    }
</style>


<div class="admin-management-page">

    <!-- =================================================
         PAGE HEADER
    ================================================== -->

    <div class="admin-page-header">

        <div>

            <h1 class="admin-page-title">
                Pengurusan Admin
            </h1>

            <p class="admin-page-subtitle">
                Urus akaun admin sistem Bazar Ramadan Majlis Perbandaran Muar.
            </p>

        </div>

        <div class="admin-page-icon">

            <i class="bi bi-person-gear"></i>

        </div>

    </div>


    <!-- =================================================
         SUCCESS
    ================================================== -->

    <?php if ($successMessage !== ''): ?>

        <div class="admin-alert success">

            <i class="bi bi-check-circle-fill"></i>

            <div>
                <?php echo clean($successMessage); ?>
            </div>

        </div>

    <?php endif; ?>


    <!-- =================================================
         ERROR
    ================================================== -->

    <?php if ($errorMessage !== ''): ?>

        <div class="admin-alert error">

            <i class="bi bi-exclamation-circle-fill"></i>

            <div>
                <?php echo clean($errorMessage); ?>
            </div>

        </div>

    <?php endif; ?>


    <!-- =================================================
         SUMMARY
    ================================================== -->

    <div class="admin-summary-grid">

        <div class="admin-summary-card">

            <div class="admin-summary-icon">
                <i class="bi bi-people-fill"></i>
            </div>

            <div class="admin-summary-number">
                <?php echo $totalAdmin; ?>
            </div>

            <div class="admin-summary-label">
                Jumlah Admin
            </div>

        </div>


        <div class="admin-summary-card">

            <div class="admin-summary-icon">
                <i class="bi bi-person-check-fill"></i>
            </div>

            <div class="admin-summary-number">
                <?php echo $activeAdmin; ?>
            </div>

            <div class="admin-summary-label">
                Admin Aktif
            </div>

        </div>


        <div class="admin-summary-card">

            <div class="admin-summary-icon">
                <i class="bi bi-person-x-fill"></i>
            </div>

            <div class="admin-summary-number">
                <?php echo $suspendedAdmin; ?>
            </div>

            <div class="admin-summary-label">
                Admin Digantung
            </div>

        </div>

    </div>


    <!-- =================================================
         MAIN
    ================================================== -->

    <div class="admin-main-grid">


        <!-- =================================================
             LEFT : ADD ADMIN
        ================================================== -->

        <div class="admin-card">

            <div class="admin-card-header">

                <div class="admin-card-header-icon">
                    <i class="bi bi-person-plus-fill"></i>
                </div>

                <div>

                    <h3>Tambah Admin</h3>

                    <p>
                        Daftar akaun admin baharu
                    </p>

                </div>

            </div>


            <div class="admin-form-body">

                <div class="password-notice">

                    <i class="bi bi-key-fill"></i>

                    <div>
                        Kata laluan awal akan dijana secara automatik
                        berdasarkan nama dan ID staf.
                        Contoh: <strong>A@MPM001</strong>
                    </div>

                </div>


                <form
                    method="POST"
                    action="">

                    <input
                        type="hidden"
                        name="form_action"
                        value="add_admin">


                    <!-- ID STAF -->

                    <div class="form-group">

                        <label class="form-label">

                            ID Staf
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="id_staf"
                            class="form-control"
                            placeholder="Contoh: 00001"
                            maxlength="50"
                            required>

                    </div>


                    <!-- NAMA -->

                    <div class="form-group">

                        <label class="form-label">

                            Nama Penuh
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="nama"
                            class="form-control"
                            placeholder="Masukkan nama penuh"
                            maxlength="150"
                            required>

                    </div>


                    <!-- JAWATAN -->

                    <div class="form-group">

                        <label class="form-label">

                            Jawatan
                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            name="jawatan"
                            class="form-control"
                            placeholder="Contoh: Penolong Pegawai Teknologi Maklumat"
                            maxlength="150"
                            required>

                    </div>


                    <!-- DEPARTMENT -->

                    <div class="form-group">

                        <label class="form-label">

                            Jabatan / Unit
                            <span class="required">*</span>

                        </label>

                        <select
                            name="id_jabatan"
                            class="form-select"
                            required>

                            <option value="">
                                -- Pilih Jabatan / Unit --
                            </option>

                            <?php

                            if ($jabatanResult) {

                                $jabatanResult->data_seek(0);

                                while (
                                    $jabatan =
                                    $jabatanResult->fetch_assoc()
                                ):

                            ?>

                                    <option
                                        value="<?php echo (int)$jabatan['id_jabatan']; ?>">

                                        <?php
                                        echo clean(
                                            $jabatan['nama_jabatan']
                                        );
                                        ?>

                                    </option>

                            <?php

                                endwhile;
                            }

                            ?>

                        </select>

                    </div>


                    <!-- PHONE -->

                    <div class="form-group">

                        <label class="form-label">
                            No. Telefon
                        </label>

                        <input
                            type="text"
                            name="no_telefon"
                            class="form-control"
                            placeholder="Contoh: 06-9521234"
                            maxlength="30">

                    </div>


                    <!-- EMAIL -->

                    <div class="form-group">

                        <label class="form-label">

                            Emel
                            <span class="required">*</span>

                        </label>

                        <input
                            type="email"
                            name="emel"
                            class="form-control"
                            placeholder="contoh@mpm.gov.my"
                            maxlength="150"
                            required>

                    </div>


                    <!-- SUBMIT -->

                    <div class="admin-form-actions">

                        <button
                            type="submit"
                            class="btn-add-admin">

                            <i class="bi bi-person-plus-fill"></i>

                            Tambah Admin

                        </button>

                    </div>

                </form>

            </div>

        </div>



        <!-- =================================================
             RIGHT : ADMIN LIST
        ================================================== -->

        <div class="admin-card">

            <div class="admin-card-header">

                <div class="admin-card-header-icon">
                    <i class="bi bi-people-fill"></i>
                </div>

                <div>

                    <h3>Rekod Admin</h3>

                    <p>
                        Senarai admin mengikut jabatan
                    </p>

                </div>

            </div>


            <div class="admin-list-body">

                <?php

                /* =============================================
                   GET ALL DEPARTMENTS
                ============================================= */

                $departmentListStmt = $conn->query("
                    SELECT
                        id_jabatan,
                        nama_jabatan
                    FROM jabatan
                    ORDER BY nama_jabatan ASC
                ");


                $hasAdmin = false;


                if ($departmentListStmt):

                    while (
                        $department =
                        $departmentListStmt->fetch_assoc()
                    ):


                        $departmentID =
                            (int)$department['id_jabatan'];


                        /* -------------------------------------
                           GET ADMIN FOR THIS DEPARTMENT
                        ------------------------------------- */

                        $adminStmt = $conn->prepare("
                            SELECT
                                p.id_pengguna,
                                p.id_staf,
                                p.nama,
                                p.jawatan,
                                p.no_telefon,
                                p.emel,
                                p.status,
                                p.tarikh_dicipta
                            FROM pengguna p
                            WHERE p.peranan = 'Admin'
                            AND p.id_jabatan = ?
                            ORDER BY p.nama ASC
                        ");

                        $adminStmt->bind_param(
                            "i",
                            $departmentID
                        );

                        $adminStmt->execute();

                        $adminResult =
                            $adminStmt->get_result();


                        if ($adminResult->num_rows === 0) {

                            $adminStmt->close();

                            continue;
                        }


                        $hasAdmin = true;

                ?>

                        <div class="department-admin-section">

                            <div class="department-admin-header">

                                <strong>

                                    <i class="bi bi-building"></i>

                                    <?php
                                    echo clean(
                                        $department['nama_jabatan']
                                    );
                                    ?>

                                </strong>

                                <span>
                                    <?php
                                    echo $adminResult->num_rows;
                                    ?>
                                    admin
                                </span>

                            </div>


                            <?php

                            while (
                                $admin =
                                $adminResult->fetch_assoc()
                            ):

                                $isActive =
                                    $admin['status'] === 'Aktif';
                            ?>

                                <div class="admin-user-item">


                                    <!-- USER INFO -->

                                    <div class="admin-user-info">

                                        <div class="admin-user-name">

                                            <?php
                                            echo clean(
                                                $admin['nama']
                                            );
                                            ?>

                                        </div>


                                        <div class="admin-user-meta">

                                            <span>

                                                <i class="bi bi-person-badge"></i>

                                                <?php
                                                echo clean(
                                                    $admin['id_staf']
                                                );
                                                ?>

                                            </span>


                                            <span>

                                                <i class="bi bi-briefcase"></i>

                                                <?php
                                                echo clean(
                                                    $admin['jawatan']
                                                );
                                                ?>

                                            </span>


                                            <?php if (!empty($admin['emel'])): ?>

                                                <span>

                                                    <i class="bi bi-envelope"></i>

                                                    <?php
                                                    echo clean(
                                                        $admin['emel']
                                                    );
                                                    ?>

                                                </span>

                                            <?php endif; ?>


                                            <span
                                                class="status-badge <?php
                                                                    echo $isActive
                                                                        ? 'active'
                                                                        : 'suspended';
                                                                    ?>

                                                <i class=" bi bi-circle-fill"></i>

                                                <?php
                                                echo $isActive
                                                    ? 'Aktif'
                                                    : 'Tidak Aktif';
                                                ?>

                                            </span>

                                        </div>

                                    </div>


                                    <!-- ACTIONS -->

                                    <div class="admin-user-actions">


                                        <!-- TOGGLE -->

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="
                                            return confirm(
                                                '<?php
                                                    echo $isActive
                                                        ? 'Adakah anda pasti mahu menggantung akaun admin ini?'
                                                        : 'Adakah anda pasti mahu mengaktifkan semula akaun admin ini?';
                                                    ?>'
                                            );
                                        ">

                                            <input
                                                type="hidden"
                                                name="form_action"
                                                value="toggle_status">

                                            <input
                                                type="hidden"
                                                name="id_pengguna"
                                                value="<?php
                                                        echo (int)$admin['id_pengguna'];
                                                        ?>">


                                            <?php if ($isActive): ?>

                                                <button
                                                    type="submit"
                                                    class="action-btn suspend"
                                                    title="Gantung Akaun">

                                                    <i class="bi bi-person-dash-fill"></i>

                                                </button>

                                            <?php else: ?>

                                                <button
                                                    type="submit"
                                                    class="action-btn activate"
                                                    title="Aktifkan Akaun">

                                                    <i class="bi bi-person-check-fill"></i>

                                                </button>

                                            <?php endif; ?>

                                        </form>


                                        <!-- DELETE -->

                                        <?php
                                        $isCurrentUser =
                                            (
                                                $admin['id_staf']
                                                ===
                                                $currentStaffID
                                            );
                                        ?>

                                        <?php if (!$isCurrentUser): ?>

                                            <form
                                                method="POST"
                                                class="action-form"
                                                onsubmit="
                                                return confirm(
                                                    'Adakah anda pasti mahu memadam akaun admin ini? Tindakan ini tidak boleh dibatalkan.'
                                                );
                                            ">

                                                <input
                                                    type="hidden"
                                                    name="form_action"
                                                    value="delete_admin">

                                                <input
                                                    type="hidden"
                                                    name="id_pengguna"
                                                    value="<?php
                                                            echo (int)$admin['id_pengguna'];
                                                            ?>">

                                                <button
                                                    type="submit"
                                                    class="action-btn delete"
                                                    title="Padam Admin">

                                                    <i class="bi bi-trash3-fill"></i>

                                                </button>

                                            </form>

                                        <?php endif; ?>


                                    </div>

                                </div>

                            <?php endwhile; ?>


                        </div>

                    <?php

                        $adminStmt->close();

                    endwhile;

                endif;


                /* =============================================
                   NO ADMIN
                ============================================= */

                if (!$hasAdmin):

                    ?>

                    <div class="admin-empty">

                        <i class="bi bi-person-x"></i>

                        <strong>
                            Tiada Admin
                        </strong>

                        <div>
                            Belum ada akaun Admin yang didaftarkan.
                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>