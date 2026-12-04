<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$myId = (int)($_SESSION['admin_id'] ?? 0);
$notice = null;

$uploadDir = __DIR__ . '/../assets/uploads/admins';
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }

$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = :id");
$stmt->execute(['id' => $myId]);
$me = $stmt->fetch();
$adminName = $me['name'] ?? ($_SESSION['admin_name'] ?? 'Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));

    if ($name === '') {
        $notice = ['type' => 'error', 'text' => 'Name is required.'];
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = ['type' => 'error', 'text' => 'Please enter a valid email address.'];
    } else {
        $photo = null;
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && $_FILES['photo']['size'] <= 5 * 1024 * 1024) {
                    $filename = 'admin_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    if (move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $filename)) {
                        $photo = $filename;
                        if (!empty($me['photo']) && file_exists($uploadDir . '/' . $me['photo'])) {
                            @unlink($uploadDir . '/' . $me['photo']);
                        }
                    }
                } else {
                    $notice = ['type' => 'error', 'text' => 'Photo must be a .jpg, .png, or .webp file under 5MB.'];
                }
            }
        }

        if (!$notice) {
            if ($photo) {
                $upd = $pdo->prepare("UPDATE admins SET name = :n, email = :e, photo = :p WHERE id = :id");
                $upd->execute(['n' => $name, 'e' => $email !== '' ? $email : null, 'p' => $photo, 'id' => $myId]);
            } else {
                $upd = $pdo->prepare("UPDATE admins SET name = :n, email = :e WHERE id = :id");
                $upd->execute(['n' => $name, 'e' => $email !== '' ? $email : null, 'id' => $myId]);
            }
            $_SESSION['admin_name'] = $name;
            $adminName = $name;
            $notice = ['type' => 'success', 'text' => 'Profile updated.'];

            $stmt->execute(['id' => $myId]);
            $me = $stmt->fetch();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($new === '' || $confirm === '') {
        $notice = ['type' => 'error', 'text' => 'Please enter and confirm your new password.'];
    } elseif (strlen($new) < 8) {
        $notice = ['type' => 'error', 'text' => 'New password must be at least 8 characters.'];
    } elseif ($new !== $confirm) {
        $notice = ['type' => 'error', 'text' => 'New passwords do not match.'];
    } else {
        $upd = $pdo->prepare("UPDATE admins SET password = :p WHERE id = :id");
        $upd->execute(['p' => password_hash($new, PASSWORD_DEFAULT), 'id' => $myId]);
        $notice = ['type' => 'success', 'text' => 'Password changed successfully.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_settings') {
    $siteName = trim((string)($_POST['site_name'] ?? 'DOEMS'));

    $upd = $pdo->prepare(
        "INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = :v2"
    );
    $siteNameValue = $siteName !== '' ? $siteName : 'DOEMS';
    $upd->execute(['k' => 'site_name', 'v' => $siteNameValue, 'v2' => $siteNameValue]);
    $notice = ['type' => 'success', 'text' => 'System settings saved.'];
}

$settingsRows = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
$settings = [];
foreach ($settingsRows as $row) { $settings[$row['setting_key']] = $row['setting_value']; }
$settings += ['site_name' => 'DOEMS'];

$tabsByAction = [
    'update_profile'   => 'profile',
    'change_password'  => 'password',
    'update_settings'  => 'system',
];
$postedAction = $_POST['action'] ?? '';
$tab = $tabsByAction[$postedAction] ?? ($_GET['tab'] ?? 'profile');
if (!in_array($tab, ['profile', 'password', 'system'], true)) {
    $tab = 'profile';
}

$activeNav = 'settings-' . $tab;
$adminPhoto = $me['photo'] ?? null;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Settings</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

    <?php if ($notice): ?>
        <script>
        (function () {
          var n = <?= json_encode([
              'type'  => $notice['type'],
              'title' => $notice['type'] === 'success' ? 'Success' : ($notice['type'] === 'warning' ? 'Please check' : 'Something went wrong'),
              'text'  => $notice['text'],
          ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
          function show() { if (window.SitePopup) SitePopup.toast(n); }
          if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show); else show();
        })();
        </script>
    <?php endif; ?>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Settings'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <nav class="page-tabs">
                <a class="<?= $tab === 'profile' ? 'active' : '' ?>" href="settings.php?tab=profile">Your Profile</a>
                <a class="<?= $tab === 'password' ? 'active' : '' ?>" href="settings.php?tab=password">Change Password</a>
                <a class="<?= $tab === 'system' ? 'active' : '' ?>" href="settings.php?tab=system">System Settings</a>
            </nav>

            <?php if ($tab === 'profile'): ?>
                <div class="panel settings-panel-solo">
                    <h3>Your Profile</h3>
                    <form method="post" action="" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="settings-avatar-row">
                            <div class="settings-avatar">
                                <?php if (!empty($me['photo'])): ?>
                                    <img src="../assets/uploads/admins/<?= htmlspecialchars($me['photo']) ?>" alt="">
                                <?php else: ?>
                                    <img src="../assets/icons/user-circle.svg">
                                <?php endif; ?>
                            </div>
                            <label class="file-drop" for="profilePhoto" style="flex:1">
                                <span id="profilePhotoLabel">Change photo&hellip;</span>
                            </label>
                            <input id="profilePhoto" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" style="display:none">
                        </div>
                        <div class="field">
                            <label>Full Name</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/user-small.svg">
                                <input name="name" value="<?= htmlspecialchars($me['name']) ?>" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Email</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/mail.svg">
                                <input type="email" name="email" value="<?= htmlspecialchars((string)$me['email']) ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label>ID Number</label>
                            <div class="input-wrap">
                                <input value="<?= htmlspecialchars($me['username']) ?>" disabled>
                            </div>
                            <p class="pw-hint">This is what you log in with. Change it from the Users page.</p>
                        </div>
                        <button class="primary" type="submit" style="margin-top:6px">
                            <span class="btn-label">Save Profile</span>
                        </button>
                    </form>
                </div>

            <?php elseif ($tab === 'password'): ?>
                <div class="panel settings-panel-solo">
                    <h3>Change Password</h3>
                    <form method="post" action="">
                        <input type="hidden" name="action" value="change_password">
                        <div class="field">
                            <label>New Password</label>
                            <div class="input-wrap">
                                <input id="aNewPw" type="password" name="new_password" placeholder="At least 8 characters" required>
                                <img class="eye" id="aNewEye" src="../assets/icons/eye.svg">
                            </div>
                        </div>
                        <div class="field">
                            <label>Confirm New Password</label>
                            <div class="input-wrap">
                                <input id="aConfirmPw" type="password" name="confirm_password" required>
                                <img class="eye" id="aConfirmEye" src="../assets/icons/eye.svg">
                            </div>
                        </div>
                        <button class="primary" type="submit" style="margin-top:6px">
                            <span class="btn-label">Change Password</span>
                        </button>
                    </form>
                </div>

            <?php else: ?>
                <div class="panel settings-panel-solo">
                    <h3>System Settings</h3>
                    <p class="panel-sub">These apply to the whole system, for every admin and voter. Voters can't self-register — register them from the <a href="students.php">Register Students</a> page instead.</p>
                    <form method="post" action="">
                        <input type="hidden" name="action" value="update_settings">
                        <div class="field">
                            <label>Site Name</label>
                            <div class="input-wrap">
                                <input name="site_name" value="<?= htmlspecialchars($settings['site_name']) ?>">
                            </div>
                        </div>
                        <button class="primary" type="submit" style="margin-top:14px">
                            <span class="btn-label">Save Settings</span>
                        </button>
                    </form>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>
<script>
    var profilePhoto = document.getElementById('profilePhoto');
    if (profilePhoto) {
        profilePhoto.addEventListener('change', function () {
            document.getElementById('profilePhotoLabel').textContent = profilePhoto.files.length ? profilePhoto.files[0].name : 'Change photo…';
        });
    }

    [['aNewEye', 'aNewPw'], ['aConfirmEye', 'aConfirmPw']].forEach(function (pair) {
        var eye = document.getElementById(pair[0]);
        var input = document.getElementById(pair[1]);
        if (!eye || !input) return;
        eye.onclick = function () {
            input.type = input.type === 'password' ? 'text' : 'password';
            eye.src = input.type === 'password' ? '../assets/icons/eye.svg' : '../assets/icons/eye-off.svg';
        };
    });
</script>

</body>
</html>
