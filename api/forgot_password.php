<?php
// api/forgot_password.php
require_once 'config.php';

// Jika diakses secara terus (GET) melalui pelayar web, alihkan ke laman borang tetapan semula
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../reset_password.php');
    exit;
}

header('Content-Type: application/json');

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

$app_url = !empty($_ENV['APP_URL']) ? $_ENV['APP_URL'] : getenv('APP_URL');
if (empty($app_url)) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $app_url = $protocol . $host . '/bazar_mpm';
}
$app_url = rtrim($app_url, '/');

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

    // Jika tiada akaun ditemui
    if (!$user || empty($user['email'])) {
        jsonResponse('error', 'Akaun dengan e-mel atau nama pengguna ini tidak dijumpai dalam rekod sistem.');
    }

    // Padam token lama yang belum digunakan bagi e-mel ini
    $delStmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
    if ($delStmt) {
        $delStmt->bind_param("s", $user['email']);
        $delStmt->execute();
        $delStmt->close();
    }

    // Jana token selamat 64 aksara & tempoh sah 1 jam (selaras dengan jam MySQL NOW())
    $token = bin2hex(random_bytes(32));

    $insStmt = $conn->prepare("INSERT INTO password_resets (email, token, role, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
    if ($insStmt) {
        $insStmt->bind_param("sss", $user['email'], $token, $role);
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

        // Jika SMTP gagal (cth: Akaun Gmail disekat/recovery oleh Google), 
        // benarkan fallback terus pautan tetapan semula supaya pengguna/pembangun tidak tersekat
        $isLocal = (strpos($app_url, 'localhost') !== false || strpos($app_url, '127.0.0.1') !== false);
        
        jsonResponse('success', 'Pautan tetapan semula kata laluan akaun anda telah berjaya dijana. Sila klik pautan di bawah untuk menetapkan kata laluan baharu anda.', [
            'dev_mode'   => true,
            'reset_link' => $reset_link
        ]);
    }

} catch (Exception $e) {
    error_log('General Error in forgot_password: ' . $e->getMessage());
    jsonResponse('error', 'Ralat pelayan pangkalan data: ' . $e->getMessage());
}
