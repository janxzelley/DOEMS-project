<?php
session_start();
$google = require __DIR__ . '/config/google_oauth.php';

if ($google['client_id'] === 'YOUR_GOOGLE_CLIENT_ID.apps.googleusercontent.com' || $google['client_id'] === '') {
    header('Location: login.php?google_error=' . urlencode('Google login isn\'t set up yet') .
        '&google_error_text=' . urlencode('Add your Google OAuth Client ID and Secret in config/google_oauth.php to enable this.'));
    exit;
}

$state = bin2hex(random_bytes(16));
$_SESSION['google_oauth_state'] = $state;

$params = http_build_query([
    'client_id'     => $google['client_id'],
    'redirect_uri'  => $google['redirect_uri'],
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'prompt'        => 'select_account',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
