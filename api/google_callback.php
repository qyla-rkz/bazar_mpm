<?php
session_start();

require_once __DIR__ . '/config.php';
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

if (class_exists('Google\Client')) {
    $client = new \Google\Client();
} else {
    $client = new \Google_Client();
}

$clientId = $_ENV['GOOGLE_CLIENT_ID'] ?? '1094503311738-rqvmva6ki0tlfit62e5k8kqrn40i5qii.apps.googleusercontent.com';
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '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';
$redirectUri = $_ENV['GOOGLE_REDIRECT_URI'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php'));

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$base_url = '/bazar_mpm';

if (!isset($_GET['code'])) {
    header("Location: $base_url/login_peniaga.php?error=login_failed");
    exit;
}

try {
    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

    if (isset($token['error'])) {
        header("Location: $base_url/login_peniaga.php?error=login_failed");
        exit;
    }

    $client->setAccessToken($token['access_token']);

    $googleService = new Google_Service_Oauth2($client);
    $googleUser = $googleService->userinfo->get();

    $email = $googleUser->email;
    $name = $googleUser->name;
    $picture = $googleUser->picture;
    $googleId = $googleUser->id ?? '';

    session_regenerate_id(true);

    // Sync atau cipta rekod dalam jadual peniaga
    $stmtP = $conn->prepare("SELECT id_peniaga, username, nama, no_tel, email FROM peniaga WHERE email = ? LIMIT 1");
    $stmtP->bind_param("s", $email);
    $stmtP->execute();
    $resP = $stmtP->get_result();

    if ($resP && $resP->num_rows > 0) {
        $pRow = $resP->fetch_assoc();
        $peniagaId = (int)$pRow['id_peniaga'];

        // Kemaskini maklumat gambar Google & google_id jika ada
        $upStmt = $conn->prepare("UPDATE peniaga SET google_picture = ?, google_id = ? WHERE id_peniaga = ?");
        $upStmt->bind_param("ssi", $picture, $googleId, $peniagaId);
        $upStmt->execute();

        $_SESSION['peniaga_id']       = $peniagaId;
        $_SESSION['peniaga_username'] = $pRow['username'];
        $_SESSION['peniaga_nama']     = $pRow['nama'];
        $_SESSION['peniaga_tel']      = $pRow['no_tel'];
        $_SESSION['user_id']          = $peniagaId;
        $_SESSION['user_nama']        = $pRow['nama'];
        $_SESSION['user_emel']        = $pRow['email'];
    } else {
        // Cipta akaun peniaga baharu menggunakan maklumat Google
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]));
        if (empty($baseUsername)) $baseUsername = 'peniaga_' . rand(100, 999);
        $checkUser = $conn->query("SELECT id_peniaga FROM peniaga WHERE username = '" . $conn->real_escape_string($baseUsername) . "'");
        $finalUsername = ($checkUser && $checkUser->num_rows > 0) ? $baseUsername . '_' . rand(100, 999) : $baseUsername;

        $dummyPw = password_hash(bin2hex(random_bytes(10)), PASSWORD_BCRYPT);
        $insStmt = $conn->prepare("
            INSERT INTO peniaga (username, password, nama, no_tel, email, google_picture, google_id)
            VALUES (?, ?, ?, '', ?, ?, ?)
        ");
        $insStmt->bind_param("ssssss", $finalUsername, $dummyPw, $name, $email, $picture, $googleId);
        $insStmt->execute();
        $peniagaId = (int)$insStmt->insert_id;

        $_SESSION['peniaga_id']       = $peniagaId;
        $_SESSION['peniaga_username'] = $finalUsername;
        $_SESSION['peniaga_nama']     = $name;
        $_SESSION['peniaga_tel']      = '';
        $_SESSION['user_id']          = $peniagaId;
        $_SESSION['user_nama']        = $name;
        $_SESSION['user_emel']        = $email;
    }

    $_SESSION['google_email']   = $email;
    $_SESSION['google_name']    = $name;
    $_SESSION['google_picture'] = $picture;
    $_SESSION['peranan']        = 'Peniaga';
    $_SESSION['user_peranan']   = 'Peniaga';

    header("Location: $base_url/peniaga/dashboard.php");
    exit;
} catch (Exception $e) {
    header("Location: $base_url/login_peniaga.php?error=login_failed");
    exit;
}
