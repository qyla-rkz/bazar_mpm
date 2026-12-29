<?php

require_once __DIR__ . "/config.php";
require_once __DIR__ . "/../vendor/autoload.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


/* =========================================================
   RESOLVE OFFICIAL PENIAGA EMAIL
========================================================= */

if (!function_exists('resolvePeniagaEmail')) {
    function resolvePeniagaEmail($conn, array $appRow): string {
        $targetEmail = '';
        if ($conn instanceof mysqli) {
            if (!empty($appRow['username'])) {
                $stmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("s", $appRow['username']);
                    $stmt->execute();
                    if ($r = $stmt->get_result()->fetch_assoc()) {
                        $targetEmail = trim((string)($r['email'] ?? ''));
                    }
                    $stmt->close();
                }
            }
            if ($targetEmail === '' && !empty($appRow['gmail'])) {
                $stmt = $conn->prepare("SELECT email FROM peniaga WHERE email = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("s", $appRow['gmail']);
                    $stmt->execute();
                    if ($r = $stmt->get_result()->fetch_assoc()) {
                        $targetEmail = trim((string)($r['email'] ?? ''));
                    }
                    $stmt->close();
                }
            }
        }
        if ($targetEmail === '' && !empty($appRow['gmail'])) {
            $targetEmail = trim((string)$appRow['gmail']);
        }
        return filter_var($targetEmail, FILTER_VALIDATE_EMAIL) ? $targetEmail : '';
    }
}

if (!function_exists('_extractNotifSummary')) {
    function _extractNotifSummary(string $altText, int $maxLen = 190): string {
        $text = preg_replace('/^Assalamualaikum\s+dan\s+Salam\s+Sejahtera[^\n]*\n+/i', '', trim($altText));
        $text = preg_replace('/\s+/', ' ', trim((string)$text));
        if (mb_strlen($text) > $maxLen) {
            return rtrim(mb_substr($text, 0, $maxLen - 3)) . '...';
        }
        return $text;
    }
}

/* =========================================================
   SEND PERMOHONAN EMAIL
========================================================= */

function sendPermohonanEmail(
    $gmail,
    $nama_penuh,
    $status = 'Dihantar',
    $catatan = '',
    $email_content = '',
    $extraDetails = []
) {
    global $conn;
    if ($status === 'Tidak Layak') {
        return false;
    }

    $mail = new PHPMailer(true);
    $subject = '';
    $message = '';
    $altMessage = '';
    $refNo = '';
    $notifJenis = trim((string)$status);
    $notifPautan = 'sejarah.php';

    try {

        /* =====================================================
           SMTP
        ===================================================== */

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

        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = $smtpSecure;
        if ($smtpSecure === '') {
            $mail->SMTPAutoTLS = false;
        }
        $mail->Port       = $smtpPort;

        if ($smtpSecure === '' || (defined('APP_ENV') && APP_ENV !== 'production')) {
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];
        }


        /* =====================================================
           SENDER / RECEIVER
        ===================================================== */

        $mail->setFrom(
            $smtpUser,
            'SMART BAZAR@MUAR (MPM)'
        );

        $mail->addAddress($gmail, $nama_penuh);


        /* =====================================================
           EMAIL FORMAT
        ===================================================== */

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';


        /* =====================================================
           CLEAN DATA
        ===================================================== */

        $status        = trim($status);
        $catatan       = trim($catatan);
        $email_content = trim($email_content);

        // Maklumat Tambahan Permohonan (jika dibekalkan)
        $refNo = formatNoRujukan($extraDetails);
        $lokasi = !empty($extraDetails['lokasi_bazar']) ? $extraDetails['lokasi_bazar'] : 'Tapak Bazar Ramadan MPM';
        $kategori = !empty($extraDetails['kategori_jualan']) ? $extraDetails['kategori_jualan'] : 'Perniagaan Bazar';
        if (!empty($extraDetails['jenis_kategori_jualan']) && $extraDetails['jenis_kategori_jualan'] !== $lokasi && $kategori !== $extraDetails['jenis_kategori_jualan']) {
            $kategori .= ' (' . $extraDetails['jenis_kategori_jualan'] . ')';
        }
        $tahun = !empty($extraDetails['tahun_bazar']) ? $extraDetails['tahun_bazar'] : date('Y');


        /* =====================================================
           STATUS CONTENT
        ===================================================== */

        switch ($status) {

            /* ================================================
               DILULUSKAN (AUTO-GENERATED CONTENT)
            ================================================ */

            case 'Diluluskan':

                $subject = 'STATUS PERMOHONAN: DILULUSKAN - Bazar Ramadan MPM ' . $tahun . ' (' . $refNo . ')';

                $message = '
                    <div style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 8px; color: #065f46; font-size: 16px;">
                            🎉 Tahniah! Permohonan Anda Telah Diluluskan
                        </h3>
                        <p style="margin: 0; color: #047857; font-size: 14px; line-height: 1.5;">
                            Sukacita dimaklumkan bahawa permohonan tapak Bazar Ramadan Majlis Perbandaran Muar bagi sesi <strong>Tahun ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong> telah <strong>BERJAYA DILULUSKAN</strong> oleh pihak pentadbiran MPM.
                        </p>
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 12px; color: #1e293b; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #10b981; padding-bottom: 6px; display: inline-block;">
                            Maklumat Permohonan
                        </h4>
                        <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.7;">
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; width: 40%; font-weight: 600;">No. Permohonan:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 700;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Nama Pemohon:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Kategori Jualan:</td>
                                <td style="padding: 8px 4px; color: #0f172a;">' . htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Tahun Bazar:</td>
                                <td style="padding: 8px 4px; color: #0f172a;">' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Status Terkini:</td>
                                <td style="padding: 8px 4px;"><span style="display: inline-block; background-color: #10b981; color: #ffffff; padding: 3px 12px; border-radius: 12px; font-weight: bold; font-size: 11px; letter-spacing: 0.5px;">DILULUSKAN</span></td>
                            </tr>
                        </table>
                    </div>

                    <div style="background-color: #f0fdf4; border-left: 4px solid #10b981; padding: 14px 16px; margin-bottom: 20px; border-radius: 0 8px 8px 0;">
                        <h4 style="margin: 0 0 8px; color: #065f46; font-size: 14px;">📋 Langkah & Tindakan Seterusnya:</h4>
                        <ol style="margin: 0; padding-left: 18px; color: #166534; font-size: 13px; line-height: 1.6;">
                            <li>Sila simpan e-mel ini sebagai bukti kelulusan rasmi permohonan anda.</li>
                            <li>Sila hadir ke <strong>Sesi Taklimat Peniaga & Penetapan Petak</strong> mengikut tarikh dan lokasi yang akan dihebahkan oleh pihak MPM.</li>
                            <li>Pastikan anda membawa bersama dokumen asal berikut semasa hadir ke sesi taklimat:
                                <ul style="margin: 4px 0; padding-left: 16px;">
                                    <li>Kad Pengenalan asal (MyKad pemohon)</li>
                                    <li>Buku / Kad Suntikan Anti-Tifoid yang masih sah</li>
                                    <li>Sijil Kursus Pengendalian Makanan (bagi pengendali makanan)</li>
                                    <li>Sijil Pendaftaran Perniagaan (SSM)</li>
                                </ul>
                            </li>
                            <li>Pembayaran permit / lesen petak hendaklah diselesaikan mengikut tatacara yang dimaklumkan semasa taklimat.</li>
                        </ol>
                    </div>
                ';

                if ($email_content !== '' && $email_content !== 'Permohonan telah disemak dan diluluskan.') {
                    $message .= '
                        <div style="margin: 15px 0; padding: 12px 15px; border-left: 4px solid #3b82f6; background-color: #eff6ff; border-radius: 0 6px 6px 0;">
                            <p style="margin: 0 0 4px; font-weight: bold; color: #1e40af; font-size: 13px;">Nota Tambahan Staf MPM:</p>
                            <p style="margin: 0; color: #1e3a8a; font-size: 13px; line-height: 1.5;">' . nl2br(htmlspecialchars($email_content, ENT_QUOTES, 'UTF-8')) . '</p>
                        </div>
                    ';
                }

                $message .= '
                    <p style="font-size: 13px; color: #64748b; line-height: 1.5;">
                        Sila pastikan e-mel dan nombor telefon anda sentiasa aktif bagi menerima sebarang pemakluman terkini daripada pihak Majlis Perbandaran Muar.
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "Tahniah! Permohonan tapak Bazar Ramadan Majlis Perbandaran Muar bagi tahun " . $tahun . " telah BERJAYA DILULUSKAN.\n\n"
                    . "Ringkasan Permohonan:\n"
                    . "- No. Permohonan: " . $refNo . "\n"
                    . "- Nama Pemohon: " . $nama_penuh . "\n"
                    . "- Lokasi Bazar: " . $lokasi . "\n"
                    . "- Kategori: " . $kategori . "\n"
                    . "- Tahun Bazar: " . $tahun . "\n"
                    . "- Status: DILULUSKAN\n\n"
                    . "Tindakan Seterusnya:\n"
                    . "1. Sila simpan e-mel ini sebagai bukti kelulusan.\n"
                    . "2. Sila hadir ke Sesi Taklimat Peniaga & Penetapan Petak mengikut hebahan MPM.\n"
                    . "3. Bawa Kad Pengenalan asal, buku suntikan tifoid, sijil pengendali makanan, dan SSM.\n\n"
                    . ($email_content !== '' && $email_content !== 'Permohonan telah disemak dan diluluskan.' ? ("Nota Tambahan Staf MPM:\n" . $email_content . "\n\n") : "")
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
                    . "Majlis Perbandaran Muar\n"
                    . "Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta'zim\n"
                    . "Lokasi Google Maps: https://maps.app.goo.gl/LKwyMUFgF84gsLAr7\n"
                    . "E-mel: " . $smtpUser;

                break;

            /* ================================================
               DITOLAK
            ================================================ */

            case 'Ditolak':

                $subject = 'STATUS PERMOHONAN: TIDAK DILULUSKAN - Bazar Ramadan MPM ' . $tahun . ' (' . $refNo . ')';

                $message = '
                    <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 8px; color: #991b1b; font-size: 16px;">
                            Permohonan Tidak Diluluskan
                        </h3>
                        <p style="margin: 0; color: #b91c1c; font-size: 14px; line-height: 1.5;">
                            Dukacita dimaklumkan bahawa permohonan tapak Bazar Ramadan Majlis Perbandaran Muar anda bagi sesi <strong>Tahun ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong> tidak diluluskan.
                        </p>
                    </div>
                ';

                if ($catatan !== '') {
                    $message .= '
                        <div style="margin: 15px 0; padding: 12px 15px; border-left: 4px solid #ef4444; background-color: #fef2f2; border-radius: 0 6px 6px 0;">
                            <p style="margin: 0 0 4px; font-weight: bold; color: #991b1b; font-size: 13px;">Sebab Permohonan Tidak Diluluskan:</p>
                            <p style="margin: 0; color: #7f1d1d; font-size: 13px; line-height: 1.5;">' . nl2br(htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8')) . '</p>
                        </div>
                    ';
                }

                $message .= '
                    <p style="font-size: 13px; color: #64748b; line-height: 1.5;">
                        Pihak Majlis Perbandaran Muar merakamkan penghargaan dan terima kasih atas minat serta permohonan anda.
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "Dukacita dimaklumkan bahawa Permohonan tapak Bazar Ramadan anda bagi Tahun " . $tahun . " tidak diluluskan oleh pihak Majlis Perbandaran Muar.\n\n"
                    . ($catatan !== '' ? ("Sebab tidak diluluskan:\n" . $catatan . "\n\n") : "")
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
                    . "Majlis Perbandaran Muar";

                break;


            /* ================================================
               PERLU DIKEMASKINI
            ================================================ */

            case 'Perlu Kemaskini':
                $subject = 'STATUS PERMOHONAN: PERLU KEMAS KINI - Bazar Ramadan MPM ' . $tahun . ' (' . $refNo . ')';

                $appUrl = getAppUrl();
                $appId = !empty($extraDetails['id']) ? (int)$extraDetails['id'] : 0;
                $linkKemaskini = $appUrl . "/login_peniaga.php";
                if ($appId > 0) {
                    $linkKemaskini = $appUrl . "/peniaga/kemaskini.php?id=" . $appId;
                }

                $message = '
                    <div style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 8px; color: #92400e; font-size: 16px;">
                            ⚠️ Perhatian: Permohonan Anda Memerlukan Kemas Kini
                        </h3>
                        <p style="margin: 0; color: #b45309; font-size: 14px; line-height: 1.5;">
                            Pihak pentadbiran Majlis Perbandaran Muar (MPM) telah menyemak permohonan tapak Bazar Ramadan anda bagi sesi <strong>Tahun ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong> dan mendapati terdapat butiran atau dokumen sokongan yang perlu diperbetulkan atau dikemas kini dengan kadar segera.
                        </p>
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 12px; color: #1e293b; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #f59e0b; padding-bottom: 6px; display: inline-block;">
                            Maklumat Permohonan
                        </h4>
                        <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.7;">
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; width: 40%; font-weight: 600;">No. Permohonan:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 700;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Nama Pemohon:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar:</td>
                                <td style="padding: 8px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Kategori Jualan:</td>
                                <td style="padding: 8px 4px; color: #0f172a;">' . htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Tahun Bazar:</td>
                                <td style="padding: 8px 4px; color: #0f172a;">' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Status Terkini:</td>
                                <td style="padding: 8px 4px;"><span style="display: inline-block; background-color: #f59e0b; color: #ffffff; padding: 3px 12px; border-radius: 12px; font-weight: bold; font-size: 11px; letter-spacing: 0.5px;">PERLU KEMAS KINI</span></td>
                            </tr>
                        </table>
                    </div>
                ';

                if ($catatan !== '') {
                    $message .= '
                        <div style="background-color: #fffdf5; border: 1.5px solid #fde68a; border-left: 4px solid #d97706; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px;">
                            <h4 style="margin: 0 0 6px; font-weight: bold; color: #92400e; font-size: 14px;">📌 Arahan / Perkara Yang Perlu Dikemas Kini:</h4>
                            <p style="margin: 0; color: #78350f; font-size: 13px; line-height: 1.6;">' . nl2br(htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8')) . '</p>
                        </div>
                    ';
                }

                $message .= '
                    <div style="background-color: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 8px; color: #1e293b; font-size: 13px;">📋 Langkah-Langkah Tindakan:</h4>
                        <ol style="margin: 0; padding-left: 18px; color: #475569; font-size: 13px; line-height: 1.6;">
                            <li>Klik butang <strong>"Kemas Kini Permohonan Sekarang"</strong> di bawah atau log masuk ke portal MPM.</li>
                            <li>Semak arahan pembetulan yang dinyatakan oleh pegawai di atas.</li>
                            <li>Muat naik dokumen baharu yang sah atau perbetulkan maklumat berkaitan.</li>
                            <li>Tekan butang <strong>"Simpan &amp; Hantar Semula"</strong> untuk semakan semula oleh pihak MPM.</li>
                        </ol>
                    </div>

                    <div style="text-align: center; margin: 25px 0 10px;">
                        <table role="presentation" cellspacing="0" cellpadding="0" border="0" align="center" style="margin: 0 auto;">
                            <tr>
                                <td align="center" bgcolor="#d97706" style="border-radius: 8px; background-color: #d97706;">
                                    <a href="' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 28px; font-family: \'Segoe UI\', Arial, Helvetica, sans-serif; font-size: 14px; font-weight: bold; color: #ffffff; text-decoration: none; border-radius: 8px; border: 1px solid #b45309;">
                                        &#9999;&#65039; Kemas Kini Permohonan Sekarang
                                    </a>
                                </td>
                            </tr>
                        </table>
                        <p style="margin: 10px 0 0; font-size: 11.5px; color: #64748b; word-break: break-all;">
                            Jika butang di atas tidak berfungsi, sila klik pautan ini: <a href="' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="color: #b45309; text-decoration: underline;">' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '</a>
                        </p>
                    </div>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "PERHATIAN: PERMOHONAN ANDA MEMERLUKAN KEMAS KINI (" . $refNo . ")\n\n"
                    . "Pihak Majlis Perbandaran Muar telah menyemak permohonan tapak Bazar Ramadan anda bagi Tahun " . $tahun . " dan mendapati terdapat butiran atau dokumen yang perlu diperbetulkan.\n\n"
                    . ($catatan !== '' ? ("Arahan / Perkara Yang Perlu Dikemas Kini:\n" . $catatan . "\n\n") : "")
                    . "Sila log masuk ke portal SMART BAZAR@MUAR untuk membuat pembetulan dan kemas kini dengan kadar segera:\n"
                    . $linkKemaskini . "\n\n"
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
                    . "Majlis Perbandaran Muar";

                break;

            /* ================================================
               PENGESAHAN PERMOHONAN DIHANTAR
            ================================================ */

            case 'Dihantar':
            case 'Permohonan Dihantar':
                $subject = 'PENGESAHAN: Permohonan Bazar Ramadan Telah Diterima ' . ($refNo ? '(' . $refNo . ')' : '');

                $message = '
                    <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 8px; color: #1e40af; font-size: 16px;">
                            ✅ Permohonan Telah Berjaya Dihantar
                        </h3>
                        <p style="margin: 0; color: #1d4ed8; font-size: 14px; line-height: 1.5;">
                            Permohonan tapak Bazar Ramadan anda telah selamat diterima oleh sistem SMART BAZAR@MUAR bagi sesi <strong>Tahun ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong>.
                        </p>
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 12px; color: #1e293b; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #0d9488; padding-bottom: 6px; display: inline-block;">
                            Ringkasan Permohonan Anda
                        </h4>
                        <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.7;">
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; width: 40%; font-weight: 600;">No. Permohonan:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 700;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Nama Pemohon:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Kategori Jualan:</td>
                                <td style="padding: 6px 4px; color: #0f172a;">' . htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr>
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Status Permohonan:</td>
                                <td style="padding: 6px 4px;"><span style="display: inline-block; background-color: #f59e0b; color: #ffffff; padding: 2px 10px; border-radius: 10px; font-weight: bold; font-size: 11px;">MENUNGGU SEMAKAN</span></td>
                            </tr>
                        </table>
                    </div>

                    <!-- PERINGATAN SEMAKAN & KEMASKINI -->
                    <div style="background-color: #fefce8; border: 1.5px solid #fef08a; border-radius: 8px; padding: 16px 18px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 6px; color: #854d0e; font-size: 14px; display: flex; align-items: center; gap: 6px;">
                            📢 Peringatan Penting Untuk Semua Pemohon:
                        </h4>
                        <p style="margin: 0 0 10px; color: #a16207; font-size: 13px; line-height: 1.6;">
                            Sila buat <strong>semakan semula ke atas butiran permohonan dan dokumen</strong> yang telah dimuat naik. Sekiranya terdapat sebarang kesilapan atau maklumat/dokumen yang perlu diperbaharui, <strong>permohonan tersebut boleh dikemas kini</strong> secara terus melalui portal SMART BAZAR@MUAR sebelum pihak MPM memuktamadkan semakan.
                        </p>
                        <div style="text-align: center; margin-top: 12px;">
                            <a href="' . htmlspecialchars(getAppUrl() . '/login_peniaga.php', ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="display: inline-block; background-color: #0d9488; color: #ffffff; padding: 9px 20px; border-radius: 6px; font-weight: bold; font-size: 13px; text-decoration: none; box-shadow: 0 2px 4px rgba(13,148,136,0.2);">
                                🔍 Semak &amp; Kemas Kini Permohonan
                            </a>
                        </div>
                    </div>

                    <p style="font-size: 13px; color: #475569; line-height: 1.6;">
                        Dokumen dan maklumat anda kini sedang dalam giliran semakan pihak staf Majlis Perbandaran Muar. Keputusan kelulusan rasmi akan dimaklumkan melalui e-mel ini.
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "Permohonan Bazar Ramadan anda telah berjaya dihantar dan diterima oleh sistem SMART BAZAR@MUAR.\n\n"
                    . "PERINGATAN KEPADA SEMUA PEMOHON:\n"
                    . "Sila semak semula butiran dan dokumen permohonan anda. Sekiranya terdapat sebarang pembetulan atau pindaan dokumen, PERMOHONAN TERSEBUT BOLEH DIKEMAS KINI melalui portal peniaga SMART BAZAR@MUAR.\n\n"
                    . "Ringkasan Permohonan:\n"
                    . "- No. Permohonan: " . $refNo . "\n"
                    . "- Lokasi: " . $lokasi . "\n"
                    . "- Kategori: " . $kategori . "\n"
                    . "- Tahun: " . $tahun . "\n\n"
                    . "Pautan Portal: " . getAppUrl() . "/login_peniaga.php\n\n"
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
                    . "Majlis Perbandaran Muar";

                break;

            /* ================================================
               PERINGATAN SEMAKAN PERMOHONAN (BOLEH DIKEMAS KINI)
            ================================================ */

            case 'Peringatan Semakan':
                $subject = 'PERINGATAN: Sila Semak Semula Permohonan Bazar Ramadan MPM Anda (' . $refNo . ') - Boleh Dikemas Kini';

                $message = '
                    <div style="background-color: #fefce8; border: 1.5px solid #fef08a; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 8px; color: #854d0e; font-size: 16px;">
                            📢 Peringatan Semakan Permohonan Petak Bazar Ramadan
                        </h3>
                        <p style="margin: 0; color: #a16207; font-size: 13.5px; line-height: 1.6;">
                            Pihak Majlis Perbandaran Muar (MPM) ingin memberi peringatan kepada semua pemohon petak Bazar Ramadan sesi <strong>Tahun ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong> supaya membuat <strong>semakan semula ke atas permohonan anda</strong>.
                        </p>
                    </div>

                    <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 10px; color: #1e293b; font-size: 14px; text-transform: uppercase; border-bottom: 2px solid #f59e0b; padding-bottom: 6px; display: inline-block;">
                            Maklumat Permohonan Berdaftar
                        </h4>
                        <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.7;">
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; width: 40%; font-weight: 600;">No. Permohonan:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 700;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Nama Pemohon:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar:</td>
                                <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Kategori Jualan:</td>
                                <td style="padding: 6px 4px; color: #0f172a;">' . htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                        </table>
                    </div>

                    <div style="background-color: #ecfdf5; border-left: 4px solid #10b981; padding: 14px 16px; margin-bottom: 20px; border-radius: 0 8px 8px 0;">
                        <h4 style="margin: 0 0 8px; color: #065f46; font-size: 14px;">📝 Makluman Penting:</h4>
                        <p style="margin: 0 0 10px; color: #166534; font-size: 13px; line-height: 1.6;">
                            Sekiranya terdapat sebarang maklumat yang tidak lengkap atau dokumen sokongan yang perlu diperbetulkan (seperti Kad Pengenalan, Suntikan Anti-Tifoid, Sijil Pengendali Makanan, atau SSM), <strong>permohonan tersebut boleh dikemas kini</strong> dengan segera sebelum tarikh tutup semakan.
                        </p>
                        <div style="text-align: center; margin-top: 14px;">
                            <a href="' . htmlspecialchars(getAppUrl() . '/login_peniaga.php', ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="display: inline-block; background-color: #059669; color: #ffffff; padding: 10px 24px; border-radius: 6px; font-weight: bold; font-size: 13px; text-decoration: none; box-shadow: 0 2px 6px rgba(5,150,105,0.25);">
                                ✏️ Log Masuk &amp; Kemas Kini Permohonan
                            </a>
                        </div>
                    </div>
                ';

                if ($catatan !== '') {
                    $message .= '
                        <div style="margin: 15px 0; padding: 12px 15px; border-left: 4px solid #f59e0b; background-color: #fffdf5; border-radius: 0 6px 6px 0;">
                            <p style="margin: 0 0 4px; font-weight: bold; color: #92400e; font-size: 13px;">Nota Tambahan MPM:</p>
                            <p style="margin: 0; color: #78350f; font-size: 13px; line-height: 1.5;">' . nl2br(htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8')) . '</p>
                        </div>
                    ';
                }

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "PERINGATAN SEMAKAN PERMOHONAN BAZAR RAMADAN MPM TAHUN " . $tahun . "\n\n"
                    . "Pihak Majlis Perbandaran Muar ingin mengingatkan anda agar membuat semakan semula permohonan anda (" . $refNo . ").\n\n"
                    . "Sekiranya terdapat sebarang pembetulan atau dokumen sokongan yang perlu dimuat naik semula, PERMOHONAN TERSEBUT BOLEH DIKEMAS KINI secara terus melalui portal peniaga SMART BAZAR@MUAR.\n\n"
                    . "Pautan Portal: " . getAppUrl() . "/login_peniaga.php\n\n"
                    . ($catatan !== '' ? ("Nota Tambahan:\n" . $catatan . "\n\n") : "")
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
                    . "Majlis Perbandaran Muar";

                break;


            /* ================================================
               DISEMAK (MENUNGGU KELULUSAN KETUA JABATAN)
            ================================================ */

            case 'Disemak':

                $subject = 'STATUS PERMOHONAN: TELAH DISEMAK (MENUNGGU KELULUSAN) - Bazar Ramadan MPM ' . $tahun . ' (' . $refNo . ')';

                $disemakNote = $catatan !== ''
                    ? nl2br(htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8'))
                    : 'Permohonan anda telah selesai disemak oleh staf Majlis Perbandaran Muar dan kini sedang menunggu kelulusan rasmi daripada Pegawai Atasan.';

                $message = '
                    <div style="background-color: #eef2ff; border: 1px solid #c7d2fe; border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                        <p style="margin: 0 0 6px; font-weight: 700; color: #312e81; font-size: 15px;">
                            Permohonan Telah Disemak &amp; Menunggu Kelulusan Ketua Jabatan
                        </p>
                        <p style="margin: 0; color: #3730a3; font-size: 13.5px; line-height: 1.6;">
                            ' . $disemakNote . '
                        </p>
                    </div>
                    <table style="width: 100%; border-collapse: collapse; font-size: 13.5px; margin-bottom: 16px;">
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600; width: 38%;">No. Rujukan</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; font-family: monospace; font-weight: 700; color: #0f766e;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">Lokasi Bazar</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">Kategori Jualan</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0;">' . htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">Status Semasa</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; font-weight: 700; color: #4338ca;">Disemak (Menunggu Kelulusan Ketua Jabatan)</td>
                        </tr>
                    </table>
                    <p style="font-size: 13.5px; color: #475569; margin: 0;">
                        Anda akan menerima notifikasi e-mel seterusnya sebaik sahaja keputusan kelulusan rasmi dikeluarkan oleh Ketua Jabatan.
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . "STATUS PERMOHONAN: DISEMAK (MENUNGGU KELULUSAN KETUA JABATAN)\n"
                    . "No. Rujukan: " . $refNo . "\n"
                    . "Lokasi Bazar: " . $lokasi . "\n"
                    . "Kategori Jualan: " . $kategori . "\n\n"
                    . ($catatan !== '' ? $catatan : "Permohonan anda telah disemak oleh staf MPM dan kini menunggu kelulusan rasmi Ketua Jabatan.") . "\n\n"
                    . "Sekian, terima kasih.\nMajlis Perbandaran Muar";

                break;


            /* ================================================
               KEMASKINI STATUS (KEHADIRAN / UNDI / JUALAN SEMULA)
            ================================================ */

            case 'Kemaskini Status':

                $tajukKemaskini = $email_content !== '' ? $email_content : 'Kemaskini Maklumat Permohonan Bazar Ramadan MPM';
                $subject = 'KEMASKINI PERMOHONAN: ' . $tajukKemaskini . ' (' . $refNo . ')';

                $butiranKemaskini = $catatan !== ''
                    ? nl2br(htmlspecialchars($catatan, ENT_QUOTES, 'UTF-8'))
                    : 'Terdapat kemaskini terkini pada rekod permohonan Bazar Ramadan MPM anda.';

                $message = '
                    <div style="background-color: #f0fdfa; border: 1px solid #99f6e4; border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                        <p style="margin: 0 0 6px; font-weight: 700; color: #0f766e; font-size: 15px;">
                            ' . htmlspecialchars($tajukKemaskini, ENT_QUOTES, 'UTF-8') . '
                        </p>
                        <p style="margin: 0; color: #115e59; font-size: 13.5px; line-height: 1.6;">
                            ' . $butiranKemaskini . '
                        </p>
                    </div>
                    <table style="width: 100%; border-collapse: collapse; font-size: 13.5px; margin-bottom: 16px;">
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600; width: 38%;">No. Rujukan</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; font-family: monospace; font-weight: 700; color: #0f766e;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">Lokasi Bazar</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0;">' . htmlspecialchars($lokasi, ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>
                        ' . (!empty($extraDetails['no_undi']) ? '
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">No. Petak</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; font-family: monospace; font-weight: 700; color: #6d28d9;">Petak ' . htmlspecialchars((string)$extraDetails['no_undi'], ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>' : '') . '
                        ' . (!empty($extraDetails['no_resit_pelbagai']) ? '
                        <tr>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; background: #f8fafc; font-weight: 600;">No. Resit Pelbagai</td>
                            <td style="padding: 8px 10px; border: 1px solid #e2e8f0; font-family: monospace; font-weight: 700;">' . htmlspecialchars((string)$extraDetails['no_resit_pelbagai'], ENT_QUOTES, 'UTF-8') . '</td>
                        </tr>' : '') . '
                    </table>
                    <p style="font-size: 13.5px; color: #475569; margin: 0;">
                        Sila log masuk ke portal peniaga SMART BAZAR@MUAR untuk menyemak status terkini permohonan anda.
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
                    . $tajukKemaskini . "\n"
                    . "No. Rujukan: " . $refNo . "\n"
                    . "Lokasi Bazar: " . $lokasi . "\n"
                    . (!empty($extraDetails['no_undi']) ? ("No. Petak: Petak " . $extraDetails['no_undi'] . "\n") : "")
                    . (!empty($extraDetails['no_resit_pelbagai']) ? ("No. Resit Pelbagai: " . $extraDetails['no_resit_pelbagai'] . "\n") : "")
                    . "\n" . ($catatan !== '' ? $catatan : "Terdapat kemaskini terkini pada permohonan anda.") . "\n\n"
                    . "Sekian, terima kasih.\nMajlis Perbandaran Muar";

                break;


            /* ================================================
               STATUS TIDAK SAH
            ================================================ */

            default:

                return false;
        }


        /* =====================================================
           EMAIL BODY (PROFESSIONAL MPM TEMPLATE)
        ===================================================== */

        $mail->Subject = $subject;

        $mail->Body = '
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
            </head>
            <body style="margin: 0; padding: 20px; background-color: #f1f5f9; font-family: \'Segoe UI\', Arial, Helvetica, sans-serif;">
                <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <div style="background: linear-gradient(135deg, #065f46 0%, #047857 100%); padding: 26px 20px; text-align: center; color: #ffffff;">
                        <h2 style="margin: 0; font-size: 21px; font-weight: 700; letter-spacing: 0.5px;">SMART BAZAR@MUAR</h2>
                        <p style="margin: 4px 0 0; font-size: 13px; opacity: 0.95;">MAJLIS PERBANDARAN MUAR (MPM)</p>
                    </div>

                    <!-- Content -->
                    <div style="padding: 26px 22px; color: #334155; line-height: 1.6;">
                        
                        <p style="margin-top: 0; font-size: 14px;">
                            Assalamualaikum dan Salam Sejahtera <strong>' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</strong>,
                        </p>

                        ' . $message . '

                        <div style="margin-top: 25px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; line-height: 1.5;">
                            <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong><br>
                            <strong>Majlis Perbandaran Muar</strong><br>
                            <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: #4b5563; text-decoration: underline;">Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta\'zim</a><br>
                            E-mel Urus Setia: <em>' . htmlspecialchars($smtpUser, ENT_QUOTES, 'UTF-8') . '</em>
                        </div>

                    </div>

                </div>
            </body>
            </html>
        ';


        /* =====================================================
           ALT BODY
        ===================================================== */

        $mail->AltBody =
            $altMessage
            . "\n\n"
            . "Sekian, terima kasih.\n\n"
            . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
            . "Majlis Perbandaran Muar";


        /* =====================================================
           SEND & SIMPAN NOTIFIKASI DALAM SISTEM
        ===================================================== */

        $appIdNotif = !empty($extraDetails['id']) ? (int)$extraDetails['id'] : 0;
        if (in_array($status, ['Perlu Kemaskini', 'Peringatan Semakan'], true) && $appIdNotif > 0) {
            $notifPautan = 'kemaskini.php?id=' . $appIdNotif;
        }

        $emailSentOk = false;
        try {
            $mail->send();
            $emailSentOk = true;
        } catch (Exception $sendEx) {
            error_log('PHPMailer Error: ' . $sendEx->getMessage());
            $emailSentOk = false;
        }

        if (isset($conn) && ($conn instanceof mysqli) && function_exists('createPeniagaNotification')) {
            createPeniagaNotification($conn, [
                'email'          => (string)$gmail,
                'username'       => (string)($extraDetails['username'] ?? ''),
                'no_kp'          => (string)($extraDetails['no_kp'] ?? ''),
                'permohonan_id'  => $appIdNotif > 0 ? $appIdNotif : null,
                'no_rujukan'     => $refNo,
                'jenis'          => $notifJenis !== '' ? $notifJenis : 'Umum',
                'tajuk'          => $subject,
                'ringkasan'      => _extractNotifSummary($altMessage),
                'kandungan_html' => $message,
                'pautan'         => $notifPautan,
                'emel_dihantar'  => $emailSentOk ? 1 : 0,
            ]);
        }

        return $emailSentOk;
    } catch (Exception $e) {
        error_log('PHPMailer Error: ' . $e->getMessage());
        return false;
    }
}


/* =========================================================
   SEND PENGUNDIAN EMAIL (JEMPUTAN SESI PENGUNDIAN & TAKLIMAT)
========================================================= */

function sendPengundianEmail(
    $gmail,
    $nama_penuh,
    $undianData,
    $permohonanData
) {
    global $conn;
    $mail = new PHPMailer(true);

    try {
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

        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = $smtpSecure;
        if ($smtpSecure === '') {
            $mail->SMTPAutoTLS = false;
        }
        $mail->Port       = $smtpPort;

        if ($smtpSecure === '' || (defined('APP_ENV') && APP_ENV !== 'production')) {
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];
        }

        $mail->setFrom(
            $smtpUser,
            'SMART BAZAR@MUAR (MPM)'
        );

        $mail->addAddress($gmail, $nama_penuh);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        $refNo = (!empty($permohonanData['no_rujukan']) || !empty($permohonanData['id'])) ? formatNoRujukan($permohonanData) : '-';
        $lokasiBazar = $permohonanData['lokasi_bazar'] ?? 'Bazar Ramadan MPM';
        $kategoriJualan = $permohonanData['kategori_jualan'] ?? '-';
        if (!empty($permohonanData['jenis_kategori_jualan']) && $permohonanData['jenis_kategori_jualan'] !== $kategoriJualan) {
            $kategoriJualan .= ' (' . $permohonanData['jenis_kategori_jualan'] . ')';
        }

        $tahun = $undianData['tahun'] ?? date('Y');
        $tarikhUndi = !empty($undianData['tarikh_undi']) ? date('d/m/Y', strtotime($undianData['tarikh_undi'])) : '-';
        $hariUndi = !empty($undianData['tarikh_undi']) ? date('l', strtotime($undianData['tarikh_undi'])) : '';
        $hariMalay = [
            'Sunday' => 'Ahad',
            'Monday' => 'Isnin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Khamis',
            'Friday' => 'Jumaat',
            'Saturday' => 'Sabtu'
        ];
        if (isset($hariMalay[$hariUndi])) {
            $hariUndi = $hariMalay[$hariUndi];
        }

        $masaMula = !empty($undianData['masa_mula']) ? date('h:i A', strtotime($undianData['masa_mula'])) : '09:00 AM';
        $masaTamat = !empty($undianData['masa_tamat']) ? date('h:i A', strtotime($undianData['masa_tamat'])) : '12:00 PM';
        $tempatUndi = $undianData['tempat_undi'] ?? 'Dewan Jubli Intan Sultan Ibrahim, Muar';
        $catatanTambahan = trim($undianData['catatan'] ?? '');

        $subject = 'JEMPUTAN SESI PENGUNDIAN PETAK & TAKLIMAT BAZAR RAMADAN MPM ' . $tahun . ' (' . $refNo . ')';

        $message = '
            <div style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                <h3 style="margin: 0 0 8px; color: #065f46; font-size: 16px;">
                    🗳️ Jemputan Rasmi Sesi Pengundian Petak &amp; Taklimat Peniaga
                </h3>
                <p style="margin: 0; color: #047857; font-size: 14px; line-height: 1.5;">
                    Tahniah! Permohonan anda <strong>(' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . ')</strong> bagi sewaan tapak Bazar Ramadan MPM Tahun <strong>' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '</strong> telah <strong>BERJAYA DILULUSKAN</strong>.
                </p>
                <p style="margin: 8px 0 0; color: #065f46; font-size: 13.5px; line-height: 1.5;">
                    Sehubungan dengan itu, anda diwajibkan untuk hadir ke <strong>Sesi Taklimat Peniaga dan Cabutan Undi Petak</strong> seperti butiran di bawah.
                </p>
            </div>

            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 12px; color: #1e293b; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #059669; padding-bottom: 6px; display: inline-block;">
                    Maklumat Sesi Pengundian Petak &amp; Taklimat
                </h4>
                <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.8;">
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 8px 4px; color: #64748b; width: 38%; font-weight: 600;">Tarikh Sesi:</td>
                        <td style="padding: 8px 4px; color: #0f172a; font-weight: 700; font-size: 14px;">
                            ' . htmlspecialchars($tarikhUndi, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($hariUndi, ENT_QUOTES, 'UTF-8') . ')
                        </td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Masa:</td>
                        <td style="padding: 8px 4px; color: #0f172a; font-weight: 700;">
                            ' . htmlspecialchars($masaMula, ENT_QUOTES, 'UTF-8') . ' hingga ' . htmlspecialchars($masaTamat, ENT_QUOTES, 'UTF-8') . '
                        </td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Tempat / Dewan Sesi:</td>
                        <td style="padding: 8px 4px; color: #0f172a; font-weight: 700;">
                            ' . htmlspecialchars($tempatUndi, ENT_QUOTES, 'UTF-8') . '
                        </td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar Dipohon:</td>
                        <td style="padding: 8px 4px; color: #059669; font-weight: 700;">
                            ' . htmlspecialchars($lokasiBazar, ENT_QUOTES, 'UTF-8') . '
                        </td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">Kategori Jualan:</td>
                        <td style="padding: 8px 4px; color: #0f172a;">
                            ' . htmlspecialchars($kategoriJualan, ENT_QUOTES, 'UTF-8') . '
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 4px; color: #64748b; font-weight: 600;">No. Rujukan Permohonan:</td>
                        <td style="padding: 8px 4px; color: #059669; font-weight: 700;">
                            ' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '
                        </td>
                    </tr>
                </table>
            </div>

            <div style="background-color: #fffbeb; border-left: 4px solid #f59e0b; padding: 14px 16px; margin-bottom: 20px; border-radius: 0 8px 8px 0;">
                <h4 style="margin: 0 0 8px; color: #92400e; font-size: 14px;">📋 Dokumen Wajib Dibawa Semasa Hadir:</h4>
                <ol style="margin: 0; padding-left: 18px; color: #78350f; font-size: 13px; line-height: 1.6;">
                    <li>Kad Pengenalan asal (MyKad pemohon).</li>
                    <li>Salinan e-mel ini atau slip permohonan yang dicetak dari portal SMART BAZAR@MUAR.</li>
                    <li>Buku / Kad Suntikan Anti-Tifoid yang masih sah.</li>
                    <li>Sijil Kursus Pengendalian Makanan (bagi pengendali makanan).</li>
                    <li>Sijil Pendaftaran Perniagaan (SSM) yang masih aktif.</li>
                    <li>Wang bayaran permit / lesen bazar mengikut kadar yang ditetapkan (jika berkenaan).</li>
                </ol>
            </div>

            <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 16px; margin-bottom: 20px;">
                <p style="margin: 0; color: #991b1b; font-size: 12.5px; line-height: 1.5;">
                    <strong>PERINGATAN PENTING:</strong> Sila hadir 15 minit lebih awal untuk pendaftaran kehadiran. Peniaga yang gagal hadir atau tidak menghantar wakil sah dengan surat wakil kuasa boleh menyebabkan petak diundi bagi pihak anda atau permohonan dibatalkan.
                </p>
            </div>
        ';

        if ($catatanTambahan !== '') {
            $message .= '
                <div style="margin: 15px 0; padding: 12px 15px; border-left: 4px solid #3b82f6; background-color: #eff6ff; border-radius: 0 6px 6px 0;">
                    <p style="margin: 0 0 4px; font-weight: bold; color: #1e40af; font-size: 13px;">Arahan / Makluman Tambahan Staf MPM:</p>
                    <p style="margin: 0; color: #1e3a8a; font-size: 13px; line-height: 1.5;">' . nl2br(htmlspecialchars($catatanTambahan, ENT_QUOTES, 'UTF-8')) . '</p>
                </div>
            ';
        }

        $mail->Subject = $subject;

        $mail->Body = '
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
            </head>
            <body style="margin: 0; padding: 20px; background-color: #f1f5f9; font-family: \'Segoe UI\', Arial, Helvetica, sans-serif;">
                <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <div style="background: linear-gradient(135deg, #065f46 0%, #047857 100%); padding: 26px 20px; text-align: center; color: #ffffff;">
                        <h2 style="margin: 0; font-size: 21px; font-weight: 700; letter-spacing: 0.5px;">SMART BAZAR@MUAR</h2>
                        <p style="margin: 4px 0 0; font-size: 13px; opacity: 0.95;">MAJLIS PERBANDARAN MUAR (MPM)</p>
                    </div>

                    <!-- Content -->
                    <div style="padding: 26px 22px; color: #334155; line-height: 1.6;">
                        
                        <p style="margin-top: 0; font-size: 14px;">
                            Assalamualaikum dan Salam Sejahtera <strong>' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</strong>,
                        </p>

                        ' . $message . '

                        <div style="margin-top: 25px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; line-height: 1.5;">
                            <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong><br>
                            <strong>Majlis Perbandaran Muar</strong><br>
                            <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: #4b5563; text-decoration: underline;">Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta\'zim</a><br>
                            E-mel Urus Setia: <em>' . htmlspecialchars($smtpUser, ENT_QUOTES, 'UTF-8') . '</em>
                        </div>

                    </div>

                </div>
            </body>
            </html>
        ';

        $mail->AltBody = "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
            . "JEMPUTAN SESI PENGUNDIAN PETAK & TAKLIMAT PENIAGA BAZAR RAMADAN MPM " . $tahun . "\n\n"
            . "Tahniah! Permohonan anda (" . $refNo . ") bagi lokasi " . $lokasiBazar . " telah DILULUSKAN.\n\n"
            . "Butiran Sesi Pengundian Petak:\n"
            . "- Tarikh: " . $tarikhUndi . " (" . $hariUndi . ")\n"
            . "- Masa: " . $masaMula . " - " . $masaTamat . "\n"
            . "- Tempat: " . $tempatUndi . "\n"
            . "- Lokasi Bazar: " . $lokasiBazar . "\n\n"
            . "Dokumen Wajib Dibawa:\n"
            . "1. Kad Pengenalan asal (MyKad)\n"
            . "2. Salinan e-mel ini / slip permohonan\n"
            . "3. Buku suntikan tifoid & sijil SSM yang sah\n\n"
            . ($catatanTambahan !== '' ? ("Nota Tambahan:\n" . $catatanTambahan . "\n\n") : "")
            . "Sekian, terima kasih.\n\n"
            . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
            . "Majlis Perbandaran Muar\n"
            . "Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta'zim\n"
            . "Lokasi Google Maps: https://maps.app.goo.gl/LKwyMUFgF84gsLAr7\n"
            . "E-mel: " . $smtpUser;

        $emailSentOk = false;
        try {
            $mail->send();
            $emailSentOk = true;
        } catch (Exception $sendEx) {
            error_log('PHPMailer sendPengundianEmail Error: ' . $sendEx->getMessage());
            $emailSentOk = false;
        }

        if (isset($conn) && ($conn instanceof mysqli) && function_exists('createPeniagaNotification')) {
            $appIdUndi = !empty($permohonanData['id']) ? (int)$permohonanData['id'] : 0;
            createPeniagaNotification($conn, [
                'email'          => (string)$gmail,
                'username'       => (string)($permohonanData['username'] ?? ''),
                'no_kp'          => (string)($permohonanData['no_kp'] ?? ''),
                'permohonan_id'  => $appIdUndi > 0 ? $appIdUndi : null,
                'no_rujukan'     => $refNo !== '-' ? $refNo : '',
                'jenis'          => 'Pengundian',
                'tajuk'          => $subject,
                'ringkasan'      => _extractNotifSummary($mail->AltBody),
                'kandungan_html' => $message,
                'pautan'         => 'sejarah.php',
                'emel_dihantar'  => $emailSentOk ? 1 : 0,
            ]);
        }

        return $emailSentOk;
    } catch (Exception $e) {
        error_log('PHPMailer sendPengundianEmail Error: ' . $e->getMessage());
        return false;
    }
}


/* =========================================================
   SEND PERINGATAN SEMAKAN EMAIL KEPADA SEMUA PEMOHON PETAK
========================================================= */

function sendPeringatanSemakanEmail(
    $gmail,
    $nama_penuh,
    $permohonanData = []
) {
    global $conn;
    $mail = new PHPMailer(true);

    try {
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

        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = $smtpSecure;
        if ($smtpSecure === '') {
            $mail->SMTPAutoTLS = false;
        }
        $mail->Port       = $smtpPort;

        if ($smtpSecure === '' || (defined('APP_ENV') && APP_ENV !== 'production')) {
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];
        }

        $mail->setFrom(
            $smtpUser,
            'SMART BAZAR@MUAR (MPM)'
        );

        $mail->addAddress($gmail, $nama_penuh);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        $refNo = formatNoRujukan($permohonanData);
        $lokasiBazar = $permohonanData['lokasi_bazar'] ?? 'Bazar Ramadan MPM';
        $kategoriJualan = $permohonanData['kategori_jualan'] ?? '-';
        if (!empty($permohonanData['jenis_kategori_jualan']) && $permohonanData['jenis_kategori_jualan'] !== $kategoriJualan) {
            $kategoriJualan .= ' (' . $permohonanData['jenis_kategori_jualan'] . ')';
        }
        $pilihanPetak = $permohonanData['pilihan_petak'] ?? '1 Petak';
        $tahun = $permohonanData['tahun_bazar'] ?? date('Y');
        $statusSemasa = $permohonanData['status'] ?? 'Menunggu Semakan';
        $catatanTambahan = trim($permohonanData['catatan_tambahan'] ?? '');

        $appUrl = getAppUrl();
        $appId = (int)($permohonanData['id'] ?? 0);
        $linkKemaskini = $appUrl . "/login_peniaga.php";
        if ($appId > 0) {
            $linkKemaskini = $appUrl . "/peniaga/kemaskini.php?id=" . $appId;
        }

        $subject = 'PERINGATAN: Sila Semak Semula Permohonan Bazar Ramadan MPM (' . $refNo . ') - Permohonan Boleh Dikemas Kini';

        $message = '
            <div style="background-color: #fefce8; border: 1.5px solid #fef08a; border-radius: 8px; padding: 18px 20px; margin-bottom: 20px;">
                <h3 style="margin: 0 0 8px; color: #854d0e; font-size: 16px;">
                    📢 Peringatan Semakan Permohonan Petak Bazar Ramadan ' . htmlspecialchars($tahun, ENT_QUOTES, 'UTF-8') . '
                </h3>
                <p style="margin: 0; color: #a16207; font-size: 13.5px; line-height: 1.6;">
                    Pihak Majlis Perbandaran Muar (MPM) ingin memberi peringatan mesra kepada semua pemohon petak Bazar Ramadan agar membuat <strong>semakan semula ke atas butiran permohonan dan dokumen</strong> yang telah dimuat naik ke dalam sistem.
                </p>
            </div>

            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 10px; color: #1e293b; font-size: 14px; text-transform: uppercase; border-bottom: 2px solid #0d9488; padding-bottom: 6px; display: inline-block;">
                    Maklumat Permohonan Anda
                </h4>
                <table style="width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.7;">
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 6px 4px; color: #64748b; width: 40%; font-weight: 600;">No. Permohonan:</td>
                        <td style="padding: 6px 4px; color: #0f172a; font-weight: 700;">' . htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Nama Pemohon:</td>
                        <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Lokasi Bazar:</td>
                        <td style="padding: 6px 4px; color: #0f172a; font-weight: 600;">' . htmlspecialchars($lokasiBazar, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Jenis Petak / Kategori:</td>
                        <td style="padding: 6px 4px; color: #0f172a;">' . htmlspecialchars($pilihanPetak, ENT_QUOTES, 'UTF-8') . ' &bull; ' . htmlspecialchars($kategoriJualan, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 4px; color: #64748b; font-weight: 600;">Status Terkini:</td>
                        <td style="padding: 6px 4px;"><span style="display: inline-block; background-color: #0284c7; color: #ffffff; padding: 2px 10px; border-radius: 10px; font-weight: bold; font-size: 11px;">' . htmlspecialchars(strtoupper($statusSemasa), ENT_QUOTES, 'UTF-8') . '</span></td>
                    </tr>
                </table>
            </div>

            <!-- KOTAK MAKLUMAN BOLEH DIKEMAS KINI -->
            <div style="background-color: #ecfdf5; border-left: 4px solid #10b981; padding: 16px 18px; margin-bottom: 22px; border-radius: 0 8px 8px 0;">
                <h4 style="margin: 0 0 8px; color: #065f46; font-size: 14.5px;">
                    ✏️ Permohonan Tersebut Boleh Dikemas Kini:
                </h4>
                <p style="margin: 0 0 12px; color: #166534; font-size: 13px; line-height: 1.6;">
                    Sekiranya anda mendapati maklumat tidak tepat atau dokumen yang telah dimuat naik kabur / tidak lengkap, anda <strong>boleh mengemas kini permohonan tersebut secara terus</strong> melalui portal SMART BAZAR@MUAR sekarang.
                </p>
                <div style="text-align: center; margin: 15px 0 6px;">
                    <table role="presentation" cellspacing="0" cellpadding="0" border="0" align="center" style="margin: 0 auto;">
                        <tr>
                            <td align="center" bgcolor="#059669" style="border-radius: 8px; background-color: #059669;">
                                <a href="' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 11px 26px; font-family: \'Segoe UI\', Arial, Helvetica, sans-serif; font-size: 13.5px; font-weight: bold; color: #ffffff; text-decoration: none; border-radius: 8px; border: 1px solid #047857;">
                                    &#128269; Semak &amp; Kemas Kini Permohonan Sekarang
                                </a>
                            </td>
                        </tr>
                    </table>
                    <p style="margin: 10px 0 0; font-size: 11.5px; color: #475569; word-break: break-all;">
                        Jika butang di atas tidak berfungsi, sila klik pautan ini: <a href="' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="color: #047857; text-decoration: underline;">' . htmlspecialchars($linkKemaskini, ENT_QUOTES, 'UTF-8') . '</a>
                    </p>
                </div>
            </div>

            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px;">
                <h5 style="margin: 0 0 8px; color: #334155; font-size: 13px;">📋 Senarai Semak Dokumen Pemohon:</h5>
                <ul style="margin: 0; padding-left: 18px; font-size: 12.5px; color: #475569; line-height: 1.6;">
                    <li>Salinan Kad Pengenalan (MyKad) pemohon yang jelas (depan &amp; belakang).</li>
                    <li>Buku / Kad Suntikan Anti-Tifoid yang masih sah laku bagi musim ini.</li>
                    <li>Sijil Kursus Pengendalian Makanan yang diiktiraf Kementerian Kesihatan Malaysia (KKM).</li>
                    <li>Sijil Pendaftaran Perniagaan (SSM) yang masih aktif (jika berkaitan).</li>
                </ul>
            </div>
        ';

        if ($catatanTambahan !== '') {
            $message .= '
                <div style="margin: 15px 0; padding: 12px 15px; border-left: 4px solid #f59e0b; background-color: #fffdf5; border-radius: 0 6px 6px 0;">
                    <p style="margin: 0 0 4px; font-weight: bold; color: #92400e; font-size: 13px;">Nota Tambahan Pentadbir MPM:</p>
                    <p style="margin: 0; color: #78350f; font-size: 13px; line-height: 1.5;">' . nl2br(htmlspecialchars($catatanTambahan, ENT_QUOTES, 'UTF-8')) . '</p>
                </div>
            ';
        }

        $mail->Subject = $subject;

        $mail->Body = '
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
            </head>
            <body style="margin: 0; padding: 20px; background-color: #f1f5f9; font-family: \'Segoe UI\', Arial, Helvetica, sans-serif;">
                <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <div style="background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%); padding: 26px 20px; text-align: center; color: #ffffff;">
                        <h2 style="margin: 0; font-size: 21px; font-weight: 700; letter-spacing: 0.5px;">SMART BAZAR@MUAR</h2>
                        <p style="margin: 4px 0 0; font-size: 13px; opacity: 0.95;">MAJLIS PERBANDARAN MUAR (MPM)</p>
                    </div>

                    <!-- Content -->
                    <div style="padding: 26px 22px; color: #334155; line-height: 1.6;">
                        
                        <p style="margin-top: 0; font-size: 14px;">
                            Assalamualaikum dan Salam Sejahtera <strong>' . htmlspecialchars($nama_penuh, ENT_QUOTES, 'UTF-8') . '</strong>,
                        </p>

                        ' . $message . '

                        <div style="margin-top: 25px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; line-height: 1.5;">
                            <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong><br>
                            <strong>Majlis Perbandaran Muar</strong><br>
                            <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: #4b5563; text-decoration: underline;">Majlis Perbandaran Muar, Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta\'zim</a><br>
                            E-mel Urus Setia: <em>' . htmlspecialchars($smtpUser, ENT_QUOTES, 'UTF-8') . '</em>
                        </div>

                    </div>

                </div>
            </body>
            </html>
        ';

        $mail->AltBody = "Assalamualaikum dan Salam Sejahtera " . $nama_penuh . ",\n\n"
            . "PERINGATAN SEMAKAN PERMOHONAN BAZAR RAMADAN MPM TAHUN " . $tahun . "\n\n"
            . "Pihak Majlis Perbandaran Muar ingin mengingatkan anda agar membuat semakan semula permohonan anda (" . $refNo . ").\n\n"
            . "Sekiranya terdapat sebarang pembetulan atau dokumen sokongan yang perlu dimuat naik semula, PERMOHONAN TERSEBUT BOLEH DIKEMAS KINI secara terus melalui portal peniaga SMART BAZAR@MUAR.\n\n"
            . "Pautan Semak & Kemas Kini: " . $linkKemaskini . "\n\n"
            . ($catatanTambahan !== '' ? ("Nota Tambahan:\n" . $catatanTambahan . "\n\n") : "")
            . "Sekian, terima kasih.\n\n"
            . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
            . "Majlis Perbandaran Muar\n"
            . "Jalan Pintasan Muar, 84000 Muar, Johor Darul Ta'zim\n"
            . "E-mel: " . $smtpUser;

        $emailSentOk = false;
        try {
            $mail->send();
            $emailSentOk = true;
        } catch (Exception $sendEx) {
            error_log('PHPMailer sendPeringatanSemakanEmail Error: ' . $sendEx->getMessage());
            $emailSentOk = false;
        }

        if (isset($conn) && ($conn instanceof mysqli) && function_exists('createPeniagaNotification')) {
            createPeniagaNotification($conn, [
                'email'          => (string)$gmail,
                'username'       => (string)($permohonanData['username'] ?? ''),
                'no_kp'          => (string)($permohonanData['no_kp'] ?? ''),
                'permohonan_id'  => $appId > 0 ? $appId : null,
                'no_rujukan'     => $refNo,
                'jenis'          => 'Peringatan Semakan',
                'tajuk'          => $subject,
                'ringkasan'      => _extractNotifSummary($mail->AltBody),
                'kandungan_html' => $message,
                'pautan'         => $appId > 0 ? ('kemaskini.php?id=' . $appId) : 'sejarah.php',
                'emel_dihantar'  => $emailSentOk ? 1 : 0,
            ]);
        }

        return $emailSentOk;
    } catch (Exception $e) {
        error_log('PHPMailer sendPeringatanSemakanEmail Error: ' . $e->getMessage());
        return false;
    }
}
