<?php

require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   IF ALREADY LOGIN
========================================================= */

if (isset($_SESSION['user_id'])) {
    header('Location: a.dashboard.php');
    exit;
}

/* =========================================================
   VARIABLES
========================================================= */

$error = '';
$id_staf = '';

/* =========================================================
   LOGIN
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id_staf = trim($_POST['id_staf'] ?? '');
    $kata_laluan = $_POST['kata_laluan'] ?? '';

    /* =====================================================
       CHECK EMPTY
    ===================================================== */

    if ($id_staf === '' || $kata_laluan === '') {

        $error = 'Sila masukkan ID Staf dan kata laluan.';
    } else {

        /* =================================================
           GET USER ACCOUNT
        ================================================= */

        $sql = "
            SELECT
                id_pengguna,
                id_staf,
                nama,
                jawatan,
                no_telefon,
                emel,
                kata_laluan,
                id_jabatan,
                peranan,
                status
            FROM pengguna
            WHERE id_staf = ?
            LIMIT 1
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {

            $error = 'Ralat sistem. Sila cuba lagi.';
        } else {

            $stmt->bind_param('s', $id_staf);
            $stmt->execute();

            $result = $stmt->get_result();

            /* =================================================
               CHECK ACCOUNT
            ================================================= */

            if ($result->num_rows === 1) {

                $user = $result->fetch_assoc();

                /* =================================================
                   CHECK STATUS
                ================================================= */

                if (strtolower($user['status']) !== 'aktif') {

                    $error = 'Akaun anda tidak aktif. Sila hubungi pentadbir sistem.';
                }

                /* =================================================
                   CHECK PASSWORD
                ================================================= */ elseif (
                    !password_verify(
                        $kata_laluan,
                        $user['kata_laluan']
                    )
                ) {

                    $error = 'ID Staf atau kata laluan tidak betul.';
                }

                /* =================================================
                   LOGIN SUCCESS
                ================================================= */ else {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] =
                        $user['id_pengguna'];

                    $_SESSION['user_staf'] =
                        $user['id_staf'];

                    $_SESSION['user_nama'] =
                        $user['nama'];

                    $_SESSION['user_jawatan'] =
                        $user['jawatan'];

                    $_SESSION['user_emel'] =
                        $user['emel'];

                    $_SESSION['user_jabatan'] =
                        $user['id_jabatan'];

                    $_SESSION['user_peranan'] =
                        $user['peranan'];

                    header('Location: a.dashboard.php');
                    exit;
                }
            } else {

                $error = 'ID Staf atau kata laluan tidak betul.';
            }

            $stmt->close();
        }
    }
}


?>

<!DOCTYPE html>

<html lang="ms">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Log Masuk Admin | Sistem Pengurusan Bazar
    </title>


    <!-- Bootstrap Icons -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>
        /* =========================================================
   MPM BAZAR RAMADAN - ADMIN LOGIN
   ========================================================= */

        /* =========================================================
   MPM BAZAR RAMADAN - ADMIN LOGIN
   CENTER GLASS LOGIN
   ========================================================= */

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100%;
        }

        body {
            min-height: 100vh;

            font-family: Arial, Helvetica, sans-serif;

            background-image: url('login.jpg');
            background-position: center center;
            background-size: cover;
            background-repeat: no-repeat;
            background-attachment: fixed;

            color: #263746;

            position: relative;

            display: flex;
            align-items: center;
            justify-content: center;

            overflow-x: hidden;
        }


        /* =========================================================
   BACKGROUND OVERLAY
   ========================================================= */

        body::before {
            content: "";

            position: fixed;
            inset: 0;

            background:
                linear-gradient(180deg,
                    rgba(9, 45, 40, 0.18) 0%,
                    rgba(9, 45, 40, 0.08) 45%,
                    rgba(9, 45, 40, 0.22) 100%);

            z-index: 0;

            pointer-events: none;
        }


        /* =========================================================
   LOGIN WRAPPER
   ========================================================= */

        .login-wrapper {
            width: 100%;

            min-height: 100vh;

            padding: 30px 20px;

            display: flex;

            align-items: center;
            justify-content: center;

            position: relative;

            z-index: 2;
        }


        /* =========================================================
   GLASS LOGIN CARD
   ========================================================= */

        .login-card {
            width: 100%;

            max-width: 430px;

            /*
       半透明白色玻璃
    */
            background:
                linear-gradient(145deg,
                    rgba(255, 255, 255, 0.78),
                    rgba(255, 255, 255, 0.62));

            border-radius: 24px;

            padding: 38px 36px 28px;

            /*
       Glass border
    */
            border: 1px solid rgba(255, 255, 255, 0.72);

            /*
       Glass shadow
    */
            box-shadow:
                0 25px 70px rgba(0, 0, 0, 0.25),
                0 8px 25px rgba(0, 0, 0, 0.12);

            /*
       Blur background
    */
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);

            position: relative;

            overflow: hidden;
        }


        /* =========================================================
   GLASS LIGHT EFFECT
   ========================================================= */

        .login-card::before {
            content: "";

            position: absolute;

            top: -100px;
            left: -80px;

            width: 250px;
            height: 250px;

            background:
                radial-gradient(circle,
                    rgba(255, 255, 255, 0.45) 0%,
                    rgba(255, 255, 255, 0) 70%);

            pointer-events: none;
        }


        /* =========================================================
   TOP ACCENT
   ========================================================= */

        .login-card::after {
            content: "";

            position: absolute;

            top: 0;
            left: 12%;

            width: 76%;
            height: 3px;

            border-radius: 0 0 5px 5px;

            background:
                linear-gradient(90deg,
                    rgba(22, 111, 98, 0),
                    rgba(22, 111, 98, 0.85),
                    rgba(216, 168, 62, 0.85),
                    rgba(22, 111, 98, 0));
        }


        /* =========================================================
   LOGO
   ========================================================= */

        .logo {
            width: 74px;
            height: 74px;

            margin: 0 auto 17px;

            border-radius: 50%;

            background: rgba(255, 255, 255, 0.88);

            display: flex;

            align-items: center;
            justify-content: center;

            overflow: hidden;

            border: 1px solid rgba(255, 255, 255, 0.95);

            box-shadow:
                0 7px 22px rgba(0, 0, 0, 0.12);
        }

        .logo img {
            width: 63px;
            height: 63px;

            object-fit: contain;
        }


        /* =========================================================
   LOGIN HEADER
   ========================================================= */

        .login-header {
            text-align: center;

            margin-bottom: 27px;

            position: relative;

            z-index: 2;
        }

        .login-header h1 {
            margin: 0;

            font-size: 24px;

            line-height: 1.3;

            font-weight: 800;

            color: #193c36;

            letter-spacing: -0.3px;

            text-shadow:
                0 1px 1px rgba(255, 255, 255, 0.6);
        }

        .login-header p {
            margin: 7px 0 0;

            color: #24776a;

            font-size: 13.5px;

            line-height: 1.5;

            font-weight: 700;
        }


        /* =========================================================
   ERROR MESSAGE
   ========================================================= */

        .error-message {
            margin-bottom: 18px;

            padding: 11px 13px;

            border-radius: 10px;

            background: rgba(255, 241, 241, 0.90);

            border: 1px solid rgba(190, 60, 60, 0.22);

            color: #a91f1f;

            font-size: 12.5px;

            line-height: 1.5;

            text-align: left;

            position: relative;

            z-index: 2;
        }

        .error-message i {
            margin-right: 5px;
        }


        /* =========================================================
   FORM
   ========================================================= */

        form {
            width: 100%;

            position: relative;

            z-index: 2;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;

            margin-bottom: 7px;

            font-size: 12.5px;

            font-weight: 700;

            color: #294640;
        }


        /* =========================================================
   INPUT WRAPPER
   ========================================================= */

        .input-wrapper {
            position: relative;

            width: 100%;
        }


        /* =========================================================
   INPUT ICON
   ========================================================= */

        .input-wrapper>i {
            position: absolute;

            left: 14px;

            top: 50%;

            transform: translateY(-50%);

            color: #54847b;

            font-size: 16px;

            pointer-events: none;

            z-index: 2;
        }


        /* =========================================================
   INPUT
   ========================================================= */

        .input-wrapper input {
            width: 100%;

            height: 46px;

            padding:
                0 14px 0 42px;

            border: 1px solid rgba(92, 130, 122, 0.30);

            border-radius: 9px;

            /*
       Input slightly transparent
    */
            background: rgba(255, 255, 255, 0.78);

            color: #243b37;

            font-family: Arial, Helvetica, sans-serif;

            font-size: 13.5px;

            outline: none;

            transition:
                border-color 0.2s ease,
                box-shadow 0.2s ease,
                background-color 0.2s ease;
        }

        .input-wrapper input::placeholder {
            color: #849792;
        }

        .input-wrapper input:hover {
            background: rgba(255, 255, 255, 0.88);

            border-color: rgba(36, 139, 123, 0.42);
        }

        .input-wrapper input:focus {
            background: rgba(255, 255, 255, 0.94);

            border-color: #248b7b;

            box-shadow:
                0 0 0 3px rgba(36, 139, 123, 0.13);
        }


        /* =========================================================
   PASSWORD
   ========================================================= */

        .input-wrapper input[type="password"],
        .input-wrapper input[type="text"] {
            padding-right: 48px;
        }


        /* =========================================================
   PASSWORD TOGGLE
   ========================================================= */

        .toggle-password {
            position: absolute;

            right: 10px;

            top: 50%;

            transform: translateY(-50%);

            width: 32px;
            height: 32px;

            border: none;

            background: transparent;

            color: #6d8983;

            display: flex;

            align-items: center;
            justify-content: center;

            cursor: pointer;

            padding: 0;

            border-radius: 6px;

            transition:
                color 0.2s ease,
                background-color 0.2s ease;
        }

        .toggle-password:hover {
            color: #24796b;

            background: rgba(36, 139, 123, 0.10);
        }

        .toggle-password i {
            font-size: 16px;
        }


        /* =========================================================
   LOGIN BUTTON
   ========================================================= */

        .login-button {
            width: 100%;

            height: 46px;

            margin-top: 3px;

            border: none;

            border-radius: 9px;

            background:
                linear-gradient(135deg,
                    #176f63,
                    #23947e);

            color: #ffffff;

            font-family: Arial, Helvetica, sans-serif;

            font-size: 13.5px;

            font-weight: 700;

            letter-spacing: 0.15px;

            cursor: pointer;

            display: flex;

            align-items: center;
            justify-content: center;

            gap: 7px;

            box-shadow:
                0 7px 18px rgba(23, 121, 107, 0.25);

            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                background 0.2s ease;
        }

        .login-button:hover {
            background:
                linear-gradient(135deg,
                    #126258,
                    #1e856f);

            box-shadow:
                0 9px 22px rgba(23, 121, 107, 0.32);

            transform: translateY(-1px);
        }

        .login-button:active {
            transform: translateY(0);

            box-shadow:
                0 4px 10px rgba(23, 121, 107, 0.18);
        }

        .login-button i {
            font-size: 15px;
        }


        /* =========================================================
   FOOTER
   ========================================================= */

        .login-footer {
            margin-top: 22px;

            padding-top: 15px;

            border-top: 1px solid rgba(92, 130, 122, 0.20);

            text-align: center;

            color: #657d77;

            font-size: 10.5px;

            line-height: 1.6;

            position: relative;

            z-index: 2;
        }

        .login-footer strong {
            display: block;

            margin-bottom: 1px;

            color: #416a61;

            font-size: 10.5px;

            font-weight: 700;
        }


        /* =========================================================
   AUTOFILL
   ========================================================= */

        input:-webkit-autofill,
        input:-webkit-autofill:hover,
        input:-webkit-autofill:focus {
            -webkit-text-fill-color: #263746;

            -webkit-box-shadow:
                0 0 0 1000px rgba(255, 255, 255, 0.90) inset;

            transition:
                background-color 5000s ease-in-out 0s;
        }


        /* =========================================================
   LARGE SCREEN
   ========================================================= */

        @media (min-width: 1200px) {

            .login-card {
                max-width: 430px;
            }
        }


        /* =========================================================
   TABLET
   ========================================================= */

        @media (max-width: 900px) {

            body {
                background-attachment: scroll;
            }

            body::before {
                background:
                    linear-gradient(180deg,
                        rgba(9, 45, 40, 0.16),
                        rgba(9, 45, 40, 0.30));
            }

            .login-card {
                max-width: 410px;
            }
        }


        /* =========================================================
   MOBILE
   ========================================================= */

        @media (max-width: 600px) {

            body {
                background-position: center center;

                background-attachment: scroll;
            }

            body::before {
                background:
                    linear-gradient(180deg,
                        rgba(9, 45, 40, 0.16),
                        rgba(9, 45, 40, 0.38));
            }

            .login-wrapper {
                padding: 22px 15px;
            }

            .login-card {
                max-width: 100%;

                padding:
                    30px 23px 24px;

                border-radius: 20px;

                background:
                    linear-gradient(145deg,
                        rgba(255, 255, 255, 0.82),
                        rgba(255, 255, 255, 0.68));
            }

            .logo {
                width: 68px;
                height: 68px;

                margin-bottom: 14px;
            }

            .logo img {
                width: 58px;
                height: 58px;
            }

            .login-header {
                margin-bottom: 22px;
            }

            .login-header h1 {
                font-size: 21px;
            }

            .login-header p {
                font-size: 12.5px;
            }

            .form-group {
                margin-bottom: 17px;
            }

            .input-wrapper input,
            .login-button {
                height: 45px;
            }
        }


        /* =========================================================
   SMALL MOBILE
   ========================================================= */

        @media (max-width: 380px) {

            .login-wrapper {
                padding:
                    16px 12px;
            }

            .login-card {
                padding:
                    27px 19px 22px;
            }

            .login-header h1 {
                font-size: 20px;
            }

            .logo {
                width: 64px;
                height: 64px;
            }

            .logo img {
                width: 55px;
                height: 55px;
            }
        }


        /* =========================================================
   REDUCE MOTION
   ========================================================= */

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                transition: none !important;
                animation: none !important;
            }
        }
    </style>

</head>


<body>


    <div class="login-wrapper">

        <div class="login-card">


            <!-- =================================================
             HEADER
        ================================================== -->

            <div class="login-header">

                <div class="logo">
                    <img src="logo.png" alt="Majlis Perbandaran Muar">
                </div>


                <h1>
                    Sistem Pengurusan Bazar
                </h1>


                <p>
                    Log Masuk Pentadbir
                </p>

            </div>


            <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

            <?php if ($error !== ''): ?>

                <div class="error-message">

                    <i class="bi bi-exclamation-circle"></i>

                    <?php
                    echo htmlspecialchars($error);
                    ?>

                </div>

            <?php endif; ?>


            <!-- =================================================
             LOGIN FORM
        ================================================== -->

            <form
                method="POST"
                action=""
                autocomplete="off">


                <!-- =================================================
                 STAFF ID
            ================================================== -->

                <div class="form-group">

                    <label for="id_staf">

                        ID Staf

                    </label>


                    <div class="input-wrapper">

                        <i class="bi bi-person-badge"></i>


                        <input
                            type="text"
                            id="id_staf"
                            name="id_staf"
                            value="<?php echo htmlspecialchars($id_staf); ?>"
                            placeholder="Masukkan ID Staf"
                            autocomplete="username"
                            required>

                    </div>

                </div>


                <!-- =================================================
                 PASSWORD
            ================================================== -->

                <div class="form-group">

                    <label for="kata_laluan">

                        Kata Laluan

                    </label>


                    <div class="input-wrapper">

                        <i class="bi bi-lock"></i>


                        <input
                            type="password"
                            id="kata_laluan"
                            name="kata_laluan"
                            placeholder="Masukkan kata laluan"
                            autocomplete="current-password"
                            required>


                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword()"
                            aria-label="Tunjukkan kata laluan">

                            <i
                                class="bi bi-eye"
                                id="passwordIcon"></i>

                        </button>

                    </div>

                </div>


                <!-- =================================================
                 LOGIN BUTTON
            ================================================== -->

                <button
                    type="submit"
                    class="login-button">

                    <i class="bi bi-box-arrow-in-right"></i>

                    &nbsp;

                    Log Masuk

                </button>


            </form>


            <!-- =================================================
             FOOTER
        ================================================== -->

            <div class="login-footer">

                <strong>
                    Sistem Pengurusan Bazar Ramadan
                </strong>

                <br>

                Majlis Perbandaran Muar

            </div>


        </div>

    </div>

    <?php if (isset($_GET['logout']) && $_GET['logout'] === 'success'): ?>

        <script>
            alert('Berjaya log keluar daripada sistem.');
        </script>

    <?php endif; ?>

    <script>
        function togglePassword() {

            const passwordInput =
                document.getElementById(
                    'kata_laluan'
                );


            const passwordIcon =
                document.getElementById(
                    'passwordIcon'
                );


            if (
                passwordInput.type === 'password'
            ) {

                passwordInput.type = 'text';


                passwordIcon.classList.remove(
                    'bi-eye'
                );


                passwordIcon.classList.add(
                    'bi-eye-slash'
                );

            } else {

                passwordInput.type = 'password';


                passwordIcon.classList.remove(
                    'bi-eye-slash'
                );


                passwordIcon.classList.add(
                    'bi-eye'
                );

            }

        }
    </script>
</body>

</html>