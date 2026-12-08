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

$clientId = $_ENV['GOOGLE_CLIENT_ID'] ?? (getenv('GOOGLE_CLIENT_ID') ?: '');
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? (getenv('GOOGLE_CLIENT_SECRET') ?: '');
$redirectUri = $_ENV['GOOGLE_REDIRECT_URI'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php'));

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$client->addScope('email');
$client->addScope('profile');
$client->setPrompt('select_account');

// Jana parameter state OAuth untuk pencegahan Login CSRF
$oauthState = bin2hex(random_bytes(32));
$_SESSION['oauth_state'] = $oauthState;
$client->setState($oauthState);

$authUrl = $client->createAuthUrl();

header('Location: ' . $authUrl);
exit;
