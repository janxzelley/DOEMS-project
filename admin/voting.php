<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$notice = null;

$elections = $pdo->query("SELECT id, title, status, start_date, end_date FROM elections ORDER BY start_date DESC")->fetchAll();

$electionId = (int)($_POST['election_id'] ?? $_GET['election_id'] ?? 0);
if ($electionId <= 0 && $elections) {
    $electionId = (int)$elections[0]['id'];
}

$currentElection = null;
foreach ($elections as $e) {
    if ((int)$e['id'] === $electionId) { $currentElection = $e; break; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_status') {
    $status = (string)($_POST['status'] ?? '');
    if ($electionId > 0 && in_array($status, ['draft', 'upcoming', 'ongoing', 'completed'], true)) {
        $stmt = $pdo->prepare("UPDATE elections SET status = :status WHERE id = :id");
        $stmt->execute(['status' => $status, 'id' => $electionId]);
        $labels = ['draft' => 'set to draft', 'upcoming' => 'marked upcoming', 'ongoing' => 'opened for voting', 'completed' => 'closed'];
        $notice = ['type' => 'success', 'text' => 'Voting has been ' . $labels[$status] . '.'];
        if ($currentElection) { $currentElection['status'] = $status; }
    }
}

$totalVoters = 0;
$votedCount = 0;
$perPosition = [];

if ($currentElection) {
    $totalVoters = (int)$pdo->query("SELECT COUNT(*) FROM voters")->fetchColumn();

    $votedStmt = $pdo->prepare("SELECT COUNT(DISTINCT voter_id) FROM votes WHERE election_id = :eid");
    $votedStmt->execute(['eid' => $electionId]);
    $votedCount = (int)$votedStmt->fetchColumn();

    $posStmt = $pdo->prepare(
        "SELECT p.id, p.title,
            (SELECT COUNT(*) FROM candidates c WHERE c.position_id = p.id) AS candidate_count,
            (SELECT COUNT(*) FROM votes v WHERE v.position_id = p.id) AS votes_here
         FROM positions p WHERE p.election_id = :eid ORDER BY p.display_order ASC"
    );
    $posStmt->execute(['eid' => $electionId]);
    $perPosition = $posStmt->fetchAll();
}

$turnoutPct = $totalVoters > 0 ? round(($votedCount / $totalVoters) * 100) : 0;

$activeNav = 'voting-election-' . $electionId;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Voting</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
    <meta http-equiv="refresh" content="30">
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
        <?php $pageTitle = 'Voting'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/vote-step.svg">
                    <p>You need an election before you can control voting.</p>
                    <p><a href="elections.php?tab=add" class="secondary-link">Create your first election &rarr;</a></p>
                </div>
            <?php else: ?>

            <div class="panel">
                <h3>Voting Control</h3>
                <p class="panel-sub">Voters can only cast ballots while this election's status is <b>Ongoing</b>. Use these controls to open or close voting.</p>
                <div class="voting-controls">
                    <form method="post" action="" class="confirm-action-form"
                          data-title="Open voting?" data-icon="question"
                          data-text="Voters will be able to cast their ballots for this election immediately."
                          data-confirm="Yes, open voting">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                        <input type="hidden" name="status" value="ongoing">
                        <button type="submit" class="voting-btn voting-btn-green" <?= $currentElection['status'] === 'ongoing' ? 'disabled' : '' ?>>
                            <img src="../assets/icons/vote-step.svg">Open Voting
                        </button>
                    </form>
                    <form method="post" action="" class="confirm-action-form"
                          data-title="Pause voting?" data-icon="warning"
                          data-text="Voters won't be able to cast ballots until you reopen it."
                          data-confirm="Yes, pause">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                        <input type="hidden" name="status" value="upcoming">
                        <button type="submit" class="voting-btn voting-btn-gray" <?= $currentElection['status'] !== 'ongoing' ? 'disabled' : '' ?>>
                            <img src="../assets/icons/lock.svg">Pause Voting
                        </button>
                    </form>
                    <form method="post" action="" class="confirm-action-form"
                          data-title="Close voting for good?" data-icon="warning"
                          data-text="This marks the election completed. Voters will no longer be able to vote, and results become final."
                          data-confirm="Yes, close it">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">
                        <input type="hidden" name="status" value="completed">
                        <button type="submit" class="voting-btn voting-btn-red" <?= $currentElection['status'] === 'completed' ? 'disabled' : '' ?>>
                            <img src="../assets/icons/secure-step.svg">Close Voting
                        </button>
                    </form>
                </div>
            </div>

            <div class="panel-grid" style="margin-top:24px">
                <div class="panel">
                    <h3>Turnout</h3>
                    <p class="panel-sub">Auto-refreshes every 30 seconds while voting is open.</p>
                    <div class="turnout-big"><?= $turnoutPct ?>%</div>
                    <div class="turnout-bar-track">
                        <div class="turnout-bar-fill" style="width:<?= $turnoutPct ?>%"></div>
                    </div>
                    <p class="turnout-sub"><b><?= $votedCount ?></b> of <b><?= $totalVoters ?></b> registered voters have voted</p>
                </div>

                <div class="panel">
                    <h3>Votes by Position</h3>
                    <p class="panel-sub">How many ballots have been cast per position so far.</p>
                    <?php if ($perPosition): ?>
                        <div class="table-scroll"><table class="mini-table">
                            <thead><tr><th>Position</th><th>Candidates</th><th>Votes Cast</th></tr></thead>
                            <tbody>
                            <?php foreach ($perPosition as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars($p['title']) ?></td>
                                    <td><?= (int)$p['candidate_count'] ?></td>
                                    <td><?= (int)$p['votes_here'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <div class="empty-state">
                            <img src="../assets/icons/shield.svg">
                            <p>No positions set up for this election yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>
