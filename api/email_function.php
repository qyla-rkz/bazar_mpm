<?php

require __DIR__ . "/../vendor/autoload.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


/* =========================================================
   SEND PERMOHONAN EMAIL
========================================================= */

function sendPermohonanEmail(
    $gmail,
    $nama_penuh,
    $status = 'Dihantar',
    $catatan = '',
    $email_content = ''
) {
    $mail = new PHPMailer(true);

    try {

        /* =====================================================
           SMTP
        ===================================================== */

        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'mpmbazarramadan@gmail.com';
        $mail->Password   = 'sxso wvnu sadh nvqg';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;


        /* =====================================================
           SENDER / RECEIVER
        ===================================================== */

        $mail->setFrom(
            'mpmbazarramadan@gmail.com',
            'Majlis Perbandaran Muar'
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


        /* =====================================================
           STATUS CONTENT
        ===================================================== */

        switch ($status) {

            /* ================================================
               DILULUSKAN
            ================================================ */

            case 'Diluluskan':

                $subject = 'Permohonan Bazar Ramadan Diluluskan';

                $message = '
        <p>
            Sukacita dimaklumkan bahawa
            <strong>Permohonan Bazar Ramadan anda telah diluluskan</strong>
            oleh pihak Majlis Perbandaran Muar.
        </p>
    ';

                /* =================================================
       MAKLUMAN / EMAIL CONTENT DARIPADA ADMIN
    ================================================= */

                if ($email_content !== '') {

                    $message .= '
            <p>
                <strong>Makluman:</strong>
            </p>

            <div style="
                margin: 15px 0;
                padding: 12px 15px;
                border: 1px solid #ccc;
                border-radius: 4px;
                background-color: #f8f8f8;
            ">
                ' .
                        nl2br(
                            htmlspecialchars(
                                $email_content,
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        )
                        . '
            </div>
        ';
                }

                $message .= '
        <p>
            Sila pastikan e-mel anda sentiasa aktif bagi menerima
            sebarang makluman daripada pihak Majlis Perbandaran Muar.
        </p>
    ';


                /* =================================================
       PLAIN TEXT EMAIL
    ================================================= */

                $altMessage =
                    "Sukacita dimaklumkan bahawa Permohonan Bazar Ramadan anda "
                    . "telah diluluskan oleh pihak Majlis Perbandaran Muar.";

                if ($email_content !== '') {

                    $altMessage .=
                        "\n\nMakluman:\n"
                        . $email_content;
                }

                $altMessage .=
                    "\n\nSila pastikan e-mel anda sentiasa aktif bagi menerima "
                    . "sebarang makluman daripada pihak Majlis Perbandaran Muar.";

                break;

            /* ================================================
               DITOLAK
            ================================================ */

            case 'Ditolak':

                $subject = 'Permohonan Bazar Ramadan Tidak Diluluskan';

                $message = '
                    <p>
                        Dimaklumkan bahawa
                        <strong>Permohonan Bazar Ramadan anda tidak diluluskan</strong>
                        oleh pihak Majlis Perbandaran Muar.
                    </p>
                ';

                if ($catatan !== '') {

                    $message .= '
                        <p>
                            <strong>Sebab permohonan tidak diluluskan:</strong>
                        </p>

                        <div style="
                            margin: 15px 0;
                            padding: 12px 15px;
                            border: 1px solid #ccc;
                            border-radius: 4px;
                            background-color: #f8f8f8;
                        ">
                            ' .
                        nl2br(
                            htmlspecialchars(
                                $catatan,
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        )
                        . '
                        </div>
                    ';
                }

                $altMessage =
                    "Dimaklumkan bahawa Permohonan Bazar Ramadan anda "
                    . "tidak diluluskan oleh pihak Majlis Perbandaran Muar.";

                if ($catatan !== '') {

                    $altMessage .=
                        "\n\nSebab permohonan tidak diluluskan:\n"
                        . $catatan;
                }

                break;


            /* ================================================
               PERLU DIKEMASKINI
            ================================================ */

            case 'Perlu Kemaskini':
                $subject = 'Permohonan Bazar Ramadan Perlu Dikemaskini';

                $message = '
                    <p>
                        Dimaklumkan bahawa
                        <strong>Permohonan Bazar Ramadan anda memerlukan kemas kini.</strong>
                    </p>

                    <p>
                        Sila buat pembetulan terhadap perkara berikut:
                    </p>
                ';

                if ($catatan !== '') {

                    $message .= '
                        <div style="
                            margin: 15px 0;
                            padding: 12px 15px;
                            border: 1px solid #ccc;
                            border-radius: 4px;
                            background-color: #f8f8f8;
                        ">
                            ' .
                        nl2br(
                            htmlspecialchars(
                                $catatan,
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        )
                        . '
                        </div>
                    ';
                }

                $message .= '
                    <p>
                        Sila kemas kini maklumat atau dokumen yang berkaitan
                        dan hantar semula permohonan anda.
                    </p>
                ';

                $altMessage =
                    "Dimaklumkan bahawa Permohonan Bazar Ramadan anda "
                    . "memerlukan kemas kini.\n\n"
                    . "Sila buat pembetulan terhadap perkara berikut:";

                if ($catatan !== '') {

                    $altMessage .=
                        "\n\n"
                        . $catatan;
                }

                $altMessage .=
                    "\n\nSila kemas kini maklumat atau dokumen yang berkaitan "
                    . "dan hantar semula permohonan anda.";

                break;

            /* ================================================
               PENGESAHAN PERMOHONAN DIHANTAR
            ================================================ */

            case 'Dihantar':
            case 'Permohonan Dihantar':
                $subject = 'Pengesahan Permohonan Bazar Ramadan';

                $message = '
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
                        <strong>Yang benar,</strong><br>
                        <strong><em>Majlis Perbandaran Muar</em></strong>
                    </p>
                ';

                $altMessage =
                    "Assalamualaikum dan Salam Sejahtera,\n\n"
                    . "Permohonan Bazar Ramadan anda telah berjaya dihantar "
                    . "dan dokumen yang diperlukan telah berjaya diterima.\n\n"
                    . "Sebarang makluman atau kemas kini berkaitan permohonan "
                    . "akan dimaklumkan melalui e-mel.\n\n"
                    . "Sila pastikan e-mel anda sentiasa aktif.\n\n"
                    . "Sekian, terima kasih.\n\n"
                    . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n\n"
                    . "Yang benar,\n"
                    . "Majlis Perbandaran Muar";

                break;


            /* ================================================
               STATUS TIDAK SAH
            ================================================ */

            default:

                return false;
        }


        /* =====================================================
           EMAIL BODY
        ===================================================== */

        $mail->Subject = $subject;

        $mail->Body = '
            <div style="
                font-family: Arial, sans-serif;
                line-height: 1.6;
                color: #333;
            ">

                <p>Assalamualaikum dan Salam Sejahtera,</p>

                ' . $message . '

                <p>
                    Sekian, terima kasih.
                </p>

                <p>
                    <strong>"CEKAP, AMANAH, DINAMIK, MAKMUR"</strong>
                </p>

                <p>
                    <strong>Yang benar,</strong><br>
                    <strong><em>Majlis Perbandaran Muar</em></strong>
                </p>

            </div>
        ';


        /* =====================================================
           ALT BODY
        ===================================================== */

        $mail->AltBody =
            "Assalamualaikum dan Salam Sejahtera,\n\n"
            . $altMessage
            . "\n\n"
            . "Sekian, terima kasih.\n\n"
            . "\"CEKAP, AMANAH, DINAMIK, MAKMUR\"\n"
            . "Yang benar,\n"
            . "Majlis Perbandaran Muar";


        /* =====================================================
           SEND
        ===================================================== */

        $mail->send();

        return true;
    } catch (Exception $e) {

        return false;
    }
}
