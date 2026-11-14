<?php

session_start();

require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/vendor/autoload.php';

if (class_exists('Google\Client')) {
    $client = new \Google\Client();
} else {
    $client = new \Google_Client();
}

$clientId = $_ENV['GOOGLE_CLIENT_ID'] ?? '1094503311738-rqvmva6ki0tlfit62e5k8kqrn40i5qii.apps.googleusercontent.com';
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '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';
$redirectUri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/google_callback.php';

$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);


if (!isset($_GET['code'])) {

    header(
        'Location: login.php?error=login_failed'
    );

    exit;
}


try {

    /*
     * Get access token
     */

    $token = $client->fetchAccessTokenWithAuthCode(
        $_GET['code']
    );


    if (isset($token['error'])) {

        header(
            'Location: login.php?error=login_failed'
        );

        exit;
    }


    $client->setAccessToken(
        $token['access_token']
    );


    /*
     * Get Google user information
     */

    $googleService =
        new Google_Service_Oauth2($client);


    $googleUser = $googleService->userinfo->get();

    $email = $googleUser->email;
    $name = $googleUser->name;
    $picture = $googleUser->picture;

    session_regenerate_id(true);

    session_regenerate_id(true);

    $_SESSION['google_email'] = $email;
    $_SESSION['google_name'] = $name;
    $_SESSION['google_picture'] = $picture;


    /*
     * Go to User Dashboard
     */

    header(
        'Location: staff/dashboard.php'
    );

    exit;
} catch (Exception $e) {

    header(
        'Location: login.php?error=login_failed'
    );

    exit;
}
