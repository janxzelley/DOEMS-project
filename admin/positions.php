<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$notice = null;

$elections = $pdo->query("SELECT id, title, status FROM elections ORDER BY start_date DESC")->fetchAll();

$electionId = (int)($_POST['election_id'] ?? $_GET['election_id'] ?? 0);
if ($electionId <= 0 && $elections) {
    $electionId = (int)$elections[0]['id'];
}

$currentElection = null;
foreach ($elections as $e) {
    if ((int)$e['id'] === $electionId) { $currentElection = $e; break; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $title = trim((string)($_POST['title'] ?? ''));
    $maxWinners = max(1, (int)($_POST['max_winners'] ?? 1));

    if (!$currentElection) {
        $notice = ['type' => 'error', 'text' => 'Create an election first before adding positions.'];
    } elseif ($title === '') {
        $notice = ['type' => 'error', 'text' => 'Please enter a position title.'];
    } else {
        $orderStmt = $pdo->prepare("SELECT COUNT(*) FROM positions WHERE election_id = :eid");
        $orderStmt->execute(['eid' => $electionId]);
        $nextOrder = (int)$orderStmt->fetchColumn();

        $stmt = $pdo->prepare(
            "INSERT INTO positions (election_id, title, max_winners, display_order)
             VALUES (:eid, :title, :max_winners, :display_order)"
        );
        $stmt->execute([
            'eid' => $electionId,
            'title' => $title,
            'max_winners' => $maxWinners,
            'display_order' => $nextOrder,
        ]);
        $notice = ['type' => 'success', 'text' => 'Position added.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $maxWinners = max(1, (int)($_POST['max_winners'] ?? 1));

    if ($id <= 0 || $title === '') {
        $notice = ['type' => 'error', 'text' => 'Please enter a position title.'];
    } else {
        $stmt = $pdo->prepare("UPDATE positions SET title = :title, max_winners = :max_winners WHERE id = :id");
        $stmt->execute(['title' => $title, 'max_winners' => $maxWinners, 'id' => $id]);
        $notice = ['type' => 'success', 'text' => 'Position updated.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder') {
    $id = (int)($_POST['id'] ?? 0);
    $direction = (string)($_POST['direction'] ?? '');

    $posStmt = $pdo->prepare("SELECT * FROM positions WHERE id = :id");
    $posStmt->execute(['id' => $id]);
    $current = $posStmt->fetch();

    if ($current) {
        $cmp = $direction === 'up' ? '<' : '>';
        $order = $direction === 'up' ? 'DESC' : 'ASC';
        $neighborStmt = $pdo->prepare(
            "SELECT * FROM positions WHERE election_id = :eid AND display_order $cmp :ord ORDER BY display_order $order LIMIT 1"
        );
        $neighborStmt->execute(['eid' => $current['election_id'], 'ord' => $current['display_order']]);
        $neighbor = $neighborStmt->fetch();

        if ($neighbor) {
            $swap = $pdo->prepare("UPDATE positions SET display_order = :ord WHERE id = :id");
            $swap->execute(['ord' => $neighbor['display_order'], 'id' => $current['id']]);
            $swap->execute(['ord' => $current['display_order'], 'id' => $neighbor['id']]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM positions WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $notice = ['type' => 'success', 'text' => 'Position deleted, along with its candidates.'];
    }
}

$positions = [];
if ($currentElection) {
    $stmt = $pdo->prepare(
        "SELECT p.*, (SELECT COUNT(*) FROM candidates c WHERE c.position_id = p.id) AS candidate_count
         FROM positions p WHERE p.election_id = :eid ORDER BY p.display_order ASC"
    );
    $stmt->execute(['eid' => $electionId]);
    $positions = $stmt->fetchAll();
}

$tab = ($_GET['tab'] ?? '') === 'add' ? 'add' : 'view';
$activeNav = $tab === 'add' ? 'positions-add' : 'positions-election-' . $electionId;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Positions</title>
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
        <?php $pageTitle = 'Positions'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/shield.svg">
                    <p>You need an election before you can add positions.</p>
                    <p><a href="elections.php?tab=add" class="secondary-link">Create your first election &rarr;</a></p>
                </div>
            <?php elseif ($tab === 'add'): ?>

            <div class="panel settings-panel-solo">
                <h3>Add Position</h3>
                <p class="panel-sub">e.g. President, Vice President, Secretary. Set how many can win the seat (usually 1).</p>
                <form method="post" action="">
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                    <div class="field">
                        <label>Position Title</label>
                        <div class="input-wrap">
                            <img src="../assets/icons/shield.svg">
                            <input name="title" placeholder="e.g. President" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Seats / Max Winners</label>
                        <div class="input-wrap">
                            <input type="number" name="max_winners" value="1" min="1" required>
                        </div>
                    </div>
                    <button class="primary" type="submit" style="margin-top:6px">
                        <span class="btn-label">Add Position</span>
                    </button>
                </form>
            </div>

            <?php else: ?>

            <div class="panel">
                <div class="panel-head">
                    <h3>Positions for &ldquo;<?= htmlspecialchars($currentElection['title']) ?>&rdquo; (<?= count($positions) ?>)</h3>
                </div>

                <?php if ($positions): ?>
                <div class="table-scroll"><table class="mini-table">
                    <thead>
                        <tr><th>Order</th><th>Title</th><th>Seats</th><th>Candidates</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($positions as $i => $p): ?>
                        <tr>
                            <td>
                                <form method="post" action="" style="display:inline">
                                    <input type="hidden" name="action" value="reorder">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="reorder-btn" <?= $i === 0 ? 'disabled' : '' ?> title="Move up">&uarr;</button>
                                </form>
                                <form method="post" action="" style="display:inline">
                                    <input type="hidden" name="action" value="reorder">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="reorder-btn" <?= $i === count($positions) - 1 ? 'disabled' : '' ?> title="Move down">&darr;</button>
                                </form>
                            </td>
                            <td><b><?= htmlspecialchars($p['title']) ?></b></td>
                            <td><?= (int)$p['max_winners'] ?></td>
                            <td><?= (int)$p['candidate_count'] ?></td>
                            <td style="white-space:nowrap">
                                <button type="button" class="icon-btn icon-edit edit-position-btn" title="Edit"
                                    data-id="<?= (int)$p['id'] ?>"
                                    data-title="<?= htmlspecialchars($p['title'], ENT_QUOTES) ?>"
                                    data-max="<?= (int)$p['max_winners'] ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"></path>
                                        <path d="m15 5 4 4"></path>
                                    </svg>
                                </button>
                                <form method="post" action="" class="confirm-delete-form" style="display:inline"
                                      data-title="Delete &ldquo;<?= htmlspecialchars($p['title'], ENT_QUOTES) ?>&rdquo;?"
                                      data-text="Its candidates will be removed too.">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                                    <button type="submit" class="row-delete-btn icon-btn icon-delete" title="Delete position">
                                        <svg class="bin-top" viewBox="0 0 39 7" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <line y1="5" x2="39" y2="5" stroke="white" stroke-width="4"></line>
                                            <line x1="12" y1="1.5" x2="26.0357" y2="1.5" stroke="white" stroke-width="3"></line>
                                        </svg>
                                        <svg class="bin-bottom" viewBox="0 0 33 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <mask id="bin-mask-position-<?= (int)$p['id'] ?>" fill="white">
                                                <path d="M0 0H33V35C33 37.2091 31.2091 39 29 39H4C1.79086 39 0 37.2091 0 35V0Z"></path>
                                            </mask>
                                            <path d="M0 0H33H0ZM37 35C37 39.4183 33.4183 43 29 43H4C-0.418278 43 -4 39.4183 -4 35H4H29H37ZM4 43C-0.418278 43 -4 39.4183 -4 35V0H4V35V43ZM37 0V35C37 39.4183 33.4183 43 29 43V35V0H37Z" fill="white" mask="url(#bin-mask-position-<?= (int)$p['id'] ?>)"></path>
                                            <path d="M12 6L12 29" stroke="white" stroke-width="4"></path>
                                            <path d="M21 6V29" stroke="white" stroke-width="4"></path>
                                        </svg>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php else: ?>
                    <div class="empty-state">
                        <img src="../assets/icons/shield.svg">
                        <p>No positions yet for this election. Add one above.</p>
                    </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <h3>Edit Position</h3>
        <form method="post" action="" id="editPositionForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
            <input type="hidden" name="id" id="editId">
            <div class="field">
                <label>Position Title</label>
                <div class="input-wrap">
                    <img src="../assets/icons/shield.svg">
                    <input name="title" id="editTitle" required>
                </div>
            </div>
            <div class="field">
                <label>Seats / Max Winners</label>
                <div class="input-wrap">
                    <input type="number" name="max_winners" id="editMax" min="1" required>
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
    document.querySelectorAll('.edit-position-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editId').value = this.dataset.id;
            document.getElementById('editTitle').value = this.dataset.title;
            document.getElementById('editMax').value = this.dataset.max;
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
