<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$adminName = $_SESSION['admin_name'] ?? 'Admin';

$elections = $pdo->query("SELECT id, title, status FROM elections ORDER BY start_date DESC")->fetchAll();

$electionId = (int)($_GET['election_id'] ?? 0);
if ($electionId <= 0 && $elections) {
    $electionId = (int)$elections[0]['id'];
}

$currentElection = null;
foreach ($elections as $e) {
    if ((int)$e['id'] === $electionId) { $currentElection = $e; break; }
}

$positions = [];
if ($currentElection) {
    $posStmt = $pdo->prepare("SELECT * FROM positions WHERE election_id = :eid ORDER BY display_order ASC");
    $posStmt->execute(['eid' => $electionId]);
    $positionRows = $posStmt->fetchAll();

    foreach ($positionRows as $pos) {
        $candStmt = $pdo->prepare(
            "SELECT c.id, c.name, c.partylist, c.photo,
                (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = c.id) AS vote_count
             FROM candidates c WHERE c.position_id = :pid
             ORDER BY vote_count DESC, c.display_order ASC"
        );
        $candStmt->execute(['pid' => $pos['id']]);
        $candidates = $candStmt->fetchAll();

        $totalVotesForPosition = array_sum(array_map(fn($c) => (int)$c['vote_count'], $candidates));

        $winnerIds = [];
        if ($totalVotesForPosition > 0) {
            $ranked = array_values(array_filter($candidates, fn($c) => (int)$c['vote_count'] > 0));
            usort($ranked, fn($a, $b) => (int)$b['vote_count'] <=> (int)$a['vote_count']);
            $winnerIds = array_map(fn($c) => (int)$c['id'], array_slice($ranked, 0, (int)$pos['max_winners']));
        }

        $positions[] = [
            'title' => $pos['title'],
            'max_winners' => (int)$pos['max_winners'],
            'candidates' => $candidates,
            'total_votes' => $totalVotesForPosition,
            'winner_ids' => $winnerIds,
        ];
    }
}

$activeNav = 'results-election-' . $electionId;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Results</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Results'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/results-step.svg">
                    <p>No elections yet, so there are no results to show.</p>
                    <p><a href="elections.php?tab=add" class="secondary-link">Create your first election &rarr;</a></p>
                </div>
            <?php else: ?>

            <?php if ($currentElection['status'] !== 'completed'): ?>
                <div class="notice-banner">
                    This election is still <b><?= htmlspecialchars($currentElection['status']) ?></b> &mdash; results below are live and may still change.
                </div>
            <?php endif; ?>

            <?php if (!$positions): ?>
                <div class="empty-state" style="padding:40px 20px">
                    <img src="../assets/icons/shield.svg">
                    <p>This election has no positions yet.</p>
                </div>
            <?php else: ?>

                <?php foreach ($positions as $pos): ?>
                    <div class="panel" style="margin-top:20px">
                        <div class="panel-head">
                            <h3><?= htmlspecialchars($pos['title']) ?></h3>
                            <span class="pill gray"><?= $pos['total_votes'] ?> votes cast</span>
                        </div>

                        <?php if (!$pos['candidates']): ?>
                            <div class="empty-state">
                                <img src="../assets/icons/user-circle.svg">
                                <p>No candidates for this position.</p>
                            </div>
                        <?php else: ?>
                            <div class="results-list">
                                <?php foreach ($pos['candidates'] as $c):
                                    $pct = $pos['total_votes'] > 0 ? round(($c['vote_count'] / $pos['total_votes']) * 100) : 0;
                                    $isWinner = in_array((int)$c['id'], $pos['winner_ids'], true);
                                ?>
                                    <div class="result-row <?= $isWinner ? 'is-winner' : '' ?>">
                                        <div class="result-photo">
                                            <?php if (!empty($c['photo'])): ?>
                                                <img src="../assets/uploads/candidates/<?= htmlspecialchars($c['photo']) ?>" alt="">
                                            <?php else: ?>
                                                <img src="../assets/icons/user-circle.svg" class="candidate-placeholder">
                                            <?php endif; ?>
                                        </div>
                                        <div class="result-info">
                                            <p class="result-name">
                                                <?= htmlspecialchars($c['name']) ?>
                                                <?php if ($isWinner): ?><span class="pill green">Winner</span><?php endif; ?>
                                                <?php if (!empty($c['partylist'])): ?><span class="pill blue"><?= htmlspecialchars($c['partylist']) ?></span><?php endif; ?>
                                            </p>
                                            <div class="result-bar-track">
                                                <div class="result-bar-fill" style="width:<?= $pct ?>%"></div>
                                            </div>
                                        </div>
                                        <div class="result-count">
                                            <b><?= (int)$c['vote_count'] ?></b>
                                            <span><?= $pct ?>%</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>