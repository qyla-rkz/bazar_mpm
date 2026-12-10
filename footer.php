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
                        aria-label="Facebook"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 320 512" aria-hidden="true"><path d="M80 299.3V512H196V299.3h86.5l18-97.8H196V166.9c0-51.7 20.3-71.5 72.7-71.5c16.3 0 29.4 .4 37 1.2V7.9C291.4 4 256.4 0 236.2 0C129.3 0 80 50.5 80 159.4v42.1H14v97.8H80z"/></svg></a><a href="https://www.instagram.com/mpmuar_official"
                        target="_blank"
                        aria-label="Instagram"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 448 512" aria-hidden="true"><path d="M224.1 141c-63.6 0-114.9 51.3-114.9 114.9s51.3 114.9 114.9 114.9S339 319.5 339 255.9 287.7 141 224.1 141zm0 189.6c-41.1 0-74.7-33.5-74.7-74.7s33.5-74.7 74.7-74.7 74.7 33.5 74.7 74.7-33.6 74.7-74.7 74.7zm146.4-194.3c0 14.9-12 26.8-26.8 26.8-14.9 0-26.8-12-26.8-26.8s12-26.8 26.8-26.8 26.8 12 26.8 26.8zm76.1 27.2c-1.7-35.9-9.9-67.7-36.2-93.9-26.2-26.2-58-34.4-93.9-36.2-37-2.1-147.9-2.1-184.9 0-35.8 1.7-67.6 9.9-93.9 36.1s-34.4 58-36.2 93.9c-2.1 37-2.1 147.9 0 184.9 1.7 35.9 9.9 67.7 36.2 93.9s58 34.4 93.9 36.2c37 2.1 147.9 2.1 184.9 0 35.9-1.7 67.7-9.9 93.9-36.2 26.2-26.2 34.4-58 36.2-93.9 2.1-37 2.1-147.8 0-184.8zM398.8 388c-7.8 19.6-22.9 34.7-42.6 42.6-29.5 11.7-99.5 9-132.1 9s-102.7 2.6-132.1-9c-19.6-7.8-34.7-22.9-42.6-42.6-11.7-29.5-9-99.5-9-132.1s-2.6-102.7 9-132.1c7.8-19.6 22.9-34.7 42.6-42.6 29.5-11.7 99.5-9 132.1-9s102.7-2.6 132.1 9c19.6 7.8 34.7 22.9 42.6 42.6 11.7 29.5 9 99.5 9 132.1s2.7 102.7-9 132.1z"/></svg></a><a href="https://www.youtube.com/@majlisperbandaranmuar1278"
                        target="_blank"
                        aria-label="YouTube"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 576 512" aria-hidden="true"><path d="M549.7 124.1c-6.3-23.7-24.8-42.3-48.3-48.6C458.8 64 288 64 288 64S117.2 64 74.6 75.5c-23.5 6.3-42 24.9-48.3 48.6-11.4 42.9-11.4 132.3-11.4 132.3s0 89.4 11.4 132.3c6.3 23.7 24.8 41.5 48.3 47.8C117.2 448 288 448 288 448s170.8 0 213.4-11.5c23.5-6.3 42-24.2 48.3-47.8 11.4-42.9 11.4-132.3 11.4-132.3s0-89.4-11.4-132.3zm-317.5 213.5V175.2l142.7 81.2-142.7 81.2z"/></svg></a><a href="https://www.tiktok.com/@mpmuar_official"
                        target="_blank"
                        aria-label="TikTok"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 448 512" aria-hidden="true"><path d="M448 209.9a210.1 210.1 0 0 1 -122.8-39.3V349.4A162.6 162.6 0 1 1 185 188.3V278.2a74.6 74.6 0 1 0 52.2 71.2V0l88 0a121.2 121.2 0 0 0 1.9 22.2h0A122.2 122.2 0 0 0 381 102.4a121.4 121.4 0 0 0 67 20.1z"/></svg></a></div>
            </div>
        </div>
        <div class="copyright">Hak Cipta Terpelihara © <?php echo date("Y"); ?> SMART BAZAR@MUAR - Majlis Perbandaran Muar</div>
    </footer>
</head>

</html>