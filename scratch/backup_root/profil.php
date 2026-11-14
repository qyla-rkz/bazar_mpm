<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($_SESSION['user_staf']) ||
    empty($_SESSION['user_staf'])
) {
    exit('Akses tidak dibenarkan.');
}


$currentStaffID = $_SESSION['user_staf'];

date_default_timezone_set("Asia/Kuala_Lumpur");


/* =========================================================
   GET CURRENT ADMIN
========================================================= */

$sql = "
SELECT
    p.id_pengguna,
    p.id_staf,
    p.nama,
    p.jawatan,
    p.no_telefon,
    p.emel,
    p.peranan,
    p.status,
    j.nama_jabatan

FROM pengguna p

LEFT JOIN jabatan j
ON p.id_jabatan = j.id_jabatan

WHERE p.id_staf = ?

LIMIT 1
";


$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "s",
    $currentStaffID
);

$stmt->execute();

$result = $stmt->get_result();

$admin = $result->fetch_assoc();

$stmt->close();


if (!$admin) {
    exit('Profil tidak dijumpai.');
}


/* =========================================================
   CURRENT USER ID
========================================================= */

$id_pengguna = (int)$admin['id_pengguna'];


/* =========================================================
   STATUS
========================================================= */

/* =========================================================
   STATUS
========================================================= */

$isActive = ($admin['status'] === 'Aktif');


/* =========================================================
   SEND OTP
========================================================= */

if (isset($_POST['send_otp'])) {

    $otp = random_int(100000, 999999);

    $expired_at = date(
        "Y-m-d H:i:s",
        strtotime("+5 minutes")
    );


    /* -----------------------------------------------------
       DELETE OLD OTP
    ----------------------------------------------------- */

    $deleteOtp = $conn->prepare("
        DELETE FROM password_otp
        WHERE id_pengguna = ?
    ");

    $deleteOtp->bind_param(
        "i",
        $id_pengguna
    );

    $deleteOtp->execute();
    $deleteOtp->close();


    /* -----------------------------------------------------
       INSERT NEW OTP
    ----------------------------------------------------- */

    $insertOtp = $conn->prepare("
        INSERT INTO password_otp
        (
            id_pengguna,
            otp,
            expired_at,
            status
        )
        VALUES
        (
            ?,
            ?,
            ?,
            'Pending'
        )
    ");

    $insertOtp->bind_param(
        "iss",
        $id_pengguna,
        $otp,
        $expired_at
    );


    if ($insertOtp->execute()) {

        /*
         * PHPMailer
         * 注意：
         * 这里使用你 Bazar 原本的 Gmail SMTP。
         * 不要把 Gmail App Password 写给我。
         */

        $mail = new PHPMailer(true);

        try {

            $mail->isSMTP();

            $mail->Host = 'smtp.gmail.com';

            $mail->SMTPAuth = true;

            $mail->Username = 'mpmbazarramadan@gmail.com';

            $mail->Password = 'sxso wvnu sadh nvqg';

            $mail->SMTPSecure =
                PHPMailer::ENCRYPTION_SMTPS;

            $mail->Port = 465;


            $mail->setFrom(
                'mpmbazarramadan@gmail.com',
                'Sistem Bazar Ramadan - Majlis Perbandaran Muar'
            );


            $mail->addAddress(
                $admin['emel']
            );


            $mail->isHTML(true);

            $mail->Subject =
                'Bazar Ramadan - Tukar Kata Laluan OTP';


            $mail->Body = '

                    <h2>
                        Tukar Kata Laluan
                    </h2>

                    <p>
                        Salam sejahtera,
                    </p>

                    <p>
                        Kod OTP anda untuk menukar
                        kata laluan ialah:
                    </p>

                    <div style="
                        margin: 20px 0;
                        padding: 15px;
                        background: #eef8f4;
                        border-radius: 10px;
                        text-align: center;
                        font-size: 28px;
                        font-weight: bold;
                        letter-spacing: 6px;
                        color: #176b5b;
                    ">
                        ' . $otp . '
                    </div>

                    <p>
                        Kod OTP ini sah selama
                        <strong>5 minit</strong>.
                    </p>

                    <p>
                        Jangan kongsikan kod OTP ini
                        kepada mana-mana pihak.
                    </p>

                    <p>
                        Terima kasih.
                    </p>
<p style="
    font-weight: bold;
    font-style: italic;
">
    CEKAP, AMANAH, DINAMIK, MAKMUR
</p>
                  <p style="
    font-weight: bold;
    font-style: italic;
">
    <strong>
        Unit Teknologi Maklumat
    </strong><br>
    Majlis Perbandaran Muar
</p>

            ';


            $mail->send();


            /* -------------------------------------------------
               SUCCESS
            ------------------------------------------------- */

            $_SESSION['profil_success'] =
                'OTP telah dihantar ke emel berdaftar anda.';
            $_SESSION['otp_verified'] = false;

            $_SESSION['otp_sent'] = true;

            $_SESSION['otp_modal_open'] = true;
        } catch (Exception $e) {

            $_SESSION['profil_error'] =
                'OTP gagal dihantar. Sila cuba lagi.';
        }
    } else {

        $_SESSION['profil_error'] =
            'OTP gagal dijana. Sila cuba lagi.';
    }


    $insertOtp->close();


    /*
     * Jangan guna header()
     * sebab profil.php berada di dalam
     * a.dashboard.php.
     */

    echo "
    <script>
        window.location.replace(
            'a.dashboard.php?page=profil'
        );
    </script>
";

    exit();
}


/* =========================================================
   VERIFY OTP
========================================================= */

if (isset($_POST['verify_otp'])) {

    $inputOtp = trim($_POST['otp'] ?? '');

    if ($inputOtp === '') {

        $_SESSION['profil_error'] =
            'Sila masukkan kod OTP.';

        $_SESSION['otp_modal_open'] = true;
    } elseif (!preg_match('/^[0-9]{6}$/', $inputOtp)) {

        $_SESSION['profil_error'] =
            'Kod OTP mestilah 6 digit.';

        $_SESSION['otp_modal_open'] = true;
    } else {

        /* -------------------------------------------------
           GET CURRENT OTP
        ------------------------------------------------- */

        $otpStmt = $conn->prepare("
            SELECT
                id_otp,
                otp,
                expired_at,
                status
            FROM password_otp
            WHERE id_pengguna = ?
            AND status = 'Pending'
            ORDER BY id_otp DESC
            LIMIT 1
        ");

        $otpStmt->bind_param(
            "i",
            $id_pengguna
        );

        $otpStmt->execute();

        $otpResult = $otpStmt->get_result();

        $otpData = $otpResult->fetch_assoc();

        $otpStmt->close();


        /* -------------------------------------------------
           OTP NOT FOUND
        ------------------------------------------------- */

        if (!$otpData) {

            $_SESSION['profil_error'] =
                'Kod OTP tidak sah atau telah digunakan.';

            $_SESSION['otp_modal_open'] = true;
        }

        /* -------------------------------------------------
           CHECK EXPIRY
        ------------------------------------------------- */ elseif (
            strtotime($otpData['expired_at']) < time()
        ) {

            $expiredStmt = $conn->prepare("
                UPDATE password_otp
                SET status = 'Expired'
                WHERE id_otp = ?
            ");

            $expiredStmt->bind_param(
                "i",
                $otpData['id_otp']
            );

            $expiredStmt->execute();

            $expiredStmt->close();


            $_SESSION['profil_error'] =
                'Kod OTP telah tamat tempoh. Sila minta OTP baharu.';

            $_SESSION['otp_modal_open'] = true;
        }

        /* -------------------------------------------------
           CHECK OTP
        ------------------------------------------------- */ elseif (!hash_equals(
            (string)$otpData['otp'],
            (string)$inputOtp
        )) {

            $_SESSION['profil_error'] =
                'Kod OTP yang dimasukkan tidak betul.';

            $_SESSION['otp_modal_open'] = true;
        }

        /* -------------------------------------------------
           OTP CORRECT
        ------------------------------------------------- */ else {
            $_SESSION['otp_verified'] = true;

            $_SESSION['otp_id'] =
                (int)$otpData['id_otp'];

            $_SESSION['otp_sent'] = false;

            $_SESSION['otp_modal_open'] = false;

            $_SESSION['profil_success'] =
                'OTP disahkan. Sila masukkan kata laluan baharu.';
        }
    }


    echo "
        <script>
            window.location.href =
                'a.dashboard.php?page=profil';
        </script>
    ";

    exit();
}

/* =========================================================
   CHANGE PASSWORD
========================================================= */

$passwordError = '';

if (isset($_POST['change_password'])) {

    /* Check OTP verification */

    if (
        empty($_SESSION['otp_verified']) ||
        empty($_SESSION['otp_id'])
    ) {
        $_SESSION['profil_error'] =
            'Sila sahkan OTP terlebih dahulu.';

        echo "<script>
            window.location.replace('a.dashboard.php?page=profil');
        </script>";
        exit();
    }

    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $otp_id = (int) $_SESSION['otp_id'];

    /* Check required fields */

    if (
        $old_password === '' ||
        $new_password === '' ||
        $confirm_password === ''
    ) {
        $passwordError = 'Sila lengkapkan semua ruangan.';
    } elseif (strlen($new_password) < 8) {
        $passwordError =
            'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.';
    } elseif ($new_password !== $confirm_password) {
        $passwordError =
            'Pengesahan kata laluan baharu tidak sepadan.';
    } else {

        /* Verify OTP is still valid */

        $checkOtp = $conn->prepare("
            SELECT id_otp
            FROM password_otp
            WHERE id_otp = ?
              AND id_pengguna = ?
              AND status = 'Pending'
              AND expired_at >= NOW()
            LIMIT 1
        ");

        $checkOtp->bind_param(
            "ii",
            $otp_id,
            $id_pengguna
        );

        $checkOtp->execute();
        $validOtp = $checkOtp->get_result()->fetch_assoc();
        $checkOtp->close();

        if (!$validOtp) {

            $passwordError =
                'OTP telah tamat tempoh atau tidak sah. Sila mulakan semula proses.';

            unset(
                $_SESSION['otp_verified'],
                $_SESSION['otp_id'],
                $_SESSION['otp_sent']
            );
        } else {

            /* Get current password */

            $getPassword = $conn->prepare("
                SELECT kata_laluan
                FROM pengguna
                WHERE id_pengguna = ?
                LIMIT 1
            ");

            $getPassword->bind_param(
                "i",
                $id_pengguna
            );

            $getPassword->execute();
            $passwordData = $getPassword->get_result()->fetch_assoc();
            $getPassword->close();

            /* Verify old password using password_hash */

            if (
                !$passwordData ||
                !password_verify(
                    $old_password,
                    $passwordData['kata_laluan']
                )
            ) {
                $passwordError =
                    'Kata laluan lama tidak betul.';
            } elseif (
                password_verify(
                    $new_password,
                    $passwordData['kata_laluan']
                )
            ) {
                $passwordError =
                    'Kata laluan baharu tidak boleh sama dengan kata laluan lama.';
            } else {

                /* Hash new password */

                $hashedPassword = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );

                $conn->begin_transaction();

                try {

                    /* Update password */

                    $updatePassword = $conn->prepare("
                        UPDATE pengguna
                        SET kata_laluan = ?
                        WHERE id_pengguna = ?
                    ");

                    $updatePassword->bind_param(
                        "si",
                        $hashedPassword,
                        $id_pengguna
                    );

                    $updatePassword->execute();

                    if ($updatePassword->affected_rows < 0) {
                        throw new Exception(
                            'Kata laluan gagal dikemas kini.'
                        );
                    }

                    $updatePassword->close();

                    /* Mark OTP as used */

                    $useOtp = $conn->prepare("
                        UPDATE password_otp
                        SET status = 'Used'
                        WHERE id_otp = ?
                          AND id_pengguna = ?
                          AND status = 'Pending'
                    ");

                    $useOtp->bind_param(
                        "ii",
                        $otp_id,
                        $id_pengguna
                    );

                    $useOtp->execute();

                    if ($useOtp->affected_rows !== 1) {
                        throw new Exception(
                            'OTP tidak dapat digunakan.'
                        );
                    }

                    $useOtp->close();

                    $conn->commit();

                    /* Clear OTP session */

                    unset(
                        $_SESSION['otp_verified'],
                        $_SESSION['otp_id'],
                        $_SESSION['otp_sent'],
                        $_SESSION['otp_modal_open']
                    );

                    $_SESSION['profil_success'] =
                        'Kata laluan berjaya ditukar. Sila gunakan kata laluan baharu untuk log masuk seterusnya.';

                    echo "<script>
                        window.location.replace(
                            'a.dashboard.php?page=profil'
                        );
                    </script>";

                    exit();
                } catch (Throwable $e) {

                    $conn->rollback();

                    $passwordError =
                        'Kata laluan gagal dikemas kini. Sila cuba lagi.';
                }
            }
        }
    }
}

/* =========================================================
   OTP STATUS MESSAGE
========================================================= */

$successMessage =
    $_SESSION['profil_success'] ?? '';

$errorMessage =
    $_SESSION['profil_error'] ?? '';

unset($_SESSION['profil_success']);
unset($_SESSION['profil_error']);

?>
<?php if ($successMessage !== ''): ?>
    <div style="
        position: fixed;
        top: 25px;
        right: 25px;
        z-index: 999999;
        padding: 16px 24px;
        background: #e8f7ef;
        color: #176b4e;
        border: 1px solid #b7e4ce;
        border-radius: 10px;
        box-shadow: 0 5px 20px rgba(0,0,0,.12);
        font-weight: bold;
    ">
        <i class="bi bi-check-circle-fill"></i>
        <?= htmlspecialchars($successMessage) ?>
    </div>
<?php endif; ?>

<?php if ($errorMessage !== ''): ?>
    <div style="
        position: fixed;
        top: 25px;
        right: 25px;
        z-index: 999999;
        padding: 16px 24px;
        background: #fff0f0;
        color: #b42318;
        border: 1px solid #f1c0c0;
        border-radius: 10px;
        box-shadow: 0 5px 20px rgba(0,0,0,.12);
        font-weight: bold;
    ">
        <?= htmlspecialchars($errorMessage) ?>
    </div>
<?php endif; ?>


<style>
    /* =====================================================
   OTP MODAL
===================================================== */

    .otp-modal-overlay {
        position: fixed;
        inset: 0;
        z-index: 9999;

        display: flex;
        align-items: center;
        justify-content: center;

        padding: 20px;

        background: rgba(20, 45, 39, .48);
        backdrop-filter: blur(4px);
    }

    .otp-modal {
        width: 100%;
        max-width: 430px;

        background: #ffffff;

        border-radius: 20px;

        padding: 30px;

        box-shadow:
            0 20px 60px rgba(20, 60, 50, .20);

        animation: otpModalIn .2s ease;
    }

    @keyframes otpModalIn {

        from {
            opacity: 0;
            transform: translateY(10px) scale(.98);
        }

        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .otp-modal-icon {
        width: 55px;
        height: 55px;

        margin: 0 auto 16px;

        border-radius: 15px;

        background: #eef8f4;
        color: #21805e;

        display: flex;
        align-items: center;
        justify-content: center;

        font-size: 24px;
    }

    .otp-modal-title {
        margin: 0;

        text-align: center;

        color: #204f46;

        font-size: 19px;
        font-weight: 800;
    }

    .otp-modal-description {
        margin: 8px 0 22px;

        text-align: center;

        color: #7b8a86;

        font-size: 12px;
        line-height: 1.6;
    }

    .otp-input {
        width: 100%;

        padding: 14px 16px;

        border: 1px solid #dce9e4;
        border-radius: 11px;

        background: #fbfdfc;

        color: #204f46;

        text-align: center;

        font-size: 22px;
        font-weight: 800;

        letter-spacing: 7px;

        outline: none;

        box-sizing: border-box;
    }

    .otp-input:focus {
        border-color: #21805e;

        box-shadow:
            0 0 0 3px rgba(33, 128, 94, .10);

        background: #ffffff;
    }

    .otp-button {
        width: 100%;

        margin-top: 15px;

        padding: 13px 16px;

        border: 0;
        border-radius: 10px;

        background: #21805e;
        color: #ffffff;

        font-size: 12px;
        font-weight: 800;

        cursor: pointer;

        transition: .2s ease;
    }

    .otp-button:hover {
        background: #176b4e;
    }

    .otp-cancel {
        width: 100%;

        margin-top: 9px;

        padding: 11px 16px;

        border: 1px solid #dce9e4;
        border-radius: 10px;

        background: #ffffff;
        color: #667772;

        font-size: 12px;
        font-weight: 700;

        cursor: pointer;
    }

    .otp-cancel:hover {
        background: #f5f9f7;
    }

    .otp-alert {
        margin-bottom: 15px;

        padding: 11px 13px;

        border-radius: 9px;

        background: #fff3f3;

        border: 1px solid #f1d2d2;

        color: #b33a3a;

        font-size: 11px;
        line-height: 1.5;
    }

    .profile-page {
        max-width: 1180px;
        margin: 0 auto;
        padding-bottom: 30px;
    }



    .profile-hero {
        position: relative;
        overflow: hidden;
        min-height: 210px;
        padding: 32px 36px;
        border-radius: 22px;
        background:
            linear-gradient(135deg,
                #176b5b 0%,
                #21805e 55%,
                #3b9670 100%);
        box-shadow: 0 12px 30px rgba(24, 105, 87, .16);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 30px;
        color: #ffffff;
    }

    .profile-hero::before {
        content: "";
        position: absolute;
        width: 280px;
        height: 280px;
        border-radius: 50%;
        right: -80px;
        top: -130px;
        background: rgba(255, 255, 255, .08);
    }

    .profile-hero::after {
        content: "";
        position: absolute;
        width: 180px;
        height: 180px;
        border-radius: 50%;
        right: 150px;
        bottom: -120px;
        background: rgba(255, 255, 255, .06);
    }




    .profile-hero-left {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        gap: 22px;
    }

    .profile-avatar {
        width: 92px;
        height: 92px;
        flex-shrink: 0;
        border-radius: 50%;
        background: rgba(255, 255, 255, .18);
        border: 3px solid rgba(255, 255, 255, .65);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 38px;
        font-weight: 800;
        box-shadow: 0 8px 20px rgba(0, 0, 0, .12);
    }

    .profile-hero-text h1 {
        margin: 0 0 5px;
        font-size: 27px;
        font-weight: 800;
        letter-spacing: -.4px;
    }

    .profile-hero-text .position {
        margin: 0 0 13px;
        font-size: 13px;
        opacity: .88;
    }

    .profile-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .profile-meta-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 10px;
        border-radius: 20px;
        background: rgba(255, 255, 255, .13);
        font-size: 11px;
        font-weight: 650;
    }

    .profile-meta-item i {
        font-size: 12px;
    }



    .profile-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .profile-status-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #b9f2d5;
    }



    .profile-hero-action {
        position: relative;
        z-index: 2;
        flex-shrink: 0;
    }

    .password-button {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        padding: 13px 18px;
        border: 1px solid rgba(255, 255, 255, .35);
        border-radius: 11px;
        background: #ffffff;
        color: #176b5b;
        font-size: 12px;
        font-weight: 800;
        text-decoration: none;
        box-shadow: 0 7px 18px rgba(0, 0, 0, .12);
        transition: .2s ease;
    }

    .password-button:hover {
        transform: translateY(-2px);
        color: #145746;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .17);
    }

    .password-button i {
        font-size: 15px;
    }



    .profile-section-title {
        margin: 30px 0 15px;
    }

    .profile-section-title h2 {
        margin: 0;
        color: #204f46;
        font-size: 17px;
        font-weight: 800;
    }

    .profile-section-title p {
        margin: 4px 0 0;
        color: #84928e;
        font-size: 12px;
    }


    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 15px;
    }



    .profile-info-item {
        position: relative;
        display: flex;
        align-items: center;
        gap: 15px;
        min-height: 82px;
        padding: 17px 19px;
        border-radius: 14px;
        background: #ffffff;
        border: 1px solid #e7efec;
        box-shadow: 0 4px 15px rgba(31, 78, 67, .045);
        transition: .2s ease;
    }

    .profile-info-item:hover {
        transform: translateY(-2px);
        border-color: #cde5dd;
        box-shadow: 0 8px 20px rgba(31, 78, 67, .08);
    }



    .profile-info-icon {
        width: 43px;
        height: 43px;
        flex-shrink: 0;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eef8f4;
        color: #21805e;
        font-size: 18px;
    }

    .profile-info-icon.yellow {
        background: #fff7e4;
        color: #b28216;
    }


    .profile-info-content {
        min-width: 0;
    }

    .profile-info-label {
        margin-bottom: 4px;
        color: #8a9793;
        font-size: 10px;
        font-weight: 750;
        text-transform: uppercase;
        letter-spacing: .5px;
    }

    .profile-info-value {
        color: #263e38;
        font-size: 13px;
        font-weight: 700;
        word-break: break-word;
    }


    .profile-security {
        margin-top: 25px;
        padding: 22px 24px;
        border-radius: 16px;
        background: linear-gradient(135deg,
                #f0faf6,
                #f8fcfa);
        border: 1px solid #d9eee6;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
    }

    .security-left {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .security-icon {
        width: 46px;
        height: 46px;
        flex-shrink: 0;
        border-radius: 13px;
        background: #dff3ea;
        color: #21805e;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    .security-text h3 {
        margin: 0 0 4px;
        color: #24584e;
        font-size: 14px;
        font-weight: 800;
    }

    .security-text p {
        margin: 0;
        color: #73847f;
        font-size: 11px;
        line-height: 1.6;
    }

    .security-button {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 15px;
        border-radius: 9px;
        background: #21805e;
        color: #ffffff;
        text-decoration: none;
        font-size: 11px;
        font-weight: 750;
        white-space: nowrap;
        transition: .2s ease;
    }

    .security-button:hover {
        background: #176b4e;
        color: #ffffff;
    }



    @media (max-width: 850px) {

        .profile-hero {
            align-items: flex-start;
            flex-direction: column;
            padding: 28px;
        }

        .profile-hero-action {
            width: 100%;
        }

        .password-button {
            width: 100%;
            justify-content: center;
        }

        .profile-info-grid {
            grid-template-columns: 1fr;
        }

        .profile-security {
            align-items: flex-start;
            flex-direction: column;
        }

        .security-button {
            width: 100%;
            justify-content: center;
        }

    }


    @media (max-width: 550px) {

        .profile-hero-left {
            align-items: flex-start;
            flex-direction: column;
        }

        .profile-avatar {
            width: 75px;
            height: 75px;
            font-size: 30px;
        }

        .profile-hero-text h1 {
            font-size: 22px;
        }

    }


    /* =====================================================
   PASSWORD MODAL - CSS ONLY
===================================================== */

    #newPasswordModal {
        position: fixed !important;
        inset: 0 !important;
        z-index: 99999 !important;

        display: flex !important;
        align-items: center !important;
        justify-content: center !important;

        padding: 20px !important;
        box-sizing: border-box !important;

        background: rgba(20, 45, 39, 0.55) !important;
        backdrop-filter: blur(4px);
    }

    #newPasswordModal .password-modal {
        display: block !important;
        position: relative !important;

        width: 100% !important;
        max-width: 460px !important;
        max-height: calc(100vh - 40px) !important;
        overflow-y: auto !important;

        margin: auto !important;
        padding: 30px !important;
        box-sizing: border-box !important;

        background: #ffffff !important;
        border: 1px solid #e3eee8 !important;
        border-radius: 20px !important;

        box-shadow: 0 20px 60px rgba(20, 60, 50, 0.25) !important;

        opacity: 1 !important;
        visibility: visible !important;
    }

    /* HEADER */

    #newPasswordModal .password-modal-header {
        display: block !important;
        margin-bottom: 24px !important;
        text-align: center !important;
    }

    #newPasswordModal .password-modal-icon {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;

        width: 58px !important;
        height: 58px !important;
        margin: 0 auto 15px !important;

        border-radius: 16px !important;
        background: #eef8f4 !important;
        color: #21805e !important;

        font-size: 25px !important;
    }

    #newPasswordModal .password-modal-header h3 {
        margin: 0 0 9px !important;
        color: #204f46 !important;
        font-size: 21px !important;
        font-weight: 800 !important;
        line-height: 1.4 !important;
    }

    #newPasswordModal .password-modal-header p {
        margin: 0 !important;
        color: #788781 !important;
        font-size: 13px !important;
        line-height: 1.7 !important;
    }

    /* INPUT FIELDS */

    #newPasswordModal .password-field {
        display: block !important;
        margin-bottom: 17px !important;
    }

    #newPasswordModal .password-field label {
        display: block !important;
        margin-bottom: 8px !important;
        color: #344c46 !important;
        font-size: 13px !important;
        font-weight: 700 !important;
    }

    #newPasswordModal .password-input-wrapper {
        display: flex !important;
        align-items: center !important;
        gap: 11px !important;

        width: 100% !important;
        min-height: 49px !important;
        padding: 0 13px !important;
        box-sizing: border-box !important;

        background: #fbfdfc !important;
        border: 1px solid #dce9e4 !important;
        border-radius: 10px !important;
    }

    #newPasswordModal .password-input-wrapper:focus-within {
        background: #ffffff !important;
        border-color: #21805e !important;
        box-shadow: 0 0 0 3px rgba(33, 128, 94, 0.10) !important;
    }

    #newPasswordModal .password-input-wrapper>i {
        flex-shrink: 0 !important;
        color: #81938d !important;
        font-size: 16px !important;
    }

    #newPasswordModal .password-input-wrapper input {
        flex: 1 !important;
        width: 100% !important;
        min-width: 0 !important;
        height: 47px !important;
        padding: 0 !important;
        margin: 0 !important;

        box-sizing: border-box !important;
        border: none !important;
        outline: none !important;
        box-shadow: none !important;

        background: transparent !important;
        color: #263e38 !important;

        font-family: inherit !important;
        font-size: 13px !important;
    }

    #newPasswordModal .password-input-wrapper input::placeholder {
        color: #a0aaa6 !important;
        font-size: 12px !important;
    }

    /* PASSWORD HINT */

    #newPasswordModal .password-hint {
        display: flex !important;
        align-items: flex-start !important;
        gap: 8px !important;

        margin: 2px 0 18px !important;
        color: #788781 !important;

        font-size: 12px !important;
        line-height: 1.6 !important;
    }

    #newPasswordModal .password-hint i {
        flex-shrink: 0 !important;
        margin-top: 2px !important;
        color: #21805e !important;
    }

    /* ERROR MESSAGE */

    #newPasswordModal .password-alert {
        display: flex !important;
        align-items: flex-start !important;
        gap: 9px !important;

        margin-bottom: 17px !important;
        padding: 12px 14px !important;

        color: #b33a3a !important;
        background: #fff3f3 !important;
        border: 1px solid #f1d2d2 !important;
        border-radius: 9px !important;

        font-size: 12px !important;
        line-height: 1.6 !important;
    }

    /* SUBMIT BUTTON */

    #newPasswordModal .password-submit-btn {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;

        width: 100% !important;
        min-height: 48px !important;
        margin-top: 6px !important;
        padding: 12px 16px !important;

        box-sizing: border-box !important;

        color: #ffffff !important;
        background: #21805e !important;
        border: 1px solid #21805e !important;
        border-radius: 10px !important;

        font-family: inherit !important;
        font-size: 13px !important;
        font-weight: 700 !important;

        cursor: pointer !important;
    }

    #newPasswordModal .password-submit-btn:hover {
        background: #176b4e !important;
        border-color: #176b4e !important;
    }

    /* MOBILE */

    @media (max-width: 480px) {
        #newPasswordModal .password-modal {
            padding: 24px 20px !important;
            border-radius: 15px !important;
        }

        #newPasswordModal .password-modal-header h3 {
            font-size: 19px !important;
        }
    }
</style>


<div class="profile-page">


    <!-- =====================================================
         PROFILE HERO
    ====================================================== -->

    <div class="profile-hero">


        <div class="profile-hero-left">


            <div class="profile-avatar">

                <?= strtoupper(
                    substr(
                        trim($admin['nama']),
                        0,
                        1
                    )
                ) ?>

            </div>


            <div class="profile-hero-text">

                <h1>
                    <?= htmlspecialchars($admin['nama']) ?>
                </h1>

                <p class="position">

                    <?= htmlspecialchars(
                        $admin['jawatan'] ?: 'Admin'
                    ) ?>

                </p>


                <div class="profile-meta">


                    <span class="profile-meta-item">

                        <i class="bi bi-person-badge-fill"></i>

                        <?= htmlspecialchars(
                            $admin['id_staf']
                        ) ?>

                    </span>


                    <span class="profile-meta-item">

                        <i class="bi bi-circle-fill"></i>

                        <span class="profile-status">

                            <span class="profile-status-dot"></span>

                            <?= $isActive
                                ? 'Aktif'
                                : 'Tidak Aktif'
                            ?>

                        </span>

                    </span>


                </div>

            </div>

        </div>


        <div class="profile-hero-action">

            <form method="POST" style="margin:0;">

                <button
                    type="button"
                    class="password-button"
                    id="openPasswordConfirmBtn">

                    <i class="bi bi-shield-lock-fill"></i>
                    Tukar Kata Laluan

                </button>
            </form>

        </div>


    </div>



    <!-- =====================================================
         PROFILE INFORMATION
    ====================================================== -->

    <div class="profile-section-title">

        <h2>Maklumat Akaun</h2>

        <p>
            Maklumat yang didaftarkan untuk akaun pentadbir anda.
        </p>

    </div>


    <div class="profile-info-grid">


        <!-- NAMA -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-person-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Nama
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['nama']
                    ) ?>

                </div>

            </div>

        </div>


        <!-- ID STAF -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-person-badge-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    ID Staf
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['id_staf']
                    ) ?>

                </div>

            </div>

        </div>


        <!-- JAWATAN -->

        <div class="profile-info-item">

            <div class="profile-info-icon yellow">

                <i class="bi bi-briefcase-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Jawatan
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['jawatan'] ?: '-'
                    ) ?>

                </div>

            </div>

        </div>


        <!-- TELEFON -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-telephone-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    No. Telefon
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['no_telefon'] ?: '-'
                    ) ?>

                </div>

            </div>

        </div>


        <!-- EMAIL -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-envelope-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Emel
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['emel']
                    ) ?>

                </div>

            </div>

        </div>


        <!-- JABATAN -->

        <div class="profile-info-item">

            <div class="profile-info-icon yellow">

                <i class="bi bi-building-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Jabatan
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['nama_jabatan'] ?: '-'
                    ) ?>

                </div>

            </div>

        </div>


        <!-- PERANAN -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-shield-check"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Peranan
                </div>

                <div class="profile-info-value">

                    <?= htmlspecialchars(
                        $admin['peranan'] ?: '-'
                    ) ?>

                </div>

            </div>

        </div>


        <!-- STATUS -->

        <div class="profile-info-item">

            <div class="profile-info-icon">

                <i class="bi bi-check-circle-fill"></i>

            </div>

            <div class="profile-info-content">

                <div class="profile-info-label">
                    Status Akaun
                </div>

                <div class="profile-info-value">

                    <span
                        class="profile-status
                        <?= $isActive
                            ? 'active'
                            : 'suspended'
                        ?>">

                        <span class="profile-status-dot"></span>

                        <?= $isActive
                            ? 'Aktif'
                            : 'Tidak Aktif'
                        ?>

                    </span>

                </div>

            </div>

        </div>


    </div>

</div>
<!-- =====================================================
     CONFIRM CHANGE PASSWORD MODAL
====================================================== -->

<div
    class="otp-modal-overlay"
    id="passwordConfirmModal"
    style="display:none;">


    <div class="otp-modal">

        <div class="otp-modal-icon">

            <i class="bi bi-shield-lock-fill"></i>

        </div>

        <h3 class="otp-modal-title">

            Tukar Kata Laluan

        </h3>

        <p class="otp-modal-description">

            Adakah anda pasti mahu menukar kata laluan?

            <br><br>

            Kod OTP akan dihantar ke emel berdaftar anda
            untuk pengesahan.

        </p>


        <form method="POST">

            <button
                type="submit"
                name="send_otp"
                class="otp-button">

                <i class="bi bi-envelope-fill"></i>

                Ya, Hantar OTP

            </button>

        </form>


        <button
            type="button"
            class="otp-cancel"
            id="closePasswordConfirmBtn">

            Batal

        </button>

    </div>

</div>

<?php if (
    !empty($_SESSION['otp_sent']) &&
    empty($_SESSION['otp_verified'])
): ?>

    <div class="otp-modal-overlay" id="otpModal" style="display:flex;">
        <div class="otp-modal">

            <div class="otp-modal-icon">

                <i class="bi bi-shield-lock-fill"></i>

            </div>


            <h3 class="otp-modal-title">
                Pengesahan OTP
            </h3>


            <p class="otp-modal-description">

                Kod OTP telah dihantar ke emel
                berdaftar anda.

                <br>

                Sila masukkan kod 6 digit untuk
                meneruskan proses tukar kata laluan.

            </p>


            <?php if (!empty($errorMessage)): ?>

                <div class="otp-alert">

                    <i class="bi bi-exclamation-circle-fill"></i>

                    <?= htmlspecialchars(
                        $errorMessage
                    ) ?>

                </div>

            <?php endif; ?>


            <form method="POST">

                <input
                    type="text"
                    name="otp"
                    class="otp-input"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    autocomplete="one-time-code"
                    placeholder="000000"
                    required>


                <button
                    type="submit"
                    name="verify_otp"
                    class="otp-button">

                    <i class="bi bi-check-circle-fill"></i>

                    Sahkan OTP

                </button>

            </form>

            <button
                type="button"
                class="otp-cancel"
                id="closeOtpModalBtn">
                Batal
            </button>

        </div>

    </div>

<?php endif; ?>

<?php if (!empty($_SESSION['otp_verified'])): ?>

    <div class="otp-modal-overlay" id="newPasswordModal">

        <div class="password-modal">

            <div class="password-modal-header">
                <div class="password-modal-icon">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>

                <h3>Tukar Kata Laluan</h3>

                <p>
                    OTP berjaya disahkan. Sila sahkan kata laluan lama
                    sebelum menetapkan kata laluan baharu.
                </p>
            </div>

            <?php if (!empty($passwordError)): ?>
                <div class="password-alert">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <?= htmlspecialchars($passwordError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="a.dashboard.php?page=profil">

                <div class="password-field">
                    <label for="old_password">
                        Kata Laluan Lama
                    </label>

                    <div class="password-input-wrapper">
                        <i class="bi bi-lock"></i>

                        <input
                            type="password"
                            id="old_password"
                            name="old_password"
                            placeholder="Masukkan kata laluan lama"
                            autocomplete="current-password"
                            required>
                    </div>
                </div>

                <div class="password-field">
                    <label for="new_password">
                        Kata Laluan Baharu
                    </label>

                    <div class="password-input-wrapper">
                        <i class="bi bi-key"></i>

                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            placeholder="Minimum 8 aksara"
                            minlength="8"
                            autocomplete="new-password"
                            required>
                    </div>
                </div>

                <div class="password-field">
                    <label for="confirm_password">
                        Sahkan Kata Laluan Baharu
                    </label>

                    <div class="password-input-wrapper">
                        <i class="bi bi-shield-check"></i>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Masukkan semula kata laluan baharu"
                            minlength="8"
                            autocomplete="new-password"
                            required>
                    </div>
                </div>

                <div class="password-hint">
                    <i class="bi bi-info-circle"></i>
                    Gunakan sekurang-kurangnya 8 aksara untuk kata laluan baharu.
                </div>

                <button
                    type="submit"
                    name="change_password"
                    class="password-submit-btn">
                    <i class="bi bi-check-circle"></i>
                    Simpan Kata Laluan
                </button>

            </form>

        </div>

    </div>

<?php endif; ?>

<script>
    document.addEventListener('click', function(event) {

        const openBtn = event.target.closest(
            '#openPasswordConfirmBtn'
        );

        const closeConfirmBtn = event.target.closest(
            '#closePasswordConfirmBtn'
        );

        const closeOtpBtn = event.target.closest(
            '#closeOtpModalBtn'
        );

        const confirmModal = document.getElementById(
            'passwordConfirmModal'
        );

        const otpModal = document.getElementById(
            'otpModal'
        );

        if (openBtn && confirmModal) {
            confirmModal.style.display = 'flex';
        }

        if (closeConfirmBtn && confirmModal) {
            confirmModal.style.display = 'none';
        }

        if (closeOtpBtn && otpModal) {
            otpModal.style.display = 'none';
        }

    });


    function closePasswordConfirmModal() {

        const modal =
            document.getElementById('passwordConfirmModal');

        if (modal) {

            modal.style.display = 'none';

        }

    }
    document.addEventListener('DOMContentLoaded', function() {

        const otpInput = document.querySelector('.otp-input');

        if (!otpInput) {
            return;
        }


        /* =====================================================
           AUTO FOCUS
        ===================================================== */

        otpInput.focus();


        /* =====================================================
           ONLY NUMBERS + MAX 6 DIGITS
        ===================================================== */

        otpInput.addEventListener('input', function() {

            this.value = this.value
                .replace(/\D/g, '')
                .slice(0, 6);

        });


        /* =====================================================
           PREVENT NON-NUMERIC KEY
        ===================================================== */

        otpInput.addEventListener('keydown', function(event) {

            const allowedKeys = [
                'Backspace',
                'Delete',
                'ArrowLeft',
                'ArrowRight',
                'Tab',
                'Home',
                'End'
            ];

            if (
                allowedKeys.includes(event.key) ||
                event.ctrlKey ||
                event.metaKey
            ) {
                return;
            }

            if (!/^[0-9]$/.test(event.key)) {
                event.preventDefault();
            }

        });


        /* =====================================================
           PASTE
        ===================================================== */

        otpInput.addEventListener('paste', function(event) {

            event.preventDefault();

            const pastedText =
                (event.clipboardData || window.clipboardData)
                .getData('text');

            this.value = pastedText
                .replace(/\D/g, '')
                .slice(0, 6);

        });

    });
</script>