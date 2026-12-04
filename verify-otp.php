<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/otp.php';

if (!empty($_SESSION["admin_id"])) {
    header("Location: admin/dashboard.php");
    exit;
}
if (!empty($_SESSION["voter_id"])) {
    header("Location: voter/dashboard.php");
    exit;
}

$pending = $_SESSION['otp_pending'] ?? null;
if (!$pending) {
    header("Location: login.php");
    exit;
}

$error = "";
$devCode = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "verify");

    if ($action === "resend") {
        $result = doems_issue_otp($pdo, $pending['type'], $pending['id'], $pending['email'], $pending['name']);
        if ($result['dev_mode']) {
            $devCode = $result['code'];
        }
        $notice = "A new code was sent.";
    } else {
        $code = trim((string)($_POST["code"] ?? ""));

        if ($code === "") {
            $error = "Please enter the 6-digit code.";
        } else {
            $result = doems_verify_otp($pdo, $pending['type'], $pending['id'], $code);

            if ($result === 'ok') {
                unset($_SESSION['otp_pending']);
                session_regenerate_id(true);
                if ($pending['type'] === 'admin') {
                    $_SESSION['admin_id'] = $pending['id'];
                    $_SESSION['admin_name'] = $pending['name'];
                    header("Location: admin/dashboard.php");
                } else {
                    $_SESSION['voter_id'] = $pending['id'];
                    $_SESSION['voter_name'] = $pending['name'];
                    $_SESSION['student_id'] = $pending['student_id'] ?? '';
                    header("Location: voter/dashboard.php");
                }
                exit;
            } elseif ($result === 'expired') {
                $error = "That code has expired. Tap \"Resend code\" below for a new one.";
            } elseif ($result === 'too_many') {
                unset($_SESSION['otp_pending']);
                header("Location: login.php?otp_locked=1");
                exit;
            } else {
                $error = "That code isn't right. Please try again.";
            }
        }
    }
}

$maskedEmail = doems_mask_email($pending['email']);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Verify It's You</title>
    <link rel="stylesheet" href="assets/css/style.css?v=13">
</head>
<body class="login-page">

<div class="bubbles-bg" aria-hidden="true">
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
    <span class="bubble"></span>
</div>

<header class="login-head">
    <a class="back-btn" href="login.php"><img src="assets/icons/arrow-left.svg" alt="">Back</a>
    <img class="logo" src="assets/icons/logo-doems.svg">
</header>

<div class="login-main">

    <section class="login-left">
        <div class="login-left-copy">
            <h1>Your Vote.<br>Your Voice.<br>Our Future.</h1>
            <p>A secure and reliable platform for<br>department officer elections</p>
        </div>
        <img class="login-left-art" src="assets/icons/vote-box.png">
    </section>

    <section class="login-card-wrap">
        <div class="login-card">
            <h2>Check Your Email</h2>
            <p class="sub">We sent a 6-digit code to <b><?= htmlspecialchars($maskedEmail) ?></b>. Enter it below to finish logging in.</p>

            <?php if ($error): ?>
                <?php $alertTitle = 'Incorrect code'; $alertText = $error; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
            <?php endif; ?>

            <?php if (!empty($notice) && !$devCode): ?>
                <?php $alertType = 'success'; $alertTitle = 'Code sent'; $alertText = $notice; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
            <?php endif; ?>

            <?php if ($devCode): ?>
                <div class="notice-banner" style="margin-bottom:16px">
                    <b>Dev mode:</b> email isn't configured yet (see <code>config/mail.php</code>), so here's your code instead of an email: <b style="font-size:16px;letter-spacing:2px"><?= htmlspecialchars($devCode) ?></b>
                </div>
            <?php endif; ?>

            <form method="post" action="" autocomplete="off" id="otpForm">
                <input type="hidden" name="action" value="verify">
                <div class="field">
                    <label>6-Digit Code</label>
                    <div class="input-wrap">
                        <img src="assets/icons/lock.svg">
                        <input name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="000000" autofocus required
                               style="letter-spacing:6px;font-size:18px;font-weight:700">
                    </div>
                </div>

                <button class="primary" type="submit" id="verifyBtn">
                    <span class="btn-label">Verify &amp; Log In</span>
                    <span class="dots-container">
                        <span class="dot"></span>
                        <span class="dot"></span>
                        <span class="dot"></span>
                    </span>
                </button>
            </form>

            <form method="post" action="" style="margin-top:14px;text-align:center">
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="secondary-link" style="background:none;border:0;cursor:pointer;font:inherit">Didn't get it? Resend code</button>
            </form>
        </div>
    </section>

</div>

<script src="assets/js/site-popup.js?v=2"></script>
<script>
    (function () {
        var form = document.getElementById('otpForm');
        var btn = document.getElementById('verifyBtn');
        if (!form || !btn) return;
        form.addEventListener('submit', function () {
            if (!form.checkValidity()) return;
            btn.classList.add('is-loading');
            btn.disabled = true;
        });
    })();
</script>

</body>
</html>
