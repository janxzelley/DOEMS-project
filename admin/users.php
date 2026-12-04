<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$myId = (int)($_SESSION['admin_id'] ?? 0);
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $name = trim((string)($_POST['name'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($name === '' || $username === '' || $password === '') {
        $notice = ['type' => 'error', 'text' => 'Name, ID Number, and password are all required.'];
    } elseif (!preg_match('/^[A-Za-z0-9_.]{3,60}$/', $username)) {
        $notice = ['type' => 'error', 'text' => 'ID Number may only contain letters, numbers, underscores, and dots (3-60 characters).'];
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = ['type' => 'error', 'text' => 'Please enter a valid email address.'];
    } elseif (strlen($password) < 8) {
        $notice = ['type' => 'error', 'text' => 'Password must be at least 8 characters.'];
    } else {
        $check = $pdo->prepare("SELECT id FROM admins WHERE username = :u LIMIT 1");
        $check->execute(['u' => $username]);
        if ($check->fetch()) {
            $notice = ['type' => 'error', 'text' => 'An account with that ID Number already exists.'];
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $insert = $pdo->prepare("INSERT INTO admins (username, name, email, password) VALUES (:u, :n, :e, :p)");
            $insert->execute(['u' => $username, 'n' => $name, 'e' => $email !== '' ? $email : null, 'p' => $hash]);
            $notice = ['type' => 'success', 'text' => 'Admin account created.'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $newPassword = (string)($_POST['new_password'] ?? '');

    if ($id <= 0 || $name === '' || $username === '') {
        $notice = ['type' => 'error', 'text' => 'Name and ID Number are required.'];
    } elseif (!preg_match('/^[A-Za-z0-9_.]{3,60}$/', $username)) {
        $notice = ['type' => 'error', 'text' => 'ID Number may only contain letters, numbers, underscores, and dots (3-60 characters).'];
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = ['type' => 'error', 'text' => 'Please enter a valid email address.'];
    } elseif ($newPassword !== '' && strlen($newPassword) < 8) {
        $notice = ['type' => 'error', 'text' => 'New password must be at least 8 characters.'];
    } else {
        $check = $pdo->prepare("SELECT id FROM admins WHERE username = :u AND id != :id LIMIT 1");
        $check->execute(['u' => $username, 'id' => $id]);
        if ($check->fetch()) {
            $notice = ['type' => 'error', 'text' => 'Another account already uses that ID Number.'];
        } else {
            if ($newPassword !== '') {
                $stmt = $pdo->prepare(
                    "UPDATE admins SET name = :n, username = :u, email = :e, password = :p WHERE id = :id"
                );
                $stmt->execute([
                    'n' => $name, 'u' => $username, 'e' => $email !== '' ? $email : null,
                    'p' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $id,
                ]);
            } else {
                $stmt = $pdo->prepare("UPDATE admins SET name = :n, username = :u, email = :e WHERE id = :id");
                $stmt->execute(['n' => $name, 'u' => $username, 'e' => $email !== '' ? $email : null, 'id' => $id]);
            }
            if ($id === $myId) { $_SESSION['admin_name'] = $name; }
            $notice = ['type' => 'success', 'text' => 'Admin account updated.'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $totalAdmins = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();

    if ($id === $myId) {
        $notice = ['type' => 'error', 'text' => "You can't delete your own account while logged in."];
    } elseif ($totalAdmins <= 1) {
        $notice = ['type' => 'error', 'text' => 'At least one administrator account must remain.'];
    } elseif ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM admins WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $notice = ['type' => 'success', 'text' => 'Admin account removed.'];
    }
}

$admins = $pdo->query("SELECT id, username, name, email, created_at FROM admins ORDER BY name ASC")->fetchAll();
$totalAdmins = count($admins);

$tabsByAction2 = ['create' => 'add', 'update' => 'list', 'delete' => 'list'];
$postedAction2 = $_POST['action'] ?? '';
$tab = $tabsByAction2[$postedAction2] ?? ($_GET['tab'] ?? 'add');
if (!in_array($tab, ['add', 'list'], true)) { $tab = 'add'; }
$activeNav = 'users-' . $tab;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Users</title>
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
        <?php $pageTitle = 'Users'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if ($tab === 'add'): ?>

            <div class="panel settings-panel-solo">
                <h3>Add Administrator</h3>
                <form method="post" action="">
                    <input type="hidden" name="action" value="create">
                    <div class="field-row">
                        <div class="field">
                            <label>Full Name</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/user-small.svg">
                                <input name="name" placeholder="e.g. Chamomile Kate Dinese" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>ID Number</label>
                            <div class="input-wrap">
                                <input name="username" placeholder="e.g. 25-0001-ADM" required>
                            </div>
                        </div>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label>Email (optional)</label>
                            <div class="input-wrap">
                                <input type="email" name="email" placeholder="e.g. chamomile@gmail.com">
                            </div>
                        </div>
                        <div class="field">
                            <label>Password</label>
                            <div class="input-wrap">
                                <input type="password" name="password" placeholder="At least 8 characters" required>
                            </div>
                        </div>
                    </div>
                    <button class="primary" type="submit" style="margin-top:6px">
                        <span class="btn-label">Add Administrator</span>
                    </button>
                </form>
            </div>

            <?php else: ?>

            <div class="panel" style="margin-top:24px">
                <div class="panel-head">
                    <h3>Administrators (<?= $totalAdmins ?>)</h3>
                </div>
                <div class="table-scroll"><table class="mini-table">
                    <thead><tr><th>Name</th><th>ID Number</th><th>Email</th><th>Added</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($admins as $a): ?>
                        <tr>
                            <td><?= htmlspecialchars($a['name']) ?><?= (int)$a['id'] === $myId ? ' <span class="pill blue">You</span>' : '' ?></td>
                            <td><?= htmlspecialchars($a['username']) ?></td>
                            <td><?= htmlspecialchars($a['email'] ?? '—') ?></td>
                            <td><?= htmlspecialchars(date('M j, Y', strtotime($a['created_at']))) ?></td>
                            <td style="white-space:nowrap">
                                <button type="button" class="icon-btn icon-edit edit-admin-btn" title="Edit"
                                    data-id="<?= (int)$a['id'] ?>"
                                    data-name="<?= htmlspecialchars($a['name'], ENT_QUOTES) ?>"
                                    data-username="<?= htmlspecialchars($a['username'], ENT_QUOTES) ?>"
                                    data-email="<?= htmlspecialchars((string)$a['email'], ENT_QUOTES) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"></path>
                                        <path d="m15 5 4 4"></path>
                                    </svg>
                                </button>
                                <?php if ((int)$a['id'] !== $myId && $totalAdmins > 1): ?>
                                    <form method="post" action="" class="confirm-delete-form" style="display:inline"
                                          data-title="Remove <?= htmlspecialchars($a['name'], ENT_QUOTES) ?>?"
                                          data-text="They will lose access to the admin panel immediately.">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                        <button type="submit" class="row-delete-btn icon-btn icon-delete" title="Remove">
                                            <svg class="bin-top" viewBox="0 0 39 7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <line y1="5" x2="39" y2="5" stroke="white" stroke-width="4"></line>
                                                <line x1="12" y1="1.5" x2="26.0357" y2="1.5" stroke="white" stroke-width="3"></line>
                                            </svg>
                                            <svg class="bin-bottom" viewBox="0 0 33 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <mask id="bin-mask-admin-<?= (int)$a['id'] ?>" fill="white">
                                                    <path d="M0 0H33V35C33 37.2091 31.2091 39 29 39H4C1.79086 39 0 37.2091 0 35V0Z"></path>
                                                </mask>
                                                <path d="M0 0H33H0ZM37 35C37 39.4183 33.4183 43 29 43H4C-0.418278 43 -4 39.4183 -4 35H4H29H37ZM4 43C-0.418278 43 -4 39.4183 -4 35V0H4V35V43ZM37 0V35C37 39.4183 33.4183 43 29 43V35V0H37Z" fill="white" mask="url(#bin-mask-admin-<?= (int)$a['id'] ?>)"></path>
                                                <path d="M12 6L12 29" stroke="white" stroke-width="4"></path>
                                                <path d="M21 6V29" stroke="white" stroke-width="4"></path>
                                            </svg>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <h3>Edit Administrator</h3>
        <form method="post" action="" id="editAdminForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <div class="field">
                <label>Full Name</label>
                <div class="input-wrap"><img src="../assets/icons/user-small.svg"><input name="name" id="editName" required></div>
            </div>
            <div class="field">
                <label>ID Number</label>
                <div class="input-wrap"><input name="username" id="editUsername" required></div>
            </div>
            <div class="field">
                <label>Email</label>
                <div class="input-wrap"><input type="email" name="email" id="editEmail"></div>
            </div>
            <div class="field">
                <label>New Password (leave blank to keep current)</label>
                <div class="input-wrap"><input type="password" name="new_password" placeholder="At least 8 characters"></div>
            </div>
            <div class="modal-actions">
                <button type="button" class="secondary modal-cancel">Cancel</button>
                <button type="submit" class="primary"><span class="btn-label">Save Changes</span></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>
<script>
    var editModal = document.getElementById('editModal');
    document.querySelectorAll('.edit-admin-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editId').value = this.dataset.id;
            document.getElementById('editName').value = this.dataset.name;
            document.getElementById('editUsername').value = this.dataset.username;
            document.getElementById('editEmail').value = this.dataset.email;
            editModal.classList.add('open');
        });
    });
    document.querySelectorAll('.modal-cancel').forEach(function (btn) {
        btn.addEventListener('click', function () {
            this.closest('.modal-overlay').classList.remove('open');
        });
    });
    document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) overlay.classList.remove('open');
        });
    });
</script>

</body>
</html>
