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
$currentScheme = $isHttps ? 'https' : 'http';
$currentHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$redirectUri = $envRedirectUri !== '' ? $envRedirectUri : (
    $currentScheme . '://' . $currentHost . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php'
);

// Pastikan domain & protokol (cth: http vs https atau www vs bukan www) selaras dengan GOOGLE_REDIRECT_URI
// supaya kuki sesi & state OAuth dihantar semula oleh pelayar ketika callback daripada Google.
$parsedRedirect = parse_url($redirectUri);
if (empty($_GET['synced']) && !empty($parsedRedirect['scheme']) && !empty($parsedRedirect['host'])) {
    $targetScheme = strtolower($parsedRedirect['scheme']);
    $targetHostOnly = strtolower($parsedRedirect['host']);
    $targetHostPort = $targetHostOnly . (!empty($parsedRedirect['port']) ? ':' . $parsedRedirect['port'] : '');
    $curHostOnly = strtolower(preg_replace('/:\d+$/', '', $currentHost));
    $curHostNorm = preg_replace('/^www\./', '', $curHostOnly);
    $targetHostNorm = preg_replace('/^www\./', '', $targetHostOnly);

    $isLocalTarget = in_array($targetHostOnly, ['localhost', '127.0.0.1'], true);
    $isLocalCurrent = in_array($curHostOnly, ['localhost', '127.0.0.1'], true);

    if (!$isLocalTarget && !$isLocalCurrent && $curHostNorm === $targetHostNorm &&
        ($currentScheme !== $targetScheme || strtolower($currentHost) !== $targetHostPort)) {
        $syncUrl = $targetScheme . '://' . $targetHostPort . ($_SERVER['SCRIPT_NAME'] ?? '/api/google_login.php') . '?synced=1';
        header('Location: ' . $syncUrl);
        exit;
    }
}

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$client->addScope('email');
$client->addScope('profile');
$client->setPrompt('select_account');

// Jana parameter state OAuth untuk pencegahan Login CSRF
$oauthState = bin2hex(random_bytes(32));
$_SESSION['oauth_state'] = $oauthState;

// Sandaran kuki bertandatangan HMAC (HttpOnly, SameSite=Lax) sekiranya sesi PHP terputus semasa redirect
$stateTs = time();
$stateKey = hash('sha256', ($clientSecret !== '' ? $clientSecret : 'bazar_mpm') . '|' . ($clientId !== '' ? $clientId : 'google_oauth'));
$stateSig = hash_hmac('sha256', $oauthState . '|' . $stateTs, $stateKey);
setcookie('bazar_oauth_state', $oauthState . '.' . $stateTs . '.' . $stateSig, [
    'expires'  => $stateTs + 600,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

$client->setState($oauthState);

$authUrl = $client->createAuthUrl();

session_write_close();
header('Location: ' . $authUrl);
exit;
