<?php
session_start();
require_once __DIR__ . '/config/database.php';
$google = require __DIR__ . '/config/google_oauth.php';

function google_login_fail(string $title, string $text): never {
    header('Location: login.php?google_error=' . urlencode($title) . '&google_error_text=' . urlencode($text));
    exit;
}

if (!empty($_GET['error'])) {
    google_login_fail('Google sign-in was cancelled', 'You can try again, or log in with your Gmail and password instead.');
}

$state = (string)($_GET['state'] ?? '');
$expectedState = $_SESSION['google_oauth_state'] ?? null;
unset($_SESSION['google_oauth_state']);
if (!$expectedState || !hash_equals($expectedState, $state)) {
    google_login_fail('Google sign-in failed', 'That sign-in link expired or was already used. Please try again.');
}

$code = (string)($_GET['code'] ?? '');
if ($code === '') {
    google_login_fail('Google sign-in failed', 'No authorization code was returned. Please try again.');
}

function doems_curl_post_json(string $url, array $fields): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($ch);
    $ok = $response !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) < 400;
    curl_close($ch);
    if (!$ok || $response === false) return null;
    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}

function doems_curl_get_json(string $url, string $bearerToken): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$bearerToken}"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($ch);
    $ok = $response !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) < 400;
    curl_close($ch);
    if (!$ok || $response === false) return null;
    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}

$tokenResponse = doems_curl_post_json('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => $google['client_id'],
    'client_secret' => $google['client_secret'],
    'redirect_uri'  => $google['redirect_uri'],
    'grant_type'    => 'authorization_code',
]);

if (!$tokenResponse || empty($tokenResponse['access_token'])) {
    google_login_fail(
        'Google sign-in failed',
        'Could not verify that request with Google. This can happen if the Client ID/Secret in config/google_oauth.php don\'t match the redirect URI registered in Google Cloud Console.'
    );
}

$profile = doems_curl_get_json('https://www.googleapis.com/oauth2/v3/userinfo', $tokenResponse['access_token']);
if (!$profile || empty($profile['email'])) {
    google_login_fail('Google sign-in failed', 'Could not read your Google profile. Please try again.');
}

$googleId = (string)($profile['sub'] ?? '');
$email = strtolower(trim((string)$profile['email']));
$name = (string)($profile['name'] ?? $email);

if (empty($profile['email_verified'])) {
    google_login_fail('Google sign-in failed', 'That Google account\'s email isn\'t verified with Google yet.');
}

$stmt = $pdo->prepare("SELECT id, name, google_id FROM admins WHERE email = :email LIMIT 1");
$stmt->execute(['email' => $email]);
$admin = $stmt->fetch();

if ($admin) {
    if ($admin['google_id'] !== $googleId) {
        $pdo->prepare("UPDATE admins SET google_id = :gid WHERE id = :id")->execute(['gid' => $googleId, 'id' => $admin['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    header('Location: admin/dashboard.php');
    exit;
}

$stmt2 = $pdo->prepare("SELECT id, name, student_id, google_id, password FROM voters WHERE email = :email LIMIT 1");
$stmt2->execute(['email' => $email]);
$voter = $stmt2->fetch();

if ($voter) {
    if (empty($voter['password'])) {
        google_login_fail(
            'Account not activated',
            'Your Google account matches a DOEMS voter, but you haven\'t activated your account yet. Click "Activate your account" on the login page to verify your details and create a password first.'
        );
    }
    if ($voter['google_id'] !== $googleId) {
        $pdo->prepare("UPDATE voters SET google_id = :gid WHERE id = :id")->execute(['gid' => $googleId, 'id' => $voter['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['voter_id'] = (int)$voter['id'];
    $_SESSION['voter_name'] = $voter['name'];
    $_SESSION['student_id'] = $voter['student_id'];
    header('Location: voter/dashboard.php');
    exit;
}

$stmt3 = $pdo->prepare("SELECT 1 FROM eligible_students WHERE LOWER(email) = :email LIMIT 1");
$stmt3->execute(['email' => $email]);
if ($stmt3->fetch()) {
    google_login_fail(
        'Account not activated',
        'Your Google account is on the voter roster, but you haven\'t activated your account yet. Click "Activate your account" on the login page to verify your details and create a password first.'
    );
}

google_login_fail(
    'No matching DOEMS account',
    "We couldn't find a DOEMS account using {$email}. Please make sure this Gmail is the same one you gave to the administrator."
);