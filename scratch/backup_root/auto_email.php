<?php

require __DIR__ . "/vendor/autoload.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendPermohonanEmail($gmail, $nama_penuh)
{
    $mail = new PHPMailer(true);

    try {

        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'mpmbazarramadan@gmail.com';
        $mail->Password   = 'sxso wvnu sadh nvqg';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom(
            'mpmbazarramadan@gmail.com',
            'Majlis Perbandaran Muar'
        );

        $mail->addAddress($gmail, $nama_penuh);

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        $mail->Subject = 'Pengesahan Permohonan Bazar Ramadan';

        $mail->Body = '
        <div style="
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
        ">

            <p>Assalamualaikum dan Salam Sejahtera,</p>

            <p>
                Permohonan Bazar Ramadan anda telah berjaya dihantar
                dan dokumen yang diperlukan telah berjaya diterima.
            </p>

            <p>
                Sebarang makluman atau kemas kini berkaitan permohonan
                akan dimaklumkan melalui e-mel.
            </p>

            <p>
                Sila pastikan e-mel anda sentiasa aktif.
            </p>

            <p>
                Sekian, terima kasih.
            </p>

            <p>
                <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong><br>
                 <strong> Yang benar, </strong><br>
                 <strong><em>Majlis Perbandaran Muar</em> </strong>
            </p>
        </div>
        ';

        $mail->AltBody =
            "Assalamualaikum dan Salam Sejahtera,\n\n"
            . "Permohonan Bazar Ramadan anda telah berjaya dihantar "
            . "dan dokumen yang diperlukan telah berjaya diterima.\n\n"
            . "Sebarang makluman atau kemas kini berkaitan permohonan "
            . "akan dimaklumkan melalui e-mel.\n\n"
            . "Sila pastikan e-mel anda sentiasa aktif.\n\n"
            . "Sekian, terima kasih.\n\n"
            . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
            . "Saya Yang Menjalankan Amanah\n\n"
            . "Yang benar,\n"
            . "Majlis Perbandaran Muar";

        $mail->send();

        return true;
    } catch (Exception $e) {

        return false;
    }
}
