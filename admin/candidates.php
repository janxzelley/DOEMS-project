<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$notice = null;

$uploadDir = __DIR__ . '/../assets/uploads/candidates';
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }

$elections = $pdo->query("SELECT id, title, status FROM elections ORDER BY start_date DESC")->fetchAll();

$electionId = (int)($_POST['election_id'] ?? $_GET['election_id'] ?? 0);
if ($electionId <= 0 && $elections) {
    $electionId = (int)$elections[0]['id'];
}

$currentElection = null;
foreach ($elections as $e) {
    if ((int)$e['id'] === $electionId) { $currentElection = $e; break; }
}

$positions = [];
if ($currentElection) {
    $stmt = $pdo->prepare("SELECT id, title FROM positions WHERE election_id = :eid ORDER BY display_order ASC");
    $stmt->execute(['eid' => $electionId]);
    $positions = $stmt->fetchAll();
}

function doems_handle_candidate_photo(array $file, string $uploadDir): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed. Please try again.');
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new RuntimeException('Photo must be a .jpg, .png, or .webp file.');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Photo must be under 5MB.');
    }
    $filename = 'cand_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
        throw new RuntimeException('Could not save the uploaded photo.');
    }
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $positionId = (int)($_POST['position_id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $partylist = trim((string)($_POST['partylist'] ?? ''));
    $platform = trim((string)($_POST['platform'] ?? ''));

    if (!$currentElection) {
        $notice = ['type' => 'error', 'text' => 'Create an election first before adding candidates.'];
    } elseif ($positionId <= 0 || $name === '') {
        $notice = ['type' => 'error', 'text' => 'Please choose a position and enter the candidate\'s name.'];
    } else {
        try {
            $photo = isset($_FILES['photo']) ? doems_handle_candidate_photo($_FILES['photo'], $uploadDir) : null;

            $orderStmt = $pdo->prepare("SELECT COUNT(*) FROM candidates WHERE position_id = :pid");
            $orderStmt->execute(['pid' => $positionId]);
            $nextOrder = (int)$orderStmt->fetchColumn();

            $stmt = $pdo->prepare(
                "INSERT INTO candidates (election_id, position_id, name, partylist, platform, photo, display_order)
                 VALUES (:eid, :pid, :name, :partylist, :platform, :photo, :display_order)"
            );
            $stmt->execute([
                'eid' => $electionId,
                'pid' => $positionId,
                'name' => $name,
                'partylist' => $partylist !== '' ? $partylist : null,
                'platform' => $platform !== '' ? $platform : null,
                'photo' => $photo,
                'display_order' => $nextOrder,
            ]);
            $notice = ['type' => 'success', 'text' => 'Candidate added.'];
        } catch (RuntimeException $ex) {
            $notice = ['type' => 'error', 'text' => $ex->getMessage()];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $positionId = (int)($_POST['position_id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $partylist = trim((string)($_POST['partylist'] ?? ''));
    $platform = trim((string)($_POST['platform'] ?? ''));

    if ($id <= 0 || $positionId <= 0 || $name === '') {
        $notice = ['type' => 'error', 'text' => 'Please choose a position and enter the candidate\'s name.'];
    } else {
        try {
            $photo = isset($_FILES['photo']) ? doems_handle_candidate_photo($_FILES['photo'], $uploadDir) : null;

            if ($photo) {
                $old = $pdo->prepare("SELECT photo FROM candidates WHERE id = :id");
                $old->execute(['id' => $id]);
                $oldPhoto = $old->fetchColumn();
                $stmt = $pdo->prepare(
                    "UPDATE candidates SET position_id = :pid, name = :name, partylist = :partylist,
                     platform = :platform, photo = :photo WHERE id = :id"
                );
                $stmt->execute([
                    'pid' => $positionId, 'name' => $name, 'partylist' => $partylist !== '' ? $partylist : null,
                    'platform' => $platform !== '' ? $platform : null, 'photo' => $photo, 'id' => $id,
                ]);
                if ($oldPhoto && file_exists($uploadDir . '/' . $oldPhoto)) {
                    @unlink($uploadDir . '/' . $oldPhoto);
                }
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE candidates SET position_id = :pid, name = :name, partylist = :partylist,
                     platform = :platform WHERE id = :id"
                );
                $stmt->execute([
                    'pid' => $positionId, 'name' => $name, 'partylist' => $partylist !== '' ? $partylist : null,
                    'platform' => $platform !== '' ? $platform : null, 'id' => $id,
                ]);
            }
            $notice = ['type' => 'success', 'text' => 'Candidate updated.'];
        } catch (RuntimeException $ex) {
            $notice = ['type' => 'error', 'text' => $ex->getMessage()];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $old = $pdo->prepare("SELECT photo FROM candidates WHERE id = :id");
        $old->execute(['id' => $id]);
        $oldPhoto = $old->fetchColumn();

        $stmt = $pdo->prepare("DELETE FROM candidates WHERE id = :id");
        $stmt->execute(['id' => $id]);

        if ($oldPhoto && file_exists($uploadDir . '/' . $oldPhoto)) {
            @unlink($uploadDir . '/' . $oldPhoto);
        }
        $notice = ['type' => 'success', 'text' => 'Candidate removed.'];
    }
}

$candidatesByPosition = [];
if ($currentElection) {
    $stmt = $pdo->prepare(
        "SELECT c.*, p.title AS position_title FROM candidates c
         JOIN positions p ON p.id = c.position_id
         WHERE c.election_id = :eid
         ORDER BY p.display_order ASC, c.display_order ASC"
    );
    $stmt->execute(['eid' => $electionId]);
    foreach ($stmt->fetchAll() as $c) {
        $candidatesByPosition[$c['position_id']]['title'] = $c['position_title'];
        $candidatesByPosition[$c['position_id']]['candidates'][] = $c;
    }
}
$totalCandidates = array_sum(array_map(fn($g) => count($g['candidates']), $candidatesByPosition));

$tab = ($_GET['tab'] ?? '') === 'add' ? 'add' : 'view';
$activeNav = $tab === 'add' ? 'candidates-add' : 'candidates-election-' . $electionId;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Candidates</title>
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
        <?php $pageTitle = 'Candidates'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/user-circle.svg">
                    <p>You need an election before you can add candidates.</p>
                    <p><a href="elections.php?tab=add" class="secondary-link">Create your first election &rarr;</a></p>
                </div>
            <?php elseif (!$positions): ?>
                <div class="empty-state" style="padding:40px 20px">
                    <img src="../assets/icons/shield.svg">
                    <p>This election has no positions yet.</p>
                    <p><a href="positions.php?election_id=<?= (int)$electionId ?>" class="secondary-link">Add positions first &rarr;</a></p>
                </div>
            <?php elseif ($tab === 'add'): ?>

            <div class="panel settings-panel-solo">
                <h3>Add Candidate</h3>
                <p class="panel-sub">Photos are optional but help voters recognize candidates on the ballot.</p>
                <form method="post" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                    <div class="field">
                        <label>Position</label>
                        <div class="select-wrap">
                            <select name="position_id" required>
                                <option value="">Select a position&hellip;</option>
                                <?php foreach ($positions as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Full Name</label>
                        <div class="input-wrap">
                            <img src="../assets/icons/user-small.svg">
                            <input name="name" placeholder="e.g. Chamomile Kate Dinese" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Partylist (optional)</label>
                        <div class="input-wrap">
                            <input name="partylist" placeholder="e.g. Unity Party">
                        </div>
                    </div>
                    <div class="field">
                        <label>Platform / Bio (optional)</label>
                        <div class="input-wrap">
                            <input name="platform" placeholder="A short line about their platform">
                        </div>
                    </div>
                    <div class="field">
                        <label>Photo (optional)</label>
                        <label class="file-drop" for="candPhoto">
                            <img src="../assets/icons/user-circle.svg" style="width:30px;opacity:.55">
                            <span id="candPhotoLabel">Choose a photo&hellip;</span>
                        </label>
                        <input id="candPhoto" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" style="display:none">
                    </div>
                    <button class="primary" type="submit" style="margin-top:6px">
                        <span class="btn-label">Add Candidate</span>
                    </button>
                </form>
            </div>

            <?php else: ?>

            <div class="panel">
                <div class="panel-head">
                    <h3>Candidates for &ldquo;<?= htmlspecialchars($currentElection['title']) ?>&rdquo; (<?= $totalCandidates ?>)</h3>
                </div>

                <?php if ($candidatesByPosition): ?>
                    <?php foreach ($candidatesByPosition as $pid => $group): ?>
                        <h4 class="candidate-group-title"><?= htmlspecialchars($group['title']) ?></h4>
                        <div class="candidate-grid">
                            <?php foreach ($group['candidates'] as $c): ?>
                                <div class="candidate-card">
                                    <div class="candidate-photo">
                                        <?php if (!empty($c['photo'])): ?>
                                            <img src="../assets/uploads/candidates/<?= htmlspecialchars($c['photo']) ?>" alt="">
                                        <?php else: ?>
                                            <img src="../assets/icons/user-circle.svg" class="candidate-placeholder">
                                        <?php endif; ?>
                                    </div>
                                    <p class="candidate-name"><?= htmlspecialchars($c['name']) ?></p>
                                    <?php if (!empty($c['partylist'])): ?>
                                        <span class="pill blue"><?= htmlspecialchars($c['partylist']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($c['platform'])): ?>
                                        <p class="candidate-platform"><?= htmlspecialchars($c['platform']) ?></p>
                                    <?php endif; ?>
                                    <div class="candidate-actions">
                                        <button type="button" class="icon-btn icon-edit edit-candidate-btn" title="Edit"
                                            data-id="<?= (int)$c['id'] ?>"
                                            data-position="<?= (int)$c['position_id'] ?>"
                                            data-name="<?= htmlspecialchars($c['name'], ENT_QUOTES) ?>"
                                            data-partylist="<?= htmlspecialchars((string)$c['partylist'], ENT_QUOTES) ?>"
                                            data-platform="<?= htmlspecialchars((string)$c['platform'], ENT_QUOTES) ?>">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"></path>
                                                <path d="m15 5 4 4"></path>
                                            </svg>
                                        </button>
                                        <form method="post" action="" class="confirm-delete-form" style="display:inline"
                                              data-title="Remove <?= htmlspecialchars($c['name'], ENT_QUOTES) ?>?"
                                              data-text="This removes the candidate and any votes for them.">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                            <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                                            <button type="submit" class="row-delete-btn icon-btn icon-delete" title="Remove">
                                                <svg class="bin-top" viewBox="0 0 39 7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <line y1="5" x2="39" y2="5" stroke="white" stroke-width="4"></line>
                                                    <line x1="12" y1="1.5" x2="26.0357" y2="1.5" stroke="white" stroke-width="3"></line>
                                                </svg>
                                                <svg class="bin-bottom" viewBox="0 0 33 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <mask id="bin-mask-candidate-<?= (int)$c['id'] ?>" fill="white">
                                                        <path d="M0 0H33V35C33 37.2091 31.2091 39 29 39H4C1.79086 39 0 37.2091 0 35V0Z"></path>
                                                    </mask>
                                                    <path d="M0 0H33H0ZM37 35C37 39.4183 33.4183 43 29 43H4C-0.418278 43 -4 39.4183 -4 35H4H29H37ZM4 43C-0.418278 43 -4 39.4183 -4 35V0H4V35V43ZM37 0V35C37 39.4183 33.4183 43 29 43V35V0H37Z" fill="white" mask="url(#bin-mask-candidate-<?= (int)$c['id'] ?>)"></path>
                                                    <path d="M12 6L12 29" stroke="white" stroke-width="4"></path>
                                                    <path d="M21 6V29" stroke="white" stroke-width="4"></path>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <img src="../assets/icons/user-circle.svg">
                        <p>No candidates yet for this election. Add one above.</p>
                    </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <h3>Edit Candidate</h3>
        <form method="post" action="" enctype="multipart/form-data" id="editCandidateForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
            <input type="hidden" name="id" id="editId">
            <div class="field">
                <label>Position</label>
                <div class="select-wrap">
                    <select name="position_id" id="editPosition" required>
                        <?php foreach ($positions as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field">
                <label>Full Name</label>
                <div class="input-wrap">
                    <img src="../assets/icons/user-small.svg">
                    <input name="name" id="editName" required>
                </div>
            </div>
            <div class="field">
                <label>Partylist</label>
                <div class="input-wrap"><input name="partylist" id="editPartylist"></div>
            </div>
            <div class="field">
                <label>Platform / Bio</label>
                <div class="input-wrap"><input name="platform" id="editPlatform"></div>
            </div>
            <div class="field">
                <label>Replace Photo (optional)</label>
                <label class="file-drop" for="editPhoto">
                    <img src="../assets/icons/user-circle.svg" style="width:30px;opacity:.55">
                    <span id="editPhotoLabel">Choose a new photo&hellip;</span>
                </label>
                <input id="editPhoto" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" style="display:none">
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
    document.querySelectorAll('.edit-candidate-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editId').value = this.dataset.id;
            document.getElementById('editPosition').value = this.dataset.position;
            document.getElementById('editName').value = this.dataset.name;
            document.getElementById('editPartylist').value = this.dataset.partylist;
            document.getElementById('editPlatform').value = this.dataset.platform;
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

    var candPhoto = document.getElementById('candPhoto');
    if (candPhoto) {
        candPhoto.addEventListener('change', function () {
            document.getElementById('candPhotoLabel').textContent = candPhoto.files.length ? candPhoto.files[0].name : 'Choose a photo…';
        });
    }
    var editPhoto = document.getElementById('editPhoto');
    if (editPhoto) {
        editPhoto.addEventListener('change', function () {
            document.getElementById('editPhotoLabel').textContent = editPhoto.files.length ? editPhoto.files[0].name : 'Choose a new photo…';
        });
    }
</script>

</body>
</html>
