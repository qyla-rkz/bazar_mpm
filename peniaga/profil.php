<?php
// peniaga/profil.php - Pengurusan Profil & Keselamatan Peniaga MPM
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

date_default_timezone_set("Asia/Kuala_Lumpur");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pastikan jadual email_otp_codes wujud
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS `email_otp_codes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(255) NOT NULL,
            `role` VARCHAR(30) NOT NULL DEFAULT 'peniaga',
            `purpose` VARCHAR(30) NOT NULL DEFAULT 'change_password',
            `otp_hash` VARCHAR(64) NOT NULL,
            `verified` TINYINT(1) NOT NULL DEFAULT 0,
            `used` TINYINT(1) NOT NULL DEFAULT 0,
            `attempts` INT NOT NULL DEFAULT 0,
            `expires_at` DATETIME NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_lookup` (`email`, `role`, `purpose`, `used`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {}

// Semak log masuk peniaga (RBAC)
requirePeniagaAuth('../login_peniaga.php');

$userEmail = $_SESSION['user_emel'] ?? '';
$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);

// Ambil rekod peniaga dari pangkalan data
$stmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
$stmt->bind_param("is", $peniagaId, $userEmail);
$stmt->execute();
$res = $stmt->get_result();
$peniaga = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;

$successMsg = '';
$errorMsg = '';
$pwOtpError = '';
$pwModalError = '';

if (!empty($_SESSION['peniaga_pw_success'])) {
    $successMsg = $_SESSION['peniaga_pw_success'];
    unset($_SESSION['peniaga_pw_success']);
}
if (!empty($_SESSION['peniaga_pw_error'])) {
    $errorMsg = $_SESSION['peniaga_pw_error'];
    unset($_SESSION['peniaga_pw_error']);
}
if (!empty($_SESSION['peniaga_pw_otp_error'])) {
    $pwOtpError = $_SESSION['peniaga_pw_otp_error'];
    unset($_SESSION['peniaga_pw_otp_error']);
}

// Senarai Poskod Rasmi Daerah Muar (15 poskod sah)
$senaraiPoskodMuar = getPoskodDaerahMuar();

// Tentukan status kunci bagi No. IC dan Poskod (dikunci sebaik sahaja diisi semasa pendaftaran / profil)
$existingNoKpFormatted = formatNoKp($peniaga['no_kp'] ?? '');
$existingCleanNoKp = preg_replace('/\D/', '', $existingNoKpFormatted);
$isIcLocked = (strlen($existingCleanNoKp) === 12 && isJohorIc($existingNoKpFormatted));

$existingPoskod = trim((string)($peniaga['poskod'] ?? ''));
$isPoskodLocked = (!empty($existingPoskod) && isPoskodMuar($existingPoskod));

function resolveProfilePic($pic) {
    if (empty($pic)) return '';
    return secureDocumentUrl((string)$pic, '../');
}

// 0. KEMASKINI GAMBAR PROFIL & GAMBAR PEMOHON (TERUS DARI AVATAR BANNER)
if (isPostSizeExceeded()) {
    $errorMsg = 'Saiz gambar yang dimuat naik terlalu besar dan melebihi had pelayan. Sila pilih gambar yang lebih kecil (maksimum 5MB).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
    $errorMsg = 'Token keselamatan (CSRF) tidak sah. Sila muat semula halaman dan cuba lagi.';
    $_POST = [];
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_avatar') {
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    if ($curId > 0 && isset($_FILES['gambar_pemohon']) && $_FILES['gambar_pemohon']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['gambar_pemohon'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = getUploadErrorMessage((int)$file['error'], 'Gambar Pemohon', '5MB');
        } else {
            $fileSize = $file['size'];
            $fileTmp  = $file['tmp_name'];
            $fileName = $file['name'];
            $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
            $detectedMime = $finfo ? strtolower((string)finfo_file($finfo, $fileTmp)) : '';
            if ($finfo) finfo_close($finfo);
            $imgInfo = @getimagesize($fileTmp);

            if ($fileExt === '' && isset($mimeToExt[$detectedMime])) {
                $fileExt = $mimeToExt[$detectedMime];
            }

            if (!in_array($fileExt, $allowedExts, true) || ($detectedMime !== '' && !in_array($detectedMime, $allowedMimes, true)) || $imgInfo === false) {
                $errorMsg = 'Format gambar tidak sah. Sila muat naik fail JPG, JPEG, PNG atau WEBP yang sah sahaja.';
            } elseif ($fileSize > 5 * 1024 * 1024) {
                $errorMsg = 'Saiz gambar melebihi had maksimum 5MB.';
            } else {
                $curUsername = trim($peniaga['username'] ?? '');
                $safeUser = preg_replace('/[^a-zA-Z0-9_-]/', '_', $curUsername);
                if (empty($safeUser)) $safeUser = 'user_' . $curId;
                $uploadDir = __DIR__ . '/../uploads/permohonan/' . $safeUser . '/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $newFileName = 'gambar_pemohon_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $fileExt;
                $targetPath = $uploadDir . $newFileName;
                if (move_uploaded_file($fileTmp, $targetPath)) {
                    $gambarPemohonPath = '../uploads/permohonan/' . $safeUser . '/' . $newFileName;
                    $upImg = $conn->prepare("UPDATE peniaga SET gambar_pemohon = ? WHERE id_peniaga = ?");
                    $upImg->bind_param("si", $gambarPemohonPath, $curId);
                    if ($upImg->execute()) {
                        $_SESSION['peniaga_gambar_pemohon'] = $gambarPemohonPath;
                        $peniaga['gambar_pemohon'] = $gambarPemohonPath;
                        $successMsg = 'Gambar profil & gambar pemohon anda telah berjaya dikemaskini!';
                    } else {
                        error_log('Avatar update DB error: ' . $conn->error);
                        $errorMsg = 'Ralat sistem semasa menyimpan gambar profil. Sila cuba lagi.';
                    }
                    $upImg->close();
                } else {
                    $errorMsg = 'Gagal menyimpan fail gambar ke pelayan.';
                }
            }
        }
    } else {
        $errorMsg = 'Sila pilih fail gambar untuk dimuat naik.';
    }
}

// 1. KEMASKINI MAKLUMAT DIRI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $nama = trim($_POST['nama'] ?? '');
    if ($isIcLocked) {
        $no_kp = $existingNoKpFormatted;
        $digits_no_kp = $existingCleanNoKp;
    } else {
        $raw_no_kp = trim($_POST['no_kp'] ?? '');
        $digits_no_kp = preg_replace('/\D/', '', $raw_no_kp);
        $no_kp = formatNoKp($digits_no_kp);
    }
    $no_tel = trim($_POST['no_tel'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $poskod = $isPoskodLocked ? $existingPoskod : trim($_POST['poskod'] ?? '');

    if (empty($nama) || empty($email) || empty($username)) {
        $errorMsg = 'Sila lengkapkan nama, username, dan emel.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Format alamat emel tidak sah.';
    } elseif (empty($digits_no_kp)) {
        $errorMsg = 'Sila masukkan No. Kad Pengenalan anda.';
    } elseif (strlen($digits_no_kp) !== 12 || !preg_match('/^\d{6}-\d{2}-\d{4}$/', $no_kp)) {
        $errorMsg = 'No. Kad Pengenalan mestilah mengikut format XXXXXX-XX-XXXX (12 digit nombor).';
    } elseif (!isJohorIc($no_kp)) {
        $errorMsg = 'No. Kad Pengenalan mestilah kod negeri Johor (01, 21, 22, 23, 24) sahaja.';
    } elseif (empty($no_tel)) {
        $errorMsg = 'Sila masukkan nombor telefon anda.';
    } elseif (empty($alamat)) {
        $errorMsg = 'Sila masukkan alamat kediaman anda.';
    } elseif (empty($poskod) || !isPoskodMuar($poskod)) {
        $errorMsg = 'Sila pilih poskod yang sah di dalam Daerah Muar sahaja.';
    } else {
        $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
        $chk = $conn->prepare("SELECT id_peniaga FROM peniaga WHERE (username = ? OR email = ? OR (REPLACE(REPLACE(TRIM(COALESCE(no_kp, '')), '-', ''), ' ', '') = ? AND no_kp != '')) AND id_peniaga != ? LIMIT 1");
        $chk->bind_param("sssi", $username, $email, $digits_no_kp, $curId);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $errorMsg = 'Username, emel atau No. Kad Pengenalan ini telah digunakan oleh akaun lain.';
        } else {
            $up = $conn->prepare("UPDATE peniaga SET nama = ?, no_kp = ?, no_tel = ?, email = ?, username = ?, alamat = ?, poskod = ? WHERE id_peniaga = ?");
            $up->bind_param("sssssssi", $nama, $no_kp, $no_tel, $email, $username, $alamat, $poskod, $curId);
            if ($up->execute()) {
                $_SESSION['peniaga_nama']           = $nama;
                $_SESSION['user_nama']              = $nama;
                $_SESSION['peniaga_no_kp']          = $no_kp;
                $_SESSION['user_no_kp']             = $no_kp;
                $_SESSION['peniaga_username']       = $username;
                $_SESSION['peniaga_tel']            = $no_tel;
                $_SESSION['peniaga_alamat']         = $alamat;
                $_SESSION['peniaga_poskod']         = $poskod;
                $_SESSION['user_emel']              = $email;
                $successMsg = 'Maklumat profil anda telah berjaya dikemaskini!';

                $peniaga['nama']           = $nama;
                $peniaga['no_kp']          = $no_kp;
                $peniaga['no_tel']         = $no_tel;
                $peniaga['email']          = $email;
                $peniaga['username']       = $username;
                $peniaga['alamat']         = $alamat;
                $peniaga['poskod']         = $poskod;

                // Kemaskini status kunci serta-merta selepas simpanan berjaya
                $existingNoKpFormatted = $no_kp;
                $existingCleanNoKp     = $digits_no_kp;
                $isIcLocked            = (strlen($existingCleanNoKp) === 12 && isJohorIc($existingNoKpFormatted));
                $existingPoskod        = $poskod;
                $isPoskodLocked        = (!empty($existingPoskod) && isPoskodMuar($existingPoskod));
            } else {
                $errorMsg = safeErrorMessage('Ralat pangkalan data semasa mengemaskini profil.', $conn->error);
            }
        }
    }
}

// 2A. HANTAR OTP E-MEL UNTUK TUKAR KATA LALUAN PENIAGA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_pw_otp') {
    $targetEmail = trim((string)($peniaga['email'] ?? ''));
    if (empty($targetEmail) || !filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['peniaga_pw_error'] = 'Alamat e-mel berdaftar tidak sah. Sila kemaskini e-mel anda terlebih dahulu.';
        header('Location: profil.php');
        exit;
    }

    $otp       = (string)random_int(100000, 999999);
    $otpHash   = hash('sha256', $otp);
    $expiredAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
    $role      = 'peniaga';
    $purpose   = 'change_password';

    $delOld = $conn->prepare("DELETE FROM email_otp_codes WHERE email = ? AND role = ? AND purpose = ? AND used = 0");
    if ($delOld) {
        $delOld->bind_param("sss", $targetEmail, $role, $purpose);
        $delOld->execute();
        $delOld->close();
    }

    $insOtp = $conn->prepare("INSERT INTO email_otp_codes (email, role, purpose, otp_hash, expires_at) VALUES (?, ?, ?, ?, ?)");
    if ($insOtp) {
        $insOtp->bind_param("sssss", $targetEmail, $role, $purpose, $otpHash, $expiredAt);
        if ($insOtp->execute()) {
            try {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $smtpHost = $_ENV['SMTP_HOST'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com');
                $smtpUser = $_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'smartbazar.mpmuar@gmail.com');
                $smtpPass = $_ENV['SMTP_PASS'] ?? (getenv('SMTP_PASS') ?: '');
                $smtpPort = (int)($_ENV['SMTP_PORT'] ?? (getenv('SMTP_PORT') ?: 465));
                $smtpSecureSetting = strtolower(trim($_ENV['SMTP_SECURE'] ?? (getenv('SMTP_SECURE') ?: 'ssl')));
                if ($smtpSecureSetting === 'none' || $smtpSecureSetting === 'false' || $smtpSecureSetting === '') {
                    $smtpSecure = '';
                    $mail->SMTPAutoTLS = false;
                } elseif ($smtpSecureSetting === 'ssl' || $smtpPort === 465) {
                    $smtpSecure = PHPMailer::ENCRYPTION_SMTPS;
                } else {
                    $smtpSecure = PHPMailer::ENCRYPTION_STARTTLS;
                }

                $mail->Host       = $smtpHost;
                $mail->SMTPAuth   = true;
                $mail->Username   = $smtpUser;
                $mail->Password   = $smtpPass;
                $mail->SMTPSecure = $smtpSecure;
                $mail->Port       = $smtpPort;
                $mail->CharSet    = 'UTF-8';
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true
                    ]
                ];

                $mail->setFrom($smtpUser, 'SMART BAZAR@MUAR - Majlis Perbandaran Muar');
                $mail->addAddress($targetEmail, $peniaga['nama'] ?? 'Peniaga');
                $mail->isHTML(true);
                $mail->Subject = 'Bazar Ramadan - Tukar Kata Laluan OTP';
                $mail->Body = '
                    <h2>Tukar Kata Laluan</h2>
                    <p>Salam sejahtera <strong>' . htmlspecialchars($peniaga['nama'] ?? 'Peniaga', ENT_QUOTES, 'UTF-8') . '</strong>,</p>
                    <p>Kod OTP anda untuk menukar kata laluan akaun peniaga SMART BAZAR@MUAR ialah:</p>
                    <div style="margin: 20px 0; padding: 15px; background: #eef8f4; border-radius: 10px; text-align: center; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #176b5b;">
                        ' . $otp . '
                    </div>
                    <p>Kod OTP ini sah selama <strong>5 minit</strong>.</p>
                    <p>Jangan kongsikan kod OTP ini kepada mana-mana pihak.</p>
                    <p>Terima kasih.</p>
                    <p style="font-weight: bold; font-style: italic;">CEKAP, AMANAH, DINAMIK, MAKMUR</p>
                    <p style="font-weight: bold; font-style: italic;"><strong>Unit Teknologi Maklumat</strong><br>Majlis Perbandaran Muar</p>
                ';
                $mail->send();

                $_SESSION['peniaga_pw_otp_sent']     = true;
                $_SESSION['peniaga_pw_otp_verified'] = false;
                $_SESSION['peniaga_pw_success']      = 'Kod OTP 6 digit telah dihantar ke emel berdaftar anda.';
            } catch (MailerException $e) {
                error_log('Peniaga OTP mail error: ' . $e->getMessage());
                $_SESSION['peniaga_pw_error'] = 'OTP gagal dihantar ke emel buat masa ini. Sila cuba lagi.';
            }
        } else {
            $_SESSION['peniaga_pw_error'] = 'OTP gagal dijana. Sila cuba lagi.';
        }
        $insOtp->close();
    } else {
        $_SESSION['peniaga_pw_error'] = 'Ralat sistem semasa menjana OTP.';
    }

    header('Location: profil.php');
    exit;
}

// 2B. SAHKAN KOD OTP E-MEL PENIAGA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_pw_otp') {
    $inputOtp    = trim($_POST['otp'] ?? '');
    $targetEmail = trim((string)($peniaga['email'] ?? ''));
    $role        = 'peniaga';
    $purpose     = 'change_password';

    if ($inputOtp === '' || !preg_match('/^[0-9]{6}$/', $inputOtp)) {
        $_SESSION['peniaga_pw_otp_error'] = 'Kod OTP mestilah 6 digit nombor.';
        $_SESSION['peniaga_pw_otp_sent']  = true;
    } else {
        $stmtOtp = $conn->prepare("SELECT id, otp_hash, expires_at, attempts FROM email_otp_codes WHERE email = ? AND role = ? AND purpose = ? AND used = 0 ORDER BY id DESC LIMIT 1");
        if ($stmtOtp) {
            $stmtOtp->bind_param("sss", $targetEmail, $role, $purpose);
            $stmtOtp->execute();
            $otpRow = $stmtOtp->get_result()->fetch_assoc();
            $stmtOtp->close();

            if (!$otpRow) {
                $_SESSION['peniaga_pw_otp_error'] = 'Kod OTP tidak sah atau telah digunakan. Sila minta OTP baharu.';
                $_SESSION['peniaga_pw_otp_sent']  = true;
            } elseif ((int)$otpRow['attempts'] >= 5) {
                $conn->query("UPDATE email_otp_codes SET used = 1 WHERE id = " . (int)$otpRow['id']);
                $_SESSION['peniaga_pw_otp_error'] = 'Terlalu banyak percubaan OTP salah. Sila minta kod OTP baharu.';
                $_SESSION['peniaga_pw_otp_sent']  = true;
            } elseif (strtotime($otpRow['expires_at']) < time()) {
                $conn->query("UPDATE email_otp_codes SET used = 1 WHERE id = " . (int)$otpRow['id']);
                $_SESSION['peniaga_pw_otp_error'] = 'Kod OTP telah tamat tempoh (5 minit). Sila minta OTP baharu.';
                $_SESSION['peniaga_pw_otp_sent']  = true;
            } elseif (!hash_equals((string)$otpRow['otp_hash'], hash('sha256', $inputOtp))) {
                $conn->query("UPDATE email_otp_codes SET attempts = attempts + 1 WHERE id = " . (int)$otpRow['id']);
                $_SESSION['peniaga_pw_otp_error'] = 'Kod OTP yang dimasukkan tidak betul.';
                $_SESSION['peniaga_pw_otp_sent']  = true;
            } else {
                $conn->query("UPDATE email_otp_codes SET verified = 1 WHERE id = " . (int)$otpRow['id']);
                $_SESSION['peniaga_pw_otp_verified'] = true;
                $_SESSION['peniaga_pw_otp_id']       = (int)$otpRow['id'];
                $_SESSION['peniaga_pw_otp_sent']     = false;
                $_SESSION['peniaga_pw_success']      = 'OTP disahkan. Sila masukkan kata laluan baharu anda.';
            }
        }
    }

    header('Location: profil.php');
    exit;
}

// 2C. BATALKAN SESI OTP TUKAR KATA LALUAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_pw_otp') {
    unset(
        $_SESSION['peniaga_pw_otp_sent'],
        $_SESSION['peniaga_pw_otp_verified'],
        $_SESSION['peniaga_pw_otp_id'],
        $_SESSION['peniaga_pw_otp_error']
    );
    header('Location: profil.php');
    exit;
}

// 2. KEMASKINI KATA LALUAN (SELEPAS OTP DISAHKAN)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    if (empty($_SESSION['peniaga_pw_otp_verified']) || empty($_SESSION['peniaga_pw_otp_id'])) {
        $_SESSION['peniaga_pw_error'] = 'Sila sahkan kod OTP e-mel terlebih dahulu sebelum menukar kata laluan.';
        header('Location: profil.php');
        exit;
    }

    $currentPw = $_POST['current_password'] ?? '';
    $newPw     = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';
    $curId     = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    $otpId     = (int)$_SESSION['peniaga_pw_otp_id'];
    $targetEmail = trim((string)($peniaga['email'] ?? ''));

    if (empty($newPw) || empty($confirmPw)) {
        $pwModalError = 'Sila masukkan kata laluan baharu dan sahkan kata laluan.';
    } elseif (strlen($newPw) < 8) {
        $pwModalError = 'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.';
    } elseif (!preg_match('/[A-Z]/', $newPw) || !preg_match('/[a-z]/', $newPw)) {
        $pwModalError = 'Kata laluan baharu mestilah mengandungi kedua-dua huruf besar dan huruf kecil.';
    } elseif (!preg_match('/[0-9]/', $newPw)) {
        $pwModalError = 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 nombor.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $newPw)) {
        $pwModalError = 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 simbol khas (contoh: @, #, $, !).';
    } elseif ($newPw !== $confirmPw) {
        $pwModalError = 'Kata laluan baharu dan pengesahan kata laluan tidak sepadan.';
    } else {
        $hasExistingPw = !empty($peniaga['password']);
        if ($hasExistingPw && !empty($currentPw) && !password_verify($currentPw, $peniaga['password'])) {
            $pwModalError = 'Kata laluan semasa yang anda masukkan tidak tepat.';
        } elseif ($hasExistingPw && empty($currentPw)) {
            $pwModalError = 'Sila masukkan kata laluan semasa anda untuk keselamatan.';
        } else {
            $chkOtp = $conn->prepare("SELECT id FROM email_otp_codes WHERE id = ? AND email = ? AND role = 'peniaga' AND purpose = 'change_password' AND verified = 1 AND used = 0 LIMIT 1");
            $otpStillValid = false;
            if ($chkOtp) {
                $chkOtp->bind_param("is", $otpId, $targetEmail);
                $chkOtp->execute();
                $otpStillValid = ($chkOtp->get_result()->num_rows > 0);
                $chkOtp->close();
            }

            if (!$otpStillValid) {
                unset($_SESSION['peniaga_pw_otp_verified'], $_SESSION['peniaga_pw_otp_id'], $_SESSION['peniaga_pw_otp_sent']);
                $errorMsg = 'Sesi OTP telah tamat atau digunakan. Sila mohon OTP semula.';
            } else {
                $hashed = password_hash($newPw, PASSWORD_BCRYPT);
                $upPw = $conn->prepare("UPDATE peniaga SET password = ? WHERE id_peniaga = ?");
                $upPw->bind_param("si", $hashed, $curId);
                if ($upPw->execute()) {
                    $conn->query("UPDATE email_otp_codes SET used = 1 WHERE id = " . $otpId);
                    unset(
                        $_SESSION['peniaga_pw_otp_verified'],
                        $_SESSION['peniaga_pw_otp_id'],
                        $_SESSION['peniaga_pw_otp_sent'],
                        $_SESSION['peniaga_pw_otp_error']
                    );
                    $successMsg = 'Kata laluan anda berjaya dikemaskini!';
                    $peniaga['password'] = $hashed;
                } else {
                    $pwModalError = safeErrorMessage('Gagal mengemaskini kata laluan. Sila cuba semula.', $conn->error);
                }
                $upPw->close();
            }
        }
    }
}

// Pastikan jadual rekod permohonan padam akaun wujud
$ensureDeleteLogTable = function ($db) {
    try {
        $db->query("
            CREATE TABLE IF NOT EXISTS `rekod_padam_peniaga` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `id_peniaga` int(11) DEFAULT NULL,
              `username` varchar(100) NOT NULL,
              `nama` varchar(255) NOT NULL,
              `no_kp` varchar(20) DEFAULT NULL,
              `no_tel` varchar(30) DEFAULT NULL,
              `email` varchar(255) DEFAULT NULL,
              `poskod` varchar(10) DEFAULT NULL,
              `sebab_padam` text DEFAULT NULL,
              `status_permohonan` enum('Menunggu Tindakan','Diluluskan & Dipadam','Ditolak','Dibatalkan Peniaga','Dipadam Terus') NOT NULL DEFAULT 'Menunggu Tindakan',
              `padam_permohonan_sekali` tinyint(1) NOT NULL DEFAULT 0,
              `tarikh_mohon` datetime NOT NULL DEFAULT current_timestamp(),
              `tarikh_tindakan` datetime DEFAULT NULL,
              `diproses_oleh` varchar(150) DEFAULT NULL,
              `catatan_tindakan` text DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_id_peniaga` (`id_peniaga`),
              KEY `idx_status_permohonan` (`status_permohonan`),
              KEY `idx_tarikh_mohon` (`tarikh_mohon`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {}
};

// 3. MOHON PADAM AKAUN (REQUEST ACCOUNT DELETION)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_delete_account') {
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    $sebabPadam = trim($_POST['sebab_padam'] ?? '');

    if ($curId > 0) {
        $upDel = $conn->prepare("UPDATE peniaga SET mohon_padam = 1, tarikh_mohon_padam = NOW(), sebab_padam = ?, status_akaun = 'Memohon Padam' WHERE id_peniaga = ?");
        $upDel->bind_param("si", $sebabPadam, $curId);
        if ($upDel->execute()) {
            // Simpan rekod permohonan padam akaun
            $ensureDeleteLogTable($conn);
            try {
                $insLog = $conn->prepare("
                    INSERT INTO rekod_padam_peniaga
                        (id_peniaga, username, nama, no_kp, no_tel, email, poskod, sebab_padam, status_permohonan, tarikh_mohon)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu Tindakan', NOW())
                ");
                if ($insLog) {
                    $pUsername = (string)($peniaga['username'] ?? '');
                    $pNama = (string)($peniaga['nama'] ?? '');
                    $pNoKp = (string)($peniaga['no_kp'] ?? '');
                    $pNoTel = (string)($peniaga['no_tel'] ?? '');
                    $pEmail = (string)($peniaga['email'] ?? '');
                    $pPoskod = (string)($peniaga['poskod'] ?? '');
                    $insLog->bind_param("isssssss", $curId, $pUsername, $pNama, $pNoKp, $pNoTel, $pEmail, $pPoskod, $sebabPadam);
                    $insLog->execute();
                    $insLog->close();
                }
            } catch (Throwable $e) {}

            if (function_exists('logAuditActivity')) {
                logAuditActivity($conn, 'MOHON_PADAM_AKAUN', 'Peniaga memohon padam akaun: ' . ($peniaga['nama'] ?? '') . ($sebabPadam !== '' ? ' | Sebab: ' . $sebabPadam : ''), $curId);
            }

            $successMsg = 'Permohonan padam akaun anda telah berjaya dihantar kepada Super Admin. Akaun anda akan disemak dan dipadamkan oleh pihak staf MPM.';
            $peniaga['mohon_padam'] = 1;
            $peniaga['tarikh_mohon_padam'] = date('Y-m-d H:i:s');
            $peniaga['sebab_padam'] = $sebabPadam;
            $peniaga['status_akaun'] = 'Memohon Padam';
        } else {
            $errorMsg = safeErrorMessage('Ralat semasa menghantar permohonan padam akaun.', $conn->error);
        }
        $upDel->close();
    }
}

// 4. BATALKAN PERMOHONAN PADAM AKAUN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_delete_account') {
    $curId = $peniaga ? (int)$peniaga['id_peniaga'] : 0;
    if ($curId > 0) {
        $upCancel = $conn->prepare("UPDATE peniaga SET mohon_padam = 0, tarikh_mohon_padam = NULL, sebab_padam = NULL, status_akaun = 'Aktif' WHERE id_peniaga = ?");
        $upCancel->bind_param("i", $curId);
        if ($upCancel->execute()) {
            // Kemaskini rekod permohonan padam kepada Dibatalkan Peniaga
            $ensureDeleteLogTable($conn);
            try {
                $diprosesOleh = trim((string)($peniaga['nama'] ?? 'Peniaga')) . ' (Peniaga)';
                $catatanBatal = 'Dibatalkan sendiri oleh peniaga.';
                $upLog = $conn->prepare("
                    UPDATE rekod_padam_peniaga
                    SET status_permohonan = 'Dibatalkan Peniaga',
                        tarikh_tindakan = NOW(),
                        diproses_oleh = ?,
                        catatan_tindakan = ?
                    WHERE id_peniaga = ? AND status_permohonan = 'Menunggu Tindakan'
                    ORDER BY id DESC
                    LIMIT 1
                ");
                if ($upLog) {
                    $upLog->bind_param("ssi", $diprosesOleh, $catatanBatal, $curId);
                    $upLog->execute();
                    $upLog->close();
                }
            } catch (Throwable $e) {}

            $successMsg = 'Permohonan padam akaun anda telah dibatalkan. Akaun anda kekal Aktif.';
            $peniaga['mohon_padam'] = 0;
            $peniaga['tarikh_mohon_padam'] = null;
            $peniaga['sebab_padam'] = null;
            $peniaga['status_akaun'] = 'Aktif';
        } else {
            $errorMsg = safeErrorMessage('Ralat semasa membatalkan permohonan padam.', $conn->error);
        }
        $upCancel->close();
    }
}

$userName = $peniaga['nama'] ?? ($_SESSION['peniaga_nama'] ?? ($_SESSION['user_nama'] ?? 'Peniaga'));
$userEmail = $peniaga['email'] ?? ($_SESSION['user_emel'] ?? '');
$userPic = !empty($peniaga['gambar_pemohon']) ? resolveProfilePic($peniaga['gambar_pemohon']) : '';
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Profil Saya | SMART BAZAR@MUAR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }

        .dashboard-container {
            max-width: 1100px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.88rem;
            margin-bottom: 1.5rem;
        }

        .breadcrumb a {
            color: #0f766e;
            text-decoration: none;
            font-weight: 600;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .profile-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 2rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.03);
            margin-bottom: 1.5rem;
        }

        .profile-header-banner {
            background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
            border-radius: 18px;
            padding: 2rem;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .profile-avatar-upload-wrap {
            position: relative;
            width: 88px;
            height: 88px;
            border-radius: 50%;
            cursor: pointer;
            flex-shrink: 0;
            display: inline-block;
        }

        .profile-avatar-large {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            border: 4px solid rgba(255, 255, 255, 0.35);
            object-fit: cover;
            display: block;
            transition: filter 0.2s ease;
        }

        .profile-placeholder-large {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: #ffffff;
            color: #0f766e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.1rem;
            font-weight: 800;
            border: 4px solid rgba(255, 255, 255, 0.35);
        }

        .avatar-hover-overlay {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            background: rgba(15, 23, 42, 0.58);
            color: #ffffff;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 700;
            gap: 2px;
            opacity: 0;
            transition: opacity 0.2s ease;
            pointer-events: none;
        }

        .profile-avatar-upload-wrap:hover .avatar-hover-overlay {
            opacity: 1;
        }

        .avatar-camera-badge {
            position: absolute;
            right: -2px;
            bottom: -2px;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #ffffff;
            color: #0f766e;
            border: 2px solid #0f766e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.22);
            transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease;
        }

        .profile-avatar-upload-wrap:hover .avatar-camera-badge {
            transform: scale(1.08);
            background: #0f766e;
            color: #ffffff;
            border-color: #ffffff;
        }

        .profile-banner-info h1 {
            font-size: 1.6rem;
            font-weight: 800;
            margin: 0 0 0.3rem;
        }

        .profile-banner-info p {
            margin: 0;
            opacity: 0.9;
            font-size: 0.9rem;
        }

        .sync-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(8px);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        .form-section-title {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-section-subtitle {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 700;
            font-size: 0.88rem;
            color: #334155;
            margin-bottom: 0.4rem;
        }

        .form-control {
            border-radius: 10px;
            border: 1.5px solid #cbd5e1;
            padding: 0.65rem 0.9rem;
            font-size: 0.92rem;
        }

        .form-control:focus {
            border-color: #0f766e;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.15);
        }

        .btn-mpm {
            background: #0f766e;
            color: #ffffff;
            font-weight: 700;
            border-radius: 10px;
            padding: 0.65rem 1.4rem;
            border: none;
            transition: all 0.2s ease;
        }

        .btn-mpm:hover {
            background: #115e59;
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* Sembunyikan ikon mata bawaan pelayar (Microsoft Edge & IE) */
        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        /* Password Wrapper with Eye Toggle */
        .pw-input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .pw-input-wrapper .form-control {
            padding-right: 42px;
        }

        .btn-toggle-eye {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            color: #64748b;
            cursor: pointer;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            transition: color 0.2s;
            z-index: 5;
        }

        .btn-toggle-eye:hover {
            color: #0f172a;
        }

        /* Info Badge Icon */
        .info-badge-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 0.75rem;
            cursor: pointer;
            margin-left: 6px;
            transition: all 0.2s;
            border: none;
            vertical-align: middle;
        }

        .info-badge-btn:hover {
            background: #0284c7;
            color: #ffffff;
        }

        /* Floating Requirements Popover Card */
        .pw-requirements-popover {
            position: absolute;
            bottom: calc(100% + 12px);
            left: 0;
            background: #ffffff;
            border-radius: 14px;
            padding: 14px 18px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12), 0 2px 6px rgba(15, 23, 42, 0.04);
            border: 1px solid #e2e8f0;
            z-index: 100;
            width: 320px;
            display: none;
            animation: popoverFadeIn 0.2s ease-out;
        }

        .info-badge-btn:hover ~ .pw-requirements-popover,
        .pw-requirements-popover:hover,
        .pw-requirements-popover.show {
            display: block !important;
        }

        .pw-requirements-popover::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 145px;
            border-width: 8px 8px 0 8px;
            border-style: solid;
            border-color: #ffffff transparent transparent transparent;
        }

        .pw-requirements-popover::before {
            content: '';
            position: absolute;
            top: 100%;
            left: 144px;
            border-width: 9px 9px 0 9px;
            border-style: solid;
            border-color: #cbd5e1 transparent transparent transparent;
        }

        .pw-requirements-popover.show {
            display: block;
        }

        @keyframes popoverFadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .pw-req-title {
            font-weight: 700;
            font-size: 0.88rem;
            color: #0f172a;
            margin-bottom: 10px;
        }

        .pw-req-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .pw-req-item {
            font-size: 0.82rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
            line-height: 1.25;
            transition: color 0.2s;
        }

        .pw-req-item .req-icon {
            width: 18px;
            height: 18px;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            flex-shrink: 0;
            background: #e2e8f0;
            color: #94a3b8;
            transition: all 0.2s;
        }

        .pw-req-item.valid {
            color: #0f172a;
            font-weight: 500;
        }

        .pw-req-item.valid .req-icon {
            background: #10b981;
            color: #ffffff;
        }

        /* Password Strength Meter */
        .pw-strength-track {
            height: 6px;
            border-radius: 9999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: 10px;
            margin-bottom: 6px;
        }

        .pw-strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease, background-color 0.3s ease;
            border-radius: 9999px;
        }

        .pw-strength-label {
            font-size: 0.82rem;
            color: #64748b;
            font-weight: 500;
        }

        /* =====================================================
           MODAL OTP & TUKAR KATA LALUAN (RESPONSIF TABLET/PHONE)
        ===================================================== */
        .peniaga-otp-overlay {
            position: fixed;
            inset: 0;
            z-index: 99999;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(4px);
        }

        .peniaga-otp-card {
            width: 100%;
            max-width: 450px;
            max-height: calc(100vh - 40px);
            max-height: calc(100dvh - 40px);
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
            margin: auto;
            box-sizing: border-box;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 28px;
            box-shadow: 0 20px 60px rgba(15, 23, 42, 0.25);
        }

        .peniaga-otp-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 16px;
            background: #eef8f4;
            color: #0f766e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .peniaga-otp-input {
            width: 100%;
            padding: 13px 16px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            text-align: center;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: 10px;
            color: #0f766e;
            background: #f8fafc;
            box-sizing: border-box;
            outline: none;
        }

        .peniaga-otp-input:focus {
            border-color: #0f766e;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.14);
        }

        @media (max-width: 1024px), (max-height: 760px) {
            .peniaga-otp-overlay {
                padding: 16px;
            }
            .peniaga-otp-card {
                max-height: calc(100vh - 32px);
                max-height: calc(100dvh - 32px);
                padding: 22px 20px;
            }
        }

        @media (max-width: 576px) {
            .peniaga-otp-overlay {
                padding: 12px;
            }
            .peniaga-otp-card {
                max-height: calc(100vh - 24px);
                max-height: calc(100dvh - 24px);
                padding: 20px 16px;
                border-radius: 16px;
            }
            .peniaga-otp-card .pw-requirements-popover {
                width: 100%;
                max-width: 100%;
                left: 0;
                right: 0;
                box-sizing: border-box;
            }
        }
    </style>
</head>
<body>

    <!-- Header Navbar -->
    <?php include 'header.php'; ?>

    <div class="dashboard-container">

        <nav class="breadcrumb">
            <a href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Papan Pemuka</a>
            <span class="text-muted">/</span>
            <span class="text-secondary fw-semibold">Profil Saya</span>
        </nav>

        <?php if (!empty($successMsg)): ?>
            <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                <div><?= htmlspecialchars($successMsg) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <div><?= htmlspecialchars($errorMsg) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Profile Top Banner -->
        <div class="profile-header-banner">
            <form method="POST" action="profil.php" enctype="multipart/form-data" id="avatarUploadForm" style="margin:0; position:relative;">
<?= csrfField() ?>
                <input type="hidden" name="action" value="update_avatar">
                <input type="file" name="gambar_pemohon" id="avatarFileInput" accept="image/jpeg,image/png,image/webp,image/*" style="position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0;" onchange="handleAvatarUpload(this)">
                <label for="avatarFileInput" class="profile-avatar-upload-wrap" style="cursor:pointer; margin:0;" title="Klik untuk tukar Gambar Profil / Gambar Pemohon (JPG/PNG/WEBP, maks 5MB)">
                    <?php if (!empty($userPic)): ?>
                        <img id="bannerAvatarPreview" src="<?= htmlspecialchars($userPic) ?>" alt="Avatar" class="profile-avatar-large" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                        <div id="bannerAvatarPlaceholder" class="profile-placeholder-large" style="display: none;"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                    <?php else: ?>
                        <img id="bannerAvatarPreview" src="" alt="Avatar" class="profile-avatar-large" style="display: none;">
                        <div id="bannerAvatarPlaceholder" class="profile-placeholder-large"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
                    <?php endif; ?>
                    <div class="avatar-hover-overlay">
                        <i class="bi bi-camera-fill" style="font-size:1.1rem;"></i>
                        <span>Tukar Gambar</span>
                    </div>
                    <span class="avatar-camera-badge" aria-label="Tukar Gambar Profil">
                        <i class="bi bi-camera-fill"></i>
                    </span>
                </label>
            </form>
            <div class="profile-banner-info">
                <h1><?= htmlspecialchars($userName) ?></h1>
                <p><i class="bi bi-envelope me-1"></i> <?= htmlspecialchars($userEmail) ?> &bull; <i class="bi bi-person-badge me-1"></i> <?= htmlspecialchars($peniaga['username'] ?? '-') ?></p>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="sync-badge" style="background: rgba(0,0,0,0.2);">
                        <i class="bi bi-shield-lock"></i> Akaun Peniaga MPM
                    </div>

                    <?php if (!empty($peniaga['gambar_pemohon'])): ?>
                        <label for="avatarFileInput" class="sync-badge border-0 text-white" style="background: rgba(16, 185, 129, 0.28); cursor:pointer; margin:0;">
                            <i class="bi bi-camera-fill"></i> Tukar Gambar Pemohon
                        </label>
                    <?php else: ?>
                        <label for="avatarFileInput" class="sync-badge border-0 text-white" style="background: rgba(245, 158, 11, 0.45); cursor:pointer; margin:0;">
                            <i class="bi bi-exclamation-circle-fill"></i> Muat Naik Gambar Pemohon (Wajib)
                        </label>
                    <?php endif; ?>
                </div>

                <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                    <?php if (!empty($peniaga['mohon_padam'])): ?>
                        <span class="badge bg-danger p-2 d-inline-flex align-items-center gap-1 shadow-sm" style="font-size: 0.8rem; border: 1px solid rgba(255,255,255,0.4);">
                            <i class="bi bi-exclamation-octagon-fill"></i> Permohonan Padam Akaun Dihantar
                        </span>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Adakah anda pasti mahu membatalkan permohonan padam akaun ini?');">
<?= csrfField() ?>
                            <input type="hidden" name="action" value="cancel_delete_account">
                            <button type="submit" class="btn btn-sm btn-outline-light py-1 px-2 fw-semibold" style="font-size: 0.78rem;">
                                <i class="bi bi-x-circle me-1"></i> Batalkan Permohonan
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn btn-sm bg-white text-danger border-0 py-1 px-3 fw-bold shadow-sm" style="font-size: 0.82rem; border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#modalRequestDelete">
                            <i class="bi bi-trash3 me-1"></i> Mohon Padam Akaun (Request Deletion)
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (empty($peniaga['gambar_pemohon']) || empty($peniaga['no_kp']) || empty($peniaga['no_tel']) || empty($peniaga['alamat'])): ?>
            <div class="alert alert-warning border-0 rounded-4 p-3 mb-4 d-flex align-items-center gap-3 shadow-sm" style="background: #fffbeb; border: 1.5px solid #fde68a !important; border-left: 5px solid #f59e0b !important;">
                <div style="width: 44px; height: 44px; border-radius: 50%; background: #fef3c7; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                </div>
                <div>
                    <strong style="color: #92400e; font-size: 0.98rem; display: block; margin-bottom: 2px;">Peringatan: Lengkapkan Profil &amp; Muat Naik Gambar Pemohon</strong>
                    <span style="color: #b45309; font-size: 0.86rem; line-height: 1.5;">
                        Sila pastikan <strong>No. Kad Pengenalan (12 digit)</strong>, <strong>No. Telefon</strong>, <strong>Alamat Kediaman</strong>, dan <strong>Gambar Pemohon</strong> (klik pada gambar profil bulat di atas) anda dimuat naik dan lengkap di profil ini.
                        Maklumat ini akan diambil terus dan dikunci secara automatik di borang permohonan petak Bazar Ramadan. <strong>Wajib bagi semua peniaga.</strong>
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- 1. MAKLUMAT PENIAGA (BOLEH EDIT) -->
            <div class="col-lg-6">
                <div class="profile-card h-100">
                    <div class="form-section-title">
                        <i class="bi bi-person-vcard text-teal" style="color:#0f766e;"></i>
                        Maklumat Diri Peniaga
                    </div>
                    <div class="form-section-subtitle">
                        Kemaskini maklumat profil anda untuk urusan permohonan petak Bazar Ramadan.
                    </div>

                    <form method="POST" action="profil.php">
<?= csrfField() ?>
                        <input type="hidden" name="action" value="update_profile">

                        <div class="mb-3">
                            <label class="form-label">Nama Penuh <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($peniaga['nama'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label d-flex align-items-center justify-content-between">
                                <span>No. Kad Pengenalan (MyKad) <span class="text-danger">*</span></span>
                                <?php if ($isIcLocked): ?>
                                    <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 8px; border-radius: 4px;"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                                <?php endif; ?>
                            </label>
                            <input type="text" name="no_kp" id="profile_no_kp" class="form-control" value="<?= htmlspecialchars(formatNoKp($peniaga['no_kp'] ?? '')) ?>" placeholder="Cth: 950101-01-5555" maxlength="14" minlength="14" pattern="[0-9]{6}-(01|21|22|23|24)-[0-9]{4}" inputmode="numeric" <?= $isIcLocked ? 'readonly style="background-color:#f1f5f9; cursor:not-allowed; border-color:#cbd5e1; color:#334155; font-weight:500;" title="No. Kad Pengenalan dikunci selepas pendaftaran."' : '' ?> required>
                            <div class="form-text" style="font-size:0.78rem;">
                                <?php if ($isIcLocked): ?>
                                    <i class="bi bi-lock-fill text-secondary me-1"></i> No. Kad Pengenalan telah dikunci berdasarkan maklumat pendaftaran dan tidak boleh diubah.
                                <?php else: ?>
                                    Format: <strong>XXXXXX-XX-XXXX</strong> (tanda sempang ditambah automatik, kod negeri Johor: <strong>01, 21, 22, 23, 24</strong> sahaja). Akan dikunci selepas disimpan.
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Username Akaun <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($peniaga['username'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Alamat E-mel <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($peniaga['email'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nombor Telefon <span class="text-danger">*</span></label>
                            <input type="text" name="no_tel" class="form-control" value="<?= htmlspecialchars($peniaga['no_tel'] ?? '') ?>" placeholder="Cth: 0123456789" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Alamat Kediaman / Surat-menyurat <span class="text-danger">*</span></label>
                            <textarea name="alamat" class="form-control" rows="3" placeholder="Masukkan alamat lengkap kediaman anda" required><?= htmlspecialchars($peniaga['alamat'] ?? '') ?></textarea>
                            <div class="form-text" style="font-size:0.78rem;">Alamat ini akan digunakan secara automatik dalam borang permohonan petak.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label d-flex align-items-center justify-content-between" for="profile_poskod">
                                <span>Poskod (Daerah Muar Sahaja) <span class="text-danger">*</span></span>
                                <?php if ($isPoskodLocked): ?>
                                    <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 8px; border-radius: 4px;"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                                <?php endif; ?>
                            </label>
                            <?php $selectedPoskod = trim((string)($peniaga['poskod'] ?? '')); ?>
                            <select name="<?= $isPoskodLocked ? 'poskod_display' : 'poskod' ?>" id="profile_poskod" class="form-select" <?= $isPoskodLocked ? 'disabled style="background-color:#f1f5f9; cursor:not-allowed; border-color:#cbd5e1; color:#334155; font-weight:500;" title="Poskod dikunci selepas pendaftaran."' : 'required' ?>>
                                <option value="">-- Pilih Poskod Daerah Muar --</option>
                                <?php foreach ($senaraiPoskodMuar as $kod => $labelKod): ?>
                                    <option value="<?= htmlspecialchars($kod) ?>" <?= ($selectedPoskod === (string)$kod) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($labelKod) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isPoskodLocked): ?>
                                <input type="hidden" name="poskod" value="<?= htmlspecialchars($selectedPoskod) ?>">
                            <?php endif; ?>
                            <div class="form-text" style="font-size:0.78rem;">
                                <?php if ($isPoskodLocked): ?>
                                    <i class="bi bi-lock-fill text-secondary me-1"></i> Poskod Daerah Muar telah dikunci berdasarkan maklumat pendaftaran dan tidak boleh diubah.
                                <?php else: ?>
                                    Hanya poskod kawasan &amp; mukim dalam <strong>Daerah Muar</strong> sahaja dibenarkan. Akan dikunci selepas disimpan.
                                <?php endif; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-mpm">
                            <i class="bi bi-save me-1"></i> Simpan Maklumat Profil
                        </button>
                    </form>
                </div>
            </div>

            <!-- 2. KESELAMATAN & UBAH KATA LALUAN (OTP E-MEL) + ZON BAHAYA -->
            <div class="col-lg-6 d-flex flex-column gap-4">
                <div class="profile-card">
                    <h3 class="fw-bold mb-1" style="color:#0f172a; font-size:1.35rem;">Keselamatan</h3>
                    <p class="text-muted small mb-4">Pastikan akaun anda dilindungi dengan kata laluan yang kukuh dan pengesahan OTP e-mel.</p>

                    <div class="p-3 rounded-3 mb-3" style="background:#f0fdfa; border:1px solid #ccfbf1;">
                        <div class="d-flex align-items-start gap-3">
                            <div style="width:44px; height:44px; border-radius:12px; background:#0f766e; color:#ffffff; display:flex; align-items:center; justify-content:center; font-size:1.2rem; flex-shrink:0;">
                                <i class="bi bi-shield-lock-fill"></i>
                            </div>
                            <div>
                                <div class="fw-bold" style="color:#0f172a; font-size:0.95rem;">Pengesahan OTP E-mel Aktif</div>
                                <p class="text-muted small mb-0 mt-1" style="line-height:1.55;">
                                    Bagi menjamin keselamatan akaun anda, kod OTP 6 digit akan dihantar ke e-mel berdaftar anda sebelum kata laluan baharu ditetapkan.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 rounded-3 mb-3" style="background:#f8fafc; border:1px solid #e2e8f0;">
                        <div class="small text-muted fw-semibold mb-1">E-mel Berdaftar untuk OTP</div>
                        <div class="fw-bold text-dark d-flex align-items-center gap-2" style="word-break:break-all;">
                            <i class="bi bi-envelope-check-fill text-success"></i>
                            <span><?= htmlspecialchars($peniaga['email'] ?? '-') ?></span>
                        </div>
                    </div>

                    <button type="button" class="btn btn-mpm w-100 py-2" onclick="document.getElementById('peniagaPwConfirmModal').style.display='flex';">
                        <i class="bi bi-key-fill me-1"></i> Tukar Kata Laluan
                    </button>
                </div>

                <!-- 3. ZON BAHAYA / PERMOHONAN PADAM AKAUN -->
                <div class="profile-card border border-danger-subtle" id="zonBahaya" style="background: #fffdfd;">
                    <div class="form-section-title text-danger mb-1" style="font-size: 16px;">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> Pengurusan Akaun (Zon Bahaya)
                    </div>
                    <div class="form-section-subtitle mb-3">
                        Sekiranya anda tidak lagi ingin menggunakan portal ini, anda boleh menghantar permohonan kepada pihak Super Admin untuk memadamkan akaun anda secara kekal.
                    </div>

                    <div>
                        <?php if (!empty($peniaga['mohon_padam'])): ?>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-danger p-2 fs-6">
                                    <i class="bi bi-hourglass-split me-1"></i> Menunggu Tindakan Super Admin
                                </span>
                                <form method="POST" onsubmit="return confirm('Adakah anda pasti mahu membatalkan permohonan padam akaun ini?');">
<?= csrfField() ?>
                                    <input type="hidden" name="action" value="cancel_delete_account">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-x-circle me-1"></i> Batalkan Permohonan
                                    </button>
                                </form>
                            </div>
                        <?php else: ?>
                            <button type="button" class="btn btn-outline-danger w-100 fw-bold px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalRequestDelete">
                                <i class="bi bi-trash3-fill me-1"></i> Mohon Padam Akaun
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($peniaga['mohon_padam'])): ?>
                        <div class="mt-3 p-3 rounded bg-danger-subtle border border-danger-subtle text-danger" style="font-size: 13.5px;">
                            <i class="bi bi-info-circle-fill me-1"></i>
                            Permohonan pemadaman akaun telah dihantar pada <strong><?= !empty($peniaga['tarikh_mohon_padam']) ? date('d/m/Y h:i A', strtotime($peniaga['tarikh_mohon_padam'])) : '-' ?></strong>.
                            <?php if (!empty($peniaga['sebab_padam'])): ?>
                                <div class="mt-1">Sebab dinyatakan: <em>"<?= htmlspecialchars($peniaga['sebab_padam']) ?>"</em></div>
                            <?php endif; ?>
                            <div class="mt-1 small">Super Admin Majlis Perbandaran Muar akan menyemak dan memadamkan rekod akaun anda.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>

    <!-- MODAL 1: PENGESAHAN HANTAR OTP TUKAR KATA LALUAN -->
    <div class="peniaga-otp-overlay" id="peniagaPwConfirmModal" style="display:none;">
        <div class="peniaga-otp-card text-center">
            <div class="peniaga-otp-icon">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color:#0f172a;">Tukar Kata Laluan</h4>
            <p class="text-muted small mb-4" style="line-height:1.6;">
                Adakah anda pasti mahu menukar kata laluan?<br>
                Kod OTP 6 digit akan dihantar ke emel berdaftar anda (<strong><?= htmlspecialchars($peniaga['email'] ?? '') ?></strong>) untuk pengesahan.
            </p>
            <form method="POST" action="profil.php" class="mb-2">
<?= csrfField() ?>
                <input type="hidden" name="action" value="send_pw_otp">
                <button type="submit" class="btn btn-mpm w-100 py-2">
                    <i class="bi bi-envelope-fill me-1"></i> Ya, Hantar OTP
                </button>
            </form>
            <button type="button" class="btn btn-light w-100 py-2 fw-semibold text-secondary" onclick="document.getElementById('peniagaPwConfirmModal').style.display='none';">
                Batal
            </button>
        </div>
    </div>

    <!-- MODAL 2: PENGESAHAN KOD OTP 6 DIGIT -->
    <?php if (!empty($_SESSION['peniaga_pw_otp_sent']) && empty($_SESSION['peniaga_pw_otp_verified'])): ?>
    <div class="peniaga-otp-overlay" id="peniagaOtpModal" style="display:flex;">
        <div class="peniaga-otp-card text-center">
            <div class="peniaga-otp-icon">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color:#0f172a;">Pengesahan OTP</h4>
            <p class="text-muted small mb-3" style="line-height:1.6;">
                Kod OTP telah dihantar ke emel berdaftar anda.<br>
                Sila masukkan kod 6 digit dalam tempoh <strong>5 minit</strong>.
            </p>

            <?php if (!empty($pwOtpError)): ?>
                <div class="alert alert-danger py-2 px-3 small text-start d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span><?= htmlspecialchars($pwOtpError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="profil.php" class="mb-2">
<?= csrfField() ?>
                <input type="hidden" name="action" value="verify_pw_otp">
                <input
                    type="text"
                    name="otp"
                    class="peniaga-otp-input mb-3"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    autocomplete="one-time-code"
                    placeholder="000000"
                    oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,6)"
                    required
                    autofocus>
                <button type="submit" class="btn btn-mpm w-100 py-2">
                    <i class="bi bi-check-circle-fill me-1"></i> Sahkan OTP
                </button>
            </form>

            <form method="POST" action="profil.php" class="mb-2">
<?= csrfField() ?>
                <input type="hidden" name="action" value="send_pw_otp">
                <button type="submit" class="btn btn-link btn-sm text-decoration-none fw-bold" style="color:#0f766e;">
                    <i class="bi bi-arrow-clockwise me-1"></i> Hantar Semula OTP
                </button>
            </form>

            <form method="POST" action="profil.php">
<?= csrfField() ?>
                <input type="hidden" name="action" value="cancel_pw_otp">
                <button type="submit" class="btn btn-light w-100 py-2 fw-semibold text-secondary">
                    Batal
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- MODAL 3: TETAPKAN KATA LALUAN BAHARU (SELEPAS OTP DISAHKAN) -->
    <?php if (!empty($_SESSION['peniaga_pw_otp_verified'])): ?>
    <div class="peniaga-otp-overlay" id="peniagaNewPasswordModal" style="display:flex;">
        <div class="peniaga-otp-card">
            <div class="text-center mb-3">
                <div class="peniaga-otp-icon">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h4 class="fw-bold mb-1" style="color:#0f172a;">Tukar Kata Laluan</h4>
                <p class="text-muted small mb-0" style="line-height:1.55;">
                    OTP berjaya disahkan. Sila tetapkan kata laluan baharu anda.
                </p>
            </div>

            <?php if (!empty($pwModalError)): ?>
                <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span><?= htmlspecialchars($pwModalError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="profil.php" id="changePasswordForm">
<?= csrfField() ?>
                <input type="hidden" name="action" value="change_password">

                <?php if (!empty($peniaga['password'])): ?>
                    <div class="mb-3">
                        <label class="form-label" for="currentPassword">Kata Laluan Semasa <span class="text-danger">*</span></label>
                        <div class="pw-input-wrapper">
                            <input type="password" id="currentPassword" name="current_password" class="form-control" placeholder="Masukkan kata laluan semasa" autocomplete="current-password" required>
                            <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('currentPassword', this)" title="Papar/Sembunyi Kata Laluan">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mb-3">
                    <div class="d-flex align-items-center mb-1 position-relative">
                        <label class="form-label mb-0" for="newPassword">Kata Laluan Baharu <span class="text-danger">*</span></label>
                        <button type="button" class="info-badge-btn" id="pwInfoBtn" onclick="toggleRequirementsPopover(event)" title="Syarat Kata Laluan">
                            <i class="bi bi-info"></i>
                        </button>

                        <!-- Floating Requirements Popover -->
                        <div class="pw-requirements-popover" id="pwRequirementsPopover">
                            <div class="pw-req-title">Syarat Kata Laluan:</div>
                            <ul class="pw-req-list">
                                <li class="pw-req-item" id="req-length">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Sekurang-kurangnya 8 aksara</span>
                                </li>
                                <li class="pw-req-item" id="req-case">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi huruf besar &amp; kecil</span>
                                </li>
                                <li class="pw-req-item" id="req-number">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi sekurang-kurangnya 1 nombor</span>
                                </li>
                                <li class="pw-req-item" id="req-symbol">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi 1 simbol khas (e.g. @, #, $, !)</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="pw-input-wrapper">
                        <input type="password" id="newPassword" name="new_password" class="form-control" placeholder="Min 8 aksara" required minlength="8" autocomplete="new-password">
                        <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('newPassword', this)" title="Papar/Sembunyi Kata Laluan">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>

                    <!-- Password Strength Meter -->
                    <div class="pw-strength-track">
                        <div class="pw-strength-bar" id="strengthBar"></div>
                    </div>
                    <div class="pw-strength-label" id="strengthText">
                        Kekuatan Kata Laluan: <span class="text-muted">Belum diisi</span>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="confirmPassword">Sahkan Kata Laluan Baharu <span class="text-danger">*</span></label>
                    <div class="pw-input-wrapper">
                        <input type="password" id="confirmPassword" name="confirm_password" class="form-control" placeholder="Ulang kata laluan baharu" required minlength="8" autocomplete="new-password">
                        <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility('confirmPassword', this)" title="Papar/Sembunyi Kata Laluan">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div id="matchFeedback" class="small mt-1" style="min-height: 18px;"></div>
                </div>

                <button type="submit" class="btn btn-mpm w-100 py-2 mb-2">
                    <i class="bi bi-check-circle me-1"></i> Simpan Kata Laluan
                </button>
            </form>

            <form method="POST" action="profil.php">
<?= csrfField() ?>
                <input type="hidden" name="action" value="cancel_pw_otp">
                <button type="submit" class="btn btn-light w-100 py-2 fw-semibold text-secondary">
                    Batal
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- MODAL PERMOHONAN PADAM AKAUN (PENIAGA) -->
    <div class="modal fade" id="modalRequestDelete" tabindex="-1" aria-labelledby="modalRequestDeleteLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold" id="modalRequestDeleteLabel">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> Permohonan Padam Akaun
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
<?= csrfField() ?>
                    <input type="hidden" name="action" value="request_delete_account">
                    <div class="modal-body p-4">
                        <p class="text-secondary" style="font-size: 0.95rem; line-height: 1.5;">
                            Adakah anda pasti mahu memohon pemadaman akaun peniaga anda? Permohonan ini akan dihantar kepada <strong>Super Admin MPM</strong> untuk dipadamkan daripada pangkalan data.
                        </p>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small">Nyatakan Sebab Permohonan (Pilihan):</label>
                            <textarea name="sebab_padam" class="form-control" rows="3" placeholder="Contoh: Sudah tidak berniaga lagi, tersilap maklumat pendaftaran, dsb."></textarea>
                        </div>

                        <div class="alert alert-warning small mb-0 d-flex align-items-start gap-2">
                            <i class="bi bi-info-circle-fill text-warning flex-shrink-0 mt-1"></i>
                            <span>Akaun anda tidak dipadam secara serta-merta, sebaliknya akan dipadamkan setelah disahkan oleh Super Admin. Anda masih boleh membatalkan permohonan ini selagi belum dipadam.</span>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-bold">
                            <i class="bi bi-send-fill me-1"></i> Hantar Permohonan Padam
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle Password Visibility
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

        // Popover toggle & hover
        function toggleRequirementsPopover(e) {
            if (e) e.stopPropagation();
            const pop = document.getElementById('pwRequirementsPopover');
            if (pop) pop.classList.toggle('show');
        }

        // Interactive Password Requirement & Strength Checker
        const newPasswordInput = document.getElementById('newPassword');
        const confirmPasswordInput = document.getElementById('confirmPassword');
        const pwInfoBtn = document.getElementById('pwInfoBtn');
        const popover = document.getElementById('pwRequirementsPopover');

        // HOVER support on Info Button
        if (pwInfoBtn) {
            pwInfoBtn.addEventListener('mouseenter', function() {
                if (popover) popover.classList.add('show');
            });
            pwInfoBtn.addEventListener('mouseleave', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && document.activeElement !== newPasswordInput) {
                        popover.classList.remove('show');
                    }
                }, 100);
            });
        }

        if (popover) {
            popover.addEventListener('mouseenter', function() {
                popover.classList.add('show');
            });
            popover.addEventListener('mouseleave', function() {
                if (document.activeElement !== newPasswordInput) {
                    popover.classList.remove('show');
                }
            });
        }

        if (newPasswordInput) {
            newPasswordInput.addEventListener('focus', function() {
                if (popover) popover.classList.add('show');
            });

            newPasswordInput.addEventListener('blur', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && (!pwInfoBtn || !pwInfoBtn.matches(':hover'))) {
                        popover.classList.remove('show');
                    }
                }, 150);
            });

            newPasswordInput.addEventListener('input', function() {
                const val = this.value;
                const reqLength = val.length >= 8;
                const reqCase = /[A-Z]/.test(val) && /[a-z]/.test(val);
                const reqNumber = /[0-9]/.test(val);
                const reqSymbol = /[^A-Za-z0-9]/.test(val);

                updateReqItem('req-length', reqLength);
                updateReqItem('req-case', reqCase);
                updateReqItem('req-number', reqNumber);
                updateReqItem('req-symbol', reqSymbol);

                let score = 0;
                if (reqLength) score++;
                if (reqCase) score++;
                if (reqNumber) score++;
                if (reqSymbol) score++;

                const bar = document.getElementById('strengthBar');
                const text = document.getElementById('strengthText');

                if (val.length === 0) {
                    bar.style.width = '0%';
                    bar.style.backgroundColor = '#e2e8f0';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span class="text-muted">Belum diisi</span>';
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

                checkPasswordMatch();
            });
        }

        function updateReqItem(elementId, isValid) {
            const el = document.getElementById(elementId);
            if (!el) return;
            if (isValid) {
                el.classList.add('valid');
                const icon = el.querySelector('.req-icon i');
                if (icon) icon.className = 'bi bi-check-lg';
            } else {
                el.classList.remove('valid');
                const icon = el.querySelector('.req-icon i');
                if (icon) icon.className = 'bi bi-check-lg';
            }
        }

        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }

        function checkPasswordMatch() {
            if (!newPasswordInput || !confirmPasswordInput) return;
            const p1 = newPasswordInput.value;
            const p2 = confirmPasswordInput.value;
            const feedback = document.getElementById('matchFeedback');
            if (!feedback) return;

            if (p2.length === 0) {
                feedback.innerHTML = '';
                return;
            }
            if (p1 === p2) {
                feedback.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Kata laluan sepadan</span>';
            } else {
                feedback.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i>Kata laluan tidak sepadan</span>';
            }
        }

        // Close popover when clicking outside
        document.addEventListener('click', function(e) {
            if (popover && popover.classList.contains('show')) {
                const btn = document.getElementById('pwInfoBtn');
                if (newPasswordInput && !newPasswordInput.contains(e.target) && !popover.contains(e.target) && (!btn || !btn.contains(e.target))) {
                    popover.classList.remove('show');
                }
            }
        });

        // Form submit validation
        const changePasswordForm = document.getElementById('changePasswordForm');
        if (changePasswordForm) {
            changePasswordForm.addEventListener('submit', function(e) {
                const p1 = newPasswordInput ? newPasswordInput.value : '';
                const p2 = confirmPasswordInput ? confirmPasswordInput.value : '';

                const reqLength = p1.length >= 8;
                const reqCase = /[A-Z]/.test(p1) && /[a-z]/.test(p1);
                const reqNumber = /[0-9]/.test(p1);
                const reqSymbol = /[^A-Za-z0-9]/.test(p1);

                if (!reqLength || !reqCase || !reqNumber || !reqSymbol) {
                    e.preventDefault();
                    if (popover) popover.classList.add('show');
                    alert('Sila pastikan kata laluan baharu anda memenuhi semua 4 syarat keselamatan yang ditetapkan.');
                    if (newPasswordInput) newPasswordInput.focus();
                    return false;
                }

                if (p1 !== p2) {
                    e.preventDefault();
                    alert('Kata laluan baharu dan pengesahan kata laluan tidak sepadan.');
                    if (confirmPasswordInput) confirmPasswordInput.focus();
                    return false;
                }
            });
        }
        // Auto-format No KP ke format XXXXXX-XX-XXXX
        const profileNoKp = document.getElementById('profile_no_kp');
        if (profileNoKp) {
            const formatIcValue = (val) => {
                const digits = String(val || '').replace(/\D/g, '').slice(0, 12);
                if (digits.length > 8) {
                    return digits.slice(0, 6) + '-' + digits.slice(6, 8) + '-' + digits.slice(8);
                }
                if (digits.length > 6) {
                    return digits.slice(0, 6) + '-' + digits.slice(6);
                }
                return digits;
            };
            profileNoKp.value = formatIcValue(profileNoKp.value);
            profileNoKp.addEventListener('input', function() {
                this.value = formatIcValue(this.value);
            });
            profileNoKp.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                this.value = formatIcValue(text);
            });
        }

        // Live preview, auto-compress untuk gambar kamera telefon/tablet & auto-submit
        function handleAvatarUpload(input) {
            if (!input.files || !input.files[0]) return;
            const file = input.files[0];
            const form = document.getElementById('avatarUploadForm');
            const imgEl = document.getElementById('bannerAvatarPreview');
            const placeholder = document.getElementById('bannerAvatarPlaceholder');
            const overlay = document.querySelector('.avatar-hover-overlay');

            const setUploadingUI = () => {
                if (overlay) {
                    overlay.style.opacity = '1';
                    overlay.innerHTML = '<span class="spinner-border spinner-border-sm"></span><span>Memuat naik...</span>';
                }
            };

            const submitDirect = () => {
                if (file.size > 5 * 1024 * 1024) {
                    alert('Saiz fail gambar melebihi 5MB. Sila pilih gambar yang lebih kecil.');
                    input.value = '';
                    return;
                }
                setUploadingUI();
                if (form) form.submit();
            };

            // Jika bukan imej langsung, tolak awal
            const isLikelyImage = (file.type && file.type.toLowerCase().startsWith('image/')) ||
                /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name || '');
            if (!isLikelyImage) {
                alert('Format gambar tidak sah. Sila muat naik fail JPG, JPEG, PNG atau WEBP sahaja.');
                input.value = '';
                return;
            }

            // Mampatkan & tukar ke JPEG secara automatik (selesaikan isu gambar kamera phone >5MB / format pelik)
            const canCompress = typeof HTMLCanvasElement !== 'undefined' && typeof DataTransfer !== 'undefined';
            const needsCompress = file.size > 1 * 1024 * 1024 || !['image/jpeg', 'image/png', 'image/webp'].includes((file.type || '').toLowerCase());

            if (!canCompress || !needsCompress) {
                if (file.size > 5 * 1024 * 1024) {
                    alert('Saiz fail gambar melebihi 5MB. Sila pilih gambar yang lebih kecil.');
                    input.value = '';
                    return;
                }
                setUploadingUI();
                if (form) form.submit();
                return;
            }

            setUploadingUI();
            const objUrl = URL.createObjectURL(file);
            const tmpImg = new Image();
            tmpImg.onload = function() {
                try {
                    const maxDim = 1200;
                    let w = tmpImg.naturalWidth || tmpImg.width;
                    let h = tmpImg.naturalHeight || tmpImg.height;
                    if (w > maxDim || h > maxDim) {
                        if (w >= h) {
                            h = Math.round(h * (maxDim / w));
                            w = maxDim;
                        } else {
                            w = Math.round(w * (maxDim / h));
                            h = maxDim;
                        }
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(tmpImg, 0, 0, w, h);
                    URL.revokeObjectURL(objUrl);

                    canvas.toBlob(function(blob) {
                        if (!blob) {
                            submitDirect();
                            return;
                        }
                        if (imgEl) {
                            imgEl.src = URL.createObjectURL(blob);
                            imgEl.style.display = 'block';
                        }
                        if (placeholder) placeholder.style.display = 'none';

                        try {
                            const baseName = (file.name || 'gambar_pemohon').replace(/\.[^.]+$/, '');
                            const compressedFile = new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                            const dt = new DataTransfer();
                            dt.items.add(compressedFile);
                            input.files = dt.files;
                            if (form) form.submit();
                        } catch (dtErr) {
                            submitDirect();
                        }
                    }, 'image/jpeg', 0.85);
                } catch (e) {
                    URL.revokeObjectURL(objUrl);
                    submitDirect();
                }
            };
            tmpImg.onerror = function() {
                URL.revokeObjectURL(objUrl);
                if (/\.(heic|heif)$/i.test(file.name || '')) {
                    alert('Format gambar HEIC daripada peranti Apple tidak disokong terus oleh pelayan. Sila pilih gambar dari Galeri Foto (Photo Library) atau tukar kepada JPG/PNG.');
                    input.value = '';
                    if (overlay) {
                        overlay.style.opacity = '';
                        overlay.innerHTML = '<i class="bi bi-camera-fill" style="font-size:1.1rem;"></i><span>Tukar Gambar</span>';
                    }
                    return;
                }
                submitDirect();
            };
            tmpImg.src = objUrl;
        }
    </script>

    <?php include 'footer.php'; ?>
</body>
</html>
