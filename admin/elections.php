<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$notice = null;

function doems_election_status_pill(string $status): string {
    $map = [
        'draft'     => 'gray',
        'upcoming'  => 'blue',
        'ongoing'   => 'green',
        'completed' => 'gray',
    ];
    return $map[$status] ?? 'gray';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $start = trim((string)($_POST['start_date'] ?? ''));
    $end = trim((string)($_POST['end_date'] ?? ''));
    $status = (string)($_POST['status'] ?? 'draft');

    if (!in_array($status, ['draft', 'upcoming', 'ongoing', 'completed'], true)) {
        $status = 'draft';
    }

    if ($title === '' || $start === '' || $end === '') {
        $notice = ['type' => 'error', 'text' => 'Title, start date, and end date are all required.'];
    } elseif (strtotime($end) <= strtotime($start)) {
        $notice = ['type' => 'error', 'text' => 'End date must be after the start date.'];
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO elections (title, description, start_date, end_date, status)
             VALUES (:title, :description, :start_date, :end_date, :status)"
        );
        $stmt->execute([
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
        ]);
        $notice = ['type' => 'success', 'text' => 'Election created.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $start = trim((string)($_POST['start_date'] ?? ''));
    $end = trim((string)($_POST['end_date'] ?? ''));
    $status = (string)($_POST['status'] ?? 'draft');

    if (!in_array($status, ['draft', 'upcoming', 'ongoing', 'completed'], true)) {
        $status = 'draft';
    }

    if ($id <= 0 || $title === '' || $start === '' || $end === '') {
        $notice = ['type' => 'error', 'text' => 'Title, start date, and end date are all required.'];
    } elseif (strtotime($end) <= strtotime($start)) {
        $notice = ['type' => 'error', 'text' => 'End date must be after the start date.'];
    } else {
        $stmt = $pdo->prepare(
            "UPDATE elections SET title = :title, description = :description,
             start_date = :start_date, end_date = :end_date, status = :status
             WHERE id = :id"
        );
        $stmt->execute([
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
            'id' => $id,
        ]);
        $notice = ['type' => 'success', 'text' => 'Election updated.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_status') {
    $id = (int)($_POST['id'] ?? 0);
    $status = (string)($_POST['status'] ?? '');
    if ($id > 0 && in_array($status, ['draft', 'upcoming', 'ongoing', 'completed'], true)) {
        $stmt = $pdo->prepare("UPDATE elections SET status = :status WHERE id = :id");
        $stmt->execute(['status' => $status, 'id' => $id]);
        $notice = ['type' => 'success', 'text' => 'Election status updated.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM elections WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $notice = ['type' => 'success', 'text' => 'Election deleted, along with its positions, candidates, and votes.'];
    }
}

$elections = $pdo->query(
    "SELECT e.*,
        (SELECT COUNT(*) FROM positions p WHERE p.election_id = e.id) AS position_count,
        (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count,
        (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS vote_count
     FROM elections e
     ORDER BY e.start_date DESC"
)->fetchAll();

$totalElections = count($elections);

$tabsByAction = ['create' => 'add', 'update' => 'list', 'delete' => 'list'];
$postedAction = $_POST['action'] ?? '';
$tab = $tabsByAction[$postedAction] ?? ($_GET['tab'] ?? 'add');
if (!in_array($tab, ['add', 'list'], true)) { $tab = 'add'; }
$activeNav = 'elections-' . $tab;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Elections</title>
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
        <?php $pageTitle = 'Elections'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if ($tab === 'add'): ?>

            <div class="panel settings-panel-solo">
                <h3>Create Election</h3>
                <p class="panel-sub">Give it a title and a voting window. You can leave it as a draft until it's ready.</p>
                <form method="post" action="" class="election-form">
                    <input type="hidden" name="action" value="create">
                    <div class="field-row">
                        <div class="field" style="flex:2.2">
                            <label>Title</label>
                            <div class="input-wrap">
                                <img src="../assets/icons/ballot.svg">
                                <input name="title" placeholder="e.g. 2026 Department Officer Election" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Status</label>
                            <div class="select-wrap">
                                <select name="status">
                                    <option value="draft">Draft</option>
                                    <option value="upcoming">Upcoming</option>
                                    <option value="ongoing">Ongoing</option>
                                    <option value="completed">Completed</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="field">
                        <label>Description (optional)</label>
                        <div class="input-wrap">
                            <img src="../assets/icons/secure-step.svg">
                            <input name="description" placeholder="Short note about this election">
                        </div>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label>Start Date &amp; Time</label>
                            <div class="input-wrap">
                                <input type="datetime-local" name="start_date" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>End Date &amp; Time</label>
                            <div class="input-wrap">
                                <input type="datetime-local" name="end_date" required>
                            </div>
                        </div>
                    </div>
                    <button class="primary" type="submit" style="margin-top:6px">
                        <span class="btn-label">Create Election</span>
                    </button>
                </form>
            </div>

            <?php else: ?>

            <div class="panel" style="margin-top:24px">
                <div class="panel-head">
                    <h3>All Elections (<?= $totalElections ?>)</h3>
                </div>

                <?php if ($elections): ?>
                <div class="election-cards">
                    <?php foreach ($elections as $e): ?>
                        <div class="election-card">
                            <div class="election-card-top">
                                <h4><?= htmlspecialchars($e['title']) ?></h4>
                                <span class="pill <?= doems_election_status_pill($e['status']) ?>"><?= htmlspecialchars(ucfirst($e['status'])) ?></span>
                            </div>
                            <?php if (!empty($e['description'])): ?>
                                <p class="election-desc"><?= htmlspecialchars($e['description']) ?></p>
                            <?php endif; ?>
                            <p class="election-range">
                                <?= htmlspecialchars(date('M j, Y g:i A', strtotime($e['start_date']))) ?>
                                &rarr;
                                <?= htmlspecialchars(date('M j, Y g:i A', strtotime($e['end_date']))) ?>
                            </p>
                            <div class="election-stats">
                                <span><b><?= (int)$e['position_count'] ?></b> positions</span>
                                <span><b><?= (int)$e['candidate_count'] ?></b> candidates</span>
                                <span><b><?= (int)$e['vote_count'] ?></b> votes cast</span>
                            </div>
                            <div class="election-actions">
                                <a href="positions.php?election_id=<?= (int)$e['id'] ?>" class="secondary-link">Positions</a>
                                <a href="candidates.php?election_id=<?= (int)$e['id'] ?>" class="secondary-link">Candidates</a>
                                <a href="results.php?election_id=<?= (int)$e['id'] ?>" class="secondary-link">Results</a>
                                <button type="button" class="icon-btn icon-edit edit-election-btn" title="Edit"
                                    data-id="<?= (int)$e['id'] ?>"
                                    data-title="<?= htmlspecialchars($e['title'], ENT_QUOTES) ?>"
                                    data-description="<?= htmlspecialchars((string)$e['description'], ENT_QUOTES) ?>"
                                    data-start="<?= htmlspecialchars(date('Y-m-d\TH:i', strtotime($e['start_date']))) ?>"
                                    data-end="<?= htmlspecialchars(date('Y-m-d\TH:i', strtotime($e['end_date']))) ?>"
                                    data-status="<?= htmlspecialchars($e['status']) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"></path>
                                        <path d="m15 5 4 4"></path>
                                    </svg>
                                </button>
                                <form method="post" action="" class="confirm-delete-form" style="display:inline"
                                      data-title="Delete &ldquo;<?= htmlspecialchars($e['title'], ENT_QUOTES) ?>&rdquo;?"
                                      data-text="This also deletes its positions, candidates, and all votes cast. This cannot be undone.">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                                    <button type="submit" class="row-delete-btn icon-btn icon-delete" title="Delete election">
                                        <svg class="bin-top" viewBox="0 0 39 7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <line y1="5" x2="39" y2="5" stroke="white" stroke-width="4"></line>
                                            <line x1="12" y1="1.5" x2="26.0357" y2="1.5" stroke="white" stroke-width="3"></line>
                                        </svg>
                                        <svg class="bin-bottom" viewBox="0 0 33 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <mask id="bin-mask-election-<?= (int)$e['id'] ?>" fill="white">
                                                <path d="M0 0H33V35C33 37.2091 31.2091 39 29 39H4C1.79086 39 0 37.2091 0 35V0Z"></path>
                                            </mask>
                                            <path d="M0 0H33H0ZM37 35C37 39.4183 33.4183 43 29 43H4C-0.418278 43 -4 39.4183 -4 35H4H29H37ZM4 43C-0.418278 43 -4 39.4183 -4 35V0H4V35V43ZM37 0V35C37 39.4183 33.4183 43 29 43V35V0H37Z" fill="white" mask="url(#bin-mask-election-<?= (int)$e['id'] ?>)"></path>
                                            <path d="M12 6L12 29" stroke="white" stroke-width="4"></path>
                                            <path d="M21 6V29" stroke="white" stroke-width="4"></path>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <div class="empty-state">
                        <img src="../assets/icons/ballot.svg">
                        <p>No elections yet. Create your first one above.</p>
                    </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <h3>Edit Election</h3>
        <form method="post" action="" id="editElectionForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <div class="field">
                <label>Title</label>
                <div class="input-wrap">
                    <img src="../assets/icons/ballot.svg">
                    <input name="title" id="editTitle" required>
                </div>
            </div>
            <div class="field">
                <label>Description</label>
                <div class="input-wrap">
                    <img src="../assets/icons/secure-step.svg">
                    <input name="description" id="editDescription">
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label>Start Date &amp; Time</label>
                    <div class="input-wrap"><input type="datetime-local" name="start_date" id="editStart" required></div>
                </div>
                <div class="field">
                    <label>End Date &amp; Time</label>
                    <div class="input-wrap"><input type="datetime-local" name="end_date" id="editEnd" required></div>
                </div>
            </div>
            <div class="field">
                <label>Status</label>
                <div class="select-wrap">
                    <select name="status" id="editStatus">
                        <option value="draft">Draft</option>
                        <option value="upcoming">Upcoming</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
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
    document.querySelectorAll('.edit-election-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editId').value = this.dataset.id;
            document.getElementById('editTitle').value = this.dataset.title;
            document.getElementById('editDescription').value = this.dataset.description;
            document.getElementById('editStart').value = this.dataset.start;
            document.getElementById('editEnd').value = this.dataset.end;
            document.getElementById('editStatus').value = this.dataset.status;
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