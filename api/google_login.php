<?php
session_start();

require_once __DIR__ . '/config.php';
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../scratch/vendor/autoload.php')) {
    require_once __DIR__ . '/../scratch/vendor/autoload.php';
}

$client = new Google_Client();

$clientId = $_ENV['GOOGLE_CLIENT_ID'] ?? '1094503311738-rqvmva6ki0tlfit62e5k8kqrn40i5qii.apps.googleusercontent.com';
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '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';
$redirectUri = $_ENV['GOOGLE_REDIRECT_URI'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php'));

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$client->addScope('email');
$client->addScope('profile');
$client->setPrompt('select_account');

$authUrl = $client->createAuthUrl();

header('Location: ' . $authUrl);
exit;
