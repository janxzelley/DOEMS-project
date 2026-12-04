<?php
session_start();
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/otp.php";
require_once __DIR__ . "/lib/voter_verification.php";

if (!empty($_SESSION["admin_id"])) {
    header("Location: admin/dashboard.php");
    exit;
}
if (!empty($_SESSION["voter_id"])) {
    header("Location: voter/dashboard.php");
    exit;
}

$error = "";
$devCode = null;
$studentId = "";
$nameInput = "";
$emailInput = "";

$pending = $_SESSION['activate_pending'] ?? null;
$stage = $pending ? ($pending['verified'] ? 'password' : 'verify') : 'identify';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");

    if ($action === "identify") {
        $studentId = trim((string)($_POST["student_id"] ?? ""));
        $nameInput = trim((string)($_POST["name"] ?? ""));
        $emailInput = trim((string)($_POST["email"] ?? ""));

        if ($studentId === "" || $nameInput === "" || $emailInput === "") {
            $error = "Please fill out your Student ID, Name and Gmail.";
            $stage = "identify";
        } elseif (doems_activation_blocked($pdo)) {
            $error = "Too many attempts. Please try again later, or contact your election administrator.";
            $stage = "identify";
        } else {
            $roster = doems_find_roster_match($pdo, $studentId, $nameInput, $emailInput);
            if (!$roster) {
                doems_record_failed_activation($pdo);
                $error = "Verification failed. The information provided does not match our records.";
                $stage = "identify";
            } else {
                $voter = doems_ensure_voter_account($pdo, $roster);
                if (!empty($voter['password'])) {
                    $error = "This account is already activated. Please log in, or use \"Forgot Password\" if you need to reset it.";
                    $stage = "identify";
                } else {
                    $_SESSION['activate_pending'] = [
                        'voter_id' => (int)$voter['id'],
                        'student_id' => $voter['student_id'],
                        'name' => $voter['name'],
                        'email' => $voter['email'],
                        'verified' => false,
                    ];
                    $result = doems_issue_otp($pdo, 'voter', (int)$voter['id'], $voter['email'], $voter['name'], 'activate');
                    if ($result['dev_mode']) {
                        $devCode = $result['code'];
                    }
                    $stage = "verify";
                }
            }
        }
    } elseif ($action === "verify_code") {
        if (!$pending) {
            header("Location: activate.php");
            exit;
        }
        $studentId = $pending['student_id'];
        $code = trim((string)($_POST["code"] ?? ""));

        if ($code === "") {
            $error = "Please enter the 6-digit code.";
            $stage = "verify";
        } else {
            $result = doems_verify_otp($pdo, 'voter', $pending['voter_id'], $code);
            if ($result === 'ok') {
                $_SESSION['activate_pending']['verified'] = true;
                $stage = "password";
            } elseif ($result === 'too_many') {
                unset($_SESSION['activate_pending']);
                $error = "Too many attempts. Please start over.";
                $stage = "identify";
            } elseif ($result === 'expired') {
                $error = "That code has expired. Tap \"Resend code\" below for a new one.";
                $stage = "verify";
            } else {
                $error = "That code isn't right. Please try again.";
                $stage = "verify";
            }
        }
    } elseif ($action === "resend") {
        if (!$pending) {
            header("Location: activate.php");
            exit;
        }
        $studentId = $pending['student_id'];
        $result = doems_issue_otp($pdo, 'voter', $pending['voter_id'], $pending['email'], $pending['name'], 'activate');
        if ($result['dev_mode']) {
            $devCode = $result['code'];
        }
        $notice = "A new code was sent.";
        $stage = "verify";
    } elseif ($action === "set_password") {
        if (!$pending || !$pending['verified']) {
            header("Location: activate.php");
            exit;
        }
        $studentId = $pending['student_id'];
        $password = (string)($_POST["password"] ?? "");
        $confirmPassword = (string)($_POST["confirm_password"] ?? "");

        if ($password === "" || $confirmPassword === "") {
            $error = "Please fill out both password fields.";
            $stage = "password";
        } elseif (($pwErr = doems_password_error($password)) !== null) {
            $error = $pwErr;
            $stage = "password";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
            $stage = "password";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE voters SET password = :pw WHERE id = :id");
            $update->execute(["pw" => $hash, "id" => $pending['voter_id']]);

            unset($_SESSION['activate_pending']);
            header("Location: login.php?activated=1");
            exit;
        }
    } elseif ($action === "start_over") {
        unset($_SESSION['activate_pending']);
        header("Location: activate.php");
        exit;
    }
}

$pending = $_SESSION['activate_pending'] ?? null;
if ($pending && $studentId === "") {
    $studentId = $pending['student_id'];
}
$maskedEmail = $pending ? doems_mask_email($pending['email']) : '';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Activate Your Account</title>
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

            <?php if ($stage === "identify"): ?>
                <h2>Activate Your Account</h2>
                <p class="sub">Enter the Student ID, Name and Gmail your election administrator uploaded for you.</p>

                <?php if ($error): ?>
<?php $alertTitle = 'Verification failed'; $alertText = $error; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
<?php endif; ?>

                <form method="post" action="" autocomplete="off">
                    <input type="hidden" name="action" value="identify">
                    <div class="field">
                        <label>Student ID</label>
                        <div class="input-wrap">
                            <img src="assets/icons/user-small.svg">
                            <input name="student_id" autocomplete="off" placeholder="e.g. 2411015-2" value="<?= htmlspecialchars($studentId) ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Name</label>
                        <div class="input-wrap">
                            <img src="assets/icons/user-small.svg">
                            <input name="name" autocomplete="off" placeholder="Your full name as uploaded" value="<?= htmlspecialchars($nameInput) ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Gmail</label>
                        <div class="input-wrap">
                            <img src="assets/icons/mail.svg">
                            <input type="email" name="email" autocomplete="off" placeholder="Your registered Gmail address" value="<?= htmlspecialchars($emailInput) ?>" required>
                        </div>
                        <p class="pw-hint">All three must match what your admin uploaded. Not on the list? Contact your election administrator.</p>
                    </div>

                    <button class="primary" type="submit" id="actBtn">
                        <span class="btn-label">Continue</span>
                        <span class="dots-container">
                            <span class="dot"></span>
                            <span class="dot"></span>
                            <span class="dot"></span>
                        </span>
                    </button>
                </form>

                <div class="bottom">Already activated? &nbsp;<a href="login.php">Log In</a></div>

            <?php elseif ($stage === "verify"): ?>
                <h2>Check Your Email</h2>
                <p class="sub">We sent a 6-digit code to <b><?= htmlspecialchars($maskedEmail) ?></b>. Enter it below to verify your Gmail.</p>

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

                <form method="post" action="" autocomplete="off" id="actVerifyForm">
                    <input type="hidden" name="action" value="verify_code">
                    <div class="field">
                        <label>6-Digit Code</label>
                        <div class="input-wrap">
                            <img src="assets/icons/lock.svg">
                            <input name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="000000" autofocus required
                                   style="letter-spacing:6px;font-size:18px;font-weight:700">
                        </div>
                    </div>

                    <button class="primary" type="submit" id="actBtn">
                        <span class="btn-label">Verify Code</span>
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

                <div class="bottom">
                    <form method="post" action="">
                        <input type="hidden" name="action" value="start_over">
                        <button type="submit" class="secondary-link" style="background:none;border:0;cursor:pointer;font:inherit">Start over</button>
                    </form>
                </div>

            <?php else: ?>
                <h2>Create Your Password</h2>
                <p class="sub">Your Gmail is verified. Choose a password for <b><?= htmlspecialchars($studentId) ?></b> &mdash; no current password needed, this is your first login.</p>

                <?php if ($error): ?>
<?php $alertTitle = 'Password not set'; $alertText = $error; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
<?php endif; ?>

                <form method="post" action="" autocomplete="off" id="actPwForm">
                    <input type="hidden" name="action" value="set_password">
                    <div class="field">
                        <label>New Password</label>
                        <div class="input-wrap">
                            <img src="assets/icons/lock.svg">
                            <input id="apw" type="password" name="password" autocomplete="new-password" placeholder="At least 8 characters, with a letter and a number" required>
                            <img class="eye" id="apeye" src="assets/icons/eye.svg">
                        </div>
                    </div>
                    <div class="field">
                        <label>Confirm New Password</label>
                        <div class="input-wrap" id="acpwWrap">
                            <img src="assets/icons/lock.svg">
                            <input id="acpw" type="password" name="confirm_password" autocomplete="new-password" placeholder="Re-enter your new password" required>
                            <img class="eye" id="aceye" src="assets/icons/eye.svg">
                        </div>
                        <div class="pw-hint" id="acpwHint"></div>
                    </div>

                    <button class="primary" type="submit" id="actBtn">
                        <span class="btn-label">Create Password &amp; Continue</span>
                        <span class="dots-container">
                            <span class="dot"></span>
                            <span class="dot"></span>
                            <span class="dot"></span>
                        </span>
                    </button>
                </form>

                <div class="bottom">Already activated? &nbsp;<a href="login.php">Log In</a></div>
            <?php endif; ?>
        </div>
    </section>

</div>

<script>
    var apeye = document.getElementById('apeye');
    if (apeye) {
        apeye.onclick = () => {
            let p = document.getElementById('apw');
            p.type = p.type === 'password' ? 'text' : 'password';
            apeye.src = p.type === 'password' ? 'assets/icons/eye.svg' : 'assets/icons/eye-off.svg';
        };
    }
    var aceye = document.getElementById('aceye');
    if (aceye) {
        aceye.onclick = () => {
            let p = document.getElementById('acpw');
            p.type = p.type === 'password' ? 'text' : 'password';
            aceye.src = p.type === 'password' ? 'assets/icons/eye.svg' : 'assets/icons/eye-off.svg';
        };
    }

    (function () {
        var pw = document.getElementById('apw');
        var cpw = document.getElementById('acpw');
        var wrap = document.getElementById('acpwWrap');
        var hint = document.getElementById('acpwHint');
        if (!pw || !cpw || !wrap || !hint) return;

        function check() {
            wrap.classList.remove('pw-match', 'pw-nomatch');
            hint.className = 'pw-hint';
            if (cpw.value === '') {
                hint.textContent = '';
                return;
            }
            if (pw.value === cpw.value) {
                wrap.classList.add('pw-match');
                hint.classList.add('match');
                hint.textContent = 'Passwords match';
            } else {
                wrap.classList.add('pw-nomatch');
                hint.classList.add('nomatch');
                hint.textContent = 'Passwords do not match';
            }
        }
        pw.addEventListener('input', check);
        cpw.addEventListener('input', check);
    })();

    (function () {
        var form = document.getElementById('actVerifyForm') || document.getElementById('actPwForm') || document.querySelector('.login-card > form');
        var btn = document.getElementById('actBtn');
        if (!form || !btn) return;
        form.addEventListener('submit', function () {
            if (!form.checkValidity()) return;
            btn.classList.add('is-loading');
            btn.disabled = true;
        });
    })();
</script>

<script src="assets/js/site-popup.js?v=2"></script>

</body>
</html>
