<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_voter();

$myId = (int)($_SESSION['voter_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM voters WHERE id = :id");
$stmt->execute(['id' => $myId]);
$me = $stmt->fetch();
$voterName = $me['name'] ?? ($_SESSION['voter_name'] ?? 'Voter');
$voterPhoto = $me['photo'] ?? null;

$elections = $pdo->query(
    "SELECT * FROM elections WHERE status IN ('ongoing','upcoming','completed')
     ORDER BY FIELD(status,'ongoing','upcoming','completed'), start_date DESC"
)->fetchAll();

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
        $candStmt = $pdo->prepare("SELECT * FROM candidates WHERE position_id = :pid ORDER BY display_order ASC");
        $candStmt->execute(['pid' => $pos['id']]);
        $positions[] = ['position' => $pos, 'candidates' => $candStmt->fetchAll()];
    }
}

$activeNav = 'candidates-election-' . $electionId;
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

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Candidates'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/group.svg">
                    <p>There are no elections available to you yet. Check back soon.</p>
                </div>
            <?php else: ?>

                <div class="panel">
                    <div class="panel-head">
                        <h3><?= htmlspecialchars($currentElection['title']) ?></h3>
                        <span class="pill <?= $currentElection['status'] === 'ongoing' ? 'green' : ($currentElection['status'] === 'upcoming' ? 'blue' : 'gray') ?>">
                            <?= htmlspecialchars(ucfirst($currentElection['status'])) ?>
                        </span>
                    </div>
                    <p class="panel-sub">
                        Here's everyone running in this election.
                        <?php if ($currentElection['status'] === 'ongoing'): ?>
                            Ready to vote? Head to the <a href="vote.php?election_id=<?= (int)$electionId ?>" class="secondary-link">Vote page</a>.
                        <?php endif; ?>
                    </p>
                </div>

                <?php if (!$positions): ?>
                    <div class="empty-state" style="padding:60px 20px">
                        <img src="../assets/icons/shield.svg">
                        <p>This election has no positions set up yet.</p>
                    </div>
                <?php else: ?>

                    <?php foreach ($positions as $bp): $pos = $bp['position']; $cands = $bp['candidates']; ?>
                        <div class="panel" style="margin-top:18px">
                            <div class="panel-head">
                                <h3><?= htmlspecialchars($pos['title']) ?></h3>
                                <span class="pill gray"><?= (int)$pos['max_winners'] ?> seat<?= (int)$pos['max_winners'] === 1 ? '' : 's' ?></span>
                            </div>

                            <?php if (!$cands): ?>
                                <div class="empty-state">
                                    <img src="../assets/icons/user-circle.svg">
                                    <p>No candidates ran for this position.</p>
                                </div>
                            <?php else: ?>
                                <div class="candidate-grid">
                                    <?php foreach ($cands as $c): ?>
                                        <div class="candidate-card">
                                            <div class="candidate-photo">
                                                <?php if (!empty($c['photo'])): ?>
                                                    <img src="../assets/uploads/candidates/<?= htmlspecialchars($c['photo']) ?>" alt="">
                                                <?php else: ?>
                                                    <img src="../assets/icons/user-circle.svg" class="candidate-placeholder">
                                                <?php endif; ?>
                                            </div>
                                            <p class="candidate-name"><?= htmlspecialchars($c['name']) ?></p>
                                            <?php if (!empty($c['partylist'])): ?><span class="pill blue"><?= htmlspecialchars($c['partylist']) ?></span><?php endif; ?>
                                            <?php if (!empty($c['platform'])): ?><p class="candidate-platform"><?= htmlspecialchars($c['platform']) ?></p><?php endif; ?>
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
