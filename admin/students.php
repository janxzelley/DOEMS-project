<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../lib/simple_sheet_reader.php';
require_once __DIR__ . '/../lib/voter_verification.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$notice = null;
$importSummary = null;

function doems_looks_like_id(string $v): bool {
    return $v !== '' && !preg_match('/[A-Za-z]/', $v) && preg_match('/\d/', $v);
}

function register_voter_account(PDO $pdo, string $studentId, string $name, string $email): bool {
    $check = $pdo->prepare("SELECT id FROM voters WHERE student_id = :sid LIMIT 1");
    $check->execute(['sid' => $studentId]);
    $existing = $check->fetch();
    if ($existing) {
        $pdo->prepare("UPDATE voters SET email = :e, name = IF(password IS NULL, :n, name) WHERE id = :id")
            ->execute(['e' => $email, 'n' => $name, 'id' => $existing['id']]);
        return false;
    }
    $pdo->prepare("INSERT INTO voters (student_id, name, email, password) VALUES (:sid, :name, :email, NULL)")
        ->execute(['sid' => $studentId, 'name' => $name, 'email' => $email]);
    return true;
}

function roster_email_taken(PDO $pdo, string $email, string $studentId): bool {
    $q = $pdo->prepare("SELECT 1 FROM eligible_students WHERE LOWER(email) = :e AND student_id <> :sid LIMIT 1");
    $q->execute(['e' => doems_normalize_email($email), 'sid' => $studentId]);
    return (bool)$q->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload') {
    @set_time_limit(0);
    @ini_set('max_execution_time', '0');

    if (!isset($_FILES['roster_file']) || $_FILES['roster_file']['error'] !== UPLOAD_ERR_OK) {
        $notice = ['type' => 'error', 'text' => 'Please choose a .xlsx or .csv file to upload.'];
    } else {
        $tmpPath = $_FILES['roster_file']['tmp_name'];
        $originalName = $_FILES['roster_file']['name'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            $notice = ['type' => 'error', 'text' => 'Unsupported file type. Please upload a .xlsx or .csv file.'];
        } else {
            try {
                $rows = read_roster_rows($tmpPath, $originalName);

                $rows = array_values(array_filter($rows, function ($r) {
                    return count(array_filter($r, fn($v) => trim((string)$v) !== '')) > 0;
                }));

                if (!$rows) {
                    $notice = ['type' => 'error', 'text' => 'That file looks empty. Nothing was imported.'];
                } else {
                    $first = array_map(fn($v) => strtolower(trim((string)$v)), $rows[0]);
                    $idKeywords = ['id', 'id number', 'student id', 'student no', 'student number', 'student_id'];
                    $nameKeywords = ['name', 'full name', 'student name'];
                    $emailKeywords = ['gmail', 'email', 'e-mail', 'email address', 'gmail address', 'gmail / email address'];

                    $idCol = $nameCol = $emailCol = null;
                    foreach ($first as $i => $cell) {
                        if ($idCol === null && in_array($cell, $idKeywords, true)) $idCol = $i;
                        if ($nameCol === null && in_array($cell, $nameKeywords, true)) $nameCol = $i;
                        if ($emailCol === null && in_array($cell, $emailKeywords, true)) $emailCol = $i;
                    }
                    $looksLikeHeader = $idCol !== null || $nameCol !== null || $emailCol !== null;

                    if ($looksLikeHeader) {
                        if ($idCol === null || $nameCol === null || $emailCol === null) {
                            throw new RuntimeException('The header row must contain these columns: Student ID, Name, Gmail.');
                        }
                        array_shift($rows);
                    } else {
                        [$idCol, $nameCol, $emailCol] = [0, 1, 2];
                    }

                    $inserted = 0;
                    $updated = 0;
                    $accountsCreated = 0;
                    $skipped = 0;
                    $skippedRows = [];

                    $find = $pdo->prepare("SELECT id, name, email FROM eligible_students WHERE student_id = :sid LIMIT 1");
                    $insertStmt = $pdo->prepare("INSERT INTO eligible_students (student_id, name, email) VALUES (:sid, :name, :email)");
                    $updateStmt = $pdo->prepare("UPDATE eligible_students SET name = :name, email = :email WHERE student_id = :sid");

                    $pdo->beginTransaction();
                    try {
                        foreach ($rows as $rowNum => $row) {
                        $sid   = trim((string)($row[$idCol] ?? ''));
                        $name  = trim((string)($row[$nameCol] ?? ''));
                        $email = doems_normalize_email((string)($row[$emailCol] ?? ''));

                        if (doems_looks_like_id($name) && !doems_looks_like_id($sid) && $sid !== '') {
                            [$name, $sid] = [$sid, $name];
                        }

                        $who = $name !== '' ? $name : ($sid !== '' ? $sid : 'blank row');
                        if ($name === '' || $sid === '' || $email === '') {
                            $skipped++;
                            $skippedRows[] = 'Row ' . ($rowNum + 1) . ' (' . $who . '): missing Student ID, Name or Gmail';
                            continue;
                        }
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $skipped++;
                            $skippedRows[] = 'Row ' . ($rowNum + 1) . ' (' . $who . '): invalid email address';
                            continue;
                        }
                        if (roster_email_taken($pdo, $email, $sid)) {
                            $skipped++;
                            $skippedRows[] = 'Row ' . ($rowNum + 1) . ' (' . $who . '): that Gmail is already used by another student';
                            continue;
                        }

                        $find->execute(['sid' => $sid]);
                        $existing = $find->fetch();

                        try {
                            if ($existing) {
                                $updateStmt->execute(['name' => $name, 'email' => $email, 'sid' => $sid]);
                                $updated++;
                            } else {
                                $insertStmt->execute(['sid' => $sid, 'name' => $name, 'email' => $email]);
                                $inserted++;
                            }
                            if (register_voter_account($pdo, $sid, $name, $email)) {
                                $accountsCreated++;
                            }
                        } catch (PDOException $e) {
                            $skipped++;
                            $skippedRows[] = 'Row ' . ($rowNum + 1) . ' (' . $who . '): could not save';
                        }
                        }

                        $pdo->commit();

                        $importSummary = [
                            'inserted' => $inserted,
                            'updated'  => $updated,
                            'skipped'  => $skipped,
                            'accountsCreated' => $accountsCreated,
                            'skippedRows' => array_slice($skippedRows, 0, 10),
                        ];
                        $notice = [
                            'type' => ($inserted + $updated) > 0 ? 'success' : 'warning',
                            'text' => ($inserted + $updated) > 0
                                ? "CSV uploaded: $inserted added, $updated updated, $skipped skipped."
                                : "Nothing was imported: $skipped row(s) skipped.",
                        ];
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $notice = ['type' => 'error', 'text' => 'The import could not be completed and nothing was saved. Please try again — if this keeps happening, try uploading a smaller batch of students at a time.'];
                    }
                }
            } catch (RuntimeException $e) {
                $notice = ['type' => 'error', 'text' => $e->getMessage()];
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_one') {
    $name  = trim((string)($_POST['name'] ?? ''));
    $sid   = trim((string)($_POST['student_id'] ?? ''));
    $email = doems_normalize_email((string)($_POST['email'] ?? ''));

    if ($name === '' || $sid === '' || $email === '') {
        $notice = ['type' => 'warning', 'text' => 'Please provide the Student ID, Name and Gmail.'];
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = ['type' => 'error', 'text' => 'Please enter a valid Gmail / email address.'];
    } else {
        $check = $pdo->prepare("SELECT id FROM eligible_students WHERE student_id = :sid LIMIT 1");
        $check->execute(['sid' => $sid]);
        if ($check->fetch()) {
            $notice = ['type' => 'warning', 'text' => 'That Student ID is already on the list.'];
        } elseif (roster_email_taken($pdo, $email, $sid)) {
            $notice = ['type' => 'warning', 'text' => 'That Gmail is already used by another student.'];
        } else {
            $insert = $pdo->prepare("INSERT INTO eligible_students (student_id, name, email) VALUES (:sid, :name, :email)");
            $insert->execute(['sid' => $sid, 'name' => $name, 'email' => $email]);

            register_voter_account($pdo, $sid, $name, $email);

            $notice = ['type' => 'success', 'text' => 'Voter added. They can now verify and create their password.'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_access') {
    $sid = trim((string)($_POST['student_id'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));

    if ($sid === '') {
        $notice = ['type' => 'error', 'text' => 'Missing Student ID.'];
    } else {
        $upd = $pdo->prepare("UPDATE voters SET password = NULL, otp_code = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE student_id = :sid");
        $upd->execute(['sid' => $sid]);
        $notice = $upd->rowCount() > 0
            ? ['type' => 'success', 'text' => 'Access reset for ' . $name . '. They must verify their details and create a new password.']
            : ['type' => 'info', 'text' => $name . ' has not activated an account yet, so there is nothing to reset.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_password') {
    $sid = trim((string)($_POST['student_id'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($sid === '' || $newPassword === '' || $confirmPassword === '') {
        $notice = ['type' => 'error', 'text' => 'Please enter and confirm the new password.'];
    } elseif (($pwErr = doems_password_error($newPassword)) !== null) {
        $notice = ['type' => 'error', 'text' => $pwErr];
    } elseif ($newPassword !== $confirmPassword) {
        $notice = ['type' => 'error', 'text' => 'Passwords do not match.'];
    } else {
        $upd = $pdo->prepare("UPDATE voters SET password = :p WHERE student_id = :sid");
        $upd->execute(['p' => password_hash($newPassword, PASSWORD_DEFAULT), 'sid' => $sid]);
        $notice = $upd->rowCount() > 0
            ? ['type' => 'success', 'text' => 'Password changed for ' . $name . '. Their Gmail on file is unchanged — they can log in with the new password right away.']
            : ['type' => 'error', 'text' => $name . ' does not have a voter account yet.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $find = $pdo->prepare("SELECT student_id FROM eligible_students WHERE id = :id");
        $find->execute(['id' => $id]);
        $row = $find->fetch();

        $del = $pdo->prepare("DELETE FROM eligible_students WHERE id = :id");
        $del->execute(['id' => $id]);

        if ($row) {
            $delVoter = $pdo->prepare("DELETE FROM voters WHERE student_id = :sid");
            $delVoter->execute(['sid' => $row['student_id']]);
        }

        $notice = ['type' => 'success', 'text' => 'Removed from the list and their voter account was deleted.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_all') {
    $pdo->exec("DELETE FROM eligible_students");
    $pdo->exec("DELETE FROM voters");
    $notice = ['type' => 'success', 'text' => 'The entire list and all voter accounts have been cleared.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'fix_swapped') {
    $fixed = 0;
    $skippedFix = 0;

    $esRows = $pdo->query("SELECT id, student_id, name FROM eligible_students")->fetchAll();
    $swapEs = $pdo->prepare("UPDATE eligible_students SET student_id = :sid, name = :name WHERE id = :id");
    foreach ($esRows as $r) {
        if (doems_looks_like_id($r['name']) && !doems_looks_like_id($r['student_id'])) {
            try {
                $swapEs->execute(['sid' => $r['name'], 'name' => $r['student_id'], 'id' => $r['id']]);
                $fixed++;
            } catch (PDOException $e) {
                $skippedFix++;
            }
        }
    }

    $vRows = $pdo->query("SELECT id, student_id, name FROM voters")->fetchAll();
    $swapV = $pdo->prepare("UPDATE voters SET student_id = :sid, name = :name WHERE id = :id");
    foreach ($vRows as $r) {
        if (doems_looks_like_id($r['name']) && !doems_looks_like_id($r['student_id'])) {
            try {
                $swapV->execute(['sid' => $r['name'], 'name' => $r['student_id'], 'id' => $r['id']]);
            } catch (PDOException $e) {
            }
        }
    }

    if ($fixed > 0) {
        $notice = ['type' => 'success', 'text' => "Fixed $fixed record(s) where the name and ID number were swapped." . ($skippedFix ? " $skippedFix could not be fixed automatically because that ID number is already used elsewhere — please check those manually." : '')];
    } else {
        $notice = ['type' => 'success', 'text' => 'No swapped records were found.'];
    }
}

$swappedCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM eligible_students
     WHERE name NOT REGEXP '[A-Za-z]' AND name REGEXP '[0-9]'
       AND student_id REGEXP '[A-Za-z]'"
)->fetchColumn();

$search = trim((string)($_GET['q'] ?? ''));
if ($search !== '') {
    $stmt = $pdo->prepare(
        "SELECT id, student_id, name, email, imported_at FROM eligible_students
         WHERE student_id LIKE :q1 OR name LIKE :q2 OR email LIKE :q3
         ORDER BY name ASC LIMIT 300"
    );
    $stmt->execute(['q1' => '%' . $search . '%', 'q2' => '%' . $search . '%', 'q3' => '%' . $search . '%']);
} else {
    $stmt = $pdo->query(
        "SELECT id, student_id, name, email, imported_at FROM eligible_students
         ORDER BY name ASC LIMIT 300"
    );
}
$roster = $stmt->fetchAll();
$totalRoster = (int)$pdo->query("SELECT COUNT(*) FROM eligible_students")->fetchColumn();

$registeredSids = [];
$activatedSids = [];
if ($roster) {
    $placeholders = implode(',', array_fill(0, count($roster), '?'));
    $sidStmt = $pdo->prepare("SELECT student_id, (password IS NOT NULL) AS activated FROM voters WHERE student_id IN ($placeholders)");
    $sidStmt->execute(array_column($roster, 'student_id'));
    foreach ($sidStmt->fetchAll() as $v) {
        $registeredSids[$v['student_id']] = true;
        if (!empty($v['activated'])) $activatedSids[$v['student_id']] = true;
    }
}

$tabsByAction = [
    'upload'          => 'upload',
    'add_one'         => 'add',
    'reset_access'    => 'roster',
    'set_password'    => 'roster',
    'delete'          => 'roster',
    'clear_all'       => 'roster',
    'fix_swapped'     => 'roster',
];
$postedAction = $_POST['action'] ?? '';
$tab = $tabsByAction[$postedAction] ?? ($_GET['tab'] ?? 'upload');
if (!in_array($tab, ['upload', 'add', 'roster'], true)) {
    $tab = 'upload';
}

$activeNav = 'students-' . $tab;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Register Students</title>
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
        <?php $pageTitle = 'Register Students'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if ($tab === 'upload'): ?>

                <div class="panel settings-panel-solo">
                    <h3>Upload List</h3>
                    <p class="panel-sub">Upload a .xlsx or .csv file with exactly three columns: <b>Student ID</b>, <b>Name</b> and <b>Gmail</b>. No password is needed &mdash; each voter verifies their own details and creates their own password the first time they log in. A header row is recommended (any column order works); without one, the order is Student ID, Name, Gmail. Uploading again is safe: existing entries are refreshed and activated accounts keep their password.</p>
                    <form method="post" action="" enctype="multipart/form-data" class="roster-upload-form">
                        <input type="hidden" name="action" value="upload">
                        <label class="file-drop" for="rosterFile">
                            <img src="../assets/icons/ballot.svg" style="width:30px;opacity:.55">
                            <span id="fileLabel">Choose a .xlsx or .csv file&hellip;</span>
                        </label>
                        <input id="rosterFile" type="file" name="roster_file" accept=".xlsx,.csv" required style="display:none">
                        <button class="primary" type="submit" style="margin-top:14px">
                            <span class="btn-label">Upload &amp; Register</span>
                        </button>
                    </form>

                    <?php if ($importSummary): ?>
                        <div class="import-summary">
                            <p><b><?= $importSummary['inserted'] ?></b> added &middot; <b><?= $importSummary['updated'] ?></b> updated &middot; <b><?= $importSummary['skipped'] ?></b> skipped &middot; <b><?= $importSummary['accountsCreated'] ?></b> new account(s)</p>
                            <?php if ($importSummary['skippedRows']): ?>
                                <ul>
                                    <?php foreach ($importSummary['skippedRows'] as $line): ?>
                                        <li><?= htmlspecialchars($line) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($tab === 'add'): ?>

                <div class="panel settings-panel-solo">
                    <h3>Add One Student</h3>
                    <p class="panel-sub">Quickly register a single student without a full re-upload. The voter verifies their details and creates their own password at first login &mdash; no password is generated.</p>
                    <form method="post" action="" class="quick-add-form">
                        <input type="hidden" name="action" value="add_one">
                        <div class="field">
                            <label>Full Name</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/user-small.svg">
                                <input name="name" placeholder="e.g. Chamomile Kate Dinese" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Student ID</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/user-small.svg">
                                <input name="student_id" placeholder="e.g. 2411015-2" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Gmail</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/mail.svg">
                                <input type="email" name="email" placeholder="e.g. chamomile@gmail.com" required>
                            </div>
                        </div>
                        <button class="primary" type="submit">
                            <span class="btn-label">Add Student</span>
                        </button>
                    </form>
                </div>

            <?php else: ?>

                <?php if ($swappedCount > 0): ?>
                <div class="notice-banner" style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap">
                    <span>
                        Found <b><?= $swappedCount ?></b> student record<?= $swappedCount === 1 ? '' : 's' ?> where the Name and ID Number look swapped
                        (likely from an older upload with a reversed-column file). Their Name field currently shows what should be the ID number instead.
                    </span>
                    <form method="post" action="" class="confirm-action-form"
                          data-title="Fix swapped names now?"
                          data-text="This finds every record where the Name looks like an ID number and the ID looks like a name, and swaps them back — for both the list and any voter accounts already created from it."
                          data-confirm="Yes, fix them">
                        <input type="hidden" name="action" value="fix_swapped">
                        <button class="secondary" type="submit" style="width:auto; height:38px; padding:0 16px; white-space:nowrap">Fix Swapped Names</button>
                    </form>
                </div>
                <?php endif; ?>

                <div class="panel">
                    <div class="panel-head">
                        <h3>Student List (<?= $totalRoster ?>)</h3>
                        <form method="get" action="" class="roster-search">
                            <input type="hidden" name="tab" value="roster">
                            <input type="text" name="q" placeholder="Search ID, name or Gmail" value="<?= htmlspecialchars($search) ?>">
                        </form>
                    </div>

                    <?php if ($roster): ?>
                    <div class="table-scroll"><table class="mini-table">
                        <thead>
                            <tr><th>Student ID</th><th>Name</th><th>Gmail</th><th>Account</th><th>Added</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($roster as $r): ?>
                            <?php
                                $hasAccount = isset($registeredSids[$r['student_id']]);
                                $isActivated = isset($activatedSids[$r['student_id']]);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($r['student_id']) ?></td>
                                <td><?= htmlspecialchars($r['name']) ?></td>
                                <td><?= !empty($r['email']) ? htmlspecialchars($r['email']) : '<span class="pill">No Gmail</span>' ?></td>
                                <td>
                                    <?php if ($isActivated): ?>
                                        <span class="pill blue">Activated</span>
                                    <?php elseif ($hasAccount && !empty($r['email'])): ?>
                                        <span class="pill">Awaiting verification</span>
                                    <?php else: ?>
                                        <span class="pill">Needs Gmail &mdash; re-upload</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars(date('M j, Y', strtotime($r['imported_at']))) ?></td>
                                <td style="white-space:nowrap">
                                    <div class="row-actions">
                                    <?php if ($isActivated): ?>
                                    <button type="button" class="chip-btn pw-toggle-btn" title="Set a new password" data-target="pwrow-<?= (int)$r['id'] ?>">
                                        <img src="../assets/icons/lock.svg" style="width:14px;height:14px">
                                        Set Password
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($isActivated): ?>
                                    <form method="post" action="" class="confirm-action-form" style="display:inline"
                                          data-title="Reset access for <?= htmlspecialchars($r['name'], ENT_QUOTES) ?>?"
                                          data-text="Their password will be removed. They must verify their Student ID, Name and Gmail again and create a new password."
                                          data-confirm="Yes, reset it">
                                        <input type="hidden" name="action" value="reset_access">
                                        <input type="hidden" name="student_id" value="<?= htmlspecialchars($r['student_id']) ?>">
                                        <input type="hidden" name="name" value="<?= htmlspecialchars($r['name']) ?>">
                                        <button type="submit" class="chip-btn" title="Reset access">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"></path>
                                                <circle cx="16.5" cy="7.5" r=".5" fill="currentColor"></circle>
                                            </svg>
                                            Reset Access
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="post" action="" class="confirm-delete-form" style="display:inline"
                                          data-title="Remove <?= htmlspecialchars($r['name']) ?>?"
                                          data-text="This also deletes their voter account. They will no longer be able to sign in."
                                          data-confirm="Remove">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="row-delete-btn icon-btn icon-delete" title="Remove from list">
                                            <svg class="bin-top" viewBox="0 0 39 7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <line y1="5" x2="39" y2="5" stroke="white" stroke-width="4"></line>
                                                <line x1="12" y1="1.5" x2="26.0357" y2="1.5" stroke="white" stroke-width="3"></line>
                                            </svg>
                                            <svg class="bin-bottom" viewBox="0 0 33 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <mask id="bin-mask-student-<?= (int)$r['id'] ?>" fill="white">
                                                    <path d="M0 0H33V35C33 37.2091 31.2091 39 29 39H4C1.79086 39 0 37.2091 0 35V0Z"></path>
                                                </mask>
                                                <path d="M0 0H33H0ZM37 35C37 39.4183 33.4183 43 29 43H4C-0.418278 43 -4 39.4183 -4 35H4H29H37ZM4 43C-0.418278 43 -4 39.4183 -4 35V0H4V35V43ZM37 0V35C37 39.4183 33.4183 43 29 43V35V0H37Z" fill="white" mask="url(#bin-mask-student-<?= (int)$r['id'] ?>)"></path>
                                                <path d="M12 6L12 29" stroke="white" stroke-width="4"></path>
                                                <path d="M21 6V29" stroke="white" stroke-width="4"></path>
                                            </svg>
                                        </button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                            <?php if ($isActivated): ?>
                            <tr class="pw-row" id="pwrow-<?= (int)$r['id'] ?>" style="display:none">
                                <td colspan="6" style="padding:0 0 16px">
                                    <form method="post" action="" class="pw-inline-form">
                                        <input type="hidden" name="action" value="set_password">
                                        <input type="hidden" name="student_id" value="<?= htmlspecialchars($r['student_id']) ?>">
                                        <input type="hidden" name="name" value="<?= htmlspecialchars($r['name']) ?>">
                                        <div class="field">
                                            <label>New Password for <?= htmlspecialchars($r['name']) ?></label>
                                            <input type="password" name="new_password" placeholder="At least 8 characters, with a letter and a number" autocomplete="new-password" required>
                                        </div>
                                        <div class="field">
                                            <label>Confirm New Password</label>
                                            <input type="password" name="confirm_password" placeholder="Re-enter the new password" autocomplete="new-password" required>
                                        </div>
                                        <p class="pw-hint">Their Gmail on file stays the same &mdash; only the password changes.</p>
                                        <div class="pw-inline-actions">
                                            <button type="button" class="secondary pw-cancel-btn" data-target="pwrow-<?= (int)$r['id'] ?>">Cancel</button>
                                            <button type="submit" class="primary" style="width:auto; padding:0 20px">Save Password</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?php if ($totalRoster > count($roster)): ?>
                        <p class="panel-sub" style="margin-top:12px">Showing <?= count($roster) ?> of <?= $totalRoster ?>. Refine your search to find someone specific.</p>
                    <?php endif; ?>
                    <?php if ($totalRoster > 0): ?>
                        <form method="post" action="" class="confirm-delete-form" style="margin-top:16px"
                              data-title="Clear the entire list?"
                              data-text="This removes every student from the eligibility list and deletes every voter account. This cannot be undone."
                              data-confirm="Yes, clear it all">
                            <input type="hidden" name="action" value="clear_all">
                            <button type="submit" class="clear-all-btn">Clear entire list</button>
                        </form>
                    <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <img src="../assets/icons/group.svg">
                            <p><?= $search !== '' ? 'No matches found.' : 'No students on the list yet. Upload a file to get started.' ?></p>
                        </div>
                    <?php endif; ?>
                </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>
<script>
    var fileInput = document.getElementById('rosterFile');
    var fileLabel = document.getElementById('fileLabel');
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            fileLabel.textContent = fileInput.files.length ? fileInput.files[0].name : 'Choose a .xlsx or .csv file…';
        });
    }
</script>

</body>
</html>
