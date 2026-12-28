<?php
// api/forgot_password.php
require_once 'config.php';

// Jika diakses secara terus (GET) melalui pelayar web, alihkan ke laman borang tetapan semula
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../reset_password.php');
    exit;
}

header('Content-Type: application/json');
date_default_timezone_set("Asia/Kuala_Lumpur");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pastikan jadual email_otp_codes wujud untuk aliran OTP e-mel
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS `email_otp_codes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(255) NOT NULL,
            `role` VARCHAR(30) NOT NULL DEFAULT 'peniaga',
            `purpose` VARCHAR(30) NOT NULL DEFAULT 'forgot_password',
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

// =============================================================
// ALIRAN OTP E-MEL (send_otp / verify_otp / reset_with_otp)
// =============================================================
$otpAction = trim($_POST['action'] ?? '');

if (in_array($otpAction, ['send_otp', 'verify_otp', 'reset_with_otp'], true)) {

    // 1. HANTAR KOD OTP 6 DIGIT KE E-MEL
    if ($otpAction === 'send_otp') {
        $input  = trim($_POST['email'] ?? ($_POST['identifier'] ?? ''));
        $portal = strtolower(trim($_POST['portal'] ?? ''));

        if ($input === '') {
            jsonResponse('error', $portal === 'staf'
                ? 'Sila masukkan ID Staf atau alamat e-mel rasmi anda.'
                : 'Sila masukkan alamat e-mel atau username akaun anda.');
        }

        $resetRate = checkLoginRateLimit($conn, $input, 'forgot_otp', 5, 15);
        if ($resetRate['blocked']) {
            jsonResponse('error', 'Terlalu banyak permintaan OTP. Sila cuba lagi selepas ' . $resetRate['remaining_minutes'] . ' minit.');
        }
        recordFailedLogin($conn, $input, 'forgot_otp');

        $user = null;
        $role = 'peniaga';

        if ($portal !== 'staf') {
            $stmtP = $conn->prepare("SELECT id_peniaga, nama, email, username FROM peniaga WHERE email = ? OR username = ? LIMIT 1");
            if ($stmtP) {
                $stmtP->bind_param("ss", $input, $input);
                $stmtP->execute();
                if ($rowP = $stmtP->get_result()->fetch_assoc()) {
                    $user = [
                        'id'    => (int)$rowP['id_peniaga'],
                        'name'  => $rowP['nama'],
                        'email' => trim((string)$rowP['email']),
                        'role'  => 'peniaga'
                    ];
                    $role = 'peniaga';
                }
                $stmtP->close();
            }
        }

        if (!$user && $portal !== 'peniaga') {
            $stmtA = $conn->prepare("SELECT id_pengguna, nama, emel, id_staf FROM pengguna WHERE emel = ? OR id_staf = ? LIMIT 1");
            if ($stmtA) {
                $stmtA->bind_param("ss", $input, $input);
                $stmtA->execute();
                if ($rowA = $stmtA->get_result()->fetch_assoc()) {
                    $user = [
                        'id'    => (int)$rowA['id_pengguna'],
                        'name'  => $rowA['nama'],
                        'email' => trim((string)$rowA['emel']),
                        'role'  => 'pengguna'
                    ];
                    $role = 'pengguna';
                }
                $stmtA->close();
            }
        }

        if (!$user || empty($user['email']) || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            // Mesej generik untuk mengelakkan account enumeration
            unset($_SESSION['forgot_otp_pending']);
            jsonResponse('success', 'Sekiranya akaun tersebut berdaftar dalam sistem, kod OTP 6 digit telah dihantar ke alamat e-mel yang didaftarkan.', [
                'masked_email' => 'e-mel berdaftar anda',
                'role'         => ($portal === 'staf') ? 'pengguna' : 'peniaga'
            ]);
        }

        $otp       = (string)random_int(100000, 999999);
        $otpHash   = hash('sha256', $otp);
        $expiredAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        $purpose   = 'forgot_password';

        $delOld = $conn->prepare("DELETE FROM email_otp_codes WHERE email = ? AND role = ? AND purpose = ? AND used = 0");
        if ($delOld) {
            $delOld->bind_param("sss", $user['email'], $role, $purpose);
            $delOld->execute();
            $delOld->close();
        }

        $insOtp = $conn->prepare("INSERT INTO email_otp_codes (email, role, purpose, otp_hash, expires_at) VALUES (?, ?, ?, ?, ?)");
        if (!$insOtp) {
            jsonResponse('error', 'Ralat sistem semasa menjana OTP. Sila cuba lagi.');
        }
        $insOtp->bind_param("sssss", $user['email'], $role, $purpose, $otpHash, $expiredAt);
        if (!$insOtp->execute()) {
            $insOtp->close();
            jsonResponse('error', 'OTP gagal dijana. Sila cuba lagi.');
        }
        $insOtp->close();

        // Hantar e-mel OTP menggunakan PHPMailer
        require_once __DIR__ . '/../vendor/autoload.php';
        $smtp_host = $_ENV['SMTP_HOST'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com');
        $smtp_user = $_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'smartbazar.mpmuar@gmail.com');
        $smtp_pass = $_ENV['SMTP_PASS'] ?? (getenv('SMTP_PASS') ?: '');
        $smtp_port = (int)($_ENV['SMTP_PORT'] ?? (getenv('SMTP_PORT') ?: 465));

        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->SMTPDebug = 0;
            $mail->Host      = $smtp_host;
            $mail->SMTPAuth  = true;
            $mail->Username  = $smtp_user;
            $mail->Password  = $smtp_pass;
            $secureSetting   = strtolower(trim($_ENV['SMTP_SECURE'] ?? (getenv('SMTP_SECURE') ?: 'ssl')));
            if ($secureSetting === 'none' || $secureSetting === 'false' || $secureSetting === '') {
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            } elseif ($secureSetting === 'ssl' || $smtp_port === 465) {
                $mail->SMTPSecure  = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure  = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->Port    = $smtp_port;
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 10;
            if ($secureSetting === 'none' || $secureSetting === 'false' || $secureSetting === '' || (defined('APP_ENV') && APP_ENV !== 'production')) {
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true
                    ]
                ];
            }

            $mail->setFrom($smtp_user, 'SMART BAZAR@MUAR - Majlis Perbandaran Muar');
            $mail->addAddress($user['email'], $user['name']);
            $mail->Subject = 'Bazar Ramadan - Kod OTP Tetapan Semula Kata Laluan';
            $mail->isHTML(true);

            $mail->Body = '
                <h2>Tetapan Semula Kata Laluan</h2>
                <p>Salam sejahtera <strong>' . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>
                <p>Kod OTP anda untuk menetapkan semula kata laluan akaun SMART BAZAR@MUAR ialah:</p>
                <div style="margin: 20px 0; padding: 15px; background: #eef8f4; border-radius: 10px; text-align: center; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #176b5b;">
                    ' . $otp . '
                </div>
                <p>Kod OTP ini sah selama <strong>5 minit</strong>.</p>
                <p>Jangan kongsikan kod OTP ini kepada mana-mana pihak. Jika anda tidak membuat permintaan ini, sila abaikan e-mel ini.</p>
                <p>Terima kasih.</p>
                <p style="font-weight: bold; font-style: italic;">CEKAP, AMANAH, DINAMIK, MAKMUR</p>
                <p style="font-weight: bold; font-style: italic;"><strong>Unit Teknologi Maklumat</strong><br>Majlis Perbandaran Muar</p>
            ';

            $mail->AltBody = "Salam " . $user['name'] . ",\n\nKod OTP anda untuk menetapkan semula kata laluan SMART BAZAR@MUAR ialah: " . $otp . "\nKod ini sah selama 5 minit.\n\nMajlis Perbandaran Muar";
            $mail->send();

            $emParts     = explode('@', $user['email']);
            $localPart   = $emParts[0];
            $maskedUser  = strlen($localPart) > 2
                ? substr($localPart, 0, 2) . '***' . substr($localPart, -1)
                : substr($localPart, 0, 1) . '***';
            $maskedEmail = $maskedUser . '@' . ($emParts[1] ?? '');

            $_SESSION['forgot_otp_pending'] = [
                'email'   => $user['email'],
                'role'    => $role,
                'expires' => time() + 600
            ];

            jsonResponse('success', 'Kod OTP 6 digit telah dihantar ke e-mel (' . $maskedEmail . '). Sila semak peti masuk anda.', [
                'masked_email' => $maskedEmail,
                'role'         => $role
            ]);
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log('Mailer Error in forgot_password OTP: ' . $e->getMessage());
            jsonResponse('error', 'OTP gagal dihantar ke e-mel buat masa ini. Sila cuba sebentar lagi.');
        }
    }

    // 2. SAHKAN KOD OTP 6 DIGIT
    if ($otpAction === 'verify_otp') {
        $pending = $_SESSION['forgot_otp_pending'] ?? null;
        if ($pending && time() <= (int)($pending['expires'] ?? 0)) {
            $email = trim((string)($pending['email'] ?? ''));
            $role  = trim((string)($pending['role'] ?? 'peniaga'));
        } else {
            $email = trim($_POST['email'] ?? '');
            $role  = trim($_POST['role'] ?? 'peniaga');
        }
        $otp     = trim($_POST['otp'] ?? '');
        $purpose = 'forgot_password';

        if ($email === '' || !in_array($role, ['peniaga', 'pengguna'], true)) {
            jsonResponse('error', 'Sesi permintaan OTP tidak sah. Sila minta kod OTP semula.');
        }
        if (!preg_match('/^[0-9]{6}$/', $otp)) {
            jsonResponse('error', 'Kod OTP mestilah 6 digit nombor.');
        }

        $stmt = $conn->prepare("SELECT id, otp_hash, expires_at, attempts FROM email_otp_codes WHERE email = ? AND role = ? AND purpose = ? AND used = 0 ORDER BY id DESC LIMIT 1");
        if (!$stmt) {
            jsonResponse('error', 'Ralat sistem pangkalan data.');
        }
        $stmt->bind_param("sss", $email, $role, $purpose);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            jsonResponse('error', 'Kod OTP tidak dijumpai atau telah digunakan. Sila minta kod OTP baharu.');
        }

        if ((int)$row['attempts'] >= 5) {
            $markUsed = $conn->prepare("UPDATE email_otp_codes SET used = 1 WHERE id = ?");
            if ($markUsed) {
                $markUsed->bind_param("i", $row['id']);
                $markUsed->execute();
                $markUsed->close();
            }
            jsonResponse('error', 'Terlalu banyak percubaan OTP yang salah. Sila minta kod OTP baharu.');
        }

        if (strtotime($row['expires_at']) < time()) {
            $markUsed = $conn->prepare("UPDATE email_otp_codes SET used = 1 WHERE id = ?");
            if ($markUsed) {
                $markUsed->bind_param("i", $row['id']);
                $markUsed->execute();
                $markUsed->close();
            }
            jsonResponse('error', 'Kod OTP telah tamat tempoh (5 minit). Sila minta kod OTP baharu.');
        }

        if (!hash_equals((string)$row['otp_hash'], hash('sha256', $otp))) {
            $inc = $conn->prepare("UPDATE email_otp_codes SET attempts = attempts + 1 WHERE id = ?");
            if ($inc) {
                $inc->bind_param("i", $row['id']);
                $inc->execute();
                $inc->close();
            }
            jsonResponse('error', 'Kod OTP yang dimasukkan tidak betul. Sila semak semula e-mel anda.');
        }

        $markVer = $conn->prepare("UPDATE email_otp_codes SET verified = 1 WHERE id = ?");
        if ($markVer) {
            $markVer->bind_param("i", $row['id']);
            $markVer->execute();
            $markVer->close();
        }

        $resetToken = bin2hex(random_bytes(24));
        $_SESSION['forgot_otp_verified'] = [
            'id'      => (int)$row['id'],
            'email'   => $email,
            'role'    => $role,
            'token'   => $resetToken,
            'expires' => time() + 600
        ];

        jsonResponse('success', 'OTP berjaya disahkan! Sila masukkan kata laluan baharu anda.', [
            'reset_token' => $resetToken
        ]);
    }

    // 3. TETAPKAN KATA LALUAN BAHARU SELEPAS OTP DISAHKAN
    if ($otpAction === 'reset_with_otp') {
        $resetToken = trim($_POST['reset_token'] ?? '');
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';

        $sess = $_SESSION['forgot_otp_verified'] ?? null;
        if (!$sess || empty($resetToken) || !hash_equals((string)$sess['token'], $resetToken) || time() > (int)($sess['expires'] ?? 0)) {
            jsonResponse('error', 'Sesi pengesahan OTP telah tamat atau tidak sah. Sila mohon OTP semula.');
        }

        if ($password === '' || $confirm === '') {
            jsonResponse('error', 'Sila lengkapkan ruangan kata laluan baharu dan pengesahan.');
        }
        if (strlen($password) < 8) {
            jsonResponse('error', 'Kata laluan baharu mestilah sekurang-kurangnya 8 aksara.');
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) {
            jsonResponse('error', 'Kata laluan baharu mestilah mengandungi kedua-dua huruf besar dan huruf kecil.');
        }
        if (!preg_match('/[0-9]/', $password)) {
            jsonResponse('error', 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 nombor.');
        }
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            jsonResponse('error', 'Kata laluan baharu mestilah mengandungi sekurang-kurangnya 1 simbol khas (contoh: @, #, $, !).');
        }
        if ($password !== $confirm) {
            jsonResponse('error', 'Kata laluan baharu dan pengesahan kata laluan tidak sepadan.');
        }

        $otpId = (int)$sess['id'];
        $email = $sess['email'];
        $role  = $sess['role'];

        $chk = $conn->prepare("SELECT id FROM email_otp_codes WHERE id = ? AND email = ? AND role = ? AND verified = 1 AND used = 0 LIMIT 1");
        if (!$chk) {
            jsonResponse('error', 'Ralat sistem pangkalan data.');
        }
        $chk->bind_param("iss", $otpId, $email, $role);
        $chk->execute();
        $validRow = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$validRow) {
            unset($_SESSION['forgot_otp_verified']);
            jsonResponse('error', 'Kod OTP ini telah digunakan atau tidak sah. Sila mohon semula.');
        }

        $hashed  = password_hash($password, PASSWORD_DEFAULT);
        $updated = false;

        if ($role === 'peniaga') {
            $upP = $conn->prepare("UPDATE peniaga SET password = ? WHERE email = ?");
            if ($upP) {
                $upP->bind_param("ss", $hashed, $email);
                $upP->execute();
                $updated = ($upP->affected_rows >= 0);
                $upP->close();
            }
        } else {
            $upA = $conn->prepare("UPDATE pengguna SET kata_laluan = ? WHERE emel = ?");
            if ($upA) {
                $upA->bind_param("ss", $hashed, $email);
                $upA->execute();
                $updated = ($upA->affected_rows >= 0);
                $upA->close();
            }
        }

        if (!$updated) {
            jsonResponse('error', 'Gagal mengemaskini kata laluan. Sila cuba lagi.');
        }

        $markDone = $conn->prepare("UPDATE email_otp_codes SET used = 1 WHERE id = ?");
        if ($markDone) {
            $markDone->bind_param("i", $otpId);
            $markDone->execute();
            $markDone->close();
        }
        unset($_SESSION['forgot_otp_verified']);

        jsonResponse('success', 'Kata laluan anda berjaya ditetapkan semula! Sila log masuk menggunakan kata laluan baharu anda.');
    }
}

// Pastikan jadual password_resets wujud
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(255) NOT NULL,
            `token` VARCHAR(255) NOT NULL,
            `role` VARCHAR(50) DEFAULT 'peniaga',
            `used` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `expires_at` DATETIME NOT NULL,
            KEY (`email`),
            KEY (`token`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {}

// Dapatkan tetapan SMTP
$smtp_host = $_ENV['SMTP_HOST'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com');
$smtp_user = $_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'smartbazar.mpmuar@gmail.com');
$smtp_pass = $_ENV['SMTP_PASS'] ?? (getenv('SMTP_PASS') ?: '');
$smtp_port = $_ENV['SMTP_PORT'] ?? (getenv('SMTP_PORT') ?: 465);

$app_url = getAppUrl();

$input = trim($_POST['email'] ?? ($_POST['identifier'] ?? ''));

if (empty($input)) {
    jsonResponse('error', 'Sila masukkan alamat e-mel atau nama pengguna berdaftar anda.');
}

// Had percubaan permintaan tetapan semula kata laluan (maksimum 5 kali / 15 minit)
$resetRate = checkLoginRateLimit($conn, $input, 'forgot_password', 5, 15);
if ($resetRate['blocked']) {
    jsonResponse('error', 'Terlalu banyak permintaan tetapan semula kata laluan. Sila cuba lagi selepas ' . $resetRate['remaining_minutes'] . ' minit.');
}
recordFailedLogin($conn, $input, 'forgot_password');

try {
    $user = null;
    $role = 'peniaga';

    // 1. Semak dalam jadual peniaga (berdasarkan email atau username)
    $stmtP = $conn->prepare("SELECT id_peniaga, nama, email, username FROM peniaga WHERE email = ? OR username = ? LIMIT 1");
    if ($stmtP) {
        $stmtP->bind_param("ss", $input, $input);
        $stmtP->execute();
        $resP = $stmtP->get_result();
        if ($rowP = $resP->fetch_assoc()) {
            $user = [
                'id' => $rowP['id_peniaga'],
                'name' => $rowP['nama'],
                'email' => $rowP['email'],
                'role' => 'peniaga'
            ];
            $role = 'peniaga';
        }
        $stmtP->close();
    }

    // 2. Jika tidak dijumpai dalam peniaga, semak dalam jadual pengguna (Admin/Super Admin)
    if (!$user) {
        $stmtA = $conn->prepare("SELECT id_pengguna, nama, emel, id_staf FROM pengguna WHERE emel = ? OR id_staf = ? LIMIT 1");
        if ($stmtA) {
            $stmtA->bind_param("ss", $input, $input);
            $stmtA->execute();
            $resA = $stmtA->get_result();
            if ($rowA = $resA->fetch_assoc()) {
                $user = [
                    'id' => $rowA['id_pengguna'],
                    'name' => $rowA['nama'],
                    'email' => $rowA['emel'],
                    'role' => 'pengguna'
                ];
                $role = 'pengguna';
            }
            $stmtA->close();
        }
    }

    // Jika tiada akaun ditemui (mesej generik untuk mengelakkan account enumeration)
    if (!$user || empty($user['email'])) {
        jsonResponse('success', 'Sekiranya akaun tersebut berdaftar dalam sistem, pautan tetapan semula kata laluan telah dihantar ke alamat e-mel yang didaftarkan.');
    }

    // Padam token lama yang belum digunakan bagi e-mel ini
    $delStmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
    if ($delStmt) {
        $delStmt->bind_param("s", $user['email']);
        $delStmt->execute();
        $delStmt->close();
    }

    // Jana token selamat 64 aksara & simpan hash SHA-256 dalam pangkalan data (sah 1 jam)
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $insStmt = $conn->prepare("INSERT INTO password_resets (email, token, role, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
    if ($insStmt) {
        $insStmt->bind_param("sss", $user['email'], $tokenHash, $role);
        $insStmt->execute();
        $insStmt->close();
    }

    $reset_link = $app_url . '/reset_password.php?token=' . $token;

    // Hantar e-mel melalui PHPMailer
    require_once __DIR__ . '/../vendor/autoload.php';

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->SMTPDebug = 0;
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $secureSetting = strtolower(trim($_ENV['SMTP_SECURE'] ?? (getenv('SMTP_SECURE') ?: 'ssl')));
        if ($secureSetting === 'none' || $secureSetting === 'false' || $secureSetting === '') {
            $mail->SMTPSecure  = '';
            $mail->SMTPAutoTLS = false;
        } elseif ($secureSetting === 'ssl' || (int)$smtp_port === 465) {
            $mail->SMTPSecure  = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure  = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->Port       = (int)$smtp_port;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 10;
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];

        $mail->setFrom($smtp_user, 'SMART BAZAR@MUAR');
        $mail->addAddress($user['email'], $user['name']);
        $mail->Subject = 'Tetapan Semula Kata Laluan - SMART BAZAR@MUAR';
        $mail->isHTML(true);

        $mail->Body = '
        <!DOCTYPE html>
        <html lang="ms">
        <head><meta charset="UTF-8"></head>
        <body style="font-family: \'Segoe UI\', Tahoma, Geneva, Verdana, sans-serif; background: #f1f5f9; margin: 0; padding: 24px; color: #334155;">
            <div style="max-width: 540px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
                <div style="background: linear-gradient(135deg, #00897b 0%, #004d40 100%); padding: 28px 20px; text-align: center;">
                    <div style="font-size: 38px; margin-bottom: 8px;">🔐</div>
                    <h1 style="color: #ffffff; margin: 0; font-size: 20px; font-weight: 800; letter-spacing: 0.5px;">SMART BAZAR@MUAR</h1>
                    <p style="color: #a7f3d0; margin: 4px 0 0; font-size: 13px; font-weight: 600;">Majlis Perbandaran Muar</p>
                </div>
                <div style="padding: 28px 24px;">
                    <p style="color: #0f172a; font-size: 15px; margin-top: 0;">
                        Assalamualaikum dan Salam Sejahtera <strong>' . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . '</strong>,
                    </p>
                    <p style="color: #475569; font-size: 14px; line-height: 1.6;">
                        Kami telah menerima permintaan untuk menetapkan semula kata laluan bagi akaun anda di portal <strong>SMART BAZAR@MUAR</strong>.
                    </p>
                    <p style="color: #475569; font-size: 14px; line-height: 1.6;">
                        Sila klik butang di bawah untuk memasukkan kata laluan baharu:
                    </p>
                    
                    <div style="text-align: center; margin: 28px 0;">
                        <a href="' . $reset_link . '" 
                           style="display: inline-block; padding: 12px 28px; background: #00897b; color: #ffffff; text-decoration: none; border-radius: 10px; font-weight: 700; font-size: 14px; box-shadow: 0 4px 14px rgba(0, 137, 123, 0.35);">
                            Tetapkan Semula Kata Laluan
                        </a>
                    </div>
                    
                    <p style="color: #64748b; font-size: 12.5px; line-height: 1.5; background: #f8fafc; padding: 12px; border-radius: 8px; border-left: 3px solid #00897b;">
                        ⏱️ Pautan keselamatan ini sah selama <strong>1 jam</strong> sahaja.<br>
                        Sekiranya anda tidak membuat permintaan ini, sila abaikan e-mel ini. Kata laluan anda akan kekal seperti sedia ada.
                    </p>

                    <div style="margin-top: 25px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; line-height: 1.5;">
                        <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong><br>
                        <strong>Majlis Perbandaran Muar</strong><br>
                        <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: #4b5563; text-decoration: underline;">Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta\'zim</a><br>
                        E-mel Urus Setia: <em>' . htmlspecialchars($smtp_user, ENT_QUOTES, 'UTF-8') . '</em>
                    </div>
                </div>
            </div>
        </body>
        </html>';

        $mail->AltBody = "Salam " . $user['name'] . ",\n\n"
            . "Permintaan tetapan semula kata laluan SMART BAZAR@MUAR.\n"
            . "Sila layari pautan berikut dalam tempoh 1 jam untuk menetapkan kata laluan baru anda:\n"
            . $reset_link . "\n\n"
            . "Sekian, terima kasih.\n"
            . "Majlis Perbandaran Muar";

        $mail->send();

        // Samarkan e-mel untuk paparan notifikasi
        $emParts = explode('@', $user['email']);
        $maskedUser = substr($emParts[0], 0, 2) . '***' . substr($emParts[0], -1);
        $maskedEmail = $maskedUser . '@' . ($emParts[1] ?? 'gmail.com');

        jsonResponse('success', 'Pautan tetapan semula telah dihantar ke e-mel (' . $maskedEmail . '). Sila semak peti masuk anda.');

    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('Mailer Error in forgot_password: ' . $e->getMessage());
        jsonResponse('error', 'Gagal menghantar e-mel tetapan semula kata laluan buat masa ini. Sila cuba sebentar lagi atau hubungi pentadbir.');
    }

} catch (Exception $e) {
    error_log('General Error in forgot_password: ' . $e->getMessage());
    jsonResponse('error', 'Ralat pelayan semasa memproses permintaan. Sila cuba sebentar lagi.');
}
