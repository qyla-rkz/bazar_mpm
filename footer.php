<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        footer {
            background: #263746;
            color: #ffffff;
            padding: 50px 6%;
        }

        .footer-container {
            max-width: 1200px;
            margin: 0 auto 0 -10x;
            display: flex;
            justify-content: space-between;

            gap: 46px;
            flex-wrap: wrap;
        }


        /* =========================
   FOOTER COLUMNS
========================= */

        .footer-column {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        /* Logo + MPM information */
        .footer-main {
            display: flex;
            align-items: flex-start;
            gap: 25px;
        }

        /* Main MPM logo */
        .footer-logo {
            width: 170px;
            height: 170px;
            margin-top: -20px;
            object-fit: contain;
        }

        /* Title + address */
        .footer-info {
            padding-top: 5px;
        }

        .footer-title {
            color: #ffffff;
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .footer-text {
            color: #e8edf0;
            font-size: 14px;
            line-height: 1.8;
        }

        /* ISO logos below */
        .iso-logos {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .iso-logos img {
            height: 75px;
            width: auto;
            object-fit: contain;
        }


        .social-icons {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .social-icons a {
            color: #ffffff;
            font-size: 20px;
            text-decoration: none;

            width: 38px;
            height: 38px;

            display: flex;
            align-items: center;
            justify-content: center;

            border: 1px solid #6f7c84;
            border-radius: 50%;

            transition: 0.3s;
        }

        .social-icons a:hover {
            background: #ffffff;
            color: #263746;
        }

        /* =========================
   COPYRIGHT
========================= */

        .copyright {
            max-width: 1200px;
            margin: 35px auto 0;

            padding-top: 20px;

            border-top: 1px solid #40505d;

            color: #aeb8be;
            font-size: 12px;

            text-align: center;
        }


        /* =========================
   RESPONSIVE
========================= */

        @media (max-width: 900px) {

            footer {
                padding: 45px 5%;
            }

            .footer-container {
                justify-content: flex-start;
                gap: 35px;
            }

            .footer-column {
                min-width: 220px;
            }

        }


        @media (max-width: 600px) {

            footer {
                padding: 35px 20px 22px;
            }

            .footer-container {
                width: 100%;
                margin: 0;
                display: flex;
                flex-direction: column;
                gap: 30px;
                box-sizing: border-box;
            }

            .footer-column {
                width: 100%;
                min-width: 0;
                gap: 14px;
                box-sizing: border-box;
            }

            .footer-main {
                display: flex;
                align-items: center;
                gap: 15px;
                width: 100%;
            }

            .footer-logo {
                width: 90px;
                height: 90px;
                margin-top: 0;
                flex-shrink: 0;
            }

            .footer-info {
                padding-top: 0;
                min-width: 0;
            }

            .footer-title {
                font-size: 15px;
                line-height: 1.4;
                margin-bottom: 5px;
            }

            .footer-text {
                font-size: 13px;
                line-height: 1.7;
                overflow-wrap: anywhere;
            }

            .iso-logos {
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .iso-logos img {
                height: 52px;
                width: auto;
                max-width: 48%;
                object-fit: contain;
            }

            .footer-text a {
                overflow-wrap: anywhere;
                word-break: break-word;
            }

            .social-icons {
                display: flex;
                align-items: center;
                gap: 10px;
                flex-wrap: nowrap;
            }

            .social-icons a {
                width: 36px;
                height: 36px;
                flex-shrink: 0;
                font-size: 17px;
            }

            .copyright {
                width: 100%;
                margin: 28px auto 0;
                padding-top: 15px;
                font-size: 10px;
                line-height: 1.6;
                box-sizing: border-box;
            }

        }


        @media (max-width: 480px) {

            footer {
                padding: 30px 16px 18px;
            }

            .footer-main {
                gap: 12px;
            }

            .footer-logo {
                width: 78px;
                height: 78px;
            }

            .footer-title {
                font-size: 14px;
            }

            .footer-text {
                font-size: 12px;
                line-height: 1.65;
            }

            .iso-logos {
                gap: 8px;
            }

            .iso-logos img {
                height: 45px;
            }

            .footer-container {
                gap: 26px;
            }

            .social-icons {
                gap: 8px;
            }

            .social-icons a {
                width: 34px;
                height: 34px;
                font-size: 16px;
            }

            .copyright {
                font-size: 9px;
                margin-top: 24px;
                padding-top: 13px;
            }

        }


        @media (max-width: 360px) {

            footer {
                padding: 27px 13px 16px;
            }

            .footer-main {
                gap: 10px;
            }

            .footer-logo {
                width: 68px;
                height: 68px;
            }

            .footer-title {
                font-size: 13px;
            }

            .footer-text {
                font-size: 11px;
                line-height: 1.6;
            }

            .iso-logos {
                gap: 6px;
            }

            .iso-logos img {
                height: 40px;
            }

            .social-icons {
                gap: 7px;
            }

            .social-icons a {
                width: 32px;
                height: 32px;
                font-size: 15px;
            }

            .copyright {
                font-size: 8px;
                line-height: 1.5;
            }

        }
    </style>
    <footer>
        <div class="footer-container">

            <div class="footer-column">

                <?php $footerBaseUrl = function_exists('getAppBasePath') ? getAppBasePath() : ''; ?>
                <div class="footer-main">
                    <img src="<?= htmlspecialchars($footerBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/images/logo.png"
                        alt="Majlis Perbandaran Muar"
                        class="footer-logo">

                    <div class="footer-info">
                        <div class="footer-title">
                            <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: inherit; text-decoration: none;" title="Buka Google Maps">Majlis Perbandaran Muar</a>
                        </div>
                        <div class="footer-text">
                            <a href="https://maps.app.goo.gl/LKwyMUFgF84gsLAr7" target="_blank" style="color: inherit; text-decoration: none;" title="Buka Google Maps">
                                Jalan Pintasan Muar,<br>84000 Muar,<br>Johor Darul Ta'zim
                            </a>
                        </div>
                    </div>
                </div>

                <div class="iso-logos"><img src="<?= htmlspecialchars($footerBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/images/ISO.png" alt="ISO"><img src="<?= htmlspecialchars($footerBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/images/ISO1.png" alt="ISO 1"></div>
            </div>

            <div class="footer-column">
                <div class="footer-title">Waktu Operasi </div>
                <div class="footer-text">Isnin – Khamis<br>8.00 pagi – 5.00 petang<br><br>Jumaat<br>8.00 pagi – 12.15 tengah hari<br>2.45 petang – 5.00 petang </div>
            </div>

            <div class="footer-column">
                <div class="footer-title">Hubungi Kami </div>
                <div class="footer-text">
                    Hotline: 06-9597100<br>
                    Email:
                    <?php $footerEmail = $_ENV['SMTP_USER'] ?? (getenv('SMTP_USER') ?: 'smartbazar.mpmuar@gmail.com'); ?>
                    <a href="mailto:<?= htmlspecialchars($footerEmail, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($footerEmail, ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </div>
            </div>

            <div class="footer-column">
                <div class="footer-title">Ikuti Kami </div>
                <div class="footer-text">Ikuti media sosial rasmi kami<br>untuk mendapatkan maklumat terkini. </div>
                <div class="social-icons"><a href="https://www.facebook.com/mpmuar"
                        target="_blank"
                        aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a><a href="https://www.instagram.com/mpmuar_official"
                        target="_blank"
                        aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a><a href="https://www.youtube.com/@majlisperbandaranmuar1278"
                        target="_blank"
                        aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a><a href="https://www.tiktok.com/@mpmuar_official"
                        target="_blank"
                        aria-label="TikTok"><i class="fa-brands fa-tiktok"></i></a></div>
            </div>
        </div>
        <div class="copyright">Hak Cipta Terpelihara © <?php echo date("Y"); ?> SMART BAZAR@MUAR - Majlis Perbandaran Muar</div>
    </footer>
</head>

</html>