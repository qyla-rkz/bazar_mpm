<?php

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

requireStaffRole(['Staf', 'Ketua Jabatan', 'Super Admin']);

if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}

$currentStaffID = $_SESSION['user_staf'] ?? '';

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
    p.emel,
    p.peranan,
    p.status,
    p.gambar,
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
   PENGENDALIAN MUAT NAIK / PADAM GAMBAR PROFIL
========================================================= */
$msgAvatarSuccess = '';
$msgAvatarError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
    $msgAvatarError = 'Token keselamatan (CSRF) tidak sah. Sila muat semula halaman dan cuba lagi.';
    $_POST = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kemaskini_gambar') {
    if (isset($_POST['padam_gambar']) && $_POST['padam_gambar'] === '1') {
        if (!empty($admin['gambar'])) {
            $oldFile = __DIR__ . '/../' . ltrim($admin['gambar'], '/');
            if (file_exists($oldFile)) {
                @unlink($oldFile);
            }
        }
        $upStmt = $conn->prepare("UPDATE pengguna SET gambar = NULL WHERE id_staf = ?");
        if ($upStmt) {
            $upStmt->bind_param("s", $currentStaffID);
            $upStmt->execute();
            $upStmt->close();
        }
        $admin['gambar'] = null;
        $_SESSION['user_gambar'] = null;
        $msgAvatarSuccess = 'Gambar profil telah berjaya dipadam.';
    } elseif (isset($_FILES['gambar_profil']) && $_FILES['gambar_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['gambar_profil'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $msgAvatarError = 'Ralat semasa memuat naik fail gambar. Sila cuba lagi.';
        } else {
            $allowedMimes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($mime, $allowedMimes) || !in_array($ext, $allowedExts)) {
                $msgAvatarError = 'Format fail tidak sah. Sila muat naik fail gambar (JPG, JPEG, PNG, WEBP) sahaja.';
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $msgAvatarError = 'Saiz fail gambar melebihi had 5MB.';
            } else {
                $targetDir = __DIR__ . '/../uploads/profil/';
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                $safeStaff = preg_replace('/[^a-zA-Z0-9_-]/', '', $currentStaffID ?: 'staf');
                $newFilename = 'profil_' . $safeStaff . '_' . time() . '.' . $ext;
                $targetPath = $targetDir . $newFilename;
                $dbPath = 'uploads/profil/' . $newFilename;

                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    if (!empty($admin['gambar'])) {
                        $oldFile = __DIR__ . '/../' . ltrim($admin['gambar'], '/');
                        if (file_exists($oldFile)) {
                            @unlink($oldFile);
                        }
                    }

                    $upStmt = $conn->prepare("UPDATE pengguna SET gambar = ? WHERE id_staf = ?");
                    if ($upStmt) {
                        $upStmt->bind_param("ss", $dbPath, $currentStaffID);
                        $upStmt->execute();
                        $upStmt->close();
                    }

                    $admin['gambar'] = $dbPath;
                    $_SESSION['user_gambar'] = $dbPath;
                    $msgAvatarSuccess = 'Gambar profil anda telah berjaya dikemaskini!';
                } else {
                    $msgAvatarError = 'Gagal menyimpan fail gambar ke pelayan.';
                }
            }
        }
    } else {
        $msgAvatarError = 'Sila pilih fail gambar untuk dimuat naik.';
    }
}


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

            $smtpHost = $_ENV['SMTP_HOST'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com');
            $smtpUser = $_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'smartbazar.mpmuar@gmail.com');
            $smtpPass = $_ENV['SMTP_PASS'] ?? (getenv('SMTP_PASS') ?: '');
            $smtpPort = (int)($_ENV['SMTP_PORT'] ?? (getenv('SMTP_PORT') ?: 465));
            $smtpSecureSetting = strtolower(trim($_ENV['SMTP_SECURE'] ?? (getenv('SMTP_SECURE') ?: 'ssl')));
            if ($smtpSecureSetting === 'none' || $smtpSecureSetting === 'false' || $smtpSecureSetting === '') {
                $smtpSecure = '';
            } elseif ($smtpSecureSetting === 'ssl' || $smtpPort === 465) {
                $smtpSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $smtpSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
            $mail->SMTPSecure = $smtpSecure;
            if ($smtpSecure === '') {
                $mail->SMTPAutoTLS = false;
            }
            $mail->Port = $smtpPort;
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];

            $mail->setFrom(
                $smtpUser,
                'SMART BAZAR@MUAR - Majlis Perbandaran Muar'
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
     * dashboard.php.
     */

    echo "
    <script>
        window.location.replace(
            'dashboard.php?page=profil'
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
                'dashboard.php?page=profil';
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
            window.location.replace('dashboard.php?page=profil');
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
    } elseif (!preg_match('/[A-Z]/', $new_password) || !preg_match('/[a-z]/', $new_password)) {
        $passwordError =
            'Kata laluan baharu mestilah mengandungi kedua-dua huruf besar dan kecil.';
    } elseif (!preg_match('/[0-9]/', $new_password)) {
        $passwordError =
            'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 nombor.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $new_password)) {
        $passwordError =
            'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 simbol khas (e.g. @, #, $, !).';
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
                            'dashboard.php?page=profil'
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
        align-items: flex-start;
        justify-content: center;

        padding: 20px;
        box-sizing: border-box;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;

        background: rgba(20, 45, 39, .48);
        backdrop-filter: blur(4px);
    }

    .otp-modal {
        width: 100%;
        max-width: 430px;
        max-height: calc(100vh - 40px);
        max-height: calc(100dvh - 40px);
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
        margin: auto;
        box-sizing: border-box;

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

    .profile-avatar-wrapper {
        position: relative;
        display: inline-block;
        flex-shrink: 0;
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
        cursor: pointer;
        overflow: hidden;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .profile-avatar:hover {
        transform: scale(1.03);
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.2);
    }

    .avatar-camera-badge {
        position: absolute;
        bottom: 2px;
        right: 2px;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: #0f766e;
        color: #ffffff;
        border: 2px solid #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        cursor: pointer;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.25);
        transition: all 0.2s ease;
    }

    .avatar-camera-badge:hover {
        background: #0d9488;
        transform: scale(1.15);
    }

    .upload-photo-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 18px;
        border-radius: 9px;
        background: rgba(255, 255, 255, 0.18);
        color: #ffffff;
        border: 1.5px solid rgba(255, 255, 255, 0.45);
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        backdrop-filter: blur(4px);
        transition: all 0.2s ease;
    }

    .upload-photo-btn:hover {
        background: rgba(255, 255, 255, 0.32);
        border-color: #ffffff;
        color: #ffffff;
        transform: translateY(-1px);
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
        align-items: flex-start !important;
        justify-content: center !important;

        padding: 20px !important;
        box-sizing: border-box !important;
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch !important;
        overscroll-behavior: contain !important;

        background: rgba(20, 45, 39, 0.55) !important;
        backdrop-filter: blur(4px);
    }

    #newPasswordModal .password-modal {
        display: block !important;
        position: relative !important;

        width: 100% !important;
        max-width: 460px !important;
        max-height: calc(100vh - 40px) !important;
        max-height: calc(100dvh - 40px) !important;
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch !important;
        overscroll-behavior: contain !important;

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

    /* Sembunyikan ikon mata bawaan pelayar (Microsoft Edge & IE) */
    input[type="password"]::-ms-reveal,
    input[type="password"]::-ms-clear {
        display: none !important;
        width: 0 !important;
        height: 0 !important;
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

    /* TABLET & SHORT VIEWPORT */

    @media (max-width: 1024px), (max-height: 760px) {
        .otp-modal-overlay,
        #newPasswordModal {
            padding: 16px !important;
        }

        .otp-modal,
        #newPasswordModal .password-modal {
            max-height: calc(100vh - 32px) !important;
            max-height: calc(100dvh - 32px) !important;
            padding: 24px 22px !important;
        }

        #newPasswordModal .password-modal-header {
            margin-bottom: 18px !important;
        }

        #newPasswordModal .password-modal-icon {
            width: 50px !important;
            height: 50px !important;
            margin-bottom: 12px !important;
            font-size: 22px !important;
        }

        #newPasswordModal .password-field {
            margin-bottom: 14px !important;
        }

        #newPasswordModal .password-hint {
            margin: 2px 0 14px !important;
        }
    }

    /* MOBILE */

    @media (max-width: 576px) {
        .otp-modal-overlay,
        #newPasswordModal {
            padding: 12px !important;
        }

        .otp-modal,
        #newPasswordModal .password-modal {
            max-height: calc(100vh - 24px) !important;
            max-height: calc(100dvh - 24px) !important;
            padding: 20px 16px !important;
            border-radius: 16px !important;
        }

        #newPasswordModal .password-modal-icon {
            width: 46px !important;
            height: 46px !important;
            margin-bottom: 10px !important;
            border-radius: 13px !important;
            font-size: 20px !important;
        }

        #newPasswordModal .password-modal-header {
            margin-bottom: 16px !important;
        }

        #newPasswordModal .password-modal-header h3 {
            font-size: 18px !important;
            margin-bottom: 6px !important;
        }

        #newPasswordModal .password-modal-header p {
            font-size: 12px !important;
            line-height: 1.5 !important;
        }

        #newPasswordModal .password-field {
            margin-bottom: 13px !important;
        }

        #newPasswordModal .password-field label {
            font-size: 12.5px !important;
            margin-bottom: 6px !important;
        }

        #newPasswordModal .password-input-wrapper {
            min-height: 44px !important;
            padding: 0 11px !important;
        }

        #newPasswordModal .password-input-wrapper input {
            height: 42px !important;
            font-size: 14px !important;
        }

        #newPasswordModal .password-submit-btn {
            min-height: 44px !important;
            padding: 10px 14px !important;
        }

        #newPasswordModal .pw-requirements-popover {
            width: 100% !important;
            max-width: 100% !important;
            left: 0 !important;
            right: 0 !important;
            box-sizing: border-box !important;
        }
    }
</style>


<div class="profile-page">

    <?php if (!empty($msgAvatarSuccess)): ?>
        <div class="alert alert-success d-flex align-items-center mb-4 shadow-sm" style="border-radius:12px; border:none; background:#ecfdf5; color:#065f46; padding:14px 18px;">
            <i class="bi bi-check-circle-fill me-2 fs-5 text-success"></i>
            <div><?= htmlspecialchars($msgAvatarSuccess) ?></div>
        </div>
    <?php endif; ?>
    <?php if (!empty($msgAvatarError)): ?>
        <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" style="border-radius:12px; border:none; background:#fef2f2; color:#991b1b; padding:14px 18px;">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5 text-danger"></i>
            <div><?= htmlspecialchars($msgAvatarError) ?></div>
        </div>
    <?php endif; ?>

    <!-- =====================================================
         PROFILE HERO
    ====================================================== -->

    <div class="profile-hero">


        <div class="profile-hero-left">


            <div class="profile-avatar-wrapper">
                <div class="profile-avatar" onclick="openAvatarModal()" title="Klik untuk tukar gambar profil">
                    <?php if (!empty($admin['gambar']) && file_exists(__DIR__ . '/../' . ltrim($admin['gambar'], '/'))): ?>
                        <img src="../<?= htmlspecialchars(ltrim($admin['gambar'], '/')) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                        <?= strtoupper(
                            substr(
                                trim($admin['nama']),
                                0,
                                1
                            )
                        ) ?>
                    <?php endif; ?>
                </div>
                <button type="button" class="avatar-camera-badge" onclick="openAvatarModal()" title="Muat Naik / Tukar Gambar Profil">
                    <i class="bi bi-camera-fill"></i>
                </button>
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


        <div class="profile-hero-action" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">

            <button
                type="button"
                class="upload-photo-btn"
                onclick="openAvatarModal()">
                <i class="bi bi-camera-fill"></i>
                Kemaskini Gambar
            </button>

            <form method="POST" style="margin:0;">
<?= csrfField() ?>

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
            Maklumat yang didaftarkan untuk akaun staf anda.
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
<?= csrfField() ?>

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
<?= csrfField() ?>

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

            <form method="POST" action="dashboard.php?page=profil">
<?= csrfField() ?>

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
                        <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('old_password', this)" title="Papar/Sembunyi Kata Laluan" style="background:none; border:none; color:#81938d; cursor:pointer; padding:0 5px;">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="password-field position-relative">
                    <div style="display:flex; align-items:center; gap:6px; margin-bottom:8px;">
                        <label for="new_password" style="margin-bottom:0;">
                            Kata Laluan Baharu
                        </label>
                        <button type="button" class="info-badge-btn" id="adminPwInfoBtn" onclick="toggleAdminRequirementsPopover(event)" title="Syarat Kata Laluan" style="display:inline-flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:50%; background:#e0f2fe; color:#0284c7; font-size:11px; border:none; cursor:pointer;">
                            <i class="bi bi-info"></i>
                        </button>
                    </div>

                    <!-- Floating Requirements Popover -->
                    <div class="pw-requirements-popover" id="adminPwRequirementsPopover" style="position:absolute; bottom:calc(100% + 8px); left:0; background:#ffffff; border-radius:14px; padding:14px 18px; box-shadow:0 12px 30px rgba(15,23,42,0.12); border:1px solid #e2e8f0; z-index:9999; width:310px; display:none;">
                        <div style="font-weight:700; font-size:0.88rem; color:#0f172a; margin-bottom:8px;">Syarat Kata Laluan:</div>
                        <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:8px;">
                            <li class="admin-pw-req" id="admin-req-length" style="font-size:0.82rem; color:#64748b; display:flex; align-items:center; gap:8px;">
                                <span class="admin-req-icon" style="width:18px; height:18px; border-radius:4px; display:flex; align-items:center; justify-content:center; font-size:11px; background:#e2e8f0; color:#94a3b8;"><i class="bi bi-check-lg"></i></span>
                                <span>Sekurang-kurangnya 8 aksara</span>
                            </li>
                            <li class="admin-pw-req" id="admin-req-case" style="font-size:0.82rem; color:#64748b; display:flex; align-items:center; gap:8px;">
                                <span class="admin-req-icon" style="width:18px; height:18px; border-radius:4px; display:flex; align-items:center; justify-content:center; font-size:11px; background:#e2e8f0; color:#94a3b8;"><i class="bi bi-check-lg"></i></span>
                                <span>Mengandungi huruf besar &amp; kecil</span>
                            </li>
                            <li class="admin-pw-req" id="admin-req-number" style="font-size:0.82rem; color:#64748b; display:flex; align-items:center; gap:8px;">
                                <span class="admin-req-icon" style="width:18px; height:18px; border-radius:4px; display:flex; align-items:center; justify-content:center; font-size:11px; background:#e2e8f0; color:#94a3b8;"><i class="bi bi-check-lg"></i></span>
                                <span>Mengandungi sekurang-kurangnya 1 nombor</span>
                            </li>
                            <li class="admin-pw-req" id="admin-req-symbol" style="font-size:0.82rem; color:#64748b; display:flex; align-items:center; gap:8px;">
                                <span class="admin-req-icon" style="width:18px; height:18px; border-radius:4px; display:flex; align-items:center; justify-content:center; font-size:11px; background:#e2e8f0; color:#94a3b8;"><i class="bi bi-check-lg"></i></span>
                                <span>Mengandungi 1 simbol khas (e.g. @, #, $, !)</span>
                            </li>
                        </ul>
                    </div>

                    <div class="password-input-wrapper">
                        <i class="bi bi-key"></i>

                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            placeholder="Min 8 aksara"
                            minlength="8"
                            autocomplete="new-password"
                            required>
                        <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('new_password', this)" title="Papar/Sembunyi Kata Laluan" style="background:none; border:none; color:#81938d; cursor:pointer; padding:0 5px;">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>

                    <!-- Password strength meter -->
                    <div style="height:6px; border-radius:9999px; background:#e2e8f0; overflow:hidden; margin-top:8px; margin-bottom:5px;">
                        <div id="adminStrengthBar" style="height:100%; width:0%; transition:all 0.3s; border-radius:9999px;"></div>
                    </div>
                    <div id="adminStrengthText" style="font-size:12px; color:#64748b; font-weight:500;">
                        Kekuatan Kata Laluan: <span style="color:#94a3b8;">Belum diisi</span>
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
                            placeholder="Ulang kata laluan baru"
                            minlength="8"
                            autocomplete="new-password"
                            required>
                        <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('confirm_password', this)" title="Papar/Sembunyi Kata Laluan" style="background:none; border:none; color:#81938d; cursor:pointer; padding:0 5px;">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div id="adminMatchFeedback" style="font-size:12px; margin-top:4px; min-height:16px;"></div>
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

    function togglePasswordVisibility(inputId, btn) {
        const input = document.getElementById(inputId);
        if (!input) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
        }
    }

    function toggleAdminRequirementsPopover(e) {
        if (e) e.stopPropagation();
        const pop = document.getElementById('adminPwRequirementsPopover');
        if (pop) pop.style.display = (pop.style.display === 'block') ? 'none' : 'block';
    }

    const adminNewPw = document.getElementById('new_password');
    const adminConfirmPw = document.getElementById('confirm_password');
    const adminPopover = document.getElementById('adminPwRequirementsPopover');
    const adminInfoBtn = document.getElementById('adminPwInfoBtn');

    if (adminInfoBtn && adminPopover) {
        adminInfoBtn.addEventListener('mouseenter', function() {
            adminPopover.style.display = 'block';
        });
        adminInfoBtn.addEventListener('mouseleave', function() {
            setTimeout(function() {
                if (!adminPopover.matches(':hover') && document.activeElement !== adminNewPw) {
                    adminPopover.style.display = 'none';
                }
            }, 100);
        });
        adminPopover.addEventListener('mouseenter', function() {
            adminPopover.style.display = 'block';
        });
        adminPopover.addEventListener('mouseleave', function() {
            if (document.activeElement !== adminNewPw) {
                adminPopover.style.display = 'none';
            }
        });
    }

    if (adminNewPw) {
        adminNewPw.addEventListener('focus', function() {
            if (adminPopover) adminPopover.style.display = 'block';
        });

        adminNewPw.addEventListener('input', function() {
            const val = this.value;
            const reqLength = val.length >= 8;
            const reqCase = /[A-Z]/.test(val) && /[a-z]/.test(val);
            const reqNumber = /[0-9]/.test(val);
            const reqSymbol = /[^A-Za-z0-9]/.test(val);

            updateAdminReq('admin-req-length', reqLength);
            updateAdminReq('admin-req-case', reqCase);
            updateAdminReq('admin-req-number', reqNumber);
            updateAdminReq('admin-req-symbol', reqSymbol);

            let score = 0;
            if (reqLength) score++;
            if (reqCase) score++;
            if (reqNumber) score++;
            if (reqSymbol) score++;

            const bar = document.getElementById('adminStrengthBar');
            const text = document.getElementById('adminStrengthText');

            if (bar && text) {
                if (val.length === 0) {
                    bar.style.width = '0%';
                    bar.style.backgroundColor = '#e2e8f0';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#94a3b8;">Belum diisi</span>';
                } else if (score === 1) {
                    bar.style.width = '25%';
                    bar.style.backgroundColor = '#ef4444';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ef4444; font-weight:700;">Sangat Lemah</span>';
                } else if (score === 2) {
                    bar.style.width = '50%';
                    bar.style.backgroundColor = '#f97316';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#f97316; font-weight:700;">Lemah</span>';
                } else if (score === 3) {
                    bar.style.width = '75%';
                    bar.style.backgroundColor = '#eab308';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ca8a04; font-weight:700;">Sederhana</span>';
                } else {
                    bar.style.width = '100%';
                    bar.style.backgroundColor = '#10b981';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#10b981; font-weight:700;">Kuat</span>';
                }
            }

            checkAdminMatch();
        });
    }

    function updateAdminReq(elId, isValid) {
        const el = document.getElementById(elId);
        if (!el) return;
        const iconWrap = el.querySelector('.admin-req-icon');
        if (isValid) {
            el.style.color = '#0f172a';
            el.style.fontWeight = '500';
            if (iconWrap) {
                iconWrap.style.background = '#10b981';
                iconWrap.style.color = '#ffffff';
            }
        } else {
            el.style.color = '#64748b';
            el.style.fontWeight = 'normal';
            if (iconWrap) {
                iconWrap.style.background = '#e2e8f0';
                iconWrap.style.color = '#94a3b8';
            }
        }
    }

    if (adminConfirmPw) {
        adminConfirmPw.addEventListener('input', checkAdminMatch);
    }

    function checkAdminMatch() {
        if (!adminNewPw || !adminConfirmPw) return;
        const p1 = adminNewPw.value;
        const p2 = adminConfirmPw.value;
        const fb = document.getElementById('adminMatchFeedback');
        if (!fb) return;

        if (p2.length === 0) {
            fb.innerHTML = '';
            return;
        }
        if (p1 === p2) {
            fb.innerHTML = '<span style="color:#10b981; font-weight:600;"><i class="bi bi-check-circle"></i> Kata laluan sepadan</span>';
        } else {
            fb.innerHTML = '<span style="color:#ef4444; font-weight:600;"><i class="bi bi-x-circle"></i> Kata laluan tidak sepadan</span>';
        }
    }

    document.addEventListener('click', function(e) {
        if (adminPopover && adminPopover.style.display === 'block') {
            const btn = document.getElementById('adminPwInfoBtn');
            if (adminNewPw && !adminNewPw.contains(e.target) && !adminPopover.contains(e.target) && (!btn || !btn.contains(e.target))) {
                adminPopover.style.display = 'none';
            }
        }
    });

    // PENGENDALIAN MODAL GAMBAR PROFIL
    function openAvatarModal() {
        const modal = document.getElementById('avatarModal');
        if (modal) modal.style.display = 'flex';
    }

    function closeAvatarModal() {
        const modal = document.getElementById('avatarModal');
        if (modal) modal.style.display = 'none';
    }

    function previewStaffAvatar(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (file.size > 5 * 1024 * 1024) {
                alert('Saiz fail gambar melebihi had 5MB. Sila pilih gambar yang lebih kecil.');
                input.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.getElementById('modalAvatarImg');
                const initial = document.getElementById('modalAvatarInitial');
                if (img) {
                    img.src = e.target.result;
                    img.style.display = 'block';
                }
                if (initial) {
                    initial.style.display = 'none';
                }
            };
            reader.readAsDataURL(file);
        }
    }

    function confirmDeleteAvatar() {
        if (confirm('Adakah anda pasti ingin memadam gambar profil ini?')) {
            document.getElementById('deleteAvatarForm').submit();
        }
    }
</script>

<!-- MODAL MUAT NAIK GAMBAR PROFIL -->
<div class="otp-modal-overlay" id="avatarModal" style="display:none;">
    <div class="otp-modal" style="max-width: 460px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 40px; height: 40px; border-radius: 10px; background: #ecfdf5; color: #0f766e; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                    <i class="bi bi-camera-fill"></i>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 18px; font-weight: 700; color: #1e293b;">Kemaskini Gambar Profil</h3>
                    <p style="margin: 0; font-size: 12px; color: #64748b;">Pilih gambar profil baharu untuk akaun anda</p>
                </div>
            </div>
            <button type="button" onclick="closeAvatarModal()" style="border: none; background: transparent; font-size: 22px; color: #94a3b8; cursor: pointer;">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form method="POST" action="dashboard.php?page=profil" enctype="multipart/form-data" id="avatarUploadForm">
<?= csrfField() ?>
            <input type="hidden" name="action" value="kemaskini_gambar">

            <!-- Pratonton Gambar -->
            <div style="display: flex; flex-direction: column; align-items: center; margin-bottom: 22px;">
                <div id="modalAvatarPreviewBox" style="width: 120px; height: 120px; border-radius: 50%; border: 3px solid #0f766e; overflow: hidden; display: flex; align-items: center; justify-content: center; background: #f8fafc; box-shadow: 0 4px 14px rgba(0,0,0,0.1); margin-bottom: 12px; position: relative;">
                    <?php if (!empty($admin['gambar']) && file_exists(__DIR__ . '/../' . ltrim($admin['gambar'], '/'))): ?>
                        <img id="modalAvatarImg" src="../<?= htmlspecialchars(ltrim($admin['gambar'], '/')) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;">
                        <span id="modalAvatarInitial" style="display: none; font-size: 42px; font-weight: 800; color: #0f766e;"><?= strtoupper(substr(trim($admin['nama']), 0, 1)) ?></span>
                    <?php else: ?>
                        <img id="modalAvatarImg" src="" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover; display: none;">
                        <span id="modalAvatarInitial" style="font-size: 42px; font-weight: 800; color: #0f766e;"><?= strtoupper(substr(trim($admin['nama']), 0, 1)) ?></span>
                    <?php endif; ?>
                </div>
                <div style="font-size: 11.5px; color: #64748b; text-align: center;">
                    Pratonton gambar profil semasa / baharu
                </div>
            </div>

            <!-- Input Fail -->
            <div style="margin-bottom: 18px;">
                <label for="inputGambarProfil" style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
                    Pilih Fail Gambar
                </label>
                <input type="file" name="gambar_profil" id="inputGambarProfil" accept="image/jpeg,image/png,image/jpg,image/webp" class="form-control" onchange="previewStaffAvatar(this)" style="font-size: 13px; border-radius: 8px; border: 1.5px solid #cbd5e1; padding: 8px 12px; width: 100%;">
                <div style="font-size: 11px; color: #64748b; margin-top: 5px;">
                    <i class="bi bi-info-circle me-1"></i> Format: <b>JPG, JPEG, PNG atau WEBP</b> sahaja. Saiz maks: <b>5MB</b>.
                </div>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 24px; flex-wrap: wrap;">
                <?php if (!empty($admin['gambar'])): ?>
                    <button type="button" onclick="confirmDeleteAvatar()" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 9px 16px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                        <i class="bi bi-trash"></i> Padam
                    </button>
                <?php endif; ?>
                <button type="button" onclick="closeAvatarModal()" style="background: #f1f5f9; color: #475569; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer;">
                    Batal
                </button>
                <button type="submit" id="btnSubmitAvatar" style="background: #0f766e; color: #ffffff; border: none; padding: 9px 20px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                    <i class="bi bi-check-lg"></i> Simpan Gambar
                </button>
            </div>
        </form>

        <!-- Form Tersembunyi untuk Padam Gambar -->
        <form method="POST" action="dashboard.php?page=profil" id="deleteAvatarForm" style="display:none;">
<?= csrfField() ?>
            <input type="hidden" name="action" value="kemaskini_gambar">
            <input type="hidden" name="padam_gambar" value="1">
        </form>
    </div>
</div>