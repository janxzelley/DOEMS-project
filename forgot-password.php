<?php
session_start();
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/otp.php";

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
$idNumber = "";
$emailInput = "";

function find_account_for_reset(PDO $pdo, string $idNumber, string $email): ?array {
    $email = strtolower(trim($email));

    $stmt = $pdo->prepare("SELECT id, name, email FROM admins WHERE username = :login LIMIT 1");
    $stmt->execute(["login" => $idNumber]);
    $admin = $stmt->fetch();
    if ($admin && !empty($admin["email"]) && strtolower($admin["email"]) === $email) {
        return ["role" => "admin", "id" => (int)$admin["id"], "name" => $admin["name"], "email" => $admin["email"]];
    }

    $stmt2 = $pdo->prepare("SELECT id, name, email FROM voters WHERE student_id = :login LIMIT 1");
    $stmt2->execute(["login" => $idNumber]);
    $voter = $stmt2->fetch();
    if ($voter && !empty($voter["email"]) && strtolower($voter["email"]) === $email) {
        return ["role" => "voter", "id" => (int)$voter["id"], "name" => $voter["name"], "email" => $voter["email"]];
    }

    return null;
}

$pending = $_SESSION['fp_pending'] ?? null;
$stage = $pending ? ($pending['verified'] ? 'reset' : 'verify') : 'identify';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = (string)($_POST["action"] ?? "");

    if ($action === "identify") {
        $idNumber = trim((string)($_POST["id_number"] ?? ""));
        $emailInput = trim((string)($_POST["email"] ?? ""));

        if ($idNumber === "" || $emailInput === "") {
            $error = "Please enter your ID Number and email.";
            $stage = "identify";
        } else {
            $account = find_account_for_reset($pdo, $idNumber, $emailInput);
            if (!$account) {
                $error = "We couldn't verify that ID Number and email combination. If you don't have an email on file, contact your election administrator to reset your password.";
                $stage = "identify";
            } else {
                $_SESSION['fp_pending'] = [
                    'role' => $account['role'], 'id' => $account['id'],
                    'name' => $account['name'], 'email' => $account['email'],
                    'id_number' => $idNumber, 'verified' => false,
                ];
                $result = doems_issue_otp($pdo, $account['role'], $account['id'], $account['email'], $account['name']);
                if ($result['dev_mode']) {
                    $devCode = $result['code'];
                }
                $stage = "verify";
            }
        }
    } elseif ($action === "verify_code") {
        if (!$pending) {
            header("Location: forgot-password.php");
            exit;
        }
        $idNumber = $pending['id_number'];
        $code = trim((string)($_POST["code"] ?? ""));

        if ($code === "") {
            $error = "Please enter the 6-digit code.";
            $stage = "verify";
        } else {
            $result = doems_verify_otp($pdo, $pending['role'], $pending['id'], $code);
            if ($result === 'ok') {
                $_SESSION['fp_pending']['verified'] = true;
                $stage = "reset";
            } elseif ($result === 'too_many') {
                unset($_SESSION['fp_pending']);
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
            header("Location: forgot-password.php");
            exit;
        }
        $idNumber = $pending['id_number'];
        $result = doems_issue_otp($pdo, $pending['role'], $pending['id'], $pending['email'], $pending['name']);
        if ($result['dev_mode']) {
            $devCode = $result['code'];
        }
        $notice = "A new code was sent.";
        $stage = "verify";
    } elseif ($action === "reset") {
        if (!$pending || !$pending['verified']) {
            header("Location: forgot-password.php");
            exit;
        }
        $idNumber = $pending['id_number'];
        $password = (string)($_POST["password"] ?? "");
        $confirmPassword = (string)($_POST["confirm_password"] ?? "");

        if ($password === "" || $confirmPassword === "") {
            $error = "Please fill out both password fields.";
            $stage = "reset";
        } elseif (strlen($password) < 8) {
            $error = "Password must be at least 8 characters.";
            $stage = "reset";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
            $stage = "reset";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $table = $pending['role'] === 'admin' ? 'admins' : 'voters';
            $update = $pdo->prepare("UPDATE {$table} SET password = :pw WHERE id = :id");
            $update->execute(["pw" => $hash, "id" => $pending['id']]);

            unset($_SESSION['fp_pending']);
            header("Location: login.php?reset=1");
            exit;
        }
    } elseif ($action === "start_over") {
        unset($_SESSION['fp_pending']);
        header("Location: forgot-password.php");
        exit;
    }
}

$pending = $_SESSION['fp_pending'] ?? null;
if ($pending && $idNumber === "") {
    $idNumber = $pending['id_number'];
}
$maskedEmail = $pending ? doems_mask_email($pending['email']) : '';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Reset Password</title>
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
                <h2>Forgot Password</h2>
                <p class="sub">Enter your ID Number and the email on file to reset your password</p>

                <?php if ($error): ?>
<?php $alertTitle = 'Something went wrong'; $alertText = $error; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
<?php endif; ?>

                <form method="post" action="" autocomplete="off">
                    <input type="hidden" name="action" value="identify">
                    <div class="field">
                        <label>ID Number</label>
                        <div class="input-wrap">
                            <img src="assets/icons/user-small.svg">
                            <input name="id_number" autocomplete="off" placeholder="Enter your ID Number" value="<?= htmlspecialchars($idNumber) ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Email</label>
                        <div class="input-wrap">
                            <img src="assets/icons/mail.svg">
                            <input type="email" name="email" autocomplete="off" placeholder="The email on your account" value="<?= htmlspecialchars($emailInput) ?>" required>
                        </div>
                        <p class="pw-hint">This must match the email already on your account. Don't have one on file? Ask your election administrator to reset your password instead.</p>
                    </div>

                    <button class="primary" type="submit" id="fpBtn">
                        <span class="btn-label">Continue</span>
                        <span class="dots-container">
                            <span class="dot"></span>
                            <span class="dot"></span>
                            <span class="dot"></span>
                        </span>
                    </button>
                </form>

                <div class="bottom">Remembered your password? &nbsp;<a href="login.php">Log In</a></div>

            <?php elseif ($stage === "verify"): ?>
                <h2>Check Your Email</h2>
                <p class="sub">We sent a 6-digit code to <b><?= htmlspecialchars($maskedEmail) ?></b>. Enter it below to continue.</p>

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

                <form method="post" action="" autocomplete="off" id="fpVerifyForm">
                    <input type="hidden" name="action" value="verify_code">
                    <div class="field">
                        <label>6-Digit Code</label>
                        <div class="input-wrap">
                            <img src="assets/icons/lock.svg">
                            <input name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="000000" autofocus required
                                   style="letter-spacing:6px;font-size:18px;font-weight:700">
                        </div>
                    </div>

                    <button class="primary" type="submit" id="fpBtn">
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
                        <button type="submit" class="secondary-link" style="background:none;border:0;cursor:pointer;font:inherit">Use a different ID Number</button>
                    </form>
                </div>

            <?php else: ?>
                <h2>Set New Password</h2>
                <p class="sub">Choose a new password for <b><?= htmlspecialchars($idNumber) ?></b></p>

                <?php if ($error): ?>
<?php $alertTitle = 'Something went wrong'; $alertText = $error; include __DIR__ . '/assets/inc/alert-modal.php'; ?>
<?php endif; ?>

                <form method="post" action="" autocomplete="off">
                    <input type="hidden" name="action" value="reset">

                    <div class="field">
                        <label>New Password</label>
                        <div class="input-wrap">
                            <img src="assets/icons/lock.svg">
                            <input id="spw" type="password" name="password" autocomplete="new-password" placeholder="At least 8 characters" required>
                            <img class="eye" id="seye" src="assets/icons/eye.svg">
                        </div>
                    </div>

                    <div class="field">
                        <label>Confirm New Password</label>
                        <div class="input-wrap" id="scpwWrap">
                            <img src="assets/icons/lock.svg">
                            <input id="scpw" type="password" name="confirm_password" autocomplete="new-password" placeholder="Re-enter your new password" required>
                            <img class="eye" id="sceye" src="assets/icons/eye.svg">
                        </div>
                        <div class="pw-hint" id="scpwHint"></div>
                    </div>

                    <button class="primary" type="submit" id="fpBtn">
                        <span class="btn-label">Reset Password</span>
                        <span class="dots-container">
                            <span class="dot"></span>
                            <span class="dot"></span>
                            <span class="dot"></span>
                        </span>
                    </button>
                </form>

                <div class="bottom">Remembered your password? &nbsp;<a href="login.php">Log In</a></div>
            <?php endif; ?>
        </div>
    </section>

</div>

<script>
    var seye = document.getElementById('seye');
    if (seye) {
        seye.onclick = () => {
            let p = document.getElementById('spw');
            p.type = p.type === 'password' ? 'text' : 'password';
            seye.src = p.type === 'password' ? 'assets/icons/eye.svg' : 'assets/icons/eye-off.svg';
        };
    }
    var sceye = document.getElementById('sceye');
    if (sceye) {
        sceye.onclick = () => {
            let p = document.getElementById('scpw');
            p.type = p.type === 'password' ? 'text' : 'password';
            sceye.src = p.type === 'password' ? 'assets/icons/eye.svg' : 'assets/icons/eye-off.svg';
        };
    }

    (function () {
        var pw = document.getElementById('spw');
        var cpw = document.getElementById('scpw');
        var wrap = document.getElementById('scpwWrap');
        var hint = document.getElementById('scpwHint');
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
        var form = document.getElementById('fpVerifyForm') || document.querySelector('.login-card > form');
        var btn = document.getElementById('fpBtn');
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
