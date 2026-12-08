<?php
require_once __DIR__ . '/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

if (class_exists('Google\Client')) {
    $client = new \Google\Client();
} else {
    $client = new \Google_Client();
}

// Konfigurasi cURL untuk persekitaran tempatan (XAMPP / Windows)
if (class_exists('\GuzzleHttp\Client')) {
    $guzzle = new \GuzzleHttp\Client([
        'verify' => false,
        'curl'   => [
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ],
    ]);
    $client->setHttpClient($guzzle);
}

$clientId = trim((string)($_ENV['GOOGLE_CLIENT_ID'] ?? (getenv('GOOGLE_CLIENT_ID') ?: '')));
$clientSecret = trim((string)($_ENV['GOOGLE_CLIENT_SECRET'] ?? (getenv('GOOGLE_CLIENT_SECRET') ?: '')));
$envRedirectUri = trim((string)($_ENV['GOOGLE_REDIRECT_URI'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: '')));
$isHttps = function_exists('isHttpsRequest') ? isHttpsRequest() : (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');
$redirectUri = $envRedirectUri !== '' ? $envRedirectUri : (
    ($isHttps ? 'https' : 'http') . '://' .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php'
);

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_url = preg_replace('#/api$#', '', rtrim($scriptDir, '/'));

if (!isset($_GET['code'])) {
    $errCode = $_GET['error'] ?? 'Kod pengesahan Google tidak diterima';
    header("Location: $base_url/login_peniaga.php?error=login_failed&reason=" . urlencode($errCode));
    exit;
}

// Sahkan parameter state OAuth untuk pencegahan Login CSRF (sesi PHP + sandaran kuki HMAC)
$expectedState = (string)($_SESSION['oauth_state'] ?? '');
$receivedState = (string)($_GET['state'] ?? '');
unset($_SESSION['oauth_state']);

$stateValid = ($expectedState !== '' && $receivedState !== '' && hash_equals($expectedState, $receivedState));

$cookieRaw = (string)($_COOKIE['bazar_oauth_state'] ?? '');
if ($cookieRaw !== '') {
    setcookie('bazar_oauth_state', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

if (!$stateValid && $receivedState !== '' && $cookieRaw !== '') {
    $parts = explode('.', $cookieRaw);
    if (count($parts) === 3) {
        [$cState, $cTs, $cSig] = $parts;
        $cTsInt = (int)$cTs;
        $stateKey = hash('sha256', ($clientSecret !== '' ? $clientSecret : 'bazar_mpm') . '|' . ($clientId !== '' ? $clientId : 'google_oauth'));
        $expectedSig = hash_hmac('sha256', $cState . '|' . $cTs, $stateKey);
        if (
            $cTsInt > 0 &&
            abs(time() - $cTsInt) <= 600 &&
            hash_equals($expectedSig, $cSig) &&
            hash_equals($cState, $receivedState)
        ) {
            $stateValid = true;
        }
    }
}

if (!$stateValid) {
    error_log(sprintf(
        'Google OAuth state mismatch: host=%s https=%d has_session_state=%d has_cookie_state=%d has_get_state=%d',
        $_SERVER['HTTP_HOST'] ?? '',
        $isHttps ? 1 : 0,
        $expectedState !== '' ? 1 : 0,
        $cookieRaw !== '' ? 1 : 0,
        $receivedState !== '' ? 1 : 0
    ));
    header("Location: $base_url/login_peniaga.php?error=login_failed&reason=" . urlencode('Sesi pengesahan Google tidak sah. Sila cuba semula.'));
    exit;
}

try {
    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

    if (isset($token['error'])) {
        $errDesc = $token['error_description'] ?? $token['error'];
        error_log("Google OAuth token error: " . json_encode($token));
        header("Location: $base_url/login_peniaga.php?error=login_failed&reason=" . urlencode($errDesc));
        exit;
    }

    $client->setAccessToken($token['access_token']);

    $googleService = new Google_Service_Oauth2($client);
    $googleUser = $googleService->userinfo->get();

    $email = $googleUser->email;
    $verifiedEmail = $googleUser->verifiedEmail ?? false;
    if (empty($email) || !$verifiedEmail) {
        header("Location: $base_url/login_peniaga.php?error=login_failed&reason=" . urlencode('E-mel Google anda belum disahkan oleh Google.'));
        exit;
    }
    $name = $googleUser->name ?? explode('@', $email)[0];
    $picture = $googleUser->picture ?? '';
    $googleId = $googleUser->id ?? '';

    session_regenerate_id(true);

    // Sync atau cipta rekod dalam jadual peniaga
    $stmtP = $conn->prepare("SELECT id_peniaga, username, nama, no_kp, no_tel, email FROM peniaga WHERE email = ? LIMIT 1");
    $stmtP->bind_param("s", $email);
    $stmtP->execute();
    $resP = $stmtP->get_result();

    if ($resP && $resP->num_rows > 0) {
        $pRow = $resP->fetch_assoc();
        $peniagaId = (int)$pRow['id_peniaga'];

        // Kemaskini maklumat gambar Google & google_id jika ada
        try {
            $upStmt = $conn->prepare("UPDATE peniaga SET google_picture = ?, google_id = ? WHERE id_peniaga = ?");
            if ($upStmt) {
                $upStmt->bind_param("ssi", $picture, $googleId, $peniagaId);
                $upStmt->execute();
            }
        } catch (Throwable $ignore) {}

        session_unset();
        session_regenerate_id(true);
        initTabSessionToken();
        $_SESSION['account_type']     = 'peniaga';
        $_SESSION['last_activity']    = time();
        $_SESSION['peniaga_id']       = $peniagaId;
        $_SESSION['peniaga_username'] = $pRow['username'];
        $_SESSION['peniaga_nama']     = $pRow['nama'];
        $_SESSION['peniaga_no_kp']    = $pRow['no_kp'] ?? '';
        $_SESSION['user_no_kp']       = $pRow['no_kp'] ?? '';
        $_SESSION['peniaga_tel']      = $pRow['no_tel'];
        $_SESSION['user_nama']        = $pRow['nama'];
        $_SESSION['user_emel']        = $pRow['email'];
        $_SESSION['google_email']     = $email;
        $_SESSION['google_name']      = $name;
        $_SESSION['google_picture']   = $picture;
        $_SESSION['peranan']          = 'Peniaga';
        $_SESSION['user_peranan']     = 'Peniaga';

        session_write_close();
        header("Location: $base_url/peniaga/dashboard.php");
        exit;
    } else {
        // Akaun Google tiada dalam rekod peniaga!
        // Simpan data sementara dalam sesi dan arahkan ke halaman pengesahan cipta akaun
        $_SESSION['pending_google_user'] = [
            'email'     => $email,
            'name'      => $name,
            'picture'   => $picture,
            'google_id' => $googleId
        ];

        session_write_close();
        header("Location: $base_url/google_confirm_register.php");
        exit;
    }
} catch (Throwable $e) {
    error_log("Google OAuth Error: " . $e->getMessage());
    $reasonParam = isAppDebug() ? ('&reason=' . urlencode($e->getMessage())) : '';
    header("Location: $base_url/login_peniaga.php?error=login_failed" . $reasonParam);
    exit;
}
